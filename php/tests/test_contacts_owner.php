<?php
declare(strict_types=1);

/**
 * Test buku kontak per user.
 *
 * Aturan yang dijaga:
 *   - nomor yang sama boleh ada di buku kontak dua user
 *   - blacklist berlaku per buku kontak (per user), tidak global
 *   - daftar dan statistik kontak hanya memuat buku kontak milik viewer
 *   - tambah kontak manual menolak nomor yang sudah ada di buku yang sama saja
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
require $root . '/lib/template.php';
require $root . '/lib/repository.php';

T::group('Buku kontak per user');

if (TestDb::pdo() === null) {
    T::skip('seluruh test buku kontak per user', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$u1 = (int) Db::insert('users', ['username' => 'uji_kt_a_' . $tag, 'password_hash' => 'x', 'role' => 'operator']);
$u2 = (int) Db::insert('users', ['username' => 'uji_kt_b_' . $tag, 'password_hash' => 'x', 'role' => 'operator']);
$sup = (int) Db::insert('users', ['username' => 'uji_kt_s_' . $tag, 'password_hash' => 'x', 'role' => 'superadmin']);
$d1 = Repo::devices()->create(['device_code' => 'uji_kt_d1_' . $tag, 'name' => 'Device A', 'phone_number' => null, 'created_by' => $u1]);
$d2 = Repo::devices()->create(['device_code' => 'uji_kt_d2_' . $tag, 'name' => 'Device B', 'phone_number' => null, 'created_by' => $u2]);
$phone = '6281' . random_int(100000000, 999999999);
$jid = $phone . '@s.whatsapp.net';

register_shutdown_function(static function () use ($u1, $u2, $sup, $d1, $d2, $jid): void {
    Db::query('DELETE FROM contacts WHERE jid = ?', [$jid]);
    Db::query('DELETE FROM devices WHERE id IN (?, ?)', [$d1['id'], $d2['id']]);
    Db::query('DELETE FROM users WHERE id IN (?, ?, ?)', [$u1, $u2, $sup]);
});

$vA = ['id' => $u1, 'role' => 'operator'];
$vS = ['id' => $sup, 'role' => 'superadmin'];

// Nomor yang sama masuk lewat dua device milik dua user.
Repo::contacts()->recordIncoming($jid, $jid, 'Budi', $phone, (int) $d1['id']);
Repo::contacts()->recordIncoming($jid, $jid, 'Budi', $phone, (int) $d2['id']);
$baris = Db::fetchAll('SELECT owner_id FROM contacts WHERE jid = ? ORDER BY owner_id', [$jid]);
T::eq('nomor sama tersimpan dua kali, satu per pemilik', 2, count($baris));
$pemilik = array_map(static function ($r) { return (int) $r['owner_id']; }, $baris);
T::ok('pemiliknya adalah dua user berbeda', in_array($u1, $pemilik, true) && in_array($u2, $pemilik, true));

// Blacklist hanya untuk buku user A.
$idA = (int) Db::fetchValue('SELECT id FROM contacts WHERE jid = ? AND owner_id = ?', [$jid, $u1]);
$idB = (int) Db::fetchValue('SELECT id FROM contacts WHERE jid = ? AND owner_id = ?', [$jid, $u2]);
Repo::contacts()->update($idA, ['is_blacklisted' => 1]);
T::eq('blacklist di buku A', true, Repo::contacts()->isBlacklisted($jid, $u1));
T::eq('blacklist TIDAK ikut ke buku B', false, Repo::contacts()->isBlacklisted($jid, $u2));

// Daftar dan statistik: hanya buku milik viewer.
$daftarA = Repo::contacts()->list(['limit' => 200], $vA);
$idsA = array_map(static function ($r) { return (int) $r['id']; }, $daftarA['items'] ?? []);
T::ok('daftar A memuat kontaknya sendiri', in_array($idA, $idsA, true));
T::ok('daftar A TIDAK memuat kontak buku B', !in_array($idB, $idsA, true));
$daftarS = Repo::contacts()->list(['limit' => 200], $vS);
$idsS = array_map(static function ($r) { return (int) $r['id']; }, $daftarS['items'] ?? []);
T::ok('superadmin melihat kedua buku', in_array($idA, $idsS, true) && in_array($idB, $idsS, true));

// Tambah manual: nomor yang sama dibolehkan di buku user lain, ditolak di buku yang sama.
$hasilB = Repo::contacts()->createManual($phone, 'Budi B', null, $u2);
T::eq('manual: nomor yang sudah ada di buku B ditolak', false, $hasilB['ok']);
$phoneBaru = '6282' . random_int(100000000, 999999999);
$hasilBaru = Repo::contacts()->createManual($phoneBaru, 'Baru', null, $u1);
T::eq('manual: nomor baru di buku A diterima', true, $hasilBaru['ok']);
if (!empty($hasilBaru['row']['id'])) {
    Db::query('DELETE FROM contacts WHERE id = ?', [(int) $hasilBaru['row']['id']]);
}

// Isolasi kategori / label kontak per akun (akun baru kosongan, tidak bocor antar akun).
T::eq('akun baru: kategori mulai kosongan', [], Repo::contacts()->categories($u1));
T::eq('akun B baru: kategori mulai kosongan', [], Repo::contacts()->categories($u2));
$katA = Repo::contacts()->createCategory('VIP Member', $u1, '#ff0000');
$katB = Repo::contacts()->createCategory('VIP Member', $u2, '#00ff00');
T::eq('user A buat label VIP Member', true, $katA['ok'] ?? false);
T::eq('user B buat label nama sama VIP Member (terisolasi)', true, $katB['ok'] ?? false);
T::eq('user A hanya melihat 1 label miliknya', 1, count(Repo::contacts()->categories($u1)));
T::eq('warna label user A sesuai', '#ff0000', Repo::contacts()->categories($u1)[0]['color'] ?? '');
T::eq('user A hapus labelnya sendiri', true, Repo::contacts()->deleteCategory('vip_member', $u1, true)['ok'] ?? false);
T::eq('label user A kini kosong', 0, count(Repo::contacts()->categories($u1)));
T::eq('label user B tetap utuh (tidak ikut terhapus)', 1, count(Repo::contacts()->categories($u2)));
Repo::contacts()->deleteCategory('vip_member', $u2, true);

// Isolasi nama template per akun.
$tplA = Repo::templates()->create(['name' => 'Promo ' . $tag, 'body' => 'Halo A', 'is_active' => 1, 'created_by' => $u1]);
T::ok('findByName u1 menemukan templatenya', Repo::templates()->findByName('Promo ' . $tag, 0, $u1) !== null);
T::eq('findByName u2 kosong (tidak bentrok lintas akun)', null, Repo::templates()->findByName('Promo ' . $tag, 0, $u2));
Repo::templates()->delete((int) $tplA['id']);

exit(T::summary());
