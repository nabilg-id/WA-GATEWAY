<?php
declare(strict_types=1);

// Repository MessageRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


// ===========================================================================
// Messages
// ===========================================================================

final class MessageRepo
{
    /**
     * Jumlah pesan AI yang dikirim lewat device milik user: hari ini dan total.
     * Dipakai /auth/me untuk kuota harian Gemini. Hanya source 'ai' yang dihitung.
     *
     * @return array{today:int,total:int}
     */
    public function aiUsage(int $userId): array
    {
        $today = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM messages m
             JOIN devices d ON d.id = m.device_id
             WHERE d.created_by = ? AND m.source = 'ai' AND DATE(m.created_at) = CURDATE()",
            [$userId]
        );
        $total = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM messages m
             JOIN devices d ON d.id = m.device_id
             WHERE d.created_by = ? AND m.source = 'ai'",
            [$userId]
        );
        return ['today' => $today, 'total' => $total];
    }

    /**
     * List riwayat dengan filter + paginasi.
     *
     * Paginasi memakai keyset ((created_at, id)) BUKAN OFFSET supaya
     * konsisten waktu ada pesan baru masuk di tengah halaman.
     *
     * @param array<string,mixed> $q
     */
    public function list(array $q, ?array $viewer = null): array
    {
        $limit = Validate::limit($q, 50, 200);
        $where  = ['1=1'];
        $params = [];
        // Program ini hanya untuk chat personal: grup tidak ditampilkan.
        $where[] = "m.chat_jid NOT LIKE '%@g.us'";
        $scope = Scope::viaDevice($viewer, 'm.device_id');
        if ($scope !== null) {
            $where[] = $scope[0];
            $params = array_merge($params, $scope[1]);
        }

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
                 LEFT JOIN contacts ct ON ct.jid = m.chat_jid AND ct.owner_id = COALESCE(d.created_by, 0)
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
                 LEFT JOIN contacts ct ON ct.jid = m.chat_jid AND ct.owner_id = COALESCE(d.created_by, 0)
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
    public function conversations(array $q, ?array $viewer = null): array
    {
        $limit  = Validate::limit($q, 100, 200);
        $where  = ['1=1'];
        $params = [];
        // Program ini hanya untuk chat personal: grup tidak ditampilkan.
        $where[] = "chat_jid NOT LIKE '%@g.us'";
        $scope = Scope::viaDevice($viewer, 'device_id');
        if ($scope !== null) {
            $where[] = $scope[0];
            $params = array_merge($params, $scope[1]);
        }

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
             LEFT JOIN contacts ct ON ct.jid = lm.chat_jid AND ct.owner_id = COALESCE(d.created_by, 0)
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
    public function stats(array $q, ?array $viewer = null): array
    {
        $where  = ['1=1'];
        $params = [];
        $scope = Scope::viaDevice($viewer, 'device_id');
        if ($scope !== null) {
            $where[] = $scope[0];
            $params = array_merge($params, $scope[1]);
        }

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
    public function exportXlsx(array $q, ?array $viewer = null): string
    {
        $res  = $this->list($q + ['limit' => 10000], $viewer);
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

    public function bulkDelete(array $filters, ?array $viewer = null): int
    {
        $where  = [];
        $params = [];
        $scope  = [];

        // Tenant boundary: jika bukan superadmin, batasi hanya device yang menjadi hak milik viewer
        $devScope = Scope::viaDevice($viewer, 'device_id');
        if ($devScope !== null) {
            $where[] = $devScope[0];
            $params  = array_merge($params, $devScope[1]);
        }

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
        if (empty($where) || ($devScope !== null && count($where) <= 1 && empty($filters['device_id']) && empty($filters['before']) && empty($filters['date_to']))) {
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
