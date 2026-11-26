<?php
declare(strict_types=1);

/**
 * Lingkungan untuk suite HTTP, supaya tidak pernah menulis ke database aplikasi.
 *
 * Suite HTTP memanggil Apache. Apache menjalankan kode dari htdocs dan
 * membaca database dari config-nya sendiri. Jadi suite HTTP aman hanya kalau
 * Apache menunjuk ke salinan app yang databasenya database uji:
 *
 *   htdocs/wa-gateway-test/  <- salinan php/ dengan config.php -> wa_gateway_test
 *
 * Setiap run: database uji dibangun ulang dari schema.sql + migrasi, dan akun
 * test dibuat dengan password acak. Tidak ada kredensial yang disimpan di file.
 */

/**
 * Tulis ulang nama database di blok 'db' config. Hanya blok itu yang diubah,
 * karena 'name' => 'WA-Gateway' (nama aplikasi) juga ada di config.
 */
function wagw_rewrite_db_name(string $config, string $newName): string
{
    if (!preg_match("/'db'\s*=>\s*\[.*?\]/s", $config, $m)) {
        throw new RuntimeException('Blok db tidak ditemukan di config.');
    }
    $block = $m[0];
    $newBlock = preg_replace("/('name'\s*=>\s*)'[^']*'/", "\$1'" . $newName . "'", $block, 1, $count);
    if ($count !== 1) {
        throw new RuntimeException("Kunci 'name' tidak ditemukan di blok db.");
    }
    return str_replace($block, (string) $newBlock, $config);
}

/** Penjaga: hanya database uji yang boleh di-reset. Database aplikasi ditolak. */
function wagw_assert_test_db(string $name): void
{
    if ($name !== 'wa_gateway_test') {
        throw new RuntimeException('Reset hanya untuk wa_gateway_test, bukan: ' . $name);
    }
}

/** Salin isi php/ ke htdocs, kecuali tests/, config.php, dan credentials. */
function wagw_copy_app(string $src, string $dst): int
{
    $skipDirs = ['tests'];
    $skipFiles = ['config.php', 'credentials.php'];
    if (!is_dir($dst) && !mkdir($dst, 0777, true) && !is_dir($dst)) {
        throw new RuntimeException('Tidak bisa membuat ' . $dst);
    }
    $count = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        $rel = substr($item->getPathname(), strlen($src) + 1);
        $top = explode(DIRECTORY_SEPARATOR, $rel)[0];
        if (in_array($top, $skipDirs, true) || in_array(basename($rel), $skipFiles, true)) {
            continue;
        }
        $target = $dst . DIRECTORY_SEPARATOR . $rel;
        if ($item->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0777, true);
            }
            continue;
        }
        copy($item->getPathname(), $target);
        $count++;
    }
    return $count;
}

/** Bangun ulang database uji: drop semua tabel, lalu schema + migrasi. */
function wagw_reset_test_db(PDO $pdo, string $dbName, string $installDir): void
{
    wagw_assert_test_db($dbName);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $pdo->exec((string) file_get_contents($installDir . '/schema.sql'));
    $pdo->exec((string) file_get_contents($installDir . '/migration-2026-10-device-id.sql'));
}

/** Koneksi ke server MySQL tanpa memilih database (untuk CREATE DATABASE). */
function wagw_server_pdo(array $db): PDO
{
    return new PDO(
        sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], (int) $db['port'], $db['charset'] ?? 'utf8mb4'),
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

/**
 * Siapkan semua untuk suite HTTP. Mengembalikan env yang harus diset untuk
 * proses test: alamat salinan app dan akun test.
 *
 * @return array<string,string>
 */
function wagw_prepare_http_env(string $phpDir, string $htdocs): array
{
    $cfgPath = $phpDir . '/config.php';
    $cfgText = (string) file_get_contents($cfgPath);
    $cfg = require $cfgPath;
    $db = $cfg['db'];

    $testCfg = wagw_rewrite_db_name($cfgText, 'wa_gateway_test');
    // Base URL di config (dipakai link QR dan sejenisnya) ikut ke salinan test.
    $testCfg = str_replace('localhost/wa-gateway', 'localhost/wa-gateway-test', $testCfg);
    wagw_assert_test_db('wa_gateway_test');

    $pdo = wagw_server_pdo($db);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `wa_gateway_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `wa_gateway_test`');
    wagw_reset_test_db($pdo, 'wa_gateway_test', $phpDir . '/install');

    $user = 'wagw_test';
    $pass = bin2hex(random_bytes(12));
    $stmt = $pdo->prepare(
        "INSERT INTO users (username, password_hash, full_name, role, status, created_at, updated_at)
         VALUES (?, ?, 'Akun Test', 'admin', 'active', NOW(), NOW())"
    );
    $stmt->execute([$user, password_hash($pass, PASSWORD_DEFAULT)]);

    // Suite HTTP mengambil device pertama yang belum terhapus. Database uji baru
    // kosong, jadi satu device uji disediakan supaya skenario itu bisa jalan.
    $pdo->prepare("INSERT INTO devices (device_code, name, status, created_at, updated_at)
                   VALUES ('wagw_test_device', 'Device Uji', 'disconnected', NOW(), NOW())")
        ->execute();

    // Token bridge dan base URL di database uji. Token diambil dari .env (hanya
    // dibaca) supaya cocok dengan Node yang sedang dipakai; .env tidak ditulis.
    $token = wagw_gateway_token_from_env(dirname($phpDir) . '/.env') ?? bin2hex(random_bytes(32));
    $base  = 'http://localhost/wa-gateway-test';
    $up = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)');
    $up->execute(['NODE_API_TOKEN', $token]);
    $up->execute(['GATEWAY_BASE_URL', $base]);
    // Verifikasi bearer mencocokkan juga users.api_token (lib/apitoken.php), jadi
    // akun test ikut memegang token yang sama dengan settings dan .env.
    $pdo->prepare('UPDATE users SET api_token = ?, api_token_created_at = NOW() WHERE username = ?')
        ->execute([$token, $user]);

    $app = rtrim($htdocs, '/\\') . DIRECTORY_SEPARATOR . 'wa-gateway-test';
    wagw_copy_app($phpDir, $app);
    file_put_contents($app . DIRECTORY_SEPARATOR . 'config.php', $testCfg);

    return [
        'WA_TEST_DB_NAME' => 'wa_gateway_test',
        'WAGW_BASE_URL'   => 'http://localhost/wa-gateway-test',
        'WAGW_TEST_USER'  => $user,
        'WAGW_TEST_PASS'  => $pass,
    ];
}

/**
 * Ambil GATEWAY_TOKEN dari file .env (hanya dibaca). Null kalau tidak ada.
 */
function wagw_gateway_token_from_env(string $envPath): ?string
{
    if (!is_file($envPath)) {
        return null;
    }
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (preg_match('/^\s*GATEWAY_TOKEN\s*=\s*(.+?)\s*$/', $line, $m)) {
            $v = trim($m[1], "\"'");
            return $v !== '' ? $v : null;
        }
    }
    return null;
}

/**
 * Apakah salinan app menjawab di alamat ini? Dicek sekali sebelum suite HTTP.
 * Jawaban 401 JSON juga dihitung hidup: artinya Apache dan PHP berjalan.
 */
function wagw_http_reachable(string $base): bool
{
    if (trim($base) === '') {
        return false;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    $body = @file_get_contents(rtrim($base, '/') . '/api.php/api/v1/auth/me', false, $ctx);
    return $body !== false && strpos($body, '"success"') !== false;
}

/** Bersihkan database uji setelah run. Database aplikasi tidak pernah disentuh. */
function wagw_teardown_test_db(string $phpDir): void
{
    $cfg = require $phpDir . '/config.php';
    $pdo = wagw_server_pdo($cfg['db']);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `wa_gateway_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `wa_gateway_test`');
    wagw_reset_test_db($pdo, 'wa_gateway_test', $phpDir . '/install');
}
