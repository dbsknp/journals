<?php
require_role('admin');
ensure_board_table(); ensure_indexing_table(); ensure_highlights_table();
$allowed = ['issues', 'articles', 'article_authors', 'article_references', 'pages', 'board_members', 'indexing_partners', 'highlights', 'announcements', 'menus', 'doi_records', 'journal_settings'];

/** Splits SQL text into statements at ';' outside quotes/comments. Returns [statement, statement-without-string-literals] pairs. */
function sqlimp_split(string $sql): array {
    $out = []; $cur = ''; $bare = ''; $n = strlen($sql); $i = 0;
    while ($i < $n) {
        $c = $sql[$i];
        if ($c === "'" || $c === '"' || $c === '`') {
            $q = $c; $lit = $c; $i++;
            while ($i < $n) {
                $ch = $sql[$i]; $lit .= $ch;
                if ($ch === '\\' && $q !== '`' && $i + 1 < $n) { $lit .= $sql[$i + 1]; $i += 2; continue; }
                if ($ch === $q) { if ($i + 1 < $n && $sql[$i + 1] === $q) { $lit .= $sql[$i + 1]; $i += 2; continue; } $i++; break; }
                $i++;
            }
            $cur .= $lit; $bare .= ($q === '`') ? ' ' . preg_replace('/[^A-Za-z0-9_]/', '', $lit) . ' ' : " '' ";
            continue;
        }
        if ($c === '-' && substr($sql, $i, 3) === '-- ') { while ($i < $n && $sql[$i] !== "\n") $i++; continue; }
        if ($c === '#') { while ($i < $n && $sql[$i] !== "\n") $i++; continue; }
        if ($c === '/' && ($sql[$i + 1] ?? '') === '*') { $e = strpos($sql, '*/', $i + 2); $i = ($e === false) ? $n : $e + 2; continue; }
        if ($c === ';') { if (trim($cur) !== '') $out[] = [trim($cur), trim($bare)]; $cur = ''; $bare = ''; $i++; continue; }
        $cur .= $c; $bare .= $c; $i++;
    }
    if (trim($cur) !== '') $out[] = [trim($cur), trim($bare)];
    return $out;
}
function sqlimp_check(string $stmt, string $bare, array $allowed): ?string {
    if (!preg_match('/^INSERT\s+(?:IGNORE\s+)?INTO\s+`?\s*([a-z_]+)\s*`?\s*(?:\(|VALUES\b|VALUE\b)/i', $stmt . ' ', $m)) return 'Only INSERT INTO <table> (...) VALUES (...) statements are accepted.';
    if (!in_array(strtolower($m[1]), $allowed, true)) return 'Table “' . $m[1] . '” is not allowed. Allowed: ' . implode(', ', $allowed) . '.';
    $chk = preg_replace('/ON\s+DUPLICATE\s+KEY\s+UPDATE/i', ' ', $bare);
    if (preg_match('/\b(select|update|delete|drop|alter|create|truncate|grant|revoke|replace|union|outfile|dumpfile|load_file|sleep|benchmark|information_schema|set|call|exec|rename)\b/i', $chk, $x)) return 'The word “' . $x[1] . '” is not allowed in imported data.';
    return null;
}
$result = null; $sqlText = '';
if (is_post()) {
    csrf_verify();
    $sqlText = (string)($_POST['sql'] ?? '');
    $stmts = sqlimp_split($sqlText); $errors = [];
    if (!$stmts) $errors[] = 'Paste at least one INSERT statement.';
    foreach ($stmts as $k => [$st, $bare]) { if ($e = sqlimp_check($st, $bare, $allowed)) $errors[] = 'Statement ' . ($k + 1) . ': ' . $e; }
    if (!$errors && post('mode') === 'run') {
        $pdo = db(); $rows = 0;
        try {
            registry_note_sql($sqlText);
            $pdo->beginTransaction();
            foreach ($stmts as $k => [$st, $bare]) { try { $rows += $pdo->exec($st); } catch (PDOException $ex) { throw new RuntimeException('Statement ' . ($k + 1) . ' failed: ' . $ex->getMessage()); } }
            $pdo->commit();
            log_activity('sql_import', count($stmts) . ' statement(s), ' . $rows . ' row(s)');
            flash(count($stmts) . ' statement(s) executed, ' . $rows . ' row(s) saved.'); redirect(aurl('sqlimport'));
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); $errors[] = $ex->getMessage() . '  — nothing was saved (all-or-nothing).'; }
    } elseif (!$errors) { $result = count($stmts) . ' statement(s) look valid. Nothing has been saved yet – press “Run import” to save.'; }
    foreach ($errors as $e) flash($e, 'danger');
}
admin_header('Data Import (SQL)', 'sqlimport');
$samples = [
 'Editorial board / reviewer (board_type: editorial or reviewer)' => "INSERT INTO `board_members` (`board_type`,`section`,`full_name`,`designation`,`institution`,`country`,`email`,`show_email`,`profile_url`,`photo`,`bio`,`is_active`,`sort_order`) VALUES\n('editorial','Editor in Chief','Dr Gagan Prit Kaur','Editor-in-Chief','Dr. B. R. Ambedkar University','India','editor@example.com',1,'https://scholar.google.com/',NULL,'Specialization: Education',1,1),\n('reviewer','','Dr Sample Reviewer','Associate Professor','Some University','Nepal',NULL,0,NULL,NULL,NULL,1,1);",
 'Issue (special issue: text allowed in volume / issue_number)' => "INSERT INTO `issues` (`volume`,`issue_number`,`is_special`,`slug`,`title`,`pub_year`,`status`) VALUES\n('5','1',0,'volume-5-issue-1','January-March 2027',2027,'published'),\n('5','S1',1,'volume-5-issue-s1','Special Issue on Education',2027,'draft');",
 'Article (issue_id = ID of an existing issue; id is the article ID)' => "INSERT INTO `articles` (`id`,`slug`,`title`,`abstract`,`keywords`,`issue_id`,`page_start`,`page_end`,`language`,`doi`,`doi_url`,`publication_date`,`pdf_file`,`pdf_original_name`,`pdf_galley_id`,`article_code`,`status`) VALUES\n(700,'article-700','Title of the article','Abstract text …','keyword one, keyword two',21,'1','12','en','10.63671/ijsssr.v5i1.700','https://doi.org/10.63671/ijsssr.v5i1.700','2027-03-31','700.pdf','IJSSSR-0900_p_1-12.pdf',600,'IJSSSR-0900','published');",
 'Authors of that article (sort_order = author order)' => "INSERT INTO `article_authors` (`article_id`,`full_name`,`department`,`institution`,`country`,`ror_id`,`email`,`orcid`,`is_corresponding`,`sort_order`) VALUES\n(700,'First Author','Department of Education','Some University','India','012bxv356','first@example.com','0000-0002-1825-0097',1,1),\n(700,'Second Author',NULL,'Another University','India',NULL,NULL,NULL,0,2);",
 'References of that article' => "INSERT INTO `article_references` (`article_id`,`ref_text`,`ref_doi`,`sort_order`) VALUES\n(700,'Sharma, A. (2020). Title of paper. Journal, 5(2), 1-10.','10.1234/abc',1),\n(700,'Kumar, R. (2019). Book name. Publisher.',NULL,2);",
 'Static page' => "INSERT INTO `pages` (`slug`,`title`,`content`,`status`) VALUES ('my-new-page','My new page','<p>Hello</p>','published');",
 'Highlight / Call for Papers' => "INSERT INTO `highlights` (`label`,`title`,`body`,`deadline`,`link_url`,`link_text`,`is_active`,`sort_order`) VALUES ('Call for Papers','Special issue on …','<p>Details …</p>','Last date: 30 December 2027','https://example.com/submit-your-article','Submit now',1,1);",
 'Indexing entry' => "INSERT INTO `indexing_partners` (`name`,`url`,`sort_order`,`is_active`) VALUES ('DOAJ','https://doaj.org',1,1),('BASE','https://www.base-search.net',2,1);",
];
?>
<p class="muted">Optional power tool: paste one or many <code>INSERT</code> statements and the data is saved to the website. Normal forms (Articles, Issues, Editorial Board …) work as usual; use this only when you want to enter data fast. Everything runs <strong>all-or-nothing</strong>: if one statement is wrong, nothing is saved. Only <code>INSERT INTO</code> on these tables is accepted: <?= e(implode(', ', $allowed)) ?>.</p>
<?php if ($result): ?><div class="alert alert-info"><?= e($result) ?></div><?php endif; ?>
<form method="post" class="form"><?= csrf_field() ?>
<?= fld('SQL (INSERT statements, separated by semicolons)', 'sql', $sqlText, ['type' => 'textarea', 'rows' => 12, 'attrs' => 'style="font-family:monospace;font-size:.82rem" spellcheck="false"']) ?>
<p><button class="btn btn-light" type="submit" name="mode" value="check">Check only</button> <button class="btn" type="submit" name="mode" value="run" onclick="return confirm('Run this import now?')">Run import</button></p></form>
<h2>Samples (copy, change the values, paste above)</h2>
<?php foreach ($samples as $t => $s): ?><h3 style="font-size:1rem;margin:14px 0 4px"><?= e($t) ?></h3><pre class="code" style="max-height:none"><?= e($s) ?></pre><?php endforeach; ?>
<p class="small muted">Tips: strings go in single quotes ('…'); write a quote inside text as two quotes (''). Use NULL for empty values. Insert the issue first, then the article, then its authors and references (the article must exist before authors/references are added). The article ID in <code>article_id</code> must be the same ID you gave the article.</p>
<?php admin_footer();
