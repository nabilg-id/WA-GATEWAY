<?php
declare(strict_types=1);

// Repository ServerRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.

/**
 * Repository untuk tabel servers (manajemen server VPS & failover).
 */
final class ServerRepo
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function listAll(): array
    {
        $this->ensureTable();
        $rows = Db::fetchAll('SELECT * FROM servers ORDER BY is_active DESC, id ASC');
        return array_map([$this, 'shape'], $rows);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        $this->ensureTable();
        $row = Db::fetchOne('SELECT * FROM servers WHERE id = ? LIMIT 1', [$id]);
        return $row !== null ? $this->shape($row) : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getActiveServer(): ?array
    {
        $this->ensureTable();
        $row = Db::fetchOne('SELECT * FROM servers WHERE is_active = 1 LIMIT 1');
        return $row !== null ? $this->shape($row) : null;
    }

    /**
     * @param array{name:string,host:string,port?:int,status?:string,notes?:string} $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        $this->ensureTable();
        $name = trim((string) ($data['name'] ?? ''));
        $host = trim((string) ($data['host'] ?? ''));
        $port = isset($data['port']) ? (int) $data['port'] : 3000;
        $status = (string) ($data['status'] ?? 'standby');
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;

        $id = Db::insert('servers', [
            'name'       => $name,
            'host'       => $host,
            'port'       => $port,
            'status'     => in_array($status, ['active', 'maintenance', 'standby', 'offline'], true) ? $status : 'standby',
            'is_active'  => 0,
            'notes'      => $notes !== '' ? $notes : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->findById($id);
    }

    /**
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(int $id, array $patch): array
    {
        $this->ensureTable();
        $set = [];
        if (array_key_exists('name', $patch)) {
            $set['name'] = trim((string) $patch['name']);
        }
        if (array_key_exists('host', $patch)) {
            $set['host'] = trim((string) $patch['host']);
        }
        if (array_key_exists('port', $patch)) {
            $set['port'] = (int) $patch['port'];
        }
        if (array_key_exists('status', $patch)) {
            $st = (string) $patch['status'];
            if (in_array($st, ['active', 'maintenance', 'standby', 'offline'], true)) {
                $set['status'] = $st;
            }
        }
        if (array_key_exists('notes', $patch)) {
            $n = trim((string) $patch['notes']);
            $set['notes'] = $n !== '' ? $n : null;
        }

        if ($set !== []) {
            Db::update('servers', $id, $set);
        }

        return $this->findById($id);
    }

    /**
     * Switch / failover server aktif ke ID ini.
     * Semua server lain dijadikan is_active = 0.
     */
    public function setActive(int $id): array
    {
        $this->ensureTable();
        $srv = $this->findById($id);
        if ($srv === null) {
            throw new InvalidArgumentException('Server tidak ditemukan.');
        }

        // Set server target jadi is_active = 1 dan status = 'active'
        Db::query('UPDATE servers SET is_active = 0');
        Db::update('servers', $id, [
            'is_active' => 1,
            'status'    => 'active',
        ]);

        return $this->findById($id);
    }

    public function delete(int $id): bool
    {
        $this->ensureTable();
        $srv = $this->findById($id);
        if ($srv !== null && (int) $srv['is_active'] === 1) {
            throw new ApiException('Server aktif tidak bisa dihapus. Alihkan server aktif ke server lain terlebih dahulu.', 400);
        }
        Db::query('DELETE FROM servers WHERE id = ?', [$id]);
        return true;
    }

    public function ensureTable(): void
    {
        Db::query("CREATE TABLE IF NOT EXISTS servers (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          name VARCHAR(64) NOT NULL,
          host VARCHAR(128) NOT NULL,
          port INT UNSIGNED NOT NULL DEFAULT 3000,
          status ENUM('active','maintenance','standby','offline') NOT NULL DEFAULT 'standby',
          is_active TINYINT(1) NOT NULL DEFAULT 0,
          notes TEXT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_srv_name (name),
          KEY idx_srv_active (is_active, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $cnt = (int) Db::fetchValue('SELECT COUNT(*) FROM servers');
        if ($cnt === 0) {
            Db::insert('servers', [
                'name'       => 'R1 - Server Utama',
                'host'       => 'localhost',
                'port'       => 3000,
                'status'     => 'active',
                'is_active'  => 1,
                'notes'      => 'Server VPS Node.js utama',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Db::insert('servers', [
                'name'       => 'R2 - Server Cadangan',
                'host'       => '127.0.0.1',
                'port'       => 3001,
                'status'     => 'standby',
                'is_active'  => 0,
                'notes'      => 'Server VPS Node.js cadangan / failover',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function shape(array $row): array
    {
        $row['id']        = (int) $row['id'];
        $row['port']      = (int) $row['port'];
        $row['is_active'] = (int) $row['is_active'];
        return $row;
    }
}
