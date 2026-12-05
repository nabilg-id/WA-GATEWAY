<?php
declare(strict_types=1);

// Repository DeviceRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


// ===========================================================================
// Devices
// ===========================================================================

final class DeviceRepo
{
    public static function hasNoOutboundForDays(?string $lastOutboundAt, ?string $createdAt, int $days = 7, ?int $now = null): bool
    {
        $lastActivity = trim((string) ($lastOutboundAt ?: $createdAt));
        $lastActivityTs = $lastActivity !== '' ? strtotime($lastActivity) : false;
        if ($lastActivityTs === false) {
            return false;
        }
        return $lastActivityTs <= ($now ?? time()) - (max(1, $days) * 86400);
    }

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
        $extCut = date('Y-m-d H:i:s', time() - 2700); // 45 menit untuk sesi tab WhatsApp Web (Chrome Extension)

        $c1 = Db::query(
            "UPDATE devices
                SET status = 'offline',
                    gateway_status_note = 'Koneksi server gateway terputus (offline). Perangkat menunggu sinkronisasi ulang.'
              WHERE deleted_at IS NULL
                AND device_code NOT LIKE 'CHROME_EXT%'
                AND status IN ('connected', 'connecting', 'waiting_scan', 'initializing', 'reconnecting')
                AND COALESCE(last_seen_at, created_at) < ?",
            [$cut]
        )->rowCount();

        $c2 = Db::query(
            "UPDATE devices
                SET status = 'offline',
                    gateway_status_note = 'Tab WhatsApp Web (Ekstensi Chrome) sedang tidak aktif.'
              WHERE deleted_at IS NULL
                AND device_code LIKE 'CHROME_EXT%'
                AND status = 'connected'
                AND COALESCE(last_seen_at, created_at) < ?",
            [$extCut]
        )->rowCount();

        return $c1 + $c2;
    }

    /**
     * Daftarkan atau segarkan heartbeat device virtual Ekstensi Chrome milik user.
     * Mengembalikan devices.id (0 jika gagal).
     */
    public function touchExtensionDevice(int $userId, ?string $phone = null): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $extDevCode = 'CHROME_EXT_' . $userId;
        $now = date('Y-m-d H:i:s');
        $cleanPhone = null;
        if ($phone !== null && trim($phone) !== '') {
            $cleanPhone = Validate::normalizePhone($phone) ?: null;
        }

        try {
            $existing = Db::fetchOne('SELECT id, phone_number FROM devices WHERE device_code = ? LIMIT 1', [$extDevCode]);
            if ($existing === null) {
                return (int) Db::insert('devices', [
                    'device_code'         => $extDevCode,
                    'name'                => 'WhatsApp Web (Chrome Ext)',
                    'phone_number'        => $cleanPhone,
                    'status'              => 'connected',
                    'gateway_status_note' => 'Aktif di WhatsApp Web (Ekstensi Chrome)',
                    'last_seen_at'        => $now,
                    'created_by'          => $userId,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
            }
            $upd = [
                'status'              => 'connected',
                'gateway_status_note' => 'Aktif di WhatsApp Web (Ekstensi Chrome)',
                'last_seen_at'        => $now,
                'deleted_at'          => null,
                'updated_at'          => $now,
            ];
            if ($cleanPhone !== null) {
                $upd['phone_number'] = $cleanPhone;
            }
            Db::update('devices', (int) $existing['id'], $upd);
            return (int) $existing['id'];
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param array<string,mixed> $q
     */
    /**
     * Operator hanya melihat status device owner-nya: nama dan status (terhubung,
     * terputus, atau gangguan). Nomor, kode sesi, dan pemilik tidak ikut dikirim.
     */
    public static function ringkasanUntukOperator(array $row): array
    {
        return [
            'id'     => (int) ($row['id'] ?? 0),
            'name'   => (string) ($row['name'] ?? ''),
            'status' => (string) ($row['status'] ?? 'offline'),
        ];
    }

    public function list(array $q, ?array $viewer = null): array
    {
        // Self-healing: sebelum membaca daftar, tandai yang heartbeat-nya
        // sudah basi. Cheap (satu UPDATE berindeks kecil) dan membuat
        // dashboard selalu menampilkan kenyataan, bukan status terakhir
        // yang ditulis sebelum Node mati.
        $this->markStaleOffline();

        $limit  = Validate::limit($q, 50, 200);
        $offset = max(0, (int) ($q['offset'] ?? 0));

        $where  = ['d.deleted_at IS NULL'];
        $params = [];

        // Kepemilikan: superadmin lihat semua; admin lihat miliknya + yang tanpa
        // pemilik; operator hanya miliknya. Tanpa viewer (pemanggil internal) tidak difilter.
        if ($viewer !== null && ($viewer['role'] ?? '') !== 'superadmin') {
            $uid = (int) ($viewer['id'] ?? 0);
            if (($viewer['role'] ?? '') === 'admin') {
                $where[] = 'd.created_by = ?';
                $params[] = $uid;
            } else {
                // Operator melihat device owner-nya juga; daftarnya hanya status (lihat ringkasanUntukOperator).
                $owner = (int) ($viewer['owner_id'] ?? 0);
                $where[] = 'd.created_by IN (?, ?)';
                $params[] = $uid;
                $params[] = $owner > 0 ? $owner : $uid;
            }
        }

        Validate::dateRangeWhere($q, 'd.created_at', $where, $params);
        if (!empty($q['status'])) {
            $st = (string) $q['status'];
            if ($st === 'offline_group') {
                $where[] = "d.status IN ('offline', 'disconnected', 'failed')";
            } elseif ($st === 'waiting_group') {
                $where[] = "d.status IN ('waiting_scan', 'initializing', 'connecting', 'reconnecting')";
            } elseif ($st === 'judol') {
                $where[] = 'EXISTS (SELECT 1 FROM users uj WHERE uj.id = d.created_by AND (uj.is_blocked_judol = 1 OR uj.judol_violation_count > 0))';
            } else {
                $where[] = 'd.status = ?';
                $params[] = $st;
            }
        }
        if (!empty($q['type'])) {
            if ($q['type'] === 'chrome') {
                $where[] = "d.device_code LIKE 'CHROME_EXT%'";
            } elseif ($q['type'] === 'wa') {
                $where[] = "d.device_code NOT LIKE 'CHROME_EXT%'";
            }
        }
        if (!empty($q['search'])) {
            $where[] = '(d.name LIKE ? OR d.device_code LIKE ? OR d.phone_number LIKE ? OR EXISTS (SELECT 1 FROM users ux WHERE ux.id = d.created_by AND (ux.username LIKE ? OR ux.full_name LIKE ?)))';
            $like = '%' . (string) $q['search'] . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);

        $total = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM devices d WHERE {$whereSql}",
            $params
        );

        $rows = Db::fetchAll(
            "SELECT d.*,
                    u.username AS owner_username,
                    u.full_name AS owner_name,
                    u.business_name AS owner_business,
                    u.subscription_tier AS owner_tier,
                    (SELECT COUNT(*) FROM auto_replies r WHERE r.device_id = d.id AND r.is_active = 1) AS active_replies,
                    (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id AND m.direction = 'out') AS message_count,
                    (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id AND m.direction = 'in') AS message_in_count,
                    (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id AND m.direction = 'out' AND DATE(m.created_at) = CURDATE()) AS message_today_count,
                    (SELECT COUNT(*) FROM message_queue mq WHERE mq.device_code = d.device_code AND mq.status IN ('pending', 'processing')) AS queue_pending_count,
                    (SELECT MAX(m.created_at) FROM messages m WHERE m.device_id = d.id AND m.direction = 'out') AS last_out_at
             FROM devices d
             LEFT JOIN users u ON u.id = d.created_by
             WHERE {$whereSql}
             ORDER BY CASE
                        WHEN d.status = 'connected' THEN 0
                        WHEN d.status IN ('waiting_scan', 'initializing', 'connecting', 'reconnecting') THEN 1
                        ELSE 2
                      END ASC,
                      d.id DESC
             " . Db::limit($limit, $offset),
            $params
        );

        $judolOwnerMap = [];
        try {
            $jRows = Db::fetchAll('SELECT id, judol_violation_count, is_blocked_judol FROM users WHERE is_blocked_judol = 1 OR judol_violation_count > 0');
            foreach ($jRows as $jr) {
                $judolOwnerMap[(int) $jr['id']] = [
                    'count'   => (int) ($jr['judol_violation_count'] ?? 0),
                    'blocked' => (int) ($jr['is_blocked_judol'] ?? 0),
                ];
            }
        } catch (\Throwable $e) {
        }

        foreach ($rows as $i => $r) {
            $ownerId = (int) ($r['created_by'] ?? 0);
            $rows[$i]['owner_judol_count']   = $judolOwnerMap[$ownerId]['count'] ?? 0;
            $rows[$i]['owner_blocked_judol'] = $judolOwnerMap[$ownerId]['blocked'] ?? 0;
            $rows[$i]['has_qr'] = !empty($r['qr_data_url']);
            $rows[$i]['pretty_phone'] = $r['phone_number'] !== null
                ? Validate::prettyPhone((string) $r['phone_number'])
                : null;
            $connectedDays = 0;
            $isStaleConnected = false;
            if (($r['status'] ?? '') === 'connected') {
                // updated_at berubah saat heartbeat, jadi tidak bisa dipakai
                // untuk mengukur lama device tidak mengirim pesan.
                $refTime = !empty($r['connected_at'])
                    ? (string) $r['connected_at']
                    : (!empty($r['updated_at']) ? (string) $r['updated_at'] : (string) ($r['created_at'] ?? ''));
                $refTs = $refTime !== '' ? strtotime($refTime) : false;
                $connectedDays = $refTs === false ? 0 : (int) floor(max(0, time() - $refTs) / 86400);
                $isStaleConnected = self::hasNoOutboundForDays(
                    !empty($r['last_out_at']) ? (string) $r['last_out_at'] : null,
                    (string) ($r['created_at'] ?? ''),
                    7
                );
            }
            $rows[$i]['connected_days'] = $connectedDays;
            $rows[$i]['is_stale_connected'] = $isStaleConnected;
            $rows[$i]['is_inactive_7d'] = $isStaleConnected;
            try {
                $fb = (int) Db::fetchValue(
                    "SELECT COUNT(*) FROM messages WHERE device_id = ? AND direction = 'out' AND text LIKE '%FEEDBACK BROADCAST MASUK%'",
                    [(int) $r['id']]
                );
                $rows[$i]['message_count'] = max(0, (int) ($r['message_count'] ?? 0) - $fb);
            } catch (\Throwable $e) {
            }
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
    /**
     * Pindahkan device_code di semua antrean yang masih memakai kode lama.
     * Dipanggil di dalam transaksi bersama update device (lihat devices.php).
     * Folder session di VPS TIDAK ikut dipindah - itu urusan operator.
     */
    public function renameCodeCascade(string $oldCode, string $newCode): void
    {
        foreach (['command_queue', 'message_queue', 'scheduled_messages'] as $table) {
            Db::query(
                "UPDATE {$table} SET device_code = ? WHERE device_code = ?",
                [$newCode, $oldCode]
            );
        }
    }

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
