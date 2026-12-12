<?php
$err = '';
if (is_post()) {
    csrf_verify();
    $user = post('username'); $pass = (string)($_POST['password'] ?? '');
    if (login_blocked($user)) {
        $err = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $a = row('SELECT * FROM administrators WHERE (username = ? OR email = ?) AND is_active = 1', [$user, $user]);
        $hash = $a ? $a['password_hash'] : '$2y$10$usesomesillystringforsaltOZ8bTzv9dQ1a1p0W3QJp5z7C3nW1e';
        $ok = password_verify($pass, $hash);
        if ($a && $ok) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$a['id']; $_SESSION['last_seen'] = time();
            if (password_needs_rehash($a['password_hash'], PASSWORD_DEFAULT)) q('UPDATE administrators SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $a['id']]);
            q('UPDATE administrators SET last_login = NOW() WHERE id = ?', [$a['id']]);
            q('DELETE FROM login_attempts WHERE ip = ?', [client_ip()]);
            log_activity('login', $a['username']);
            redirect(aurl('dashboard'));
        }
        q('INSERT INTO login_attempts (ip, username) VALUES (?,?)', [client_ip(), mb_substr($user, 0, 190)]);
        usleep(random_int(200000, 500000));
        $err = 'Invalid username or password.';
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Admin login</title><meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>"></head><body class="login-body">
<form method="post" class="login-box" autocomplete="on"><h1><?= e(setting('journal_name')) ?></h1><p class="muted">Administrator login</p>
<?php if ($err) echo '<div class="alert alert-danger">' . e($err) . '</div>'; ?>
<?= csrf_field() ?>
<?= fld('Username or email', 'username', '', ['required' => 1, 'attrs' => 'autofocus autocomplete="username"']) ?>
<?= fld('Password', 'password', '', ['type' => 'password', 'required' => 1, 'attrs' => 'autocomplete="current-password"']) ?>
<button class="btn btn-block" type="submit">Log in</button>
<p class="small"><a href="<?= e(url('')) ?>">← Back to website</a></p></form></body></html>
