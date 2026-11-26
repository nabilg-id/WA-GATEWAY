-- Migrasi Tabel App Customizer (Banner & Dynamic Icons)
CREATE TABLE IF NOT EXISTS `app_customizer` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `config_key` VARCHAR(64) NOT NULL UNIQUE,
  `config_value` MEDIUMTEXT NULL,
  `updated_by` INT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
