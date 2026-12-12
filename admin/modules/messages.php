<?php
ensure_messages_table();
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);

if (is_post() && in_array($act, ['read', 'unread', 'delete', 'readall'], true)) {
    csrf_verify();
    if ($act === 'readall') { q('UPDATE contact_messages SET is_read = 1 WHERE is_read = 0'); flash('All messages marked as read.'); }
    elseif ($act === 'delete') { q('DELETE FROM contact_messages WHERE id = ?', [$id]); flash('Message deleted.'); }
    else { q('UPDATE contact_messages SET is_read = ? WHERE id = ?', [$act === 'read' ? 1 : 0, $id]); }
    redirect(aurl('messages'));
}
if (is_post() && $act === 'reply') {
    csrf_verify();
    $m = row('SELECT * FROM contact_messages WHERE id = ?', [$id]);
    if (!$m) { flash('Message not found.', 'danger'); redirect(aurl('messages')); }
    $subj = post('reply_subject'); $msg = trim((string)($_POST['reply_message'] ?? '')); $err = null;
    if ($subj === '' || $msg === '') flash('Enter a subject and a message.', 'danger');
    elseif (send_admin_reply($m['email'], $m['name'], $subj, $msg, $err)) { log_activity('message_reply', '#' . $id); flash('Reply sent to ' . $m['email'] . '.'); }
    else flash('Email could not be sent: ' . $err, 'danger');
    redirect(aurl('messages', ['a' => 'view', 'id' => $id]));
}
if ($act === 'view') {
    $m = row('SELECT * FROM contact_messages WHERE id = ?', [$id]);
    if (!$m) { flash('Message not found.', 'danger'); redirect(aurl('messages')); }
    if (!$m['is_read']) q('UPDATE contact_messages SET is_read = 1 WHERE id = ?', [$id]);
    admin_header('Message from ' . $m['name'], 'messages'); ?>
<div class="card-a">
<dl class="info" style="display:grid;grid-template-columns:110px 1fr;gap:6px 12px">
<dt>From</dt><dd><strong><?= e($m['name']) ?></strong></dd>
<dt>Email</dt><dd><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></dd>
<dt>Country</dt><dd><?= e($m['country'] ?: '—') ?></dd>
<dt>Received</dt><dd><?= e($m['created_at']) ?></dd>
<dt>IP address</dt><dd class="small muted"><?= e($m['ip']) ?></dd>
</dl>
<h2>Message</h2>
<div style="background:#fafbfd;border:1px solid var(--line);border-radius:6px;padding:14px 16px;white-space:pre-wrap;word-break:break-word"><?= e($m['message']) ?></div>
<h2>Reply by email</h2>
<form method="post" class="form" action="<?= e(aurl('messages', ['a' => 'reply', 'id' => $id])) ?>"><?= csrf_field() ?>
<?= fld('To', 'reply_to_show', $m['email'], ['attrs' => 'disabled']) ?><?= fld('Subject', 'reply_subject', 'Re: your message to ' . setting('journal_name'), ['required' => 1]) ?>
<?= fld('Message', 'reply_message', '', ['type' => 'textarea', 'rows' => 6, 'required' => 1]) ?><p><button class="btn" type="submit">Send reply</button></p></form>
<p style="margin-top:14px">
<a class="btn btn-light" href="<?= e(aurl('messages')) ?>">← Back to all messages</a>
<?= confirm_form(aurl('messages', ['a' => 'unread', 'id' => $id]), [], 'Mark as unread', 'Mark this message as unread?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('messages', ['a' => 'delete', 'id' => $id]), [], 'Delete', 'Delete this message?') ?></p></div>
<?php admin_footer(); exit; }

$page = max(1, (int)($_GET['page'] ?? 1)); $per = 30; $f = (string)($_GET['f'] ?? '');
$where = $f === 'unread' ? 'WHERE is_read = 0' : '';
$total = (int)val("SELECT COUNT(*) FROM contact_messages $where");
$list = rows("SELECT id, name, email, country, LEFT(message, 140) AS snippet, is_read, created_at FROM contact_messages $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$unread = (int)val('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');
admin_header('Messages', 'messages'); ?>
<p class="muted">Messages written by visitors in the “Send us a message” form of the Contact page. <?= $unread ? '<strong>' . $unread . ' unread.</strong>' : 'No unread messages.' ?></p>
<p><a class="btn <?= $f === '' ? '' : 'btn-light' ?>" href="<?= e(aurl('messages')) ?>">All</a> <a class="btn <?= $f === 'unread' ? '' : 'btn-light' ?>" href="<?= e(aurl('messages', ['f' => 'unread'])) ?>">Unread (<?= $unread ?>)</a>
<?php if ($unread): ?><?= confirm_form(aurl('messages', ['a' => 'readall']), [], 'Mark all as read', 'Mark every message as read?', 'btn-sm btn-light') ?><?php endif; ?></p>
<table class="tbl"><tr><th>Date</th><th>From</th><th>Country</th><th>Message</th><th></th></tr>
<?php foreach ($list as $m): ?><tr style="<?= $m['is_read'] ? '' : 'font-weight:700;background:#fffbea' ?>">
<td class="small nowrap"><?= e($m['created_at']) ?></td><td><a href="<?= e(aurl('messages', ['a' => 'view', 'id' => $m['id']])) ?>"><?= e($m['name']) ?></a><div class="small muted" style="font-weight:400"><?= e($m['email']) ?></div></td>
<td class="small"><?= e($m['country'] ?: '—') ?></td><td class="small" style="font-weight:400"><?= e($m['snippet']) ?><?= mb_strlen($m['snippet']) >= 140 ? '…' : '' ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('messages', ['a' => 'view', 'id' => $m['id']])) ?>">Open</a>
<?= confirm_form(aurl('messages', ['a' => 'delete', 'id' => $m['id']]), [], 'Delete', 'Delete this message?') ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">No messages yet.</td></tr>'; ?></table>
<?= pager($total, $per, $page, ['m' => 'messages', 'f' => $f]) ?>
<?php admin_footer();
