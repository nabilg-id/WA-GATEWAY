-- Migrasi Fitur Blokir > Pembasmi Judol (PHP 7.4 / MySQL)
ALTER TABLE users
  ADD COLUMN judol_violation_count INT NOT NULL DEFAULT 0,
  ADD COLUMN is_blocked_judol TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN blocked_at DATETIME NULL,
  ADD COLUMN blocked_reason VARCHAR(255) NULL;

CREATE TABLE IF NOT EXISTS judol_violations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  source VARCHAR(64) NOT NULL,
  matched_pattern VARCHAR(128) NOT NULL,
  snippet VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_judol_user (user_id),
  INDEX idx_judol_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
