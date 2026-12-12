<?php
// Journal Cover Management: the official cover of every Volume / Issue. The same cover is shown on the Issue page
// and can be attached to the publication email ("Attach Journal Cover: Yes / No").
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if (is_post() && in_array($act, ['upload', 'remove'], true)) {
    csrf_verify();
    $i = row('SELECT * FROM issues WHERE id = ?', [$id]);
    if (!$i) { flash('Issue not found.', 'danger'); redirect(aurl('covers')); }
    try {
        if ($act === 'upload') {
            if (!has_upload('cover_file')) throw new RuntimeException('Choose an image file first.');
            $new = save_image('cover_file', 'cover-v' . $i['volume'] . 'n' . $i['issue_number']);
            $old = $i['cover_image'];
            q('UPDATE issues SET cover_image = ?, updated_at = NOW() WHERE id = ?', [$new, $id]);
            if ($old && $old !== $new) delete_image_file($old);
            log_activity('cover_upload', '#' . $id . ' ' . $new);
            flash('Cover saved for Volume ' . $i['volume'] . ', Issue ' . $i['issue_number'] . '.');
        } else {
            q('UPDATE issues SET cover_image = NULL, updated_at = NOW() WHERE id = ?', [$id]);
            delete_image_file($i['cover_image']);
            log_activity('cover_remove', '#' . $id);
            flash('Cover removed.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'danger'); }
    redirect(aurl('covers'));
}
$issues = rows('SELECT * FROM issues ORDER BY pub_year DESC, CAST(volume AS UNSIGNED) DESC, CAST(issue_number AS UNSIGNED) DESC, id DESC');
admin_header('Journal Cover Management', 'covers');
?>
<p class="muted">Upload the official cover of each Volume and Issue (JPG, PNG, WEBP or GIF, up to <?= (int)setting('max_image_mb', '3') ?> MB). It is shown on the Issue page and can be attached to the <strong>publication email</strong> as a real file (choose <em>Attach Journal Cover: Yes</em> when publishing or re-sending). Uploading a new file replaces the old one.</p>
<table class="tbl"><tr><th>Cover</th><th>Volume / Issue</th><th>Upload or replace</th><th></th></tr>
<?php foreach ($issues as $i): $has = trim((string)$i['cover_image']) !== '' && is_file(APP_ROOT . '/uploads/images/' . basename((string)$i['cover_image'])); ?>
<tr><td style="width:120px"><?php if ($has): ?><img src="<?= e(upload_url($i['cover_image'])) ?>" alt="" style="max-height:110px;max-width:100px;border:1px solid var(--line);border-radius:4px"><?php else: ?><span class="muted small">no cover</span><?php endif; ?></td>
<td><strong>Volume <?= e($i['volume']) ?>, Issue <?= e($i['issue_number']) ?></strong> <span class="muted">(<?= (int)$i['pub_year'] ?>)</span><div class="small muted"><?= e($i['title']) ?> · <?= e($i['status']) ?></div>
<div class="small"><a href="<?= e(aurl('toc', ['a' => 'preview', 'id' => $i['id']])) ?>" target="_blank" rel="noopener">Table of Contents PDF ↗</a></div></td>
<td><form method="post" enctype="multipart/form-data" action="<?= e(aurl('covers', ['a' => 'upload', 'id' => $i['id']])) ?>"><?= csrf_field() ?><input type="file" name="cover_file" accept="image/*" required> <button class="btn btn-sm" type="submit"><?= $has ? 'Replace' : 'Upload' ?></button></form></td>
<td class="nowrap"><?= $has ? confirm_form(aurl('covers', ['a' => 'remove', 'id' => $i['id']]), [], 'Remove', 'Remove this cover?') : '' ?></td></tr>
<?php endforeach; if (!$issues) echo '<tr><td colspan="4" class="muted">No issues yet. Create an issue first (Admin > Issues).</td></tr>'; ?></table>
<?php admin_footer();
