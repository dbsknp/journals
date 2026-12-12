<?php
ensure_journals_table();
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
function oj_next_order(): int { return (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM our_journals'); }

if (is_post() && in_array($act, ['delete', 'up', 'down', 'toggle'], true)) {
    csrf_verify();
    $m = row('SELECT * FROM our_journals WHERE id = ?', [$id]);
    if ($m) {
        if ($act === 'delete') { q('DELETE FROM our_journals WHERE id = ?', [$id]); flash('Journal removed from the menu.'); }
        elseif ($act === 'toggle') { q('UPDATE our_journals SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Visibility changed.'); }
        else {
            $ids = array_map('intval', array_column(rows('SELECT id FROM our_journals ORDER BY sort_order, id'), 'id'));
            $pos = array_search($id, $ids, true); $to = $act === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && isset($ids[$to])) { $t = $ids[$pos]; $ids[$pos] = $ids[$to]; $ids[$to] = $t; foreach ($ids as $n => $mid) q('UPDATE our_journals SET sort_order = ? WHERE id = ?', [$n + 1, $mid]); }
        }
    }
    redirect(aurl('journals'));
}
if (is_post() && $act === 'tab') {
    csrf_verify();
    $label = mb_substr(post('tab_label'), 0, 40);
    save_setting('our_journals_label', $label !== '' ? $label : 'Our Journals');
    save_setting('our_journals_enabled', !empty($_POST['tab_enabled']) ? '1' : '0');
    flash('Menu tab saved.'); redirect(aurl('journals'));
}
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM our_journals WHERE id = ?', [$id]) : null;
    $d = ['name' => post('name'), 'url' => post('url'), 'open_new' => !empty($_POST['open_new']) ? 1 : 0, 'is_active' => !empty($_POST['is_active']) ? 1 : 0];
    if ($d['name'] === '' || mb_strlen($d['name']) > 190) $errors[] = 'Journal name is required (up to 190 characters).';
    if (!preg_match('#^https?://[^\s]+$#i', $d['url']) || strlen($d['url']) > 500) $errors[] = 'Journal link must start with http:// or https:// (for example https://www.example.com).';
    if (!$errors) {
        if ($old) q('UPDATE our_journals SET name=?, url=?, open_new=?, is_active=? WHERE id=?', [$d['name'], $d['url'], $d['open_new'], $d['is_active'], $old['id']]);
        else q('INSERT INTO our_journals (name, url, sort_order, is_active, open_new) VALUES (?,?,?,?,?)', [$d['name'], $d['url'], oj_next_order(), $d['is_active'], $d['open_new']]);
        flash('Saved.'); redirect(aurl('journals'));
    }
}
if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') { $d = row('SELECT * FROM our_journals WHERE id = ?', [$id]); if (!$d) redirect(aurl('journals')); }
        else $d = ['name' => '', 'url' => '', 'open_new' => 1, 'is_active' => 1];
    }
    admin_header($act === 'edit' ? 'Edit journal' : 'Add journal', 'journals');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" class="form" action="<?= e(aurl('journals', $act === 'edit' ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<fieldset><legend>Journal</legend>
<div class="grid2"><?= fld('Journal name (shown in the menu)', 'name', $d['name'], ['required' => 1]) ?><?= fld('Journal website link', 'url', $d['url'], ['type' => 'url', 'required' => 1, 'help' => 'Full address, e.g. https://www.example.com']) ?></div>
<div class="grid2"><?= fld('Open in a new tab', 'open_new', $d['open_new'], ['type' => 'checkbox']) ?><?= fld('Visible in the menu', 'is_active', $d['is_active'], ['type' => 'checkbox']) ?></div>
</fieldset><p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('journals')) ?>">Cancel</a></p></form>
<?php admin_footer(); exit; }
$list = rows('SELECT * FROM our_journals ORDER BY sort_order, id');
admin_header('Our Journals', 'journals'); ?>
<p class="muted">These journals appear in a drop-down tab at the end of the main menu. Visitors click the tab, see the journal names, and a click on a name opens that journal.</p>
<form method="post" class="form" action="<?= e(aurl('journals', ['a' => 'tab'])) ?>"><?= csrf_field() ?><fieldset><legend>Menu tab</legend>
<div class="grid2"><?= fld('Tab name', 'tab_label', setting('our_journals_label', 'Our Journals'), ['help' => 'Default: Our Journals']) ?><?= fld('Show the tab on the website (it also stays hidden while the list is empty)', 'tab_enabled', setting('our_journals_enabled', '1') === '0' ? 0 : 1, ['type' => 'checkbox']) ?></div>
<button class="btn btn-light" type="submit">Save tab</button></fieldset></form>
<p><a class="btn" href="<?= e(aurl('journals', ['a' => 'new'])) ?>">+ Add journal</a></p>
<table class="tbl"><tr><th>Journal</th><th>Link</th><th>New tab</th><th>Visible</th><th>Actions</th></tr>
<?php foreach ($list as $m): ?><tr class="<?= $m['is_active'] ? '' : 'off' ?>"><td><a href="<?= e(aurl('journals', ['a' => 'edit', 'id' => $m['id']])) ?>"><strong><?= e($m['name']) ?></strong></a></td><td class="small"><a href="<?= e($m['url']) ?>" target="_blank" rel="noopener"><?= e($m['url']) ?></a></td><td><?= $m['open_new'] ? 'Yes' : 'No' ?></td><td><?= $m['is_active'] ? 'Yes' : 'No' ?></td>
<td class="nowrap"><?php foreach (['up' => '↑', 'down' => '↓'] as $k => $sym) echo '<form method="post" class="inline" action="' . e(aurl('journals', ['a' => $k, 'id' => $m['id']])) . '">' . csrf_field() . '<button class="btn btn-sm btn-light" type="submit">' . $sym . '</button></form> '; ?>
<a class="btn btn-sm btn-light" href="<?= e(aurl('journals', ['a' => 'edit', 'id' => $m['id']])) ?>">Edit</a>
<?= confirm_form(aurl('journals', ['a' => 'toggle', 'id' => $m['id']]), [], $m['is_active'] ? 'Hide' : 'Show', 'Change visibility?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('journals', ['a' => 'delete', 'id' => $m['id']]), [], 'Delete', 'Remove this journal from the menu?') ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">No journals added yet.</td></tr>'; ?></table>
<?php admin_footer();
