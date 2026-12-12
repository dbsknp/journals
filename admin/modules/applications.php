<?php
// Applications from the public forms "Join Editorial Management Board" and "Become a Reviewer": ON/OFF, inbox, status, replies.
ensure_applications_tables();
$isAdmin = (admin_user()['role'] ?? '') === 'admin';
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
$forms = app_forms();

if (is_post() && $act === 'toggle') {
    csrf_verify();
    if (!$isAdmin) { http_response_code(403); exit('You do not have permission to change settings.'); }
    $t = (string)($_GET['f'] ?? '');
    if (isset($forms[$t])) { $on = app_form_on($t); save_setting($forms[$t]['setting'], $on ? '0' : '1'); log_activity('settings_save', $forms[$t]['setting'] . ($on ? ' OFF' : ' ON')); flash('“' . $forms[$t]['label'] . '” form is now ' . ($on ? 'OFF (hidden)' : 'ON (visible)') . '.'); }
    $r = post('r'); redirect(aurl($r === 'dashboard' ? 'dashboard' : 'applications'));
}
if (is_post() && $act === 'texts') {
    csrf_verify();
    if (!$isAdmin) { http_response_code(403); exit('You do not have permission to change settings.'); }
    foreach ($forms as $f) save_setting($f['intro_key'], clean_html((string)($_POST[$f['intro_key']] ?? '')));
    $ne = post('application_notify_email');
    if ($ne !== '' && !filter_var($ne, FILTER_VALIDATE_EMAIL)) flash('The notification email is not valid.', 'danger');
    else { save_setting('application_notify_email', $ne); flash('Saved.'); }
    redirect(aurl('applications'));
}
if (is_post() && in_array($act, ['delete', 'status', 'note', 'reply', 'unread'], true)) {
    csrf_verify();
    $m = row('SELECT * FROM board_applications WHERE id = ?', [$id]);
    if (!$m) { flash('Application not found.', 'danger'); redirect(aurl('applications')); }
    if ($act === 'delete') { q('DELETE FROM application_replies WHERE application_id = ?', [$id]); q('DELETE FROM board_applications WHERE id = ?', [$id]); log_activity('application_delete', '#' . $id); flash('Application deleted.'); redirect(aurl('applications')); }
    if ($act === 'unread') { q('UPDATE board_applications SET is_read = 0 WHERE id = ?', [$id]); redirect(aurl('applications')); }
    if ($act === 'status') { $s = post('status'); if (isset(app_statuses()[$s])) { q('UPDATE board_applications SET status = ? WHERE id = ?', [$s, $id]); flash('Status updated.'); } }
    if ($act === 'note') { q('UPDATE board_applications SET admin_note = ? WHERE id = ?', [mb_substr((string)($_POST['admin_note'] ?? ''), 0, 4000) ?: null, $id]); flash('Note saved.'); }
    if ($act === 'reply') {
        $subj = mb_substr(post('reply_subject'), 0, 255); $msg = trim((string)($_POST['reply_message'] ?? '')); $err = null;
        if ($subj === '' || $msg === '') flash('Enter a subject and a message.', 'danger');
        else {
            $ok = send_admin_reply($m['email'], $m['full_name'], $subj, $msg, $err);
            q('INSERT INTO application_replies (application_id, subject, message, sent_by, mail_ok, mail_error) VALUES (?,?,?,?,?,?)', [$id, $subj, $msg, admin_user()['username'] ?? null, $ok ? 1 : 0, $ok ? null : mb_substr((string)$err, 0, 255)]);
            if ($ok) { log_activity('application_reply', '#' . $id); flash('Reply sent to ' . $m['email'] . '.'); if ($m['status'] === 'new') q("UPDATE board_applications SET status = 'in_review' WHERE id = ?", [$id]); }
            else flash('Email could not be sent: ' . $err . ' (the reply is saved in the history).', 'danger');
        }
    }
    redirect(aurl('applications', ['a' => 'view', 'id' => $id]));
}

if ($act === 'view') {
    $m = row('SELECT * FROM board_applications WHERE id = ?', [$id]);
    if (!$m) { flash('Application not found.', 'danger'); redirect(aurl('applications')); }
    if (!$m['is_read']) q('UPDATE board_applications SET is_read = 1 WHERE id = ?', [$id]);
    $f = $forms[$m['form_type']]; $reps = rows('SELECT * FROM application_replies WHERE application_id = ? ORDER BY id DESC', [$id]);
    admin_header($f['label'] . ' – ' . $m['full_name'], 'applications'); ?>
<div class="card-a">
<dl class="info" style="display:grid;grid-template-columns:150px 1fr;gap:6px 12px">
<dt>Reference</dt><dd><strong><?= e($m['ref_code']) ?></strong> · <?= e($f['label']) ?></dd>
<dt>Name</dt><dd><strong><?= e($m['full_name']) ?></strong></dd>
<dt>Email</dt><dd><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></dd>
<dt>Phone</dt><dd><?= e($m['phone'] ?: '—') ?></dd>
<dt>Designation</dt><dd><?= e($m['designation'] ?: '—') ?></dd>
<dt>Institution</dt><dd><?= e(implode(', ', array_filter([$m['department'], $m['institution'], $m['country']], 'nonempty'))) ?></dd>
<dt>Qualification</dt><dd><?= e($m['qualification'] ?: '—') ?></dd>
<dt>Expertise</dt><dd><?= e($m['expertise'] ?: '—') ?></dd>
<dt>ORCID</dt><dd><?= $m['orcid'] ? '<a href="https://orcid.org/' . e($m['orcid']) . '" target="_blank" rel="noopener">' . e($m['orcid']) . '</a>' : '—' ?></dd>
<dt>Profile link</dt><dd><?= $m['profile_url'] ? '<a href="' . e($m['profile_url']) . '" target="_blank" rel="noopener">' . e($m['profile_url']) . '</a>' : '—' ?></dd>
<dt>Received</dt><dd><?= e($m['created_at']) ?> <span class="small muted">· confirmation email to applicant: <?= $m['confirm_mail_sent'] ? 'sent ' . e($m['confirm_mail_sent']) : 'not sent' ?> · notification to admin: <?= $m['notify_mail_sent'] ? 'sent ' . e($m['notify_mail_sent']) : 'not sent' ?></span></dd>
</dl>
<h2>Message</h2>
<div style="background:#fafbfd;border:1px solid var(--line);border-radius:6px;padding:14px 16px;white-space:pre-wrap;word-break:break-word"><?= e($m['message']) ?></div>

<h2>Status</h2>
<form method="post" class="form" action="<?= e(aurl('applications', ['a' => 'status', 'id' => $id])) ?>"><?= csrf_field() ?>
<?= fld('Status', 'status', $m['status'], ['type' => 'select', 'options' => app_statuses()]) ?><button class="btn btn-light" type="submit">Update status</button></form>

<h2>Reply to the applicant</h2>
<form method="post" class="form" action="<?= e(aurl('applications', ['a' => 'reply', 'id' => $id])) ?>"><?= csrf_field() ?>
<?= fld('To', 'reply_to_show', $m['email'], ['attrs' => 'disabled']) ?><?= fld('Subject', 'reply_subject', 'Re: ' . $f['label'] . ' – ' . $m['ref_code'], ['required' => 1]) ?>
<?= fld('Message', 'reply_message', '', ['type' => 'textarea', 'rows' => 6, 'required' => 1]) ?><p><button class="btn" type="submit">Send reply</button></p></form>
<?php if ($reps): ?><h3>Replies sent</h3><?php foreach ($reps as $r): ?><div style="border:1px solid var(--line);border-left:4px solid <?= $r['mail_ok'] ? '#1b7a3d' : '#b3261e' ?>;border-radius:6px;padding:10px 14px;margin-bottom:8px"><div class="small muted"><?= e($r['created_at']) ?> · <?= e($r['sent_by'] ?: 'admin') ?> · <?= $r['mail_ok'] ? 'email sent' : 'NOT sent: ' . e($r['mail_error']) ?></div><strong><?= e($r['subject']) ?></strong><div style="white-space:pre-wrap"><?= e($r['message']) ?></div></div><?php endforeach; endif; ?>

<h2>Internal note</h2>
<form method="post" class="form" action="<?= e(aurl('applications', ['a' => 'note', 'id' => $id])) ?>"><?= csrf_field() ?>
<?= fld('Note (only visible here)', 'admin_note', $m['admin_note'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?><button class="btn btn-light" type="submit">Save note</button></form>
<p style="margin-top:14px"><a class="btn btn-light" href="<?= e(aurl('applications')) ?>">← Back to all applications</a>
<?= confirm_form(aurl('applications', ['a' => 'unread', 'id' => $id]), [], 'Mark as unread', 'Mark as unread?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('applications', ['a' => 'delete', 'id' => $id]), [], 'Delete', 'Delete this application and its replies?') ?></p></div>
<?php admin_footer(); exit; }

$ft = (string)($_GET['t'] ?? ''); $fs = (string)($_GET['s'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 30; $w = []; $pa = [];
if (isset($forms[$ft])) { $w[] = 'form_type = ?'; $pa[] = $ft; } else $ft = '';
if (isset(app_statuses()[$fs])) { $w[] = 'status = ?'; $pa[] = $fs; } else $fs = '';
$where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
$total = (int)val("SELECT COUNT(*) FROM board_applications $where", $pa);
$list = rows("SELECT id, form_type, ref_code, full_name, email, institution, country, expertise, status, is_read, created_at FROM board_applications $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $pa);
admin_header('Board & Reviewer Applications', 'applications'); ?>
<?= application_toggle_box('editorial') ?>
<?= application_toggle_box('reviewer') ?>
<form method="get" class="filters"><input type="hidden" name="m" value="applications">
<select name="t"><option value="">All forms</option><?php foreach ($forms as $k => $f) echo '<option value="' . e($k) . '"' . ($ft === $k ? ' selected' : '') . '>' . e($f['label']) . '</option>'; ?></select>
<select name="s"><option value="">All statuses</option><?php foreach (app_statuses() as $k => $l) echo '<option value="' . e($k) . '"' . ($fs === $k ? ' selected' : '') . '>' . e($l) . '</option>'; ?></select>
<button class="btn btn-light" type="submit">Filter</button> <span class="muted small">Total: <?= $total ?></span></form>
<table class="tbl"><tr><th>Date</th><th>Form</th><th>Applicant</th><th>Expertise</th><th>Status</th><th></th></tr>
<?php foreach ($list as $a): ?><tr style="<?= $a['is_read'] ? '' : 'font-weight:700;background:#fffbea' ?>"><td class="small nowrap"><?= e($a['created_at']) ?></td><td class="small"><?= e($forms[$a['form_type']]['label']) ?><div class="muted"><?= e($a['ref_code']) ?></div></td>
<td><a href="<?= e(aurl('applications', ['a' => 'view', 'id' => $a['id']])) ?>"><?= e($a['full_name']) ?></a><div class="small muted" style="font-weight:400"><?= e($a['email']) ?> · <?= e($a['institution']) ?>, <?= e($a['country']) ?></div></td>
<td class="small" style="font-weight:400"><?= e(mb_strimwidth((string)$a['expertise'], 0, 90, '…')) ?></td><td><?= e(app_statuses()[$a['status']]) ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('applications', ['a' => 'view', 'id' => $a['id']])) ?>">Open / reply</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="6" class="muted">No applications yet.</td></tr>'; ?></table>
<?= pager($total, $per, $page, ['m' => 'applications', 't' => $ft, 's' => $fs]) ?>
<?php if ($isAdmin): ?><form method="post" class="form" action="<?= e(aurl('applications', ['a' => 'texts'])) ?>"><?= csrf_field() ?><fieldset><legend>Form texts and notification email</legend>
<?= fld('Admin notification email (empty = contact / journal email)', 'application_notify_email', setting('application_notify_email'), ['type' => 'email']) ?>
<?php foreach ($forms as $f): ?><?= fld('Introduction shown above the “' . $f['label'] . '” form (HTML allowed; empty = default text)', $f['intro_key'], setting($f['intro_key']), ['type' => 'textarea', 'rows' => 3]) ?><?php endforeach; ?>
<button class="btn btn-light" type="submit">Save</button></fieldset></form><?php endif; ?>
<?php admin_footer();
