<?php
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if (is_post()) {
    csrf_verify();
    if ($act === 'delete') { q('DELETE FROM announcements WHERE id = ?', [$id]); flash('Announcement deleted.'); }
    elseif ($act === 'toggle') { q('UPDATE announcements SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Updated.'); }
    else {
        $t = post('title'); $dt = valid_date(post('published_at')) ? post('published_at') : date('Y-m-d');
        if ($t === '') flash('Title is required.', 'danger');
        elseif ($id) { q('UPDATE announcements SET title=?, body=?, published_at=?, is_active=? WHERE id=?', [$t, trim((string)($_POST['body'] ?? '')), $dt, !empty($_POST['is_active']) ? 1 : 0, $id]); flash('Announcement saved.'); }
        else { q('INSERT INTO announcements (title, body, published_at, is_active) VALUES (?,?,?,?)', [$t, trim((string)($_POST['body'] ?? '')), $dt, !empty($_POST['is_active']) ? 1 : 0]); flash('Announcement added.'); }
    }
    redirect(aurl('announcements'));
}
$edit = $id ? row('SELECT * FROM announcements WHERE id = ?', [$id]) : null;
$list = rows('SELECT * FROM announcements ORDER BY published_at DESC, id DESC');
admin_header('Announcements', 'announcements'); ?>
<form method="post" class="form" action="<?= e(aurl('announcements', $edit ? ['a' => 'save', 'id' => $id] : ['a' => 'save'])) ?>"><?= csrf_field() ?>
<fieldset><legend><?= $edit ? 'Edit announcement' : 'Add announcement' ?></legend>
<div class="grid2"><?= fld('Title', 'title', $edit['title'] ?? '', ['required' => 1]) ?><?= fld('Date', 'published_at', $edit['published_at'] ?? date('Y-m-d'), ['type' => 'date']) ?></div>
<?= fld('Text', 'body', $edit['body'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?><?= fld('Visible on homepage', 'is_active', $edit ? $edit['is_active'] : 1, ['type' => 'checkbox']) ?>
<button class="btn" type="submit">Save</button> <?php if ($edit): ?><a class="btn btn-light" href="<?= e(aurl('announcements')) ?>">Cancel</a><?php endif; ?></fieldset></form>
<table class="tbl"><tr><th>Date</th><th>Title</th><th>Visible</th><th></th></tr>
<?php foreach ($list as $n): ?><tr><td class="small"><?= e($n['published_at']) ?></td><td><?= e($n['title']) ?></td><td><?= $n['is_active'] ? 'Yes' : 'No' ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('announcements', ['id' => $n['id']])) ?>">Edit</a> <?= confirm_form(aurl('announcements', ['a' => 'toggle', 'id' => $n['id']]), [], $n['is_active'] ? 'Hide' : 'Show', 'Change visibility?', 'btn-sm btn-light') ?> <?= confirm_form(aurl('announcements', ['a' => 'delete', 'id' => $n['id']]), [], 'Delete', 'Delete this announcement?') ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="4" class="muted">None.</td></tr>'; ?></table>
<?php admin_footer();
