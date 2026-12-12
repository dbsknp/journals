<?php
ensure_submissions_table();
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
$statuses = ['new' => 'New', 'under_review' => 'Under review', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];
$badge = function (string $s) use ($statuses) {
    $c = ['new' => '#fdf0cc;color:#7a5a00', 'under_review' => '#dbeafe;color:#1e40af', 'accepted' => '#d9f0e0;color:#17653a', 'rejected' => '#f3dcdc;color:#8a2a2a', 'withdrawn' => '#e6eaf0;color:#444'][$s] ?? '#e6eaf0;color:#444';
    return '<span class="st" style="background:' . $c . '">' . e($statuses[$s] ?? $s) . '</span>';
};
function sub_file_path(array $s): ?string {
    $f = $s['file_stored'] ?? ''; if ($f === '' || $f !== basename($f)) return null;
    $p = submission_dir() . '/' . $f; return is_file($p) ? $p : null;
}
if (is_post() && $act === 'toggle_form') {
    csrf_verify(); $u = admin_user();
    if (!$u || $u['role'] !== 'admin') { flash('Only an administrator can change this.', 'danger'); redirect(aurl('submissions')); }
    $wasOn = setting('submission_form_enabled', '1') !== '0';
    save_setting('submission_form_enabled', $wasOn ? '0' : '1');
    log_activity('submission_form_toggle', $wasOn ? 'off' : 'on');
    flash('The online submission form is now ' . ($wasOn ? 'HIDDEN' : 'VISIBLE') . ' on the website.');
    redirect(aurl(($_POST['r'] ?? '') === 'dashboard' ? 'dashboard' : 'submissions'));
}
if ($act === 'download') {
    $s = row('SELECT * FROM submissions WHERE id = ?', [$id]); $p = $s ? sub_file_path($s) : null;
    if (!$p) { flash('File not found.', 'danger'); redirect(aurl('submissions')); }
    log_activity('submission_download', '#' . $id);
    $name = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $s['file_name'] ?: basename($p));
    header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode((string)$s['file_name']));
    header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
    readfile($p); exit;
}
if (is_post() && in_array($act, ['save', 'delete', 'reply', 'resend'], true)) {
    csrf_verify();
    $s = row('SELECT * FROM submissions WHERE id = ?', [$id]);
    if (!$s) { flash('Submission not found.', 'danger'); redirect(aurl('submissions')); }
    if ($act === 'delete') {
        $p = sub_file_path($s); if ($p) @unlink($p);
        q('DELETE FROM submissions WHERE id = ?', [$id]); log_activity('submission_delete', '#' . $id); flash('Submission deleted.'); redirect(aurl('submissions'));
    }
    if ($act === 'reply') {
        $subj = post('reply_subject'); $msg = trim((string)($_POST['reply_message'] ?? '')); $err = null;
        if ($subj === '' || $msg === '') flash('Enter a subject and a message.', 'danger');
        elseif (send_admin_reply($s['email'], $s['author_name'], $subj, $msg, $err)) { log_activity('submission_reply', '#' . $id); flash('Email sent to ' . $s['email'] . '.'); }
        else flash('Email could not be sent: ' . $err, 'danger');
        redirect(aurl('submissions', ['a' => 'view', 'id' => $id]) . '#reply');
    }
    if ($act === 'resend') {
        $k = post('kind') === 'accepted' ? 'accepted' : 'under_review';
        [$ok, $msg] = notify_submission_status($s, $k, true); flash($msg, $ok ? 'success' : 'danger');
        redirect(aurl('submissions', ['a' => 'view', 'id' => $id]));
    }
    $st = post('status'); if (!isset($statuses[$st])) $st = $s['status'];
    q('UPDATE submissions SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ?', [$st, trim((string)($_POST['admin_note'] ?? '')) ?: null, $id]);
    log_activity('submission_update', '#' . $id . ' → ' . $st); flash('Saved.');
    if ($st !== $s['status'] && in_array($st, ['under_review', 'accepted'], true)) {   // status just changed: email the author (once)
        [$ok, $msg] = notify_submission_status($s, $st); flash($msg, $ok ? 'success' : 'warning');
    }
    if ($st === 'under_review' && post('external_review') === 'yes') { flash('Now choose the reviewers for the external review.'); redirect(aurl('reviews', ['a' => 'assign', 'id' => $id])); }
    redirect(aurl('submissions', ['a' => 'view', 'id' => $id]));
}
if ($act === 'view') {
    $s = row('SELECT * FROM submissions WHERE id = ?', [$id]);
    if (!$s) { flash('Submission not found.', 'danger'); redirect(aurl('submissions')); }
    admin_header('Submission ' . ($s['ref_code'] ?: '#' . $s['id']), 'submissions'); ?>
<div class="card-a">
<dl class="info" style="display:grid;grid-template-columns:150px 1fr;gap:7px 14px">
<dt>Reference</dt><dd><strong><?= e($s['ref_code']) ?></strong> <?= $badge($s['status']) ?></dd>
<dt>Submitted</dt><dd><?= e($s['created_at']) ?></dd>
<dt>Corresponding author</dt><dd><strong><?= e($s['author_name']) ?></strong></dd>
<dt>Email</dt><dd><a href="mailto:<?= e($s['email']) ?>"><?= e($s['email']) ?></a></dd>
<dt>Country</dt><dd><?= e($s['country'] ?: '—') ?></dd>
<dt>Institution</dt><dd><?= e($s['institution'] ?: '—') ?></dd>
<dt>Title</dt><dd><strong><?= e($s['title']) ?></strong></dd>
<dt>Keywords</dt><dd><?= e($s['keywords'] ?: '—') ?></dd>
<dt>Manuscript file</dt><dd><?= e($s['file_name']) ?> <span class="muted small">(<?= e(number_format($s['file_size'] / 1048576, 2)) ?> MB)</span>
 <?php if (sub_file_path($s)): ?> <a class="btn btn-sm" href="<?= e(aurl('submissions', ['a' => 'download', 'id' => $s['id']])) ?>">Download file</a><?php else: ?><span class="muted small">(file missing on server)</span><?php endif; ?></dd>
<dt>IP address</dt><dd class="small muted"><?= e($s['ip']) ?></dd>
</dl>
<h2>Abstract</h2>
<div style="background:#fafbfd;border:1px solid var(--line);border-radius:6px;padding:14px 16px;white-space:pre-wrap;word-break:break-word;text-align:justify"><?= e($s['abstract']) ?></div>
<form method="post" class="form" action="<?= e(aurl('submissions', ['a' => 'save', 'id' => $s['id']])) ?>" style="margin-top:16px"><?= csrf_field() ?>
<div class="grid2"><?= fld('Status', 'status', $s['status'], ['type' => 'select', 'options' => $statuses]) ?></div>
<div id="extRev" class="mailopts" style="display:none"><strong>Do you want to send this article for external review?</strong><br>
<label class="chk"><input type="radio" name="external_review" value="yes"> Yes – choose reviewers next</label> <label class="chk"><input type="radio" name="external_review" value="no" checked> No – continue without external review</label>
<small class="help">Optional. “No” keeps the usual workflow and sends no reviewer invitation.</small></div>
<script>(function(){var s=document.getElementById('f_status'),b=document.getElementById('extRev');function t(){b.style.display=s.value==='under_review'?'block':'none'}s.addEventListener('change',t);t()})();</script>
<?= fld('Internal note (only you can see it)', 'admin_note', $s['admin_note'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?>
<p><button class="btn" type="submit">Save status &amp; note</button>
<a class="btn btn-light" href="<?= e(aurl('articles', ['a' => 'new', 'from_sub' => $s['id']])) ?>">Create article from this submission</a>
<a class="btn btn-light" href="<?= e(aurl('submissions')) ?>">← All submissions</a></p></form>
<?php $__apcRows = []; try { $__apcRows = rows('SELECT id, ref_code, amount, currency, method, status, upi_utr, created_at FROM apc_payments WHERE submission_id = ? OR manuscript_id = ? ORDER BY id DESC', [$s['id'], $s['ref_code']]); } catch (Throwable $__e) { } ?>
<h2>APC payment</h2>
<?php if ($__apcRows): ?><table class="tbl"><tr><th>Reference</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th><th></th></tr>
<?php foreach ($__apcRows as $__r): ?><tr><td><?= e($__r['ref_code']) ?></td><td><?= e(apc_money($__r['amount'], $__r['currency'])) ?></td><td><?= e(apc_method_labels()[$__r['method']] ?? $__r['method']) ?></td><td><strong><?= e(apc_statuses()[$__r['status']] ?? $__r['status']) ?></strong></td><td class="small"><?= e($__r['created_at']) ?></td><td><a class="btn btn-sm btn-light" href="<?= e(aurl('apc', ['a' => 'view', 'id' => $__r['id']])) ?>">Open</a></td></tr><?php endforeach; ?></table>
<?php else: ?><p class="muted small">No APC payment recorded for this manuscript yet.</p><?php endif; ?>
<?php $__rv = ['invited' => 0, 'accepted' => 0, 'declined' => 0, 'submitted' => 0]; try { foreach (rows('SELECT status, COUNT(*) AS c FROM review_assignments WHERE submission_id = ? AND removed_at IS NULL GROUP BY status', [$s['id']]) as $__r) $__rv[$__r['status']] = (int)$__r['c']; } catch (Throwable $__e) { } ?>
<h2>Peer review</h2>
<p class="small muted">External reviewers: invited <?= $__rv['invited'] ?> · accepted <?= $__rv['accepted'] ?> · declined <?= $__rv['declined'] ?> · review submitted <?= $__rv['submitted'] ?></p>
<p><a class="btn btn-sm btn-light" href="<?= e(aurl('reviews', ['a' => 'manage', 'id' => $s['id']])) ?>">Reviewer tracking</a> <?php if ($s['status'] === 'under_review'): ?><a class="btn btn-sm" href="<?= e(aurl('reviews', ['a' => 'assign', 'id' => $s['id']])) ?>">Choose reviewers</a><?php endif; ?></p>
<h2 id="reply">Email the author</h2>
<p class="small muted">Status emails: Under review <?= $s['review_mail_sent'] ? '– sent ' . e($s['review_mail_sent']) : '– not sent yet' ?>; Accepted <?= $s['accept_mail_sent'] ? '– sent ' . e($s['accept_mail_sent']) : '– not sent yet' ?>. They are sent automatically, once, when you change the status. <?php foreach (['under_review' => 'Send review email', 'accepted' => 'Send acceptance email'] as $k => $lbl) echo confirm_form(aurl('submissions', ['a' => 'resend', 'id' => $s['id']]), ['kind' => $k], $lbl . ' again', 'Send this email to the author now?', 'btn-sm btn-light') . ' '; ?></p>
<form method="post" class="form" action="<?= e(aurl('submissions', ['a' => 'reply', 'id' => $s['id']])) ?>"><?= csrf_field() ?>
<?= fld('To', 'reply_to_show', $s['email'], ['attrs' => 'disabled']) ?><?= fld('Subject', 'reply_subject', 'Re: ' . $s['ref_code'] . ' – ' . $s['title'], ['required' => 1]) ?>
<?= fld('Message', 'reply_message', '', ['type' => 'textarea', 'rows' => 6, 'required' => 1]) ?><p><button class="btn" type="submit">Send email to the author</button></p></form>
<?= confirm_form(aurl('submissions', ['a' => 'delete', 'id' => $s['id']]), [], 'Delete this submission and its file', 'Delete this submission and its file permanently?') ?>
</div>
<?php admin_footer(); exit; }

$f = (string)($_GET['f'] ?? ''); $q = trim((string)($_GET['q'] ?? '')); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 25;
$where = ['1=1']; $params = [];
if (isset($statuses[$f])) { $where[] = 'status = ?'; $params[] = $f; }
if ($q !== '') { $where[] = '(title LIKE ? OR author_name LIKE ? OR email LIKE ? OR ref_code LIKE ? OR institution LIKE ? OR country LIKE ?)'; $l = '%' . $q . '%'; array_push($params, $l, $l, $l, $l, $l, $l); }
$W = implode(' AND ', $where);
$total = (int)val("SELECT COUNT(*) FROM submissions WHERE $W", $params);
$list = rows("SELECT * FROM submissions WHERE $W ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$counts = array_column(rows('SELECT status, COUNT(*) n FROM submissions GROUP BY status'), 'n', 'status');
admin_header('Submissions', 'submissions'); ?>
<?= submission_toggle_box('submissions') ?>
<p class="muted">Manuscripts submitted through the online form on “Submit Your Article”. Files are stored privately (not reachable by a web link); only you can download them here.</p>
<p><a class="btn <?= $f === '' ? '' : 'btn-light' ?>" href="<?= e(aurl('submissions')) ?>">All (<?= array_sum(array_map('intval', $counts)) ?>)</a>
<?php foreach ($statuses as $k => $lbl): ?> <a class="btn <?= $f === $k ? '' : 'btn-light' ?>" href="<?= e(aurl('submissions', ['f' => $k])) ?>"><?= e($lbl) ?> (<?= (int)($counts[$k] ?? 0) ?>)</a><?php endforeach; ?></p>
<form method="get" class="filters"><input type="hidden" name="m" value="submissions"><input type="hidden" name="f" value="<?= e($f) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search title, author, email, institution, country"><button class="btn btn-light" type="submit">Search</button></form>
<table class="tbl"><tr><th>Ref.</th><th>Date</th><th>Author</th><th>Country</th><th>Institution</th><th>Title</th><th>File</th><th>Status</th><th></th></tr>
<?php foreach ($list as $s): ?><tr style="<?= $s['status'] === 'new' ? 'background:#fffbea' : '' ?>">
<td class="small nowrap"><a href="<?= e(aurl('submissions', ['a' => 'view', 'id' => $s['id']])) ?>"><strong><?= e($s['ref_code']) ?></strong></a></td>
<td class="small nowrap"><?= e(substr($s['created_at'], 0, 16)) ?></td>
<td><?= e($s['author_name']) ?><div class="small muted"><?= e($s['email']) ?></div></td>
<td class="small"><?= e($s['country']) ?></td><td class="small"><?= e($s['institution']) ?></td>
<td><a href="<?= e(aurl('submissions', ['a' => 'view', 'id' => $s['id']])) ?>"><?= e(excerpt($s['title'], 90)) ?></a></td>
<td class="small"><?php if (sub_file_path($s)): ?><a href="<?= e(aurl('submissions', ['a' => 'download', 'id' => $s['id']])) ?>"><?= e($s['file_name']) ?></a><?php else: echo e($s['file_name']); endif; ?><div class="muted"><?= e(number_format($s['file_size'] / 1048576, 2)) ?> MB</div></td>
<td><?= $badge($s['status']) ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('submissions', ['a' => 'view', 'id' => $s['id']])) ?>">Open</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="9" class="muted">No submissions yet.</td></tr>'; ?></table>
<?= pager($total, $per, $page, ['m' => 'submissions', 'f' => $f, 'q' => $q]) ?>
<?php admin_footer();
