<?php
require_role('admin');
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0); $me = admin_user();
function pw_ok(string $p): ?string { if (strlen($p) < 10) return 'Password must be at least 10 characters.'; if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) return 'Password must contain letters and numbers.'; return null; }
if (is_post() && $act === 'delete') {
    csrf_verify();
    if ($id === (int)$me['id']) flash('You cannot delete your own account.', 'danger');
    elseif ((int)val("SELECT COUNT(*) FROM administrators WHERE role='admin' AND is_active=1 AND id<>?", [$id]) < 1) flash('At least one active administrator must remain.', 'danger');
    else { q('DELETE FROM administrators WHERE id = ?', [$id]); log_activity('user_delete', '#' . $id); flash('User deleted.'); }
    redirect(aurl('users'));
}
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM administrators WHERE id = ?', [$id]) : null;
    $d = ['username' => post('username'), 'email' => post('email'), 'role' => in_array(post('role'), ['admin', 'publisher', 'editor'], true) ? post('role') : 'editor', 'is_active' => !empty($_POST['is_active']) ? 1 : 0];
    $pw = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $d['username'])) $errors[] = 'Username: 3–60 letters, numbers, dot, dash or underscore.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';
    if (!$old || $pw !== '') { if ($e1 = pw_ok($pw)) $errors[] = $e1; }
    if (!$errors && val('SELECT COUNT(*) FROM administrators WHERE (username = ? OR email = ?) AND id <> ?', [$d['username'], $d['email'], $old ? $old['id'] : 0]) > 0) $errors[] = 'Username or email already in use.';
    if ($old && (int)$old['id'] === (int)$me['id'] && (!$d['is_active'] || $d['role'] !== 'admin')) $errors[] = 'You cannot deactivate or demote your own account.';
    if (!$errors) {
        if ($old) {
            q('UPDATE administrators SET username=?, email=?, role=?, is_active=? WHERE id=?', [$d['username'], $d['email'], $d['role'], $d['is_active'], $old['id']]);
            if ($pw !== '') q('UPDATE administrators SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $old['id']]);
        } else q('INSERT INTO administrators (username, email, password_hash, role, is_active) VALUES (?,?,?,?,?)', [$d['username'], $d['email'], password_hash($pw, PASSWORD_DEFAULT), $d['role'], $d['is_active']]);
        log_activity('user_save', $d['username']); flash('User saved.'); redirect(aurl('users'));
    }
}
if ($act === 'new' || $act === 'edit') {
    if ($d === null) { if ($act === 'edit') { $d = row('SELECT * FROM administrators WHERE id = ?', [$id]); if (!$d) redirect(aurl('users')); } else $d = ['username' => '', 'email' => '', 'role' => 'editor', 'is_active' => 1]; }
    admin_header($act === 'edit' ? 'Edit user' : 'Add user', 'users');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" class="form" autocomplete="off" action="<?= e(aurl('users', $act === 'edit' ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<div class="grid2"><?= fld('Username', 'username', $d['username'], ['required' => 1]) ?><?= fld('Email', 'email', $d['email'], ['type' => 'email', 'required' => 1]) ?></div>
<div class="grid2"><?= fld('Role', 'role', $d['role'], ['type' => 'select', 'options' => ['admin' => 'Administrator (full access)', 'publisher' => 'Publisher (manages and publishes articles)', 'editor' => 'Editor (Articles only: view, open, save drafts)']]) ?>
<?= fld($act === 'edit' ? 'New password (leave blank to keep)' : 'Password', 'password', '', ['type' => 'password', 'attrs' => 'autocomplete="new-password"', 'help' => 'Min. 10 characters with letters and numbers.']) ?></div>
<?= fld('Active', 'is_active', $d['is_active'], ['type' => 'checkbox']) ?>
<p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('users')) ?>">Cancel</a></p></form>
<?php admin_footer(); exit; }
$list = rows('SELECT * FROM administrators ORDER BY username');
admin_header('Users & Admins', 'users'); ?>
<p><a class="btn" href="<?= e(aurl('users', ['a' => 'new'])) ?>">+ Add user</a></p>
<table class="tbl"><tr><th>Username</th><th>Email</th><th>Role</th><th>Active</th><th>Last login</th><th></th></tr>
<?php foreach ($list as $u): ?><tr><td><?= e($u['username']) ?></td><td><?= e($u['email']) ?></td><td><?= e($u['role']) ?></td><td><?= $u['is_active'] ? 'Yes' : 'No' ?></td><td class="small"><?= e($u['last_login'] ?: '—') ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('users', ['a' => 'edit', 'id' => $u['id']])) ?>">Edit</a> <?php if ((int)$u['id'] !== (int)$me['id']) echo confirm_form(aurl('users', ['a' => 'delete', 'id' => $u['id']]), [], 'Delete', 'Delete this user?'); ?></td></tr>
<?php endforeach; ?></table>
<?php admin_footer();
