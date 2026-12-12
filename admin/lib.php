<?php
function aurl(string $m, array $p = []): string {
    return url('admin/') . '?' . http_build_query(['m' => $m] + $p);
}
function require_role(string $role): void {
    $u = admin_user();
    if (!$u || ($role === 'admin' && $u['role'] !== 'admin')) { http_response_code(403); exit('You do not have permission to access this section.'); }
}
function admin_nav(): array {
    return [
        'Overview' => [['dashboard', 'Dashboard']],
        'Content' => [['articles', 'Articles'], ['issues', 'Issues'], ['covers', 'Journal Cover Management'], ['toc', 'Table of Contents (PDF)'], ['current', 'Current Issue'], ['archive', 'Archive'], ['authors', 'Authors'], ['board', 'Editorial Board', ['t' => 'editorial']], ['board', 'Reviewer Panel', ['t' => 'reviewer']], ['pdf', 'PDF Management'], ['submissions', 'Submissions'], ['reviews', 'Peer Review'], ['messages', 'Messages'], ['applications', 'Board & Reviewer Applications'], ['apc', 'APC Payments'], ['apcsettings', 'APC Payment Settings'], ['announcements', 'Announcements'], ['highlights', 'Highlights / Call for Papers'], ['infocards', 'Announcement Cards', ['k' => 'announcement']], ['infocards', 'Additional Information Cards', ['k' => 'info']]],
        'Identifiers' => [['doi', 'DOI Management'], ['metadata', 'Metadata'], ['crossref', 'Crossref XML Export'], ['certificates', 'Certificates'], ['certsettings', 'Certificate Settings']],
        'Website' => [['indexing', 'Indexing List'], ['menus', 'Navigation Menu'], ['journals', 'Our Journals'], ['branding', 'Journal Branding'], ['pages', 'Static Pages'], ['settings', 'Header & Logo', ['g' => 'header']], ['settings', 'Marquee', ['g' => 'marquee']], ['settings', 'Issue Display', ['g' => 'issuedisplay']], ['settings', 'Page Layouts', ['g' => 'layout']], ['settings', 'WhatsApp', ['g' => 'whatsapp']], ['settings', 'Journal Settings', ['g' => 'journal']], ['settings', 'SEO Settings', ['g' => 'seo']], ['settings', 'Email Settings', ['g' => 'email']]],
        'System' => [['users', 'Users & Admins'], ['backup', 'Backup & Database'], ['sqlimport', 'Data Import (SQL)']],
    ];
}
function admin_header(string $title, string $active = ''): void {
    $u = admin_user();
    try { $unreadMsgs = (int)val('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0'); } catch (Throwable $e) { $unreadMsgs = 0; }
    try { $newSubs = (int)val("SELECT COUNT(*) FROM submissions WHERE status = 'new'"); } catch (Throwable $e) { $newSubs = 0; }
    try { $newApps = (int)val("SELECT COUNT(*) FROM board_applications WHERE is_read = 0"); } catch (Throwable $e) { $newApps = 0; }
    $isAdmin = $u && $u['role'] === 'admin';
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> – Admin</title><meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>"></head><body>
<button class="side-toggle" type="button" id="sideToggle">☰ Menu</button>
<div class="layout"><aside class="side" id="side">
<div class="side-brand"><?= e(setting('journal_short_name') ?: setting('journal_name')) ?><small>Journal admin</small></div>
<?php
$__badge = function ($n) { return $n > 0 ? ' <span class="side-badge">' . $n . '</span>' : ''; };
foreach (admin_nav() as $group => $items):
    $vis = [];
    foreach ($items as $it) {
        if (in_array($it[0], ['users', 'backup', 'sqlimport', 'settings'], true) && !$isAdmin) continue;
        if ($u && $u['role'] === 'editor' && $it[0] !== 'articles') continue;
        $mod = $it[0] === 'pdf' ? 'files' : $it[0];
        $params = $it[2] ?? [];
        $on = ($active === $mod);
        foreach ($params as $pk => $pv) { $dv = $pk === 'g' ? 'journal' : 'editorial'; if (($_GET[$pk] ?? $dv) !== $pv) $on = false; }
        $n = $it[0] === 'messages' ? $unreadMsgs : ($it[0] === 'submissions' ? $newSubs : ($it[0] === 'applications' ? $newApps : 0));
        $vis[] = ['mod' => $mod, 'params' => $params, 'label' => $it[1], 'on' => $on, 'n' => $n];
    }
    if (!$vis) continue;
    if (count($vis) === 1 && $group === 'Overview'): $v = $vis[0]; ?>
<a class="<?= $v['on'] ? 'on' : '' ?>" href="<?= e(aurl($v['mod'], $v['params'])) ?>"><?= e($v['label']) ?></a>
<?php continue; endif;
    $open = false; $sum = 0; foreach ($vis as $v) { if ($v['on']) $open = true; $sum += $v['n']; } ?>
<details class="side-grp"<?= $open ? ' open' : '' ?>><summary class="side-group"><span><?= e($group) ?><?= $open ? '' : $__badge($sum) ?></span></summary>
<div class="side-sub"><?php foreach ($vis as $v): ?><a class="<?= $v['on'] ? 'on' : '' ?>" href="<?= e(aurl($v['mod'], $v['params'])) ?>"><?= e($v['label']) ?><?= $__badge($v['n']) ?></a><?php endforeach; ?></div></details>
<?php endforeach; ?>
<div class="side-group">Account</div>
<a href="<?= e(url('')) ?>" target="_blank" rel="noopener">View website ↗</a>
<a href="<?= e(url('sitemap.xml')) ?>" target="_blank" rel="noopener">Sitemap (XML) ↗</a>
<a href="<?= e(url('robots.txt')) ?>" target="_blank" rel="noopener">robots.txt ↗</a>
<form method="post" action="<?= e(aurl('logout')) ?>"><?= csrf_field() ?><button class="linklike" type="submit">Logout (<?= e($u['username']) ?>)</button></form>
</aside><main class="main"><h1><?= e($title) ?></h1><?= flashes() ?>
<?php
}
function admin_footer(): void { ?></main></div><script src="<?= e(asset('js/admin.js')) ?>"></script></body></html><?php }

/** Render a form field */
function fld(string $label, string $name, $val = '', array $o = []): string {
    $t = $o['type'] ?? 'text'; $id = 'f_' . preg_replace('/\W+/', '_', $name);
    $req = !empty($o['required']) ? ' required' : ''; $at = $o['attrs'] ?? '';
    $help = !empty($o['help']) ? '<small class="help">' . e($o['help']) . '</small>' : '';
    $val = (string)$val;
    if ($t === 'checkbox') return '<div class="fg"><label class="chk"><input type="checkbox" name="' . e($name) . '" value="1"' . ($val ? ' checked' : '') . ' ' . $at . '> ' . e($label) . '</label>' . $help . '</div>';
    $o2 = '<div class="fg ' . e($o['class'] ?? '') . '"><label for="' . $id . '">' . e($label) . (!empty($o['required']) ? ' <span class="req">*</span>' : '') . '</label>';
    if ($t === 'textarea') $o2 .= '<textarea id="' . $id . '" name="' . e($name) . '" rows="' . (int)($o['rows'] ?? 4) . '"' . $req . ' ' . $at . '>' . e($val) . '</textarea>';
    elseif ($t === 'html') $o2 .= '<textarea id="' . $id . '" class="wys-src" name="' . e($name) . '" rows="' . (int)($o['rows'] ?? 10) . '">' . e($val) . '</textarea>';
    elseif ($t === 'select') {
        $o2 .= '<select id="' . $id . '" name="' . e($name) . '"' . $req . ' ' . $at . '>';
        foreach ($o['options'] as $k => $v) $o2 .= '<option value="' . e($k) . '"' . ((string)$k === $val ? ' selected' : '') . '>' . e($v) . '</option>';
        $o2 .= '</select>';
    } elseif ($t === 'file') $o2 .= '<input type="file" id="' . $id . '" name="' . e($name) . '" ' . ($o['accept'] ?? '') . '>';
    else $o2 .= '<input type="' . e($t) . '" id="' . $id . '" name="' . e($name) . '" value="' . e($val) . '"' . $req . ' ' . $at . '>';
    return $o2 . $help . '</div>';
}
function confirm_form(string $action, array $hidden, string $label, string $msg, string $cls = 'btn-sm btn-danger'): string {
    $h = '';
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return '<form method="post" action="' . e($action) . '" class="inline" data-confirm="' . e($msg) . '">' . csrf_field() . $h . '<button class="btn ' . $cls . '" type="submit">' . e($label) . '</button></form>';
}
function pager(int $total, int $per, int $page, array $params): string {
    $pages = (int)ceil($total / $per); if ($pages <= 1) return '';
    $o = '<div class="pager">';
    for ($i = 1; $i <= $pages; $i++) { $o .= $i === $page ? '<span class="cur">' . $i . '</span>' : '<a href="' . e(aurl($params['m'], array_diff_key($params, ['m' => 1]) + ['page' => $i])) . '">' . $i . '</a>'; }
    return $o . '</div>';
}
function issue_options(bool $blank = true): array {
    $o = $blank ? ['' => '— Not assigned (in press) —'] : [];
    foreach (rows('SELECT id, volume, issue_number, pub_year, status FROM issues ORDER BY pub_year DESC, volume DESC, issue_number DESC') as $i) {
        $o[$i['id']] = 'Vol. ' . $i['volume'] . ', Issue ' . $i['issue_number'] . ' (' . $i['pub_year'] . ')' . ($i['status'] === 'draft' ? ' [draft]' : '');
    }
    return $o;
}
/** Make an issue the one and only current issue (transactional). */
function set_current_issue(int $id): void {
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        if (!row('SELECT id FROM issues WHERE id = ? FOR UPDATE', [$id])) throw new RuntimeException('Issue not found.');
        q('UPDATE issues SET is_current = NULL WHERE is_current = 1 AND id <> ?', [$id]);
        q("UPDATE issues SET is_current = 1, status = 'published', updated_at = NOW() WHERE id = ?", [$id]);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function reserved_slugs(): array {
    return ['admin', 'install', 'app', 'assets', 'uploads', 'current-issue', 'archives', 'archive', 'contact', 'submit-your-article', 'editorial-board', 'reviewer-panel', 'join-editorial-board', 'become-a-reviewer', 'apc-payment', 'review', 'certificate-generator', 'certificate-data', 'sitemap', 'index', 'robots', article_prefix(), issue_prefix()];
}
function safe_back(string $fallback): string {
    $b = (string)($_POST['back'] ?? '');
    return (strpos($b, '/') === 0 && strpos($b, '//') !== 0) ? $b : $fallback;
}

/** ON/OFF box for the online manuscript submission form (shown on Submissions and Dashboard). $ret = module to return to. */
function submission_toggle_box(string $ret = 'submissions'): string {
    $on = setting('submission_form_enabled', '1') !== '0';
    $u = admin_user(); $isAdmin = $u && $u['role'] === 'admin';
    $o = '<div class="onoff ' . ($on ? 'is-on' : 'is-off') . '"><div><strong>Online submission form on the website: <span class="onoff-state">' . ($on ? 'ON (visible to visitors)' : 'OFF (hidden from visitors)') . '</span></strong>';
    $o .= '<small>Shows or hides only the form on “Submit Your Article”. The email address, guidelines and downloads always stay visible.</small></div>';
    if ($isAdmin) {
        $o .= '<form method="post" action="' . e(aurl('submissions', ['a' => 'toggle_form'])) . '">' . csrf_field() . '<input type="hidden" name="r" value="' . e($ret) . '">';
        $o .= '<button class="btn ' . ($on ? 'btn-danger' : '') . '" type="submit">' . ($on ? 'Turn OFF – hide the form' : 'Turn ON – show the form') . '</button></form>';
    }
    return $o . '</div>';
}

/** ON/OFF box for one public application form ('editorial' or 'reviewer'). $ret = module to return to. */
function application_toggle_box(string $type, string $ret = 'applications'): string {
    $forms = app_forms(); $f = $forms[$type]; $on = app_form_on($type);
    $u = admin_user(); $isAdmin = $u && $u['role'] === 'admin';
    $o = '<div class="onoff ' . ($on ? 'is-on' : 'is-off') . '"><div><strong>“' . e($f['label']) . '” form on the website: <span class="onoff-state">' . ($on ? 'ON (visible to visitors)' : 'OFF (hidden from visitors)') . '</span></strong>';
    $o .= '<small>Address: ' . e(url($f['slug'])) . '. When OFF the page and every link to it disappear from the website.</small></div>';
    if ($isAdmin) $o .= toggle_switch(aurl('applications', ['a' => 'toggle', 'f' => $type]), ['r' => $ret], $on, $f['label'], 'ON', 'OFF');
    return $o . '</div>';
}

/** Plain POST button without confirmation (ordering arrows etc.). */
function action_button(string $action, string $label, string $cls = 'btn-sm btn-light', array $hidden = []): string {
    $h = ''; foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return '<form method="post" action="' . e($action) . '" class="inline">' . csrf_field() . $h . '<button class="btn ' . e($cls) . '" type="submit">' . e($label) . '</button></form>';
}
/** The switch itself (a submit button with role="switch"): green knob right = on. */
function switch_button(bool $on, string $label, string $onText = 'Visible', string $offText = 'Hidden'): string {
    return '<button type="submit" class="tsw ' . ($on ? 'is-on' : 'is-off') . '" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" aria-label="' . e($label . ': ' . ($on ? $onText : $offText) . '. Click to change.') . '" title="Click to ' . ($on ? 'hide' : 'show') . '">'
        . '<span class="tsw-track" aria-hidden="true"><span class="tsw-knob"></span></span><span class="tsw-text">' . e($on ? $onText : $offText) . '</span></button>';
}
/** A one-click toggle switch in its own POST form (same endpoints as the old Show/Hide buttons). */
function toggle_switch(string $action, array $hidden, bool $on, string $label, string $onText = 'Visible', string $offText = 'Hidden'): string {
    $h = ''; foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return '<form method="post" action="' . e($action) . '" class="tsw-form">' . csrf_field() . $h . switch_button($on, $label, $onText, $offText) . '</form>';
}
