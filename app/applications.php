<?php
// Public application forms: "Join Editorial Management Board" and "Become a Reviewer".
// Applicant gets a confirmation email, the admin gets a notification email, and the admin can reply from the admin panel.

function app_forms(): array {
    return [
        'editorial' => ['label' => 'Join Editorial Management Board', 'short' => 'Editorial Management Board', 'slug' => 'join-editorial-board', 'setting' => 'form_editorial_enabled', 'prefix' => 'EMB',
            'intro_key' => 'form_editorial_intro', 'button' => 'Submit application',
            'intro' => '<p>Would you like to contribute to the journal as a member of the Editorial Management Board? Please fill in the form below. Our editorial office will review your application and contact you by email.</p>'],
        'reviewer' => ['label' => 'Become a Reviewer', 'short' => 'Reviewer Panel', 'slug' => 'become-a-reviewer', 'setting' => 'form_reviewer_enabled', 'prefix' => 'REV',
            'intro_key' => 'form_reviewer_intro', 'button' => 'Submit application',
            'intro' => '<p>Peer reviewers are essential to the quality of the journal. If you would like to review manuscripts in your field of expertise, please fill in the form below. Our editorial office will review your application and contact you by email.</p>'],
    ];
}
function app_form_on(string $type): bool { $f = app_forms(); return isset($f[$type]) && setting($f[$type]['setting'], '1') !== '0'; }
function app_statuses(): array { return ['new' => 'New', 'in_review' => 'In review', 'accepted' => 'Accepted', 'declined' => 'Declined']; }

function ensure_applications_tables(): void {
    q("CREATE TABLE IF NOT EXISTS board_applications (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      form_type ENUM('editorial','reviewer') NOT NULL,
      ref_code VARCHAR(30) NULL,
      full_name VARCHAR(150) NOT NULL,
      email VARCHAR(190) NOT NULL,
      phone VARCHAR(40) NULL,
      country VARCHAR(120) NULL,
      institution VARCHAR(255) NULL,
      department VARCHAR(190) NULL,
      designation VARCHAR(190) NULL,
      qualification VARCHAR(255) NULL,
      expertise VARCHAR(500) NULL,
      orcid VARCHAR(40) NULL,
      profile_url VARCHAR(255) NULL,
      message TEXT NULL,
      status ENUM('new','in_review','accepted','declined') NOT NULL DEFAULT 'new',
      admin_note TEXT NULL,
      is_read TINYINT(1) NOT NULL DEFAULT 0,
      confirm_mail_sent DATETIME NULL,
      notify_mail_sent DATETIME NULL,
      ip VARCHAR(45) NULL,
      user_agent VARCHAR(255) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_app_type (form_type, status), KEY idx_app_ip (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    q("CREATE TABLE IF NOT EXISTS application_replies (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      application_id INT UNSIGNED NOT NULL,
      subject VARCHAR(255) NOT NULL,
      message TEXT NOT NULL,
      sent_by VARCHAR(60) NULL,
      mail_ok TINYINT(1) NOT NULL DEFAULT 0,
      mail_error VARCHAR(255) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_reply_app (application_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function app_tables_ready(): bool {
    static $ok = null;
    if ($ok === null) { try { ensure_applications_tables(); $ok = true; } catch (Throwable $e) { error_log('applications: ' . $e->getMessage()); $ok = false; } }
    return $ok;
}

// ---------- emails ----------
function application_confirm_mail(array $a): array {
    $f = app_forms()[$a['form_type']]; $jn = setting('journal_name'); $name = trim($a['full_name']);
    $p = function ($t) { return '<p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">' . $t . '</p>'; };
    $rows = '';
    foreach (['Reference number' => $a['ref_code'], 'Applying for' => $f['label'], 'Institution' => $a['institution'], 'Country' => $a['country'], 'Areas of expertise' => $a['expertise']] as $k => $v) {
        if (trim((string)$v) === '') continue;
        $rows .= '<tr><td style="padding:9px 14px;color:#6b7785;font-size:13px;width:34%;border-bottom:1px solid #eef1f5">' . e($k) . '</td><td style="padding:9px 14px;font-size:14px;color:#1d2733;border-bottom:1px solid #eef1f5"><strong>' . e($v) . '</strong></td></tr>';
    }
    $inner = '<tr><td style="padding:28px 28px 8px">' . $p('Dear ' . e($name) . ',')
        . $p('Thank you for your interest in the <strong>' . e($f['short']) . '</strong> of <strong>' . e($jn) . '</strong>. We have received your application.')
        . $p('Our editorial office will review it and contact you by email. No further action is needed from you now.') . '</td></tr>'
        . '<tr><td style="padding:0 28px 8px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e9ee;border-radius:8px;border-collapse:separate">' . $rows . '</table></td></tr>'
        . '<tr><td style="padding:14px 28px 24px">' . $p('Please quote the reference number <strong>' . e($a['ref_code']) . '</strong> in any correspondence.') . $p('With best regards,<br><strong>Editorial Office</strong><br>' . e($jn)) . '</td></tr>';
    $text = "Dear $name,\n\nThank you for your interest in the " . $f['short'] . " of $jn. We have received your application (reference " . $a['ref_code'] . ").\n\nOur editorial office will review it and contact you by email. No further action is needed from you now.\n\nWith best regards,\nEditorial Office\n$jn\n" . url('') . "\n";
    return [$f['label'] . ' – application received (' . $a['ref_code'] . ') – ' . $jn, mail_wrap_html('Application received', $inner), $text];
}
function notify_application_received(array $a): void {
    $f = app_forms()[$a['form_type']];
    [$subj, $html, $text] = application_confirm_mail($a);
    $err = null; $replyTo = setting('submission_email') ?: setting('journal_email') ?: null;
    if (@send_mail($a['email'], $subj, $text, $err, $html, $replyTo)) q('UPDATE board_applications SET confirm_mail_sent = NOW() WHERE id = ?', [$a['id']]);
    else error_log('application confirmation mail: ' . $err);
    $to = setting('application_notify_email') ?: (setting('contact_notify_email') ?: (setting('submission_notify_email') ?: (setting('submission_email') ?: setting('journal_email'))));
    if ($to) {
        $body = "A new application was submitted on the website.\n\nForm: " . $f['label'] . "\nReference: " . $a['ref_code'] . "\nName: " . $a['full_name'] . " <" . $a['email'] . ">\nPhone: " . ($a['phone'] ?: '-')
            . "\nDesignation: " . ($a['designation'] ?: '-') . "\nInstitution: " . ($a['institution'] ?: '-') . "\nDepartment: " . ($a['department'] ?: '-') . "\nCountry: " . ($a['country'] ?: '-')
            . "\nQualification: " . ($a['qualification'] ?: '-') . "\nAreas of expertise: " . ($a['expertise'] ?: '-') . "\nORCID: " . ($a['orcid'] ?: '-') . "\nProfile link: " . ($a['profile_url'] ?: '-')
            . "\n\nMessage:\n" . $a['message'] . "\n\nOpen and reply in Admin > Applications: " . url('admin/') . '?m=applications&a=view&id=' . $a['id'] . "\n";
        $err2 = null;
        if (@send_mail($to, 'New application – ' . $f['label'] . ' – ' . $a['full_name'] . ' (' . $a['ref_code'] . ')', $body, $err2, null, $a['email'])) q('UPDATE board_applications SET notify_mail_sent = NOW() WHERE id = ?', [$a['id']]);
        else error_log('application admin mail: ' . $err2);
    }
}

// ---------- public route ----------
function route_apply(string $type): void {
    $forms = app_forms();
    if (!isset($forms[$type]) || !app_form_on($type) || !app_tables_ready()) not_found();   // OFF = the page does not exist for visitors
    $f = $forms[$type];
    $keys = ['full_name', 'email', 'phone', 'country', 'institution', 'department', 'designation', 'qualification', 'expertise', 'orcid', 'profile_url', 'message'];
    $old = array_fill_keys($keys, ''); $errors = [];
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        foreach ($keys as $k) { $old[$k] = trim((string)($_POST[$k] ?? '')); }
        if (trim((string)($_POST['website'] ?? '')) !== '') { header('Location: ' . url($f['slug']) . '?sent=1', true, 303); exit; }   // honeypot
        $ts = (int)($_POST['ts'] ?? 0); $tk = (string)($_POST['tk'] ?? '');
        if ($ts <= 0 || !hash_equals(form_token($ts), $tk) || time() - $ts > 14400) $errors[] = 'The form has expired. Please reload the page and fill it again.';
        elseif (time() - $ts < 4) $errors[] = 'Please take a moment to complete the form, then press Submit.';
        if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 150) $errors[] = 'Please enter your full name.';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) $errors[] = 'Please enter a valid email address.';
        if (strlen($old['phone']) > 40) $errors[] = 'The phone number is too long.';
        if ($old['country'] === '' || mb_strlen($old['country']) > 120) $errors[] = 'Please enter your country.';
        if (mb_strlen($old['institution']) < 2 || mb_strlen($old['institution']) > 255) $errors[] = 'Please enter your institution / affiliation.';
        if (mb_strlen($old['department']) > 190) $errors[] = 'The department is too long.';
        if (mb_strlen($old['designation']) < 2 || mb_strlen($old['designation']) > 190) $errors[] = 'Please enter your designation (for example Assistant Professor).';
        if (mb_strlen($old['qualification']) < 2 || mb_strlen($old['qualification']) > 255) $errors[] = 'Please enter your highest qualification.';
        if (mb_strlen($old['expertise']) < 3 || mb_strlen($old['expertise']) > 500) $errors[] = 'Please enter your areas of expertise (comma separated, up to 500 characters).';
        if ($old['orcid'] !== '') { $old['orcid'] = normalize_orcid($old['orcid']); if (!valid_orcid($old['orcid'])) $errors[] = 'ORCID iD must look like 0000-0002-1825-0097 (or leave it empty).'; }
        if ($old['profile_url'] !== '' && (!preg_match('#^https?://[^\s]+$#i', $old['profile_url']) || strlen($old['profile_url']) > 255)) $errors[] = 'The profile link must start with http:// or https:// (or leave it empty).';
        if (mb_strlen($old['message']) < 20) $errors[] = 'Please tell us a little more about yourself (at least 20 characters).';
        if (mb_strlen($old['message']) > 3000) $errors[] = 'The message is too long (maximum 3000 characters).';
        if (empty($_POST['confirm'])) $errors[] = 'Please confirm that the information is correct.';
        if (!$errors) {
            try {
                if ((int)val('SELECT COUNT(*) FROM board_applications WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [client_ip()]) >= 3) $errors[] = 'Too many applications from your connection. Please try again later.';
                elseif ((int)val("SELECT COUNT(*) FROM board_applications WHERE form_type = ? AND email = ? AND created_at > (NOW() - INTERVAL 1 DAY)", [$type, $old['email']]) > 0) $errors[] = 'We already received an application from this email address today. We will contact you soon.';
                else {
                    q('INSERT INTO board_applications (form_type, full_name, email, phone, country, institution, department, designation, qualification, expertise, orcid, profile_url, message, ip, user_agent) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                      [$type, $old['full_name'], $old['email'], $old['phone'] ?: null, $old['country'], $old['institution'], $old['department'] ?: null, $old['designation'], $old['qualification'], $old['expertise'],
                       $old['orcid'] ?: null, $old['profile_url'] ?: null, $old['message'], client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
                    $id = last_id(); $ref = $f['prefix'] . '-' . date('Y') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
                    q('UPDATE board_applications SET ref_code = ? WHERE id = ?', [$ref, $id]);
                    notify_application_received(row('SELECT * FROM board_applications WHERE id = ?', [$id]));
                    header('Location: ' . url($f['slug']) . '?sent=1#form', true, 303); exit;
                }
            } catch (Throwable $e) { error_log('application form: ' . $e->getMessage()); $errors[] = 'Sorry, your application could not be saved. Please email us directly.'; }
        }
    }
    render('apply', ['type' => $type, 'f' => $f, 'formErrors' => $errors, 'formOld' => $old, 'formSent' => isset($_GET['sent']),
        'intro' => trim(setting($f['intro_key'])) !== '' ? setting($f['intro_key']) : $f['intro'],
        'title' => $f['label'] . ' – ' . setting('journal_name'), 'description' => $f['label'] . ' at ' . setting('journal_name') . '.',
        'canonical' => url($f['slug']), 'crumbs' => [[$f['label'], '']]]);
}
/** Buttons shown on the Editorial Board / Reviewer Panel pages and on the home page (only forms that are ON). */
function app_form_links(): array {
    $o = [];
    foreach (app_forms() as $t => $f) { if (app_form_on($t)) $o[$t] = ['label' => $f['label'], 'url' => url($f['slug'])]; }
    return $o;
}
