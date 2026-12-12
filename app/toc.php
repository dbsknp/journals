<?php
// Table of Contents PDF for one Volume / Issue. Pure PHP (PDF 1.4, standard Helvetica fonts), no libraries needed.
// The PDF is generated from the live database every time, so it always lists the articles that are published in the issue right now.

const TOC_W_REG = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
const TOC_W_BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

/** UTF-8 text -> Windows-1252 bytes (what the standard PDF fonts expect). Characters the font cannot show are dropped. */
function toc_cp(string $s): string {
    $s = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    if (function_exists('iconv')) { $t = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s); if ($t !== false) return $t; }
    $s = strtr($s, ["\xE2\x80\x93" => '-', "\xE2\x80\x94" => '-', "\xE2\x80\x98" => "'", "\xE2\x80\x99" => "'", "\xE2\x80\x9C" => '"', "\xE2\x80\x9D" => '"', "\xE2\x80\xA6" => '...']);
    return preg_replace('/[^\x20-\x7E]/', '', $s) ?? '';
}
function toc_tw(string $s, float $size, bool $bold = false): float {
    $t = $bold ? TOC_W_BOLD : TOC_W_REG; $n = 0;
    for ($i = 0, $l = strlen($s); $i < $l; $i++) { $o = ord($s[$i]); $n += ($o >= 32 && $o <= 126) ? $t[$o - 32] : 556; }
    return $n * $size / 1000.0;
}
function toc_wrap(string $s, float $size, bool $bold, float $maxw): array {
    $lines = []; $cur = '';
    foreach (preg_split('/\s+/', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
        while (toc_tw($w, $size, $bold) > $maxw && strlen($w) > 1) {   // an over-long single word is cut to fit
            $k = strlen($w);
            while ($k > 1 && toc_tw(substr($w, 0, $k), $size, $bold) > $maxw) $k--;
            if ($cur !== '') { $lines[] = $cur; $cur = ''; }
            $lines[] = substr($w, 0, $k); $w = (string)substr($w, $k);
        }
        $t = $cur !== '' ? $cur . ' ' . $w : $w;
        if ($cur !== '' && toc_tw($t, $size, $bold) > $maxw) { $lines[] = $cur; $cur = $w; } else $cur = $t;
    }
    if ($cur !== '') $lines[] = $cur;
    return $lines ?: [''];
}
function toc_esc(string $s): string { return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s); }
function toc_f(float $v): string { return sprintf('%.2F', $v); }
function toc_c(array $c): string { return sprintf('%.3F %.3F %.3F', $c[0], $c[1], $c[2]); }
function toc_hex(string $h): array {
    if (!preg_match('/^#?([0-9a-fA-F]{6})$/', trim($h), $m)) return [0.17, 0.33, 0.21];
    return [hexdec(substr($m[1], 0, 2)) / 255, hexdec(substr($m[1], 2, 2)) / 255, hexdec(substr($m[1], 4, 2)) / 255];
}
/** The journal logo as a JPEG for the PDF header (JPEG is embedded as is; PNG / GIF / WEBP are converted with GD when available). */
function toc_logo(): ?array {
    $f = trim((string)setting('journal_logo'));
    if ($f === '') return null;
    $p = APP_ROOT . '/uploads/images/' . basename($f);
    if (!is_file($p) || filesize($p) > 6000000) return null;
    $info = @getimagesize($p);
    if (!$info || $info[0] < 1 || $info[1] < 1) return null;
    $data = (string)@file_get_contents($p);
    if ($info[2] === IMAGETYPE_JPEG && in_array((int)($info['channels'] ?? 3), [1, 3], true)) return ['w' => (int)$info[0], 'h' => (int)$info[1], 'cs' => ((int)($info['channels'] ?? 3) === 1 ? 'DeviceGray' : 'DeviceRGB'), 'data' => $data];
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) return null;
    $im = @imagecreatefromstring($data);
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im);
    $nw = min($w, 700); $nh = max(1, (int)round($h * $nw / $w));
    $bg = imagecreatetruecolor($nw, $nh);
    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
    imagecopyresampled($bg, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start(); imagejpeg($bg, null, 90); $jpg = (string)ob_get_clean();
    return $jpg !== '' ? ['w' => $nw, 'h' => $nh, 'cs' => 'DeviceRGB', 'data' => $jpg] : null;
}
/** Everything the PDF shows, taken from the settings and from the articles that are published in the issue. */
function toc_data(array $issue): array {
    $meta = [];
    $issn = array_filter(['ISSN (Print): ' . trim((string)setting('issn_print')) => trim((string)setting('issn_print')), 'E-ISSN: ' . trim((string)setting('issn_online')) => trim((string)setting('issn_online'))], 'nonempty');
    if ($issn) $meta[] = implode('  |  ', array_keys($issn));
    $meta[] = 'Website: ' . url('');
    $entries = [];
    foreach (issue_articles((int)$issue['id']) as $a) {
        $entries[] = ['title' => toc_cp((string)$a['title']), 'authors' => toc_cp(authors_line($a['authors'])), 'pages' => toc_cp(pages_label($a))];
    }
    return ['name' => toc_cp((string)setting('journal_name', 'Journal')), 'meta' => array_map('toc_cp', $meta), 'accent' => toc_hex((string)theme_color('header_bg_color', '#2B5336')),
        'volline' => toc_cp('Volume ' . $issue['volume'] . ', Issue ' . $issue['issue_number'] . ' (' . $issue['pub_year'] . ')'), 'subtitle' => toc_cp((string)$issue['title']),
        'entries' => $entries, 'short' => toc_cp(journal_abbrev()), 'site' => toc_cp(url('')), 'logo' => toc_logo()];
}
/** Draws everything and returns the PDF file content. */
function toc_build(array $d): string {
    $W = 595.28; $H = 841.89; $ML = 56.0; $MR = 56.0; $MT = 48.0; $MB = 62.0; $CW = $W - $ML - $MR;
    $acc = $d['accent']; $gray = [0.33, 0.36, 0.40]; $ink = [0.1, 0.1, 0.1]; $lineC = [0.6, 0.62, 0.65];
    $pages = [[]]; $y = $MT;
    $text = function (float $x, float $yy, string $s, string $f, float $size, array $col) use (&$pages, $H) {
        $pages[count($pages) - 1][] = 'BT /' . $f . ' ' . toc_f($size) . ' Tf ' . toc_c($col) . ' rg ' . toc_f($x) . ' ' . toc_f($H - $yy) . ' Td (' . toc_esc($s) . ') Tj ET';
    };
    $rule = function (float $x1, float $yy, float $x2, float $w, array $col) use (&$pages, $H) {
        $pages[count($pages) - 1][] = toc_f($w) . ' w ' . toc_c($col) . ' RG ' . toc_f($x1) . ' ' . toc_f($H - $yy) . ' m ' . toc_f($x2) . ' ' . toc_f($H - $yy) . ' l S';
    };
    $ctext = function (float $yy, string $s, string $f, float $size, array $col) use ($text, $W) { $text(($W - toc_tw($s, $size, $f === 'F2')) / 2, $yy, $s, $f, $size, $col); };
    // ----- journal header: logo, complete journal name, ISSN, website
    $x0 = $ML; $hb = $y; $logo = $d['logo'];
    if ($logo) {
        $lw = (float)$logo['w']; $lh = (float)$logo['h']; $k = min(46.0 / $lh, 130.0 / $lw); $lw *= $k; $lh *= $k;
        $pages[0][] = 'q ' . toc_f($lw) . ' 0 0 ' . toc_f($lh) . ' ' . toc_f($ML) . ' ' . toc_f($H - $y - $lh) . ' cm /Im1 Do Q';
        $x0 = $ML + $lw + 14; $hb = $y + $lh;
    }
    $ty = $y + 13;
    foreach (toc_wrap($d['name'], 15, true, $W - $MR - $x0) as $ln) { $text($x0, $ty, $ln, 'F2', 15, $acc); $ty += 18; }
    $ty -= 4;
    foreach ($d['meta'] as $ln) { $text($x0, $ty + 9, $ln, 'F1', 9.5, $gray); $ty += 13; }
    $y = max($hb, $ty) + 10; $rule($ML, $y, $W - $MR, 1.6, $acc); $y += 34;
    $ctext($y, 'TABLE OF CONTENTS', 'F2', 20, $ink); $y += 12;
    $rule($W / 2 - 45, $y, $W / 2 + 45, 1.2, $acc); $y += 24;
    $ctext($y, $d['volline'], 'F2', 12, $ink); $y += 16;
    if ($d['subtitle'] !== '') { $ctext($y, $d['subtitle'], 'F3', 10, $gray); $y += 14; }
    $y += 12;
    $text($ML, $y, 'TITLE AND AUTHORS', 'F2', 8, $gray); $text($W - $MR - toc_tw('PAGE', 8, true), $y, 'PAGE', 'F2', 8, $gray); $y += 6; $rule($ML, $y, $W - $MR, 0.6, $lineC); $y += 16;
    $tcol = $CW - 52;
    if (!$d['entries']) $text($ML, $y + 10, 'No published articles in this issue yet.', 'F3', 10.5, $gray);
    foreach ($d['entries'] as $e) {
        $tl = toc_wrap($e['title'], 10.5, true, $tcol); $al = $e['authors'] !== '' ? toc_wrap($e['authors'], 9, false, $tcol) : [];
        $h = count($tl) * 13.5 + count($al) * 11.5 + ($al ? 3 : 0) + 13;
        if ($y + $h > $H - $MB) {   // next page with a small running header
            $pages[] = [];
            $text($ML, $MT, $d['short'], 'F2', 8.5, $gray); $s = $d['volline'] . ' - Table of Contents'; $text($W - $MR - toc_tw($s, 8.5), $MT, $s, 'F1', 8.5, $gray);
            $rule($ML, $MT + 6, $W - $MR, 0.6, $lineC); $y = $MT + 28;
        }
        $base = $y;
        foreach ($tl as $ln) { $text($ML, $y + 9, $ln, 'F2', 10.5, [0.08, 0.08, 0.08]); $y += 13.5; }
        if ($e['pages'] !== '') {   // page numbers aligned on the right, dotted leader after a one-line title
            $px = $W - $MR - toc_tw($e['pages'], 10.5); $text($px, $base + 9, $e['pages'], 'F1', 10.5, [0.08, 0.08, 0.08]);
            if (count($tl) === 1) {
                $gx0 = $ML + toc_tw($tl[0], 10.5, true) + 6; $gx1 = $px - 6; $unit = toc_tw('. ', 10.5);
                if ($gx1 - $gx0 > $unit * 2) { $kk = (int)floor(($gx1 - $gx0) / $unit); $text($gx1 - $kk * $unit, $base + 9, str_repeat('. ', $kk), 'F1', 10.5, [0.55, 0.57, 0.6]); }
            }
        }
        if ($al) $y += 3;
        foreach ($al as $ln) { $text($ML, $y + 8, $ln, 'F3', 9, [0.3, 0.33, 0.38]); $y += 11.5; }
        $y += 13;
    }
    // ----- footer with page numbers
    $tot = count($pages);
    foreach ($pages as $i => $pc) {
        $s = 'Page ' . ($i + 1) . ' of ' . $tot; $f = $d['short'] . ($d['site'] !== '' ? '  |  ' . $d['site'] : '');
        $pages[$i][] = '0.600 0.620 0.650 RG 0.60 w ' . toc_f($ML) . ' ' . toc_f($MB - 10) . ' m ' . toc_f($W - $MR) . ' ' . toc_f($MB - 10) . ' l S';
        $pages[$i][] = 'BT /F1 8 Tf 0.330 0.360 0.400 rg ' . toc_f($ML) . ' ' . toc_f($MB - 26) . ' Td (' . toc_esc($f) . ') Tj ET';
        $pages[$i][] = 'BT /F1 8 Tf 0.330 0.360 0.400 rg ' . toc_f($W - $MR - toc_tw($s, 8)) . ' ' . toc_f($MB - 26) . ' Td (' . toc_esc($s) . ') Tj ET';
    }
    // ----- PDF structure
    $objs = [1 => '', 2 => '']; $n = 2;
    $add = function (string $b) use (&$objs, &$n) { $objs[++$n] = $b; return $n; };
    $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
    $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>');
    $res = '/Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >>';
    if ($logo) { $oid = $add('<< /Type /XObject /Subtype /Image /Width ' . (int)$logo['w'] . ' /Height ' . (int)$logo['h'] . ' /ColorSpace /' . $logo['cs'] . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logo['data']) . " >>\nstream\n" . $logo['data'] . "\nendstream"); $res .= ' /XObject << /Im1 ' . $oid . ' 0 R >>'; }
    $kids = [];
    foreach ($pages as $pc) {
        $body = implode("\n", $pc);
        $cid = $add('<< /Length ' . strlen($body) . " >>\nstream\n" . $body . "\nendstream");
        $kids[] = $add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . toc_f($W) . ' ' . toc_f($H) . '] /Resources << ' . $res . ' >> /Contents ' . $cid . ' 0 R >>') . ' 0 R';
    }
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $info = $add('<< /Title (' . toc_esc($d['volline'] . ' Table of Contents') . ') /Producer (Journal system) >>');
    $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offs = [];
    foreach ($objs as $i => $o) { $offs[$i] = strlen($out); $out .= $i . " 0 obj\n" . $o . "\nendobj\n"; }
    $xr = strlen($out);
    $out .= "xref\n0 " . ($n + 1) . "\n0000000000 65535 f \n";
    foreach ($offs as $o) $out .= sprintf('%010d 00000 n ', $o) . "\n";
    return $out . "trailer\n<< /Size " . ($n + 1) . ' /Root 1 0 R /Info ' . $info . " 0 R >>\nstartxref\n" . $xr . "\n%%EOF\n";
}
/** Sends the PDF of an issue to the browser: inline (preview) or as a download. Called by the admin module. */
function toc_send(array $issue, bool $download): void {
    $pdf = toc_build(toc_data($issue));
    $name = 'Table-of-Contents-Vol-' . preg_replace('/[^A-Za-z0-9]+/', '', (string)$issue['volume']) . '-Issue-' . preg_replace('/[^A-Za-z0-9]+/', '', (string)$issue['issue_number']) . '-' . (int)$issue['pub_year'] . '.pdf';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf));
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
    header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    echo $pdf; exit;
}
