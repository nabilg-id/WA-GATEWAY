<?php
declare(strict_types=1);

// Repository TemplateRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


/**
 * Template pesan: potongan teks yang disimpan lalu dipakai ulang.
 *
 * Sengaja dipisah dari ScheduleRepo - template tidak punya jadwal, device,
 * atau status pengiriman. Kalau digabung, setiap method di sini akan
 * bergeser ke kolom yang tidak relevan.
 */
final class TemplateRepo
{
    /**
     * @param array<string,mixed> $q filter: q (cari nama/isi), is_active
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function list(array $q = [], ?array $viewer = null): array
    {
        $where  = ['1=1'];
        $params = [];

        $term = trim((string) ($q['q'] ?? ''));
        if ($term !== '') {
            $where[]  = '(name LIKE ? OR body LIKE ?)';
            $like     = '%' . $term . '%';
            $params[] = $like;
            $params[] = $like;
        }
        Validate::dateRangeWhere($q, 'created_at', $where, $params);
        // Batas data: template milik user lain tidak ikut tampil.
        $batas = Scope::owned($viewer, 'created_by');
        if ($batas !== null) {
            $where[] = $batas[0];
            $params = array_merge($params, $batas[1]);
        }

        if (isset($q['is_active']) && $q['is_active'] !== '' && $q['is_active'] !== null) {
            $where[]  = 'is_active = ?';
            $params[] = ((int) $q['is_active']) === 1 ? 1 : 0;
        }

        // Tanpa limit: semua baris (pemanggil lama). Dengan limit: satu halaman,
        // dan total = jumlah yang cocok di seluruh data, bukan jumlah halaman.
        $limit  = isset($q['limit']) ? max(1, min(200, (int) $q['limit'])) : null;
        $offset = max(0, (int) ($q['offset'] ?? 0));
        $whereSql = implode(' AND ', $where);

        $sql = 'SELECT * FROM message_templates WHERE ' . $whereSql
             // Template yang tidak aktif tetap bisa dicari, tapi yang paling
             // sering dipakai naik lebih dulu supaya daftar terasa hidup.
             . ' ORDER BY is_active DESC, usage_count DESC, name ASC'
             . ($limit !== null ? ' ' . Db::limit($limit, $offset) : '');

        $rows = Db::query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
        $total = $limit === null
            ? count($rows)
            : (int) Db::fetchValue("SELECT COUNT(*) FROM message_templates WHERE {$whereSql}", $params);

        foreach ($rows as &$row) {
            $row['id']         = (int) $row['id'];
            $row['is_active']  = (int) $row['is_active'];
            $row['usage_count'] = (int) $row['usage_count'];
            $ph               = Template::placeholders((string) $row['body']);
            $row['placeholders'] = $ph['found'];
            $row['unknown']      = $ph['unknown'];
            $row['preview']      = Template::preview((string) $row['body'], []);
        }
        unset($row);

        return ['items' => Scope::tambahPembuat($rows, 'created_by'), 'total' => $total];
    }

    public function findById(int $id): ?array
    {
        $row = Db::fetchOne('SELECT * FROM message_templates WHERE id = ? LIMIT 1', [$id]);
        return $row === null ? null : $this->shape($row);
    }

    /**
     * Cari template dengan nama persis sama.
     *
     * Dipakai sebelum create/update supaya nama ganda ditolak dengan pesan
     * yang jelas, bukan error database yang tidak bisa dibaca user.
     */
    public function findByName(string $name, int $exceptId = 0, ?int $ownerId = null): ?array
    {
        if ($ownerId !== null && $ownerId > 0) {
            $row = Db::fetchOne(
                'SELECT * FROM message_templates WHERE name = ? AND id <> ? AND created_by = ? LIMIT 1',
                [$name, $exceptId, $ownerId]
            );
        } else {
            $row = Db::fetchOne(
                'SELECT * FROM message_templates WHERE name = ? AND id <> ? LIMIT 1',
                [$name, $exceptId]
            );
        }
        return $row === null ? null : $this->shape($row);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        $id = Db::insert('message_templates', [
            'name'       => (string) $data['name'],
            'body'       => (string) $data['body'],
            'is_active'  => !empty($data['is_active']) ? 1 : 0,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->findById($id) ?: [];
    }

    /**
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(int $id, array $patch): array
    {
        $sets = [];
        $params = [];

        foreach (['name', 'body'] as $f) {
            if (array_key_exists($f, $patch)) {
                $sets[]   = '`' . $f . '` = ?';
                $params[] = (string) $patch[$f];
            }
        }
        if (array_key_exists('is_active', $patch)) {
            $sets[]   = 'is_active = ?';
            $params[] = !empty($patch['is_active']) ? 1 : 0;
        }

        if ($sets === []) {
            return $this->findById($id) ?: [];
        }

        $params[] = $id;
        Db::query(
            'UPDATE message_templates SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        );

        return $this->findById($id) ?: [];
    }

    public function delete(int $id): int
    {
        return Db::query('DELETE FROM message_templates WHERE id = ?', [$id])->rowCount();
    }

    /**
     * Catat dipakai berapa kali.
     *
     * Dipakai untuk mengurutkan daftar: template yang sering dipakai naik.
     * Angkanya dibatasi supaya tidak bisa jadi berarti / meledak kalau ada
     * skrip yang memanggil endpoint ini berulang-ulang.
     */
    public function markUsed(int $id): void
    {
        Db::query(
            'UPDATE message_templates
             SET usage_count = usage_count + 1
             WHERE id = ? AND usage_count < 1000000',
            [$id]
        );
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function shape(array $row): array
    {
        $row['id']          = (int) $row['id'];
        $row['is_active']   = (int) $row['is_active'];
        $row['usage_count'] = (int) $row['usage_count'];

        $ph                 = Template::placeholders((string) $row['body']);
        $row['placeholders'] = $ph['found'];
        $row['unknown']      = $ph['unknown'];
        $row['preview']      = Template::preview((string) $row['body'], []);

        return $row;
    }
}
