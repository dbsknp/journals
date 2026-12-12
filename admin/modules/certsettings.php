<?php
// Certificate settings: the 3 ShiMej generators, and for every journal: which generator it uses + its own numbering rules.
require_role('admin');
cert_ready();
$errors = [];

if (is_post()) {
    csrf_verify();
    $act = post('act');
    if ($act === 'gens') {
        $new = [];
        foreach (cert_generators() as $k => $g) {
            $u = trim((string)($_POST['gen_url'][$k] ?? ''));
            if ($u !== '' && !preg_match('#^https?://[^\s]+$#i', $u)) $errors[] = $g['label'] . ': the URL must start with http:// or https://';
            $new[$k] = ['on' => isset($_POST['gen_on'][$k]) ? '1' : '0', 'label' => mb_substr(trim((string)($_POST['gen_label'][$k] ?? '')), 0, 120), 'url' => $u];
        }
        if (!$errors) {
            foreach ($new as $k => $v) { save_setting('cert_gen_' . $k . '_on', $v['on']); save_setting('cert_gen_' . $k . '_label', $v['label']); save_setting('cert_gen_url_' . $k, $v['url']); }
            log_activity('settings_save', 'certificate generators'); flash('Generator settings saved.'); redirect(aurl('certsettings'));
        }
    }
    if ($act === 'profiles') {
        $in = $_POST['p'] ?? []; $gens = []; $upd = [];
        foreach (journal_profiles() as $p) {
            $d = $in[$p['id']] ?? null; if (!is_array($d)) continue;
            $name = mb_substr(trim((string)($d['name'] ?? '')), 0, 190); $short = mb_substr(trim((string)($d['short_name'] ?? '')), 0, 40);
            $gen = (string)($d['generator'] ?? ''); $nre = ''; $pre = '';
            if ($name === '') $errors[] = 'Journal name is required (' . $p['short_name'] . ').';
            if ($gen !== '' && !isset(cert_generators()[$gen])) { $errors[] = 'Unknown generator for ' . $p['short_name'] . '.'; $gen = ''; }
            if ($gen !== '') { if (isset($gens[$gen])) $errors[] = cert_gen_label($gen) . ' can be used for one journal only (selected for ' . $gens[$gen] . ' and ' . ($short ?: $name) . ').'; else $gens[$gen] = $short ?: $name; }
            if (!cert_regex_valid($nre) || strlen($nre) > 190) $errors[] = ($short ?: $name) . ': the Certificate No. pattern is not a valid regular expression.';
            if (!cert_regex_valid($pre) || strlen($pre) > 190) $errors[] = ($short ?: $name) . ': the Unique Article ID pattern is not a valid regular expression.';
            $upd[$p['id']] = [$name, $short, $gen !== '' ? $gen : null, mb_substr(trim((string)($d['id_prefix'] ?? '')), 0, 40), $nre, $pre,
                '', '', isset($d['is_active']) ? 1 : 0];
        }
        $siteId = (int)($_POST['site'] ?? 0);
        if (!$errors && $upd) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                q('UPDATE journal_profiles SET generator = NULL');   // lets two journals swap generators without a clash
                foreach ($upd as $id => $v) {
                    q('UPDATE journal_profiles SET name = ?, short_name = ?, generator = ?, id_prefix = ?, cert_no_regex = ?, paper_id_regex = ?, cert_no_example = ?, paper_id_example = ?, is_active = ? WHERE id = ?', array_merge($v, [$id]));
                }
                if ($siteId && isset($upd[$siteId])) { q('UPDATE journal_profiles SET is_site = 0'); q('UPDATE journal_profiles SET is_site = 1 WHERE id = ?', [$siteId]); }
                $pdo->commit();
                log_activity('settings_save', 'journal certificate settings'); flash('Journal certificate settings saved.'); redirect(aurl('certsettings'));
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $errors[] = 'Could not save: ' . $e->getMessage(); }
        }
    }
    if ($act === 'newj') {
        $name = mb_substr(post('name'), 0, 190); $short = mb_substr(post('short_name'), 0, 40);
        if ($name === '') $errors[] = 'Enter the journal name.';
        else {
            $key = slugify($short !== '' ? $short : $name, 40); $base = $key; $i = 2;
            while (journal_profile_by_key($key)) { $key = substr($base, 0, 36) . '-' . $i++; }
            q('INSERT INTO journal_profiles (jkey, name, short_name, id_prefix, sort_order) VALUES (?,?,?,?,?)', [$key, $name, $short, strtoupper($short), (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM journal_profiles')]);
            log_activity('settings_save', 'journal added ' . $name); flash('Journal added. Select its generator and numbering rules below.'); redirect(aurl('certsettings'));
        }
    }
}

$profiles = journal_profiles();
$genOpts = ['' => '— No generator —'];
foreach (cert_generators() as $k => $g) { $genOpts[$k] = cert_gen_label($k) . '  —  ' . cert_gen_url($k); }
admin_header('Certificate Settings', 'certsettings');
foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>';
?>
<p class="muted">The three certificate generators come from the ShiMej portal and run unchanged inside this system. Select one generator for each journal: it is then used <strong>only for that journal</strong> (its certificate data, its numbering and its “Generate Certificate” button in the publication e-mail). A generator can be assigned to one journal only.</p>

<form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="act" value="gens">
<fieldset><legend>Certificate generator pages and URLs</legend>
<table class="tbl"><tr><th>Generator</th><th>Active</th><th>Page title</th><th>URL used in emails &amp; buttons</th><th>Used by</th></tr>
<?php foreach (cert_generators() as $k => $g): $use = profile_by_generator($k); ?>
<tr><td><strong><?= e($g['label']) ?></strong><div class="small"><a href="<?= e(cert_gen_local_url($k)) ?>" target="_blank" rel="noopener">Open built-in page ↗</a></div></td>
<td><input type="checkbox" name="gen_on[<?= e($k) ?>]" value="1"<?= cert_gen_on($k) ? ' checked' : '' ?>></td>
<td><input type="text" name="gen_label[<?= e($k) ?>]" value="<?= e(setting('cert_gen_' . $k . '_label')) ?>" placeholder="<?= e($g['label']) ?>" maxlength="120"></td>
<td><input type="url" name="gen_url[<?= e($k) ?>]" value="<?= e(setting('cert_gen_url_' . $k)) ?>" placeholder="<?= e(cert_gen_local_url($k)) ?>"><div class="small muted">Leave empty to use the built-in page. You may paste the ShiMej portal link instead.</div></td>
<td class="small"><?= $use ? e($use['short_name'] ?: $use['name']) : '<span class="muted">not assigned</span>' ?></td></tr>
<?php endforeach; ?></table>
<p class="small muted">When a generator is switched off, its page and data address stop working (as in the ShiMej portal). The pages are marked noindex and never appear in any menu.</p>
<button class="btn" type="submit">Save generator settings</button></fieldset></form>

<form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="act" value="profiles">
<?php foreach ($profiles as $p): ?>
<fieldset><legend><?= e($p['short_name'] ?: $p['name']) ?></legend>
<div class="grid2"><?= fld('Journal name', "p[{$p['id']}][name]", $p['name'], ['required' => 1]) ?><?= fld('Short name', "p[{$p['id']}][short_name]", $p['short_name']) ?></div>
<div class="grid2"><?= fld('Certificate generator for this journal', "p[{$p['id']}][generator]", (string)$p['generator'], ['type' => 'select', 'options' => $genOpts, 'help' => 'Used only for this journal.']) ?>
<?= fld('Unique Article ID prefix', "p[{$p['id']}][id_prefix]", $p['id_prefix'], ['help' => 'For example IJSSSR in IJSSSR-0818.']) ?></div>
<p class="small muted">There are no format rules: any Certificate No. and Unique Article ID you enter is saved exactly as typed and is the value the generator uses.</p>
<div class="grid2"><?= fld('Journal is active', "p[{$p['id']}][is_active]", $p['is_active'], ['type' => 'checkbox']) ?>
<div class="fg"><label class="chk"><input type="radio" name="site" value="<?= (int)$p['id'] ?>"<?= $p['is_site'] ? ' checked' : '' ?>> This website belongs to this journal</label><small class="help">Its hero image and banner are shown on the public pages, and articles without their own choice use its numbering.</small></div></div>
<p class="small muted">Records saved: <strong><?= (int)val('SELECT COUNT(*) FROM article_certificates WHERE journal_id = ?', [$p['id']]) ?></strong> · <a href="<?= e(aurl('certificates', ['j' => $p['id']])) ?>">open certificate records</a></p>
</fieldset>
<?php endforeach; ?>
<button class="btn" type="submit">Save journal settings</button></form>

<form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="act" value="newj"><fieldset><legend>Add another journal</legend>
<div class="grid2"><?= fld('Journal name', 'name', '') ?><?= fld('Short name', 'short_name', '') ?></div>
<button class="btn btn-light" type="submit">Add journal</button>
<p class="small muted">Journals cannot be deleted because their certificate history is permanent; switch a journal off with “Journal is active” instead.</p></fieldset></form>
<?php admin_footer();
