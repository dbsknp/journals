<?php
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);

if (is_post() && $act === 'delete') {
    csrf_verify();
    $i = row('SELECT * FROM issues WHERE id = ?', [$id]);
    if (!$i) flash('Issue not found.', 'danger');
    elseif ($i['is_current']) flash('You cannot delete the current issue. Set another issue as current first.', 'danger');
    else { delete_image_file($i['cover_image']); q('DELETE FROM issues WHERE id = ?', [$id]); log_activity('issue_delete', '#' . $id); flash('Issue deleted. Its articles are now unassigned.'); }
    redirect(aurl('issues'));
}
if (is_post() && $act === 'set_current') {
    csrf_verify();
    try { set_current_issue($id); log_activity('issue_set_current', '#' . $id); flash('Current issue updated. The homepage now shows this issue and the previous one moved to the archive.'); }
    catch (Throwable $e) { flash($e->getMessage(), 'danger'); }
    redirect(safe_back(aurl('issues')));
}
if (is_post() && $act === 'toggle') {
    csrf_verify();
    $i = row('SELECT * FROM issues WHERE id = ?', [$id]);
    if ($i && $i['is_current'] && $i['status'] === 'published') flash('The current issue cannot be unpublished. Choose another current issue first.', 'danger');
    elseif ($i) { q('UPDATE issues SET status = ?, updated_at = NOW() WHERE id = ?', [$i['status'] === 'published' ? 'draft' : 'published', $id]); flash('Issue status changed.'); }
    redirect(safe_back(aurl('issues')));
}
if (is_post() && $act === 'reorder') {
    csrf_verify();
    foreach ((array)($_POST['order'] ?? []) as $aid => $n) { q('UPDATE articles SET sort_order = ? WHERE id = ? AND issue_id = ?', [(int)$n, (int)$aid, $id]); }
    flash('Article order saved.'); redirect(aurl('issues', ['a' => 'edit', 'id' => $id]));
}

$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM issues WHERE id = ?', [$id]) : null;
    if ($act === 'edit' && !$old) { flash('Issue not found.', 'danger'); redirect(aurl('issues')); }
    $special = !empty($_POST['is_special']) ? 1 : 0;
    $d = ['volume' => post('volume'), 'issue_number' => post('issue_number'), 'is_special' => $special, 'title' => post('title'), 'pub_year' => (int)post('pub_year'),
        'publication_date' => (string)($old['publication_date'] ?? ''), 'editorial_note' => clean_html((string)($_POST['editorial_note'] ?? '')), 'description' => trim((string)($_POST['description'] ?? '')),
        'summary' => trim((string)($_POST['summary'] ?? '')), 'status' => post('status') === 'published' ? 'published' : 'draft', 'is_current' => !empty($_POST['set_current'])];
    foreach (['volume' => 'Volume', 'issue_number' => 'Issue'] as $k => $lbl) {
        if ($d[$k] === '') $errors[] = $lbl . ' is required.';
        elseif ($special && !preg_match('/^[A-Za-z0-9 ._\-]{1,30}$/', $d[$k])) $errors[] = $lbl . ': letters, numbers, space, dot, dash or underscore only (max 30).';
        elseif (!$special && !preg_match('/^[1-9][0-9]{0,8}$/', $d[$k])) $errors[] = $lbl . ' must be a whole number (tick “Special issue” to use letters).';
    }
    if ($d['publication_date'] !== '' && !valid_date($d['publication_date'])) $errors[] = 'Publication date is invalid.';
    if ($d['pub_year'] < 1000 || $d['pub_year'] > 2200) { if ($d['publication_date'] !== '' && valid_date($d['publication_date'])) $d['pub_year'] = (int)substr($d['publication_date'], 0, 4); else $errors[] = 'Enter a valid publication year.'; }
    if (!$errors && val('SELECT COUNT(*) FROM issues WHERE volume = ? AND issue_number = ? AND id <> ?', [$d['volume'], $d['issue_number'], $old ? $old['id'] : 0]) > 0) $errors[] = 'An issue with this volume and number already exists.';
    if ($old && $old['is_current'] && !$d['is_current'] && $d['status'] === 'draft') $errors[] = 'The current issue must be published.';
    if (!$errors) {
        $pdo = db(); $newCover = null; $delCover = null;
        try {
            $pdo->beginTransaction();
            $slug = slugify('volume-' . $d['volume'] . '-issue-' . $d['issue_number'], 100);
            $cover = $old['cover_image'] ?? null;
            if (has_upload('cover')) { $newCover = save_image('cover', 'cover-v' . $d['volume'] . 'n' . $d['issue_number']); $delCover = $cover; $cover = $newCover; }
            elseif ($old && !empty($_POST['remove_cover'])) { $delCover = $cover; $cover = null; }
            $v = [$d['volume'], $d['issue_number'], $d['is_special'], $slug, $d['title'], $d['pub_year'], date_or_null($d['publication_date']), $cover, $d['editorial_note'] ?: null, $d['description'] ?: null, $d['summary'] ?: null, $d['status']];
            if ($old) { q('UPDATE issues SET volume=?, issue_number=?, is_special=?, slug=?, title=?, pub_year=?, publication_date=?, cover_image=?, editorial_note=?, description=?, summary=?, status=?, updated_at=NOW() WHERE id=?', array_merge($v, [$old['id']])); $iid = (int)$old['id']; }
            else { q('INSERT INTO issues (volume, issue_number, is_special, slug, title, pub_year, publication_date, cover_image, editorial_note, description, summary, status) VALUES (' . implode(',', array_fill(0, 12, '?')) . ')', $v); $iid = last_id(); }
            if ($d['is_current']) set_current_issue($iid);   // joins this transaction
            elseif ($old && $old['is_current']) q('UPDATE issues SET is_current = NULL WHERE id = ?', [$iid]);
            $pdo->commit();
            if ($delCover) delete_image_file($delCover);
            log_activity($old ? 'issue_update' : 'issue_create', '#' . $iid);
            flash('Issue saved.'); redirect(aurl('issues', ['a' => 'edit', 'id' => $iid]));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newCover) { $p = upload_dir('images') . '/' . $newCover; if (is_file($p)) @unlink($p); }
            error_log('issue save: ' . $ex->getMessage());
            $errors[] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Database error while saving the issue. Nothing was changed.';
        }
    }
    if ($old) { $d['cover_image'] = $old['cover_image']; $d['id'] = $old['id']; }
}

if ($act === 'new' || $act === 'edit') {
    $isEdit = $act === 'edit';
    if ($d === null) {
        if ($isEdit) { $d = row('SELECT * FROM issues WHERE id = ?', [$id]); if (!$d) { flash('Issue not found.', 'danger'); redirect(aurl('issues')); } $d['is_current'] = (bool)$d['is_current']; }
        else { $d = ['volume' => (string)(int)val('SELECT COALESCE(MAX(CAST(volume AS UNSIGNED)),1) FROM issues'), 'issue_number' => '1', 'is_special' => 0, 'title' => '', 'pub_year' => (int)date('Y'), 'publication_date' => '', 'editorial_note' => '', 'description' => '', 'summary' => '', 'status' => 'draft', 'is_current' => false, 'cover_image' => null];
            $last = row('SELECT volume, issue_number FROM issues ORDER BY CAST(volume AS UNSIGNED) DESC, volume DESC, CAST(issue_number AS UNSIGNED) DESC, issue_number DESC LIMIT 1'); if ($last && ctype_digit((string)$last['volume']) && ctype_digit((string)$last['issue_number'])) { $d['volume'] = (string)(int)$last['volume']; $d['issue_number'] = (string)((int)$last['issue_number'] + 1); } }
    }
    admin_header($isEdit ? 'Edit issue' : 'Add issue', 'issues');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e(aurl('issues', $isEdit ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<fieldset><legend>Issue details</legend>
<?= fld('Special issue (then Volume and Issue may contain letters, e.g. S1, SI-A)', 'is_special', !empty($d['is_special']) ? 1 : 0, ['type' => 'checkbox']) ?>
<div class="grid3"><?= fld('Volume (number, or text for a special issue)', 'volume', $d['volume'], ['required' => 1]) ?><?= fld('Issue (number, or text for a special issue)', 'issue_number', $d['issue_number'], ['required' => 1]) ?><?= fld('Publication year', 'pub_year', $d['pub_year'], ['type' => 'number', 'required' => 1]) ?></div>
<?= fld('Issue title', 'title', $d['title']) ?>
<div class="grid2"><?= fld('Status', 'status', $d['status'], ['type' => 'select', 'options' => ['draft' => 'Draft (hidden)', 'published' => 'Published']]) ?>
<div class="fg"><label>Current issue</label><?= fld('Set as Current Issue', 'set_current', !empty($d['is_current']) ? 1 : 0, ['type' => 'checkbox', 'help' => 'Only one issue can be current. Ticking this makes this issue the homepage issue and moves the previous current issue to the archive. Publishes the issue automatically.']) ?></div></div>
<?php if (!empty($d['cover_image'])): ?><p><img src="<?= e(upload_url($d['cover_image'])) ?>" alt="" style="max-height:120px"></p><?= fld('Remove cover image', 'remove_cover', 0, ['type' => 'checkbox']) ?><?php endif; ?>
<?= fld('Cover image (optional)', 'cover', '', ['type' => 'file', 'accept' => 'accept="image/*"']) ?>
<?= fld('Issue description', 'description', $d['description'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?>
<?= fld('Issue summary', 'summary', $d['summary'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?>
<?= fld('Editorial note', 'editorial_note', $d['editorial_note'] ?? '', ['type' => 'html', 'rows' => 8]) ?>
</fieldset>
<p class="sticky-actions"><button class="btn" type="submit">Save issue</button> <a class="btn btn-light" href="<?= e(aurl('issues')) ?>">Cancel</a>
<?php if ($isEdit): ?><a class="btn btn-light" target="_blank" rel="noopener" href="<?= e(url(issue_prefix() . '/view/' . (int)$id)) ?>">View public page ↗</a><?php endif; ?></p></form>
<?php if ($isEdit):
    $arts = rows("SELECT id, title, page_start, status, sort_order FROM articles WHERE issue_id = ? ORDER BY sort_order, CAST(page_start AS UNSIGNED), id", [$id]); ?>
<h2>Articles in this issue (<?= count($arts) ?>)</h2>
<form method="post" action="<?= e(aurl('issues', ['a' => 'reorder', 'id' => $id])) ?>"><?= csrf_field() ?>
<table class="tbl"><tr><th>Order</th><th>Title</th><th>Pages</th><th>Status</th></tr>
<?php foreach ($arts as $a): ?><tr><td><input type="number" class="num" name="order[<?= (int)$a['id'] ?>]" value="<?= (int)$a['sort_order'] ?>"></td>
<td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= e($a['title']) ?></a></td><td><?= e($a['page_start']) ?></td><td><span class="st st-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td></tr>
<?php endforeach; if (!$arts) echo '<tr><td colspan="4" class="muted">No articles assigned yet.</td></tr>'; ?></table>
<p><?php if ($arts): ?><button class="btn btn-light" type="submit">Save order</button> <?php endif; ?><a class="btn" href="<?= e(aurl('articles', ['a' => 'new', 'issue_id' => $id])) ?>">+ Add article to this issue</a></p></form>
<?php endif; admin_footer(); exit; }

admin_header('Issues', 'issues');
$list = rows("SELECT i.*, (SELECT COUNT(*) FROM articles a WHERE a.issue_id = i.id) AS n FROM issues i ORDER BY i.pub_year DESC, CAST(i.volume AS UNSIGNED) DESC, i.volume DESC, CAST(i.issue_number AS UNSIGNED) DESC, i.issue_number DESC");
?>
<p><a class="btn" href="<?= e(aurl('issues', ['a' => 'new'])) ?>">+ Add issue</a></p>
<table class="tbl"><tr><th>Issue</th><th>Title</th><th>Year</th><th>Articles</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($list as $i): ?><tr><td><a href="<?= e(aurl('issues', ['a' => 'edit', 'id' => $i['id']])) ?>"><strong>Vol. <?= e($i['volume']) ?>, No. <?= e($i['issue_number']) ?></strong></a><?= !empty($i['is_special']) ? ' <span class="st st-draft">SPECIAL</span>' : '' ?> <?= $i['is_current'] ? '<span class="st st-published">CURRENT</span>' : '' ?></td>
<td><?= e($i['title']) ?></td><td><?= e($i['pub_year']) ?></td><td><?= (int)$i['n'] ?></td><td><span class="st st-<?= e($i['status']) ?>"><?= e($i['status']) ?></span></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('issues', ['a' => 'edit', 'id' => $i['id']])) ?>">Edit</a>
<?php if (!$i['is_current']): ?><?= confirm_form(aurl('issues', ['a' => 'set_current', 'id' => $i['id']]), ['back' => aurl('issues')], 'Set as current', 'Make this the current issue? The homepage will switch to it.', 'btn-sm') ?>
<?= confirm_form(aurl('issues', ['a' => 'toggle', 'id' => $i['id']]), ['back' => aurl('issues')], $i['status'] === 'published' ? 'Unpublish' : 'Publish', 'Change publication status of this issue?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('issues', ['a' => 'delete', 'id' => $i['id']]), [], 'Delete', 'Delete this issue? Its articles will stay but become unassigned.') ?><?php endif; ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="6" class="muted">No issues yet.</td></tr>'; ?></table>
<?php admin_footer();
