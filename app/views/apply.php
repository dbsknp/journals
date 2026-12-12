<?php $__ts = time(); ?>
<h1><?= e($f['label']) ?></h1>
<div class="card highlight"><div class="prose"><?= clean_html($intro) ?></div></div>
<section class="card" id="form"><h2><?= e($f['label']) ?> – application form</h2>
<?php if (!empty($formSent)): ?><div class="alert alert-success"><strong>Thank you!</strong> Your application has been received. A confirmation email has been sent to the address you gave. If you do not see it within a few minutes, please check your spam folder.</div><?php endif; ?>
<?php foreach ($formErrors as $__e): ?><div class="alert alert-danger"><?= e($__e) ?></div><?php endforeach; ?>
<form method="post" action="<?= e(url($f['slug'])) ?>#form" class="cform sform">
<div class="sf-grid">
<div class="sf-f"><label for="ap-name">Full name</label><input type="text" id="ap-name" name="full_name" value="<?= e($formOld['full_name']) ?>" required maxlength="150" autocomplete="name"></div>
<div class="sf-f"><label for="ap-email">Email address <span class="hint">(the confirmation and our reply are sent here)</span></label><input type="email" id="ap-email" name="email" value="<?= e($formOld['email']) ?>" required maxlength="190" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false"></div>
<div class="sf-f"><label for="ap-phone">Phone / WhatsApp <span class="hint">(optional)</span></label><input type="text" id="ap-phone" name="phone" value="<?= e($formOld['phone']) ?>" maxlength="40" autocomplete="tel"></div>
<div class="sf-f"><label for="sub-country">Country <span class="hint">(start typing to search the list)</span></label><input type="text" id="sub-country" name="country" value="<?= e($formOld['country']) ?>" required maxlength="120" list="country-list" autocomplete="country-name"></div>
<div class="sf-f"><label for="ap-inst">Institution / affiliation</label><input type="text" id="ap-inst" name="institution" value="<?= e($formOld['institution']) ?>" required maxlength="255" autocomplete="organization"></div>
<div class="sf-f"><label for="ap-dept">Department <span class="hint">(optional)</span></label><input type="text" id="ap-dept" name="department" value="<?= e($formOld['department']) ?>" maxlength="190"></div>
<div class="sf-f"><label for="ap-desig">Designation</label><input type="text" id="ap-desig" name="designation" value="<?= e($formOld['designation']) ?>" required maxlength="190" autocomplete="organization-title"></div>
<div class="sf-f"><label for="ap-qual">Highest qualification</label><input type="text" id="ap-qual" name="qualification" value="<?= e($formOld['qualification']) ?>" required maxlength="255"></div>
<div class="sf-f sf-full"><label for="ap-exp">Areas of expertise <span class="hint">(separate with commas)</span></label><input type="text" id="ap-exp" name="expertise" value="<?= e($formOld['expertise']) ?>" required maxlength="500"></div>
<div class="sf-f"><label for="ap-orcid">ORCID iD <span class="hint">(optional, e.g. 0000-0002-1825-0097)</span></label><input type="text" id="ap-orcid" name="orcid" value="<?= e($formOld['orcid']) ?>" maxlength="40" autocomplete="off"></div>
<div class="sf-f"><label for="ap-url">Profile link <span class="hint">(Google Scholar, institution page, LinkedIn – optional)</span></label><input type="text" id="ap-url" name="profile_url" value="<?= e($formOld['profile_url']) ?>" maxlength="255" inputmode="url" autocapitalize="off" spellcheck="false"></div>
<div class="sf-f sf-full"><label for="ap-msg">Why would you like to join? <span class="hint">(your experience, publications, journals you have worked with)</span></label><textarea id="ap-msg" name="message" rows="5" required minlength="20" maxlength="3000"><?= e($formOld['message']) ?></textarea></div>
<div class="sf-f sf-full"><label class="chkl"><input type="checkbox" name="confirm" value="1"<?= !empty($_POST['confirm']) ? ' checked' : '' ?>> I confirm that the information given above is correct.</label></div>
</div>
<?= country_datalist() ?>
<div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<input type="hidden" name="ts" value="<?= (int)$__ts ?>"><input type="hidden" name="tk" value="<?= e(form_token($__ts)) ?>">
<p><button class="btn" type="submit"><?= e($f['button']) ?></button></p>
</form></section>
