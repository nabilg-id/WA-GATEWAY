<?php
declare(strict_types=1);

/**
 * Migration helper untuk tabel WA Blast & Feedbacks.
 * Dipanggil secara aman saat rute blast dimuat atau bootstrap.
 */
final class BlastMigration
{
    private static bool $migrated = false;

    public static function ensureTables(): void
    {
        if (self::$migrated) {
            return;
        }

        try {
            // 1. Tabel broadcast_campaigns
            Db::query("
                CREATE TABLE IF NOT EXISTS `broadcast_campaigns` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `name` VARCHAR(191) NOT NULL,
                    `device_code` VARCHAR(64) NOT NULL,
                    `message` LONGTEXT NOT NULL,
                    `delay_min_sec` INT UNSIGNED NOT NULL DEFAULT 60,
                    `delay_max_sec` INT UNSIGNED NOT NULL DEFAULT 120,
                    `status` ENUM('draft', 'running', 'paused', 'completed', 'cancelled') NOT NULL DEFAULT 'running',
                    `total_contacts` INT UNSIGNED NOT NULL DEFAULT 0,
                    `sent_count` INT UNSIGNED NOT NULL DEFAULT 0,
                    `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
                    `reply_count` INT UNSIGNED NOT NULL DEFAULT 0,
                    `created_by` INT UNSIGNED NULL,
                    `recurrence_type` VARCHAR(32) NOT NULL DEFAULT 'once',
                    `recurrence_days` VARCHAR(64) NULL,
                    `next_run_at` DATETIME NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_bc_status` (`status`),
                    KEY `idx_bc_device` (`device_code`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // Tambahkan kolom recurrence jika tabel sudah ada sebelumnya
            $bcCols = array_column(Db::fetchAll('SHOW COLUMNS FROM broadcast_campaigns'), 'Field');
            if (!in_array('recurrence_type', $bcCols, true)) {
                Db::query("ALTER TABLE `broadcast_campaigns` ADD COLUMN `recurrence_type` VARCHAR(32) NOT NULL DEFAULT 'once' AFTER `created_by`");
            }
            if (!in_array('recurrence_days', $bcCols, true)) {
                Db::query("ALTER TABLE `broadcast_campaigns` ADD COLUMN `recurrence_days` VARCHAR(64) NULL AFTER `recurrence_type`");
            }
            if (!in_array('next_run_at', $bcCols, true)) {
                Db::query("ALTER TABLE `broadcast_campaigns` ADD COLUMN `next_run_at` DATETIME NULL AFTER `recurrence_days`");
            }

            // 2. Tabel broadcast_recipients
            Db::query("
                CREATE TABLE IF NOT EXISTS `broadcast_recipients` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `campaign_id` BIGINT UNSIGNED NOT NULL,
                    `phone` VARCHAR(32) NOT NULL,
                    `name` VARCHAR(191) NULL,
                    `status` ENUM('pending', 'queued', 'sent', 'failed') NOT NULL DEFAULT 'pending',
                    `scheduled_at` DATETIME NULL,
                    `sent_at` DATETIME NULL,
                    `has_replied` TINYINT(1) NOT NULL DEFAULT 0,
                    `first_reply_at` DATETIME NULL,
                    `last_reply_text` LONGTEXT NULL,
                    `forwarded_to_owner` TINYINT(1) NOT NULL DEFAULT 0,
                    `forwarded_at` DATETIME NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_rec_campaign` (`campaign_id`),
                    KEY `idx_rec_phone` (`phone`),
                    KEY `idx_rec_replied` (`has_replied`),
                    KEY `idx_rec_status` (`status`),
                    CONSTRAINT `fk_rec_campaign` FOREIGN KEY (`campaign_id`)
                        REFERENCES `broadcast_campaigns` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // 3. Pastikan settings default ada
            $existingOwner = Settings::get('OWNER_PHONE');
            if ($existingOwner === null) {
                Settings::set('OWNER_PHONE', '');
            }
            $existingForward = Settings::get('FORWARD_FEEDBACK_ENABLED');
            if ($existingForward === null) {
                Settings::set('FORWARD_FEEDBACK_ENABLED', '1');
            }

            self::$migrated = true;
        } catch (Throwable $e) {
            error_log('[BlastMigration] error: ' . $e->getMessage());
        }
    }
}
