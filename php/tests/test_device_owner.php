<?php
declare(strict_types=1);

/**
 * Test kepemilikan device: setiap user hanya melihat device miliknya.
 *
 * Aturan:
 *   - superadmin: semua device
 *   - admin: device miliknya + device tanpa pemilik (akun lama, supaya tidak hilang)
 *   - operator: device miliknya saja
 * Bug yang dijaga: device milik superadmin dulu tampil untuk semua akun.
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
require $root . '/lib/repository.php';

T::group('Kepemilikan device (Auth::canAccessDevice dan daftar device)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test kepemilikan device', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$sup = Db::insert('users', ['username' => 'uji_own_sup_' . $tag, 'password_hash' => 'x', 'role' => 'superadmin']);
$adm = Db::insert('users', ['username' => 'uji_own_adm_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$opr = Db::insert('users', ['username' => 'uji_own_opr_' . $tag, 'password_hash' => 'x', 'role' => 'operator']);

$dSup = Repo::devices()->create(['device_code' => 'uji_own_s_' . $tag, 'name' => 'Milik superadmin', 'phone_number' => null, 'created_by' => $sup]);
$dAdm = Repo::devices()->create(['device_code' => 'uji_own_a_' . $tag, 'name' => 'Milik admin', 'phone_number' => null, 'created_by' => $adm]);
$dNul = Repo::devices()->create(['device_code' => 'uji_own_n_' . $tag, 'name' => 'Tanpa pemilik', 'phone_number' => null, 'created_by' => null]);
$dOpr = Repo::devices()->create(['device_code' => 'uji_own_o_' . $tag, 'name' => 'Milik operator', 'phone_number' => null, 'created_by' => $opr]);

register_shutdown_function(static function () use ($sup, $adm, $opr, $dSup, $dAdm, $dNul, $dOpr): void {
    Db::query('DELETE FROM devices WHERE id IN (?, ?, ?, ?)', [$dSup['id'], $dAdm['id'], $dNul['id'], $dOpr['id']]);
    Db::query('DELETE FROM users WHERE id IN (?, ?, ?)', [$sup, $adm, $opr]);
});

$uSup = ['id' => $sup, 'role' => 'superadmin'];
$uAdm = ['id' => $adm, 'role' => 'admin'];
$uOpr = ['id' => $opr, 'role' => 'operator'];

T::eq('superadmin boleh semua device', true, Auth::canAccessDevice($uSup, $dSup));
T::eq('admin boleh device miliknya', true, Auth::canAccessDevice($uAdm, $dAdm));
T::eq('admin TIDAK boleh device superadmin', false, Auth::canAccessDevice($uAdm, $dSup));
T::eq('admin TIDAK boleh device tanpa pemilik (hanya superadmin)', false, Auth::canAccessDevice($uAdm, $dNul));
T::eq('operator boleh device miliknya', true, Auth::canAccessDevice($uOpr, $dOpr));
T::eq('operator TIDAK boleh device superadmin', false, Auth::canAccessDevice($uOpr, $dSup));
T::eq('operator TIDAK boleh device tanpa pemilik', false, Auth::canAccessDevice($uOpr, $dNul));

$idUji = [(int) $dSup['id'], (int) $dAdm['id'], (int) $dNul['id'], (int) $dOpr['id']];
$idsDi = static function (array $viewer) use ($idUji): array {
    $hasil = Repo::devices()->list(['limit' => 200], $viewer);
    $ids = array_map(static function ($r) { return (int) $r['id']; }, $hasil['items']);
    return array_values(array_intersect($ids, $idUji));
};

$lihatOperator = $idsDi($uOpr);
T::ok('daftar operator tidak memuat device superadmin', !in_array((int) $dSup['id'], $lihatOperator, true));
T::ok('daftar operator memuat device miliknya', in_array((int) $dOpr['id'], $lihatOperator, true));
T::ok('daftar operator tidak memuat device tanpa pemilik', !in_array((int) $dNul['id'], $lihatOperator, true));

$lihatAdmin = $idsDi($uAdm);
T::ok('daftar admin tidak memuat device superadmin', !in_array((int) $dSup['id'], $lihatAdmin, true));
T::ok('daftar admin TIDAK memuat device tanpa pemilik', !in_array((int) $dNul['id'], $lihatAdmin, true));

$lihatSup = $idsDi($uSup);
T::ok('daftar superadmin memuat semua device uji', count($lihatSup) === 4);

// Setiap route satu device harus memanggil guard. Kalau ada yang hilang,
// route itu membuka device milik orang lain tanpa ada yang tahu.
$srcDevRoute = (string) file_get_contents($root . '/routes/devices.php');
T::eq('11 route satu device memanggil guard (tulis devices_guard atau baca devices_guard_baca)', 11,
    substr_count($srcDevRoute, 'devices_guard($device);') + substr_count($srcDevRoute, 'devices_guard_baca($device);'));
T::ok('daftar device memakai viewer', strpos($srcDevRoute, 'Repo::devices()->list($q, $user)') !== false);

exit(T::summary());
