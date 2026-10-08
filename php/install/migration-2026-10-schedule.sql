-- ===========================================================================
-- Migrasi: WA SCHEDULE (tabel scheduled_messages)
--
-- Installation yang sudah jalan tidak punya tabel ini - schema.sql hanya
-- dipakai saat install baru. Jalankan file ini SATU KALI di phpMyAdmin
-- untuk mengaktifkan fitur Jadwal, atau cari tabel yang sudah ada dan
-- lewati (semua CREATE di bawah aman dijalankan berulang).
--
--   phpMyAdmin > pilih database > Import > migration-2026-10-schedule.sql
--
-- Aman diulang: semua CREATE TABLE IF NOT EXISTS dan INSERT IGNORE.
-- Tidak ada data yang dihapus atau diubah di sini.
-- ===========================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Tabel jadwal. Struktur & alasan sama dengan schema.sql (yang jadi acuan),
-- hanya ditulis ulang supaya instalasi lama bisa naik versi.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `scheduled_messages` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_code`    VARCHAR(64)  NOT NULL,
  `target_phone`   VARCHAR(24)  NULL,
  `target_jid`     VARCHAR(128) NOT NULL,
  `text`           LONGTEXT     NOT NULL,
  `scheduled_at`   DATETIME     NOT NULL,
  `delay_min_sec`  SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `delay_max_sec`  SMALLINT UNSIGNED NOT NULL DEFAULT 90,
  `status`         ENUM('pending','queued','sent','failed','cancelled')
                   NOT NULL DEFAULT 'pending',
  `queue_id`       BIGINT UNSIGNED NULL,
  `batch_code`     VARCHAR(32)  NULL,
  `import_row`     SMALLINT UNSIGNED NULL,
  `error`          VARCHAR(255) NULL,
  `dispatched_at`  DATETIME     NULL,
  `sent_at`        DATETIME     NULL,
  `created_by`     INT UNSIGNED NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sched_due` (`status`, `scheduled_at`),
  KEY `idx_sched_device` (`device_code`, `status`),
  KEY `idx_sched_batch` (`batch_code`),
  KEY `idx_sched_target` (`target_jid`),
  KEY `idx_sched_queue` (`queue_id`),
  CONSTRAINT `fk_sched_queue` FOREIGN KEY (`queue_id`)
    REFERENCES `message_queue` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sched_user` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Setting baru untuk fitur jadwal.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `settings` (`skey`, `svalue`) VALUES
  ('SCHEDULE_GAP_MIN_SEC',       '30'),
  ('SCHEDULE_GAP_MAX_SEC',       '90'),
  ('SCHEDULE_POLL_INTERVAL_SEC', '15'),
  ('SCHEDULE_MAX_BATCH',         '500');
