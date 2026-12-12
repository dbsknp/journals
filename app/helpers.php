<?php
/** True for a non-empty value; safe for NULL database values (strlen(null) is deprecated since PHP 8.1). */
function nonempty($v): bool { return (string)$v !== ''; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function cfg(string $k, $d = null) { global $CONFIG; return $CONFIG[$k] ?? $d; }
function base_url(): string { return rtrim((string)cfg('site_url'), '/'); }
function use_index_php(): bool { static $v = null; if ($v === null) { try { $v = (setting('use_index_php', '0') === '1'); } catch (Throwable $e) { $v = false; } } return $v; }
/** Optional "journal path" (e.g. j) that follows index.php in every page link: /index.php/j/archive. Empty = none. */
function journal_path(): string {
    static $v = null;
    if ($v === null) { try { $p = strtolower(trim(setting('url_journal_path', ''), "/ \t")); $v = preg_match('/^[a-z0-9_-]{1,20}$/', $p) ? $p : ''; } catch (Throwable $e) { $v = ''; } }
    return $v;
}
/** Site address builder: base + [index.php] + [journal path] + page path. Files (assets, uploads), admin, sitemap, robots and OAI stay outside the pattern. */
function url(string $p = ''): string {
    $p = ltrim($p, '/');
    if (!preg_match('~^(assets|uploads|admin|install|sitemap\.xml|robots\.txt|oai)(/|\?|$)~', $p)) {
        $jp = journal_path();
        if ($jp !== '') $p = ($p === '' ? $jp : $jp . '/' . $p);
        if (use_index_php() && $p !== '') $p = 'index.php/' . $p;
    }
    return base_url() . '/' . $p;
}
function asset(string $p): string {
    $f = APP_ROOT . '/assets/' . $p;
    return url('assets/' . $p) . (is_file($f) ? '?v=' . filemtime($f) : '');
}

// ---------- Database ----------
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . cfg('db_host', 'localhost') . ';port=' . (int)cfg('db_port', 3306) . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4");
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }
function last_id(): int { return (int)db()->lastInsertId(); }

// ---------- Settings ----------
function settings_all(bool $reload = false): array {
    static $s = null;
    if ($s === null || $reload) {
        $s = [];
        foreach (rows('SELECT setting_key, setting_value FROM journal_settings') as $r) { $s[$r['setting_key']] = $r['setting_value']; }
    }
    return $s;
}
function setting(string $k, string $d = ''): string {
    $s = settings_all();
    return (isset($s[$k]) && $s[$k] !== '') ? (string)$s[$k] : $d;
}
function save_setting(string $k, string $v): void {
    q('INSERT INTO journal_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$k, $v]);
    settings_all(true);
}

// ---------- Session / CSRF / flash ----------
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('jms_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_verify(): void {
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Security token expired or invalid. Please go back, reload the page and try again.');
    }
}
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): string {
    $o = '';
    foreach ($_SESSION['flash'] ?? [] as $f) { $o .= '<div class="alert alert-' . e($f[0]) . '">' . e($f[1]) . '</div>'; }
    unset($_SESSION['flash']);
    return $o;
}
function redirect(string $u): void { header('Location: ' . $u); exit; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45); }
function post(string $k, string $d = ''): string { $v = $_POST[$k] ?? $d; return is_string($v) ? trim($v) : $d; }

// ---------- Auth ----------
/** Role of the logged-in administrator: admin, publisher or editor ('' when not logged in). */
function admin_role(): string { $u = admin_user(); return $u ? (string)$u['role'] : ''; }
/** Admin and Publisher may publish and manage published articles; the Editor may not. */
function can_publish(): bool { return in_array(admin_role(), ['admin', 'publisher'], true); }
function admin_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['admin_id'])) {
        if (!empty($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 7200) { unset($_SESSION['admin_id']); return $u; }
        $r = row('SELECT id, username, email, role, is_active FROM administrators WHERE id = ?', [$_SESSION['admin_id']]);
        if ($r && $r['is_active']) { $u = $r; $_SESSION['last_seen'] = time(); } else { unset($_SESSION['admin_id']); }
    }
    return $u;
}
function login_blocked(string $user): bool {
    q('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    $byIp = (int)val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)', [client_ip()]);
    $byUser = (int)val('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)', [$user]);
    return $byIp >= 5 || $byUser >= 20;
}
function log_activity(string $action, string $details = ''): void {
    try {
        $u = admin_user();
        q('INSERT INTO activity_logs (admin_id, action, details, ip) VALUES (?,?,?,?)', [$u ? $u['id'] : null, $action, mb_substr($details, 0, 500), client_ip()]);
    } catch (Throwable $e) { /* never break the request because of logging */ }
}

// ---------- Text helpers ----------
function slugify(string $s, int $max = 80): string {
    $s = trim($s);
    if (function_exists('iconv')) { $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s); if ($t !== false && $t !== '') $s = $t; }
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim(substr(trim($s, '-'), 0, $max), '-');
    return $s !== '' ? $s : 'item';
}
function unique_slug(string $table, string $base, int $ignoreId = 0): string {
    if (!in_array($table, ['articles', 'pages', 'issues'], true)) throw new InvalidArgumentException('bad table');
    $slug = $base; $i = 2;
    while ((int)val("SELECT COUNT(*) FROM `$table` WHERE slug = ? AND id <> ?", [$slug, $ignoreId]) > 0) { $slug = $base . '-' . $i++; }
    return $slug;
}
function clean_html(string $h): string {
    $allowed = '<p><br><b><strong><i><em><u><ul><ol><li><a><h2><h3><h4><h5><blockquote><table><thead><tbody><tr><th><td><img><hr><span><div><sub><sup><pre><code>';
    $h = preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', $h);
    $h = strip_tags($h, $allowed);
    $h = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $h);
    $h = preg_replace('/\s(href|src)\s*=\s*(["\'])\s*(javascript|data|vbscript)\s*:/i', ' $1=$2#blocked:', $h);
    return $h;
}
function split_name(string $n): array {
    $n = trim(preg_replace('/\s+/', ' ', $n));
    if (strpos($n, ',') !== false) { $p = array_map('trim', explode(',', $n, 2)); return [$p[1], $p[0]]; }
    $n = preg_replace('/^(dr|prof|mr|mrs|ms)\.?\s+/i', '', $n);
    $p = strrpos($n, ' ');
    if ($p === false) return ['', $n];
    return [substr($n, 0, $p), substr($n, $p + 1)];
}
function valid_date(?string $d): bool {
    if ($d === null || $d === '') return false;
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}
function date_or_null(string $d): ?string { return valid_date($d) ? $d : null; }
function fmt_date(?string $d): string { return ($d && valid_date($d)) ? date('j F Y', strtotime($d)) : ''; }
function valid_orcid(string $o): bool { return (bool)preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', $o); }
function normalize_orcid(string $o): string {
    $o = trim($o);
    $o = preg_replace('#^https?://(www\.)?orcid\.org/#i', '', $o);
    return strtoupper($o);
}
function excerpt(string $html, int $len = 160): string {
    $t = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len - 1)) . '…' : $t;
}
function setting_lines(string $key, array $default): array {
    $v = setting($key, '');
    if ($v === '') return $default;
    return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $v)), 'strlen'));
}

/** Splits a reference into [text without the trailing DOI link, DOI]. A DOI link/“doi:” at the end of the text is detected automatically. */
function ref_parts(string $text, ?string $doi = ''): array {
    $text = trim(preg_replace('/\s+/', ' ', $text));
    $found = '';
    if (preg_match_all('~(?:https?://(?:dx\.)?doi\.org/|\bdoi\s*:\s*)(10\.\d{4,9}/[^\s<>"]+)~i', $text, $m, PREG_OFFSET_CAPTURE)) {
        $k = count($m[0]) - 1; $found = rtrim($m[1][$k][0], '.,;)]');
        $start = $m[0][$k][1]; $len = strlen($m[0][$k][0]);
        if (trim(substr($text, $start + $len), " .,;)]") === '') {
            $text = rtrim(substr($text, 0, $start));
            $text = preg_replace('/\s*(?:retrieved from|available (?:at|from)|accessed from|link|url|doi)\s*:?\s*$/i', '', $text);
            $text = rtrim($text, " :;,");
        }
    } elseif (preg_match('~(?:^|\s)(10\.\d{4,9}/\S+?)[.,;]?$~', $text, $m, PREG_OFFSET_CAPTURE)) {
        $found = rtrim($m[1][0], '.,;)]'); $text = rtrim(substr($text, 0, $m[1][1]), " :;,");
    }
    $doi = trim((string)$doi);
    return [$text, ($doi !== '' && doi_valid($doi)) ? $doi : $found];
}
// ---------- ROR (institution identifier) ----------
function normalize_ror(string $r): string {
    $r = trim($r);
    $r = preg_replace('~^https?://(www\.)?ror\.org/~i', '', $r);
    return strtolower(trim($r, '/ '));
}
function valid_ror(string $r): bool { return (bool)preg_match('/^0[a-z0-9]{8}$/', $r); }
