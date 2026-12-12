<h1><?= e($label) ?></h1>
<?php if (!empty($applyLinks[$type])): $__l = $applyLinks[$type]; ?><p class="apply-links"><a class="btn btn-accent" href="<?= e($__l['url']) ?>"><?= e($__l['label']) ?></a></p><?php endif; ?>
<?php if (!$groups): ?><p class="muted">Members will be listed here soon.</p><?php endif; ?>
<?php foreach ($groups as $section => $list): ?>
  <section class="board-section">
    <?php if ($section !== ''): ?><h2><?= e($section) ?></h2><?php endif; ?>
    <div class="board-grid">
    <?php foreach ($list as $m): ?>
      <article class="member">
        <?php $ini = mb_strtoupper(mb_substr(preg_replace('/^(dr|prof)\.?\s+/i', '', $m['full_name']), 0, 1)); ?>
        <?php if ($m['photo']): ?><img class="member-photo" src="<?= e(upload_url($m['photo'])) ?>" alt="<?= e($m['full_name']) ?>" data-initial="<?= e($ini) ?>" loading="lazy">
        <?php else: ?><div class="member-photo member-initial" aria-hidden="true"><?= e($ini) ?></div><?php endif; ?>
        <div class="member-body">
          <h3><?= $m['profile_url'] ? '<a href="' . e($m['profile_url']) . '" rel="noopener" target="_blank">' . e($m['full_name']) . '</a>' : e($m['full_name']) ?></h3>
          <?php if ($m['designation']): ?><div class="member-role"><?= e($m['designation']) ?></div><?php endif; ?>
          <?php $aff = implode(', ', array_filter([$m['department'], $m['institution'], $m['country']], 'nonempty')); if ($aff): ?><div class="member-aff"><?= e($aff) ?></div><?php endif; ?>
          <?php if ($m['orcid']): ?><div class="member-aff"><a href="https://orcid.org/<?= e($m['orcid']) ?>" rel="noopener" target="_blank">ORCID: <?= e($m['orcid']) ?></a></div><?php endif; ?>
          <?php if ($m['show_email'] && $m['email']): ?><div class="member-aff"><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></div><?php endif; ?>
          <?php if ($m['bio']): ?><p class="member-bio"><?= nl2br(e($m['bio'])) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
