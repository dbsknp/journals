<?php $inIssue = article_has_issue($a); $doiu = article_doi_url($a); ?>
<?php if (!empty($preview)): ?><div class="alert alert-warning">Preview mode – this article is not published (status: <?= e($a['status']) ?>).</div><?php endif; ?>
<article class="article" itemscope itemtype="https://schema.org/ScholarlyArticle">
  <h1 itemprop="headline"><?= e($a['title']) ?></h1>
  <?php if ($a['subtitle']): ?><p class="subtitle"><?= e($a['subtitle']) ?></p><?php endif; ?>

  <?php $__al = author_layout(); ?>
  <?php if ($__al === 'numbered'):
      $__affs = []; $__nums = [];
      foreach ($a['authors'] as $n => $au) { $__k = author_affiliation($au); if ($__k !== '') { if (!isset($__affs[$__k])) $__affs[$__k] = ['n' => count($__affs) + 1, 'au' => $au]; $__nums[$n] = $__affs[$__k]['n']; } }
  ?>
  <div class="authors authors-numbered">
    <p class="au-line"><?php foreach ($a['authors'] as $n => $au): ?><span class="au-one"><strong><?= e($au['full_name']) ?></strong><?php if (isset($__nums[$n])): ?><sup><?= (int)$__nums[$n] ?></sup><?php endif; ?><?= $au['is_corresponding'] ? '<sup title="Corresponding author">*</sup>' : '' ?><?php if ($au['orcid']): ?> <a class="orcid" href="https://orcid.org/<?= e($au['orcid']) ?>" rel="noopener" title="ORCID iD">ORCID: <?= e($au['orcid']) ?></a><?php endif; ?></span><?php endforeach; ?></p>
    <?php if ($__affs): ?><ol class="aff-list"><?php foreach ($__affs as $__k => $__v): ?><li class="aff"><?= e($__k) ?><?= ror_link($__v['au']) ?></li><?php endforeach; ?></ol><?php endif; ?>
  </div>
  <?php else: ?>
  <ul class="authors authors-<?= e($__al) ?>">
  <?php foreach ($a['authors'] as $n => $au): ?>
    <li><div class="au-name"><strong><?= e($au['full_name']) ?></strong><?= $au['is_corresponding'] ? ' <sup title="Corresponding author">*</sup>' : '' ?>
      <?php if ($au['orcid']): ?> <a class="orcid" href="https://orcid.org/<?= e($au['orcid']) ?>" rel="noopener" title="ORCID iD">ORCID: <?= e($au['orcid']) ?></a><?php endif; ?></div>
      <?php if (author_affiliation($au)): ?><div class="aff"><?= e(author_affiliation($au)) ?><?= ror_link($au) ?></div><?php endif; ?>
    </li>
  <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php foreach ($a['authors'] as $au) if ($au['is_corresponding']): ?>
    <p class="corr"><sup>*</sup> Corresponding author: <?= e($au['full_name']) ?><?php if ($au['email']): ?> (<a href="mailto:<?= e($au['email']) ?>"><?= e($au['email']) ?></a>)<?php endif; ?></p>
  <?php endif; ?>

  <?php if ($doiu): ?><p class="doi-line"><span>DOI:</span> <a href="<?= e($doiu) ?>" rel="noopener"><?= e($doiu) ?></a></p><?php endif; ?>
  <div class="actions">
    <?= pdf_link($a, 'btn') ?>
    
  </div>

  <div class="cols">
    <div class="col-main">
      <?php if ($a['abstract']): ?><section><h2>Abstract</h2><div class="prose"><?= nl2br(e($a['abstract'])) ?></div></section><?php endif; ?>
      <?php if (keyword_list($a['keywords'])): ?><section><h2>Keywords</h2><p><?php foreach (keyword_list($a['keywords']) as $k) echo '<span class="tag">' . e($k) . '</span> '; ?></p></section><?php endif; ?>
      <section><h2>How to cite</h2><p class="cite" id="cite"><?= e(citation_text($a)) ?></p><p><a class="btn btn-sm btn-light" href="<?= e(article_url($a) . '/cite.bib') ?>" rel="nofollow">Download BibTeX</a></p></section>
      <?php if ($a['references']): $__rn = refs_initial(); $__rt = count($a['references']); $__collapse = $__rn > 0 && $__rt > $__rn; ?>
      <section class="refs-section"><h2>References</h2><ol class="refs<?= $__collapse ? ' refs-collapsed' : '' ?>" id="refs-list">
        <?php foreach ($a['references'] as $__i => $r): [$rt, $rd] = ref_parts((string)$r['ref_text'], $r['ref_doi']); ?><li<?= ($__collapse && $__i >= $__rn) ? ' class="ref-extra"' : '' ?>><?= e($rt) ?><?php if ($rd && doi_valid($rd)): ?> <a href="<?= e(doi_link($rd)) ?>" rel="noopener"><?= e(doi_link($rd)) ?></a><?php endif; ?></li><?php endforeach; ?>
      </ol>
      <?php if ($__collapse): ?><p class="refs-more"><button type="button" class="btn btn-sm btn-light" id="refs-toggle" aria-expanded="false" aria-controls="refs-list" data-more="Show More" data-less="Show Less">Show More</button></p><noscript><style>.refs-collapsed .ref-extra{display:list-item}.refs-more{display:none}</style></noscript><?php endif; ?></section>
      <?php endif; ?>
    </div>
    <aside class="col-side">
      <?php render_info_cards('article'); ?>
      <section class="card"><h2>Article details</h2><dl class="info">
        <?php if ($inIssue): ?><dt>Issue</dt><dd><a href="<?= e(url(issue_prefix() . '/view/' . (int)$a['issue_id'])) ?>">Volume <?= e($a['i_volume']) ?>, Issue <?= e($a['i_number']) ?> (<?= e($a['i_year']) ?>)</a></dd><?php endif; ?>
        <?php if (pages_label($a)): ?><dt>Pages</dt><dd><?= e(pages_label($a)) ?></dd><?php endif; ?>
        <?php if ($a['doi']): ?><dt>DOI</dt><dd><a href="<?= e($doiu) ?>" rel="noopener"><?= e($doiu) ?></a></dd><?php endif; ?>
        <?php if (article_pubdate($a)): ?><dt>Published</dt><dd><?= e(fmt_date(article_pubdate($a))) ?></dd><?php endif; ?>
        <?php if ($a['acceptance_date']): ?><dt>Accepted</dt><dd><?= e(fmt_date($a['acceptance_date'])) ?></dd><?php endif; ?>
        <?php if (setting('license_name')): ?><dt>License</dt><dd><?= e(setting('license_name')) ?></dd><?php endif; ?>
      </dl></section>
      <?php render_indexing(); ?>
    </aside>
  </div>
</article>
