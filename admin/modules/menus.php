<?php
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
function menu_next_order($parent): int { return (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM menus WHERE ' . ($parent ? 'parent_id = ' . (int)$parent : 'parent_id IS NULL')); }
if (is_post() && in_array($act, ['delete', 'up', 'down', 'toggle'], true)) {
    csrf_verify();
    $m = row('SELECT * FROM menus WHERE id = ?', [$id]);
    if ($m) {
        if ($act === 'delete') { q('DELETE FROM menus WHERE id = ?', [$id]); flash('Menu item deleted (and its sub-items).'); }
        elseif ($act === 'toggle') { q('UPDATE menus SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Menu item updated.'); }
        else {
            $sib = rows('SELECT id, sort_order FROM menus WHERE ' . ($m['parent_id'] ? 'parent_id = ' . (int)$m['parent_id'] : 'parent_id IS NULL') . ' ORDER BY sort_order, id');
            $pos = array_search($id, array_column($sib, 'id'));
            $to = $act === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && isset($sib[$to])) { $ids = array_column($sib, 'id'); $t = $ids[$pos]; $ids[$pos] = $ids[$to]; $ids[$to] = $t; foreach ($ids as $n => $mid) q('UPDATE menus SET sort_order = ? WHERE id = ?', [$n + 1, $mid]); }
        }
    }
    redirect(aurl('menus'));
}
$pagesList = rows('SELECT slug, title FROM pages ORDER BY title');
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $d = ['label' => post('label'), 'link_type' => post('link_type', 'path'), 'parent_id' => (int)post('parent_id') ?: null, 'is_active' => !empty($_POST['is_active']) ? 1 : 0, 'open_new' => !empty($_POST['open_new']) ? 1 : 0];
    $d['link_value'] = $d['link_type'] === 'page' ? post('page_slug') : ($d['link_type'] === 'url' ? post('link_url') : trim(post('link_path'), '/'));
    if ($d['label'] === '') $errors[] = 'Label is required.';
    if (!in_array($d['link_type'], ['page', 'path', 'url'], true)) $errors[] = 'Invalid link type.';
    if ($d['link_type'] === 'url' && !preg_match('~^(https?://|mailto:|#)~i', $d['link_value'])) $errors[] = 'External URL must start with http://, https://, mailto: or be # (for a dropdown heading).';
    if ($d['link_type'] === 'page' && !row('SELECT id FROM pages WHERE slug = ?', [$d['link_value']])) $errors[] = 'Choose an existing page.';
    if ($d['link_type'] === 'path' && preg_match('#^[a-z]+:#i', $d['link_value'])) $errors[] = 'Internal path must not contain a protocol.';
    if ($d['parent_id']) { $p = row('SELECT id, parent_id FROM menus WHERE id = ?', [$d['parent_id']]); if (!$p || $p['parent_id'] || $d['parent_id'] === $id) $errors[] = 'Parent must be a top-level item (two levels supported).'; }
    if (!$errors) {
        if ($act === 'edit') {
            $old = row('SELECT * FROM menus WHERE id = ?', [$id]);
            $ord = ($old && (int)$old['parent_id'] === (int)$d['parent_id']) ? $old['sort_order'] : menu_next_order($d['parent_id']);
            q('UPDATE menus SET parent_id=?, label=?, link_type=?, link_value=?, sort_order=?, is_active=?, open_new=? WHERE id=?', [$d['parent_id'], $d['label'], $d['link_type'], $d['link_value'], $ord, $d['is_active'], $d['open_new'], $id]);
        } else {
            q('INSERT INTO menus (parent_id, label, link_type, link_value, sort_order, is_active, open_new) VALUES (?,?,?,?,?,?,?)', [$d['parent_id'], $d['label'], $d['link_type'], $d['link_value'], menu_next_order($d['parent_id']), $d['is_active'], $d['open_new']]);
        }
        flash('Menu item saved.'); redirect(aurl('menus'));
    }
}
if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') { $d = row('SELECT * FROM menus WHERE id = ?', [$id]); if (!$d) redirect(aurl('menus')); }
        else $d = ['label' => '', 'link_type' => 'page', 'link_value' => '', 'parent_id' => null, 'is_active' => 1, 'open_new' => 0];
    }
    $tops = ['' => '— Top level —']; foreach (rows('SELECT id, label FROM menus WHERE parent_id IS NULL AND id <> ? ORDER BY sort_order', [$id]) as $t) $tops[$t['id']] = $t['label'];
    $po = []; foreach ($pagesList as $p) $po[$p['slug']] = $p['title'] . ' (/' . $p['slug'] . ')';
    admin_header($act === 'edit' ? 'Edit menu item' : 'Add menu item', 'menus');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" class="form" action="<?= e(aurl('menus', $act === 'edit' ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<?= fld('Label', 'label', $d['label'], ['required' => 1]) ?>
<?= fld('Parent (for dropdown)', 'parent_id', $d['parent_id'] ?? '', ['type' => 'select', 'options' => $tops]) ?>
<?= fld('Link type', 'link_type', $d['link_type'], ['type' => 'select', 'options' => ['page' => 'Static page', 'path' => 'Internal path (e.g. archives)', 'url' => 'External URL'], 'attrs' => 'id="linkType"']) ?>
<div data-lt="page"><?= fld('Static page', 'page_slug', $d['link_type'] === 'page' ? $d['link_value'] : '', ['type' => 'select', 'options' => $po]) ?></div>
<div data-lt="path"><?= fld('Internal path', 'link_path', $d['link_type'] === 'path' ? $d['link_value'] : '', ['help' => 'Examples: current-issue, archives, contact, submit-your-article (blank = home)']) ?></div>
<div data-lt="url"><?= fld('External URL', 'link_url', $d['link_type'] === 'url' ? $d['link_value'] : '', ['type' => 'url']) ?></div>
<?= fld('Enabled', 'is_active', $d['is_active'], ['type' => 'checkbox']) ?><?= fld('Open in new tab', 'open_new', $d['open_new'], ['type' => 'checkbox']) ?>
<p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('menus')) ?>">Cancel</a></p></form>
<?php admin_footer(); exit; }
$all = rows('SELECT * FROM menus ORDER BY sort_order, id'); $top = []; $kids = [];
foreach ($all as $m) { if ($m['parent_id']) $kids[$m['parent_id']][] = $m; else $top[] = $m; }
function menu_row(array $m, bool $sub): string {
    $o = '<tr class="' . ($m['is_active'] ? '' : 'off') . '"><td>' . ($sub ? '&nbsp;&nbsp;&nbsp;↳ ' : '<strong>') . e($m['label']) . ($sub ? '' : '</strong>') . '</td><td class="small">' . e($m['link_type']) . ': ' . e($m['link_value'] === '' ? '(home)' : $m['link_value']) . '</td><td class="nowrap">';
    foreach (['up' => '↑', 'down' => '↓'] as $k => $sym) $o .= '<form method="post" class="inline" action="' . e(aurl('menus', ['a' => $k, 'id' => $m['id']])) . '">' . csrf_field() . '<button class="btn btn-sm btn-light" type="submit">' . $sym . '</button></form> ';
    $o .= '<a class="btn btn-sm btn-light" href="' . e(aurl('menus', ['a' => 'edit', 'id' => $m['id']])) . '">Edit</a> ';
    $o .= '<form method="post" class="inline" action="' . e(aurl('menus', ['a' => 'toggle', 'id' => $m['id']])) . '">' . csrf_field() . '<button class="btn btn-sm btn-light" type="submit">' . ($m['is_active'] ? 'Disable' : 'Enable') . '</button></form> ';
    return $o . confirm_form(aurl('menus', ['a' => 'delete', 'id' => $m['id']]), [], 'Delete', 'Delete this menu item?') . '</td></tr>';
}
admin_header('Navigation Menu', 'menus'); ?>
<p><a class="btn" href="<?= e(aurl('menus', ['a' => 'new'])) ?>">+ Add menu item</a></p>
<table class="tbl"><tr><th>Label</th><th>Link</th><th>Actions</th></tr>
<?php foreach ($top as $m) { echo menu_row($m, false); foreach ($kids[$m['id']] ?? [] as $c) echo menu_row($c, true); } ?></table>
<?php admin_footer();
