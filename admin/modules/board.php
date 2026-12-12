<?php
ensure_board_table();
$type = (($_GET['t'] ?? 'editorial') === 'reviewer') ? 'reviewer' : 'editorial';
$label = $type === 'editorial' ? 'Editorial Board' : 'Reviewer Panel';
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);

/** Text lines of a DOM node, split at <br> and block ends. */
function board_lines(DOMNode $n): array {
    $c = $n->cloneNode(true); $doc = $n->ownerDocument;
    if ($c instanceof DOMElement) {
        $brs = []; foreach ($c->getElementsByTagName('br') as $br) $brs[] = $br;
        foreach ($brs as $br) $br->parentNode->replaceChild($doc->createTextNode("\n"), $br);
    }
    return array_values(array_filter(array_map(function ($l) { return trim(preg_replace('/\s+/u', ' ', $l)); }, explode("\n", $c->textContent)), 'strlen'));
}
function board_style(DOMElement $e): string { return strtolower(str_replace(' ', '', (string)$e->getAttribute('style'))); }
function board_after_label(array $lines, string $label): string {
    if (!$lines || stripos($lines[0], $label) !== 0) return '';
    $first = trim(preg_replace('/^' . preg_quote($label, '/') . '\s*:?\s*/i', '', $lines[0]));
    return trim($first . ' ' . implode(' ', array_slice($lines, 1)));
}
/** Reads members from pasted HTML: table rows (name / details / specialization) or cards (photo, name, details) with optional section headings. */
function board_parse_html(string $html): array {
    $doc = new DOMDocument(); libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>'); libxml_clear_errors();
    $xp = new DOMXPath($doc); $out = []; $section = '';
    $img = function (DOMNode $n) { $i = $n->getElementsByTagName('img')->item(0); if (!$i) return ''; $s = basename(parse_url((string)$i->getAttribute('src'), PHP_URL_PATH) ?: ''); return preg_match('/\.(jpe?g|png|gif|webp)$/i', $s) ? $s : ''; };
    $rows = $xp->query('//tr[td[2]//strong]');
    if ($rows->length > 0) {
        foreach ($rows as $tr) {
            $tds = []; foreach ($tr->childNodes as $c) if ($c instanceof DOMElement && strtolower($c->nodeName) === 'td') $tds[] = $c;
            if (count($tds) < 2) continue;
            $li = board_lines($tds[count($tds) >= 3 ? 1 : 0]); if (!$li) continue;
            $name = array_shift($li); $email = ''; $rest = [];
            foreach ($li as $l) { if (preg_match('/^e-?mail\s*:?\s*(.*)$/i', $l, $m)) $email = trim($m[1]); else $rest[] = $l; }
            $spec = ''; $country = '';
            if (count($tds) >= 3) foreach (board_lines($tds[2]) as $l) { if (preg_match('/^specialization\s*:?\s*(.*)$/i', $l, $m)) $spec = trim($m[1]); if (preg_match('/^country\s*:?\s*(.*)$/i', $l, $m)) $country = trim($m[1]); }
            $out[] = ['section' => '', 'name' => $name, 'designation' => $rest[0] ?? '', 'institution' => implode(', ', array_slice($rest, 1)), 'country' => $country, 'email' => $email, 'profile' => '', 'bio' => $spec !== '' ? 'Specialization: ' . $spec : '', 'photo' => $img($tr)];
        }
        return $out;
    }
    foreach ($xp->query('//div') as $div) {
        $st = board_style($div);
        if (strpos($st, 'font-size:18px') !== false && strpos($st, 'font-weight:bold') !== false && $div->getElementsByTagName('div')->length === 0) { $section = trim(preg_replace('/\s+/u', ' ', $div->textContent)); continue; }
        if (strpos($st, 'box-shadow') === false || $div->getElementsByTagName('img')->length === 0) continue;
        $name = ''; $info = null;
        foreach ($div->getElementsByTagName('div') as $d) {
            $s = board_style($d);
            if ($name === '' && strpos($s, 'font-size:16px') !== false && strpos($s, 'font-weight:bold') !== false) $name = trim(preg_replace('/\s+/u', ' ', $d->textContent));
            elseif ($info === null && strpos($s, 'font-size:14px') !== false) $info = $d;
        }
        if ($name === '' || $info === null) continue;
        $email = ''; $profile = '';
        foreach ($info->getElementsByTagName('a') as $a) { $h = trim((string)$a->getAttribute('href')); if (stripos($h, 'mailto:') === 0) $email = substr($h, 7); elseif (stripos($h, 'http') === 0 && $profile === '') $profile = $h; }
        $rest = array_values(array_filter(board_lines($info), function ($l) { return !preg_match('/^(e-?mail|profile link)\s*:/i', $l); }));
        $spec = ''; $country = '';
        foreach ($div->getElementsByTagName('div') as $d) {
            if ($d->getElementsByTagName('div')->length > 0 || $d->getElementsByTagName('strong')->length === 0) continue;
            $ln = board_lines($d);
            if (!$spec && stripos($ln[0] ?? '', 'specialization') === 0) $spec = board_after_label($ln, 'Specialization');
            if (!$country && stripos($ln[0] ?? '', 'country') === 0) $country = board_after_label($ln, 'Country');
        }
        $out[] = ['section' => $section, 'name' => $name, 'designation' => $rest[0] ?? '', 'institution' => implode(', ', array_slice($rest, 1)), 'country' => $country, 'email' => $email, 'profile' => $profile, 'bio' => $spec !== '' ? 'Specialization: ' . $spec : '', 'photo' => $img($div)];
    }
    return $out;
}
function board_insert_members(string $type, array $list, bool $replace): int {
    $pdo = db(); $pdo->beginTransaction();
    try {
        if ($replace) q('DELETE FROM board_members WHERE board_type = ?', [$type]);
        $ord = (int)val('SELECT COALESCE(MAX(sort_order),0) FROM board_members WHERE board_type = ?', [$type]);
        $ins = $pdo->prepare('INSERT INTO board_members (board_type, section, full_name, designation, institution, country, email, show_email, profile_url, photo, bio, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)');
        foreach ($list as $m) {
            if (trim($m['name']) === '') continue;
            $email = filter_var($m['email'], FILTER_VALIDATE_EMAIL) ? $m['email'] : '';
            $prof = preg_match('~^https?://~i', $m['profile'] ?? '') ? $m['profile'] : '';
            $ins->execute([$type, mb_substr($m['section'] ?? '', 0, 120), mb_substr($m['name'], 0, 190), $m['designation'] ?: null, $m['institution'] ?: null, $m['country'] ?: null, $email ?: null, $email ? 1 : 0, $prof ?: null, ($m['photo'] ?? '') ?: null, ($m['bio'] ?? '') ?: null, ++$ord]);
        }
        $pdo->commit(); return count($list);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function board_next_order(string $type): int { return (int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM board_members WHERE board_type = ?', [$type]); }

if (is_post() && in_array($act, ['delete', 'up', 'down', 'toggle'], true)) {
    csrf_verify();
    $m = row('SELECT * FROM board_members WHERE id = ? AND board_type = ?', [$id, $type]);
    if ($m) {
        if ($act === 'delete') { delete_image_file($m['photo']); q('DELETE FROM board_members WHERE id = ?', [$id]); flash('Member removed.'); }
        elseif ($act === 'toggle') { q('UPDATE board_members SET is_active = 1 - is_active WHERE id = ?', [$id]); flash('Visibility changed.'); }
        else {
            $ids = array_map('intval', array_column(rows('SELECT id FROM board_members WHERE board_type = ? ORDER BY sort_order, id', [$type]), 'id'));
            $pos = array_search($id, $ids, true); $to = $act === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && isset($ids[$to])) { $t = $ids[$pos]; $ids[$pos] = $ids[$to]; $ids[$to] = $t; foreach ($ids as $n => $mid) q('UPDATE board_members SET sort_order = ? WHERE id = ?', [$n + 1, $mid]); }
        }
    }
    redirect(aurl('board', ['t' => $type]));
}

if (is_post() && in_array($act, ['htmlimport', 'listimport'], true)) {
    csrf_verify();
    try {
        $list = [];
        if ($act === 'htmlimport') { $list = board_parse_html((string)($_POST['html'] ?? '')); if (!$list) throw new RuntimeException('No members were found in that HTML. Check that the code is the member table/cards, or use the “text list” box.'); }
        else {
            foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['list'] ?? '')) as $line) {
                $line = trim($line); if ($line === '') continue;
                $p = array_map('trim', explode('|', $line));
                $list[] = ['section' => trim((string)($_POST['list_section'] ?? '')), 'name' => $p[0] ?? '', 'designation' => $p[1] ?? '', 'institution' => $p[2] ?? '', 'country' => $p[3] ?? '', 'email' => $p[4] ?? '', 'profile' => $p[5] ?? '', 'bio' => '', 'photo' => ''];
            }
            if (!$list) throw new RuntimeException('Nothing to import. Write one member per line.');
        }
        $n = board_insert_members($type, $list, !empty($_POST['replace']));
        log_activity('board_import', $type . ': ' . $n); flash($n . ' member(s) added to the ' . $label . '. Photo files named in the HTML must be copied to uploads/images/.');
    } catch (Throwable $ex) { flash($ex instanceof RuntimeException ? $ex->getMessage() : 'Import failed: ' . $ex->getMessage(), 'danger'); }
    redirect(aurl('board', ['t' => $type]));
}
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM board_members WHERE id = ? AND board_type = ?', [$id, $type]) : null;
    $d = ['section' => post('section'), 'full_name' => post('full_name'), 'designation' => post('designation'), 'department' => post('department'), 'institution' => post('institution'), 'country' => post('country'),
        'email' => post('email'), 'show_email' => !empty($_POST['show_email']) ? 1 : 0, 'orcid' => normalize_orcid(post('orcid')), 'profile_url' => post('profile_url'),
        'bio' => trim((string)($_POST['bio'] ?? '')), 'is_active' => !empty($_POST['is_active']) ? 1 : 0, 'sort_order' => post('sort_order') === '' ? 0 : (int)post('sort_order')];
    if ($d['full_name'] === '') $errors[] = 'Name is required.';
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email.';
    if ($d['orcid'] !== '' && !valid_orcid($d['orcid'])) $errors[] = 'ORCID must look like 0000-0002-1825-0097.';
    if ($d['profile_url'] !== '' && !preg_match('#^https?://#i', $d['profile_url'])) $errors[] = 'Profile URL must start with http:// or https://';
    if (!$errors) {
        $newPhoto = null; $delPhoto = null;
        try {
            $photo = $old['photo'] ?? null;
            if (has_upload('photo')) { $newPhoto = save_image('photo', 'member'); $delPhoto = $photo; $photo = $newPhoto; }
            elseif ($old && !empty($_POST['remove_photo'])) { $delPhoto = $photo; $photo = null; }
            $v = [$d['section'], $d['full_name'], $d['designation'] ?: null, $d['department'] ?: null, $d['institution'] ?: null, $d['country'] ?: null, $d['email'] ?: null, $d['show_email'], $d['orcid'] ?: null, $d['profile_url'] ?: null, $photo, $d['bio'] ?: null, $d['is_active']];
            if ($old) {
                $ord = $d['sort_order'] > 0 ? $d['sort_order'] : $old['sort_order'];
                q('UPDATE board_members SET section=?, full_name=?, designation=?, department=?, institution=?, country=?, email=?, show_email=?, orcid=?, profile_url=?, photo=?, bio=?, is_active=?, sort_order=? WHERE id=?', array_merge($v, [$ord, $old['id']]));
            } else {
                $ord = $d['sort_order'] > 0 ? $d['sort_order'] : board_next_order($type);
                q('INSERT INTO board_members (board_type, section, full_name, designation, department, institution, country, email, show_email, orcid, profile_url, photo, bio, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge([$type], $v, [$ord]));
            }
            if ($delPhoto) delete_image_file($delPhoto);
            log_activity('board_save', $type . ': ' . $d['full_name']); flash('Saved.');
            redirect(aurl('board', ['t' => $type]));
        } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); if ($newPhoto) delete_image_file($newPhoto); }
    }
    if ($old) $d['photo'] = $old['photo'];
}

if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') { $d = row('SELECT * FROM board_members WHERE id = ? AND board_type = ?', [$id, $type]); if (!$d) redirect(aurl('board', ['t' => $type])); }
        else $d = ['section' => '', 'full_name' => '', 'designation' => '', 'department' => '', 'institution' => '', 'country' => '', 'email' => '', 'show_email' => 0, 'orcid' => '', 'profile_url' => '', 'photo' => null, 'bio' => '', 'is_active' => 1, 'sort_order' => ''];
    }
    $sections = array_column(rows("SELECT DISTINCT section FROM board_members WHERE board_type = ? AND section <> '' ORDER BY section", [$type]), 'section');
    admin_header(($act === 'edit' ? 'Edit member' : 'Add member') . ' – ' . $label, 'board');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e(aurl('board', $act === 'edit' ? ['t' => $type, 'a' => 'edit', 'id' => $id] : ['t' => $type, 'a' => 'new'])) ?>"><?= csrf_field() ?>
<fieldset><legend>Member details</legend>
<div class="grid2"><?= fld('Full name (with title, e.g. Dr.)', 'full_name', $d['full_name'], ['required' => 1]) ?>
<?= fld('Designation / role', 'designation', $d['designation'] ?? '', ['help' => 'e.g. Editor-in-Chief, Associate Editor, Reviewer']) ?></div>
<div class="grid2"><?= fld('Section heading', 'section', $d['section'] ?? '', ['attrs' => 'list="sections"', 'help' => 'Group on the public page, e.g. “Editor-in-Chief”, “Associate Editors”, “Editorial Board Members”.']) ?>
<datalist id="sections"><?php foreach ($sections as $s) echo '<option value="' . e($s) . '">'; ?></datalist>
<?= fld('Display order (blank = add at the end)', 'sort_order', $d['sort_order'] ?? '', ['type' => 'number']) ?></div>
<div class="grid3"><?= fld('Department', 'department', $d['department'] ?? '') ?><?= fld('Institution', 'institution', $d['institution'] ?? '') ?><?= fld('Country (type to search)', 'country', $d['country'] ?? '', ['attrs' => 'list="country-list" autocomplete="off"']) . country_datalist() ?></div>
<div class="grid3"><?= fld('Email', 'email', $d['email'] ?? '', ['type' => 'email']) ?><?= fld('ORCID', 'orcid', $d['orcid'] ?? '') ?><?= fld('Profile URL (Google Scholar, website…)', 'profile_url', $d['profile_url'] ?? '', ['type' => 'url']) ?></div>
<?= fld('Show email publicly', 'show_email', $d['show_email'] ?? 0, ['type' => 'checkbox']) ?>
<?= fld('Short bio (optional)', 'bio', $d['bio'] ?? '', ['type' => 'textarea', 'rows' => 3]) ?>
<?php if (!empty($d['photo'])): ?><p><img src="<?= e(upload_url($d['photo'])) ?>" alt="" style="height:80px;border-radius:50%"></p><?= fld('Remove photo', 'remove_photo', 0, ['type' => 'checkbox']) ?><?php endif; ?>
<?= fld('Photo (optional, square works best)', 'photo', '', ['type' => 'file', 'accept' => 'accept="image/*"']) ?>
<?= fld('Visible on website', 'is_active', $d['is_active'] ?? 1, ['type' => 'checkbox']) ?>
</fieldset>
<p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('board', ['t' => $type])) ?>">Cancel</a></p></form>
<?php admin_footer(); exit; }

$list = rows('SELECT * FROM board_members WHERE board_type = ? ORDER BY sort_order, id', [$type]);
admin_header($label, 'board'); ?>
<p><a class="btn" href="<?= e(aurl('board', ['t' => $type, 'a' => 'new'])) ?>">+ Add member</a>
<a class="btn btn-light" target="_blank" rel="noopener" href="<?= e(url($type === 'editorial' ? 'editorial-board' : 'reviewer-panel')) ?>">View public page ↗</a>
<a class="btn btn-light" href="<?= e(aurl('board', ['t' => $type === 'editorial' ? 'reviewer' : 'editorial'])) ?>">Switch to <?= $type === 'editorial' ? 'Reviewer Panel' : 'Editorial Board' ?></a></p>
<p class="muted small">Members appear on the public page grouped by “Section heading”, in the order shown here. Use ↑ ↓ to reorder.</p>
<table class="tbl"><tr><th>Name</th><th>Section / role</th><th>Institution</th><th>Visible</th><th>Actions</th></tr>
<?php foreach ($list as $m): ?><tr class="<?= $m['is_active'] ? '' : 'off' ?>"><td><a href="<?= e(aurl('board', ['t' => $type, 'a' => 'edit', 'id' => $m['id']])) ?>"><strong><?= e($m['full_name']) ?></strong></a></td>
<td><?= e($m['section']) ?><div class="small muted"><?= e($m['designation']) ?></div></td><td class="small"><?= e(implode(', ', array_filter([$m['institution'], $m['country']], 'nonempty'))) ?></td><td><?= toggle_switch(aurl('board', ['t' => $type, 'a' => 'toggle', 'id' => $m['id']]), [], (bool)$m['is_active'], $m['full_name']) ?></td>
<td class="nowrap"><?php foreach (['up' => '↑', 'down' => '↓'] as $k => $sym) echo '<form method="post" class="inline" action="' . e(aurl('board', ['t' => $type, 'a' => $k, 'id' => $m['id']])) . '">' . csrf_field() . '<button class="btn btn-sm btn-light" type="submit">' . $sym . '</button></form> '; ?>
<a class="btn btn-sm btn-light" href="<?= e(aurl('board', ['t' => $type, 'a' => 'edit', 'id' => $m['id']])) ?>">Edit</a>
<?= confirm_form(aurl('board', ['t' => $type, 'a' => 'delete', 'id' => $m['id']]), [], 'Delete', 'Remove this member?') ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">No members yet. Click “Add member”.</td></tr>'; ?></table>
<h2>Add many at once</h2>
<form method="post" class="form" action="<?= e(aurl('board', ['t' => $type, 'a' => 'htmlimport'])) ?>"><?= csrf_field() ?><fieldset><legend>Paste HTML code (members are read into the table automatically)</legend>
<?= fld('HTML code of the member table / cards from your old page', 'html', '', ['type' => 'textarea', 'rows' => 6, 'attrs' => 'style="font-family:monospace;font-size:.8rem" placeholder="<table> … <tr><td><img src=…></td><td><strong>Dr Name</strong><br>Professor<br>University<br>Email: x@y.com</td><td>Specialization: …<br>Country: India</td></tr> … </table>"']) ?>
<?= fld('Replace all current members of this board first', 'replace', 0, ['type' => 'checkbox']) ?>
<button class="btn" type="submit">Read HTML and add members</button> <span class="small muted">Works with the table layout (name / details / specialization) and the photo-card layout with section headings.</span></fieldset></form>
<form method="post" class="form" action="<?= e(aurl('board', ['t' => $type, 'a' => 'listimport'])) ?>"><?= csrf_field() ?><fieldset><legend>Or paste a simple text list</legend>
<?= fld('One member per line:  Name | Designation | Institution | Country | Email | Profile link', 'list', '', ['type' => 'textarea', 'rows' => 5, 'attrs' => 'placeholder="Dr Gagan Prit Kaur | Editor in Chief | Dr. Bhimrao Ambedkar University | India | editor@example.com | https://scholar.google.com/..."']) ?>
<?= fld('Section heading for these members (optional)', 'list_section', '', ['attrs' => 'placeholder="Associate Editors"']) ?>
<?= fld('Replace all current members of this board first', 'replace', 0, ['type' => 'checkbox']) ?>
<button class="btn btn-light" type="submit">Add these members</button> <span class="small muted">Prefer SQL? Use <a href="<?= e(aurl('sqlimport')) ?>">Data Import (SQL)</a> — it has a ready sample for the board table.</span></fieldset></form>
<?php admin_footer();
