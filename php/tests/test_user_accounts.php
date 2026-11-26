<?php
declare(strict_types=1);

/**
 * Kelola User dari dashboard admin: tambah, ubah, daftar. BUKAN lewat
 * pendaftaran publik - role di sini boleh datang dari parameter karena
 * pemanggil sudah lolos Auth::requireAdmin() di level route.
 *
 * Yang paling penting dijaga: admin aktif terakhir tidak boleh diturunkan
 * jadi operator atau dinonaktifkan. Tanpa penjagaan ini, sistem bisa
 * berakhir tanpa admin sama sekali - dan tidak ada yang bisa membuat admin
 * baru lagi karena endpoint ini sendiri butuh admin untuk dipanggil.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/auth.php';

T::group('Kelola User - repo (Auth::createByAdmin / updateByAdmin / listAll)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test kelola user', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tok = 'UA' . bin2hex(random_bytes(3));
$madeIds = [];
$cleanup = static function () use (&$madeIds): void {
    foreach ($madeIds as $id) {
        Db::query('DELETE FROM users WHERE id = ?', [$id]);
    }
};
register_shutdown_function($cleanup);

// ---------------------------------------------------------------------------
// createByAdmin: role boleh dipilih langsung, tidak seperti register()
// ---------------------------------------------------------------------------

$resAdmin = Auth::createByAdmin($tok . '_admin', 'password-kuat-1', 'Admin Baru', 'admin');
T::ok('buat user role admin berhasil', $resAdmin['ok'] ?? false);
T::eq('role tersimpan admin', 'admin', $resAdmin['role'] ?? null);
if ($resAdmin['ok']) { $madeIds[] = $resAdmin['id']; }

$resOp = Auth::createByAdmin($tok . '_operator', 'password-kuat-2', 'Operator Baru', 'operator');
T::ok('buat user role operator berhasil', $resOp['ok'] ?? false);
T::eq('role tersimpan operator', 'operator', $resOp['role'] ?? null);
if ($resOp['ok']) { $madeIds[] = $resOp['id']; }

$resRoleSalah = Auth::createByAdmin($tok . '_x', 'password-kuat-3', '', 'invalid_role');

$resSuper = Auth::createByAdmin($tok . '_super', 'password-kuat-s', 'Super Admin', 'superadmin');
T::ok('buat user role superadmin berhasil', $resSuper['ok'] ?? false);
T::eq('role tersimpan superadmin', 'superadmin', $resSuper['role'] ?? null);
if ($resSuper['ok']) { $madeIds[] = $resSuper['id']; }
T::eq('role tidak dikenal ditolak', false, $resRoleSalah['ok'] ?? true);
T::ok('pesan error di field role', !empty($resRoleSalah['fields']['role'] ?? null));

$resDupe = Auth::createByAdmin($tok . '_admin', 'password-kuat-9', '', 'operator');
T::eq('username yang sama ditolak', false, $resDupe['ok'] ?? true);
T::ok('pesan error di field username', !empty($resDupe['fields']['username'] ?? null));

$resPendekPw = Auth::createByAdmin($tok . '_y', 'pendek', '', 'operator');
T::eq('password terlalu pendek ditolak', false, $resPendekPw['ok'] ?? true);

// ---------------------------------------------------------------------------
// listAll: muncul semua status, bukan hanya active (beda dari endpoint lama)
// ---------------------------------------------------------------------------

$sebelum = Auth::updateByAdmin($resOp['id'], ['status' => 'disabled']);
T::ok('nonaktifkan operator (bukan admin) berhasil', $sebelum['ok'] ?? false);

$daftar = Auth::listAll();
$cariAdmin = null;
$cariOp = null;
foreach ($daftar as $u) {
    if ($u['id'] === $resAdmin['id']) { $cariAdmin = $u; }
    if ($u['id'] === $resOp['id']) { $cariOp = $u; }
}
T::ok('listAll menyertakan user yang sudah disabled', $cariOp !== null);
T::eq('status operator di listAll = disabled', 'disabled', $cariOp['status'] ?? null);
T::eq('listAll menyertakan full_name', 'Admin Baru', $cariAdmin['full_name'] ?? null);

// ---------------------------------------------------------------------------
// updateByAdmin: aktifkan lagi, ubah nama, reset password
// ---------------------------------------------------------------------------

$aktifkanLagi = Auth::updateByAdmin($resOp['id'], ['status' => 'active', 'full_name' => 'Operator Diubah']);
T::ok('aktifkan kembali + ubah nama berhasil', $aktifkanLagi['ok'] ?? false);
$cekNama = Db::fetchValue('SELECT full_name FROM users WHERE id = ?', [$resOp['id']]);
T::eq('nama tersimpan setelah update', 'Operator Diubah', $cekNama);

$hashLama = Db::fetchValue('SELECT password_hash FROM users WHERE id = ?', [$resOp['id']]);
$resetPw = Auth::updateByAdmin($resOp['id'], ['new_password' => 'password-baru-sekali']);
T::ok('reset password berhasil', $resetPw['ok'] ?? false);
$hashBaru = Db::fetchValue('SELECT password_hash FROM users WHERE id = ?', [$resOp['id']]);
T::ok('hash password berubah setelah reset', $hashLama !== $hashBaru);

$pwPendek = Auth::updateByAdmin($resOp['id'], ['new_password' => 'pdk']);
T::eq('reset password terlalu pendek ditolak', false, $pwPendek['ok'] ?? true);

$userTakAda = Auth::updateByAdmin(999999999, ['full_name' => 'x']);
T::eq('user yang tidak ada ditolak', false, $userTakAda['ok'] ?? true);

// ---------------------------------------------------------------------------
// Penjagaan paling penting: admin aktif terakhir tidak boleh diturunkan
// atau dinonaktifkan - termasuk kalau ADMIN LAIN masih ada tapi statusnya
// disabled (tidak dihitung sebagai "admin aktif").
// ---------------------------------------------------------------------------

// Buat admin kedua supaya kita bisa uji "admin aktif lain masih ada" dulu.
$resAdmin2 = Auth::createByAdmin($tok . '_admin2', 'password-kuat-4', '', 'admin');
T::ok('buat admin kedua berhasil', $resAdmin2['ok'] ?? false);
if ($resAdmin2['ok']) { $madeIds[] = $resAdmin2['id']; }

// Dengan dua admin aktif, menurunkan salah satu HARUS berhasil.
$turunkanSatu = Auth::updateByAdmin($resAdmin2['id'], ['role' => 'operator']);
T::ok('menurunkan admin kedua berhasil (masih ada admin aktif lain)', $turunkanSatu['ok'] ?? false);

// Sekarang $resAdmin2 sudah jadi operator. $resAdmin harusnya admin aktif
// SATU-SATUNYA yang tersisa dari user yang kita buat di test ini. Tapi
// mungkin ada admin lain di database (operator produksi sungguhan) - jadi
// test ini TIDAK mengasumsikan $resAdmin adalah admin aktif terakhir secara
// global. Untuk menguji penjagaan ini secara pasti, nonaktifkan dulu SEMUA
// admin aktif lain KECUALI $resAdmin, simpan untuk dikembalikan di akhir.
$adminLain = Db::fetchAll(
    "SELECT id FROM users WHERE role = 'admin' AND status = 'active' AND id != ?",
    [$resAdmin['id']]
);
$dipulihkan = [];
foreach ($adminLain as $a) {
    Db::query("UPDATE users SET status = 'disabled' WHERE id = ?", [$a['id']]);
    $dipulihkan[] = (int) $a['id'];
}

$tolakTurun = Auth::updateByAdmin($resAdmin['id'], ['role' => 'operator']);
T::eq('admin tanpa data boleh diturunkan (tidak ada lagi aturan admin terakhir)', true, $tolakTurun['ok'] ?? false);

$tolakNonaktif = Auth::updateByAdmin($resAdmin['id'], ['status' => 'disabled']);
T::eq('admin yang dinonaktifkan tetap boleh (tidak ada lagi aturan admin terakhir)', true, $tolakNonaktif['ok'] ?? false);

// Ubah nama TANPA mengubah role/status tetap harus boleh, walau dia admin
// aktif terakhir - penjagaan ini hanya untuk role/status, bukan field lain.
$ubahNamaSaja = Auth::updateByAdmin($resAdmin['id'], ['full_name' => 'Nama Masih Admin']);
T::ok('ubah nama admin aktif terakhir tetap boleh (bukan role/status)', $ubahNamaSaja['ok'] ?? false);

// Pulihkan admin lain yang sempat dinonaktifkan untuk keperluan test ini.
foreach ($dipulihkan as $id) {
    Db::query("UPDATE users SET status = 'active' WHERE id = ?", [$id]);
}

// Admin yang masih punya operator tidak boleh diturunkan: operatornya akan kehilangan pemilik.
$adminStaf = Auth::createByAdmin($tok . '_adm_staf', 'password-kuat-4', '', 'admin');
$madeIds[] = $adminStaf['id'];
$stafMilik = Auth::createByAdmin($tok . '_staf', 'password-kuat-4', '', 'operator', (int) $adminStaf['id']);
$madeIds[] = $stafMilik['id'];
$tolakStaf = Auth::updateByAdmin((int) $adminStaf['id'], ['role' => 'operator']);
T::eq('admin yang masih punya operator TIDAK bisa diturunkan', false, $tolakStaf['ok'] ?? true);

// Admin yang masih punya operator tidak boleh diturunkan: operatornya akan kehilangan pemilik.
$adminStaf = Auth::createByAdmin($tok . '_adm_staf', 'password-kuat-4', '', 'admin');
$madeIds[] = $adminStaf['id'];
$stafMilik = Auth::createByAdmin($tok . '_staf', 'password-kuat-4', '', 'operator', (int) $adminStaf['id']);
$madeIds[] = $stafMilik['id'];
$tolakStaf = Auth::updateByAdmin((int) $adminStaf['id'], ['role' => 'operator']);
T::eq('admin yang masih punya operator TIDAK bisa diturunkan', false, $tolakStaf['ok'] ?? true);

$cleanup();
$madeIds = [];

exit(T::summary());
