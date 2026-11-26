-- ============================================================================
-- WA-Blast Demo Data Seed for Google Play Store Screenshots
-- Target  : MySQL 5.7+ / MariaDB 10.2+
-- Akun    : demostore / Demo12345!
-- Role    : admin (Lifetime Tier)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Buat / Perbarui Akun Demo
INSERT INTO users (
    username, password_hash, full_name, phone, business_name, email,
    role, subscription_tier, subscription_max_devices, subscription_max_users, status,
    gemini_api_key
) VALUES (
    'demostore',
    '$2y$10$oMjLX6GUR9mEdJ3sNIXgKeXBVS9JmB90XVESoFWSBlAg8OtDFcfSu', -- Password: Demo12345!
    'Budi Santoso',
    '6281234567890',
    'Berkah Digital Store',
    'demo@wablast.mikro.co.id',
    'admin',
    'lifetime',
    10,
    20,
    'active',
    'AIzaSyDemo-WABlast-PlayStore-Review-Key123'
) ON DUPLICATE KEY UPDATE
    password_hash = VALUES(password_hash),
    full_name = VALUES(full_name),
    business_name = VALUES(business_name),
    subscription_tier = 'lifetime',
    subscription_max_devices = 10,
    subscription_max_users = 20,
    status = 'active',
    gemini_api_key = VALUES(gemini_api_key);

SET @demo_uid := (SELECT id FROM users WHERE username = 'demostore' LIMIT 1);

-- 2. Device WhatsApp Aktif
INSERT INTO devices (
    device_code, name, phone_number, status, notes, last_seen_at, created_by
) VALUES 
('dev_cs_utama', 'CS Utama - WhatsApp Bisnis', '6281234567890', 'connected', 'Nomor Customer Service & Kasir Penjualan', NOW(), @demo_uid),
('dev_marketing', 'Marketing & Promo Blast', '6281298765432', 'connected', 'Device khusus pengiriman Broadcast & Notifikasi Pelanggan', NOW(), @demo_uid)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    phone_number = VALUES(phone_number),
    status = 'connected',
    last_seen_at = NOW(),
    created_by = @demo_uid;

SET @dev_cs_id := (SELECT id FROM devices WHERE device_code = 'dev_cs_utama' LIMIT 1);
SET @dev_mkt_id := (SELECT id FROM devices WHERE device_code = 'dev_marketing' LIMIT 1);

-- 3. Template Pesan Siap Pakai
INSERT INTO message_templates (name, body, is_active, usage_count, created_by) VALUES
('Promo Flash Sale Gajian', 'Halo kak {nama}! Spesial promo Gajian di {toko}, nikmati DISKON s/d 50% untuk semua produk pilihan. Gunakan kode: GAJIANHEMAT. Berlaku s/d {tanggal}. Cek katalog kami di https://wablast.mikro.co.id', 1, 1248, @demo_uid),
('Konfirmasi Pembayaran & Resi', 'Halo {nama}, terima kasih! Pembayaran pesanan #{order_id} sebesar Rp {nominal} telah kami terima. Paket sedang disiapkan dan akan segera dikirim melalui kurir pilihan Anda.', 1, 840, @demo_uid),
('Follow Up Keranjang Belanja', 'Hai kak {nama}! Produk impian kakak di keranjang masih menunggu nih. Khusus hari ini kami berikan GRATIS ONGKIR ke seluruh Indonesia. Balas pesan ini untuk klaim voucher gratis ongkir ya!', 1, 450, @demo_uid),
('Pengingat Tagihan Jatuh Tempo', 'Yth. Bpk/Ibu {nama}, kami menginfokan tagihan invoice #{no_inv} jatuh tempo pada {tanggal_tempo}. Mohon melakukan pembayaran sebelum batas waktu agar layanan tetap aktif. Terima kasih.', 1, 320, @demo_uid),
('Salam Pembuka Pelanggan Baru', 'Selamat datang di {toko}! Terima kasih telah menghubungi Customer Care kami. Ada produk atau layanan yang bisa kami bantu informasikan hari ini kak {nama}?', 1, 2150, @demo_uid),
('Undangan Event & Webinar Bisnis', 'Halo Rekan Bisnis {nama}! Jangan lewatkan Exclusive Workshop "Scale-up Bisnis 10x dengan WhatsApp Automation". Link pendaftaran: https://wablast.mikro.co.id. Kursi terbatas!', 1, 180, @demo_uid)
ON DUPLICATE KEY UPDATE
    body = VALUES(body),
    usage_count = VALUES(usage_count),
    created_by = @demo_uid;

-- 4. Daftar Kontak Pelanggan & Reseller
INSERT INTO contacts (jid, phone_number, display_name, category, source, device_id, owner_id, message_count, last_message_at) VALUES
('6281122334455@s.whatsapp.net', '6281122334455', 'Andi Pratama', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 42, NOW() - INTERVAL 12 MINUTE),
('6281234567801@s.whatsapp.net', '6281234567801', 'Siti Nurhaliza', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 28, NOW() - INTERVAL 35 MINUTE),
('6281345678901@s.whatsapp.net', '6281345678901', 'dr. Amanda Putri', 'prioritas', 'whatsapp', @dev_cs_id, @demo_uid, 19, NOW() - INTERVAL 1 HOUR),
('6281567890123@s.whatsapp.net', '6281567890123', 'Toko Berkah Mandiri', 'reseller', 'whatsapp', @dev_cs_id, @demo_uid, 85, NOW() - INTERVAL 2 HOUR),
('6281789012345@s.whatsapp.net', '6281789012345', 'Rian Hidayat', 'prospek', 'whatsapp', @dev_cs_id, @demo_uid, 14, NOW() - INTERVAL 3 HOUR),
('6281890123456@s.whatsapp.net', '6281890123456', 'Dewi Lestari', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 36, NOW() - INTERVAL 5 HOUR),
('6281901234567@s.whatsapp.net', '6281901234567', 'CV Maju Bersama (Supplier)', 'supplier', 'whatsapp', @dev_cs_id, @demo_uid, 51, NOW() - INTERVAL 8 HOUR),
('6282112345678@s.whatsapp.net', '6282112345678', 'Ahmad Fauzi (Distributor)', 'reseller', 'whatsapp', @dev_cs_id, @demo_uid, 63, NOW() - INTERVAL 1 DAY),
('6282223456789@s.whatsapp.net', '6282223456789', 'Putri Anggraini', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 22, NOW() - INTERVAL 1 DAY),
('6282334567890@s.whatsapp.net', '6282334567890', 'Hendra Wijaya', 'prospek', 'whatsapp', @dev_cs_id, @demo_uid, 11, NOW() - INTERVAL 2 DAY),
('6285612345678@s.whatsapp.net', '6285612345678', 'Maya Kusuma', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 39, NOW() - INTERVAL 2 DAY),
('6285723456789@s.whatsapp.net', '6285723456789', 'Fajar Nugroho', 'reseller', 'whatsapp', @dev_cs_id, @demo_uid, 74, NOW() - INTERVAL 3 DAY),
('6285834567890@s.whatsapp.net', '6285834567890', 'Indah Permata Sari', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 17, NOW() - INTERVAL 3 DAY),
('6287745678901@s.whatsapp.net', '6287745678901', 'Bambang Sugiarto', 'prospek', 'whatsapp', @dev_cs_id, @demo_uid, 9, NOW() - INTERVAL 4 DAY),
('6287856789012@s.whatsapp.net', '6287856789012', 'Agus Setiawan', 'pelanggan', 'whatsapp', @dev_cs_id, @demo_uid, 31, NOW() - INTERVAL 5 DAY)
ON DUPLICATE KEY UPDATE
    display_name = VALUES(display_name),
    category = VALUES(category),
    message_count = VALUES(message_count),
    last_message_at = VALUES(last_message_at);

-- 5. Kampanye Broadcast (WA Blast)
INSERT INTO broadcast_campaigns (
    id, name, device_code, message, delay_min_sec, delay_max_sec, status,
    total_contacts, sent_count, failed_count, reply_count, created_by, created_at
) VALUES 
(1001, 'Promo Gajian Super Deals (Diskon 50%)', 'dev_marketing', 'Halo kak {nama}! Spesial promo Gajian di Berkah Digital Store, nikmati DISKON s/d 50% untuk produk terlaris minggu ini! Gunakan kode: GAJIANHEMAT. Cek katalog kami di https://wablast.mikro.co.id', 30, 60, 'completed', 1250, 1248, 2, 415, @demo_uid, NOW() - INTERVAL 2 DAY),
(1002, 'Notifikasi Member VIP Bulanan', 'dev_cs_utama', 'Hai Member VIP {nama}! Poin belanja Anda saat ini telah mencapai batas penukaran reward eksklusif. Klaim hadiah Anda sebelum akhir bulan ini melalui portal kami.', 45, 90, 'completed', 680, 680, 0, 230, @demo_uid, NOW() - INTERVAL 5 DAY),
(1003, 'Follow Up Customer Potensial Q4', 'dev_marketing', 'Halo kak {nama}, kami melihat kakak tertarik dengan katalog produk kami kemarin. Ada pertanyaan seputar spesifikasi atau pengiriman yang bisa kami bantu hari ini?', 30, 60, 'running', 450, 312, 1, 94, @demo_uid, NOW() - INTERVAL 3 HOUR)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    status = VALUES(status),
    total_contacts = VALUES(total_contacts),
    sent_count = VALUES(sent_count),
    failed_count = VALUES(failed_count),
    reply_count = VALUES(reply_count),
    created_by = @demo_uid;

-- 6. Penerima Broadcast (Sample Detail Recipients)
INSERT INTO broadcast_recipients (campaign_id, phone, name, status, sent_at, has_replied, first_reply_at, last_reply_text) VALUES
(1001, '6281122334455', 'Andi Pratama', 'sent', NOW() - INTERVAL 2 DAY + INTERVAL 10 MINUTE, 1, NOW() - INTERVAL 2 DAY + INTERVAL 25 MINUTE, 'Wah menarik banget promonya kak, ada diskon buat item ini ga?'),
(1001, '6281234567801', 'Siti Nurhaliza', 'sent', NOW() - INTERVAL 2 DAY + INTERVAL 15 MINUTE, 1, NOW() - INTERVAL 2 DAY + INTERVAL 30 MINUTE, 'Mau order sekarang kak, caranya gimana?'),
(1001, '6281345678901', 'dr. Amanda Putri', 'sent', NOW() - INTERVAL 2 DAY + INTERVAL 20 MINUTE, 1, NOW() - INTERVAL 2 DAY + INTERVAL 45 MINUTE, 'Tolong kirimkan pricelist lengkapnya ya'),
(1001, '6281567890123', 'Toko Berkah Mandiri', 'sent', NOW() - INTERVAL 2 DAY + INTERVAL 25 MINUTE, 1, NOW() - INTERVAL 2 DAY + INTERVAL 50 MINUTE, 'Siap order 50 pcs untuk stok toko kami'),
(1001, '6281789012345', 'Rian Hidayat', 'sent', NOW() - INTERVAL 2 DAY + INTERVAL 30 MINUTE, 0, NULL, NULL),
(1003, '6281890123456', 'Dewi Lestari', 'sent', NOW() - INTERVAL 2 HOUR, 1, NOW() - INTERVAL 90 MINUTE, 'Ada garansi resminya kak?'),
(1003, '6282112345678', 'Ahmad Fauzi', 'sent', NOW() - INTERVAL 1 HOUR, 0, NULL, NULL)
ON DUPLICATE KEY UPDATE
    status = VALUES(status),
    has_replied = VALUES(has_replied);

-- 7. Riwayat Pesan Chat Realistis (Masuk & Keluar)
INSERT INTO messages (device_id, direction, sender_jid, chat_jid, sender_phone, sender_name, text, message_type, status, source, created_at) VALUES
(@dev_cs_id, 'in', '6281122334455@s.whatsapp.net', '6281122334455@s.whatsapp.net', '6281122334455', 'Andi Pratama', 'Halo admin, apakah promo diskon gajian masih tersedia?', 'text', 'received', 'manual', NOW() - INTERVAL 15 MINUTE),
(@dev_cs_id, 'out', '6281234567890@s.whatsapp.net', '6281122334455@s.whatsapp.net', '6281234567890', 'CS Berkah Digital', 'Halo kak Andi! Masih tersedia kak, promo berlaku s/d besok malam. Ada produk tertentu yang sedang dicari?', 'text', 'read', 'manual', NOW() - INTERVAL 12 MINUTE),
(@dev_cs_id, 'in', '6281234567801@s.whatsapp.net', '6281234567801@s.whatsapp.net', '6281234567801', 'Siti Nurhaliza', 'Selamat siang, mau konfirmasi pembayaran pesanan #INV-8890 atas nama Siti', 'text', 'received', 'manual', NOW() - INTERVAL 40 MINUTE),
(@dev_cs_id, 'out', '6281234567890@s.whatsapp.net', '6281234567801@s.whatsapp.net', '6281234567890', 'CS Berkah Digital', 'Selamat siang kak Siti, pembayaran sudah kami verifikasi masuk ya. Resi akan dikirim sore ini.', 'text', 'read', 'manual', NOW() - INTERVAL 35 MINUTE),
(@dev_cs_id, 'in', '6281345678901@s.whatsapp.net', '6281345678901@s.whatsapp.net', '6281345678901', 'dr. Amanda Putri', 'Bisa tolong kirimkan faktur pajak untuk pesanan kemarin?', 'text', 'received', 'manual', NOW() - INTERVAL 1 HOUR),
(@dev_cs_id, 'out', '6281234567890@s.whatsapp.net', '6281345678901@s.whatsapp.net', '6281234567890', 'CS Berkah Digital', 'Baik dok, faktur pajak sudah kami kirimkan ke email terdaftar ya. Terima kasih banyak!', 'text', 'read', 'manual', NOW() - INTERVAL 55 MINUTE),
(@dev_cs_id, 'in', '6281567890123@s.whatsapp.net', '6281567890123@s.whatsapp.net', '6281567890123', 'Toko Berkah Mandiri', 'Halo bos, barang restock minggu ini apa saja ya?', 'text', 'received', 'manual', NOW() - INTERVAL 2 HOUR),
(@dev_cs_id, 'out', '6281234567890@s.whatsapp.net', '6281567890123@s.whatsapp.net', '6281234567890', 'CS Berkah Digital', 'Halo pak, katalog restock dan harga grosir terbaru sudah kami lampirkan di portal reseller ya.', 'text', 'read', 'manual', NOW() - INTERVAL 110 MINUTE)
ON DUPLICATE KEY UPDATE text = VALUES(text);

-- 8. Auto Reply Bot & AI Rules
INSERT INTO auto_replies (device_id, keyword, reply_text, match_type, is_active, hit_count, created_at) VALUES
(@dev_cs_id, 'INFO', 'Halo! Selamat datang di Customer Service Berkah Digital Store. Jam operasional kami setiap hari pukul 08.00 - 21.00 WIB. Ketik ORDER untuk info pemesanan, atau HARGA untuk katalog produk.', 'contains', 1, 385, NOW()),
(@dev_cs_id, 'HARGA', 'Katalog harga dan promo terbaru kami dapat Anda akses langsung melalui website resmi kami di https://wablast.mikro.co.id atau hubungi CS kami untuk penawaran khusus.', 'contains', 1, 620, NOW()),
(@dev_cs_id, 'ORDER', 'Format Pemesanan:\nNama:\nNomor HP:\nAlamat Lengkap:\nDaftar Produk & Jumlah:\n\nKirim format di atas dan admin kami akan segera menghitung total beserta ongkos kirim ya kak.', 'exact', 1, 290, NOW())
ON DUPLICATE KEY UPDATE reply_text = VALUES(reply_text), hit_count = VALUES(hit_count);

SET FOREIGN_KEY_CHECKS = 1;
