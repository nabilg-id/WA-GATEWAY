<?php
declare(strict_types=1);

// Repository ReplyRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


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
