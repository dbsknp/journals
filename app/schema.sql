CREATE TABLE IF NOT EXISTS administrators (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','editor') NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admin_username (username),
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal_settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS issues (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  volume VARCHAR(30) NOT NULL,
  issue_number VARCHAR(30) NOT NULL,
  is_special TINYINT(1) NOT NULL DEFAULT 0,
  slug VARCHAR(120) NOT NULL,
  title VARCHAR(255) NOT NULL DEFAULT '',
  pub_year SMALLINT UNSIGNED NOT NULL,
  publication_date DATE NULL,
  cover_image VARCHAR(255) NULL,
  editorial_note MEDIUMTEXT NULL,
  description TEXT NULL,
  summary TEXT NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  is_current TINYINT(1) NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_issue_slug (slug),
  UNIQUE KEY uq_issue_vol_no (volume, issue_number),
  UNIQUE KEY uq_issue_current (is_current),
  KEY idx_issue_status (status, pub_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS articles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(190) NOT NULL,
  title VARCHAR(500) NOT NULL,
  subtitle VARCHAR(500) NULL,
  abstract MEDIUMTEXT NULL,
  keywords TEXT NULL,
  article_type VARCHAR(80) NULL,
  issue_id INT UNSIGNED NULL,
  page_start VARCHAR(20) NULL,
  page_end VARCHAR(20) NULL,
  language VARCHAR(20) NOT NULL DEFAULT 'en',
  doi VARCHAR(190) NULL,
  doi_url VARCHAR(255) NULL,
  submission_date DATE NULL,
  acceptance_date DATE NULL,
  publication_date DATE NULL,
  pdf_file VARCHAR(255) NULL,
  pdf_original_name VARCHAR(255) NULL,
  pdf_label VARCHAR(120) NULL,
  pdf_galley_id INT UNSIGNED NULL,
  article_code VARCHAR(60) NULL,
  author_mail_sent DATETIME NULL,
  certificate_no VARCHAR(80) NULL,
  paper_id VARCHAR(80) NULL,
  status ENUM('draft','published','unpublished') NOT NULL DEFAULT 'draft',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_article_slug (slug),
  UNIQUE KEY uq_article_doi (doi),
  KEY idx_article_issue (issue_id, sort_order),
  KEY idx_article_status (status, publication_date),
  CONSTRAINT fk_article_issue FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS article_authors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  full_name VARCHAR(190) NOT NULL,
  department VARCHAR(190) NULL,
  institution VARCHAR(255) NULL,
  city VARCHAR(120) NULL,
  country VARCHAR(120) NULL,
  ror_id VARCHAR(20) NULL,
  email VARCHAR(190) NULL,
  orcid VARCHAR(40) NULL,
  is_corresponding TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_author_article (article_id, sort_order),
  KEY idx_author_name (full_name),
  CONSTRAINT fk_author_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS article_references (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  ref_text TEXT NOT NULL,
  ref_doi VARCHAR(190) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_ref_article (article_id, sort_order),
  CONSTRAINT fk_ref_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL,
  title VARCHAR(255) NOT NULL,
  content MEDIUMTEXT NULL,
  seo_title VARCHAR(255) NULL,
  meta_description VARCHAR(320) NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_page_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menus (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  label VARCHAR(120) NOT NULL,
  link_type ENUM('page','path','url') NOT NULL DEFAULT 'path',
  link_value VARCHAR(500) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  open_new TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_menu_parent (parent_id, sort_order),
  CONSTRAINT fk_menu_parent FOREIGN KEY (parent_id) REFERENCES menus(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  body TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  published_at DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ann_active (is_active, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uploaded_files (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NULL,
  file_type ENUM('article_pdf','image','template') NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_file_article (article_id),
  KEY idx_file_stored (stored_name),
  CONSTRAINT fk_file_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS doi_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  doi VARCHAR(190) NOT NULL,
  action ENUM('assigned','changed','removed','exported') NOT NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_doi_article (article_id),
  KEY idx_doi_value (doi),
  CONSTRAINT fk_doi_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  details VARCHAR(500) NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(190) NOT NULL DEFAULT '',
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_la_ip (ip, attempted_at),
  KEY idx_la_user (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submissions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(30) NULL,
  author_name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  country VARCHAR(120) NULL,
  institution VARCHAR(255) NULL,
  title VARCHAR(500) NOT NULL,
  keywords VARCHAR(400) NULL,
  abstract TEXT NULL,
  file_name VARCHAR(255) NULL,
  file_stored VARCHAR(255) NULL,
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('new','under_review','accepted','rejected','withdrawn') NOT NULL DEFAULT 'new',
  admin_note TEXT NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sub_status (status, created_at),
  KEY idx_sub_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  country VARCHAR(120) NULL,
  message TEXT NOT NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cm_read (is_read, created_at),
  KEY idx_cm_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS highlights (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(60) NOT NULL DEFAULT 'Call for Papers',
  title VARCHAR(255) NOT NULL DEFAULT '',
  body MEDIUMTEXT NULL,
  deadline VARCHAR(120) NULL,
  link_url VARCHAR(255) NULL,
  link_text VARCHAR(80) NULL,
  image VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_hl_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS indexing_partners (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  url VARCHAR(255) NULL,
  logo VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_index_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS board_members (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  board_type ENUM('editorial','reviewer') NOT NULL DEFAULT 'editorial',
  section VARCHAR(120) NOT NULL DEFAULT '',
  full_name VARCHAR(190) NOT NULL,
  designation VARCHAR(190) NULL,
  department VARCHAR(190) NULL,
  institution VARCHAR(255) NULL,
  country VARCHAR(120) NULL,
  email VARCHAR(190) NULL,
  show_email TINYINT(1) NOT NULL DEFAULT 0,
  orcid VARCHAR(40) NULL,
  profile_url VARCHAR(255) NULL,
  photo VARCHAR(255) NULL,
  bio TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_board (board_type, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS our_journals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  url VARCHAR(500) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  open_new TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_journals_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS article_certificates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NULL,
  certificate_no VARCHAR(80) NOT NULL DEFAULT '',
  paper_id VARCHAR(80) NOT NULL DEFAULT '',
  article_title VARCHAR(500) NOT NULL DEFAULT '',
  article_url VARCHAR(500) NOT NULL DEFAULT '',
  entered_by VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cert_no (certificate_no), KEY idx_cert_pid (paper_id), KEY idx_cert_article (article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
