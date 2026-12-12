<?php
// Peer review (external reviewers): choose reviewers for a manuscript that is Under review, track invitations, acceptance,
// PDF delivery and submitted reviews. Editors (role) cannot open this module; Publisher and Administrator can.
reviews_ready();
$isAdmin = admin_role() === 'admin';
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
$manageUrl = function (int $sid) { return aurl('reviews', ['a' => 'manage', 'id' => $sid]); };

// ---------- actions ----------
if (is_post()) {
    csrf_verify();
    if ($act === 'settings') {
        if (!$isAdmin) { http_response_code(403); exit('You do not have permission to change settings.'); }
        $days = max(3, min(120, (int)post('review_default_days'))); $rem = max(0, min(30, (int)post('review_reminder_days')));
        $em = post('review_editor_email'); $so = post('soffice_path');
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) { flash('The editor notification email is not valid.', 'danger'); redirect(aurl('reviews', ['a' => 'settings'])); }
        if ($so !== '' && !preg_match('~^[A-Za-z0-9_./\-]{1,200}$~', $so)) { flash('The LibreOffice path may only contain letters, digits and / . _ -', 'danger'); redirect(aurl('reviews', ['a' => 'settings'])); }
        save_setting('review_default_days', (string)$days); save_setting('review_reminder_days', (string)$rem); save_setting('review_editor_email', $em); save_setting('soffice_path', $so);
        flash('Peer review settings saved.'); redirect(aurl('reviews', ['a' => 'settings']));
    }
    if ($act === 'run_reminders') { flash(review_run_reminders(true) . ' reminder email(s) sent.'); redirect(aurl('reviews', ['a' => 'settings'])); }
    if ($act === 'assign_send') {
        $s = review_sub($id);
        if (!$s) { flash('Manuscript not found.', 'danger'); redirect(aurl('reviews')); }
        if ($s['status'] !== 'under_review') { flash('Invitations can only be sent while the manuscript status is “Under review”.', 'danger'); redirect($manageUrl($id)); }
        $due = (string)($_POST['due_date'] ?? '');
        if (!valid_date($due) || $due < date('Y-m-d') || $due > date('Y-m-d', strtotime('+400 days'))) { flash('Choose a review deadline between today and 400 days from now.', 'danger'); redirect(aurl('reviews', ['a' => 'assign', 'id' => $id])); }
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1500);
        $targets = []; $errs = [];
        foreach ((array)($_POST['pick'] ?? []) as $key) {
            $r = review_resolve_pick((string)$key, $s);
            if (!$r) { $errs[] = 'A selected person could not be found.'; continue; }
            $em = strtolower(trim($r['email']));
            if (!filter_var($em, FILTER_VALIDATE_EMAIL)) { $errs[] = $r['name'] . ' has no valid email address.'; continue; }
            $r['email'] = $em; $targets[$em] = $r;
        }
        $nn = (array)($_POST['new_name'] ?? []); $ne = (array)($_POST['new_email'] ?? []);
        foreach ($nn as $i => $nm) {
            $nm = trim((string)$nm); $em = strtolower(trim((string)($ne[$i] ?? '')));
            if ($nm === '' && $em === '') continue;
            if (mb_strlen($nm) < 2 || mb_strlen($nm) > 190 || !filter_var($em, FILTER_VALIDATE_EMAIL)) { $errs[] = 'New reviewer “' . $nm . ' <' . $em . '>”: enter a name and a valid email address.'; continue; }
            if (!isset($targets[$em])) $targets[$em] = ['name' => $nm, 'email' => $em, 'institution' => '', 'expertise' => '', 'source' => 'manual', 'ref' => null];
        }
        if ($errs) { foreach ($errs as $er) flash($er, 'danger'); redirect(aurl('reviews', ['a' => 'assign', 'id' => $id])); }
        if (!$targets) { flash('Select at least one reviewer or add a new reviewer.', 'danger'); redirect(aurl('reviews', ['a' => 'assign', 'id' => $id])); }
        $sent = 0; $problems = [];
        foreach ($targets as $t) { [$ok, $m] = review_invite($s, $t, $due, $note); if ($ok) $sent++; else $problems[] = $m; }
        log_activity('review_invite', $s['ref_code'] . ' sent=' . $sent);
        flash($sent . ' invitation(s) sent (the manuscript file is delivered only after a reviewer accepts).' . ($problems ? ' ' . implode(' ', $problems) : ''), $problems && !$sent ? 'danger' : ($problems ? 'warning' : 'success'));
        redirect($manageUrl($id));
    }
    if (in_array($act, ['resend', 'resend_pdf', 'remind', 'remove'], true)) {
        $a = review_assignment($id);
        if (!$a) { flash('Reviewer assignment not found.', 'danger'); redirect(aurl('reviews')); }
        if ($act === 'resend') [$ok, $m] = review_resend_invite($id);
        elseif ($act === 'resend_pdf') [$ok, $m] = ($a['status'] === 'accepted' && !$a['removed_at']) ? review_deliver_pdf($id) : [false, 'The PDF can only be sent to a reviewer who accepted and has not yet submitted.'];
        elseif ($act === 'remind') {
            $s = review_sub((int)$a['submission_id']);
            $ok = $a['status'] === 'accepted' && !$a['removed_at'] && $s && review_send_reminder($a, $s, !empty($a['due_date']) && $a['due_date'] < date('Y-m-d'));
            if ($ok) { q('UPDATE review_assignments SET last_reminder_at = NOW(), reminder_count = reminder_count + 1 WHERE id = ?', [$id]); review_event($id, (int)$a['submission_id'], 'reminder_manual', ''); }
            $m = $ok ? 'Reminder sent.' : 'The reminder could not be sent (the reviewer must have accepted and not yet submitted).';
        } else [$ok, $m] = review_remove($id);
        flash($m, $ok ? 'success' : 'danger'); redirect($manageUrl((int)$a['submission_id']));
    }
}

// ---------- pages ----------
if ($act === 'assign') {
    $s = review_sub($id);
    if (!$s) { flash('Manuscript not found.', 'danger'); redirect(aurl('reviews')); }
    $cands = review_candidates($s); $auths = review_author_candidates($s);
    $taken = []; foreach (rows('SELECT reviewer_email FROM review_assignments WHERE submission_id = ? AND removed_at IS NULL', [$id]) as $r) $taken[strtolower($r['reviewer_email'])] = 1;
    $matches = count(array_filter($cands, function ($c) { return $c['score'] > 0; }));
    $days = max(3, min(120, (int)setting('review_default_days', '21')));
    admin_header('Choose reviewers – ' . ($s['ref_code'] ?: $s['id']), 'reviews'); ?>
<p><a href="<?= e($manageUrl($id)) ?>">← Reviewer tracking for this manuscript</a></p>
<?php if ($s['status'] !== 'under_review'): ?><div class="alert alert-danger">This manuscript is <strong><?= e($s['status']) ?></strong>. Set its status to “Under review” in <a href="<?= e(aurl('submissions', ['a' => 'view', 'id' => $id])) ?>">Submissions</a> before sending invitations.</div><?php endif; ?>
<div class="card-a"><p><strong><?= e($s['ref_code']) ?></strong> — <?= e($s['title']) ?></p><p class="small muted">Subject / keywords: <?= e(review_subject_area($s)) ?></p></div>
<form method="post" class="form" id="assignForm" action="<?= e(aurl('reviews', ['a' => 'assign_send', 'id' => $id])) ?>"><?= csrf_field() ?>
<h2>1. Reviewers matched to the subject</h2>
<p class="muted small">From the Reviewer Panel and from the reviewer registration forms, ranked by how well their expertise matches the title, keywords and abstract. <?= $matches ?> of <?= count($cands) ?> match.</p>
<p><input type="search" id="rvFilter" placeholder="Filter by name, email or expertise" style="max-width:320px"> <label class="chk"><input type="checkbox" id="rvOnlyMatch"<?= $matches ? ' checked' : '' ?>> Show matching reviewers only</label></p>
<table class="tbl" id="rvTable"><tr><th></th><th>Reviewer</th><th>Email</th><th>Subject expertise</th><th>Institution</th><th>Source</th><th>Match</th></tr>
<?php foreach ($cands as $c): $dis = $c['email'] === '' || !filter_var($c['email'], FILTER_VALIDATE_EMAIL) || isset($taken[$c['email']]); ?>
<tr data-score="<?= (int)$c['score'] ?>" data-text="<?= e(mb_strtolower($c['name'] . ' ' . $c['email'] . ' ' . $c['expertise'])) ?>"><td><input type="checkbox" name="pick[]" value="<?= e($c['key']) ?>" data-name="<?= e($c['name']) ?>" data-email="<?= e($c['email']) ?>"<?= $dis ? ' disabled' : '' ?>></td>
<td><strong><?= e($c['name']) ?></strong></td><td class="small"><?= $c['email'] !== '' ? e($c['email']) : '<span class="muted">no email</span>' ?><?= isset($taken[$c['email']]) ? '<div class="muted">already invited</div>' : '' ?></td>
<td class="small"><?= e($c['expertise'] ?: '—') ?></td><td class="small"><?= e($c['institution'] ?: '—') ?></td><td class="small"><?= e(implode(' + ', array_unique($c['sources']))) ?></td>
<td class="small"><?= $c['score'] > 0 ? '<strong>' . (int)$c['score'] . '</strong><div class="muted">' . e(implode(', ', array_slice($c['matched'], 0, 5))) . '</div>' : '<span class="muted">—</span>' ?></td></tr>
<?php endforeach; if (!$cands) echo '<tr><td colspan="7" class="muted">No reviewers found in the Reviewer Panel or registration forms. Add a new reviewer below.</td></tr>'; ?></table>
<h2>2. Authors / co-authors (optional)</h2>
<p class="muted small">Never selected automatically. Tick a person only if you want to invite them as a reviewer.</p>
<table class="tbl"><tr><th></th><th>Name</th><th>Email</th><th>Role</th><th>Institution</th></tr>
<?php foreach ($auths as $c): $dis = !filter_var($c['email'], FILTER_VALIDATE_EMAIL) || isset($taken[$c['email']]); ?><tr><td><input type="checkbox" name="pick[]" value="<?= e($c['key']) ?>" data-name="<?= e($c['name']) ?>" data-email="<?= e($c['email']) ?>"<?= $dis ? ' disabled' : '' ?>></td><td><strong><?= e($c['name']) ?></strong></td><td class="small"><?= e($c['email'] ?: '—') ?></td><td class="small"><?= e($c['role']) ?></td><td class="small"><?= e($c['institution'] ?: '—') ?></td></tr><?php endforeach; ?></table>
<h2>3. Add a new reviewer</h2>
<div id="newRows"><div class="grid2 nr"><?= fld('Name', 'new_name[]', '', ['attrs' => 'maxlength="190"']) ?><?= fld('Email', 'new_email[]', '', ['type' => 'email', 'attrs' => 'maxlength="190"']) ?></div></div>
<p><button type="button" class="btn btn-sm btn-light" id="addRow">+ Add another reviewer</button></p>
<h2>4. Selected recipients</h2>
<div class="card-a" id="selBox"><span class="muted">Nobody selected yet.</span></div>
<h2>5. Deadline and message</h2>
<div class="grid2"><?= fld('Expected review deadline', 'due_date', date('Y-m-d', strtotime('+' . $days . ' days')), ['type' => 'date']) ?></div>
<?= fld('Message to the reviewers (optional)', 'note', '', ['type' => 'textarea', 'rows' => 3, 'attrs' => 'maxlength="1500"', 'help' => 'Added to the invitation email. The invitation never contains the manuscript file; reviewers receive the PDF only after they accept.']) ?>
<p><button class="btn" type="submit"<?= $s['status'] !== 'under_review' ? ' disabled' : '' ?>>Send invitations</button> <a class="btn btn-light" href="<?= e($manageUrl($id)) ?>">Cancel</a></p></form>
<script>
(function(){
var f=document.getElementById('assignForm'),box=document.getElementById('selBox'),rows=document.getElementById('newRows');
function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML}
function refresh(){var items=[],i;
var cb=f.querySelectorAll('input[name="pick[]"]:checked');for(i=0;i<cb.length;i++)items.push({n:cb[i].getAttribute('data-name'),e:cb[i].getAttribute('data-email'),el:cb[i]});
var nr=rows.querySelectorAll('.nr');for(i=0;i<nr.length;i++){var n=nr[i].querySelector('input[type=text],input[name="new_name[]"]'),m=nr[i].querySelector('input[type=email]');if(n&&m&&(n.value.trim()||m.value.trim()))items.push({n:n.value.trim()||'(name?)',e:m.value.trim()||'(email?)',row:nr[i]})}
if(!items.length){box.innerHTML='<span class="muted">Nobody selected yet.</span>';return}
box.innerHTML='';items.forEach(function(it){var s=document.createElement('span');s.className='rv-chip';s.innerHTML=esc(it.n)+' &lt;'+esc(it.e)+'&gt; ';var b=document.createElement('button');b.type='button';b.textContent='× remove';b.className='rv-x';b.onclick=function(){if(it.el){it.el.checked=false}else{it.row.querySelectorAll('input').forEach(function(x){x.value=''})}refresh()};s.appendChild(b);box.appendChild(s)})}
f.addEventListener('change',refresh);f.addEventListener('input',refresh);
document.getElementById('addRow').onclick=function(){var c=rows.querySelector('.nr').cloneNode(true);c.querySelectorAll('input').forEach(function(x){x.value=''});rows.appendChild(c)};
var flt=document.getElementById('rvFilter'),only=document.getElementById('rvOnlyMatch');
function filt(){var q=flt.value.toLowerCase(),tr=document.querySelectorAll('#rvTable tr[data-text]'),i;for(i=0;i<tr.length;i++){var ok=tr[i].getAttribute('data-text').indexOf(q)>-1&&(!only.checked||parseInt(tr[i].getAttribute('data-score'))>0);tr[i].style.display=ok?'':'none'}}
flt.addEventListener('input',filt);only.addEventListener('change',filt);filt();refresh();
})();
</script>
<?php admin_footer(); exit; }

if ($act === 'review') {
    $a = review_assignment($id); $rep = $a ? row('SELECT * FROM review_reports WHERE assignment_id = ?', [$id]) : null;
    if (!$a || !$rep) { flash('This review has not been submitted yet.', 'warning'); redirect($a ? $manageUrl((int)$a['submission_id']) : aurl('reviews')); }
    $s = review_sub((int)$a['submission_id']); $rat = json_decode((string)$rep['ratings'], true) ?: [];
    admin_header('Review – ' . $a['reviewer_name'], 'reviews'); ?>
<p><a href="<?= e($manageUrl((int)$a['submission_id'])) ?>">← Reviewer tracking</a></p>
<div class="card-a"><dl style="display:grid;grid-template-columns:190px 1fr;gap:6px 12px"><dt>Manuscript</dt><dd><strong><?= e($s['ref_code']) ?></strong> — <?= e($s['title']) ?></dd><dt>Reviewer</dt><dd><?= e($a['reviewer_name']) ?> &lt;<?= e($a['reviewer_email']) ?>&gt;</dd><dt>Submitted</dt><dd><?= e($rep['submitted_at']) ?></dd><dt>Final recommendation</dt><dd><strong><?= e(review_recs()[$rep['recommendation']] ?? $rep['recommendation']) ?></strong></dd></dl>
<?php if ($rat): ?><h2>Ratings</h2><table class="tbl"><?php foreach (review_criteria() as $i => $c): if (empty($rat[$i])) continue; ?><tr><td><?= ($i + 1) ?>. <?= e($c[0]) ?></td><td><strong><?= e(review_ratings()[$rat[$i]] ?? $rat[$i]) ?></strong></td></tr><?php endforeach; ?></table><?php endif; ?>
<?php foreach (['major_comments' => 'Major comments', 'minor_comments' => 'Minor comments', 'suggestions' => 'Suggestions for improvement'] as $k => $l): if (trim((string)$rep[$k]) === '') continue; ?><h2><?= e($l) ?></h2><div style="background:#fafbfd;border:1px solid var(--line);border-radius:6px;padding:12px 14px;white-space:pre-wrap;word-break:break-word"><?= e($rep[$k]) ?></div><?php endforeach; ?>
<?php if (trim((string)$rep['confidential_comments']) !== ''): ?><h2>Confidential comments to the editor <span class="muted small">(not for the authors)</span></h2><div style="background:#fff8e6;border:1px solid #ecd9a0;border-radius:6px;padding:12px 14px;white-space:pre-wrap;word-break:break-word"><?= e($rep['confidential_comments']) ?></div><?php endif; ?></div>
<?php admin_footer(); exit; }

if ($act === 'settings') {
    if (!$isAdmin) { http_response_code(403); exit('You do not have permission to open the settings.'); }
    $bin = docpdf_office_bin();
    admin_header('Peer review settings', 'reviews'); ?>
<form method="post" class="form" action="<?= e(aurl('reviews', ['a' => 'settings'])) ?>"><?= csrf_field() ?><fieldset><legend>Peer review settings</legend>
<div class="grid3"><?= fld('Default review time (days)', 'review_default_days', setting('review_default_days', '21'), ['type' => 'number', 'attrs' => 'min="3" max="120"']) ?>
<?= fld('Send a reminder this many days before the deadline', 'review_reminder_days', setting('review_reminder_days', '3'), ['type' => 'number', 'attrs' => 'min="0" max="30"', 'help' => '0 = only overdue reminders.']) ?>
<?= fld('Editor email for review notifications', 'review_editor_email', setting('review_editor_email'), ['type' => 'email', 'help' => 'Empty = submission / journal email.']) ?></div>
<?= fld('LibreOffice program path (optional)', 'soffice_path', setting('soffice_path'), ['attrs' => 'placeholder="/usr/bin/soffice"', 'help' => 'Used to convert Word manuscripts to PDF. Empty = detect automatically.']) ?>
<button class="btn" type="submit">Save</button></fieldset></form>
<div class="card-a"><h2>Word to PDF conversion on this server</h2>
<ul><li>LibreOffice: <strong><?= $bin ? 'found (' . e($bin) . ') – full-fidelity conversion' : 'not found' ?></strong></li><li>Program execution allowed: <strong><?= docpdf_exec_ok() ? 'yes' : 'no (disabled by the host)' ?></strong></li>
<li>PHP zip extension: <strong><?= class_exists('ZipArchive') ? 'yes' : 'no' ?></strong></li></ul>
<p class="small muted">Without LibreOffice, simple .docx manuscripts (text, headings, lists, tables) are converted by the built-in converter. Manuscripts with images, equations, notes, tracked changes or special symbols, and old .doc files, are <strong>not</strong> converted: the editor is notified and nothing incomplete is sent. PDF manuscripts are always sent as uploaded.</p></div>
<div class="card-a"><h2>Deadline reminders</h2><p class="small">Reminders are sent automatically (checked hourly whenever the site or this panel is used). For exact timing add a cron job calling:</p><p><code><?= e(url('review/cron') . '?key=' . setting('review_cron_key')) ?></code></p>
<form method="post" action="<?= e(aurl('reviews', ['a' => 'run_reminders'])) ?>"><?= csrf_field() ?><button class="btn btn-light" type="submit">Send due reminders now</button></form></div>
<?php admin_footer(); exit; }

if ($act === 'manage') {
    $s = review_sub($id);
    if (!$s) { flash('Manuscript not found.', 'danger'); redirect(aurl('reviews')); }
    $as = rows('SELECT a.*, r.recommendation FROM review_assignments a LEFT JOIN review_reports r ON r.assignment_id = a.id WHERE a.submission_id = ? ORDER BY (a.removed_at IS NOT NULL), a.id', [$id]);
    $ev = rows('SELECT e.*, a.reviewer_email FROM review_events e LEFT JOIN review_assignments a ON a.id = e.assignment_id WHERE e.submission_id = ? ORDER BY e.id DESC LIMIT 80', [$id]);
    admin_header('Reviewers – ' . ($s['ref_code'] ?: $s['id']), 'reviews'); ?>
<p><a href="<?= e(aurl('reviews')) ?>">← All manuscripts</a> · <a href="<?= e(aurl('submissions', ['a' => 'view', 'id' => $id])) ?>">Open submission</a></p>
<div class="card-a"><p><strong><?= e($s['ref_code']) ?></strong> — <?= e($s['title']) ?> <span class="st"><?= e($s['status']) ?></span></p>
<p><?= $s['status'] === 'under_review' ? '<a class="btn" href="' . e(aurl('reviews', ['a' => 'assign', 'id' => $id])) . '">+ Add reviewers</a>' : '<span class="muted">Set the status to “Under review” to invite reviewers.</span>' ?></p></div>
<table class="tbl"><tr><th>Reviewer</th><th>Invitation</th><th>Response</th><th>PDF delivery</th><th>Review</th><th>Recommendation</th><th></th></tr>
<?php foreach ($as as $a): $st = review_status($a); ?><tr<?= $a['removed_at'] ? ' class="off"' : '' ?>>
<td><strong><?= e($a['reviewer_name']) ?></strong><div class="small"><a href="mailto:<?= e($a['reviewer_email']) ?>"><?= e($a['reviewer_email']) ?></a></div><div class="small muted"><?= e($a['source']) ?><?= $a['institution'] ? ' · ' . e($a['institution']) : '' ?></div></td>
<td class="small nowrap"><?= e(substr((string)$a['invited_at'], 0, 16)) ?><div class="muted"><?= $a['invite_sent_at'] ? 'email sent' : '<span style="color:#9b1c14">email not delivered</span>' ?><?= (int)$a['invite_count'] > 1 ? ' · ×' . (int)$a['invite_count'] : '' ?></div><div class="muted">Due <?= e(review_date($a['due_date'])) ?></div></td>
<td class="small"><?= $a['status'] === 'declined' ? 'Declined' : (in_array($a['status'], ['accepted', 'submitted'], true) ? 'Accepted' : 'Waiting') ?><div class="muted"><?= $a['responded_at'] ? e(substr((string)$a['responded_at'], 0, 16)) : '' ?></div><?= $a['decline_reason'] ? '<div class="muted">' . e(mb_strimwidth((string)$a['decline_reason'], 0, 80, '…')) . '</div>' : '' ?></td>
<td class="small"><?= $a['pdf_status'] === 'sent' ? '<span style="color:#17653a"><strong>Sent</strong></span><div class="muted">' . e(substr((string)$a['pdf_sent_at'], 0, 16)) . '</div>' : ($a['pdf_status'] === 'failed' ? '<span style="color:#9b1c14"><strong>Failed</strong></span><div class="muted">' . e(mb_strimwidth((string)$a['pdf_error'], 0, 90, '…')) . '</div>' : '<span class="muted">not sent</span>') ?></td>
<td><?= review_badge($a) ?><div class="small muted"><?= $a['submitted_at'] ? e(substr((string)$a['submitted_at'], 0, 16)) : '' ?></div></td>
<td class="small"><?= $a['recommendation'] ? '<strong>' . e(review_recs()[$a['recommendation']]) . '</strong><div><a href="' . e(aurl('reviews', ['a' => 'review', 'id' => $a['id']])) . '">Read review</a></div>' : '—' ?></td>
<td class="nowrap"><?php if (!$a['removed_at']): ?>
<?php if (in_array($a['status'], ['invited', 'declined'], true)): ?><?= action_button(aurl('reviews', ['a' => 'resend', 'id' => $a['id']]), $a['status'] === 'declined' ? 'Invite again' : 'Resend invitation') ?><?php endif; ?>
<?php if ($a['status'] === 'accepted'): ?><?= action_button(aurl('reviews', ['a' => 'resend_pdf', 'id' => $a['id']]), 'Resend PDF') ?> <?= action_button(aurl('reviews', ['a' => 'remind', 'id' => $a['id']]), 'Remind') ?><?php endif; ?>
<?php if ($a['status'] !== 'submitted'): ?><?= confirm_form(aurl('reviews', ['a' => 'remove', 'id' => $a['id']]), [], 'Remove', 'Remove this reviewer? Their links stop working; the history is kept.') ?><?php endif; ?><?php endif; ?></td></tr>
<?php endforeach; if (!$as) echo '<tr><td colspan="7" class="muted">No reviewers invited yet.</td></tr>'; ?></table>
<h2>History</h2><table class="tbl"><tr><th>Date</th><th>Event</th><th>Reviewer</th><th>Detail</th><th>By</th></tr>
<?php foreach ($ev as $r): ?><tr><td class="small nowrap"><?= e($r['created_at']) ?></td><td><?= e($r['event']) ?></td><td class="small"><?= e($r['reviewer_email']) ?></td><td class="small" style="word-break:break-word"><?= e($r['detail']) ?></td><td class="small"><?= e($r['actor']) ?></td></tr><?php endforeach; if (!$ev) echo '<tr><td colspan="5" class="muted">No events yet.</td></tr>'; ?></table>
<?php admin_footer(); exit; }

// ----- list -----
$list = rows("SELECT s.id, s.ref_code, s.title, s.status,
  COALESCE(SUM(a.id IS NOT NULL AND a.removed_at IS NULL), 0) AS n_total, COALESCE(SUM(a.status = 'invited' AND a.removed_at IS NULL), 0) AS n_inv,
  COALESCE(SUM(a.status = 'accepted' AND a.removed_at IS NULL), 0) AS n_acc, COALESCE(SUM(a.status = 'declined' AND a.removed_at IS NULL), 0) AS n_dec,
  COALESCE(SUM(a.status = 'submitted' AND a.removed_at IS NULL), 0) AS n_sub, COALESCE(SUM(a.status = 'accepted' AND a.removed_at IS NULL AND a.due_date < CURDATE()), 0) AS n_over
  FROM submissions s LEFT JOIN review_assignments a ON a.submission_id = s.id WHERE s.status = 'under_review' OR a.id IS NOT NULL GROUP BY s.id, s.ref_code, s.title, s.status ORDER BY s.id DESC LIMIT 200");
$wait = rows("SELECT a.*, s.ref_code, s.title FROM review_assignments a JOIN submissions s ON s.id = a.submission_id WHERE a.status = 'accepted' AND a.removed_at IS NULL ORDER BY (a.due_date IS NULL), a.due_date, a.id LIMIT 100");
admin_header('Peer Review', 'reviews'); ?>
<p class="muted">Reviewer assignment and tracking for manuscripts that are <strong>Under review</strong>. Choose <em>Yes</em> to “send this article for external review” when you set the status in Submissions, or open a manuscript below.<?= $isAdmin ? ' <a href="' . e(aurl('reviews', ['a' => 'settings'])) . '">Settings</a>' : '' ?></p>
<h2>Accepted – review not yet submitted (<?= count($wait) ?>)</h2>
<table class="tbl"><tr><th>Manuscript</th><th>Reviewer</th><th>Accepted</th><th>Deadline</th><th>PDF</th><th>Status</th></tr>
<?php foreach ($wait as $a): ?><tr><td><a href="<?= e($manageUrl((int)$a['submission_id'])) ?>"><strong><?= e($a['ref_code']) ?></strong></a><div class="small muted"><?= e(mb_strimwidth((string)$a['title'], 0, 70, '…')) ?></div></td><td><?= e($a['reviewer_name']) ?><div class="small muted"><?= e($a['reviewer_email']) ?></div></td><td class="small"><?= e(substr((string)$a['responded_at'], 0, 10)) ?></td><td class="small"><?= e(review_date($a['due_date'])) ?></td><td class="small"><?= e($a['pdf_status']) ?></td><td><?= review_badge($a) ?></td></tr>
<?php endforeach; if (!$wait) echo '<tr><td colspan="6" class="muted">No accepted reviews are waiting.</td></tr>'; ?></table>
<h2>Manuscripts</h2>
<table class="tbl"><tr><th>Manuscript</th><th>Status</th><th>Reviewers</th><th>Invited</th><th>Accepted</th><th>Declined</th><th>Submitted</th><th>Overdue</th><th></th></tr>
<?php foreach ($list as $r): ?><tr><td><strong><?= e($r['ref_code']) ?></strong><div class="small muted"><?= e(mb_strimwidth((string)$r['title'], 0, 70, '…')) ?></div></td><td class="small"><?= e($r['status']) ?></td><td><?= (int)$r['n_total'] ?></td><td><?= (int)$r['n_inv'] ?></td><td><?= (int)$r['n_acc'] ?></td><td><?= (int)$r['n_dec'] ?></td><td><?= (int)$r['n_sub'] ?></td><td><?= (int)$r['n_over'] ?></td><td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e($manageUrl((int)$r['id'])) ?>">Track</a> <?= $r['status'] === 'under_review' ? '<a class="btn btn-sm" href="' . e(aurl('reviews', ['a' => 'assign', 'id' => $r['id']])) . '">Add reviewers</a>' : '' ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="9" class="muted">No manuscripts are under review.</td></tr>'; ?></table>
<?php admin_footer();
