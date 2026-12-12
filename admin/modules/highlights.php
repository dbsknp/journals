<?php
ensure_highlights_table();
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if (is_post() && in_array($act, ['delete', 'up', 'down', 'toggle'], true)) {
    csrf_verify();
    $m = row('SELECT * FROM highlights WHERE id = ?', [$id]);
    if ($m) {
        if ($act === 'delete') { q('DELETE FROM highlights WHERE id = ?', [$id]); flash('Deleted.'); }
        elseif ($act === 'toggle') { q('UPDATE highlights SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Visibility changed.'); }
        else {
            $ids = array_map('intval', array_column(rows('SELECT id FROM highlights ORDER BY sort_order, id'), 'id'));
            $pos = array_search($id, $ids, true); $to = $act === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && isset($ids[$to])) { $t = $ids[$pos]; $ids[$pos] = $ids[$to]; $ids[$to] = $t; foreach ($ids as $n => $mid) q('UPDATE highlights SET sort_order = ? WHERE id = ?', [$n + 1, $mid]); }
        }
    }
    redirect(aurl('highlights'));
}
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM highlights WHERE id = ?', [$id]) : null;
    $d = ['label' => mb_substr(post('label'), 0, 60) ?: 'Call for Papers', 'title' => post('title'), 'body' => clean_html((string)($_POST['body'] ?? '')), 'deadline' => mb_substr(post('deadline'), 0, 120),
        'link_url' => post('link_url'), 'link_text' => mb_substr(post('link_text'), 0, 80), 'is_active' => !empty($_POST['is_active']) ? 1 : 0];
    if ($d['title'] === '' && trim((string)$d['body']) === '' && !has_upload('image') && !($old && $old['image'])) $errors[] = 'Add at least a heading, some details or an image.';
    if ($d['link_url'] !== '' && !preg_match('~^(https?://|/|mailto:)~i', $d['link_url'])) $errors[] = 'Button link must start with http://, https://, mailto: or /';
    if (!$errors) {
        $newImg = null; $delImg = null;
        try {
            $img = $old['image'] ?? null;
            if (has_upload('image')) { $newImg = save_image('image', 'highlight'); $delImg = $img; $img = $newImg; }
            elseif ($old && !empty($_POST['remove_image'])) { $delImg = $img; $img = null; }
            if ($old) q('UPDATE highlights SET label=?, title=?, body=?, deadline=?, link_url=?, link_text=?, image=?, is_active=? WHERE id=?', [$d['label'], $d['title'], $d['body'] ?: null, $d['deadline'] ?: null, $d['link_url'] ?: null, $d['link_text'] ?: null, $img, $d['is_active'], $old['id']]);
            else q('INSERT INTO highlights (label, title, body, deadline, link_url, link_text, image, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?)', [$d['label'], $d['title'], $d['body'] ?: null, $d['deadline'] ?: null, $d['link_url'] ?: null, $d['link_text'] ?: null, $img, $d['is_active'], (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM highlights')]);
            if ($delImg) delete_image_file($delImg);
            flash('Saved. It now appears on the front page.'); redirect(aurl('highlights'));
        } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); if ($newImg) delete_image_file($newImg); }
    }
}
if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') { $d = row('SELECT * FROM highlights WHERE id = ?', [$id]); if (!$d) redirect(aurl('highlights')); }
        else $d = ['label' => 'Call for Papers', 'title' => '', 'body' => '', 'deadline' => '', 'link_url' => url('submit-your-article'), 'link_text' => 'Submit Your Article', 'is_active' => 1];
    }
    admin_header($act === 'edit' ? 'Edit highlight' : 'Add highlight', 'highlights');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e(aurl('highlights', $act === 'edit' ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<fieldset><legend>Front-page highlight</legend>
<div class="grid2"><?= fld('Small label (badge)', 'label', $d['label'], ['help' => 'e.g. Call for Papers, Special Issue, Notice, Conference']) ?><?= fld('Date / deadline line (optional)', 'deadline', $d['deadline'] ?? '', ['help' => 'e.g. Last date of submission: 30 December 2026']) ?></div>
<?= fld('Heading (optional)', 'title', $d['title']) ?>
<?= fld('Details', 'body', $d['body'] ?? '', ['type' => 'html', 'rows' => 8]) ?>
<div class="grid2"><?= fld('Button text', 'link_text', $d['link_text'] ?? '', ['help' => 'Leave blank for “Read more”. Leave the link empty for no button.']) ?><?= fld('Button link', 'link_url', $d['link_url'] ?? '', ['help' => 'Any page, e.g. ' . url('submit-your-article')]) ?></div>
<?php if (!empty($d['image'])): ?><p><img src="<?= e(upload_url($d['image'])) ?>" alt="" style="max-height:110px;border:1px solid #ddd"></p><?= fld('Remove image', 'remove_image', 0, ['type' => 'checkbox']) ?><?php endif; ?>
<?= fld('Image (optional – poster / banner, JPG, PNG or WEBP)', 'image', '', ['type' => 'file', 'accept' => 'accept="image/*"', 'help' => 'Shown on the left of the box (on top on mobile).']) ?>
<?= fld('Show on front page', 'is_active', $d['is_active'] ?? 1, ['type' => 'checkbox']) ?>
</fieldset><p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('highlights')) ?>">Cancel</a></p></form>
<?php admin_footer(); exit; }
$list = rows('SELECT * FROM highlights ORDER BY sort_order, id');
admin_header('Highlights / Call for Papers', 'highlights'); ?>
<p class="muted">Eye-catching boxes shown on the front page right below the introduction (Call for Papers, special issues, notices…). Turn one off with “Hide” when it expires.</p>
<p><a class="btn" href="<?= e(aurl('highlights', ['a' => 'new'])) ?>">+ Add highlight</a> <a class="btn btn-light" target="_blank" rel="noopener" href="<?= e(url('')) ?>">View front page ↗</a></p>
<table class="tbl"><tr><th>Label</th><th>Heading</th><th>Deadline</th><th>Visible</th><th>Actions</th></tr>
<?php foreach ($list as $m): ?><tr class="<?= $m['is_active'] ? '' : 'off' ?>"><td><span class="st st-draft"><?= e($m['label']) ?></span></td><td><a href="<?= e(aurl('highlights', ['a' => 'edit', 'id' => $m['id']])) ?>"><strong><?= e($m['title'] !== '' ? $m['title'] : '(no heading)') ?></strong></a></td><td class="small"><?= e($m['deadline']) ?></td><td><?= $m['is_active'] ? 'Yes' : 'No' ?></td>
<td class="nowrap"><?php foreach (['up' => '↑', 'down' => '↓'] as $k => $sym) echo '<form method="post" class="inline" action="' . e(aurl('highlights', ['a' => $k, 'id' => $m['id']])) . '">' . csrf_field() . '<button class="btn btn-sm btn-light" type="submit">' . $sym . '</button></form> '; ?>
<a class="btn btn-sm btn-light" href="<?= e(aurl('highlights', ['a' => 'edit', 'id' => $m['id']])) ?>">Edit</a>
<?= confirm_form(aurl('highlights', ['a' => 'toggle', 'id' => $m['id']]), [], $m['is_active'] ? 'Hide' : 'Show', 'Change visibility?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('highlights', ['a' => 'delete', 'id' => $m['id']]), [], 'Delete', 'Delete this highlight?') ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">Nothing yet. Click “Add highlight” to create a Call for Papers box.</td></tr>'; ?></table>
<?php admin_footer();
