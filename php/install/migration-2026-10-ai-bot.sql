-- ===========================================================================
-- Migrasi: WA BOT AI (balasan Gemini)
--
-- Yang dilakukan file ini:
--   1. Tabel baru `ai_bots` - konfigurasi AI per device (aktif/tidak, rule,
--      model, jumlah balasan).
--   2. Kolom `users.gemini_api_key` - API key milik SETIAP pengguna, bukan
--      milik device dan bukan milik sistem. Bot memakai kunci pemilik
--      device, jadi kuota Gemini dibayar oleh orang yang device-nya.
--   3. `messages.source` diberi nilai baru `'ai'`, supaya Riwayat bisa
--      membedakan balasan AI dari balasan rule manual.
--
-- Kenapa kunci disimpan per pengguna, bukan di tabel `settings`:
-- kunci adalah milik orang. Kalau disimpan global, operator yang memakai
-- device milik orang lain diam-diam memakai kuota orang itu. Kolom ini
-- tidak pernah dikirim balik ke browser - endpoint /auth/me hanya
-- melaporkan `gemini_key_set` true/false.
--
-- PERINGATAN MIGRASI (3): mengubah ENUM membuat MySQL MEMBANGUN ULANG
-- tabel `messages`. Kalau Riwayat sudah berisi ratusan ribu baris, ini
-- butuh waktu dan mengunci tabel. Jalankan saat sepi, dan BACKUP dulu:
--
--   SELECT COUNT(*) FROM messages;
--
-- phpMyAdmin > pilih database > Import > migration-2026-10-ai-bot.sql
--
-- AMAN DIULANG: setiap langkah dicek dulu ke information_schema, jadi file
-- ini bisa di-import berkali-kali tanpa gagal.
-- ===========================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1. Tabel ai_bots
--
-- Tidak perlu dijaga: CREATE TABLE IF NOT EXISTS sudah idempoten.
--
-- UNIQUE KEY pada device_id yang membuatnya bisa memakai
-- INSERT ... ON DUPLICATE KEY UPDATE, bukan SELECT-lalu-UPDATE.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_bots` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id`      INT UNSIGNED NOT NULL,
  `ai_enabled`     TINYINT(1)   NOT NULL DEFAULT 0,
  `ai_instruction` TEXT         NULL,
  `ai_model`       VARCHAR(64)  NOT NULL DEFAULT 'gemini-2.5-flash',
  `hit_count`      INT UNSIGNED NOT NULL DEFAULT 0,
  `last_used_at`   DATETIME     NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_bots_device` (`device_id`),
  CONSTRAINT `fk_ai_bots_device` FOREIGN KEY (`device_id`)
    REFERENCES `devices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. users.gemini_api_key
-- ---------------------------------------------------------------------------
SET @needs_add := (
    SELECT IF(COUNT(*) = 0, 1, 0)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'users'
       AND COLUMN_NAME  = 'gemini_api_key'
);

SET @sql := IF(@needs_add = 1,
    'ALTER TABLE `users`
       ADD COLUMN `gemini_api_key` VARCHAR(255) NULL AFTER `api_token_created_at`',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 3. messages.source += 'ai'
--
-- Hanya dijalankan kalau nilai 'ai' belum ada, supaya import ulang tidak
-- membangun ulang tabel messages untuk kedua kalinya.
--
-- Perhatikan tandanya `> 0`, bukan `= 0`. Baris yang dihitung di sini
-- adalah baris yang PERLU diubah, jadi kalau ada satu pun baris itu berarti
-- perlu diubah. Dengan `= 0` arahnya terbalik dan migrasi ini diam-diam
-- tidak melakukan apa-apa.
--
-- POLA Kutip dibungkus CHAR(39) supaya tidak ada tanda kutip literal di
-- dalam string SQL. Kalau kutipnya ditulis langsung, beberapa cara import
-- (mysql CLI, phpMyAdmin) merusak pola LIKE-nya.
-- ---------------------------------------------------------------------------
SET @needs_enum := (
    SELECT IF(COUNT(*) > 0, 1, 0)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'messages'
       AND COLUMN_NAME  = 'source'
       AND COLUMN_TYPE NOT LIKE CONCAT('%', CHAR(39), 'ai', CHAR(39), '%')
);

SET @sql := IF(@needs_enum = 1,
    'ALTER TABLE `messages`
       MODIFY COLUMN `source` ENUM(''manual'',''api'',''broadcast'',''schedule'',''bot'',''ai'',''system'')
       NOT NULL DEFAULT ''manual''',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- Verifikasi. Ketiga pemeriksaan ini harus mengembalikan 1.
--
--   SELECT COUNT(*) FROM information_schema.TABLES
--     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ai_bots';
--   SELECT COUNT(*) FROM information_schema.COLUMNS
--     WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'gemini_api_key';
--   SELECT COLUMN_TYPE FROM information_schema.COLUMNS
--     WHERE TABLE_SCHEMA = DATABASE()
--       AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'source';
-- ===========================================================================