-- ============================================================================
-- MIGRASI SATU FILE: WA-Gateway (Nov 2026) - jalankan SEKALI di hosting
--
-- Satu file ini menggantikan empat file lama (gabungan, pemilik-superadmin,
-- admin-pro, hapus-grup). Urutannya sudah benar di dalam file ini:
--   1. Skema: kolom dan indeks baru, setting ALLOW_REGISTER, batas request admin.
--   2. Data tanpa pemilik dipindah ke superadmin.
--   3. Admin lama yang masih paket bawaan lama dinaikkan ke Pro. SEKALI: ditandai
--      di settings (MIG_2026_11_ADMIN_PRO), jadi menjalankan ulang tidak mengubah
--      akun uji coba yang dibuat setelah itu.
--   4. Pesan grup lama dibackup lalu dihapus (sekali, backup tetap disimpan).
--
-- AMAN DIJALANKAN ULANG: setiap bagian dicek dulu. Instalasi baru TIDAK perlu
-- file ini: install/schema.sql sudah memuat semuanya.
--
-- Cara jalankan:
--   1. BACKUP database dulu (phpMyAdmin > Export).
--   2. phpMyAdmin > database Anda > tab SQL > tempel seluruh isi file ini > Kirim.
--   3. Cek tidak ada error merah. Setelah itu tidak perlu dijalankan lagi.
-- ============================================================================

-- ============================================================================
-- BAGIAN 1: skema (isi sama dengan migrasi gabungan sebelumnya)
-- ============================================================================

-- ============================================================================
-- MIGRASI GABUNGAN WA-Gateway (Nov 2026)
--
-- Menggabungkan:
--   1. avatar_url, gender, birth_date di users
--   2. owner_id (kuota operator per admin) di users, beserta indeks dan FK
--   3. owner_id (buku kontak per user) di contacts, kunci unik (owner_id, jid)
--   4. setting ALLOW_REGISTER
--
-- AMAN DIJALANKAN ULANG: setiap langkah dicek dulu. Yang sudah ada dilewati.
-- Instalasi baru TIDAK perlu file ini: install/schema.sql sudah memuat semuanya.
--
-- Cara jalankan: phpMyAdmin > database Anda > tab SQL, tempel isi file ini.
-- Prosedur sementara dibuat dan dihapus sendiri di akhir.
-- Urutan wajib: BACKUP dulu. Kontak diisi pemiliknya sebelum kunci unik dibuat.
-- ============================================================================

DROP PROCEDURE IF EXISTS wagw_tambah_kolom;
DROP PROCEDURE IF EXISTS wagw_tambah_indeks;
DROP PROCEDURE IF EXISTS wagw_hapus_indeks;
DROP PROCEDURE IF EXISTS wagw_tambah_fk;
DROP PROCEDURE IF EXISTS wagw_backfill_kontak;

DELIMITER $$

CREATE PROCEDURE wagw_tambah_kolom(IN tabel VARCHAR(64), IN kolom VARCHAR(64), IN definisi TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabel AND COLUMN_NAME = kolom) THEN
    SET @wagw_sql = CONCAT('ALTER TABLE `', tabel, '` ADD COLUMN `', kolom, '` ', definisi);
    PREPARE wagw_st FROM @wagw_sql;
    EXECUTE wagw_st;
    DEALLOCATE PREPARE wagw_st;
  END IF;
END$$

CREATE PROCEDURE wagw_tambah_indeks(IN tabel VARCHAR(64), IN nama VARCHAR(64), IN definisi TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabel AND INDEX_NAME = nama) THEN
    SET @wagw_sql = CONCAT('ALTER TABLE `', tabel, '` ADD ', definisi);
    PREPARE wagw_st FROM @wagw_sql;
    EXECUTE wagw_st;
    DEALLOCATE PREPARE wagw_st;
  END IF;
END$$

CREATE PROCEDURE wagw_hapus_indeks(IN tabel VARCHAR(64), IN nama VARCHAR(64))
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabel AND INDEX_NAME = nama) THEN
    SET @wagw_sql = CONCAT('ALTER TABLE `', tabel, '` DROP INDEX `', nama, '`');
    PREPARE wagw_st FROM @wagw_sql;
    EXECUTE wagw_st;
    DEALLOCATE PREPARE wagw_st;
  END IF;
END$$

CREATE PROCEDURE wagw_tambah_fk(IN tabel VARCHAR(64), IN nama VARCHAR(64), IN definisi TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabel AND CONSTRAINT_NAME = nama) THEN
    SET @wagw_sql = CONCAT('ALTER TABLE `', tabel, '` ADD CONSTRAINT `', nama, '` ', definisi);
    PREPARE wagw_st FROM @wagw_sql;
    EXECUTE wagw_st;
    DEALLOCATE PREPARE wagw_st;
  END IF;
END$$

-- Backfill kolom kontak: hanya jalan kalau device_id baru dibuat pada eksekusi ini
-- (sama dengan ContactRepo::ensureColumns). Tanpa ini, backfill di runtime tidak
-- pernah jalan karena kolom sudah ada duluan.
DELIMITER $$
CREATE PROCEDURE wagw_backfill_kontak()
BEGIN
  IF @wagw_perlu_backfill = 1 THEN
    UPDATE `contacts` c SET c.source = 'group'
     WHERE c.is_group = 0 AND c.source = 'whatsapp'
       AND NOT EXISTS (SELECT 1 FROM `messages` m WHERE m.direction = 'in' AND m.chat_jid = c.jid);
    UPDATE `contacts` c
      JOIN (SELECT chat_jid, MIN(device_id) AS d FROM `messages` WHERE direction = 'in' GROUP BY chat_jid) x ON x.chat_jid = c.jid
       SET c.device_id = x.d
     WHERE c.is_group = 0 AND c.device_id IS NULL;
  END IF;
END$$
DELIMITER ;

-- 1. Profil user: foto, jenis kelamin, tanggal lahir
CALL wagw_tambah_kolom('users', 'avatar_url', 'VARCHAR(512) NULL');
-- Kolom yang sudah ada tapi lebar lama (255) disamakan ke 512. Mengulang definisi sama aman.
ALTER TABLE `users` MODIFY `avatar_url` VARCHAR(512) NULL;
CALL wagw_tambah_kolom('users', 'gender', "ENUM('L','P') NULL");
CALL wagw_tambah_kolom('users', 'birth_date', 'DATE NULL');

-- 2. Kuota operator per admin: admin pembuat operator
CALL wagw_tambah_kolom('users', 'owner_id', 'INT UNSIGNED NULL');
CALL wagw_tambah_indeks('users', 'idx_users_owner', 'KEY `idx_users_owner` (`owner_id`)');
CALL wagw_tambah_fk('users', 'fk_users_owner',
  'FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL');

-- 3a. Kolom kontak yang dulu hanya dibuat saat runtime (ContactRepo::ensureColumns).
--     Harus ada sebelum langkah 3 karena langkah itu membaca contacts.device_id.
--     Flag backfill dihitung dulu: backfill hanya jalan kalau device_id baru dibuat.
SET @wagw_perlu_backfill = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contacts' AND COLUMN_NAME = 'device_id');
CALL wagw_tambah_kolom('contacts', 'is_group', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL wagw_tambah_kolom('contacts', 'source', "VARCHAR(16) NOT NULL DEFAULT 'whatsapp' AFTER `is_group`");
CALL wagw_tambah_kolom('contacts', 'category', 'VARCHAR(32) NULL AFTER `source`');
CALL wagw_tambah_kolom('contacts', 'device_id', 'INT UNSIGNED NULL AFTER `category`');

-- 3. Buku kontak per user. 0 = tanpa pemilik (bukan NULL: NULL berganda di kunci unik).
CALL wagw_tambah_kolom('contacts', 'owner_id', 'INT UNSIGNED NOT NULL DEFAULT 0');

-- Isi pemilik kontak dari device (aman diulang: hanya yang masih 0).
UPDATE `contacts` c
  JOIN `devices` d ON d.id = c.device_id
   SET c.owner_id = COALESCE(d.created_by, 0)
 WHERE c.owner_id = 0 AND c.device_id IS NOT NULL;

-- Kunci jid saja diganti (owner_id, jid). Pengisian di atas harus sudah jalan.
CALL wagw_hapus_indeks('contacts', 'uq_contacts_jid');
CALL wagw_tambah_indeks('contacts', 'uq_contacts_owner_jid', 'UNIQUE KEY `uq_contacts_owner_jid` (`owner_id`, `jid`)');
CALL wagw_tambah_indeks('contacts', 'idx_contacts_owner', 'KEY `idx_contacts_owner` (`owner_id`)');

-- 4. Setting pendaftaran akun (bawaan terbuka)
INSERT IGNORE INTO `settings` (`skey`, `svalue`) VALUES ('ALLOW_REGISTER', '1');

-- 5. Paket langganan per user. Auth::user() membaca kolom ini di SETIAP request,
--    termasuk login: tanpa kolom ini login gagal dengan error SQL.
CALL wagw_tambah_kolom('users', 'subscription_tier', "ENUM('demo','pro','lifetime') NOT NULL DEFAULT 'demo'");
CALL wagw_tambah_kolom('users', 'subscription_until', 'DATETIME NULL');
CALL wagw_tambah_kolom('users', 'subscription_max_devices', 'INT UNSIGNED NOT NULL DEFAULT 1');
CALL wagw_tambah_kolom('users', 'subscription_max_users', 'INT UNSIGNED NOT NULL DEFAULT 1');

-- 6. Role superadmin. Mengulang MODIFY dengan definisi yang sama tidak mengubah apa pun.
ALTER TABLE `users` MODIFY `role` ENUM('superadmin','admin','operator') NOT NULL DEFAULT 'admin';

-- 7. Perintah antrean baru untuk cadangan sesi WhatsApp
ALTER TABLE `command_queue` MODIFY `command` ENUM('create_session','delete_session','restart_session',
  'rename_session','send_message','refresh_qr','backup_session','restore_session') NOT NULL;

-- 8. Tabel Pengaturan Server VPS (failover)
CREATE TABLE IF NOT EXISTS `servers` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(64)  NOT NULL,
  `host`        VARCHAR(128) NOT NULL,
  `port`        INT UNSIGNED NOT NULL DEFAULT 3000,
  `status`      ENUM('active','maintenance','standby','offline') NOT NULL DEFAULT 'standby',
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 0,
  `notes`       TEXT         NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_srv_name` (`name`),
  KEY `idx_srv_active` (`is_active`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `servers` (`name`, `host`, `port`, `status`, `is_active`, `notes`, `created_at`) VALUES
  ('R1 - Server Utama', 'localhost', 3000, 'active', 1, 'Server VPS Node.js utama', NOW()),
  ('R2 - Server Cadangan', '127.0.0.1', 3001, 'standby', 0, 'Server VPS Node.js cadangan / failover', NOW());

-- 9. Arsip cadangan sesi WhatsApp
CREATE TABLE IF NOT EXISTS `session_backups` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `device_code`  VARCHAR(64)  NOT NULL,
  `filename`     VARCHAR(255) NOT NULL,
  `file_count`   INT UNSIGNED NOT NULL DEFAULT 0,
  `bundle_data`  LONGTEXT     NOT NULL,
  `created_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME     NOT NULL,
  INDEX (`device_code`),
  INDEX (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Nama usaha milik admin (owner bisnis). Operator menampilkan nama pemiliknya.
CALL wagw_tambah_kolom('users', 'business_name', 'VARCHAR(128) NULL');

-- 11. Batas bawaan akun baru: device 3, karyawan 5. Admin yang didelegasikan
--     superadmin langsung dibuat Pro dengan nilai ini (lihat Auth::paketAwal).
--     Hanya default untuk baris baru: nilai akun yang sudah ada tidak diubah.
ALTER TABLE `users` MODIFY `subscription_max_devices` INT UNSIGNED NOT NULL DEFAULT 3;
ALTER TABLE `users` MODIFY `subscription_max_users` INT UNSIGNED NOT NULL DEFAULT 5;

-- 12. Backfill kolom kontak (kolomnya sudah ditambahkan di langkah 3a di atas).
--     Hanya jalan kalau device_id baru dibuat pada eksekusi ini.
CALL wagw_backfill_kontak();

-- Bersihkan prosedur sementara
DROP PROCEDURE IF EXISTS wagw_backfill_kontak;
DROP PROCEDURE IF EXISTS wagw_tambah_kolom;
DROP PROCEDURE IF EXISTS wagw_tambah_indeks;
DROP PROCEDURE IF EXISTS wagw_hapus_indeks;
DROP PROCEDURE IF EXISTS wagw_tambah_fk;

-- Batas request admin per menit: 60 terlalu rendah untuk dashboard yang polling. Hanya baris yang masih default (60) yang diubah.
UPDATE settings SET svalue = '240' WHERE skey = 'ADMIN_RATE_LIMIT' AND svalue = '60';

-- ============================================================================
-- BAGIAN 1B: devices.id bisa dipindah (ON UPDATE CASCADE untuk messages dan auto_replies)
-- Tanpa ini, pindah ID device di dashboard gagal dengan error 1451.
-- Idempotent: setiap FK hanya diubah kalau belum CASCADE.
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1. Auto replies -> devices
--
-- `ON DELETE CASCADE` yang sudah ada tidak diubah; yang ditambah hanya
-- `ON UPDATE CASCADE`. Kalau device dihapus permanen, aturan balasannya
-- tetap ikut terhapus seperti sebelumnya.
-- ---------------------------------------------------------------------------
SET @needs_change := (
    SELECT IF(COUNT(*) = 0, 1, 0)
      FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND CONSTRAINT_NAME   = 'fk_replies_device'
       AND UPDATE_RULE      = 'CASCADE'
);

SET @sql := IF(@needs_change = 1,
    'ALTER TABLE `auto_replies` DROP FOREIGN KEY `fk_replies_device`',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@needs_change = 1,
    'ALTER TABLE `auto_replies`
       ADD CONSTRAINT `fk_replies_device` FOREIGN KEY (`device_id`)
       REFERENCES `devices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- 2. Messages -> devices
--
-- `ON DELETE SET NULL` dipertahankan: riwayat pesan tidak boleh ikut hilang
-- hanya karena device dihapus.
-- ---------------------------------------------------------------------------
SET @needs_change := (
    SELECT IF(COUNT(*) = 0, 1, 0)
      FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND CONSTRAINT_NAME   = 'fk_msg_device'
       AND UPDATE_RULE      = 'CASCADE'
);

SET @sql := IF(@needs_change = 1,
    'ALTER TABLE `messages` DROP FOREIGN KEY `fk_msg_device`',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@needs_change = 1,
    'ALTER TABLE `messages`
       ADD CONSTRAINT `fk_msg_device` FOREIGN KEY (`device_id`)
       REFERENCES `devices` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- Verifikasi: dua baris di bawah harus menunjukkan UPDATE_RULE = CASCADE.
-- Kalau masih RESTRICT, pemindah id akan ditolak MySQL.
--
--   SELECT CONSTRAINT_NAME, UPDATE_RULE, DELETE_RULE
--     FROM information_schema.REFERENTIAL_CONSTRAINTS
--    WHERE CONSTRAINT_SCHEMA = DATABASE()
--      AND REFERENCED_TABLE_NAME = 'devices';
-- ===========================================================================

-- ============================================================================
-- BAGIAN 2: data tanpa pemilik dipindah ke Super Admin
-- Latar belakang: data lama (akun sebelum fitur pemilik) punya created_by / owner_id
-- kosong. Sekarang data tanpa pemilik hanya milik Super Admin.
-- Superadmin yang dipakai: yang id-nya paling kecil. Kalau belum ada, tidak ada yang diubah.
-- ============================================================================

SET @wagw_sa := (SELECT id FROM `users` WHERE `role` = 'superadmin' ORDER BY id LIMIT 1);

SET @wagw_kolom_ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'created_by');
SET @wagw_sql := IF(@wagw_kolom_ada = 0, 'ALTER TABLE `devices` ADD COLUMN `created_by` INT UNSIGNED NULL', 'SELECT 1');
PREPARE wagw_st FROM @wagw_sql; EXECUTE wagw_st; DEALLOCATE PREPARE wagw_st;
UPDATE `devices`             SET `created_by` = @wagw_sa WHERE `created_by` IS NULL AND @wagw_sa IS NOT NULL;
SET @wagw_kolom_ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'message_queue' AND COLUMN_NAME = 'created_by');
SET @wagw_sql := IF(@wagw_kolom_ada = 0, 'ALTER TABLE `message_queue` ADD COLUMN `created_by` INT UNSIGNED NULL', 'SELECT 1');
PREPARE wagw_st FROM @wagw_sql; EXECUTE wagw_st; DEALLOCATE PREPARE wagw_st;
UPDATE `message_queue`       SET `created_by` = @wagw_sa WHERE `created_by` IS NULL AND @wagw_sa IS NOT NULL;
SET @wagw_kolom_ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'scheduled_messages' AND COLUMN_NAME = 'created_by');
SET @wagw_sql := IF(@wagw_kolom_ada = 0, 'ALTER TABLE `scheduled_messages` ADD COLUMN `created_by` INT UNSIGNED NULL', 'SELECT 1');
PREPARE wagw_st FROM @wagw_sql; EXECUTE wagw_st; DEALLOCATE PREPARE wagw_st;
UPDATE `scheduled_messages`  SET `created_by` = @wagw_sa WHERE `created_by` IS NULL AND @wagw_sa IS NOT NULL;
SET @wagw_kolom_ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'broadcast_campaigns' AND COLUMN_NAME = 'created_by');
SET @wagw_sql := IF(@wagw_kolom_ada = 0, 'ALTER TABLE `broadcast_campaigns` ADD COLUMN `created_by` INT UNSIGNED NULL', 'SELECT 1');
PREPARE wagw_st FROM @wagw_sql; EXECUTE wagw_st; DEALLOCATE PREPARE wagw_st;
UPDATE `broadcast_campaigns` SET `created_by` = @wagw_sa WHERE `created_by` IS NULL AND @wagw_sa IS NOT NULL;
SET @wagw_kolom_ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'session_backups' AND COLUMN_NAME = 'created_by');
SET @wagw_sql := IF(@wagw_kolom_ada = 0, 'ALTER TABLE `session_backups` ADD COLUMN `created_by` INT UNSIGNED NULL', 'SELECT 1');
PREPARE wagw_st FROM @wagw_sql; EXECUTE wagw_st; DEALLOCATE PREPARE wagw_st;
UPDATE `session_backups`     SET `created_by` = @wagw_sa WHERE `created_by` IS NULL AND @wagw_sa IS NOT NULL;
SET @wagw_kolom_ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'message_templates' AND COLUMN_NAME = 'created_by');
SET @wagw_sql := IF(@wagw_kolom_ada = 0, 'ALTER TABLE `message_templates` ADD COLUMN `created_by` INT UNSIGNED NULL', 'SELECT 1');
PREPARE wagw_st FROM @wagw_sql; EXECUTE wagw_st; DEALLOCATE PREPARE wagw_st;
UPDATE `message_templates`   SET `created_by` = @wagw_sa WHERE `created_by` IS NULL AND @wagw_sa IS NOT NULL;

-- Kontak: UPDATE IGNORE melewati baris yang akan bentrok dengan kontak superadmin
-- yang nomornya sama. Sisa yang bentrok tetap tanpa pemilik.
UPDATE IGNORE `contacts` SET `owner_id` = @wagw_sa WHERE `owner_id` = 0 AND @wagw_sa IS NOT NULL;


-- ============================================================================
-- BAGIAN 3: admin lama dinaikkan ke Pro (SEKALI)
-- Hanya admin yang masih nilai bawaan lama (demo, 1, 1). Ditandai di settings,
-- jadi tidak pernah jalan dua kali: pendaftar uji coba yang baru tidak ikut naik.
-- ============================================================================

SET @wagw_pro_perlu := (SELECT COUNT(*) FROM `settings` WHERE `skey` = 'MIG_2026_11_ADMIN_PRO') = 0;

UPDATE `users`
   SET `subscription_tier` = 'pro',
       `subscription_max_devices` = 3,
       `subscription_max_users` = 5
 WHERE @wagw_pro_perlu = 1
   AND `role` = 'admin'
   AND `subscription_tier` = 'demo'
   AND `subscription_max_devices` = 1
   AND `subscription_max_users` = 1;

INSERT IGNORE INTO `settings` (`skey`, `svalue`) VALUES ('MIG_2026_11_ADMIN_PRO', '1');


-- ============================================================================
-- BAGIAN 4: pesan grup lama dibackup lalu dihapus (SEKALI)
-- Backup disimpan di messages_backup_grup_2026_11 dan tidak dihapus skrip ini.
-- Aman dijalankan ulang: backup hanya menyalin id yang belum ada.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `messages_backup_grup_2026_11` LIKE `messages`;

INSERT IGNORE INTO `messages_backup_grup_2026_11`
SELECT * FROM `messages` WHERE `chat_jid` LIKE '%@g.us';

DELETE FROM `messages` WHERE `chat_jid` LIKE '%@g.us';
