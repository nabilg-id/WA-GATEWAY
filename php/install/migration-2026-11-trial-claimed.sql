-- Migrasi database: Tambah kolom trial_claimed_at untuk sistem Paket Free & Klaim Free Trial 7 Hari

SET NAMES utf8mb4;

-- Tambah kolom trial_claimed_at di tabel users jika belum ada
SET @col_exists := (
    SELECT COUNT(*) 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'users' 
      AND COLUMN_NAME = 'trial_claimed_at'
);

SET @sql := IF(@col_exists = 0, 
    'ALTER TABLE `users` ADD COLUMN `trial_claimed_at` DATETIME NULL AFTER `subscription_until`', 
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

