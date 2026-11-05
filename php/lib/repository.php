<?php
declare(strict_types=1);

/**
 * Konflik data yang sudah di-prediksi (duplikat, bentrok state).
 * Ditangkap api.php dan dibalas sebagai HTTP 409, bukan 500.
 */
class ConflictException extends RuntimeException
{
}

/**
 * Exception bisnis dengan status HTTP yang dipilih sendiri.
 * Dipakai misalnya: aksi tidak valid untuk state saat ini.
 */
class ApiException extends RuntimeException
{
    /** @var int */
    private $statusCode;

    public function __construct(string $message, int $statusCode = 400)
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
    }

    public function status(): int
    {
        return $this->statusCode;
    }
}

/**
 * Repository layer - semua query domain di satu tempat.
 *
 * Routing/query SQL TIDAK boleh ditulis di dalam handler api.php, supaya:
 *  1. bisa di-review terpisah dari request handling
 *  2. mudah diganti ke driver lain (MySQL di hosting vs testing)
 *  3. tidak ada SQL yang bocor ke file endpoint
 */

final class Repo
{
    /** @var array<string,object>|null */
    private static $cache = null;

    private function __construct()
    {
    }

    public static function servers(): ServerRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['servers'])) {
            self::$cache['servers'] = new ServerRepo();
        }
        return self::$cache['servers'];
    }

    public static function devices(): DeviceRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['devices'])) {
            self::$cache['devices'] = new DeviceRepo();
        }
        return self::$cache['devices'];
    }

    public static function replies(): ReplyRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['replies'])) {
            self::$cache['replies'] = new ReplyRepo();
        }
        return self::$cache['replies'];
    }

    public static function aiBots(): AiBotRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['aiBots'])) {
            self::$cache['aiBots'] = new AiBotRepo();
        }
        return self::$cache['aiBots'];
    }

    public static function aiRules(): AiRuleRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['aiRules'])) {
            self::$cache['aiRules'] = new AiRuleRepo();
        }
        return self::$cache['aiRules'];
    }

    public static function messages(): MessageRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['messages'])) {
            self::$cache['messages'] = new MessageRepo();
        }
        return self::$cache['messages'];
    }

    public static function contacts(): ContactRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['contacts'])) {
            self::$cache['contacts'] = new ContactRepo();
        }
        return self::$cache['contacts'];
    }

    public static function commands(): CommandRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['commands'])) {
            self::$cache['commands'] = new CommandRepo();
        }
        return self::$cache['commands'];
    }

    public static function queue(): QueueRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['queue'])) {
            self::$cache['queue'] = new QueueRepo();
        }
        return self::$cache['queue'];
    }

    /** WA SCHEDULE: pesan terjadwal yang belum waktunya tiba. */
    public static function schedules(): ScheduleRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['schedules'])) {
            self::$cache['schedules'] = new ScheduleRepo();
        }
        return self::$cache['schedules'];
    }

    /** TEMPLATE PESAN: potongan teks yang disimpan lalu dipakai ulang. */
    public static function templates(): TemplateRepo
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (!isset(self::$cache['templates'])) {
            self::$cache['templates'] = new TemplateRepo();
        }
        return self::$cache['templates'];
    }

    /**
     * Ringkasan untuk halaman dashboard.
     */
    public static function dashboardSummary(): array
    {
        $devices = Db::fetchAll(
            "SELECT status, COUNT(*) AS c FROM devices WHERE deleted_at IS NULL GROUP BY status"
        );
        $byStatus = [];
        $totalDevices = 0;
        foreach ($devices as $d) {
            $byStatus[(string) $d['status']] = (int) $d['c'];
            $totalDevices += (int) $d['c'];
        }

        $todayStart = date('Y-m-d 00:00:00');
        $dayBefore  = date('Y-m-d d', strtotime('-1 day'));

        return [
            'devices' => [
                'total'   => $totalDevices,
                'by_status' => $byStatus,
                'connected' => (int) ($byStatus['connected'] ?? 0),
            ],
            'messages' => [
                'total'   => (int) Db::fetchValue('SELECT COUNT(*) FROM messages'),
                'in'      => (int) Db::fetchValue('SELECT COUNT(*) FROM messages WHERE direction = ?', ['in']),
                'out'     => (int) Db::fetchValue('SELECT COUNT(*) FROM messages WHERE direction = ?', ['out']),
                'today'   => (int) Db::fetchValue('SELECT COUNT(*) FROM messages WHERE created_at >= ?', [$todayStart]),
                'yesterday' => (int) Db::fetchValue(
                    'SELECT COUNT(*) FROM messages WHERE created_at >= ? AND created_at < ?',
                    [$dayBefore . ' 00:00:00', $todayStart]
                ),
                'failed'  => (int) Db::fetchValue('SELECT COUNT(*) FROM messages WHERE status = ?', ['failed']),
            ],
            'queue' => self::queue()->stats(),
            'contacts' => [
                'total'       => (int) Db::fetchValue('SELECT COUNT(*) FROM contacts'),
                'blacklisted' => (int) Db::fetchValue('SELECT COUNT(*) FROM contacts WHERE is_blacklisted = 1'),
                'no_phone'    => (int) Db::fetchValue('SELECT COUNT(*) FROM contacts WHERE phone_number IS NULL'),
            ],
            'replies' => [
                'total'   => (int) Db::fetchValue('SELECT COUNT(*) FROM auto_replies'),
                'active'  => (int) Db::fetchValue('SELECT COUNT(*) FROM auto_replies WHERE is_active = 1'),
            ],
            'server_time' => date('Y-m-d H:i:s'),
            'timezone'    => Settings::get('TIMEZONE', 'Asia/Jakarta'),
        ];
    }
}

// ===========================================================================
// Devices
// ===========================================================================

final class DeviceRepo
{
    /**
     * Tandai device yang heartbeat-nya basi sebagai 'offline'.
     *
     * Tanpa ini dashboard bisa menampilkan device 'connected' padahal
     * proses Node.js sudah mati: tidak ada yang mengubah status, jadi
     * baris itu menganggur selamanya dan user mengira device aman.
     *
     * Node.js mengirim heartbeat tiap 30 detik lewat
     * /gateway/status (yang juga mengisi `last_seen_at`). Kalau heartbeat
     * berhenti, Node sudah mati atau socket-nya menggantung.
     *
     * Grace longgar (default 2 menit = 4x interval heartbeat) supaya
     * "sedang lambat" tidak salah ditandai sebagai "sudah mati".
     *
     * @return int jumlah baris yang ditandai offline
     */
    public function markStaleOffline(?int $graceSec = null): int
    {
        // Grace dari settings dashboard, bukan angka hardcode. Kalau
        // hardcode, setelan OFFLINE_AFTER_SEC di halaman Pengaturan jadi
        // hiasan - user mengubahnya dan tidak terjadi apa-apa.
        if ($graceSec === null) {
            $graceSec = max(30, Settings::getInt('OFFLINE_AFTER_SEC', 120));
        }

        $cut = date('Y-m-d H:i:s', time() - max(30, $graceSec));

        // Hanya status yang MELETAHKAN koneksi. 'disconnected'/'failed'
        // sudah jujur, jadi tidak perlu disentuh.
        //
        // Penting: Db::query() mengembalikan PDOStatement, BUKAN jumlah baris.
        // Cast langsung ke int menghasilkan 1/0 yang tidak berguna plus PHP
        // notice "Object of class PDOStatement could not be converted to int".
        return Db::query(
            "UPDATE devices
                SET status = 'offline',
                    gateway_status_note = 'Node.js berhenti melapor (heartbeat basi). Periksa proses Node.'
              WHERE deleted_at IS NULL
                AND status IN ('connected', 'connecting', 'waiting_scan', 'initializing', 'reconnecting')
                AND (last_seen_at IS NULL OR last_seen_at < ?)",
            [$cut]
        )->rowCount();
    }

    /**
     * @param array<string,mixed> $q
     */
    public function list(array $q): array
    {
        // Self-healing: sebelum membaca daftar, tandai yang heartbeat-nya
        // sudah basi. Cheap (satu UPDATE berindeks kecil) dan membuat
        // dashboard selalu menampilkan kenyataan, bukan status terakhir
        // yang ditulis sebelum Node mati.
        $this->markStaleOffline();

        $limit  = max(1, min(200, (int) ($q['limit'] ?? 50)));
        $offset = max(0, (int) ($q['offset'] ?? 0));

        $where  = ['d.deleted_at IS NULL'];
        $params = [];

        Validate::dateRangeWhere($q, 'd.created_at', $where, $params);
        if (!empty($q['status'])) {
            $where[] = 'd.status = ?';
            $params[] = (string) $q['status'];
        }
        if (!empty($q['search'])) {
            $where[] = '(d.name LIKE ? OR d.device_code LIKE ? OR d.phone_number LIKE ?)';
            $like = '%' . (string) $q['search'] . '%';
            array_push($params, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);

        $total = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM devices d WHERE {$whereSql}",
            $params
        );

        $rows = Db::fetchAll(
            "SELECT d.*,
                    (SELECT COUNT(*) FROM auto_replies r WHERE r.device_id = d.id AND r.is_active = 1) AS active_replies,
                    (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id) AS message_count
             FROM devices d
             WHERE {$whereSql}
             ORDER BY d.id DESC
             " . Db::limit($limit, $offset),
            $params
        );

        foreach ($rows as $i => $r) {
            $rows[$i]['has_qr'] = !empty($r['qr_data_url']);
            $rows[$i]['pretty_phone'] = $r['phone_number'] !== null
                ? Validate::prettyPhone((string) $r['phone_number'])
                : null;
        }

        return [
            'items' => $rows,
            'total' => $total,
            'limit' => $limit,
            'offset'=> $offset,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById($id): ?array
    {
        return Db::fetchOne(
            'SELECT * FROM devices WHERE id = ? AND deleted_at IS NULL LIMIT 1',
            [(int) $id]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return Db::fetchOne(
            'SELECT * FROM devices WHERE device_code = ? AND deleted_at IS NULL LIMIT 1',
            [$code]
        );
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        // Pengecekan awal supaya pesannya ramah, race condition tetap
        // ditangani oleh UNIQUE key di level database.
        $existing = Db::fetchOne(
            'SELECT id, deleted_at FROM devices WHERE device_code = ? LIMIT 1',
            [$data['device_code']]
        );
        if ($existing !== null) {
            if ($existing['deleted_at'] === null) {
                throw new ConflictException('device_code sudah dipakai: ' . $data['device_code']);
            }
            // Pernah dihapus (soft delete) -> pakai kembali baris yang sama
            Db::query(
                'UPDATE devices SET deleted_at = NULL, name = ?, phone_number = ?,
                        status = ?, qr_data_url = NULL, qr_updated_at = NULL,
                        last_seen_at = NULL, created_at = ? WHERE id = ?',
                [
                    $data['name'],
                    $data['phone_number'] ?? null,
                    'initializing',
                    date('Y-m-d H:i:s'),
                    $existing['id'],
                ]
            );
            $id = (int) $existing['id'];
        } else {
            try {
                $row = [
                    'device_code' => $data['device_code'],
                    'name'        => $data['name'],
                    'phone_number'=> $data['phone_number'] ?? null,
                    'status'      => $data['status'] ?? 'initializing',
                    'created_by'  => $data['created_by'] ?? null,
                    'created_at'  => date('Y-m-d H:i:s'),
                ];

                // Device ID pilihan operator (dipakai saat pindah program).
                // Kalau kosong, biarkan AUTO_INCREMENT yang memberi nomor.
                if (!empty($data['device_id'])) {
                    $row['id'] = (int) $data['device_id'];
                }

                $id = Db::insert('devices', $row);
            } catch (PDOException $e) {
                // Race: dua request create dengan device_code sama, atau
                // device_id sama. Pesannya menyebut kode/id yang bentrok
                // supaya jelas mana yang harus diganti.
                if ((int) $e->errorInfo[1] === 1062) {
                    if (!empty($data['device_id'])) {
                        throw new ConflictException(
                            DeviceId::conflictMessage(
                                (int) $data['device_id'],
                                (int) $data['device_id']
                            )
                        );
                    }
                    throw new ConflictException('device_code sudah dipakai: ' . $data['device_code']);
                }
                throw $e;
            }
        }

        // Antrikan create_session supaya Node membuat folder auth + QR
        Repo::commands()->enqueue($data['device_code'], 'create_session', [
            'name'         => $data['name'],
            'phone_number' => $data['phone_number'],
            'device_id'    => $id,
        ]);

        return $this->findById($id) ?? [];
    }

    /**
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(int $id, array $patch): array
    {
        if (!empty($patch)) {
            $patch['updated_at'] = date('Y-m-d H:i:s');
            Db::update('devices', $id, $patch);
        }
        return $this->findById($id) ?? [];
    }

    /**
     * Pindahkan device ke `devices.id` yang lain.
     *
     * Dipakai saat pindah program: `AUTO_INCREMENT` di program baru memberi
     * nomor yang berbeda, dan owner ingin id lama ikut terbawa.
     *
     * Dua hal yang membuat ini tidak sekadar `UPDATE devices SET id = ?`:
     *
     * 1. **Foreign key.** `messages` dan `auto_replies` menunjuk
     *    `devices.id`. Kalau FK-nya masih `ON UPDATE RESTRICT`, MySQL
     *    menolak update dan seluruh transaksi gagal. Karena itu migration
     *    wajib mengubah keduanya jadi `ON UPDATE CASCADE` sebelum endpoint
     *    ini dipakai - `tests/test_device_id.php` menjaganya.
     *
     * 2. **Id yang sudah dipakai.** Device lain mungkin sudah menempati
     *    nomor itu. Update di sini akan menimpa device lain DAN cascade
     *    seluruh riwayat ke device itu - kehilangan data yang tidak bisa
     *    dikembalikan. Jadi dicek dulu, dan ditolak.
     *
     * `device_code` SENGAJA tidak disentuh: itu identitas lain (nama folder
     * session di VPS) dan punya alur penggantian sendiri.
     *
     * @return array<string,mixed>|null baris terbaru, atau null kalau
     *                              device tidak ada / tidak berubah
     * @throws ConflictException kalau id baru sudah dipakai device lain
     */
    public function updateId(int $oldId, int $newId): ?array
    {
        if ($oldId === $newId) {
            return null;   // tidak ada yang berubah
        }

        $device = Db::fetchOne(
            'SELECT id FROM devices WHERE id = ? LIMIT 1',
            [$oldId]
        );
        if ($device === null) {
            return null;
        }

        // Device yang soft-deleted pun tetap menempati nomor itu: barisnya
        // masih ada, jadi INSERT dengan id yang sama akan bentrok dengan
        // UNIQUE key. Karena itu dicek tanpa filter deleted_at.
        $taken = Db::fetchOne(
            'SELECT id FROM devices WHERE id = ? LIMIT 1',
            [$newId]
        );
        if ($taken !== null) {
            throw new ConflictException(
                DeviceId::conflictMessage($newId, (int) $taken['id'])
            );
        }

        // UPDATE devices SET id = ... lalu FK CASCADE ikut menulis
        // messages.device_id dan auto_replies.device_id.
        Db::query('UPDATE devices SET id = ?, updated_at = ? WHERE id = ?', [
            $newId,
            date('Y-m-d H:i:s'),
            $oldId,
        ]);

        return $this->findById($newId);
    }

    /**
     * Soft delete + antrikan delete_session.
     * Rows messages TIDAK ikut terhapus (ON DELETE SET NULL di FK).
     */
    public function delete(int $id): void
    {
        $device = $this->findById($id);
        if ($device === null) {
            return;
        }

        Db::transaction(static function (PDO $pdo) use ($id, $device): void {
            // Batalkan antrean yang masih pending untuk device ini
            Db::query(
                "UPDATE command_queue SET status = 'failed', last_error = ?
                 WHERE device_code = ? AND status IN ('pending','processing')",
                ['Device dihapus dari dashboard.', $device['device_code']]
            );
            Db::query(
                "UPDATE message_queue SET status = 'cancelled', error = ?
                 WHERE device_code = ? AND status IN ('pending','processing')",
                ['Device dihapus dari dashboard.', $device['device_code']]
            );

            Db::query('UPDATE devices SET deleted_at = ?, status = ? WHERE id = ?', [
                date('Y-m-d H:i:s'),
                'disconnected',
                $id,
            ]);
        });

        Repo::commands()->enqueue($device['device_code'], 'delete_session', [
            'device_id' => $id,
        ]);
    }
}

// ===========================================================================
// Auto replies
// ===========================================================================

final class ReplyRepo
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForDevice(int $deviceId): array
    {
        return Db::fetchAll(
            'SELECT * FROM auto_replies WHERE device_id = ? ORDER BY priority ASC, sort_order ASC, id ASC',
            [$deviceId]
        );
    }

    /**
     * Rule aktif saja - ini yang diambil Node tiap pesan masuk.
     * Logika pencocokan tetap di Node (JS), MySQL hanya menyimpan.
     *
     * @return array<int,array<string,mixed>>
     */
    public function activeForDevice(int $deviceId): array
    {
        return Db::fetchAll(
            'SELECT id, keyword, reply_text, match_type, time_start, time_end, priority
             FROM auto_replies
             WHERE device_id = ? AND is_active = 1
             ORDER BY priority ASC, sort_order ASC, id ASC',
            [$deviceId]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById($id): ?array
    {
        return Db::fetchOne('SELECT * FROM auto_replies WHERE id = ? LIMIT 1', [(int) $id]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        $id = Db::insert('auto_replies', [
            'device_id'  => $data['device_id'],
            'keyword'    => $data['keyword'],
            'reply_text' => $data['reply_text'],
            'match_type' => $data['match_type'],
            'is_active'  => $data['is_active'],
            'time_start' => $data['time_start'],
            'time_end'   => $data['time_end'],
            'priority'   => $data['priority'] ?? 100,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $this->findById($id) ?? [];
    }

    /**
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(int $id, array $patch): array
    {
        if (!empty($patch)) {
            $patch['updated_at'] = date('Y-m-d H:i:s');
            Db::update('auto_replies', $id, $patch);
        }
        return $this->findById($id) ?? [];
    }

    public function delete(int $id): void
    {
        Db::query('DELETE FROM auto_replies WHERE id = ?', [$id]);
    }

    public function incrementHit(int $id): void
    {
        Db::query('UPDATE auto_replies SET hit_count = hit_count + 1 WHERE id = ?', [$id]);
    }
}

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

// ===========================================================================
// Messages
// ===========================================================================

final class MessageRepo
{
    /**
     * List riwayat dengan filter + paginasi.
     *
     * Paginasi memakai keyset ((created_at, id)) BUKAN OFFSET supaya
     * konsisten waktu ada pesan baru masuk di tengah halaman.
     *
     * @param array<string,mixed> $q
     */
    public function list(array $q): array
    {
        $limit = max(1, min(200, (int) ($q['limit'] ?? 50)));
        $where  = ['1=1'];
        $params = [];

        if (!empty($q['device_id'])) {
            $where[] = 'm.device_id = ?';
            $params[] = (int) $q['device_id'];
        }
        if (!empty($q['direction'])) {
            $where[] = 'm.direction = ?';
            $params[] = (string) $q['direction'];
        }
        if (!empty($q['source'])) {
            $where[] = 'm.source = ?';
            $params[] = (string) $q['source'];
        }
        if (!empty($q['sources'])) {
            // Daftar sumber dipisah koma (mis. "bot,ai"). Hanya nilai yang dikenal.
            $list = array_values(array_intersect(
                array_map('trim', explode(',', (string) $q['sources'])),
                ['manual', 'api', 'broadcast', 'schedule', 'bot', 'ai', 'system']
            ));
            if ($list !== []) {
                $where[] = 'm.source IN (' . implode(',', array_fill(0, count($list), '?')) . ')';
                foreach ($list as $s) {
                    $params[] = $s;
                }
            }
        }
        if (!empty($q['status'])) {
            $where[] = 'm.status = ?';
            $params[] = (string) $q['status'];
        }
        if (!empty($q['chat_jid'])) {
            $where[] = 'm.chat_jid = ?';
            $params[] = (string) $q['chat_jid'];
        }
        if (!empty($q['chat_type'])) {
            // Grup = chat_jid berakhiran @g.us, kontak = sisanya (personal)
            $where[] = $q['chat_type'] === 'group' ? 'm.chat_jid LIKE ?' : 'm.chat_jid NOT LIKE ?';
            $params[] = '%@g.us';
        }
        if (!empty($q['q'])) {
            $like = '%' . addcslashes((string) $q['q'], '%_\\') . '%';
            $where[] = '(m.text LIKE ? OR m.sender_phone LIKE ? OR m.sender_name LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        Validate::dateRangeWhere($q, 'm.created_at', $where, $params);
        if (!empty($q['sender_jid'])) {
            $where[] = 'm.sender_jid = ?';
            $params[] = (string) $q['sender_jid'];
        }
        if (!empty($q['is_reply'])) {
            $where[] = 'm.is_reply = ?';
            $params[] = ((int) $q['is_reply']) === 1 ? 1 : 0;
        }
        if (!empty($q['date_from'])) {
            $where[] = 'm.created_at >= ?';
            $params[] = (string) $q['date_from'] . ' 00:00:00';
        }
        if (!empty($q['date_to'])) {
            $where[] = 'm.created_at <= ?';
            $params[] = (string) $q['date_to'] . ' 23:59:59';
        }
        if (!empty($q['search'])) {
            $where[] = 'm.text LIKE ?';
            $params[] = '%' . (string) $q['search'] . '%';
        }

        // Polling mode: ambil pesan yang lebih baru dari timestamp tertentu
        $sinceId = isset($q['since_id']) ? (int) $q['since_id'] : 0;

        // Keyset pagination
        if (!empty($q['cursor_date']) && !empty($q['cursor_id'])) {
            $where[] = '(m.created_at < ? OR (m.created_at = ? AND m.id < ?))';
            $cd = (string) $q['cursor_date'];
            array_push($params, $cd, $cd, (int) $q['cursor_id']);
        }

        $whereSql = implode(' AND ', $where);

        $offset   = max(0, (int) ($q['offset'] ?? 0));
        $limitSql = Db::limit($limit, $offset);

        if ($sinceId > 0) {
            $rows = Db::fetchAll(
                "SELECT m.*, d.name AS device_name, d.device_code, ct.display_name AS chat_name
                 FROM messages m
                 LEFT JOIN devices d ON d.id = m.device_id
                 LEFT JOIN contacts ct ON ct.jid = m.chat_jid
                 WHERE m.id > ? AND {$whereSql}
                 ORDER BY m.id ASC
                 {$limitSql}",
                array_merge([$sinceId], $params)
            );
        } else {
            $rows = Db::fetchAll(
                "SELECT m.*, d.name AS device_name, d.device_code, ct.display_name AS chat_name
                 FROM messages m
                 LEFT JOIN devices d ON d.id = m.device_id
                 LEFT JOIN contacts ct ON ct.jid = m.chat_jid
                 WHERE {$whereSql}
                 ORDER BY m.created_at DESC, m.id DESC
                 {$limitSql}",
                $params
            );
        }

        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM messages m WHERE {$whereSql}", $params);

        foreach ($rows as $i => $r) {
            $senderRawPhone = $r['sender_phone'] !== null
                ? Validate::prettyPhone((string) $r['sender_phone'])
                : Validate::prettyPhone((string) $r['sender_jid']);
            $rows[$i]['pretty_phone'] = $senderRawPhone;
            $rows[$i]['is_lid'] = strpos((string) $r['sender_jid'], '@lid') !== false;

            // Penerima (target / chat_jid)
            $isGroup = strpos((string) $r['chat_jid'], '@g.us') !== false;
            $targetRaw = explode('@', (string) $r['chat_jid'])[0] ?? '';
            // ID @lid bukan nomor telepon: biarkan null, nanti diisi dari sender_phone di bawah.
            $isLid = strpos((string) $r['chat_jid'], '@lid') !== false;
            $rows[$i]['target_phone'] = $isGroup ? $targetRaw : ($isLid ? null : Validate::prettyPhone($targetRaw));
            $rows[$i]['target_name'] = !empty($r['chat_name']) ? (string) $r['chat_name'] : 'noname';
            if (empty($rows[$i]['sender_name'])) {
                $rows[$i]['sender_name'] = 'noname';
            }
        }

        // Chat @lid: ID-nya bukan nomor telepon. Pakai nomor pengirim pesan masuk
        // terakhir di chat yang sama (Node sudah menyimpannya di sender_phone).
        $lidChats = [];
        foreach ($rows as $row) {
            if ($row['target_phone'] === null && strpos((string) $row['chat_jid'], '@lid') !== false) {
                $lidChats[(string) $row['chat_jid']] = true;
            }
        }
        if ($lidChats !== []) {
            $tanda = implode(',', array_fill(0, count($lidChats), '?'));
            $masuk = Db::fetchAll(
                "SELECT chat_jid, sender_phone FROM messages
                  WHERE direction = 'in' AND sender_phone IS NOT NULL AND chat_jid IN ({$tanda})
                  ORDER BY id DESC",
                array_keys($lidChats)
            );
            $nomorPerChat = [];
            foreach ($masuk as $m) {
                $k = (string) $m['chat_jid'];
                if (!isset($nomorPerChat[$k])) {
                    $nomorPerChat[$k] = (string) $m['sender_phone'];
                }
            }
            foreach ($rows as $i => $row) {
                $k = (string) $row['chat_jid'];
                if ($rows[$i]['target_phone'] === null && isset($nomorPerChat[$k])) {
                    $rows[$i]['target_phone'] = Validate::prettyPhone($nomorPerChat[$k]);
                }
            }
        }

        $nextCursor = null;
        if (!empty($rows) && $sinceId === 0 && !isset($q['cursor_date'])) {
            $last = $rows[count($rows) - 1];
            $nextCursor = ['date' => $last['created_at'], 'id' => (int) $last['id']];
        }

        return [
            'items'       => $rows,
            'total'       => $total,
            'limit'       => $limit,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Daftar percakapan: satu baris per chat_jid, berisi pesan terakhirnya.
     *
     * Dikelompokkan di SQL (bukan di PHP) supaya LIMIT berlaku pada jumlah
     * percakapan, bukan jumlah pesan. Chat diurutkan dari yang paling baru.
     *
     * @param array<string,mixed> $q
     */
    public function conversations(array $q): array
    {
        $limit  = max(1, min(200, (int) ($q['limit'] ?? 100)));
        $where  = ['1=1'];
        $params = [];

        if (!empty($q['device_id'])) {
            $where[] = 'device_id = ?';
            $params[] = (int) $q['device_id'];
        }
        // Saluran (@newsletter) dan status (@broadcast) bukan grup maupun
        // kontak personal. Disembunyikan dari daftar percakapan.
        $where[] = "chat_jid NOT LIKE '%@newsletter' AND chat_jid NOT LIKE '%@broadcast'";
        if (!empty($q['chat_type'])) {
            $where[] = $q['chat_type'] === 'group' ? 'chat_jid LIKE ?' : 'chat_jid NOT LIKE ?';
            $params[] = '%@g.us';
        }
        if (!empty($q['search'])) {
            $where[] = '(text LIKE ? OR chat_jid LIKE ? OR sender_name LIKE ?)';
            $like = '%' . (string) $q['search'] . '%';
            array_push($params, $like, $like, $like);
        }

        $w = implode(' AND ', $where);

        $rows = Db::fetchAll(
            "SELECT lm.chat_jid, c.total, c.last_at,
                    lm.text AS last_text, lm.direction AS last_direction,
                    lm.sender_name, lm.sender_phone, lm.sender_jid,
                    lm.device_id, d.device_code,
                    CASE
                        WHEN lm.chat_jid LIKE '%@g.us' THEN ct.display_name
                        ELSE COALESCE(ct.display_name, (
                            SELECT x.sender_name FROM messages x
                            WHERE x.chat_jid = lm.chat_jid AND x.direction = 'in'
                              AND x.sender_name IS NOT NULL AND x.sender_name <> ''
                            ORDER BY x.id DESC LIMIT 1
                        ))
                    END AS chat_name
             FROM (
                 SELECT chat_jid, COUNT(*) AS total,
                        MAX(created_at) AS last_at, MAX(id) AS last_id
                 FROM messages
                 WHERE {$w}
                 GROUP BY chat_jid
                 ORDER BY last_at DESC
                 " . Db::limit($limit, 0) . "
             ) c
             JOIN messages lm ON lm.id = c.last_id
             LEFT JOIN devices d ON d.id = lm.device_id
             LEFT JOIN contacts ct ON ct.jid = lm.chat_jid
             ORDER BY c.last_at DESC",
            $params
        );

        foreach ($rows as $i => $r) {
            $isGroup = strpos((string) $r['chat_jid'], '@g.us') !== false;
            $rows[$i]['total'] = (int) $r['total'];
            $rows[$i]['is_group'] = $isGroup;
            // Nomor untuk chat personal diambil dari chat_jid. sender_jid pesan
            // keluar adalah akun sendiri, jadi tidak boleh dipakai di sini.
            $rows[$i]['pretty_phone'] = !$isGroup && strpos((string) $r['chat_jid'], '@s.whatsapp.net') !== false
                ? Validate::prettyPhone((string) $r['chat_jid'])
                : null;
        }

        return ['items' => $rows, 'limit' => $limit];
    }

    /**
     * @param array<string,mixed> $q
     */
    public function stats(array $q): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($q['device_id'])) {
            $where[] = 'device_id = ?';
            $params[] = (int) $q['device_id'];
        }
        if (!empty($q['date_from'])) {
            $where[] = 'created_at >= ?';
            $params[] = (string) $q['date_from'] . ' 00:00:00';
        }
        if (!empty($q['date_to'])) {
            $where[] = 'created_at <= ?';
            $params[] = (string) $q['date_to'] . ' 23:59:59';
        }

        $w = implode(' AND ', $where);

        $perDay = Db::fetchAll(
            "SELECT DATE(created_at) AS d,
                    SUM(direction = 'in')  AS incoming,
                    SUM(direction = 'out') AS outgoing,
                    COUNT(*) AS total
             FROM messages WHERE {$w}
             GROUP BY DATE(created_at)
             ORDER BY d DESC
             LIMIT 30",
            $params
        );

        $perDevice = Db::fetchAll(
            "SELECT m.device_id, COALESCE(d.name, '(device dihapus)') AS device_name,
                    COALESCE(d.device_code, '-') AS device_code,
                    COUNT(*) AS total,
                    SUM(m.direction = 'out') AS outgoing
             FROM messages m
             LEFT JOIN devices d ON d.id = m.device_id
             WHERE {$w}
             GROUP BY m.device_id, d.name, d.device_code
             ORDER BY total DESC",
            $params
        );

        $topContacts = Db::fetchAll(
            "SELECT sender_jid, MAX(COALESCE(sender_name, '')) AS sender_name,
                    COUNT(*) AS total
             FROM messages WHERE {$w}
             GROUP BY sender_jid
             ORDER BY total DESC
             LIMIT 20",
            $params
        );

        return [
            'per_day'     => $perDay,
            'per_device'  => $perDevice,
            'top_contacts'=> $topContacts,
        ];
    }

    /**
     * Cari pesan masuk dengan id WhatsApp yang sama.
     *
     * Node bisa mengirim ulang pesan yang sama (retry setelah timeout). Tanpa
     * cek ini, balasan yang sama tersimpan dua kali dan diteruskan dua kali.
     * Hanya pesan masuk - id WhatsApp pesan keluar tidak boleh menghalangi.
     */
    public function findIncomingByWaId(string $waId): ?int
    {
        $id = Db::fetchValue(
            "SELECT id FROM messages WHERE direction = 'in' AND wa_message_id = ? ORDER BY id LIMIT 1",
            [$waId]
        );
        return $id === null ? null : (int) $id;
    }

    /**
     * @param array<string,mixed> $data
     * @return int id pesan baru
     */
    public function insertFromGateway(array $data): int
    {
        return Db::transaction(static function (PDO $pdo) use ($data): int {
            $id = Db::insert('messages', [
                'device_id'        => $data['device_id'] ?? null,
                'direction'        => $data['direction'],
                'sender_jid'       => $data['sender_jid'],
                'chat_jid'         => $data['chat_jid'],
                'sender_phone'     => $data['sender_phone'] ?? null,
                'sender_name'      => $data['sender_name'] ?? null,
                'text'             => $data['text'] ?? null,
                'message_type'     => $data['message_type'] ?? 'text',
                'is_reply'         => $data['is_reply'] ?? 0,
                'matched_reply_id' => $data['matched_reply_id'] ?? null,
                'source'           => $data['source'] ?? 'manual',
                'status'           => $data['status'] ?? 'sent',
                'wa_message_id'    => $data['wa_message_id'] ?? null,
                'created_at'       => $data['created_at'] ?? date('Y-m-d H:i:s'),
            ]);

            // Kalau pesan ini berasal dari antrean, update status antrean
            if (!empty($data['queue_id'])) {
                Db::query(
                    'UPDATE message_queue SET message_id = ?, status = ?, sent_at = ?, wa_message_id = ?
                     WHERE id = ?',
                    [
                        $id,
                        $data['direction'] === 'out' ? 'sent' : 'sent',
                        date('Y-m-d H:i:s'),
                        $data['wa_message_id'] ?? null,
                        (int) $data['queue_id'],
                    ]
                );
            }

            if (!empty($data['matched_reply_id'])) {
                Repo::replies()->incrementHit((int) $data['matched_reply_id']);
            }

            return $id;
        });
    }

    /**
     * Riwayat -> binary .xlsx.
     *
     * Batas 10.000 baris dipertahankan dari versi CSV. Tanpa batas, ekspor
     * dari device yang dipakai setahun penuh bisa menghasilkan file yang
     * tidak bisa dibuka Excel.
     *
     * BOM UTF-8 yang dulu ditulis untuk CSV sekarang TIDAK diperlukan:
     * encoding di dalam .xlsx ditentukan oleh header XML-nya, bukan oleh
     * tebakan Excel seperti pada file teks.
     *
     * @param array<string,mixed> $q
     * @return string binary .xlsx
     */
    public function exportXlsx(array $q): string
    {
        $res  = $this->list($q + ['limit' => 10000]);
        $rows = $res['items'];

        $out = [[
            'id', 'waktu', 'device', 'arah', 'sumber', 'status',
            'pengirim_jid', 'nomor', 'nama', 'tipe', 'is_reply', 'teks',
            'chat', 'jenis_chat',
        ]];

        foreach ($rows as $r) {
            $out[] = [
                (string) $r['id'],
                (string) $r['created_at'],
                (string) ($r['device_code'] ?? ''),
                $r['direction'] === 'in' ? 'masuk' : 'keluar',
                (string) $r['source'],
                (string) $r['status'],
                (string) $r['sender_jid'],
                (string) ($r['sender_phone'] ?? ''),
                (string) ($r['sender_name'] ?? ''),
                (string) $r['message_type'],
                ((int) $r['is_reply']) === 1 ? 'ya' : 'tidak',
                // Baris baru di dalam sel bikin laporan riwayat jadi sulit
                // dibaca di Excel, dan tidak menambah informasi apa pun di
                // sini. Dipatahkan jadi satu baris.
                str_replace(["\r\n", "\n"], ' ', (string) $r['text']),
                (string) ($r['chat_name'] ?? ''),
                strpos((string) $r['chat_jid'], '@g.us') !== false ? 'grup' : 'kontak',
            ];
        }

        return Xlsx::write(['Riwayat' => $out]);
    }

    /**
     * Hapus riwayat sesuai filter.
     *
     * WAJIB selalu punya minimal satu filter yang bermakna. Tanpa guard
     * ini, $where tetap ['1=1'] dan hasilnya DELETE FROM messages WHERE 1=1
     * - yaitu menghapus SELURUH riwayat. Filter kosong bukan berarti
     * "hapus semua", itu berarti request-nya tidak lengkap.
     *
     * @param array<string,mixed> $filters
     *
     * @throws ConflictException kalau tidak ada filter yang bisa membatasi
     * @return int jumlah dihapus
     */
    /**
     * Hapus permanen satu balasan Bot (rule manual atau AI) dari riwayat.
     *
     * Hanya pesan keluar dengan source bot/ai yang bisa dihapus. Pesan manual atau
     * pesan masuk tidak lewat sini, supaya riwayat bot tidak bisa dipakai untuk
     * menghapus pesan lain. Mengembalikan jumlah baris yang terhapus (0 atau 1).
     */
    public function deleteBotReply(int $id): int
    {
        return Db::query(
            "DELETE FROM messages WHERE id = ? AND direction = 'out' AND source IN ('bot', 'ai')",
            [$id]
        )->rowCount();
    }

    public function bulkDelete(array $filters): int
    {
        $where  = [];
        $params = [];
        $scope  = [];

        if (!empty($filters['device_id']) && (int) $filters['device_id'] > 0) {
            $where[] = 'device_id = ?';
            $params[] = (int) $filters['device_id'];
            $scope[] = 'device_id';
        }
        if (!empty($filters['before'])) {
            $where[] = 'created_at < ?';
            $params[] = (string) $filters['before'] . ' 23:59:59';
            $scope[] = 'before';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'created_at <= ?';
            $params[] = (string) $filters['date_to'] . ' 23:59:59';
            $scope[] = 'date_to';
        }

        // Tidak ada satu pun filter yang membatasi: JANGAN jalankan DELETE.
        if (empty($where)) {
            throw new ConflictException(
                'Hapus riwayat harus punya filter minimal satu (device, atau rentang tanggal).'
                . ' Menghapus seluruh riwayat tanpa filter sengaja ditolak.'
            );
        }

        return Db::query(
            'DELETE FROM messages WHERE ' . implode(' AND ', $where),
            $params
        )->rowCount();
    }

    /**
     * @return int jumlah dihapus
     */
    public function purgeOlderThan(int $days): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - ($days * 86400));
        return Db::query('DELETE FROM messages WHERE created_at < ?', [$cutoff])->rowCount();
    }
}

// ===========================================================================
// Contacts
// ===========================================================================

final class ContactRepo
{
    /** Kategori tetap: bebas diketik membuat satu kategori terpecah karena salah ketik. */
    public const CATEGORIES = ['pelanggan', 'prospek', 'reseller', 'supplier', 'lainnya'];

    private static bool $categoriesEnsured = false;

    /** Tabel kategori: bawaan dari CATEGORIES, bisa ditambah dari dashboard. */
    private static function ensureCategories(): void
    {
        if (self::$categoriesEnsured) {
            return;
        }
        Db::query("CREATE TABLE IF NOT EXISTS contact_categories (
            value VARCHAR(32) NOT NULL,
            label VARCHAR(64) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (value)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        Db::query("INSERT IGNORE INTO contact_categories (value, label) VALUES
            ('pelanggan', 'Pelanggan'), ('prospek', 'Prospek'), ('reseller', 'Reseller'),
            ('supplier', 'Supplier'), ('lainnya', 'Lainnya')");
        self::$categoriesEnsured = true;
    }

    /** @return array<int,array{value:string,label:string}> */
    public function categories(): array
    {
        self::ensureCategories();
        $rows = Db::fetchAll(
            'SELECT c.value, c.label, c.created_at,
                    (SELECT COUNT(*) FROM contacts k WHERE k.category = c.value) AS usage_count
               FROM contact_categories c ORDER BY c.created_at, c.value'
        );
        return array_map(static function (array $r): array {
            return [
                'value' => (string) $r['value'],
                'label' => (string) $r['label'],
                'created_at' => (string) $r['created_at'],
                'usage' => (int) $r['usage_count'],
                'is_default' => in_array((string) $r['value'], self::CATEGORIES, true),
            ];
        }, $rows);
    }

    /** @return array<int,string> */
    public function categoryValues(): array
    {
        return array_column($this->categories(), 'value');
    }

    /**
     * Tambah kategori baru. Nilai dibuat dari nama (huruf kecil; selain huruf dan
     * angka jadi '_'). Nama yang sama setelah dinormalisasi ditolak.
     *
     * @return array{ok:bool,value?:string,label?:string,error?:string,code?:string}
     */
    public function createCategory(string $label): array
    {
        self::ensureCategories();
        $nama = trim((string) preg_replace('/\s+/', ' ', $label));
        if ($nama === '') {
            return ['ok' => false, 'code' => 'invalid', 'error' => 'Nama kategori wajib diisi.'];
        }
        if (mb_strlen($nama) > 32) {
            return ['ok' => false, 'code' => 'invalid', 'error' => 'Nama kategori maksimal 32 karakter.'];
        }
        $value = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($nama)), '_');
        if ($value === '') {
            return ['ok' => false, 'code' => 'invalid', 'error' => 'Nama kategori harus memuat huruf atau angka.'];
        }
        if (in_array($value, $this->categoryValues(), true)) {
            return ['ok' => false, 'code' => 'duplicate', 'error' => 'Kategori ini sudah ada.'];
        }
        try {
            Db::insert('contact_categories', ['value' => $value, 'label' => $nama, 'created_at' => date('Y-m-d H:i:s')]);
        } catch (PDOException $e) {
            // Dua permintaan dengan nama sama bisa lolos cek di atas bersamaan; primary key yang menolak.
            if ($e->getCode() === '23000') {
                return ['ok' => false, 'code' => 'duplicate', 'error' => 'Kategori ini sudah ada.'];
            }
            throw $e;
        }
        return ['ok' => true, 'value' => $value, 'label' => $nama];
    }

    /**
     * Hapus kategori buatan operator. Ditolak kalau kategori bawaan, tidak ada, atau
     * masih dipakai kontak (pemakainya harus dipindah dulu).
     *
     * @return array{ok:bool,code?:string,error?:string}
     */
    public function deleteCategory(string $value): array
    {
        self::ensureCategories();
        if (in_array($value, self::CATEGORIES, true)) {
            return ['ok' => false, 'code' => 'default', 'error' => 'Kategori bawaan tidak bisa dihapus.'];
        }
        if ((int) Db::fetchValue('SELECT COUNT(*) FROM contact_categories WHERE value = ?', [$value]) === 0) {
            return ['ok' => false, 'code' => 'not_found', 'error' => 'Kategori tidak ditemukan.'];
        }
        $dipakai = (int) Db::fetchValue('SELECT COUNT(*) FROM contacts WHERE category = ?', [$value]);
        if ($dipakai > 0) {
            return ['ok' => false, 'code' => 'in_use', 'error' => 'Kategori masih dipakai ' . $dipakai . ' kontak. Pindahkan kontaknya dulu.'];
        }
        Db::query('DELETE FROM contact_categories WHERE value = ?', [$value]);
        return ['ok' => true];
    }

    /** manual = Contact Management, blast = Blast & Schedule, whatsapp = pesan masuk. */
    public const SOURCES = ['manual', 'blast', 'whatsapp'];

    private static bool $ensured = false;

    /**
     * Tambah kolom source + category kalau belum ada.
     *
     * Dibuat saat dipakai, seperti AiRuleRepo: hosting cPanel jarang
     * menjalankan file migration. Default 'whatsapp' karena semua baris lama
     * berasal dari upsertFromMessage (pesan masuk).
     */
    public function ensureColumns(): void
    {
        if (self::$ensured) {
            return;
        }
        $cols = array_column(Db::fetchAll('SHOW COLUMNS FROM contacts'), 'Field');
        if (!in_array('source', $cols, true)) {
            Db::query("ALTER TABLE contacts ADD COLUMN `source` VARCHAR(16) NOT NULL DEFAULT 'whatsapp' AFTER `is_group`");
        }
        if (!in_array('category', $cols, true)) {
            Db::query('ALTER TABLE contacts ADD COLUMN `category` VARCHAR(32) NULL AFTER `source`');
        }
        if (!in_array('device_id', $cols, true)) {
            Db::query('ALTER TABLE contacts ADD COLUMN `device_id` INT UNSIGNED NULL AFTER `category`');
            // Backfill sekali, hanya saat kolom baru dibuat. Sebelum perbaikan,
            // pesan di grup ikut menyimpan PESERTA grup sebagai kontak pribadi;
            // yang tidak pernah chat langsung ke device ditandai 'group' supaya
            // tidak tampil sebagai "Pesan Masuk". Tidak dihapus: blacklist
            // mencocokkan jid, dan barisnya bisa naik lagi kalau dia chat langsung.
            Db::query(
                "UPDATE contacts c SET c.source = 'group'
                 WHERE c.is_group = 0 AND c.source = 'whatsapp'
                   AND NOT EXISTS (SELECT 1 FROM messages m
                                   WHERE m.direction = 'in' AND m.chat_jid = c.jid)"
            );
            Db::query(
                "UPDATE contacts c
                 JOIN (SELECT chat_jid, MIN(device_id) AS d FROM messages
                       WHERE direction = 'in' GROUP BY chat_jid) x ON x.chat_jid = c.jid
                 SET c.device_id = x.d
                 WHERE c.is_group = 0 AND c.device_id IS NULL"
            );
        }
        self::$ensured = true;
    }

    /**
     * Hitungan kontak pribadi (grup tidak ikut).
     *
     * @return array{total:int, with_name:int, no_name:int}
     */
    public function stats(): array
    {
        $this->ensureColumns();
        $row = Db::fetchOne(
            "SELECT COUNT(*) AS total,
                    SUM(display_name IS NOT NULL AND TRIM(display_name) <> '') AS with_name
             FROM contacts WHERE is_group = 0 AND source <> 'group' AND phone_number IS NOT NULL"
        ) ?? [];
        $total = (int) ($row['total'] ?? 0);
        $with  = (int) ($row['with_name'] ?? 0);
        return ['total' => $total, 'with_name' => $with, 'no_name' => $total - $with];
    }

    /**
     * Kontak baru dari Contact Management. Nomor yang sudah ada ditolak,
     * bukan ditimpa: nama dan sumbernya mungkin sudah dirapikan operator.
     *
     * @return array{ok:bool, error:string, row:array<string,mixed>}
     */
    public function createManual(string $phone, string $name, ?string $category): array
    {
        $this->ensureColumns();
        $jid = $phone . '@s.whatsapp.net';
        if (Db::fetchValue('SELECT id FROM contacts WHERE jid = ? LIMIT 1', [$jid]) !== null) {
            return ['ok' => false, 'error' => 'Nomor ini sudah ada di kontak.', 'row' => []];
        }
        $now = date('Y-m-d H:i:s');
        $id  = Db::insert('contacts', [
            'jid'          => $jid,
            'phone_number' => $phone,
            'display_name' => $name !== '' ? mb_substr($name, 0, 191) : null,
            'is_group'     => 0,
            'source'       => 'manual',
            'category'     => $category,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
        return ['ok' => true, 'error' => '', 'row' => $this->findById($id) ?? []];
    }

    /**
     * Simpan nomor tujuan Blast & Schedule ke kontak.
     *
     * Kontak yang sudah ada TIDAK ditimpa nama maupun sumbernya - hanya nama
     * yang masih kosong yang diisi. Nomor tanpa nama disimpan NULL dan tampil
     * "No Name". Kegagalan di sini hanya dicatat: kampanye sudah tersimpan,
     * dan gagal menyimpan kontak tidak boleh membuat blast tampak gagal.
     *
     * @param array<int,array<string,mixed>> $items [['phone' => '62..', 'name' => ''], ...]
     * @param int|null $deviceId device pengirim blast; tidak menimpa device yang sudah tercatat
     */
    public function saveFromBlast(array $items, ?int $deviceId = null): void
    {
        try {
            $this->ensureColumns();
            $now = date('Y-m-d H:i:s');
            foreach ($items as $it) {
                $phone = (string) ($it['phone'] ?? '');
                if ($phone === '') {
                    continue;
                }
                $name = trim((string) ($it['name'] ?? ''));
                Db::query(
                    "INSERT INTO contacts (jid, phone_number, display_name, is_group, source, device_id, created_at, updated_at)
                     VALUES (?, ?, ?, 0, 'blast', ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        display_name = IF(display_name IS NULL OR TRIM(display_name) = '',
                                          VALUES(display_name), display_name),
                        phone_number = COALESCE(phone_number, VALUES(phone_number)),
                        device_id    = COALESCE(device_id, VALUES(device_id)),
                        updated_at   = VALUES(updated_at)",
                    [$phone . '@s.whatsapp.net', $phone, $name !== '' ? mb_substr($name, 0, 191) : null,
                     $deviceId, $now, $now]
                );
            }
        } catch (Throwable $e) {
            error_log('[wagw-contacts] simpan dari blast gagal: ' . $e->getMessage());
        }
    }

    /**
     * Simpan pengirim pesan masuk sebagai kontak - HANYA kalau dia chat
     * langsung ke nomor device (chat pribadi).
     *
     * Pesan di grup membawa sender_jid personal; kalau ikut disimpan, semua
     * peserta grup tampil sebagai "Pesan Masuk" padahal tidak pernah
     * menghubungi device. Kontak lama bersumber 'group' naik jadi 'whatsapp'
     * begitu dia benar-benar chat langsung.
     */
    public function recordIncoming(string $senderJid, string $chatJid, string $name, ?string $phone, int $deviceId): void
    {
        if ($senderJid === '' || preg_match('/@(g\.us|newsletter|broadcast)$/', $chatJid)) {
            return;
        }
        try {
            $this->ensureColumns();
            $now  = date('Y-m-d H:i:s');
            $name = trim($name);
            $jid  = $this->canonicalJid($senderJid, $phone);
            Db::query(
                "INSERT INTO contacts (jid, phone_number, display_name, is_group, source, device_id,
                                       last_message_at, message_count, created_at, updated_at)
                 VALUES (?, ?, ?, 0, 'whatsapp', ?, ?, 1, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    phone_number    = COALESCE(VALUES(phone_number), phone_number),
                    display_name    = IF(VALUES(display_name) IS NOT NULL AND VALUES(display_name) != '',
                                         VALUES(display_name), display_name),
                    source          = IF(source = 'group', 'whatsapp', source),
                    device_id       = COALESCE(device_id, VALUES(device_id)),
                    last_message_at = VALUES(last_message_at),
                    message_count   = message_count + 1,
                    updated_at      = VALUES(updated_at)",
                [$jid, $phone ?: null, $name !== '' ? mb_substr($name, 0, 191) : null,
                 $deviceId > 0 ? $deviceId : null, $now, $now, $now]
            );
        } catch (Throwable $e) {
            error_log('[wagw-contacts] simpan pesan masuk gagal: ' . $e->getMessage());
        }
    }

    /**
     * Kunci kontak = JID nomor (628..@s.whatsapp.net) kalau nomornya diketahui.
     *
     * Kalau @lid dipakai sebagai kunci, orang yang sama tersimpan dua kali:
     * sekali dari chat (@lid) dan sekali dari blast (nomor). Baris @lid lama
     * dipindah ke JID nomor; kalau JID nomor sudah ada, keduanya digabung dan
     * blacklist / nama / kategori dari baris @lid ikut terbawa.
     */
    private function canonicalJid(string $senderJid, ?string $phone): string
    {
        if (!$phone || substr($senderJid, -4) !== '@lid') {
            return $senderJid;
        }
        $pnJid = $phone . '@s.whatsapp.net';
        $lidId = Db::fetchValue('SELECT id FROM contacts WHERE jid = ? LIMIT 1', [$senderJid]);
        if ($lidId === null) {
            return $pnJid;
        }
        $pnId = Db::fetchValue('SELECT id FROM contacts WHERE jid = ? LIMIT 1', [$pnJid]);
        if ($pnId === null) {
            Db::query('UPDATE contacts SET jid = ?, phone_number = ? WHERE id = ?', [$pnJid, $phone, (int) $lidId]);
            return $pnJid;
        }
        Db::query(
            "UPDATE contacts p JOIN contacts l ON l.id = ?
             SET p.is_blacklisted = GREATEST(p.is_blacklisted, l.is_blacklisted),
                 p.display_name   = COALESCE(NULLIF(TRIM(p.display_name), ''), l.display_name),
                 p.category       = COALESCE(p.category, l.category),
                 p.device_id      = COALESCE(p.device_id, l.device_id)
             WHERE p.id = ?",
            [(int) $lidId, (int) $pnId]
        );
        Db::query('DELETE FROM contacts WHERE id = ?', [(int) $lidId]);
        return $pnJid;
    }

    public function delete(int $id): void
    {
        Db::query('DELETE FROM contacts WHERE id = ?', [$id]);
    }

    /**
     * @param array<string,mixed> $q
     */
    public function list(array $q): array
    {
        $this->ensureColumns();
        $limit  = max(1, min(500, (int) ($q['limit'] ?? 100)));
        $offset = max(0, (int) ($q['offset'] ?? 0));

        $where  = ['1=1'];
        $params = [];

        if (isset($q['personal']) && (string) $q['personal'] === '1') {
            // 'group' = peserta grup yang tidak pernah chat langsung ke device.
            // Tanpa nomor (@lid yang belum terbaca) tidak tampil: nomor wajib
            // terlihat di Contact Management, dan tanpa nomor tidak bisa diblast.
            $where[] = "is_group = 0 AND source <> 'group' AND phone_number IS NOT NULL";
        }
        if (!empty($q['source']) && in_array((string) $q['source'], self::SOURCES, true)) {
            $where[] = 'source = ?';
            $params[] = (string) $q['source'];
        }
        if (!empty($q['category']) && in_array((string) $q['category'], self::CATEGORIES, true)) {
            $where[] = 'category = ?';
            $params[] = (string) $q['category'];
        }
        if (!empty($q['search'])) {
            $where[] = '(display_name LIKE ? OR phone_number LIKE ? OR jid LIKE ?)';
            $like = '%' . (string) $q['search'] . '%';
            array_push($params, $like, $like, $like);
        }
        Validate::dateRangeWhere($q, 'created_at', $where, $params);
        if (isset($q['blacklisted']) && $q['blacklisted'] !== '') {
            $where[] = 'is_blacklisted = ?';
            $params[] = ((int) $q['blacklisted']) === 1 ? 1 : 0;
        }
        if (isset($q['no_phone']) && $q['no_phone'] === '1') {
            $where[] = 'phone_number IS NULL';
        }
        if (!empty($q['sort'])) {
            $allowedSort = ['last_message_at', 'display_name', 'message_count', 'created_at'];
            $sort = in_array((string) $q['sort'], $allowedSort, true) ? (string) $q['sort'] : 'last_message_at';
            $dir  = (($q['dir'] ?? 'desc') === 'asc') ? 'ASC' : 'DESC';
            // dibungkus di dalam ORDER BY yang sudah disanitasi whitelist
            $orderBy = "ORDER BY {$sort} {$dir}";
        } else {
            $orderBy = 'ORDER BY last_message_at DESC, id DESC';
        }

        $w = implode(' AND ', $where);

        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM contacts WHERE {$w}", $params);

        $rows = Db::fetchAll(
            "SELECT * FROM contacts WHERE {$w} {$orderBy} " . Db::limit($limit, $offset),
            $params
        );

        // Nama device diambil terpisah, bukan JOIN: kolom WHERE di atas tidak
        // berprefix, dan devices juga punya name / phone_number.
        $devIds = array_values(array_unique(array_filter(array_map(static function ($r) {
            return (int) ($r['device_id'] ?? 0);
        }, $rows))));
        $devNames = [];
        if ($devIds) {
            $in = implode(',', array_fill(0, count($devIds), '?'));
            foreach (Db::fetchAll("SELECT id, name FROM devices WHERE id IN ({$in})", $devIds) as $d) {
                $devNames[(int) $d['id']] = (string) $d['name'];
            }
        }

        foreach ($rows as $i => $r) {
            $rows[$i]['device_name'] = $devNames[(int) ($r['device_id'] ?? 0)] ?? null;
            $rows[$i]['pretty_phone'] = $r['phone_number'] !== null
                ? Validate::prettyPhone((string) $r['phone_number'])
                : null;
            $rows[$i]['is_lid'] = strpos((string) $r['jid'], '@lid') !== false;
            // Nama fallback: kalau WA tidak punya nama, tampilkan 0xx
            if (empty($r['display_name'])) {
                $rows[$i]['display_name'] = $rows[$i]['pretty_phone'] ?? ('Nomor tidak tersedia');
                $rows[$i]['name_is_fallback'] = true;
            }
        }

        return ['items' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById($id): ?array
    {
        return Db::fetchOne('SELECT * FROM contacts WHERE id = ? LIMIT 1', [(int) $id]);
    }

    public function isBlacklisted(string $jid): bool
    {
        $v = Db::fetchValue('SELECT is_blacklisted FROM contacts WHERE jid = ? LIMIT 1', [$jid]);
        return (int) $v === 1;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $patch): array
    {
        if (!empty($patch)) {
            $patch['updated_at'] = date('Y-m-d H:i:s');
            Db::update('contacts', $id, $patch);
        }
        return $this->findById($id) ?? [];
    }

    /**
     * Auto-upsert kontak setiap ada pesan masuk.
     * Nama diambil berjenjang: businessName -> verifiedName -> pushName.
     * Kalau semuanya kosong, tetap disimpan - UI nanti pakai fallback 0xx.
     *
     * @param array<string,mixed> $data
     */
    public function upsertFromMessage(array $data): void
    {
        $jid = (string) $data['jid'];
        $now = date('Y-m-d H:i:s');

        $isGroup = strpos($jid, '@g.us') !== false;
        $name    = trim((string) ($data['sender_name'] ?? ''));

        try {
            Db::query(
                'INSERT INTO contacts (jid, phone_number, display_name, is_group,
                                       last_message_at, message_count, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    phone_number    = COALESCE(VALUES(phone_number), phone_number),
                    display_name    = IF(VALUES(display_name) IS NOT NULL AND VALUES(display_name) != \'\',
                                         VALUES(display_name), display_name),
                    is_group        = VALUES(is_group),
                    last_message_at = VALUES(last_message_at),
                    message_count   = message_count + 1,
                    updated_at      = VALUES(updated_at)',
                [
                    $jid,
                    $data['sender_phone'] ?: null,
                    $name !== '' ? mb_substr($name, 0, 191) : null,
                    $isGroup ? 1 : 0,
                    $now,
                    $now,
                    $now,
                ]
            );
        } catch (Throwable $e) {
            error_log('[wagw-contacts] upsert gagal: ' . $e->getMessage());
        }
    }

    /**
     * Simpan nama grup dari groupFetchAllParticipating(). Dipanggil sekali
     * saat sambungan terbuka, supaya grup lama langsung punya nama tanpa
     * menunggu pesan baru.
     *
     * @param array<int,mixed> $groups  [['jid' => ..., 'name' => ...], ...]
     */
    public function upsertGroupNames(array $groups): int
    {
        $now   = date('Y-m-d H:i:s');
        $saved = 0;

        foreach ($groups as $g) {
            $jid  = is_array($g) ? (string) ($g['jid'] ?? '') : '';
            $name = is_array($g) ? trim((string) ($g['name'] ?? '')) : '';
            if (strpos($jid, '@g.us') === false || $name === '') {
                continue;
            }

            try {
                Db::query(
                    'INSERT INTO contacts (jid, display_name, is_group, message_count, created_at, updated_at)
                     VALUES (?, ?, 1, 0, ?, ?)
                     ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), is_group = 1',
                    [$jid, mb_substr($name, 0, 191), $now, $now]
                );
                $saved++;
            } catch (Throwable $e) {
                error_log('[wagw-contacts] upsert grup gagal: ' . $e->getMessage());
            }
        }

        return $saved;
    }
}

// ===========================================================================
// Command queue (PHP tulis, Node tarik)
// ===========================================================================

final class CommandRepo
{
    /**
     * @param array<string,mixed> $payload
     * @return int id command
     */
    public function enqueue(string $deviceCode, string $command, array $payload): int
    {
        $allowed = ['create_session', 'delete_session', 'restart_session',
                    'rename_session', 'send_message', 'refresh_qr',
                    'backup_session', 'restore_session'];
        if (!in_array($command, $allowed, true)) {
            throw new InvalidArgumentException('Command tidak dikenal: ' . $command);
        }

        return Db::insert('command_queue', [
            'device_code' => $deviceCode,
            'command'     => $command,
            'payload'     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status'      => 'pending',
            'priority'    => $payload['priority'] ?? 100,
            'created_by'  => $payload['created_by'] ?? ($_SESSION['user_id'] ?? null),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Ambil dan KLIM command secara atomik.
     *
     * Ini inti anti-race: Node yang berhasil UPDATE ... WHERE status='pending'
     * dengan rowCount() > 0 adalah pemilik command. Dua Node paralel tidak
     * akan mendapat command yang sama.
     *
     * @return array<int,array<string,mixed>>
     */
    public function claim(int $limit, string $deviceCode = ''): array
    {
        $timeout = Settings::getInt('CLAIM_TIMEOUT_SEC', 60);
        $stale   = date('Y-m-d H:i:s', time() - $timeout);

        // Reclaim command yatim dari Node yang mati saat memproses
        $reclaimParams = [$stale];
        $reclaimWhere  = "status = 'processing' AND claimed_at IS NOT NULL AND claimed_at < ?";
        if ($deviceCode !== '') {
            $reclaimWhere .= ' AND device_code = ?';
            $reclaimParams[] = $deviceCode;
        }

        Db::query(
            "UPDATE command_queue SET status = 'pending', claimed_at = NULL
             WHERE {$reclaimWhere}",
            $reclaimParams
        );

        $out = [];

        for ($i = 0; $i < $limit; $i++) {
            // 1. Cari kandidat
            $where  = "status = 'pending'";
            $params = [];
            if ($deviceCode !== '') {
                $where .= ' AND device_code = ?';
                $params[] = $deviceCode;
            }

            $candidate = Db::fetchOne(
                "SELECT id FROM command_queue WHERE {$where}
                 ORDER BY priority ASC, id ASC LIMIT 1",
                $params
            );

            if ($candidate === null) {
                break;
            }

            // 2. Klaim atomik. Kalau rowCount() == 0, ada Node lain yang
            //    lebih duluan mengambilnya - coba kandidat berikutnya.
            $claimed = Db::query(
                "UPDATE command_queue
                 SET status = 'processing', claimed_at = ?, attempts = attempts + 1
                 WHERE id = ? AND status = 'pending'",
                [date('Y-m-d H:i:s'), $candidate['id']]
            )->rowCount();

            if ($claimed === 0) {
                continue;
            }

            $row = Db::fetchOne('SELECT * FROM command_queue WHERE id = ?', [$candidate['id']]);
            if ($row === null) {
                continue;
            }

            $row['payload'] = json_decode((string) $row['payload'], true) ?: [];
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param mixed $result
     * @return array<string,mixed>|null
     */
    public function ack(int $id, bool $ok, string $error = '', $result = null): ?array
    {
        $cmd = Db::fetchOne('SELECT * FROM command_queue WHERE id = ? LIMIT 1', [$id]);
        if ($cmd === null) {
            return null;
        }

        $maxAttempts = Settings::maxRetryAttempts();

        if ($ok) {
            $status = 'done';
        } else {
            $status = ((int) $cmd['attempts']) >= $maxAttempts ? 'failed' : 'pending';
        }

        Db::update('command_queue', $id, [
            'status'       => $status,
            'last_error'   => $error !== '' ? mb_substr($error, 0, 255) : null,
            'result'       => $result !== null ? json_encode($result, JSON_UNESCAPED_UNICODE) : null,
            'processed_at' => date('Y-m-d H:i:s'),
            // Kalau mau retry lagi, lepas claimed_at supaya bisa diklaim lagi
            'claimed_at'   => $status === 'pending' ? null : $cmd['claimed_at'],
        ]);

        return Db::fetchOne('SELECT * FROM command_queue WHERE id = ? LIMIT 1', [$id]);
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function list(int $limit, ?string $status = null): array
    {
        $where  = ['1=1'];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $w = implode(' AND ', $where);

        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM command_queue WHERE {$w}", $params);

        $items = Db::fetchAll(
            "SELECT * FROM command_queue WHERE {$w} ORDER BY id DESC " . Db::limit($limit, 0),
            $params
        );

        foreach ($items as $i => $it) {
            $items[$i]['payload'] = json_decode((string) $it['payload'], true) ?: [];
            $items[$i]['result']  = $items[$i]['result'] !== null
                ? (json_decode((string) $items[$i]['result'], true) ?: $items[$i]['result'])
                : null;
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Bersihkan command selesai yang sudah lama (dipanggil dari cron).
     * @return int jumlah dihapus
     */
    public function purgeOld(int $keepDays = 7): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - ($keepDays * 86400));
        return Db::query(
            "DELETE FROM command_queue WHERE status IN ('done','failed') AND created_at < ?",
            [$cutoff]
        )->rowCount();
    }
}

// ===========================================================================
// Message queue (antrean kirim persisten)
// ===========================================================================

final class QueueRepo
{
    /**
     * @param array<string,mixed> $data
     * @return int id antrean
     */
    public function enqueue(array $data): int
    {
        return Db::insert('message_queue', [
            'device_code'      => $data['device_code'],
            'target_jid'       => $data['target_jid'],
            'target_phone'     => $data['target_phone'] ?? null,
            'text'             => $data['text'],
            'message_type'     => $data['message_type'] ?? 'text',
            'source'           => $data['source'] ?? 'manual',
            'status'           => 'pending',
            'priority'         => $data['priority'] ?? 100,
            'next_attempt_at'  => date('Y-m-d H:i:s'),
            'created_by'       => $data['created_by'] ?? null,
            'created_at'       => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string,mixed> $q
     */
    public function list(array $q): array
    {
        $limit  = max(1, min(200, (int) ($q['limit'] ?? 50)));
        $offset = max(0, (int) ($q['offset'] ?? 0));

        $where  = ['1=1'];
        $params = [];

        if (!empty($q['device_code'])) {
            $where[] = 'device_code = ?';
            $params[] = (string) $q['device_code'];
        }
        if (!empty($q['status'])) {
            $where[] = 'status = ?';
            $params[] = (string) $q['status'];
        }
        if (!empty($q['source'])) {
            $where[] = 'source = ?';
            $params[] = (string) $q['source'];
        }
        if (!empty($q['q'])) {
            $like = '%' . addcslashes((string) $q['q'], '%_\\') . '%';
            $where[] = '(text LIKE ? OR target_phone LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }
        Validate::dateRangeWhere($q, 'created_at', $where, $params);

        $w = implode(' AND ', $where);

        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM message_queue WHERE {$w}", $params);
        $rows  = Db::fetchAll(
            "SELECT * FROM message_queue WHERE {$w} ORDER BY id DESC " . Db::limit($limit, $offset),
            $params
        );

        return ['items' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    /**
     * Klaim pesan pending secara ATOMIK (dipakai worker Node.js).
     *
     * Sama polanya dengan CommandRepo::claim(): cari kandidat, lalu UPDATE
     * bersyarat. Kalau rowCount() == 0 berarti ada worker lain yang lebih
     * duluan mengambilnya, jadi lanjut ke kandidat berikutnya.
     *
     * @return array<int,array<string,mixed>>
     */
    public function claimPending(int $limit, string $deviceCode = ''): array
    {
        $timeout = Settings::getInt('CLAIM_TIMEOUT_SEC', 60);
        $stale   = date('Y-m-d H:i:s', time() - $timeout);

        // Reclaim pesan yatim dari Node yang mati saat memproses
        $reclaimWhere  = "status = 'processing' AND claimed_at IS NOT NULL AND claimed_at < ?";
        $reclaimParams = [$stale];
        if ($deviceCode !== '') {
            $reclaimWhere .= ' AND device_code = ?';
            $reclaimParams[] = $deviceCode;
        }

        Db::query(
            "UPDATE message_queue
             SET status = 'pending', claimed_at = NULL, next_attempt_at = ?
             WHERE {$reclaimWhere}",
            array_merge([date('Y-m-d H:i:s')], $reclaimParams)
        );

        $out = [];

        for ($i = 0; $i < $limit; $i++) {
            $where  = "status = 'pending' AND (next_attempt_at IS NULL OR next_attempt_at <= ?)";
            $params = [date('Y-m-d H:i:s')];
            if ($deviceCode !== '') {
                $where .= ' AND device_code = ?';
                $params[] = $deviceCode;
            }

            $candidate = Db::fetchOne(
                "SELECT id FROM message_queue WHERE {$where}
                 ORDER BY priority ASC, id ASC LIMIT 1",
                $params
            );

            if ($candidate === null) {
                break;
            }

            // CATATAN: attempts TIDAK dinaikkan di sini. Kolom itu adalah
            // budget retry untuk kegagalan pengiriman, dan itu diurus
            // markResult(). Kalau naik saat klaim, pesan yang hanya ditunda
            // karena device offline akan menghabiskan budget-nya tanpa
            // pernah mencoba kirim.
            $claimed = Db::query(
                "UPDATE message_queue
                 SET status = 'processing', claimed_at = ?
                 WHERE id = ? AND status = 'pending'",
                [date('Y-m-d H:i:s'), $candidate['id']]
            )->rowCount();

            if ($claimed === 0) {
                continue;
            }

            $row = Db::fetchOne('SELECT * FROM message_queue WHERE id = ?', [$candidate['id']]);
            if ($row !== null) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Tandai pesan gagal / jadwalkan retry.
     *
     * Dipakai worker kalau sendMessage throws. Kalau attempts masih di bawah
     * MAX_RETRY_ATTEMPTS, status dikembalikan ke pending dengan tundaan
     * exponensial supaya tidak membanjiri server saat WhatsApp down.
     */
    public function markResult(int $id, bool $ok, string $error = ''): void
    {
        if ($ok) {
            // Status 'sent' diurus oleh reportMessage (lewat queue_id),
            // tapi tetap defensif kalau worker memanggil ini tanpa report.
            Db::query(
                "UPDATE message_queue
                 SET status = 'sent', sent_at = ?, error = NULL, claimed_at = NULL
                 WHERE id = ?",
                [date('Y-m-d H:i:s'), $id]
            );
            return;
        }

        $max = Settings::maxRetryAttempts();

        // Ini kegagalan pengiriman sungguhan, jadi barulah attempts naik.
        $attempts = Db::transaction(static function (PDO $pdo) use ($id) {
            Db::query('UPDATE message_queue SET attempts = attempts + 1 WHERE id = ?', [$id]);
            return (int) Db::fetchValue('SELECT attempts FROM message_queue WHERE id = ?', [$id]);
        });

        if ($attempts >= $max) {
            Db::query(
                "UPDATE message_queue
                 SET status = 'failed', error = ?, claimed_at = NULL
                 WHERE id = ?",
                [mb_substr($error, 0, 255), $id]
            );
            return;
        }

        // Backoff antar percobaan: 10s, 40s, 90s, lalu tetap 90s.
//
// Catatan: ini SEBELUMNYA menulis `Math.pow(...)` yang itu JavaScript, bukan
// PHP. PHP tidak punya fungsi Math, jadi baris itu menambah warning dan
// $delaySeconds jadi non-numeric - artinya pesan yang gagal kirim TIDAK PERNAH
// dijadwalkan ulang dengan jeda yang benar. Dipakai (4 ** ($attempts - 1)),
// fungsi pangkat PHP. Dibatasi dulu supaya attempts yang sangat besar tidak
// jadi INF.
$step  = min((int) $attempts, 5);
$delaySeconds = min(10 * (4 ** max(0, $step - 1)), 90);

Db::query(
            "UPDATE message_queue
             SET status = 'pending', error = ?, claimed_at = NULL,
                 next_attempt_at = ?
             WHERE id = ?",
            [
                mb_substr($error, 0, 255),
                date('Y-m-d H:i:s', time() + $delaySeconds),
                $id,
            ]
        );
    }

    /**
     * @param string|null $source batasi ke satu sumber (mis. 'manual'); null = semua
     * @return array<string,int>
     */
    public function stats(?string $source = null): array
    {
        $rows = $source === null
            ? Db::fetchAll('SELECT status, COUNT(*) AS c FROM message_queue GROUP BY status')
            : Db::fetchAll('SELECT status, COUNT(*) AS c FROM message_queue WHERE source = ? GROUP BY status', [$source]);

        $out = [
            'pending' => 0, 'processing' => 0, 'sent' => 0,
            'failed' => 0, 'cancelled' => 0, 'total' => 0,
        ];

        foreach ($rows as $r) {
            $out[(string) $r['status']] = (int) $r['c'];
            $out['total'] += (int) $r['c'];
        }

        return $out;
    }

    /**
     * Batalkan antrean yang menggantung terlalu lama.
     * @return int jumlah dibatalkan
     */
    public function cancelStale(int $olderThanSec): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - $olderThanSec);
        return Db::query(
            "UPDATE message_queue
             SET status = 'failed', error = 'Terlalu lama diproses (kemungkinan Node mati).'
             WHERE status = 'processing' AND claimed_at IS NOT NULL AND claimed_at < ?",
            [$cutoff]
        )->rowCount();
    }
}

// ===========================================================================
// WA SCHEDULE
// ===========================================================================

/**
 * Repository untuk scheduled_messages (WA SCHEDULE).
 *
 * Bedanya dengan QueueRepo: di sini baris BELUM layak kirim. Baris hanya
 * dipindahkan ke message_queue oleh dispatcher Node.js saat scheduled_at
 * sudah tercapai - itu yang membuat "0852..., pesan apa, kapan" bekerja.
 */
final class ScheduleRepo
{
    /** Status yang masih bisa diubah / dibatalkan user. */
    public const OPEN_STATUS = 'pending';

    /**
     * Simpan banyak item jadwal sekaligus (hasil import XLS).
     *
     * Satu transaksi untuk seluruh batch: kalau insert baris ke-40 gagal,
     * tidak boleh ada 39 pesan yang sudah tersimpan dan terpakai separuh -
     * user akan mengira seluruh file masuk, padahal 90 baris hilang.
     *
     * @param array<int,array<string,mixed>> $items item dari Schedule::itemFromRow()
     * @return array<int,int> daftar id yang dibuat
     */
    public function createBulk(array $items, array $common): array
    {
        if ($items === []) {
            return [];
        }

        $deviceCode = (string) ($common['device_code'] ?? '');
        $batchCode  = (string) ($common['batch_code'] ?? '');
        $createdBy  = $common['created_by'] ?? null;
        $gapMin     = (int) ($common['delay_min_sec'] ?? Schedule::GAP_MIN_DEFAULT);
        $gapMax     = (int) ($common['delay_max_sec'] ?? Schedule::GAP_MAX_DEFAULT);
        $now        = date('Y-m-d H:i:s');

        return Db::transaction(static function () use (
            $items, $deviceCode, $batchCode, $createdBy, $gapMin, $gapMax, $now
        ) {
            $ids = [];
            foreach ($items as $item) {
                $d = $item['data'];
                $ids[] = Db::insert('scheduled_messages', [
                    'device_code'   => $deviceCode,
                    'target_phone'  => $d['target_phone'],
                    'target_jid'    => $d['target_jid'],
                    'text'          => $d['text'],
                    'scheduled_at'  => $d['scheduled_at'],
                    'delay_min_sec' => $gapMin,
                    'delay_max_sec' => $gapMax,
                    'status'        => self::OPEN_STATUS,
                    'batch_code'    => $batchCode !== '' ? $batchCode : null,
                    'import_row'    => isset($item['row']) ? (int) $item['row'] : null,
                    'created_by'    => $createdBy,
                    'created_at'    => $now,
                ]);
            }
            return $ids;
        });
    }

    /**
     * @param array<string,mixed> $q filter: device_code, status, batch_code,
     *                              date_from, date_to, limit, offset
     */
    public function list(array $q): array
    {
        $limit  = max(1, min(200, (int) ($q['limit'] ?? 50)));
        $offset = max(0, (int) ($q['offset'] ?? 0));

        [$where, $params] = self::buildWhere($q);

        $total = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM scheduled_messages WHERE {$where}",
            $params
        );
        $rows = Db::fetchAll(
            "SELECT * FROM scheduled_messages WHERE {$where}
             ORDER BY scheduled_at ASC, id ASC " . Db::limit($limit, $offset),
            $params
        );

        return ['items' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function findById(int $id): ?array
    {
        return Db::fetchOne('SELECT * FROM scheduled_messages WHERE id = ?', [$id]);
    }

    /**
     * Klaim jadwal yang sudah waktunya tiba (dipanggil dispatcher Node.js).
     *
     * ATOMIK, pola sama dengan CommandRepo::claim() dan QueueRepo::claimPending():
     * pilih kandidat, lalu UPDATE bersyarat WHERE status='pending'. Kalau
     * rowCount()==0 berarti ada proses lain yang lebih dulu mengambilnya.
     *
     * Kenapa harus atomik: kalau dua Node (atau satu Node dengan dua loop)
     * sama-sama melihat jadwal yang due, keduanya akan memindahkan baris
     * yang sama ke message_queue - pesan terkirim DUA KALI. Untuk pesan
     * promosi ke pelanggan, dua kali kirim berarti nomor langsung memblokir.
     *
     * @return array<int,array<string,mixed>> baris yang SUDAH berstatus 'queued'
     */
    public function claimDue(int $limit, ?string $now = null): array
    {
        $limit = max(1, min(200, $limit));
        $at    = $now ?? date('Y-m-d H:i:s');

        $claimed = [];

        for ($i = 0; $i < $limit; $i++) {
            $candidate = Db::fetchOne(
                "SELECT id FROM scheduled_messages
                 WHERE status = 'pending' AND scheduled_at <= ?
                 ORDER BY scheduled_at ASC, id ASC LIMIT 1",
                [$at]
            );

            if ($candidate === null) {
                break;
            }

            $rows = Db::query(
                "UPDATE scheduled_messages
                 SET status = 'queued', dispatched_at = ?
                 WHERE id = ? AND status = 'pending'",
                [$at, $candidate['id']]
            )->rowCount();

            if ($rows === 0) {
                continue;   // diambil proses lain, coba kandidat berikutnya
            }

            $row = Db::fetchOne(
                'SELECT * FROM scheduled_messages WHERE id = ?',
                [$candidate['id']]
            );
            if ($row !== null) {
                $claimed[] = $row;
            }
        }

        return $claimed;
    }

    /**
     * Pindahkan jadwal yang sudah waktunya ke message_queue - dengan pengaman.
     *
     * Dipanggil Node (POST /gateway/schedules/dispatch), bukan browser, jadi
     * jalan terus walau dashboard ditutup. Sebelum sebuah pesan masuk antrean:
     *   1. Nomor blacklist (termasuk yang membalas STOP setelah dijadwalkan)
     *      -> dibatalkan, tidak dikirim.
     *   2. Kuota device per menit / per jam dan kuota per penerima per jam
     *      -> DITUNDA: kembali pending dengan jadwal mundur. Tidak dibuang,
     *      jadi blast tetap selesai, hanya lebih lambat.
     * Dulu batas ini hanya dicek di WA Sender; blast lolos tanpa batas.
     *
     * Kuota menghitung antrean yang belum gagal/batal (pending + processing +
     * sent): pesan yang baru masuk antrean pasti akan terkirim, jadi harus
     * ikut terhitung - kalau tidak, satu dispatch bisa memasukkan 200 pesan
     * sekaligus tanpa pernah menyentuh batas.
     *
     * @return array{dispatched:int, skipped:int, failed:int, deferred:int}
     */
    public function dispatchDue(int $limit, ?string $now = null): array
    {
        $at      = $now ?? date('Y-m-d H:i:s');
        $claimed = $this->claimDue($limit, $at);
        $stats   = ['dispatched' => 0, 'skipped' => 0, 'failed' => 0, 'deferred' => 0];
        if ($claimed === []) {
            return $stats;
        }

        $perMinute = max(1, Settings::getInt('MAX_MESSAGES_PER_MINUTE', 20));
        $perHour   = max(1, Settings::getInt('MAX_MESSAGES_PER_HOUR', 500));
        $perTarget = max(1, Settings::getInt('MAX_PER_RECIPIENT_HOUR', 10));
        $minuteAgo = date('Y-m-d H:i:s', strtotime($at) - 60);
        $hourAgo   = date('Y-m-d H:i:s', strtotime($at) - 3600);
        $live      = "status IN ('pending','processing','sent')";

        // next_attempt_at terakhir per device: pesan berikutnya dijadwalkan
        // relatif terhadap ini, bukan terhadap "sekarang".
        $lastAt = [];

        foreach ($claimed as $row) {
            $id   = (int) $row['id'];
            $code = (string) $row['device_code'];
            $jid  = (string) $row['target_jid'];

            if (Repo::devices()->findByCode($code) === null) {
                $this->markResult($id, false, 'Device ' . $code . ' tidak ada atau sudah dihapus. '
                    . 'Jadwal dibatalkan - pilih device lain lalu import ulang.');
                $stats['skipped']++;
                continue;
            }

            if ($jid !== '' && Repo::contacts()->isBlacklisted($jid)) {
                Db::query(
                    "UPDATE scheduled_messages SET status = 'cancelled', error = ? WHERE id = ?",
                    ['Nomor di-blacklist (minta berhenti / STOP) - tidak dikirim.', $id]
                );
                $stats['skipped']++;
                continue;
            }

            $wait = 0;
            $why  = '';
            $cMin = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM message_queue WHERE device_code = ? AND {$live} AND created_at >= ?",
                [$code, $minuteAgo]
            );
            if ($cMin >= $perMinute) {
                $wait = 60;
                $why  = "Kuota {$perMinute} pesan/menit per device tercapai, ditunda.";
            } else {
                $cHour = (int) Db::fetchValue(
                    "SELECT COUNT(*) FROM message_queue WHERE device_code = ? AND {$live} AND created_at >= ?",
                    [$code, $hourAgo]
                );
                if ($cHour >= $perHour) {
                    $wait = 600;
                    $why  = "Kuota {$perHour} pesan/jam per device tercapai, ditunda.";
                } elseif ($jid !== '') {
                    $cTarget = (int) Db::fetchValue(
                        "SELECT COUNT(*) FROM message_queue
                         WHERE device_code = ? AND target_jid = ? AND {$live} AND created_at >= ?",
                        [$code, $jid, $hourAgo]
                    );
                    if ($cTarget >= $perTarget) {
                        $wait = 600;
                        $why  = "Kuota {$perTarget} pesan/jam ke nomor ini tercapai, ditunda.";
                    }
                }
            }
            if ($wait > 0) {
                Db::query(
                    "UPDATE scheduled_messages
                     SET status = 'pending', dispatched_at = NULL, scheduled_at = ?, error = ?
                     WHERE id = ?",
                    [date('Y-m-d H:i:s', strtotime($at) + $wait), $why, $id]
                );
                $stats['deferred']++;
                continue;
            }

            $gapMin = max(Schedule::GAP_FLOOR, (int) $row['delay_min_sec']);
            $gapMax = max($gapMin, (int) $row['delay_max_sec']);
            $nextAt = $at;
            if (isset($lastAt[$code])) {
                $nextAt = Schedule::nextSendAt($lastAt[$code], $gapMin, $gapMax);
                // Tidak boleh mundur ke masa lalu; worker tetap memberi jeda.
                if ($nextAt < $at) {
                    $nextAt = $at;
                }
            }

            try {
                $queueId = Db::insert('message_queue', [
                    'device_code'     => $code,
                    'target_jid'      => $row['target_jid'],
                    'target_phone'    => $row['target_phone'],
                    'text'            => $row['text'],
                    'message_type'    => 'text',
                    'source'          => 'schedule',
                    'status'          => 'pending',
                    'priority'        => 90,
                    'next_attempt_at' => $nextAt,
                    'created_by'      => $row['created_by'],
                    'created_at'      => $at,
                ]);
            } catch (Throwable $e) {
                // Satu baris gagal tidak boleh membatalkan seluruh dispatch.
                $this->markResult($id, false, 'Gagal masuk antrean: ' . $e->getMessage());
                $stats['failed']++;
                continue;
            }

            Db::query('UPDATE scheduled_messages SET queue_id = ?, error = NULL WHERE id = ?', [$queueId, $id]);
            $lastAt[$code] = $nextAt;
            $stats['dispatched']++;
        }

        return $stats;
    }

    /**
     * Tandai hasil setelah worker benar-benar mengirim (atau gagal).
     */
    public function markResult(int $id, bool $ok, string $error = ''): void
    {
        if ($ok) {
            Db::query(
                "UPDATE scheduled_messages
                 SET status = 'sent', sent_at = ?, error = NULL
                 WHERE id = ?",
                [date('Y-m-d H:i:s'), $id]
            );
            return;
        }

        Db::query(
            "UPDATE scheduled_messages SET status = 'failed', error = ? WHERE id = ?",
            [mb_substr($error, 0, 255), $id]
        );
    }

    /**
     * Tolak baris yang statusnya sudah berubah (mis. sudah masuk antrean).
     *
     * Membatalkan jadwal yang sudah 'queued' berarti user mengira
     * membatalkan, padahal worker sudah mengambilnya dan bisa saja sudah
     * mengirim. Lebih baik ditolak dengan pesan jelas.
     *
     * @return int jumlah baris yang benar-benar dibatalkan
     */
    public function cancel(int $id, string $reason = ''): int
    {
        return Db::query(
            "UPDATE scheduled_messages
             SET status = 'cancelled', error = ?
             WHERE id = ? AND status = 'pending'",
            [mb_substr($reason, 0, 255), $id]
        )->rowCount();
    }

    /**
     * Batalkan satu batch import (satu file XLS).
     * @return int jumlah dibatalkan
     */
    public function cancelBatch(string $batchCode, string $reason = ''): int
    {
        if ($batchCode === '') {
            return 0;
        }

        return Db::query(
            "UPDATE scheduled_messages
             SET status = 'cancelled', error = ?
             WHERE batch_code = ? AND status = 'pending'",
            [mb_substr($reason, 0, 255), $batchCode]
        )->rowCount();
    }

    /**
     * Ubah jadwal yang masih pending (nomor / isi / waktu).
     *
     * @param array<string,mixed> $patch
     * @return array|null baris terbaru, atau null kalau tidak pending
     */
    public function updatePending(int $id, array $patch): ?array
    {
        // Hanya kolom yang boleh diubah. Daftar ini juga menentukan urutan
        // nilai di SQL - kolom yang tidak ada di patch harus ikut hilang
        // dari $values, kalau tidak placeholder dan nilainya bergeser
        // ("text" bisa menerima nilai tanggal) dan MySQL menolak query.
        $allowed = ['target_phone', 'target_jid', 'text', 'scheduled_at',
                    'delay_min_sec', 'delay_max_sec'];

        $sets   = [];
        $values = [];

        foreach ($patch as $col => $val) {
            if (!in_array($col, $allowed, true)) {
                continue;
            }
            $sets[]   = $col . ' = ?';
            $values[] = $val;
        }

        if ($sets === []) {
            return null;
        }

        $values[] = $id;

        Db::query(
            'UPDATE scheduled_messages SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $values
        );

        return $this->findById($id);
    }

    /**
     * @return array<string,int>
     */
    public function stats(): array
    {
        $rows = Db::fetchAll(
            'SELECT status, COUNT(*) AS c FROM scheduled_messages GROUP BY status'
        );

        $out = [
            'pending' => 0, 'queued' => 0, 'sent' => 0,
            'failed' => 0, 'cancelled' => 0, 'total' => 0,
        ];

        foreach ($rows as $r) {
            $out[(string) $r['status']] = (int) $r['c'];
            $out['total'] += (int) $r['c'];
        }

        $out['due_now'] = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM scheduled_messages
             WHERE status = 'pending' AND scheduled_at <= ?",
            [date('Y-m-d H:i:s')]
        );

        return $out;
    }

    /**
     * Bersihkan jadwal lama yang sudah selesai.
     *
     * Tanpa ini tabel tumbuh tanpa batas: satu import 500 baris setiap hari
     * akan menumpuk baris yang tidak pernah dibaca lagi.
     *
     * @return int jumlah dihapus
     */
    public function purgeFinished(int $keepDays = 30): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - max(1, $keepDays) * 86400);

        return Db::query(
            "DELETE FROM scheduled_messages
             WHERE status IN ('sent','cancelled')
               AND scheduled_at < ?",
            [$cutoff]
        )->rowCount();
    }

    /**
     * @param array<string,mixed> $q
     * @return array{0:string,1:array<int,mixed>}
     */
    private static function buildWhere(array $q): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($q['q'])) {
            $like = '%' . addcslashes((string) $q['q'], '%_\\') . '%';
            $where[]  = '(text LIKE ? OR target_phone LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }

        if (!empty($q['device_code'])) {
            $where[]  = 'device_code = ?';
            $params[] = (string) $q['device_code'];
        }
        if (!empty($q['status'])) {
            $where[]  = 'status = ?';
            $params[] = (string) $q['status'];
        }
        if (!empty($q['batch_code'])) {
            $where[]  = 'batch_code = ?';
            $params[] = (string) $q['batch_code'];
        }
        if (!empty($q['date_from'])) {
            $where[]  = 'scheduled_at >= ?';
            $params[] = (string) $q['date_from'] . ' 00:00:00';
        }
        if (!empty($q['date_to'])) {
            $where[]  = 'scheduled_at <= ?';
            $params[] = (string) $q['date_to'] . ' 23:59:59';
        }

        return [implode(' AND ', $where), $params];
    }
}

/**
 * Daftar rule bot dari SEMUA device, termasuk device yang sudah dihapus.
 *
 * Setiap rule menyebut asalnya: nama device dan statusnya (online, offline,
 * atau dihapus). Rule dari device terhapus tidak disembunyikan, supaya operator
 * tahu dari mana rule itu berasal.
 */
final class BotRuleList
{
    /** online = connected; dihapus = punya deleted_at; selain itu offline. */
    public static function state(?string $deletedAt, ?string $status): string
    {
        if ($deletedAt !== null) {
            return 'deleted';
        }
        return $status === 'connected' ? 'online' : 'offline';
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function all(): array
    {
        $ai = Db::fetchAll(
            'SELECT r.id, r.device_id, r.instruction AS text, r.is_active, r.created_at, r.updated_at,
                    d.name AS device_name, d.device_code, d.status AS device_status, d.deleted_at
             FROM ai_rules r
             LEFT JOIN devices d ON d.id = r.device_id
             ORDER BY r.id DESC'
        );
        $manual = Db::fetchAll(
            'SELECT r.id, r.device_id, r.keyword, r.reply_text, r.is_active, r.created_at, r.updated_at,
                    d.name AS device_name, d.device_code, d.status AS device_status, d.deleted_at
             FROM auto_replies r
             LEFT JOIN devices d ON d.id = r.device_id
             ORDER BY r.id DESC'
        );

        $out = [];
        foreach ($ai as $r) {
            $out[] = self::row('ai', $r, (string) $r['text']);
        }
        foreach ($manual as $r) {
            $out[] = self::row('manual', $r, '"' . $r['keyword'] . '" → ' . (string) $r['reply_text']);
        }
        return $out;
    }

    /**
     * Satu halaman LIST RULE hasil cari. Total = jumlah yang cocok dengan $q,
     * bukan jumlah semua rule, supaya paging tidak menjanjikan halaman kosong.
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public static function page(int $limit, int $offset, string $q = ''): array
    {
        return self::paginate(self::all(), $limit, $offset, $q);
    }

    /**
     * @param array<int,array<string,mixed>> $all
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public static function paginate(array $all, int $limit, int $offset, string $q): array
    {
        $cocok = self::filter($all, $q);
        return [
            'items' => array_slice($cocok, max(0, $offset), max(1, $limit)),
            'total' => count($cocok),
        ];
    }

    /**
     * Saring rule. Cocok di teks (isi AI, keyword, balasan), huruf besar/kecil
     * diabaikan. Kata "ai" atau "manual" saja menyaring kategori. Sama dengan
     * aturan di bot.js (filterRuleRows), supaya hasil di browser dan server
     * tidak beda.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function filter(array $rows, string $q): array
    {
        $term = strtolower(trim($q));
        if ($term === '') {
            return array_values($rows);
        }
        if ($term === 'ai' || $term === 'manual') {
            return array_values(array_filter($rows, static function ($r) use ($term) {
                return $r['kind'] === $term;
            }));
        }
        return array_values(array_filter($rows, static function ($r) use ($term) {
            return stripos((string) $r['text'], $term) !== false;
        }));
    }

    /** @param array<string,mixed> $r */
    private static function row(string $kind, array $r, string $text): array
    {
        // Device yang sudah hilang sama sekali dari tabel tetap ditampilkan.
        $missing = $r['device_code'] === null;
        return [
            'kind'         => $kind,
            'id'           => (int) $r['id'],
            'device_id'    => (int) $r['device_id'],
            'device_name'  => $missing ? 'Device tidak ditemukan' : (string) $r['device_name'],
            'device_code'  => $missing ? null : (string) $r['device_code'],
            'device_state' => $missing ? 'deleted' : self::state($r['deleted_at'], $r['device_status']),
            'is_active'    => (int) $r['is_active'] === 1,
            'text'         => $text,
            // Detail rule: kapan dibuat/diubah, dan untuk rule manual keyword + balasan terpisah.
            'created_at'   => (string) ($r['created_at'] ?? ''),
            'updated_at'   => (string) ($r['updated_at'] ?? ''),
            'keyword'      => array_key_exists('keyword', $r) ? (string) $r['keyword'] : null,
            'reply_text'   => array_key_exists('reply_text', $r) ? (string) $r['reply_text'] : null,
        ];
    }
}

/**
 * Ringkasan untuk halaman Home: satu bagian per menu.
 *
 * Angka dihitung langsung dari tabel tiap menu, tanpa cache. "Hari ini" memakai
 * tanggal server. Setiap bagian punya penanda attention bila ada yang perlu dilihat
 * (device offline, pesan gagal, dan sebagainya).
 */
final class HomeRepo
{
    /**
     * Bucket waktu kosong untuk satu rentang, dengan kunci = format tanggal.
     *
     * @return array{fmt:string,start:string,buckets:array<string,array{key:string,label:string,in:int,out:int}>}
     */
    private static function bucketRange(string $range): array
    {
        $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $now = new DateTimeImmutable('today');
        $buckets = [];

        if ($range === 'day') {
            for ($i = 29; $i >= 0; $i--) {
                $d = $now->modify("-{$i} days");
                $buckets[$d->format('Y-m-d')] = ['key' => $d->format('Y-m-d'), 'label' => $d->format('d/m'), 'in' => 0, 'out' => 0];
            }
            return ['fmt' => '%Y-%m-%d', 'start' => $now->modify('-29 days')->format('Y-m-d 00:00:00'), 'buckets' => $buckets];
        }
        if ($range === 'month') {
            $awal = $now->modify('first day of this month');
            for ($i = 11; $i >= 0; $i--) {
                $d = $awal->modify("-{$i} months");
                $buckets[$d->format('Y-m')] = [
                    'key' => $d->format('Y-m'),
                    'label' => $bulan[(int) $d->format('n') - 1] . ' ' . $d->format('Y'),
                    'in' => 0, 'out' => 0,
                ];
            }
            return ['fmt' => '%Y-%m', 'start' => $awal->modify('-11 months')->format('Y-m-d 00:00:00'), 'buckets' => $buckets];
        }
        for ($i = 4; $i >= 0; $i--) {
            $d = $now->modify("-{$i} years");
            $buckets[$d->format('Y')] = ['key' => $d->format('Y'), 'label' => $d->format('Y'), 'in' => 0, 'out' => 0];
        }
        return ['fmt' => '%Y', 'start' => $now->modify('-4 years')->format('Y-01-01 00:00:00'), 'buckets' => $buckets];
    }

    /**
     * Seri grafik Home. 'keluar' = semua pesan keluar (satu total, tanpa dipisah
     * menu). Pesan masuk dipisah menurut menu yang menerimanya; tiap pesan masuk
     * hanya dihitung sekali.
     */
    public const CHAT_SERIES = [
        'keluar' => 'Pesan keluar',
        'masuk_bot' => 'Masuk dari Bot Auto Reply',
        'masuk_blast' => 'Masuk dari Blast & Schedule',
    ];

    /**
     * Total chat per bucket waktu. Hanya chat pribadi ke device yang masih ada di
     * menu Devices: grup, newsletter, dan broadcast dibuang. Bucket tanpa pesan
     * tetap ada dengan 0.
     *
     * Aturan pesan masuk (prioritas: Blast dulu, lalu Bot):
     *   - Blast & Schedule: ada pesan blast/schedule keluar ke chat itu sebelumnya
     *     (dalam 7 hari).
     *   - Bot Auto Reply : bukan balasan blast, dan ada balasan bot/AI keluar ke chat
     *     itu dalam 10 menit sesudahnya.
     *   - Selain itu (mis. balasan untuk WA Sender) tidak dihitung sebagai masuk.
     *
     * @return array{range:string,series:array<int,array{key:string,label:string}>,buckets:array<int,array<string,mixed>>}
     */
    public static function chatVolume(string $range): array
    {
        $range = in_array($range, ['day', 'month', 'year'], true) ? $range : 'day';
        $ruang = self::bucketRange($range);

        $kosong = array_fill_keys(array_keys(self::CHAT_SERIES), 0);
        $buckets = [];
        foreach ($ruang['buckets'] as $k => $bk) {
            $buckets[$k] = ['key' => $bk['key'], 'label' => $bk['label']] + $kosong;
        }

        $dasarSql = "FROM messages m INNER JOIN devices d ON d.id = m.device_id AND d.deleted_at IS NULL"
            . " WHERE m.created_at >= ? AND m.chat_jid NOT LIKE '%@g.us'"
            . " AND m.chat_jid NOT LIKE '%@newsletter' AND m.chat_jid NOT LIKE '%@broadcast'";
        $fmt = $ruang['fmt'];
        $blastSebelum = "EXISTS (SELECT 1 FROM messages o WHERE o.device_id = m.device_id AND o.chat_jid = m.chat_jid"
            . " AND o.direction = 'out' AND o.source IN ('broadcast', 'schedule')"
            . " AND o.created_at < m.created_at AND o.created_at >= m.created_at - INTERVAL 7 DAY)";
        $botSesudah = "EXISTS (SELECT 1 FROM messages o WHERE o.device_id = m.device_id AND o.chat_jid = m.chat_jid"
            . " AND o.direction = 'out' AND o.source IN ('bot', 'ai')"
            . " AND o.created_at >= m.created_at AND o.created_at <= m.created_at + INTERVAL 10 MINUTE)";

        $hitung = static function (string $kueri, array $param) use (&$buckets): void {
            foreach (Db::fetchAll($kueri, $param) as $r) {
                $k = (string) $r['k'];
                if (isset($buckets[$k])) {
                    $buckets[$k][$r['seri']] += (int) $r['c'];
                }
            }
        };

        $hitung("SELECT DATE_FORMAT(m.created_at, '{$fmt}') AS k, 'keluar' AS seri, COUNT(*) AS c"
            . " {$dasarSql} AND m.direction = 'out' GROUP BY k", [$ruang['start']]);

        $hitung("SELECT DATE_FORMAT(m.created_at, '{$fmt}') AS k, 'masuk_blast' AS seri, COUNT(*) AS c"
            . " {$dasarSql} AND m.direction = 'in' AND {$blastSebelum} GROUP BY k", [$ruang['start']]);

        $hitung("SELECT DATE_FORMAT(m.created_at, '{$fmt}') AS k, 'masuk_bot' AS seri, COUNT(*) AS c"
            . " {$dasarSql} AND m.direction = 'in' AND NOT {$blastSebelum} AND {$botSesudah} GROUP BY k", [$ruang['start']]);

        $series = [];
        foreach (self::CHAT_SERIES as $key => $label) {
            $series[] = ['key' => $key, 'label' => $label];
        }
        return ['range' => $range, 'series' => $series, 'buckets' => array_values($buckets)];
    }

    /** @return array<string,array<string,mixed>> */
    public static function overview(): array
    {
        $today = date('Y-m-d 00:00:00');
        $f = static function (string $sql, array $p = []): int {
            return (int) Db::fetchValue($sql, $p);
        };

        $devTotal   = $f('SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL');
        $devOnline  = $f("SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL AND status = 'connected'");
        $devDeleted = $f('SELECT COUNT(*) FROM devices WHERE deleted_at IS NOT NULL');
        $devOffline = $devTotal - $devOnline;

        $sendSent   = $f("SELECT COUNT(*) FROM message_queue WHERE source = 'manual' AND status = 'sent' AND created_at >= ?", [$today]);
        $sendQueued = $f("SELECT COUNT(*) FROM message_queue WHERE source = 'manual' AND status IN ('pending', 'processing')");
        $sendFailed = $f("SELECT COUNT(*) FROM message_queue WHERE source = 'manual' AND status = 'failed' AND created_at >= ?", [$today]);

        $blastRunning = $f("SELECT COUNT(*) FROM broadcast_campaigns WHERE status = 'running'");
        $blastTotal   = $f('SELECT COUNT(*) FROM broadcast_campaigns');
        $blastPending = $f("SELECT COUNT(*) FROM scheduled_messages WHERE status IN ('pending', 'queued')");
        $blastSent    = $f("SELECT COUNT(*) FROM scheduled_messages WHERE status = 'sent'");
        $blastFailed  = $f("SELECT COUNT(*) FROM scheduled_messages WHERE status = 'failed'");

        $blastNext    = Db::fetchValue(
            "SELECT MIN(scheduled_at) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at >= NOW()"
        );

        $antreanPending = $f("SELECT COUNT(*) FROM message_queue WHERE status IN ('pending', 'processing')");
        $antreanFailed  = $f("SELECT COUNT(*) FROM message_queue WHERE status = 'failed'");
        $antreanSent    = $f("SELECT COUNT(*) FROM message_queue WHERE status = 'sent' AND created_at >= ?", [$today]);

        $botRules   = $f('SELECT COUNT(*) FROM ai_rules WHERE is_active = 1')
            + $f('SELECT COUNT(*) FROM auto_replies WHERE is_active = 1');
        $botReplies = $f("SELECT COUNT(*) FROM messages WHERE direction = 'out' AND source IN ('bot', 'ai') AND created_at >= ?", [$today]);

        $contTotal = $f('SELECT COUNT(*) FROM contacts WHERE is_group = 0 AND phone_number IS NOT NULL');
        $contBlack = $f('SELECT COUNT(*) FROM contacts WHERE is_blacklisted = 1');

        $tplTotal  = $f('SELECT COUNT(*) FROM message_templates');
        $tplActive = $f('SELECT COUNT(*) FROM message_templates WHERE is_active = 1');

        return [
            'devices' => [
                'total' => $devTotal, 'online' => $devOnline, 'offline' => $devOffline, 'deleted' => $devDeleted,
                'attention' => $devOffline > 0,
            ],
            'sender' => [
                'sent_today' => $sendSent, 'queued' => $sendQueued, 'failed_today' => $sendFailed,
                'attention' => $sendFailed > 0,
            ],
            'blast' => [
                'running' => $blastRunning, 'total' => $blastTotal, 'pending' => $blastPending,
                'next_at' => $blastNext, 'sent' => $blastSent, 'failed' => $blastFailed,
                'attention' => $blastFailed > 0,
            ],
            'antrean' => [
                'pending' => $antreanPending, 'failed' => $antreanFailed, 'sent_today' => $antreanSent,
                'attention' => $antreanFailed > 0,
            ],
            'bot' => [
                'rules_active' => $botRules, 'replies_today' => $botReplies, 'attention' => false,
            ],
            'contacts' => [
                'total' => $contTotal, 'blacklisted' => $contBlack, 'attention' => false,
            ],
            'template' => [
                'total' => $tplTotal, 'active' => $tplActive, 'attention' => false,
            ],
        ];
    }
}

/**
 * Template pesan: potongan teks yang disimpan lalu dipakai ulang.
 *
 * Sengaja dipisah dari ScheduleRepo - template tidak punya jadwal, device,
 * atau status pengiriman. Kalau digabung, setiap method di sini akan
 * bergeser ke kolom yang tidak relevan.
 */
final class TemplateRepo
{
    /**
     * @param array<string,mixed> $q filter: q (cari nama/isi), is_active
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function list(array $q = []): array
    {
        $where  = ['1=1'];
        $params = [];

        $term = trim((string) ($q['q'] ?? ''));
        if ($term !== '') {
            $where[]  = '(name LIKE ? OR body LIKE ?)';
            $like     = '%' . $term . '%';
            $params[] = $like;
            $params[] = $like;
        }
        Validate::dateRangeWhere($q, 'created_at', $where, $params);

        if (isset($q['is_active']) && $q['is_active'] !== '' && $q['is_active'] !== null) {
            $where[]  = 'is_active = ?';
            $params[] = ((int) $q['is_active']) === 1 ? 1 : 0;
        }

        // Tanpa limit: semua baris (pemanggil lama). Dengan limit: satu halaman,
        // dan total = jumlah yang cocok di seluruh data, bukan jumlah halaman.
        $limit  = isset($q['limit']) ? max(1, min(200, (int) $q['limit'])) : null;
        $offset = max(0, (int) ($q['offset'] ?? 0));
        $whereSql = implode(' AND ', $where);

        $sql = 'SELECT * FROM message_templates WHERE ' . $whereSql
             // Template yang tidak aktif tetap bisa dicari, tapi yang paling
             // sering dipakai naik lebih dulu supaya daftar terasa hidup.
             . ' ORDER BY is_active DESC, usage_count DESC, name ASC'
             . ($limit !== null ? ' ' . Db::limit($limit, $offset) : '');

        $rows = Db::query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
        $total = $limit === null
            ? count($rows)
            : (int) Db::fetchValue("SELECT COUNT(*) FROM message_templates WHERE {$whereSql}", $params);

        foreach ($rows as &$row) {
            $row['id']         = (int) $row['id'];
            $row['is_active']  = (int) $row['is_active'];
            $row['usage_count'] = (int) $row['usage_count'];
            $ph               = Template::placeholders((string) $row['body']);
            $row['placeholders'] = $ph['found'];
            $row['unknown']      = $ph['unknown'];
            $row['preview']      = Template::preview((string) $row['body'], []);
        }
        unset($row);

        return ['items' => $rows, 'total' => $total];
    }

    public function findById(int $id): ?array
    {
        $row = Db::fetchOne('SELECT * FROM message_templates WHERE id = ? LIMIT 1', [$id]);
        return $row === null ? null : $this->shape($row);
    }

    /**
     * Cari template dengan nama persis sama.
     *
     * Dipakai sebelum create/update supaya nama ganda ditolak dengan pesan
     * yang jelas, bukan error database yang tidak bisa dibaca user.
     */
    public function findByName(string $name, int $exceptId = 0): ?array
    {
        $row = Db::fetchOne(
            'SELECT * FROM message_templates WHERE name = ? AND id <> ? LIMIT 1',
            [$name, $exceptId]
        );
        return $row === null ? null : $this->shape($row);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        $id = Db::insert('message_templates', [
            'name'       => (string) $data['name'],
            'body'       => (string) $data['body'],
            'is_active'  => !empty($data['is_active']) ? 1 : 0,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->findById($id) ?: [];
    }

    /**
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(int $id, array $patch): array
    {
        $sets = [];
        $params = [];

        foreach (['name', 'body'] as $f) {
            if (array_key_exists($f, $patch)) {
                $sets[]   = '`' . $f . '` = ?';
                $params[] = (string) $patch[$f];
            }
        }
        if (array_key_exists('is_active', $patch)) {
            $sets[]   = 'is_active = ?';
            $params[] = !empty($patch['is_active']) ? 1 : 0;
        }

        if ($sets === []) {
            return $this->findById($id) ?: [];
        }

        $params[] = $id;
        Db::query(
            'UPDATE message_templates SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        );

        return $this->findById($id) ?: [];
    }

    public function delete(int $id): int
    {
        return Db::query('DELETE FROM message_templates WHERE id = ?', [$id])->rowCount();
    }

    /**
     * Catat dipakai berapa kali.
     *
     * Dipakai untuk mengurutkan daftar: template yang sering dipakai naik.
     * Angkanya dibatasi supaya tidak bisa jadi berarti / meledak kalau ada
     * skrip yang memanggil endpoint ini berulang-ulang.
     */
    public function markUsed(int $id): void
    {
        Db::query(
            'UPDATE message_templates
             SET usage_count = usage_count + 1
             WHERE id = ? AND usage_count < 1000000',
            [$id]
        );
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function shape(array $row): array
    {
        $row['id']          = (int) $row['id'];
        $row['is_active']   = (int) $row['is_active'];
        $row['usage_count'] = (int) $row['usage_count'];

        $ph                 = Template::placeholders((string) $row['body']);
        $row['placeholders'] = $ph['found'];
        $row['unknown']      = $ph['unknown'];
        $row['preview']      = Template::preview((string) $row['body'], []);

        return $row;
    }
}
/**
 * Repository untuk tabel servers (manajemen server VPS & failover).
 */
final class ServerRepo
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function listAll(): array
    {
        $this->ensureTable();
        $rows = Db::fetchAll('SELECT * FROM servers ORDER BY is_active DESC, id ASC');
        return array_map([$this, 'shape'], $rows);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        $this->ensureTable();
        $row = Db::fetchOne('SELECT * FROM servers WHERE id = ? LIMIT 1', [$id]);
        return $row !== null ? $this->shape($row) : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getActiveServer(): ?array
    {
        $this->ensureTable();
        $row = Db::fetchOne('SELECT * FROM servers WHERE is_active = 1 LIMIT 1');
        return $row !== null ? $this->shape($row) : null;
    }

    /**
     * @param array{name:string,host:string,port?:int,status?:string,notes?:string} $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        $this->ensureTable();
        $name = trim((string) ($data['name'] ?? ''));
        $host = trim((string) ($data['host'] ?? ''));
        $port = isset($data['port']) ? (int) $data['port'] : 3000;
        $status = (string) ($data['status'] ?? 'standby');
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;

        $id = Db::insert('servers', [
            'name'       => $name,
            'host'       => $host,
            'port'       => $port,
            'status'     => in_array($status, ['active', 'maintenance', 'standby', 'offline'], true) ? $status : 'standby',
            'is_active'  => 0,
            'notes'      => $notes !== '' ? $notes : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->findById($id);
    }

    /**
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(int $id, array $patch): array
    {
        $this->ensureTable();
        $set = [];
        if (array_key_exists('name', $patch)) {
            $set['name'] = trim((string) $patch['name']);
        }
        if (array_key_exists('host', $patch)) {
            $set['host'] = trim((string) $patch['host']);
        }
        if (array_key_exists('port', $patch)) {
            $set['port'] = (int) $patch['port'];
        }
        if (array_key_exists('status', $patch)) {
            $st = (string) $patch['status'];
            if (in_array($st, ['active', 'maintenance', 'standby', 'offline'], true)) {
                $set['status'] = $st;
            }
        }
        if (array_key_exists('notes', $patch)) {
            $n = trim((string) $patch['notes']);
            $set['notes'] = $n !== '' ? $n : null;
        }

        if ($set !== []) {
            Db::update('servers', $id, $set);
        }

        return $this->findById($id);
    }

    /**
     * Switch / failover server aktif ke ID ini.
     * Semua server lain dijadikan is_active = 0.
     */
    public function setActive(int $id): array
    {
        $this->ensureTable();
        $srv = $this->findById($id);
        if ($srv === null) {
            throw new InvalidArgumentException('Server tidak ditemukan.');
        }

        // Set server target jadi is_active = 1 dan status = 'active'
        Db::query('UPDATE servers SET is_active = 0');
        Db::update('servers', $id, [
            'is_active' => 1,
            'status'    => 'active',
        ]);

        return $this->findById($id);
    }

    public function delete(int $id): bool
    {
        $this->ensureTable();
        $srv = $this->findById($id);
        if ($srv !== null && (int) $srv['is_active'] === 1) {
            throw new ApiException('Server aktif tidak bisa dihapus. Alihkan server aktif ke server lain terlebih dahulu.', 400);
        }
        Db::query('DELETE FROM servers WHERE id = ?', [$id]);
        return true;
    }

    public function ensureTable(): void
    {
        Db::query("CREATE TABLE IF NOT EXISTS servers (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          name VARCHAR(64) NOT NULL,
          host VARCHAR(128) NOT NULL,
          port INT UNSIGNED NOT NULL DEFAULT 3000,
          status ENUM('active','maintenance','standby','offline') NOT NULL DEFAULT 'standby',
          is_active TINYINT(1) NOT NULL DEFAULT 0,
          notes TEXT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_srv_name (name),
          KEY idx_srv_active (is_active, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $cnt = (int) Db::fetchValue('SELECT COUNT(*) FROM servers');
        if ($cnt === 0) {
            Db::insert('servers', [
                'name'       => 'R1 - Server Utama',
                'host'       => 'localhost',
                'port'       => 3000,
                'status'     => 'active',
                'is_active'  => 1,
                'notes'      => 'Server VPS Node.js utama',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Db::insert('servers', [
                'name'       => 'R2 - Server Cadangan',
                'host'       => '127.0.0.1',
                'port'       => 3001,
                'status'     => 'standby',
                'is_active'  => 0,
                'notes'      => 'Server VPS Node.js cadangan / failover',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function shape(array $row): array
    {
        $row['id']        = (int) $row['id'];
        $row['port']      = (int) $row['port'];
        $row['is_active'] = (int) $row['is_active'];
        return $row;
    }
}
