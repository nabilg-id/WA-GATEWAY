-- ===========================================================================
-- WA-Gateway Control Plane - MySQL schema
--
-- Target   : MySQL 5.7 / MariaDB 10.2+  (XAMPP MariaDB 10.4 tested as proxy)
-- Charset  : utf8mb4 / utf8mb4_unicode_ci
-- Import   : phpMyAdmin > select database > Import
--
-- CATATAN PENTING
--  1. Tidak ada kolom tipe JSON. MySQL 5.6/5.7 tidak mendukungnya,
--     jadi payload/result/meta disimpan sebagai LONGTEXT berisi JSON string.
--  2. Semua kolom yang di-index punya panjang <= 191 char (aman untuk
--     index key length MySQL 5.7 utf8mb4).
--  3..messages TIDAK memakai ON DELETE CASCADE dari devices.
--     Riwayat harus tetap ada walau device dihapus (soft delete).
-- ===========================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- 1. users - akun login dashboard (untuk sekarang: admin semua)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`             VARCHAR(64)  NOT NULL,
  `password_hash`        VARCHAR(255) NOT NULL,
  `full_name`            VARCHAR(128) NULL,
  `phone`                VARCHAR(32)  NULL,
  `gender`               ENUM('L','P') NULL,
  `birth_date`           DATE         NULL,
  -- Foto profil (URL publik di uploads/). Dipakai Auth::user() dan profil.
  `avatar_url`           VARCHAR(512) NULL,
  -- Nama usaha milik admin (owner bisnis). Operator menampilkan nama usaha pemiliknya.
  `business_name`        VARCHAR(128) NULL,
  -- Admin yang membuat operator ini. Kuota staf dihitung per admin dari kolom
  -- ini. NULL = akun lama atau pendaftaran publik, tidak dihitung untuk siapa pun.
  `owner_id`             INT UNSIGNED NULL,
  -- Login Google: email dan google_id. Dulu ditambahkan lewat ALTER saat
  -- runtime (lib/google_auth.php ensureSchema), jadi instalasi baru tidak
  -- punya kolom ini sampai fitur Google dipakai.
  `email`                VARCHAR(128) NULL,
  `google_id`            VARCHAR(64)  NULL,
  `role`                 ENUM('superadmin','admin','operator') NOT NULL DEFAULT 'admin',
  `subscription_tier`    ENUM('demo','pro','lifetime') NOT NULL DEFAULT 'demo',
  `subscription_until`   DATETIME     NULL,
  `subscription_max_devices` INT UNSIGNED NOT NULL DEFAULT 3,
  `subscription_max_users`   INT UNSIGNED NOT NULL DEFAULT 5,
  -- Token 64 hex dipakai Node.js (VPS) untuk memanggil /api/v1/gateway/*
  `api_token`            CHAR(64)     NULL,
  `api_token_created_at` DATETIME     NULL,
  `terms_accepted_at`    DATETIME     NULL,
  `terms_version`        VARCHAR(64)  NULL,

  -- API key Gemini milik pengguna ini. Bot memakai kunci pemilik
  -- device, jadi kuota dibayar oleh orang yang device-nya - bukan
  -- global. Tidak pernah dikirim balik ke browser.

  `gemini_api_key`    VARCHAR(255) NULL,
  `status`               ENUM('active','disabled') NOT NULL DEFAULT 'active',
  `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`         DATETIME     NULL,
  `last_login_at`        DATETIME     NULL,
  `last_login_ip`        VARCHAR(45)  NULL,
  `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_phone` (`phone`),
  UNIQUE KEY `uq_users_api_token` (`api_token`),
  UNIQUE KEY `uq_users_google_id` (`google_id`),
  KEY `idx_users_email` (`email`),
  KEY `idx_users_owner` (`owner_id`),
  CONSTRAINT `fk_users_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. devices - daftar akun WhatsApp yang di-pair
--    device_code = identifier stabil (contoh: device_1775495630972)
--    phone_number = kolom opsional, diisi manual dari dashboard
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `devices` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_code`   VARCHAR(64)  NOT NULL,
  `name`          VARCHAR(128) NOT NULL,
  `phone_number`  VARCHAR(24)  NULL,
  `status`        ENUM('initializing','waiting_scan','connecting','connected',
                       'reconnecting','disconnected','offline','failed')
                  NOT NULL DEFAULT 'initializing',
  `gateway_status_note` VARCHAR(255) NULL,
  `notes`         TEXT          NULL,
  -- QR hasil push dari Node, hanya dipakai sementara sebelum di-scan
  `qr_data_url`   LONGTEXT      NULL,
  `qr_updated_at` DATETIME      NULL,
  -- Dipakai dashboard untuk menandai device offline tanpa perlu PHP
  -- memanggil VPS: sekarang > N detik = offline.
  `last_seen_at`  DATETIME      NULL,
  `created_by`    INT UNSIGNED  NULL,
  `deleted_at`    DATETIME      NULL,
  `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_devices_code` (`device_code`),
  KEY `idx_devices_status` (`status`),
  KEY `idx_devices_deleted` (`deleted_at`),
  CONSTRAINT `fk_devices_user` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. auto_replies - rule bot keyword (cermin reply.json yang lama)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auto_replies` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id`   INT UNSIGNED NOT NULL,
  `keyword`     VARCHAR(191) NOT NULL,
  `reply_text`  TEXT         NOT NULL,
  `match_type`  ENUM('exact','contains') NOT NULL DEFAULT 'exact',
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `time_start`  TIME         NOT NULL DEFAULT '00:00:00',
  `time_end`    TIME         NOT NULL DEFAULT '23:59:00',
  `priority`    SMALLINT     NOT NULL DEFAULT 100,
  `sort_order`  SMALLINT     NOT NULL DEFAULT 0,
  `hit_count`   INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_replies_device_active` (`device_id`, `is_active`),
  KEY `idx_replies_priority` (`priority`, `sort_order`),
CONSTRAINT `fk_replies_device` FOREIGN KEY (`device_id`)
    REFERENCES `devices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. messages - riwayat pesan (in/out)
--
--    sender_jid adalah sumber kebenaran. WhatsApp sekarang sering mengirim
--    @lid (contoh 67920679931907@lid) yang BUKAN nomor telepon, jadi
--    sender_phone nullable dan hanya diisi kalau mapping tersedia.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `messages` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id`        INT UNSIGNED NULL,
  `direction`        ENUM('in','out') NOT NULL,
  `sender_jid`       VARCHAR(128) NOT NULL,
  `chat_jid`         VARCHAR(128) NOT NULL,
  `sender_phone`     VARCHAR(24)  NULL,
  `sender_name`      VARCHAR(191) NULL,
  `text`             LONGTEXT     NULL,
  `message_type`     VARCHAR(24)  NOT NULL DEFAULT 'text',
  `is_reply`         TINYINT(1)   NOT NULL DEFAULT 0,
  `matched_reply_id` INT UNSIGNED NULL,
  `source`           ENUM('manual','api','broadcast','schedule','bot','ai','system')
                     NOT NULL DEFAULT 'manual',
  `status`           ENUM('queued','sent','delivered','read','failed','received')
                     NOT NULL DEFAULT 'sent',
  `error`            VARCHAR(255) NULL,
  `wa_message_id`    VARCHAR(128) NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_msg_device_time` (`device_id`, `created_at`),
  KEY `idx_msg_chat_time` (`chat_jid`, `created_at`),
  KEY `idx_msg_time` (`created_at`),
  KEY `idx_msg_source_status` (`source`, `status`),
  KEY `idx_msg_sender` (`sender_jid`),
  KEY `idx_msg_wa_id` (`wa_message_id`),
CONSTRAINT `fk_msg_device` FOREIGN KEY (`device_id`)
    REFERENCES `devices` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_msg_reply` FOREIGN KEY (`matched_reply_id`)
    REFERENCES `auto_replies` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. contacts - kontak hasil interaksi (auto-upsert dari messages)
-- ---------------------------------------------------------------------------
-- ---------------------------------------------------------------------------
-- 5. ai_bots - konfigurasi WA BOT AI per device
--
--    Sengaja tabel terpisah dari auto_replies: rule manual dicocokkan
--    dengan keyword, sedangkan ai_instruction dipakai utuh sebagai system
--    prompt. Dua jalur jawaban yang berbeda, dan matchRule() yang sekarang
--    tidak boleh jadi bercabang gara-gara AI.
--
--    UNIQUE KEY pada device_id yang membuat Repository bisa memakai
--    INSERT ... ON DUPLICATE KEY UPDATE, bukan baca-lalu-tulis yang balapan.
--
--    Tidak ada baris = AI mati untuk device itu. Operator mengisi baris
--    ini dari halaman WA Bot.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `ai_bots` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id`      INT UNSIGNED NOT NULL,
  `ai_enabled`     TINYINT(1)   NOT NULL DEFAULT 0,
  `ai_instruction` TEXT         NULL,
  `ai_model`       VARCHAR(64)  NOT NULL DEFAULT 'gemini-3.5-flash-lite',
  `hit_count`      INT UNSIGNED NOT NULL DEFAULT 0,
  `last_used_at`   DATETIME     NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_bots_device` (`device_id`),
  CONSTRAINT `fk_ai_bots_device` FOREIGN KEY (`device_id`)
    REFERENCES `devices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rule AI: banyak per device. AiRuleRepo menggabungkan yang aktif ke
-- ai_bots.ai_instruction, jadi gateway tetap membaca dari ai_bots.
CREATE TABLE IF NOT EXISTS `ai_rules` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id`   INT UNSIGNED NOT NULL,
  `instruction` TEXT         NOT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ai_rules_device` (`device_id`, `is_active`),
  CONSTRAINT `fk_ai_rules_device` FOREIGN KEY (`device_id`)
    REFERENCES `devices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contacts` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jid`             VARCHAR(128) NOT NULL,
  `phone_number`    VARCHAR(24)  NULL,
  `display_name`    VARCHAR(191) NULL,
  `is_blacklisted`  TINYINT(1)   NOT NULL DEFAULT 0,
  `is_group`        TINYINT(1)   NOT NULL DEFAULT 0,
  -- manual = Contact Management, blast = Blast & Schedule, whatsapp = chat langsung
  -- ke device, group = peserta grup yang tidak pernah chat langsung (tersembunyi)
  `source`          VARCHAR(16)  NOT NULL DEFAULT 'whatsapp',
  -- pelanggan | prospek | reseller | supplier | lainnya (ContactRepo::CATEGORIES)
  `category`        VARCHAR(32)  NULL,
  -- device yang dichat langsung (pesan masuk) / dipakai blast. NULL = manual
  `device_id`       INT UNSIGNED NULL,
  -- Pemilik kontak: user yang buku kontaknya ini. Nomor yang sama boleh ada di
  -- buku kontak user lain. Kontak dari device = pemilik device; manual = pembuatnya.
  -- 0 = tanpa pemilik (akun lama). Bukan NULL: MySQL membiarkan NULL berganda di
  -- kunci unik, jadi NULL akan menggandakan kontak.
  `owner_id`        INT UNSIGNED NOT NULL DEFAULT 0,
  `last_message_at` DATETIME     NULL,
  `message_count`   INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contacts_owner_jid` (`owner_id`, `jid`),
  KEY `idx_contacts_owner` (`owner_id`),
  KEY `idx_contacts_phone` (`phone_number`),
  KEY `idx_contacts_lastmsg` (`last_message_at`),
  KEY `idx_contacts_blacklist` (`is_blacklisted`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6. command_queue - PHP menulis, Node.js yang MENARIK (poll).
--
--    Arah bridge: Node (VPS) -> api.php (hosting) via HTTPS outbound.
--    PHP tidak pernah memanggil VPS, jadi tidak masalah shared hosting
--    yang memblokir outbound ke IP/port non-standar.
--
--    Index (status, priority, created_at) adalah hot path query Node.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `command_queue` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_code`  VARCHAR(64)  NOT NULL,
  `command`      ENUM('create_session','delete_session','restart_session',
                      'rename_session','send_message','refresh_qr',
                      'backup_session','restore_session')
                NOT NULL,
  -- JSON string: {"phone_number":"628xxx","name":"Toko Saya","to":"628xxx","text":"..."}
  `payload`      LONGTEXT     NOT NULL,
  `status`       ENUM('pending','processing','done','failed')
                NOT NULL DEFAULT 'pending',
  `priority`     TINYINT      NOT NULL DEFAULT 100,
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error`   VARCHAR(255) NULL,
  -- JSON string hasil pemrosesan Node
  `result`       LONGTEXT     NULL,
  `created_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- Dipakai untuk reclaim command yatim kalau Node restart saat memproses
  `claimed_at`   DATETIME     NULL,
  `processed_at` DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cmd_poll` (`status`, `priority`, `created_at`),
  KEY `idx_cmd_device` (`device_code`, `status`),
  CONSTRAINT `fk_cmd_user` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 7. message_queue - antrean kirim PERSISTEN di MySQL.
--
--    Sengaja tidak pakai p-queue in-memory: kalau Node restart, antrean
--    in-memory hilang dan respons {status:"queued"} jadi bohong.
--    Index (status, next_attempt_at) adalah hot path worker.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `message_queue` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_code`      VARCHAR(64)  NOT NULL,
  `target_jid`       VARCHAR(128) NOT NULL,
  `target_phone`     VARCHAR(24)  NULL,
  `text`             LONGTEXT     NOT NULL,
  `message_type`     VARCHAR(24)  NOT NULL DEFAULT 'text',
  `source`           ENUM('manual','api','broadcast','schedule','bot')
                     NOT NULL DEFAULT 'manual',
  `status`           ENUM('pending','processing','sent','failed','cancelled')
                     NOT NULL DEFAULT 'pending',
  `priority`         TINYINT      NOT NULL DEFAULT 100,
  `attempts`         TINYINT UNSIGNED NOT NULL DEFAULT 0,
  -- Dipakai worker untuk rate limit: jangan ambil sebelum jam ini
  `next_attempt_at`  DATETIME     NULL,
  `claimed_at`       DATETIME     NULL,
  `error`            VARCHAR(255) NULL,
  `wa_message_id`    VARCHAR(128) NULL,
  -- Relasi ke messages setelah berhasil dikirim (untuk riwayat)
  `message_id`       BIGINT UNSIGNED NULL,
  `created_by`       INT UNSIGNED NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at`          DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mq_poll` (`status`, `next_attempt_at`),
  KEY `idx_mq_device_status` (`device_code`, `status`),
  KEY `idx_mq_target` (`target_jid`),
  KEY `idx_mq_message` (`message_id`),
  CONSTRAINT `fk_mq_message` FOREIGN KEY (`message_id`)
    REFERENCES `messages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mq_user` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 8. scheduled_messages - WA SCHEDULE: pesan yang dijadwalkan (IMPORT XLS).
--
--    Satu baris = satu pesan untuk SATU nomor pada SATU waktu.
--
--    Lifecycle status:
--      pending   : menunggu waktunya tiba (yang dilihat user di dashboard)
--      queued    : sudah masuk message_queue, menunggu worker Node.js
--      sent      : worker melaporkan sukses
--      failed    : worker sudah habis percobaan / device tidak pernah online
--      cancelled : dibatalkan user dari dashboard
--
--    JANGAN simpan jadwal sebagai row message_queue di awal: jadwal yang
--    masih 3 hari lagi akan ikut terambil worker kalau next_attempt_at
--    tidak dijaga. Dan kalau worker yang menjadwalkan (semua di RAM),
--    jadwal hilang saat Node restart - padahal user sudah menunggu 3 hari.
--
--    Index (status, scheduled_at) adalah hot path: dispatcher Node.js
--    mengambil semua baris yang sudah waktunya tiba.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `scheduled_messages` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_code`    VARCHAR(64)  NOT NULL,
  `target_phone`   VARCHAR(24)  NULL,
  `target_jid`     VARCHAR(128) NOT NULL,
  `text`           LONGTEXT     NOT NULL,
  `scheduled_at`   DATETIME     NOT NULL,
  -- Jarak antar pesan (detik) yang dipakai gateway saat memindahkan
  -- baris ini ke message_queue. Disimpan per baris supaya satu import
  -- bisa punya pola kirim sendiri tanpa mengubah setting global.
  `delay_min_sec`  SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `delay_max_sec`  SMALLINT UNSIGNED NOT NULL DEFAULT 90,
  `status`         ENUM('pending','queued','sent','failed','cancelled')
                   NOT NULL DEFAULT 'pending',
  -- Row message_queue tujuan, diisi saat status jadi 'queued'
  `queue_id`       BIGINT UNSIGNED NULL,
  -- Pengelompokan satu kali import, jadi satu klik "Batal" bisa
  -- membatalkan semua pesan dari file XLS itu.
  `batch_code`     VARCHAR(32)  NULL,
  -- Nomor baris di file import (1 = baris data pertama, tanpa header).
  -- Penting: kalau import ditolak, user diberi tahu "baris 17" -
  -- bukan "item ke-3" yang mustahil dicari di Excel.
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
-- 9. api_rate_limit - rate limiter berbasis MySQL (pengganti Redis).
--
--    Repo acuan Pramtoxz/wa-gateway pakai Redis; di VPS 1 GB kita
--    tidak menambah ~50-100 MB RAM untuk fitur yang cukup butuh counter.
--    Trade-off: 1 write per request (bukan in-memory).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `api_rate_limit` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bucket_key`   VARCHAR(191) NOT NULL,
  `window_start` DATETIME     NOT NULL,
  `count`        INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rl_bucket` (`bucket_key`),
  KEY `idx_rl_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 10. settings - key/value. Semua parameter anti-ban ada di sini dan
--    bisa diubah lewat /api/v1/settings tanpa menyentuh kode.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `skey`      VARCHAR(64)  NOT NULL,
  `svalue`    LONGTEXT     NULL,
  `updated_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 11. audit_logs - jejak setiap aksi mutating
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NULL,
  `action`     VARCHAR(64)  NOT NULL,
  `entity`     VARCHAR(64)  NULL,
  `entity_id`  VARCHAR(64)  NULL,
  `ip_address` VARCHAR(45)  NULL,
  `user_agent` VARCHAR(255) NULL,
  -- JSON string
  `meta`       LONGTEXT     NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_time` (`created_at`),
  KEY `idx_audit_entity` (`entity`, `entity_id`),
  KEY `idx_audit_user` (`user_id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Blast & Schedule: kampanye dan penerimanya. Kode yang sama juga membuatnya
-- saat runtime (lib/blast_migration.php), jadi harus ada di instalasi baru.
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
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bc_status` (`status`),
  KEY `idx_bc_device` (`device_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- Seed settings default. Aman dijalankan berulang (INSERT IGNORE).
-- Nilai anti-ban mengikuti acuan repo Pramtoxz/wa-gateway v4.3.2
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `settings` (`skey`, `svalue`) VALUES
  -- Pendaftaran akun baru (form daftar publik). Bawaan terbuka; hanya
  -- admin yang bisa menutupnya lewat Pengaturan > Operasional.
  ('ALLOW_REGISTER',           '1'),
  ('MESSAGE_DELAY_MIN',         '3000'),
  ('MESSAGE_DELAY_MAX',         '7000'),
  ('MAX_MESSAGES_PER_MINUTE',   '20'),
  ('MAX_MESSAGES_PER_HOUR',     '500'),
  ('MAX_PER_RECIPIENT_HOUR',    '10'),
  ('MAX_RETRY_ATTEMPTS',        '3'),
  ('ADMIN_RATE_LIMIT',          '240'),
  ('GATEWAY_RATE_LIMIT',        '120'),
  ('POLL_INTERVAL_SEC',         '3'),
  ('CLAIM_TIMEOUT_SEC',         '60'),
  -- Umur maksimum pesan yang boleh menunggu device online (6 jam).
  -- Setelah itu pesan di-failed, bukan ditunda selamanya.
  ('QUEUE_MAX_WAIT_OFFLINE_SEC', '21600'),
  ('RETENTION_DAYS',            '0'),
  ('TIMEZONE',                  'Asia/Jakarta'),
  ('GATEWAY_BASE_URL',          ''),
  ('NODE_API_TOKEN',            ''),
  ('OFFLINE_AFTER_SEC',         '60'),
  -- WA SCHEDULE: jarak antar pesan (detik) untuk pesan terjadwal.
  -- Dipakai kalau form import tidak diisi.
  ('SCHEDULE_GAP_MIN_SEC',       '30'),
  ('SCHEDULE_GAP_MAX_SEC',       '90'),
  -- KETIK-MANUSIA: indikator "sedang mengetik" + jeda sebelum kirim.
  --
  -- Yang benar-benar menurunkan risiko ban adalah JEDA SEBELUM KIRIM.
  -- Balasan yang tiba dalam ~80 milidetik adalah sinyal bot paling keras
  -- yang ada, dan jeda antar pesan di worker tidak menolong di sini.
  -- Indikator composing sendiri hanya dilihat lawan bicara di layarnya.
  --
  -- Reaksi = waktu baca pesan lalu memutuskan membalas.
  -- Ketik  = durasi "sedang mengetik", mengikuti panjang balasan
  --          (ms per karakter), dijepit antara MIN dan MAX.
  -- MAX 25 detik karena WhatsApp menghapus indikator sekitar itu - lewat
  -- dari situ jeda panjangnya terlihat tanpa alasan yang terlihat.
  ('HUMAN_TYPING',               '1'),
  ('HUMAN_REACTION_MIN_MS',      '800'),
  ('HUMAN_REACTION_MAX_MS',      '2500'),
  ('HUMAN_TYPING_MIN_MS',        '1200'),
  ('HUMAN_TYPING_MAX_MS',        '25000'),
  ('HUMAN_TYPING_CHAR_MS_MIN',   '40'),
  ('HUMAN_TYPING_CHAR_MS_MAX',   '70'),
  -- Seberapa sering Node.js menanyakan jadwal yang sudah waktunya tiba.
  ('SCHEDULE_POLL_INTERVAL_SEC', '15'),
  -- Batas baris per sekali import (nilai atas Schedule::MAX_BATCH).
  ('SCHEDULE_MAX_BATCH',         '500');

-- ---------------------------------------------------------------------------
-- 12. message_templates - template pesan yang dipakai ulang (WA Sender, WA Schedule).
--     Tabel ini sudah ada di schema.sql, jadi instalasi baru tidak perlu
--     file migrasi terpisah untuknya.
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

-- Rule AI hanya boleh berasal dari ai_rules. Baris ai_bots yang masih aktif tetapi tidak
-- punya rule AI aktif (sisa jalur lama) dimatikan. Idempotent: aman dijalankan ulang.
UPDATE ai_bots b
   SET b.ai_enabled = 0,
       b.ai_instruction = ''
 WHERE NOT EXISTS (
       SELECT 1 FROM ai_rules r
        WHERE r.device_id = b.device_id AND r.is_active = 1
 );


-- ---------------------------------------------------------------------------
-- 15. servers - Pengaturan Server VPS (Failover & Monitoring)
-- ---------------------------------------------------------------------------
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

-- Server default awal (R1 dan R2)
INSERT IGNORE INTO `servers` (`name`, `host`, `port`, `status`, `is_active`, `notes`, `created_at`) VALUES
  ('R1 - Server Utama', 'localhost', 3000, 'active', 1, 'Server VPS Node.js utama', NOW()),
  ('R2 - Server Cadangan', '127.0.0.1', 3001, 'standby', 0, 'Server VPS Node.js cadangan / failover', NOW());


-- ---------------------------------------------------------------------------
-- session_backups - Arsip cadangan sesi WhatsApp
-- ---------------------------------------------------------------------------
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
