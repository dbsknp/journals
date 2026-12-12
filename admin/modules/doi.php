<?php
$act = $_GET['a'] ?? 'list';
if (is_post()) {
    csrf_verify();
    $pdo = db();
    try {
        if ($act === 'settings') {
            require_role('admin');
            $prefix = post('doi_prefix'); $sep = post('doi_separator', '.'); $pat = post('doi_suffix_pattern');
            if ($prefix !== '' && !preg_match('#^10\.\d{4,9}(/[^\s]*)?$#', $prefix)) throw new RuntimeException('DOI prefix must start with 10.xxxx (e.g. 10.63671/xxxx).');
            if ($pat === '' || preg_match('/[\s"<>]/', $pat)) throw new RuntimeException('Suffix pattern is empty or contains invalid characters.');
            if (!in_array($sep, ['.', '/', '-', '_', ''], true)) $sep = '.';
            save_setting('doi_prefix', $prefix); save_setting('doi_separator', $sep); save_setting('doi_suffix_pattern', $pat);
            log_activity('doi_settings'); flash('DOI settings saved.');
        } elseif ($act === 'generate') {
            $aid = (int)($_GET['id'] ?? 0);
            $pdo->beginTransaction();
            $a = article_for_doi($aid); if (!$a) throw new RuntimeException('Article not found.');
            if (!empty($a['doi'])) throw new RuntimeException('Article already has a DOI; it was not replaced.');
            doi_assign($aid, doi_generate($a), 'Generated from pattern');
            $pdo->commit(); flash('DOI generated.');
        } elseif ($act === 'generate_all') {
            $pdo->beginTransaction(); $n = 0;
            foreach (rows("SELECT id FROM articles WHERE (doi IS NULL OR doi = '') AND status = 'published'") as $r) { doi_assign((int)$r['id'], doi_generate(article_for_doi((int)$r['id'])), 'Bulk generated'); $n++; }
            $pdo->commit(); flash($n . ' DOI(s) generated for published articles without one.');
        } elseif ($act === 'manual') {
            $aid = (int)($_GET['id'] ?? 0);
            $pdo->beginTransaction();
            doi_assign($aid, post('doi'), 'Manual entry', !empty($_POST['confirm']));
            $pdo->commit(); flash('DOI saved.');
        }
        log_activity('doi_' . $act, 'id=' . (int)($_GET['id'] ?? 0));
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex instanceof RuntimeException ? $ex->getMessage() : 'Database error (is the DOI a duplicate?).', 'danger');
    }
    redirect(aurl('doi'));
}
$list = rows(ARTICLE_SELECT . 'ORDER BY (a.doi IS NULL OR a.doi = \'\') DESC, a.id DESC LIMIT 300');
$hist = rows('SELECT r.*, a.title FROM doi_records r JOIN articles a ON a.id = r.article_id ORDER BY r.id DESC LIMIT 25');
$sample = ['id' => 7, 'created_at' => date('Y-m-d'), 'i_volume' => 1, 'i_number' => 2, 'i_year' => (int)date('Y'), 'issue_id' => 1, 'issue_status' => 'published', 'publication_date' => date('Y-m-d'), 'issue_date' => null];
admin_header('DOI Management', 'doi');
?>
<?php if (admin_user()['role'] === 'admin'): ?>
<form method="post" class="form" action="<?= e(aurl('doi', ['a' => 'settings'])) ?>"><?= csrf_field() ?>
<fieldset><legend>DOI format</legend><div class="grid3">
<?= fld('DOI prefix', 'doi_prefix', setting('doi_prefix'), ['help' => 'e.g. 10.63671/xxxx']) ?>
<?= fld('Separator between prefix and suffix', 'doi_separator', setting('doi_separator', '.'), ['type' => 'select', 'options' => ['.' => '. (dot)', '/' => '/ (slash)', '-' => '- (hyphen)', '_' => '_ (underscore)', '' => 'none']]) ?>
<?= fld('Suffix pattern', 'doi_suffix_pattern', setting('doi_suffix_pattern', '{YEAR}.{VOLUME}.{ISSUE}.{ARTICLE_ID}'), ['help' => 'Placeholders: {YEAR} {VOLUME} {ISSUE} {ARTICLE_ID}. Zero-pad with {ISSUE:2}.']) ?></div>
<p class="small">Example with a sample article (vol 1, issue 2, id 7): <code><?= e(setting('doi_prefix') ? doi_join(doi_suffix_for($sample)) : '(set a prefix)') ?></code></p>
<button class="btn" type="submit">Save DOI settings</button></fieldset></form>
<?php endif; ?>
<p><?= confirm_form(aurl('doi', ['a' => 'generate_all']), [], 'Generate DOIs for all published articles without one', 'Generate DOIs for every published article that has none? Existing DOIs are not touched.', 'btn') ?></p>
<table class="tbl"><tr><th>Article</th><th>DOI</th><th>Assign / edit manually</th></tr>
<?php foreach ($list as $a): ?><tr><td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= e($a['title']) ?></a><div class="small muted"><?= $a['issue_id'] ? 'Vol. ' . (int)$a['i_volume'] . ' No. ' . (int)$a['i_number'] : 'No issue' ?> · <?= e($a['status']) ?></div></td>
<td class="small"><?php if ($a['doi']): ?><a href="<?= e(article_doi_url($a)) ?>" target="_blank" rel="noopener"><?= e($a['doi']) ?></a><?php else: ?><span class="muted">not assigned</span><?php endif; ?></td>
<td><form method="post" class="inline-form" action="<?= e(aurl('doi', ['a' => 'manual', 'id' => $a['id']])) ?>"><?= csrf_field() ?>
<input type="text" name="doi" value="<?= e($a['doi']) ?>" placeholder="10.xxxx/…" size="34">
<?php if ($a['doi']): ?><label class="chk small"><input type="checkbox" name="confirm" value="1"> confirm change</label><?php endif; ?>
<button class="btn btn-sm btn-light" type="submit">Save</button></form>
<?php if (!$a['doi']): ?><?= confirm_form(aurl('doi', ['a' => 'generate', 'id' => $a['id']]), [], 'Auto-generate', 'Generate a DOI for this article from the pattern?', 'btn-sm') ?><?php endif; ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="3" class="muted">No articles.</td></tr>'; ?></table>
<h2>Recent DOI activity</h2>
<table class="tbl"><tr><th>When</th><th>Action</th><th>DOI</th><th>Article</th><th>Note</th></tr>
<?php foreach ($hist as $h): ?><tr><td class="small"><?= e($h['created_at']) ?></td><td><?= e($h['action']) ?></td><td class="small"><?= e($h['doi']) ?></td><td><?= e(excerpt($h['title'], 50)) ?></td><td class="small"><?= e($h['note']) ?></td></tr>
<?php endforeach; if (!$hist) echo '<tr><td colspan="5" class="muted">No activity yet.</td></tr>'; ?></table>
<p class="small muted">Status note: “exported” means a Crossref XML file was downloaded. It does not confirm registration with Crossref.</p>
<?php admin_footer();
