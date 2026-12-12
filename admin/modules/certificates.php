<?php
// Publication certificates: latest numbers per journal, add / connect records, complete append-only history, import / export.
// Every journal has its own numbering and data. Records are never overwritten or deleted.
cert_ready();
$isAdmin = (admin_user()['role'] ?? '') === 'admin';
$profiles = journal_profiles();
$byId = array_column($profiles, null, 'id');
$sp = site_profile();
$jid = (int)($_GET['j'] ?? 0);
if (!isset($byId[$jid])) $jid = $sp ? (int)$sp['id'] : (int)($profiles[0]['id'] ?? 0);
$cur = $byId[$jid] ?? null;
$selfUrl = function (array $extra = []) use ($jid) { return aurl('certificates', ['j' => $jid] + $extra); };

// ----- downloads -----
if (isset($_GET['export']) && $cur) {
    if ($_GET['export'] === 'json') {
        header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="certificate-data-' . $cur['jkey'] . '.json"');
        $o = []; foreach (cert_data_for_journal($jid) as $r) { $o[] = ['certNo' => $r['certNo'], 'paperId' => $r['paperId']]; }
        echo json_encode($o, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE); exit;
    }
    if ($_GET['export'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="certificate-history-' . $cur['jkey'] . '.csv"');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['#', 'Journal', 'Certificate No.', 'Unique Article ID', 'Article ID', 'Article title', 'Article URL', 'Authors', 'Generator', 'Source', 'Entered by', 'Date']);
        foreach (rows('SELECT * FROM article_certificates WHERE journal_id = ? ORDER BY id', [$jid]) as $r) {
            fputcsv($out, [$r['id'], $r['journal_name'], $r['certificate_no'], $r['paper_id'], $r['article_id'], $r['article_title'], $r['article_url'], $r['authors'], $r['generator'], $r['source'], $r['entered_by'], $r['created_at']]);
        }
        fclose($out); exit;
    }
}

// ----- actions -----
if (is_post()) {
    csrf_verify();
    $act = post('act');
    if ($act === 'add') {
        $pj = (int)post('journal_id');
        [$ok, $msg] = certificate_add_manual($pj, post('certificate_no'), post('paper_id'), (int)post('article_id'));
        flash($msg, $ok ? 'success' : 'danger');
        redirect(aurl('certificates', ['j' => $ok ? $pj : $jid]) . ($ok ? '' : '#add'));
    }
    if ($act === 'connect') {
        [$ok, $msg] = certificate_connect((int)post('record_id'), (int)post('article_id'));
        flash($msg, $ok ? 'success' : 'danger'); redirect($selfUrl());
    }
    if ($act === 'import') {
        if (!$isAdmin) { http_response_code(403); exit('You do not have permission to import data.'); }
        $raw = trim((string)($_POST['json'] ?? ''));
        if (!empty($_FILES['jf']['tmp_name']) && is_uploaded_file($_FILES['jf']['tmp_name'])) $raw = (string)file_get_contents($_FILES['jf']['tmp_name']);
        $arr = json_decode($raw, true);
        if (!is_array($arr)) flash('Invalid JSON.', 'danger');
        else {
            [$n, $sk, $why] = certificate_import((int)post('journal_id'), $arr);
            flash($n . ' record(s) added, ' . $sk . ' skipped (existing numbers are never overwritten).' . ($why ? ' ' . implode('; ', $why) : ''), $n ? 'success' : 'warning');
        }
        redirect($selfUrl());
    }
}

// ----- data for the page -----
$qs = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 50;
$where = 'journal_id = ?'; $params = [$jid];
if ($qs !== '') { $where .= ' AND (certificate_no LIKE ? OR paper_id LIKE ? OR article_title LIKE ? OR authors LIKE ?)'; $l = '%' . $qs . '%'; array_push($params, $l, $l, $l, $l); }
$total = (int)val("SELECT COUNT(*) FROM article_certificates WHERE $where", $params);
$list = rows("SELECT * FROM article_certificates WHERE $where ORDER BY created_at DESC, id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$sugg = ['no' => '', 'pid' => ''];
if ($cur && ($lt0 = certificate_latest($jid))) { $sugg['no'] = cert_increment((string)$lt0['certificate_no']); $sugg['pid'] = cert_increment((string)$lt0['paper_id']); }
$activeOpts = []; foreach ($profiles as $pp) { if ($pp['is_active']) $activeOpts[$pp['id']] = $pp['name']; }

admin_header('Certificates', 'certificates');
?>
<h2 style="margin-top:0">Latest certificate numbers</h2>
<div class="certcards">
<?php foreach ($profiles as $p): if (!$p['is_active']) continue; $lt = certificate_latest((int)$p['id']); $cnt = (int)val('SELECT COUNT(*) FROM article_certificates WHERE journal_id = ?', [$p['id']]); ?>
<div class="certcard<?= (int)$p['id'] === $jid ? ' sel' : '' ?>">
<div class="certj"><a href="<?= e(aurl('certificates', ['j' => $p['id']])) ?>"><?= e($p['short_name'] ?: $p['name']) ?></a><small><?= e($p['name']) ?></small></div>
<?php if ($lt): ?>
<div class="certbig"><span>Certificate No.</span><b><?= e($lt['certificate_no'] ?: '—') ?></b></div>
<div class="certbig"><span>Unique Article ID</span><b><?= e($lt['paper_id'] ?: '—') ?></b></div>
<div class="small muted"><?= $lt['article_title'] !== '' ? e($lt['article_title']) . '<br>' : '' ?><?= e($lt['created_at']) ?> · <?= e($cnt) ?> record(s)</div>
<?php else: ?><div class="muted" style="margin:14px 0">No certificate records yet.</div><?php endif; ?>
<div class="small muted" style="margin:6px 0">Generator: <strong><?= $p['generator'] ? e(cert_gen_label($p['generator'])) : 'not selected' ?></strong></div>
<a class="btn btn-sm" href="<?= e(aurl('certificates', ['j' => $p['id']]) . '#add') ?>">+ Add / connect next record</a>
</div>
<?php endforeach; ?>
</div>

<?php if ($cur): ?>
<form method="post" class="form" id="add" action="<?= e(aurl('certificates', ['j' => $jid])) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="add">
<fieldset><legend>Add a new certificate record / connect it to an article</legend>
<div class="grid3">
<?= fld('Journal', 'journal_id', (string)$jid, ['type' => 'select', 'options' => $activeOpts, 'attrs' => 'onchange="location.href=\'' . e(aurl('certificates')) . '&amp;j=\'+this.value+\'#add\'"', 'help' => 'Every journal has its own numbering. Changing the journal reloads this form.']) ?>
<?= fld('Certificate No.', 'certificate_no', $_POST['certificate_no'] ?? '', ['attrs' => 'maxlength="80" autocomplete="off" placeholder="' . e($cur['cert_no_example']) . '"', 'help' => trim(cert_format_help($cur, 'no') . ($sugg['no'] !== '' ? ' · Suggested next: ' . $sugg['no'] : ''), ' ·')]) ?>
<?= fld('Unique Article ID', 'paper_id', $_POST['paper_id'] ?? '', ['attrs' => 'maxlength="80" autocomplete="off" placeholder="' . e($cur['paper_id_example']) . '"', 'help' => trim(cert_format_help($cur, 'pid') . ($sugg['pid'] !== '' ? ' · Suggested next: ' . $sugg['pid'] : ''), ' ·')]) ?>
</div>
<?= fld('Connect to article (optional) – article ID number', 'article_id', '', ['type' => 'number', 'attrs' => 'min="1" style="max-width:220px"', 'help' => 'If you enter an article ID, the numbers are also placed on that article and the generator fills in its details automatically.']) ?>
<p><button class="btn" type="submit">Save record</button><?php if ($sugg['no'] !== '' || $sugg['pid'] !== ''): ?> <button class="btn btn-light" type="button" onclick="document.getElementById('f_certificate_no').value=<?= e(json_encode($sugg['no'])) ?>;document.getElementById('f_paper_id').value=<?= e(json_encode($sugg['pid'])) ?>">Use suggested next numbers</button><?php endif; ?></p>
</fieldset></form>

<h2>History – <?= e($cur['name']) ?></h2>
<p class="muted small">History is permanent: records are never overwritten or deleted, even when an article is edited or removed. A Certificate No. or Unique Article ID can exist only once inside a journal; the other journals have their own separate numbering.</p>
<form method="get" class="filters"><input type="hidden" name="m" value="certificates"><input type="hidden" name="j" value="<?= (int)$jid ?>"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search number, ID, title or author"><button class="btn btn-light" type="submit">Search</button>
<a class="btn btn-light" href="<?= e($selfUrl(['export' => 'csv'])) ?>">⬇ History (CSV)</a> <a class="btn btn-light" href="<?= e($selfUrl(['export' => 'json'])) ?>">⬇ Generator data (JSON)</a> <span class="muted small">Total: <?= $total ?></span></form>
<table class="tbl"><tr><th>#</th><th>Certificate No.</th><th>Unique Article ID</th><th>Article &amp; details</th><th>Generator</th><th>Added</th></tr>
<?php foreach ($list as $r):
    $det = ($r['details'] ?? '') !== '' ? (json_decode((string)$r['details'], true) ?: []) : [];
    $gk = (string)($r['generator'] ?: ($cur['generator'] ?? ''));
    $gl = '';
    if ($gk !== '' && isset(cert_generators()[$gk]) && $r['certificate_no'] !== '') { $gu = cert_gen_url($gk); $gl = $gu . (strpos($gu, '?') === false ? '?' : '&') . http_build_query(['no' => $r['certificate_no'], 'id' => $r['paper_id']]); }
?><tr><td><?= (int)$r['id'] ?></td><td><strong><?= e($r['certificate_no'] ?: '—') ?></strong></td><td><strong><?= e($r['paper_id'] ?: '—') ?></strong></td>
<td><?php if ($r['article_id']): ?><a href="<?= e($r['article_url']) ?>" target="_blank" rel="noopener"><?= e($r['article_title'] ?: ('Article #' . $r['article_id'])) ?></a> <a class="small" href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $r['article_id']])) ?>">(edit)</a>
<?php else: ?><span class="muted">Not connected to an article</span>
<form method="post" class="inline" action="<?= e($selfUrl()) ?>" style="margin-left:6px"><?= csrf_field() ?><input type="hidden" name="act" value="connect"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>"><input type="number" name="article_id" min="1" placeholder="Article ID" required style="width:110px;padding:4px"> <button class="btn btn-sm btn-light" type="submit">Connect</button></form><?php endif; ?>
<?php if ($r['authors'] !== '' || $det): ?><details class="small"><summary>Article details</summary>
<div>Authors: <?= e($r['authors'] ?: implode(', ', $det['authors'] ?? [])) ?><br>Volume <?= e($det['volume'] ?? '—') ?>, Issue <?= e($det['issue'] ?? '—') ?>, <?= e($det['quarter'] ?? '') ?> <?= e($det['year'] ?? '') ?><br>Publication date: <?= e($det['date'] ?? '—') ?></div></details><?php endif; ?></td>
<td class="small"><?= $gk !== '' && isset(cert_generators()[$gk]) ? e(cert_gen_label($gk)) : '—' ?><?= $gl !== '' ? '<br><a href="' . e($gl) . '" target="_blank" rel="noopener">Open (prefilled)</a>' : '' ?></td>
<td class="small nowrap"><?= e($r['created_at']) ?><?= $r['entered_by'] ? '<br>' . e($r['entered_by']) : '' ?><br><span class="muted"><?= e($r['source']) ?></span></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="6" class="muted">No certificate records yet for this journal.</td></tr>'; ?></table>
<?= pager($total, $per, $page, ['m' => 'certificates', 'j' => $jid, 'q' => $qs]) ?>

<?php if ($isAdmin): ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e($selfUrl()) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="import">
<fieldset><legend>JSON import (bulk)</legend>
<p class="muted small">Same layout as the ShiMej data file: <code>[{"certNo":"230801","paperId":"IJSSSR-0027"}]</code>. New numbers are added to the selected journal; numbers that already exist are skipped, never overwritten.</p>
<?= fld('Journal', 'journal_id', (string)$jid, ['type' => 'select', 'options' => array_column($profiles, 'name', 'id')]) ?>
<?= fld('JSON file', 'jf', '', ['type' => 'file', 'accept' => 'accept=".json,.txt"']) ?>
<?= fld('or paste JSON here', 'json', '', ['type' => 'textarea', 'rows' => 4]) ?>
<button class="btn btn-light" type="submit">Import</button></fieldset></form>
<?php endif; ?>
<?php endif; ?>
<?php admin_footer();
