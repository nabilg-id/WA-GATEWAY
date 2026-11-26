-- ===========================================================================
-- Migrasi: devices.id BISA DIPINDAH (ON UPDATE CASCADE)
--
-- Latar: `devices.id` dulu hanya AUTO_INCREMENT. Saat pindah ke program baru,
-- nomor itu dibuat ulang dan berbeda, padahal owner ingin id lama ikut
-- terbawa (session WhatsApp, riwayat, aturan balasan tetap menempel).
--
-- MASALAH: `messages.device_id` dan `auto_replies.device_id` menunjuk
-- `devices.id` dengan aturan default `ON UPDATE RESTRICT`. Artinya
-- `UPDATE devices SET id = 20` DITOLAK MySQL selama FK masih RESTRICT, dan
-- endpoint pemindah id akan selalu gagal dengan error 1451.
--
-- Yang dilakukan file ini:
--   1. Dua FK diubah jadi `ON UPDATE CASCADE`, jadi saat `devices.id`
--      berubah, semua baris messages/auto_replies yang menunjuknya ikut
--      ditulis otomatis oleh MySQL - bukan oleh PHP.
--   2. `AUTO_INCREMENT` SENGAJA dibiarkan. Device baru tetap bisa dibuat
--      tanpa mengisi id, dan id yang diisi manual tetap boleh lebih kecil
--      dari counter; yang penting tidak bentrok.
--
--   phpMyAdmin > pilih database > Import > migration-2026-10-device-id.sql
--
-- AMAN DIULANG: setiap ALTER hanya dijalankan kalau FK-nya belum CASCADE,
-- jadi file ini bisa di-import berkali-kali tanpa gagal.
--
-- Sebelum menjalankan: BACKUP database. Migrasi ini hanya mengubah metadata
-- foreign key - tidak ada data yang dihapus atau diedit - tapi tetap
-- buat salinan sebelum menyentuh database produksi.
-- ===========================================================================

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