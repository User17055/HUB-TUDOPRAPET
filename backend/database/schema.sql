CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS oauth_tokens (
  provider VARCHAR(40) PRIMARY KEY,
  access_token TEXT NOT NULL,
  refresh_token TEXT NULL,
  expires_at DATETIME NULL,
  external_user_id VARCHAR(100) NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financial_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL,
  external_id VARCHAR(150) NOT NULL,
  direction ENUM('receivable','payable') NOT NULL,
  entry_type VARCHAR(50) NOT NULL DEFAULT 'other',
  name VARCHAR(255) NOT NULL,
  document VARCHAR(40) NULL,
  description VARCHAR(500) NULL,
  amount DECIMAL(15,2) NOT NULL,
  issue_date DATE NULL,
  due_date DATE NULL,
  paid_at DATETIME NULL,
  status VARCHAR(40) NOT NULL,
  omie_external_id VARCHAR(150) NULL,
  reconciliation_status ENUM('pending','matched','divergent','ignored') NOT NULL DEFAULT 'pending',
  raw_json JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_financial_provider_external (provider, external_id),
  INDEX idx_financial_due (direction, due_date, status),
  INDEX idx_financial_provider_status_date (provider, status, due_date, paid_at),
  INDEX idx_financial_reconciliation (reconciliation_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL,
  external_id VARCHAR(150) NOT NULL,
  marketplace_order_id VARCHAR(150) NULL,
  sold_at DATETIME NULL,
  customer_name VARCHAR(255) NOT NULL,
  customer_document VARCHAR(40) NULL,
  city VARCHAR(120) NULL,
  state CHAR(2) NULL,
  channel VARCHAR(100) NULL,
  status VARCHAR(60) NULL,
  total DECIMAL(15,2) NOT NULL DEFAULT 0,
  products_json JSON NULL,
  raw_json JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sale_provider_external (provider, external_id),
  INDEX idx_sales_date (sold_at),
  INDEX idx_sales_customer (customer_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS marketplace_receivables (
  company_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL DEFAULT 'mercadolivre',
  payment_id VARCHAR(150) NOT NULL,
  order_id VARCHAR(150) NULL,
  approved_at DATETIME NULL,
  expected_release_at DATETIME NULL,
  released_at DATETIME NULL,
  release_status VARCHAR(50) NULL,
  gross_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  fees_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  omie_entry_id BIGINT UNSIGNED NULL,
  bank_movement_id BIGINT UNSIGNED NULL,
  reconciliation_status ENUM('expected','available','matched','reconciled','divergent','cancelled') NOT NULL DEFAULT 'expected',
  raw_json JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_marketplace_payment (provider, payment_id),
  INDEX idx_marketplace_release (expected_release_at, reconciliation_status)
  ,INDEX idx_marketplace_provider_status_date (provider, reconciliation_status, released_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pix_transfers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL DEFAULT 'mercadopago',
  external_id VARCHAR(150) NOT NULL,
  transferred_at DATETIME NULL,
  recipient_name VARCHAR(255) NOT NULL,
  recipient_document VARCHAR(40) NULL,
  amount DECIMAL(15,2) NOT NULL,
  status VARCHAR(50) NULL,
  omie_external_id VARCHAR(150) NULL,
  reconciliation_status ENUM('pending','matched','divergent','ignored') NOT NULL DEFAULT 'pending',
  cash_status ENUM('source_reported','awaiting_destination','resolved','divergent','reversed') NOT NULL DEFAULT 'source_reported',
  destination_movement_id BIGINT UNSIGNED NULL,
  source_confirmed_at DATETIME NULL,
  destination_confirmed_at DATETIME NULL,
  resolved_at DATETIME NULL,
  raw_json JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pix_provider_external (provider, external_id),
  INDEX idx_pix_date (transferred_at)
  ,INDEX idx_pix_status_date (cash_status, transferred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL DEFAULT 'omie',
  external_id VARCHAR(150) NOT NULL,
  account_external_id VARCHAR(100) NOT NULL,
  account_name VARCHAR(150) NULL,
  bank_code VARCHAR(10) NULL,
  movement_date DATE NOT NULL,
  direction ENUM('credit','debit') NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  counterparty_name VARCHAR(255) NULL,
  counterparty_document VARCHAR(40) NULL,
  description VARCHAR(500) NULL,
  reconciled_at DATE NULL,
  raw_json JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bank_movement (provider, external_id, account_external_id),
  INDEX idx_bank_match (direction, amount, movement_date),
  INDEX idx_bank_account (account_external_id, movement_date)
  ,INDEX idx_bank_provider_date (provider, movement_date, direction)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL,
  event_key VARCHAR(190) NOT NULL,
  topic VARCHAR(100) NULL,
  payload_json JSON NOT NULL,
  status ENUM('queued','processing','processed','failed') NOT NULL DEFAULT 'queued',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  last_error TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_webhook_event (provider, event_key),
  INDEX idx_webhook_queue (status, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL,
  trigger_type VARCHAR(40) NOT NULL,
  status ENUM('running','success','failed') NOT NULL,
  records_processed INT UNSIGNED NOT NULL DEFAULT 0,
  message TEXT NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  INDEX idx_sync_provider_started (provider, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reconciliation_matches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_type ENUM('financial','pix') NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  omie_entry_id BIGINT UNSIGNED NULL,
  score DECIMAL(5,2) NOT NULL DEFAULT 0,
  status ENUM('suggested','confirmed','rejected') NOT NULL DEFAULT 'suggested',
  reasons_json JSON NULL,
  confirmed_by VARCHAR(150) NULL,
  confirmed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reconciliation_source (source_type, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL DEFAULT 'olist',
  external_id VARCHAR(150) NOT NULL,
  sku VARCHAR(150) NULL,
  name VARCHAR(255) NOT NULL,
  cost DECIMAL(15,4) NOT NULL DEFAULT 0,
  average_cost DECIMAL(15,4) NOT NULL DEFAULT 0,
  price DECIMAL(15,2) NOT NULL DEFAULT 0,
  status VARCHAR(10) NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_product_provider_external (provider, external_id),
  INDEX idx_product_sku (sku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vendas do Mercado Livre para o lucro. items_json: [{item_id, variation_id, sku, title, qty, unit_price, sale_fee (por unidade)}].
CREATE TABLE IF NOT EXISTS ml_orders (
  company_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  order_id VARCHAR(40) PRIMARY KEY,
  pack_id VARCHAR(40) NULL,
  shipment_id VARCHAR(40) NULL,
  status VARCHAR(40) NULL,
  sold_at DATETIME NULL,
  buyer VARCHAR(255) NULL,
  total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  items_json JSON NULL,
  tags_json JSON NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_ml_orders_sold (sold_at),
  INDEX idx_ml_orders_pack (pack_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Frete de cada envio do ML: o que o vendedor paga e o que o comprador pagou. NULL = ainda não consultado.
CREATE TABLE IF NOT EXISTS ml_shipments (
  shipment_id VARCHAR(40) PRIMARY KEY,
  logistic_type VARCHAR(40) NULL,
  seller_cost DECIMAL(15,2) NULL,
  buyer_cost DECIMAL(15,2) NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anúncios do ML e o produto da Olist vinculado (de onde vem o custo). units_per_sale: unidades do produto em cada venda do anúncio (kit).
-- link_source: 'auto' (mesmo SKU) ou 'manual' (escolhido na tela; a sincronização não troca).
CREATE TABLE IF NOT EXISTS ml_listings (
  company_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  item_id VARCHAR(40) NOT NULL,
  variation_id VARCHAR(40) NOT NULL DEFAULT '',
  title VARCHAR(255) NOT NULL,
  sku VARCHAR(150) NULL,
  price DECIMAL(15,2) NULL,
  available_quantity INT NULL,
  status VARCHAR(30) NULL,
  listing_type VARCHAR(40) NULL,
  logistic_type VARCHAR(40) NULL,
  catalog_listing TINYINT(1) NULL,
  permalink VARCHAR(500) NULL,
  thumbnail VARCHAR(500) NULL,
  olist_product_id VARCHAR(150) NULL,
  units_per_sale DECIMAL(10,3) NOT NULL DEFAULT 1,
  link_source VARCHAR(10) NULL,
  product_id INT UNSIGNED NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id, variation_id),
  INDEX idx_ml_listings_sku (sku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_confirmations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pix_transfer_id BIGINT UNSIGNED NOT NULL,
  destination_movement_id BIGINT UNSIGNED NULL,
  source_status VARCHAR(50) NOT NULL,
  status ENUM('waiting','resolved','divergent','reversed') NOT NULL,
  confidence_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  evidence_json JSON NULL,
  confirmed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cash_pix (pix_transfer_id),
  CONSTRAINT fk_cash_pix FOREIGN KEY (pix_transfer_id) REFERENCES pix_transfers(id),
  CONSTRAINT fk_cash_movement FOREIGN KEY (destination_movement_id) REFERENCES bank_movements(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Produtos internos (como no GestorSeller): custo e custo extra por unidade. Anúncios do ML apontam para cá (ml_listings.product_id).
CREATE TABLE IF NOT EXISTS hub_products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id TINYINT UNSIGNED NULL,
  sku VARCHAR(150) NULL,
  title VARCHAR(255) NOT NULL,
  cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  extra_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  -- Só no Lucro Real: monofásico = não paga PIS/COFINS na revenda; icms = 0 quando tem ICMS ST (já recolhido) ou é isento.
  monofasico TINYINT(1) NOT NULL DEFAULT 0,
  icms TINYINT(1) NOT NULL DEFAULT 1,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hub_products_sku (sku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Despesas operacionais lançadas na tela DRE.
CREATE TABLE IF NOT EXISTS operating_expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  spent_on DATE NOT NULL,
  category VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  amount DECIMAL(15,2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_operating_expenses_date (spent_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empresas do Hub. Cada uma tem a sua conta do ML (oauth_tokens.provider = 'mercadolivre:<id>').
CREATE TABLE IF NOT EXISTS companies (
  id TINYINT UNSIGNED PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  short VARCHAR(4) NOT NULL,
  color VARCHAR(9) NOT NULL,
  logo_url VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO companies(id,name,short,color) VALUES (1,'Pet Delivery','PD','#f97316'),(2,'TudoPraPet','TP','#2fb371');
