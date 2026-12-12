<?php
$__st = $pay['status']; $__lab = apc_statuses()[$__st] ?? $__st;
$__cls = ['paid' => 'alert-success', 'pending' => 'alert-info', 'failed' => 'alert-danger', 'refunded' => 'alert-info'][$__st] ?? 'alert-info';
$__utrWait = $pay['method'] === 'upi' && $__st === 'pending';
?>
<h1>APC payment <?= $__st === 'paid' ? 'confirmation' : 'status' ?></h1>
<div class="alert <?= e($__cls) ?>"><strong><?php
if ($__st === 'paid') echo 'Payment successful. Thank you!';
elseif ($__utrWait) echo !empty($pay['upi_utr']) ? 'Your UPI reference has been received and is waiting for verification by the editorial office.' : 'Your UPI payment is not submitted yet. Please pay and submit the UTR / reference number.';
elseif ($__st === 'pending') echo 'Your payment is being processed. This page shows the final result once the payment provider confirms it; you will also receive an email.';
elseif ($__st === 'failed') echo 'The payment was not completed. No successful payment is recorded.';
else echo 'This payment has been refunded.';
?></strong></div>
<section class="card"><h2>Payment details</h2>
<dl class="apc-dl">
<dt>Payment reference</dt><dd><strong><?= e($pay['ref_code']) ?></strong></dd>
<dt>Status</dt><dd><strong><?= e($__lab) ?></strong></dd>
<dt>Manuscript ID</dt><dd><?= e($pay['manuscript_id']) ?></dd>
<dt>Article title</dt><dd><?= e($pay['article_title']) ?></dd>
<dt>Author</dt><dd><?= e($pay['author_name']) ?> (<?= e($pay['author_email']) ?>)</dd>
<dt>Amount</dt><dd><?= e(apc_money($pay['amount'], $pay['currency'])) ?></dd>
<dt>Payment method</dt><dd><?= e(apc_method_labels()[$pay['method']] ?? $pay['method']) ?></dd>
<dt>Transaction ID</dt><dd><?= e($pay['gateway_txn_id'] ?: ($pay['upi_utr'] ? 'UPI ' . $pay['upi_utr'] : '—')) ?></dd>
<dt>Date</dt><dd><?= e($pay['paid_at'] ?: $pay['created_at']) ?></dd>
</dl>
<?php if ($__st === 'pending' && $pay['method'] !== 'upi'): ?><p><a class="btn btn-light" href="">Refresh status</a></p><?php endif; ?>
<?php if ($__st === 'paid'): ?><p class="small muted">A confirmation email has been sent to the author and to the journal office. Please keep this reference for your records.</p><?php endif; ?>
<p><a class="btn" href="<?= e(url('')) ?>">Back to the journal home</a> <a class="btn btn-light" href="<?= e(apc_sub_url('status')) ?>">Check another payment</a></p>
</section>
