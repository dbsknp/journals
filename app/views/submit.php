<?php $se = setting('submission_email') ?: setting('journal_email'); $__mail = 'mailto:' . $se . '?subject=' . rawurlencode('Manuscript submission – ' . setting('journal_name')); ?>
<h1>Submit Your Article</h1>
<div class="card highlight">
<p>You can submit your manuscript online using the form below, or send it by email to:</p>
<p class="big"><a href="<?= e($__mail) ?>"><?= e($se) ?></a></p>
<p><a class="btn" href="<?= e($__mail) ?>">Email your manuscript</a><?php foreach (download_links() as $__d): ?> <a class="btn btn-light" href="<?= e($__d[1]) ?>" download>Download <?= e($__d[0]) ?></a><?php endforeach; ?></p>
</div>
<section class="card">
<div class="prose"><?= clean_html(setting('submission_guidelines')) ?></div>
<p>See also the <a href="<?= e(url('author-guidelines')) ?>">Author Guidelines</a>.</p>
</section>
<?php if (!empty($formEnabled)): $__ts = time(); ?>
<section class="card" id="form"><h2>Submit your manuscript online</h2>
<?php if (!empty($formSent)): ?><div class="alert alert-success"><strong>Thank you!</strong> Your manuscript has been submitted. A confirmation email has been sent to the address you gave. If you do not see it within a few minutes, please check your spam folder.</div><?php endif; ?>
<?php foreach ($formErrors as $__e): ?><div class="alert alert-danger"><?= e($__e) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" action="<?= e(url('submit-your-article')) ?>#form" class="cform sform">
<div class="sf-grid">
<div class="sf-f"><label for="sub-name">Corresponding author – full name</label><input type="text" id="sub-name" name="author_name" value="<?= e($formOld['author_name']) ?>" required maxlength="150" autocomplete="name"></div>
<div class="sf-f"><label for="sub-email">Corresponding author – email address <span class="hint">(the confirmation and the decision are sent here)</span></label><input type="email" id="sub-email" name="email" value="<?= e($formOld['email']) ?>" required maxlength="190" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false"></div>
<div class="sf-f"><label for="sub-country">Country <span class="hint">(start typing to search the list)</span></label><input type="text" id="sub-country" name="country" value="<?= e($formOld['country']) ?>" required maxlength="120" list="country-list" autocomplete="off"></div>
<div class="sf-f"><label for="sub-inst">Institution / affiliation</label><input type="text" id="sub-inst" name="institution" value="<?= e($formOld['institution']) ?>" required maxlength="255" autocomplete="organization"></div>
<div class="sf-f"><label for="sub-title">Article title</label><input type="text" id="sub-title" name="title" value="<?= e($formOld['title']) ?>" required maxlength="500"></div>
<div class="sf-f"><label for="sub-kw">Keywords <span class="hint">(separate with commas)</span></label><input type="text" id="sub-kw" name="keywords" value="<?= e($formOld['keywords']) ?>" required maxlength="400"></div>
<div class="sf-f sf-full"><label for="sub-abs">Abstract</label><textarea id="sub-abs" name="abstract" rows="4" required minlength="50" maxlength="4000"><?= e($formOld['abstract']) ?></textarea></div>
<div class="sf-f sf-full"><label for="sub-file">Manuscript file <span class="hint">(Word .doc/.docx, LaTeX .tex, ZIP .zip or PDF .pdf – up to <?= e($maxMb) ?> MB)</span></label><input type="file" id="sub-file" name="manuscript" required accept=".doc,.docx,.tex,.zip,.pdf"></div>
</div>
<?= country_datalist() ?>
<div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<input type="hidden" name="ts" value="<?= (int)$__ts ?>"><input type="hidden" name="tk" value="<?= e(form_token($__ts)) ?>">
<p><button class="btn" type="submit">Submit article</button> <span class="muted small">Large files may take a minute to upload. Please do not close the page.</span></p>
</form></section>
<?php endif; ?>
