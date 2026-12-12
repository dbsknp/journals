<?php
define('IN_ADMIN', true);
if (is_file(dirname(__DIR__) . '/app/diag.php')) require_once dirname(__DIR__) . '/app/diag.php';
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/lib.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$modules = ['dashboard', 'articles', 'issues', 'current', 'archive', 'authors', 'doi', 'metadata', 'crossref', 'menus', 'pages', 'settings', 'files', 'users', 'backup', 'announcements', 'board', 'indexing', 'highlights', 'sqlimport', 'messages', 'submissions', 'journals', 'certificates', 'certsettings', 'branding', 'applications', 'apc', 'apcsettings', 'infocards', 'covers', 'toc', 'reviews', 'login', 'logout'];
$m = $_GET['m'] ?? 'dashboard';
if (!is_string($m) || !in_array($m, $modules, true)) { $m = 'dashboard'; }
if (!admin_user() && $m !== 'login') { $m = 'login'; }
if (admin_user() && $m === 'login') { redirect(aurl('dashboard')); }
if (admin_user()) { ensure_article_columns(); }
// Editor: Articles section only (server-side, direct URLs and POST requests cannot bypass this)
if (admin_user() && admin_role() === 'editor' && !in_array($m, ['articles', 'logout', 'login'], true)) {
    if (is_post()) { http_response_code(403); exit('You do not have permission to access this section.'); }
    redirect(aurl('articles'));
}
require __DIR__ . '/modules/' . $m . '.php';
