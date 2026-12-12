<h1>Contact Us</h1>
<div class="prose"><?= clean_html(setting('contact_intro')) ?></div>
<?php $__cl = contact_layout(); ?>
<div class="contact-layout contact-<?= e($__cl) ?><?= empty($formEnabled) ? ' contact-single' : '' ?>">
<section class="card contact-details" id="details" aria-labelledby="cd-h"><h2 id="cd-h">Journal Details</h2><dl class="info">
  <dt>Journal</dt><dd><?= e(setting('journal_name')) ?></dd>
  <?php if (setting('editor_in_chief')): ?><dt>Editor-in-Chief</dt><dd><?= e(setting('editor_in_chief')) ?></dd><?php endif; ?>
  <?php if (setting('journal_email')): ?><dt>Journal email</dt><dd><a href="mailto:<?= e(setting('journal_email')) ?>"><?= e(setting('journal_email')) ?></a></dd><?php endif; ?>
  <?php if (setting('submission_email')): ?><dt>Submission email</dt><dd><a href="mailto:<?= e(setting('submission_email')) ?>"><?= e(setting('submission_email')) ?></a></dd><?php endif; ?>
  <?php if (setting('publisher_name')): ?><dt>Publisher</dt><dd><?= e(setting('publisher_name')) ?></dd><?php endif; ?>
  <?php if (setting('publisher_phone')): ?><dt>Publisher phone</dt><dd><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', setting('publisher_phone'))) ?>"><?= e(setting('publisher_phone')) ?></a></dd><?php endif; ?>
  <?php if (setting('publisher_address')): ?><dt>Publisher address</dt><dd><?= nl2br(e(setting('publisher_address'))) ?></dd><?php endif; ?>
</dl>
<?php if (setting('support_contact_name') || setting('support_contact_phone') || setting('support_contact_email')): ?>
<h3 class="cd-sub">Support Contact</h3><dl class="info">
  <?php if (setting('support_contact_name')): ?><dt>Name</dt><dd><?= e(setting('support_contact_name')) ?></dd><?php endif; ?>
  <?php if (setting('support_contact_phone')): ?><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', setting('support_contact_phone'))) ?>"><?= e(setting('support_contact_phone')) ?></a></dd><?php endif; ?>
  <?php if (setting('support_contact_email')): ?><dt>Email</dt><dd><a href="mailto:<?= e(setting('support_contact_email')) ?>"><?= e(setting('support_contact_email')) ?></a></dd><?php endif; ?>
</dl>
<?php endif; ?></section>
<?php if (!empty($formEnabled)): $__ts = time(); ?>
<section class="card contact-message" id="message" aria-labelledby="cm-h"><h2 id="cm-h">Send Message</h2>
<?php if (!empty($formSent)): ?><div class="alert alert-success">Thank you! Your message has been sent. We will reply to your email address soon.</div><?php endif; ?>
<?php foreach ($formErrors as $__e): ?><div class="alert alert-danger"><?= e($__e) ?></div><?php endforeach; ?>
<form method="post" action="<?= e(url('contact')) ?>#message" class="cform">
  <label for="c-name">Your name</label>
  <input type="text" id="c-name" name="name" value="<?= e($formOld['name']) ?>" required maxlength="120" autocomplete="name">
  <label for="c-email">Your email address <span class="hint">(we reply to this address)</span></label>
  <input type="email" id="c-email" name="email" value="<?= e($formOld['email']) ?>" required maxlength="190" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false">
  <label for="contact-country">Country <span class="hint" id="country-hint">(filled automatically from your device settings – change it if it is wrong)</span></label>
  <input type="text" id="contact-country" name="country" value="<?= e($formOld['country']) ?>" maxlength="120" list="country-list" autocomplete="country-name">
  <?= country_datalist() ?>
  <label for="c-msg">Message</label>
  <textarea id="c-msg" name="message" rows="6" required minlength="10" maxlength="5000"><?= e($formOld['message']) ?></textarea>
  <div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
  <input type="hidden" name="ts" value="<?= (int)$__ts ?>"><input type="hidden" name="tk" value="<?= e(form_token($__ts)) ?>">
  <p><button class="btn" type="submit">Send message</button></p>
</form></section>
<?php endif; ?>
</div>
