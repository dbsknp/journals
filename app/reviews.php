<?php
// Peer review workflow: optional external review of a submission (status "Under review").
// Editor picks reviewers -> invitation e-mail WITHOUT the manuscript -> reviewer accepts or declines on a confirmation page ->
// only after acceptance a second e-mail delivers the manuscript as a PDF attachment and opens the Reviewer Desk -> review submitted.

function review_criteria(): array {
    return [
        ['Originality and novelty of the research', 'Does the work add something new to the field, or does it repeat existing studies?'],
        ['Relevance to the journal\'s scope', 'Does the topic fit the aims and subject areas of the journal?'],
        ['Scientific and technical quality', 'Is the work sound, rigorous and technically correct?'],
        ['Research methodology and experimental design', 'Are the methods appropriate, clearly described and reproducible?'],
        ['Mathematical accuracy and correctness of equations (where applicable)', 'Are derivations, formulas and calculations correct and consistently presented?'],
        ['Data analysis and interpretation', 'Are the analyses suitable and the interpretations supported by the data?'],
        ['Quality of results and discussion', 'Are the results clearly presented, and does the discussion address limitations and implications?'],
        ['References and literature review', 'Is the literature current, relevant and correctly cited? Is important work missing?'],
        ['Quality of tables, figures and illustrations', 'Are they necessary, clear, accurate and properly captioned?'],
        ['Language, grammar and academic presentation', 'Is the text clear, well organised and free of language problems?'],
        ['Ethical considerations and plagiarism', 'Are ethical approvals, consent and data integrity addressed? Do you suspect plagiarism or duplicate publication?'],
        ['Overall contribution to the relevant research field', 'How significant is the contribution for researchers and practitioners in the field?'],
    ];
}
function review_recs(): array { return ['accept' => 'Accept', 'minor_revision' => 'Minor Revision', 'major_revision' => 'Major Revision', 'reject' => 'Reject']; }
function review_ratings(): array { return ['excellent' => 'Excellent', 'good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor', 'na' => 'Not applicable']; }
function review_guidelines_html(bool $withText): string {
    $o = '<ol style="margin:6px 0 10px 18px;padding:0;font-size:14px;line-height:1.55;color:#1d2733">';
    foreach (review_criteria() as $c) $o .= '<li style="margin:0 0 3px"><strong>' . e($c[0]) . '</strong>' . ($withText ? '<br><span style="color:#5b6775">' . e($c[1]) . '</span>' : '') . '</li>';
    $o .= '</ol><p style="font-size:14px;line-height:1.6;margin:0 0 8px;color:#1d2733">Please provide: <strong>Major comments</strong>, <strong>Minor comments</strong>, <strong>Suggestions for improvement</strong>, <strong>Confidential comments to the editor</strong> and your <strong>Final recommendation</strong> (Accept, Minor Revision, Major Revision or Reject).</p>'
        . '<p style="font-size:13px;line-height:1.6;margin:0;color:#5b6775">The manuscript is confidential. Do not share, copy or discuss it, and do not use its content before publication. Declare any conflict of interest to the editor, and decline if you cannot review it objectively.</p>';
    return $o;
}
function review_guidelines_text(bool $withText): string {
    $t = "REVIEW GUIDELINES - please evaluate:\n";
    foreach (review_criteria() as $i => $c) $t .= ($i + 1) . '. ' . $c[0] . ($withText ? ' - ' . $c[1] : '') . "\n";
    return $t . "\nPlease provide: Major comments, Minor comments, Suggestions for improvement, Confidential comments to the editor and your Final recommendation (Accept, Minor Revision, Major Revision, Reject).\nThe manuscript is confidential: do not share or use it before publication. Declare any conflict of interest.\n";
}

// ---------- schema ----------
function ensure_reviews_schema(): void {
    static $done = false;
    if ($done) return;
    if (setting('reviews_schema_v1') === '1') { $done = true; return; }
    $done = true;
    q("CREATE TABLE IF NOT EXISTS review_assignments (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      submission_id INT UNSIGNED NOT NULL,
      reviewer_name VARCHAR(190) NOT NULL,
      reviewer_email VARCHAR(190) NOT NULL,
      institution VARCHAR(255) NULL,
      expertise VARCHAR(500) NULL,
      source VARCHAR(12) NOT NULL DEFAULT 'manual',
      source_ref INT UNSIGNED NULL,
      status ENUM('invited','accepted','declined','submitted') NOT NULL DEFAULT 'invited',
      invite_token CHAR(64) NOT NULL,
      invite_token_enc TEXT NULL,
      access_token CHAR(64) NULL,
      access_token_enc TEXT NULL,
      invited_at DATETIME NOT NULL,
      invite_sent_at DATETIME NULL,
      invite_count INT NOT NULL DEFAULT 1,
      due_date DATE NULL,
      custom_note TEXT NULL,
      responded_at DATETIME NULL,
      decline_reason TEXT NULL,
      pdf_status VARCHAR(12) NOT NULL DEFAULT 'not_sent',
      pdf_sent_at DATETIME NULL,
      pdf_error VARCHAR(400) NULL,
      submitted_at DATETIME NULL,
      reminder_count INT NOT NULL DEFAULT 0,
      last_reminder_at DATETIME NULL,
      removed_at DATETIME NULL,
      created_by VARCHAR(60) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_rv_invite (invite_token), UNIQUE KEY uq_rv_access (access_token),
      KEY idx_rv_sub (submission_id, removed_at), KEY idx_rv_email (reviewer_email), KEY idx_rv_status (status, due_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    q("CREATE TABLE IF NOT EXISTS review_reports (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      assignment_id INT UNSIGNED NOT NULL,
      ratings TEXT NULL,
      major_comments MEDIUMTEXT NULL,
      minor_comments MEDIUMTEXT NULL,
      suggestions MEDIUMTEXT NULL,
      confidential_comments MEDIUMTEXT NULL,
      recommendation ENUM('accept','minor_revision','major_revision','reject') NOT NULL,
      submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_rv_report (assignment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    q("CREATE TABLE IF NOT EXISTS review_events (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      assignment_id INT UNSIGNED NULL,
      submission_id INT UNSIGNED NOT NULL,
      event VARCHAR(40) NOT NULL,
      detail VARCHAR(500) NULL,
      actor VARCHAR(60) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_rv_ev_sub (submission_id), KEY idx_rv_ev_as (assignment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (trim((string)setting('review_cron_key')) === '') save_setting('review_cron_key', bin2hex(random_bytes(16)));
    save_setting('reviews_schema_v1', '1');
}
function reviews_ready(): bool { try { ensure_reviews_schema(); return true; } catch (Throwable $e) { error_log('reviews schema: ' . $e->getMessage()); return false; } }

// ---------- small helpers ----------
function review_token(): string { return bin2hex(random_bytes(24)); }
function review_hash(string $t): string { return hash('sha256', $t); }
function review_link(string $page, string $token, array $q = []): string { return url('review/' . $page) . '?' . http_build_query(['t' => $token] + $q); }
function review_editor_email(): string {
    foreach (['review_editor_email', 'submission_notify_email', 'submission_email', 'journal_email', 'notify_email'] as $k) { $v = trim((string)setting($k)); if ($v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL)) return $v; }
    return '';
}
function review_event(?int $aid, int $sid, string $event, string $detail = '', ?string $actor = null): void {
    try {
        $u = function_exists('admin_user') ? admin_user() : null;
        q('INSERT INTO review_events (assignment_id, submission_id, event, detail, actor) VALUES (?,?,?,?,?)', [$aid, $sid, mb_substr($event, 0, 40), mb_substr($detail, 0, 500), $actor ?? ($u['username'] ?? 'system')]);
    } catch (Throwable $e) { error_log('review event: ' . $e->getMessage()); }
}
/** [code, label, colour] shown in the editor dashboard and to the reviewer. */
function review_status(array $a): array {
    if (!empty($a['removed_at'])) return ['removed', 'Removed', '#e6eaf0;color:#444'];
    switch ($a['status']) {
        case 'invited': return ['invited', 'Invitation Sent', '#fdf0cc;color:#7a5a00'];
        case 'declined': return ['declined', 'Declined', '#f3dcdc;color:#8a2a2a'];
        case 'submitted': return ['submitted', 'Review Submitted', '#d9f0e0;color:#17653a'];
    }
    if (!empty($a['due_date']) && $a['due_date'] < date('Y-m-d')) return ['overdue', 'Review Overdue', '#f9d6d2;color:#9b1c14'];
    return $a['pdf_status'] === 'sent' ? ['pending', 'Review Pending', '#dbeafe;color:#1e40af'] : ['accepted', 'Accepted (PDF not delivered)', '#fde4c8;color:#8a4b00'];
}
function review_badge(array $a): string { $s = review_status($a); return '<span class="st" style="background:' . $s[2] . '">' . e($s[1]) . '</span>'; }
function review_sub(int $sid): ?array { return row('SELECT * FROM submissions WHERE id = ?', [$sid]); }
function review_assignment(int $aid): ?array { return row('SELECT * FROM review_assignments WHERE id = ?', [$aid]); }
function review_subject_area(array $s): string { $k = trim((string)$s['keywords']); return $k !== '' ? $k : 'See the abstract'; }

// ---------- reviewer list matched with the manuscript subject ----------
function review_terms(string $s): array {
    static $stop = null;
    if ($stop === null) $stop = array_flip(['the', 'and', 'for', 'with', 'from', 'that', 'this', 'are', 'was', 'were', 'into', 'their', 'its', 'has', 'have', 'been', 'using', 'based', 'study', 'studies', 'research', 'approach', 'case', 'new', 'review', 'paper', 'between', 'through', 'under', 'over', 'among', 'about', 'also', 'such', 'can', 'may', 'our', 'these', 'those', 'which', 'when', 'where', 'than', 'then', 'both', 'each', 'other', 'more', 'most', 'some', 'any', 'all', 'not', 'but', 'use', 'used', 'results', 'result', 'analysis', 'method', 'methods']);
    preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($s), $m);
    $o = [];
    foreach ($m[0] as $w) {
        if (isset($stop[$w])) continue;
        if (mb_strlen($w) > 4 && substr($w, -1) === 's' && substr($w, -2) !== 'ss') $w = substr($w, 0, -1);
        $o[$w] = 1;
    }
    return array_keys($o);
}
/** Weighted terms of the manuscript: keywords count most, then title words, then abstract words. */
function review_weights(array $s): array {
    $w = [];
    foreach (review_terms((string)$s['keywords']) as $t) $w[$t] = 3;
    foreach (review_terms((string)$s['title']) as $t) $w[$t] = max($w[$t] ?? 0, 2);
    foreach (review_terms((string)$s['abstract']) as $t) $w[$t] = max($w[$t] ?? 0, 1);
    return $w;
}
function review_score(string $text, array $weights, array $phrases): array {
    $have = array_flip(review_terms($text)); $score = 0; $hit = [];
    foreach ($weights as $t => $wt) { if (isset($have[$t])) { $score += $wt; if ($wt >= 2) $hit[] = $t; } }
    $lt = mb_strtolower($text);
    foreach ($phrases as $p) { if (mb_strlen($p) >= 4 && strpos($lt, $p) !== false) { $score += 3; $hit[] = $p; } }
    return [$score, array_values(array_unique($hit))];
}
/** Reviewers from the Reviewer Panel and from the reviewer registration forms, scored against the manuscript. */
function review_candidates(array $s): array {
    $weights = review_weights($s);
    $phr = array_values(array_filter(array_map(function ($k) { return mb_strtolower(trim($k)); }, preg_split('/[,;\n]+/', (string)$s['keywords']) ?: [])));
    $by = [];
    $add = function (array $c) use (&$by, $weights, $phr) {
        $email = strtolower(trim((string)$c['email']));
        [$sc, $hit] = review_score($c['match_text'], $weights, $phr);
        $c['score'] = $sc; $c['matched'] = $hit; $c['email'] = $email;
        $k = $email !== '' ? $email : $c['key'];
        if (isset($by[$k])) {   // same person in both sources: keep one row, merge the details
            $by[$k]['sources'][] = $c['source_label'];
            if ($c['expertise'] !== '' && stripos($by[$k]['expertise'], $c['expertise']) === false) $by[$k]['expertise'] = trim($by[$k]['expertise'] . '; ' . $c['expertise'], '; ');
            if ($by[$k]['institution'] === '' && $c['institution'] !== '') $by[$k]['institution'] = $c['institution'];
            if ($sc > $by[$k]['score']) { $by[$k]['score'] = $sc; $by[$k]['matched'] = $hit; }
            return;
        }
        $c['sources'] = [$c['source_label']]; $by[$k] = $c;
    };
    foreach (rows("SELECT * FROM board_members WHERE board_type = 'reviewer' AND is_active = 1 ORDER BY full_name") as $m) {
        $exp = trim((string)$m['section']) !== '' ? trim((string)$m['section']) : trim((string)$m['designation']);
        $add(['key' => 'panel:' . $m['id'], 'name' => $m['full_name'], 'email' => (string)$m['email'], 'institution' => trim((string)$m['institution']), 'expertise' => $exp,
              'match_text' => implode(' ', [$m['section'], $m['designation'], $m['department'], $m['bio']]), 'source_label' => 'Reviewer Panel']);
    }
    try {
        foreach (rows("SELECT * FROM board_applications WHERE form_type = 'reviewer' AND status <> 'declined' ORDER BY full_name") as $m) {
            $add(['key' => 'app:' . $m['id'], 'name' => $m['full_name'], 'email' => (string)$m['email'], 'institution' => trim((string)$m['institution']), 'expertise' => trim((string)$m['expertise']),
                  'match_text' => implode(' ', [$m['expertise'], $m['qualification'], $m['department'], $m['designation'], $m['message']]), 'source_label' => 'Registration form']);
        }
    } catch (Throwable $e) { /* applications table does not exist yet: no registrations */ }
    $list = array_values($by);
    usort($list, function ($x, $y) { return $y['score'] <=> $x['score'] ?: strcasecmp($x['name'], $y['name']); });
    return $list;
}
/** Author and co-authors of the manuscript (optional recipients; never selected automatically). */
function review_author_candidates(array $s): array {
    $o = [['key' => 'author:sub', 'name' => $s['author_name'], 'email' => strtolower((string)$s['email']), 'institution' => (string)$s['institution'], 'role' => 'Submitting / corresponding author']];
    try {
        foreach (rows('SELECT aa.* FROM article_authors aa JOIN articles a ON a.id = aa.article_id WHERE a.title = ? ORDER BY aa.sort_order, aa.id', [$s['title']]) as $au) {
            $em = strtolower(trim((string)$au['email']));
            if ($em === '' || strcasecmp($em, (string)$s['email']) === 0) continue;
            $o[] = ['key' => 'author:art:' . $au['id'], 'name' => $au['full_name'], 'email' => $em, 'institution' => author_affiliation($au), 'role' => 'Co-author'];
        }
    } catch (Throwable $e) { /* no article record */ }
    return $o;
}
/** Re-reads a selected candidate from the database (posted names and e-mails are never trusted). */
function review_resolve_pick(string $key, array $s): ?array {
    if (preg_match('/^panel:(\d+)$/', $key, $m)) {
        $r = row("SELECT * FROM board_members WHERE id = ? AND board_type = 'reviewer'", [(int)$m[1]]);
        return $r ? ['name' => $r['full_name'], 'email' => (string)$r['email'], 'institution' => (string)$r['institution'], 'expertise' => (string)$r['section'], 'source' => 'panel', 'ref' => (int)$r['id']] : null;
    }
    if (preg_match('/^app:(\d+)$/', $key, $m)) {
        try { $r = row("SELECT * FROM board_applications WHERE id = ? AND form_type = 'reviewer'", [(int)$m[1]]); } catch (Throwable $e) { $r = null; }
        return $r ? ['name' => $r['full_name'], 'email' => (string)$r['email'], 'institution' => (string)$r['institution'], 'expertise' => (string)$r['expertise'], 'source' => 'registration', 'ref' => (int)$r['id']] : null;
    }
    foreach (review_author_candidates($s) as $c) { if ($c['key'] === $key) return ['name' => $c['name'], 'email' => $c['email'], 'institution' => $c['institution'], 'expertise' => '', 'source' => 'author', 'ref' => null]; }
    return null;
}

// ---------- e-mails ----------
function review_mail_rows(array $pairs): string {
    $h = '';
    foreach ($pairs as $k => $v) $h .= '<tr><td style="padding:9px 14px;color:#6b7785;font-size:13px;width:34%;vertical-align:top;border-bottom:1px solid #eef1f5">' . e($k) . '</td><td style="padding:9px 14px;font-size:14px;color:#1d2733;border-bottom:1px solid #eef1f5"><strong>' . e($v) . '</strong></td></tr>';
    return '<tr><td style="padding:0 28px 10px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e9ee;border-radius:8px;border-collapse:separate">' . $h . '</table></td></tr>';
}
function review_para(string $html): string { return '<p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">' . $html . '</p>'; }
function review_block(string $inner, string $pad = '0 28px 12px'): string { return '<tr><td style="padding:' . $pad . '">' . $inner . '</td></tr>'; }
function review_date(?string $d): string { return ($d && valid_date(substr($d, 0, 10))) ? date('j F Y', strtotime(substr($d, 0, 10))) : '—'; }

/** Step 1 e-mail: manuscript details and the invitation. It never carries the manuscript file. */
function review_mail_invite(array $a, array $s, string $raw): array {
    $jn = setting('journal_name'); $ref = $s['ref_code'] ?: ('#' . $s['id']);
    $acc = review_link('respond', $raw, ['a' => 'accept']); $dec = review_link('respond', $raw, ['a' => 'decline']);
    $pairs = ['Journal' => $jn, 'Manuscript title' => $s['title'], 'Manuscript ID' => $ref, 'Subject area' => review_subject_area($s), 'Date of invitation' => review_date($a['invited_at']), 'Expected review deadline' => review_date($a['due_date'])];
    $inner = review_block(review_para('Dear ' . e($a['reviewer_name']) . ',') . review_para('On behalf of the editorial team of <strong>' . e($jn) . '</strong>, I am writing to invite you to review the manuscript described below. Your expertise in this subject area makes you a suitable reviewer, and we would greatly value your assessment.'), '28px 28px 4px')
        . review_mail_rows($pairs)
        . review_block('<div style="font-size:13px;color:#6b7785;margin:0 0 4px">ABSTRACT</div><div style="background:#f6f8fa;border:1px solid #e6e9ee;border-radius:8px;padding:14px 16px;font-size:14px;line-height:1.65;color:#1d2733;text-align:justify">' . nl2br(e((string)$s['abstract'])) . '</div>')
        . (trim((string)$a['custom_note']) !== '' ? review_block('<div style="font-size:13px;color:#6b7785;margin:0 0 4px">MESSAGE FROM THE EDITOR</div><div style="border-left:4px solid #d9b44a;padding:6px 14px;font-size:14px;line-height:1.65;color:#1d2733">' . nl2br(e((string)$a['custom_note'])) . '</div>') : '')
        . review_block(review_para('<strong>Please let us know whether you can review this manuscript.</strong> The full manuscript (PDF) will be sent to you in a separate email as soon as you accept.') . mail_btn($acc, 'Accept Review', '#1b7a3d') . mail_btn($dec, 'Decline Review', '#6b7785')
            . '<p style="font-size:12px;color:#6b7785;margin:8px 0 0">Buttons not working? Copy this link into your browser: ' . e($acc) . '</p>')
        . review_block('<div style="font-size:13px;color:#6b7785;margin:0 0 4px">REVIEW GUIDELINES</div>' . review_guidelines_html(false))
        . review_block(review_para('Thank you for supporting the peer-review process.<br>With kind regards,<br><strong>Editorial Office</strong><br>' . e($jn)), '4px 28px 24px');
    $text = "Dear " . $a['reviewer_name'] . ",\n\nOn behalf of the editorial team of $jn, I invite you to review the manuscript below.\n\nJournal: $jn\nManuscript title: " . $s['title'] . "\nManuscript ID: $ref\nSubject area: " . review_subject_area($s) . "\nDate of invitation: " . review_date($a['invited_at']) . "\nExpected review deadline: " . review_date($a['due_date']) . "\n\nAbstract:\n" . $s['abstract'] . "\n\n"
        . (trim((string)$a['custom_note']) !== '' ? "Message from the editor:\n" . $a['custom_note'] . "\n\n" : '')
        . "The manuscript file (PDF) will be sent to you in a separate email after you accept.\n\nACCEPT REVIEW: $acc\nDECLINE REVIEW: $dec\n\n" . review_guidelines_text(false) . "\nWith kind regards,\nEditorial Office\n$jn\n";
    return ['Invitation to review a manuscript – ' . $ref . ' – ' . journal_abbrev(), mail_wrap_html('Peer review invitation', $inner), $text];
}
/** Step 2 e-mail: sent only after acceptance, with the manuscript PDF attached. */
function review_mail_pdf(array $a, array $s, string $raw): array {
    $jn = setting('journal_name'); $ref = $s['ref_code'] ?: ('#' . $s['id']); $desk = review_link('desk', $raw);
    $pairs = ['Manuscript title' => $s['title'], 'Manuscript ID' => $ref, 'Review deadline' => review_date($a['due_date'])];
    $inner = review_block(review_para('Dear ' . e($a['reviewer_name']) . ',') . review_para('Thank you for accepting our invitation to review this manuscript for <strong>' . e($jn) . '</strong>. <strong>The manuscript is attached to this email as a PDF.</strong> Please review it by the deadline below.'), '28px 28px 4px')
        . review_mail_rows($pairs)
        . review_block(review_para('When your review is ready, please submit it in your secure Reviewer Desk (you can also download the PDF again there):') . mail_btn($desk, 'Open the Reviewer Desk', '#1b7a3d') . '<p style="font-size:12px;color:#6b7785;margin:8px 0 0">This link is personal to you. Please do not forward it. ' . e($desk) . '</p>')
        . review_block('<div style="font-size:13px;color:#6b7785;margin:0 0 4px">REVIEW GUIDELINES</div>' . review_guidelines_html(true))
        . review_block(review_para('If you have any questions, simply reply to this email.<br>With kind regards,<br><strong>Editorial Office</strong><br>' . e($jn)), '4px 28px 24px');
    $text = "Dear " . $a['reviewer_name'] . ",\n\nThank you for accepting our invitation to review a manuscript for $jn. The manuscript is attached to this email as a PDF.\n\nManuscript title: " . $s['title'] . "\nManuscript ID: $ref\nReview deadline: " . review_date($a['due_date']) . "\n\nSubmit your review in your secure Reviewer Desk (personal link, do not forward):\n$desk\n\n" . review_guidelines_text(true) . "\nWith kind regards,\nEditorial Office\n$jn\n";
    return ['Manuscript for review (PDF attached) – ' . $ref . ' – ' . journal_abbrev(), mail_wrap_html('Manuscript for review', $inner), $text];
}
function review_mail_simple(string $label, string $subject, string $intro, array $pairs, string $btnUrl = '', string $btnLabel = ''): array {
    $inner = review_block(review_para($intro), '28px 28px 4px') . review_mail_rows($pairs) . ($btnUrl !== '' ? review_block(mail_btn($btnUrl, $btnLabel, '#1b7a3d')) : '') . review_block(review_para('<strong>Editorial Office</strong><br>' . e(setting('journal_name'))), '4px 28px 24px');
    $text = trim(strip_tags(str_replace(['<br>', '</p>'], "\n", $intro))) . "\n\n"; foreach ($pairs as $k => $v) $text .= $k . ': ' . $v . "\n";
    return [$subject, mail_wrap_html($label, $inner), $text . ($btnUrl !== '' ? "\n$btnLabel: $btnUrl\n" : '')];
}
/** Sends a prepared mail; returns true on success. $atts only for the PDF e-mail. */
function review_send(string $to, array $m, ?string $replyTo = null, array $atts = []): bool {
    $err = null;
    $ok = @send_mail($to, $m[0], $m[2], $err, $m[1], $replyTo, $atts);
    if (!$ok) error_log('review mail to ' . $to . ': ' . $err);
    return $ok;
}
function review_notify_editor(array $m): void { $to = review_editor_email(); if ($to !== '') review_send($to, $m); }

// ---------- manuscript PDF (always a PDF for reviewers) ----------
function review_manuscript_pdf(array $s, ?string &$err = null): ?array {
    $f = (string)$s['file_stored'];
    if ($f === '' || $f !== basename($f)) { $err = 'The manuscript file is missing.'; return null; }
    $src = submission_dir() . '/' . $f;
    if (!is_file($src)) { $err = 'The manuscript file was not found on the server.'; return null; }
    $ext = strtolower(pathinfo((string)($s['file_name'] ?: $f), PATHINFO_EXTENSION));
    $name = 'Manuscript-' . preg_replace('/[^A-Za-z0-9]+/', '-', (string)($s['ref_code'] ?: $s['id'])) . '.pdf';
    if ($ext === 'pdf') {
        $head = (string)@file_get_contents($src, false, null, 0, 8); $tail = (string)@file_get_contents($src, false, null, max(0, filesize($src) - 2048));
        if (strncmp($head, '%PDF-', 5) !== 0 || filesize($src) < 800 || strpos($tail, '%%EOF') === false) { $err = 'The uploaded PDF looks damaged or incomplete.'; return null; }
        return ['path' => $src, 'name' => $name, 'converted' => false];
    }
    if ($ext !== 'doc' && $ext !== 'docx') { $err = 'Only PDF and Word (.doc / .docx) manuscripts can be sent to reviewers.'; return null; }
    $dir = submission_dir() . '/review_pdf';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); @file_put_contents($dir . '/index.html', '<!doctype html><title>403</title>'); }
    $cache = $dir . '/' . (int)$s['id'] . '-' . substr(md5($f . '|' . filemtime($src) . '|' . filesize($src)), 0, 12) . '.pdf';
    if (is_file($cache) && docpdf_valid_pdf((string)@file_get_contents($cache))) return ['path' => $cache, 'name' => $name, 'converted' => true];
    $cerr = null;
    $pdf = docpdf_convert($src, $ext, (string)$s['title'], 'Manuscript ' . ($s['ref_code'] ?: $s['id']) . ' - for peer review', $cerr);
    if ($pdf === null) { $err = 'PDF conversion failed: ' . $cerr; return null; }
    if (@file_put_contents($cache, $pdf) === false) { $err = 'The converted PDF could not be saved.'; return null; }
    return ['path' => $cache, 'name' => $name, 'converted' => true];
}

// ---------- assignments ----------
/** Creates the assignment and sends the initial invitation (no PDF). Returns [ok, message]. */
function review_invite(array $s, array $t, string $due, string $note): array {
    $email = strtolower(trim((string)$t['email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return [false, ($t['name'] ?? 'Reviewer') . ': invalid email address.'];
    if (row('SELECT id FROM review_assignments WHERE submission_id = ? AND reviewer_email = ? AND removed_at IS NULL', [$s['id'], $email])) return [false, $email . ' is already assigned to this manuscript (use Resend invitation if needed).'];
    $raw = review_token(); $u = admin_user();
    q('INSERT INTO review_assignments (submission_id, reviewer_name, reviewer_email, institution, expertise, source, source_ref, invite_token, invite_token_enc, invited_at, due_date, custom_note, created_by) VALUES (?,?,?,?,?,?,?,?,?,NOW(),?,?,?)',
      [$s['id'], mb_substr(trim((string)$t['name']), 0, 190), $email, mb_substr((string)($t['institution'] ?? ''), 0, 255) ?: null, mb_substr((string)($t['expertise'] ?? ''), 0, 500) ?: null, $t['source'] ?? 'manual', $t['ref'] ?? null, review_hash($raw), apc_enc($raw), $due, $note !== '' ? $note : null, $u['username'] ?? null]);
    $id = last_id();
    review_event($id, (int)$s['id'], 'assigned', ($t['source'] ?? 'manual') . ' ' . $email);
    return review_send_invite($id);
}
function review_send_invite(int $aid): array {
    $a = review_assignment($aid); if (!$a) return [false, 'Assignment not found.'];
    $s = review_sub((int)$a['submission_id']); if (!$s) return [false, 'Manuscript not found.'];
    $raw = apc_dec((string)$a['invite_token_enc']);
    if (!preg_match('/^[a-f0-9]{48}$/', $raw)) return [false, 'The invitation token could not be read (secret key changed?). Remove and re-invite this reviewer.'];
    $ok = review_send($a['reviewer_email'], review_mail_invite($a, $s, $raw), review_editor_email() ?: null);   // no attachments: the PDF is delivered only after acceptance
    if ($ok) { q('UPDATE review_assignments SET invite_sent_at = NOW() WHERE id = ?', [$aid]); review_event($aid, (int)$s['id'], 'invitation_sent', $a['reviewer_email']); return [true, 'Invitation sent to ' . $a['reviewer_email'] . '.']; }
    review_event($aid, (int)$s['id'], 'invitation_mail_failed', $a['reviewer_email']);
    return [false, 'The invitation to ' . $a['reviewer_email'] . ' could not be emailed. Use “Resend invitation”.'];
}
function review_resend_invite(int $aid): array {
    $a = review_assignment($aid);
    if (!$a || $a['removed_at'] || !in_array($a['status'], ['invited', 'declined'], true)) return [false, 'An invitation can only be re-sent while it is waiting for an answer or after a decline.'];
    q("UPDATE review_assignments SET status = 'invited', responded_at = NULL, decline_reason = NULL, invited_at = NOW(), invite_count = invite_count + 1 WHERE id = ?", [$aid]);
    review_event($aid, (int)$a['submission_id'], 'invitation_resent', 'count ' . ((int)$a['invite_count'] + 1));
    return review_send_invite($aid);
}
function review_remove(int $aid): array {
    $a = review_assignment($aid);
    if (!$a || $a['removed_at']) return [false, 'Reviewer not found.'];
    if ($a['status'] === 'submitted') return [false, 'A reviewer who has submitted a review cannot be removed (the review stays on record).'];
    q('UPDATE review_assignments SET removed_at = NOW() WHERE id = ?', [$aid]);
    review_event($aid, (int)$a['submission_id'], 'removed', $a['reviewer_email']);
    return [true, 'Reviewer removed; the invitation and access links no longer work. History is kept.'];
}
/** Accept: atomic, once. Then the second e-mail (PDF) is delivered. Returns [ok, message for the reviewer]. */
function review_accept(array $a): array {
    $r = q("UPDATE review_assignments SET status = 'accepted', responded_at = NOW() WHERE id = ? AND status = 'invited' AND removed_at IS NULL", [$a['id']]);
    if ($r->rowCount() < 1) return [false, 'This invitation has already been answered.'];
    $s = review_sub((int)$a['submission_id']);
    review_event((int)$a['id'], (int)$a['submission_id'], 'accepted', $a['reviewer_email'], 'reviewer');
    if ($s) review_notify_editor(review_mail_simple('Peer review', 'Reviewer accepted – ' . ($s['ref_code'] ?: $s['id']), '<strong>' . e($a['reviewer_name']) . '</strong> (' . e($a['reviewer_email']) . ') has <strong>accepted</strong> the invitation to review the manuscript below. The manuscript PDF is being sent to the reviewer.', ['Manuscript' => $s['title'], 'Manuscript ID' => $s['ref_code'], 'Review deadline' => review_date($a['due_date'])], aurl_public('reviews', ['a' => 'manage', 'id' => $a['submission_id']]), 'Open reviewer tracking'));
    [$ok, $msg] = review_deliver_pdf((int)$a['id']);
    return [true, $ok ? 'Thank you for accepting. The manuscript (PDF) has been sent to ' . $a['reviewer_email'] . '. Please check your inbox (and spam folder) and use the link in that email to open your Reviewer Desk.'
                      : 'Thank you for accepting. We could not prepare the manuscript PDF automatically; the editor has been notified and will send it to you shortly.'];
}
/** Converts (if needed) and e-mails the PDF to an accepted reviewer. Never sends an incomplete file. Returns [ok, message]. */
function review_deliver_pdf(int $aid): array {
    $a = review_assignment($aid);
    if (!$a || $a['removed_at'] || !in_array($a['status'], ['accepted', 'submitted'], true)) return [false, 'The reviewer has not accepted this invitation.'];
    $s = review_sub((int)$a['submission_id']); if (!$s) return [false, 'Manuscript not found.'];
    $raw = $a['access_token_enc'] ? apc_dec((string)$a['access_token_enc']) : '';
    if (!preg_match('/^[a-f0-9]{48}$/', $raw)) { $raw = review_token(); q('UPDATE review_assignments SET access_token = ?, access_token_enc = ? WHERE id = ?', [review_hash($raw), apc_enc($raw), $aid]); }
    $err = null; $pdf = review_manuscript_pdf($s, $err);
    if ($pdf === null) {
        q("UPDATE review_assignments SET pdf_status = 'failed', pdf_error = ? WHERE id = ?", [mb_substr((string)$err, 0, 400), $aid]);
        review_event($aid, (int)$s['id'], 'pdf_failed', (string)$err, 'system');
        review_notify_editor(review_mail_simple('Peer review', 'Manuscript PDF could not be sent – ' . ($s['ref_code'] ?: $s['id']), 'The reviewer <strong>' . e($a['reviewer_name']) . '</strong> accepted the invitation, but the manuscript PDF was <strong>not sent</strong>: ' . e((string)$err) . ' Nothing incomplete was delivered. Please fix the manuscript file or the conversion setup and use “Resend PDF”.', ['Manuscript' => $s['title'], 'Manuscript ID' => $s['ref_code'], 'Reviewer' => $a['reviewer_email']], aurl_public('reviews', ['a' => 'manage', 'id' => $s['id']]), 'Open reviewer tracking'));
        return [false, (string)$err];
    }
    $ok = review_send($a['reviewer_email'], review_mail_pdf($a, $s, $raw), review_editor_email() ?: null, [['path' => $pdf['path'], 'name' => $pdf['name'], 'type' => 'application/pdf']]);
    if ($ok) { q("UPDATE review_assignments SET pdf_status = 'sent', pdf_sent_at = NOW(), pdf_error = NULL WHERE id = ?", [$aid]); review_event($aid, (int)$s['id'], 'pdf_sent', $pdf['converted'] ? 'converted from Word' : 'original PDF', 'system'); return [true, 'PDF sent.']; }
    q("UPDATE review_assignments SET pdf_status = 'failed', pdf_error = 'The email with the PDF could not be delivered.' WHERE id = ?", [$aid]);
    review_event($aid, (int)$s['id'], 'pdf_mail_failed', $a['reviewer_email'], 'system');
    return [false, 'The email with the PDF could not be delivered.'];
}
function review_decline(array $a, string $reason): array {
    $r = q("UPDATE review_assignments SET status = 'declined', responded_at = NOW(), decline_reason = ? WHERE id = ? AND status = 'invited' AND removed_at IS NULL", [mb_substr($reason, 0, 1500) ?: null, $a['id']]);
    if ($r->rowCount() < 1) return [false, 'This invitation has already been answered.'];
    $s = review_sub((int)$a['submission_id']);
    review_event((int)$a['id'], (int)$a['submission_id'], 'declined', mb_substr($reason, 0, 300), 'reviewer');
    if ($s) review_notify_editor(review_mail_simple('Peer review', 'Reviewer declined – ' . ($s['ref_code'] ?: $s['id']), '<strong>' . e($a['reviewer_name']) . '</strong> (' . e($a['reviewer_email']) . ') has <strong>declined</strong> the invitation to review the manuscript below. No manuscript file was sent.', ['Manuscript' => $s['title'], 'Manuscript ID' => $s['ref_code'], 'Reason given' => $reason !== '' ? $reason : '—'], aurl_public('reviews', ['a' => 'assign', 'id' => $s['id']]), 'Invite another reviewer'));
    return [true, 'Thank you for letting us know. The editor has been informed and no manuscript file was sent.'];
}
/** Stores the review (once). $in comes from the Reviewer Desk form. Returns [ok, message]. */
function review_submit(array $a, array $in): array {
    $rec = (string)($in['recommendation'] ?? '');
    if (!isset(review_recs()[$rec])) return [false, 'Choose your final recommendation.'];
    $major = trim((string)($in['major_comments'] ?? '')); $minor = trim((string)($in['minor_comments'] ?? '')); $sugg = trim((string)($in['suggestions'] ?? '')); $conf = trim((string)($in['confidential_comments'] ?? ''));
    foreach ([$major, $minor, $sugg, $conf] as $t) { if (mb_strlen($t) > 30000) return [false, 'A comment is too long (maximum 30,000 characters each).']; }
    if ($major === '' && $minor === '' && $sugg === '') return [false, 'Please enter your comments (major comments, minor comments or suggestions).'];
    $rat = [];
    foreach (review_criteria() as $i => $c) { $v = (string)($in['rating'][$i] ?? ''); if (isset(review_ratings()[$v])) $rat[$i] = $v; }
    $pdo = db(); $pdo->beginTransaction();
    try {
        $r = q("UPDATE review_assignments SET status = 'submitted', submitted_at = NOW() WHERE id = ? AND status = 'accepted' AND removed_at IS NULL", [$a['id']]);
        if ($r->rowCount() < 1) { $pdo->rollBack(); return [false, 'This review has already been submitted.']; }
        q('INSERT INTO review_reports (assignment_id, ratings, major_comments, minor_comments, suggestions, confidential_comments, recommendation) VALUES (?,?,?,?,?,?,?)', [$a['id'], json_encode($rat), $major ?: null, $minor ?: null, $sugg ?: null, $conf ?: null, $rec]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('review submit: ' . $e->getMessage()); return [false, 'Your review could not be saved. Please try again.']; }
    $s = review_sub((int)$a['submission_id']);
    review_event((int)$a['id'], (int)$a['submission_id'], 'review_submitted', review_recs()[$rec], 'reviewer');
    if ($s) {
        review_send($a['reviewer_email'], review_mail_simple('Peer review', 'Review received – ' . ($s['ref_code'] ?: $s['id']), 'Dear ' . e($a['reviewer_name']) . ',<br><br>Thank you. We have received your review of the manuscript below. The editorial office will be in touch if anything further is needed.', ['Manuscript' => $s['title'], 'Manuscript ID' => $s['ref_code'], 'Your recommendation' => review_recs()[$rec], 'Submitted' => date('j F Y H:i')]), review_editor_email() ?: null);
        review_notify_editor(review_mail_simple('Peer review', 'Review completed – ' . ($s['ref_code'] ?: $s['id']), '<strong>' . e($a['reviewer_name']) . '</strong> has submitted a review.', ['Manuscript' => $s['title'], 'Manuscript ID' => $s['ref_code'], 'Reviewer' => $a['reviewer_name'] . ' <' . $a['reviewer_email'] . '>', 'Recommendation' => review_recs()[$rec], 'Submitted' => date('j F Y H:i')], aurl_public('reviews', ['a' => 'review', 'id' => $a['id']]), 'Read the review'));
    }
    return [true, 'Thank you. Your review has been submitted and the editor has been notified.'];
}

// ---------- deadline reminders ----------
function review_send_reminder(array $a, array $s, bool $overdue): bool {
    $raw = apc_dec((string)$a['access_token_enc']);
    if (!preg_match('/^[a-f0-9]{48}$/', $raw)) return false;
    $m = review_mail_simple('Peer review reminder', ($overdue ? 'Overdue: ' : 'Reminder: ') . 'review of manuscript ' . ($s['ref_code'] ?: $s['id']),
        'Dear ' . e($a['reviewer_name']) . ',<br><br>' . ($overdue ? 'The review deadline for the manuscript below has <strong>passed</strong>. If you need more time, please reply to this email; otherwise we would be grateful if you could submit your review as soon as possible.' : 'This is a friendly reminder that your review of the manuscript below is due on <strong>' . e(review_date($a['due_date'])) . '</strong>.'),
        ['Manuscript' => $s['title'], 'Manuscript ID' => $s['ref_code'], 'Review deadline' => review_date($a['due_date'])], review_link('desk', $raw), 'Open the Reviewer Desk');
    return review_send($a['reviewer_email'], $m, review_editor_email() ?: null);
}
/** Sends due-soon and overdue reminders (at most once per 5 days per reviewer, 4 in total). Throttled to once per hour unless forced. */
function review_run_reminders(bool $force): int {
    if (!$force && time() - (int)setting('review_reminder_last', '0') < 3600) return 0;
    save_setting('review_reminder_last', (string)time());
    $days = max(0, min(30, (int)setting('review_reminder_days', '3'))); $n = 0;
    $rows = rows("SELECT a.* FROM review_assignments a JOIN submissions s ON s.id = a.submission_id WHERE a.removed_at IS NULL AND a.status = 'accepted' AND s.status = 'under_review' AND a.due_date IS NOT NULL AND a.reminder_count < 4 AND a.due_date <= (CURDATE() + INTERVAL $days DAY) AND (a.last_reminder_at IS NULL OR a.last_reminder_at < (NOW() - INTERVAL 5 DAY))");
    foreach ($rows as $a) {
        $claim = q('UPDATE review_assignments SET last_reminder_at = NOW(), reminder_count = reminder_count + 1 WHERE id = ? AND (last_reminder_at IS NULL OR last_reminder_at < (NOW() - INTERVAL 5 DAY))', [$a['id']]);
        if ($claim->rowCount() < 1) continue;
        $s = review_sub((int)$a['submission_id']); if (!$s) continue;
        $over = $a['due_date'] < date('Y-m-d');
        if (review_send_reminder($a, $s, $over)) { $n++; review_event((int)$a['id'], (int)$s['id'], $over ? 'reminder_overdue' : 'reminder_due', $a['reviewer_email'], 'system'); }
        else q('UPDATE review_assignments SET last_reminder_at = ?, reminder_count = ? WHERE id = ?', [$a['last_reminder_at'], $a['reminder_count'], $a['id']]);   // nothing delivered: try again later
    }
    return $n;
}

// ---------- public routes (secure token links, no login) ----------
function review_by_token(string $col, string $t): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $t) || !in_array($col, ['invite_token', 'access_token'], true)) return null;
    return row("SELECT a.*, s.title AS s_title, s.ref_code AS s_ref, s.abstract AS s_abstract, s.keywords AS s_keywords, s.status AS s_status FROM review_assignments a JOIN submissions s ON s.id = a.submission_id WHERE a.$col = ?", [review_hash($t)]);
}
function review_page(string $mode, array $v = []): void {
    render('review_page', $v + ['mode' => $mode, 'title' => 'Peer review – ' . setting('journal_name'), 'robots' => 'noindex,nofollow,noarchive', 'canonical' => '', 'crumbs' => [['Peer review', '']], 'nocache' => 1]);
}
function route_review(string $sub): void {
    header('X-Robots-Tag: noindex, nofollow, noarchive'); header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
    if (!reviews_ready()) not_found();
    if ($sub === 'cron') {
        $k = (string)($_GET['key'] ?? ''); $real = (string)setting('review_cron_key');
        if ($real === '' || !hash_equals($real, $k)) { http_response_code(403); exit('Forbidden'); }
        header('Content-Type: text/plain; charset=utf-8'); echo 'OK ' . review_run_reminders(true); exit;
    }
    try { review_run_reminders(false); } catch (Throwable $e) { error_log('review reminders: ' . $e->getMessage()); }
    $post = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $t = (string)($post ? ($_POST['t'] ?? '') : ($_GET['t'] ?? ''));
    if ($sub === 'respond') {
        $a = review_by_token('invite_token', $t);
        if (!$a) { http_response_code(404); review_page('message', ['msgTitle' => 'Link not valid', 'msg' => 'This invitation link is not valid. Please use the link in the invitation email, or contact the editorial office.']); return; }
        if (!empty($a['removed_at'])) { review_page('message', ['msgTitle' => 'Invitation withdrawn', 'msg' => 'This invitation has been withdrawn by the editorial office.']); return; }
        $open = $a['status'] === 'invited' && $a['s_status'] === 'under_review';
        if ($post && $open) {
            $d = (string)($_POST['decision'] ?? '');
            if ($d === 'accept') { [$ok, $m] = review_accept($a); review_page('message', ['msgTitle' => 'Invitation accepted', 'msg' => $m]); return; }
            if ($d === 'decline') { [$ok, $m] = review_decline($a, trim((string)($_POST['reason'] ?? ''))); review_page('message', ['msgTitle' => 'Invitation declined', 'msg' => $m]); return; }
        }
        review_page('respond', ['a' => $a, 'open' => $open, 'pre' => (string)($_GET['a'] ?? ''), 't' => $t]);
        return;
    }
    $a = review_by_token('access_token', $t);
    if (!$a || !empty($a['removed_at']) || !in_array($a['status'], ['accepted', 'submitted'], true)) { http_response_code(404); review_page('message', ['msgTitle' => 'Link not valid', 'msg' => 'This Reviewer Desk link is not valid or is no longer active. Please use the link in the email that delivered the manuscript, or contact the editorial office.']); return; }
    if ($sub === 'pdf') {
        $s = review_sub((int)$a['submission_id']); $err = null; $pdf = $s ? review_manuscript_pdf($s, $err) : null;
        if (!$pdf) { http_response_code(503); review_page('message', ['msgTitle' => 'Manuscript not available', 'msg' => 'The manuscript PDF is not available right now. The editor has been notified.']); review_event((int)$a['id'], (int)$a['submission_id'], 'pdf_download_failed', (string)$err, 'reviewer'); return; }
        review_event((int)$a['id'], (int)$a['submission_id'], 'pdf_downloaded', '', 'reviewer');
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/pdf'); header('Content-Length: ' . filesize($pdf['path'])); header('Content-Disposition: attachment; filename="' . $pdf['name'] . '"'); header('X-Content-Type-Options: nosniff');
        readfile($pdf['path']); exit;
    }
    if ($sub === 'desk') {
        $msg = ''; $err = '';
        if ($post && $a['status'] === 'accepted') {
            [$ok, $m] = review_submit($a, $_POST);
            if ($ok) { $a = review_by_token('access_token', $t) ?: $a; $msg = $m; } else $err = $m;
        }
        $rep = $a['status'] === 'submitted' ? row('SELECT * FROM review_reports WHERE assignment_id = ?', [$a['id']]) : null;
        review_page('desk', ['a' => $a, 't' => $t, 'rep' => $rep, 'okMsg' => $msg, 'errMsg' => $err, 'old' => $post ? $_POST : []]);
        return;
    }
    not_found();
}
