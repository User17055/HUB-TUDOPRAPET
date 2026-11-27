CREATE TABLE IF NOT EXISTS mp_bank_reports (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id TINYINT UNSIGNED NOT NULL,
  provider_task_id BIGINT UNSIGNED NULL,
  request_key VARCHAR(64) NOT NULL,
  period_from_utc DATETIME NOT NULL,
  period_to_utc DATETIME NOT NULL,
  requested_at_utc DATETIME NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  source_file VARCHAR(255) NULL,
  source_sha256 CHAR(64) NULL,
  withdrawals_included TINYINT NOT NULL DEFAULT 0,
  record_count INT UNSIGNED NULL,
  summary_json JSON NULL,
  provider_metadata JSON NULL,
  last_error VARCHAR(1000) NULL,
  imported_at_utc DATETIME NULL,
  UNIQUE KEY uq_mp_bank_task (company_id,provider_task_id),
  UNIQUE KEY uq_mp_bank_request (company_id,request_key),
  UNIQUE KEY uq_mp_bank_file (company_id,source_file),
  INDEX idx_mp_bank_status (company_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_bank_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id BIGINT UNSIGNED NOT NULL,
  source_row INT UNSIGNED NOT NULL,
  source_id VARCHAR(150) NULL,
  record_type VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  transaction_at_utc DATETIME NULL,
  credit_amount DECIMAL(18,2) NULL,
  debit_amount DECIMAL(18,2) NULL,
  balance_amount DECIMAL(18,2) NULL,
  raw_data JSON NOT NULL,
  UNIQUE KEY uq_mp_bank_row (report_id,source_row),
  CONSTRAINT fk_mp_bank_entry FOREIGN KEY (report_id) REFERENCES mp_bank_reports(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
