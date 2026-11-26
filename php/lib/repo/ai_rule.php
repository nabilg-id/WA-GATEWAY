<?php
declare(strict_types=1);

// Repository AiRuleRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


// ===========================================================================
// AI Rules
//
// Operator menulis rule AI satu per satu, tapi gateway dan Node tetap
// membaca satu instruksi dari ai_bots. Setiap perubahan di sini menulis
// ulang ai_bots lewat sync(), jadi jalur gateway tidak perlu tahu tabel ini.
// ===========================================================================

final class AiRuleRepo
{
    public const SEPARATOR = "\n\n";

    private static bool $ensured = false;

    /**
     * Dibuat saat dipakai, seperti BlastMigration: hosting cPanel jarang
     * menjalankan file migration. Seed hanya mengambil instruksi yang belum
     * kosong, dan sync() mengosongkannya begitu semua rule dihapus - jadi
     * rule yang sudah dihapus tidak bangkit lagi dari ai_bots.
     */
    private static function ensureTable(): void
    {
        if (self::$ensured) {
            return;
        }
        Db::query("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        // Migrasi lama dari ai_bots dihapus: tiap request mengangkat baris ai_bots
        // yang sudah tidak berlaku menjadi rule aktif. Rule hanya lahir dari ai-rules.
        self::$ensured = true;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForDevice(int $deviceId): array
    {
        self::ensureTable();
        return Db::fetchAll(
            'SELECT * FROM ai_rules WHERE device_id = ? ORDER BY id ASC',
            [$deviceId]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById($id): ?array
    {
        self::ensureTable();
        return Db::fetchOne('SELECT * FROM ai_rules WHERE id = ? LIMIT 1', [(int) $id]);
    }

    /**
     * @return array<string,mixed>
     */
    public function create(int $deviceId, string $instruction): array
    {
        self::ensureTable();
        $id = Db::insert('ai_rules', [
            'device_id'   => $deviceId,
            'instruction' => trim($instruction),
            'is_active'   => 1,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
        $this->sync($deviceId);
        return $this->findById($id) ?? [];
    }

    /**
     * @return array<string,mixed>
     */
    public function update(int $id, string $instruction): array
    {
        $rule = $this->findById($id);
        if ($rule === null) {
            return [];
        }
        Db::update("ai_rules", $id, [
            "instruction" => trim($instruction),
            "updated_at"  => date("Y-m-d H:i:s"),
        ]);
        $this->sync((int) $rule["device_id"]);
        return $this->findById($id) ?? [];
    }

    public function setActive(int $id, bool $active): array
    {
        $rule = $this->findById($id);
        if ($rule === null) {
            return [];
        }
        Db::update('ai_rules', $id, ['is_active' => $active ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->sync((int) $rule['device_id']);
        return $this->findById($id) ?? [];
    }

    public function delete(int $id): void
    {
        $rule = $this->findById($id);
        if ($rule === null) {
            return;
        }
        Db::query('DELETE FROM ai_rules WHERE id = ?', [$id]);
        $this->sync((int) $rule['device_id']);
    }

    /** Panjang instruksi gabungan yang sekarang terkirim ke Gemini. */
    public function activeLength(int $deviceId): int
    {
        return mb_strlen($this->joinedActive($deviceId));
    }

    /** Instruksi gabungan semua rule aktif. Kosong = belum ada rule aktif. */
    public function activeInstruction(int $deviceId): string
    {
        return $this->joinedActive($deviceId);
    }

    private function joinedActive(int $deviceId): string
    {
        self::ensureTable();
        $rows = Db::fetchAll(
            'SELECT instruction FROM ai_rules WHERE device_id = ? AND is_active = 1 ORDER BY id ASC',
            [$deviceId]
        );
        return implode(self::SEPARATOR, array_column($rows, 'instruction'));
    }

    private function sync(int $deviceId): void
    {
        $joined = $this->joinedActive($deviceId);
        Repo::aiBots()->upsert($deviceId, [
            'ai_enabled'     => $joined !== '',
            'ai_instruction' => $joined,
        ]);
    }
}
