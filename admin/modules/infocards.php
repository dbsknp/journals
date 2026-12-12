<?php
// Announcement Cards and Additional Information Cards: cards shown above the Announcements section of the home page
// (Additional Information Cards can also appear on article landing pages). Every card has a layout (two-column / single-column)
// and several items (title, description, link, optional image) that can be added, edited, deleted and reordered.
ensure_infocards_table();
$k = (($_GET['k'] ?? 'info') === 'announcement') ? 'announcement' : 'info';
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
$isAdmin = admin_role() === 'admin';
$kinds = ['announcement' => 'Announcement Cards', 'info' => 'Additional Information Cards'];
$layouts = ['single' => 'Single-column – one item per row', 'two' => 'Two-column – two items side by side'];
$visOpts = $k === 'info' ? ['home' => 'Show on Homepage (above Announcements)', 'article' => 'Show on Article Landing Pages', 'both' => 'Show on Both', 'hide' => 'Hide']
                         : ['home' => 'Show on Homepage (above Announcements)', 'hide' => 'Hide'];
$self = function (array $x = []) use ($k) { return aurl('infocards', ['k' => $k] + $x); };
$editUrl = function (int $cid) use ($self) { return $self(['a' => 'edit', 'id' => $cid]); };
$cardOf = function (int $cid) use ($k) { return row('SELECT * FROM home_info_cards WHERE id = ? AND kind = ?', [$cid, $k]); };
$itemOf = function (int $iid) use ($k) { return row('SELECT i.* FROM home_info_card_items i JOIN home_info_cards c ON c.id = i.card_id WHERE i.id = ? AND c.kind = ?', [$iid, $k]); };
$renumber = function (string $sql, array $p, string $table, int $moveId, string $dir) {
    $ids = array_map('intval', array_column(rows($sql, $p), 'id'));
    $pos = array_search($moveId, $ids, true); $to = $dir === 'up' ? $pos - 1 : $pos + 1;
    if ($pos !== false && isset($ids[$to])) { $t = $ids[$pos]; $ids[$pos] = $ids[$to]; $ids[$to] = $t; }
    foreach ($ids as $i => $cid) q("UPDATE $table SET sort_order = ? WHERE id = ?", [$i + 1, $cid]);
};

// ---------- actions (POST) ----------
if (is_post()) {
    csrf_verify();
    if ($act === 'settings') {
        if (!$isAdmin) { http_response_code(403); exit('You do not have permission to change settings.'); }
        if (!isset($_POST['keep'])) save_setting('home_cards_enabled', !empty($_POST['home_cards_enabled']) ? '1' : '0');
        save_setting('home_cards_title', mb_substr(post('home_cards_title'), 0, 80));   // legacy heading, no longer shown above multi-item cards
        flash('Saved.'); redirect($self());
    }
    if (in_array($act, ['toggle', 'up', 'down', 'delete'], true)) {
        $c = $cardOf($id); if (!$c) { flash('Card not found.', 'danger'); redirect($self()); }
        if ($act === 'toggle') { q('UPDATE home_info_cards SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Card visibility changed.'); }
        elseif ($act === 'delete') {
            foreach (rows('SELECT image FROM home_info_card_items WHERE card_id = ?', [$id]) as $im) if ($im['image']) delete_image_file($im['image']);
            q('DELETE FROM home_info_card_items WHERE card_id = ?', [$id]); q('DELETE FROM home_info_cards WHERE id = ?', [$id]);
            log_activity('card_delete', '#' . $id . ' ' . $c['label']); flash('Card and its items deleted.');
        } else $renumber('SELECT id FROM home_info_cards WHERE kind = ? ORDER BY sort_order, id', [$k], 'home_info_cards', $id, $act);
        redirect($self());
    }
    if ($act === 'new' || $act === 'edit') {
        $c = $act === 'edit' ? $cardOf($id) : null;
        if ($act === 'edit' && !$c) { flash('Card not found.', 'danger'); redirect($self()); }
        $vis = (string)($_POST['visibility'] ?? 'home'); $lay = (string)($_POST['layout'] ?? 'single'); $acc = strtolower(post('accent')); $label = mb_substr(post('label'), 0, 120);
        $err = [];
        if ($label === '') $err[] = 'Enter the card title (for example Impact Factor).';
        if (!isset($layouts[$lay])) $err[] = 'Choose a layout.';
        if (!isset($visOpts[$vis])) $err[] = 'Choose where the card is shown.';
        if ($acc !== '' && !preg_match('/^#[0-9a-f]{6}$/', $acc)) $err[] = 'The colour must look like #14365d.';
        if (!$err) {
            $active = $vis === 'hide' ? 0 : 1; $visStore = $vis === 'hide' ? ($c['visibility'] ?? 'home') : $vis;
            if ($c) { q('UPDATE home_info_cards SET label = ?, layout = ?, visibility = ?, accent = ?, is_active = ? WHERE id = ?', [$label, $lay, $visStore, $acc ?: null, $active, $id]); flash('Card saved.'); redirect($editUrl($id)); }
            q('INSERT INTO home_info_cards (label, kind, layout, visibility, accent, is_active, sort_order) VALUES (?,?,?,?,?,?,?)', [$label, $k, $lay, $visStore, $acc ?: null, $active, (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM home_info_cards WHERE kind = ?', [$k])]);
            $nid = last_id(); log_activity('card_add', $label); flash('Card created. Now add its items below.'); redirect($editUrl($nid));
        }
        foreach ($err as $er) flash($er, 'danger');
        redirect($c ? $editUrl($id) : $self(['a' => 'new']));
    }
    if (in_array($act, ['item_add', 'item_save', 'item_up', 'item_down', 'item_delete'], true)) {
        $it = $act === 'item_add' ? null : $itemOf($id);
        $cid = $act === 'item_add' ? $id : (int)($it['card_id'] ?? 0);
        if (!$cardOf($cid) || ($act !== 'item_add' && !$it)) { flash('Item not found.', 'danger'); redirect($self()); }
        try {
            if ($act === 'item_delete') { if ($it['image']) delete_image_file($it['image']); q('DELETE FROM home_info_card_items WHERE id = ?', [$id]); flash('Item deleted.'); }
            elseif ($act === 'item_up' || $act === 'item_down') $renumber('SELECT id FROM home_info_card_items WHERE card_id = ? ORDER BY sort_order, id', [$cid], 'home_info_card_items', $id, $act === 'item_up' ? 'up' : 'down');
            else {
                $title = mb_substr(post('title'), 0, 160); $desc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 1000); $link = post('link_url');
                if ($title === '' && $desc === '') throw new RuntimeException('Enter a title or a description for the item.');
                if ($link !== '' && (!preg_match('#^https?://[^\s]+$#i', $link) || strlen($link) > 255)) throw new RuntimeException('The link must start with http:// or https://.');
                $img = $it['image'] ?? null; $delImg = null;
                if (has_upload('image')) { $new = save_image('image', 'card-item'); $delImg = $img; $img = $new; }
                elseif ($it && !empty($_POST['remove_image'])) { $delImg = $img; $img = null; }
                if ($act === 'item_add') { q('INSERT INTO home_info_card_items (card_id, title, description, link_url, image, sort_order) VALUES (?,?,?,?,?,?)', [$cid, $title, $desc ?: null, $link ?: null, $img, (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM home_info_card_items WHERE card_id = ?', [$cid])]); flash('Item added.'); }
                else { q('UPDATE home_info_card_items SET title = ?, description = ?, link_url = ?, image = ? WHERE id = ?', [$title, $desc ?: null, $link ?: null, $img, $id]); flash('Item saved.'); }
                if ($delImg) delete_image_file($delImg);
            }
        } catch (Throwable $e) { flash($e->getMessage(), 'danger'); if ($act === 'item_save') redirect($self(['a' => 'item_edit', 'id' => $id])); }
        redirect($editUrl($cid));
    }
}

// ---------- pages ----------
$heading = $kinds[$k];
if ($act === 'new' || $act === 'edit') {
    $c = $act === 'edit' ? $cardOf($id) : ['label' => '', 'layout' => 'single', 'visibility' => 'home', 'accent' => '', 'is_active' => 1];
    if (!$c) { flash('Card not found.', 'danger'); redirect($self()); }
    $items = $act === 'edit' ? rows('SELECT * FROM home_info_card_items WHERE card_id = ? ORDER BY sort_order, id', [$id]) : [];
    admin_header($act === 'edit' ? 'Edit card' : 'New card', 'infocards'); ?>
<p><a href="<?= e($self()) ?>">← <?= e($heading) ?></a></p>
<form method="post" class="form" action="<?= e($act === 'edit' ? $self(['a' => 'edit', 'id' => $id]) : $self(['a' => 'new'])) ?>"><?= csrf_field() ?>
<fieldset><legend><?= $act === 'edit' ? 'Card settings' : 'Create a card' ?></legend>
<div class="grid2"><?= fld('Card title', 'label', $c['label'], ['required' => 1, 'attrs' => 'maxlength="120" placeholder="Impact Factor"']) ?>
<?= fld('Layout', 'layout', $c['layout'], ['type' => 'select', 'options' => $layouts, 'help' => 'Two-column shows two items side by side inside the card (one per row on small phones). Single-column shows one item per row.']) ?></div>
<div class="grid2"><?= fld('Visibility', 'visibility', ($c['is_active'] ?? 1) ? $c['visibility'] : 'hide', ['type' => 'select', 'options' => $visOpts, 'help' => $k === 'info' ? 'Both = the same card appears on the homepage and on every article landing page. Changes apply everywhere immediately.' : 'Announcement cards appear above the Announcements section of the homepage.']) ?>
<?= fld('Accent colour (optional)', 'accent', $c['accent'] ?? '', ['attrs' => 'maxlength="7" placeholder="#14365d"', 'help' => 'Colour of the card’s top line. Empty = theme colour.']) ?></div>
<button class="btn" type="submit"><?= $act === 'edit' ? 'Save card' : 'Create card and add items' ?></button></fieldset></form>
<?php if ($act === 'edit'): ?>
<h2>Items in this card (<?= count($items) ?>)</h2>
<table class="tbl"><tr><th>Order</th><th>Item</th><th>Link</th><th></th></tr>
<?php foreach ($items as $n => $it): ?><tr><td class="nowrap"><?= $n > 0 ? action_button($self(['a' => 'item_up', 'id' => $it['id']]), '↑') : '' ?> <?= $n < count($items) - 1 ? action_button($self(['a' => 'item_down', 'id' => $it['id']]), '↓') : '' ?></td>
<td><?php if ($it['image']): ?><img src="<?= e(upload_url($it['image'])) ?>" alt="" style="height:36px;width:36px;object-fit:cover;border-radius:4px;vertical-align:middle;margin-right:6px"><?php endif; ?><strong><?= e($it['title']) ?></strong><div class="small muted"><?= e(mb_strimwidth((string)$it['description'], 0, 110, '…')) ?></div></td>
<td class="small"><?= $it['link_url'] ? '<a href="' . e($it['link_url']) . '" target="_blank" rel="noopener">link ↗</a>' : '—' ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e($self(['a' => 'item_edit', 'id' => $it['id']])) ?>">Edit</a> <?= confirm_form($self(['a' => 'item_delete', 'id' => $it['id']]), [], 'Delete', 'Delete this item?') ?></td></tr>
<?php endforeach; if (!$items) echo '<tr><td colspan="4" class="muted">No items yet. Add the first item below; a card without items is not shown on the website.</td></tr>'; ?></table>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e($self(['a' => 'item_add', 'id' => $id])) ?>"><?= csrf_field() ?>
<fieldset><legend>Add an item</legend>
<div class="grid2"><?= fld('Item title', 'title', '', ['attrs' => 'maxlength="160" placeholder="Journal Impact Factor: 3.46"']) ?><?= fld('Link (optional)', 'link_url', '', ['type' => 'url', 'attrs' => 'maxlength="255" placeholder="https://"']) ?></div>
<?= fld('Description (optional)', 'description', '', ['type' => 'textarea', 'rows' => 2, 'attrs' => 'maxlength="1000"']) ?>
<?= fld('Image (optional)', 'image', '', ['type' => 'file', 'accept' => 'accept="image/*"']) ?>
<button class="btn btn-light" type="submit">+ Add item</button></fieldset></form>
<?php endif; admin_footer(); exit; }

if ($act === 'item_edit') {
    $it = $itemOf($id); if (!$it) { flash('Item not found.', 'danger'); redirect($self()); }
    admin_header('Edit item', 'infocards'); ?>
<p><a href="<?= e($editUrl((int)$it['card_id'])) ?>">← Back to the card</a></p>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e($self(['a' => 'item_save', 'id' => $id])) ?>"><?= csrf_field() ?>
<div class="grid2"><?= fld('Item title', 'title', $it['title'], ['attrs' => 'maxlength="160"']) ?><?= fld('Link (optional)', 'link_url', $it['link_url'] ?? '', ['type' => 'url', 'attrs' => 'maxlength="255"']) ?></div>
<?= fld('Description (optional)', 'description', $it['description'] ?? '', ['type' => 'textarea', 'rows' => 3, 'attrs' => 'maxlength="1000"']) ?>
<?php if ($it['image']): ?><p><img src="<?= e(upload_url($it['image'])) ?>" alt="" style="max-height:80px"></p><?= fld('Remove the image', 'remove_image', 0, ['type' => 'checkbox']) ?><?php endif; ?>
<?= fld($it['image'] ? 'Replace image' : 'Image (optional)', 'image', '', ['type' => 'file', 'accept' => 'accept="image/*"']) ?>
<button class="btn" type="submit">Save item</button> <a class="btn btn-light" href="<?= e($editUrl((int)$it['card_id'])) ?>">Cancel</a></form>
<?php admin_footer(); exit; }

// ----- list -----
$cards = rows('SELECT c.*, (SELECT COUNT(*) FROM home_info_card_items i WHERE i.card_id = c.id) AS n_items FROM home_info_cards c WHERE c.kind = ? ORDER BY c.sort_order, c.id', [$k]);
$on = setting('home_cards_enabled', '1') !== '0';
admin_header($heading, 'infocards'); ?>
<p class="muted"><?= $k === 'info' ? 'Information cards (for example <strong>Impact Factor</strong>) with several items each. Choose where each card appears: homepage (above Announcements), article landing pages, or both. A card is created once and shown everywhere you choose; edits apply everywhere immediately.' : 'Cards shown above the <strong>Announcements</strong> section of the homepage. Each card holds one or more items in a single-column or two-column layout.' ?></p>
<?php if ($isAdmin): ?><div class="onoff <?= $on ? 'is-on' : 'is-off' ?>"><div><strong>All cards above Announcements on the home page: <span class="onoff-state"><?= $on ? 'ON (visible)' : 'OFF (hidden)' ?></span></strong><small>Master switch for the home page only; article-page cards are controlled per card.</small></div>
<form method="post" class="tsw-form tsw-wide" action="<?= e($self(['a' => 'settings'])) ?>"><?= csrf_field() ?><input type="hidden" name="home_cards_enabled" value="<?= $on ? '0' : '1' ?>"><?= switch_button($on, 'Cards on the home page', 'ON', 'OFF') ?></form></div><?php endif; ?>
<p><a class="btn" href="<?= e($self(['a' => 'new'])) ?>">+ New card</a></p>
<table class="tbl"><tr><th>Order</th><th>Card</th><th>Layout</th><th>Shown on</th><th>Show / hide</th><th></th></tr>
<?php foreach ($cards as $i => $c): ?><tr class="<?= $c['is_active'] ? '' : 'off' ?>">
<td class="nowrap"><?= $i > 0 ? action_button($self(['a' => 'up', 'id' => $c['id']]), '↑') : '' ?> <?= $i < count($cards) - 1 ? action_button($self(['a' => 'down', 'id' => $c['id']]), '↓') : '' ?></td>
<td><a href="<?= e($editUrl((int)$c['id'])) ?>"><strong><?= e($c['label']) ?></strong></a><div class="small muted"><?= (int)$c['n_items'] ?> item(s)<?= (int)$c['n_items'] === 0 ? ' – not shown until an item is added' : '' ?></div></td>
<td class="small"><?= $c['layout'] === 'two' ? 'Two-column' : 'Single-column' ?></td>
<td class="small"><?= e(['home' => 'Homepage', 'article' => 'Article pages', 'both' => 'Homepage + article pages'][$c['visibility']] ?? $c['visibility']) ?></td>
<td><?= toggle_switch($self(['a' => 'toggle', 'id' => $c['id']]), [], (bool)$c['is_active'], $c['label']) ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e($editUrl((int)$c['id'])) ?>">Edit / items</a> <?= confirm_form($self(['a' => 'delete', 'id' => $c['id']]), [], 'Delete', 'Delete this card and all its items?') ?></td></tr>
<?php endforeach; if (!$cards) echo '<tr><td colspan="6" class="muted">No cards yet. Click “+ New card”.</td></tr>'; ?></table>
<?php admin_footer();
