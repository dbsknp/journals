<?php
// Journal branding: a Hero Image and a Banner for every journal, each with its own Show / Hide switch.
require_role('admin');
cert_ready();
$jid = (int)($_GET['id'] ?? 0);

if (is_post()) {
    csrf_verify();
    $p = journal_profile((int)post('id'));
    if (!$p) { flash('Journal not found.', 'danger'); redirect(aurl('branding')); }
    $what = post('what'); $act = post('act');
    if (!in_array($what, ['hero', 'banner'], true)) redirect(aurl('branding'));
    $col = $what . '_image'; $show = $what . '_show';
    try {
        if ($act === 'upload') {
            if (!has_upload($what . '_file')) throw new RuntimeException('Choose an image file first.');
            $name = save_image($what . '_file', $p['jkey'] . '-' . $what);
            $f = $_FILES[$what . '_file']; $info = @getimagesize(upload_dir('images') . '/' . $name);
            if ($info && $what === 'banner' && $info[0] < 600) flash('Note: the banner is only ' . $info[0] . ' px wide; a wide image (1600 × 400 px or more) looks best.', 'warning');
            $old = $p[$col];
            q("UPDATE journal_profiles SET $col = ?, $show = 1 WHERE id = ?", [$name, $p['id']]);
            if ($old && $old !== $name) delete_image_file($old);
            log_activity('branding', $p['short_name'] . ' ' . $what . ' uploaded');
            flash(ucfirst($what) . ' image uploaded and shown.');
        } elseif ($act === 'toggle') {
            if (trim((string)$p[$col]) === '') throw new RuntimeException('Upload a ' . $what . ' image first.');
            q("UPDATE journal_profiles SET $show = 1 - $show WHERE id = ?", [$p['id']]);
            flash(ucfirst($what) . ' is now ' . ($p[$show] ? 'hidden' : 'shown') . '.');
        } elseif ($act === 'remove') {
            q("UPDATE journal_profiles SET $col = NULL, $show = 0 WHERE id = ?", [$p['id']]);
            if ($p[$col]) delete_image_file($p[$col]);
            log_activity('branding', $p['short_name'] . ' ' . $what . ' removed');
            flash(ucfirst($what) . ' image removed.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'danger'); }
    redirect(aurl('branding'));
}

$profiles = journal_profiles();
$sp = site_profile();
admin_header('Journal Branding', 'branding');
?>
<p class="muted">Upload and manage a <strong>Hero Image</strong> (large picture at the top of the home page) and a <strong>Banner</strong> (wide strip under the main menu on every page) for each journal. Each has its own Show / Hide switch, so you can keep an image uploaded while it is hidden. JPG, PNG, WEBP or GIF, up to <?= (int)setting('max_image_mb', '3') ?> MB.</p>
<p class="muted small">The images of the journal marked <strong>“This website belongs to this journal”</strong> (<?= $sp ? e($sp['short_name'] ?: $sp['name']) : '—' ?>) appear on this website. Change that choice in <a href="<?= e(aurl('certsettings')) ?>">Certificate Settings</a>. Images of the other journals stay stored for use on their own websites.</p>
<?php foreach ($profiles as $p): ?>
<div class="card-a"><h2 style="margin-top:0"><?= e($p['short_name'] ?: $p['name']) ?> <small class="muted"><?= e($p['name']) ?></small><?= $p['is_site'] ? ' <span class="st st-published">this website</span>' : '' ?></h2>
<div class="grid2">
<?php foreach (['hero' => ['Hero Image', 'Recommended: 1600 × 600 px or similar wide picture.'], 'banner' => ['Banner', 'Recommended: 1600 × 300 px, a wide and low image.']] as $w => [$lab, $hint]):
    $img = trim((string)$p[$w . '_image']); $on = (int)$p[$w . '_show'] === 1; ?>
<div class="brandbox"><h3><?= e($lab) ?> – <span class="<?= $on && $img !== '' ? 'okc' : 'offc' ?>"><?= $img === '' ? 'no image' : ($on ? 'SHOWN' : 'HIDDEN') ?></span></h3>
<?php if ($img !== ''): ?><img class="brandprev" src="<?= e(upload_url($img)) ?>" alt=""><?php else: ?><div class="brandprev empty">No image uploaded</div><?php endif; ?>
<form method="post" enctype="multipart/form-data" action="<?= e(aurl('branding')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="what" value="<?= e($w) ?>"><input type="hidden" name="act" value="upload">
<input type="file" name="<?= e($w) ?>_file" accept="image/*" required><small class="help"><?= e($hint) ?></small>
<p><button class="btn btn-sm" type="submit"><?= $img !== '' ? 'Replace' : 'Upload' ?></button></p></form>
<?php if ($img !== ''): ?><div class="acts">
<?= confirm_form(aurl('branding'), ['id' => $p['id'], 'what' => $w, 'act' => 'toggle'], $on ? 'Hide' : 'Show', ($on ? 'Hide' : 'Show') . ' this ' . $lab . '?', 'btn-sm btn-light') ?>
<?= confirm_form(aurl('branding'), ['id' => $p['id'], 'what' => $w, 'act' => 'remove'], 'Remove', 'Remove this image permanently?') ?></div><?php endif; ?></div>
<?php endforeach; ?></div></div>
<?php endforeach; ?>
<?php admin_footer();
