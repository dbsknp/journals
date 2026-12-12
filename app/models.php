<?php
// Data access + URL builders + metadata generation (public side)

function article_prefix(): string { return trim(setting('url_article_prefix', 'article'), '/') ?: 'article'; }
function issue_prefix(): string { return trim(setting('url_issue_prefix', 'issue'), '/') ?: 'issue'; }
function article_url(array $a): string { return url(article_prefix() . '/view/' . (int)$a['id']); }
function issue_url(array $i): string { return url(issue_prefix() . '/view/' . (int)$i['id']); }
function issue_label(array $i): string { return 'Volume ' . $i['volume'] . ', Issue ' . $i['issue_number']; }
/** Public PDF address:  /article/view/<id>/<id>.pdf  (article page = /article/view/<id>, issue page = /issue/view/<id>) */
/** Number used after the article ID in the PDF link (the old OJS galley number, e.g. 563 in /article/view/650/563.pdf); defaults to the article ID. */
function pdf_galley(array $a): int { if (setting('pdf_link_style', 'galley') === 'id') return (int)$a['id']; $g = (int)($a['pdf_galley_id'] ?? 0); return $g > 0 ? $g : (int)$a['id']; }
function pdf_url(array $a): string { return empty($a['pdf_file']) ? '' : url(article_prefix() . '/view/' . (int)$a['id'] . '/' . pdf_galley($a) . '.pdf'); }
/** Canonical PDF address of a published article by ID (or its landing page if it has no PDF), null if unknown. */
function pdf_target_by_id(int $id): ?string {
    $r = row("SELECT id, pdf_file, pdf_galley_id FROM articles WHERE id = ? AND status = 'published'", [$id]);
    if (!$r) return null;
    return $r['pdf_file'] ? pdf_url($r) : url(article_prefix() . '/view/' . (int)$r['id']);
}
function doi_link(string $doi): string { return 'https://doi.org/' . implode('/', array_map('rawurlencode', explode('/', $doi))); }
function upload_url(?string $f, string $dir = 'images'): string { return $f ? url('uploads/' . $dir . '/' . rawurlencode($f)) : ''; }

function get_current_issue(): ?array {
    $i = row("SELECT * FROM issues WHERE is_current = 1 AND status = 'published'");
    if ($i) return $i;
    // Fallback so the homepage is never empty: newest published issue
    return row("SELECT * FROM issues WHERE status = 'published' ORDER BY pub_year DESC, CAST(volume AS UNSIGNED) DESC, volume DESC, CAST(issue_number AS UNSIGNED) DESC, issue_number DESC LIMIT 1");
}
function issue_by_id(int $id, bool $onlyPublished = true): ?array {
    return row('SELECT * FROM issues WHERE id = ?' . ($onlyPublished ? " AND status = 'published'" : ''), [$id]);
}
function issue_by_slug(string $slug, bool $onlyPublished = true): ?array {
    return row('SELECT * FROM issues WHERE slug = ?' . ($onlyPublished ? " AND status = 'published'" : ''), [$slug]);
}
const ARTICLE_SELECT = 'SELECT a.*, i.volume AS i_volume, i.issue_number AS i_number, i.pub_year AS i_year, i.slug AS issue_slug, i.title AS issue_title, i.publication_date AS issue_date, i.status AS issue_status FROM articles a LEFT JOIN issues i ON i.id = a.issue_id ';

function attach_authors(array $articles): array {
    if (!$articles) return $articles;
    $ids = array_map(function ($a) { return (int)$a['id']; }, $articles);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $by = [];
    foreach (rows("SELECT * FROM article_authors WHERE article_id IN ($in) ORDER BY sort_order, id", $ids) as $au) { $by[$au['article_id']][] = $au; }
    foreach ($articles as &$a) { $a['authors'] = $by[$a['id']] ?? []; }
    unset($a);
    return $articles;
}
function issue_articles(int $issueId): array {
    $r = rows(ARTICLE_SELECT . "WHERE a.issue_id = ? AND a.status = 'published' ORDER BY a.sort_order, CAST(a.page_start AS UNSIGNED), a.id", [$issueId]);
    return attach_authors($r);
}
function recent_articles(int $n): array {
    $n = max(1, (int)$n);
    return attach_authors(rows(ARTICLE_SELECT . "WHERE a.status = 'published' ORDER BY a.publication_date DESC, a.id DESC LIMIT $n"));
}
function article_by_slug(string $slug, bool $any = false): ?array {
    $byId = (bool)preg_match('/^(\d+)a?$/', $slug, $mm);
    $a = row(ARTICLE_SELECT . 'WHERE ' . ($byId ? 'a.id = ?' : 'a.slug = ?') . ($any ? '' : " AND a.status = 'published'"), [$byId ? (int)$mm[1] : $slug]);
    if (!$a) return null;
    $a = attach_authors([$a])[0];
    $a['references'] = rows('SELECT * FROM article_references WHERE article_id = ? ORDER BY sort_order, id', [$a['id']]);
    return $a;
}
function article_has_issue(array $a): bool { return !empty($a['issue_id']) && ($a['issue_status'] ?? '') === 'published'; }
function article_pubdate(array $a): string {
    return !empty($a['publication_date']) ? (string)$a['publication_date'] : '';   // article date only; never the issue date
}
function authors_line(array $authors, string $sep = ', '): string {
    return implode($sep, array_map(function ($x) { return $x['full_name']; }, $authors));
}
function author_affiliation(array $au, bool $withCountry = false): string {
    return implode(', ', array_filter([$au['department'] ?? '', $au['institution'] ?? '', $au['city'] ?? '', $withCountry ? ($au['country'] ?? '') : ''], 'strlen'));
}
function keyword_list(?string $k): array {
    if (!$k) return [];
    return array_values(array_filter(array_map('trim', preg_split('/[;,\n]+/', $k)), 'strlen'));
}
function pages_label(array $a): string {
    if (($a['page_start'] ?? '') === '' ) return '';
    return $a['page_start'] . (($a['page_end'] ?? '') !== '' && $a['page_end'] !== $a['page_start'] ? '–' . $a['page_end'] : '');
}
function article_doi_url(array $a): string {
    if (empty($a['doi'])) return '';
    return !empty($a['doi_url']) ? $a['doi_url'] : doi_link($a['doi']);
}
function citation_text(array $a): string {
    $names = [];
    foreach ($a['authors'] as $au) { [$g, $s] = split_name($au['full_name']); $ini = ''; foreach (preg_split('/[\s\-]+/', $g, -1, PREG_SPLIT_NO_EMPTY) as $p) { $ini .= mb_strtoupper(mb_substr($p, 0, 1)) . '. '; } $names[] = trim($s . ($ini ? ', ' . trim($ini) : '')); }
    $n = count($names);
    $auth = $n > 1 ? implode(', ', array_slice($names, 0, -1)) . ', & ' . end($names) : ($names[0] ?? '');
    $year = substr(article_pubdate($a), 0, 4) ?: 'n.d.';
    $c = $auth . ' (' . $year . '). ' . rtrim($a['title'], '.') . '. ' . journal_abbrev();
    if (article_has_issue($a)) { $c .= ', ' . $a['i_volume'] . '(' . $a['i_number'] . ')'; }
    if (pages_label($a)) $c .= ', ' . pages_label($a);
    $c .= '.';
    if (!empty($a['doi'])) $c .= ' ' . article_doi_url($a);
    return $c;
}

// ---------- Menu ----------
function menu_href(array $m): string {
    if ($m['link_type'] === 'url') return $m['link_value'];
    if ($m['link_type'] === 'page') return url($m['link_value']);
    return url(ltrim($m['link_value'], '/'));
}
function menu_tree(): array {
    $all = rows('SELECT * FROM menus WHERE is_active = 1 ORDER BY sort_order, id');
    $top = []; $kids = [];
    $apcOn = function_exists('apc_enabled') && apc_enabled();
    foreach ($all as $m) { if (!$apcOn && $m['link_type'] !== 'url' && trim($m['link_value'], '/') === 'apc-payment') continue; if ($m['parent_id']) $kids[$m['parent_id']][] = $m; else $top[] = $m; }
    foreach ($top as &$t) { $t['children'] = $kids[$t['id']] ?? []; }
    return $top;
}

// ---------- Metadata (Google Scholar / Highwire, Dublin Core, OpenGraph, JSON-LD) ----------
function mt(string $name, ?string $content, string $attr = 'name'): string {
    if ($content === null || $content === '') return '';
    return '<meta ' . $attr . '="' . e($name) . '" content="' . e($content) . '">' . "\n";
}
function article_meta_tags(array $a): string {
    $jn = setting('journal_name', 'Journal');
    $canon = article_url($a);
    $date = article_pubdate($a);
    $o = '<link rel="canonical" href="' . e($canon) . '">' . "\n";
    $o .= mt('citation_title', $a['title']);
    foreach ($a['authors'] as $au) {
        $o .= mt('citation_author', $au['full_name']);
        $aff = author_affiliation($au);
        $o .= mt('citation_author_institution', $aff);
        if (!empty($au['orcid'])) $o .= mt('citation_author_orcid', 'https://orcid.org/' . $au['orcid']);
        if (!empty($au['is_corresponding']) && !empty($au['email'])) $o .= mt('citation_author_email', $au['email']);
    }
    if ($date) $o .= mt('citation_publication_date', str_replace('-', '/', $date));
    $o .= mt('citation_online_date', $date ? str_replace('-', '/', $date) : '');
    $o .= mt('citation_journal_title', $jn);
    $o .= mt('citation_journal_abbrev', journal_abbrev());
    $o .= mt('citation_publisher', setting('publisher_name'));
    $o .= mt('citation_issn', setting('issn_online') ?: setting('issn_print'));
    if (article_has_issue($a)) { $o .= mt('citation_volume', (string)$a['i_volume']); $o .= mt('citation_issue', (string)$a['i_number']); }
    $o .= mt('citation_firstpage', (string)$a['page_start']);
    $o .= mt('citation_lastpage', (string)$a['page_end']);
    $o .= mt('citation_doi', (string)$a['doi']);
    if (!empty($a['pdf_file'])) $o .= mt('citation_pdf_url', pdf_url($a));
    $o .= mt('citation_abstract_html_url', $canon);
    $o .= mt('citation_language', (string)$a['language']);
    foreach (keyword_list($a['keywords']) as $k) { $o .= mt('citation_keywords', $k); }
    foreach ($a['references'] ?? [] as $r) { $o .= mt('citation_reference', trim(preg_replace('/\s+/', ' ', $r['ref_text']))); }
    // Dublin Core
    $o .= '<link rel="schema.DC" href="http://purl.org/dc/elements/1.1/">' . "\n";
    $o .= mt('DC.title', $a['title']);
    foreach ($a['authors'] as $au) { $o .= mt('DC.creator', $au['full_name']); }
    foreach (keyword_list($a['keywords']) as $k) { $o .= mt('DC.subject', $k); }
    $o .= mt('DC.description', excerpt((string)$a['abstract'], 300));
    $o .= mt('DC.publisher', setting('publisher_name'));
    $o .= mt('DC.date', $date);
    $o .= mt('DC.type', 'Text.Serial.Journal');
    $o .= mt('DC.format', !empty($a['pdf_file']) ? 'application/pdf' : 'text/html');
    $o .= mt('DC.identifier', $a['doi'] ? 'doi:' . $a['doi'] : $canon);
    $o .= mt('DC.source', $jn);
    $o .= mt('DC.language', (string)$a['language']);
    $o .= mt('DC.rights', setting('license_name') ?: setting('copyright_statement'));
    // Open Graph
    $o .= mt('og:type', 'article', 'property') . mt('og:title', $a['title'], 'property') . mt('og:url', $canon, 'property');
    $o .= mt('og:site_name', $jn, 'property') . mt('og:description', excerpt((string)$a['abstract'], 200), 'property');
    // JSON-LD
    $ld = ['@context' => 'https://schema.org', '@type' => 'ScholarlyArticle', 'headline' => $a['title'], 'name' => $a['title'], 'url' => $canon,
        'inLanguage' => $a['language'], 'isPartOf' => ['@type' => 'Periodical', 'name' => $jn]];
    if (setting('issn_online') || setting('issn_print')) $ld['isPartOf']['issn'] = setting('issn_online') ?: setting('issn_print');
    if ($date) $ld['datePublished'] = $date;
    if ($a['abstract']) $ld['abstract'] = excerpt((string)$a['abstract'], 1000);
    if ($a['doi']) { $ld['identifier'] = ['@type' => 'PropertyValue', 'propertyID' => 'DOI', 'value' => $a['doi']]; $ld['sameAs'] = article_doi_url($a); }
    if ($a['keywords']) $ld['keywords'] = implode(', ', keyword_list($a['keywords']));
    $ld['author'] = [];
    foreach ($a['authors'] as $au) {
        $p = ['@type' => 'Person', 'name' => $au['full_name']];
        if ($au['institution']) { $p['affiliation'] = ['@type' => 'Organization', 'name' => author_affiliation($au)]; if (valid_ror((string)($au['ror_id'] ?? ''))) $p['affiliation']['sameAs'] = 'https://ror.org/' . $au['ror_id']; }
        if ($au['orcid']) $p['sameAs'] = 'https://orcid.org/' . $au['orcid'];
        $ld['author'][] = $p;
    }
    if (setting('publisher_name')) $ld['publisher'] = ['@type' => 'Organization', 'name' => setting('publisher_name')];
    if (!empty($a['pdf_file'])) $ld['encoding'] = ['@type' => 'MediaObject', 'contentUrl' => pdf_url($a), 'encodingFormat' => 'application/pdf'];
    if (article_has_issue($a)) { $ld['volumeNumber'] = (string)$a['i_volume']; $ld['issueNumber'] = (string)$a['i_number']; }
    if ($a['page_start']) { $ld['pageStart'] = $a['page_start']; if ($a['page_end']) $ld['pageEnd'] = $a['page_end']; }
    if (setting('license_url')) $ld['license'] = setting('license_url');
    $o .= '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
    return $o;
}

function ensure_board_table(): void {
    q("CREATE TABLE IF NOT EXISTS board_members (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, board_type ENUM('editorial','reviewer') NOT NULL DEFAULT 'editorial',
      section VARCHAR(120) NOT NULL DEFAULT '', full_name VARCHAR(190) NOT NULL, designation VARCHAR(190) NULL, department VARCHAR(190) NULL,
      institution VARCHAR(255) NULL, country VARCHAR(120) NULL, email VARCHAR(190) NULL, show_email TINYINT(1) NOT NULL DEFAULT 0,
      orcid VARCHAR(40) NULL, profile_url VARCHAR(255) NULL, photo VARCHAR(255) NULL, bio TEXT NULL, sort_order INT NOT NULL DEFAULT 0,
      is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_board (board_type, is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function pdf_label(array $a): string { $l = trim((string)($a['pdf_label'] ?? '')); return $l !== '' ? $l : 'PDF'; }
/** Link to the direct .pdf file; label is configurable and the browser saves it under the originally uploaded file name. */
function pdf_link(array $a, string $class = ''): string {
    if (empty($a['pdf_file'])) return '';
    return '<a' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' href="' . e(pdf_url($a)) . '" target="_blank" rel="noopener">' . e(pdf_label($a)) . '</a>';
}
function ensure_article_columns(): void {
    $cols = array_column(rows('SHOW COLUMNS FROM articles'), 'Field');
    if (!in_array('pdf_original_name', $cols, true)) q('ALTER TABLE articles ADD COLUMN pdf_original_name VARCHAR(255) NULL AFTER pdf_file');
    if (!in_array('pdf_label', $cols, true)) q('ALTER TABLE articles ADD COLUMN pdf_label VARCHAR(120) NULL AFTER pdf_original_name');
    $ac = array_column(rows('SHOW COLUMNS FROM article_authors'), 'Field');
    if (!in_array('ror_id', $ac, true)) q('ALTER TABLE article_authors ADD COLUMN ror_id VARCHAR(20) NULL AFTER country');
    ensure_highlights_table(); ensure_indexing_table(); ensure_board_table(); ensure_messages_table(); ensure_submissions_table(); ensure_journals_table();
    if (!in_array('article_code', $cols, true)) q('ALTER TABLE articles ADD COLUMN article_code VARCHAR(60) NULL AFTER pdf_galley_id');
    if (!in_array('author_mail_sent', $cols, true)) q('ALTER TABLE articles ADD COLUMN author_mail_sent DATETIME NULL AFTER article_code');
    $ic = rows('SHOW COLUMNS FROM issues'); $icn = array_column($ic, 'Field'); $ict = array_column($ic, 'Type', 'Field');
    if (stripos((string)($ict['volume'] ?? ''), 'int') !== false) q('ALTER TABLE issues MODIFY volume VARCHAR(30) NOT NULL, MODIFY issue_number VARCHAR(30) NOT NULL');
    if (!in_array('is_special', $icn, true)) q('ALTER TABLE issues ADD COLUMN is_special TINYINT(1) NOT NULL DEFAULT 0 AFTER issue_number');
    foreach (rows('SHOW COLUMNS FROM highlights') as $hc) { if ($hc['Field'] === 'title' && $hc['Default'] === null) { try { q("ALTER TABLE highlights MODIFY title VARCHAR(255) NOT NULL DEFAULT ''"); } catch (Throwable $e) {} } }
    if (!in_array('pdf_galley_id', $cols, true)) q('ALTER TABLE articles ADD COLUMN pdf_galley_id INT UNSIGNED NULL AFTER pdf_label');
    // publication certificate details (additive; existing data untouched)
    if (!in_array('certificate_no', $cols, true)) q('ALTER TABLE articles ADD COLUMN certificate_no VARCHAR(80) NULL');
    if (!in_array('paper_id', $cols, true)) q('ALTER TABLE articles ADD COLUMN paper_id VARCHAR(80) NULL');
    ensure_certificates_table(); ensure_id_registry();
    ensure_cert_schema();
    ensure_apc_schema();
    ensure_infocards_table();
    ensure_roles_schema();
    ensure_reviews_schema();
}
/** Append-only history of every Certificate No. / Paper ID ever entered. Rows are never updated or deleted (no foreign key, so deleting an article keeps its history). */
function ensure_certificates_table(): void {
    q("CREATE TABLE IF NOT EXISTS article_certificates (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      article_id INT UNSIGNED NULL,
      certificate_no VARCHAR(80) NOT NULL DEFAULT '',
      paper_id VARCHAR(80) NOT NULL DEFAULT '',
      article_title VARCHAR(500) NOT NULL DEFAULT '',
      article_url VARCHAR(500) NOT NULL DEFAULT '',
      entered_by VARCHAR(60) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_cert_no (certificate_no), KEY idx_cert_pid (paper_id), KEY idx_cert_article (article_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function svg_wrap(string $s, int $width, int $maxLines): array {
    $lines = []; $cur = '';
    foreach (preg_split('/\s+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if ($cur !== '' && mb_strlen($cur . ' ' . $w) > $width) { $lines[] = $cur; $cur = $w; } else { $cur = ($cur === '' ? $w : $cur . ' ' . $w); }
    }
    if ($cur !== '') $lines[] = $cur;
    if (count($lines) > $maxLines) { $lines = array_slice($lines, 0, $maxLines); $lines[$maxLines - 1] = rtrim($lines[$maxLines - 1], ' ,.;:') . '…'; }
    return $lines;
}
/** Issue cover: the uploaded image if the file exists, otherwise a cover drawn from the journal / volume / issue text. */
function issue_cover(array $i): string {
    $alt = 'Cover of ' . issue_label($i);
    if (!empty($i['cover_image']) && is_file(APP_ROOT . '/uploads/images/' . basename($i['cover_image']))) {
        return '<img class="cover" loading="lazy" src="' . e(upload_url($i['cover_image'])) . '" alt="' . e($alt) . '">';
    }
    $short = mb_strtoupper(setting('journal_short_name') ?: mb_substr(setting('journal_name', 'Journal'), 0, 8));
    $big = mb_strlen($short) > 9 ? 30 : (mb_strlen($short) > 6 ? 40 : 52);
    $o = '<svg class="cover cover-svg" viewBox="0 0 300 400" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . e($alt) . '">';
    $o .= '<rect width="300" height="400" fill="#14365d"/><rect width="300" height="16" fill="#d9b44a"/><rect y="384" width="300" height="16" fill="#d9b44a"/>';
    $o .= '<text x="150" y="92" text-anchor="middle" font-family="Georgia,serif" font-weight="700" font-size="' . $big . '" letter-spacing="4" fill="#ffffff">' . e($short) . '</text>';
    $y = 122; foreach (svg_wrap(setting('journal_name'), 26, 3) as $ln) { $o .= '<text x="150" y="' . $y . '" text-anchor="middle" font-family="Georgia,serif" font-size="14" fill="#cfdcec">' . e($ln) . '</text>'; $y += 19; }
    $o .= '<rect x="110" y="196" width="80" height="3" fill="#d9b44a"/>';
    $o .= '<text x="150" y="240" text-anchor="middle" font-family="Georgia,serif" font-size="28" fill="#ffffff">VOLUME ' . e(mb_strtoupper((string)$i['volume'])) . '</text>';
    $o .= '<text x="150" y="278" text-anchor="middle" font-family="Georgia,serif" font-size="28" fill="#ffffff">ISSUE ' . e(mb_strtoupper((string)$i['issue_number'])) . '</text>';
    $y = 316; foreach (svg_wrap((string)$i['title'], 24, 2) as $ln) { $o .= '<text x="150" y="' . $y . '" text-anchor="middle" font-family="Georgia,serif" font-size="16" fill="#f1e6b8">' . e($ln) . '</text>'; $y += 20; }
    $o .= '<text x="150" y="370" text-anchor="middle" font-family="Georgia,serif" font-size="20" fill="#d9b44a">' . (int)$i['pub_year'] . '</text></svg>';
    return $o;
}

/** Footer right-hand block (Flag Counter code). Empty string = nothing shown. Default = the Flag Counter used on the old site. */
function footer_right_default(): string {
    return '<strong style="font-size:16px;color:#000000">Visitors</strong><p style="margin:10px 0 0"><a href="https://info.flagcounter.com/kFKW"><img src="https://s01.flagcounter.com/count2/kFKW/bg_FFFFFF/txt_000000/border_FFFFFF/columns_2/maxflags_12/viewers_0/labels_1/pageviews_1/flags_0/percent_0/" alt="Flag Counter" border="0"></a></p>';
}
function footer_right_html(): string { $s = settings_all(); return array_key_exists('footer_right_html', $s) ? (string)$s['footer_right_html'] : footer_right_default(); }

function ensure_indexing_table(): void {
    q("CREATE TABLE IF NOT EXISTS indexing_partners (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, url VARCHAR(255) NULL, logo VARCHAR(255) NULL,
      sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, KEY idx_index_active (is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function indexing_list(): array {
    try { return rows('SELECT * FROM indexing_partners WHERE is_active = 1 ORDER BY sort_order, id'); }
    catch (PDOException $e) { try { ensure_indexing_table(); } catch (Throwable $e2) {} return []; }
}
/** Right-hand "Indexing" block (logos in a 2-column grid; text badge when an entry has no logo). */
function render_indexing(): void {
    $list = indexing_list();
    if (!$list) return;
    echo '<section class="card"><h2>Indexing</h2><div class="idx-grid">';
    foreach ($list as $x) {
        $inner = ($x['logo'] && is_file(APP_ROOT . '/uploads/images/' . basename($x['logo'])))
            ? '<img src="' . e(upload_url($x['logo'])) . '" alt="' . e($x['name']) . '" loading="lazy">' : e($x['name']);
        echo $x['url'] ? '<a class="idx" href="' . e($x['url']) . '" target="_blank" rel="noopener" title="' . e($x['name']) . '">' . $inner . '</a>' : '<span class="idx" title="' . e($x['name']) . '">' . $inner . '</span>';
    }
    echo '</div></section>';
}

function ensure_highlights_table(): void {
    q("CREATE TABLE IF NOT EXISTS highlights (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, label VARCHAR(60) NOT NULL DEFAULT 'Call for Papers', title VARCHAR(255) NOT NULL, body MEDIUMTEXT NULL,
      deadline VARCHAR(120) NULL, link_url VARCHAR(255) NULL, link_text VARCHAR(80) NULL, image VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_hl_active (is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $cols = array_column(rows('SHOW COLUMNS FROM highlights'), 'Field');
    if (!in_array('image', $cols, true)) q('ALTER TABLE highlights ADD COLUMN image VARCHAR(255) NULL AFTER link_text');
}
function highlights_list(): array {
    try { return rows('SELECT * FROM highlights WHERE is_active = 1 ORDER BY sort_order, id'); }
    catch (PDOException $e) { try { ensure_highlights_table(); } catch (Throwable $e2) {} return []; }
}
/** Front-page highlight cards (Call for Papers etc.), managed in Admin -> Highlights. */
function render_highlights(): void {
    $list = highlights_list();
    if (!$list) return;
    echo '<section class="highlights" aria-label="Highlights">';
    foreach ($list as $h) {
        $img = (!empty($h['image']) && is_file(APP_ROOT . '/uploads/images/' . basename($h['image']))) ? '<img class="hl-img" src="' . e(upload_url($h['image'])) . '" alt="' . e($h['title']) . '" loading="lazy">' : '';
        echo '<article class="hl"><div class="hl-wrap">' . $img . '<div class="hl-text"><span class="hl-label">' . e($h['label']) . '</span>' . (trim((string)$h['title']) !== '' ? '<h2 class="hl-title">' . e($h['title']) . '</h2>' : '');
        if ($h['deadline']) echo '<p class="hl-deadline">' . e($h['deadline']) . '</p>';
        if (trim((string)$h['body']) !== '') echo '<div class="hl-body prose">' . clean_html((string)$h['body']) . '</div>';
        if ($h['link_url']) echo '<p><a class="btn btn-accent" href="' . e($h['link_url']) . '">' . e($h['link_text'] ?: 'Read more') . '</a></p>';
        echo '</div></div></article>';
    }
    echo '</section>';
}
/** Small ROR icon linking to the institution's ROR page (as in OJS). */
function ror_link(array $au): string {
    $r = (string)($au['ror_id'] ?? '');
    if (!valid_ror($r)) return '';
    return ' <a class="ror" href="https://ror.org/' . e($r) . '" target="_blank" rel="noopener" title="ROR: ' . e('https://ror.org/' . $r) . '"><img src="' . e(asset('img/ror.svg')) . '" alt="ROR"></a>';
}

/** ISO abbreviation, e.g. "Int. J. Sci. Soc. Sci. Res." (falls back to the short name, then the full name). */
function journal_abbrev(): string { return setting('journal_abbreviation') ?: (setting('journal_short_name') ?: setting('journal_name', 'Journal')); }

/** Downloadable manuscript templates: label => file in uploads/templates (Word and LaTeX). */
function manuscript_templates(): array {
    $dir = APP_ROOT . '/uploads/templates/';
    $w = setting('manuscript_template') ?: (is_file($dir . 'manuscript-template.docx') ? 'manuscript-template.docx' : '');
    $l = setting('manuscript_template_latex') ?: (is_file($dir . 'manuscript-template.tex') ? 'manuscript-template.tex' : '');
    $out = [];
    if ($w !== '' && is_file($dir . basename($w))) $out['Download MS Word template'] = $w;
    if ($l !== '' && is_file($dir . basename($l))) $out['Download LaTeX template'] = $l;
    return $out;
}

/** Copyright form file name (uploaded in Journal Settings -> Submission & Contact, or the bundled default), '' if none. */
function copyright_form_file(): string {
    $dir = APP_ROOT . '/uploads/templates/';
    $c = setting('copyright_form') ?: (is_file($dir . 'copyright-form.docx') ? 'copyright-form.docx' : '');
    return ($c !== '' && is_file($dir . basename($c))) ? basename($c) : '';
}
/** Download links for the sidebar card and the submit page: list of [label, url] (Copyright Form, MS Word Template, LaTeX Template). */
function download_links(): array {
    $o = []; $c = copyright_form_file();
    if ($c !== '') $o[] = ['Copyright Form', upload_url($c, 'templates')];
    foreach (manuscript_templates() as $label => $file) { $o[] = [strpos($label, 'LaTeX') !== false ? 'LaTeX Template' : 'MS Word Template', upload_url(basename($file), 'templates')]; }
    return $o;
}

function ensure_journals_table(): void {
    q("CREATE TABLE IF NOT EXISTS our_journals (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, url VARCHAR(500) NOT NULL,
      sort_order INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, open_new TINYINT(1) NOT NULL DEFAULT 1,
      KEY idx_journals_active (is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
/** Journals shown in the "Our Journals" menu tab (managed in Admin -> Our Journals). Empty when the tab is switched off. */
function our_journals_list(): array {
    if (setting('our_journals_enabled', '1') === '0') return [];
    try { return rows('SELECT * FROM our_journals WHERE is_active = 1 ORDER BY sort_order, id'); }
    catch (PDOException $e) { try { ensure_journals_table(); } catch (Throwable $e2) {} return []; }
}

/** Admin-chosen colour as #rgb / #rrggbb, or the default if the stored value is not a valid hex code. */
function theme_color(string $key, string $default): string {
    $v = trim(setting($key));
    return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v) ? $v : $default;
}

function color_defaults(): array {
    return ['header_bg_color' => '#2B5336', 'menu_bg_color' => '#14365d', 'menu_text_color' => '#ffffff', 'issn_hover_color' => '#ffffff',
            'footer_bg_color' => '#ffffff', 'footer_text_color' => '#5d6b7a', 'marquee_bg' => '#fff3cd', 'marquee_color' => '#7a4b00', 'toc_title_color' => '#14365d', 'toc_title_hover_color' => '#c2570c'];
}
function marquee_presets(): array {   // name => [background, text, label background]
    return ['amber' => ['#fff3cd', '#7a4b00', '#c2570c'], 'green' => ['#e3f4e8', '#17492b', '#2B5336'], 'blue' => ['#e3eefb', '#10305a', '#14365d'],
            'red' => ['#fde8e8', '#7f1d1d', '#b91c1c'], 'dark' => ['#1d2733', '#f1f5f9', '#c2570c']];
}
/** Scrolling text strip above the journal name on the front page. One message per line; "text | https://link" makes it clickable. */
function render_marquee(): void {
    if (setting('marquee_enabled', '0') !== '1') return;
    $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', setting('marquee_text'))), 'strlen'));
    if (!$lines) return;
    $style = setting('marquee_style', 'amber'); $pre = marquee_presets();
    if (isset($pre[$style])) { [$bg, $fg, $lb] = $pre[$style]; }
    else { $bg = theme_color('marquee_bg', '#fff3cd'); $fg = theme_color('marquee_color', '#7a4b00'); $lb = $fg; }
    $speed = max(8, min(200, (int)setting('marquee_speed', '35')));
    $items = '';
    foreach ($lines as $l) {
        $p = array_map('trim', explode('|', $l, 2));
        $items .= '<span class="mq-item">' . (isset($p[1]) && preg_match('~^(https?://|/)~i', $p[1]) ? '<a href="' . e($p[1]) . '">' . e($p[0]) . '</a>' : e($p[0])) . '</span>';
    }
    echo '<div class="marquee" style="--mq-bg:' . e($bg) . ';--mq-fg:' . e($fg) . ';--mq-lb:' . e($lb) . ';--mq-speed:' . $speed . 's" role="marquee" aria-label="Announcements">';
    if (setting('marquee_label', 'Latest') !== '') echo '<span class="mq-label">' . e(setting('marquee_label', 'Latest')) . '</span>';
    echo '<div class="mq-track"><div class="mq-move">' . $items . $items . '</div></div></div>';
}

function ensure_messages_table(): void {
    q("CREATE TABLE IF NOT EXISTS contact_messages (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, country VARCHAR(120) NULL, message TEXT NOT NULL,
      ip VARCHAR(45) NULL, user_agent VARCHAR(255) NULL, is_read TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_cm_read (is_read, created_at), KEY idx_cm_ip (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
/** Signed time stamp for the public forms (no session needed): the form must be at least 3 s old and at most 2 h old. */
function form_token(int $ts): string { return hash_hmac('sha256', (string)$ts, (string)cfg('db_name') . '|' . (string)cfg('db_pass') . '|contact'); }

function ensure_submissions_table(): void {
    q("CREATE TABLE IF NOT EXISTS submissions (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ref_code VARCHAR(30) NULL, author_name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, country VARCHAR(120) NULL,
      institution VARCHAR(255) NULL, title VARCHAR(500) NOT NULL, keywords VARCHAR(400) NULL, abstract TEXT NULL, file_name VARCHAR(255) NULL, file_stored VARCHAR(255) NULL,
      file_size INT UNSIGNED NOT NULL DEFAULT 0, status ENUM('new','under_review','accepted','rejected','withdrawn') NOT NULL DEFAULT 'new', admin_note TEXT NULL, ip VARCHAR(45) NULL,
      user_agent VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_sub_status (status, created_at), KEY idx_sub_ip (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $sc = array_column(rows('SHOW COLUMNS FROM submissions'), 'Field');
    if (!in_array('review_mail_sent', $sc, true)) q('ALTER TABLE submissions ADD COLUMN review_mail_sent DATETIME NULL');
    if (!in_array('accept_mail_sent', $sc, true)) q('ALTER TABLE submissions ADD COLUMN accept_mail_sent DATETIME NULL');
}
// ---------- Article ID / PDF link number: high-water marks that survive deletions and backup restores ----------
function ensure_id_registry(): void {
    q("CREATE TABLE IF NOT EXISTS id_registry (kind VARCHAR(20) NOT NULL PRIMARY KEY, max_value BIGINT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function registry_note(string $kind, int $v): void {
    if ($v < 1) return;
    q('INSERT INTO id_registry (kind, max_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE max_value = GREATEST(max_value, VALUES(max_value)), updated_at = NOW()', [$kind, $v]);
}
/** Reads the highest article id and PDF link number out of SQL text (backup / import). Returns ['article' => n, 'pdf' => n]. */
function scan_sql_ids(string $sql): array {
    $res = ['article' => 0, 'pdf' => 0];
    if (!preg_match_all('/INSERT\s+INTO\s+`?articles`?\s*\(([^)]*)\)\s*VALUES\s*\(/i', $sql, $mm, PREG_OFFSET_CAPTURE)) return $res;
    foreach ($mm[0] as $k => $m) {
        $cols = array_map(function ($c) { return strtolower(trim($c, " `\t\r\n")); }, explode(',', $mm[1][$k][0]));
        $pos = $m[1] + strlen($m[0]);
        foreach (['id' => 'article', 'pdf_galley_id' => 'pdf'] as $col => $key) {
            $i = array_search($col, $cols, true); if ($i === false) continue;
            $res[$key] = max($res[$key], (int)sql_value_at($sql, $pos, $i));
        }
    }
    return $res;
}
/** Value (unquoted) of the $idx-th item of a VALUES (...) list starting at $pos. */
function sql_value_at(string $sql, int $pos, int $idx): string {
    $n = strlen($sql); $cur = 0;
    while ($pos < $n) {
        while ($pos < $n && ctype_space($sql[$pos])) $pos++;
        $v = '';
        if ($pos < $n && ($sql[$pos] === "'" || $sql[$pos] === '"')) {
            $q = $sql[$pos]; $pos++;
            while ($pos < $n) { if ($sql[$pos] === '\\') { $v .= $sql[$pos + 1] ?? ''; $pos += 2; continue; } if ($sql[$pos] === $q) { if (($sql[$pos + 1] ?? '') === $q) { $v .= $q; $pos += 2; continue; } $pos++; break; } $v .= $sql[$pos]; $pos++; }
        } else { $st = $pos; while ($pos < $n && $sql[$pos] !== ',' && $sql[$pos] !== ')') $pos++; $v = trim(substr($sql, $st, $pos - $st)); }
        if ($cur === $idx) return $v;
        while ($pos < $n && ctype_space($sql[$pos])) $pos++;
        if ($pos < $n && $sql[$pos] === ',') $pos++; else break;
        $cur++;
    }
    return '';
}
/** Remember the ids found in uploaded SQL (call before a restore/import runs). */
function registry_note_sql(string $sql): void {
    try { $r = scan_sql_ids($sql); registry_note('article', $r['article']); registry_note('pdf', $r['pdf']); } catch (Throwable $e) {}
}
/** Highest ids known from: articles table, AUTO_INCREMENT, certificate history, registry, and any .sql backup files stored in the site folders. */
function id_highwater(): array {
    ensure_id_registry();
    $art = (int)val('SELECT COALESCE(MAX(id),0) FROM articles'); $pdf = (int)val('SELECT COALESCE(MAX(pdf_galley_id),0) FROM articles');
    try { $st = row("SHOW TABLE STATUS LIKE 'articles'"); if ($st && !empty($st['Auto_increment'])) $art = max($art, (int)$st['Auto_increment'] - 1); } catch (Throwable $e) {}
    try { $art = max($art, (int)val('SELECT COALESCE(MAX(article_id),0) FROM article_certificates')); } catch (Throwable $e) {}
    foreach (rows('SELECT kind, max_value FROM id_registry') as $r) { if ($r['kind'] === 'article') $art = max($art, (int)$r['max_value']); if ($r['kind'] === 'pdf') $pdf = max($pdf, (int)$r['max_value']); }
    $files = array_merge(glob(APP_ROOT . '/*.sql') ?: [], glob(APP_ROOT . '/uploads/*.sql') ?: [], glob(APP_ROOT . '/uploads/*/*.sql') ?: [], glob(APP_DIR . '/*.sql') ?: [], glob(APP_DIR . '/*/*.sql') ?: []);
    foreach (array_slice(array_unique($files), 0, 20) as $f) {
        if (!is_file($f) || filesize($f) > 40 * 1048576) continue;
        $r = scan_sql_ids((string)@file_get_contents($f)); $art = max($art, $r['article']); $pdf = max($pdf, $r['pdf']);
    }
    return ['article' => $art, 'pdf' => $pdf];
}
/** Manuscripts are kept OUTSIDE the public folders (app/ is blocked by .htaccess); only the admin can download them. */
function submission_dir(): string {
    $d = APP_DIR . '/submissions';
    if (!is_dir($d)) { @mkdir($d, 0755, true); @file_put_contents($d . '/index.html', '<!doctype html><title>403</title>'); @file_put_contents($d . '/.htaccess', "Require all denied\n"); }
    return $d;
}
function ini_bytes(string $v): int {
    $v = trim($v); $n = (int)$v; $u = strtolower(substr($v, -1));
    if ($u === 'g') $n *= 1073741824; elseif ($u === 'm') $n *= 1048576; elseif ($u === 'k') $n *= 1024;
    return $n;
}
/** Largest manuscript allowed: the setting (max 20 MB) but never more than the server (php.ini) allows. */
function manuscript_max_bytes(): int {
    $s = min(20, max(1, (int)setting('submission_max_mb', '20'))) * 1048576;
    foreach ([ini_bytes((string)ini_get('upload_max_filesize')), ini_bytes((string)ini_get('post_max_size'))] as $p) { if ($p > 0) $s = min($s, $p); }
    return $s;
}
function manuscript_sniff(string $path, string $ext): bool {
    $h = @file_get_contents($path, false, null, 0, 4096);
    if ($h === false || $h === '') return false;
    switch ($ext) {
        case 'pdf': return strncmp($h, '%PDF-', 5) === 0;
        case 'docx': case 'zip': return strncmp($h, "PK\x03\x04", 4) === 0;
        case 'doc': return strncmp($h, "\xD0\xCF\x11\xE0", 4) === 0;
        case 'tex': return preg_match('/[\x00-\x08\x0E-\x1F]/', $h) === 0;
    }
    return false;
}
function submission_status_label(string $s): string {
    return ['new' => 'New', 'under_review' => 'Under review', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'][$s] ?? $s;
}

// ---------- page layout options (Admin > Page Layouts) ----------
/** Layout of the author block on the article page: stacked | grid | numbered | inline. */
function author_layout(): string { $v = setting('article_author_layout', 'stacked'); return in_array($v, ['stacked', 'grid', 'numbered', 'inline'], true) ? $v : 'stacked'; }
/** How many references are shown before the "Show More" button (0 = all). */
function refs_initial(): int { return max(0, min(500, (int)setting('article_refs_initial', '5'))); }
function contact_layout(): string { return setting('contact_layout', 'rows') === 'columns' ? 'columns' : 'rows'; }
/** Size class for a journal name so that long names fit the header / intro box: s, m, l, x. */
function name_tier(string $n): string { $l = mb_strlen(trim($n)); return $l <= 32 ? 's' : ($l <= 55 ? 'm' : ($l <= 80 ? 'l' : 'x')); }
function intro_autofit(): bool { return setting('home_intro_autofit', 'on') !== 'off'; }
function intro_align(): string { return setting('home_intro_align', 'left') === 'center' ? 'center' : 'left'; }

// ---------- homepage cards: Announcement Cards and Additional Information Cards (each card holds several items) ----------
function ensure_infocards_table(): void {
    static $done = false;
    if ($done) return;
    if (setting('infocards_schema_v2') === '1') { $done = true; return; }
    $done = true;
    q("CREATE TABLE IF NOT EXISTS home_info_cards (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      label VARCHAR(120) NOT NULL,
      value VARCHAR(120) NOT NULL DEFAULT '',
      note VARCHAR(255) NULL,
      link_url VARCHAR(255) NULL,
      accent VARCHAR(7) NULL,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      sort_order INT NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      KEY idx_card_order (is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $cols = array_column(rows('SHOW COLUMNS FROM home_info_cards'), 'Field');
    $legacy = !in_array('kind', $cols, true);
    foreach (['kind' => "VARCHAR(12) NOT NULL DEFAULT 'announcement'", 'layout' => "VARCHAR(8) NOT NULL DEFAULT 'single'", 'visibility' => "VARCHAR(8) NOT NULL DEFAULT 'home'"] as $c => $def) {
        if (!in_array($c, $cols, true)) q("ALTER TABLE home_info_cards ADD COLUMN `$c` $def");
    }
    q("CREATE TABLE IF NOT EXISTS home_info_card_items (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      card_id INT UNSIGNED NOT NULL,
      title VARCHAR(160) NOT NULL DEFAULT '',
      description TEXT NULL,
      link_url VARCHAR(255) NULL,
      image VARCHAR(255) NULL,
      sort_order INT NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_item_card (card_id, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if ($legacy) {   // cards made before items existed: they become Additional Information Cards with one item (nothing is lost)
        q("UPDATE home_info_cards SET kind = 'info'");
        foreach (rows('SELECT id, value, note, link_url FROM home_info_cards') as $c) {
            if ((string)$c['value'] !== '' || (string)$c['note'] !== '' || (string)$c['link_url'] !== '') q('INSERT INTO home_info_card_items (card_id, title, description, link_url, sort_order) VALUES (?,?,?,?,1)', [$c['id'], $c['value'], $c['note'], $c['link_url']]);
        }
    }
    save_setting('infocards_schema_v2', '1');
}
/** Cards for a place: 'home' (above Announcements) or 'article' (article landing pages, Additional Information Cards only), with their items. */
function info_cards_for(string $where): array {
    try { ensure_infocards_table(); } catch (Throwable $e) { return []; }
    if ($where === 'article') $cards = rows("SELECT * FROM home_info_cards WHERE is_active = 1 AND kind = 'info' AND visibility IN ('article', 'both') ORDER BY sort_order, id");
    else $cards = rows("SELECT * FROM home_info_cards WHERE is_active = 1 AND visibility IN ('home', 'both') ORDER BY (kind = 'info'), sort_order, id");
    if (!$cards) return [];
    $ids = array_map('intval', array_column($cards, 'id'));
    $by = [];
    foreach (rows('SELECT * FROM home_info_card_items WHERE card_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY sort_order, id', $ids) as $it) $by[(int)$it['card_id']][] = $it;
    $out = [];
    foreach ($cards as $c) { if (!empty($by[(int)$c['id']])) { $c['items'] = $by[(int)$c['id']]; $out[] = $c; } }
    return $out;
}
/** Prints the cards: above the Announcements card on the home page, or at the top of the article landing page sidebar. */
function render_info_cards(string $where = 'home'): void {
    if ($where === 'home' && setting('home_cards_enabled', '1') === '0') return;
    foreach (info_cards_for($where) as $c) {
        $style = preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c['accent']) ? ' style="--ic:' . e($c['accent']) . '"' : '';
        echo '<section class="xcard ' . ($c['layout'] === 'two' ? 'xc-two' : 'xc-single') . '"' . $style . '><h2 class="xc-title">' . e($c['label']) . '</h2><div class="xc-items">';
        foreach ($c['items'] as $it) {
            $img = ($it['image'] && is_file(APP_ROOT . '/uploads/images/' . basename((string)$it['image']))) ? '<img class="xc-img" loading="lazy" decoding="async" src="' . e(upload_url($it['image'])) . '" alt="">' : '';
            $t = (string)$it['title'] !== '' ? e($it['title']) : '';
            if ($t !== '' && $it['link_url']) $t = '<a href="' . e($it['link_url']) . '" target="_blank" rel="noopener">' . $t . '</a>';
            echo '<div class="xc-item">' . $img . '<div class="xc-body">' . ($t !== '' ? '<strong class="xc-it">' . $t . '</strong>' : '')
                . ((string)$it['description'] !== '' ? '<p class="xc-id">' . nl2br(e($it['description'])) . '</p>' : '')
                . ($t === '' && $it['link_url'] ? '<a class="xc-link" href="' . e($it['link_url']) . '" target="_blank" rel="noopener">Open link</a>' : '') . '</div></div>';
        }
        echo '</div></section>';
    }
}

/** Adds the Publisher role (appended to the ENUM, existing accounts keep their role). */
function ensure_roles_schema(): void {
    static $done = false;
    if ($done) return;
    if (setting('roles_schema_v1') === '1') { $done = true; return; }
    $done = true;
    $c = row("SHOW COLUMNS FROM administrators LIKE 'role'");
    if ($c && stripos((string)$c['Type'], 'publisher') === false) q("ALTER TABLE administrators MODIFY role ENUM('admin','editor','publisher') NOT NULL DEFAULT 'admin'");
    save_setting('roles_schema_v1', '1');
}
