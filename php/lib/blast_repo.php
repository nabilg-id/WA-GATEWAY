<?php
declare(strict_types=1);

/**
 * Repository untuk WA Blast Campaign & Recipients Feedback.
 */
final class BlastRepo
{
    /**
     * Buat kampanye blast baru beserta antrean penerima & scheduled_messages.
     *
     * @param array<string,mixed> $campaignData
     * @param array<int,array{phone:string,name?:string,message?:string}> $recipients
     * @return array{id:int,name:string,total_contacts:int}
     */
    public static function createCampaign(array $campaignData, array $recipients): array
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();

        try {
            $name         = trim((string) ($campaignData['name'] ?? 'Broadcast ' . date('d M Y H:i')));
            $deviceCode   = trim((string) ($campaignData['device_code'] ?? ''));
            $defaultMsg   = (string) ($campaignData['message'] ?? '');
            $delayMin     = max(5, (int) ($campaignData['delay_min_sec'] ?? 60));
            $delayMax     = max($delayMin, (int) ($campaignData['delay_max_sec'] ?? 120));
            $createdBy    = isset($campaignData['created_by']) ? (int) $campaignData['created_by'] : null;
            $startAtStr   = !empty($campaignData['start_at']) ? (string) $campaignData['start_at'] : date('Y-m-d H:i:s');
            $currentTime  = strtotime($startAtStr) ?: time();

            $recType      = trim((string) ($campaignData['recurrence_type'] ?? 'once'));
            $recDays      = !empty($campaignData['recurrence_days']) ? (string) $campaignData['recurrence_days'] : null;
            $nextRunAt    = null;

            // Hitung next_run_at untuk blast berulang jika tipe bukan 'once'
            if ($recType === 'daily') {
                $nextRunAt = date('Y-m-d H:i:s', $currentTime + 86400);
            } elseif ($recType === 'weekly') {
                $nextRunAt = date('Y-m-d H:i:s', $currentTime + (7 * 86400));
            } elseif ($recType === 'monthly') {
                $nextRunAt = date('Y-m-d H:i:s', strtotime('+1 month', $currentTime));
            }

            // Insert Campaign
            $campaignId = (int) Db::insert('broadcast_campaigns', [
                'name'            => $name,
                'device_code'     => $deviceCode,
                'message'         => $defaultMsg,
                'delay_min_sec'   => $delayMin,
                'delay_max_sec'   => $delayMax,
                'status'          => 'running',
                'total_contacts'  => count($recipients),
                'sent_count'      => 0,
                'failed_count'    => 0,
                'reply_count'     => 0,
                'created_by'      => $createdBy,
                'recurrence_type' => $recType,
                'recurrence_days' => $recDays,
                'next_run_at'     => $nextRunAt,
            ]);

            $batchCode = 'blast_' . $campaignId . '_' . bin2hex(random_bytes(3));

            $stRec = $pdo->prepare('
                INSERT INTO broadcast_recipients (campaign_id, phone, name, status, scheduled_at)
                VALUES (?, ?, ?, "pending", ?)
            ');

            $stSched = $pdo->prepare('
                INSERT INTO scheduled_messages (
                    device_code, target_phone, target_jid, text, scheduled_at,
                    delay_min_sec, delay_max_sec, status, batch_code, import_row, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, "pending", ?, ?, ?)
            ');

            $rowIdx = 1;
            foreach ($recipients as $item) {
                $rawPhone = (string) ($item['phone'] ?? '');
                $phone = (string) Validate::normalizePhone($rawPhone);
                if ($phone === '') {
                    continue;
                }

                $contactName = isset($item['name']) ? trim((string) $item['name']) : '';
                $itemMsg = !empty($item['message']) ? (string) $item['message'] : $defaultMsg;

                // Variabel pengganti {nama} / {name} dan {nomor} / {phone}
                $customText = str_replace(
                    ['{nama}', '{name}', '{nomor}', '{phone}'],
                    [$contactName ?: 'Kak', $contactName ?: 'Kak', $phone, $phone],
                    $itemMsg
                );

                $schedDateStr = date('Y-m-d H:i:s', $currentTime);

                $stRec->execute([
                    $campaignId,
                    $phone,
                    $contactName ?: null,
                    $schedDateStr
                ]);

                $targetJid = $phone . '@s.whatsapp.net';
                $stSched->execute([
                    $deviceCode,
                    $phone,
                    $targetJid,
                    $customText,
                    $schedDateStr,
                    $delayMin,
                    $delayMax,
                    $batchCode,
                    $rowIdx,
                    $createdBy
                ]);

                // Tambahkan jeda untuk kontak berikutnya
                $gap = ($delayMin === $delayMax) ? $delayMin : random_int($delayMin, $delayMax);
                $currentTime += $gap;
                $rowIdx++;
            }

            $pdo->commit();

            return [
                'id'             => $campaignId,
                'name'           => $name,
                'total_contacts' => $rowIdx - 1,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Buang nomor yang tidak sah, dobel, atau di-blacklist sebelum kampanye dibuat.
     *
     * WA Sender dan import jadwal sudah menolak nomor blacklist; tanpa ini,
     * blast menjadi satu-satunya jalan mengirim ke orang yang minta berhenti.
     *
     * @param array<int,array<string,mixed>> $recipients
     * @return array{items:array<int,array<string,string>>,skipped:int}
     */
    public static function filterRecipients(array $recipients, ?int $owner): array
    {
        $items = [];
        $seen  = [];
        foreach ($recipients as $r) {
            $phone = (string) Validate::normalizePhone((string) ($r['phone'] ?? ''));
            if ($phone === '' || isset($seen[$phone])
                || Repo::contacts()->isBlacklisted($phone . '@s.whatsapp.net', $owner)) {
                continue;
            }
            $seen[$phone] = true;
            $item = ['phone' => $phone, 'name' => trim((string) ($r['name'] ?? ''))];
            // Pesan per nomor = template yang diacak di modal. createCampaign
            // memakainya kalau ada, kalau tidak jatuh ke pesan default.
            if (isset($r['message']) && trim((string) $r['message']) !== '') {
                $item['message'] = (string) $r['message'];
            }
            $items[] = $item;
        }
        return ['items' => $items, 'skipped' => count($recipients) - count($items)];
    }

    /**
     * Terkirim / gagal / total seluruh pesan blast.
     *
     * Dihitung dari scheduled_messages karena di sanalah cron menulis
     * status kirim; broadcast_recipients.status tidak pernah diperbarui.
     *
     * @return array{sent:int,failed:int,pending:int,cancelled:int,total:int}
     */
    public static function stats(?array $viewer = null): array
    {
        // Batas data: hanya pesan blast dari kampanye yang boleh dilihat viewer.
        $batas = Scope::owned($viewer, 'created_by');
        $rows = Db::fetchAll(
            "SELECT status, COUNT(*) AS c FROM scheduled_messages
             WHERE batch_code LIKE 'blast\\_%'" . ($batas !== null ? ' AND ' . $batas[0] : '') . " GROUP BY status",
            $batas !== null ? $batas[1] : []
        );
        $out = ['sent' => 0, 'failed' => 0, 'pending' => 0, 'cancelled' => 0, 'total' => 0];
        foreach ($rows as $r) {
            $n = (int) $r['c'];
            $key = $r['status'] === 'queued' ? 'pending' : (string) $r['status'];
            if (isset($out[$key])) {
                $out[$key] += $n;
            }
            $out['total'] += $n;
        }
        return $out;
    }

    /**
     * Daftar kampanye beserta hitungan kirim dari scheduled_messages.
     *
     * batch_code kampanye berbentuk blast_{id}_{hex}. Pencocokan memakai
     * SUBSTRING_INDEX, bukan LIKE 'blast_{id}_%': di LIKE, '_' itu wildcard,
     * sehingga kampanye 1 ikut menghitung pesan kampanye 12.
     *
     * @return array<string,mixed>
     */
    public static function listCampaigns(int $limit = 50, int $offset = 0, array $filter = [], ?array $viewer = null): array
    {
        $f = self::cleanCampaignFilters($filter);

        $where = [];
        $params = [];
        // Batas data: kampanye milik user lain tidak ikut tampil.
        $batas = Scope::owned($viewer, 'x.created_by');
        if ($batas !== null) {
            $where[] = $batas[0];
            $params = array_merge($params, $batas[1]);
        }
        if ($f['q'] !== '') {
            // Escape % dan _ supaya dicari sebagai teks biasa, bukan wildcard.
            $where[] = 'x.name LIKE ?';
            $params[] = '%' . addcslashes($f['q'], '%_\\') . '%';
        }
        if ($f['state'] !== '') {
            $where[] = 'x.state_key = ?';
            $params[] = $f['state'];
        }
        if ($f['from'] !== '') {
            $where[] = 'x.created_at >= ?';
            $params[] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            // Batas atas eksklusif di hari berikutnya: 30 April ikut terhitung
            // walaupun dibuat jam 23:30.
            $where[] = 'x.created_at < ?';
            $params[] = (new DateTime($f['to']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        $wsql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $base = self::campaignListBase();

        $rows = Db::fetchAll(
            "SELECT x.* FROM ({$base}) x{$wsql} ORDER BY x.id DESC LIMIT ? OFFSET ?",
            array_merge($params, [$limit, $offset])
        );
        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM ({$base}) x{$wsql}", $params);

        return [
            'items' => Scope::tambahPembuat($rows, 'created_by'),
            'total' => $total,
        ];
    }

    /**
     * Kueri dasar daftar blast, dengan status yang tampil di UI.
     *
     * Status tidak disimpan di database: blast.js menghitungnya dari jumlah
     * pesan pending dan waktu mulai. Aturan SQL di bawah ini harus sama
     * dengan campaignState() di blast.js, urutannya juga.
     */
    private static function campaignListBase(): string
    {
        return "
            SELECT c.id, c.name, c.device_code, c.message, c.delay_min_sec, c.delay_max_sec,
                   c.status, c.total_contacts, c.created_at, c.created_by,
                   c.recurrence_type, c.recurrence_days, c.next_run_at,
                   CASE WHEN c.device_code = 'CHROME_EXT' THEN c.sent_count ELSE COALESCE(s.sent, 0) END AS sent_count,
                   CASE WHEN c.device_code = 'CHROME_EXT' THEN c.failed_count ELSE COALESCE(s.failed, 0) END AS failed_count,
                   COALESCE(s.pending, 0)   AS pending_count,
                   COALESCE(s.cancelled, 0) AS cancelled_count,
                   s.start_at,
                   (SELECT COUNT(*) FROM broadcast_recipients r
                     WHERE r.campaign_id = c.id AND r.has_replied = 1) AS reply_count,
                   CASE
                     WHEN c.status = 'cancelled' THEN 'dihentikan'
                     WHEN COALESCE(s.pending, 0) = 0 THEN 'selesai'
                     WHEN s.start_at > NOW() THEN 'terjadwal'
                     ELSE 'berjalan'
                   END AS state_key
            FROM broadcast_campaigns c
            LEFT JOIN (
                SELECT SUBSTRING_INDEX(batch_code, '_', 2) AS k,
                       SUM(status = 'sent') AS sent,
                       SUM(status = 'failed') AS failed,
                       SUM(status IN ('pending', 'queued')) AS pending,
                       SUM(status = 'cancelled') AS cancelled,
                       MIN(scheduled_at) AS start_at
                FROM scheduled_messages
                WHERE batch_code LIKE 'blast\\\\_%'
                GROUP BY k
            ) s ON s.k = CONCAT('blast_', c.id)
        ";
    }

    /**
     * Rapikan filter riwayat blast. Input yang salah dilempar sebagai
     * InvalidArgumentException, supaya route bisa menjawab 422 dengan pesan.
     *
     * @param array<string,mixed> $raw
     * @return array{q:string,state:string,from:string,to:string}
     */
    public static function cleanCampaignFilters(array $raw): array
    {
        $q = trim((string) ($raw['q'] ?? ''));
        if (strlen($q) > 100) {
            throw new InvalidArgumentException('q: pencarian terlalu panjang (maks 100 karakter).');
        }

        $state = (string) ($raw['state'] ?? '');
        if (!in_array($state, ['', 'berjalan', 'terjadwal', 'selesai', 'dihentikan'], true)) {
            throw new InvalidArgumentException('state: status tidak dikenal.');
        }

        $out = ['q' => $q, 'state' => $state, 'from' => '', 'to' => ''];
        foreach (['from', 'to'] as $k) {
            $v = trim((string) ($raw[$k] ?? ''));
            if ($v === '') {
                continue;
            }
            $d = DateTime::createFromFormat('!Y-m-d', $v);
            if ($d === false || $d->format('Y-m-d') !== $v) {
                throw new InvalidArgumentException($k . ': tanggal harus berformat YYYY-MM-DD.');
            }
            $out[$k] = $v;
        }
        if ($out['from'] !== '' && $out['to'] !== '' && $out['from'] > $out['to']) {
            throw new InvalidArgumentException('from: tanggal mulai setelah tanggal akhir.');
        }
        return $out;
    }

    /**
     * Hentikan blast: batalkan SEMUA pesan yang belum terkirim.
     *
     * Tiga keadaan pesan yang belum terkirim, dan ketiganya harus berhenti:
     *   - scheduled_messages 'pending'  : belum waktunya
     *   - scheduled_messages 'queued'   : sudah dipindah dispatcher ke
     *     message_queue tapi worker belum mengirim (next_attempt_at nanti)
     *   - message_queue 'pending'       : baris antrean dari jadwal 'queued'
     * cancelBatch lama hanya menyentuh yang pertama, jadi tombol "Hentikan"
     * yang memakainya tetap mengirim semua yang sudah di antrean. Pesan yang
     * sedang 'processing' (detik ini sedang dikirim worker) tidak bisa
     * ditarik - paling banyak satu per device.
     *
     * @return array{cancelled:int}
     */
    public static function cancelCampaign(int $campaignId, string $reason = 'Dihentikan dari dashboard'): array
    {
        // '_' di-escape supaya LIKE tidak ikut mencocokkan kampanye lain.
        $like   = 'blast\_' . $campaignId . '\_%';
        $reason = mb_substr($reason, 0, 255);

        return Db::transaction(static function () use ($campaignId, $like, $reason): array {
            Db::query(
                "UPDATE message_queue q JOIN scheduled_messages s ON s.queue_id = q.id
                 SET q.status = 'cancelled', q.error = ?
                 WHERE s.batch_code LIKE ? AND s.status = 'queued' AND q.status = 'pending'",
                [$reason, $like]
            );
            $queued = Db::query(
                "UPDATE scheduled_messages s JOIN message_queue q ON q.id = s.queue_id
                 SET s.status = 'cancelled', s.error = ?
                 WHERE s.batch_code LIKE ? AND s.status = 'queued' AND q.status = 'cancelled'",
                [$reason, $like]
            )->rowCount();
            $pending = Db::query(
                "UPDATE scheduled_messages SET status = 'cancelled', error = ?
                 WHERE batch_code LIKE ? AND status = 'pending'",
                [$reason, $like]
            )->rowCount();
            Db::query("UPDATE broadcast_campaigns SET status = 'cancelled' WHERE id = ?", [$campaignId]);
            return ['cancelled' => $queued + $pending];
        });
    }

    /**
     * Penerima satu kampanye: status kirim dari scheduled_messages,
     * balasan dari broadcast_recipients.
     *
     * @return array<string,mixed>
     */
    public static function listRecipients(int $campaignId, string $statusFilter = '', int $limit = 100, int $offset = 0, ?array $viewer = null): array
    {
        // Kampanye milik user lain: jawab kosong, bukan error, supaya keberadaannya tidak bocor.
        $batasKampanye = Scope::owned($viewer, 'created_by');
        if ($batasKampanye !== null) {
            $milik = Db::fetchValue(
                "SELECT id FROM broadcast_campaigns WHERE id = ? AND {$batasKampanye[0]}",
                array_merge([$campaignId], $batasKampanye[1])
            );
            if ($milik === null) {
                return ['items' => [], 'total' => 0];
            }
        }
        // '_' di-escape supaya LIKE tidak ikut mencocokkan kampanye lain.
        $batchLike = 'blast\\_' . $campaignId . '\\_%';
        $where  = ['r.campaign_id = ?'];
        $params = [$batchLike, $campaignId];

        if ($statusFilter === 'replied') {
            $where[] = 'r.has_replied = 1';
        } elseif ($statusFilter !== '') {
            $where[] = 's.status = ?';
            $params[] = $statusFilter;
        }

        $sqlWhere = implode(' AND ', $where);
        $from = "FROM broadcast_recipients r
                 LEFT JOIN scheduled_messages s
                   ON s.batch_code LIKE ? AND s.target_phone = r.phone
                 WHERE {$sqlWhere}";

        $rows = Db::fetchAll("
            SELECT r.*, s.status AS send_status, s.error AS send_error, s.scheduled_at AS send_at
            {$from}
            ORDER BY r.has_replied DESC, r.id ASC
            LIMIT {$limit} OFFSET {$offset}
        ", $params);

        $total = (int) Db::fetchValue("SELECT COUNT(*) {$from}", $params);

        return [
            'items' => $rows,
            'total' => $total,
        ];
    }

    /**
     * Ambil SEMUA feedback masuk dari kontak yang pernah menerima broadcast (untuk kolom kanan).
     *
     * @return array<string,mixed>
     */
    public static function listAllFeedbacks(int $limit = 100, int $offset = 0, ?array $viewer = null): array
    {
        // Batas data: feedback hanya dari kampanye yang boleh dilihat viewer.
        $batas = Scope::owned($viewer, 'c.created_by');
        $wh = 'r.has_replied = 1';
        $pr = [];
        if ($batas !== null) {
            $wh .= ' AND ' . $batas[0];
            $pr = $batas[1];
        }
        $rows = Db::fetchAll('
            SELECT r.*, c.name as campaign_name, c.device_code
            FROM broadcast_recipients r
            JOIN broadcast_campaigns c ON r.campaign_id = c.id
            WHERE ' . $wh . '
            ORDER BY r.first_reply_at DESC, r.updated_at DESC
            LIMIT ? OFFSET ?
        ', array_merge($pr, [$limit, $offset]));

        $total = (int) Db::fetchValue(
            'SELECT COUNT(*) FROM broadcast_recipients r JOIN broadcast_campaigns c ON r.campaign_id = c.id WHERE ' . $wh,
            $pr
        );

        return [
            'items' => $rows,
            'total' => $total,
        ];
    }

    /**
     * Catat balasan dari suatu nomor telepon ke sistem blast.
     * Mengembalikan data recipient jika nomor tersebut adalah penerima broadcast yang belum diforward.
     *
     * @return array<string,mixed>|null
     */
    public static function recordReply(string $phone, string $replyText): ?array
    {
        $cleanPhone = Validate::normalizePhone($phone);
        if ($cleanPhone === '') {
            return null;
        }

        // Cari recipient terbaru dengan nomor ini
        $rec = Db::fetchOne('
            SELECT r.*, c.device_code, c.name as campaign_name
            FROM broadcast_recipients r
            JOIN broadcast_campaigns c ON r.campaign_id = c.id
            WHERE r.phone = ?
            ORDER BY r.id DESC
            LIMIT 1
        ', [$cleanPhone]);

        if ($rec === null) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $firstTime = empty($rec['first_reply_at']) ? $now : $rec['first_reply_at'];

        Db::query('
            UPDATE broadcast_recipients
            SET has_replied = 1,
                first_reply_at = ?,
                last_reply_text = ?
            WHERE id = ?
        ', [$firstTime, $replyText, $rec['id']]);

        Db::query('
            UPDATE broadcast_campaigns
            SET reply_count = reply_count + 1
            WHERE id = ?
        ', [$rec['campaign_id']]);

        $rec['has_replied'] = 1;
        $rec['first_reply_at'] = $firstTime;
        $rec['last_reply_text'] = $replyText;

        return $rec;
    }

    /**
     * Tandai bahwa feedback kontak sudah diteruskan (forward) ke pemilik bot.
     */
    /**
     * Teruskan balasan satu penerima ke nomor pemilik lewat antrean kirim.
     *
     * Semua kolom antrean diisi di sini (termasuk target_jid, yang NOT NULL).
     * Dulu route memanggil enqueue() tanpa target_jid -> error 500.
     */
    public static function forwardFeedback(int $recipientId, ?string $ownerPhone): int
    {
        if ($ownerPhone === null || $ownerPhone === '') {
            throw new RuntimeException('Nomor WA Pemilik belum ditentukan.');
        }

        $rec = Db::fetchOne(
            'SELECT r.*, c.device_code, c.name AS campaign_name
             FROM broadcast_recipients r JOIN broadcast_campaigns c ON r.campaign_id = c.id
             WHERE r.id = ? LIMIT 1',
            [$recipientId]
        );
        if ($rec === null) {
            throw new RuntimeException('Data penerima broadcast tidak ditemukan.');
        }

        $contactPhone = (string) $rec['phone'];
        $contactName  = (string) ($rec['name'] ?: 'Pelanggan');
        $replyText    = (string) ($rec['last_reply_text'] ?: '-');

        $text = "🔔 *FEEDBACK BROADCAST MASUK*\n\n"
            . "📁 *Kampanye:* " . $rec['campaign_name'] . "\n"
            . "👤 *Dari:* " . $contactName . " (+" . $contactPhone . ")\n"
            . "💬 *Pesan Balasan:*\n\"" . $replyText . "\"\n\n"
            . "👉 *Balas sekarang ke prospek:*\n"
            . "https://wa.me/" . $contactPhone;

        $queueId = Repo::queue()->enqueue([
            'device_code'  => (string) $rec['device_code'],
            'target_jid'   => $ownerPhone . '@s.whatsapp.net',
            'target_phone' => $ownerPhone,
            'text'         => $text,
            'message_type' => 'text',
            'source'       => 'broadcast',
        ]);

        self::markForwarded($recipientId);
        return $queueId;
    }

    /**
     * Balasan pertama dari sebuah nomor diteruskan ke nomor pemilik, SEKALI saja
     * per nomor. Balasan berikutnya dari nomor yang sama tidak diteruskan lagi.
     *
     * Dipanggil dari jalur pesan masuk setelah recordReply() mencocokkan
     * pengirim dengan penerima, jadi tidak ada balasan = tidak dipanggil sama
     * sekali. Yang diteruskan hanya nomor pemilik yang dipilih (OWNER_PHONE),
     * sama dengan tombol Teruskan manual. Pesan dari pemilik sendiri tidak
     * diteruskan, supaya tidak berputar ke dirinya.
     *
     * @return int|null id antrean, atau null kalau tidak perlu diteruskan
     */
    public static function autoForwardReply(int $recipientId, string $fromPhone): ?int
    {
        if ((string) Settings::get('FORWARD_FEEDBACK_ENABLED', '1') !== '1') {
            return null;
        }
        $owner = Validate::normalizePhone((string) Settings::get('OWNER_PHONE', ''));
        if ($owner === null || $owner === '' || $owner === $fromPhone) {
            return null;
        }
        // Satu notifikasi per nomor. Pengecekan dan penandaan harus satu
        // transaksi dengan kunci baris nomor ini (FOR UPDATE): dua balasan
        // bersamaan dari nomor yang sama menunggu giliran, jadi yang kedua
        // melihat "sudah diteruskan" dan berhenti.
        return Db::transaction(static function () use ($recipientId, $fromPhone, $owner): ?int {
            $baris = Db::fetchAll(
                'SELECT id, forwarded_to_owner FROM broadcast_recipients WHERE phone = ? FOR UPDATE',
                [$fromPhone]
            );
            foreach ($baris as $b) {
                if ((int) $b['forwarded_to_owner'] === 1) {
                    return null;
                }
            }
            return self::forwardFeedback($recipientId, $owner);
        });
    }

    public static function markForwarded(int $recipientId): void
    {
        Db::query('
            UPDATE broadcast_recipients
            SET forwarded_to_owner = 1,
                forwarded_at = NOW()
            WHERE id = ?
        ', [$recipientId]);
    }
}
