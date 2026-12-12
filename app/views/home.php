<?php render_marquee(); ?>
<?= journal_hero_html() ?>
<?php $__tier = name_tier(setting('journal_name')); ?>
<section class="intro intro-t-<?= e($__tier) ?><?= intro_autofit() ? ' intro-fit' : '' ?><?= intro_align() === 'center' ? ' intro-center' : '' ?>">
  <h1><?= e(setting('journal_name')) ?></h1>
  <p><?= nl2br(e(setting('journal_description'))) ?></p>
  <p><a class="btn btn-accent" href="<?= e(url('submit-your-article')) ?>">Submit Your Article</a> <a class="btn btn-light" href="<?= e(url('archives')) ?>">Browse Archive</a></p>
</section>
<?php render_highlights(); ?>
<div class="cols">
  <div class="col-main">
    <section class="card">
      <h2>Current Issue</h2>
      <?php if ($cur): ?>
        <div class="issue-head">
          <?= issue_cover($cur) ?>
          <div>
            <h3><a href="<?= e(issue_url($cur)) ?>"><?= e(issue_label($cur)) ?></a></h3>
            <?php if ($cur['title']): ?><p class="issue-title"><?= e($cur['title']) ?></p><?php endif; ?>
            <?php if ($cur['description']): ?><p><?= nl2br(e($cur['description'])) ?></p><?php endif; ?>
          </div>
        </div>
        <?php render_toc($arts); ?>
        <p><a href="<?= e(issue_url($cur)) ?>">View full issue &rarr;</a></p>
      <?php else: ?><p class="muted">No issue has been published yet.</p><?php endif; ?>
    </section>
    <?php if ($recent): ?>
    <section class="card">
      <h2>Recently Published Articles</h2>
      <?php render_toc($recent); ?>
    </section>
    <?php endif; ?>
  </div>
  <aside class="col-side">
    <?php render_info_cards('home'); ?>
    <section class="card">
      <h2>Announcements</h2>
      <?php if ($ann): foreach ($ann as $n): ?>
        <div class="ann"><strong><?= e($n['title']) ?></strong><div class="muted small"><?= e(fmt_date($n['published_at'])) ?></div><?php if ($n['body']): ?><p><?= nl2br(e($n['body'])) ?></p><?php endif; ?></div>
      <?php endforeach; else: ?><p class="muted">No announcements.</p><?php endif; ?>
    </section>
    <section class="card">
      <h2>Journal Information</h2>
      <dl class="info">
        <?php if (setting('issn_print')): ?><dt>Print ISSN</dt><dd><?= e(setting('issn_print')) ?></dd><?php endif; ?>
        <?php if (setting('issn_online')): ?><dt>Online ISSN</dt><dd><?= e(setting('issn_online')) ?></dd><?php endif; ?>
        <?php if (setting('publication_frequency')): ?><dt>Frequency</dt><dd><?= e(setting('publication_frequency')) ?></dd><?php endif; ?>
        <?php if (setting('doi_prefix')): ?><dt>DOI prefix</dt><dd><?= e(setting('doi_prefix')) ?></dd><?php endif; ?>
      </dl>
    </section>
    <?php render_indexing(); ?>
    <section class="card">
      <h2>Important Links</h2>
      <ul class="links">
        <li><a href="<?= e(url('author-guidelines')) ?>">Author Guidelines</a></li>
        <li><a href="<?= e(url('peer-review-policy')) ?>">Peer Review Policy</a></li>
        <li><a href="<?= e(url('publication-ethics')) ?>">Publication Ethics</a></li>
        <li><a href="<?= e(url('submit-your-article')) ?>">Submit Your Article</a></li>
        <?php if (apc_enabled()): ?><li><a href="<?= e(url('apc-payment')) ?>">APC Payment</a></li><?php endif; ?>
        <li><a href="<?= e(url('contact')) ?>">Contact Us</a></li>
        <?php foreach (app_form_links() as $__l): ?><li><a href="<?= e($__l['url']) ?>"><?= e($__l['label']) ?></a></li><?php endforeach; ?>
        <?php foreach (download_links() as $d): ?><li class="dl"><a href="<?= e($d[1]) ?>" download><?= e($d[0]) ?></a></li><?php endforeach; ?>
      </ul>
    </section>
  </aside>
</div>
