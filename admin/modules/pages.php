<?php
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if (is_post() && $act === 'delete') {
    csrf_verify(); q('DELETE FROM pages WHERE id = ?', [$id]); q("DELETE FROM menus WHERE link_type = 'page' AND link_value NOT IN (SELECT slug FROM pages)");
    flash('Page deleted.'); redirect(aurl('pages'));
}
$errors = []; $d = null;
if (is_post() && in_array($act, ['new', 'edit'], true)) {
    csrf_verify();
    $old = $act === 'edit' ? row('SELECT * FROM pages WHERE id = ?', [$id]) : null;
    $d = ['title' => post('title'), 'slug' => slugify(post('slug') ?: post('title'), 100), 'content' => clean_html((string)($_POST['content'] ?? '')), 'seo_title' => post('seo_title'), 'meta_description' => post('meta_description'), 'status' => post('status') === 'draft' ? 'draft' : 'published'];
    if ($d['title'] === '') $errors[] = 'Title is required.';
    if (in_array($d['slug'], reserved_slugs(), true)) $errors[] = 'The slug “' . $d['slug'] . '” is reserved by the system. Choose another.';
    if (!$errors && val('SELECT COUNT(*) FROM pages WHERE slug = ? AND id <> ?', [$d['slug'], $old ? $old['id'] : 0]) > 0) $errors[] = 'Another page already uses this slug.';
    if (!$errors) {
        if ($old) {
            q('UPDATE pages SET slug=?, title=?, content=?, seo_title=?, meta_description=?, status=?, updated_at=NOW() WHERE id=?', [$d['slug'], $d['title'], $d['content'], $d['seo_title'] ?: null, $d['meta_description'] ?: null, $d['status'], $old['id']]);
            if ($old['slug'] !== $d['slug']) q("UPDATE menus SET link_value = ? WHERE link_type = 'page' AND link_value = ?", [$d['slug'], $old['slug']]);
            $pid = (int)$old['id'];
        } else {
            q('INSERT INTO pages (slug, title, content, seo_title, meta_description, status) VALUES (?,?,?,?,?,?)', [$d['slug'], $d['title'], $d['content'], $d['seo_title'] ?: null, $d['meta_description'] ?: null, $d['status']]);
            $pid = last_id();
        }
        log_activity('page_save', $d['slug']); flash('Page saved.'); redirect(aurl('pages', ['a' => 'edit', 'id' => $pid]));
    }
}
if ($act === 'new' || $act === 'edit') {
    if ($d === null) {
        if ($act === 'edit') { $d = row('SELECT * FROM pages WHERE id = ?', [$id]); if (!$d) redirect(aurl('pages')); }
        else $d = ['title' => '', 'slug' => '', 'content' => '', 'seo_title' => '', 'meta_description' => '', 'status' => 'published'];
    }
    admin_header($act === 'edit' ? 'Edit page' : 'New page', 'pages');
    foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" class="form" action="<?= e(aurl('pages', $act === 'edit' ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'])) ?>"><?= csrf_field() ?>
<div class="grid2"><?= fld('Page title', 'title', $d['title'], ['required' => 1]) ?><?= fld('Page slug', 'slug', $d['slug'], ['help' => 'URL: ' . url('your-slug') . ' (blank = from title)']) ?></div>
<?= fld('Page content', 'content', $d['content'], ['type' => 'html', 'rows' => 16]) ?>
<div class="grid2"><?= fld('SEO title', 'seo_title', $d['seo_title'] ?? '') ?><?= fld('Status', 'status', $d['status'], ['type' => 'select', 'options' => ['published' => 'Published', 'draft' => 'Draft']]) ?></div>
<?= fld('Meta description', 'meta_description', $d['meta_description'] ?? '', ['type' => 'textarea', 'rows' => 2]) ?>
<p><button class="btn" type="submit">Save page</button> <a class="btn btn-light" href="<?= e(aurl('pages')) ?>">Cancel</a>
<?php if ($act === 'edit'): ?><a class="btn btn-light" target="_blank" rel="noopener" href="<?= e(url($d['slug']) . '?preview=1') ?>">Preview ↗</a><?php endif; ?></p></form>
<?php admin_footer(); exit; }
$list = rows('SELECT id, slug, title, status, updated_at FROM pages ORDER BY title');
admin_header('Static Pages', 'pages'); ?>
<p><a class="btn" href="<?= e(aurl('pages', ['a' => 'new'])) ?>">+ New page</a></p>
<table class="tbl"><tr><th>Title</th><th>URL</th><th>Status</th><th>Updated</th><th></th></tr>
<?php foreach ($list as $p): ?><tr><td><a href="<?= e(aurl('pages', ['a' => 'edit', 'id' => $p['id']])) ?>"><?= e($p['title']) ?></a></td><td class="small">/<?= e($p['slug']) ?></td><td><span class="st st-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td><td class="small"><?= e(substr($p['updated_at'], 0, 10)) ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('pages', ['a' => 'edit', 'id' => $p['id']])) ?>">Edit</a> <a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="<?= e(url($p['slug']) . '?preview=1') ?>">View</a> <?= confirm_form(aurl('pages', ['a' => 'delete', 'id' => $p['id']]), [], 'Delete', 'Delete this page? Menu links to it will be removed.') ?></td></tr>
<?php endforeach; ?></table>
<p class="small muted">Built-in pages <code>/contact</code> and <code>/submit-your-article</code> are edited under Journal Settings → Submission &amp; Contact.</p>
<?php admin_footer();
