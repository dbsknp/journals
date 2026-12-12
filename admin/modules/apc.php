<?php
// APC payment management: search, filter, verify UPI payments, update status, history, CSV report.
require_role('admin');
ensure_apc_schema();
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
$sts = apc_statuses(); $mth = apc_method_labels();

// ----- actions on one payment -----
if (is_post() && in_array($act, ['verify', 'reject', 'status', 'note', 'resend'], true)) {
    csrf_verify();
    $p = apc_get($id);
    if (!$p) { flash('Payment not found.', 'danger'); redirect(aurl('apc')); }
    $actor = admin_user()['username'] ?? 'admin';
    if ($act === 'verify') {
        if ($p['method'] !== 'upi' || $p['status'] === 'paid') flash('Only a pending UPI payment can be verified here.', 'danger');
        elseif (empty($p['upi_utr'])) flash('The author has not submitted a UTR / reference yet.', 'danger');
        elseif (apc_mark_paid($id, 'UPI:' . $p['upi_utr'], $actor, 'UPI payment verified by administrator')) { log_activity('apc_verify', '#' . $id); flash('UPI payment verified. Confirmation emails were sent to the author and the journal.'); }
        else flash('Could not verify this payment (see history).', 'danger');
    } elseif ($act === 'reject') {
        if ($p['method'] === 'upi' && $p['status'] === 'pending') { apc_set_status($id, 'failed', 'UPI reference rejected: ' . post('note'), $actor); log_activity('apc_reject', '#' . $id); flash('The UPI payment was marked as failed.'); }
        else flash('Only a pending UPI payment can be rejected here.', 'danger');
    } elseif ($act === 'status') {
        $ns = post('status');
        if (!isset($sts[$ns])) flash('Choose a status.', 'danger');
        elseif ($ns === $p['status']) flash('The status is unchanged.', 'warning');
        elseif ($ns === 'paid' && $p['method'] !== 'upi' && !$p['gateway_txn_id']) flash('A PayPal / Razorpay payment can only become Successful through the gateway verification. Use the history to see what happened.', 'danger');
        else { apc_set_status($id, $ns, post('note'), $actor); log_activity('apc_status', '#' . $id . ' -> ' . $ns); flash('Status updated to ' . $sts[$ns] . '.'); }
    } elseif ($act === 'note') {
        q('UPDATE apc_payments SET admin_note = ? WHERE id = ?', [mb_substr((string)($_POST['admin_note'] ?? ''), 0, 4000) ?: null, $id]); flash('Note saved.');
    } elseif ($act === 'resend') {
        if ($p['status'] !== 'paid') flash('Confirmation emails are only sent for successful payments.', 'danger');
        else {
            $rep = setting('submission_email') ?: setting('journal_email') ?: null; $n = 0;
            foreach ([false, true] as $adm) {
                $to = $adm ? apc_admin_email() : $p['author_email']; if ($to === '') continue;
                [$subj, $html, $text] = apc_mail_build($p, $adm); $err = null;
                if (@send_mail($to, $subj, $text, $err, $html, $adm ? $p['author_email'] : $rep)) $n++;
            }
            apc_event($id, 'mail_resent', $n . ' email(s) re-sent on request', $actor); flash($n . ' confirmation email(s) re-sent.');
        }
    }
    redirect(aurl('apc', ['a' => 'view', 'id' => $id]));
}

// ----- filters (shared by list and CSV) -----
$q = trim((string)($_GET['q'] ?? '')); $fs = (string)($_GET['s'] ?? ''); $fm = (string)($_GET['mt'] ?? '');
$df = (string)($_GET['from'] ?? ''); $dt = (string)($_GET['to'] ?? '');
$w = []; $pa = [];
if ($q !== '') { $w[] = '(manuscript_id LIKE ? OR author_name LIKE ? OR author_email LIKE ? OR gateway_txn_id LIKE ? OR ref_code LIKE ? OR upi_utr LIKE ? OR article_title LIKE ?)'; $l = '%' . $q . '%'; for ($i = 0; $i < 7; $i++) $pa[] = $l; }
if (isset($sts[$fs])) { $w[] = 'status = ?'; $pa[] = $fs; } else $fs = '';
if (isset($mth[$fm])) { $w[] = 'method = ?'; $pa[] = $fm; } else $fm = '';
if (valid_date($df)) { $w[] = 'created_at >= ?'; $pa[] = $df . ' 00:00:00'; } else $df = '';
if (valid_date($dt)) { $w[] = 'created_at <= ?'; $pa[] = $dt . ' 23:59:59'; } else $dt = '';
$where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
$fq = ['m' => 'apc', 'q' => $q, 's' => $fs, 'mt' => $fm, 'from' => $df, 'to' => $dt];

if ($act === 'csv') {
    $cell = function ($v) { $v = (string)$v; return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v; };
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="apc-payments-' . date('Y-m-d') . '.csv"'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Payment ID', 'Reference', 'Manuscript ID', 'Article title', 'Author name', 'Author email', 'Amount', 'Currency', 'Method', 'Gateway transaction ID', 'UPI UTR', 'Status', 'Payment date', 'Created', 'Note']);
    foreach (rows("SELECT * FROM apc_payments $where ORDER BY id DESC", $pa) as $r) {
        fputcsv($o, array_map($cell, [$r['id'], $r['ref_code'], $r['manuscript_id'], $r['article_title'], $r['author_name'], $r['author_email'], $r['amount'], $r['currency'], $r['method'], $r['gateway_txn_id'], $r['upi_utr'], $r['status'], $r['paid_at'], $r['created_at'], $r['admin_note']]));
    }
    fclose($o); log_activity('apc_csv', 'export'); exit;
}

if ($act === 'view') {
    $p = apc_get($id);
    if (!$p) { flash('Payment not found.', 'danger'); redirect(aurl('apc')); }
    $ev = rows('SELECT * FROM apc_events WHERE payment_id = ? ORDER BY id DESC', [$id]);
    $sub = $p['submission_id'] ? row('SELECT id, ref_code, title, status FROM submissions WHERE id = ?', [$p['submission_id']]) : null;
    admin_header('APC payment ' . $p['ref_code'], 'apc'); ?>
<div class="card-a"><dl style="display:grid;grid-template-columns:190px 1fr;gap:6px 12px">
<dt>Payment ID / reference</dt><dd>#<?= (int)$p['id'] ?> · <strong><?= e($p['ref_code']) ?></strong></dd>
<dt>Status</dt><dd><strong><?= e($sts[$p['status']]) ?></strong><?= ($p['method'] === 'upi' && $p['status'] === 'pending') ? ($p['upi_utr'] ? ' — <span style="color:#7a5a00">UTR submitted, waiting for your verification</span>' : ' — waiting for the author’s UTR') : '' ?></dd>
<dt>Manuscript ID</dt><dd><?= e($p['manuscript_id']) ?><?= $sub ? ' · <a href="' . e(aurl('submissions', ['a' => 'view', 'id' => $sub['id']])) . '">linked submission ' . e($sub['ref_code']) . '</a>' : '' ?><?= $p['article_id'] ? ' · <a href="' . e(aurl('articles', ['a' => 'edit', 'id' => $p['article_id']])) . '">linked article #' . (int)$p['article_id'] . '</a>' : '' ?></dd>
<dt>Article title</dt><dd><?= e($p['article_title']) ?></dd>
<dt>Author</dt><dd><?= e($p['author_name']) ?> · <a href="mailto:<?= e($p['author_email']) ?>"><?= e($p['author_email']) ?></a></dd>
<dt>Amount</dt><dd><strong><?= e(apc_money($p['amount'], $p['currency'])) ?></strong></dd>
<dt>Method</dt><dd><?= e($mth[$p['method']]) ?></dd>
<dt>Gateway order ID</dt><dd><?= e($p['gateway_order_id'] ?: '—') ?></dd>
<dt>Gateway transaction ID</dt><dd><?= e($p['gateway_txn_id'] ?: '—') ?></dd>
<dt>UPI UTR / reference</dt><dd><?= e($p['upi_utr'] ?: '—') ?></dd>
<dt>Payment date</dt><dd><?= e($p['paid_at'] ?: '—') ?><?= $p['refunded_at'] ? ' · refunded ' . e($p['refunded_at']) : '' ?></dd>
<dt>Created</dt><dd><?= e($p['created_at']) ?> · IP <?= e($p['ip']) ?></dd>
<dt>Emails</dt><dd>Author confirmation: <?= $p['confirm_mail_sent'] ? 'sent ' . e($p['confirm_mail_sent']) : 'not sent' ?> · Journal notification: <?= $p['notify_mail_sent'] ? 'sent ' . e($p['notify_mail_sent']) : 'not sent' ?></dd>
</dl>
<?php if ($p['method'] === 'upi' && $p['status'] === 'pending'): ?><h2>Verify UPI payment</h2>
<p class="muted small">Check in your bank / UPI app that <strong><?= e(apc_money($p['amount'], $p['currency'])) ?></strong> with reference <strong><?= e($p['upi_utr'] ?: '—') ?></strong> (note: <?= e($p['ref_code']) ?>) has really arrived, then verify. Verification marks it Successful and sends the confirmation emails once.</p>
<p><?= confirm_form(aurl('apc', ['a' => 'verify', 'id' => $id]), [], 'Verify – payment received', 'I have checked my bank / UPI app and the payment has been received. Mark it as successful?', 'btn-sm') ?>
<?= confirm_form(aurl('apc', ['a' => 'reject', 'id' => $id]), ['note' => 'not found in bank statement'], 'Reject – not received', 'Mark this UPI payment as failed?') ?></p><?php endif; ?>
<h2>Update status</h2>
<form method="post" class="form" action="<?= e(aurl('apc', ['a' => 'status', 'id' => $id])) ?>"><?= csrf_field() ?>
<div class="grid2"><?= fld('Status', 'status', $p['status'], ['type' => 'select', 'options' => $sts]) ?><?= fld('Reason / note (kept in history)', 'note', '') ?></div>
<button class="btn btn-light" type="submit">Update status</button> <span class="small muted">PayPal / Razorpay payments become Successful only through the gateway check; use this for refunds, failed or UPI corrections.</span></form>
<?php if ($p['status'] === 'paid'): ?><p><?= confirm_form(aurl('apc', ['a' => 'resend', 'id' => $id]), [], 'Re-send confirmation emails', 'Send the confirmation emails again to the author and the journal?', 'btn-sm btn-light') ?></p><?php endif; ?>
<h2>Internal note</h2>
<form method="post" class="form" action="<?= e(aurl('apc', ['a' => 'note', 'id' => $id])) ?>"><?= csrf_field() ?><?= fld('Note (only visible here)', 'admin_note', $p['admin_note'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?><button class="btn btn-light" type="submit">Save note</button></form>
<h2>Payment history</h2>
<table class="tbl"><tr><th>Date</th><th>Event</th><th>Detail</th><th>By</th></tr>
<?php foreach ($ev as $r): ?><tr><td class="small nowrap"><?= e($r['created_at']) ?></td><td><?= e($r['event']) ?></td><td class="small" style="word-break:break-word"><?= e($r['detail']) ?></td><td class="small"><?= e($r['actor']) ?></td></tr><?php endforeach; if (!$ev) echo '<tr><td colspan="4" class="muted">No events.</td></tr>'; ?></table>
<p><a class="btn btn-light" href="<?= e(aurl('apc')) ?>">← All payments</a></p></div>
<?php admin_footer(); exit; }

// ----- list -----
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 30;
$total = (int)val("SELECT COUNT(*) FROM apc_payments $where", $pa);
$list = rows("SELECT * FROM apc_payments $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $pa);
$cnt = []; foreach (rows('SELECT status, COUNT(*) c FROM apc_payments GROUP BY status') as $r) $cnt[$r['status']] = (int)$r['c'];
$sums = rows("SELECT currency, SUM(amount) s FROM apc_payments WHERE status = 'paid' GROUP BY currency");
$awaiting = (int)val("SELECT COUNT(*) FROM apc_payments WHERE method = 'upi' AND status = 'pending' AND upi_utr IS NOT NULL");
admin_header('APC Payments', 'apc'); ?>
<?php if (!apc_enabled()): ?><div class="alert alert-warning">APC payments are currently <strong>switched off</strong> for visitors. Configure and enable them in <a href="<?= e(aurl('apcsettings')) ?>">APC Payment Settings</a>.</div><?php endif; ?>
<div class="certcards">
<?php foreach ($sts as $k => $l): ?><div class="certcard"><div class="certj"><a href="<?= e(aurl('apc', ['s' => $k])) ?>"><?= e($l) ?></a></div><div class="certbig"><b><?= (int)($cnt[$k] ?? 0) ?></b></div></div><?php endforeach; ?>
<div class="certcard sel"><div class="certj"><a href="<?= e(aurl('apc', ['s' => 'paid'])) ?>">Received (successful)</a></div><div class="small"><?php foreach ($sums as $r) echo '<div class="certbig"><b>' . e(apc_money($r['s'], $r['currency'])) . '</b></div>'; if (!$sums) echo '<span class="muted">nothing yet</span>'; ?></div></div>
</div>
<?php if ($awaiting): ?><div class="alert alert-warning"><?= $awaiting ?> UPI payment(s) with a submitted UTR are waiting for your verification. <a href="<?= e(aurl('apc', ['s' => 'pending', 'mt' => 'upi'])) ?>">Show them</a></div><?php endif; ?>
<form method="get" class="filters"><input type="hidden" name="m" value="apc">
<input type="search" name="q" value="<?= e($q) ?>" placeholder="Manuscript ID, author, email, transaction ID, UTR">
<select name="s"><option value="">All statuses</option><?php foreach ($sts as $k => $l) echo '<option value="' . e($k) . '"' . ($fs === $k ? ' selected' : '') . '>' . e($l) . '</option>'; ?></select>
<select name="mt"><option value="">All methods</option><?php foreach ($mth as $k => $l) echo '<option value="' . e($k) . '"' . ($fm === $k ? ' selected' : '') . '>' . e($l) . '</option>'; ?></select>
<input type="date" name="from" value="<?= e($df) ?>" title="From"><input type="date" name="to" value="<?= e($dt) ?>" title="To">
<button class="btn btn-light" type="submit">Filter</button> <a class="btn btn-light" href="<?= e(aurl('apc', ['a' => 'csv'] + array_diff_key($fq, ['m' => 1]))) ?>">⬇ Download CSV report</a> <span class="muted small">Total: <?= $total ?></span></form>
<table class="tbl"><tr><th>Date</th><th>Reference</th><th>Manuscript &amp; author</th><th>Amount</th><th>Method</th><th>Transaction ID</th><th>Status</th><th></th></tr>
<?php foreach ($list as $r): ?><tr><td class="small nowrap"><?= e($r['created_at']) ?></td><td class="small"><?= e($r['ref_code']) ?></td>
<td><strong><?= e($r['manuscript_id']) ?></strong><div class="small muted"><?= e($r['author_name']) ?> · <?= e($r['author_email']) ?></div></td>
<td class="nowrap"><?= e(apc_money($r['amount'], $r['currency'])) ?></td><td class="small"><?= e($mth[$r['method']]) ?></td><td class="small" style="word-break:break-all"><?= e($r['gateway_txn_id'] ?: ($r['upi_utr'] ? 'UTR ' . $r['upi_utr'] : '—')) ?></td>
<td><strong><?= e($sts[$r['status']]) ?></strong><?= ($r['method'] === 'upi' && $r['status'] === 'pending' && $r['upi_utr']) ? '<div class="small" style="color:#7a5a00">verify</div>' : '' ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('apc', ['a' => 'view', 'id' => $r['id']])) ?>">Open</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="8" class="muted">No payments found.</td></tr>'; ?></table>
<?= pager($total, $per, $page, $fq) ?>
<?php admin_footer();
