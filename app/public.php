<?php
// Public front controller logic
require_once __DIR__ . '/oai.php';

/** Removes every needless space, line break, indentation and comment from the page (pre/textarea/script/style are protected). Falls back to the original HTML on any regex failure. */
function minify_html(string $h): string {
    $orig = $h; $keep = []; $loose = [];
    $t = preg_replace_callback('~<(script|style|pre|textarea)\b[^>]*>.*?</\1\s*>~is', function ($m) use (&$keep, &$loose) {
        $s = $m[0]; $tag = strtolower($m[1]);
        if ($tag === 'style') $s = trim(preg_replace('~\s+~', ' ', preg_replace('~(<style\b[^>]*>)\s+|\s+(</style>)~i', '$1$2', $s)));
        elseif ($tag === 'script') $s = preg_replace('~\s*\n\s*~', "\n", preg_replace('~(<script\b[^>]*>)\s+|\s+(</script>)~i', '$1$2', $s));
        $k = "\x01" . count($keep) . "\x02"; $keep[$k] = $s;
        if ($tag === 'script' || $tag === 'style') $loose[] = $k;
        return $k;
    }, $h);
    if ($t === null) return $orig;
    $t = preg_replace('~<!--(?!\[if).*?-->~s', '', $t);
    if ($t === null) return $orig;
    $t = preg_replace('~\s+~', ' ', $t);
    if ($t === null) return $orig;
    $blocks = 'html|head|body|title|meta|link|base|header|footer|nav|main|section|article|aside|div|p|h[1-6]|ul|ol|li|dl|dt|dd|table|thead|tbody|tfoot|tr|td|th|caption|form|fieldset|legend|blockquote|hr|br|datalist|option|select|figure|figcaption|details|summary';
    $t = preg_replace('~\s*(</?(?:' . $blocks . ')(?=[\s/>])[^>]*>)\s*~i', '$1', $t);
    if ($t === null) return $orig;
    foreach ($loose as $k) { $t = preg_replace('~\s*' . preg_quote($k, '~') . '\s*~', $k, $t); if ($t === null) return $orig; }
    if ($keep) $t = strtr($t, $keep);
    return trim($t);
}

function render(string $view, array $v = []): void {
    $v += ['title' => '', 'description' => '', 'head' => '', 'canonical' => '', 'crumbs' => [], 'robots' => 'index,follow'];
    extract($v, EXTR_SKIP);
    ob_start();
    include APP_DIR . '/views/' . $view . '.php';
    $content = ob_get_clean();
    ob_start();
    include APP_DIR . '/views/layout.php';
    $html = minify_html((string)ob_get_clean());
    if (http_response_code() === 200 && !isset($_GET['preview']) && empty($nocache)) {
        $etag = '"' . md5($html) . '"';
        header('ETag: ' . $etag);
        header('Cache-Control: public, max-age=0, must-revalidate');
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); return; }
    } else { header('Cache-Control: no-store'); }
    echo $html;
}
function render_toc(array $articles, bool $showAbstract = false): void {
    if (!$articles) { echo '<p class="muted">No articles have been published in this issue yet.</p>'; return; }
    $lay = setting('toc_layout', 'list'); if (!in_array($lay, ['list', 'classic', 'cards', 'cards2', 'compact'], true)) $lay = 'list';
    echo '<ol class="toc toc-' . $lay . '">';
    foreach ($articles as $a) {
        echo '<li class="toc-item"><div class="toc-row"><div class="toc-main"><h3 class="toc-title"><a href="' . e(article_url($a)) . '">' . e($a['title']) . '</a></h3>';
        echo '<div class="toc-authors">' . e(authors_line($a['authors'])) . '</div><div class="toc-meta">';
        if ($a['doi']) echo '<span><a href="' . e(article_doi_url($a)) . '" rel="noopener">' . e(article_doi_url($a)) . '</a></span>';
        if ($a['pdf_file']) echo '<span>' . pdf_link($a, 'pdf-link') . '</span>';
        echo '</div></div>';
        if (pages_label($a)) echo '<div class="toc-pages">' . e(pages_label($a)) . '</div>';
        echo '</div></li>';
    }
    echo '</ol>';
}
function not_found(): void {
    http_response_code(404);
    render('notfound', ['title' => 'Page not found', 'robots' => 'noindex,follow', 'canonical' => '']);
    exit;
}

/** 301-redirect old OJS URLs (e.g. /index.php/j/article/view/650, /j/issue/view/15) to the new addresses. */
function legacy_redirect(string $path, bool $nativeJ = false): void {
    if ($path !== 'j' && strpos($path, 'j/') !== 0) return;
    $p = array_values(array_filter(explode('/', (string)substr($path, 2)), 'strlen'));
    $to = url(''); $handled = false;
    $first = strtolower($p[0] ?? '');
    $custom = ['apc' => 'publication-charges', 'prp' => 'peer-review-policy', 'ethics' => 'publication-ethics', 'indexing' => 'indexing-and-abstracting', 'doic' => 'doi',
        'reviewer_panel' => 'reviewer-panel', 'ifa' => 'author-guidelines', 'jc' => ''];
    if ($first === 'article' && isset($p[2]) && ctype_digit($p[2])) {
        $sec = strtolower($p[1] ?? '');
        $isPdfUrl = isset($p[3]) && preg_match('/\.pdf$/i', $p[3]);
        if ($nativeJ && $sec === 'view' && (!isset($p[3]) && count($p) === 3 || $isPdfUrl || (isset($p[3]) && strtolower($p[3]) === 'cite.bib'))) return;   // our own address style
        $a = row("SELECT id FROM articles WHERE id = ? AND status = 'published'", [(int)$p[2]]);
        if ($a) {
            $wantPdf = ($sec !== 'view') || isset($p[3]);   // /view/ID/GALLEY and /download/... were the PDF in OJS
            $to = pdf_target_by_id((int)$p[2]) ?: url('archives');
            if (!$wantPdf) $to = url(article_prefix() . '/view/' . (int)$p[2]);
        } else { $to = url('archives'); }
        $handled = true;
    } elseif ($first === 'issue') {
        $sec = strtolower($p[1] ?? '');
        if ($nativeJ && $sec === 'view' && isset($p[2]) && ctype_digit($p[2])) return;
        if ($sec === 'view' && isset($p[2]) && ctype_digit($p[2])) { $i = issue_by_id((int)$p[2]); $to = $i ? issue_url($i) : url('archives'); }
        elseif ($sec === 'current') $to = url('current-issue');
        else $to = url('archives');
        $handled = true;
    } elseif ($first === 'about') {
        $sec = strtolower($p[1] ?? '');
        $map = ['editorialteam' => 'editorial-board', 'submissions' => 'submit-your-article', 'contact' => 'contact', 'privacy' => 'privacy-statement'];
        $to = url($map[$sec] ?? 'aim-and-scope'); $handled = true;
    } elseif ($first === 'announcement') { $to = url(''); $handled = true; }
    elseif (isset($custom[$first])) { $to = url($custom[$first]); $handled = true; }
    if (!$handled) {
        if ($nativeJ) return;                                   // /index.php/j/archive is a normal page while the journal path is "j"
        if ($p) $to = url(implode('/', $p));                    // journal path was removed/changed: same page in the current style
    }
    header('Location: ' . $to, true, 301);
    exit;
}
function dispatch() {
    $base = parse_url(base_url(), PHP_URL_PATH) ?: '';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($base !== '' && strpos($path, $base) === 0) $path = substr($path, strlen($base));
    $path = trim(rawurldecode($path), '/');
    // Accept  /index.php/<journal path>/<page>  in every combination; redirect to the form chosen in the admin settings.
    $hadIndex = false; $hadJ = false;
    if ($path === 'index.php') { $path = ''; $hadIndex = true; }
    elseif (strpos($path, 'index.php/') === 0) { $path = trim(substr($path, 10), '/'); $hadIndex = true; }
    $orig = $path; $jp = journal_path();
    if ($jp !== '') {
        if ($path === $jp) { $path = ''; $hadJ = true; }
        elseif (strpos($path, $jp . '/') === 0) { $path = substr($path, strlen($jp) + 1); $hadJ = true; }
    }
    legacy_redirect($orig, $hadJ && $jp === 'j');
    $special = in_array($path, ['sitemap.xml', 'robots.txt', 'oai'], true);
    if ($path !== '' && !$special && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ((use_index_php() && !$hadIndex) || ($jp !== '' && !$hadJ))) {
        $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
        header('Location: ' . url($path) . ($qs !== '' ? '?' . $qs : ''), true, 301); exit;   // one address per page
    }
    $m = [];

    if ($path === '') return route_home();
    if ($path === 'current-issue') return route_issue(null, true);
    if ($path === 'archives' || $path === 'archive') return route_archives();
    if ($path === 'editorial-board') return route_board('editorial');
    if ($path === 'reviewer-panel') return route_board('reviewer');
    if ($path === 'contact') return route_contact();
    if ($path === 'submit-your-article') return route_submit();
    if (preg_match('#^review/(respond|desk|pdf|cron)$#', $path, $m)) return route_review($m[1]);
    if (preg_match('#^apc-payment(?:/(razorpay-webhook|razorpay-callback|api|confirmation|status))?$#', $path, $m)) return route_apc($m[1] ?? '');
    foreach (app_forms() as $__t => $__f) { if ($path === $__f['slug']) return route_apply($__t); }
    if (preg_match('#^certificate-generator/(ijsssr|ijeir|ijsesr)$#', $path, $m)) return route_certgen($m[1]);
    if (preg_match('#^certificate-generator/(ijsssr|ijeir|ijsesr)/frame$#', $path, $m)) return route_certgen_frame($m[1]);
    if (preg_match('#^certificate-data/(ijsssr|ijeir|ijsesr)\.json$#', $path, $m)) return route_certdata($m[1]);
    if ($path === 'oai') return route_oai();
    if ($path === 'sitemap.xml') return route_sitemap();
    if ($path === 'robots.txt') return route_robots();
    $ap = preg_quote(article_prefix(), '#'); $ip = preg_quote(issue_prefix(), '#');
    if (preg_match("#^$ip/view/([0-9]+)$#", $path, $m)) return route_issue($m[1], false, true);                // /issue/view/16
    if (preg_match("#^$ip/([a-z0-9-]+)$#", $path, $m)) return route_issue($m[1], false, false);                // old /issue/volume-4-issue-3 -> 301
    if (preg_match("#^$ap/view/([0-9]+)/([0-9]+)\.pdf$#i", $path, $m)) {                                       // /article/view/650/563.pdf
        $r = row("SELECT id, pdf_file, pdf_galley_id FROM articles WHERE id = ? AND status = 'published'", [(int)$m[1]]);
        if (!$r || !$r['pdf_file']) not_found();
        if ((int)$m[2] === pdf_galley($r)) return route_article_pdf((int)$m[1]);
        if ((int)$m[2] === (int)$m[1] || (int)$m[2] === (int)($r['pdf_galley_id'] ?? 0)) { header('Location: ' . pdf_url($r), true, 301); exit; }   // the other style (ID/ID.pdf <-> old OJS number) -> canonical
        not_found();
    }
    if (preg_match("#^$ap/(view|download)/([0-9]+)/([0-9]+)$#", $path, $m)) { $t = pdf_target_by_id((int)$m[2]); if (!$t) not_found(); header('Location: ' . $t, true, 301); exit; }   // OJS style /article/view/650/563
    if (preg_match("#^$ap/view/([0-9]+)/cite\.bib$#i", $path, $m)) return route_article_bibtex((int)$m[1]);      // /article/view/133/cite.bib
    if (preg_match("#^$ap/view/([0-9]+)$#", $path, $m)) return route_article($m[1], true);                    // /article/view/133
    // older address styles -> 301 to the new ones
    if (preg_match("#^$ap/([0-9]+)/([0-9]+)\.pdf$#i", $path, $m) || preg_match("#^$ap/([0-9]+)\.pdf$#i", $path, $m)) { $t = pdf_target_by_id((int)$m[1]); if (!$t) not_found(); header('Location: ' . $t, true, 301); exit; }
    if (preg_match("#^$ap/([^/]+)$#", $path, $m)) return route_article($m[1], false);
    if (preg_match('#^[a-z0-9\-]+$#', $path)) return route_page($path);
    not_found();
}

function route_home(): void {
    $cur = get_current_issue();
    $arts = $cur ? issue_articles((int)$cur['id']) : [];
    $recent = setting('show_recent_articles', '1') === '0' ? [] : recent_articles((int)setting('recent_articles_count', '6'));
    $ann = rows("SELECT * FROM announcements WHERE is_active = 1 ORDER BY published_at DESC, id DESC LIMIT " . max(1, (int)setting('announcements_count', '5')));
    $title = setting('seo_home_title') ?: setting('journal_name') . (setting('journal_short_name') ? ' (' . setting('journal_short_name') . ')' : '');
    render('home', ['cur' => $cur, 'arts' => $arts, 'recent' => $recent, 'ann' => $ann, 'title' => $title, 'isHome' => true,
        'description' => setting('seo_home_description') ?: excerpt(setting('journal_description'), 200), 'canonical' => url('')]);
}
function route_issue(?string $key, bool $current, bool $byId = false): void {
    $issue = $current ? get_current_issue() : ($byId ? issue_by_id((int)$key) : issue_by_slug((string)$key));
    if ($issue && !$current && !$byId) { header('Location: ' . issue_url($issue), true, 301); exit; }
    if (!$issue) {
        if ($current) { render('issue', ['issue' => null, 'arts' => [], 'isCurrent' => true, 'title' => 'Current Issue', 'crumbs' => [['Current Issue', '']], 'canonical' => url('current-issue')]); return; }
        not_found();
    }
    $arts = issue_articles((int)$issue['id']);
    $label = issue_label($issue);
    $json = ['@context' => 'https://schema.org', '@type' => 'PublicationIssue', 'issueNumber' => (string)$issue['issue_number'], 'datePublished' => (string)$issue['pub_year'],
        'name' => $label, 'url' => issue_url($issue), 'isPartOf' => ['@type' => 'PublicationVolume', 'volumeNumber' => (string)$issue['volume'], 'isPartOf' => ['@type' => 'Periodical', 'name' => setting('journal_name')]]];
    render('issue', ['issue' => $issue, 'arts' => $arts, 'isCurrent' => $current || !empty($issue['is_current']),
        'title' => $label . ($issue['title'] ? ' – ' . $issue['title'] : '') . ' – ' . setting('journal_name'),
        'description' => excerpt((string)($issue['summary'] ?: $issue['description'] ?: ('Table of contents of ' . $label)), 200),
        'canonical' => issue_url($issue), 'crumbs' => [['Archive', url('archives')], [$label, '']],
        'head' => '<script type="application/ld+json">' . json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>']);
}
function route_archives(): void {
    $cur = get_current_issue();
    $iss = rows("SELECT i.*, (SELECT COUNT(*) FROM articles a WHERE a.issue_id = i.id AND a.status = 'published') AS n FROM issues i WHERE i.status = 'published' AND i.id <> ? ORDER BY CAST(i.volume AS UNSIGNED) DESC, i.volume DESC, CAST(i.issue_number AS UNSIGNED) DESC, i.issue_number DESC", [$cur ? $cur['id'] : 0]);
    $byVol = [];
    foreach ($iss as $i) { $byVol[$i['volume']][] = $i; }
    render('archive', ['byVol' => $byVol, 'cur' => $cur, 'title' => 'Archive – ' . setting('journal_name'), 'description' => 'Browse all past issues of ' . setting('journal_name') . ' by volume.',
        'canonical' => url('archives'), 'crumbs' => [['Archive', '']]]);
}
function route_article(string $slug, bool $canonical = false): void {
    $a = article_by_slug($slug);
    if ($a && !$canonical) { header('Location: ' . article_url($a), true, 301); exit; }   // old /article/650, /article/650a, /article/<slug> -> /article/view/650
    $preview = false;
    if (!$a && isset($_GET['preview'])) {
        start_session();
        if (admin_user()) { $a = article_by_slug($slug, true); $preview = (bool)$a; }
    }
    if (!$a) not_found();
    $crumbs = [];
    if (article_has_issue($a)) { $crumbs[] = ['Archive', url('archives')]; $crumbs[] = [issue_label(['volume' => $a['i_volume'], 'issue_number' => $a['i_number'], 'pub_year' => $a['i_year']]), url(issue_prefix() . '/view/' . (int)$a['issue_id'])]; }
    $crumbs[] = [excerpt($a['title'], 60), ''];
    render('article', ['a' => $a, 'preview' => $preview, 'title' => $a['title'] . ' – ' . setting('journal_name'),
        'description' => excerpt((string)$a['abstract'], 200), 'canonical' => article_url($a), 'crumbs' => $crumbs,
        'robots' => $preview ? 'noindex,nofollow' : 'index,follow', 'head' => article_meta_tags($a)]);
}
/** /article/650.pdf : serves the article PDF in place, so the address bar keeps the .pdf ending. Supports range requests and caching. */
function route_article_pdf(int $id): void {
    $r = row("SELECT pdf_file, pdf_original_name FROM articles WHERE id = ? AND status = 'published'", [$id]);
    $f = ($r && $r['pdf_file']) ? upload_dir('articles') . '/' . basename($r['pdf_file']) : '';
    if ($f === '' || !is_file($f)) not_found();
    $size = filesize($f); $mt = filemtime($f); $etag = '"' . dechex($mt) . '-' . dechex($size) . '"';
    $name = trim((string)$r['pdf_original_name']) !== '' ? $r['pdf_original_name'] : ($id . '.pdf');
    header('Content-Type: application/pdf');
    $ascii = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name);
    header('Content-Disposition: inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Accept-Ranges: bytes'); header('ETag: ' . $etag); header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT');
    header('Cache-Control: public, max-age=86400'); header('X-Content-Type-Options: nosniff');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    $start = 0; $end = $size - 1;
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') { $start = max(0, $size - (int)$m[2]); } else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
        if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
        http_response_code(206); header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    header('Content-Length: ' . ($end - $start + 1));
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
    $fh = fopen($f, 'rb'); fseek($fh, $start); $left = $end - $start + 1;
    while ($left > 0 && !feof($fh)) { $chunk = fread($fh, min(8192, $left)); echo $chunk; $left -= strlen($chunk); }
    fclose($fh); exit;
}
function route_page(string $slug): void {
    $p = row("SELECT * FROM pages WHERE slug = ? AND status = 'published'", [$slug]);
    $preview = false;
    if (!$p && isset($_GET['preview'])) { start_session(); if (admin_user()) { $p = row('SELECT * FROM pages WHERE slug = ?', [$slug]); $preview = (bool)$p; } }
    if (!$p) not_found();
    render('page', ['p' => $p, 'title' => ($p['seo_title'] ?: $p['title']) . ' – ' . setting('journal_name'), 'description' => $p['meta_description'] ?: excerpt((string)$p['content'], 160),
        'canonical' => url($p['slug']), 'crumbs' => [[$p['title'], '']], 'robots' => $preview ? 'noindex,nofollow' : 'index,follow']);
}
function route_board(string $type): void {
    ensure_board_table();
    $label = $type === 'editorial' ? 'Editorial Board' : 'Reviewer Panel';
    $members = rows('SELECT * FROM board_members WHERE board_type = ? AND is_active = 1 ORDER BY sort_order, id', [$type]);
    $groups = [];
    foreach ($members as $m) { $groups[$m['section']][] = $m; }
    render('board', ['label' => $label, 'groups' => $groups, 'type' => $type, 'title' => $label . ' – ' . setting('journal_name'),
        'applyLinks' => array_intersect_key(app_form_links(), [$type => true]), 'description' => 'The ' . $label . ' of ' . setting('journal_name') . '.', 'canonical' => url($type === 'editorial' ? 'editorial-board' : 'reviewer-panel'), 'crumbs' => [[$label, '']]]);
}
function route_contact(): void {
    $enabled = setting('contact_form_enabled', '1') !== '0';
    $old = ['name' => '', 'email' => '', 'country' => '', 'message' => ''];
    $errors = [];
    if ($enabled && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        foreach ($old as $k => $_) { $old[$k] = trim((string)($_POST[$k] ?? '')); }
        if (trim((string)($_POST['website'] ?? '')) !== '') { header('Location: ' . url('contact') . '?sent=1', true, 303); exit; }   // honeypot filled = bot
        $ts = (int)($_POST['ts'] ?? 0); $tk = (string)($_POST['tk'] ?? '');
        if ($ts <= 0 || !hash_equals(form_token($ts), $tk) || time() - $ts > 7200) $errors[] = 'The form has expired. Please fill it again.';
        elseif (time() - $ts < 3) $errors[] = 'Please take a moment to fill in the form, then press Send.';
        if (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 120) $errors[] = 'Please enter your name.';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) $errors[] = 'Please enter a valid email address so that we can reply.';
        if (mb_strlen($old['message']) < 10) $errors[] = 'Your message is too short.';
        if (mb_strlen($old['message']) > 5000) $errors[] = 'Your message is too long (maximum 5000 characters).';
        if (mb_strlen($old['country']) > 120) $old['country'] = mb_substr($old['country'], 0, 120);
        if (!$errors) {
            try {
                ensure_messages_table();
                if ((int)val('SELECT COUNT(*) FROM contact_messages WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [client_ip()]) >= 5) $errors[] = 'Too many messages from your connection. Please try again later.';
                else {
                    q('INSERT INTO contact_messages (name, email, country, message, ip, user_agent) VALUES (?,?,?,?,?,?)', [$old['name'], $old['email'], $old['country'] ?: null, $old['message'], client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
                    $to = setting('contact_notify_email') ?: setting('journal_email');
                    if ($to) { $err = null; @send_mail($to, 'New message from the website – ' . $old['name'], "Name: {$old['name']}\nEmail: {$old['email']}\nCountry: " . ($old['country'] ?: '-') . "\n\n" . $old['message'] . "\n\nOpen it in Admin > Messages: " . url('admin/') . '?m=messages', $err, null, $old['email']); }
                    header('Location: ' . url('contact') . '?sent=1#message', true, 303); exit;
                }
            } catch (Throwable $e) { error_log('contact form: ' . $e->getMessage()); $errors[] = 'Sorry, your message could not be saved. Please email us directly.'; }
        }
    }
    render('contact', ['title' => 'Contact Us – ' . setting('journal_name'), 'description' => 'Contact details of ' . setting('journal_name'), 'canonical' => url('contact'), 'crumbs' => [['Contact Us', '']],
        'formEnabled' => $enabled, 'formErrors' => $errors, 'formOld' => $old, 'formSent' => isset($_GET['sent'])]);
}
function route_submit(): void {
    $enabled = setting('submission_form_enabled', '1') !== '0';
    $old = ['author_name' => '', 'email' => '', 'country' => '', 'institution' => '', 'title' => '', 'keywords' => '', 'abstract' => ''];
    $errors = []; $maxB = manuscript_max_bytes(); $maxMb = round($maxB / 1048576, 1);
    if ($enabled && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors[] = 'The file is larger than this server allows (limit: ' . $maxMb . ' MB). Please upload a smaller file.';
        } else {
            foreach ($old as $k => $_) { $old[$k] = trim((string)($_POST[$k] ?? '')); }
            if (trim((string)($_POST['website'] ?? '')) !== '') { header('Location: ' . url('submit-your-article') . '?sent=1', true, 303); exit; }   // honeypot
            $ts = (int)($_POST['ts'] ?? 0); $tk = (string)($_POST['tk'] ?? '');
            if ($ts <= 0 || !hash_equals(form_token($ts), $tk) || time() - $ts > 14400) $errors[] = 'The form has expired. Please reload the page and fill it again.';
            elseif (time() - $ts < 5) $errors[] = 'Please take a moment to complete the form, then press Submit.';
            if (mb_strlen($old['author_name']) < 2 || mb_strlen($old['author_name']) > 150) $errors[] = 'Please enter the corresponding author’s full name.';
            if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) $errors[] = 'Please enter a valid email address of the corresponding author.';
            if ($old['country'] === '' || mb_strlen($old['country']) > 120) $errors[] = 'Please enter the country.';
            if (mb_strlen($old['institution']) < 2 || mb_strlen($old['institution']) > 255) $errors[] = 'Please enter the institution / affiliation.';
            if (mb_strlen($old['title']) < 5 || mb_strlen($old['title']) > 500) $errors[] = 'Please enter the article title (5–500 characters).';
            if ($old['keywords'] === '' || mb_strlen($old['keywords']) > 400) $errors[] = 'Please enter keywords (comma separated, up to 400 characters).';
            if (mb_strlen($old['abstract']) < 50) $errors[] = 'The abstract is too short (at least 50 characters).';
            if (mb_strlen($old['abstract']) > 4000) $errors[] = 'The abstract is too long (maximum 4000 characters).';
            // manuscript file
            $f = $_FILES['manuscript'] ?? null; $ext = '';
            if (!$f || is_array($f['error']) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { $errors[] = 'Please attach your manuscript file.'; }
            elseif ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) ? 'The file is too large. Maximum size is ' . $maxMb . ' MB.' : 'The file could not be uploaded. Please try again.'; }
            else {
                $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['doc', 'docx', 'tex', 'zip', 'pdf'], true)) $errors[] = 'Allowed file types: Word (.doc, .docx), LaTeX (.tex), ZIP (.zip) and PDF (.pdf).';
                elseif ($f['size'] > $maxB) $errors[] = 'The file is too large. Maximum size is ' . $maxMb . ' MB.';
                elseif (!is_uploaded_file($f['tmp_name']) || !manuscript_sniff($f['tmp_name'], $ext)) $errors[] = 'The file content does not match its type (.' . $ext . '). Please check the file and upload it again.';
            }
            if (!$errors) {
                $pdo = null; $stored = null;
                try {
                    ensure_submissions_table();
                    if ((int)val('SELECT COUNT(*) FROM submissions WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [client_ip()]) >= 3) $errors[] = 'Too many submissions from your connection in the last hour. Please try again later.';
                    else {
                        $pdo = db(); $pdo->beginTransaction();
                        $orig = clean_upload_name((string)$f['name']); $orig = preg_replace('/\.pdf$/i', '.' . $ext, $orig);
                        q('INSERT INTO submissions (author_name, email, country, institution, title, keywords, abstract, file_name, file_size, ip, user_agent) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                          [$old['author_name'], $old['email'], $old['country'], $old['institution'], $old['title'], $old['keywords'], $old['abstract'], $orig, (int)$f['size'], client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
                        $sid = last_id(); $stored = 'sub-' . $sid . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
                        if (!move_uploaded_file($f['tmp_name'], submission_dir() . '/' . $stored)) throw new RuntimeException('Could not store the file.');
                        @chmod(submission_dir() . '/' . $stored, 0640);
                        $ref = 'SUB-' . date('Y') . '-' . str_pad((string)$sid, 4, '0', STR_PAD_LEFT);
                        q('UPDATE submissions SET file_stored = ?, ref_code = ? WHERE id = ?', [$stored, $ref, $sid]);
                        $pdo->commit();
                        notify_submission_received(row('SELECT * FROM submissions WHERE id = ?', [$sid]));
                        header('Location: ' . url('submit-your-article') . '?sent=1#form', true, 303); exit;
                    }
                } catch (Throwable $e) {
                    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
                    if ($stored && is_file(submission_dir() . '/' . $stored)) @unlink(submission_dir() . '/' . $stored);
                    error_log('submission: ' . $e->getMessage()); $errors[] = 'Sorry, your submission could not be saved. Please try again or send the manuscript by email.';
                }
            }
        }
    }
    render('submit', ['title' => 'Submit Your Article – ' . setting('journal_name'), 'description' => 'Submit a manuscript to ' . setting('journal_name') . ' online or by email.', 'canonical' => url('submit-your-article'),
        'crumbs' => [['Submit Your Article', '']], 'formEnabled' => $enabled, 'formErrors' => $errors, 'formOld' => $old, 'formSent' => isset($_GET['sent']), 'maxMb' => $maxMb]);
}
/** Same-domain link (menu, page text, download ...) -> canonical sitemap address, or '' when it must not be listed (other domain, admin, unknown page). */
function sitemap_canonical(string $href, array $slugs): string {
    $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($href === '' || $href[0] === '#' || preg_match('~^(mailto:|tel:|javascript:|data:|sms:|whatsapp:)~i', $href)) return '';
    $base = parse_url(base_url());
    if (empty($base['host'])) return '';
    $scheme = $base['scheme'] ?? 'https';
    if (strpos($href, '//') === 0) $href = $scheme . ':' . $href;
    $p = parse_url($href);
    if ($p === false) return '';
    $bp = rtrim((string)($base['path'] ?? ''), '/');
    if (isset($p['host'])) {
        if (strtolower(preg_replace('~^www\.~i', '', $p['host'])) !== strtolower(preg_replace('~^www\.~i', '', $base['host']))) return '';
        $path = (string)($p['path'] ?? '');
    } else {
        $path = (string)($p['path'] ?? '');
        if ($path === '') return '';
        if ($path[0] !== '/') $path = $bp . '/' . $path;
    }
    $r = ltrim($path, '/');
    if ($bp !== '' && strpos($path, $bp . '/') === 0) $r = ltrim(substr($path, strlen($bp)), '/');
    if (strpos($r, 'index.php/') === 0) $r = substr($r, 10); elseif ($r === 'index.php') return '';
    $jp = journal_path();
    if ($jp !== '') { if ($r === $jp) return ''; if (strpos($r, $jp . '/') === 0) $r = substr($r, strlen($jp) + 1); }
    $r = trim($r, '/');
    if ($r === '' || strpos($r, '..') !== false) return '';
    if (preg_match('~^(admin|install|app|assets|oai)(/|$)~i', $r)) return '';
    if (strpos($r, 'uploads/') === 0) {
        if (strpos($r, 'uploads/articles/') === 0) return '';                       // PDFs are listed from the database
        return is_file(APP_ROOT . '/' . rawurldecode($r)) ? url($r) : '';
    }
    $fixed = ['current-issue', 'archives', 'archive', 'editorial-board', 'reviewer-panel', 'contact', 'submit-your-article'];
    if (in_array($r, $fixed, true) || isset($slugs[$r])) return url($r === 'archive' ? 'archives' : $r);
    return '';
}
function route_sitemap(): void {
    header('Content-Type: application/xml; charset=UTF-8');
    header('Cache-Control: public, max-age=3600');
    $seen = []; $xml = '';
    $u = function ($loc, $mod = null, $pri = null) use (&$seen, &$xml) {
        if ($loc === '' || isset($seen[$loc]) || count($seen) >= 50000) return;
        $seen[$loc] = true;
        $xml .= '<url><loc>' . e($loc) . '</loc>' . ($mod ? '<lastmod>' . e(substr((string)$mod, 0, 10)) . '</lastmod>' : '') . ($pri ? '<priority>' . $pri . '</priority>' : '') . "</url>\n";
    };
    $u(url(''), null, '1.0'); $u(url('archives'), null, '0.8'); $u(url('editorial-board')); $u(url('reviewer-panel')); $u(url('contact')); $u(url('submit-your-article'));
    foreach (rows("SELECT id, updated_at FROM issues WHERE status = 'published'") as $i) $u(url(issue_prefix() . '/view/' . (int)$i['id']), $i['updated_at'], '0.8');
    // every published article: landing page + its PDF (Google Scholar reads both)
    $adir = upload_dir('articles');
    foreach (rows("SELECT id, updated_at, pdf_file, pdf_galley_id FROM articles WHERE status = 'published' ORDER BY id") as $a) {
        $u(url(article_prefix() . '/view/' . (int)$a['id']), $a['updated_at'], '0.9');
        if (!empty($a['pdf_file']) && is_file($adir . '/' . basename($a['pdf_file']))) $u(pdf_url($a), $a['updated_at'], '0.7');
    }
    $slugs = [];
    foreach (rows("SELECT slug, updated_at FROM pages WHERE status = 'published'") as $p) { $slugs[$p['slug']] = true; $u(url($p['slug']), $p['updated_at'], '0.5'); }
    // every other same-domain link that appears on the website (menus, Our Journals, page texts, announcements, highlights, marquee, downloads); admin pages are never listed
    $links = [];
    try {
        foreach (rows('SELECT * FROM menus WHERE is_active = 1') as $m) $links[] = menu_href($m);
        foreach (rows('SELECT url FROM our_journals WHERE is_active = 1') as $j) $links[] = $j['url'];
    } catch (Throwable $e) { /* optional tables */ }
    foreach (download_links() as $d) $links[] = $d[1];
    $texts = [setting('submission_guidelines'), setting('contact_intro'), setting('footer_text'), setting('journal_description')];
    try {
        foreach (rows("SELECT content FROM pages WHERE status = 'published'") as $r) $texts[] = (string)$r['content'];
        foreach (rows('SELECT body FROM announcements WHERE is_active = 1') as $r) $texts[] = (string)$r['body'];
        foreach (rows('SELECT body, link_url FROM highlights WHERE is_active = 1') as $r) { $texts[] = (string)$r['body']; if ($r['link_url']) $links[] = $r['link_url']; }
    } catch (Throwable $e) { /* optional tables */ }
    foreach (preg_split('/\r\n|\r|\n/', (string)setting('marquee_text')) as $ml) { $mp = explode('|', $ml, 2); if (isset($mp[1])) $links[] = trim($mp[1]); }
    foreach ($texts as $t) { if ($t !== '' && preg_match_all('~href\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', (string)$t, $mm)) { foreach ($mm[1] as $k => $h1) $links[] = $h1 !== '' ? $h1 : $mm[2][$k]; } }
    foreach ($links as $l) { $c = sitemap_canonical((string)$l, $slugs); if ($c !== '') $u($c, null, '0.5'); }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $xml . '</urlset>';
}
function route_robots(): void {
    header('Content-Type: text/plain; charset=UTF-8');
    echo "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /install/\nDisallow: /app/\n\nSitemap: " . url('sitemap.xml') . "\n";
}


function bibtex_esc(string $s): string {
    return strtr(trim(preg_replace('/\s+/', ' ', $s)), ['\\' => '\\textbackslash{}', '&' => '\\&', '%' => '\\%', '$' => '\\$', '#' => '\\#', '_' => '\\_', '{' => '\\{', '}' => '\\}', '~' => '\\textasciitilde{}', '^' => '\\textasciicircum{}']);
}
/** /article/view/133/cite.bib : BibTeX entry of one article (download). */
function route_article_bibtex(int $id): void {
    $a = article_by_slug($id . 'a');
    if (!$a) not_found();
    $names = []; $first = 'article';
    foreach ($a['authors'] as $k => $au) { [$g, $s] = split_name($au['full_name']); $names[] = $s . ($g !== '' ? ', ' . $g : ''); if ($k === 0) $first = preg_replace('/[^A-Za-z0-9]/', '', $s) ?: 'article'; }
    $d = article_pubdate($a); $year = $d !== '' ? substr($d, 0, 4) : '';
    $key = $first . $year . '_' . $id;
    $f = ['author' => implode(' and ', $names), 'title' => $a['title'] . ($a['subtitle'] ? ': ' . $a['subtitle'] : ''), 'journal' => setting('journal_name'), 'year' => $year];
    if (article_has_issue($a)) { $f['volume'] = (string)$a['i_volume']; $f['number'] = (string)$a['i_number']; }
    if (pages_label($a) !== '') $f['pages'] = str_replace('–', '--', pages_label($a));
    if ($d !== '') { $mon = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'][(int)substr($d, 5, 2) - 1] ?? ''; if ($mon) $f['month'] = $mon; }
    if ($a['doi']) $f['doi'] = $a['doi'];
    $f['url'] = article_url($a);
    $issn = setting('issn_online') ?: setting('issn_print'); if ($issn) $f['issn'] = $issn;
    if (setting('publisher_name')) $f['publisher'] = setting('publisher_name');
    if ($a['keywords']) $f['keywords'] = implode(', ', keyword_list($a['keywords']));
    if (trim((string)$a['abstract']) !== '') $f['abstract'] = $a['abstract'];
    $out = "@article{" . $key . ",\n";
    foreach ($f as $k => $v) { if ($v === '' || $v === null) continue; $out .= '  ' . $k . ' = {' . (in_array($k, ['doi', 'url', 'month', 'issn'], true) ? ($k === 'month' ? $v : str_replace(['{', '}'], '', $v)) : bibtex_esc($v)) . "},\n"; }
    $out = rtrim($out, ",\n") . "\n}\n";
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', ($a['article_code'] ?? '') ?: ('article-' . $id)) . '.bib';
    header('Content-Type: application/x-bibtex; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    echo $out; exit;
}
