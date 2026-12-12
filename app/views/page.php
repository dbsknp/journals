<?php if (!empty($preview)): ?><div class="alert alert-warning">Preview mode – this page is not published.</div><?php endif; ?>
<article class="prose-page">
  <h1><?= e($p['title']) ?></h1>
  <div class="prose"><?= clean_html((string)$p['content']) ?></div>
</article>
