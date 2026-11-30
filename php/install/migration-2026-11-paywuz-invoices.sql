-- Migrasi penambahan tabel invoices/transaksi untuk integrasi Payment Gateway Paywuz
-- Target MySQL 5.7 / MariaDB 10.2+

CREATE TABLE IF NOT EXISTS `invoices` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`            INT UNSIGNED NOT NULL,
  `order_id`           VARCHAR(64)  NOT NULL,
  `plan`               VARCHAR(32)  NOT NULL DEFAULT 'monthly', -- 'monthly', 'yearly', 'lifetime', dll
  `amount`             INT UNSIGNED NOT NULL DEFAULT 0,
  `payment_method`     VARCHAR(32)  NOT NULL DEFAULT 'QRIS',
  `paywuz_tx_id`       VARCHAR(64)  NULL,
  `qr_string`          TEXT         NULL,
  `va_number`          VARCHAR(64)  NULL,
  `checkout_url`       VARCHAR(512) NULL,
  `status`             ENUM('pending','paid','expired','failed','cancelled') NOT NULL DEFAULT 'pending',
  `raw_response`       LONGTEXT     NULL,
  `paid_at`            DATETIME     NULL,
  `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_invoices_order_id` (`order_id`),
  KEY `idx_invoices_user_status` (`user_id`, `status`),
  KEY `idx_invoices_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tambah kunci pengaturan Paywuz ke tabel settings jika belum ada
INSERT IGNORE INTO `settings` (`skey`, `svalue`) VALUES
('PAYWUZ_API_KEY', ''),
('PAYWUZ_ENV', 'sandbox'), -- 'sandbox' atau 'production'
('PAYWUZ_DEFAULT_METHOD', 'QRIS');
