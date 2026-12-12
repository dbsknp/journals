<?php
// Diagnostics: records fatal PHP errors (and a missing database driver) in app/last-error.log so a blank "HTTP 500" page can be explained.
// The log is inside app/, which the web server blocks. Delete the file whenever you like.
if (!defined('JMS_DIAG')) {
    define('JMS_DIAG', 1);
    function jms_diag_log($msg) {
        $f = __DIR__ . '/last-error.log';
        if (@is_file($f) && @filesize($f) > 200000) { @unlink($f); }
        @file_put_contents($f, date('Y-m-d H:i:s') . ' | PHP ' . PHP_VERSION . ' | ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    }
    function jms_diag_page($text) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
        echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Server error</title><body style="font-family:sans-serif;padding:2rem;max-width:42rem"><h1>Something went wrong</h1><p>' . htmlspecialchars($text) . '</p>';
    }
    register_shutdown_function(function () {
        $e = error_get_last();
        if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) return;
        jms_diag_log($e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
        jms_diag_page('The server could not complete your request. The site administrator can find the reason in app/last-error.log.');
    });
    if (!extension_loaded('pdo_mysql')) {
        jms_diag_log("Required PHP extension 'pdo_mysql' is not enabled for this PHP version.");
        jms_diag_page("The PHP extension 'pdo_mysql' is not enabled for this PHP version. In your hosting control panel (for example Select PHP Version / PHP Extensions) enable pdo_mysql (and mysqlnd) for PHP " . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ', then reload.');
        exit;
    }
}
