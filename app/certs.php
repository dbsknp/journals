<?php
// Certificate generators (transferred unchanged from the ShiMej portal), journal profiles (one per journal),
// permanent certificate history, per-journal numbering rules and journal branding (hero image + banner).

// ---------- the 3 ShiMej generators (templates live in app/certgen and are served unchanged) ----------
function cert_generators(): array {
    return [
        'ijsssr' => ['label' => 'IJSSSR Certificate Generator', 'file' => 'ijsssr.html'],
        'ijeir'  => ['label' => 'IJEIR Certificate Generator',  'file' => 'ijeir.html'],
        'ijsesr' => ['label' => 'IJSESR Certificate Generator', 'file' => 'ijsesr.html'],
    ];
}
function certgen_dir(): string { return APP_DIR . '/certgen'; }
function cert_gen_local_url(string $k): string { return url('certificate-generator/' . $k); }
/** Address used for the generator: the address typed in Certificate Settings (e.g. the ShiMej portal link) or the built-in page. */
function cert_gen_url(string $k): string { $o = trim(setting('cert_gen_url_' . $k)); return $o !== '' ? $o : cert_gen_local_url($k); }
function cert_gen_on(string $k): bool { return setting('cert_gen_' . $k . '_on', '1') !== '0'; }
function cert_gen_label(string $k): string { return setting('cert_gen_' . $k . '_label') ?: (cert_generators()[$k]['label'] ?? $k); }

/** Default certificate configuration of the three journals (editable in Admin → Certificate Settings). */
function journal_profile_defaults(): array {
    return [
        'ijsssr' => ['name' => 'International Journal of Science and Social Science Research', 'short' => 'IJSSSR', 'prefix' => 'IJSSSR',
            'no_re' => '', 'pid_re' => '', 'no_ex' => '', 'pid_ex' => ''],
        'ijeir' => ['name' => 'International Journal of Educational Innovations and Research', 'short' => 'IJEIR', 'prefix' => 'IJEIR',
            'no_re' => '', 'pid_re' => '', 'no_ex' => '', 'pid_ex' => ''],
        'ijsesr' => ['name' => 'International Journal of Science and Engineering Science Research', 'short' => 'IJSESR', 'prefix' => 'IJSESR',
            'no_re' => '', 'pid_re' => '', 'no_ex' => '', 'pid_ex' => ''],
    ];
}

// ---------- schema (additive and idempotent; existing data is never touched) ----------
function ensure_cert_schema(bool $force = false): void {
    static $done = false;
    if ($done) return;
    if (!$force && setting('cert_schema_v2') === '1') { $done = true; return; }
    $done = true;
    q("CREATE TABLE IF NOT EXISTS journal_profiles (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      jkey VARCHAR(40) NOT NULL,
      name VARCHAR(190) NOT NULL,
      short_name VARCHAR(40) NOT NULL DEFAULT '',
      generator VARCHAR(20) NULL,
      id_prefix VARCHAR(40) NOT NULL DEFAULT '',
      cert_no_regex VARCHAR(190) NOT NULL DEFAULT '',
      paper_id_regex VARCHAR(190) NOT NULL DEFAULT '',
      cert_no_example VARCHAR(60) NOT NULL DEFAULT '',
      paper_id_example VARCHAR(60) NOT NULL DEFAULT '',
      is_site TINYINT(1) NOT NULL DEFAULT 0,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      sort_order INT NOT NULL DEFAULT 0,
      hero_image VARCHAR(255) NULL, hero_show TINYINT(1) NOT NULL DEFAULT 0,
      banner_image VARCHAR(255) NULL, banner_show TINYINT(1) NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_jp_key (jkey), UNIQUE KEY uq_jp_gen (generator)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // one row per (journal, kind, value): this is what guarantees that a certificate number / unique ID is never issued twice inside a journal
    q("CREATE TABLE IF NOT EXISTS cert_claims (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      journal_id INT UNSIGNED NOT NULL,
      kind CHAR(3) NOT NULL,
      value VARCHAR(80) NOT NULL,
      article_id INT UNSIGNED NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_claim (journal_id, kind, value), KEY idx_claim_article (article_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensure_certificates_table();
    $cc = array_column(rows('SHOW COLUMNS FROM article_certificates'), 'Field');
    $add = ['journal_id' => 'INT UNSIGNED NULL', 'journal_name' => "VARCHAR(190) NOT NULL DEFAULT ''", 'generator' => 'VARCHAR(20) NULL',
        'authors' => "VARCHAR(500) NOT NULL DEFAULT ''", 'details' => 'MEDIUMTEXT NULL', 'source' => "VARCHAR(20) NOT NULL DEFAULT 'article'"];
    foreach ($add as $c => $def) { if (!in_array($c, $cc, true)) q("ALTER TABLE article_certificates ADD COLUMN `$c` $def"); }
    try { q('ALTER TABLE article_certificates ADD KEY idx_cert_journal (journal_id)'); } catch (Throwable $e) { /* exists */ }
    $ac = array_column(rows('SHOW COLUMNS FROM articles'), 'Field');
    if (!in_array('cert_journal_id', $ac, true)) q('ALTER TABLE articles ADD COLUMN cert_journal_id INT UNSIGNED NULL');

    // the three journals
    if ((int)val('SELECT COUNT(*) FROM journal_profiles') === 0) {
        $hay = strtolower(setting('journal_short_name') . ' ' . setting('journal_abbreviation') . ' ' . setting('journal_name'));
        $site = 'ijsssr';
        foreach (['ijsssr', 'ijeir', 'ijsesr'] as $k) { if (strpos($hay, $k) !== false) { $site = $k; break; } }
        $n = 0;
        foreach (journal_profile_defaults() as $k => $d) {
            q('INSERT INTO journal_profiles (jkey, name, short_name, generator, id_prefix, cert_no_regex, paper_id_regex, cert_no_example, paper_id_example, is_site, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
              [$k, $d['name'], $d['short'], $k, $d['prefix'], $d['no_re'], $d['pid_re'], $d['no_ex'], $d['pid_ex'], $k === $site ? 1 : 0, ++$n]);
        }
    }
    $sp = row('SELECT * FROM journal_profiles WHERE is_site = 1 ORDER BY id LIMIT 1') ?: row('SELECT * FROM journal_profiles ORDER BY id LIMIT 1');
    if ($sp) {
        // history written before journals existed belongs to this website's journal
        q('UPDATE article_certificates SET journal_id = ?, journal_name = ? WHERE journal_id IS NULL', [$sp['id'], $sp['name']]);
        // reserve every number that is already in the history (first entry wins; nothing is changed or removed)
        foreach (rows('SELECT article_id, journal_id, certificate_no, paper_id FROM article_certificates ORDER BY id') as $r) {
            foreach (['no' => $r['certificate_no'], 'pid' => $r['paper_id']] as $kind => $v) {
                $v = trim((string)$v); if ($v === '' || !$r['journal_id']) continue;
                q('INSERT IGNORE INTO cert_claims (journal_id, kind, value, article_id) VALUES (?,?,?,?)', [$r['journal_id'], $kind, $v, $r['article_id']]);
            }
        }
    }
    ensure_board_table();
    if (function_exists('ensure_applications_tables')) ensure_applications_tables();
    cert_seed_ijsssr();
    q("UPDATE journal_profiles SET cert_no_regex = '', paper_id_regex = '', cert_no_example = '', paper_id_example = ''");   // rules removed: any value is accepted
    save_setting('cert_schema_v2', '1');
}
/** One-time import of the IJSSSR certificate data that was configured in the ShiMej portal (no duplicates, nothing overwritten). */
function cert_seed_ijsssr(): void {
    if (setting('cert_seed_ijsssr_v1') === '1') return;
    $f = certgen_dir() . '/ijsssr_seed.json';
    $p = row("SELECT * FROM journal_profiles WHERE jkey = 'ijsssr'");
    if ($p && is_file($f)) {
        foreach (json_decode((string)file_get_contents($f), true) ?: [] as $r) {
            $no = strtoupper(trim((string)($r['certNo'] ?? ''))); $pid = strtoupper(trim((string)($r['paperId'] ?? '')));
            if ($no === '' || $pid === '') continue;
            if (cert_claim_exists((int)$p['id'], 'no', $no) || cert_claim_exists((int)$p['id'], 'pid', $pid)) continue;
            q('INSERT INTO article_certificates (article_id, certificate_no, paper_id, article_title, article_url, entered_by, created_at, journal_id, journal_name, generator, source) VALUES (NULL,?,?,?,?,?,?,?,?,?,?)',
              [$no, $pid, '', '', 'ShiMej import', '2023-08-01 00:00:00', $p['id'], $p['name'], $p['generator'], 'shimej']);
            cert_claim((int)$p['id'], 'no', $no, null); cert_claim((int)$p['id'], 'pid', $pid, null);
        }
    }
    save_setting('cert_seed_ijsssr_v1', '1');
}
function cert_ready(): bool { try { ensure_cert_schema(); return true; } catch (Throwable $e) { error_log('cert schema: ' . $e->getMessage()); return false; } }

// ---------- journal profiles ----------
function journal_profiles(bool $onlyActive = false): array {
    cert_ready();
    return rows('SELECT * FROM journal_profiles' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id');
}
function journal_profile(int $id): ?array { cert_ready(); return $id > 0 ? row('SELECT * FROM journal_profiles WHERE id = ?', [$id]) : null; }
function journal_profile_by_key(string $k): ?array { cert_ready(); return row('SELECT * FROM journal_profiles WHERE jkey = ?', [$k]); }
/** The journal this website belongs to (its hero image / banner are shown on the public pages). */
function site_profile(): ?array {
    static $p = false;
    if ($p !== false) return $p;
    $p = null;
    try { if (cert_ready()) $p = row('SELECT * FROM journal_profiles WHERE is_site = 1 AND is_active = 1 ORDER BY id LIMIT 1') ?: row('SELECT * FROM journal_profiles WHERE is_active = 1 ORDER BY sort_order, id LIMIT 1'); }
    catch (Throwable $e) { $p = null; }
    return $p;
}
/** Journal an article belongs to for certificates: its own choice, otherwise this website's journal. */
function profile_for_article(array $a): ?array {
    $id = (int)($a['cert_journal_id'] ?? 0);
    return ($id > 0 ? journal_profile($id) : null) ?: site_profile();
}
function profile_by_generator(string $k): ?array { cert_ready(); return row('SELECT * FROM journal_profiles WHERE generator = ? AND is_active = 1', [$k]); }
function cert_regex_ok(?array $p, string $kind, string $v): bool {
    return true;   // no format rules: whatever is entered is stored and used exactly as typed
}
function cert_regex_valid(string $re): bool { return $re === '' || @preg_match('~' . str_replace('~', '\~', $re) . '~ui', '') !== false; }
function cert_format_help(?array $p, string $kind): string {
    return '';   // no format rules
}

// ---------- number reservation (never issue the same number twice inside a journal) ----------
function cert_claim_exists(int $jid, string $kind, string $val): bool {
    return (bool)row('SELECT id FROM cert_claims WHERE journal_id = ? AND kind = ? AND value = ?', [$jid, $kind, $val]);
}
/** Reserve a value for a journal. Returns null when it is free / already belongs to this article, otherwise the conflicting claim row. */
function cert_claim(int $jid, string $kind, string $val, ?int $articleId): ?array {
    $val = trim($val); if ($val === '') return null;
    $ins = q('INSERT IGNORE INTO cert_claims (journal_id, kind, value, article_id) VALUES (?,?,?,?)', [$jid, $kind, $val, $articleId]);
    if ($ins->rowCount() > 0) return null;
    $c = row('SELECT * FROM cert_claims WHERE journal_id = ? AND kind = ? AND value = ?', [$jid, $kind, $val]);
    if (!$c) return null;
    if ($articleId !== null) {
        if ($c['article_id'] === null) { q('UPDATE cert_claims SET article_id = ? WHERE id = ? AND article_id IS NULL', [$articleId, $c['id']]); return null; }
        if ((int)$c['article_id'] === $articleId) return null;
    }
    return $c;
}
/** Read-only duplicate check used by forms before anything is written. Returns list of ['field','value','row']. */
function certificate_conflicts(string $no, string $pid, int $articleId, int $journalId = 0): array {
    $out = [];
    if ($journalId <= 0) { $sp = site_profile(); $journalId = $sp ? (int)$sp['id'] : 0; }
    foreach (['no' => $no, 'pid' => $pid] as $kind => $v) {
        $v = trim($v); if ($v === '') continue;
        $c = row('SELECT * FROM cert_claims WHERE journal_id = ? AND kind = ? AND value = ?', [$journalId, $kind, $v]);
        if (!$c) continue;
        if ($articleId > 0 && (int)$c['article_id'] === $articleId) continue;
        if ($c['article_id'] === null && $articleId > 0) continue;   // an unconnected record: saving connects it
        $r = row('SELECT * FROM article_certificates WHERE journal_id = ? AND ' . ($kind === 'no' ? 'certificate_no' : 'paper_id') . ' = ? ORDER BY id DESC LIMIT 1', [$journalId, $v]);
        $out[] = ['field' => $kind === 'no' ? 'Certificate No.' : 'Unique Article ID', 'value' => $v, 'row' => $r ?: ['article_title' => '', 'article_url' => '']];
    }
    return $out;
}

// ---------- article details used by the generators ----------
function cert_article_payload(array $a): array {
    $names = []; $aff = [];
    foreach (($a['authors'] ?? []) as $au) { $names[] = (string)$au['full_name']; $aff[] = author_affiliation($au, true); }
    $date = (!empty($a['publication_date']) && valid_date((string)$a['publication_date'])) ? (string)$a['publication_date'] : '';
    $mon = $date !== '' ? (int)date('n', strtotime($date)) : 0;
    $quarters = ['January-March', 'April-June', 'July-September', 'October-December'];
    $year = !empty($a['i_year']) ? (string)$a['i_year'] : ($date !== '' ? date('Y', strtotime($date)) : '');
    return ['title' => (string)$a['title'], 'authors' => $names, 'affiliations' => $aff, 'volume' => (string)($a['i_volume'] ?? ''), 'issue' => (string)($a['i_number'] ?? ''),
        'quarter' => $mon ? $quarters[(int)floor(($mon - 1) / 3)] : '', 'year' => $year, 'date' => $date, 'qrLink' => article_url($a)];
}
function cert_payload_for_article_id(int $id): array {
    try { $a = article_by_slug($id . 'a', true); return $a ? cert_article_payload($a) : []; } catch (Throwable $e) { return []; }
}

// ---------- history ----------
/** Latest history row of a journal (most recently added). Without a journal: of the whole system. */
function certificate_latest(?int $journalId = null): ?array {
    cert_ready();
    return $journalId ? row('SELECT * FROM article_certificates WHERE journal_id = ? ORDER BY created_at DESC, id DESC LIMIT 1', [$journalId])
                      : row('SELECT * FROM article_certificates ORDER BY created_at DESC, id DESC LIMIT 1');
}
/** Next number suggestion: the last number with its trailing digits increased by one (keeps the zero padding). */
function cert_increment(string $v): string {
    if (!preg_match('/^(.*?)(\d+)$/', $v, $m)) return '';
    return $m[1] . str_pad((string)((int)$m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
}
/** Append-only: records the certificate numbers an article carries. Throws RuntimeException when a number belongs to another article of the same journal. */
function certificate_record(int $articleId, string $no, string $pid, string $title, ?int $journalId = null, ?array $payload = null, string $source = 'article'): void {
    if ($no === '' && $pid === '') return;
    cert_ready();
    $p = $journalId ? journal_profile($journalId) : site_profile();
    $jid = $p ? (int)$p['id'] : 0;
    $last = row('SELECT certificate_no, paper_id, journal_id FROM article_certificates WHERE article_id = ? ORDER BY id DESC LIMIT 1', [$articleId]);
    if ($last && $last['certificate_no'] === $no && $last['paper_id'] === $pid && (int)$last['journal_id'] === $jid) return;
    foreach (['no' => $no, 'pid' => $pid] as $kind => $v) {
        if (cert_claim($jid, $kind, $v, $articleId)) throw new RuntimeException(($kind === 'no' ? 'Certificate No. ' : 'Unique Article ID ') . $v . ' is already used by another record of this journal.');
    }
    $payload = $payload ?: cert_payload_for_article_id($articleId);
    $details = $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null;
    $authors = $payload ? mb_substr(implode(', ', $payload['authors'] ?? []), 0, 500) : '';
    $u = function_exists('admin_user') ? admin_user() : null;
    $aurl = url(article_prefix() . '/view/' . $articleId);
    // an earlier record of the same number that was not connected to an article yet becomes connected (no duplicate row)
    $orph = row('SELECT id FROM article_certificates WHERE article_id IS NULL AND journal_id = ? AND ((certificate_no <> \'\' AND certificate_no = ?) OR (paper_id <> \'\' AND paper_id = ?)) ORDER BY id LIMIT 1', [$jid, $no, $pid]);
    if ($orph) {
        q('UPDATE article_certificates SET article_id = ?, article_title = ?, article_url = ?, authors = ?, details = ? WHERE id = ? AND article_id IS NULL', [$articleId, mb_substr($title, 0, 500), $aurl, $authors, $details, $orph['id']]);
        return;
    }
    q('INSERT INTO article_certificates (article_id, certificate_no, paper_id, article_title, article_url, entered_by, journal_id, journal_name, generator, authors, details, source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
      [$articleId, $no, $pid, mb_substr($title, 0, 500), $aurl, $u['username'] ?? null, $jid ?: null, $p['name'] ?? '', $p['generator'] ?? null, $authors, $details, $source]);
}
/** Manual record from Admin → Certificates. $articleId > 0 connects it to that article (and puts the numbers on the article). Returns [ok, message]. */
function certificate_add_manual(int $journalId, string $no, string $pid, int $articleId = 0): array {
    $p = journal_profile($journalId);
    if (!$p || !$p['is_active']) return [false, 'Select a journal.'];
    $no = trim($no); $pid = trim($pid);
    if ($no === '' || $pid === '') return [false, 'Enter both the Certificate No. and the Unique Article ID.'];
    if (strlen($no) > 80 || strlen($pid) > 80) return [false, 'Values may have up to 80 characters.'];
    if (!cert_regex_ok($p, 'no', $no)) return [false, 'Certificate No. does not match the ' . $p['short_name'] . ' format. ' . cert_format_help($p, 'no')];
    if (!cert_regex_ok($p, 'pid', $pid)) return [false, 'Unique Article ID does not match the ' . $p['short_name'] . ' format. ' . cert_format_help($p, 'pid')];
    $art = null;
    if ($articleId > 0) { $art = article_by_slug($articleId . 'a', true); if (!$art) return [false, 'Article #' . $articleId . ' was not found.']; }
    foreach (certificate_conflicts($no, $pid, $articleId, (int)$p['id']) as $c) {
        return [false, $c['field'] . ' ' . $c['value'] . ' already exists in ' . $p['short_name'] . ($c['row']['article_title'] ? ' (' . $c['row']['article_title'] . ')' : '') . '. Numbers are never reused or overwritten.'];
    }
    $pdo = db(); $pdo->beginTransaction();
    try {
        if ($art) {
            q('UPDATE articles SET certificate_no = ?, paper_id = ?, cert_journal_id = ? WHERE id = ?', [$no, $pid, $p['id'], $articleId]);
            certificate_record($articleId, $no, $pid, (string)$art['title'], (int)$p['id'], cert_article_payload($art), 'manual');
        } else {
            foreach (['no' => $no, 'pid' => $pid] as $kind => $v) { if (cert_claim((int)$p['id'], $kind, $v, null)) throw new RuntimeException('Duplicate ' . $v); }
            $u = admin_user();
            q('INSERT INTO article_certificates (article_id, certificate_no, paper_id, article_title, article_url, entered_by, journal_id, journal_name, generator, source) VALUES (NULL,?,?,?,?,?,?,?,?,?)',
              [$no, $pid, '', '', $u['username'] ?? null, $p['id'], $p['name'], $p['generator'], 'manual']);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return [false, 'Could not save: ' . $e->getMessage()]; }
    log_activity('certificate_add', $p['short_name'] . ' ' . $no . ' / ' . $pid);
    return [true, 'Saved: ' . $p['short_name'] . ' — Certificate No. ' . $no . ', Unique Article ID ' . $pid . ($art ? ' (connected to article #' . $articleId . ')' : '') . '.'];
}
/** Connect an existing, unconnected record to an article. Returns [ok, message]. */
function certificate_connect(int $recordId, int $articleId): array {
    $r = row('SELECT * FROM article_certificates WHERE id = ?', [$recordId]);
    if (!$r || $r['article_id'] !== null) return [false, 'This record is already connected or does not exist.'];
    $art = article_by_slug($articleId . 'a', true);
    if (!$art) return [false, 'Article #' . $articleId . ' was not found.'];
    $own = row('SELECT id FROM article_certificates WHERE article_id = ? AND journal_id = ? ORDER BY id DESC LIMIT 1', [$articleId, $r['journal_id']]);
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pl = cert_article_payload($art);
        q('UPDATE article_certificates SET article_id = ?, article_title = ?, article_url = ?, authors = ?, details = ? WHERE id = ? AND article_id IS NULL',
          [$articleId, mb_substr((string)$art['title'], 0, 500), article_url($art), mb_substr(implode(', ', $pl['authors']), 0, 500), json_encode($pl, JSON_UNESCAPED_UNICODE), $recordId]);
        foreach (['no' => $r['certificate_no'], 'pid' => $r['paper_id']] as $kind => $v) { if ($v !== '' && cert_claim((int)$r['journal_id'], $kind, $v, $articleId)) throw new RuntimeException('Number belongs to another article.'); }
        q('UPDATE articles SET certificate_no = ?, paper_id = ?, cert_journal_id = ? WHERE id = ?', [$r['certificate_no'] ?: null, $r['paper_id'] ?: null, $r['journal_id'], $articleId]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return [false, 'Could not connect: ' . $e->getMessage()]; }
    log_activity('certificate_connect', '#' . $recordId . ' -> article #' . $articleId);
    return [true, 'Record connected to article #' . $articleId . '.'];
}
/** Bulk import in the ShiMej JSON layout ([{certNo, paperId}]). New numbers are added, existing ones are skipped (never overwritten). */
function certificate_import(int $journalId, array $items): array {
    $p = journal_profile($journalId);
    if (!$p) return [0, 0, ['Select a journal.']];
    $ok = 0; $skip = 0; $why = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $no = trim((string)($it['certNo'] ?? $it['cert_no'] ?? '')); $pid = trim((string)($it['paperId'] ?? $it['Paper ID'] ?? $it['paper_id'] ?? ''));
        if ($no === '' || $pid === '') { $skip++; continue; }
        if (!cert_regex_ok($p, 'no', $no) || !cert_regex_ok($p, 'pid', $pid)) { $skip++; if (count($why) < 5) $why[] = $no . ' / ' . $pid . ': wrong format'; continue; }
        if (certificate_conflicts($no, $pid, 0, (int)$p['id'])) { $skip++; if (count($why) < 5) $why[] = $no . ' / ' . $pid . ': already exists'; continue; }
        $pdo = db(); $pdo->beginTransaction();
        try {
            cert_claim((int)$p['id'], 'no', $no, null); cert_claim((int)$p['id'], 'pid', $pid, null);
            $u = admin_user();
            q('INSERT INTO article_certificates (article_id, certificate_no, paper_id, article_title, article_url, entered_by, journal_id, journal_name, generator, source) VALUES (NULL,?,?,?,?,?,?,?,?,?)',
              [$no, $pid, '', '', $u['username'] ?? null, $p['id'], $p['name'], $p['generator'], 'import']);
            $pdo->commit(); $ok++;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $skip++; }
    }
    if ($ok) log_activity('certificate_import', $p['short_name'] . ' +' . $ok);
    return [$ok, $skip, $why];
}

// ---------- data for the generators ----------
/** Rows the generator looks up (Certificate No. -> Unique Article ID and article details). One journal only. */
function cert_data_for_journal(int $jid): array {
    $by = [];
    foreach (rows("SELECT * FROM article_certificates WHERE journal_id = ? AND certificate_no <> '' ORDER BY id", [$jid]) as $r) { $by[$r['certificate_no']] = $r; }
    $live = [];
    $ids = array_values(array_unique(array_filter(array_map(function ($r) { return (int)$r['article_id']; }, $by))));
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (attach_authors(rows(ARTICLE_SELECT . "WHERE a.status = 'published' AND a.id IN ($in)", $ids)) as $a) { $live[(int)$a['id']] = cert_article_payload($a); }
    }
    $out = [];
    foreach ($by as $no => $r) {
        $row = ['certNo' => (string)$no, 'paperId' => (string)$r['paper_id']];
        $d = $live[(int)$r['article_id']] ?? (($r['details'] ?? '') !== '' ? (json_decode((string)$r['details'], true) ?: []) : []);
        if ($r['article_id'] && !isset($live[(int)$r['article_id']])) $d = [];   // unpublished article: its details stay private
        $out[] = $row + $d;
    }
    return $out;
}

// ---------- public routes: generator page, generator frame, generator data ----------
function cert_noindex_headers(): void { header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex'); }
function cert_generator_ok(string $k): ?array {
    if (!isset(cert_generators()[$k]) || !cert_gen_on($k)) return null;
    return profile_by_generator($k);
}
function route_certgen(string $k): void {
    cert_noindex_headers();
    if (!cert_generator_ok($k)) not_found();
    $qs = http_build_query(array_filter(['no' => (string)($_GET['no'] ?? ''), 'id' => (string)($_GET['id'] ?? '')], 'strlen'));
    render('certgen', ['key' => $k, 'label' => cert_gen_label($k), 'frame' => url('certificate-generator/' . $k . '/frame') . ($qs !== '' ? '?' . $qs : ''),
        'title' => cert_gen_label($k), 'robots' => 'noindex,nofollow,noarchive,nosnippet', 'canonical' => '', 'crumbs' => []]);
}
function route_certgen_frame(string $k): void {
    cert_noindex_headers();
    if (!cert_generator_ok($k)) { http_response_code(404); exit('Not found'); }
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    $h = (string)file_get_contents(certgen_dir() . '/' . cert_generators()[$k]['file']);
    // exactly what the ShiMej portal does: the template stays untouched, only its data address points to this system
    $dataUrl = url('certificate-data/' . $k . '.json');
    $h = str_replace('https://ijsssr.github.io/pub_cert/certificate-data.json', $dataUrl, $h);
    $h = str_replace(['/^\d{6}$/', '/^IJSSSR-\d{3,4}$/', ' id="certNo" placeholder="e.g., 250065" maxlength="6"'], ['/^.+$/', '/^.+$/', ' id="certNo" placeholder="Certificate No."'], $h);
    $h = preg_replace('/<head>/i', '<head><meta name="robots" content="noindex,nofollow,noarchive,nosnippet">', $h, 1);
    $inj = '<script>' . cert_autofill_js($dataUrl) . '</script>';
    $pos = strripos($h, '</body>');
    echo $pos === false ? $h . $inj : substr($h, 0, $pos) . $inj . substr($h, $pos);
    exit;
}
function route_certdata(string $k): void {
    cert_noindex_headers();
    $p = cert_generator_ok($k);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    if (!$p) { http_response_code(404); echo '[]'; exit; }
    echo json_encode(cert_data_for_journal((int)$p['id']), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}
/** Small add-on that is appended to the unchanged generator: after a Certificate No. / Paper ID is entered (or arrives in the link) the article details are filled in. */
function cert_autofill_js(string $dataUrl): string {
    $u = json_encode($dataUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    return <<<JS
(function(){
var URL_={$u},rows=null,P=new URLSearchParams(location.search);
function g(i){return document.getElementById(i)}
function put(ids,v){if(v===undefined||v===null||v==='')return;v=String(v);ids.forEach(function(i){var el=g(i);if(!el)return;if(el.tagName==='SELECT'){for(var k=0;k<el.options.length;k++){if(el.options[k].value===v||el.options[k].text===v){el.value=el.options[k].value;break}}}else{el.value=v}})}
function fill(r){
put(['certNo'],r.certNo);put(['paperId'],r.paperId);
put(['authors'],(r.authors||[]).join(', '));put(['affiliations'],(r.affiliations||[]).join('\\n'));
put(['title','paperTitle'],r.title);put(['volume'],r.volume);put(['issue'],r.issue);put(['quarter'],r.quarter);put(['year'],r.year);
put(['date','certDate'],r.date);put(['qrLink','verifyLink'],r.qrLink)}
function load(cb){if(rows){cb();return}fetch(URL_,{cache:'no-store'}).then(function(r){return r.json()}).then(function(d){rows=d||[];cb()}).catch(function(){rows=[]})}
function byNo(){var v=(g('certNo')||{}).value;v=(v||'').trim().toUpperCase();if(!v)return;load(function(){for(var i=0;i<rows.length;i++){if(String(rows[i].certNo).toUpperCase()===v){fill(rows[i]);return}}})}
function byId(){var v=(g('paperId')||{}).value;v=(v||'').trim().toUpperCase();if(!v)return;load(function(){for(var i=0;i<rows.length;i++){if(String(rows[i].paperId).toUpperCase()===v){fill(rows[i]);return}}})}
if(g('certNo'))g('certNo').addEventListener('blur',byNo);
if(g('paperId'))g('paperId').addEventListener('blur',byId);
if(P.get('no')&&g('certNo')){g('certNo').value=P.get('no');byNo()}
else if(P.get('id')&&g('paperId')){g('paperId').value=P.get('id');byId()}
})();
JS;
}
/** Address of the generator an article's certificate must be made with: the generator selected for the article's journal, with the numbers in the link. */
function certificate_generator_link(array $a): string {
    $p = profile_for_article($a);
    $k = $p ? (string)$p['generator'] : '';
    if ($k !== '' && isset(cert_generators()[$k]) && cert_gen_on($k)) {
        $u = cert_gen_url($k);
        $qs = http_build_query(array_filter(['no' => trim((string)($a['certificate_no'] ?? '')), 'id' => trim((string)($a['paper_id'] ?? ''))], 'strlen'));
        return $qs === '' ? $u : $u . (strpos($u, '?') === false ? '?' : '&') . $qs;
    }
    return trim(setting('certificate_generator_url'));
}

// ---------- journal branding (hero image + banner) ----------
function journal_banner_html(): string {
    $p = site_profile();
    if (!$p || !$p['banner_show'] || trim((string)$p['banner_image']) === '') return '';
    return '<div class="jbanner"><div class="wrap"><img src="' . e(upload_url($p['banner_image'])) . '" alt="' . e($p['name']) . ' banner" decoding="async"></div></div>';
}
function journal_hero_html(): string {
    $p = site_profile();
    if (!$p || !$p['hero_show'] || trim((string)$p['hero_image']) === '') return '';
    return '<figure class="jhero"><img src="' . e(upload_url($p['hero_image'])) . '" alt="' . e($p['name']) . '" decoding="async" fetchpriority="high"></figure>';
}
