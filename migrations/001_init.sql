-- arzonbek.uz: initial schema. Prices are whole sums (UZS), without installments.

CREATE TABLE stores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(32) NOT NULL UNIQUE,
  name VARCHAR(64) NOT NULL,
  site_url VARCHAR(190) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort SMALLINT NOT NULL DEFAULT 0,
  last_run_at DATETIME NULL,
  last_ok_at DATETIME NULL,
  last_error TEXT NULL,
  offers_count INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug_uz VARCHAR(64) NOT NULL UNIQUE,
  slug_ru VARCHAR(64) NOT NULL UNIQUE,
  name_uz VARCHAR(100) NOT NULL,
  name_ru VARCHAR(100) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE brands (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(64) NOT NULL UNIQUE,
  name VARCHAR(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One page per model + storage ("Apple iPhone 16 128GB"); colours are listed inside it.
CREATE TABLE models (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  brand_id INT UNSIGNED NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  match_key VARCHAR(160) NOT NULL UNIQUE,
  near_key VARCHAR(160) NOT NULL,
  name VARCHAR(160) NOT NULL,
  family VARCHAR(120) NOT NULL,
  storage_gb INT UNSIGNED NULL,
  ram_gb INT UNSIGNED NULL,
  image_url VARCHAR(500) NULL,
  min_price INT UNSIGNED NULL,
  max_price INT UNSIGNED NULL,
  offers_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  stores_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_cat_brand (category_id, brand_id),
  KEY idx_family (family),
  KEY idx_near (near_key),
  CONSTRAINT fk_models_cat FOREIGN KEY (category_id) REFERENCES categories (id),
  CONSTRAINT fk_models_brand FOREIGN KEY (brand_id) REFERENCES brands (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A store's listing. match_status: auto / manual (confirmed in admin) / pending (waits in the queue) / rejected (not a phone, accessory, etc.)
CREATE TABLE offers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  external_id VARCHAR(64) NOT NULL,
  url VARCHAR(500) NOT NULL,
  title VARCHAR(300) NOT NULL,
  brand_raw VARCHAR(64) NULL,
  price INT UNSIGNED NULL,
  old_price INT UNSIGNED NULL,
  in_stock TINYINT(1) NOT NULL DEFAULT 1,
  color VARCHAR(32) NULL,
  sim VARCHAR(16) NULL,
  image_url VARCHAR(500) NULL,
  model_id INT UNSIGNED NULL,
  match_status ENUM('auto','manual','pending','rejected') NOT NULL DEFAULT 'pending',
  match_note VARCHAR(190) NULL,
  suggested_model_id INT UNSIGNED NULL,
  match_locked TINYINT(1) NOT NULL DEFAULT 0,
  first_seen DATETIME NOT NULL,
  last_seen DATETIME NOT NULL,
  UNIQUE KEY uq_store_ext (store_id, external_id),
  KEY idx_model (model_id),
  KEY idx_status (match_status),
  CONSTRAINT fk_offers_store FOREIGN KEY (store_id) REFERENCES stores (id),
  CONSTRAINT fk_offers_model FOREIGN KEY (model_id) REFERENCES models (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lowest price of an offer per day.
CREATE TABLE price_history (
  offer_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  price INT UNSIGNED NOT NULL,
  PRIMARY KEY (offer_id, day),
  CONSTRAINT fk_ph_offer FOREIGN KEY (offer_id) REFERENCES offers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lowest price of a model across stores per day (chart on the model page).
CREATE TABLE model_price_daily (
  model_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  min_price INT UNSIGNED NOT NULL,
  stores TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (model_id, day),
  CONSTRAINT fk_mpd_model FOREIGN KEY (model_id) REFERENCES models (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fetch_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  ok TINYINT(1) NOT NULL DEFAULT 0,
  requests SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  offers_seen INT UNSIGNED NOT NULL DEFAULT 0,
  offers_new INT UNSIGNED NOT NULL DEFAULT 0,
  message TEXT NULL,
  KEY idx_store_time (store_id, started_at),
  CONSTRAINT fk_runs_store FOREIGN KEY (store_id) REFERENCES stores (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Outbound clicks to stores ("go to store").
CREATE TABLE clicks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  offer_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  vhash CHAR(16) NOT NULL,
  KEY idx_time (created_at),
  KEY idx_store_time (store_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Simple counters: metric per day (pageviews, clicks, bot_starts...).
CREATE TABLE stats_daily (
  day DATE NOT NULL,
  metric VARCHAR(32) NOT NULL,
  value INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (day, metric)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Unique visitors per day by a salted, truncated hash (no raw IPs stored).
CREATE TABLE visitors_daily (
  day DATE NOT NULL,
  vhash CHAR(16) NOT NULL,
  PRIMARY KEY (day, vhash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bot_users (
  chat_id BIGINT NOT NULL PRIMARY KEY,
  lang CHAR(2) NOT NULL DEFAULT 'uz',
  first_name VARCHAR(100) NULL,
  blocked TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  last_seen DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chat_id BIGINT NOT NULL,
  model_id INT UNSIGNED NOT NULL,
  price_at_subscribe INT UNSIGNED NULL,
  last_notified_price INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_chat_model (chat_id, model_id),
  KEY idx_model (model_id),
  CONSTRAINT fk_sub_user FOREIGN KEY (chat_id) REFERENCES bot_users (chat_id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_model FOREIGN KEY (model_id) REFERENCES models (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Editable SEO texts. page_key: home, category:<id>, brand:<slug>, model:<id>, cheapest...
CREATE TABLE seo_texts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  page_key VARCHAR(100) NOT NULL,
  lang CHAR(2) NOT NULL,
  title VARCHAR(190) NULL,
  description VARCHAR(300) NULL,
  h1 VARCHAR(190) NULL,
  body TEXT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_page_lang (page_key, lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ad places. The code is pasted in the admin (AdSense / Yandex). Banned categories are set in the ad networks' own panels.
CREATE TABLE ad_slots (
  slot VARCHAR(32) NOT NULL PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  code_uz TEXT NULL,
  code_ru TEXT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO stores (slug, name, site_url, sort) VALUES
  ('texnomart', 'Texnomart', 'https://texnomart.uz', 1),
  ('mediapark', 'Mediapark', 'https://mediapark.uz', 2),
  ('asaxiy', 'Asaxiy', 'https://asaxiy.uz', 3);

INSERT INTO categories (slug_uz, slug_ru, name_uz, name_ru, sort) VALUES
  ('smartfonlar', 'smartfony', 'Smartfonlar', 'Смартфоны', 1);

INSERT INTO ad_slots (slot, title) VALUES
  ('top', 'Под шапкой'),
  ('list', 'В списке моделей'),
  ('model', 'На странице модели, под ценами');
