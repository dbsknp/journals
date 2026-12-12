<?php
function mail_clean(string $s): string { return trim(str_replace(["\r", "\n", '<', '>'], '', $s)); }

/** Build the message body: plain text, or multipart/alternative (text + HTML). Returns [content-type header value, body]. */
function mime_build(string $text, ?string $html, array $atts = []): array {
    if ($html === null) { $ct = 'text/plain; charset=UTF-8'; $body = chunk_split(base64_encode($text)); }
    else {
        $b = 'jms_' . bin2hex(random_bytes(8));
        $body = '--' . $b . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
              . '--' . $b . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
              . '--' . $b . "--\r\n";
        $ct = 'multipart/alternative; boundary="' . $b . '"';
    }
    if (!$atts) return [$ct, $body];
    // real attachments (multipart/mixed): each file is base64 encoded inside the message
    $m = 'jms_' . bin2hex(random_bytes(8));
    $out = '--' . $m . "\r\n" . ($html === null ? "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" : 'Content-Type: ' . $ct . "\r\n\r\n") . $body . "\r\n";
    foreach ($atts as $at) {
        $data = is_file((string)($at['path'] ?? '')) ? @file_get_contents($at['path']) : false;
        if ($data === false) continue;
        $n = preg_replace('/[^A-Za-z0-9._\- ]/', '_', (string)($at['name'] ?? 'attachment'));
        $out .= '--' . $m . "\r\nContent-Type: " . ($at['type'] ?? 'application/octet-stream') . '; name="' . $n . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $n . "\"\r\n\r\n" . chunk_split(base64_encode($data)) . "\r\n";
    }
    return ['multipart/mixed; boundary="' . $m . '"', $out . '--' . $m . "--\r\n"];
}

function send_mail(string $to, string $subject, string $body, &$err = null, ?string $html = null, ?string $replyTo = null, array $attachments = []): bool {
    $to = mail_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = 'Invalid recipient address.'; return false; }
    $from = mail_clean(setting('smtp_from_email') ?: setting('journal_email') ?: 'noreply@localhost');
    $name = mail_clean(setting('smtp_from_name') ?: setting('journal_name') ?: 'Journal');
    if (setting('smtp_enabled') === '1' && setting('smtp_host') !== '') return smtp_send($to, $subject, $body, $from, $name, $err, $html, $replyTo, $attachments);
    [$ct, $mime] = mime_build($body, $html, $attachments);
    $rt = ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) ? "\r\nReply-To: " . mail_clean($replyTo) : '';
    $h = 'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>' . $rt . "\r\nMIME-Version: 1.0\r\nContent-Type: " . $ct . ($html === null && !$attachments ? "\r\nContent-Transfer-Encoding: base64" : '');
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $mime, $h);
    if (!$ok) $err = 'PHP mail() failed. Configure SMTP in Email Settings.';
    return $ok;
}
function smtp_send(string $to, string $subject, string $body, string $from, string $fromName, &$err, ?string $html = null, ?string $replyTo = null, array $attachments = []): bool {
    $host = setting('smtp_host'); $port = (int)setting('smtp_port', '587'); $enc = setting('smtp_encryption', 'tls');
    $fp = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port, $en, $es, 15);
    if (!$fp) { $err = 'SMTP connection failed: ' . $es; return false; }
    stream_set_timeout($fp, 15);
    $rd = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
    $cmd = function (string $c, string $ok) use ($fp, $rd, &$err) {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        $r = $rd();
        if (!in_array(substr($r, 0, 3), explode(',', $ok), true)) { $err = 'SMTP error: ' . trim($r); return false; }
        return true;
    };
    $dom = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
    $okAll = $cmd('', '220') && $cmd('EHLO ' . $dom, '250');
    if ($okAll && $enc === 'tls') {
        $okAll = $cmd('STARTTLS', '220') && @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) && $cmd('EHLO ' . $dom, '250');
        if (!$okAll && !$err) $err = 'STARTTLS negotiation failed.';
    }
    if ($okAll && setting('smtp_user') !== '') {
        $okAll = $cmd('AUTH LOGIN', '334') && $cmd(base64_encode(setting('smtp_user')), '334') && $cmd(base64_encode(setting('smtp_pass')), '235');
    }
    $okAll = $okAll && $cmd('MAIL FROM:<' . $from . '>', '250') && $cmd('RCPT TO:<' . $to . '>', '250,251') && $cmd('DATA', '354');
    if ($okAll) {
        [$ct, $mime] = mime_build($body, $html, $attachments);
        $msg = "Date: " . date('r') . "\r\nFrom: =?UTF-8?B?" . base64_encode($fromName) . "?= <$from>\r\nTo: <$to>\r\n" . (($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) ? 'Reply-To: <' . mail_clean($replyTo) . ">\r\n" : '') . "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: " . $ct . ($html === null && !$attachments ? "\r\nContent-Transfer-Encoding: base64" : '') . "\r\n\r\n" . $mime;
        fwrite($fp, preg_replace('/^\./m', '..', $msg) . "\r\n.\r\n");
        $okAll = $cmd('', '250');
    }
    @fwrite($fp, "QUIT\r\n"); fclose($fp);
    return $okAll;
}

// ---------- article code (unique id taken from the PDF file name:  IJSSSR-0818_p_50-59.pdf -> IJSSSR-0818) ----------
function article_code_from_name(string $fileName): string {
    $base = pathinfo(trim($fileName), PATHINFO_FILENAME);
    if (preg_match('/^(.+?)_p[_\-]?\d/i', $base, $m)) return mb_substr(trim($m[1], " _-"), 0, 60);   // IJSSSR-0818_p_50-59 -> IJSSSR-0818
    if (preg_match('/^([A-Za-z]+[-_]\d+)/', $base, $m)) return mb_substr($m[1], 0, 60);               // IJSSSR-0254_137_143 / IJSSSR-0651_ p_146-168
    return '';                                                                                      // no recognisable code: type it in the article form
}


// ---------- publication certificate card + "Explore Our Journals" (shared by all designed emails) ----------
function mail_journal_list(): array {
    return [
        ['International Journal of Science and Social Science Research (IJSSSR)', '2583-7877', 'https://www.ijsssr.com/index.php/j', 'editors@ijsssr.com'],
        ['International Journal of Educational Innovations and Research (IJEIR)', '3049-4052', 'https://ijeir.shimej.com/index.php/ijeir', 'admin@shimej.com'],
        ['International Journal of Science and Engineering Science Research (IJSESR)', '3049-2793', 'https://ijsesr.shimej.com/index.php/ijsesr', 'editor@shimej.com'],
    ];
}
function mail_journals_html(): string {
    $o = '<tr><td style="padding:8px 28px 22px;border-top:1px solid #e6e9ee"><div style="font-family:Georgia,serif;font-size:17px;font-weight:bold;color:#14365d;margin:18px 0 10px">Explore Our Journals</div>';
    foreach (mail_journal_list() as $j) {
        $o .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 10px;border:1px solid #e6e9ee;border-left:4px solid #14365d;border-radius:6px;border-collapse:separate"><tr><td style="padding:10px 14px;font-size:13px;line-height:1.7;color:#1d2733">'
          . '<strong style="font-size:14px;color:#14365d">' . e($j[0]) . '</strong><br>'
          . 'ISSN: ' . e($j[1]) . '<br>Website: <a href="' . e($j[2]) . '" style="color:#1f5a96;text-decoration:none">' . e($j[2]) . '</a><br>'
          . 'Submission: <a href="mailto:' . e($j[3]) . '" style="color:#1f5a96;text-decoration:none">' . e($j[3]) . '</a></td></tr></table>';
    }
    return $o . '</td></tr>';
}
function mail_journals_text(): string {
    $t = "\n--------------------------------\nExplore Our Journals\n\n";
    foreach (mail_journal_list() as $j) $t .= $j[0] . "\nISSN: " . $j[1] . "\nWebsite: " . $j[2] . "\nSubmission: " . $j[3] . "\n\n";
    return $t;
}
/** QR image address for a link (external QR service; the plain link is always shown next to it). */
function certificate_qr_src(string $link): string { return 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=0&data=' . rawurlencode($link); }
/** Responsive Publication Certificate card. Uses the Certificate No. / Paper ID saved with the article and the saved generator URL. */
function certificate_card_html(array $a): string {
    $no = trim((string)($a['certificate_no'] ?? '')); $pid = trim((string)($a['paper_id'] ?? ''));
    $link = article_url($a); $gen = certificate_generator_link($a);
    $mono = 'font-family:Consolas,Menlo,monospace;font-size:15px;color:#14365d;font-weight:bold';
    $cell = function ($label, $val) { return '<tr><td style="padding:8px 0;border-bottom:1px solid #eadfb8;font-size:12px;letter-spacing:.5px;text-transform:uppercase;color:#7a6a2e;width:38%;vertical-align:top">' . $label . '</td><td style="padding:8px 0;border-bottom:1px solid #eadfb8;vertical-align:top">' . $val . '</td></tr>'; };
    $o = '<tr><td style="padding:6px 28px 8px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:2px solid #d9b44a;border-radius:8px;border-collapse:separate;background:#fffdf6">'
       . '<tr><td style="padding:16px 18px 4px"><div style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#7a6a2e">Publication Certificate</div>'
       . '<div style="font-family:Georgia,serif;font-size:18px;font-weight:bold;color:#14365d;margin-top:4px">Your publication certificate details</div></td></tr>'
       . '<tr><td style="padding:6px 18px 4px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
       . $cell('Certificate No.', '<span style="' . $mono . '">' . ($no !== '' ? e($no) : '<span style="color:#6b7785;font-weight:normal">To be issued</span>') . '</span>')
       . $cell('Paper ID / Unique ID', '<span style="' . $mono . '">' . ($pid !== '' ? e($pid) : '<span style="color:#6b7785;font-weight:normal">To be issued</span>') . '</span>')
       . $cell('QR Link', '<a href="' . e($link) . '" style="color:#1f5a96;font-size:13px;word-break:break-all;text-decoration:none">' . e($link) . '</a>')
       . '</table></td></tr>'
       . '<tr><td style="padding:10px 18px 4px"><table role="presentation" cellpadding="0" cellspacing="0"><tr>'
       . '<td style="padding-right:14px;vertical-align:middle"><a href="' . e($link) . '"><img src="' . e(certificate_qr_src($link)) . '" width="96" height="96" alt="QR code of the article link" style="display:block;border:1px solid #eadfb8;background:#ffffff;padding:4px"></a></td>'
       . '<td style="vertical-align:middle;font-size:12px;line-height:1.5;color:#6b7785">Scan the QR code to open your published article.</td></tr></table></td></tr>'
       . '<tr><td style="padding:10px 18px 18px">' . ($gen !== '' ? '<a href="' . e($gen) . '" style="display:inline-block;background:#14365d;color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;padding:12px 22px;border-radius:6px">Generate Certificate</a>' : '<span style="font-size:12px;color:#6b7785">The certificate generator link is not configured yet.</span>') . '</td></tr>'
       . '</table></td></tr>';
    return $o;
}
function certificate_card_text(array $a): string {
    $no = trim((string)($a['certificate_no'] ?? '')); $pid = trim((string)($a['paper_id'] ?? '')); $gen = certificate_generator_link($a);
    return "\nPublication Certificate\nCertificate No.: " . ($no !== '' ? $no : 'To be issued') . "\nPaper ID / Unique ID: " . ($pid !== '' ? $pid : 'To be issued') . "\nQR Link: " . article_url($a) . "\n" . ($gen !== '' ? "Generate Certificate: $gen\n" : '');
}

// ---------- "your article is published" email ----------
function author_mail_html(array $a, array $au): array {
    $jn = setting('journal_name'); $abbr = journal_abbrev();
    $hdr = theme_color('header_bg_color', '#2B5336'); $accent = '#c2570c';
    $code = trim((string)($a['article_code'] ?? '')) ?: ('ID ' . (int)$a['id']);
    $where = article_has_issue($a) ? 'Volume ' . $a['i_volume'] . ', Issue ' . $a['i_number'] : 'In press';
    $link = article_url($a); $pdf = pdf_url($a); $doi = article_doi_url($a);
    $pubd = fmt_date(article_pubdate($a));
    $dear = trim($au['full_name']);
    $row = function ($label, $valHtml) { return '<tr><td style="padding:9px 14px;border-bottom:1px solid #e6e9ee;color:#6b7785;font-size:13px;width:34%;vertical-align:top">' . $label . '</td><td style="padding:9px 14px;border-bottom:1px solid #e6e9ee;color:#1d2733;font-size:14px;vertical-align:top">' . $valHtml . '</td></tr>'; };
    $rows = $row('Article title', '<strong>' . e($a['title']) . '</strong>')
          . $row('Journal', e($jn) . (setting('issn_online') || setting('issn_print') ? '<br><span style="color:#6b7785;font-size:12px">ISSN ' . e(setting('issn_print') ?: setting('issn_online')) . '</span>' : ''))
          . $row('Volume / Issue', e($where))
          . $row('Article ID', '<span style="font-family:Consolas,Menlo,monospace;background:#f1f5f9;padding:2px 8px;border-radius:4px">' . e($code) . '</span>');
    if ($doi) $rows .= $row('DOI', '<a href="' . e($doi) . '" style="color:#1f5a96;text-decoration:none">' . e($doi) . '</a>');
    if (pages_label($a) !== '') $rows .= $row('Pages', e(pages_label($a)));
    if ($pubd !== '') $rows .= $row('Published on', e($pubd));
    $btn = function ($href, $label, $bg) { return '<a href="' . e($href) . '" style="display:inline-block;background:' . $bg . ';color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;padding:12px 22px;border-radius:6px;margin:4px 6px 4px 0">' . $label . '</a>'; };
    $buttons = $btn($link, 'View your article', $accent) . ($a['pdf_file'] ? $btn($pdf, 'Open PDF', '#14365d') : '');
    $contact = array_filter([setting('journal_email'), setting('support_contact_phone')]);
    $html = '<!doctype html><html><body style="margin:0;padding:0;background:#eef1f5">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f5;padding:24px 10px"><tr><td align="center">'
      . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;font-family:Segoe UI,Helvetica,Arial,sans-serif">'
      . '<tr><td style="background:' . e($hdr) . ';padding:26px 28px;color:#ffffff"><div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.85">Publication notice</div>'
      . '<div style="font-family:Georgia,serif;font-size:22px;font-weight:bold;margin-top:6px;line-height:1.3">' . e($jn) . '</div></td></tr>'
      . '<tr><td style="height:4px;background:#d9b44a;font-size:0;line-height:0">&nbsp;</td></tr>'
      . '<tr><td style="padding:28px 28px 8px"><div style="font-size:22px;color:#14365d;font-weight:bold;font-family:Georgia,serif">Congratulations, your article is published!</div>'
      . '<p style="font-size:15px;line-height:1.65;color:#1d2733;margin:16px 0 6px">Dear ' . e($dear) . ',</p>'
      . '<p style="font-size:15px;line-height:1.65;color:#1d2733;margin:0 0 18px">We are pleased to inform you that your article has been published in <strong>' . e($abbr) . '</strong> and is now available online. Thank you for choosing our journal.</p></td></tr>'
      . '<tr><td style="padding:0 28px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e9ee;border-radius:8px;border-collapse:separate;overflow:hidden">' . $rows . '</table></td></tr>'
      . '<tr><td style="padding:22px 28px 6px">' . $buttons . '</td></tr>'
      . certificate_card_html($a)
      . '<tr><td style="padding:10px 28px 24px"><p style="font-size:13px;line-height:1.6;color:#6b7785;margin:0">Please quote the Article ID <strong>' . e($code) . '</strong> in any correspondence. You can cite and share your work using the DOI link above. If any detail needs correction, simply reply to this email.</p></td></tr>'
      . mail_journals_html()
      . '<tr><td style="background:#f6f8fa;padding:18px 28px;font-size:12px;line-height:1.6;color:#6b7785;border-top:1px solid #e6e9ee">'
      . '<strong style="color:#1d2733">' . e($jn) . '</strong><br>' . ($contact ? e(implode('  ·  ', $contact)) . '<br>' : '') . '<a href="' . e(url('')) . '" style="color:#1f5a96;text-decoration:none">' . e(url('')) . '</a></td></tr>'
      . '</table></td></tr></table></body></html>';
    $text = "Dear $dear,\n\nCongratulations! Your article has been published in $abbr.\n\nTitle: " . $a['title'] . "\nJournal: $jn\nVolume/Issue: $where\nArticle ID: $code\n"
          . ($doi ? "DOI: $doi\n" : '') . "Article: $link\n" . ($a['pdf_file'] ? "PDF: $pdf\n" : '') . "\nPlease quote the Article ID in any correspondence.\n" . certificate_card_text($a) . mail_journals_text() . "\n$jn\n" . url('') . "\n";
    return [$html, $text];
}
/** Sends the publication email to every author who has an email address. Returns [sentCount, message]. */
/** Splits a free list of e-mail addresses (comma, semicolon, space or new line). Invalid entries are returned in $bad. */
function mail_parse_extra(string $raw, array &$bad = []): array {
    $out = [];
    foreach (preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $x) {
        $x = strtolower(mail_clean($x));
        if (filter_var($x, FILTER_VALIDATE_EMAIL) && strlen($x) <= 190) $out[$x] = $x; else $bad[] = $x;
    }
    return array_values($out);
}
/** Recipient / attachment choices of the publication-email dialog; null when the form did not send them (old behaviour: all authors, no cover). */
function mail_opts_from_post(): ?array {
    if (empty($_POST['mail_opts'])) return null;
    return ['all' => !empty($_POST['mail_all']), 'corr' => !empty($_POST['mail_corr']), 'extra' => mb_substr(trim((string)($_POST['mail_extra'] ?? '')), 0, 2000), 'cover' => (($_POST['attach_cover'] ?? 'no') === 'yes')];
}
/** The journal cover of the article's issue as a real e-mail attachment. Returns null (+ message) when there is none. */
function issue_cover_attachment(array $a, &$err = null): ?array {
    $iid = (int)($a['issue_id'] ?? 0);
    $is = $iid > 0 ? row('SELECT volume, issue_number, cover_image FROM issues WHERE id = ?', [$iid]) : null;
    if (!$is) { $err = 'This article is not assigned to an issue, so there is no journal cover to attach.'; return null; }
    $f = APP_ROOT . '/uploads/images/' . basename((string)$is['cover_image']);
    if (trim((string)$is['cover_image']) === '' || !is_file($f)) { $err = 'No journal cover is uploaded for Volume ' . $is['volume'] . ', Issue ' . $is['issue_number'] . '. Upload it in Journal Cover Management or send without the cover.'; return null; }
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    if (!isset($types[$ext])) { $err = 'The journal cover has an unsupported file type.'; return null; }
    return ['path' => $f, 'type' => $types[$ext], 'name' => 'Journal-Cover-Vol-' . preg_replace('/[^A-Za-z0-9]+/', '', (string)$is['volume']) . '-Issue-' . preg_replace('/[^A-Za-z0-9]+/', '', (string)$is['issue_number']) . '.' . $ext];
}
function notify_authors_published(int $articleId, bool $force = false, ?array $opts = null): array {
    if (!$force && setting('author_email_enabled', '1') === '0') return [0, 'Author emails are switched off in Email Settings.'];
    $a = article_by_slug($articleId . 'a');
    if (!$a) return [0, 'Article is not published yet.'];
    if (!$force && !empty($a['author_mail_sent'])) return [0, 'Email was already sent on ' . $a['author_mail_sent'] . '.'];
    $o = $opts ?: ['all' => true, 'corr' => false, 'extra' => '', 'cover' => false];
    // recipients: all authors and / or the corresponding author(s) and / or additional addresses (no duplicates)
    $rec = [];
    foreach ($a['authors'] as $au) {
        $to = strtolower(trim((string)$au['email']));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) continue;
        if (!empty($o['all']) || (!empty($o['corr']) && !empty($au['is_corresponding']))) { if (!isset($rec[$to])) $rec[$to] = $au; }
    }
    $bad = []; $extra = mail_parse_extra((string)$o['extra'], $bad);
    if ($bad) return [0, 'Invalid additional email address: ' . implode(', ', array_slice($bad, 0, 5)) . '. Nothing was sent.'];
    foreach ($extra as $x) { if (!isset($rec[$x])) $rec[$x] = ['full_name' => 'Author(s)', 'email' => $x, 'is_corresponding' => 0]; }
    if (!$rec) {
        if (empty($o['all']) && empty($o['corr']) && !$extra) return [0, 'Select at least one recipient.'];
        if (empty($o['all']) && !empty($o['corr']) && !$extra) return [0, 'No corresponding author with a valid email address is marked for this article.'];
        return [0, 'No author of this article has a valid email address.'];
    }
    $atts = [];
    if (!empty($o['cover'])) { $cerr = null; $c = issue_cover_attachment($a, $cerr); if (!$c) return [0, (string)$cerr . ' Nothing was sent.']; $atts[] = $c; }
    $sent = 0; $errs = [];
    foreach ($rec as $to => $au) {
        [$html, $text] = author_mail_html($a, $au);
        $err = null;
        if (send_mail($to, 'Your article is published – ' . journal_abbrev() . ($a['i_volume'] ? ', Vol. ' . $a['i_volume'] . ' Issue ' . $a['i_number'] : ''), $text, $err, $html, null, $atts)) $sent++; else $errs[] = $to . ': ' . $err;
    }
    if ($sent > 0) q('UPDATE articles SET author_mail_sent = NOW() WHERE id = ?', [$articleId]);
    log_activity('author_mail', '#' . $articleId . ' sent=' . $sent . ' recipients=' . count($rec) . ($atts ? ' +cover' : ''));
    return [$sent, $sent . ' email(s) sent' . ($atts && $sent ? ' with the journal cover attached' : '') . '.' . ($errs ? ' Problems: ' . implode('; ', $errs) : '')];
}

// ---------- manuscript submission emails (English) ----------
function submission_mail_html(array $s): array {
    $jn = setting('journal_name'); $hdr = theme_color('header_bg_color', '#2B5336');
    $name = trim($s['author_name']); $when = date('j F Y, H:i', strtotime((string)$s['created_at']) ?: time());
    $row = function ($label, $val) { return '<tr><td style="padding:9px 14px;border-bottom:1px solid #e6e9ee;color:#6b7785;font-size:13px;width:34%;vertical-align:top">' . $label . '</td><td style="padding:9px 14px;border-bottom:1px solid #e6e9ee;color:#1d2733;font-size:14px;vertical-align:top">' . $val . '</td></tr>'; };
    $rows = $row('Reference number', '<span style="font-family:Consolas,Menlo,monospace;background:#f1f5f9;padding:2px 8px;border-radius:4px">' . e($s['ref_code']) . '</span>')
          . $row('Article title', '<strong>' . e($s['title']) . '</strong>')
          . $row('Corresponding author', e($name))
          . $row('Institution', e($s['institution'] ?: '—')) . $row('Country', e($s['country'] ?: '—'))
          . ($s['keywords'] ? $row('Keywords', e($s['keywords'])) : '')
          . $row('Manuscript file', e($s['file_name']) . ' <span style="color:#6b7785">(' . e(number_format($s['file_size'] / 1048576, 2)) . ' MB)</span>')
          . $row('Submitted on', e($when));
    $contact = array_filter([setting('submission_email') ?: setting('journal_email'), setting('support_contact_phone')]);
    $html = '<!doctype html><html><body style="margin:0;padding:0;background:#eef1f5"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f5;padding:24px 10px"><tr><td align="center">'
      . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;font-family:Segoe UI,Helvetica,Arial,sans-serif">'
      . '<tr><td style="background:' . e($hdr) . ';padding:26px 28px;color:#ffffff"><div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.85">Submission received</div><div style="font-family:Georgia,serif;font-size:22px;font-weight:bold;margin-top:6px;line-height:1.3">' . e($jn) . '</div></td></tr>'
      . '<tr><td style="height:4px;background:#d9b44a;font-size:0;line-height:0">&nbsp;</td></tr>'
      . '<tr><td style="padding:28px 28px 6px"><p style="font-size:16px;color:#1d2733;margin:0 0 14px">Dear Author ' . e($name) . ',</p>'
      . '<p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">Thank you for choosing <strong>' . e($jn) . '</strong>. You have successfully submitted your article <strong>“' . e($s['title']) . '”</strong>.</p>'
      . '<p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">Your manuscript will now be sent for review. You will soon receive the decision, that is, the <strong>acceptance or rejection</strong> of your article, by email.</p></td></tr>'
      . '<tr><td style="padding:4px 28px 14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff8ec;border:1px solid #f0d29a;border-left:5px solid #c2570c;border-radius:6px"><tr><td style="padding:12px 16px;font-size:14px;line-height:1.6;color:#7a4b00"><strong>Important:</strong> after review, the plagiarism (similarity) of your manuscript must be <strong>below 15%</strong>. Manuscripts with a higher similarity cannot be considered for publication.</td></tr></table></td></tr>'
      . '<tr><td style="padding:0 28px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e9ee;border-radius:8px;border-collapse:separate;overflow:hidden">' . $rows . '</table></td></tr>'
      . '<tr><td style="padding:18px 28px 6px"><p style="font-size:13px;line-height:1.6;color:#6b7785;margin:0">Please quote the reference number <strong>' . e($s['ref_code']) . '</strong> in all correspondence. If any detail above is incorrect, simply reply to this email.</p></td></tr>'
      . '<tr><td style="padding:18px 28px 26px"><p style="font-size:15px;color:#1d2733;margin:0 0 4px">With best regards,</p><p style="font-size:15px;line-height:1.5;color:#1d2733;margin:0"><strong>Editorial Team</strong><br>' . e($jn) . '</p></td></tr>'
      . mail_journals_html()
      . '<tr><td style="background:#f6f8fa;padding:16px 28px;font-size:12px;line-height:1.6;color:#6b7785;border-top:1px solid #e6e9ee">' . ($contact ? e(implode('  ·  ', $contact)) . '<br>' : '') . '<a href="' . e(url('')) . '" style="color:#1f5a96;text-decoration:none">' . e(url('')) . '</a></td></tr>'
      . '</table></td></tr></table></body></html>';
    $text = "Dear Author $name,\n\nThank you for choosing $jn. You have successfully submitted your article \"" . $s['title'] . "\".\n\n"
          . "Your manuscript will now be sent for review. You will soon receive the decision, that is, the acceptance or rejection of your article, by email.\n\n"
          . "IMPORTANT: after review, the plagiarism (similarity) of your manuscript must be below 15%. Manuscripts with a higher similarity cannot be considered for publication.\n\n"
          . "Reference number: " . $s['ref_code'] . "\nCorresponding author: $name\nInstitution: " . ($s['institution'] ?: '-') . "\nCountry: " . ($s['country'] ?: '-') . "\nFile: " . $s['file_name'] . "\nSubmitted on: $when\n\n"
          . "Please quote the reference number in all correspondence.\n\nWith best regards,\nEditorial Team\n$jn\n" . mail_journals_text() . url('') . "\n";
    return [$html, $text];
}
function notify_submission_received(array $s): void {
    [$html, $text] = submission_mail_html($s);
    $err = null; $t = mb_strlen($s['title']) > 110 ? mb_substr($s['title'], 0, 107) . '…' : $s['title'];
    @send_mail($s['email'], 'Your article “' . $t . '” has been submitted – ' . setting('journal_name'), $text, $err, $html, setting('submission_email') ?: setting('journal_email') ?: null);
    $to = setting('submission_notify_email') ?: (setting('submission_email') ?: setting('journal_email'));
    if ($to) {
        $err2 = null;
        @send_mail($to, 'New manuscript submission ' . $s['ref_code'] . ' – ' . $t, "A new manuscript was submitted online.\n\nReference: {$s['ref_code']}\nTitle: {$s['title']}\nAuthor: {$s['author_name']} <{$s['email']}>\nInstitution: " . ($s['institution'] ?: '-') . "\nCountry: " . ($s['country'] ?: '-') . "\nKeywords: " . ($s['keywords'] ?: '-') . "\nFile: {$s['file_name']} (" . number_format($s['file_size'] / 1048576, 2) . " MB)\n\nAbstract:\n" . $s['abstract'] . "\n\nOpen it in Admin > Submissions: " . url('admin/') . '?m=submissions&a=view&id=' . $s['id'] . "\n", $err2, null, $s['email']);
    }
}

// ---------- manuscript status emails (Under review / Accepted) and admin replies ----------
function mail_wrap_html(string $label, string $inner): string {
    $jn = setting('journal_name'); $hdr = theme_color('header_bg_color', '#2B5336');
    $contact = array_filter([setting('submission_email') ?: setting('journal_email'), setting('support_contact_phone')]);
    return '<!doctype html><html><body style="margin:0;padding:0;background:#eef1f5"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f5;padding:24px 10px"><tr><td align="center">'
      . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;font-family:Segoe UI,Helvetica,Arial,sans-serif">'
      . '<tr><td style="background:' . e($hdr) . ';padding:26px 28px;color:#ffffff"><div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.85">' . e($label) . '</div><div style="font-family:Georgia,serif;font-size:22px;font-weight:bold;margin-top:6px;line-height:1.3">' . e($jn) . '</div></td></tr>'
      . '<tr><td style="height:4px;background:#d9b44a;font-size:0;line-height:0">&nbsp;</td></tr>' . $inner . mail_journals_html()
      . '<tr><td style="background:#f6f8fa;padding:16px 28px;font-size:12px;line-height:1.6;color:#6b7785;border-top:1px solid #e6e9ee">' . ($contact ? e(implode('  ·  ', $contact)) . '<br>' : '') . '<a href="' . e(url('')) . '" style="color:#1f5a96;text-decoration:none">' . e(url('')) . '</a></td></tr>'
      . '</table></td></tr></table></body></html>';
}
function mail_btn(string $href, string $label, string $bg = '#c2570c'): string {
    return '<a href="' . e($href) . '" style="display:inline-block;background:' . $bg . ';color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;padding:12px 22px;border-radius:6px;margin:4px 6px 4px 0">' . e($label) . '</a>';
}
function copyright_form_link(): string { $f = setting('copyright_form'); return $f ? upload_url($f, 'templates') : ''; }
/** $kind = 'under_review' | 'accepted'. Returns [subject, html, text]. */
function submission_status_mail(array $s, string $kind): array {
    $jn = setting('journal_name'); $name = trim($s['author_name']); $ref = $s['ref_code'] ?: ('#' . $s['id']);
    $se = setting('submission_email') ?: setting('journal_email');
    $p = function ($t) { return '<p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">' . $t . '</p>'; };
    $refBox = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e9ee;border-radius:8px;border-collapse:separate;margin:6px 0 14px"><tr><td style="padding:9px 14px;color:#6b7785;font-size:13px;width:34%">Reference number</td><td style="padding:9px 14px;font-size:14px;color:#1d2733"><strong>' . e($ref) . '</strong></td></tr><tr><td style="padding:9px 14px;color:#6b7785;font-size:13px;border-top:1px solid #e6e9ee">Article title</td><td style="padding:9px 14px;font-size:14px;color:#1d2733;border-top:1px solid #e6e9ee"><strong>' . e($s['title']) . '</strong></td></tr></table>';
    if ($kind === 'under_review') {
        $subject = 'Your manuscript has been sent for review – ' . $ref;
        $inner = '<tr><td style="padding:28px 28px 20px">' . $p('Dear Author ' . e($name) . ',')
          . $p('We are pleased to inform you that your manuscript <strong>“' . e($s['title']) . '”</strong> has been sent for peer review at <strong>' . e($jn) . '</strong>.')
          . $refBox . $p('You will receive the review decision by email as soon as the process is complete. No action is needed from you at this stage. Please quote the reference number <strong>' . e($ref) . '</strong> in any correspondence.')
          . $p('With best regards,<br><strong>Editorial Team</strong><br>' . e($jn)) . '</td></tr>';
        $text = "Dear Author $name,\n\nYour manuscript \"" . $s['title'] . "\" (Reference: $ref) has been sent for review at $jn.\n\nYou will receive the review decision by email as soon as the process is complete. No action is needed from you at this stage.\n\nWith best regards,\nEditorial Team\n$jn\n" . mail_journals_text();
        return [$subject, mail_wrap_html('Manuscript under review', $inner), $text];
    }
    $apc = apc_email_link($s); $cf = copyright_form_link();
    $subject = 'Your manuscript has been accepted – ' . $ref;
    $btns = ($apc !== '' ? mail_btn($apc, 'Pay Article Processing Charge (APC)') : '') . ($cf !== '' ? mail_btn($cf, 'Download Copyright Form', '#14365d') : '');
    $inner = '<tr><td style="padding:28px 28px 8px">' . $p('Dear Author ' . e($name) . ',')
      . $p('Congratulations! We are pleased to inform you that your manuscript <strong>“' . e($s['title']) . '”</strong> has been <strong>accepted</strong> for publication in <strong>' . e($jn) . '</strong>.')
      . $refBox . $p('To proceed with publication, please complete the following steps:')
      . '<ol style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px;padding-left:22px"><li>Pay the Article Processing Charge (APC) using the payment link below.</li><li>Download, complete and sign the Copyright Form.</li></ol></td></tr>'
      . '<tr><td style="padding:0 28px 8px">' . ($btns ?: '<p style="font-size:14px;color:#6b7785;margin:0">The payment and copyright form links will be shared with you by email.</p>') . '</td></tr>'
      . '<tr><td style="padding:10px 28px 24px">' . $p('Then reply to this email' . ($se ? ' (or write to <a href="mailto:' . e($se) . '" style="color:#1f5a96">' . e($se) . '</a>)' : '') . ' and attach:')
      . '<ul style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px;padding-left:22px"><li>the <strong>payment receipt</strong>,</li><li>the <strong>signed copyright form</strong>, and</li><li>the <strong>original manuscript in Word format (.doc / .docx)</strong>.</li></ul>'
      . $p('Further details will be communicated to you by email. Please quote the reference number <strong>' . e($ref) . '</strong> in all correspondence.')
      . $p('With best regards,<br><strong>Editorial Team</strong><br>' . e($jn)) . '</td></tr>';
    $text = "Dear Author $name,\n\nCongratulations! Your manuscript \"" . $s['title'] . "\" (Reference: $ref) has been accepted for publication in $jn.\n\nPlease:\n1. Pay the Article Processing Charge (APC): " . ($apc ?: '(link will be shared by email)') . "\n2. Download, complete and sign the Copyright Form: " . ($cf ?: '(link will be shared by email)') . "\n\nThen reply to this email" . ($se ? " ($se)" : '') . " and attach:\n- the payment receipt\n- the signed copyright form\n- the original manuscript in Word format (.doc / .docx)\n\nFurther details will be communicated to you by email.\n\nWith best regards,\nEditorial Team\n$jn\n" . mail_journals_text();
    return [$subject, mail_wrap_html('Manuscript accepted', $inner), $text];
}
/** Sends the status email once (unless $force). Returns [bool sent, message]. */
function notify_submission_status(array $s, string $kind, bool $force = false): array {
    $col = $kind === 'accepted' ? 'accept_mail_sent' : 'review_mail_sent';
    if (!$force && !empty($s[$col])) return [false, 'This email was already sent on ' . $s[$col] . ' (not sent again).'];
    [$subj, $html, $text] = submission_status_mail($s, $kind); $err = null;
    if (send_mail($s['email'], $subj, $text, $err, $html, setting('submission_email') ?: setting('journal_email') ?: null)) {
        q("UPDATE submissions SET $col = NOW() WHERE id = ?", [$s['id']]); log_activity('submission_mail', '#' . $s['id'] . ' ' . $kind);
        return [true, ($kind === 'accepted' ? 'Acceptance' : 'Review') . ' email sent to ' . $s['email'] . '.'];
    }
    return [false, 'Email could not be sent to ' . $s['email'] . ': ' . $err];
}
/** Free-text reply from the admin panel to an author / sender (really sends the email). */
function send_admin_reply(string $to, string $name, string $subject, string $message, ?string &$err = null): bool {
    $jn = setting('journal_name');
    $inner = '<tr><td style="padding:28px 28px 22px"><p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">Dear ' . e($name) . ',</p><div style="font-size:15px;line-height:1.7;color:#1d2733;white-space:pre-wrap">' . e($message) . '</div><p style="font-size:15px;line-height:1.7;color:#1d2733;margin:16px 0 0">With best regards,<br><strong>Editorial Team</strong><br>' . e($jn) . '</p></td></tr>';
    return send_mail($to, $subject, "Dear $name,\n\n" . $message . "\n\nWith best regards,\nEditorial Team\n$jn\n", $err, mail_wrap_html('Message from the editorial office', $inner), setting('submission_email') ?: setting('journal_email') ?: null);
}
/** HTML + text version of the admin "Send test" email (same header/footer look, with the journals block). */
function test_mail_html(): array {
    $jn = setting('journal_name'); $hdr = theme_color('header_bg_color', '#2B5336');
    $html = '<!doctype html><html><body style="margin:0;padding:0;background:#eef1f5"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f5;padding:24px 10px"><tr><td align="center">'
      . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;font-family:Segoe UI,Helvetica,Arial,sans-serif">'
      . '<tr><td style="background:' . e($hdr) . ';padding:26px 28px;color:#ffffff"><div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.85">Test email</div><div style="font-family:Georgia,serif;font-size:22px;font-weight:bold;margin-top:6px">' . e($jn) . '</div></td></tr>'
      . '<tr><td style="height:4px;background:#d9b44a;font-size:0;line-height:0">&nbsp;</td></tr>'
      . '<tr><td style="padding:24px 28px"><p style="font-size:15px;line-height:1.65;color:#1d2733;margin:0">This is a test message sent from the journal admin panel. If you can read this, email settings work.</p></td></tr>'
      . mail_journals_html()
      . '<tr><td style="background:#f6f8fa;padding:16px 28px;font-size:12px;color:#6b7785;border-top:1px solid #e6e9ee"><a href="' . e(url('')) . '" style="color:#1f5a96;text-decoration:none">' . e(url('')) . '</a></td></tr>'
      . '</table></td></tr></table></body></html>';
    return [$html, "This is a test message sent from the journal admin panel.\nIf you can read this, email settings work.\n" . mail_journals_text()];
}
