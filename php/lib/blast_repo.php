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

            // Insert Campaign
            $campaignId = (int) Db::insert('broadcast_campaigns', [
                'name'           => $name,
                'device_code'    => $deviceCode,
                'message'        => $defaultMsg,
                'delay_min_sec'  => $delayMin,
                'delay_max_sec'  => $delayMax,
                'status'         => 'running',
                'total_contacts' => count($recipients),
                'sent_count'     => 0,
                'failed_count'   => 0,
                'reply_count'    => 0,
                'created_by'     => $createdBy,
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
                $phone = Validate::normalizePhone($rawPhone);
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
     * Ambil statistik dan daftar kampanye.
     *
     * @return array<string,mixed>
     */
    public static function listCampaigns(int $limit = 50, int $offset = 0): array
    {
        $rows = Db::fetchAll('
            SELECT c.*,
                   (SELECT COUNT(*) FROM broadcast_recipients r WHERE r.campaign_id = c.id AND r.status = "sent") as sent_actual,
                   (SELECT COUNT(*) FROM broadcast_recipients r WHERE r.campaign_id = c.id AND r.has_replied = 1) as reply_actual
            FROM broadcast_campaigns c
            ORDER BY c.id DESC
            LIMIT ? OFFSET ?
        ', [$limit, $offset]);

        $total = (int) Db::fetchValue('SELECT COUNT(*) FROM broadcast_campaigns');

        return [
            'items' => $rows,
            'total' => $total,
        ];
    }

    /**
     * Ambil daftar penerima / kontak dalam kampanye beserta status feedback-nya.
     *
     * @return array<string,mixed>
     */
    public static function listRecipients(int $campaignId, string $statusFilter = '', int $limit = 100, int $offset = 0): array
    {
        $where = ['campaign_id = ?'];
        $params = [$campaignId];

        if ($statusFilter === 'replied') {
            $where[] = 'has_replied = 1';
        } elseif ($statusFilter !== '') {
            $where[] = 'status = ?';
            $params[] = $statusFilter;
        }

        $sqlWhere = implode(' AND ', $where);

        $rows = Db::fetchAll("
            SELECT * FROM broadcast_recipients
            WHERE {$sqlWhere}
            ORDER BY has_replied DESC, id ASC
            LIMIT {$limit} OFFSET {$offset}
        ", $params);

        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM broadcast_recipients WHERE {$sqlWhere}", $params);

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
    public static function listAllFeedbacks(int $limit = 100, int $offset = 0): array
    {
        $rows = Db::fetchAll('
            SELECT r.*, c.name as campaign_name, c.device_code
            FROM broadcast_recipients r
            JOIN broadcast_campaigns c ON r.campaign_id = c.id
            WHERE r.has_replied = 1
            ORDER BY r.first_reply_at DESC, r.updated_at DESC
            LIMIT ? OFFSET ?
        ', [$limit, $offset]);

        $total = (int) Db::fetchValue('SELECT COUNT(*) FROM broadcast_recipients WHERE has_replied = 1');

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
