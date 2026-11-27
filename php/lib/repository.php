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
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            value VARCHAR(32) NOT NULL,
            label VARCHAR(64) NOT NULL,
            color VARCHAR(16) NOT NULL DEFAULT '#25D366',
            owner_id INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_owner_value (owner_id, value)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        try {
            $desc = Db::fetchAll('DESCRIBE contact_categories');
            $cols = array_column($desc, 'Field');
            if (!in_array('owner_id', $cols, true)) {
                Db::query('ALTER TABLE contact_categories ADD COLUMN owner_id INT NOT NULL DEFAULT 0 AFTER label');
            } else {
                Db::query('UPDATE contact_categories SET owner_id = 0 WHERE owner_id IS NULL');
                Db::query('ALTER TABLE contact_categories MODIFY COLUMN owner_id INT NOT NULL DEFAULT 0');
            }
            if (!in_array('color', $cols, true)) {
                Db::query("ALTER TABLE contact_categories ADD COLUMN color VARCHAR(16) NOT NULL DEFAULT '#25D366' AFTER label");
            }
            if (!in_array('updated_at', $cols, true)) {
                Db::query('ALTER TABLE contact_categories ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at');
            }
            if (!in_array('id', $cols, true)) {
                try {
                    Db::query('ALTER TABLE contact_categories DROP PRIMARY KEY');
                } catch (Throwable $e) {}
                Db::query('ALTER TABLE contact_categories ADD COLUMN id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST');
                try {
                    Db::query('ALTER TABLE contact_categories ADD UNIQUE KEY uq_owner_value (owner_id, value)');
                } catch (Throwable $e) {}
            }
        } catch (Throwable $e) {}
        self::$categoriesEnsured = true;
    }

    /** @return array<int,array{id:int,value:string,label:string,color:string,created_at:string,updated_at:string,usage:int,is_default:bool}> */
    public function categories(?int $ownerId = null): array
    {
        self::ensureCategories();
        if ($ownerId !== null && $ownerId > 0) {
            // Multi-tenant murni: tiap akun baru mulai kosongan, hanya melihat miliknya sendiri.
            $rows = Db::fetchAll(
                'SELECT c.id, c.value, c.label, c.color, c.owner_id, c.created_at, c.updated_at,
                        (SELECT COUNT(*) FROM contacts k WHERE k.category = c.value AND k.owner_id = ?) AS usage_count
                   FROM contact_categories c
                  WHERE c.owner_id = ?
                  ORDER BY c.created_at, c.value',
                [$ownerId, $ownerId]
            );
        } else {
            // Pemanggil internal / superadmin (owner_id = 0): pastikan kategori dasar ada untuk kompatibilitas sistem/test.
            Db::query("INSERT IGNORE INTO contact_categories (value, label, owner_id) VALUES
                ('pelanggan', 'Pelanggan', 0), ('prospek', 'Prospek', 0), ('reseller', 'Reseller', 0),
                ('supplier', 'Supplier', 0), ('lainnya', 'Lainnya', 0)");
            $rows = Db::fetchAll(
                'SELECT c.id, c.value, c.label, c.color, c.owner_id, c.created_at, c.updated_at,
                        (SELECT COUNT(*) FROM contacts k WHERE k.category = c.value) AS usage_count
                   FROM contact_categories c
                  WHERE c.owner_id = 0
                  ORDER BY c.created_at, c.value'
            );
        }
        $isGlobalScope = ($ownerId === null || $ownerId <= 0);
        return array_map(static function (array $r) use ($isGlobalScope): array {
            return [
                'id' => (int) ($r['id'] ?? 0),
                'value' => (string) $r['value'],
                'label' => (string) $r['label'],
                'color' => (string) ($r['color'] ?? '#25D366'),
                'created_at' => (string) $r['created_at'],
                'updated_at' => (string) ($r['updated_at'] ?? $r['created_at']),
                'usage' => (int) $r['usage_count'],
                'is_default' => $isGlobalScope && in_array((string) $r['value'], self::CATEGORIES, true),
            ];
        }, $rows);
    }

    /** @return array<int,string> */
    public function categoryValues(?int $ownerId = null): array
    {
        return array_column($this->categories($ownerId), 'value');
    }

    /**
     * Tambah kategori baru per akun (owner_id).
     *
     * @return array{ok:bool,id?:int,value?:string,label?:string,color?:string,error?:string,code?:string}
     */
    public function createCategory(string $label, ?int $ownerId = null, string $color = '#25D366'): array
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
        $effOwner = ($ownerId !== null && $ownerId > 0) ? $ownerId : 0;
        if (in_array($value, $this->categoryValues($ownerId), true)) {
            return ['ok' => false, 'code' => 'duplicate', 'error' => 'Kategori ini sudah ada.'];
        }
        $cleanColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', trim($color)) ? trim($color) : '#25D366';
        $now = date('Y-m-d H:i:s');
        try {
            $id = (int) Db::insert('contact_categories', [
                'value' => $value,
                'label' => $nama,
                'color' => $cleanColor,
                'owner_id' => $effOwner,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['ok' => false, 'code' => 'duplicate', 'error' => 'Kategori ini sudah ada.'];
            }
            throw $e;
        }
        return ['ok' => true, 'id' => $id, 'value' => $value, 'label' => $nama, 'color' => $cleanColor];
    }

    /**
     * Hapus kategori milik akun.
     *
     * @return array{ok:bool,code?:string,error?:string}
     */
    public function deleteCategory(string $value, ?int $ownerId = null, bool $forceUnlink = false): array
    {
        self::ensureCategories();
        $effOwner = ($ownerId !== null && $ownerId > 0) ? $ownerId : 0;
        if ($effOwner === 0 && in_array($value, self::CATEGORIES, true)) {
            return ['ok' => false, 'code' => 'default', 'error' => 'Kategori bawaan tidak bisa dihapus.'];
        }
        $row = Db::fetchOne(
            'SELECT id, value, owner_id FROM contact_categories WHERE value = ? AND owner_id = ? LIMIT 1',
            [$value, $effOwner]
        );
        if ($row === null) {
            return ['ok' => false, 'code' => 'not_found', 'error' => 'Kategori tidak ditemukan.'];
        }
        if ($forceUnlink && $effOwner > 0) {
            Db::query('UPDATE contacts SET category = NULL WHERE category = ? AND owner_id = ?', [$value, $effOwner]);
        } else {
            $dipakai = $effOwner > 0
                ? (int) Db::fetchValue('SELECT COUNT(*) FROM contacts WHERE category = ? AND owner_id = ?', [$value, $effOwner])
                : (int) Db::fetchValue('SELECT COUNT(*) FROM contacts WHERE category = ?', [$value]);
            if ($dipakai > 0) {
                return ['ok' => false, 'code' => 'in_use', 'error' => 'Kategori masih dipakai ' . $dipakai . ' kontak. Pindahkan kontaknya dulu.'];
            }
        }
        Db::query('DELETE FROM contact_categories WHERE id = ? AND owner_id = ?', [(int) $row['id'], $effOwner]);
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
    public function stats(?array $viewer = null): array
    {
        $this->ensureColumns();
        $batas = Scope::owned($viewer, 'owner_id');
        $row = Db::fetchOne(
            "SELECT COUNT(*) AS total,
                    SUM(display_name IS NOT NULL AND TRIM(display_name) <> '') AS with_name
             FROM contacts WHERE is_group = 0 AND source <> 'group' AND phone_number IS NOT NULL"
            . ($batas !== null ? ' AND ' . $batas[0] : ''),
            $batas !== null ? $batas[1] : []
        ) ?? [];
        $total = (int) ($row['total'] ?? 0);
        $with  = (int) ($row['with_name'] ?? 0);
        return ['total' => $total, 'with_name' => $with, 'no_name' => $total - $with];
    }

    /** Pemilik device (created_by). Null kalau device tidak ada atau tanpa pemilik. */
    private function ownerOfDevice(?int $deviceId): ?int
    {
        if ($deviceId === null || $deviceId <= 0) {
            return null;
        }
        $v = Db::fetchValue('SELECT created_by FROM devices WHERE id = ? LIMIT 1', [$deviceId]);
        return $v === null ? null : (int) $v;
    }

    /** Kondisi buku kontak milik pemilik: owner_id = ?. Tanpa pemilik (null) = owner_id 0 (khusus superadmin). */
    private static function ownerSql(?int $owner): array
    {
        return $owner === null ? ['owner_id = 0', []] : ['owner_id = ?', [$owner]];
    }

    /** id kontak dengan jid itu di buku kontak pemilik $owner, atau null. */
    private function idByJid(string $jid, ?int $owner): ?int
    {
        [$cond, $p] = self::ownerSql($owner);
        $v = Db::fetchValue("SELECT id FROM contacts WHERE jid = ? AND {$cond} LIMIT 1", array_merge([$jid], $p));
        return $v === null ? null : (int) $v;
    }

    /**
     * Kontak baru dari Contact Management. Nomor yang sudah ada ditolak,
     * bukan ditimpa: nama dan sumbernya mungkin sudah dirapikan operator.
     *
     * @return array{ok:bool, error:string, row:array<string,mixed>}
     */
    public function createManual(string $phone, string $name, ?string $category, ?int $owner = null): array
    {
        $this->ensureColumns();
        $jid = $phone . '@s.whatsapp.net';
        if ($this->idByJid($jid, $owner) !== null) {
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
            'owner_id'     => $owner ?? 0,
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
            $owner = $this->ownerOfDevice($deviceId) ?? 0;
            foreach ($items as $it) {
                $phone = (string) ($it['phone'] ?? '');
                if ($phone === '') {
                    continue;
                }
                $name = trim((string) ($it['name'] ?? ''));
                Db::query(
                    "INSERT INTO contacts (jid, phone_number, display_name, is_group, source, device_id, owner_id, created_at, updated_at)
                     VALUES (?, ?, ?, 0, 'blast', ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        display_name = IF(display_name IS NULL OR TRIM(display_name) = '',
                                          VALUES(display_name), display_name),
                        phone_number = COALESCE(phone_number, VALUES(phone_number)),
                        device_id    = COALESCE(device_id, VALUES(device_id)),
                        updated_at   = VALUES(updated_at)",
                    [$phone . '@s.whatsapp.net', $phone, $name !== '' ? mb_substr($name, 0, 191) : null,
                     $deviceId, $owner, $now, $now]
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
            $owner = $this->ownerOfDevice($deviceId) ?? 0;
            $jid  = $this->canonicalJid($senderJid, $phone, $owner);
            Db::query(
                "INSERT INTO contacts (jid, phone_number, display_name, is_group, source, device_id, owner_id,
                                       last_message_at, message_count, created_at, updated_at)
                 VALUES (?, ?, ?, 0, 'whatsapp', ?, ?, ?, 1, ?, ?)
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
                 $deviceId > 0 ? $deviceId : null, $owner, $now, $now, $now]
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
    private function canonicalJid(string $senderJid, ?string $phone, ?int $owner): string
    {
        if (!$phone || substr($senderJid, -4) !== '@lid') {
            return $senderJid;
        }
        $pnJid = $phone . '@s.whatsapp.net';
        $lidId = $this->idByJid($senderJid, $owner);
        if ($lidId === null) {
            return $pnJid;
        }
        $pnId = $this->idByJid($pnJid, $owner);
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
    public function list(array $q, ?array $viewer = null): array
    {
        $this->ensureColumns();
        $limit  = Validate::limit($q, 100, 500);
        $offset = max(0, (int) ($q['offset'] ?? 0));

        $where  = ['1=1'];
        $params = [];
        // Buku kontak per user: hanya kontak milik viewer.
        $batas = Scope::owned($viewer, 'owner_id');
        if ($batas !== null) {
            $where[] = $batas[0];
            $params = array_merge($params, $batas[1]);
        }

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
        if (!empty($q['category'])) {
            $catVal = (string) $q['category'];
            if (in_array($catVal, $this->categoryValues(), true)) {
                $where[] = 'category = ?';
                $params[] = $catVal;
            }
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

        return ['items' => Scope::tambahPembuat($rows, 'owner_id'), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById($id): ?array
    {
        return Db::fetchOne('SELECT * FROM contacts WHERE id = ? LIMIT 1', [(int) $id]);
    }

    /** Blacklist berlaku per buku kontak pemilik $owner, tidak global. */
    public function isBlacklisted(string $jid, ?int $owner): bool
    {
        [$cond, $p] = self::ownerSql($owner);
        $v = Db::fetchValue("SELECT is_blacklisted FROM contacts WHERE jid = ? AND {$cond} LIMIT 1", array_merge([$jid], $p));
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
    /**
     * Impor dari laporan: nomor baru dibuat dengan source 'import', nomor
     * yang sudah ada diperbarui. Nama dan kategori yang kosong di file TIDAK
     * menimpa nilai yang sudah ada (COALESCE + NULLIF).
     *
     * @return string 'imported' atau 'updated'
     */
    public function importUpsert(string $phone, string $jid, string $name, string $category, string $now, ?int $owner): string
    {
        [$cond, $p] = self::ownerSql($owner);
        $existing = Db::fetchOne(
            "SELECT id FROM contacts WHERE (phone_number = ? OR jid = ?) AND {$cond} LIMIT 1",
            array_merge([$phone, $jid], $p)
        );
        if ($existing !== null) {
            Db::query(
                "UPDATE contacts SET display_name = COALESCE(NULLIF(?, ''), display_name),
                        category = COALESCE(NULLIF(?, ''), category), updated_at = ?
                 WHERE id = ?",
                [$name, $category, $now, (int) $existing['id']]
            );
            return 'updated';
        }

        Db::insert('contacts', [
            'jid'          => $jid,
            'phone_number' => $phone,
            'display_name' => $name,
            'category'     => $category,
            'owner_id'     => $owner ?? 0,
            'source'       => 'import',
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
        return 'imported';
    }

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
        // Grup tidak disimpan: program ini hanya untuk chat personal.
        return 0;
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

// Repository per agregat ada di lib/repo/. Dimuat di sini supaya pemanggil yang
// hanya require repository.php tetap berfungsi tanpa perubahan.
require_once __DIR__ . '/scope.php';
require_once __DIR__ . '/repo/device.php';
require_once __DIR__ . '/repo/reply.php';
require_once __DIR__ . '/repo/ai_bot.php';
require_once __DIR__ . '/repo/ai_rule.php';
require_once __DIR__ . '/repo/message.php';
require_once __DIR__ . '/repo/command.php';
require_once __DIR__ . '/repo/queue.php';
require_once __DIR__ . '/repo/schedule.php';
require_once __DIR__ . '/repo/bot_rule_list.php';
require_once __DIR__ . '/repo/home.php';
require_once __DIR__ . '/repo/template.php';
require_once __DIR__ . '/repo/server.php';
