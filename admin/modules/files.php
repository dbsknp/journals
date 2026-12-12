<?php
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if (is_post() && in_array($act, ['upload', 'remove', 'orphan'], true)) {
    csrf_verify();
    try {
        if ($act === 'upload') {
            $a = row('SELECT * FROM articles WHERE id = ?', [$id]); if (!$a) throw new RuntimeException('Article not found.');
            if (!has_upload('pdf')) throw new RuntimeException('Choose a PDF file.');
            $new = save_pdf('pdf', $id);
            q('UPDATE articles SET pdf_file = ?, pdf_original_name = ?, article_code = ?, updated_at = NOW() WHERE id = ?', [$new, clean_upload_name((string)$_FILES['pdf']['name']), article_code_from_name((string)$_FILES['pdf']['name']) ?: null, $id]);
            if ($a['pdf_file'] && $a['pdf_file'] !== $new) delete_pdf_file($a['pdf_file']);
            log_activity('pdf_upload', '#' . $id); flash('PDF uploaded. The article page now links to the new file.');
        } elseif ($act === 'remove') {
            $a = row('SELECT * FROM articles WHERE id = ?', [$id]); if ($a && $a['pdf_file']) { q('UPDATE articles SET pdf_file = NULL, pdf_original_name = NULL WHERE id = ?', [$id]); delete_pdf_file($a['pdf_file']); flash('PDF removed.'); }
        } else {
            $f = basename(post('file'));
            if ($f !== '' && !val('SELECT COUNT(*) FROM articles WHERE pdf_file = ?', [$f])) { delete_pdf_file($f); flash('Orphan file deleted.'); }
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'danger'); }
    redirect(aurl('files'));
}
$list = rows('SELECT id, title, pdf_file, pdf_galley_id, status FROM articles ORDER BY (pdf_file IS NULL) ASC, id DESC LIMIT 300');
$sizes = []; foreach (rows("SELECT stored_name, size_bytes FROM uploaded_files WHERE file_type = 'article_pdf'") as $r) $sizes[$r['stored_name']] = $r['size_bytes'];
$inDb = array_column(rows('SELECT pdf_file FROM articles WHERE pdf_file IS NOT NULL'), 'pdf_file');
$orphans = []; foreach ((array)glob(upload_dir('articles') . '/*.pdf') as $p) { if (!in_array(basename($p), $inDb, true)) $orphans[] = basename($p); }
admin_header('PDF Management', 'files'); ?>
<p class="muted">Each article has one PDF with its own URL. Uploading a replacement updates the link automatically; the landing page never breaks. Max <?= (int)setting('max_pdf_mb', '20') ?> MB, PDF only.</p>
<table class="tbl"><tr><th>Article</th><th>Current PDF</th><th>Upload / replace</th></tr>
<?php foreach ($list as $a): ?><tr><td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= e(excerpt($a['title'], 80)) ?></a> <span class="st st-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td>
<td class="small"><?php if ($a['pdf_file']): ?><a href="<?= e(pdf_url($a)) ?>" target="_blank" rel="noopener"><?= e(pdf_url($a)) ?></a> <span class="muted">(<?= e($a['pdf_file']) ?>)</span> (<?= e(number_format(($sizes[$a['pdf_file']] ?? @filesize(upload_dir('articles') . '/' . $a['pdf_file'])) / 1048576, 2)) ?> MB)
<?= confirm_form(aurl('files', ['a' => 'remove', 'id' => $a['id']]), [], 'Remove', 'Remove this PDF?') ?><?php else: ?><span class="muted">none</span><?php endif; ?></td>
<td><form method="post" enctype="multipart/form-data" class="inline-form" action="<?= e(aurl('files', ['a' => 'upload', 'id' => $a['id']])) ?>"><?= csrf_field() ?><input type="file" name="pdf" accept="application/pdf,.pdf" required><button class="btn btn-sm" type="submit">Upload</button></form></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="3" class="muted">No articles.</td></tr>'; ?></table>
<?php if ($orphans): ?><h2>Unreferenced PDF files</h2><p class="small muted">These files exist in uploads/articles but no article links to them.</p>
<ul><?php foreach ($orphans as $o) echo '<li>' . e($o) . ' ' . confirm_form(aurl('files', ['a' => 'orphan']), ['file' => $o], 'Delete', 'Delete this file?') . '</li>'; ?></ul><?php endif; ?>
<?php admin_footer();
