<?php
declare(strict_types=1);

// Repository QueueRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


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
        // Grup tidak pernah dikirimi pesan: ditolak sebelum apa pun ditulis.
        if (!Validate::isSendableJid((string) ($data['target_jid'] ?? ''))) {
            throw new ApiException('Tujuan harus nomor personal. Grup tidak bisa dikirimi pesan.', 422);
        }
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
    public function list(array $q, ?array $viewer = null): array
    {
        $limit  = Validate::limit($q, 50, 200);
        $offset = max(0, (int) ($q['offset'] ?? 0));

        $where  = ['1=1'];
        $params = [];
        $scope = Scope::owned($viewer, 'created_by');
        if ($scope !== null) {
            $where[] = $scope[0];
            $params = array_merge($params, $scope[1]);
        }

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
    public function stats(?string $source = null, ?array $viewer = null): array
    {
        $where  = [];
        $param  = [];
        if ($source !== null) {
            $where[] = 'source = ?';
            $param[] = $source;
        }
        $scope = Scope::owned($viewer, 'created_by');
        if ($scope !== null) {
            $where[] = $scope[0];
            $param = array_merge($param, $scope[1]);
        }
        $rows = Db::fetchAll(
            'SELECT status, COUNT(*) AS c FROM message_queue' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY status',
            $param
        );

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
