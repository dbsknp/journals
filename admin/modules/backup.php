<?php
require_role('admin');
$act = $_GET['a'] ?? 'list';
$tables = ['administrators', 'journal_settings', 'issues', 'articles', 'article_authors', 'article_references', 'pages', 'menus', 'announcements', 'board_members', 'highlights', 'contact_messages', 'submissions', 'indexing_partners', 'our_journals', 'uploaded_files', 'doi_records', 'activity_logs', 'article_certificates', 'journal_profiles', 'cert_claims', 'board_applications', 'application_replies', 'apc_payments', 'apc_events', 'home_info_cards', 'home_info_card_items', 'review_assignments', 'review_reports', 'review_events'];
ensure_board_table(); ensure_indexing_table(); ensure_highlights_table(); ensure_messages_table(); ensure_submissions_table(); ensure_journals_table(); ensure_certificates_table(); ensure_cert_schema(); ensure_applications_tables(); ensure_apc_schema(); ensure_infocards_table(); ensure_reviews_schema(); ensure_id_registry();
function sql_dump(array $tables): string {
    $pdo = db(); $o = "-- Journal backup " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
    foreach ($tables as $t) {
        $o .= "DELETE FROM `$t`;\n";
        $st = $pdo->query("SELECT * FROM `$t`");
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $vals = [];
            foreach ($r as $v) { $vals[] = $v === null ? 'NULL' : str_replace(["\r", "\n"], ['\\r', '\\n'], $pdo->quote((string)$v)); }
            $o .= "INSERT INTO `$t` (`" . implode('`,`', array_keys($r)) . "`) VALUES (" . implode(',', $vals) . ");\n";
        }
    }
    return $o . "SET FOREIGN_KEY_CHECKS=1;\n";
}
if ($act === 'download' && is_post()) {
    csrf_verify(); log_activity('backup_download');
    header('Content-Type: application/sql; charset=UTF-8'); header('Content-Disposition: attachment; filename="journal-backup-' . date('Ymd-His') . '.sql"');
    echo sql_dump($tables); exit;
}
if ($act === 'restore' && is_post()) {
    csrf_verify();
    try {
        if (!has_upload('sqlfile') || $_FILES['sqlfile']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Choose a .sql backup file made by this system.');
        if (empty($_POST['confirm'])) throw new RuntimeException('Tick the confirmation box. Restoring replaces current content.');
        $lines = file($_FILES['sqlfile']['tmp_name'], FILE_IGNORE_NEW_LINES);
        $pdo = db(); $n = 0;
        ensure_id_registry(); registry_note_sql(implode("\n", $lines));   // remember the highest Article ID / PDF link number of this backup so they are never reused
        $allowed = '/^(SET NAMES utf8mb4|SET FOREIGN_KEY_CHECKS=[01]|DELETE FROM `(' . implode('|', $tables) . ')`|INSERT INTO `(' . implode('|', $tables) . ')` )/';
        foreach ($lines as $l) { $l = trim($l); if ($l === '' || strpos($l, '--') === 0) continue; if (!preg_match($allowed, $l)) throw new RuntimeException('Unexpected statement in file; restore aborted before changes: ' . mb_substr($l, 0, 60)); }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($lines as $l) { $l = trim($l); if ($l === '' || strpos($l, '--') === 0) continue; $pdo->exec($l); $n++; }
        } finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
        settings_all(true); flash('Restore complete (' . $n . ' statements). Uploaded files are not part of the SQL backup.');
        $_SESSION = []; redirect(aurl('login'));
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); redirect(aurl('backup')); }
}
function uploads_stats(): array {
    $n = 0; $size = 0; $root = APP_ROOT . '/uploads';
    if (is_dir($root)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) { if ($f->isFile()) { $n++; $size += $f->getSize(); } }
    return [$n, $size];
}
if (in_array($act, ['uploads_zip', 'full_zip'], true) && is_post()) {
    csrf_verify();
    if (!class_exists('ZipArchive')) { flash('The ZIP extension (ZipArchive) is not available on this server. Download the files with cPanel File Manager instead.', 'danger'); redirect(aurl('backup')); }
    @set_time_limit(0); @ignore_user_abort(true);
    $tmp = tempnam(sys_get_temp_dir(), 'jmsbk'); $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { flash('Could not create the ZIP file in the temporary folder.', 'danger'); redirect(aurl('backup')); }
    $root = realpath(APP_ROOT . '/uploads');
    if ($root) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!$f->isFile()) continue;
        $rel = 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        $zip->addFile($f->getPathname(), $rel);
        if (method_exists($zip, 'setCompressionName') && preg_match('/\.(pdf|jpe?g|png|gif|webp|zip|docx)$/i', $rel)) @$zip->setCompressionName($rel, ZipArchive::CM_STORE);   // already compressed: store, much faster
    }
    $sd = realpath(submission_dir());
    if ($sd) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sd, FilesystemIterator::SKIP_DOTS)) as $f2) { if ($f2->isFile() && basename($f2->getPathname()) !== '.htaccess' && basename($f2->getPathname()) !== 'index.html') $zip->addFile($f2->getPathname(), 'submissions/' . basename($f2->getPathname())); }
    if ($act === 'full_zip') $zip->addFromString('database-backup.sql', sql_dump($tables));
    $zip->close();
    log_activity('backup_zip', $act);
    $fn = ($act === 'full_zip' ? 'journal-full-backup-' : 'journal-uploads-') . date('Ymd-His') . '.zip';
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . $fn . '"'); header('Content-Length: ' . filesize($tmp)); header('Cache-Control: no-store');
    readfile($tmp); @unlink($tmp); exit;
}
if ($act === 'optimize' && is_post()) {
    csrf_verify(); foreach ($tables as $t) { db()->query("OPTIMIZE TABLE `$t`")->fetchAll(); } flash('Tables optimized.'); redirect(aurl('backup'));
}
if ($act === 'clearlogs' && is_post()) { csrf_verify(); q('DELETE FROM activity_logs WHERE created_at < (NOW() - INTERVAL 90 DAY)'); flash('Logs older than 90 days cleared.'); redirect(aurl('backup')); }
$stats = rows("SELECT table_name AS t, table_rows AS r, ROUND((data_length + index_length)/1024) AS kb FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name");
$logs = rows('SELECT l.*, a.username FROM activity_logs l LEFT JOIN administrators a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 60');
admin_header('Backup & Database', 'backup'); ?>
<div class="grid2">
<div><h2>Download backup</h2><p class="muted">Full SQL export of all content, settings and users. PDFs and images live in <code>uploads/</code> — back those up via cPanel/FTP.</p>
<form method="post" action="<?= e(aurl('backup', ['a' => 'download'])) ?>"><?= csrf_field() ?><button class="btn" type="submit">Download SQL backup</button></form></div>
<div><h2>Restore backup</h2><form method="post" enctype="multipart/form-data" action="<?= e(aurl('backup', ['a' => 'restore'])) ?>" data-confirm="Restoring REPLACES all current content. Continue?"><?= csrf_field() ?>
<input type="file" name="sqlfile" accept=".sql" required><?= fld('I understand current content will be replaced', 'confirm', 0, ['type' => 'checkbox']) ?><button class="btn btn-danger" type="submit">Restore</button></form></div></div>
<?php [$fileCount, $fileBytes] = uploads_stats(); ?>
<div class="card-a"><h2>Download uploads (PDFs, images, templates)</h2>
<p class="muted">Everything inside the <code>uploads/</code> folder: <strong><?= (int)$fileCount ?></strong> files, <strong><?= e(number_format($fileBytes / 1048576, 1)) ?> MB</strong>. A big folder can take a few minutes to prepare – keep the tab open.</p>
<form method="post" class="inline" action="<?= e(aurl('backup', ['a' => 'uploads_zip'])) ?>"><?= csrf_field() ?><button class="btn" type="submit">Download uploads as ZIP</button></form>
<form method="post" class="inline" action="<?= e(aurl('backup', ['a' => 'full_zip'])) ?>"><?= csrf_field() ?><button class="btn btn-light" type="submit">Download FULL backup (database + uploads) as ZIP</button></form></div>
<h2>Database tables</h2><table class="tbl"><tr><th>Table</th><th>Rows (approx.)</th><th>Size (KB)</th></tr>
<?php foreach ($stats as $s): ?><tr><td><?= e($s['t']) ?></td><td><?= (int)$s['r'] ?></td><td><?= (int)$s['kb'] ?></td></tr><?php endforeach; ?></table>
<p><?= confirm_form(aurl('backup', ['a' => 'optimize']), [], 'Optimize tables', 'Optimize all tables?', 'btn btn-light') ?> <?= confirm_form(aurl('backup', ['a' => 'clearlogs']), [], 'Clear logs older than 90 days', 'Clear old activity logs?', 'btn btn-light') ?></p>
<h2>Activity log</h2><table class="tbl"><tr><th>When</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr>
<?php foreach ($logs as $l): ?><tr><td class="small"><?= e($l['created_at']) ?></td><td><?= e($l['username'] ?: '—') ?></td><td><?= e($l['action']) ?></td><td class="small"><?= e($l['details']) ?></td><td class="small"><?= e($l['ip']) ?></td></tr><?php endforeach; ?></table>
<?php admin_footer();
