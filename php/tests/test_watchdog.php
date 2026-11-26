<?php
/**
 * Uji watchdog markStaleOffline().
 *
 * Skenario: Node.js mati mendadak -> last_seen_at membeku -> dashboard
 * TIDAK BOLEH tetap menampilkan 'connected'. Panggil GET /devices harus
 * otomatis menandai device jadi offline.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
$cfg = require $root . '/config.php';

// Kredensial dari env / file gitignored, BUKAN ditulis di file ini.
// Lihat tests/test_credentials.php.
$creds = test_credentials_or_null();

if (!TestDb::available()) {
    T::group('Watchdog heartbeat');
    T::skip('seluruh test watchdog', 'koneksi MySQL gagal');
    exit(T::summary());
}

if ($creds === null) {
    T::group('Watchdog heartbeat');
    T::skip('seluruh test watchdog', 'kredensial admin tidak tersedia');
    exit(T::summary());
}

$pdo = TestDb::pdo();
$code = 'zz_test_watchdog';
$jar  = 'watchdog';

$pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$code]);
$pdo->prepare(
    'INSERT INTO devices (device_code, name, status, last_seen_at, created_at)
     VALUES (?, ?, ?, NOW(), NOW())'
)->execute([$code, 'uji watchdog', 'connected']);
$id = (int) $pdo->lastInsertId();

/** Baca satu kolom device uji. */
$statusOf = static function () use ($pdo, $id): string {
    $s = $pdo->prepare('SELECT status FROM devices WHERE id = ?');
    $s->execute([$id]);
    return (string) $s->fetchColumn();
};
$noteOf = static function () use ($pdo, $id): string {
    $s = $pdo->prepare('SELECT gateway_status_note FROM devices WHERE id = ?');
    $s->execute([$id]);
    return (string) $s->fetchColumn();
};

/**
 * Panggil daftar device (butuh session).
 *
 * Kredensial diambil dari env / file gitignored, bukan ditulis di sini.
 */
$listDevices = static function () use ($jar, $creds): array {
    $r = Http::req('GET', '/api.php/api/v1/devices', $jar);
    if ($r['code'] === 401) {
        Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
            'username' => $creds[0],
            'password' => $creds[1],
        ]);
        $r = Http::req('GET', '/api.php/api/v1/devices', $jar);
    }
    return $r;
};

// =====================================================================
T::group('Watchdog - status connected dengan heartbeat basi');

// Samakan dengan kondisi setelah Node mati 10 menit lalu.
// Status masih tertulis 'connected', tapi tidak ada yang memperbarui.
$pdo->prepare('UPDATE devices SET status = ?, last_seen_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE id = ?')
    ->execute(['connected', $id]);
T::eq('sebelum: status masih connected (kondisinya realistis)', 'connected', $statusOf());

// Panggil endpoint daftar device. Ini yang harus memicu watchdog.
$r = $listDevices();
T::eq('GET /devices berhasil', 200, $r['code']);
T::eq('setelah: device ditandai offline', 'offline', $statusOf());

// Catatan yang tampil harus menjelaskan kenapa, bukan sekadar "offline".
$note = $noteOf();
T::ok('catatan menyebut heartbeat', stripos($note, 'heartbeat') !== false, 'catatan=' . $note);

// =====================================================================
T::group('Watchdog - heartbeat yang SEGAR tidak boleh disentuh');

// Device yang baru saja melapor harus tetap connected.
$pdo->prepare('UPDATE devices SET status = ?, last_seen_at = NOW() WHERE id = ?')->execute(['connected', $id]);
$listDevices();
T::eq('heartbeat segar tetap connected', 'connected', $statusOf());

// =====================================================================
T::group('Watchdog - device yang soft-deleted tidak disentuh');

// Device terhapus harus tetap terhapus, dan tidak di-count sebagai offline.
$pdo->prepare('UPDATE devices SET status = ?, last_seen_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE), deleted_at = NOW() WHERE id = ?')
    ->execute(['connected', $id]);
$r = $listDevices();

$s = $pdo->prepare('SELECT status, deleted_at FROM devices WHERE id = ?');
$s->execute([$id]);
$d = $s->fetch(PDO::FETCH_ASSOC);
T::ok('device terhapus tetap deleted_at terisi', $d['deleted_at'] !== null);
T::eq('device terhapus tidak diubah jadi offline', 'connected', $d['status']);

$items = $r['json']['data']['items'] ?? [];
T::ok('device terhapus tidak muncul di daftar',
    !in_array($code, array_column($items, 'device_code'), true));

// =====================================================================
T::group('Watchdog - status jujur tidak diubah');

// 'disconnected'/'failed' sudah jujur, jadi watchdog tidak boleh menimpa
// dengan 'offline' (atau sebaliknya).
foreach (['disconnected', 'failed'] as $honest) {
    $pdo->prepare('UPDATE devices SET status = ?, last_seen_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE), deleted_at = NULL WHERE id = ?')
        ->execute([$honest, $id]);
    $listDevices();
    T::eq("status {$honest} tidak ditimpa", $honest, $statusOf());
}

// last_seen_at NULL (device belum pernah melapor) juga harus dianggap basi.
$pdo->prepare('UPDATE devices SET status = ?, last_seen_at = NULL WHERE id = ?')->execute(['connected', $id]);
$listDevices();
T::eq('last_seen_at NULL dianggap basi', 'offline', $statusOf());

// =====================================================================
$pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([$id]);

exit(T::summary());