<?php
declare(strict_types=1);

// Repository ScheduleRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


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

        // Jadwal ke grup tidak pernah dibuat, sekalipun lolos dari pemeriksaan di route.
        foreach ($items as $it) {
            if (!Validate::isSendableJid((string) ($it['data']['target_jid'] ?? ''))) {
                throw new ApiException('Tujuan harus nomor personal. Grup tidak bisa dijadwalkan.', 422);
            }
        }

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
    public function list(array $q, ?array $viewer = null): array
    {
        $limit  = Validate::limit($q, 50, 200);
        $offset = max(0, (int) ($q['offset'] ?? 0));

        [$where, $params] = self::buildWhere($q);

        // Batas data: jadwal milik user lain tidak ikut dihitung atau ditampilkan.
        $scope = Scope::owned($viewer, 'created_by');
        if ($scope !== null) {
            $where = '(' . $where . ') AND ' . $scope[0];
            $params = array_merge($params, $scope[1]);
        }

        $total = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM scheduled_messages WHERE {$where}",
            $params
        );
        $rows = Db::fetchAll(
            "SELECT * FROM scheduled_messages WHERE {$where}
             ORDER BY scheduled_at ASC, id ASC " . Db::limit($limit, $offset),
            $params
        );

        return ['items' => Scope::tambahPembuat($rows, 'created_by'), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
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
            // Blacklist milik pembuat jadwal ini, bukan variabel dari pemanggil lain.
            $owner = isset($row['created_by']) && $row['created_by'] !== null ? (int) $row['created_by'] : null;

            if (Repo::devices()->findByCode($code) === null) {
                $this->markResult($id, false, 'Device ' . $code . ' tidak ada atau sudah dihapus. '
                    . 'Jadwal dibatalkan - pilih device lain lalu import ulang.');
                $stats['skipped']++;
                continue;
            }

            if ($jid !== '' && Repo::contacts()->isBlacklisted($jid, $owner)) {
                Db::query(
                    "UPDATE scheduled_messages SET status = 'cancelled', error = ? WHERE id = ?",
                    ['Nomor di-blacklist (minta berhenti / STOP) - tidak dikirim.', $id]
                );
                $stats['skipped']++;
                continue;
            }

            $ownerUser = $owner > 0 ? Repo::users()->findById($owner) : null;
            if ($ownerUser !== null) {
                $totalQuota = RateLimit::checkTotalQuota($ownerUser);
                if (!$totalQuota['allowed']) {
                    $this->markResult($id, false, (string) ($totalQuota['reason'] ?? 'Kuota paket Demo/Free habis.'));
                    $stats['failed']++;
                    continue;
                }
            }

            $quota = RateLimit::checkSendQuota($code);
            if (!$quota['allowed']) {
                $this->markResult($id, false, (string) ($quota['reason'] ?? 'Kuota paket Demo/Free habis.'));
                $stats['failed']++;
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

            if (!Validate::isSendableJid((string) $row['target_jid'])) {
                Db::query("UPDATE scheduled_messages SET status = 'failed', error = ? WHERE id = ?", ['Tujuan bukan nomor personal (grup tidak dikirimi).', $id]);
                continue;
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
    public function cancelBatch(string $batchCode, string $reason = '', ?array $viewer = null): int
    {
        if ($batchCode === '') {
            return 0;
        }

        // Hanya baris yang boleh dilihat pemanggil; batch orang lain tidak ikut dibatalkan.
        $batasan = Scope::owned($viewer, 'created_by');
        $sql = "UPDATE scheduled_messages
             SET status = 'cancelled', error = ?
             WHERE batch_code = ? AND status = 'pending'";
        $param = [mb_substr($reason, 0, 255), $batchCode];
        if ($batasan !== null) {
            $sql .= " AND ({$batasan[0]})";
            $param = array_merge($param, $batasan[1]);
        }

        return Db::query($sql, $param)->rowCount();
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
    public function stats(?array $viewer = null): array
    {
        // Batas data: hitungan hanya untuk jadwal yang boleh dilihat viewer.
        $scope = Scope::owned($viewer, 'created_by');
        $rows = Db::fetchAll(
            'SELECT status, COUNT(*) AS c FROM scheduled_messages' .
            ($scope !== null ? ' WHERE ' . $scope[0] : '') . ' GROUP BY status',
            $scope !== null ? $scope[1] : []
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
