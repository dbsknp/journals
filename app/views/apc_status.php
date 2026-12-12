<h1>Check APC payment status</h1>
<section class="card"><p>Enter the manuscript ID and the email address used for the payment.</p>
<?php if ($msg !== ''): ?><div class="alert alert-danger"><?= e($msg) ?></div><?php endif; ?>
<form method="post" action="<?= e(apc_sub_url('status')) ?>" class="cform sform"><?= csrf_field() ?>
<div class="sf-grid"><div class="sf-f"><label for="st-ms">Manuscript / Article ID</label><input type="text" id="st-ms" name="manuscript_id" value="<?= e((string)($_POST['manuscript_id'] ?? '')) ?>" required maxlength="60"></div>
<div class="sf-f"><label for="st-em">Email address</label><input type="email" id="st-em" name="author_email" value="<?= e((string)($_POST['author_email'] ?? '')) ?>" required maxlength="190"></div></div>
<p><button class="btn" type="submit">Check status</button></p></form>
<?php if (!empty($found)): ?><table class="tbl"><tr><th>Reference</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr>
<?php foreach ($found as $__r): ?><tr><td><?= e($__r['ref_code']) ?></td><td><?= e(apc_money($__r['amount'], $__r['currency'])) ?></td><td><?= e(apc_method_labels()[$__r['method']] ?? $__r['method']) ?></td>
<td><strong><?= e(apc_statuses()[$__r['status']] ?? $__r['status']) ?></strong><?= ($__r['method'] === 'upi' && $__r['status'] === 'pending' && $__r['upi_utr']) ? '<br><small>awaiting verification</small>' : '' ?></td><td><?= e($__r['paid_at'] ?: $__r['created_at']) ?></td></tr><?php endforeach; ?></table><?php endif; ?>
<p><a href="<?= e(apc_page_url()) ?>">← Back to the APC payment page</a></p></section>
