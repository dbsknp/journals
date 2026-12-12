<?php
$act = $_GET['a'] ?? 'list';
$name = (string)($_GET['name'] ?? '');
if (is_post() && $act === 'edit') {
    csrf_verify();
    $orig = post('orig_name'); $new = post('full_name');
    $email = post('email'); $orcid = normalize_orcid(post('orcid')); $ror = normalize_ror(post('ror'));
    if ($new === '') flash('Name cannot be empty.', 'danger');
    elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) flash('Invalid email.', 'danger');
    elseif ($orcid !== '' && !valid_orcid($orcid)) flash('Invalid ORCID.', 'danger');
    elseif ($ror !== '' && !valid_ror($ror)) flash('Invalid ROR (like https://ror.org/05gq02987).', 'danger');
    else {
        $n = q('UPDATE article_authors SET full_name=?, department=?, institution=?, city=?, country=?, ror_id=?, email=?, orcid=? WHERE full_name = ?',
            [$new, post('department') ?: null, post('institution') ?: null, post('city') ?: null, post('country') ?: null, $ror ?: null, $email ?: null, $orcid ?: null, $orig])->rowCount();
        log_activity('author_update', $orig . ' (' . $n . ' records)');
        flash('Updated ' . $n . ' author record(s) across all articles.');
        redirect(aurl('authors', ['a' => 'edit', 'name' => $new]));
    }
}
if ($act === 'edit' && $name !== '') {
    $rec = row('SELECT * FROM article_authors WHERE full_name = ? ORDER BY id DESC LIMIT 1', [$name]);
    if (!$rec) { flash('Author not found.', 'danger'); redirect(aurl('authors')); }
    $arts = rows('SELECT a.id, a.title, a.status FROM article_authors x JOIN articles a ON a.id = x.article_id WHERE x.full_name = ? ORDER BY a.id DESC', [$name]);
    admin_header('Edit author', 'authors'); ?>
<p class="muted">Changes apply to this author in <strong>all</strong> <?= count($arts) ?> article(s) listed below.</p>
<form method="post" class="form" action="<?= e(aurl('authors', ['a' => 'edit', 'name' => $name])) ?>"><?= csrf_field() ?><input type="hidden" name="orig_name" value="<?= e($name) ?>">
<div class="grid3"><?= fld('Full name', 'full_name', $rec['full_name'], ['required' => 1]) ?><?= fld('Department', 'department', $rec['department']) ?><?= fld('Institution', 'institution', $rec['institution']) ?>
<?= fld('City', 'city', $rec['city']) ?><?= fld('Country (type to search)', 'country', $rec['country'], ['attrs' => 'list="country-list" autocomplete="off"']) ?><?= country_datalist() ?><?= fld('Email', 'email', $rec['email'], ['type' => 'email']) ?><?= fld('ORCID', 'orcid', $rec['orcid']) ?><?= fld('Institution ROR ID or link', 'ror', $rec['ror_id'] ?? '', ['help' => 'e.g. https://ror.org/05gq02987']) ?></div>
<p><button class="btn" type="submit">Save</button> <a class="btn btn-light" href="<?= e(aurl('authors')) ?>">Back</a></p></form>
<h2>Articles</h2><ul><?php foreach ($arts as $a) echo '<li><a href="' . e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) . '">' . e($a['title']) . '</a> <span class="st st-' . e($a['status']) . '">' . e($a['status']) . '</span></li>'; ?></ul>
<?php admin_footer(); exit; }
$qs = trim((string)($_GET['q'] ?? ''));
$list = rows('SELECT full_name, MAX(email) email, MAX(orcid) orcid, MAX(institution) institution, MAX(country) country, COUNT(DISTINCT article_id) n FROM article_authors WHERE full_name LIKE ? GROUP BY full_name ORDER BY full_name LIMIT 500', ['%' . $qs . '%']);
admin_header('Authors', 'authors'); ?>
<p class="muted">Authors are stored per article. This page groups identical names so you can correct details everywhere at once. Add authors from the article form.</p>
<form method="get" class="filters"><input type="hidden" name="m" value="authors"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search author"><button class="btn btn-light">Search</button></form>
<table class="tbl"><tr><th>Name</th><th>Institution</th><th>Country</th><th>Email</th><th>ORCID</th><th>Articles</th><th></th></tr>
<?php foreach ($list as $a): ?><tr><td><?= e($a['full_name']) ?></td><td><?= e($a['institution']) ?></td><td><?= e($a['country']) ?></td><td><?= e($a['email']) ?></td><td><?= e($a['orcid']) ?></td><td><?= (int)$a['n'] ?></td>
<td><a class="btn btn-sm btn-light" href="<?= e(aurl('authors', ['a' => 'edit', 'name' => $a['full_name']])) ?>">Edit</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="7" class="muted">No authors yet.</td></tr>'; ?></table>
<?php admin_footer();
