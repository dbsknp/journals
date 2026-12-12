<?php
$s = [
    'Published articles' => (int)val("SELECT COUNT(*) FROM articles WHERE status='published'"),
    'Total issues' => (int)val('SELECT COUNT(*) FROM issues'),
    'Archived issues' => 0,
    'Total authors' => (int)val('SELECT COUNT(DISTINCT full_name) FROM article_authors'),
    'Articles with DOI' => (int)val("SELECT COUNT(*) FROM articles WHERE doi IS NOT NULL AND doi <> ''"),
];
$cur = get_current_issue();
$s['Archived issues'] = (int)val("SELECT COUNT(*) FROM issues WHERE status='published' AND id <> ?", [$cur ? $cur['id'] : 0]);
$recent = rows(ARTICLE_SELECT . 'ORDER BY a.id DESC LIMIT 8');
$warn = [];
if (!$cur) $warn[] = 'No published issue yet. Create one under Issues and tick “Set as Current Issue”.';
elseif (!val('SELECT COUNT(*) FROM issues WHERE is_current = 1')) $warn[] = 'No issue is explicitly marked current; the newest published issue is shown on the homepage.';
if (setting('doi_prefix') === '') $warn[] = 'DOI prefix is not set (DOI Management).';
if (setting('issn_online') === '' && setting('issn_print') === '') $warn[] = 'ISSN is not set (Journal Settings) – required for Crossref export.';
try { $um = (int)val('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0'); } catch (Throwable $e) { $um = 0; }
try { $ns = (int)val("SELECT COUNT(*) FROM submissions WHERE status = 'new'"); } catch (Throwable $e) { $ns = 0; }
if ($ns > 0) $warn[] = $ns . ' new manuscript submission(s) are waiting: Admin → Submissions.';
try { $na = (int)val('SELECT COUNT(*) FROM board_applications WHERE is_read = 0'); } catch (Throwable $e) { $na = 0; }
if ($na > 0) $warn[] = $na . ' new Editorial Board / Reviewer application(s): Admin → Board & Reviewer Applications.';
if ($um > 0) $warn[] = 'You have ' . $um . ' unread message(s) from the Contact page: Admin → Messages.';
if (is_dir(APP_ROOT . '/install')) $warn[] = 'The install/ folder still exists. It is locked, but you should delete it from your server.';
admin_header('Dashboard', 'dashboard');
foreach ($warn as $w) echo '<div class="alert alert-warning">' . e($w) . '</div>';
?>
<?= submission_toggle_box('dashboard') ?>
<?= application_toggle_box('editorial', 'dashboard') ?>
<?= application_toggle_box('reviewer', 'dashboard') ?>
<div class="stats">
<?php foreach ($s as $k => $v): ?><div class="stat"><b><?= $v ?></b><span><?= e($k) ?></span></div><?php endforeach; ?>
<div class="stat wide"><b><?= $cur ? e('Vol. ' . $cur['volume'] . ', No. ' . $cur['issue_number']) : '—' ?></b><span>Current issue<?= $cur ? ' (' . e($cur['pub_year']) . ')' : '' ?></span></div>
</div>
<p><a class="btn" href="<?= e(aurl('articles', ['a' => 'new'])) ?>">+ Add article</a> <a class="btn btn-light" href="<?= e(aurl('issues', ['a' => 'new'])) ?>">+ Add issue</a> <a class="btn btn-light" href="<?= e(aurl('crossref')) ?>">Export Crossref XML</a></p>
<h2>Recently added articles</h2>
<table class="tbl"><tr><th>Title</th><th>Issue</th><th>DOI</th><th>Status</th><th>Added</th></tr>
<?php foreach ($recent as $a): ?><tr><td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= e($a['title']) ?></a></td>
<td><?= $a['issue_id'] ? e('Vol. ' . $a['i_volume'] . ' No. ' . $a['i_number']) : '—' ?></td><td><?= e($a['doi'] ?: '—') ?></td>
<td><span class="st st-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td><td><?= e(substr($a['created_at'], 0, 10)) ?></td></tr>
<?php endforeach; if (!$recent) echo '<tr><td colspan="5" class="muted">No articles yet.</td></tr>'; ?></table>
<?php admin_footer();
