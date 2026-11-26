<?php
declare(strict_types=1);

/**
 * Kuota operator diuji dengan DUA koneksi database nyata.
 *
 * Tes mengunci baris admin dengan SELECT ... FOR UPDATE di transaksinya sendiri,
 * lalu menjalankan dua worker (proses PHP terpisah) yang masing-masing mencoba
 * membuat operator. Kalau penguncian bekerja, kedua worker tertahan di FOR UPDATE
 * sampai kunci dilepas, lalu hanya satu yang lolos. Tanpa FOR UPDATE, worker tidak
 * tertahan, dan pemeriksaan "tertahan" gagal.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';

T::group('Kuota operator: dua koneksi bersamaan');

if (TestDb::pdo() === null) {
    T::skip('seluruh test kuota bersamaan', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$adm = Db::insert('users', [
    'username' => 'uji_qk_adm_' . $tag, 'password_hash' => 'x',
    'role' => 'admin', 'subscription_max_users' => 1,
]);

$worker = $root . '/tests/quota_worker.php';
$file   = [];
$proses = [];
$menunggu = 0;
$pdo = Db::pdo();

$pdo->beginTransaction();
try {
    // Kunci baris admin seperti yang dilakukan buatOperatorBerkuota.
    Db::fetchOne('SELECT subscription_max_users FROM users WHERE id = ? FOR UPDATE', [$adm]);

    foreach ([1, 2] as $n) {
        $file[$n] = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wagw_quota_' . $tag . '_' . $n . '.json';
        $proses[$n] = proc_open(
            [PHP_BINARY, $worker, (string) $adm, 'uji_qk_op' . $n . '_' . $tag],
            [0 => ['pipe', 'r'], 1 => ['file', $file[$n], 'w'], 2 => ['file', $file[$n] . '.err', 'w']],
            $pipes,
            $root
        );
        if (is_resource($proses[$n])) {
            fclose($pipes[0]);
        }
    }

    // Tunggu sampai kedua worker mengantre di FOR UPDATE (maks 10 detik).
    // ID <> CONNECTION_ID() membuang kueri pemeriksaan ini sendiri.
    $batas = microtime(true) + 10;
    while (microtime(true) < $batas) {
        $menunggu = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM information_schema.PROCESSLIST
             WHERE DB = DATABASE() AND ID <> CONNECTION_ID()
               AND INFO LIKE '%subscription_max_users%FOR UPDATE%'"
        );
        if ($menunggu >= 2) {
            break;
        }
        usleep(100000);
    }
} finally {
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
}

$hasil = [];
$batasProses = microtime(true) + 20;
foreach ($proses as $n => $p) {
    if (!is_resource($p)) {
        continue;
    }
    while (true) {
        $st = proc_get_status($p);
        if (!$st['running']) {
            break;
        }
        if (microtime(true) > $batasProses) {
            proc_terminate($p);
            break;
        }
        usleep(100000);
    }
    proc_close($p);
    $teks = is_file($file[$n]) ? trim((string) file_get_contents($file[$n])) : '';
    $hasil[$n] = json_decode($teks, true);
}

T::ok('kedua worker tertahan di FOR UPDATE selama kunci dipegang', $menunggu >= 2, 'tertahan: ' . $menunggu);

$ok = 0;
$ditolak = 0;
$kuotaTolak = -1;
foreach ($hasil as $r) {
    if (!is_array($r)) {
        continue;
    }
    if (!empty($r['ok'])) {
        $ok++;
    } else {
        $ditolak++;
        $kuotaTolak = (int) ($r['kuota'] ?? -1);
    }
}
T::eq('tepat satu worker membuat operator', 1, $ok);
T::eq('worker lain ditolak', 1, $ditolak);
T::eq('penolakan menyebut batas kuota 1', 1, $kuotaTolak);
T::eq('hanya satu operator tersimpan untuk admin', 1, Auth::countOperatorsOwnedBy($adm));

foreach ($file as $f) {
    @unlink($f);
    @unlink($f . '.err');
}
Db::query('DELETE FROM users WHERE owner_id = ?', [$adm]);
Db::query('DELETE FROM users WHERE id = ?', [$adm]);

exit(T::summary());
