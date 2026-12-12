<?php
// Peer review pages for external reviewers (secure token links): accept / decline confirmation, Reviewer Desk, plain messages.
$__recs = review_recs(); $__rat = review_ratings(); $__crit = review_criteria();
?>
<?php if ($mode === 'message'): ?>
<section class="card rv-box"><h1><?= e($msgTitle) ?></h1><p><?= e($msg) ?></p><p><a class="btn btn-light" href="<?= e(url('')) ?>">Back to the journal website</a></p></section>

<?php elseif ($mode === 'respond'): ?>
<section class="card rv-box"><h1>Invitation to review a manuscript</h1>
<p>Dear <?= e($a['reviewer_name']) ?>, you have been invited to review a manuscript for <strong><?= e(setting('journal_name')) ?></strong>.</p>
<dl class="rv-dl"><dt>Manuscript title</dt><dd><strong><?= e($a['s_title']) ?></strong></dd><dt>Manuscript ID</dt><dd><?= e($a['s_ref']) ?></dd><dt>Subject area</dt><dd><?= e(trim((string)$a['s_keywords']) !== '' ? $a['s_keywords'] : 'See the abstract') ?></dd>
<dt>Invitation date</dt><dd><?= e(review_date($a['invited_at'])) ?></dd><dt>Expected review deadline</dt><dd><?= e(review_date($a['due_date'])) ?></dd></dl>
<h2>Abstract</h2><div class="rv-abs"><?= nl2br(e((string)$a['s_abstract'])) ?></div>
<h2>Review guidelines</h2><?= review_guidelines_html(true) ?>
<?php if ($open): ?>
<h2>Your answer</h2>
<p>The manuscript PDF is <strong>not</strong> attached to the invitation. If you accept, it is sent to <strong><?= e($a['reviewer_email']) ?></strong> immediately in a second email.</p>
<form method="post" action="<?= e(url('review/respond')) ?>" class="cform sform"><input type="hidden" name="t" value="<?= e($t) ?>">
<div class="sf-f sf-full"><label for="rv-reason">Reason for declining <span class="hint">(optional, only if you decline)</span></label><textarea id="rv-reason" name="reason" rows="3" maxlength="1500"></textarea></div>
<p class="rv-actions"><button class="btn rv-accept" type="submit" name="decision" value="accept"<?= $pre === 'accept' ? ' autofocus' : '' ?>>Accept Review</button> <button class="btn btn-light" type="submit" name="decision" value="decline"<?= $pre === 'decline' ? ' autofocus' : '' ?>>Decline Review</button></p></form>
<?php else: ?>
<div class="alert alert-info"><?php
if ($a['status'] === 'accepted' || $a['status'] === 'submitted') echo 'You have already accepted this invitation. The manuscript was sent to your email address; please use the Reviewer Desk link in that email.';
elseif ($a['status'] === 'declined') echo 'You have already declined this invitation. If you changed your mind, please contact the editorial office.';
else echo 'This manuscript is no longer open for review invitations.'; ?></div>
<?php endif; ?></section>

<?php elseif ($mode === 'desk'): ?>
<section class="card rv-box"><h1>Reviewer Desk</h1>
<?php if ($okMsg !== ''): ?><div class="alert alert-success"><?= e($okMsg) ?></div><?php endif; ?>
<?php if ($errMsg !== ''): ?><div class="alert alert-danger"><?= e($errMsg) ?></div><?php endif; ?>
<dl class="rv-dl"><dt>Reviewer</dt><dd><?= e($a['reviewer_name']) ?></dd><dt>Manuscript title</dt><dd><strong><?= e($a['s_title']) ?></strong></dd><dt>Manuscript ID</dt><dd><?= e($a['s_ref']) ?></dd><dt>Subject area</dt><dd><?= e(trim((string)$a['s_keywords']) !== '' ? $a['s_keywords'] : 'See the abstract') ?></dd>
<dt>Review deadline</dt><dd><?= e(review_date($a['due_date'])) ?></dd><dt>Status</dt><dd><?= review_badge($a) ?></dd></dl>
<p><a class="btn" href="<?= e(url('review/pdf') . '?t=' . rawurlencode($t)) ?>">Download the manuscript (PDF)</a></p>
<h2>Abstract</h2><div class="rv-abs"><?= nl2br(e((string)$a['s_abstract'])) ?></div>
<h2>Review guidelines</h2><?= review_guidelines_html(true) ?>
<?php if ($a['status'] === 'submitted' && $rep): ?>
<h2>Your submitted review</h2>
<div class="alert alert-success">Submitted on <?= e(review_date($rep['submitted_at'])) ?>. Final recommendation: <strong><?= e($__recs[$rep['recommendation']] ?? $rep['recommendation']) ?></strong></div>
<?php foreach (['major_comments' => 'Major comments', 'minor_comments' => 'Minor comments', 'suggestions' => 'Suggestions for improvement', 'confidential_comments' => 'Confidential comments to the editor'] as $__k => $__l): if (trim((string)$rep[$__k]) === '') continue; ?>
<h3><?= e($__l) ?></h3><div class="rv-abs"><?= nl2br(e((string)$rep[$__k])) ?></div><?php endforeach; ?>
<?php else: ?>
<h2>Your review</h2>
<form method="post" action="<?= e(url('review/desk')) ?>" class="cform sform" onsubmit="return confirm('Submit your review? You cannot change it afterwards.')"><input type="hidden" name="t" value="<?= e($t) ?>">
<h3>Evaluation (optional ratings)</h3>
<table class="rv-rate"><?php foreach ($__crit as $__i => $__c): ?><tr><td><?= ($__i + 1) ?>. <?= e($__c[0]) ?></td><td><select name="rating[<?= (int)$__i ?>]" aria-label="<?= e($__c[0]) ?>"><option value="">—</option><?php foreach ($__rat as $__rk => $__rl): ?><option value="<?= e($__rk) ?>"<?= (($old['rating'][$__i] ?? '') === $__rk) ? ' selected' : '' ?>><?= e($__rl) ?></option><?php endforeach; ?></select></td></tr><?php endforeach; ?></table>
<div class="sf-f sf-full"><label for="rv-major">Major comments</label><textarea id="rv-major" name="major_comments" rows="6" maxlength="30000"><?= e((string)($old['major_comments'] ?? '')) ?></textarea></div>
<div class="sf-f sf-full"><label for="rv-minor">Minor comments</label><textarea id="rv-minor" name="minor_comments" rows="5" maxlength="30000"><?= e((string)($old['minor_comments'] ?? '')) ?></textarea></div>
<div class="sf-f sf-full"><label for="rv-sug">Suggestions for improvement</label><textarea id="rv-sug" name="suggestions" rows="4" maxlength="30000"><?= e((string)($old['suggestions'] ?? '')) ?></textarea></div>
<div class="sf-f sf-full"><label for="rv-conf">Confidential comments to the editor <span class="hint">(never shown to the authors)</span></label><textarea id="rv-conf" name="confidential_comments" rows="4" maxlength="30000"><?= e((string)($old['confidential_comments'] ?? '')) ?></textarea></div>
<fieldset class="rv-rec"><legend>Final recommendation</legend><?php foreach ($__recs as $__rk => $__rl): ?><label class="chkl"><input type="radio" name="recommendation" value="<?= e($__rk) ?>" required<?= (($old['recommendation'] ?? '') === $__rk) ? ' checked' : '' ?>> <?= e($__rl) ?></label><?php endforeach; ?></fieldset>
<p><button class="btn" type="submit">Submit review</button></p></form>
<?php endif; ?></section>
<?php endif; ?>
