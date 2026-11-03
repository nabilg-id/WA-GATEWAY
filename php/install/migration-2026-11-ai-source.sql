-- Rule AI hanya boleh berasal dari ai_rules. Sebelumnya baris ai_bots yang masih
-- aktif (sisa jalur PUT lama) ikut dihidupkan ulang oleh migrasi otomatis.
-- Jalankan SEKALI di database hosting. Aman diulang.
--
-- Baris ai_bots tanpa rule aktif dimatikan. Kolom ai_instruction ikut dikosongkan
-- supaya tampilan lama tidak lagi menyebut rule yang sudah tidak berlaku.
UPDATE ai_bots b
   SET b.ai_enabled = 0,
       b.ai_instruction = ''
 WHERE NOT EXISTS (
       SELECT 1 FROM ai_rules r
        WHERE r.device_id = b.device_id AND r.is_active = 1
 );
