<?php
declare(strict_types=1);

/**
 * Operator mengikuti paket owner-nya (admin), bukan paket baris operator sendiri.
 *   - admin Pro: operatornya Pro (banner demo dan batas demo tidak berlaku)
 *   - admin demo: operatornya demo
 *   - operator tanpa owner aktif: paketnya sendiri
 *   - admin tetap memakai paketnya sendiri
 * Auth::user memanggil paketEfektif, jadi banner, label, batas blast, dan kuota device ikut satu sumber.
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

T::group('Operator mengikuti paket owner (admin)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test paket operator', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$adminPro = Db::insert('users', [
    'username' => 'uji_pp_pro_' . $tag, 'password_hash' => 'x', 'role' => 'admin', 'status' => 'active',
    'subscription_tier' => 'pro', 'subscription_max_devices' => 3, 'subscription_max_users' => 5,
]);
$adminDemo = Db::insert('users', [
    'username' => 'uji_pp_dem_' . $tag, 'password_hash' => 'x', 'role' => 'admin', 'status' => 'active',
    'subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1,
]);
$adminNonaktif = Db::insert('users', [
    'username' => 'uji_pp_off_' . $tag, 'password_hash' => 'x', 'role' => 'admin', 'status' => 'disabled',
    'subscription_tier' => 'pro', 'subscription_max_devices' => 3, 'subscription_max_users' => 5,
]);
$opPro = Db::insert('users', [
    'username' => 'uji_pp_opp_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'status' => 'active',
    'owner_id' => $adminPro, 'subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1,
]);
$opDemo = Db::insert('users', [
    'username' => 'uji_pp_opd_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'status' => 'active',
    'owner_id' => $adminDemo, 'subscription_tier' => 'pro', 'subscription_max_devices' => 3, 'subscription_max_users' => 5,
]);
$opYatim = Db::insert('users', [
    'username' => 'uji_pp_opy_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'status' => 'active',
    'owner_id' => null, 'subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1,
]);
$opNonaktif = Db::insert('users', [
    'username' => 'uji_pp_opn_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'status' => 'active',
    'owner_id' => $adminNonaktif, 'subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1,
]);

$efektif = Auth::paketEfektif(Db::fetchOne('SELECT * FROM users WHERE id = ?', [$opPro]));
T::eq('operator di bawah admin Pro: tier Pro', 'pro', $efektif['subscription_tier']);
T::eq('operator di bawah admin Pro: batas perangkat 3', 3, (int) $efektif['subscription_max_devices']);
T::eq('operator di bawah admin Pro: batas karyawan 5', 5, (int) $efektif['subscription_max_users']);

$efDemo = Auth::paketEfektif(Db::fetchOne('SELECT * FROM users WHERE id = ?', [$opDemo]));
T::eq('operator di bawah admin demo: tier tetap demo', 'demo', $efDemo['subscription_tier']);
T::eq('operator di bawah admin demo: batas perangkat 1', 1, (int) $efDemo['subscription_max_devices']);

$efYatim = Auth::paketEfektif(Db::fetchOne('SELECT * FROM users WHERE id = ?', [$opYatim]));
T::eq('operator tanpa owner: memakai paketnya sendiri (demo)', 'demo', $efYatim['subscription_tier']);

$efNon = Auth::paketEfektif(Db::fetchOne('SELECT * FROM users WHERE id = ?', [$opNonaktif]));
T::eq('owner nonaktif: operator memakai paketnya sendiri (demo)', 'demo', $efNon['subscription_tier']);

$admin = Auth::paketEfektif(Db::fetchOne('SELECT * FROM users WHERE id = ?', [$adminPro]));
T::eq('admin tidak diubah: paketnya sendiri (Pro)', 'pro', $admin['subscription_tier']);

$wadah = (string) file_get_contents($root . '/lib/auth.php');
T::ok('Auth::user memakai paketEfektif sebelum disimpan ke cache', strpos($wadah, 'self::paketEfektif($user)') !== false);

// Bersihkan data uji.
foreach ([$opPro, $opDemo, $opYatim, $opNonaktif, $adminPro, $adminDemo, $adminNonaktif] as $id) {
    Db::query('DELETE FROM users WHERE id = ?', [$id]);
}

T::group('Pendaftar publik jadi admin paket demo (bukan operator)');
$authSrc = (string) file_get_contents($root . '/lib/auth.php');
$gSrc = (string) file_get_contents($root . '/lib/google_auth.php');
T::ok('pendaftaran biasa: role selalu admin', strpos($authSrc, "\$role = 'admin';") !== false && strpos($authSrc, "'operator' : 'admin'") === false);
T::ok('pendaftaran biasa: pendaftar kedua+ dapat paket demo 1 perangkat 1 staf', strpos($authSrc, "'subscription_max_devices' => 1, 'subscription_max_users' => 1]") !== false);
T::ok('pendaftaran Google: role admin, paket demo untuk pendaftar kedua+', strpos($gSrc, "\$role = 'admin';") !== false && strpos($gSrc, "'subscription_max_devices' => 1") !== false);
T::ok('paket demo ikut insert pendaftaran biasa', substr_count($authSrc, '] + $paketDemo);') >= 1);
T::ok('paket demo ikut insert pendaftaran Google', substr_count($gSrc, '] + $paketDemo);') >= 1);

T::group('Device yang sudah dihapus tidak dihitung (kuota dan hapus user)');
$admHapus = Db::insert('users', [
    'username' => 'uji_hps_' . $tag, 'password_hash' => 'x', 'role' => 'admin', 'status' => 'active',
    'subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1,
]);
$devAktif = Db::insert('devices', [
    'device_code' => 'uji_hps_a_' . $tag, 'name' => 'Aktif', 'status' => 'disconnected',
    'created_by' => $admHapus, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
]);
$devHapus = Db::insert('devices', [
    'device_code' => 'uji_hps_h_' . $tag, 'name' => 'Dihapus', 'status' => 'disconnected',
    'created_by' => $admHapus, 'deleted_at' => date('Y-m-d H:i:s'),
    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
]);
$pakai = Auth::pemakaianUser($admHapus);
T::eq('device aktif terhitung di pemakaian', true, in_array('1 device', $pakai, true));
T::eq('hanya 1 device (yang dihapus tidak ikut)', false, in_array('2 device', $pakai, true));
$routeSrc = (string) file_get_contents($root . '/routes/devices.php');
T::ok('kuota device di route hanya menghitung device aktif', strpos($routeSrc, "WHERE created_by = ? AND deleted_at IS NULL', [(int) \$user['id']]") !== false);
Db::query('DELETE FROM devices WHERE id IN (?, ?)', [$devAktif, $devHapus]);
Db::query('DELETE FROM users WHERE id = ?', [$admHapus]);

exit(T::summary());
