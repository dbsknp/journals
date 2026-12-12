<?php if (!$issue): ?>
  <h1>Current Issue</h1><p class="muted">No issue has been published yet.</p>
<?php else: ?>
<article class="issue-page">
  <p class="eyebrow"><?= e(setting('journal_name')) ?><?= !empty($isCurrent) ? ' · <span class="badge">Current Issue</span>' : '' ?></p>
  <div class="issue-head">
    <?= issue_cover($issue) ?>
    <div>
      <h1>Volume <?= e($issue['volume']) ?>, Issue <?= e($issue['issue_number']) ?><?= !empty($issue['is_special']) ? ' <span class="badge-special">Special Issue</span>' : '' ?></h1>
      <?php if ($issue['title']): ?><p class="issue-title"><?= e($issue['title']) ?></p><?php endif; ?>
      <?php if ($issue['description']): ?><p><?= nl2br(e($issue['description'])) ?></p><?php endif; ?>
      <?php if ($issue['summary']): ?><p><?= nl2br(e($issue['summary'])) ?></p><?php endif; ?>
    </div>
  </div>
  <?php if (trim((string)$issue['editorial_note']) !== ''): ?>
    <section class="card"><h2>Editorial Note</h2><div class="prose"><?= clean_html($issue['editorial_note']) ?></div></section>
  <?php endif; ?>
  <section class="card">
    <?php render_toc($arts); ?></section>
</article>
<?php endif; ?>
