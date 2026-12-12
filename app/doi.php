<?php
// DOI management. Existing DOIs are never replaced silently.

function doi_valid(string $d): bool { return (bool)preg_match('#^10\.\d{4,9}/[^\s"<>]+$#', $d); }

function doi_join(string $suffix): string {
    $p = rtrim(trim(setting('doi_prefix')), '/.');
    $sep = setting('doi_separator', '.');
    if (strpos($p, '/') === false) $sep = '/';   // bare prefix like 10.1234 needs a slash
    return $p . $sep . $suffix;
}
function doi_suffix_for(array $a): string {
    $pat = setting('doi_suffix_pattern', '{YEAR}.{VOLUME}.{ISSUE}.{ARTICLE_ID}');
    $year = (int)substr(article_pubdate($a) ?: ($a['created_at'] ?? date('Y')), 0, 4) ?: (int)date('Y');
    $map = ['YEAR' => $year, 'VOLUME' => preg_replace('/[^A-Za-z0-9.\-]/', '', (string)($a['i_volume'] ?? '0')), 'ISSUE' => preg_replace('/[^A-Za-z0-9.\-]/', '', (string)($a['i_number'] ?? '0')), 'ARTICLE_ID' => (int)$a['id']];
    return preg_replace_callback('/\{(YEAR|VOLUME|ISSUE|ARTICLE_ID)(?::(\d+))?\}/', function ($m) use ($map) {
        $w = isset($m[2]) ? (int)$m[2] : 0;
        return ($w > 0 && ctype_digit((string)$map[$m[1]])) ? str_pad((string)$map[$m[1]], $w, '0', STR_PAD_LEFT) : (string)$map[$m[1]];
    }, $pat);
}
function doi_generate(array $a): string {
    if (trim(setting('doi_prefix')) === '') throw new RuntimeException('Set the DOI prefix first (DOI Management or Journal Settings).');
    return doi_join(doi_suffix_for($a));
}
/** Assign / change a DOI. Caller handles any transaction. Throws RuntimeException on problems. */
function doi_assign(int $articleId, string $doi, string $note = '', bool $allowChange = false): void {
    $doi = trim($doi);
    $a = row('SELECT id, doi FROM articles WHERE id = ?', [$articleId]);
    if (!$a) throw new RuntimeException('Article not found.');
    if ($doi === '') {
        if ($a['doi'] === null || $a['doi'] === '') return;
        if (!$allowChange) throw new RuntimeException('This article already has a DOI. Tick the confirmation box to remove it.');
        q('UPDATE articles SET doi = NULL, doi_url = NULL WHERE id = ?', [$articleId]);
        q("INSERT INTO doi_records (article_id, doi, action, note, created_by) VALUES (?,?,?,?,?)", [$articleId, $a['doi'], 'removed', $note ?: 'DOI removed', ($u = admin_user()) ? $u['id'] : null]);
        return;
    }
    if (!doi_valid($doi)) throw new RuntimeException('Invalid DOI format: "' . $doi . '". Expected like 10.1234/suffix.');
    if ($a['doi'] === $doi) return;
    $dup = row('SELECT id, title FROM articles WHERE doi = ? AND id <> ?', [$doi, $articleId]);
    if ($dup) throw new RuntimeException('Duplicate DOI: ' . $doi . ' is already assigned to article #' . $dup['id'] . '.');
    if (!empty($a['doi']) && !$allowChange) throw new RuntimeException('Article already has DOI ' . $a['doi'] . '. It will not be replaced unless you confirm the change.');
    q('UPDATE articles SET doi = ?, doi_url = ? WHERE id = ?', [$doi, doi_link($doi), $articleId]);
    q('INSERT INTO doi_records (article_id, doi, action, note, created_by) VALUES (?,?,?,?,?)', [$articleId, $doi, empty($a['doi']) ? 'assigned' : 'changed', $note ?: (empty($a['doi']) ? 'DOI assigned' : 'Changed from ' . $a['doi']), ($u = admin_user()) ? $u['id'] : null]);
}
function article_for_doi(int $id): ?array { return row(ARTICLE_SELECT . 'WHERE a.id = ?', [$id]); }
