<?php
// Default data used by the installer.
function seed_defaults(PDO $pdo, array $o): void {
    $name = $o['journal_name'] ?: 'International Journal of Example Studies';
    $short = ''; foreach (preg_split('/\s+/', preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $name), -1, PREG_SPLIT_NO_EMPTY) as $w) { if (!in_array(strtolower($w), ['of', 'and', 'the', 'for', 'in', 'on', 'a', 'an'], true)) $short .= mb_strtoupper(mb_substr($w, 0, 1)); }
    $short = mb_substr($short, 0, 10);
    $settings = [
        'journal_name' => $name, 'journal_short_name' => $o['short_name'] ?? $short, 'journal_abbreviation' => '', 'issn_print' => '', 'issn_online' => '',
        'publisher_name' => 'Your Publisher Name', 'publisher_address' => '', 'journal_logo' => '',
        'journal_description' => 'An open access, peer-reviewed academic journal publishing original research. Edit this description in Admin → Journal Settings.',
        'journal_url' => $o['site_url'], 'journal_email' => $o['admin_email'], 'submission_email' => $o['admin_email'],
        'editor_in_chief' => '', 'contact_address' => '', 'contact_phone' => '',
        'doi_prefix' => '', 'footer_right_html' => '', 'doi_separator' => '.', 'doi_suffix_pattern' => 'v{VOLUME}i{ISSUE}.{ARTICLE_ID}',
        'crossref_depositor_name' => '', 'crossref_depositor_email' => '', 'crossref_registrant' => '',
        'copyright_statement' => '© ' . date('Y') . ' The Authors. Published by the journal publisher.',
        'license_name' => 'Creative Commons Attribution 4.0 International (CC BY 4.0)', 'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
        'publication_frequency' => 'Quarterly', 'journal_language' => 'en', 'timezone' => $o['timezone'] ?? 'UTC',
        'footer_text' => 'All articles are published under an open access licence.',
        'article_types' => "Research Article\nReview Article\nCase Study\nShort Communication\nBook Review\nEditorial\nLetter to the Editor",
        'submission_guidelines' => '<h2>How to submit</h2><p>Please prepare your manuscript following the Author Guidelines and send it as an email attachment (Word or PDF) to the submission address shown above. Include the title, all author names, affiliations, ORCID iDs and the corresponding author\'s email address.</p><h2>Manuscript preparation</h2><ul><li>Title, abstract (150–250 words) and 4–6 keywords</li><li>Main text with clear headings</li><li>References in a consistent style</li><li>Declaration of conflicts of interest and funding</li><li>Confirmation that the work is original and not under review elsewhere</li></ul><p>You will receive an acknowledgement after we receive your email.</p>',
        'contact_intro' => '<p>For editorial enquiries, please contact us using the details below.</p>',
        'manuscript_template_latex' => is_file(dirname(__DIR__) . '/uploads/templates/manuscript-template.tex') ? 'manuscript-template.tex' : '',
        'manuscript_template' => is_file(dirname(__DIR__) . '/uploads/templates/manuscript-template.docx') ? 'manuscript-template.docx' : '',
        'seo_home_title' => '', 'seo_home_description' => '', 'seo_keywords' => '', 'seo_default_og_image' => '', 'google_site_verification' => '',
        'url_article_prefix' => 'article', 'url_issue_prefix' => 'issue', 'use_index_php' => '1', 'oai_enabled' => '1',
        'smtp_enabled' => '0', 'smtp_host' => '', 'smtp_port' => '587', 'smtp_encryption' => 'tls', 'smtp_user' => '', 'smtp_pass' => '', 'smtp_from_email' => '', 'smtp_from_name' => '', 'notify_email' => $o['admin_email'],
        'header_logo_height' => '56', 'header_tagline' => '', 'header_show_oa' => '1', 'header_show_peer' => '1', 'header_show_doi' => '1',
        'max_pdf_mb' => '20', 'max_image_mb' => '3', 'recent_articles_count' => '6', 'announcements_count' => '5',
    ];
    $st = $pdo->prepare('INSERT INTO journal_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_key = setting_key');
    foreach ($settings as $k => $v) { $st->execute([$k, $v]); }

    $pages = [
        ['about-the-journal', 'About the Journal', 'About the Journal', "<p>Describe your journal here: its history, mission and readership.</p><p>Edit this page in <strong>Admin → Static Pages</strong>.</p>"],
        ['aim-and-scope', 'Aim and Scope', 'Aim and Scope', "<p>Explain the aims of the journal and the subject areas it covers.</p>"],
        ['publication-ethics', 'Publication Ethics', 'Publication Ethics', "<p>This journal follows the principles of the Committee on Publication Ethics (COPE). Describe your policies on authorship, conflicts of interest, corrections and retractions.</p>"],
        ['peer-review-policy', 'Peer Review Policy', 'Peer Review Policy', "<p>Describe the peer review model (e.g. double-blind), the number of reviewers and typical review times.</p>"],
        ['author-guidelines', 'Author Guidelines', 'Author Guidelines', "<p>Provide formatting, structure and referencing instructions for authors.</p>"],
        ['publication-charges', 'Publication Charges', 'Publication Charges', "<p>State whether article processing charges apply, the amount and any waivers.</p>"],
        ['indexing-and-abstracting', 'Indexing and Abstracting', 'Indexing and Abstracting', "<p>List the databases and services that index this journal.</p>"],
        ['publication-frequency', 'Publication Frequency', 'Publication Frequency', "<p>This journal is published quarterly.</p>"],
        ['plagiarism-policy', 'Plagiarism Policy', 'Plagiarism Policy', "<p>Describe the similarity checking process and acceptable similarity thresholds.</p>"],
        ['copyright-and-licensing', 'Copyright and Licensing', 'Copyright and Licensing', "<p>Authors retain copyright. Articles are published under the licence stated in the page footer.</p>"],
    ];
    $st = $pdo->prepare("INSERT INTO pages (slug, title, content, seo_title, status) VALUES (?,?,?,?, 'published') ON DUPLICATE KEY UPDATE slug = slug");
    foreach ($pages as $p) { $st->execute([$p[0], $p[1], $p[3], $p[2]]); }

    if ((int)$pdo->query('SELECT COUNT(*) FROM menus')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO menus (parent_id, label, link_type, link_value, sort_order) VALUES (?,?,?,?,?)');
        $n = 0;
        $add = function ($label, $type, $val, $parent = null) use ($ins, $pdo, &$n) { $ins->execute([$parent, $label, $type, $val, ++$n]); return (int)$pdo->lastInsertId(); };
        $add('Home', 'path', ''); $add('Current Issue', 'path', 'current-issue'); $add('Archive', 'path', 'archives');
        $about = $add('About the Journal', 'page', 'about-the-journal');
        foreach ([['Aim and Scope', 'aim-and-scope'], ['Publication Frequency', 'publication-frequency'], ['Indexing and Abstracting', 'indexing-and-abstracting'], ['Copyright and Licensing', 'copyright-and-licensing']] as $c) $add($c[0], 'page', $c[1], $about);
        $add('Editorial Board', 'path', 'editorial-board'); $add('Reviewer Panel', 'path', 'reviewer-panel');
        $pol = $add('Policies', 'url', '#');
        foreach ([['Publication Ethics', 'publication-ethics'], ['Peer Review Policy', 'peer-review-policy'], ['Plagiarism Policy', 'plagiarism-policy'], ['Publication Charges', 'publication-charges']] as $c) $add($c[0], 'page', $c[1], $pol);
        $add('Author Guidelines', 'page', 'author-guidelines'); $add('Contact Us', 'path', 'contact'); $add('Submit Your Article', 'path', 'submit-your-article');
    }
    $pdo->prepare('INSERT INTO announcements (title, body, is_active, published_at) VALUES (?,?,1,CURDATE())')
        ->execute(['Welcome to ' . $name, 'The journal website is now online. Manage announcements in Admin → Announcements.']);
}
