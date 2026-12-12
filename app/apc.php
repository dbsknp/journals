<?php
// Article Processing Charge (APC) payments, built natively into this journal system.
// Methods: PayPal (Orders API, server-side capture), Razorpay (server order, signature + API verification, webhook), direct UPI (admin verified).

// ---------- basic definitions ----------
function apc_statuses(): array { return ['pending' => 'Pending', 'paid' => 'Successful', 'failed' => 'Failed', 'refunded' => 'Refunded']; }
function apc_method_labels(): array { return ['paypal' => 'PayPal', 'razorpay' => 'Razorpay (UPI / Cards / Net Banking)', 'upi' => 'Direct UPI']; }
function apc_currencies(): array { return ['INR', 'USD', 'EUR', 'GBP', 'AUD', 'CAD', 'SGD']; }
function apc_enabled(): bool { return setting('apc_enabled', '0') === '1'; }
function apc_page_url(array $q = []): string { return url('apc-payment') . ($q ? '?' . http_build_query($q) : ''); }
function apc_sub_url(string $sub, array $q = []): string { return url('apc-payment/' . $sub) . ($q ? '?' . http_build_query($q) : ''); }
function apc_money($amount, string $cur): string { return $cur . ' ' . number_format((float)$amount, 2, '.', ','); }
function apc_minor($amount): int { return (int)round((float)$amount * 100); }
function apc_upi_valid(string $v): bool { return (bool)preg_match('/^[A-Za-z0-9._\-]{2,64}@[A-Za-z][A-Za-z0-9]{1,30}$/', $v); }

// ---------- secrets are stored encrypted (key file app/apc.key is created on first use and is never inside a database backup) ----------
function apc_key(): string {
    static $k = null;
    if ($k !== null) return $k;
    $f = APP_DIR . '/apc.key';
    if (is_file($f)) { $v = trim((string)@file_get_contents($f)); if (strlen($v) >= 32) return $k = hash('sha256', $v, true); }
    $v = bin2hex(random_bytes(32));
    if (@file_put_contents($f, $v) !== false) { @chmod($f, 0600); return $k = hash('sha256', $v, true); }
    return $k = hash('sha256', (string)cfg('db_name') . '|' . (string)cfg('db_pass') . '|apc', true);
}
function apc_enc(string $plain): string {
    if ($plain === '' || !function_exists('openssl_encrypt')) return $plain;
    $iv = random_bytes(16);
    $c = openssl_encrypt($plain, 'aes-256-cbc', apc_key(), OPENSSL_RAW_DATA, $iv);
    if ($c === false) return $plain;
    return 'enc1:' . base64_encode($iv . hash_hmac('sha256', $iv . $c, apc_key(), true) . $c);
}
function apc_dec(string $s): string {
    if (strpos($s, 'enc1:') !== 0) return $s;
    $raw = base64_decode(substr($s, 5), true);
    if ($raw === false || strlen($raw) < 49 || !function_exists('openssl_decrypt')) return '';
    $iv = substr($raw, 0, 16); $mac = substr($raw, 16, 32); $c = substr($raw, 48);
    if (!hash_equals(hash_hmac('sha256', $iv . $c, apc_key(), true), $mac)) return '';
    $p = openssl_decrypt($c, 'aes-256-cbc', apc_key(), OPENSSL_RAW_DATA, $iv);
    return $p === false ? '' : $p;
}
function apc_secret(string $key): string { return apc_dec(setting($key)); }

// ---------- schema ----------
function ensure_apc_schema(bool $force = false): void {
    static $done = false;
    if ($done) return;
    if (!$force && setting('apc_schema_v1') === '1') { $done = true; return; }
    $done = true;
    q("CREATE TABLE IF NOT EXISTS apc_payments (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      ref_code VARCHAR(30) NULL,
      access_token CHAR(32) NOT NULL,
      manuscript_id VARCHAR(60) NOT NULL,
      submission_id INT UNSIGNED NULL,
      article_id INT UNSIGNED NULL,
      article_title VARCHAR(500) NOT NULL DEFAULT '',
      author_name VARCHAR(150) NOT NULL,
      author_email VARCHAR(190) NOT NULL,
      amount DECIMAL(12,2) NOT NULL,
      currency CHAR(3) NOT NULL,
      method ENUM('paypal','razorpay','upi') NOT NULL,
      gateway_order_id VARCHAR(80) NULL,
      gateway_txn_id VARCHAR(120) NULL,
      upi_utr VARCHAR(40) NULL,
      status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
      paid_at DATETIME NULL,
      refunded_at DATETIME NULL,
      confirm_mail_sent DATETIME NULL,
      notify_mail_sent DATETIME NULL,
      admin_note TEXT NULL,
      ip VARCHAR(45) NULL,
      user_agent VARCHAR(255) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_apc_ref (ref_code), UNIQUE KEY uq_apc_txn (gateway_txn_id), UNIQUE KEY uq_apc_order (gateway_order_id), UNIQUE KEY uq_apc_utr (upi_utr),
      KEY idx_apc_ms (manuscript_id), KEY idx_apc_email (author_email), KEY idx_apc_status (status), KEY idx_apc_ip (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    q("CREATE TABLE IF NOT EXISTS apc_events (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      payment_id INT UNSIGNED NULL,
      event VARCHAR(60) NOT NULL,
      detail TEXT NULL,
      actor VARCHAR(60) NULL,
      event_key VARCHAR(100) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_apc_event (event_key), KEY idx_apc_ev_pay (payment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // navigation entry (hidden automatically while APC payments are switched off)
    try {
        if (!(int)val("SELECT COUNT(*) FROM menus WHERE link_value = 'apc-payment'")) {
            q("INSERT INTO menus (parent_id, label, link_type, link_value, sort_order, is_active, open_new) VALUES (NULL, 'APC Payment', 'path', 'apc-payment', ?, 1, 0)", [(int)val('SELECT COALESCE(MAX(sort_order),0) + 1 FROM menus')]);
        }
    } catch (Throwable $e) { error_log('apc menu: ' . $e->getMessage()); }
    save_setting('apc_schema_v1', '1');
}
function apc_ready(): bool { try { ensure_apc_schema(); return true; } catch (Throwable $e) { error_log('apc schema: ' . $e->getMessage()); return false; } }

// ---------- prices and available methods ----------
/** [amount, currency] configured for a method (amount 0 = not set). */
function apc_price(string $m): array {
    $cur = $m === 'upi' ? 'INR' : strtoupper(setting('apc_' . $m . '_currency', $m === 'paypal' ? 'USD' : 'INR'));
    if (!in_array($cur, apc_currencies(), true)) $cur = $m === 'paypal' ? 'USD' : 'INR';
    return [round((float)setting('apc_' . $m . '_amount', '0'), 2), $cur];
}
function apc_amount_editable(): bool { return setting('apc_amount_editable', '0') === '1'; }
function apc_method_ready(string $m): bool {
    if (setting('apc_' . $m . '_enabled', '0') !== '1') return false;
    [$amt] = apc_price($m);
    if ($amt <= 0 && !apc_amount_editable()) return false;
    if ($m === 'paypal') return trim(setting('apc_paypal_client_id')) !== '' && apc_secret('apc_paypal_secret') !== '';
    if ($m === 'razorpay') return trim(setting('apc_razorpay_key_id')) !== '' && apc_secret('apc_razorpay_key_secret') !== '';
    return apc_upi_valid(trim(setting('apc_upi_id')));
}
function apc_methods(): array { $o = []; foreach (array_keys(apc_method_labels()) as $m) { if (apc_method_ready($m)) $o[] = $m; } return $o; }

// ---------- HTTP (server side only; secrets never reach the browser) ----------
function apc_http(string $method, string $url, array $headers = [], ?string $body = null, ?int &$code = null): ?array {
    $code = 0; $resp = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); unset($ch);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body ?? '', 'timeout' => 25, 'ignore_errors' => true]]);
        $resp = @file_get_contents($url, false, $ctx);
        $hdr = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);   // PHP 8.4+ function, older PHP variable
        if (!empty($hdr[0]) && preg_match('~\s(\d{3})\s~', $hdr[0], $mm)) $code = (int)$mm[1];
    }
    if ($resp === false) return null;
    $j = json_decode((string)$resp, true);
    return is_array($j) ? $j : [];
}

// ---------- PayPal (Orders v2) ----------
function apc_paypal_base(): string { return setting('apc_paypal_mode', 'sandbox') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com'; }
function apc_paypal_token(?string &$err = null): ?string {
    static $tok = null;
    if ($tok) return $tok;
    $id = trim(setting('apc_paypal_client_id')); $sec = apc_secret('apc_paypal_secret');
    if ($id === '' || $sec === '') { $err = 'PayPal credentials are not configured.'; return null; }
    $r = apc_http('POST', apc_paypal_base() . '/v1/oauth2/token', ['Authorization: Basic ' . base64_encode($id . ':' . $sec), 'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], 'grant_type=client_credentials', $code);
    if (empty($r['access_token'])) { $err = 'PayPal sign-in failed (HTTP ' . $code . ')' . (!empty($r['error_description']) ? ': ' . $r['error_description'] : '') . '.'; return null; }
    return $tok = (string)$r['access_token'];
}
function apc_paypal_create_order(array $p, ?string &$err = null): ?string {
    $t = apc_paypal_token($err); if (!$t) return null;
    $body = json_encode(['intent' => 'CAPTURE', 'purchase_units' => [['reference_id' => $p['ref_code'], 'custom_id' => $p['ref_code'], 'description' => mb_substr('APC - ' . $p['manuscript_id'], 0, 120),
        'amount' => ['currency_code' => $p['currency'], 'value' => number_format((float)$p['amount'], 2, '.', '')]]],
        'application_context' => ['brand_name' => mb_substr(setting('journal_name', 'Journal'), 0, 120), 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW']]);
    $r = apc_http('POST', apc_paypal_base() . '/v2/checkout/orders', ['Authorization: Bearer ' . $t, 'Content-Type: application/json', 'Accept: application/json', 'PayPal-Request-Id: ' . $p['ref_code'] . '-' . bin2hex(random_bytes(6))], $body, $code);
    if (empty($r['id'])) { $err = 'PayPal could not create the order (HTTP ' . $code . ').'; error_log('apc paypal create: ' . json_encode($r)); return null; }
    return (string)$r['id'];
}
/** Captures the approved order on the server and verifies status, amount, currency and reference. Returns true only for a real, completed, matching capture. */
function apc_paypal_capture(array $p, string $orderId, ?string &$err = null, ?string &$txn = null): bool {
    $t = apc_paypal_token($err); if (!$t) return false;
    $h = ['Authorization: Bearer ' . $t, 'Content-Type: application/json', 'Accept: application/json', 'Prefer: return=representation', 'PayPal-Request-Id: cap-' . $orderId];
    $r = apc_http('POST', apc_paypal_base() . '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', $h, '{}', $code);
    if ($code === 422 || empty($r['status'])) {   // already captured earlier (double click / retry): read the order instead
        $r = apc_http('GET', apc_paypal_base() . '/v2/checkout/orders/' . rawurlencode($orderId), ['Authorization: Bearer ' . $t, 'Accept: application/json'], null, $code);
    }
    if (empty($r['status']) || $r['status'] !== 'COMPLETED') { $err = 'PayPal did not complete the payment (status ' . ($r['status'] ?? 'unknown') . ').'; return false; }
    $pu = $r['purchase_units'][0] ?? []; $cap = $pu['payments']['captures'][0] ?? [];
    if (($cap['status'] ?? '') !== 'COMPLETED') { $err = 'The PayPal capture is not completed (' . ($cap['status'] ?? 'unknown') . ').'; return false; }
    $cid = (string)($cap['custom_id'] ?? $pu['custom_id'] ?? '');
    if (!hash_equals((string)$p['ref_code'], $cid)) { $err = 'The PayPal payment does not belong to this APC record.'; return false; }
    if (abs((float)($cap['amount']['value'] ?? 0) - (float)$p['amount']) > 0.005 || ($cap['amount']['currency_code'] ?? '') !== $p['currency']) { $err = 'The PayPal amount does not match the APC amount.'; return false; }
    $txn = (string)$cap['id'];
    return $txn !== '';
}

// ---------- Razorpay ----------
function apc_rzp_call(string $method, string $path, ?array $body = null, ?int &$code = null): ?array {
    $id = trim(setting('apc_razorpay_key_id')); $sec = apc_secret('apc_razorpay_key_secret');
    if ($id === '' || $sec === '') { $code = 0; return null; }
    return apc_http($method, 'https://api.razorpay.com/v1' . $path, ['Authorization: Basic ' . base64_encode($id . ':' . $sec), 'Content-Type: application/json', 'Accept: application/json'], $body === null ? null : json_encode($body), $code);
}
function apc_rzp_create_order(array $p, ?string &$err = null): ?string {
    $r = apc_rzp_call('POST', '/orders', ['amount' => apc_minor($p['amount']), 'currency' => $p['currency'], 'receipt' => $p['ref_code'], 'notes' => ['apc_ref' => $p['ref_code'], 'manuscript_id' => mb_substr($p['manuscript_id'], 0, 60)]], $code);
    if (empty($r['id'])) { $err = 'Razorpay could not create the order (HTTP ' . $code . ')' . (!empty($r['error']['description']) ? ': ' . $r['error']['description'] : '') . '.'; error_log('apc razorpay order: ' . json_encode($r)); return null; }
    return (string)$r['id'];
}
function apc_rzp_signature_ok(string $orderId, string $paymentId, string $sig): bool {
    $sec = apc_secret('apc_razorpay_key_secret');
    return $sec !== '' && $sig !== '' && hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $sec), $sig);
}
/** Reads the payment from Razorpay and checks order, amount, currency and status (captures an authorized payment). Returns true when the money is captured. */
function apc_rzp_confirm(array $p, string $paymentId, ?string &$err = null): bool {
    $r = apc_rzp_call('GET', '/payments/' . rawurlencode($paymentId), null, $code);
    if (empty($r['id'])) { $err = 'Razorpay payment could not be read (HTTP ' . $code . ').'; return false; }
    if (($r['order_id'] ?? '') !== $p['gateway_order_id']) { $err = 'The Razorpay payment belongs to another order.'; return false; }
    if ((int)($r['amount'] ?? 0) !== apc_minor($p['amount']) || strtoupper((string)($r['currency'] ?? '')) !== $p['currency']) { $err = 'The Razorpay amount does not match the APC amount.'; return false; }
    if (($r['status'] ?? '') === 'authorized') {
        $c = apc_rzp_call('POST', '/payments/' . rawurlencode($paymentId) . '/capture', ['amount' => apc_minor($p['amount']), 'currency' => $p['currency']], $code);
        if (($c['status'] ?? '') !== 'captured') { $err = 'Razorpay payment could not be captured.'; return false; }
        return true;
    }
    if (($r['status'] ?? '') !== 'captured') { $err = 'Razorpay payment status is ' . ($r['status'] ?? 'unknown') . '.'; return false; }
    return true;
}

// ---------- payment records ----------
function apc_get(int $id): ?array { return row('SELECT * FROM apc_payments WHERE id = ?', [$id]); }
function apc_by_ref(string $ref, string $token): ?array {
    $p = row('SELECT * FROM apc_payments WHERE ref_code = ?', [$ref]);
    return ($p && hash_equals((string)$p['access_token'], $token)) ? $p : null;
}
function apc_event(?int $pid, string $event, string $detail = '', ?string $actor = null, ?string $key = null): bool {
    try {
        $u = function_exists('admin_user') ? admin_user() : null;
        q('INSERT INTO apc_events (payment_id, event, detail, actor, event_key) VALUES (?,?,?,?,?)', [$pid, mb_substr($event, 0, 60), mb_substr($detail, 0, 2000), $actor ?? ($u['username'] ?? 'system'), $key]);
        return true;
    } catch (Throwable $e) { return false; }   // duplicate event_key = already processed
}
/** Finds the submission / article a manuscript ID belongs to (so the payment is connected with the editorial workflow). */
function apc_link_manuscript(string $ms): array {
    $sid = null; $aid = null;
    try {
        $s = row('SELECT id FROM submissions WHERE ref_code = ? LIMIT 1', [$ms]); if ($s) $sid = (int)$s['id'];
        $a = row('SELECT id FROM articles WHERE article_code = ? OR paper_id = ? LIMIT 1', [$ms, $ms]);
        if (!$a && ctype_digit($ms)) $a = row('SELECT id FROM articles WHERE id = ? LIMIT 1', [(int)$ms]);
        if ($a) $aid = (int)$a['id'];
    } catch (Throwable $e) { /* optional link only */ }
    return [$sid, $aid];
}
/** Creates the pending payment record (or reuses the open one of the same author / manuscript / method). Returns the row or null + error. */
function apc_create_or_reuse(array $d, string $method, ?string &$err = null): ?array {
    if (row("SELECT id FROM apc_payments WHERE manuscript_id = ? AND status = 'paid' LIMIT 1", [$d['ms']])) {
        $err = 'A successful APC payment is already recorded for this manuscript ID. Use “Check payment status” to see it.'; return null;
    }
    if ((int)val('SELECT COUNT(*) FROM apc_payments WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [client_ip()]) >= 25) { $err = 'Too many payment attempts from your connection. Please try again later.'; return null; }
    $ex = row("SELECT * FROM apc_payments WHERE manuscript_id = ? AND author_email = ? AND method = ? AND status IN ('pending','failed') AND created_at > (NOW() - INTERVAL 1 DAY) ORDER BY id DESC LIMIT 1", [$d['ms'], $d['email'], $method]);
    if ($ex) {
        q("UPDATE apc_payments SET article_title = ?, author_name = ?, amount = ?, currency = ?, status = 'pending' WHERE id = ? AND upi_utr IS NULL", [$d['title'], $d['name'], $d['amount'], $d['currency'], $ex['id']]);
        return apc_get((int)$ex['id']);
    }
    [$sid, $aid] = apc_link_manuscript($d['ms']);
    q('INSERT INTO apc_payments (access_token, manuscript_id, submission_id, article_id, article_title, author_name, author_email, amount, currency, method, ip, user_agent) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
      [bin2hex(random_bytes(16)), $d['ms'], $sid, $aid, $d['title'], $d['name'], $d['email'], $d['amount'], $d['currency'], $method, client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
    $id = last_id();
    q('UPDATE apc_payments SET ref_code = ? WHERE id = ?', ['APC-' . date('Y') . '-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT), $id]);
    apc_event($id, 'created', $method . ' ' . apc_money($d['amount'], $d['currency']), 'author');
    return apc_get($id);
}
/** Moves a payment to PAID exactly once, then sends the confirmation e-mails exactly once. Returns true when this call made the change. */
function apc_mark_paid(int $id, ?string $txn, string $actor = 'gateway', string $detail = ''): bool {
    try {
        $r = q("UPDATE apc_payments SET status = 'paid', paid_at = NOW(), refunded_at = NULL, gateway_txn_id = COALESCE(?, gateway_txn_id) WHERE id = ? AND status <> 'paid'", [$txn, $id]);
    } catch (PDOException $e) {
        apc_event($id, 'duplicate_transaction', 'Transaction ' . $txn . ' is already attached to another payment record.', $actor);
        return false;
    }
    if ($r->rowCount() < 1) return false;
    apc_event($id, 'paid', trim('Transaction ' . ($txn ?: '-') . ' ' . $detail), $actor);
    $p = apc_get($id); if ($p) apc_send_emails($p);
    return true;
}
function apc_set_status(int $id, string $status, string $note, string $actor): bool {
    $p = apc_get($id);
    if (!$p || !isset(apc_statuses()[$status]) || $p['status'] === $status) return false;
    if ($status === 'paid') {
        $txn = $p['gateway_txn_id'] ?: ($p['upi_utr'] ? 'UPI:' . $p['upi_utr'] : 'MANUAL-' . $p['ref_code']);
        return apc_mark_paid($id, $txn, $actor, 'status set by administrator' . ($note !== '' ? ': ' . $note : ''));
    }
    q('UPDATE apc_payments SET status = ?, refunded_at = ' . ($status === 'refunded' ? 'NOW()' : 'NULL') . ' WHERE id = ?', [$status, $id]);
    apc_event($id, 'status_' . $status, ($note !== '' ? $note : 'status set by administrator'), $actor);
    return true;
}

// ---------- e-mails (each sent once; atomic claim prevents duplicates) ----------
function apc_admin_email(): string { return trim(setting('apc_notify_email')) ?: (trim(setting('journal_email')) ?: trim(setting('notify_email'))); }
function apc_mail_rows(array $p): array {
    return ['Transaction ID' => $p['gateway_txn_id'] ?: ($p['upi_utr'] ? 'UPI ' . $p['upi_utr'] : '—'), 'Payment reference' => $p['ref_code'], 'Manuscript ID' => $p['manuscript_id'], 'Article title' => $p['article_title'],
        'Author name' => $p['author_name'], 'Amount' => apc_money($p['amount'], $p['currency']), 'Payment method' => apc_method_labels()[$p['method']] ?? $p['method'],
        'Payment date' => $p['paid_at'] ?: $p['created_at'], 'Payment status' => apc_statuses()[$p['status']] ?? $p['status']];
}
function apc_mail_build(array $p, bool $admin): array {
    $jn = setting('journal_name'); $rows = apc_mail_rows($p); $h = ''; $t = '';
    foreach ($rows as $k => $v) {
        $h .= '<tr><td style="padding:9px 14px;color:#6b7785;font-size:13px;width:38%;border-bottom:1px solid #eef1f5">' . e($k) . '</td><td style="padding:9px 14px;font-size:14px;color:#1d2733;border-bottom:1px solid #eef1f5"><strong>' . e($v) . '</strong></td></tr>';
        $t .= $k . ': ' . $v . "\n";
    }
    $para = function ($x) { return '<p style="font-size:15px;line-height:1.7;color:#1d2733;margin:0 0 12px">' . $x . '</p>'; };
    $intro = $admin ? $para('An Article Processing Charge (APC) payment has been received for <strong>' . e($p['manuscript_id']) . '</strong>.')
                    : $para('Dear ' . e($p['author_name']) . ',') . $para('Thank you. We have received your Article Processing Charge (APC) payment for manuscript <strong>' . e($p['manuscript_id']) . '</strong> in <strong>' . e($jn) . '</strong>.');
    $inner = '<tr><td style="padding:28px 28px 8px">' . $intro . '</td></tr>'
        . '<tr><td style="padding:0 28px 8px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e9ee;border-radius:8px;border-collapse:separate">' . $h . '</table></td></tr>'
        . '<tr><td style="padding:14px 28px 24px">' . ($admin ? $para('Open it in Admin &gt; APC Payments: <a href="' . e(aurl_public('apc', ['a' => 'view', 'id' => $p['id']])) . '">' . e(aurl_public('apc', ['a' => 'view', 'id' => $p['id']])) . '</a>')
            : $para('Please keep this email for your records and quote the manuscript ID in any correspondence.') . $para('With best regards,<br><strong>Editorial Office</strong><br>' . e($jn))) . '</td></tr>';
    $text = ($admin ? "An APC payment has been received.\n\n" : 'Dear ' . $p['author_name'] . ",\n\nThank you. We have received your Article Processing Charge (APC) payment for manuscript " . $p['manuscript_id'] . " in $jn.\n\n") . $t
        . ($admin ? "\nOpen: " . aurl_public('apc', ['a' => 'view', 'id' => $p['id']]) . "\n" : "\nWith best regards,\nEditorial Office\n$jn\n" . url('') . "\n");
    $subject = ($admin ? 'APC payment received – ' : 'APC payment confirmation – ') . $p['manuscript_id'] . ' (' . apc_money($p['amount'], $p['currency']) . ')';
    return [$subject, mail_wrap_html('APC payment', $inner), $text];
}
function aurl_public(string $m, array $p = []): string { return url('admin/') . '?' . http_build_query(['m' => $m] + $p); }
function apc_send_emails(array $p): void {
    $reply = setting('submission_email') ?: setting('journal_email') ?: null;
    foreach (['confirm_mail_sent' => false, 'notify_mail_sent' => true] as $col => $admin) {
        $to = $admin ? apc_admin_email() : $p['author_email'];
        if ($to === '') continue;
        $claim = q("UPDATE apc_payments SET $col = NOW() WHERE id = ? AND $col IS NULL", [$p['id']]);
        if ($claim->rowCount() < 1) continue;   // already sent
        [$subj, $html, $text] = apc_mail_build($p, $admin); $err = null;
        if (!@send_mail($to, $subj, $text, $err, $html, $admin ? $p['author_email'] : $reply)) {
            q("UPDATE apc_payments SET $col = NULL WHERE id = ?", [$p['id']]);   // allow a retry; nothing was delivered
            apc_event((int)$p['id'], 'mail_failed', ($admin ? 'admin' : 'author') . ': ' . $err, 'system');
        } else apc_event((int)$p['id'], 'mail_sent', ($admin ? 'journal: ' : 'author: ') . $to, 'system');
    }
}
function apc_utr_notice(array $p): void {
    $to = apc_admin_email(); if ($to === '') return;
    $err = null;
    @send_mail($to, 'UPI payment awaiting verification – ' . $p['manuscript_id'], "An author submitted a UPI payment reference.\n\nManuscript ID: {$p['manuscript_id']}\nAuthor: {$p['author_name']} <{$p['author_email']}>\nAmount: " . apc_money($p['amount'], $p['currency']) . "\nUTR / reference: {$p['upi_utr']}\n\nCheck your bank / UPI app and verify it in Admin > APC Payments:\n" . aurl_public('apc', ['a' => 'view', 'id' => $p['id']]) . "\n", $err, null, $p['author_email']);
}
/** Link used by the acceptance e-mail: the APC page with the manuscript ID filled in (falls back to the older fixed link). */
function apc_email_link(array $s): string {
    if (apc_enabled() && apc_methods()) return apc_page_url(['ms' => (string)($s['ref_code'] ?? '')]);
    return trim(setting('apc_payment_url'));
}

// ---------- public routes ----------
function apc_json(array $a, int $code = 200): void {
    http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); exit;
}
function apc_csrf_ok(): bool { $t = $_POST['_csrf'] ?? ''; return is_string($t) && $t !== '' && hash_equals(csrf_token(), $t); }
function route_apc(string $sub): void {
    header('X-Robots-Tag: noindex, nofollow');
    if ($sub === 'razorpay-webhook') { apc_rzp_webhook(); return; }
    if (!apc_ready()) not_found();
    if ($sub === 'razorpay-callback') { apc_rzp_callback(); return; }
    if (!apc_enabled()) not_found();
    start_session();
    if ($sub === '') { apc_page(); return; }
    if ($sub === 'api') { apc_api(); return; }
    if ($sub === 'confirmation') { apc_confirmation(); return; }
    if ($sub === 'status') { apc_status_page(); return; }
    not_found();
}
function apc_page(): void {
    $ms = (string)($_GET['ms'] ?? ''); $ms = preg_match('/^[A-Za-z0-9._\-\/ ]{2,60}$/', $ms) ? $ms : '';
    render('apc', ['methods' => apc_methods(), 'prefMs' => $ms, 'nocache' => 1, 'title' => 'Article Processing Charge (APC) Payment – ' . setting('journal_name'),
        'description' => 'Pay the Article Processing Charge (APC) of ' . setting('journal_name') . ' online.', 'canonical' => apc_page_url(), 'robots' => 'noindex,follow', 'crumbs' => [['APC Payment', '']]]);
}
/** Validates the author's form fields. Returns the clean data or null (errors in $errors). */
function apc_collect(string $method, ?array &$errors = null): ?array {
    $errors = [];
    $ms = trim((string)($_POST['manuscript_id'] ?? '')); $title = trim((string)($_POST['article_title'] ?? '')); $name = trim((string)($_POST['author_name'] ?? '')); $email = trim((string)($_POST['author_email'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9._\-\/ ]{2,60}$/', $ms)) $errors[] = 'Enter a valid manuscript / article ID (letters, numbers, - . _ /).';
    if (mb_strlen($title) < 3 || mb_strlen($title) > 500) $errors[] = 'Enter the article title.';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) $errors[] = 'Enter the author name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors[] = 'Enter a valid email address.';
    if (trim((string)($_POST['website'] ?? '')) !== '') $errors[] = 'Invalid request.';
    $ok = in_array($method, apc_methods(), true);
    if (!$ok) $errors[] = 'This payment method is not available.';
    [$cfgAmt, $cur] = $ok ? apc_price($method) : [0.0, 'INR'];
    $amt = $cfgAmt;
    if ($ok && apc_amount_editable()) {
        $raw = trim((string)($_POST['amount'] ?? ''));
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $raw)) $errors[] = 'Enter a valid APC amount.';
        else {
            $amt = round((float)$raw, 2); $min = $cfgAmt > 0 ? $cfgAmt : 1.0;
            if ($amt < $min) $errors[] = 'The APC amount must be at least ' . apc_money($min, $cur) . '.';
            if ($amt > 1000000) $errors[] = 'The APC amount is too large.';
        }
    }
    if ($ok && $amt <= 0) $errors[] = 'The APC amount is not configured.';
    return $errors ? null : ['ms' => $ms, 'title' => $title, 'name' => $name, 'email' => $email, 'amount' => $amt, 'currency' => $cur];
}
function apc_confirm_url(array $p): string { return apc_sub_url('confirmation', ['ref' => $p['ref_code'], 'k' => $p['access_token']]); }
function apc_api(): void {
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') apc_json(['ok' => false, 'error' => 'Invalid request.'], 405);
    if (!apc_csrf_ok()) apc_json(['ok' => false, 'error' => 'Your session expired. Please reload the page and try again.'], 403);
    $op = (string)($_POST['op'] ?? ''); $e = null;
    if (in_array($op, ['paypal_create', 'rzp_create', 'upi_start'], true)) {
        $method = ['paypal_create' => 'paypal', 'rzp_create' => 'razorpay', 'upi_start' => 'upi'][$op];
        $d = apc_collect($method, $errs);
        if (!$d) apc_json(['ok' => false, 'error' => implode(' ', $errs)], 422);
        $p = apc_create_or_reuse($d, $method, $e);
        if (!$p) apc_json(['ok' => false, 'error' => $e], 409);
        if ($method === 'paypal') {
            $oid = apc_paypal_create_order($p, $e);
            if (!$oid) { apc_event((int)$p['id'], 'gateway_error', (string)$e, 'system'); apc_json(['ok' => false, 'error' => 'The PayPal order could not be created. Please try again or use another method.'], 502); }
            q('UPDATE apc_payments SET gateway_order_id = ? WHERE id = ?', [$oid, $p['id']]); apc_event((int)$p['id'], 'paypal_order', $oid, 'system');
            apc_json(['ok' => true, 'orderID' => $oid, 'token' => $p['access_token']]);
        }
        if ($method === 'razorpay') {
            $oid = apc_rzp_create_order($p, $e);
            if (!$oid) { apc_event((int)$p['id'], 'gateway_error', (string)$e, 'system'); apc_json(['ok' => false, 'error' => 'The Razorpay order could not be created. Please try again or use another method.'], 502); }
            q('UPDATE apc_payments SET gateway_order_id = ? WHERE id = ?', [$oid, $p['id']]); apc_event((int)$p['id'], 'razorpay_order', $oid, 'system');
            apc_json(['ok' => true, 'key' => trim(setting('apc_razorpay_key_id')), 'order_id' => $oid, 'amount' => apc_minor($p['amount']), 'currency' => $p['currency'], 'name' => setting('journal_name'),
                'desc' => 'APC – ' . $p['manuscript_id'], 'prefill_name' => $p['author_name'], 'prefill_email' => $p['author_email'], 'callback' => apc_sub_url('razorpay-callback'), 'ref' => $p['ref_code']]);
        }
        $upi = trim(setting('apc_upi_id')); $payee = mb_substr(trim(setting('apc_upi_payee')) ?: setting('journal_name'), 0, 60);
        $link = 'upi://pay?' . http_build_query(['pa' => $upi, 'pn' => $payee, 'am' => number_format((float)$p['amount'], 2, '.', ''), 'cu' => 'INR', 'tn' => mb_substr('APC ' . $p['manuscript_id'], 0, 70), 'tr' => $p['ref_code']], '', '&', PHP_QUERY_RFC3986);
        apc_json(['ok' => true, 'ref' => $p['ref_code'], 'token' => $p['access_token'], 'upi_id' => $upi, 'payee' => $payee, 'amount' => apc_money($p['amount'], 'INR'), 'link' => $link,
            'qr' => 'https://api.qrserver.com/v1/create-qr-code/?size=260x260&margin=8&data=' . rawurlencode($link), 'utr' => (string)($p['upi_utr'] ?? ''), 'redirect' => apc_confirm_url($p)]);
    }
    if ($op === 'paypal_capture') {
        $oid = (string)($_POST['orderID'] ?? ''); $tok = (string)($_POST['token'] ?? '');
        $p = $oid !== '' ? row("SELECT * FROM apc_payments WHERE method = 'paypal' AND gateway_order_id = ?", [$oid]) : null;
        if (!$p || !hash_equals((string)$p['access_token'], $tok)) apc_json(['ok' => false, 'error' => 'Payment not found.'], 403);
        if ($p['status'] === 'paid') apc_json(['ok' => true, 'redirect' => apc_confirm_url($p)]);
        $txn = null;
        if (!apc_paypal_capture($p, $oid, $e, $txn)) {
            apc_event((int)$p['id'], 'paypal_capture_failed', (string)$e, 'system');
            q("UPDATE apc_payments SET status = 'failed' WHERE id = ? AND status = 'pending'", [$p['id']]);
            apc_json(['ok' => false, 'error' => 'PayPal could not confirm the payment. No payment was recorded as successful. ' . $e], 402);
        }
        apc_mark_paid((int)$p['id'], $txn, 'paypal', 'order ' . $oid);
        apc_json(['ok' => true, 'redirect' => apc_confirm_url($p)]);
    }
    if ($op === 'upi_utr') {
        $p = apc_by_ref((string)($_POST['ref'] ?? ''), (string)($_POST['token'] ?? ''));
        $utr = strtoupper(trim((string)($_POST['utr'] ?? '')));
        if (!$p || $p['method'] !== 'upi') apc_json(['ok' => false, 'error' => 'Payment not found.'], 403);
        if (!preg_match('/^[A-Z0-9]{8,30}$/', $utr)) apc_json(['ok' => false, 'error' => 'Enter the UTR / transaction reference of your UPI payment (8–30 letters and digits, usually 12 digits).'], 422);
        if ($p['status'] === 'paid' || !empty($p['upi_utr'])) apc_json(['ok' => true, 'redirect' => apc_confirm_url($p)]);
        try { q("UPDATE apc_payments SET upi_utr = ?, status = 'pending' WHERE id = ? AND upi_utr IS NULL", [$utr, $p['id']]); }
        catch (PDOException $ex) { apc_json(['ok' => false, 'error' => 'This UTR / reference was already submitted. Please check the number or contact the editorial office.'], 409); }
        apc_event((int)$p['id'], 'upi_utr_submitted', $utr, 'author');
        apc_utr_notice(apc_get((int)$p['id']));
        apc_json(['ok' => true, 'redirect' => apc_confirm_url($p)]);
    }
    apc_json(['ok' => false, 'error' => 'Unknown request.'], 400);
}

// ---------- Razorpay: redirect-back callback and webhook ----------
function apc_rzp_callback(): void {
    $oid = (string)($_POST['razorpay_order_id'] ?? ''); $pid = (string)($_POST['razorpay_payment_id'] ?? ''); $sig = (string)($_POST['razorpay_signature'] ?? '');
    $p = $oid !== '' ? row("SELECT * FROM apc_payments WHERE method = 'razorpay' AND gateway_order_id = ?", [$oid]) : null;
    if (!$p) { http_response_code(400); exit('Invalid payment callback.'); }
    $signed = false;
    if ($p['status'] === 'paid') $signed = true;
    elseif ($pid !== '' && apc_rzp_signature_ok($oid, $pid, $sig)) {
        $signed = true; $e = null;
        if (apc_rzp_confirm($p, $pid, $e)) apc_mark_paid((int)$p['id'], $pid, 'razorpay', 'order ' . $oid);
        else apc_event((int)$p['id'], 'razorpay_verify_pending', (string)$e, 'system');
    } else {
        $desc = isset($_POST['error']) && is_array($_POST['error']) ? (string)($_POST['error']['description'] ?? '') : '';
        if ($pid === '' && $desc !== '') { apc_event((int)$p['id'], 'razorpay_failed', $desc, 'razorpay'); q("UPDATE apc_payments SET status = 'failed' WHERE id = ? AND status = 'pending'", [$p['id']]); $signed = true; }
        else apc_event((int)$p['id'], 'razorpay_bad_signature', 'Callback rejected: signature mismatch.', 'system');
    }
    header('Location: ' . ($signed ? apc_confirm_url($p) : apc_sub_url('status')), true, 303); exit;
}
function apc_rzp_webhook(): void {
    $raw = (string)file_get_contents('php://input'); $sig = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
    $sec = apc_ready() ? apc_secret('apc_razorpay_webhook_secret') : '';
    if ($sec === '') { http_response_code(503); exit('Webhook is not configured.'); }
    if ($sig === '' || !hash_equals(hash_hmac('sha256', $raw, $sec), $sig)) { http_response_code(400); exit('Invalid signature.'); }
    $j = json_decode($raw, true); if (!is_array($j)) { http_response_code(400); exit('Bad payload.'); }
    $ev = (string)($j['event'] ?? ''); $evid = (string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? '');
    if ($evid !== '' && !apc_event(null, 'webhook:' . $ev, 'received', 'razorpay', 'rzp:' . $evid)) { http_response_code(200); exit('Already processed.'); }
    $pay = $j['payload']['payment']['entity'] ?? []; $ord = $j['payload']['order']['entity'] ?? []; $rf = $j['payload']['refund']['entity'] ?? [];
    $oid = (string)($pay['order_id'] ?? $ord['id'] ?? '');
    $p = $oid !== '' ? row("SELECT * FROM apc_payments WHERE method = 'razorpay' AND gateway_order_id = ?", [$oid]) : null;
    if (in_array($ev, ['payment.captured', 'order.paid'], true) && $p && !empty($pay['id'])) {
        if ((int)($pay['amount'] ?? 0) === apc_minor($p['amount']) && strtoupper((string)($pay['currency'] ?? '')) === $p['currency'] && ($pay['status'] ?? '') === 'captured') apc_mark_paid((int)$p['id'], (string)$pay['id'], 'razorpay-webhook', 'event ' . $ev);
        else apc_event((int)$p['id'], 'webhook_mismatch', $ev . ': amount / currency / status does not match', 'razorpay');
    } elseif ($ev === 'payment.failed' && $p) {
        apc_event((int)$p['id'], 'razorpay_failed', (string)($pay['error_description'] ?? 'payment failed'), 'razorpay-webhook');
        q("UPDATE apc_payments SET status = 'failed' WHERE id = ? AND status = 'pending'", [$p['id']]);
    } elseif ($ev === 'refund.processed' && !empty($rf['payment_id'])) {
        $rp = row("SELECT * FROM apc_payments WHERE method = 'razorpay' AND gateway_txn_id = ?", [(string)$rf['payment_id']]);
        if ($rp && (int)($rf['amount'] ?? 0) >= apc_minor($rp['amount'])) apc_set_status((int)$rp['id'], 'refunded', 'Refund ' . ($rf['id'] ?? '') . ' processed by Razorpay', 'razorpay-webhook');
        elseif ($rp) apc_event((int)$rp['id'], 'partial_refund', 'Refund ' . ($rf['id'] ?? '') . ' of ' . ((int)($rf['amount'] ?? 0) / 100) . ' recorded; status unchanged', 'razorpay-webhook');
    }
    http_response_code(200); exit('OK');
}

// ---------- confirmation and status pages ----------
function apc_confirmation(): void {
    $pay = apc_by_ref((string)($_GET['ref'] ?? ''), (string)($_GET['k'] ?? ''));
    if (!$pay) not_found();
    render('apc_confirm', ['pay' => $pay, 'nocache' => 1, 'title' => 'APC payment – ' . $pay['ref_code'], 'robots' => 'noindex,nofollow', 'canonical' => '', 'crumbs' => [['APC Payment', apc_page_url()], [$pay['ref_code'], '']]]);
}
function apc_status_page(): void {
    $found = null; $msg = '';
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $_SESSION['apc_lookups'] = array_values(array_filter($_SESSION['apc_lookups'] ?? [], function ($t) { return $t > time() - 600; }));
        if (!apc_csrf_ok()) $msg = 'Your session expired. Please try again.';
        elseif (count($_SESSION['apc_lookups']) >= 10) $msg = 'Too many lookups. Please wait a few minutes.';
        else {
            $_SESSION['apc_lookups'][] = time();
            $ms = trim((string)($_POST['manuscript_id'] ?? '')); $em = trim((string)($_POST['author_email'] ?? ''));
            $found = ($ms !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) ? rows('SELECT ref_code, amount, currency, method, status, created_at, paid_at, upi_utr FROM apc_payments WHERE manuscript_id = ? AND author_email = ? ORDER BY id DESC LIMIT 10', [$ms, $em]) : [];
            if (!$found) $msg = 'No payment was found for this manuscript ID and email address.';
        }
    }
    render('apc_status', ['found' => $found, 'msg' => $msg, 'nocache' => 1, 'title' => 'Check APC payment status – ' . setting('journal_name'), 'robots' => 'noindex,nofollow', 'canonical' => '', 'crumbs' => [['APC Payment', apc_page_url()], ['Payment status', '']]]);
}
