<?php
$cur = get_current_issue();
$explicit = row("SELECT * FROM issues WHERE is_current = 1");
admin_header('Current Issue', 'current');
?>
<p class="muted">The homepage and <code>/current-issue</code> always show the issue selected here. Switching is instant; the previous issue automatically appears in the Archive.</p>
<?php if ($cur): ?>
<div class="card-a"><h2>Vol. <?= (int)$cur['volume'] ?>, Issue <?= (int)$cur['issue_number'] ?> (<?= e($cur['pub_year']) ?>)<?= $cur['title'] ? ' – ' . e($cur['title']) : '' ?></h2>
<p><?= $explicit ? '<span class="st st-published">explicitly current</span>' : '<span class="st st-draft">auto-selected (newest published issue)</span>' ?></p>
<p><a class="btn btn-light" href="<?= e(aurl('issues', ['a' => 'edit', 'id' => $cur['id']])) ?>">Edit issue</a> <a class="btn btn-light" target="_blank" rel="noopener" href="<?= e(url('current-issue')) ?>">View on website ↗</a> <a class="btn" href="<?= e(aurl('articles', ['a' => 'new', 'issue_id' => $cur['id']])) ?>">+ Add article</a></p>
<?php $arts = rows("SELECT id, title, status FROM articles WHERE issue_id = ? ORDER BY sort_order, CAST(page_start AS UNSIGNED), id", [$cur['id']]); ?>
<table class="tbl"><tr><th>Articles in current issue (<?= count($arts) ?>)</th><th>Status</th></tr>
<?php foreach ($arts as $a): ?><tr><td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= e($a['title']) ?></a></td><td><span class="st st-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td></tr><?php endforeach; ?></table></div>
<?php else: ?><div class="alert alert-warning">No current issue yet. Create an issue first.</div><?php endif; ?>
<h2>Change current issue</h2>
<form method="post" class="form inline-form" action="<?= e(aurl('issues', ['a' => 'set_current', 'id' => 0])) ?>" id="setCurrentForm" data-confirm="Switch the current issue? The homepage updates immediately."><?= csrf_field() ?>
<input type="hidden" name="back" value="<?= e(aurl('current')) ?>">
<select name="issue_picker" id="issuePicker"><?php foreach (issue_options(false) as $k => $v) echo '<option value="' . (int)$k . '"' . ($cur && (int)$cur['id'] === (int)$k ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select>
<button class="btn" type="submit">Set as Current Issue</button></form>
<p class="small muted">Selecting a draft issue publishes it automatically. Any issue — new, future or old — can be made current at any time.</p>
<?php admin_footer();
