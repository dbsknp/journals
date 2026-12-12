<?php
// OAI-PMH 2.0 data provider (oai_dc). Base URL: https://domain.com/oai
// Verbs: Identify, ListMetadataFormats, ListSets, ListIdentifiers, ListRecords, GetRecord. Sets = issues (issue-<id>).

function oai_x($s): string { return htmlspecialchars(xml_clean((string)$s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function oai_ts(int $t): string { return gmdate('Y-m-d\TH:i:s\Z', $t); }
function oai_host(): string { return (string)(parse_url(base_url(), PHP_URL_HOST) ?: 'localhost'); }
function oai_id(int $articleId): string { return 'oai:' . oai_host() . ':article/' . $articleId; }
function oai_base(): string { return url('oai'); }

function oai_send(string $verb, array $reqAttrs, string $body, bool $plainRequest = false): void {
    header('Content-Type: text/xml; charset=UTF-8');
    $attrs = '';
    if (!$plainRequest) { foreach ($reqAttrs as $k => $v) { $attrs .= ' ' . $k . '="' . oai_x($v) . '"'; } }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/ http://www.openarchives.org/OAI/2.0/OAI-PMH.xsd">' . "\n";
    echo '<responseDate>' . oai_ts(time()) . '</responseDate>' . "\n";
    echo '<request' . $attrs . '>' . oai_x(oai_base()) . '</request>' . "\n" . $body . "\n</OAI-PMH>\n";
    exit;
}
function oai_error(string $code, string $msg, array $reqAttrs = [], bool $plain = false): void {
    oai_send('', $reqAttrs, '<error code="' . $code . '">' . oai_x($msg) . '</error>', $plain);
}
function oai_parse_date(string $d, bool $end): ?int {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { $t = strtotime($d . ($end ? ' 23:59:59' : ' 00:00:00') . ' UTC'); return $t === false ? null : $t; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $d)) { $t = strtotime($d); return $t === false ? null : $t; }
    return null;
}
function oai_header(array $a): string {
    $ts = strtotime((string)$a['updated_at']) ?: time();
    $h = '<header><identifier>' . oai_x(oai_id((int)$a['id'])) . '</identifier><datestamp>' . oai_ts($ts) . '</datestamp>';
    if (!empty($a['issue_id']) && ($a['issue_status'] ?? '') === 'published') $h .= '<setSpec>issue-' . (int)$a['issue_id'] . '</setSpec>';
    return $h . '</header>';
}
function oai_dc(array $a): string {
    $jn = setting('journal_name');
    $m = '<metadata><oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai_dc/ http://www.openarchives.org/OAI/2.0/oai_dc.xsd">';
    $m .= '<dc:title>' . oai_x($a['title'] . ($a['subtitle'] ? ': ' . $a['subtitle'] : '')) . '</dc:title>';
    foreach ($a['authors'] as $au) $m .= '<dc:creator>' . oai_x($au['full_name']) . '</dc:creator>';
    foreach (keyword_list($a['keywords']) as $k) $m .= '<dc:subject>' . oai_x($k) . '</dc:subject>';
    if (trim((string)$a['abstract']) !== '') $m .= '<dc:description>' . oai_x(trim((string)$a['abstract'])) . '</dc:description>';
    if (setting('publisher_name') !== '') $m .= '<dc:publisher>' . oai_x(setting('publisher_name')) . '</dc:publisher>';
    $d = article_pubdate($a); if ($d !== '') $m .= '<dc:date>' . oai_x($d) . '</dc:date>';
    $m .= '<dc:type>info:eu-repo/semantics/article</dc:type><dc:type>Peer-reviewed Article</dc:type>';
    if (!empty($a['pdf_file'])) $m .= '<dc:format>application/pdf</dc:format>';
    $m .= '<dc:identifier>' . oai_x(article_url($a)) . '</dc:identifier>';
    if (!empty($a['doi'])) $m .= '<dc:identifier>' . oai_x(article_doi_url($a)) . '</dc:identifier>';
    $src = $jn; if (article_has_issue($a)) $src .= '; Vol ' . $a['i_volume'] . ' No ' . $a['i_number']; if (pages_label($a) !== '') $src .= '; ' . pages_label($a);
    $m .= '<dc:source>' . oai_x($src) . '</dc:source>';
    foreach ([setting('issn_online'), setting('issn_print')] as $is) if ($is !== '') $m .= '<dc:source>' . oai_x($is) . '</dc:source>';
    $m .= '<dc:language>' . oai_x($a['language'] ?: 'en') . '</dc:language>';
    if (!empty($a['pdf_file'])) $m .= '<dc:relation>' . oai_x(pdf_url($a)) . '</dc:relation>';
    $rights = setting('license_url') ?: setting('license_name'); if ($rights !== '') $m .= '<dc:rights>' . oai_x($rights) . '</dc:rights>';
    return $m . '</oai_dc:dc></metadata>';
}
function oai_token(array $t): string { return rtrim(strtr(base64_encode(json_encode($t)), '+/', '-_'), '='); }
function oai_untoken(string $s): ?array { $j = json_decode((string)base64_decode(strtr($s, '-_', '+/')), true); return (is_array($j) && isset($j['v'], $j['m'], $j['o'])) ? $j : null; }

function route_oai(): void {
    if (setting('oai_enabled', '1') === '0') not_found();
    $args = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? $_POST : $_GET;
    foreach ($args as $k => $v) { if (!is_string($v)) oai_error('badArgument', 'Arguments must be single values.', [], true); }
    $verb = $args['verb'] ?? '';
    $req = ['verb' => $verb] + array_diff_key($args, ['verb' => 1]);
    $valid = ['Identify' => [[], []], 'ListMetadataFormats' => [[], ['identifier']], 'ListSets' => [[], ['resumptionToken']],
        'GetRecord' => [['identifier', 'metadataPrefix'], []], 'ListIdentifiers' => [['metadataPrefix'], ['from', 'until', 'set', 'resumptionToken']],
        'ListRecords' => [['metadataPrefix'], ['from', 'until', 'set', 'resumptionToken']]];
    if (!isset($valid[$verb])) oai_error('badVerb', 'The verb argument is missing or not a legal OAI-PMH verb.', [], true);
    $given = array_keys(array_diff_key($args, ['verb' => 1]));
    [$required, $optional] = $valid[$verb];
    $hasToken = isset($args['resumptionToken']);
    if ($hasToken) { if (count($given) > 1) oai_error('badArgument', 'resumptionToken is an exclusive argument.', [], true); }
    else { foreach ($required as $r) if (!isset($args[$r])) oai_error('badArgument', 'Missing required argument: ' . $r, [], true); }
    foreach ($given as $g) if (!in_array($g, array_merge($required, $optional), true)) oai_error('badArgument', 'Illegal argument: ' . $g, [], true);

    $dc = '<metadataFormat><metadataPrefix>oai_dc</metadataPrefix><schema>http://www.openarchives.org/OAI/2.0/oai_dc.xsd</schema><metadataNamespace>http://www.openarchives.org/OAI/2.0/oai_dc/</metadataNamespace></metadataFormat>';

    if ($verb === 'Identify') {
        $first = (int)strtotime((string)val("SELECT MIN(updated_at) FROM articles WHERE status = 'published'")) ?: time();
        $email = setting('oai_admin_email') ?: setting('journal_email');
        oai_send($verb, $req, '<Identify><repositoryName>' . oai_x(setting('journal_name')) . '</repositoryName><baseURL>' . oai_x(oai_base()) . '</baseURL><protocolVersion>2.0</protocolVersion>'
            . '<adminEmail>' . oai_x($email ?: 'admin@' . oai_host()) . '</adminEmail><earliestDatestamp>' . oai_ts($first) . '</earliestDatestamp><deletedRecord>no</deletedRecord><granularity>YYYY-MM-DDThh:mm:ssZ</granularity>'
            . '<description><oai-identifier xmlns="http://www.openarchives.org/OAI/2.0/oai-identifier" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai-identifier http://www.openarchives.org/OAI/2.0/oai-identifier.xsd">'
            . '<scheme>oai</scheme><repositoryIdentifier>' . oai_x(oai_host()) . '</repositoryIdentifier><delimiter>:</delimiter><sampleIdentifier>' . oai_x(oai_id(1)) . '</sampleIdentifier></oai-identifier></description></Identify>');
    }
    if ($verb === 'ListMetadataFormats') {
        if (isset($args['identifier'])) { if (!oai_find($args['identifier'])) oai_error('idDoesNotExist', 'No such record.', $req); }
        oai_send($verb, $req, '<ListMetadataFormats>' . $dc . '</ListMetadataFormats>');
    }
    if ($verb === 'ListSets') {
        if ($hasToken) oai_error('badResumptionToken', 'Invalid resumption token.', $req);
        $sets = rows("SELECT id, volume, issue_number, title FROM issues WHERE status = 'published' ORDER BY CAST(volume AS UNSIGNED) DESC, volume DESC, CAST(issue_number AS UNSIGNED) DESC, issue_number DESC");
        if (!$sets) oai_error('noSetHierarchy', 'This repository has no sets.', $req);
        $b = '<ListSets>'; foreach ($sets as $s) $b .= '<set><setSpec>issue-' . (int)$s['id'] . '</setSpec><setName>' . oai_x('Volume ' . $s['volume'] . ', Issue ' . $s['issue_number'] . ($s['title'] ? ' – ' . $s['title'] : '')) . '</setName></set>';
        oai_send($verb, $req, $b . '</ListSets>');
    }
    if ($verb === 'GetRecord') {
        if ($args['metadataPrefix'] !== 'oai_dc') oai_error('cannotDisseminateFormat', 'Only oai_dc is supported.', $req);
        $a = oai_find($args['identifier']);
        if (!$a) oai_error('idDoesNotExist', 'No such record.', $req);
        oai_send($verb, $req, '<GetRecord><record>' . oai_header($a) . oai_dc($a) . '</record></GetRecord>');
    }
    // ListIdentifiers / ListRecords
    $per = 100; $off = 0;
    if ($hasToken) {
        $t = oai_untoken($args['resumptionToken']);
        if (!$t || $t['v'] !== $verb) oai_error('badResumptionToken', 'Invalid or expired resumption token.', $req);
        $prefix = $t['m']; $from = $t['f'] ?? ''; $until = $t['u'] ?? ''; $set = $t['s'] ?? ''; $off = max(0, (int)$t['o']);
    } else { $prefix = $args['metadataPrefix']; $from = $args['from'] ?? ''; $until = $args['until'] ?? ''; $set = $args['set'] ?? ''; }
    if ($prefix !== 'oai_dc') oai_error('cannotDisseminateFormat', 'Only oai_dc is supported.', $req);
    $ft = $from !== '' ? oai_parse_date($from, false) : null; $ut = $until !== '' ? oai_parse_date($until, true) : null;
    if (($from !== '' && $ft === null) || ($until !== '' && $ut === null)) oai_error('badArgument', 'Dates must be YYYY-MM-DD or YYYY-MM-DDThh:mm:ssZ.', $req);
    if ($from !== '' && $until !== '' && (strlen($from) !== strlen($until))) oai_error('badArgument', 'from and until must use the same granularity.', $req);
    if ($ft !== null && $ut !== null && $ft > $ut) oai_error('badArgument', 'from is later than until.', $req);
    $where = ["a.status = 'published'"]; $p = [];
    if ($ft !== null) { $where[] = 'a.updated_at >= ?'; $p[] = date('Y-m-d H:i:s', $ft); }
    if ($ut !== null) { $where[] = 'a.updated_at <= ?'; $p[] = date('Y-m-d H:i:s', $ut); }
    if ($set !== '') { if (!preg_match('/^issue-(\d+)$/', $set, $sm)) oai_error('noRecordsMatch', 'No records match.', $req); $where[] = 'a.issue_id = ?'; $p[] = (int)$sm[1]; }
    $W = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM articles a WHERE $W", $p);
    if ($total === 0 || $off >= $total) oai_error('noRecordsMatch', 'No records match the request.', $req);
    $list = attach_authors(rows(ARTICLE_SELECT . "WHERE $W ORDER BY a.id LIMIT $per OFFSET " . (int)$off, $p));
    $out = '<' . $verb . '>';
    foreach ($list as $a) $out .= ($verb === 'ListRecords') ? '<record>' . oai_header($a) . oai_dc($a) . '</record>' : oai_header($a);
    $next = $off + $per;
    if ($next < $total) $out .= '<resumptionToken completeListSize="' . $total . '" cursor="' . $off . '">' . oai_token(['v' => $verb, 'm' => $prefix, 'f' => $from, 'u' => $until, 's' => $set, 'o' => $next]) . '</resumptionToken>';
    elseif ($hasToken) $out .= '<resumptionToken completeListSize="' . $total . '" cursor="' . $off . '"/>';
    oai_send($verb, $req, $out . '</' . $verb . '>');
}
function oai_find(string $identifier): ?array {
    $pre = 'oai:' . oai_host() . ':article/';
    if (strpos($identifier, $pre) !== 0) return null;
    $id = substr($identifier, strlen($pre)); if (!ctype_digit($id)) return null;
    $a = row(ARTICLE_SELECT . "WHERE a.id = ? AND a.status = 'published'", [(int)$id]);
    return $a ? attach_authors([$a])[0] : null;
}
