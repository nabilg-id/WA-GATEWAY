<?php
declare(strict_types=1);

// Repository CommandRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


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
                    'backup_session', 'restore_session', 'request_pairing_code'];
        if (!in_array($command, $allowed, true)) {
            throw new InvalidArgumentException('Command tidak dikenal: ' . $command);
        }
        // Perintah kirim pesan hanya boleh ke nomor personal. Grup ditolak di sini,
        // sebelum masuk antrean yang nanti dijalankan Node.
        if ($command === 'send_message' && !Validate::isSendableJid((string) ($payload['to'] ?? ''))) {
            throw new ApiException('Tujuan harus nomor personal. Grup tidak bisa dikirimi pesan.', 422);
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
    public function list(int $limit, ?string $status = null, ?array $viewer = null): array
    {
        $where  = ['1=1'];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        // Perintah mengikuti device-nya: hanya device yang boleh dilihat pemanggil.
        $batasan = Scope::owned($viewer, 'dv.created_by');
        if ($batasan !== null) {
            $where[] = "device_code IN (SELECT dv.device_code FROM devices dv WHERE {$batasan[0]})";
            $params = array_merge($params, $batasan[1]);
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
