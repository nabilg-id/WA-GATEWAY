-- ===========================================================================
-- Migrasi: TEMPLATE PESAN (tabel message_templates)
--
-- Installation yang sudah jalan tidak punya tabel ini - schema.sql hanya
-- dipakai saat install baru. Jalankan file ini SATU KALI di phpMyAdmin
-- untuk mengaktifkan fitur Template Pesan, atau cari tabel yang sudah ada
-- dan lewati (semua CREATE di bawah aman dijalankan berulang).
--
--   phpMyAdmin > pilih database > Import > migration-2026-10-templates.sql
--
-- Aman diulang: CREATE TABLE IF NOT EXISTS + INSERT IGNORE.
-- Tidak ada data yang dihapus atau diubah di sini.
-- ===========================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Template pesan.
--
-- Bentuk tabel ini sengaja datar: satu template = satu nama + satu teks.
-- Tidak ada jadwal, tidak ada device, tidak ada aturan pengiriman - template
-- cuma potongan teks yang dipakai ulang di WA Sender dan WA Schedule.
--
-- `body` boleh panjang (LONGTEXT) tapi tetap dibatasi MAX_TEXT_LEN = 4096
-- di sisi aplikasi, sama dengan batas pesan di tempat kirim. Kalau tidak
-- dibatasi, satu template bisa jadi tempat menaruh teks yang tidak akan
-- pernah bisa terkirim.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `message_templates` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(64)  NOT NULL,
  `body`        LONGTEXT     NOT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `usage_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by`  INT UNSIGNED NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  -- Nama unik agar tidak ada dua template dengan nama sama. Tanpa ini user
  -- bisa menyimpan "Promo" lima kali dan tidak tahu mana yang benar.
  UNIQUE KEY `uq_tpl_name` (`name`),
  -- Daftar di dashboard selalu difilter is_active, jadi index-nya dipakai
  -- setiap load halaman.
  KEY `idx_tpl_active` (`is_active`, `name`),
  KEY `idx_tpl_used` (`usage_count`),
  CONSTRAINT `fk_tpl_user` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Contoh template supaya halaman tidak kosong saat pertama dibuka.
--
-- INSERT IGNORE: aman dijalankan ulang. Nama unik jadi kalau user sudah
-- punya template dengan nama yang sama, baris ini dilewati - tidak menimpa
-- template user.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `message_templates` (`name`, `body`, `is_active`, `created_at`) VALUES
  ('Salam Pembuka', 'Halo kak, terima kasih sudah menghubungi kami. Ada yang bisa kami bantu?', 1, NOW()),
  ('Promo Harian',   'Halo {nama}, ada promo khusus hari ini di {produk}! Kode promo: {kode}. Berlaku sampai {tanggal} jam {jam}.', 1, NOW()),
  ('Pengingat Bayar','Halo {nama}, pengingat bahwa tagihan Anda jatuh tempo pada {tanggal}. Silakan cek di {link}.', 1, NOW());