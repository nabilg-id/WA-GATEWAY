<?php
declare(strict_types=1);

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/auth.php';
require $root . '/lib/repository.php';

T::group('Pengaturan Server & Role Super Admin');

if (TestDb::pdo() === null) {
    T::skip('seluruh test server repo', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);
Repo::servers()->ensureTable();

// 1. Cek Server Awal (R1 aktif default)
$servers = Repo::servers()->listAll();
T::ok('daftar server tidak kosong', count($servers) >= 1);

$active = Repo::servers()->getActiveServer();
T::ok('ada server yang aktif', $active !== null);
T::eq('server aktif is_active=1', 1, (int) ($active['is_active'] ?? 0));

// 2. Buat Server Baru (R3)
$tok = 'SRV_' . bin2hex(random_bytes(3));
$s3 = Repo::servers()->create([
    'name'   => 'R3 - ' . $tok,
    'host'   => '192.168.1.50',
    'port'   => 3002,
    'status' => 'standby',
    'notes'  => 'Server pengujian failover',
]);
T::ok('tambah server R3 berhasil', ($s3['id'] ?? 0) > 0);
T::eq('status awal standby', 'standby', $s3['status']);
T::eq('is_active awal 0', 0, (int) $s3['is_active']);

// 3. Switch Failover ke R3
$switched = Repo::servers()->setActive((int) $s3['id']);
T::eq('R3 sekarang is_active=1', 1, (int) $switched['is_active']);
T::eq('R3 status jadi active', 'active', $switched['status']);

$activeNow = Repo::servers()->getActiveServer();
T::eq('getActiveServer sekarang R3', (int) $s3['id'], (int) $activeNow['id']);

// 4. Ubah status R1 jadi maintenance
$r1 = $servers[0];
$updatedR1 = Repo::servers()->update((int) $r1['id'], [
    'status' => 'maintenance',
    'notes'  => 'Sedang perbaikan RAM/CPU',
]);
T::eq('R1 status berhasil diubah ke maintenance', 'maintenance', $updatedR1['status']);
T::eq('R1 bukan server aktif', 0, (int) $updatedR1['is_active']);

// 5. Server aktif tidak boleh dihapus
try {
    Repo::servers()->delete((int) $s3['id']);
    T::ok('server aktif tidak boleh dihapus', false);
} catch (ApiException $e) {
    T::ok('penolakan hapus server aktif ditangkap', true);
}

// 6. Kembalikan server aktif ke R1
Repo::servers()->setActive((int) $r1['id']);
$activeRestored = Repo::servers()->getActiveServer();
T::eq('server aktif kembali ke R1', (int) $r1['id'], (int) $activeRestored['id']);

// 7. Sekarang R3 bisa dihapus karena sudah bukan server aktif
$delRes = Repo::servers()->delete((int) $s3['id']);
T::ok('hapus R3 berhasil', $delRes);
T::eq('R3 sudah tidak ada', null, Repo::servers()->findById((int) $s3['id']));

exit(T::summary());
