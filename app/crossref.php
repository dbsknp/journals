<?php
// Crossref deposit XML (schema 5.3.1) generator + pre-flight validation.
// NOTE: exporting XML does NOT register a DOI. Deposit the file in your Crossref account.

function xml_clean(string $s): string {
    return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
}
function crossref_check_global(): array {
    $e = [];
    if (setting('journal_name') === '') $e[] = 'Journal name is missing (Journal Settings).';
    if (setting('issn_online') === '' && setting('issn_print') === '') $e[] = 'At least one ISSN (print or online) is required (Journal Settings).';
    if (setting('publisher_name') === '') $e[] = 'Publisher name is missing (Journal Settings).';
    if (setting('crossref_depositor_name') === '' && setting('publisher_name') === '') $e[] = 'Crossref depositor name is missing.';
    $mail = setting('crossref_depositor_email') ?: setting('journal_email');
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) $e[] = 'A valid Crossref depositor email is required (Journal Settings → Crossref).';
    return $e;
}
function crossref_check_article(array $a): array {
    $e = [];
    $p = 'Article #' . $a['id'] . ': ';
    if ($a['status'] !== 'published') $e[] = $p . 'is not published, so its landing page is not live yet.';
    if (empty($a['doi']) || !doi_valid($a['doi'])) $e[] = $p . 'missing or invalid DOI.';
    if (trim($a['title']) === '') $e[] = $p . 'missing title.';
    if (!$a['authors']) $e[] = $p . 'needs at least one author.';
    if (article_pubdate($a) === '') $e[] = $p . 'missing publication date (set the publication date of the article).';
    return $e;
}
function crossref_date(DOMDocument $doc, DOMElement $parent, string $ns, string $date, string $media = 'online'): void {
    $pd = $doc->createElementNS($ns, 'publication_date'); $pd->setAttribute('media_type', $media);
    $t = strtotime($date);
    $parts = strlen($date) >= 10 ? ['month' => date('m', $t), 'day' => date('d', $t), 'year' => date('Y', $t)] : ['year' => substr($date, 0, 4)];
    foreach ($parts as $k => $v) { $c = $doc->createElementNS($ns, $k, $v); $pd->appendChild($c); }
    $parent->appendChild($pd);
}
/** @return array [xml|null, errors[], notes[]] */
function crossref_build(array $articleIds): array {
    $errors = crossref_check_global(); $notes = [];
    $articleIds = array_values(array_unique(array_map('intval', $articleIds)));
    if (!$articleIds) return [null, ['No articles selected.'], []];
    $in = implode(',', array_fill(0, count($articleIds), '?'));
    $arts = attach_authors(rows(ARTICLE_SELECT . "WHERE a.id IN ($in) ORDER BY i.pub_year, i.volume, i.issue_number, a.sort_order, a.id", $articleIds));
    foreach ($arts as &$a) { $a['references'] = rows('SELECT * FROM article_references WHERE article_id = ? ORDER BY sort_order, id', [$a['id']]); }
    unset($a);
    foreach ($arts as $a) { $errors = array_merge($errors, crossref_check_article($a)); }
    if ($errors) return [null, $errors, $notes];

    $ns = 'http://www.crossref.org/schema/5.3.1';
    $jats = 'http://www.ncbi.nlm.nih.gov/JATS1'; $aiNs = 'http://www.crossref.org/AccessIndicators.xsd';
    $xsi = 'http://www.w3.org/2001/XMLSchema-instance';
    $doc = new DOMDocument('1.0', 'UTF-8'); $doc->formatOutput = true;
    $root = $doc->createElementNS($ns, 'doi_batch');
    $root->setAttribute('version', '5.3.1');
    $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', $xsi);
    $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:jats', $jats);
    $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ai', $aiNs);
    $root->setAttributeNS($xsi, 'xsi:schemaLocation', $ns . ' https://www.crossref.org/schemas/crossref5.3.1.xsd');
    $doc->appendChild($root);
    $el = function (DOMElement $parent, string $name, ?string $text = null, array $attrs = []) use ($doc, $ns) {
        $x = $doc->createElementNS($ns, $name);
        if ($text !== null) $x->appendChild($doc->createTextNode(xml_clean($text)));
        foreach ($attrs as $k => $v) $x->setAttribute($k, $v);
        $parent->appendChild($x);
        return $x;
    };
    // head
    $head = $el($root, 'head');
    $el($head, 'doi_batch_id', 'jms-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)));
    $el($head, 'timestamp', date('YmdHis'));
    $dep = $el($head, 'depositor');
    $el($dep, 'depositor_name', setting('crossref_depositor_name') ?: setting('publisher_name'));
    $el($dep, 'email_address', setting('crossref_depositor_email') ?: setting('journal_email'));
    $el($head, 'registrant', setting('crossref_registrant') ?: setting('publisher_name'));
    $body = $el($root, 'body');

    $groups = [];
    foreach ($arts as $a) { $groups[article_has_issue($a) ? $a['issue_id'] : 0][] = $a; }
    foreach ($groups as $issueId => $list) {
        $j = $el($body, 'journal');
        $jm = $el($j, 'journal_metadata', null, ['language' => substr($list[0]['language'] ?: 'en', 0, 2)]);
        $el($jm, 'full_title', setting('journal_name'));
        if (journal_abbrev() !== '') $el($jm, 'abbrev_title', journal_abbrev());
        if (setting('issn_print') !== '') $el($jm, 'issn', setting('issn_print'), ['media_type' => 'print']);
        if (setting('issn_online') !== '') $el($jm, 'issn', setting('issn_online'), ['media_type' => 'electronic']);
        if ($issueId) {
            $a0 = $list[0];
            $ji = $el($j, 'journal_issue');
            crossref_date($doc, $ji, $ns, (string)$a0['i_year']);   // issue: year only
            $jv = $el($ji, 'journal_volume'); $el($jv, 'volume', (string)$a0['i_volume']);
            $el($ji, 'issue', (string)$a0['i_number']);
        }
        foreach ($list as $a) {
            $ja = $el($j, 'journal_article', null, ['publication_type' => 'full_text', 'language' => substr($a['language'] ?: 'en', 0, 2)]);
            $ti = $el($ja, 'titles'); $el($ti, 'title', $a['title']);
            if (trim((string)$a['subtitle']) !== '') $el($ti, 'subtitle', $a['subtitle']);
            $co = $el($ja, 'contributors');
            foreach ($a['authors'] as $n => $au) {
                [$g, $s] = split_name($au['full_name']);
                $pn = $el($co, 'person_name', null, ['sequence' => $n === 0 ? 'first' : 'additional', 'contributor_role' => 'author']);
                if ($g !== '') $el($pn, 'given_name', $g);
                $el($pn, 'surname', $s);
                $aff = author_affiliation($au, true);
                if ($aff !== '') { $af = $el($pn, 'affiliations'); $in2 = $el($af, 'institution'); $el($in2, 'institution_name', $aff); if (valid_ror((string)($au['ror_id'] ?? ''))) $el($in2, 'institution_id', 'https://ror.org/' . $au['ror_id'], ['type' => 'ror']); }
                if (!empty($au['orcid']) && valid_orcid($au['orcid'])) $el($pn, 'ORCID', 'https://orcid.org/' . $au['orcid']);
            }
            $abs = trim(strip_tags((string)$a['abstract']));
            if ($abs !== '') {
                $ab = $doc->createElementNS($jats, 'jats:abstract'); $p = $doc->createElementNS($jats, 'jats:p');
                $p->appendChild($doc->createTextNode(xml_clean(preg_replace('/\s+/', ' ', html_entity_decode($abs, ENT_QUOTES, 'UTF-8')))));
                $ab->appendChild($p); $ja->appendChild($ab);
            }
            crossref_date($doc, $ja, $ns, article_pubdate($a));
            if ($a['page_start'] !== null && $a['page_start'] !== '') {
                $pg = $el($ja, 'pages'); $el($pg, 'first_page', $a['page_start']);
                if ($a['page_end'] !== null && $a['page_end'] !== '') $el($pg, 'last_page', $a['page_end']);
            }
            if (setting('license_url') !== '' && preg_match('#^https?://#i', setting('license_url'))) {
                $ai = $doc->createElementNS($aiNs, 'ai:program'); $ai->setAttribute('name', 'AccessIndicators');
                $lr = $doc->createElementNS($aiNs, 'ai:license_ref', xml_clean(setting('license_url')));
                $ai->appendChild($lr); $ja->appendChild($ai);
            }
            $dd = $el($ja, 'doi_data');
            $el($dd, 'doi', $a['doi']);
            $el($dd, 'resource', article_url($a));
            if (!empty($a['pdf_file'])) {
                $col = $el($dd, 'collection', null, ['property' => 'text-mining']);
                $it = $el($col, 'item'); $el($it, 'resource', pdf_url($a), ['mime_type' => 'application/pdf']);
            }
            if ($a['references']) {
                $cl = $el($ja, 'citation_list');
                foreach ($a['references'] as $k => $r) {
                    $c = $el($cl, 'citation', null, ['key' => 'ref' . ($k + 1)]);
                    if (!empty($r['ref_doi']) && doi_valid($r['ref_doi'])) $el($c, 'doi', $r['ref_doi']);
                    $el($c, 'unstructured_citation', trim(preg_replace('/\s+/', ' ', $r['ref_text'])));
                }
            }
        }
    }
    $xml = $doc->saveXML();
    // Well-formedness re-check
    $chk = new DOMDocument(); libxml_use_internal_errors(true);
    if (!$chk->loadXML($xml)) {
        $msgs = array_map(function ($x) { return trim($x->message); }, libxml_get_errors()); libxml_clear_errors();
        return [null, array_merge(['Generated XML is not well-formed:'], $msgs), $notes];
    }
    // Optional XSD validation if the official schema files were placed in app/schemas/
    $xsd = APP_DIR . '/schemas/crossref5.3.1.xsd';
    if (is_file($xsd)) {
        if (!$chk->schemaValidate($xsd)) {
            $msgs = array_map(function ($x) { return 'Line ' . $x->line . ': ' . trim($x->message); }, libxml_get_errors()); libxml_clear_errors();
            return [null, array_merge(['XML does not validate against crossref5.3.1.xsd:'], array_slice($msgs, 0, 15)), $notes];
        }
        $notes[] = 'XML validated successfully against the Crossref 5.3.1 XSD.';
    } else {
        $notes[] = 'XML is well-formed and all required metadata is present. Full XSD validation was skipped because app/schemas/crossref5.3.1.xsd is not installed (see README).';
    }
    libxml_clear_errors();
    $notes[] = 'Exporting this file does not register DOIs. Upload it in your Crossref account to deposit.';
    return [$xml, [], $notes];
}
function crossref_mark_exported(array $ids): void {
    foreach ($ids as $id) {
        $d = val('SELECT doi FROM articles WHERE id = ?', [(int)$id]);
        if ($d) q("INSERT INTO doi_records (article_id, doi, action, note, created_by) VALUES (?,?,?,?,?)", [(int)$id, $d, 'exported', 'Crossref XML exported (not a registration confirmation)', ($u = admin_user()) ? $u['id'] : null]);
    }
}
