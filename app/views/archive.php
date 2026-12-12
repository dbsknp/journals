<h1>Archive</h1>
<?php if ($cur): ?><p>Looking for the latest articles? See the <a href="<?= e(issue_url($cur)) ?>">current issue: <?= e(issue_label($cur)) ?></a>.</p><?php endif; ?>
<?php if (!$byVol): ?><p class="muted">No past issues yet.</p><?php endif; ?>
<?php foreach ($byVol as $vol => $list): ?>
  <section class="card"><h2>Volume <?= e($vol) ?></h2>
    <ul class="links links-2col">
    <?php foreach ($list as $i): ?>
      <li><a href="<?= e(issue_url($i)) ?>">Issue <?= e($i['issue_number']) ?><?= $i['title'] ? ': ' . e($i['title']) : '' ?></a><?= !empty($i['is_special']) ? ' <span class="badge-special">Special</span>' : '' ?></li>
    <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
