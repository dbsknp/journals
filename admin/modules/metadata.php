<?php
$act = $_GET['a'] ?? 'list';
if ($act === 'preview') {
    $a = article_by_slug((string)val('SELECT slug FROM articles WHERE id = ?', [(int)($_GET['id'] ?? 0)]), true);
    if (!$a) { flash('Article not found.', 'danger'); redirect(aurl('metadata')); }
    admin_header('Metadata preview', 'metadata'); ?>
<p class="muted">These tags are generated on the server and printed in the &lt;head&gt; of the public article page (Highwire/Google Scholar, Dublin Core, Open Graph, JSON-LD).</p>
<pre class="code"><?= e(article_meta_tags($a)) ?></pre>
<p><a class="btn btn-light" href="<?= e(aurl('metadata')) ?>">Back</a> <a class="btn" href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>">Edit article</a></p>
<?php admin_footer(); exit; }
$list = attach_authors(rows(ARTICLE_SELECT . 'ORDER BY a.id DESC LIMIT 300'));
$readyN = 0; $pubN = 0;
foreach ($list as $a) { if ($a['status'] === 'published') { $pubN++; if (count($a['authors']) && article_pubdate($a) !== '' && !empty($a['pdf_file']) && trim((string)$a['abstract']) !== '') $readyN++; } }
admin_header('Metadata Management', 'metadata'); ?>
<div class="card-a"><h2>Google Scholar status</h2>
<p><strong><?= $readyN ?></strong> of <strong><?= $pubN ?></strong> published articles have everything Google Scholar needs (author, date, abstract, PDF). Every article page automatically prints these tags in the HTML source: <code>citation_title, citation_author</code> (one per author)<code>, citation_publication_date, citation_journal_title, citation_volume, citation_issue, citation_firstpage, citation_lastpage, citation_doi, citation_pdf_url, citation_abstract_html_url, citation_language, citation_keywords</code>, plus Dublin Core and Schema.org.</p>
<ol class="small"><li>Click <strong>Tags</strong> on any article below to see the exact tags, or open the article page and press Ctrl+U to see them in the HTML source.</li>
<li>Submit <a href="<?= e(url('sitemap.xml')) ?>" target="_blank" rel="noopener">sitemap.xml</a> in Google Search Console.</li>
<li>Google Scholar needs the PDF on the same domain (yes: <code>/uploads/articles/…pdf</code>), the title as the page heading and authors visible on the page. Indexing normally takes several weeks after Google has crawled your articles; there is no submission form.</li>
<li>Keep the journal's <a href="<?= e(url('archives')) ?>" target="_blank" rel="noopener">Archives</a> page crawlable: it lists every issue, which lists every article.</li></ol></div>
<p class="muted">Completeness check of the metadata used for Google Scholar and Crossref. ✔ = present, ✘ = missing. Click an article to fix gaps.</p>
<table class="tbl"><tr><th>Article</th><th>Authors</th><th>Abstract</th><th>Keywords</th><th>Pages</th><th>Pub. date</th><th>Issue</th><th>DOI</th><th>PDF</th><th>Scholar</th><th></th></tr>
<?php foreach ($list as $a):
    $c = [count($a['authors']) > 0, trim((string)$a['abstract']) !== '', $a['keywords'] !== null && $a['keywords'] !== '', (string)$a['page_start'] !== '', article_pubdate($a) !== '', article_has_issue($a), !empty($a['doi']), !empty($a['pdf_file'])]; ?>
<tr><td><a href="<?= e(aurl('articles', ['a' => 'edit', 'id' => $a['id']])) ?>"><?= e(excerpt($a['title'], 70)) ?></a> <span class="st st-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td>
<?php foreach ($c as $ok) echo '<td class="' . ($ok ? 'ok' : 'bad') . '">' . ($ok ? '✔' : '✘') . '</td>'; $sch = $a['status'] === 'published' && $c[0] && $c[1] && $c[4] && $c[7]; ?>
<td class="<?= $sch ? 'ok' : 'bad' ?>"><?= $sch ? 'Ready' : 'Incomplete' ?></td>
<td class="nowrap"><a class="btn btn-sm btn-light" href="<?= e(aurl('metadata', ['a' => 'preview', 'id' => $a['id']])) ?>">Tags</a> <?php if ($a['status'] === 'published'): ?><a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="<?= e(article_url($a)) ?>">Open page</a><?php endif; ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="11" class="muted">No articles.</td></tr>'; ?></table>
<?php admin_footer();
