CREATE TABLE IF NOT EXISTS mp_account_reports (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id TINYINT UNSIGNED NOT NULL,
  provider_task_id BIGINT UNSIGNED NOT NULL,
  provider_report_id BIGINT UNSIGNED NULL,
  period_from_utc DATETIME NOT NULL,
  period_to_utc DATETIME NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  provider_status VARCHAR(32) NULL,
  source_file VARCHAR(255) NULL,
  source_sha256 CHAR(64) NULL,
  record_count INT UNSIGNED NULL,
  summary_json JSON NULL,
  provider_metadata JSON NULL,
  last_error VARCHAR(1000) NULL,
  imported_at_utc DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mp_report_task (company_id,provider_task_id),
  INDEX idx_mp_report_status (company_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_account_report_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id BIGINT UNSIGNED NOT NULL,
  source_row INT UNSIGNED NOT NULL,
  source_id VARCHAR(150) NULL,
  external_reference VARCHAR(255) NULL,
  transaction_type VARCHAR(100) NULL,
  description VARCHAR(255) NULL,
  gross_amount DECIMAL(18,2) NULL,
  fee_amount DECIMAL(18,2) NULL,
  settlement_net_amount DECIMAL(18,2) NULL,
  real_amount DECIMAL(18,2) NULL,
  is_released TINYINT NULL,
  transaction_at_utc DATETIME NULL,
  money_release_at_utc DATETIME NULL,
  raw_data JSON NOT NULL,
  UNIQUE KEY uq_mp_report_row (report_id,source_row),
  INDEX idx_mp_report_source (source_id),
  INDEX idx_mp_report_release (report_id,is_released),
  CONSTRAINT fk_mp_report_entry FOREIGN KEY (report_id) REFERENCES mp_account_reports(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_balance_observations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id TINYINT UNSIGNED NOT NULL,
  metric VARCHAR(64) NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'BRL',
  observed_at DATETIME NOT NULL,
  source_kind VARCHAR(32) NOT NULL,
  source_label VARCHAR(255) NOT NULL,
  source_sha256 CHAR(64) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mp_observation (company_id,metric,observed_at,source_sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_payment_report_adjustments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id TINYINT UNSIGNED NOT NULL,
  payment_id VARCHAR(150) NOT NULL,
  source_entry_id BIGINT UNSIGNED NOT NULL,
  base_gross_amount DECIMAL(18,2) NOT NULL,
  base_net_amount DECIMAL(18,2) NOT NULL,
  official_net_amount DECIMAL(18,2) NOT NULL,
  adjustment_kind VARCHAR(32) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mp_payment_report_adjustment (company_id,payment_id,source_entry_id),
  INDEX idx_mp_payment_adjustment (company_id,payment_id),
  CONSTRAINT fk_mp_payment_adjustment_source FOREIGN KEY (source_entry_id) REFERENCES mp_account_report_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
