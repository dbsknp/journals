<?php
$issues = rows('SELECT id, volume, issue_number, pub_year FROM issues ORDER BY pub_year DESC, CAST(volume AS UNSIGNED) DESC, volume DESC, CAST(issue_number AS UNSIGNED) DESC, issue_number DESC');
$arts = rows("SELECT a.id, a.title, a.doi, a.status, i.volume, i.issue_number FROM articles a LEFT JOIN issues i ON i.id = a.issue_id ORDER BY a.id DESC LIMIT 500");
$errors = []; $notes = []; $xml = null;

if (is_post()) {
    csrf_verify();
    $mode = post('mode'); $ids = [];
    if ($mode === 'article') { $ids = [(int)post('article_id')]; }
    elseif ($mode === 'issue') { $ids = array_map('intval', array_column(rows("SELECT id FROM articles WHERE issue_id = ? AND status = 'published'", [(int)post('issue_id')]), 'id')); if (!$ids) $errors[] = 'That issue has no published articles.'; }
    elseif ($mode === 'multiple') { $ids = array_map('intval', (array)($_POST['article_ids'] ?? [])); }
    elseif ($mode === 'batch') { $ids = array_map('intval', array_column(rows("SELECT id FROM articles WHERE status = 'published' AND doi IS NOT NULL AND doi <> ''"), 'id')); if (!$ids) $errors[] = 'No published articles with DOIs found.'; }
    else $errors[] = 'Choose an export type.';
    if (!$errors) {
        [$xml, $errors, $notes] = crossref_build($ids);
        if ($xml && post('do') === 'download') {
            crossref_mark_exported($ids);
            log_activity('crossref_export', count($ids) . ' article(s)');
            header('Content-Type: application/xml; charset=UTF-8');
            header('Content-Disposition: attachment; filename="crossref-' . date('Ymd-His') . '.xml"');
            header('Content-Length: ' . strlen($xml));
            echo $xml; exit;
        }
    }
}
admin_header('Crossref XML Export', 'crossref');
foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>';
foreach ($notes as $n) echo '<div class="alert alert-info">' . e($n) . '</div>';
?>
<p class="muted">Generates a Crossref 5.3.1 deposit file from your database. Download it and upload it in your Crossref account. <strong>Exporting does not register DOIs.</strong></p>
<form method="post" class="form"><?= csrf_field() ?>
<fieldset><legend>1. Individual article</legend><div class="inline-form"><label><input type="radio" name="mode" value="article"> Export</label>
<select name="article_id"><?php foreach ($arts as $a) echo '<option value="' . (int)$a['id'] . '">' . e(excerpt($a['title'], 80)) . ($a['doi'] ? '' : ' [no DOI]') . '</option>'; ?></select></div></fieldset>
<fieldset><legend>2. Complete issue</legend><div class="inline-form"><label><input type="radio" name="mode" value="issue"> Export all published articles of</label>
<select name="issue_id"><?php foreach ($issues as $i) echo '<option value="' . (int)$i['id'] . '">Vol. ' . e($i['volume']) . ', No. ' . e($i['issue_number']) . ' (' . (int)$i['pub_year'] . ')</option>'; ?></select></div></fieldset>
<fieldset><legend>3. Multiple articles</legend><label><input type="radio" name="mode" value="multiple"> Export the ticked articles</label>
<div class="checklist"><?php foreach ($arts as $a): ?><label class="chk"><input type="checkbox" name="article_ids[]" value="<?= (int)$a['id'] ?>"> <?= e(excerpt($a['title'], 90)) ?> <span class="muted small"><?= e($a['doi'] ?: 'no DOI') ?> · <?= e($a['status']) ?></span></label><?php endforeach; ?></div></fieldset>
<fieldset><legend>4. Batch</legend><label><input type="radio" name="mode" value="batch"> All published articles that have a DOI</label></fieldset>
<p><button class="btn" type="submit" name="do" value="download">Export Crossref XML (download)</button> <button class="btn btn-light" type="submit" name="do" value="preview">Validate &amp; preview only</button></p></form>
<?php if ($xml && post('do') !== 'download'): ?><h2>Preview</h2><pre class="code"><?= e($xml) ?></pre><?php endif; ?>
<?php admin_footer();
