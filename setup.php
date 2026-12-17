<?php
declare(strict_types=1);
/**
 * ติดตั้งฐานข้อมูล + ข้อมูลเริ่มต้น (ไม่ลบข้อมูลเดิม)
 * ใช้งาน: php setup.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require __DIR__ . '/config.php';
require __DIR__ . '/includes/functions.php';

$root = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$root->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$tables = [];

$tables['admin_roles'] = "CREATE TABLE IF NOT EXISTS admin_roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  level TINYINT UNSIGNED NOT NULL DEFAULT 40,
  permissions TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['admins'] = "CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NULL,
  role_id INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_admins_role FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_accounts'] = "CREATE TABLE IF NOT EXISTS customer_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(190) NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  password_changed_at DATETIME NULL,
  UNIQUE KEY uq_customer_username (username),
  UNIQUE KEY uq_customer_email (email),
  KEY idx_customer_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_sessions'] = "CREATE TABLE IF NOT EXISTS customer_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  UNIQUE KEY uq_customer_session_token (token_hash),
  KEY idx_customer_session_account (account_id, revoked_at, expires_at),
  CONSTRAINT fk_customer_session_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_login_attempts'] = "CREATE TABLE IF NOT EXISTS customer_login_attempts (
  identifier_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  failures TINYINT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  PRIMARY KEY (identifier_hash, ip_hash),
  KEY idx_customer_login_blocked (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['admin_login_attempts'] = "CREATE TABLE IF NOT EXISTS admin_login_attempts (
  identifier_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  failures TINYINT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  PRIMARY KEY (identifier_hash, ip_hash),
  KEY idx_admin_login_blocked (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_oauth_accounts'] = "CREATE TABLE IF NOT EXISTS customer_oauth_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL,
  provider_subject VARCHAR(190) NOT NULL,
  email VARCHAR(190) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_oauth_subject (provider, provider_subject),
  KEY idx_customer_oauth_account (account_id),
  CONSTRAINT fk_customer_oauth_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_activity_logs'] = "CREATE TABLE IF NOT EXISTS customer_activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  details VARCHAR(500) NULL,
  ip_hash CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_customer_activity_account (account_id, created_at),
  KEY idx_customer_activity_created (created_at),
  CONSTRAINT fk_customer_activity_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_preferences'] = "CREATE TABLE IF NOT EXISTS customer_preferences (
  account_id INT UNSIGNED PRIMARY KEY,
  theme ENUM('system','light','dark') NOT NULL DEFAULT 'system',
  locale VARCHAR(12) NOT NULL DEFAULT 'th-TH',
  personalization_enabled TINYINT(1) NOT NULL DEFAULT 1,
  order_notifications TINYINT(1) NOT NULL DEFAULT 1,
  chat_notifications TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_customer_preferences_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['admin_activity_logs'] = "CREATE TABLE IF NOT EXISTS admin_activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  target_type VARCHAR(40) NULL,
  target_id INT UNSIGNED NULL,
  details TEXT NULL,
  before_json TEXT NULL,
  after_json TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_admin (admin_id),
  KEY idx_activity_created (created_at),
  CONSTRAINT fk_activity_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['recycle_bin'] = "CREATE TABLE IF NOT EXISTS recycle_bin (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(40) NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  entity_label VARCHAR(190) NOT NULL,
  snapshot_json MEDIUMTEXT NULL,
  deleted_by INT UNSIGNED NULL,
  deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NULL,
  restored_at DATETIME NULL,
  restored_by INT UNSIGNED NULL,
  INDEX idx_recycle_type_deleted (entity_type, deleted_at),
  INDEX idx_recycle_deleted (deleted_at),
  CONSTRAINT fk_recycle_deleted_by FOREIGN KEY (deleted_by) REFERENCES admins(id) ON DELETE SET NULL,
  CONSTRAINT fk_recycle_restored_by FOREIGN KEY (restored_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['data_versions'] = "CREATE TABLE IF NOT EXISTS data_versions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(40) NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  admin_id INT UNSIGNED NULL,
  before_json MEDIUMTEXT NULL,
  after_json MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_versions_entity (entity_type, entity_id, created_at),
  INDEX idx_versions_created (created_at),
  CONSTRAINT fk_versions_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_sessions'] = "CREATE TABLE IF NOT EXISTS support_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_key CHAR(32) NOT NULL UNIQUE,
  customer_account_id INT UNSIGNED NULL,
  visitor_name VARCHAR(120) NULL,
  visitor_phone VARCHAR(30) NULL,
  visitor_ip VARCHAR(45) NULL,
  order_id INT UNSIGNED NULL,
  context_json MEDIUMTEXT NULL,
  status ENUM('open','awaiting_admin','closed') NOT NULL DEFAULT 'open',
  assigned_admin_id INT UNSIGNED NULL,
  last_message_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_support_status (status),
  INDEX idx_support_last (last_message_at),
  INDEX idx_support_customer_account (customer_account_id, status, last_message_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_admin_access'] = "CREATE TABLE IF NOT EXISTS support_admin_access (
  admin_id INT UNSIGNED PRIMARY KEY,
  granted_by INT UNSIGNED NOT NULL,
  granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_support_access_admin_setup FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE,
  CONSTRAINT fk_support_access_granted_by_setup FOREIGN KEY (granted_by) REFERENCES admins(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_ip_bans'] = "CREATE TABLE IF NOT EXISTS support_ip_bans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  reason VARCHAR(255) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_by INT UNSIGNED NULL,
  revoked_at DATETIME NULL,
  INDEX idx_support_ban_active (revoked_at, ip_address),
  CONSTRAINT fk_support_ban_created_by_setup FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE RESTRICT,
  CONSTRAINT fk_support_ban_revoked_by_setup FOREIGN KEY (revoked_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_messages'] = "CREATE TABLE IF NOT EXISTS support_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  sender_type ENUM('customer','assistant','admin','system') NOT NULL,
  message MEDIUMTEXT NOT NULL,
  intent VARCHAR(60) NULL,
  confidence DECIMAL(5,4) NULL,
  metadata_json MEDIUMTEXT NULL,
  customer_read_at DATETIME NULL,
  admin_read_at DATETIME NULL,
  admin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_support_messages_session (session_id, id),
  CONSTRAINT fk_support_message_session_setup FOREIGN KEY (session_id) REFERENCES support_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_knowledge'] = "CREATE TABLE IF NOT EXISTS support_knowledge (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(80) NOT NULL DEFAULT 'ทั่วไป',
  question VARCHAR(255) NOT NULL,
  answer MEDIUMTEXT NOT NULL,
  variants_json MEDIUMTEXT NULL,
  keywords VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_unknowns'] = "CREATE TABLE IF NOT EXISTS support_unknowns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NULL,
  message MEDIUMTEXT NOT NULL,
  detected_intent VARCHAR(60) NULL,
  response_attempt MEDIUMTEXT NULL,
  reason VARCHAR(255) NULL,
  status ENUM('new','reviewed','added') NOT NULL DEFAULT 'new',
  admin_answer MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['support_settings'] = "CREATE TABLE IF NOT EXISTS support_settings (
  skey VARCHAR(80) PRIMARY KEY,
  svalue MEDIUMTEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['categories'] = "CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  description TEXT NULL,
  image VARCHAR(255) NULL,
  icon VARCHAR(120) NULL,
  banner VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  seo_title VARCHAR(180) NULL,
  seo_description VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  KEY idx_category_parent (parent_id),
  KEY idx_category_active (is_active),
  CONSTRAINT fk_category_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['products'] = "CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  name VARCHAR(180) NOT NULL,
  code VARCHAR(60) NULL,
  slug VARCHAR(200) NOT NULL UNIQUE,
  short_desc VARCHAR(255) NULL,
  description MEDIUMTEXT NULL,
  image VARCHAR(255) NULL,
  cover_fit VARCHAR(10) NOT NULL DEFAULT 'cover',
  cover_position VARCHAR(20) NOT NULL DEFAULT 'center',
  status ENUM('draft','published','hidden') NOT NULL DEFAULT 'draft',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  badge VARCHAR(60) NULL,
  pricing_type ENUM('fixed','packages','variant','custom') NOT NULL DEFAULT 'fixed',
  unit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock INT NULL,
  code_enabled TINYINT(1) NOT NULL DEFAULT 0,
  code_label VARCHAR(150) NULL,
  code_help VARCHAR(255) NULL,
  code_placeholder VARCHAR(180) NULL,
  promo_price DECIMAL(10,2) NULL,
  promo_start DATETIME NULL,
  promo_end DATETIME NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  KEY idx_product_category (category_id),
  KEY idx_product_status (status),
  KEY idx_product_featured (is_featured),
  CONSTRAINT fk_product_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['product_images'] = "CREATE TABLE IF NOT EXISTS product_images (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_pimage_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['product_variants'] = "CREATE TABLE IF NOT EXISTS product_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  image VARCHAR(255) NULL,
  image_fit VARCHAR(10) NOT NULL DEFAULT 'cover',
  image_position VARCHAR(20) NOT NULL DEFAULT 'center',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_pvariant_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['product_prices'] = "CREATE TABLE IF NOT EXISTS product_prices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  label VARCHAR(120) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  image VARCHAR(255) NULL,
  image_fit VARCHAR(10) NOT NULL DEFAULT 'cover',
  image_position VARCHAR(20) NOT NULL DEFAULT 'center',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_pprice_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['product_detail_images'] = "CREATE TABLE IF NOT EXISTS product_detail_images (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL,
  caption VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_pdetail_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['product_form_fields'] = "CREATE TABLE IF NOT EXISTS product_form_fields (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  field_type VARCHAR(30) NOT NULL DEFAULT 'text',
  label VARCHAR(150) NOT NULL,
  name VARCHAR(60) NOT NULL,
  placeholder VARCHAR(180) NULL,
  help_text VARCHAR(255) NULL,
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  min_value DECIMAL(12,2) NULL,
  max_value DECIMAL(12,2) NULL,
  max_length INT NULL,
  options TEXT NULL,
  accept VARCHAR(255) NULL,
  max_size INT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_pfield_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['product_page_sections'] = "CREATE TABLE IF NOT EXISTS product_page_sections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  section_type VARCHAR(30) NOT NULL DEFAULT 'text',
  content TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_psection_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['website_pages'] = "CREATE TABLE IF NOT EXISTS website_pages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(180) NOT NULL UNIQUE,
  title VARCHAR(180) NOT NULL,
  content MEDIUMTEXT NULL,
  image VARCHAR(255) NULL,
  meta_title VARCHAR(180) NULL,
  meta_description VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  show_in_menu TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  KEY idx_page_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['website_settings'] = "CREATE TABLE IF NOT EXISTS website_settings (
  skey VARCHAR(60) PRIMARY KEY,
  svalue TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['site_menu'] = "CREATE TABLE IF NOT EXISTS site_menu (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(120) NOT NULL,
  type ENUM('home','categories','page','track','news','custom') NOT NULL DEFAULT 'custom',
  page_id INT UNSIGNED NULL,
  url VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_menu_sort (sort_order),
  CONSTRAINT fk_menu_page FOREIGN KEY (page_id) REFERENCES website_pages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['news_categories'] = "CREATE TABLE IF NOT EXISTS news_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_newscat_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['news_articles'] = "CREATE TABLE IF NOT EXISTS news_articles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  excerpt VARCHAR(500) NULL,
  content MEDIUMTEXT NULL,
  cover VARCHAR(255) NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  published_at DATETIME NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  KEY idx_news_status (status),
  KEY idx_news_published (published_at),
  KEY idx_news_featured (is_featured),
  KEY idx_news_category (category_id),
  CONSTRAINT fk_news_category FOREIGN KEY (category_id) REFERENCES news_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['banners'] = "CREATE TABLE IF NOT EXISTS banners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  subtitle VARCHAR(255) NULL,
  image VARCHAR(255) NULL,
  link VARCHAR(255) NULL,
  position ENUM('hero','middle','popup') NOT NULL DEFAULT 'hero',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  start_at DATETIME NULL,
  end_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['popups'] = "CREATE TABLE IF NOT EXISTS popups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  content TEXT NULL,
  image VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['media_files'] = "CREATE TABLE IF NOT EXISTS media_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  filename VARCHAR(255) NOT NULL,
  original_name VARCHAR(255) NULL,
  path VARCHAR(255) NOT NULL,
  mime VARCHAR(120) NULL,
  file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  kind ENUM('image','pdf','other') NOT NULL DEFAULT 'image',
  folder VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_media_kind (kind),
  KEY idx_media_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['payment_settings'] = "CREATE TABLE IF NOT EXISTS payment_settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bank_name VARCHAR(120) NULL,
  account_name VARCHAR(150) NULL,
  account_no VARCHAR(60) NULL,
  qr_image VARCHAR(255) NULL,
  note VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['profiles'] = "CREATE TABLE IF NOT EXISTS profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NOT NULL UNIQUE,
  email VARCHAR(150) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['orders'] = "CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(30) NOT NULL UNIQUE,
  profile_id INT UNSIGNED NULL,
  customer_name VARCHAR(150) NOT NULL,
  customer_phone VARCHAR(30) NOT NULL,
  customer_email VARCHAR(150) NULL,
  customer_note VARCHAR(500) NULL,
  product_id INT UNSIGNED NULL,
  product_name VARCHAR(180) NOT NULL,
  product_slug VARCHAR(200) NULL,
  product_snapshot MEDIUMTEXT NULL,
  selected_option VARCHAR(150) NULL,
  qty INT NOT NULL DEFAULT 1,
  unit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  coupon_id INT UNSIGNED NULL,
  coupon_code VARCHAR(50) NULL,
  coupon_discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('new','awaiting_payment','paid','processing','completed','cancelled') NOT NULL DEFAULT 'new',
  payment_status ENUM('unpaid','pending','verified','rejected') NOT NULL DEFAULT 'unpaid',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_order_status (status),
  KEY idx_order_payment (payment_status),
  KEY idx_order_created (created_at),
  KEY idx_order_phone (customer_phone),
  CONSTRAINT fk_order_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE SET NULL,
  CONSTRAINT fk_order_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['order_items'] = "CREATE TABLE IF NOT EXISTS order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  product_name VARCHAR(180) NOT NULL,
  option_label VARCHAR(150) NULL,
  price DECIMAL(10,2) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  line_total DECIMAL(10,2) NOT NULL,
  code_label VARCHAR(150) NULL,
  code_value VARCHAR(255) NULL,
  code_confirmed_at DATETIME NULL,
  CONSTRAINT fk_oitem_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oitem_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_order_links'] = "CREATE TABLE IF NOT EXISTS customer_order_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  link_source ENUM('checkout','verified_order') NOT NULL,
  linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_order_link (order_id),
  KEY idx_customer_order_account (account_id, linked_at),
  CONSTRAINT fk_customer_order_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_order_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_notifications'] = "CREATE TABLE IF NOT EXISTS customer_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NULL,
  type VARCHAR(50) NOT NULL,
  title VARCHAR(180) NOT NULL,
  body VARCHAR(500) NOT NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_customer_notification_unread (account_id, read_at, id),
  KEY idx_customer_notification_order (order_id),
  CONSTRAINT fk_customer_notification_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_notification_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_password_reset_requests'] = "CREATE TABLE IF NOT EXISTS customer_password_reset_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NULL,
  identifier VARCHAR(190) NOT NULL,
  contact_phone VARCHAR(30) NULL,
  reason VARCHAR(500) NULL,
  status ENUM('new','reviewed','approved','rejected','completed') NOT NULL DEFAULT 'new',
  admin_note VARCHAR(500) NULL,
  resolved_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_customer_reset_status (status, created_at),
  KEY idx_customer_reset_account (account_id),
  CONSTRAINT fk_customer_reset_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_customer_reset_admin FOREIGN KEY (resolved_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_password_reset_tokens'] = "CREATE TABLE IF NOT EXISTS customer_password_reset_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  request_id BIGINT UNSIGNED NULL,
  token_hash CHAR(64) NOT NULL,
  requested_by_admin INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_reset_token (token_hash),
  KEY idx_customer_reset_token_account (account_id, used_at, expires_at),
  KEY idx_customer_reset_token_request (request_id),
  CONSTRAINT fk_customer_reset_token_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_reset_token_request FOREIGN KEY (request_id) REFERENCES customer_password_reset_requests(id) ON DELETE SET NULL,
  CONSTRAINT fk_customer_reset_token_admin FOREIGN KEY (requested_by_admin) REFERENCES admins(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_refund_requests'] = "CREATE TABLE IF NOT EXISTS customer_refund_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  reason VARCHAR(1000) NOT NULL,
  requested_amount DECIMAL(10,2) NULL,
  approved_amount DECIMAL(10,2) NULL,
  status ENUM('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
  admin_note VARCHAR(500) NULL,
  resolved_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_customer_refund_account (account_id, created_at),
  KEY idx_customer_refund_status (status, created_at),
  KEY idx_customer_refund_order (order_id),
  CONSTRAINT fk_customer_refund_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_refund_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_refund_admin FOREIGN KEY (resolved_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['customer_admin_notes'] = "CREATE TABLE IF NOT EXISTS customer_admin_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  admin_id INT UNSIGNED NOT NULL,
  note VARCHAR(1000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_customer_note_account (account_id, created_at),
  CONSTRAINT fk_customer_note_account FOREIGN KEY (account_id) REFERENCES customer_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_note_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['order_form_values'] = "CREATE TABLE IF NOT EXISTS order_form_values (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  order_item_id INT UNSIGNED NULL,
  field_label VARCHAR(150) NOT NULL,
  field_type VARCHAR(30) NOT NULL,
  field_value TEXT NULL,
  file_path VARCHAR(255) NULL,
  KEY fk_ofv_item (order_item_id),
  CONSTRAINT fk_ofv_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_ofv_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['payments'] = "CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  slip_image VARCHAR(255) NULL,
  status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  note VARCHAR(255) NULL,
  verified_by INT UNSIGNED NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_payment_order (order_id),
  CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_admin FOREIGN KEY (verified_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['order_logs'] = "CREATE TABLE IF NOT EXISTS order_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  admin_id INT UNSIGNED NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_olog_order (order_id),
  CONSTRAINT fk_olog_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_olog_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['coupons'] = "CREATE TABLE IF NOT EXISTS coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  description VARCHAR(500) NULL,
  discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(10,2) NULL,
  min_subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  applies_to ENUM('all','products','categories') NOT NULL DEFAULT 'all',
  start_at DATETIME NULL,
  end_at DATETIME NULL,
  total_limit INT UNSIGNED NULL,
  per_customer_limit INT UNSIGNED NULL,
  allow_stacking TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  used_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  KEY idx_coupon_active (is_active),
  KEY idx_coupon_dates (start_at, end_at),
  CONSTRAINT fk_coupon_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['coupon_products'] = "CREATE TABLE IF NOT EXISTS coupon_products (
  coupon_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (coupon_id, product_id),
  CONSTRAINT fk_cprod_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE,
  CONSTRAINT fk_cprod_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['coupon_categories'] = "CREATE TABLE IF NOT EXISTS coupon_categories (
  coupon_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (coupon_id, category_id),
  CONSTRAINT fk_ccat_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE,
  CONSTRAINT fk_ccat_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$tables['coupon_redemptions'] = "CREATE TABLE IF NOT EXISTS coupon_redemptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  coupon_id INT UNSIGNED NULL,
  order_id INT UNSIGNED NULL,
  coupon_code VARCHAR(50) NOT NULL,
  coupon_name VARCHAR(150) NOT NULL,
  discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
  profile_id INT UNSIGNED NULL,
  customer_name VARCHAR(150) NOT NULL,
  customer_phone VARCHAR(30) NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('completed','cancelled','refunded') NOT NULL DEFAULT 'completed',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  released_at DATETIME NULL,
  KEY idx_cred_coupon (coupon_id),
  KEY idx_cred_order (order_id),
  KEY idx_cred_phone (customer_phone),
  KEY idx_cred_created (created_at),
  CONSTRAINT fk_cred_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL,
  CONSTRAINT fk_cred_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

foreach ($tables as $name => $sql) {
    $pdo->exec($sql);
}
if (!$pdo->query("SHOW COLUMNS FROM support_sessions LIKE 'customer_account_id'")->fetch()) {
    $pdo->exec('ALTER TABLE support_sessions ADD COLUMN customer_account_id INT UNSIGNED NULL');
}
if (!$pdo->query("SHOW INDEX FROM support_sessions WHERE Key_name = 'idx_support_customer_account'")->fetch()) {
    $pdo->exec('CREATE INDEX idx_support_customer_account ON support_sessions(customer_account_id, status, last_message_at)');
}
if (!$pdo->query("SHOW COLUMNS FROM support_messages LIKE 'customer_read_at'")->fetch()) {
    $pdo->exec('ALTER TABLE support_messages ADD COLUMN customer_read_at DATETIME NULL');
}
if (!$pdo->query("SHOW COLUMNS FROM support_messages LIKE 'admin_read_at'")->fetch()) {
    $pdo->exec('ALTER TABLE support_messages ADD COLUMN admin_read_at DATETIME NULL');
}
echo "สร้าง/ตรวจสอบตาราง " . count($tables) . " ตารางเรียบร้อย\n";

$pdo->exec("INSERT IGNORE INTO support_settings (skey,svalue) VALUES
('enabled','1'),('auto_reply','1'),
('welcome','สวัสดีครับ มีอะไรให้ช่วยเช็กหรือสอบถามได้เลยครับ'),
('handoff','กำลังส่งเรื่องให้แอดมินตรวจสอบครับ กรุณารอข้อความตอบกลับสักครู่'),
('unknown','ตอนนี้ยังไม่พบข้อมูลที่ยืนยันได้ชัดเจนครับ กรุณาระบุออเดอร์หรือรายละเอียดเพิ่มเติมเพื่อให้แอดมินช่วยตรวจสอบ')");

/* ---------- ข้อมูลเริ่มต้น (เพิ่มเฉพาะเมื่อยังว่าง) ---------- */
$hasRoles = (int) $pdo->query('SELECT COUNT(*) FROM admin_roles')->fetchColumn();
if ($hasRoles === 0) {
    $allPerms = array_keys(permission_defs());
    $roles = [
        ['OWNER', 'เจ้าของร้าน', 100, $allPerms],
        ['SUPER_ADMIN', 'ผู้ดูแลสูงสุด', 80, $allPerms],
        ['MANAGER', 'ผู้จัดการ', 60, ['dashboard', 'categories', 'products', 'pricing', 'forms', 'media', 'news', 'orders', 'logs']],
        ['SUPPORT', 'ฝ่ายสนับสนุน', 40, ['dashboard', 'orders', 'media']],
    ];
    $st = $pdo->prepare('INSERT INTO admin_roles (code, name, level, permissions) VALUES (?, ?, ?, ?)');
    foreach ($roles as $r) {
        $st->execute([$r[0], $r[1], $r[2], json_encode($r[3], JSON_UNESCAPED_UNICODE)]);
    }
    echo "เพิ่มยศ 4 ระดับ\n";
}

$ownerRole = (int) $pdo->query("SELECT id FROM admin_roles WHERE code = 'OWNER'")->fetchColumn();
$hasAdmin = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
if ($hasAdmin === 0) {
    $pass = 'Owner@1234';
    $st = $pdo->prepare('INSERT INTO admins (username, password_hash, display_name, role_id) VALUES (?, ?, ?, ?)');
    $st->execute(['owner', password_hash($pass, PASSWORD_DEFAULT), 'เจ้าของร้าน', $ownerRole]);
    echo "สร้างบัญชีเจ้าของร้าน: owner / {$pass}\n";
}

$hasSettings = (int) $pdo->query('SELECT COUNT(*) FROM website_settings')->fetchColumn();
if ($hasSettings === 0) {
    $settings = [
        'site_name' => 'GamerShop',
        'tagline' => 'เติมเกม & บริการโซเชียล ครบ จบในที่เดียว',
        'site_description' => 'ร้านค้าออนไลน์เติมเกมและบริการดิจิทัล ราคาดี บริการรวดเร็ว',
        'brand_color' => '#1e2a78',
        'accent_color' => '#7c3aed',
        'site_bg_color' => '#F6F8FD',
        'logo' => '',
        'announcement' => 'โปรโมชั่นเปิดร้าน: เติมเกมลดพิเศษทุกแพ็กเกจ',
        'contact_phone' => '080-000-0000',
        'contact_email' => 'support@gamershop.local',
        'contact_line' => '@gamershop',
        'facebook' => '',
        'meta_title' => 'GamerShop - เติมเกม บริการโซเชียล ราคาดี',
        'meta_description' => 'ร้านค้าออนไลน์เติมเกม Free Fire RoV PUBG และบริการโซเชียล Facebook Instagram TikTok YouTube',
        'footer_text' => '© ' . date('Y') . ' GamerShop — บริการด้วยใจ',
        'order_note' => 'กรุณาแนบสลิปหลังโอนเงิน ระบบจะตรวจสอบภายใน 24 ชม.',
    ];
    $st = $pdo->prepare('INSERT INTO website_settings (skey, svalue) VALUES (?, ?)');
    foreach ($settings as $k => $v) {
        $st->execute([$k, $v]);
    }
    echo "เพิ่มการตั้งค่าเว็บไซต์\n";
}

$hasPay = (int) $pdo->query('SELECT COUNT(*) FROM payment_settings')->fetchColumn();
if ($hasPay === 0) {
    $pdo->exec("INSERT INTO payment_settings (bank_name, account_name, account_no, note, is_active)
                VALUES ('ธ.กสิกรไทย', 'ชื่อบัญชีร้านค้า', '000-0-00000-0', 'อัปโหลด QR Code ที่หน้า ตั้งค่า > ชำระเงิน', 1)");
    echo "เพิ่มตั้งค่าชำระเงิน (ตัวอย่าง)\n";
}

$hasCats = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
if ($hasCats === 0) {
    $st = $pdo->prepare('INSERT INTO categories (parent_id, name, slug, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
    $st->execute([null, 'เติมเกม', 'game-topup', 'เติมเกมยอดนิยมทุกเกม', '🎮', 1]);
    $st->execute([null, 'บริการโซเชียล', 'social-boost', 'เพิ่มผู้ติดตาม ไลก์ วิว', '📱', 2]);
    $st->execute([null, 'บริการดิจิทัลอื่น ๆ', 'digital-services', 'บริการดิจิทัลครบวงจร', '💡', 3]);
    $map = [];
    foreach ($pdo->query('SELECT id, slug FROM categories') as $row) {
        $map[$row['slug']] = (int) $row['id'];
    }
    $subs = [
        [$map['game-topup'], 'Free Fire', 'free-fire', 'เพชร Free Fire ราคาถูก', '🔥', 1],
        [$map['game-topup'], 'RoV', 'rov', 'RoV คูปอง/เพชร', '⚔️', 2],
        [$map['game-topup'], 'PUBG Mobile', 'pubg-mobile', 'UC PUBG Mobile', '🎯', 3],
        [$map['game-topup'], 'Call of Duty Mobile', 'cod-mobile', 'CP Call of Duty Mobile', '🪖', 4],
        [$map['social-boost'], 'Facebook', 'facebook', 'บริการ Facebook', '📘', 1],
        [$map['social-boost'], 'Instagram', 'instagram', 'บริการ Instagram', '📸', 2],
        [$map['social-boost'], 'TikTok', 'tiktok', 'บริการ TikTok', '🎵', 3],
        [$map['social-boost'], 'YouTube', 'youtube', 'บริการ YouTube', '▶️', 4],
        [$map['social-boost'], 'เพิ่มผู้ติดตาม', 'followers', 'เพิ่มผู้ติดตามทุกแพลตฟอร์ม', '👥', 5],
        [$map['social-boost'], 'เพิ่มยอดไลก์', 'likes', 'เพิ่มยอดไลก์', '❤️', 6],
        [$map['social-boost'], 'เพิ่มยอดวิว', 'views', 'เพิ่มยอดวิว', '👁️', 7],
    ];
    foreach ($subs as $s) {
        $st->execute($s);
    }
    echo "เพิ่มหมวดหมู่ตัวอย่าง\n";
}

$hasProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
if ($hasProducts === 0) {
    $cat = [];
    foreach ($pdo->query('SELECT id, slug FROM categories') as $row) {
        $cat[$row['slug']] = (int) $row['id'];
    }
    $st = $pdo->prepare("INSERT INTO products
        (category_id, name, code, slug, short_desc, description, status, is_featured, sort_order, badge,
         pricing_type, unit_price, stock, published_at)
        VALUES (?, ?, ?, ?, ?, ?, 'published', ?, ?, ?, ?, ?, NULL, NOW())");

    $products = [
        [$cat['free-fire'] ?? null, 'เติมเพชร Free Fire', 'FF-001', 'free-fire-diamonds',
         'เติมเพชร Free Fire เข้าไอดีทันที ไม่ต้องรหัสผ่าน',
         'บริการเติมเพชร Free Fire เข้าไอดีตรง มั่นใจปลอดภัย 100% ใช้เวลาไม่เกิน 10 นาที',
         1, 1, 'ขายดี', 'packages', 35],
        [$cat['rov'] ?? null, 'เติมคูปอง RoV', 'ROV-001', 'rov-coupons',
         'RoV คูปองราคาประหยัด เข้าไว',
         'เติมคูปอง RoV เข้าไอดีทันที เลือกแพ็กเกจได้ตามต้องการ',
         1, 2, null, 'packages', 25],
        [$cat['pubg-mobile'] ?? null, 'เติม UC PUBG Mobile', 'PUBG-001', 'pubg-uc',
         'UC PUBG Mobile ราคาถูก รวดเร็ว',
         'เติม UC PUBG Mobile เข้าไอดีทันที บริการ 24 ชั่วโมง',
         0, 3, null, 'packages', 20],
        [$cat['instagram'] ?? null, 'เพิ่มผู้ติดตาม Instagram', 'IG-FOL', 'instagram-followers',
         'ผู้ติดตาม IG คุณภาพ เริ่มต้นเพียง 20 บาท',
         'บริการเพิ่มผู้ติดตาม Instagram แบบ Organic ปลอดภัยกับบัญชี',
         1, 4, 'แนะนำ', 'custom', 2],
        [$cat['tiktok'] ?? null, 'เพิ่มยอดวิว TikTok', 'TT-VIEW', 'tiktok-views',
         'ยอดวิว TikTok ราคาถูก เพิ่มไว',
         'เพิ่มยอดวิว TikTok คุณภาพสูง เริ่มเห็นผลภายใน 24 ชม.',
         0, 5, null, 'custom', 1],
        [$cat['digital-services'] ?? null, 'ออกแบบโปสเตอร์ดิจิทัล', 'DIG-POSTER', 'poster-design',
         'ออกแบบโปสเตอร์/ภาพโปรโมทโดยทีมงาน',
         'บริการออกแบบภาพโปสเตอร์โปรโมชั่น ส่งไฟล์ความละเอียดสูง',
         0, 6, 'ใหม่', 'fixed', 299],
    ];
    foreach ($products as $p) {
        $st->execute($p);
    }
    $pids = [];
    foreach ($pdo->query('SELECT id, slug FROM products') as $row) {
        $pids[$row['slug']] = (int) $row['id'];
    }

    $pr = $pdo->prepare('INSERT INTO product_prices (product_id, label, price, sort_order, is_active) VALUES (?, ?, ?, ?, 1)');
    foreach ([
        ['free-fire-diamonds', [['70 เพชร', 35], ['140 เพชร', 69], ['310 เพชร', 149], ['520 เพชร', 249], ['1,060 เพชร', 499]]],
        ['rov-coupons', [['100 คูปอง', 25], ['250 คูปอง', 59], ['500 คูปอง', 115], ['1,000 คูปอง', 225]]],
        ['pubg-uc', [['60 UC', 20], ['325 UC', 99], ['660 UC', 199], ['1,800 UC', 499]]],
    ] as [$slug, $rows]) {
        foreach ($rows as $i => $r) {
            $pr->execute([$pids[$slug], $r[0], $r[1], $i + 1]);
        }
    }

    $ff = $pdo->prepare('INSERT INTO product_form_fields
        (product_id, field_type, label, name, placeholder, help_text, is_required, min_value, max_value, max_length, options, accept, max_size, sort_order, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
    $ffRows = [
        [$pids['free-fire-diamonds'], 'text', 'Player ID', 'player_id', 'กรอก Player ID ของคุณ', 'ดูได้จากหน้าโปรไฟล์ในเกม', 1, null, null, 32, null, null, null, 1],
        [$pids['free-fire-diamonds'], 'text', 'Server ID', 'server_id', 'เช่น 2001', null, 1, null, null, 10, null, null, null, 2],
        [$pids['free-fire-diamonds'], 'textarea', 'หมายเหตุเพิ่มเติม', 'note', 'ระบุรายละเอียดเพิ่มเติม (ถ้ามี)', null, 0, null, null, 255, null, null, null, 3],
        [$pids['instagram-followers'], 'text', 'Username หรือ URL', 'username', '@username หรือลิงก์โปรไฟล์', null, 1, null, null, 150, null, null, null, 1],
        [$pids['instagram-followers'], 'number', 'จำนวนที่ต้องการ', 'amount', 'เช่น 1000', 'ขั้นต่ำ 100', 1, 100, 100000, null, null, null, null, 2],
        [$pids['instagram-followers'], 'select', 'ประเภทบริการ', 'service_type', null, null, 1, null, null, null, '["ผู้ติดตามไทย","ผู้ติดตามต่างประเทศ","ผู้ติดตามคุณภาพสูง"]', null, null, 3],
        [$pids['instagram-followers'], 'textarea', 'หมายเหตุ', 'note', null, null, 0, null, null, 255, null, null, null, 4],
        [$pids['tiktok-views'], 'url', 'URL โปรไฟล์หรือวิดีโอ', 'video_url', 'https://www.tiktok.com/...', null, 1, null, null, 255, null, null, null, 1],
        [$pids['tiktok-views'], 'stepper', 'จำนวนที่ต้องการ', 'amount', '1000', null, 1, 500, 1000000, null, null, null, null, 2],
        [$pids['poster-design'], 'textarea', 'รายละเอียดงาน', 'brief', 'อธิบายสิ่งที่ต้องการ', null, 1, null, null, 1000, null, null, null, 1],
        [$pids['poster-design'], 'image', 'แนบไฟล์อ้างอิง', 'ref_image', null, 'JPG/PNG ไม่เกิน 5MB', 0, null, null, null, null, 'image', 5, 2],
        [$pids['poster-design'], 'date', 'วันที่ต้องการรับงาน', 'due_date', null, null, 0, null, null, null, null, null, null, 3],
    ];
    foreach ($ffRows as $r) {
        $ff->execute($r);
    }

    $sec = $pdo->prepare('INSERT INTO product_page_sections (product_id, section_type, content, sort_order, is_active) VALUES (?, ?, ?, ?, 1)');
    $sec->execute([$pids['free-fire-diamonds'], 'heading', json_encode(['text' => 'ขั้นตอนการสั่งซื้อ'], JSON_UNESCAPED_UNICODE), 1]);
    $sec->execute([$pids['free-fire-diamonds'], 'list', json_encode(['items' => ['เลือกแพ็กเกจที่ต้องการ', 'กรอก Player ID และ Server ID', 'ชำระเงินและแนบสลิป', 'รอรับเพชรภายใน 10 นาที']], JSON_UNESCAPED_UNICODE), 2]);
    $sec->execute([$pids['free-fire-diamonds'], 'notice', json_encode(['text' => 'กรุณาตรวจสอบ Player ID ให้ถูกต้องก่อนยืนยันคำสั่งซื้อ'], JSON_UNESCAPED_UNICODE), 3]);
    echo "เพิ่มสินค้า/แพ็กเกจ/ฟอร์มตัวอย่าง\n";
}

$hasPages = (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn();
if ($hasPages === 0) {
    $st = $pdo->prepare('INSERT INTO website_pages (slug, title, content, sort_order, status, show_in_menu) VALUES (?, ?, ?, ?, ?, ?)');
    $st->execute(['about', 'เกี่ยวกับเรา', '<p>GamerShop คือร้านค้าออนไลน์ที่ให้บริการเติมเกมและบริการโซเชียลครบวงจร ด้วยทีมงานมืออาชีพที่พร้อมดูแลตลอด 24 ชั่วโมง</p>', 1, 'published', 1]);
    $st->execute(['contact', 'ติดต่อเรา', '<p>โทร: 080-000-0000<br>อีเมล: support@gamershop.local<br>LINE: @gamershop</p>', 2, 'published', 1]);
    $st->execute(['faq', 'คำถามที่พบบ่อย', '<h3>ใช้เวลานานแค่ไหน?</h3><p>โดยปกติไม่เกิน 10-30 นาทีหลังตรวจสอบการชำระเงิน</p><h3>ต้องให้รหัสผ่านไหม?</h3><p>ไม่ต้อง ใช้เพียง Player ID หรือ URL เท่านั้น</p>', 3, 'published', 1]);
    $st->execute(['terms', 'เงื่อนไขการใช้บริการ', '<p>กรุณาตรวจสอบข้อมูลก่อนชำระเงิน หากกรอกข้อมูลผิดร้านค้าขอสงวนสิทธิ์ไม่คืนเงิน</p>', 4, 'published', 0]);
    $st->execute(['privacy', 'นโยบายความเป็นส่วนตัว', '<p>เราเก็บข้อมูลลูกค้าเพื่อการให้บริการเท่านั้น ไม่เปิดเผยต่อบุคคลที่สาม</p>', 5, 'published', 0]);
    echo "เพิ่มหน้าเว็บเริ่มต้น 5 หน้า\n";
}

$hasNewsCats = (int) $pdo->query('SELECT COUNT(*) FROM news_categories')->fetchColumn();
if ($hasNewsCats === 0) {
    $st = $pdo->prepare('INSERT INTO news_categories (name, slug, description, sort_order, is_active) VALUES (?, ?, ?, ?, 1)');
    $st->execute(['ข่าวร้านค้า', 'shop-news', 'ประกาศและความเคลื่อนไหวของร้าน', 1]);
    $st->execute(['โปรโมชั่น', 'promotions', 'โปรโมชั่นและโค้ดส่วนลด', 2]);
    $st->execute(['วิธีใช้งาน', 'how-to', 'แนะนำวิธีสั่งซื้อและติดตามสถานะ', 3]);
    echo "เพิ่มหมวดหมู่ข่าวเริ่มต้น\n";
}

$hasNews = (int) $pdo->query('SELECT COUNT(*) FROM news_articles')->fetchColumn();
if ($hasNews === 0) {
    $nc = [];
    foreach ($pdo->query('SELECT id, slug FROM news_categories') as $row) {
        $nc[$row['slug']] = (int) $row['id'];
    }
    $st = $pdo->prepare("INSERT INTO news_articles (category_id, title, slug, excerpt, content, status, is_featured, views, published_at, sort_order)
                         VALUES (?, ?, ?, ?, ?, 'published', ?, ?, NOW(), ?)");
    $st->execute([
        $nc['how-to'] ?? null,
        'วิธีสั่งซื้อสินค้าและติดตามสถานะคำสั่งซื้อ',
        'how-to-order-and-track',
        'ขั้นตอนการเลือกแพ็กเกจ กรอกข้อมูลผู้เล่น ชำระเงิน และติดตามสถานะคำสั่งซื้อแบบเข้าใจง่าย',
        '<h2>เลือกสินค้าและแพ็กเกจ</h2><p>เลือกเกมหรือบริการที่ต้องการจากหน้าแรก หรือใช้ช่องค้นหา ระบบจะแสดงแพ็กเกจทั้งหมดให้เลือก</p><h2>กรอกข้อมูลให้ครบถ้วน</h2><p>กรอก Player ID, Server ID หรือลิงก์โปรไฟล์ตามที่สินค้ากำหนด ตรวจสอบข้อมูลก่อนยืนยันทุกครั้ง</p><h2>ชำระเงินและแนบสลิป</h2><p>สแกน QR Code หรือโอนเงินตามบัญชีร้าน จากนั้นแนบสลิปในหน้าชำระเงิน แอดมินจะตรวจสอบและดำเนินการโดยเร็วที่สุด</p><h2>ติดตามสถานะ</h2><p>ใช้เลขคำสั่งซื้อที่หน้า <strong>ติดตามคำสั่งซื้อ</strong> เพื่อดูความคืบหน้าได้ตลอด 24 ชั่วโมง</p>',
        1, 128, 1,
    ]);
    $st->execute([
        $nc['shop-news'] ?? null,
        'ยินดีต้อนรับสู่ร้าน เติมเกมครบ จบในที่เดียว',
        'welcome-to-gamershop',
        'ร้านเปิดให้บริการเติมเกมและบริการโซเชียล ราคาคุ้ม ตรวจสลิปไว ตลอด 24 ชั่วโมง',
        '<h2>บริการของเรา</h2><p>เรารวมบริการเติมเกมยอดนิยมไว้ในที่เดียว ทั้ง Free Fire, RoV, PUBG Mobile, Call of Duty Mobile, Mobile Legends, Roblox และอีกมากมาย</p><h2>ทำไมต้องเลือกเรา</h2><ul><li>ราคาโปร่งใส เลือกแพ็กเกจได้ตามต้องการ</li><li>ตรวจสอบการชำระเงินโดยแอดมินทุกออเดอร์</li><li>ติดตามสถานะคำสั่งซื้อได้ด้วยตัวเอง</li></ul><p>หากมีคำถามเพิ่มเติม ติดต่อทีมงานผ่านช่องทางที่ระบุไว้ในหน้าเว็บได้เลย</p>',
        0, 96, 2,
    ]);
    $st->execute([
        $nc['promotions'] ?? null,
        'โปรโมชั่นและโค้ดส่วนลด ใช้อย่างไรให้คุ้ม',
        'promotions-and-coupons',
        'รู้จักช่องกรอกโค้ดส่วนลดในหน้าสินค้าและตะกร้า พร้อมเงื่อนไขการใช้งาน',
        '<h2>โค้ดส่วนลดคืออะไร</h2><p>โค้ดส่วนลดช่วยลดยอดชำระตามเงื่อนไขที่ร้านกำหนด เช่น ลดเป็นเปอร์เซ็นต์หรือลดเป็นจำนวนเงิน</p><h2>วิธีใช้</h2><ol><li>เลือกสินค้าและแพ็กเกจให้ครบตามเงื่อนไขขั้นต่ำ</li><li>กรอกโค้ดในช่องโค้ดที่หน้าสินค้า แล้วกดยืนยันโค้ด</li><li>ระบบจะแสดงส่วนลดและยอดชำระใหม่ทันที</li></ol><h2>ข้อควรรู้</h2><p>คูปองบางรหัสมีจำนวนจำกัดหรือใช้ได้เฉพาะสินค้าบางรายการ กรุณาตรวจสอบเงื่อนไขก่อนยืนยันคำสั่งซื้อ</p>',
        0, 74, 3,
    ]);
    echo "เพิ่มบทความเริ่มต้น 3 เรื่อง\n";
}

$hasBanner = (int) $pdo->query('SELECT COUNT(*) FROM banners')->fetchColumn();
if ($hasBanner === 0) {
    $pdo->exec("INSERT INTO banners (title, subtitle, link, position, sort_order, is_active)
                VALUES ('เติมเกมราคาดี บริการไว 24 ชม.', 'Free Fire • RoV • PUBG • Social Boost', '/shop/index.php', 'hero', 1, 1)");
    echo "เพิ่มแบนเนอร์เริ่มต้น\n";
}

/* โฟลเดอร์อัปโหลด + ป้องกันการรัน PHP */
$dirs = ['uploads/products', 'uploads/media', 'uploads/orders', 'uploads/qr', 'uploads/banners'];
foreach ($dirs as $d) {
    $p = __DIR__ . '/' . $d;
    if (!is_dir($p)) {
        mkdir($p, 0775, true);
    }
}
file_put_contents(__DIR__ . '/uploads/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|php3|php4|php5|php7|php8)$\">\n  Require all denied\n</FilesMatch>\n");
file_put_contents(__DIR__ . '/.htaccess', "Options -Indexes\nRewriteEngine On\nRewriteRule ^sitemap\\.xml$ sitemap.php [END]\nRewriteRule ^robots\\.txt$ robots.php [END]\n");
echo "เตรียมโฟลเดอร์อัปโหลดเรียบร้อย\n";

require_once __DIR__ . '/includes/phone_hub.php';
phone_hub_ensure_schema($pdo);
echo "เตรียมตาราง Phone UI / รายชื่อแอดมิน / โทรออนไลน์เรียบร้อย\n";

echo "\nติดตั้งเสร็จสมบูรณ์\n";
echo "เข้าใช้งานหลังบ้าน: " . BASE_URL . "/admin/login.php\n";
echo "บัญชีเริ่มต้น: owner / Owner@1234 (กรุณาเปลี่ยนรหัสผ่าน)\n";
