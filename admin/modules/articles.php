<?php
$act = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$types = setting_lines('article_types', ['Research Article', 'Review Article']);
$canPub = can_publish(); $isEd = admin_role() === 'editor';   // Editor: view, open, save drafts only
function art_deny(): void { http_response_code(403); exit('You do not have permission to perform this action.'); }
/** Recipient and attachment choices for the publication email (publish dialog, resend dialog and article form). */
function mail_options_fields(?array $row, array $au): string {
    $nm = 0; $corr = '';
    foreach ($au as $x) { if (filter_var((string)$x['email'], FILTER_VALIDATE_EMAIL)) { $nm++; if (!empty($x['is_corresponding']) && $corr === '') $corr = $x['full_name'] . ' <' . $x['email'] . '>'; } }
    $note = 'The cover is taken from the issue the article belongs to.';
    if ($row !== null) {
        $is = !empty($row['issue_id']) ? row('SELECT volume, issue_number, cover_image FROM issues WHERE id = ?', [$row['issue_id']]) : null;
        if (!$is) $note = 'This article has no issue yet, so no cover can be attached.';
        elseif (trim((string)$is['cover_image']) !== '' && is_file(APP_ROOT . '/uploads/images/' . basename((string)$is['cover_image']))) $note = 'Cover of Volume ' . $is['volume'] . ', Issue ' . $is['issue_number'] . ' is uploaded and will be attached as a file.';
        else $note = 'No cover is uploaded for Volume ' . $is['volume'] . ', Issue ' . $is['issue_number'] . ' (Admin > Journal Cover Management).';
    }
    return '<input type="hidden" name="mail_opts" value="1"><fieldset><legend>Recipients</legend>'
        . '<label class="chk"><input type="checkbox" name="mail_all" value="1" checked> All authors' . ($row !== null ? ' <small class="muted">(' . $nm . ' with a valid email address)</small>' : '') . '</label>'
        . '<label class="chk"><input type="checkbox" name="mail_corr" value="1"> Corresponding author only' . ($row !== null ? ' <small class="muted">(' . e($corr !== '' ? $corr : 'none with an email address marked') . ')</small>' : '') . '</label>'
        . '<p class="small muted">Both ticked means all authors. Untick “All authors” to send only to the corresponding author and / or the additional addresses.</p>'
        . '<div class="fg"><label for="f_mail_extra">Additional recipients</label><textarea id="f_mail_extra" name="mail_extra" rows="2" maxlength="2000" placeholder="name@example.com, other@example.com"></textarea><small class="help">One or more email addresses separated by comma, semicolon or new line. They receive exactly the same email and attachment.</small></div></fieldset>'
        . '<fieldset><legend>Attachment</legend><div class="fg"><label>Attach Journal Cover</label><label class="chk"><input type="radio" name="attach_cover" value="yes"> Yes</label> <label class="chk"><input type="radio" name="attach_cover" value="no" checked> No</label><small class="help">' . e($note) . ' It is sent as a real email attachment.</small></div></fieldset>';
}

function author_row($i, array $au = []): string {
    $g = function ($k) use ($au) { return $au[$k] ?? ''; };
    $n = 'authors[' . $i . ']';
    $h = '<div class="rep-row author-row"><div class="rep-head"><strong class="rep-num">Author</strong>'
        . '<span class="rep-tools"><label class="chk"><input type="radio" name="corresponding" value="' . e($i) . '"' . (!empty($au['is_corresponding']) ? ' checked' : '') . '> Corresponding</label>'
        . ' <button type="button" class="btn btn-sm btn-light" data-move="up" title="Move up">↑</button><button type="button" class="btn btn-sm btn-light" data-move="down" title="Move down">↓</button>'
        . ' <button type="button" class="btn btn-sm btn-danger" data-remove>Remove</button></span></div><div class="grid3">';
    $h .= fld('Full name *', $n . '[full_name]', $g('full_name'));
    $h .= fld('Department', $n . '[department]', $g('department'));
    $h .= fld('Institution', $n . '[institution]', $g('institution'));
    $h .= fld('City', $n . '[city]', $g('city'));
    $h .= fld('Country (type to search)', $n . '[country]', $g('country'), ['attrs' => 'list="country-list" autocomplete="off"']);
    $h .= fld('Email', $n . '[email]', $g('email'), ['type' => 'email']);
    $h .= fld('ORCID (0000-0000-0000-0000)', $n . '[orcid]', $g('orcid'));
    $h .= '<div class="fg ror-fg"><label>Institution ROR ID or link</label><div class="inline-form"><input type="text" name="' . e($n) . '[ror]" value="' . e($g('ror_id')) . '" placeholder="https://ror.org/05gq02987" autocomplete="off"><button type="button" class="btn btn-sm btn-light ror-find">Find ROR</button></div><div class="ror-results small"></div><small class="help">Type the institution above, press “Find ROR”, and pick the match.</small></div>';
    return $h . '</div></div>';
}
function ref_row($i, array $r = []): string {
    $n = 'refs[' . $i . ']';
    return '<div class="rep-row ref-row"><div class="rep-head"><strong class="rep-num">Reference</strong><span class="rep-tools"><button type="button" class="btn btn-sm btn-light" data-move="up">↑</button><button type="button" class="btn btn-sm btn-light" data-move="down">↓</button> <button type="button" class="btn btn-sm btn-danger" data-remove>Remove</button></span></div>'
        . '<div class="grid2">' . fld('Reference text', $n . '[text]', $r['ref_text'] ?? '', ['type' => 'textarea', 'rows' => 2]) . fld('Reference DOI (taken automatically from the end of the text)', $n . '[doi]', $r['ref_doi'] ?? '') . '</div></div>';
}

// ---------- Actions ----------
if (in_array($act, ['mailask', 'maildlg', 'publishdlg', 'delete', 'toggle', 'mail'], true) && !$canPub) art_deny();
if (is_post() && in_array($act, ['delete', 'toggle', 'mail'], true)) {
    csrf_verify();
    $row = row('SELECT * FROM articles WHERE id = ?', [$id]);
    if (!$row) { flash('Article not found.', 'danger'); redirect(aurl('articles')); }
    if ($act === 'delete') {
        delete_pdf_file($row['pdf_file']);
        q('DELETE FROM articles WHERE id = ?', [$id]);
        log_activity('article_delete', '#' . $id . ' ' . $row['title']);
        flash('Article deleted.');
    } elseif ($act === 'mail') {
        if ($row['status'] !== 'published') flash('Publish the article first.', 'danger');
        else { [$n, $msg] = notify_authors_published($id, true, mail_opts_from_post()); flash($msg, $n > 0 ? 'success' : 'danger'); }
        redirect(aurl('articles', ['a' => 'edit', 'id' => $id]));
    } else {
        $new = $row['status'] === 'published' ? 'unpublished' : 'published';
        $pd = $row['publication_date'] ?: ($new === 'published' ? date('Y-m-d') : null);
        q('UPDATE articles SET status = ?, publication_date = ?, updated_at = NOW() WHERE id = ?', [$new, $pd, $id]);
        log_activity('article_' . $new, '#' . $id);
        flash('Article ' . ($new === 'published' ? 'published.' : 'unpublished.'));
        $__mo = mail_opts_from_post();
        if ($new === 'published' && $__mo !== null) { if (!empty($_POST['send_pub_mail'])) { [$n, $msg] = notify_authors_published($id, true, $__mo); flash($msg, $n > 0 ? 'success' : 'danger'); } }
        elseif ($new === 'published' && empty($row['author_mail_sent']) && setting('author_email_enabled', '1') !== '0') { [$n, $msg] = notify_authors_published($id); flash($msg, $n > 0 ? 'success' : 'warning'); }
        elseif ($new === 'published' && !empty($row['author_mail_sent'])) { $b0 = (string)($_POST['back'] ?? ''); redirect(aurl('articles', ['a' => 'mailask', 'id' => $id, 'back' => (strpos($b0, '/') === 0 && strpos($b0, '//') !== 0) ? $b0 : aurl('articles')])); }
    }
    $b = (string)($_POST['back'] ?? ''); redirect((strpos($b, '/') === 0 && strpos($b, '//') !== 0) ? $b : aurl('articles'));
}

// Re-published article that already received its publication email: ask, never resend automatically.
if ($act === 'mailask') {
    $row = row('SELECT id, title, status, author_mail_sent FROM articles WHERE id = ?', [$id]);
    if (!$row) { flash('Article not found.', 'danger'); redirect(aurl('articles')); }
    $b = (string)($_GET['back'] ?? ''); $b = (strpos($b, '/') === 0 && strpos($b, '//') !== 0) ? $b : aurl('articles');
    admin_header('Publication email', 'articles'); ?>
<div class="card-a"><p><strong><?= e($row['title']) ?></strong></p>
<p>The authors already received the publication email on <strong><?= e((string)$row['author_mail_sent']) ?></strong>.</p>
<h2>Do you want to send the publication email again?</h2>
<?php if ($row['status'] === 'published'): ?><a class="btn" href="<?= e(aurl('articles', ['a' => 'maildlg', 'id' => $id, 'back' => $b])) ?>">Choose recipients and send email…</a>
<?php else: ?><p class="muted">The article is not published, so the email cannot be sent.</p><?php endif; ?>
<a class="btn btn-light" href="<?= e($b) ?>">Skip</a></div>
<?php admin_footer(); exit; }

// Publish / resend dialogs: recipients (all authors, corresponding author, additional addresses) and the journal-cover attachment
if ($act === 'maildlg' || $act === 'publishdlg') {
    $row = row('SELECT id, title, status, author_mail_sent, issue_id FROM articles WHERE id = ?', [$id]);
    if (!$row) { flash('Article not found.', 'danger'); redirect(aurl('articles')); }
    if ($act === 'maildlg' && $row['status'] !== 'published') { flash('Publish the article first.', 'danger'); redirect(aurl('articles', ['a' => 'edit', 'id' => $id])); }
    if ($act === 'publishdlg' && $row['status'] === 'published') redirect(aurl('articles'));
    $b = (string)($_GET['back'] ?? ''); $b = (strpos($b, '/') === 0 && strpos($b, '//') !== 0) ? $b : aurl('articles');
    $aus = rows('SELECT full_name, email, is_corresponding FROM article_authors WHERE article_id = ? ORDER BY sort_order, id', [$id]);
    $pub = $act === 'publishdlg'; $first = empty($row['author_mail_sent']);
    admin_header($pub ? 'Publish article' : 'Send publication email', 'articles'); ?>
<form method="post" class="form" action="<?= e(aurl('articles', [ 'a' => $pub ? 'toggle' : 'mail', 'id' => $id])) ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($b) ?>">
<div class="card-a"><p><strong><?= e($row['title']) ?></strong></p>
<?php if (!$first): ?><p class="small muted">The authors already received a publication email on <strong><?= e((string)$row['author_mail_sent']) ?></strong>.</p><?php endif; ?>
<?php if ($pub): ?><label class="chk"><input type="checkbox" name="send_pub_mail" value="1"<?= ($first && setting('author_email_enabled', '1') !== '0') ? ' checked' : '' ?>> Send the publication email now</label><?php endif; ?>
<?= mail_options_fields($row, $aus) ?>
<p><button class="btn" type="submit"><?= $pub ? 'Publish' : 'Send email' ?></button> <a class="btn btn-light" href="<?= e($b) ?>">Cancel</a></p></div></form>
<?php admin_footer(); exit; }

if ($isEd && $act === 'new') art_deny();
$errors = []; $d = null; $authors = []; $refs = [];
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM articles WHERE id = ?', [$id]) : null;
    if ($act === 'edit' && !$old) { flash('Article not found.', 'danger'); redirect(aurl('articles')); }
    if ($isEd && (!$old || $old['status'] !== 'draft')) art_deny();   // Editor: drafts only, never a published / unpublished article
    $d = [
        'title' => post('title'), 'subtitle' => post('subtitle'), 'abstract' => trim((string)($_POST['abstract'] ?? '')),
        'keywords' => implode(', ', keyword_list(post('keywords'))), 'article_type' => post('article_type'),
        'issue_id' => (int)post('issue_id') ?: null, 'page_start' => post('page_start'), 'page_end' => post('page_end'),
        'language' => post('language', 'en') ?: 'en', 'doi' => post('doi'), 'slug' => post('slug'),
        'submission_date' => post('submission_date'), 'acceptance_date' => post('acceptance_date'), 'publication_date' => post('publication_date'),
        'status' => post('status', 'draft'), 'sort_order' => (int)post('sort_order', '0'), 'pdf_label' => mb_substr(post('pdf_label'), 0, 120), 'pdf_galley_id' => post('pdf_galley_id'), 'article_code' => mb_substr(post('article_code'), 0, 60),
        'certificate_no' => mb_substr(post('certificate_no'), 0, 80), 'paper_id' => mb_substr(post('paper_id'), 0, 80), 'cert_journal_id' => (int)post('cert_journal_id'),
    ];
    $certDup = [];
    $customId = ($act === 'new' && post('article_id') !== '') ? (int)post('article_id') : 0;
    $autoId = ($act === 'new' && post('article_id') === '');
    $corr = post('corresponding');
    foreach ((array)($_POST['authors'] ?? []) as $k => $au) {
        if (!is_array($au)) continue;
        $nm = trim((string)($au['full_name'] ?? ''));
        $row2 = ['full_name' => $nm];
        foreach (['department', 'institution', 'city', 'country', 'email', 'orcid'] as $f) { $row2[$f] = trim((string)($au[$f] ?? '')); }
        $row2['orcid'] = normalize_orcid($row2['orcid']);
        $row2['ror_id'] = normalize_ror((string)($au['ror'] ?? ''));
        $row2['is_corresponding'] = ((string)$k === $corr) ? 1 : 0;
        if ($nm === '' && implode('', array_diff_key($row2, ['is_corresponding' => 1])) === '') continue;
        $authors[] = $row2;
    }
    foreach ((array)($_POST['refs'] ?? []) as $r) {
        if (!is_array($r)) continue;
        $t = trim((string)($r['text'] ?? '')); if ($t === '') continue;
        [$t2, $d2] = ref_parts($t, trim((string)($r['doi'] ?? ''))); $refs[] = ['ref_text' => $t2 !== '' ? $t2 : $t, 'ref_doi' => $d2];
    }
    foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['refs_bulk'] ?? '')) as $line) { $line = trim($line); if ($line !== '') { [$t2, $d2] = ref_parts($line, ''); $refs[] = ['ref_text' => $t2 !== '' ? $t2 : $line, 'ref_doi' => $d2]; } }

    // validation
    if ($d['title'] === '') $errors[] = 'Article title is required.';
    if ($d['pdf_galley_id'] !== '' && (!ctype_digit($d['pdf_galley_id']) || (int)$d['pdf_galley_id'] < 1)) $errors[] = 'PDF link number must be a positive whole number (or empty).';
    if ($act === 'new' && post('article_id') !== '') { if ($customId < 1) $errors[] = 'Article ID must be a positive number.'; elseif (val('SELECT COUNT(*) FROM articles WHERE id = ?', [$customId]) > 0) $errors[] = 'Article ID ' . $customId . ' is already used by another article.'; }
    if ($d['pdf_galley_id'] !== '' && ctype_digit($d['pdf_galley_id']) && (!$old || (string)$old['pdf_galley_id'] !== $d['pdf_galley_id']) && val('SELECT COUNT(*) FROM articles WHERE pdf_galley_id = ? AND id <> ?', [(int)$d['pdf_galley_id'], $old ? (int)$old['id'] : 0]) > 0) $errors[] = 'PDF link number ' . (int)$d['pdf_galley_id'] . ' is already used by another article. Use the suggested number or leave the field empty.';
    if (!in_array($d['status'], ['draft', 'published', 'unpublished'], true)) $d['status'] = 'draft';
    if ($isEd) $d['status'] = 'draft';
    if ($d['issue_id'] && !row('SELECT id FROM issues WHERE id = ?', [$d['issue_id']])) $errors[] = 'Selected issue does not exist.';
    foreach (['submission_date' => 'Submission date', 'acceptance_date' => 'Acceptance date', 'publication_date' => 'Publication date'] as $k => $lbl) { if ($d[$k] !== '' && !valid_date($d[$k])) $errors[] = $lbl . ' is not a valid date.'; }
    foreach ($authors as $i => $au) {
        if ($au['full_name'] === '') $errors[] = 'Author #' . ($i + 1) . ' needs a full name.';
        if ($au['email'] !== '' && !filter_var($au['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Author #' . ($i + 1) . ': invalid email.';
        if ($au['ror_id'] !== '' && !valid_ror($au['ror_id'])) $errors[] = 'Author #' . ($i + 1) . ': ROR must look like https://ror.org/05gq02987.';
        if ($au['orcid'] !== '' && !valid_orcid($au['orcid'])) $errors[] = 'Author #' . ($i + 1) . ': ORCID must look like 0000-0002-1825-0097.';
    }
    if ($d['status'] === 'published' && !$authors) $errors[] = 'A published article needs at least one author.';
    if ($d['doi'] !== '' && !doi_valid($d['doi'])) $errors[] = 'DOI format is invalid (expected like 10.1234/abc).';
    $oldDoi = (string)($old['doi'] ?? '');
    $confirm = !empty($_POST['confirm_doi_change']);
    if ($old && $d['doi'] !== $oldDoi && $oldDoi !== '' && !$confirm) $errors[] = 'This article already has the DOI ' . $oldDoi . '. To change or remove it, tick “I confirm the DOI change”.';
    // certificate details: numbers are checked inside the article's journal (each journal has its own numbering); history is never overwritten
    $cjp = journal_profile($d['cert_journal_id']) ?: site_profile(); $cjid = $cjp ? (int)$cjp['id'] : 0; $d['cert_journal_id'] = $cjid;
    if ($d['paper_id'] === '' && trim((string)$d['article_code']) !== '' && $cjp && trim((string)$cjp['paper_id_regex']) !== '' && cert_regex_ok($cjp, 'pid', strtoupper(trim((string)$d['article_code'])))) $d['paper_id'] = strtoupper(trim((string)$d['article_code']));   // Article ID code = Unique Article ID
    $oldProf = $old ? profile_for_article($old) : null; $oldJid = $oldProf ? (int)$oldProf['id'] : 0;
    $chNo = $d['certificate_no'] !== '' && ($d['certificate_no'] !== (string)($old['certificate_no'] ?? '') || $cjid !== $oldJid);
    $chPid = $d['paper_id'] !== '' && ($d['paper_id'] !== (string)($old['paper_id'] ?? '') || $cjid !== $oldJid);
    $certDup = certificate_conflicts($chNo ? $d['certificate_no'] : '', $chPid ? $d['paper_id'] : '', $old ? (int)$old['id'] : 0, $cjid);
    foreach ($certDup as $cd) $errors[] = $cd['field'] . ' “' . $cd['value'] . '” is already used in ' . ($cjp['short_name'] ?? 'this journal') . ($cd['row']['article_title'] ? ' for “' . $cd['row']['article_title'] . '”' : '') . '. Numbers are never reused; please enter a new one.';
    $maxChk = has_upload('pdf') ? null : true;

    if (!$errors) {
        $pdo = db(); $newPdf = null; $oldPdfToDelete = null;
        try {
            $pdo->beginTransaction();
            $slugIn = $d['slug'] !== '' ? slugify($d['slug'], 120) : ($old ? $old['slug'] : slugify($d['title'], 100));
            $slug = unique_slug('articles', $slugIn, $old ? (int)$old['id'] : 0);
            $pubDate = $d['publication_date'];
            if ($d['status'] === 'published' && $pubDate === '') {
                $pubDate = $d['issue_id'] ? (string)val('SELECT publication_date FROM issues WHERE id = ?', [$d['issue_id']]) : '';
                if ($pubDate === '') $pubDate = date('Y-m-d');
            }
            if ($autoId && !$customId) { $customId = id_highwater()['article'] + 1; while (val('SELECT COUNT(*) FROM articles WHERE id = ?', [$customId]) > 0) $customId++; }
            $vals = [$slug, $d['title'], $d['subtitle'] ?: null, $d['abstract'] ?: null, $d['keywords'] ?: null, $d['article_type'] ?: null, $d['issue_id'],
                $d['page_start'] ?: null, $d['page_end'] ?: null, $d['language'], date_or_null($d['submission_date']), date_or_null($d['acceptance_date']), date_or_null($pubDate), $d['status'], $d['sort_order']];
            if ($old) {
                q('UPDATE articles SET slug=?, title=?, subtitle=?, abstract=?, keywords=?, article_type=?, issue_id=?, page_start=?, page_end=?, language=?, submission_date=?, acceptance_date=?, publication_date=?, status=?, sort_order=?, updated_at=NOW() WHERE id=?', array_merge($vals, [$old['id']]));
                $aid = (int)$old['id'];
            } else {
                if ($customId) { q('INSERT INTO articles (id, slug, title, subtitle, abstract, keywords, article_type, issue_id, page_start, page_end, language, submission_date, acceptance_date, publication_date, status, sort_order) VALUES (' . implode(',', array_fill(0, 16, '?')) . ')', array_merge([$customId], $vals)); $aid = $customId; }
                else { q('INSERT INTO articles (slug, title, subtitle, abstract, keywords, article_type, issue_id, page_start, page_end, language, submission_date, acceptance_date, publication_date, status, sort_order) VALUES (' . implode(',', array_fill(0, 15, '?')) . ')', $vals); $aid = last_id(); }
            }
            // DOI
            if ($d['doi'] !== $oldDoi) doi_assign($aid, $d['doi'], '', $confirm);
            if ($d['doi'] === '' && $oldDoi === '' && !empty($_POST['auto_doi'])) {
                doi_assign($aid, doi_generate(article_for_doi($aid)), 'Auto-generated on save');
            }
            // authors + references (replace sets, preserve order)
            q('DELETE FROM article_authors WHERE article_id = ?', [$aid]);
            $ins = $pdo->prepare('INSERT INTO article_authors (article_id, full_name, department, institution, city, country, ror_id, email, orcid, is_corresponding, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($authors as $n => $au) { $ins->execute([$aid, $au['full_name'], $au['department'] ?: null, $au['institution'] ?: null, $au['city'] ?: null, $au['country'] ?: null, $au['ror_id'] ?: null, $au['email'] ?: null, $au['orcid'] ?: null, $au['is_corresponding'], $n + 1]); }
            q('DELETE FROM article_references WHERE article_id = ?', [$aid]);
            $ins = $pdo->prepare('INSERT INTO article_references (article_id, ref_text, ref_doi, sort_order) VALUES (?,?,?,?)');
            foreach ($refs as $n => $r) { $ins->execute([$aid, $r['ref_text'], $r['ref_doi'] ?: null, $n + 1]); }
            // PDF
            if (has_upload('pdf')) {
                $newPdf = save_pdf('pdf', $aid);
                q('UPDATE articles SET pdf_file = ?, pdf_original_name = ? WHERE id = ?', [$newPdf, clean_upload_name((string)$_FILES['pdf']['name']), $aid]);
                if ($d['article_code'] === '' || $d['article_code'] === (string)($old['article_code'] ?? '')) $d['article_code'] = article_code_from_name((string)$_FILES['pdf']['name']);   // unique ID = file name before "_p_"
                $oldPdfToDelete = $old['pdf_file'] ?? null;
            } elseif ($old && !empty($_POST['remove_pdf'])) {
                q('UPDATE articles SET pdf_file = NULL, pdf_original_name = NULL WHERE id = ?', [$aid]);
                $oldPdfToDelete = $old['pdf_file'];
            }
            q('UPDATE articles SET pdf_label = ?, pdf_galley_id = ?, article_code = ? WHERE id = ?', [$d['pdf_label'] !== '' ? $d['pdf_label'] : null, $d['pdf_galley_id'] !== '' ? (int)$d['pdf_galley_id'] : null, $d['article_code'] !== '' ? $d['article_code'] : null, $aid]);
            registry_note('article', $aid); if ($d['pdf_galley_id'] !== '') registry_note('pdf', (int)$d['pdf_galley_id']);
            q('UPDATE articles SET certificate_no = ?, paper_id = ?, cert_journal_id = ? WHERE id = ?', [$d['certificate_no'] !== '' ? $d['certificate_no'] : null, $d['paper_id'] !== '' ? $d['paper_id'] : null, $cjid ?: null, $aid]);
            certificate_record($aid, $d['certificate_no'], $d['paper_id'], $d['title'], $cjid ?: null);
            $pdo->commit();
            if ($oldPdfToDelete && $oldPdfToDelete !== $newPdf) delete_pdf_file($oldPdfToDelete);
            log_activity($old ? 'article_update' : 'article_create', '#' . $aid . ' ' . $d['title']);
            flash('Article saved.');
            if ($d['status'] === 'published' && (!$old || $old['status'] !== 'published') && !empty($_POST['send_author_mail']) && $canPub && setting('author_email_enabled', '1') !== '0') { [$n, $msg] = notify_authors_published($aid, false, mail_opts_from_post()); flash($msg, $n > 0 ? 'success' : 'warning'); }
            if ($d['status'] === 'published' && $old && $old['status'] !== 'published' && !empty($old['author_mail_sent']) && setting('author_email_enabled', '1') !== '0') redirect(aurl('articles', ['a' => 'mailask', 'id' => $aid, 'back' => aurl('articles', ['a' => 'edit', 'id' => $aid])]));
            redirect(aurl('articles', ['a' => 'edit', 'id' => $aid]));
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newPdf && $newPdf !== ($old['pdf_file'] ?? null)) { $p = upload_dir('articles') . '/' . $newPdf; if (is_file($p)) @unlink($p); }
            $errors[] = $ex->getMessage();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newPdf && $newPdf !== ($old['pdf_file'] ?? null)) { $p = upload_dir('articles') . '/' . $newPdf; if (is_file($p)) @unlink($p); }
            error_log('article save: ' . $ex->getMessage());
            $errors[] = ($ex->getCode() === '23000') ? 'A database constraint failed (duplicate DOI or slug?).' : 'Database error while saving. Nothing was changed.';
        }
    }
    if ($old) { $d['pdf_file'] = $old['pdf_file']; $d['id'] = $old['id']; $d['_olddoi'] = $oldDoi; }
}

// ---------- Views ----------
if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') {
            $d = row('SELECT * FROM articles WHERE id = ?', [$id]);
            if (!$d) { flash('Article not found.', 'danger'); redirect(aurl('articles')); }
            $authors = rows('SELECT * FROM article_authors WHERE article_id = ? ORDER BY sort_order, id', [$id]);
            $refs = rows('SELECT * FROM article_references WHERE article_id = ? ORDER BY sort_order, id', [$id]);
            $d['_olddoi'] = (string)$d['doi'];
        } else {
            $d = ['title' => '', 'subtitle' => '', 'abstract' => '', 'keywords' => '', 'article_type' => $types[0] ?? '', 'issue_id' => (int)($_GET['issue_id'] ?? 0) ?: null, 'page_start' => '', 'page_end' => '',
                'language' => setting('journal_language', 'en'), 'doi' => '', 'slug' => '', 'submission_date' => '', 'acceptance_date' => '', 'publication_date' => '', 'status' => 'draft', 'sort_order' => 0, 'pdf_file' => null, '_olddoi' => ''];
            $authors = [['full_name' => '', 'is_corresponding' => 1]];
            if (!empty($_GET['from_sub'])) { $sb = row('SELECT * FROM submissions WHERE id = ?', [(int)$_GET['from_sub']]); if ($sb) { $d['title'] = $sb['title']; $d['abstract'] = (string)$sb['abstract']; $d['keywords'] = (string)$sb['keywords']; $authors = [['full_name' => $sb['author_name'], 'institution' => $sb['institution'], 'country' => $sb['country'], 'email' => $sb['email'], 'is_corresponding' => 1]]; } }
        }
    }
    $isEdit = $act === 'edit'; $hw = id_highwater();
    $ro = $isEd && $isEdit && ($d['status'] ?? '') !== 'draft';   // Editor opening a published / unpublished article: read-only
    admin_header($isEdit ? 'Edit article' : 'Add article', 'articles');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>';
    $typeOpts = ['' => '—']; foreach ($types as $t) $typeOpts[$t] = $t;
    if (!empty($d['article_type']) && !isset($typeOpts[$d['article_type']])) $typeOpts[$d['article_type']] = $d['article_type'];
    ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e(aurl('articles', $isEdit ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>">
<?= csrf_field() ?>
<?php if ($isEd): ?><div class="alert alert-info"><?= $ro ? 'This article is <strong>' . e($d['status']) . '</strong>. Editors can view all details but cannot change it.' : 'Editor access: you can edit this article and save it as a <strong>draft</strong>. Publishing is done by a Publisher.' ?></div><?php endif; ?>
<?php if ($ro): ?><fieldset disabled style="border:0;padding:0;margin:0"><?php endif; ?>
<fieldset><legend>Article information</legend>
<?= fld('Article title', 'title', $d['title'], ['required' => 1]) ?>
<?= fld('Subtitle (optional)', 'subtitle', $d['subtitle'] ?? '') ?>
<div class="grid3"><?= fld('Article type', 'article_type', $d['article_type'] ?? '', ['type' => 'select', 'options' => $typeOpts]) ?>
<?= fld('Language (code)', 'language', $d['language'] ?? 'en', ['help' => 'e.g. en, fr, es']) ?>
<?php if ($canPub): ?><?= fld('Status', 'status', $d['status'], ['type' => 'select', 'options' => ['draft' => 'Draft', 'published' => 'Published', 'unpublished' => 'Unpublished']]) ?><?php else: ?><div class="fg"><label>Status</label><div style="padding:8px 0"><span class="st st-<?= e($d['status']) ?>"><?= e($d['status']) ?></span> <small class="muted">Editors save drafts only.</small></div></div><?php endif; ?></div>
<?= fld('Abstract', 'abstract', $d['abstract'] ?? '', ['type' => 'textarea', 'rows' => 8]) ?>
<?= fld('Keywords', 'keywords', $d['keywords'] ?? '', ['help' => 'Separate with commas or semicolons.']) ?>
</fieldset>

<fieldset><legend>Authors <small class="muted">— any number; order is kept exactly as shown</small></legend>
<div id="authors" data-next="<?= count($authors) + 1000 ?>"><?php foreach ($authors as $i => $au) echo author_row($i, $au); ?></div>
<button type="button" class="btn btn-light" id="addAuthor">+ Add author</button>
<?= country_datalist() ?>
<template id="author-tpl"><?= author_row('__i__') ?></template>
</fieldset>

<fieldset><legend>Issue &amp; publication details</legend>
<div class="grid3"><?= fld('Issue (volume / number / year come from the issue)', 'issue_id', $d['issue_id'] ?? '', ['type' => 'select', 'options' => issue_options()]) ?>
<?= fld('First page', 'page_start', $d['page_start'] ?? '') ?><?= fld('Last page', 'page_end', $d['page_end'] ?? '') ?></div>
<div class="grid3"><?= fld('Submission date', 'submission_date', $d['submission_date'] ?? '', ['type' => 'date']) ?>
<?= fld('Acceptance date', 'acceptance_date', $d['acceptance_date'] ?? '', ['type' => 'date']) ?>
<?= fld('Publication date', 'publication_date', $d['publication_date'] ?? '', ['type' => 'date', 'help' => 'Blank = set automatically when published.']) ?></div>
<?php if ($canPub && (($d['status'] ?? '') !== 'published' || empty($d['author_mail_sent']))): ?><div class="mailopts"><h3 class="mo-h">Publication email options <small class="muted">(used when “Email the authors when this article is published” is ticked)</small></h3><?= mail_options_fields(null, []) ?></div><?php endif; ?>
<div class="grid3"><?php if ($canPub && (($d['status'] ?? '') !== 'published' || empty($d['author_mail_sent']))): ?><?= fld('Email the authors when this article is published', 'send_author_mail', ($d['status'] ?? '') !== 'published' ? 1 : 0, ['type' => 'checkbox', 'help' => 'A designed email with volume, issue, DOI, title and article ID goes to every author who has an email address. Needs working email (Email Settings).']) ?><?php endif; ?>
<?= fld('Order within issue', 'sort_order', $d['sort_order'] ?? 0, ['type' => 'number', 'help' => 'Lower numbers first; ties sorted by page.']) ?>
<?= fld('Internal slug (optional)', 'slug', $d['slug'] ?? '', ['help' => 'Not used in public links any more: articles open at /article/ID (e.g. /article/650) and the PDF at /article/ID/ID.pdf. Old slug links redirect to the ID link.']) ?>
<?php if (!$isEdit): ?><?= fld('Article ID', 'article_id', is_post() ? post('article_id') : (string)($hw['article'] + 1), ['type' => 'number', 'attrs' => 'min="1"', 'help' => 'Last used Article ID: ' . ($hw['article'] ?: '—') . '. The next free number is suggested automatically (checked against the database, certificate history and backups). You may change it; an ID that already exists is refused.']) ?><?php else: ?><div class="fg"><label>Article ID</label><input type="text" value="<?= (int)$id ?>" disabled></div><?php endif; ?></div>
</fieldset>

<fieldset><legend>DOI</legend>
<?= fld('DOI', 'doi', $d['doi'] ?? '', ['help' => 'e.g. ' . (setting('doi_prefix') ? doi_join('2026.01.001') : '10.1234/example.2026.01.001') . ' — manual entry is allowed. The DOI URL is generated automatically.']) ?>
<?php if (!empty($d['_olddoi'])): ?><?= fld('I confirm the DOI change/removal', 'confirm_doi_change', 0, ['type' => 'checkbox', 'help' => 'Existing DOIs are never replaced unless you tick this box.']) ?>
<?php else: ?><?= fld('Auto-generate a DOI after saving (uses the pattern from DOI Management)', 'auto_doi', 0, ['type' => 'checkbox']) ?><?php endif; ?>
</fieldset>

<fieldset><legend>PDF</legend>
<?php if (!empty($d['pdf_file'])): ?><p>Current PDF: <a href="<?= e(pdf_url(['id' => (int)$id, 'pdf_file' => $d['pdf_file'], 'pdf_galley_id' => $d['pdf_galley_id'] ?? null])) ?>" target="_blank" rel="noopener"><?= e(pdf_url(['id' => (int)$id, 'pdf_file' => $d['pdf_file'], 'pdf_galley_id' => $d['pdf_galley_id'] ?? null])) ?></a> <span class="muted small">(file: <?= e($d['pdf_file']) ?>)</span></p>
<?= fld('Remove current PDF', 'remove_pdf', 0, ['type' => 'checkbox']) ?><?php endif; ?>
<?= fld('PDF link number (optional)', 'pdf_galley_id', (!$isEdit && !is_post()) ? (string)($hw['pdf'] + 1) : ($d['pdf_galley_id'] ?? ''), ['type' => 'number', 'help' => 'Last used PDF link number: ' . ($hw['pdf'] ?: '—') . '; next free: ' . ($hw['pdf'] + 1) . '. Optional – clear it if not needed. Duplicates are refused. The number after the article ID in the PDF link, e.g. 563 gives /article/view/650/563.pdf. Leave blank to use the article ID (/article/view/650/650.pdf).']) ?>
<?= fld('Article ID code (taken from the PDF file name)', 'article_code', $d['article_code'] ?? '', ['help' => 'Filled automatically when you upload a PDF: the part of the file name before “_p_” (IJSSSR-0818_p_50-59.pdf → IJSSSR-0818). Used in the author email.']) ?>
<?= fld('Text shown for the PDF link on the website', 'pdf_label', $d['pdf_label'] ?? '', ['help' => 'Leave blank to show “PDF”. The file name is never shown; when a visitor downloads, the file is saved under the name it had when you uploaded it' . (!empty($d['pdf_original_name']) ? ' (' . $d['pdf_original_name'] . ')' : '') . '.']) ?>
<?= fld(!empty($d['pdf_file']) ? 'Replace PDF' : 'Upload PDF', 'pdf', '', ['type' => 'file', 'accept' => 'accept="application/pdf,.pdf"', 'help' => 'PDF only, max ' . (int)setting('max_pdf_mb', '20') . ' MB. The public link updates automatically.']) ?>
</fieldset>

<fieldset><legend>Publication certificate</legend>
<?php
$certJournals = journal_profiles(true); $certById = array_column($certJournals, null, 'id');
$curJid = (int)($d['cert_journal_id'] ?? 0);
if (!isset($certById[$curJid])) { $sp0 = site_profile(); $curJid = $sp0 ? (int)$sp0['id'] : 0; }
$curProf = $certById[$curJid] ?? null;
$certLatest = certificate_latest($curJid); $certRecent = rows('SELECT * FROM article_certificates WHERE journal_id = ? ORDER BY created_at DESC, id DESC LIMIT 5', [$curJid]);
$certUsed = [];
foreach ($certJournals as $cj) { $certUsed[$cj['id']] = ['no' => array_column(rows("SELECT certificate_no, article_id, article_title FROM article_certificates WHERE journal_id = ? AND certificate_no <> ''", [$cj['id']]), null, 'certificate_no'), 'pid' => array_column(rows("SELECT paper_id, article_id, article_title FROM article_certificates WHERE journal_id = ? AND paper_id <> ''", [$cj['id']]), null, 'paper_id')]; }
$genLink = certificate_generator_link(['certificate_no' => $d['certificate_no'] ?? '', 'paper_id' => $d['paper_id'] ?? '', 'cert_journal_id' => $curJid]);
$genPay = !empty($id) ? cert_payload_for_article_id((int)$id) : [];
?>
<div class="alert alert-info"><strong>Latest used in <?= e($curProf['short_name'] ?? 'this journal') ?>:</strong> <?php if ($certLatest): ?>Certificate No. <strong><?= e($certLatest['certificate_no'] ?: '—') ?></strong> &nbsp;|&nbsp; Unique Article ID <strong><?= e($certLatest['paper_id'] ?: '—') ?></strong> <span class="muted small">(<?= e($certLatest['article_title']) ?>, <?= e($certLatest['created_at']) ?>)</span><?php else: ?>none yet.<?php endif; ?>
<?php if ($certRecent): ?><div class="small" style="margin-top:6px">Previous entries: <?php foreach ($certRecent as $cr) echo '<br>' . e(($cr['certificate_no'] ?: '—') . '  /  ' . ($cr['paper_id'] ?: '—')) . ($cr['article_title'] !== '' ? ' — <a href="' . e($cr['article_url']) . '" target="_blank" rel="noopener">' . e($cr['article_title']) . '</a>' : ''); ?> <br><a href="<?= e(aurl('certificates', ['j' => $curJid])) ?>">Full history →</a></div><?php endif; ?></div>
<?= fld('Journal (decides the certificate generator and the numbering)', 'cert_journal_id', (string)$curJid, ['type' => 'select', 'options' => array_column($certJournals, 'name', 'id'), 'help' => 'Each journal has its own certificate numbers; the generator selected for this journal is used. Save the article after changing it.']) ?>
<div class="grid3"><?= fld('Certificate No.', 'certificate_no', $d['certificate_no'] ?? '', ['attrs' => 'maxlength="80" autocomplete="off" placeholder="' . e($curProf['cert_no_example'] ?? '') . '"', 'help' => 'Enter separately for each article. ' . cert_format_help($curProf, 'no')]) ?>
<?= fld('Unique Article ID (Paper ID)', 'paper_id', $d['paper_id'] ?? '', ['attrs' => 'maxlength="80" autocomplete="off" placeholder="' . e($curProf['paper_id_example'] ?? '') . '"', 'help' => 'Left empty, the Article ID code above is used when it has the journal format. ' . cert_format_help($curProf, 'pid')]) ?></div>
<div id="certWarn" class="alert alert-danger" style="display:none"></div>
<p class="small muted">QR link = this article’s published URL (automatic). Generator for <?= e($curProf['short_name'] ?? 'this journal') ?>: <?= $genLink !== '' ? '<a href="' . e($genLink) . '" target="_blank" rel="noopener">open it with these numbers</a>' : '<strong>not selected</strong> (Certificate Settings)' ?>. The generator fills in the article details by itself once the Certificate No. is typed.</p>
<?php if ($genPay): ?><details class="small"><summary>Details the generator receives for this article</summary><div>Title: <?= e($genPay['title']) ?><br>Authors: <?= e(implode(', ', $genPay['authors'])) ?><br>Affiliations: <?= e(implode(' | ', $genPay['affiliations'])) ?><br>Volume <?= e($genPay['volume'] ?: '—') ?>, Issue <?= e($genPay['issue'] ?: '—') ?>, <?= e($genPay['quarter']) ?> <?= e($genPay['year']) ?>, publication date <?= e($genPay['date'] ?: '—') ?><br>QR link: <?= e($genPay['qrLink']) ?></div></details><?php endif; ?>
<script>(function(){var u=<?= json_encode($certUsed, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,me=<?= (int)($id ?? 0) ?>,w=document.getElementById('certWarn'),js=document.getElementById('f_cert_journal_id');function chk(){var m=[],j=js?js.value:'<?= (int)$curJid ?>',uj=u[j]||{no:{},pid:{}};[['certificate_no','no','Certificate No.'],['paper_id','pid','Unique Article ID']].forEach(function(f){var i=document.getElementById('f_'+f[0]);if(!i)return;var v=i.value.trim().toUpperCase(),h=uj[f[1]][v];if(v&&h&&parseInt(h.article_id||0)!==me&&h.article_id)m.push(f[2]+' “'+v+'” is already used in this journal for: '+h.article_title)});w.style.display=m.length?'block':'none';w.textContent=m.join('  |  ')}['f_certificate_no','f_paper_id','f_cert_journal_id'].forEach(function(n){var i=document.getElementById(n);if(i)i.addEventListener('input',chk)});chk()})();</script>
</fieldset>

<fieldset><legend>References</legend>
<div id="refs" data-next="<?= count($refs) + 1000 ?>"><?php foreach ($refs as $i => $r) echo ref_row($i, $r); ?></div>
<button type="button" class="btn btn-light" id="addRef">+ Add reference</button>
<template id="ref-tpl"><?= ref_row('__i__') ?></template>
<?= fld('…or paste several references (one per line) to append them', 'refs_bulk', '', ['type' => 'textarea', 'rows' => 3, 'help' => 'A DOI link at the end of a reference (https://doi.org/10… or doi:10…) is detected automatically and shown as a clickable DOI.']) ?>
</fieldset>

<?php if ($ro): ?></fieldset><?php endif; ?>
<p class="sticky-actions"><?php if (!$ro): ?><button class="btn" type="submit"><?= $isEd ? 'Save as draft' : 'Save article' ?></button><?php endif; ?> <a class="btn btn-light" href="<?= e(aurl('articles')) ?>">Cancel</a>
<?php if ($isEdit): ?> <a class="btn btn-light" target="_blank" rel="noopener" href="<?= e(article_prefix() ? url(article_prefix() . '/view/' . (int)$id) . '?preview=1' : '#') ?>">Preview ↗</a><?php endif; ?></p>
</form>
<?php if ($canPub && $isEdit && ($d['status'] ?? '') === 'published'): ?><p><a class="btn btn-light" href="<?= e(aurl('articles', ['a' => 'maildlg', 'id' => $id, 'back' => aurl('articles', ['a' => 'edit', 'id' => $id])])) ?>">✉ Send publication email… (choose recipients and attachment)</a> <span class="small muted"><?= !empty($d['author_mail_sent']) ? 'Last sent: ' . e($d['author_mail_sent']) : 'Not sent yet' ?></span></p><?php endif; ?>
<?php admin_footer(); exit;
}

// ---------- List ----------
$qs = trim((string)($_GET['q'] ?? '')); $st = (string)($_GET['status'] ?? ''); $iss = (int)($_GET['issue'] ?? 0);
$where = ['1=1']; $params = [];
if ($qs !== '') { $where[] = '(a.title LIKE ? OR a.doi LIKE ? OR EXISTS (SELECT 1 FROM article_authors x WHERE x.article_id = a.id AND x.full_name LIKE ?))'; $like = '%' . $qs . '%'; array_push($params, $like, $like, $like); }
if (in_array($st, ['draft', 'published', 'unpublished'], true)) { $where[] = 'a.status = ?'; $params[] = $st; }
if ($iss) { $where[] = 'a.issue_id = ?'; $params[] = $iss; }
$W = implode(' AND ', $where);
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
$total = (int)val("SELECT COUNT(*) FROM articles a WHERE $W", $params);
$list = rows(ARTICLE_SELECT . "WHERE $W ORDER BY a.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$list = attach_authors($list);
admin_header('Articles', 'articles');
?>
<?php if (!$isEd): ?><p><a class="btn" href="<?= e(aurl('articles', ['a' => 'new'])) ?>">+ Add article</a></p><?php endif; ?>
<form method="get" class="filters"><input type="hidden" name="m" value="articles">
<input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search title, author, DOI">
<select name="status"><option value="">All statuses</option><?php foreach (['draft', 'published', 'unpublished'] as $s) echo '<option value="' . $s . '"' . ($st === $s ? ' selected' : '') . '>' . ucfirst($s) . '</option>'; ?></select>
<select name="issue"><option value="0">All issues</option><?php foreach (issue_options(false) as $k => $v) echo '<option value="' . (int)$k . '"' . ($iss === (int)$k ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select>
<button class="btn btn-light" type="submit">Filter</button></form>
<table class="tbl"><tr><th>Title / authors</th><th>Issue</th><th>DOI</th><th>PDF</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($list as $a): $back = $_SERVER['REQUEST_URI']; ?>
<tr><td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><strong><?= e($a['title']) ?></strong></a><div class="muted small"><?= e(authors_line($a['authors'])) ?></div></td>
<td><?= $a['issue_id'] ? e('Vol. ' . $a['i_volume'] . ' No. ' . $a['i_number']) : '—' ?></td>
<td class="small"><?= e($a['doi'] ?: '—') ?></td><td><?= $a['pdf_file'] ? '<a target="_blank" rel="noopener" href="' . e(pdf_url($a)) . '">PDF</a>' : '—' ?></td>
<td><span class="st st-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= $isEd ? 'Open' : 'Edit' ?></a>
<a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="<?= e(url(article_prefix() . '/view/' . (int)$a['id']) . '?preview=1') ?>">Preview</a>
<?php if ($canPub): ?><?= $a['status'] === 'published' ? confirm_form(aurl('articles', ['a' => 'toggle', 'id' => $a['id']]), ['back' => $back], 'Unpublish', 'Unpublish this article?', 'btn-sm btn-light') : '<a class="btn btn-sm btn-light" href="' . e(aurl('articles', ['a' => 'publishdlg', 'id' => $a['id'], 'back' => $back])) . '">Publish…</a>' ?>
<?= confirm_form(aurl('articles', ['a' => 'delete', 'id' => $a['id']]), ['back' => aurl('articles')], 'Delete', 'Permanently delete this article and its PDF?') ?><?php endif; ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="6" class="muted">No articles found.</td></tr>'; ?></table>
<?= pager($total, $per, $page, ['m' => 'articles', 'q' => $qs, 'status' => $st, 'issue' => $iss]) ?>
<?php admin_footer();
