<?php
require_role('admin');
$groups = [
    'journal' => ['Journal Settings', [
        ['journal_name', 'Journal full name', 'text', 'required'], ['journal_short_name', 'Journal short name', 'text'], ['journal_abbreviation', 'Journal abbreviation (ISO 4 – used in “How to cite” and metadata)', 'text', 'e.g. Int. J. Sci. Soc. Sci. Res.'],
        ['issn_print', 'Print ISSN', 'text', 'Format 1234-5678'], ['issn_online', 'Online ISSN (E-ISSN)', 'text', 'Format 1234-5678'],
        ['publisher_name', 'Publisher name', 'text'], ['publisher_address', 'Publisher address', 'textarea'],
        ['journal_logo', 'Journal logo (also used as favicon)', 'image'], ['journal_description', 'Journal description', 'textarea'],
        ['journal_url', 'Journal website URL', 'url'], ['journal_email', 'Journal email', 'email'],
        ['doi_prefix', 'DOI prefix', 'text', 'e.g. 10.63671/xxxx (DOI Management has the full DOI tools)'], ['doi_suffix_pattern', 'DOI suffix pattern', 'text', '{YEAR}.{VOLUME}.{ISSUE}.{ARTICLE_ID}'],
        ['copyright_statement', 'Copyright statement', 'textarea'], ['license_name', 'License name', 'text'], ['license_url', 'License URL', 'url'],
        ['publication_frequency', 'Publication frequency', 'text'], ['journal_language', 'Journal language (code)', 'text'],
        ['timezone', 'Default time zone', 'timezone'], ['footer_text', 'Footer text', 'textarea'],
        ['article_types', 'Article types (one per line)', 'textarea'],
    ]],
    'header' => ['Header & Logo', [
        ['journal_logo', 'Journal logo (small, PNG/JPG/WEBP)', 'image'], ['site_favicon', 'Favicon (browser-tab icon: ICO or PNG, 32×32 / 64×64)', 'favicon'], ['header_logo_height', 'Logo height in pixels (24–120)', 'number', 'Recommended 48–64. On mobile it is limited to 44 px automatically.'],
        ['journal_short_name', 'Short name (shown under the title)', 'text'], ['header_tagline', 'Tagline (optional)', 'text'],
        ['issn_print', 'Print ISSN (shown in header)', 'text', 'Format 1234-5678'], ['issn_online', 'Online ISSN / E-ISSN (shown in header)', 'text', 'Format 1234-5678'],
        ['footer_right_html', 'Footer right side (paste Flag Counter or any embed code; empty = nothing)', 'code'], ['header_bg_color', 'Header background colour', 'color', 'Hex code, e.g. #2B5336. Use a dark colour: the header text is white.'], ['menu_bg_color', 'Menu bar background colour', 'color', 'Hex code, e.g. #14365d. Use a dark colour: the menu text is white.'],
        ['menu_text_color', 'Menu item text colour', 'color', 'Hex code, e.g. #ffffff'], ['issn_hover_color', 'ISSN link hover colour', 'color', 'Colour of the ISSN number in the header when the mouse is over it.'],
        ['footer_bg_color', 'Footer background colour', 'color', 'e.g. #ffffff'], ['footer_text_color', 'Footer text colour', 'color', 'e.g. #5d6b7a'],
        ['header_doi_text', 'DOI badge text in the header (optional)', 'text', 'Leave empty to show the DOI prefix from DOI Management (10.63671/ijsssr).'],
        ['header_extra_badges', 'Extra header badges (one per line, same style as the other badges)', 'textarea', 'Example: UGC Approved   or   Scopus Indexed | https://example.com  (text | link makes the badge clickable). Empty = none.'], ['header_show_oa', 'Show “Open Access” badge', 'checkbox'], ['header_show_peer', 'Show “Peer Reviewed” badge', 'checkbox'], ['header_show_doi', 'Show DOI prefix badge', 'checkbox'],
    ]],
    'issuedisplay' => ['Issue Display', [
        ['toc_layout', 'Layout of the article list (issue page, home page)', 'select:list=List – roomy (more space between lines),classic=Classic – the earlier tighter look,cards=Cards,cards2=Two-column cards,compact=Compact list'],
        ['toc_title_color', 'Article title colour', 'color', 'e.g. #14365d'],
        ['toc_title_hover_color', 'Article title colour when the mouse is over it (hover)', 'color', 'e.g. #c2570c'],
    ]],
    'whatsapp' => ['WhatsApp', [
        ['whatsapp_enabled', 'Show the floating WhatsApp button (bottom of every page)', 'checkbox'],
        ['whatsapp_number', 'WhatsApp number with country code', 'text', 'Digits only, e.g. 919044158184 (91 = India). No + or spaces needed.'],
        ['whatsapp_message', 'Ready-made message', 'textarea', 'Use {journal} to insert the journal name automatically.'],
        ['whatsapp_side', 'Side of the screen', 'select:right=Right,left=Left'],
    ]],
    'marquee' => ['Marquee', [
        ['marquee_enabled', 'Show the scrolling text strip on the home page (above the journal name)', 'checkbox'],
        ['marquee_label', 'Small label at the left (empty = none)', 'text', 'e.g. Latest, Notice, Call for Papers'],
        ['marquee_text', 'Text (one message per line)', 'textarea', 'To make a message clickable write:  Message text | https://link'],
        ['marquee_style', 'Colour style', 'select:amber=Amber (yellow),green=Green,blue=Blue,red=Red,dark=Dark,custom=Custom (use the two colours below)'],
        ['marquee_bg', 'Custom background colour', 'color', 'Used only when the style is “Custom”'], ['marquee_color', 'Custom text colour', 'color', 'Used only when the style is “Custom”'],
        ['marquee_speed', 'Seconds for one full scroll (higher = slower)', 'number', 'Default 35'],
    ]],
    'submission' => ['Submission & Contact', [
        ['submission_email', 'Submission email address', 'email'], ['submission_guidelines', 'Submission guidelines (shown on “Submit Your Article”)', 'html'],
        ['manuscript_template', 'Manuscript template – MS Word (.docx)', 'template'], ['manuscript_template_latex', 'Manuscript template – LaTeX (.tex or .zip)', 'template'], ['copyright_form', 'Copyright form (Word .docx / PDF) – shown as a download in the sidebar and on the Submit page', 'template'],
        ['editor_in_chief', 'Editor-in-Chief', 'text'], ['publisher_address', 'Publisher address (shown on the Contact page)', 'textarea'],
        ['submission_form_enabled', 'Show the online manuscript submission form on “Submit Your Article”', 'checkbox'], ['submission_notify_email', 'Email new submissions to', 'email', 'Defaults to the submission email / journal email. Submissions are always saved in Admin → Submissions.'], ['submission_max_mb', 'Maximum manuscript size (MB, up to 20)', 'number', 'The server (php.ini upload_max_filesize / post_max_size) may allow less; the form shows the real limit.'],
        ['contact_form_enabled', 'Show the “Send us a message” form on the Contact page', 'checkbox'], ['contact_notify_email', 'Also email new messages to', 'email', 'Defaults to the journal email. Messages are always saved in Admin → Messages.'],
        ['publisher_phone', 'Publisher mobile / phone number (shown on the Contact page)', 'text'],
        ['support_contact_name', 'Support contact – name (e.g. Dr Gagan Prit Kaur (Editor in Chief))', 'text'], ['support_contact_phone', 'Support contact – phone', 'text'], ['support_contact_email', 'Support contact – email', 'email'], ['contact_intro', 'Contact page introduction', 'html'],
    ]],
    'crossref' => ['Crossref', [
        ['crossref_depositor_name', 'Depositor name', 'text', 'Defaults to publisher name'], ['crossref_depositor_email', 'Depositor email', 'email', 'Defaults to journal email'], ['crossref_registrant', 'Registrant (publisher)', 'text', 'Defaults to publisher name'],
    ]],
    'seo' => ['SEO Settings', [
        ['seo_home_title', 'Homepage title', 'text'], ['seo_home_description', 'Homepage meta description', 'textarea'], ['seo_keywords', 'Homepage meta keywords', 'text'],
        ['seo_default_og_image', 'Default social sharing image', 'image'], ['google_site_verification', 'Google Search Console verification code', 'text', 'Only the content value of the meta tag'],
        ['use_index_php', 'Put “index.php” in page links (https://domain.com/index.php/archive)', 'checkbox'],
        ['url_journal_path', 'Journal path in links (optional, e.g. j)', 'text', 'Empty = /index.php/archive.   j = /index.php/j/archive.  Letters, numbers, - and _ only. Old links redirect to the new style automatically.'],
        ['pdf_link_style', 'PDF link number style', 'select:galley=Old OJS number  (/article/view/478/426.pdf),id=Same as article ID  (/article/view/478/478.pdf)'], ['oai_enabled', 'OAI-PMH feed enabled', 'checkbox'], ['oai_admin_email', 'OAI-PMH admin email', 'email', 'Defaults to the journal email'],
        ['url_article_prefix', 'Article URL prefix', 'text', 'Default: article → /article/view/133'], ['url_issue_prefix', 'Issue URL prefix', 'text', 'Default: issue → /issue/view/16'],
    ]],
    'email' => ['Email Settings', [
        ['author_email_enabled', 'Send an email to the authors when their article is published', 'checkbox'], ['smtp_enabled', 'Use SMTP', 'checkbox'], ['smtp_host', 'SMTP host', 'text'], ['smtp_port', 'SMTP port', 'number'], ['smtp_encryption', 'Encryption', 'select:tls=STARTTLS (587),ssl=SSL/TLS (465),none=None'],
        ['smtp_user', 'SMTP username', 'text'], ['smtp_pass', 'SMTP password', 'password', 'Leave blank to keep the current password'], ['smtp_from_email', 'From email', 'email'], ['smtp_from_name', 'From name', 'text'], ['notify_email', 'Notification email', 'email'],
        ['apc_payment_url', 'Article Processing Charge (APC) payment link (used in the acceptance email)', 'url', 'Saved once; sent to authors when a manuscript is marked Accepted. The copyright form link comes from Journal Settings → Submission & Contact.'],
        ['certificate_generator_url', 'Fallback certificate generator URL (only used for a journal that has no generator selected)', 'url', 'Normally leave this empty: each journal’s generator is selected in Certificate Settings. Must start with https://'],
    ]],
    'layout' => ['Page Layouts', [
        ['article_author_layout', 'Article page: layout of authors and affiliations', 'select:stacked=Stacked - name on one line and affiliation on the next line (default),grid=Cards - two columns with name and affiliation on separate lines,numbered=Numbered - names in one line and numbered affiliations listed below,inline=Compact - authors side by side (earlier look)', 'The author name and the affiliation are always shown on separate lines.'],
        ['article_refs_initial', 'Article page: references shown before the Show More button (0 = show all)', 'number', 'Default 5. Remaining references appear when the visitor clicks Show More; the button then reads Show Less.'],
        ['contact_layout', 'Contact page: layout of Journal Details and Send Message', 'select:rows=Row-wise - Journal Details above Send Message (default),columns=Column-wise - side by side (stacks automatically on phones)'],
        ['home_intro_autofit', 'Home page and header: journal name box size', 'select:on=Automatic - adapts to the journal name length and content (default),off=Fixed size (earlier look)'],
        ['home_intro_align', 'Home page: alignment of the journal name box', 'select:left=Left (default),center=Centered'],
    ]],
    'system' => ['Uploads & Display', [
        ['max_pdf_mb', 'Maximum PDF size (MB)', 'number', 'Also limited by PHP upload_max_filesize on your host'], ['max_image_mb', 'Maximum image size (MB)', 'number'],
        ['show_recent_articles', 'Show “Recently Published Articles” on the home page', 'checkbox'], ['recent_articles_count', 'How many recent articles to show', 'number'], ['announcements_count', 'Announcements on homepage', 'number'],
    ]],
];
$g = (string)($_GET['g'] ?? 'journal'); if (!isset($groups[$g])) $g = 'journal';
$errors = [];
if (is_post()) {
    csrf_verify();
    if (post('send_sample') !== '') {
        $to = post('test_to') ?: setting('notify_email'); $err = null;
        $sid = (int)val("SELECT id FROM articles WHERE status = 'published' ORDER BY id DESC LIMIT 1");
        $sa = $sid ? article_by_slug($sid . 'a') : null;
        if (!$sa) flash('Publish at least one article first.', 'danger');
        else { if (trim((string)$sa['certificate_no']) === '') $sa['certificate_no'] = 'SAMPLE-CERT-0001'; if (trim((string)$sa['paper_id']) === '') $sa['paper_id'] = 'SAMPLE-ID-0001';
            [$html, $text] = author_mail_html($sa, ['full_name' => 'Dr Sample Author']); if (send_mail($to, 'SAMPLE – Your article is published – ' . journal_abbrev(), $text, $err, $html)) flash('Sample publication email sent to ' . $to . '.'); else flash('Sample email failed: ' . $err, 'danger'); }
        redirect(aurl('settings', ['g' => $g]));
    }
    if (post('send_test') !== '') {
        $to = post('test_to') ?: setting('notify_email'); $err = null;
        [$th, $tt] = test_mail_html(); if (send_mail($to, 'Test email from ' . setting('journal_name'), $tt, $err, $th)) flash('Test email sent to ' . $to . '.'); else flash('Test email failed: ' . $err, 'danger');
        redirect(aurl('settings', ['g' => $g]));
    }
    $save = [];
    foreach ($groups[$g][1] as $f) {
        [$key, $label, $type] = $f;
        $v = $_POST[$key] ?? '';
        if (is_array($v)) $v = '';
        $v = is_string($v) ? trim($v) : '';
        if ($type === 'checkbox') $v = !empty($_POST[$key]) ? '1' : '0';
        elseif ($type === 'color') { if ($v === '') { $v = ''; } elseif (!preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v)) { $errors[] = $label . ': enter a hex colour like #2B5336.'; } else { $v = strtolower($v); } }
        elseif ($type === 'html' || $type === 'code') $v = clean_html((string)($_POST[$key] ?? ''));
        elseif ($type === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $errors[] = $label . ': invalid email address.';
        elseif ($type === 'url' && $v !== '' && !preg_match('#^https?://#i', $v)) $errors[] = $label . ': must start with http:// or https://';
        elseif ($type === 'number') $v = (string)max(0, (int)$v);
        elseif ($type === 'timezone' && !in_array($v, timezone_identifiers_list(), true)) $v = 'UTC';
        elseif ($key === 'whatsapp_number') { $v = preg_replace('/\D+/', '', $v); if ($v !== '' && (strlen($v) < 8 || strlen($v) > 15)) $errors[] = 'WhatsApp number must have 8–15 digits including the country code.'; }
        elseif ($key === 'issn_print' || $key === 'issn_online') { if ($v !== '' && !preg_match('/^\d{4}-\d{3}[\dXx]$/', $v)) $errors[] = $label . ' must look like 1234-5678.'; $v = strtoupper($v); }
        elseif ($key === 'doi_prefix' && $v !== '' && !preg_match('#^10\.\d{4,9}(/[^\s]*)?$#', $v)) $errors[] = 'DOI prefix must start with 10.xxxx';
        elseif ($key === 'doi_suffix_pattern' && $v !== '' && preg_match('/[\s"<>]/', $v)) $errors[] = 'DOI suffix pattern contains invalid characters.';
        elseif (($key === 'url_article_prefix' || $key === 'url_issue_prefix')) { $v = slugify($v ?: ($key === 'url_article_prefix' ? 'article' : 'issue'), 30); if (in_array($v, ['admin', 'install', 'app', 'assets', 'uploads'], true)) $errors[] = 'URL prefix “' . $v . '” is reserved.'; }
        elseif ($key === 'smtp_pass' && $v === '') { continue; }
        $save[$key] = $v;
    }
    if (!$errors) {
        try {
            foreach ($groups[$g][1] as $f) {
                [$key, $label, $type] = $f;
                if ($type === 'image' || $type === 'template' || $type === 'favicon') {
                    if (has_upload($key)) {
                        $old = setting($key);
                        $new = $type === 'image' ? save_image($key, $key) : ($type === 'favicon' ? save_favicon($key) : save_template($key, $key === 'copyright_form' ? 'copyright-form' : 'manuscript-template'));
                        save_setting($key, $new);
                        if ($old) { if ($type === 'image' || $type === 'favicon') delete_image_file($old); else { $p = upload_dir('templates') . '/' . basename($old); if (is_file($p)) @unlink($p); } }
                    } elseif (!empty($_POST['remove_' . $key])) {
                        $old = setting($key); save_setting($key, '');
                        if ($old) { if ($type === 'image' || $type === 'favicon') delete_image_file($old); else { $p = upload_dir('templates') . '/' . basename($old); if (is_file($p)) @unlink($p); } }
                    }
                    continue;
                }
                if (array_key_exists($f[0], $save)) save_setting($f[0], $save[$f[0]]);
            }
            log_activity('settings_save', $g); flash('Settings saved.'); redirect(aurl('settings', ['g' => $g]));
        } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); }
    }
}
admin_header($groups[$g][0], 'settings');
echo '<div class="tabs">'; foreach ($groups as $k => $gr) echo '<a class="' . ($k === $g ? 'on' : '') . '" href="' . e(aurl('settings', ['g' => $k])) . '">' . e($gr[0]) . '</a>'; echo '</div>';
foreach ($errors as $er) echo '<div class="alert alert-danger">' . e($er) . '</div>'; ?>
<form method="post" enctype="multipart/form-data" class="form" action="<?= e(aurl('settings', ['g' => $g])) ?>"><?= csrf_field() ?>
<?php foreach ($groups[$g][1] as $f):
    [$key, $label, $type] = $f; $extra = $f[3] ?? ''; $cur = $_POST[$key] ?? setting($key);
    if (is_array($cur)) $cur = '';
    if ($key === 'article_refs_initial' && trim((string)$cur) === '') $cur = '5';
    if ($key === 'whatsapp_message' && trim((string)$cur) === '') $cur = 'Hello, I am interested in {journal}. Can you please provide more details?';
    $o = ['help' => ($extra && $extra !== 'required') ? $extra : '', 'required' => $extra === 'required'];
    if ($type === 'textarea') echo fld($label, $key, $cur, $o + ['type' => 'textarea', 'rows' => 3]);
    elseif ($type === 'html') echo fld($label, $key, $cur, $o + ['type' => 'html', 'rows' => 10]);
    elseif ($type === 'checkbox') echo fld($label, $key, setting($key, in_array($key, ['show_recent_articles', 'author_email_enabled', 'contact_form_enabled', 'submission_form_enabled', 'oai_enabled', 'header_show_oa', 'header_show_peer', 'header_show_doi'], true) ? '1' : '0') === '1' ? 1 : 0, ['type' => 'checkbox']);
    elseif ($type === 'password') echo fld($label, $key, '', $o + ['type' => 'password', 'attrs' => 'autocomplete="new-password"']);
    elseif ($type === 'timezone') { $opts = []; foreach (timezone_identifiers_list() as $tz) $opts[$tz] = $tz; echo fld($label, $key, setting($key, 'UTC'), $o + ['type' => 'select', 'options' => $opts]); }
    elseif (strpos($type, 'select:') === 0) { $opts = []; foreach (explode(',', substr($type, 7)) as $p) { [$k2, $v2] = explode('=', $p, 2); $opts[$k2] = $v2; } echo fld($label, $key, setting($key), $o + ['type' => 'select', 'options' => $opts]); }
    elseif ($type === 'color') {
        $def = color_defaults()[$key] ?? '#14365d'; $cv = trim((string)$cur) !== '' ? (string)$cur : $def;
        $full = preg_match('/^#[0-9a-fA-F]{3}$/', $cv) ? '#' . $cv[1] . $cv[1] . $cv[2] . $cv[2] . $cv[3] . $cv[3] : (preg_match('/^#[0-9a-fA-F]{6}$/', $cv) ? $cv : $def);
        echo '<div class="fg"><label>' . e($label) . '</label><div class="inline-form"><input type="color" value="' . e($full) . '" data-color-pick style="width:54px;height:36px;padding:2px"> <input type="text" name="' . e($key) . '" value="' . e($cv) . '" maxlength="7" data-color-text style="width:110px" placeholder="' . e($def) . '"></div>' . ($extra && $extra !== 'required' ? '<small class="help">' . e($extra) . '</small>' : '') . '</div>';
    }
    elseif ($type === 'code') echo fld($label, $key, $key === 'footer_right_html' && !isset($_POST[$key]) ? footer_right_html() : $cur, $o + ['type' => 'textarea', 'rows' => 7, 'attrs' => 'style="font-family:monospace;font-size:.82rem"']);
    elseif ($type === 'image' || $type === 'template' || $type === 'favicon') {
        $cv = setting($key);
        if ($cv) { echo '<div class="fg"><label>' . e($label) . ' — current</label>' . ($type !== 'template' ? '<img src="' . e(upload_url($cv)) . '" alt="" style="max-height:70px">' : '<a href="' . e(upload_url($cv, 'templates')) . '">' . e($cv) . '</a>') . fld('Remove', 'remove_' . $key, 0, ['type' => 'checkbox']) . '</div>'; }
        echo fld($cv ? 'Replace: ' . $label : $label, $key, '', ['type' => 'file', 'accept' => $type === 'template' ? '' : 'accept="image/*,.ico"']);
    } else echo fld($label, $key, $cur, $o + ['type' => $type]);
endforeach; ?>
<p><button class="btn" type="submit">Save settings</button></p></form>
<?php if ($g === 'seo'): ?><div class="alert alert-info"><strong>Sitemap:</strong> <a href="<?= e(url('sitemap.xml')) ?>" target="_blank" rel="noopener"><?= e(url('sitemap.xml')) ?></a> &nbsp;|&nbsp; <strong>robots.txt:</strong> <a href="<?= e(url('robots.txt')) ?>" target="_blank" rel="noopener"><?= e(url('robots.txt')) ?></a><br><strong>OAI-PMH:</strong> <a href="<?= e(url('oai')) ?>?verb=Identify" target="_blank" rel="noopener"><?= e(url('oai')) ?></a> (base URL to register with BASE, CORE, OpenAIRE, etc.)<br>Submit the sitemap URL in Google Search Console → Sitemaps. It is generated automatically and is intentionally not linked in the public footer.</div><?php endif; ?>
<?php if ($g === 'email'): ?><form method="post" class="form inline-form" action="<?= e(aurl('settings', ['g' => 'email'])) ?>"><?= csrf_field() ?><fieldset><legend>Send a test email</legend>
<input type="email" name="test_to" placeholder="<?= e(setting('notify_email')) ?>"><button class="btn btn-light" type="submit" name="send_test" value="1">Send test</button> <button class="btn btn-light" type="submit" name="send_sample" value="1">Send SAMPLE “article published” email</button></fieldset></form><?php endif; ?>
<?php admin_footer();
