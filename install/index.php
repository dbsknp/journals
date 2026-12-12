<?php
// Browser-based installer. Locks itself after a successful installation.
define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', APP_ROOT . '/app');
error_reporting(E_ALL); ini_set('display_errors', '0');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('jms_install');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

if (is_file(APP_DIR . '/installed.lock')) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><title>Already installed</title><body style="font-family:sans-serif;max-width:600px;margin:3rem auto"><h1>Already installed</h1><p>This site has already been installed and the installer is locked. For security, please delete the <code>install</code> folder from your server.</p><p><a href="../">Go to the website</a> · <a href="../admin/">Admin login</a></p></body>';
    exit;
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

$dirs = ['app' => APP_DIR, 'uploads' => APP_ROOT . '/uploads', 'uploads/articles' => APP_ROOT . '/uploads/articles', 'uploads/images' => APP_ROOT . '/uploads/images', 'uploads/templates' => APP_ROOT . '/uploads/templates'];
foreach ($dirs as $d) { if (!is_dir($d)) @mkdir($d, 0755, true); }
$req = [
    ['PHP 7.4 or newer (found ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '7.4.0', '>='), true],
    ['PDO MySQL extension', extension_loaded('pdo_mysql'), true],
    ['mbstring extension', extension_loaded('mbstring'), true],
    ['DOM / libxml (Crossref XML)', class_exists('DOMDocument'), true],
    ['fileinfo (safer upload checks)', class_exists('finfo'), false],
    ['mod_rewrite is assumed on Apache/LiteSpeed (cannot be checked here)', true, false],
];
foreach ($dirs as $k => $d) { $req[] = ['Writable: ' . $k . '/', is_dir($d) && is_writable($d), true]; }
$canInstall = true; foreach ($req as $r) { if ($r[2] && !$r[1]) $canInstall = false; }

$scheme = $https ? 'https' : 'http';
$path = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'))), '/');
$f = ['db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '', 'site_url' => $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $path,
    'journal_name' => '', 'admin_user' => 'admin', 'admin_email' => '', 'admin_pass' => ''];
$errors = []; $done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['_csrf'] ?? ''))) { $errors[] = 'Session expired. Reload the page and try again.'; }
    foreach ($f as $k => $v) { if (isset($_POST[$k]) && is_string($_POST[$k])) $f[$k] = $k === 'admin_pass' || $k === 'db_pass' ? $_POST[$k] : trim($_POST[$k]); }
    $pass2 = (string)($_POST['admin_pass2'] ?? '');
    $f['site_url'] = rtrim($f['site_url'], '/');
    if (!$canInstall) $errors[] = 'Fix the failed requirements first.';
    if ($f['db_name'] === '' || $f['db_user'] === '') $errors[] = 'Database name and username are required.';
    if (!preg_match('#^https?://[^\s]+$#i', $f['site_url'])) $errors[] = 'Website URL must start with http:// or https://';
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $f['admin_user'])) $errors[] = 'Admin username: 3–60 letters, numbers, dot, dash, underscore.';
    if (!filter_var($f['admin_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid administrator email.';
    if (strlen($f['admin_pass']) < 10 || !preg_match('/[A-Za-z]/', $f['admin_pass']) || !preg_match('/\d/', $f['admin_pass'])) $errors[] = 'Admin password needs at least 10 characters including letters and numbers.';
    if ($f['admin_pass'] !== $pass2) $errors[] = 'Passwords do not match.';
    if (!$errors) {
        try {
            $pdo = new PDO('mysql:host=' . $f['db_host'] . ';port=' . (int)$f['db_port'] . ';dbname=' . $f['db_name'] . ';charset=utf8mb4', $f['db_user'], $f['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
            $pdo->query('SELECT 1');
        } catch (Throwable $e) { $errors[] = 'Database connection failed: ' . $e->getMessage(); $pdo = null; }
        if ($pdo) {
            try {
                $has = $pdo->query("SHOW TABLES LIKE 'administrators'")->fetch();
                if ($has && (int)$pdo->query('SELECT COUNT(*) FROM administrators')->fetchColumn() > 0) throw new RuntimeException('This database already contains an installation (administrators exist). Use an empty database or remove the old tables.');
                $sql = file_get_contents(APP_DIR . '/schema.sql');
                foreach (preg_split('/;\s*\n/', $sql) as $stmt) { $stmt = trim($stmt); if ($stmt !== '') $pdo->exec($stmt); }
                require APP_DIR . '/seed.php';
                seed_defaults($pdo, ['journal_name' => $f['journal_name'], 'site_url' => $f['site_url'], 'admin_email' => $f['admin_email'], 'timezone' => date_default_timezone_get()]);
                $pdo->prepare('INSERT INTO administrators (username, email, password_hash, role, is_active) VALUES (?,?,?,?,1)')->execute([$f['admin_user'], $f['admin_email'], password_hash($f['admin_pass'], PASSWORD_DEFAULT), 'admin']);
                $cfg = ['db_host' => $f['db_host'], 'db_port' => (int)$f['db_port'], 'db_name' => $f['db_name'], 'db_user' => $f['db_user'], 'db_pass' => $f['db_pass'], 'site_url' => $f['site_url'], 'debug' => false];
                if (file_put_contents(APP_DIR . '/config.php', "<?php\n// Generated by installer " . date('c') . "\nreturn " . var_export($cfg, true) . ";\n", LOCK_EX) === false) throw new RuntimeException('Could not write app/config.php. Make the app/ folder writable.');
                @chmod(APP_DIR . '/config.php', 0640);
                foreach (['uploads', 'uploads/articles', 'uploads/images', 'uploads/templates'] as $d) { @chmod(APP_ROOT . '/' . $d, 0755); }
                file_put_contents(APP_DIR . '/installed.lock', 'Installed ' . date('c') . "\n");
                $done = true;
            } catch (Throwable $e) { $errors[] = 'Installation failed: ' . $e->getMessage(); }
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Install Journal System</title><meta name="robots" content="noindex">
<style>body{font:15px/1.5 system-ui,sans-serif;background:#f2f4f7;color:#1d2733;margin:0}.w{max-width:720px;margin:24px auto;padding:0 14px}.c{background:#fff;border:1px solid #d9dfe7;border-radius:10px;padding:20px 24px;margin-bottom:16px}
h1{color:#14365d;margin:.2em 0}label{display:block;font-weight:600;margin:12px 0 3px}input{width:100%;padding:8px 10px;border:1px solid #b8c2cf;border-radius:5px;font:inherit}.r{display:grid;grid-template-columns:1fr 1fr;gap:12px}
button{background:#1f5a96;color:#fff;border:0;border-radius:6px;padding:11px 22px;font-size:1rem;cursor:pointer;margin-top:18px}.ok{color:#17653a}.bad{color:#b3261e}.warn{color:#8a6100}.err{background:#fdeceb;border:1px solid #f0b9b5;padding:10px 14px;border-radius:6px;margin-bottom:10px}small{color:#5d6b7a}ul{padding-left:20px}@media(max-width:600px){.r{grid-template-columns:1fr}}</style></head><body><div class="w">
<h1>Journal Publishing System – Installation</h1>
<?php if ($done): ?>
<div class="c"><h2 class="ok">Installation complete ✔</h2>
<p>The database tables, default settings, menus, pages and your administrator account have been created, and the installer is now locked.</p>
<ol><li><a href="<?= h($f['site_url']) ?>/admin/">Log in to the admin dashboard</a> and fill in <em>Journal Settings</em> (name, ISSN, publisher, DOI prefix).</li><li><strong>Delete the <code>install/</code> folder</strong> from your server.</li><li>Create your first issue and mark it as the current issue.</li></ol>
<p><a href="<?= h($f['site_url']) ?>/">View website</a></p></div>
<?php else: ?>
<div class="c"><h2>1. Server requirements</h2><ul><?php foreach ($req as $r) echo '<li class="' . ($r[1] ? 'ok' : ($r[2] ? 'bad' : 'warn')) . '">' . ($r[1] ? '✔ ' : ($r[2] ? '✘ ' : '! ')) . h($r[0]) . '</li>'; ?></ul></div>
<form method="post" class="c" autocomplete="off"><input type="hidden" name="_csrf" value="<?= h($_SESSION['csrf']) ?>"><h2>2. Database &amp; site</h2>
<?php foreach ($errors as $er) echo '<div class="err">' . h($er) . '</div>'; ?>
<div class="r"><div><label>Database host</label><input name="db_host" value="<?= h($f['db_host']) ?>" required></div><div><label>Port</label><input name="db_port" value="<?= h($f['db_port']) ?>"></div></div>
<label>Database name</label><input name="db_name" value="<?= h($f['db_name']) ?>" required>
<div class="r"><div><label>Database username</label><input name="db_user" value="<?= h($f['db_user']) ?>" required></div><div><label>Database password</label><input type="password" name="db_pass" value=""></div></div>
<label>Website URL <small>(no trailing slash; include sub-folder if any)</small></label><input name="site_url" value="<?= h($f['site_url']) ?>" required>
<label>Journal name <small>(can be changed later)</small></label><input name="journal_name" value="<?= h($f['journal_name']) ?>">
<h2>3. Administrator account</h2>
<div class="r"><div><label>Username</label><input name="admin_user" value="<?= h($f['admin_user']) ?>" required></div><div><label>Email</label><input type="email" name="admin_email" value="<?= h($f['admin_email']) ?>" required></div></div>
<div class="r"><div><label>Password <small>(min. 10, letters + numbers)</small></label><input type="password" name="admin_pass" required autocomplete="new-password"></div><div><label>Repeat password</label><input type="password" name="admin_pass2" required autocomplete="new-password"></div></div>
<button type="submit"<?= $canInstall ? '' : ' disabled' ?>>Install</button></form>
<?php endif; ?></div></body></html>
