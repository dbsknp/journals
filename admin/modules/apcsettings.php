<?php
// APC payment settings. Secrets are stored encrypted, never shown again and never sent to the browser.
require_role('admin');
ensure_apc_schema();
$errors = [];
$secrets = ['apc_paypal_secret' => 'PayPal secret', 'apc_razorpay_key_secret' => 'Razorpay Key Secret', 'apc_razorpay_webhook_secret' => 'Razorpay webhook secret'];

if (is_post()) {
    csrf_verify();
    $act = post('act');
    if ($act === 'save') {
        $set = [];
        $set['apc_enabled'] = isset($_POST['apc_enabled']) ? '1' : '0';
        $set['apc_amount_editable'] = isset($_POST['apc_amount_editable']) ? '1' : '0';
        $ne = post('apc_notify_email');
        if ($ne !== '' && !filter_var($ne, FILTER_VALIDATE_EMAIL)) $errors[] = 'The notification email is not valid.';
        $set['apc_notify_email'] = $ne;
        $set['apc_intro'] = clean_html((string)($_POST['apc_intro'] ?? ''));
        foreach (['paypal', 'razorpay', 'upi'] as $m) {
            $set["apc_{$m}_enabled"] = isset($_POST["apc_{$m}_enabled"]) ? '1' : '0';
            $a = str_replace(',', '', post("apc_{$m}_amount"));
            if ($a !== '' && (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $a))) $errors[] = ucfirst($m) . ': the amount must be a number such as 100 or 49.50.';
            $set["apc_{$m}_amount"] = $a === '' ? '0' : $a;
            if ($m !== 'upi') {
                $c = strtoupper(post("apc_{$m}_currency"));
                if (!in_array($c, apc_currencies(), true)) { $errors[] = ucfirst($m) . ': choose a currency.'; $c = $m === 'paypal' ? 'USD' : 'INR'; }
                $set["apc_{$m}_currency"] = $c;
            }
        }
        $mode = post('apc_paypal_mode'); $set['apc_paypal_mode'] = $mode === 'live' ? 'live' : 'sandbox';
        $set['apc_paypal_client_id'] = mb_substr(post('apc_paypal_client_id'), 0, 200);
        $set['apc_razorpay_key_id'] = mb_substr(post('apc_razorpay_key_id'), 0, 100);
        if ($set['apc_razorpay_key_id'] !== '' && !preg_match('/^rzp_(test|live)_[A-Za-z0-9]+$/', $set['apc_razorpay_key_id'])) $errors[] = 'Razorpay Key ID must look like rzp_test_xxxxxxxx or rzp_live_xxxxxxxx.';
        $upi = post('apc_upi_id'); $set['apc_upi_id'] = $upi;
        if ($upi !== '' && !apc_upi_valid($upi)) $errors[] = 'UPI ID must look like name@bank.';
        if ($set['apc_upi_enabled'] === '1' && $upi === '') $errors[] = 'Enter your UPI ID to enable Direct UPI.';
        $set['apc_upi_payee'] = mb_substr(post('apc_upi_payee'), 0, 60);
        foreach ($secrets as $k => $lab) {
            $v = trim((string)($_POST[$k] ?? ''));
            if (!empty($_POST['clear_' . $k])) $set[$k] = '';
            elseif ($v !== '') { if (strlen($v) > 300) $errors[] = $lab . ' is too long.'; else $set[$k] = apc_enc($v); }
        }
        if (!$errors) {
            foreach ($set as $k => $v) save_setting($k, $v);
            log_activity('settings_save', 'APC payment settings');
            $warn = [];
            foreach (['paypal', 'razorpay', 'upi'] as $m) { if ($set["apc_{$m}_enabled"] === '1' && !apc_method_ready($m)) $warn[] = apc_method_labels()[$m]; }
            flash('APC payment settings saved.' . ($warn ? ' Not shown to visitors yet (credentials or amount missing): ' . implode(', ', $warn) . '.' : ''), $warn ? 'warning' : 'success');
            redirect(aurl('apcsettings'));
        }
    }
    if ($act === 'test_paypal') {
        $err = null; $t = apc_paypal_token($err);
        flash($t ? 'PayPal credentials are valid (' . apc_paypal_base() . ').' : 'PayPal test failed: ' . $err, $t ? 'success' : 'danger'); redirect(aurl('apcsettings'));
    }
    if ($act === 'test_razorpay') {
        $r = apc_rzp_call('GET', '/orders?count=1', null, $code);
        flash($code === 200 ? 'Razorpay keys are valid.' : ($code === 401 ? 'Razorpay rejected the Key ID / Secret (HTTP 401).' : 'Razorpay test failed (HTTP ' . $code . '). Check the keys and that this server can reach api.razorpay.com.'), $code === 200 ? 'success' : 'danger'); redirect(aurl('apcsettings'));
    }
}

$cur = array_combine(apc_currencies(), apc_currencies());
$has = function (string $k) { return apc_secret($k) !== ''; };
$secField = function (string $k, string $label) use ($has) {
    return '<div class="fg"><label for="f_' . e($k) . '">' . e($label) . '</label><input type="password" id="f_' . e($k) . '" name="' . e($k) . '" value="" autocomplete="new-password" placeholder="' . ($has($k) ? '•••••••• saved – leave empty to keep' : 'not set') . '">'
        . ($has($k) ? '<label class="chk"><input type="checkbox" name="clear_' . e($k) . '" value="1"> remove the saved value</label>' : '') . '<small class="help">Stored encrypted. It is never displayed again and never sent to visitors.</small></div>';
};
admin_header('APC Payment Settings', 'apcsettings');
foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>';
$vv = function (string $k, string $d = '') { return setting($k, $d); };
?>
<p class="muted">Configure how authors pay the Article Processing Charge. Public page: <a href="<?= e(apc_page_url()) ?>" target="_blank" rel="noopener"><?= e(apc_page_url()) ?></a>. A method appears for visitors only when it is switched on <strong>and</strong> its credentials and amount are complete. Payments are managed in <a href="<?= e(aurl('apc')) ?>">APC Payments</a>.</p>
<form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="act" value="save">
<fieldset><legend>General</legend>
<?= fld('Show the APC payment page to visitors (and in the menu)', 'apc_enabled', $vv('apc_enabled', '0'), ['type' => 'checkbox']) ?>
<?= fld('Let the author type the amount (the configured amount below is the minimum)', 'apc_amount_editable', $vv('apc_amount_editable', '0'), ['type' => 'checkbox']) ?>
<?= fld('Email that receives payment notifications (empty = journal email)', 'apc_notify_email', $vv('apc_notify_email'), ['type' => 'email']) ?>
<?= fld('Text above the payment form (HTML allowed, empty = default text)', 'apc_intro', $vv('apc_intro'), ['type' => 'textarea', 'rows' => 3]) ?>
</fieldset>

<fieldset><legend>PayPal</legend>
<?= fld('Enable PayPal', 'apc_paypal_enabled', $vv('apc_paypal_enabled', '0'), ['type' => 'checkbox']) ?>
<div class="grid2"><?= fld('Mode', 'apc_paypal_mode', $vv('apc_paypal_mode', 'sandbox'), ['type' => 'select', 'options' => ['sandbox' => 'Sandbox (testing – no real money)', 'live' => 'Live (real payments)']]) ?>
<?= fld('Client ID', 'apc_paypal_client_id', $vv('apc_paypal_client_id'), ['attrs' => 'autocomplete="off"', 'help' => 'From developer.paypal.com → Apps & Credentials (use the matching Sandbox or Live app).']) ?></div>
<div class="grid2"><?= $secField('apc_paypal_secret', 'Client Secret') ?><div class="grid2"><?= fld('APC amount', 'apc_paypal_amount', $vv('apc_paypal_amount', '0')) ?><?= fld('Currency', 'apc_paypal_currency', strtoupper($vv('apc_paypal_currency', 'USD')), ['type' => 'select', 'options' => $cur]) ?></div></div>
</fieldset>

<fieldset><legend>Razorpay</legend>
<?= fld('Enable Razorpay', 'apc_razorpay_enabled', $vv('apc_razorpay_enabled', '0'), ['type' => 'checkbox']) ?>
<div class="grid2"><?= fld('Key ID', 'apc_razorpay_key_id', $vv('apc_razorpay_key_id'), ['attrs' => 'autocomplete="off"', 'help' => 'rzp_test_… for test mode, rzp_live_… for real payments (Razorpay Dashboard → Account & Settings → API Keys).']) ?><?= $secField('apc_razorpay_key_secret', 'Key Secret') ?></div>
<div class="grid2"><?= $secField('apc_razorpay_webhook_secret', 'Webhook secret') ?><div class="grid2"><?= fld('APC amount', 'apc_razorpay_amount', $vv('apc_razorpay_amount', '0')) ?><?= fld('Currency', 'apc_razorpay_currency', strtoupper($vv('apc_razorpay_currency', 'INR')), ['type' => 'select', 'options' => $cur]) ?></div></div>
<div class="alert alert-info small"><strong>Razorpay webhook:</strong> in Razorpay Dashboard → Webhooks add the URL <code><?= e(apc_sub_url('razorpay-webhook')) ?></code>, choose a secret (enter the same secret above) and enable the events <code>payment.captured</code>, <code>order.paid</code>, <code>payment.failed</code> and <code>refund.processed</code>. The return address after payment (<code><?= e(apc_sub_url('razorpay-callback')) ?></code>) is sent automatically with each payment. The methods shown in the payment window (UPI, cards, net banking, wallets…) are the ones enabled in your Razorpay account.</div>
</fieldset>

<fieldset><legend>Direct UPI</legend>
<?= fld('Enable Direct UPI (INR only)', 'apc_upi_enabled', $vv('apc_upi_enabled', '0'), ['type' => 'checkbox']) ?>
<div class="grid3"><?= fld('Your UPI ID', 'apc_upi_id', $vv('apc_upi_id'), ['attrs' => 'autocomplete="off" placeholder="name@bank"', 'help' => 'Shown to authors and used in the QR code and payment link.']) ?>
<?= fld('Payee name shown in the UPI app', 'apc_upi_payee', $vv('apc_upi_payee'), ['help' => 'Empty = journal name.']) ?><?= fld('APC amount (INR)', 'apc_upi_amount', $vv('apc_upi_amount', '0')) ?></div>
<p class="small muted">UPI payments are never verified automatically: the author submits the UTR / reference and you verify it in APC Payments after checking your bank or UPI app.</p>
</fieldset>
<button class="btn" type="submit">Save settings</button></form>

<form method="post" class="form" style="margin-top:14px"><?= csrf_field() ?><fieldset><legend>Test the saved credentials (no money is moved)</legend>
<button class="btn btn-light" type="submit" name="act" value="test_paypal">Test PayPal sign-in</button> <button class="btn btn-light" type="submit" name="act" value="test_razorpay">Test Razorpay keys</button>
<p class="small muted">Save first, then test. In Sandbox / test mode you can pay with PayPal sandbox accounts and Razorpay test cards before going live.</p></fieldset></form>
<?php admin_footer();
