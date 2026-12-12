=====================================================================
 LIGHTWEIGHT JOURNAL PUBLISHING SYSTEM  (PHP + MySQL, OJS alternative)
=====================================================================

REQUIREMENTS
- Apache or LiteSpeed with mod_rewrite and .htaccess support (standard cPanel hosting)
- PHP 7.4 or newer (8.1+ recommended) with: pdo_mysql, mbstring, dom/libxml. fileinfo is recommended.
- A MySQL / MariaDB database (create it in cPanel -> MySQL Databases, with a user that has ALL privileges)
- No Composer, Node, npm or SSH needed.

INSTALLATION (about 5 minutes)
1. In cPanel create an empty MySQL database + user; note host (usually "localhost"), name, user, password.
2. Upload journal-system.zip to the folder of your domain (e.g. public_html) with File Manager and click Extract.
   (The files index.php, .htaccess, admin/, app/, assets/, install/, uploads/ must sit directly in that folder.)
   Make sure the hidden file .htaccess was extracted (File Manager -> Settings -> Show hidden files).
3. Open your website in the browser. The installation wizard appears automatically (or open /install/).
4. Check the requirements list, enter database details, website URL, administrator username/email/password
   (min. 10 characters with letters and numbers) and press "Install".
5. The installer tests the connection, creates all tables, default settings, menu, static pages and the admin
   account, writes app/config.php and creates app/installed.lock so it cannot run twice.
6. Log in at  https://your-domain/admin/  and then DELETE the install/ folder.

HEADER, LOGO, ISSN
  Admin -> Header & Logo: upload a small logo, set its height (24-120 px), short name, tagline, Print ISSN and
  E-ISSN (shown as badges in the header), and switch the Open Access / Peer Reviewed / DOI badges on or off.
  The header is responsive; on phones the logo shrinks to max 44 px and badges wrap.

SPEED
  No external fonts/CDNs/libraries; CSS is minified (~7 KB), JS ~1 KB, images lazy-loaded. Pages send an ETag and
  answer "304 Not Modified" when unchanged; CSS/JS are cached for a month and PDFs for a week (needs mod_expires).

NEW IN THIS UPDATE
  Sitemap            : /sitemap.xml now lists every published article landing page AND its PDF address (e.g. /index.php/j/article/view/112/101.pdf),
                       issues, pages, plus every other same-domain link used on the site (menus, Our Journals, page texts, announcements,
                       highlights, marquee, downloads). Admin, install and app addresses are never listed. Submit it in Google Search Console.
                       Google Scholar reads the citation_* tags (incl. citation_pdf_url) of each article page; the PDF address in the sitemap and
                       in that tag is the same, so keep PDF link style unchanged once indexed.
  Submit page order  : email box -> submission guidelines -> online form (last). The form is two-column and can be hidden.
  Submit form ON/OFF : Admin -> Dashboard or Admin -> Submissions: big "Turn OFF / Turn ON" button (same switch as Journal Settings -> Submission & Contact).
  Downloads          : Copyright Form, MS Word Template and LaTeX Template are listed in the "Important Links" card (home page, right column)
                       and as buttons on the Submit page. Upload/replace in Journal Settings -> Submission & Contact (a default copyright form is included).
  Our Journals       : Admin -> Our Journals: add journal name + link, reorder, hide, rename the tab. It appears as the last drop-down tab of the main menu.
  Clean HTML         : every public page is sent without indentation, line breaks, comments or extra spaces (pre/textarea/script/style are protected).

USING THE SYSTEM FOR ANOTHER DOMAIN / JOURNAL
  One installation = one domain = one journal (own database). For each new journal:
  1. Create a new empty MySQL database + user in cPanel for that domain.
  2. Upload and extract journal-system.zip in that domain's folder (hidden .htaccess included), open the domain, run the installer.
     Use the real website URL (https://www.newdomain.com, no trailing slash). New installs start without a logo, DOI prefix, abbreviation or Flag Counter.
  3. Admin -> Journal Settings: name, short name, abbreviation, ISSNs, publisher, logo, DOI prefix. Header & Logo: colours, favicon, footer right side.
  4. Admin -> Journal Settings -> SEO: choose "Put index.php in links" / "Journal path in links" as you want your URLs. Add Search Console code.
  5. Replace the Word / LaTeX templates and the copyright form (Submission & Contact), edit the submission guidelines, add Issues, Articles, Our Journals.
  6. Delete the install/ folder. Submit https://www.newdomain.com/sitemap.xml in Google Search Console. All links, sitemap, robots.txt and OAI follow the domain automatically.
  To move an existing journal to a new domain instead: copy the files, import the SQL backup (Admin -> Backup), then change 'site_url' in app/config.php.

NEW IN THIS VERSION (see Admin menus)
  Marquee            : Admin -> Journal Settings -> tab "Marquee": scrolling strip above the journal name (colour styles, own text, links).
  Special issues     : Admin -> Issues -> tick "Special issue": Volume and Issue may then contain letters (e.g. S1).
  Author email       : when an article becomes Published the authors get a designed email (volume/issue, DOI, title, Article ID code).
                       The Article ID code is read from the PDF file name before "_p_" (IJSSSR-0818_p_50-59.pdf -> IJSSSR-0818).
                       Switch on/off + send a sample: Journal Settings -> Email Settings. Needs working email (SMTP is best).
  Journal path       : Journal Settings -> SEO tab -> "Journal path in links": empty = /index.php/archive, j = /index.php/j/archive.
                       Old OJS links (/index.php/j/article/download/478/426) always redirect to the current PDF/article address.
                       "PDF link number style" chooses /article/view/478/426.pdf (old OJS number) or /article/view/478/478.pdf.
  www                : if app/config.php 'site_url' starts with www, domain.com redirects to www.domain.com automatically.
  PDF                : opens inside the browser (viewer has Download; the saved name is the original upload name).
  BibTeX             : "Download BibTeX" under How to cite on every article page.
  Backup             : Admin -> Backup & Database: download uploads as ZIP, or a full backup (database + uploads).
  Data Import (SQL)  : Admin -> Data Import (SQL): paste INSERT statements (samples included). Editorial Board / Reviewer Panel pages
                       also accept pasted HTML or a text list.
  Colours            : header, menu bar, menu text, ISSN hover, footer background and footer text colours in Header & Logo.

ONLINE MANUSCRIPT SUBMISSION
  "Submit Your Article" page has a form: corresponding author name, email, country (type-ahead list, guessed from the device), institution,
  title, keywords, abstract and one file (Word .doc/.docx, LaTeX .tex, ZIP, PDF; up to 20 MB). The author gets an English confirmation email
  ("Dear Author <name>, ... sent for review ... acceptance or rejection by email ... plagiarism below 15% ... Editorial Team, <journal>").
  The journal also gets a notification. Admin -> Submissions: table with search/filter, details, private file download, status
  (New / Under review / Accepted / Rejected / Withdrawn), internal note, "Create article from this submission", delete.
  Files are saved in app/submissions/ (blocked from the web; included in the "full backup" ZIP). The real upload limit is the smaller of
  20 MB and your server's upload_max_filesize / post_max_size (raise them in cPanel -> MultiPHP INI Editor if the form shows less than 20 MB).
  Switch off / change limit / notification address: Journal Settings -> Submission & Contact.

CONTACT FORM
  Contact page has "Send us a message" (name, email, country, message). Country is pre-filled from the device's time zone / language
  (no permission prompt; the visitor can change it). On phones the browser can offer the saved email (autofill). Messages are saved in
  Admin -> Messages (unread badge, reply by email, delete) and also emailed to the journal email / "Also email new messages to".
  Spam protection: hidden trap field, timed form token, max 5 messages per IP per hour. Switch off in Journal Settings -> Submission & Contact.

WHATSAPP & ISSUE DISPLAY
  WhatsApp button : Admin -> WhatsApp: number with country code (919044158184), message with {journal} for the journal name,
                    side (right/left). Round green button fixed at the bottom of every page; no external script is loaded.
  Issue display   : Admin -> Issue Display: roomy list / classic (earlier look) / cards / two-column cards / compact, article title colour and hover colour.

COLOURS
  Admin -> Header & Logo -> "Header background colour" and "Menu bar background colour": type a hex code (e.g. #2B5336) or pick it.

LINKS WITH index.php, OAI-PMH, TEMPLATES, CONTACT
  index.php in links : Admin -> Journal Settings -> SEO tab -> "Put index.php in page links". ON  = https://domain.com/index.php/archive
                       (every other style still works and is redirected to this one); OFF = https://domain.com/archive.
                       "public_html" is only the server folder: it never appears in links on a live domain. Set the site address
                       once in app/config.php ('site_url' => 'https://www.yourdomain.com', no /public_html) when you move from localhost.
  OAI-PMH            : https://domain.com/oai?verb=Identify  (also ListRecords, ListIdentifiers, GetRecord, ListSets, ListMetadataFormats; oai_dc).
                       Sets = issues. Register this base URL (https://domain.com/oai) with BASE, CORE, OpenAIRE etc. Switch off in the SEO tab.
  Templates          : Submit page offers MS Word and LaTeX templates (uploads/templates/manuscript-template.docx / .tex). Replace in
                       Journal Settings -> Submission & Contact.
  Contact page       : publisher address + "Support Contact" (name, phone, email) from Journal Settings -> Submission & Contact.
  Journal abbreviation: Journal Settings -> "Journal abbreviation" (Int. J. Sci. Soc. Sci. Res.) is used in "How to cite", Scholar tag
                       citation_journal_abbrev and Crossref abbrev_title.
  Highlights         : can carry an image (shown on the left of the box).

REFERENCES, COUNTRY LIST, ROR, HIGHLIGHTS
  References : paste/add references normally. A DOI link at the end (https://doi.org/10... or doi:10...) is detected
               automatically, removed from the text and shown as a clickable DOI link; it also goes to Crossref.
  Country    : type-ahead list of all countries in the author form, board form and Authors page (other text allowed).
  ROR        : author form -> "Institution ROR ID or link" (+ "Find ROR" search button, needs internet in your browser).
               The article page shows a small ROR icon after the institution that opens https://ror.org/<id>.
               (assets/img/ror.svg is a simple stand-in icon; replace that file with the official ROR logo if you like.)
               Crossref XML includes the ROR as institution_id.
  Highlights : Admin -> Highlights / Call for Papers. Boxes appear on the front page under the introduction.

FOOTER, FAVICON, INDEXING LIST
  Footer right side : Admin -> Header & Logo -> "Footer right side". The Flag Counter code of IJSSSR (kFKW) is already
                      there by default; paste another embed code to replace it, empty the box to hide it.
  Favicon           : Admin -> Header & Logo -> "Favicon" (ICO/PNG 32x32 or 64x64).
  Indexing logos    : Admin -> Indexing List. Add name + link + logo image (or paste many names at once, then upload the
                      logos one by one). They appear in the right column of the home page and of every article page.
  Dates             : only the ARTICLE publication date is shown/exported (page, Google Scholar, Dublin Core, Crossref).
                      Crossref gets the issue YEAR only. Issue dates are never shown.

FINAL LINK FORMAT
  Issue page   : https://domain.com/issue/view/16          (number = issue ID, same as old OJS)
  Article page : https://domain.com/article/view/133
  Article PDF  : https://domain.com/article/view/650/563.pdf   (served in place, address bar ends with .pdf)
                 650 = article ID, 563 = the old OJS galley number (kept per article; imported). If no number is stored the
                 article ID is used (/article/view/650/650.pdf). Admin -> Article form -> "PDF link number" changes it.
                 Old OJS links /article/view/650/563 and /article/download/650/563 redirect to the .pdf link.
  Older styles (/article/133, /article/133a, /article/133.pdf, /article/<title>, /issue/volume-4-issue-3) redirect (301) here.
  Archive page lists issues grouped by VOLUME. Header shows the ISSN under the journal title; only the header/top bar is green #2B5336; the rest of the site keeps the blue theme.
  Footer (right side): Admin -> Header & Logo -> "Footer right side" holds the Flag Counter code (paste any embed code).
  Issues without a cover image get an automatically drawn cover (journal, volume, issue, title, year).

URLS WITH index.php AND OLD OJS LINKS
  Every address also works with index.php in front, e.g. https://domain.com/index.php/archives or
  https://domain.com/index.php/article/<slug>. Old OJS links are redirected (301) to the new pages:
  /index.php/j/article/view/650 -> article page;  /index.php/j/article/view/650/563 and /article/download/650/563 -> the PDF;
  /index.php/j/issue/view/15 -> issue page;  /j/issue/archive, /j/issue/current, /j/about/..., /j/APC, /j/PRP, /j/ethics etc.
  (Article and issue numbers are the same as in OJS because the import keeps the IDs.)

PDF LINKS
  PDF address: https://domain.com/article/650/650.pdf (article id / article id .pdf). It serves the uploaded file in place;
  the stored file stays in uploads/articles/650.pdf (also reachable directly).
  The link on the website shows only the text you choose (default "PDF"; set per article in the PDF box of the
  article form). Clicking it saves the file under the original name that was uploaded (HTML download attribute);
  the real URL stays a plain .pdf file, which is what Google Scholar reads.
  Every PDF is a plain file: https://your-domain/uploads/articles/<article-slug>-<id>.pdf  (opens inline in the
  browser). Re-uploading a PDF for the same article keeps the same URL.

DOI FORMAT (default for IJSSSR)
  Prefix: 10.63671/ijsssr   Separator: .   Suffix pattern: v{VOLUME}i{ISSUE}.{ARTICLE_ID}
  Volume 4, Issue 3, Article ID 533  ->  10.63671/ijsssr.v4i3.533
  The article page shows it as the link https://doi.org/10.63671/ijsssr.v4i3.533 (Crossref/Scholar tags use the bare DOI).
  When adding an article you can type an "Article ID" (e.g. 533) so the DOI matches your existing numbering.

EDITORIAL BOARD & REVIEWER PANEL
  Admin -> Editorial Board / Reviewer Panel: add members (photo, designation, institution, ORCID, section heading),
  reorder with arrows, hide/show. Public pages: /editorial-board and /reviewer-panel (both in the main menu).

MANUSCRIPT TEMPLATE
  A ready Word template is included (uploads/templates/manuscript-template.docx) and linked on the
  "Submit Your Article" page. Replace it any time in Journal Settings -> Submission & Contact.

SITEMAP
  Not shown in the public footer. Admin sidebar has the sitemap.xml and robots.txt links; submit
  /sitemap.xml in Google Search Console.

FIRST STEPS AFTER INSTALL
1. Admin -> Journal Settings: journal name, ISSNs, publisher, logo, DOI prefix, Crossref depositor details.
2. Admin -> Issues -> Add issue; tick "Set as Current Issue".
3. Admin -> Articles -> Add article: add authors with "+ Add author" (unlimited, order is preserved),
   choose the issue, upload the PDF, set status Published. Use "Auto-generate a DOI" or type a DOI manually.
4. Admin -> Crossref XML Export to download the deposit file.

HOW THE KEY FEATURES WORK
- Current issue: only ONE issue can be current. The column issues.is_current holds 1 or NULL and has a UNIQUE
  index, so the database itself rejects two current issues; switching runs in a transaction
  (old one cleared, new one set). The homepage and /current-issue read it dynamically. Every other published
  issue automatically appears in /archives. If no issue is flagged current, the newest published issue is shown.
- Article pages (landing page /article/650; PDF /article/650/650.pdf; old /article/<title-slug> and /article/650a links redirect with 301) are server-rendered with: citation_* (Google Scholar/Highwire) tags, one
  citation_author per author, Dublin Core, Open Graph, Schema.org ScholarlyArticle JSON-LD and a canonical URL.
  Article PDFs are linked directly: /uploads/articles/article-<id>-<random>.pdf (no intermediate page).
  Replacing the PDF swaps the stored file name; the landing page link updates automatically.
- Issue pages: /issue/volume-4-issue-1 (prefixes configurable in SEO Settings).
- DOI: DOI Management -> prefix, separator, suffix pattern such as {YEAR}.{VOLUME:2}.{ISSUE:2}.{ARTICLE_ID:3}.
  Manual entry allowed; duplicates are rejected (UNIQUE index + check); an existing DOI is never replaced
  unless you explicitly tick the confirmation box. History is kept in doi_records.
- Crossref: schema 5.3.1 XML is built with DOMDocument (all special characters escaped), pre-checked for
  missing metadata (clear error list), re-parsed for well-formedness, and validated against the official XSD if
  you place it in app/schemas/ (see app/schemas/README.txt). Exporting does NOT register DOIs - upload the file
  in your Crossref account. The system only records "exported", never "registered".
- Author submissions are by email: /submit-your-article shows the submission address, guidelines (editable),
  a mailto link and an optional downloadable manuscript template (Settings -> Submission & Contact).
- /sitemap.xml and /robots.txt are generated dynamically. robots.txt does not block Googlebot/Google Scholar
  (only /admin/, /install/, /app/).

SECURITY NOTES
- Passwords: password_hash()/password_verify(); PDO prepared statements everywhere; CSRF token on every POST;
  output escaping; session cookies HttpOnly + SameSite (+Secure on HTTPS); session id regenerated on login;
  login rate limiting (5 failures / 15 min per IP); PDF uploads are checked by extension, "%PDF-" signature and
  MIME type, size limit configurable; uploads/ has script execution disabled; app/ is blocked by .htaccess.
- The SMTP password (optional) is stored in the database in plain text because it must be sent to the SMTP server.
- Enable HTTPS (free Let's Encrypt/AutoSSL in cPanel) and use an https:// Website URL.
- Behind a reverse proxy/CDN the rate limiter sees the proxy IP (REMOTE_ADDR is used on purpose).

UPLOAD SIZE LIMITS
Journal Settings -> Uploads & Display sets the maximum PDF size, but PHP's own limits (upload_max_filesize,
post_max_size) apply too. Raise them in cPanel -> MultiPHP INI Editor if you need big PDFs.

BACKUP
Admin -> Backup & Database downloads a full SQL export. Back up the uploads/ folder (PDFs, images) separately
through cPanel/FTP.

SUB-FOLDER INSTALLS
Works in a sub-folder (e.g. https://example.com/journal). Enter that full URL in the installer.

TROUBLESHOOTING
- Blank/500 page after install: check PHP version/extensions; set 'debug' => true in app/config.php temporarily.
- Pretty URLs give 404: .htaccess missing or AllowOverride disabled; ask your host to enable mod_rewrite.
- Cannot upload: check folder permissions of uploads/articles, uploads/images (755) and PHP upload limits.
- Move to a new server: copy the files, import the SQL backup into a new database, edit app/config.php.

FOLDERS
index.php           public front controller
admin/              admin dashboard (modules/ = one file per section)
app/                core code, schema.sql, views, config.php (generated)
assets/             CSS and JavaScript (hand-written, no external libraries, no CDN calls)
uploads/            articles/ (PDFs), images/, templates/
install/            browser installer (delete after use)

PUBLICATION CERTIFICATES (added)
  Article form -> "Publication certificate": enter Certificate No. and Paper ID / Unique ID for every article. The latest used and the
  last five entries are shown above the fields; duplicates are warned about live and must be confirmed ("Use it anyway") to save.
  Admin -> Identifiers -> Certificates: save the Certificate Generator URL once (also in Email Settings) and see the full, permanent history
  (certificate no., paper ID, article title, URL). Records are only appended, never overwritten or deleted.
  Publication email: certificate card (Certificate No., Paper ID, QR link of the article URL + QR image, "Generate Certificate" button).
  "Explore Our Journals" (IJSSSR, IJEIR, IJSESR) is at the end of the publication, test and submission emails.
  Email Settings -> "Send SAMPLE article published email" / "Send test" preview the complete layout. New DB objects (articles.certificate_no,
  articles.paper_id, table article_certificates) are created automatically on the first admin page load.

STATUS EMAILS, IDS, REPLIES (added)
  Submissions: changing the status to "Under review" or "Accepted" emails the author once (columns review_mail_sent / accept_mail_sent).
  The acceptance email carries the APC payment link (Email Settings -> APC payment link) and the copyright form link (Journal Settings ->
  Submission & Contact) and asks for the payment receipt, signed copyright form and Word manuscript. "Send ... again" buttons exist on the submission page.
  Email the author (Submissions) and Reply by email (Messages) now send real emails through the configured mail/SMTP settings.
  Article form: Article ID and PDF link number show the last used value and suggest the next free one (database, AUTO_INCREMENT, certificate history,
  .sql files in the site folders, and ids remembered from restored/imported backups in table id_registry). Duplicates are refused.
  Publishing an article that already got its publication email asks "Do you want to send the publication email again?" (Send Email / Skip).


NEW: CERTIFICATES, APPLICATION FORMS, JOURNAL BRANDING
  Certificate generators : the 3 ShiMej generators (IJSSSR, IJEIR, IJSESR) run unchanged inside this system (templates in app/certgen/).
                           Built-in pages: /certificate-generator/ijsssr | ijeir | ijsesr  (noindex, not in any menu).
  Certificate Settings   : Admin -> Identifiers -> Certificate Settings. Select ONE generator per journal (a generator can serve one journal only);
                           edit each journal's Certificate No. / Unique Article ID format, active state and "this website belongs to this journal".
  Certificates           : Admin -> Identifiers -> Certificates. Latest Certificate No. + Unique Article ID of every journal at the top, "Add / connect next record",
                           permanent history per journal (never overwritten or deleted), duplicate numbers refused inside a journal, CSV / JSON export, JSON import.
                           IJSSSR data from the ShiMej portal (505 records) is imported once, without duplicates.
  Article form           : Publication certificate box has Journal, Certificate No. and Unique Article ID. The generator opened from the publication e-mail is the
                           one selected for the article's journal and receives the numbers in the link; it fills authors, affiliations, title, volume, issue,
                           quarter, year, date and QR link automatically.
  Application forms      : /join-editorial-board and /become-a-reviewer. Applicant gets a confirmation e-mail, the admin a notification e-mail;
                           Admin -> Content -> Board & Reviewer Applications has the inbox, status, notes, replies (sent by e-mail) and the ON/OFF switch of each form
                           (also on the Dashboard). OFF = page and links disappear.
  Journal Branding       : Admin -> Website -> Journal Branding. Hero Image (home page) and Banner (under the menu on every page) per journal, each with Show / Hide.


NEW: ARTICLE PROCESSING CHARGE (APC) PAYMENTS
  Public pages  : /apc-payment (form: PayPal, Razorpay, Direct UPI), /apc-payment/confirmation, /apc-payment/status (author checks payment status by manuscript ID + email).
                  Appears in the menu and on the home page only while APC payments are switched ON. The acceptance e-mail's APC button opens this page with the manuscript ID filled in.
  Admin         : APC Payments (list, search, filters, CSV, detail, history, UPI verification, status updates, re-send emails)
                  APC Payment Settings (ON/OFF, amounts and currency, PayPal / Razorpay credentials, UPI ID, connection tests).
  Security      : secrets are stored AES-256 encrypted with a key file app/apc.key (created automatically, never part of database backups - keep a copy;
                  after restoring a database on another server enter the gateway secrets again). Payments are marked successful only after server-side checks:
                  PayPal order capture (status, amount, currency, reference), Razorpay signature + payment lookup, Razorpay webhook signature.
  Razorpay      : webhook URL = <your site>/apc-payment/razorpay-webhook (events payment.captured, order.paid, payment.failed, refund.processed).


NEW: PAGE LAYOUTS, REFERENCES SHOW MORE, HOME INFORMATION CARDS, COLLAPSIBLE ADMIN MENU, TOGGLE SWITCHES
  Page Layouts (Admin > Website > Page Layouts):
    Article authors    : Stacked (default), Cards, Numbered affiliations, Compact (earlier look). Name and affiliation are always on separate lines.
    References         : number shown before the "Show More" button (default 5, 0 = show all). Button turns into "Show Less"; without JavaScript all references show.
    Contact page       : "Journal Details" and "Send Message" are separate sections; Row-wise (one below another, default) or Column-wise (side by side, stacks on phones).
    Journal name box   : automatic sizing by name length for the home intro box and the header title (or fixed earlier size) + left/centered alignment.
  Home Info Cards (Admin > Content > Home Info Cards): add / edit / delete / show-hide / reorder cards (Impact Factor ...). Shown above Announcements; whole section ON/OFF + optional heading.
  Admin menu         : sections are collapsible (down arrow closed, up arrow open); the section of the current page opens automatically; unread counters stay visible on closed sections.
  Toggle switches    : Editorial Board / Reviewer Panel member visibility and the Join Editorial Management Board / Become a Reviewer ON/OFF controls are now switch buttons (same actions as before).


TROUBLESHOOTING: BLANK "HTTP ERROR 500" AFTER CHANGING THE PHP VERSION
  1. Open app/last-error.log (File Manager / FTP). Fatal errors, and a missing pdo_mysql driver, are recorded there with the PHP version, file and line.
  2. After switching PHP version, re-enable the extensions for the NEW version in the hosting panel (Select PHP Version / PHP Extensions): pdo_mysql + mysqlnd, mbstring, curl, openssl, fileinfo, zip, dom, gd, iconv.
     The site no longer stops when mbstring or ctype is missing (app/compat.php), but pdo_mysql is mandatory.
  3. If nothing is written to app/last-error.log, read the hosting error log (cPanel > Errors) and send its last lines.

NEW: PUBLICATION EMAIL OPTIONS, TABLE OF CONTENTS PDF, COVERS, ROLES, CARDS
  Publication e-mail : Articles > Publish... (and "Send publication email..." for published articles) opens a dialog: All authors / Corresponding author only /
                       Additional recipients (combinable, duplicates removed) and "Attach Journal Cover: Yes / No". The cover of the article's issue is attached as a real file.
  Journal Covers     : Content > Journal Cover Management: upload / replace / remove the cover of each Volume and Issue (same cover as on the Issue page).
  Table of Contents  : Content > Table of Contents (PDF): Generate & preview / Download for every Volume and Issue. Built from the published articles each time you open it.
                       Header: logo, journal name, ISSN, website. Lists titles, authors and page numbers.
  Roles              : Administrator (everything) | Publisher (all article management and publishing, plus the other content modules) | Editor (Articles only:
                       view list, open and read articles, edit and save DRAFTS; cannot publish, edit published articles, delete or add articles). Enforced on the server.
                       Existing Editor accounts keep the Editor role - change them to Publisher in Users & Admins if they should publish.
  Cards              : Content > Announcement Cards and Additional Information Cards: cards with several items (title, description, link, optional image), single- or two-column layout.
                       Additional Information Cards can be shown on the homepage (above Announcements), on article landing pages, or both. Cards created before this update became
                       Additional Information Cards with one item each (nothing lost).

NEW: PEER REVIEW WORKFLOW (EXTERNAL REVIEWERS)
  1. Admin > Submissions: when you set a manuscript to "Under review" you are asked "Do you want to send this article for external review?" Yes / No (No changes nothing).
  2. Yes opens Admin > Peer Review > Choose reviewers: reviewers from the Reviewer Panel AND from the reviewer registration forms, ranked by match with the manuscript's
     title / keywords / abstract; tick one or many, optionally tick the author / co-authors (never pre-selected), or add new reviewers (name + email); remove anyone before sending.
  3. Invitation e-mail (NO manuscript file): journal, title, manuscript ID, abstract, subject area, date, guidelines, deadline, Accept Review / Decline Review.
  4. Accept Review (confirmation page, one time only) -> second e-mail with the manuscript as a PDF attachment + link to the personal Reviewer Desk. Decline -> editor informed, no file sent.
  5. PDF: uploaded PDFs are sent as they are; Word (.doc/.docx) is converted to PDF first (LibreOffice if installed, otherwise a built-in converter for simple .docx). If conversion fails the
     editor is e-mailed and nothing incomplete is sent (Peer Review > Settings shows what your server supports).
  6. Reviewer Desk (secure personal link): details, PDF download, guidelines, ratings, major / minor comments, suggestions, confidential comments to the editor, final recommendation
     (Accept / Minor Revision / Major Revision / Reject). Authors never see reviews.
  7. Admin > Peer Review: every manuscript with reviewers, e-mails, invitation date, response, PDF delivery, review status (Invitation Sent / Accepted / Declined / Review Pending /
     Review Submitted / Review Overdue), submission date, recommendation; add / remove reviewers, resend invitation, resend PDF, remind; full history.
  8. Reminders before the deadline and when overdue are sent automatically (checked hourly when the site is used); optional cron URL is shown in Peer Review > Settings.
