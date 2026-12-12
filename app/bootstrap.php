<?php
// Core bootstrap: config, database, settings, helpers. Compatible with PHP 7.4+.
define('APP_DIR', __DIR__);
define('APP_ROOT', dirname(__DIR__));
require_once APP_DIR . '/compat.php';

if (!is_file(APP_DIR . '/config.php') || !is_file(APP_DIR . '/installed.lock')) {
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (defined('IN_ADMIN')) { $dir = rtrim(str_replace('\\', '/', dirname($dir)), '/'); }
    header('Location: ' . $dir . '/install/');
    exit;
}

$CONFIG = require APP_DIR . '/config.php';
// Always open the site on https://www.domain.com when the configured site address has www (domain.com -> www.domain.com)
$__sh = (string)parse_url((string)($CONFIG['site_url'] ?? ''), PHP_URL_HOST);
$__rh = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
if ($__sh !== '' && strpos($__sh, 'www.') === 0 && $__rh === substr($__sh, 4) && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    $__sc = (string)parse_url((string)$CONFIG['site_url'], PHP_URL_SCHEME) ?: 'https';
    header('Location: ' . $__sc . '://' . $__sh . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}
error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');

mb_internal_encoding('UTF-8');

require_once APP_DIR . '/helpers.php';
require_once APP_DIR . '/models.php';
require_once APP_DIR . '/countries.php';
require_once APP_DIR . '/uploads.php';
require_once APP_DIR . '/doi.php';
require_once APP_DIR . '/crossref.php';
require_once APP_DIR . '/mail.php';
require_once APP_DIR . '/certs.php';
require_once APP_DIR . '/applications.php';
require_once APP_DIR . '/apc.php';
require_once APP_DIR . '/toc.php';
require_once APP_DIR . '/docpdf.php';
require_once APP_DIR . '/reviews.php';

set_exception_handler(function ($ex) {
    error_log('JMS exception: ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    if (!headers_sent()) { http_response_code(500); }
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:sans-serif;padding:2rem"><h1>Something went wrong</h1><p>The server could not complete your request. Please try again later.</p>';
    if (!empty($GLOBALS['CONFIG']['debug'])) { echo '<pre>' . htmlspecialchars((string)$ex) . '</pre>'; }
});

$tz = setting('timezone', 'UTC');
date_default_timezone_set(in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC');

if (defined('IN_ADMIN') || defined('NEED_SESSION')) { start_session(); }
