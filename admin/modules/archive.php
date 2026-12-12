<?php
$cur = get_current_issue();
admin_header('Archive', 'archive');
$pub = rows("SELECT i.*, (SELECT COUNT(*) FROM articles a WHERE a.issue_id = i.id AND a.status='published') AS n FROM issues i WHERE i.status='published' AND i.id <> ? ORDER BY i.pub_year DESC, CAST(i.volume AS UNSIGNED) DESC, i.volume DESC, CAST(i.issue_number AS UNSIGNED) DESC, i.issue_number DESC", [$cur ? $cur['id'] : 0]);
$draft = rows("SELECT * FROM issues WHERE status='draft' ORDER BY pub_year DESC, CAST(volume AS UNSIGNED) DESC, volume DESC, CAST(issue_number AS UNSIGNED) DESC, issue_number DESC");
?>
<p class="muted">The archive is built automatically: every published issue except the current one appears on the public <a href="<?= e(url('archives')) ?>" target="_blank" rel="noopener">Archives</a> page. No manual updates are needed.</p>
<h2>Published archive (<?= count($pub) ?>)</h2>
<table class="tbl"><tr><th>Year</th><th>Volume</th><th>Issue</th><th>Title</th><th>Articles</th><th>Actions</th></tr>
<?php foreach ($pub as $i): ?><tr><td><?= e($i['pub_year']) ?></td><td><?= (int)$i['volume'] ?></td><td><?= (int)$i['issue_number'] ?></td><td><?= e($i['title']) ?></td><td><?= (int)$i['n'] ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('issues', ['a' => 'edit', 'id' => $i['id']])) ?>">Edit</a> <a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="<?= e(issue_url($i)) ?>">View</a>
<?= confirm_form(aurl('issues', ['a' => 'set_current', 'id' => $i['id']]), ['back' => aurl('archive')], 'Make current', 'Make this the current issue?', 'btn-sm') ?>
<?= confirm_form(aurl('issues', ['a' => 'toggle', 'id' => $i['id']]), ['back' => aurl('archive')], 'Hide from archive', 'Hide this issue (set to draft)?', 'btn-sm btn-light') ?></td></tr>
<?php endforeach; if (!$pub) echo '<tr><td colspan="6" class="muted">No archived issues yet.</td></tr>'; ?></table>
<h2>Hidden (draft) issues (<?= count($draft) ?>)</h2>
<table class="tbl"><tr><th>Issue</th><th>Year</th><th>Actions</th></tr>
<?php foreach ($draft as $i): ?><tr><td>Vol. <?= (int)$i['volume'] ?>, No. <?= (int)$i['issue_number'] ?> <?= e($i['title']) ?></td><td><?= e($i['pub_year']) ?></td>
<td><?= confirm_form(aurl('issues', ['a' => 'toggle', 'id' => $i['id']]), ['back' => aurl('archive')], 'Publish to archive', 'Publish this issue?', 'btn-sm') ?> <a class="btn btn-sm btn-light" href="<?= e(aurl('issues', ['a' => 'edit', 'id' => $i['id']])) ?>">Edit</a></td></tr>
<?php endforeach; if (!$draft) echo '<tr><td colspan="3" class="muted">None.</td></tr>'; ?></table>
<?php admin_footer();
