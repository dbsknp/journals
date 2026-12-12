<?php
ensure_indexing_table();
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
function idx_next_order(): int { return (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM indexing_partners'); }

if (is_post() && in_array($act, ['delete', 'up', 'down', 'toggle'], true)) {
    csrf_verify();
    $m = row('SELECT * FROM indexing_partners WHERE id = ?', [$id]);
    if ($m) {
        if ($act === 'delete') { delete_image_file($m['logo']); q('DELETE FROM indexing_partners WHERE id = ?', [$id]); flash('Removed.'); }
        elseif ($act === 'toggle') { q('UPDATE indexing_partners SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Visibility changed.'); }
        else {
            $ids = array_map('intval', array_column(rows('SELECT id FROM indexing_partners ORDER BY sort_order, id'), 'id'));
            $pos = array_search($id, $ids, true); $to = $act === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && isset($ids[$to])) { $t = $ids[$pos]; $ids[$pos] = $ids[$to]; $ids[$to] = $t; foreach ($ids as $n => $mid) q('UPDATE indexing_partners SET sort_order = ? WHERE id = ?', [$n + 1, $mid]); }
        }
    }
    redirect(aurl('indexing'));
}
if (is_post() && $act === 'bulk') {
    csrf_verify(); $n = 0; $o = idx_next_order();
    foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['bulk'] ?? '')) as $line) {
        $line = trim($line); if ($line === '') continue;
        $p = array_map('trim', explode('|', $line, 2)); $url = $p[1] ?? '';
        if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = '';
        q('INSERT INTO indexing_partners (name, url, sort_order) VALUES (?,?,?)', [mb_substr($p[0], 0, 190), $url ?: null, $o++]); $n++;
    }
    flash($n . ' entr' . ($n === 1 ? 'y' : 'ies') . ' added. Now open each one with "Edit" to upload its logo.'); redirect(aurl('indexing'));
}
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM indexing_partners WHERE id = ?', [$id]) : null;
    $d = ['name' => post('name'), 'url' => post('url'), 'sort_order' => post('sort_order') === '' ? 0 : (int)post('sort_order'), 'is_active' => !empty($_POST['is_active']) ? 1 : 0];
    if ($d['name'] === '') $errors[] = 'Name is required.';
    if ($d['url'] !== '' && !preg_match('#^https?://#i', $d['url'])) $errors[] = 'Link must start with http:// or https://';
    if (!$errors) {
        $newLogo = null; $delLogo = null;
        try {
            $logo = $old['logo'] ?? null;
            if (has_upload('logo')) { $newLogo = save_image('logo', 'index-' . slugify($d['name'], 20)); $delLogo = $logo; $logo = $newLogo; }
            elseif ($old && !empty($_POST['remove_logo'])) { $delLogo = $logo; $logo = null; }
            if ($old) { q('UPDATE indexing_partners SET name=?, url=?, logo=?, sort_order=?, is_active=? WHERE id=?', [$d['name'], $d['url'] ?: null, $logo, $d['sort_order'] > 0 ? $d['sort_order'] : $old['sort_order'], $d['is_active'], $old['id']]); }
            else { q('INSERT INTO indexing_partners (name, url, logo, sort_order, is_active) VALUES (?,?,?,?,?)', [$d['name'], $d['url'] ?: null, $logo, $d['sort_order'] > 0 ? $d['sort_order'] : idx_next_order(), $d['is_active']]); }
            if ($delLogo) delete_image_file($delLogo);
            flash('Saved.'); redirect(aurl('indexing'));
        } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); if ($newLogo) delete_image_file($newLogo); }
    }
    if ($old) $d['logo'] = $old['logo'];
}
if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') { $d = row('SELECT * FROM indexing_partners WHERE id = ?', [$id]); if (!$d) redirect(aurl('indexing')); }
        else $d = ['name' => '', 'url' => '', 'logo' => null, 'sort_order' => '', 'is_active' => 1];
    }
    admin_header($act === 'edit' ? 'Edit indexing entry' : 'Add indexing entry', 'indexing');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e(aurl('indexing', $act === 'edit' ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<fieldset><legend>Indexing / abstracting service</legend>
<div class="grid2"><?= fld('Name (e.g. DOAJ, Google Scholar)', 'name', $d['name'], ['required' => 1]) ?><?= fld('Link (opens in a new tab)', 'url', $d['url'] ?? '', ['type' => 'url', 'help' => 'Optional: your journal\'s page on that service.']) ?></div>
<?php if (!empty($d['logo'])): ?><p><img src="<?= e(upload_url($d['logo'])) ?>" alt="" style="max-height:60px;background:#fff;border:1px solid #ddd;padding:4px"></p><?= fld('Remove logo', 'remove_logo', 0, ['type' => 'checkbox']) ?><?php endif; ?>
<?= fld('Logo / icon (PNG, JPG, WEBP – transparent or white background works best)', 'logo', '', ['type' => 'file', 'accept' => 'accept="image/*"', 'help' => 'Without a logo the name is shown as a text badge.']) ?>
<div class="grid2"><?= fld('Display order (blank = add at the end)', 'sort_order', $d['sort_order'] ?? '', ['type' => 'number']) ?><?= fld('Visible on website', 'is_active', $d['is_active'] ?? 1, ['type' => 'checkbox']) ?></div>
</fieldset><p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('indexing')) ?>">Cancel</a></p></form>
<?php admin_footer(); exit; }
$list = rows('SELECT * FROM indexing_partners ORDER BY sort_order, id');
admin_header('Indexing List', 'indexing'); ?>
<p class="muted">Shown in the right-hand column of the home page and of every article page, as a two-column grid of logos.</p>
<p><a class="btn" href="<?= e(aurl('indexing', ['a' => 'new'])) ?>">+ Add one</a></p>
<table class="tbl"><tr><th>Logo</th><th>Name</th><th>Link</th><th>Visible</th><th>Actions</th></tr>
<?php foreach ($list as $m): ?><tr class="<?= $m['is_active'] ? '' : 'off' ?>"><td><?= $m['logo'] ? '<img src="' . e(upload_url($m['logo'])) . '" alt="" style="max-height:34px;max-width:90px">' : '<span class="muted small">no logo</span>' ?></td>
<td><a href="<?= e(aurl('indexing', ['a' => 'edit', 'id' => $m['id']])) ?>"><strong><?= e($m['name']) ?></strong></a></td><td class="small"><?= e($m['url']) ?></td><td><?= $m['is_active'] ? 'Yes' : 'No' ?></td>
<td class="nowrap"><?php foreach (['up' => '↑', 'down' => '↓'] as $k => $sym) echo '<form method="post" class="inline" action="' . e(aurl('indexing', ['a' => $k, 'id' => $m['id']])) . '">' . csrf_field() . '<button class="btn btn-sm btn-light" type="submit">' . $sym . '</button></form> '; ?>
<a class="btn btn-sm btn-light" href="<?= e(aurl('indexing', ['a' => 'edit', 'id' => $m['id']])) ?>">Edit</a>
<?= confirm_form(aurl('indexing', ['a' => 'toggle', 'id' => $m['id']]), [], $m['is_active'] ? 'Hide' : 'Show', 'Change visibility?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('indexing', ['a' => 'delete', 'id' => $m['id']]), [], 'Delete', 'Remove this entry?') ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">Nothing added yet.</td></tr>'; ?></table>
<form method="post" class="form" action="<?= e(aurl('indexing', ['a' => 'bulk'])) ?>"><?= csrf_field() ?><fieldset><legend>Add many at once</legend>
<?= fld('One per line:  Name | link (link optional)', 'bulk', '', ['type' => 'textarea', 'rows' => 5, 'attrs' => 'placeholder="DOAJ | https://doaj.org&#10;BASE | https://www.base-search.net&#10;Google Scholar"']) ?>
<button class="btn btn-light" type="submit">Add these</button> <span class="small muted">Then press “Edit” on each to upload its logo.</span></fieldset></form>
<?php admin_footer();
