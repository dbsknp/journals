<?php
// Table of Contents (PDF) for every Volume / Issue: generate, preview and download. Built from the articles published in the issue right now.
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if (in_array($act, ['preview', 'download'], true)) {
    $i = row('SELECT * FROM issues WHERE id = ?', [$id]);
    if (!$i) { flash('Issue not found.', 'danger'); redirect(aurl('toc')); }
    toc_send($i, $act === 'download');
}
$issues = rows("SELECT i.*, (SELECT COUNT(*) FROM articles a WHERE a.issue_id = i.id AND a.status = 'published') AS pub_count FROM issues i ORDER BY i.pub_year DESC, CAST(i.volume AS UNSIGNED) DESC, CAST(i.issue_number AS UNSIGNED) DESC, i.id DESC");
admin_header('Table of Contents (PDF)', 'toc');
?>
<p class="muted">A journal-branded Table of Contents is generated automatically for each Volume and Issue from the <strong>published</strong> articles of that issue (titles, authors and page numbers). It is rebuilt every time you open it, so it is always up to date: there is nothing to regenerate after adding or publishing an article. The header uses the journal logo, name, ISSN and website from Journal Settings.</p>
<table class="tbl"><tr><th>Volume / Issue</th><th>Published articles</th><th>Table of Contents</th></tr>
<?php foreach ($issues as $i): ?><tr><td><strong>Volume <?= e($i['volume']) ?>, Issue <?= e($i['issue_number']) ?></strong> <span class="muted">(<?= (int)$i['pub_year'] ?>)</span><div class="small muted"><?= e($i['title']) ?></div></td>
<td><?= (int)$i['pub_count'] ?></td>
<td class="nowrap"><a class="btn btn-sm" target="_blank" rel="noopener" href="<?= e(aurl('toc', ['a' => 'preview', 'id' => $i['id']])) ?>">Generate &amp; preview</a> <a class="btn btn-sm btn-light" href="<?= e(aurl('toc', ['a' => 'download', 'id' => $i['id']])) ?>">Download PDF</a></td></tr>
<?php endforeach; if (!$issues) echo '<tr><td colspan="3" class="muted">No issues yet.</td></tr>'; ?></table>
<?php admin_footer();
