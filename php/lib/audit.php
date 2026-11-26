<?php
declare(strict_types=1);

/**
 * Audit log: jejak setiap aksi mutating.
 *
 * Sengaja TIDAK pernah melempar exception - kegagalan audit tidak boleh
 * menggagalkan aksi bisnis yang sudah berhasil.
 */

final class Audit
{
    private function __construct()
    {
    }

    /**
     * @param array<string,mixed> $meta
     */
    public static function log(string $action, ?string $entity = null, ?string $entityId = null, array $meta = []): void
    {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            Db::insert('audit_logs', [
                'user_id'    => $userId !== null ? (int) $userId : null,
                'action'     => mb_substr($action, 0, 64),
                'entity'     => $entity !== null ? mb_substr($entity, 0, 64) : null,
                'entity_id'  => $entityId !== null ? mb_substr($entityId, 0, 64) : null,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'meta'       => empty($meta) ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            error_log('[wagw-audit] gagal tulis: ' . $e->getMessage());
        }
    }

    /**
     * List audit log dengan paginasi.
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public static function paginate(int $limit, int $offset, array $filters = [], ?array $viewer = null): array
    {
        $where  = ['1=1'];
        $params = [];

        // Pemantauan tim: admin melihat aksinya dan aksi operator miliknya; operator
        // hanya aksinya sendiri; superadmin semua. Entri tanpa pengguna (sistem) hanya superadmin.
        if ($viewer !== null && ($viewer['role'] ?? '') !== 'superadmin') {
            $id = (int) ($viewer['id'] ?? 0);
            if (($viewer['role'] ?? '') === 'admin') {
                $where[] = 'a.user_id IN (SELECT u.id FROM users u WHERE u.id = ? OR u.owner_id = ?)';
                $params[] = $id;
                $params[] = $id;
            } else {
                $where[] = 'a.user_id = ?';
                $params[] = $id;
            }
        }
        // Filter per kelompok aksi, supaya tim bisa memantau satu jenis aktivitas saja.
        $grupAksi = ['blast' => 'blast.%', 'pesan' => 'send.%', 'jadwal' => 'schedule.%', 'template' => 'template.%', 'kontak' => 'contact.%'];
        if (!empty($filters['grup']) && isset($grupAksi[$filters['grup']])) {
            $where[] = 'a.action LIKE ?';
            $params[] = $grupAksi[$filters['grup']];
        }

        if (!empty($filters['action'])) {
            $where[] = 'a.action = ?';
            $params[] = $filters['action'];
        }
        if (!empty($filters['entity'])) {
            $where[] = 'a.entity = ?';
            $params[] = $filters['entity'];
        }
        if (!empty($filters['user_id'])) {
            $where[] = 'a.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'a.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'a.created_at <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);

        $total = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM audit_logs a WHERE {$whereSql}",
            $params
        );

        // Catatan: JANGAN append $limit/$offset ke $params. Klausa LIMIT
        // sudah di-inline oleh Db::limit() karena MariaDB mengembalikan 0
        // baris untuk `LIMIT ?, ?` dengan offset 0 saat native prepares aktif.
        // Parameter berlebih tanpa placeholder membuat PDO mengembalikan
        // hasil kosong tanpa error.
        $items = Db::fetchAll(
            "SELECT a.*, u.username
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE {$whereSql}
             ORDER BY a.id DESC
             " . Db::limit($limit, $offset),
            $params
        );

        foreach ($items as $i => $it) {
            if (!empty($it['meta'])) {
                $decoded = json_decode((string) $it['meta'], true);
                $items[$i]['meta'] = is_array($decoded) ? $decoded : null;
            }
        }

        return ['items' => $items, 'total' => $total];
    }
}