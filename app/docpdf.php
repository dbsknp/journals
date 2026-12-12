<?php
// Word -> PDF for the peer-review workflow (reviewers always receive a PDF).
// 1) LibreOffice (headless) when the server has it: best fidelity (images, equations, tables, notes).
// 2) Built-in converter for plain .docx files (text, headings, lists, tables). It REFUSES documents that contain images, equations,
//    footnotes, text boxes, tracked changes or characters it cannot display, so an incomplete PDF is never produced.

function docpdf_exec_ok(): bool {
    if (!function_exists('exec')) return false;
    $d = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('exec', $d, true);
}
function docpdf_office_bin(): ?string {
    static $b = false;
    if ($b !== false) return $b;
    $b = null;
    if (!docpdf_exec_ok()) return null;
    $c0 = trim((string)setting('soffice_path'));
    $cands = array_filter([$c0, 'soffice', 'libreoffice', '/usr/bin/soffice', '/usr/bin/libreoffice', '/usr/local/bin/soffice', '/opt/libreoffice/program/soffice', '/opt/libreoffice7.6/program/soffice'], 'nonempty');
    foreach ($cands as $c) {
        if (!preg_match('~^[A-Za-z0-9_./\-]+$~', $c)) continue;
        if ($c[0] === '/') { if (is_file($c) && is_executable($c)) { $b = $c; return $b; } continue; }
        $out = []; $rc = 1;
        @exec('command -v ' . escapeshellarg($c) . ' 2>/dev/null', $out, $rc);
        if ($rc === 0 && !empty($out[0])) { $b = trim((string)$out[0]); return $b; }
    }
    return null;
}
function docpdf_rmdir(string $d): void {
    foreach (@scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; if (is_dir($p)) docpdf_rmdir($p); else @unlink($p); }
    @rmdir($d);
}
function docpdf_valid_pdf(string $data): bool { return strlen($data) > 800 && strncmp($data, '%PDF-', 5) === 0 && strpos(substr($data, -2048), '%%EOF') !== false; }
/** Converts with LibreOffice; returns the PDF bytes or null (+ message). */
function docpdf_office_convert(string $src, string $ext, ?string &$err): ?string {
    $bin = docpdf_office_bin();
    if (!$bin) { $err = 'LibreOffice is not available on this server.'; return null; }
    $tmp = rtrim(sys_get_temp_dir(), '/') . '/jms-conv-' . bin2hex(random_bytes(6));
    if (!@mkdir($tmp, 0700, true)) { $err = 'A temporary folder could not be created for the conversion.'; return null; }
    $in = $tmp . '/manuscript.' . $ext;
    if (!@copy($src, $in)) { docpdf_rmdir($tmp); $err = 'The manuscript could not be copied for conversion.'; return null; }
    $to = '';
    $o = []; $rc = 1; @exec('command -v timeout 2>/dev/null', $o, $rc);
    if ($rc === 0 && !empty($o[0])) $to = 'timeout 150 ';
    $cmd = 'cd ' . escapeshellarg($tmp) . ' && HOME=' . escapeshellarg($tmp) . ' ' . $to . escapeshellarg($bin)
         . ' -env:UserInstallation=' . escapeshellarg('file://' . $tmp . '/profile') . ' --headless --norestore --nolockcheck --convert-to pdf --outdir ' . escapeshellarg($tmp) . ' ' . escapeshellarg($in) . ' 2>&1';
    $out = []; $code = 0;
    @exec($cmd, $out, $code);
    $pdf = $tmp . '/manuscript.pdf';
    $data = is_file($pdf) ? (string)@file_get_contents($pdf) : '';
    docpdf_rmdir($tmp);
    if (!docpdf_valid_pdf($data)) { $err = 'LibreOffice could not convert the manuscript' . ($code ? ' (exit code ' . $code . ')' : '') . '.'; return null; }
    return $data;
}

// ---------- built-in .docx reader ----------
const DOCPDF_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
function docpdf_par_text(DOMElement $p): array {
    $text = ''; $bold = true; $any = false;
    foreach ($p->getElementsByTagNameNS(DOCPDF_NS, 'r') as $r) {
        $t = '';
        foreach ($r->childNodes as $n) {
            if (!($n instanceof DOMElement) || $n->namespaceURI !== DOCPDF_NS) continue;
            if ($n->localName === 't') $t .= $n->textContent;
            elseif ($n->localName === 'tab') $t .= '    ';
            elseif ($n->localName === 'br' || $n->localName === 'cr') $t .= "\n";
            elseif ($n->localName === 'noBreakHyphen') $t .= '-';
        }
        if ($t === '') continue;
        $any = true; $rb = false;
        foreach ($r->childNodes as $n) {
            if ($n instanceof DOMElement && $n->namespaceURI === DOCPDF_NS && $n->localName === 'rPr') {
                foreach ($n->childNodes as $x) {
                    if ($x instanceof DOMElement && $x->localName === 'b') { $v = strtolower((string)$x->getAttributeNS(DOCPDF_NS, 'val')); if ($v !== '0' && $v !== 'false') $rb = true; }
                }
            }
        }
        if (!$rb) $bold = false;
        $text .= $t;
    }
    return [$text, $any && $bold];
}
function docpdf_collect(DOMNode $parent, array &$blocks): void {
    foreach ($parent->childNodes as $n) {
        if (!($n instanceof DOMElement) || $n->namespaceURI !== DOCPDF_NS) continue;
        if ($n->localName === 'p') {
            [$t, $b] = docpdf_par_text($n);
            if (trim($t) === '') { $blocks[] = ['type' => 'gap']; continue; }
            $style = ''; $num = false;
            foreach ($n->childNodes as $pp) {
                if ($pp instanceof DOMElement && $pp->localName === 'pPr') {
                    foreach ($pp->childNodes as $x) {
                        if (!($x instanceof DOMElement)) continue;
                        if ($x->localName === 'pStyle') $style = (string)$x->getAttributeNS(DOCPDF_NS, 'val');
                        if ($x->localName === 'numPr') $num = true;
                    }
                }
            }
            if (preg_match('/^(Title|Heading\s*1)$/i', $style)) $blocks[] = ['type' => 'h1', 'text' => $t];
            elseif (preg_match('/^Heading\s*2$/i', $style)) $blocks[] = ['type' => 'h2', 'text' => $t];
            elseif (preg_match('/^Heading\s*[3-9]$/i', $style)) $blocks[] = ['type' => 'h3', 'text' => $t];
            elseif ($num) $blocks[] = ['type' => 'li', 'text' => $t];
            else $blocks[] = ['type' => 'p', 'text' => $t, 'bold' => $b];
        } elseif ($n->localName === 'tbl') {
            $rows = [];
            foreach ($n->getElementsByTagNameNS(DOCPDF_NS, 'tr') as $tr) {
                $cells = [];
                foreach ($tr->childNodes as $tc) {
                    if (!($tc instanceof DOMElement) || $tc->localName !== 'tc') continue;
                    $parts = [];
                    foreach ($tc->getElementsByTagNameNS(DOCPDF_NS, 'p') as $cp) { [$ct] = docpdf_par_text($cp); if (trim($ct) !== '') $parts[] = trim($ct); }
                    $cells[] = implode(' ', $parts);
                }
                if ($cells) $rows[] = $cells;
            }
            if ($rows) $blocks[] = ['type' => 'table', 'rows' => $rows];
        } elseif ($n->localName === 'sdt') {
            foreach ($n->childNodes as $c) { if ($c instanceof DOMElement && $c->localName === 'sdtContent') docpdf_collect($c, $blocks); }
        }
    }
}
/** Reads the paragraphs of a plain .docx. Returns null (+ message) when the file cannot be reproduced completely. */
function docpdf_docx_blocks(string $src, ?string &$err): ?array {
    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) { $err = 'The PHP zip / dom extensions are not available for the built-in converter.'; return null; }
    $z = new ZipArchive();
    if ($z->open($src) !== true) { $err = 'The Word file could not be opened (it may be damaged).'; return null; }
    $xml = $z->getFromName('word/document.xml');
    $z->close();
    if ($xml === false || $xml === '' || strlen($xml) > 30000000) { $err = 'The Word file has no readable text or is too large for the built-in converter.'; return null; }
    if (preg_match('/<w:drawing|<w:pict|<w:object|<m:oMath|<w:footnoteReference|<w:endnoteReference|<w:ins\b|<w:del\b|<w:txbxContent/', $xml)) {
        $err = 'The document contains images, equations, notes, text boxes or tracked changes that the built-in converter cannot reproduce.'; return null;
    }
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) { $err = 'The Word document text could not be read.'; return null; }
    $body = $dom->getElementsByTagNameNS(DOCPDF_NS, 'body')->item(0);
    if (!$body) { $err = 'The Word document has no body.'; return null; }
    $blocks = [];
    docpdf_collect($body, $blocks);
    $chars = 0;
    foreach ($blocks as $b) {
        $t = $b['type'] === 'table' ? implode(' ', array_map(function ($r) { return implode(' ', $r); }, $b['rows'])) : (string)($b['text'] ?? '');
        $chars += strlen($t);
        if (preg_match('/[^\x00-\x{024F}\x{2010}-\x{2027}\x{2030}-\x{203A}\x{20AC}\x{2122}]/u', $t)) { $err = 'The document uses special characters or symbols (for example Greek letters or mathematical signs) that the built-in converter cannot display.'; return null; }
    }
    if ($chars < 20) { $err = 'The Word document contains no text.'; return null; }
    if ($chars > 6000000) { $err = 'The document is too long for the built-in converter.'; return null; }
    return $blocks;
}
/** Lays the blocks out on A4 pages with standard fonts (re-uses the helpers of the Table of Contents writer). */
function docpdf_text_pdf(array $blocks, string $heading, string $sub): string {
    $W = 595.28; $H = 841.89; $ML = 62.0; $MR = 62.0; $MT = 60.0; $MB = 64.0; $CW = $W - $ML - $MR;
    $gray = [0.4, 0.43, 0.47]; $ink = [0.08, 0.08, 0.08];
    $pages = [[]]; $y = $MT;
    $text = function (float $x, float $yy, string $s, string $f, float $size, array $col) use (&$pages, $H) {
        $pages[count($pages) - 1][] = 'BT /' . $f . ' ' . toc_f($size) . ' Tf ' . toc_c($col) . ' rg ' . toc_f($x) . ' ' . toc_f($H - $yy) . ' Td (' . toc_esc($s) . ') Tj ET';
    };
    $ensure = function (float $h) use (&$pages, &$y, $H, $MB, $MT) { if ($y + $h > $H - $MB) { $pages[] = []; $y = $MT; } };
    $para = function (string $t, float $size, bool $bold, float $indent, float $lead, float $before) use (&$y, $text, $ensure, $ML, $CW, $ink) {
        $y += $before;
        foreach (explode("\n", toc_cp($t)) as $seg) {
            foreach (toc_wrap($seg, $size, $bold, $CW - $indent) as $ln) { $ensure($lead); $text($ML + $indent, $y + $size, $ln, $bold ? 'F2' : 'F1', $size, $ink); $y += $lead; }
        }
    };
    foreach (toc_wrap(toc_cp($heading), 15, true, $CW) as $ln) { $text($ML, $y + 15, $ln, 'F2', 15, $ink); $y += 19; }
    $text($ML, $y + 9, toc_cp($sub), 'F1', 9, $gray); $y += 26;
    foreach ($blocks as $b) {
        switch ($b['type']) {
            case 'gap': $y += 5; break;
            case 'h1': $para($b['text'], 14, true, 0, 18, 10); break;
            case 'h2': $para($b['text'], 12.5, true, 0, 16, 8); break;
            case 'h3': $para($b['text'], 11, true, 0, 15, 6); break;
            case 'li': $para("\xE2\x80\xA2  " . $b['text'], 10.5, false, 14, 14, 2); break;
            case 'table':
                foreach ($b['rows'] as $row) { $para(implode('   |   ', $row), 9.5, false, 0, 12.5, 2); $y += 2; }
                $y += 4; break;
            default: $para($b['text'], 10.5, !empty($b['bold']), 0, 14.2, 4);
        }
    }
    $tot = count($pages);
    foreach ($pages as $i => $pc) {
        $s = 'Page ' . ($i + 1) . ' of ' . $tot;
        $pages[$i][] = '0.600 0.620 0.650 RG 0.60 w ' . toc_f($ML) . ' ' . toc_f($MB - 10) . ' m ' . toc_f($W - $MR) . ' ' . toc_f($MB - 10) . ' l S';
        $pages[$i][] = 'BT /F1 8 Tf 0.400 0.430 0.470 rg ' . toc_f($ML) . ' ' . toc_f($MB - 26) . ' Td (' . toc_esc(toc_cp($sub)) . ') Tj ET';
        $pages[$i][] = 'BT /F1 8 Tf 0.400 0.430 0.470 rg ' . toc_f($W - $MR - toc_tw($s, 8)) . ' ' . toc_f($MB - 26) . ' Td (' . toc_esc($s) . ') Tj ET';
    }
    $objs = [1 => '', 2 => '']; $n = 2;
    $add = function (string $b) use (&$objs, &$n) { $objs[++$n] = $b; return $n; };
    $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
    $kids = [];
    foreach ($pages as $pc) {
        $body = implode("\n", $pc);
        $cid = $add('<< /Length ' . strlen($body) . " >>\nstream\n" . $body . "\nendstream");
        $kids[] = $add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . toc_f($W) . ' ' . toc_f($H) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $cid . ' 0 R >>') . ' 0 R';
    }
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $info = $add('<< /Title (' . toc_esc(toc_cp($heading)) . ') /Producer (Journal system) >>');
    $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offs = [];
    foreach ($objs as $i => $o) { $offs[$i] = strlen($out); $out .= $i . " 0 obj\n" . $o . "\nendobj\n"; }
    $xr = strlen($out);
    $out .= "xref\n0 " . ($n + 1) . "\n0000000000 65535 f \n";
    foreach ($offs as $o) $out .= sprintf('%010d 00000 n ', $o) . "\n";
    return $out . "trailer\n<< /Size " . ($n + 1) . ' /Root 1 0 R /Info ' . $info . " 0 R >>\nstartxref\n" . $xr . "\n%%EOF\n";
}
/** Word (.doc / .docx) -> PDF bytes, or null with the reason. */
function docpdf_convert(string $src, string $ext, string $heading, string $sub, ?string &$err): ?string {
    $err = null; $why = [];
    $e1 = null; $pdf = docpdf_office_convert($src, $ext, $e1);
    if ($pdf !== null) return $pdf;
    $why[] = $e1;
    if ($ext === 'docx') {
        $e2 = null; $blocks = docpdf_docx_blocks($src, $e2);
        if ($blocks !== null) { $out = docpdf_text_pdf($blocks, $heading, $sub); if (docpdf_valid_pdf($out)) return $out; $e2 = 'The generated PDF was not valid.'; }
        $why[] = $e2;
    } else $why[] = 'Old .doc files need LibreOffice on the server; ask the author for a .docx or PDF.';
    $err = implode(' ', array_filter($why, 'nonempty'));
    return null;
}
