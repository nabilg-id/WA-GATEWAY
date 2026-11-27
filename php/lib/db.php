<?php
declare(strict_types=1);

if (!defined('APP_SECURE') && PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/**
 * PDO singleton + helper query. Tanpa dependency eksternal (tanpa Composer).
 * Semua query WAJIB lewat prepared statement - jangan pernah concat input user.
 */

final class Db
{
    /** @var PDO|null */
    private static $pdo = null;

    /** @var string|null */
    private static $lastError = null;

    /**
     * @param array $cfg config['db']
     */
    public static function connect(array $cfg): PDO
    {
        // Test CLI: WA_TEST_DB_NAME mengarahkan koneksi ke database uji. Tanpa
        // ini, test menulis ke database aplikasi (data asli). Hanya CLI, supaya
        // Apache dan hosting tidak pernah terpengaruh env ini.
        $cfg = self::testDbOverride($cfg);

        // Pindah database harus dipaksa. Tanpa ini, connect() kedua kali
        // dengan nama database berbeda akan diam-diam mengembalikan koneksi
        // lama - test yang menggeser database akan menulis ke database yang
        // salah, yaitu data asli.
        if (self::$pdo instanceof PDO) {
            $currentDb = self::$pdo->query('SELECT DATABASE()')->fetchColumn();
            $wantDb    = $cfg['name'] ?? '';
            if ((string) $currentDb === (string) $wantDb) {
                return self::$pdo;
            }
            self::$pdo = null;

            // Cache setting terikat ke database asal. Kalau tidak dibuang
            // di sini, Settings::get() akan mengembalikan nilai dari
            // database yang sudah ditinggalkan.
            if (class_exists('Settings', false)) {
                Settings::clearCache();
            }
        }

        $charset = $cfg['charset'] ?? 'utf8mb4';
        $collation = $cfg['collation'] ?? 'utf8mb4_unicode_ci';
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'] ?? 'localhost',
            (int) ($cfg['port'] ?? 3306),
            $cfg['name'] ?? '',
            $charset
        );

        self::$pdo = new PDO($dsn, $cfg['user'] ?? '', $cfg['pass'] ?? '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // WAJIB false: prepared statement dieksekusi di server, mitigasi SQLi
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => self::initCommand($charset, $collation),
        ]);

        // Sablon time_zone MySQL ke zona aplikasi.
        //
        // Tanpa ini NOW() / CURRENT_TIMESTAMP memakai zona sistem server,
        // sedangkan kolom yang kita tulis sendiri pakai date() PHP. Kalau
        // keduanya beda, kolom created_at (default MySQL) dan
        // last_seen_at (tulis PHP) jadi berbeda beberapa jam.
        //
        // Dipakai offset numerik (+07:00), bukan nama zona seperti
        // 'Asia/Jakarta', karena tabel time_zone MySQL sering tidak terisi
        // di shared hosting dan SET time_zone='Asia/Jakarta' akan error.
        $offset = date('P');
        if ($offset !== '' && $offset !== '+00:00') {
            try {
                self::$pdo->exec("SET time_zone = '{$offset}'");
            } catch (Throwable $e) {
                // Zona yang tidak dikenal tidak boleh menggagalkan boot.
            }
        }

        return self::$pdo;
    }

    /**
     * Perintah yang dijalankan tiap koneksi baru.
     */
    private static function initCommand(string $charset, string $collation): string
    {
        return "SET NAMES {$charset} COLLATE {$collation}";
    }

    /**
     * Connect tanpa memilih database - dipakai install.php untuk CREATE DATABASE.
     *
     * @param array $cfg config['db']
     */
    /**
     * Arahkan koneksi ke database uji kalau WA_TEST_DB_NAME diset dan ini CLI.
     * Nama database aplikasi ditolak: test tidak boleh menyentuh data asli.
     *
     * @param array<string,mixed> $cfg
     * @return array<string,mixed>
     */
    public static function testDbOverride(array $cfg, ?string $sapi = null, ?string $env = null): array
    {
        $sapi = $sapi ?? PHP_SAPI;
        $env  = $env ?? (string) getenv('WA_TEST_DB_NAME');
        $name = trim($env);
        if ($sapi !== 'cli') {
            return $cfg;
        }
        if ($name === '') {
            // Gagal tertutup: CLI tanpa env tidak boleh diam-diam menulis ke database aplikasi.
            throw new RuntimeException('WA_TEST_DB_NAME belum diset. Skrip CLI hanya boleh memakai database uji: jalankan lewat tests/run.php atau set WA_TEST_DB_NAME=wa_gateway_test.');
        }
        if ($name === (string) ($cfg['name'] ?? '')) {
            throw new RuntimeException('WA_TEST_DB_NAME menunjuk database aplikasi (' . $name . '). Test menolak berjalan.');
        }
        $cfg['name'] = $name;
        return $cfg;
    }

    public static function connectWithoutDb(array $cfg): PDO
    {
        $charset = $cfg['charset'] ?? 'utf8mb4';
        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            $cfg['host'] ?? 'localhost',
            (int) ($cfg['port'] ?? 3306),
            $charset
        );

        return new PDO($dsn, $cfg['user'] ?? '', $cfg['pass'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    public static function pdo(): PDO
    {
        if (!self::$pdo instanceof PDO) {
            throw new RuntimeException('Database belum terhubung. Panggil Db::connect() dulu.');
        }
        return self::$pdo;
    }

    public static function isConnected(): bool
    {
        return self::$pdo instanceof PDO;
    }

    public static function lastError(): ?string
    {
        return self::$lastError;
    }

    /**
     * Jalankan query dengan prepared statement.
     *
     * @param string $sql
     * @param array  $params
     */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        try {
            $stmt = self::pdo()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            self::$lastError = $e->getMessage();
            throw $e;
        }
    }

    /**
     * Ambil banyak baris.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /**
     * Ambil satu baris, atau null.
     *
     * @return array<string,mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Ambil satu nilai kolom pertama, atau null.
     *
     * @return mixed
     */
    public static function fetchValue(string $sql, array $params = [])
    {
        $val = self::query($sql, $params)->fetchColumn();
        return $val === false ? null : $val;
    }

    /**
     * Jalankan INSERT dan kembalikan id baru.
     *
     * @param string              $table nama tabel (whitelist-kan di caller)
     * @param array<string,mixed> $data  kolom => nilai
     */
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $colSql = implode(', ', $cols);
        $phSql = implode(', ', array_map(static function ($c) {
            return ':' . $c;
        }, $cols));

        $params = [];
        foreach ($data as $col => $val) {
            $params[':' . $col] = $val;
        }

        self::query("INSERT INTO {$table} ({$colSql}) VALUES ({$phSql})", $params);
        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Jalankan UPDATE dengan WHERE dari kolom primary.
     * Contoh: Db::update('devices', $id, ['name' => 'Baru'])
     *
     * @param string              $table
     * @param int|string          $id
     * @param array<string,mixed> $data
     */
    public static function update(string $table, $id, array $data): int
    {
        if (empty($data)) {
            return 0;
        }
        $setSql = implode(', ', array_map(static function ($col) {
            return $col . ' = :set_' . $col;
        }, array_keys($data)));

        $params = [];
        foreach ($data as $col => $val) {
            $params[':set_' . $col] = $val;
        }
        $params[':id'] = $id;

        return self::query("UPDATE {$table} SET {$setSql} WHERE id = :id", $params)->rowCount();
    }

    /**
     * Bangun klausa LIMIT yang aman untuk di-inline ke SQL.
     *
     * PENTING: jangan pernah pakai `LIMIT ?, ?` sebagai prepared statement
     * di sini. Dengan PDO::ATTR_EMULATE_PREPARES = false, MariaDB 10.4
     * mengembalikan 0 BARIS kalau offset-nya 0 - meaning pagination
     * halaman pertama selalu kosong. `LIMIT ? OFFSET ?` jalan, tapi
     * paling aman adalah meng-inline nilai yang sudah dipastikan integer.
     *
     * Karena nilainya sudah lewat (int) dan di-clamp, tidak ada risiko
     * SQL injection - tidak ada karakter lain yang bisa lolos.
     */
    public static function limit(int $limit, int $offset = 0): string
    {
        $limit  = max(0, min(100000, $limit));
        $offset = max(0, min(100000000, $offset));
        return "LIMIT {$limit} OFFSET {$offset}";
    }

    /**
     * Jalankan transaksi. Rollback otomatis kalau ada exception.
     *
     * @param callable(PDO):mixed $callback
     * @return mixed nilai balik dari callback
     */
    public static function transaction(callable $callback)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cek apakah sebuah tabel ada. Dipakai install.php.
     */
    public static function tableExists(string $table): bool
    {
        $row = self::fetchOne(
            'SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        return (int) ($row['c'] ?? 0) > 0;
    }

    /**
     * Ambil daftar tabel yang ada di database sekarang.
     *
     * @return array<int,string>
     */
    public static function listTables(): array
    {
        $rows = self::fetchAll(
            'SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        );
        return array_map(static function (array $r) {
            return $r['TABLE_NAME'];
        }, $rows);
    }
}