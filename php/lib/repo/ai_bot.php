<?php
declare(strict_types=1);

// Repository AiBotRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


// ===========================================================================
// AI Bots
//
// Konfigurasi AI per device. Sengaja tabel terpisah dari auto_replies:
// rule manual dan AI adalah dua jalur jawaban yang berbeda, dan
// matchRule() yang sekarang tidak boleh jadi bercabang gara-gara AI.
// ===========================================================================

final class AiBotRepo
{
    /**
     * @return array<string,mixed>|null
     */
    public function findByDevice(int $deviceId): ?array
    {
        return Db::fetchOne(
            'SELECT * FROM ai_bots WHERE device_id = ? LIMIT 1',
            [$deviceId]
        );
    }

    /**
     * Simpan konfigurasi AI satu device, buat baris kalau belum ada.
     *
     * Memakai INSERT ... ON DUPLICATE KEY UPDATE, bukan SELECT-lalu-UPDATE.
     * UNIQUE KEY uq_ai_bots_device yang membuat ini bisa ditulis satu
     * perintah; jalur baca-lalu-tulis akan balapan kalau dashboard
     * disimpan dua kali dari dua tab.
     *
     * @param array<string,mixed> $data ai_enabled, ai_instruction
     * @return array<string,mixed>
     */
    public function upsert(int $deviceId, array $data): array
    {
        $enabled = !empty($data['ai_enabled']) ? 1 : 0;

        // Rule kosong disimpan sebagai string kosong, bukan NULL. Gateway
        //trim() sebelum memutuskan, dan NULL yang lolos ke sana akan
        // terkirim ke Gemini sebagai rule yang belum diisi.
        $instruction = trim((string) ($data['ai_instruction'] ?? ''));

        Db::query(
            'INSERT INTO ai_bots (device_id, ai_enabled, ai_instruction, ai_model, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                ai_enabled     = VALUES(ai_enabled),
                ai_instruction = VALUES(ai_instruction),
                updated_at     = NOW()',
            [$deviceId, $enabled, $instruction, self::DEFAULT_MODEL]
        );

        return $this->findByDevice($deviceId) ?? [];
    }

    /**
     * Catat satu balasan AI yang benar-benar terkirim.
     */
    public function markUsed(int $id): void
    {
        Db::query(
            'UPDATE ai_bots SET hit_count = hit_count + 1, last_used_at = NOW() WHERE id = ?',
            [$id]
        );
    }

    /** Model default kalau kolomnya diisi manual atau baris dibuat lama. */
    public const DEFAULT_MODEL = 'gemini-3.5-flash-lite';
}
