<?php
declare(strict_types=1);

/**
 * Test kuota operator per admin.
 *
 * Setiap operator yang dibuat admin menyimpan users.owner_id = admin itu, dan
 * kuota (subscription_max_users) dihitung dari operator yang dimiliki admin
 * tersebut saja. Operator tanpa owner_id (akun lama, atau pendaftaran publik)
 * tidak dihitung untuk admin mana pun.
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

T::group('Kuota operator per admin (owner_id)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test kuota per admin', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$adm = Db::insert('users', [
    'username' => 'uji_q_adm_' . $tag, 'password_hash' => 'x',
    'role' => 'admin', 'subscription_max_users' => 2,
]);
$adm2 = Db::insert('users', [
    'username' => 'uji_q_adm2_' . $tag, 'password_hash' => 'x',
    'role' => 'admin', 'subscription_max_users' => 5,
]);
$yatim = Db::insert('users', [
    'username' => 'uji_q_yat_' . $tag, 'password_hash' => 'x', 'role' => 'operator',
]);

$dibuat = [];
register_shutdown_function(static function () use (&$dibuat, $adm, $adm2, $yatim): void {
    foreach ($dibuat as $id) {
        Db::query('DELETE FROM users WHERE id = ?', [$id]);
    }
    Db::query('DELETE FROM users WHERE id IN (?, ?, ?)', [$adm, $adm2, $yatim]);
});

$op1 = Auth::createByAdmin('uji_q_op1_' . $tag, 'rahasia-uji-123', '', 'operator', $adm);
$op2 = Auth::createByAdmin('uji_q_op2_' . $tag, 'rahasia-uji-123', '', 'operator', $adm);
$dibuat = array_filter([$op1['id'] ?? null, $op2['id'] ?? null]);
T::eq('operator 1 dibuat', true, $op1['ok'] ?? false);
T::eq('operator 2 dibuat', true, $op2['ok'] ?? false);

$owner1 = Db::fetchValue('SELECT owner_id FROM users WHERE id = ?', [$op1['id'] ?? 0]);
T::eq('operator tersimpan dengan owner = admin pembuat', $adm, (int) $owner1);

$adminBaru = Auth::createByAdmin('uji_q_adb_' . $tag, 'rahasia-uji-123', '', 'admin', $adm);
if (!empty($adminBaru['id'])) {
    $dibuat[] = $adminBaru['id'];
}
$ownerAdmin = Db::fetchValue('SELECT owner_id FROM users WHERE id = ?', [$adminBaru['id'] ?? 0]);
T::ok('admin baru tidak diberi owner (kuota hanya untuk operator)', $ownerAdmin === null);

T::eq('hitungan adm = 2', 2, Auth::countOperatorsOwnedBy($adm));
T::eq('hitungan adm2 = 0 (tidak ikut terhitung)', 0, Auth::countOperatorsOwnedBy($adm2));

T::eq('sisa kuota adm = 0 (max 2, sudah 2)', 0, Auth::operatorQuotaLeft(['id' => $adm, 'subscription_max_users' => 2]));
T::eq('sisa kuota adm = 0 (max 2, sudah 2)', 0, Auth::operatorQuotaLeft(['id' => $adm, 'subscription_max_users' => 2]));
T::eq('sisa kuota adm2 = 5 (max 5, belum ada)', 5, Auth::operatorQuotaLeft(['id' => $adm2, 'subscription_max_users' => 5]));

// Route POST /accounts harus memakai cek per admin, bukan hitungan global
// (dulu: SELECT COUNT(*) FROM users WHERE role = 'operator' untuk semua admin).
$srcAuthRoute = (string) file_get_contents($root . '/routes/auth.php');
T::ok('route memakai pembuatan operator berkuota (terkunci)', strpos($srcAuthRoute, 'Auth::buatOperatorBerkuota(') !== false);
T::ok('route tidak lagi menghitung operator secara global', strpos($srcAuthRoute, "FROM users WHERE role = ?', ['operator']") === false);

// Dua pembuatan berurutan (dan secara logika bersamaan) tidak boleh melewati kuota.
$adk = Db::insert('users', ['username' => 'uji_q_kunci_' . $tag, 'password_hash' => 'x', 'role' => 'admin', 'subscription_max_users' => 1]);
$op1 = Auth::buatOperatorBerkuota(['id' => $adk], 'uji_q_kunci_op1_' . $tag, 'password123', '', []);
T::eq('operator pertama dalam kuota dibuat', true, $op1['ok'] ?? false);
$op2 = Auth::buatOperatorBerkuota(['id' => $adk], 'uji_q_kunci_op2_' . $tag, 'password123', '', []);
T::eq('operator kedua melewati kuota ditolak', false, $op2['ok'] ?? true);
T::eq('penolakan menyebut batas kuota', 1, (int) ($op2['kuota'] ?? 0));
T::eq('hanya satu operator tersimpan untuk admin itu', 1, Auth::countOperatorsOwnedBy($adk));
// Penguncian (FOR UPDATE) diuji dengan dua koneksi nyata di test_quota_concurrency.php.
Db::query("DELETE FROM users WHERE owner_id = ?", [$adk]);
Db::query("DELETE FROM users WHERE id = ?", [$adk]);

exit(T::summary());
