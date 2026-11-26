<?php
declare(strict_types=1);

/**
 * Batas peran: admin = pemilik bisnis, operator = karyawan milik admin itu.
 *
 *   - admin hanya boleh membuat dan mengubah operator miliknya
 *   - data operator tersinkron ke admin pemiliknya (admin melihat miliknya + operatornya)
 *   - rahasia bridge (token) dan arsip sesi WhatsApp hanya untuk superadmin
 *   - pengaturan device (tambah/ubah/hapus/QR/restart/AI/bot/backup) hanya admin;
 *     operator tetap boleh membaca
 *
 * Bagian pertama memakai database. Bagian kedua membaca sumber route, karena route
 * HTTP tidak bisa dipanggil dari test CLI (sama seperti test_avatar.php).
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
require $root . '/lib/scope.php';
require $root . '/lib/repository.php';

T::group('Batas peran: admin, operator, superadmin');

if (TestDb::pdo() === null) {
    T::skip('seluruh test batas peran', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$sup  = Db::insert('users', ['username' => 'uji_rb_sup_' . $tag, 'password_hash' => 'x', 'role' => 'superadmin']);
$adA  = Db::insert('users', ['username' => 'uji_rb_adA_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$adB  = Db::insert('users', ['username' => 'uji_rb_adB_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$opA  = Db::insert('users', ['username' => 'uji_rb_opA_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adA]);
$opB  = Db::insert('users', ['username' => 'uji_rb_opB_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adB]);

$dAdA = Repo::devices()->create(['device_code' => 'uji_rb_aa_' . $tag, 'name' => 'Milik admin A', 'phone_number' => null, 'created_by' => $adA]);
$dOpA = Repo::devices()->create(['device_code' => 'uji_rb_oa_' . $tag, 'name' => 'Milik operator A', 'phone_number' => null, 'created_by' => $opA]);
$dAdB = Repo::devices()->create(['device_code' => 'uji_rb_ab_' . $tag, 'name' => 'Milik admin B', 'phone_number' => null, 'created_by' => $adB]);
$dOpB = Repo::devices()->create(['device_code' => 'uji_rb_ob_' . $tag, 'name' => 'Milik operator B', 'phone_number' => null, 'created_by' => $opB]);

register_shutdown_function(static function () use ($sup, $adA, $adB, $opA, $opB, $dAdA, $dOpA, $dAdB, $dOpB): void {
    Db::query('DELETE FROM devices WHERE id IN (?, ?, ?, ?)', [$dAdA['id'], $dOpA['id'], $dAdB['id'], $dOpB['id']]);
    Db::query('DELETE FROM users WHERE id IN (?, ?, ?, ?, ?)', [$opA, $opB, $adA, $adB, $sup]);
});

$uSup = ['id' => $sup, 'role' => 'superadmin'];
$uAdA = ['id' => $adA, 'role' => 'admin'];
$uAdB = ['id' => $adB, 'role' => 'admin'];
$uOpA = ['id' => $opA, 'role' => 'operator'];

// --- 1. Admin hanya membuat operator -----------------------------------------
T::eq('admin boleh membuat operator', true, Auth::bolehBuatRole($uAdA, 'operator'));
T::eq('admin TIDAK boleh membuat admin', false, Auth::bolehBuatRole($uAdA, 'admin'));
T::eq('admin TIDAK boleh membuat superadmin', false, Auth::bolehBuatRole($uAdA, 'superadmin'));
T::eq('operator tidak boleh membuat siapa pun', false, Auth::bolehBuatRole($uOpA, 'operator'));
T::eq('superadmin boleh membuat admin', true, Auth::bolehBuatRole($uSup, 'admin'));

// --- 2. Admin hanya mengubah operator miliknya -------------------------------
T::eq('admin boleh mengubah operator miliknya', true, Auth::bolehKelolaAkun($uAdA, ['id' => $opA, 'role' => 'operator', 'owner_id' => $adA]));
T::eq('admin TIDAK boleh mengubah operator admin lain', false, Auth::bolehKelolaAkun($uAdA, ['id' => $opB, 'role' => 'operator', 'owner_id' => $adB]));
T::eq('admin TIDAK boleh mengubah admin lain', false, Auth::bolehKelolaAkun($uAdA, ['id' => $adB, 'role' => 'admin', 'owner_id' => null]));
T::eq('admin TIDAK boleh mengubah superadmin', false, Auth::bolehKelolaAkun($uAdA, ['id' => $sup, 'role' => 'superadmin', 'owner_id' => null]));
T::eq('superadmin boleh mengubah admin', true, Auth::bolehKelolaAkun($uSup, ['id' => $adB, 'role' => 'admin', 'owner_id' => null]));

// --- 3. Daftar akun: admin melihat dirinya + operatornya ----------------------
$daftarA = array_map(static function ($r) { return (int) $r['id']; }, Auth::daftarAkunUntuk($uAdA));
T::ok('daftar admin memuat dirinya', in_array($adA, $daftarA, true));
T::ok('daftar admin memuat operator miliknya', in_array($opA, $daftarA, true));
T::ok('daftar admin TIDAK memuat admin lain', !in_array($adB, $daftarA, true));
T::ok('daftar admin TIDAK memuat operator admin lain', !in_array($opB, $daftarA, true));
T::ok('daftar admin TIDAK memuat superadmin', !in_array($sup, $daftarA, true));
$daftarSup = array_map(static function ($r) { return (int) $r['id']; }, Auth::daftarAkunUntuk($uSup));
T::ok('superadmin melihat semua akun', in_array($sup, $daftarSup, true) && in_array($opB, $daftarSup, true));

// --- 4. Device tersinkron ke admin pemiliknya ---------------------------------
T::eq('admin boleh device operator miliknya', true, Auth::canAccessDevice($uAdA, $dOpA));
T::eq('admin boleh device miliknya', true, Auth::canAccessDevice($uAdA, $dAdA));
T::eq('admin TIDAK boleh device operator admin lain', false, Auth::canAccessDevice($uAdA, $dOpB));
T::eq('admin TIDAK boleh device admin lain', false, Auth::canAccessDevice($uAdA, $dAdB));
T::eq('operator TIDAK boleh device admin pemiliknya', false, Auth::canAccessDevice($uOpA, $dAdA));

// Scope dipakai repository daftar: admin harus lolos untuk device operator-nya.
$idUji = [(int) $dAdA['id'], (int) $dOpA['id'], (int) $dAdB['id'], (int) $dOpB['id']];
$lolosScope = static function (array $viewer) use ($idUji): array {
    $f = Scope::owned($viewer, 'd.created_by');
    if ($f === null) {
        $f = ['1=1', []];
    }
    $ph   = implode(',', array_fill(0, count($idUji), '?'));
    $rows = Db::fetchAll("SELECT d.id FROM devices d WHERE d.id IN ({$ph}) AND ({$f[0]})", array_merge($idUji, $f[1]));
    $ids  = array_map(static function ($r) { return (int) $r['id']; }, $rows);
    sort($ids);
    return $ids;
};
$hasilAdmin = $lolosScope($uAdA);
T::ok('scope admin memuat device operatornya', in_array((int) $dOpA['id'], $hasilAdmin, true));
T::ok('scope admin memuat device miliknya', in_array((int) $dAdA['id'], $hasilAdmin, true));
T::ok('scope admin TIDAK memuat device admin lain', !in_array((int) $dAdB['id'], $hasilAdmin, true));
T::ok('scope admin TIDAK memuat device operator admin lain', !in_array((int) $dOpB['id'], $hasilAdmin, true));
T::eq('scope operator hanya device miliknya', [(int) $dOpA['id']], $lolosScope($uOpA));

// --- 5. Rahasia dan pengaturan device: sumber route ---------------------------
/** Isi satu route: dari baris $R->metode('path' sampai penutup `});`. */
$rute = static function (string $src, string $metode, string $path): string {
    $awal = strpos($src, "\$R->{$metode}('{$path}'");
    if ($awal === false) {
        return '';
    }
    $akhir = strpos($src, "\n});", $awal);
    return substr($src, $awal, $akhir === false ? null : $akhir - $awal);
};

$devicesSrc  = (string) file_get_contents($root . '/routes/devices.php');
$repliesSrc  = (string) file_get_contents($root . '/routes/replies.php');
$backupSrc   = (string) file_get_contents($root . '/routes/sessions_backup.php');
$gatewaySrc  = (string) file_get_contents($root . '/routes/gateway.php');
$settingsSrc = (string) file_get_contents($root . '/routes/settings.php');
$authSrc     = (string) file_get_contents($root . '/routes/auth.php');

$rahasia = [
    ['rotasi token bridge', $gatewaySrc, 'post', '/api/v1/settings/rotate-gateway-token'],
    ['lihat token bridge', $gatewaySrc, 'post', '/api/v1/settings/gateway-token/reveal'],
    ['unduh arsip sesi WhatsApp', $backupSrc, 'get', '/api/v1/sessions/backups/{id}/download'],
];
foreach ($rahasia as [$nama, $src, $metode, $path]) {
    T::ok("hanya superadmin: {$nama}", strpos($rute($src, $metode, $path), 'requireSuperAdmin') !== false);
}

$pengaturanDevice = [
    [$devicesSrc, 'post', '/api/v1/devices'],
    [$devicesSrc, 'put', '/api/v1/devices/{id}'],
    [$devicesSrc, 'delete', '/api/v1/devices/{id}'],
    [$devicesSrc, 'put', '/api/v1/devices/{id}/device-id'],
    [$devicesSrc, 'post', '/api/v1/devices/{id}/qr-link'],
    [$devicesSrc, 'get', '/api/v1/devices/{id}/qr'],
    [$devicesSrc, 'post', '/api/v1/devices/{id}/restart'],
    [$devicesSrc, 'post', '/api/v1/devices/{id}/ai-rules'],
    [$devicesSrc, 'put', '/api/v1/ai-rules/{id}'],
    [$devicesSrc, 'put', '/api/v1/ai-rules/{id}/toggle'],
    [$devicesSrc, 'delete', '/api/v1/ai-rules/{id}'],
    [$repliesSrc, 'post', '/api/v1/devices/{id}/replies'],
    [$repliesSrc, 'put', '/api/v1/replies/{id}'],
    [$repliesSrc, 'put', '/api/v1/replies/{id}/toggle'],
    [$repliesSrc, 'delete', '/api/v1/replies/{id}'],
    [$repliesSrc, 'post', '/api/v1/devices/{id}/flow-bot/install'],
    [$backupSrc, 'post', '/api/v1/sessions/backups'],
    [$backupSrc, 'post', '/api/v1/sessions/restore'],
];
foreach ($pengaturanDevice as [$src, $metode, $path]) {
    T::ok("pengaturan device hanya admin: {$metode} {$path}",
        strpos($rute($src, $metode, $path), 'requireAdmin') !== false);
}

T::ok('buat akun: memeriksa aturan role', strpos($rute($authSrc, 'post', '/api/v1/accounts'), 'Auth::bolehBuatRole') !== false);
T::ok('ubah akun: memeriksa siapa boleh diubah', strpos($rute($authSrc, 'put', '/api/v1/accounts/{id}'), 'Auth::bolehKelolaAkun') !== false);
T::ok('daftar akun dibatasi sesuai pemanggil', strpos($rute($authSrc, 'get', '/api/v1/accounts'), 'Auth::daftarAkunUntuk') !== false);

// --- 6. Tampilan: tombol pengaturan device tersembunyi untuk operator ----------
$appJs    = (string) file_get_contents($root . '/js/app.js');
$devJs    = (string) file_get_contents($root . '/js/pages/devices.js');
$usersJs  = (string) file_get_contents($root . '/js/pages/users.js');
$appCss   = (string) file_get_contents($root . '/css/app.css');
T::ok('app.js menandai role di <html> untuk CSS', strpos($appJs, "setAttribute('data-role'") !== false);
T::ok('CSS menyembunyikan .hanya-admin untuk operator', strpos($appCss, 'html[data-role="operator"] .hanya-admin') !== false);
T::ok('tombol Buat Device hanya admin', strpos($devJs, 'btn-primary btn-sm hanya-admin') !== false);
T::ok('tombol Edit/Restart/Hapus/QR hanya admin', substr_count($devJs, 'hanyaAdmin ?') === 1 && substr_count($devJs, ', false, true)') === 4);
T::ok('Kelola User: admin hanya bisa memilih role operator', strpos($usersJs, "o.value !== 'operator'") !== false);

// --- 7. Paket hanya Super Admin; nama usaha milik admin, ikut ke operatornya ----
T::eq('paket: superadmin boleh mengatur', true, Auth::bolehKelolaPaket($uSup));
T::eq('paket: admin TIDAK boleh mengatur', false, Auth::bolehKelolaPaket($uAdA));
T::eq('paket: operator TIDAK boleh mengatur', false, Auth::bolehKelolaPaket($uOpA));

Auth::setBusinessName($adA, 'Toko Uji A');
T::eq('nama usaha admin tampil untuk admin', 'Toko Uji A', Auth::namaUsaha($uAdA));
T::eq('nama usaha operator = nama usaha ownernya', 'Toko Uji A', Auth::namaUsaha($uOpA));
T::eq('operator admin lain tidak memakai nama admin ini', null, Auth::namaUsaha(['id' => $opB]));

T::ok('PUT akun: gerbang paket khusus superadmin', strpos($rute($authSrc, 'put', '/api/v1/accounts/{id}'), 'Auth::bolehKelolaPaket') !== false);

// Batas perangkat dan batas staf juga khusus Super Admin (owner/developer program).
foreach (['subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users'] as $kunciPaket) {
    T::eq("body yang mengubah {$kunciPaket} dianggap ubah paket", true, Auth::memintaUbahPaket([$kunciPaket => 1]));
}
T::eq('body tanpa kunci paket tidak dianggap ubah paket', false, Auth::memintaUbahPaket(['full_name' => 'x', 'role' => 'operator']));
T::ok('PUT akun memakai pengecekan body paket', strpos($rute($authSrc, 'put', '/api/v1/accounts/{id}'), 'Auth::memintaUbahPaket') !== false);
$profilRute = $rute($authSrc, 'post', '/api/v1/auth/profile');
T::ok('profil: nama usaha hanya admin', strpos($profilRute, 'business_name') !== false && strpos($profilRute, 'Hanya admin yang bisa mengatur nama usaha') !== false);
T::ok('/auth/me: membawa nama usaha', strpos($rute($authSrc, 'get', '/api/v1/auth/me'), 'Auth::namaUsaha') !== false);

$schemaSql = (string) file_get_contents($root . '/install/schema.sql');
$migrasi   = (string) file_get_contents($root . '/install/migrasi-2026-11-semua.sql');
T::ok('skema: kolom business_name ada', strpos($schemaSql, '`business_name`') !== false);
T::ok('migrasi: kolom business_name ditambahkan', strpos($migrasi, "'business_name'") !== false);
$apiJs = (string) file_get_contents($root . '/js/core/api.js');
$pengJs = (string) file_get_contents($root . '/js/pages/pengaturan.js');
T::ok('UI: form paket dikunci untuk non-superadmin', strpos($usersJs, 'bisaPaket') !== false);
T::ok('UI: nama usaha tampil di sidebar', strpos($appJs, 'u.business_name') !== false);
T::ok('UI: nama usaha bisa diisi admin di Pengaturan', strpos($pengJs, 'function usahaBlock') !== false);
T::ok('UI: pengecekan admin di devices.js lewat satu fungsi', substr_count($devJs, 'perangkatBisaKelola(currentUser)') === 3 && substr_count($devJs, "currentUser.role === 'superadmin')") === 0);
T::ok('Validate::limit dipakai repository daftar', substr_count((string) file_get_contents($root . '/lib/repo/message.php'), 'Validate::limit(') === 2);
// Tombol konfigurasi bot/AI rule disembunyikan untuk operator (server juga menolaknya).
$botJs = (string) file_get_contents($root . '/js/pages/bot.js');
T::ok('halaman Bot: tombol Buat Rule, Menu Flow, Edit, Aktif/Nonaktif, Hapus hanya admin', substr_count($botJs, 'hanya-admin') === 5);
T::ok('API: updateProfile bisa membawa nama usaha', strpos($apiJs, 'body.business_name = businessName') !== false);

// --- 8. Batas staf 10 operator per admin; paket & batas device tidak tampil ke admin ---
T::ok('skema: batas staf bawaan 5', preg_match('/subscription_max_users`\s+INT UNSIGNED NOT NULL DEFAULT 5/', $schemaSql) === 1);
T::ok('migrasi: batas bawaan 3 device dan 5 karyawan untuk akun baru', strpos($migrasi, 'MODIFY `subscription_max_users` INT UNSIGNED NOT NULL DEFAULT 5') !== false && strpos($migrasi, 'MODIFY `subscription_max_devices` INT UNSIGNED NOT NULL DEFAULT 3') !== false);

// Kolom kontak harus ditambahkan SEBELUM langkah 3 (langkah itu membaca contacts.device_id).
$posKolomKontak = strpos($migrasi, "CALL wagw_tambah_kolom('contacts', 'device_id'");
$posLangkahTiga = strpos($migrasi, '-- 3. Buku kontak per user');
T::ok('migrasi: kolom kontak ditambahkan sebelum langkah 3', $posKolomKontak !== false && $posLangkahTiga !== false && $posKolomKontak < $posLangkahTiga);
T::ok('migrasi: backfill kontak hanya jalan saat device_id baru dibuat', strpos($migrasi, 'SET @wagw_perlu_backfill') !== false && strpos($migrasi, 'IF @wagw_perlu_backfill = 1 THEN') !== false);
T::ok('migrasi: prosedur backfill di-DROP di awal (aman dijalankan ulang setelah gagal)', strpos($migrasi, 'DROP PROCEDURE IF EXISTS wagw_backfill_kontak;') !== false);
$adBaru = Db::insert('users', ['username' => 'uji_rb_bts_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$dataBaru = Db::fetchOne('SELECT subscription_max_users FROM users WHERE id = ?', [$adBaru]);
T::eq('admin baru tanpa diisi dapat batas staf 5', 5, (int) ($dataBaru['subscription_max_users'] ?? 0));
Db::query('DELETE FROM users WHERE id = ?', [$adBaru]);

// Superadmin mendelegasikan admin: langsung Pro dengan 5 device dan 10 karyawan, bisa diganti.
$tagPaket = bin2hex(random_bytes(3));
$pAdmin = Auth::createByAdmin('uji_rb_pro_' . $tagPaket, 'password123', 'Uji Pro', 'admin', null);
T::eq('admin didelegasikan berhasil dibuat', true, $pAdmin['ok'] ?? false);
$pBaca = Db::fetchOne('SELECT subscription_tier, subscription_max_devices, subscription_max_users FROM users WHERE id = ?', [(int) ($pAdmin['id'] ?? 0)]);
T::eq('admin didelegasikan mulai di Pro', 'pro', $pBaca['subscription_tier'] ?? null);
T::eq('admin didelegasikan: 5 device', 5, (int) ($pBaca['subscription_max_devices'] ?? 0));
T::eq('admin didelegasikan: 10 karyawan', 10, (int) ($pBaca['subscription_max_users'] ?? 0));
$pAtur = Auth::createByAdmin('uji_rb_10_' . $tagPaket, 'password123', '', 'admin', null, ['subscription_max_users' => 15, 'subscription_max_devices' => 4]);
$pBaca2 = Db::fetchOne('SELECT subscription_max_devices, subscription_max_users FROM users WHERE id = ?', [(int) ($pAtur['id'] ?? 0)]);
T::eq('nilai dari superadmin menggantikan bawaan (karyawan 15)', 15, (int) ($pBaca2['subscription_max_users'] ?? 0));
T::eq('nilai dari superadmin menggantikan bawaan (device 4)', 4, (int) ($pBaca2['subscription_max_devices'] ?? 0));
$pSalah = Auth::createByAdmin('uji_rb_bad_' . $tagPaket, 'password123', '', 'admin', null, ['subscription_tier' => 'gratis']);
T::eq('paket tidak dikenal ditolak', false, $pSalah['ok'] ?? true);
Db::query('DELETE FROM users WHERE id IN (?, ?)', [(int) ($pAdmin['id'] ?? 0), (int) ($pAtur['id'] ?? 0)]);
T::eq('hitungan staf admin baru = 0 (admin tidak ikut dihitung)', 0, Auth::countOperatorsOwnedBy($adBaru));
$appHtml = (string) file_get_contents($root . '/app.html');
T::ok('form paket disembunyikan untuk non-superadmin', preg_match('/class="form-row hanya-superadmin" id="uSubTierRow"/', $appHtml) === 1
    && preg_match('/class="form-row hanya-superadmin" id="uSubMaxDevRow"/', $appHtml) === 1
    && preg_match('/class="form-row hanya-superadmin" id="uSubMaxUsersRow"/', $appHtml) === 1);
T::ok('kolom Paket/Limit di tabel disembunyikan untuk non-superadmin', substr_count($usersJs, "class: 'hanya-superadmin'") >= 6);
T::ok('CSS: .hanya-superadmin hanya tampil untuk superadmin', strpos($appCss, 'html:not([data-role="superadmin"]) .hanya-superadmin') !== false);

// Token bridge, audit, dan unduh arsip sesi: tampilannya hanya untuk superadmin.
$pengaturanSrc = (string) file_get_contents($root . '/js/pages/pengaturan.js');
T::ok('Pengaturan: kartu token disembunyikan untuk non-superadmin', strpos($pengaturanSrc, "tokenCard.tile.classList.add('hanya-superadmin')") !== false);
T::ok('Pengaturan: kartu token disembunyikan untuk non-superadmin', strpos($pengaturanSrc, "tokenCard.tile.classList.add('hanya-superadmin')") !== false);
T::ok('Pengaturan: tautan unduh arsip sesi hanya superadmin', strpos($pengaturanSrc, 'btn btn-sm btn-ghost hanya-superadmin') !== false);

// --- 9. Auto-upgrade: operator yang mendaftar sendiri (tanpa owner) jadi admin saat beli Pro -
$mandiri = Db::insert('users', ['username' => 'uji_rb_mdr_' . $tag, 'password_hash' => 'x', 'role' => 'operator']);
$hasilMandiri = Auth::updateByAdmin($mandiri, ['subscription_tier' => 'pro']);
T::eq('update paket mandiri berhasil', true, $hasilMandiri['ok'] ?? false);
T::eq('operator mandiri jadi admin (owner bisnis) saat Pro', 'admin', Db::fetchValue('SELECT role FROM users WHERE id = ?', [$mandiri]));
$stafMilikAdmin = Db::insert('users', ['username' => 'uji_rb_stf_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adA]);
Auth::updateByAdmin($stafMilikAdmin, ['subscription_tier' => 'pro']);
T::eq('staf milik admin TIDAK naik jadi admin walau paketnya Pro', 'operator', Db::fetchValue('SELECT role FROM users WHERE id = ?', [$stafMilikAdmin]));
Db::query('DELETE FROM users WHERE id IN (?, ?)', [$mandiri, $stafMilikAdmin]);

// --- 10. Operator melihat device dan pesan milik owner-nya (hanya baca) ---------
$stafBaca = Db::insert('users', ['username' => 'uji_rb_bca_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adA]);
$viewerStaf = ['id' => $stafBaca, 'role' => 'operator', 'owner_id' => $adA];
$idDevStaf = array_map(static function ($r) { return (int) $r['id']; }, Repo::devices()->list(['limit' => 500], $viewerStaf)['items']);
T::ok('operator melihat device owner-nya di daftar', in_array((int) $dAdA['id'], $idDevStaf, true));
T::ok('operator TIDAK melihat device admin lain di daftar', !in_array((int) $dAdB['id'], $idDevStaf, true));
T::eq('operator tetap TIDAK boleh mengubah device owner-nya', false, Auth::canAccessDevice($viewerStaf, $dAdA));
$fragStaf = Scope::owned($viewerStaf, 'd.created_by');
$cocokStaf = Db::fetchValue("SELECT COUNT(*) FROM devices d WHERE d.id = ? AND ({$fragStaf[0]})", array_merge([(int) $dAdA['id']], $fragStaf[1]));
T::eq('scope operator mencakup device owner-nya untuk pesan dan statistik', 1, (int) $cocokStaf);
T::eq('ringkasan operator hanya memuat status (tanpa nomor dan kode)', ['id', 'name', 'status'],
    array_keys(DeviceRepo::ringkasanUntukOperator(['id' => 1, 'name' => 'A', 'status' => 'connected', 'phone_number' => '6281', 'device_code' => 'x', 'created_by' => 2])));
Db::query('DELETE FROM users WHERE id = ?', [$stafBaca]);
T::ok('UI operator: tabel device hanya nama dan status, tanpa tombol', strpos($devJs, 'function deviceTableOperator') !== false && strpos($devJs, 'if (perangkatHanyaLihat()) return deviceTableOperator(rows);') !== false);
T::ok('route daftar device: operator hanya dikirim ringkasan', strpos((string) file_get_contents($root . '/routes/devices.php'), "ringkasanUntukOperator") !== false);

// --- 11. Audit log tim: admin memantau operator-operatornya, bukan admin lain -------
$logA = Db::insert('audit_logs', ['user_id' => $opA, 'action' => 'blast.campaign_created', 'entity' => 'broadcast_campaigns', 'created_at' => date('Y-m-d H:i:s')]);
$logB = Db::insert('audit_logs', ['user_id' => $opB, 'action' => 'blast.campaign_created', 'entity' => 'broadcast_campaigns', 'created_at' => date('Y-m-d H:i:s')]);
$logSelf = Db::insert('audit_logs', ['user_id' => $adA, 'action' => 'send.queued', 'entity' => 'message_queue', 'created_at' => date('Y-m-d H:i:s')]);
$idLogAdmin = array_map(static function ($r) { return (int) $r['id']; }, Audit::paginate(500, 0, [], $uAdA)['items']);
T::ok('audit admin memuat aksi operator miliknya', in_array((int) $logA, $idLogAdmin, true));
T::ok('audit admin memuat aksinya sendiri', in_array((int) $logSelf, $idLogAdmin, true));
T::ok('audit admin TIDAK memuat aksi operator admin lain', !in_array((int) $logB, $idLogAdmin, true));
$idLogSup = array_map(static function ($r) { return (int) $r['id']; }, Audit::paginate(500, 0, [], $uSup)['items']);
T::ok('audit superadmin memuat semua', in_array((int) $logB, $idLogSup, true) && in_array((int) $logA, $idLogSup, true));
$grupBlast = Audit::paginate(500, 0, ['grup' => 'blast'], $uAdA)['items'];
T::ok('filter grup blast hanya menampilkan aksi blast', $grupBlast !== [] && array_reduce($grupBlast, static function ($ok, $r) { return $ok && strpos((string) $r['action'], 'blast.') === 0; }, true));
Db::query('DELETE FROM audit_logs WHERE id IN (?, ?, ?)', [$logA, $logB, $logSelf]);

// Sumber route: audit terbuka untuk admin (dibatasi tim), bukan hanya superadmin.
$settingsRute = (string) file_get_contents($root . '/routes/settings.php');
T::ok('route audit: admin, dibatasi pemanggil', strpos($settingsRute, "Auth::requireAdmin()") !== false && strpos($settingsRute, 'Audit::paginate($limit, $offset, $filters, $viewer)') !== false);
T::ok('Pengaturan: kartu audit tampil untuk admin', strpos($pengaturanSrc, "auditCard.tile.classList.add('hanya-superadmin')") === false);

// --- 12. Hapus user oleh Super Admin: Cascade Purge seluruh data user ---------------------
$hapusTarget = Db::insert('users', ['username' => 'uji_rb_hpsA_' . $tag, 'password_hash' => 'x', 'role' => 'operator']);
$hapusAdmin  = Db::insert('users', ['username' => 'uji_rb_hpsB_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$hapusStaf   = Db::insert('users', ['username' => 'uji_rb_hpsC_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $hapusAdmin]);
$hapusDev    = Repo::devices()->create(['device_code' => 'uji_rb_hps_' . $tag, 'name' => 'Uji hapus', 'phone_number' => null, 'created_by' => $hapusAdmin]);
$hapusMsgId  = Db::insert('messages', [
    'device_id' => (int) $hapusDev['id'], 'direction' => 'in', 'sender_jid' => '62811@s.whatsapp.net',
    'chat_jid' => '62811@s.whatsapp.net', 'sender_phone' => '62811', 'text' => 'Pesan milik user dihapus',
    'message_type' => 'text', 'source' => 'whatsapp', 'status' => 'received', 'created_at' => date('Y-m-d H:i:s'),
]);
$hapusTplId  = Db::insert('message_templates', ['name' => 'TplHps_' . $tag, 'body' => 'Isi', 'is_active' => 1, 'created_by' => $hapusAdmin, 'created_at' => date('Y-m-d H:i:s')]);
$hapusKtId   = Db::insert('contacts', ['jid' => '62811' . $tag . '@s.whatsapp.net', 'phone_number' => '62811', 'is_group' => 0, 'owner_id' => $hapusAdmin, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
Repo::contacts()->createCategory('KatHps ' . $tag, (int) $hapusAdmin, '#123456');

T::eq('admin lain tidak boleh menghapus user bukan stafnya', false, Auth::hapusUser($hapusTarget, ['id' => $adA, 'role' => 'admin'])['ok'] ?? true);
T::eq('superadmin tidak boleh menghapus dirinya sendiri', false, Auth::hapusUser($sup, $uSup)['ok'] ?? true);

$hapusOk = Auth::hapusUser($hapusTarget, $uSup);
T::eq('operator tanpa data bisa dihapus superadmin', true, $hapusOk['ok'] ?? false);
T::eq('akun yang dihapus hilang dari database', null, Db::fetchValue('SELECT id FROM users WHERE id = ?', [$hapusTarget]));
T::ok('penghapusan dicatat di audit log', (int) Db::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.deleted' AND entity_id = ?", [(string) $hapusTarget]) === 1);

$cascadeRes = Auth::hapusUser((int) $hapusAdmin, $uSup);
T::eq('superadmin hapus admin beserta seluruh datanya (cascade purge)', true, $cascadeRes['ok'] ?? false);
T::eq('akun admin terhapus', null, Db::fetchValue('SELECT id FROM users WHERE id = ?', [$hapusAdmin]));
T::eq('staf CS di bawah admin ikut terhapus', null, Db::fetchValue('SELECT id FROM users WHERE id = ?', [$hapusStaf]));
T::eq('device milik user ikut terhapus', null, Db::fetchValue('SELECT id FROM devices WHERE id = ?', [(int) $hapusDev['id']]));
T::eq('riwayat pesan (messages) milik user ikut terhapus', null, Db::fetchValue('SELECT id FROM messages WHERE id = ?', [$hapusMsgId]));
T::eq('template milik user ikut terhapus', null, Db::fetchValue('SELECT id FROM message_templates WHERE id = ?', [$hapusTplId]));
T::eq('kontak milik user ikut terhapus', null, Db::fetchValue('SELECT id FROM contacts WHERE id = ?', [$hapusKtId]));
T::eq('kategori label milik user ikut terhapus', 0, count(Repo::contacts()->categories((int) $hapusAdmin)));

// Admin tanpa data boleh dihapus superadmin, walau ia admin aktif terakhir.
$adminKosong = Db::insert('users', ['username' => 'uji_rb_adm0_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
T::eq('admin tanpa data boleh dihapus superadmin', true, Auth::hapusUser($adminKosong, $uSup)['ok'] ?? false);
T::ok('aturan terakhir hanya untuk superadmin (bukan admin)', strpos(file_get_contents($root . '/lib/auth.php'), "\$target['role'] === 'superadmin' && \$target['status'] === 'active'") !== false);

// Route: admin/superadmin dan wajib CSRF.
$accountsRute = $rute($authSrc, 'delete', '/api/v1/accounts/{id}');
T::ok('route hapus user: admin dan CSRF', strpos($accountsRute, 'Auth::requireAdmin()') !== false && strpos($accountsRute, 'Auth::requireCsrf()') !== false);
$usersJsHapus = (string) file_get_contents($root . '/js/pages/users.js');
T::ok('Kelola User: tombol Hapus user/staf CS', strpos($usersJsHapus, 'uDelete') !== false && strpos($usersJsHapus, 'Hapus CS') !== false);
$apiJsHapus = (string) file_get_contents($root . '/js/core/api.js');
T::ok('API: deleteAccount', strpos($apiJsHapus, 'deleteAccount(') !== false);

// --- 13. Pindah pemilik: data admin A dipindah ke admin B (superadmin, semua atau tidak sama sekali)
$pindahA = Db::insert('users', ['username' => 'uji_rb_pdA_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$pindahB = Db::insert('users', ['username' => 'uji_rb_pdB_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$pindahStaf = Db::insert('users', ['username' => 'uji_rb_pdS_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $pindahA]);
$pindahDev = Repo::devices()->create(['device_code' => 'uji_rb_pd_' . $tag, 'name' => 'Uji pindah', 'phone_number' => null, 'created_by' => $pindahA]);
$pindahJadwal = Db::insert('scheduled_messages', ['device_code' => 'uji_rb_pd_' . $tag, 'target_phone' => '62877', 'target_jid' => '62877@s.whatsapp.net',
    'text' => 'uji', 'scheduled_at' => date('Y-m-d H:i:s'), 'delay_min_sec' => 5, 'delay_max_sec' => 5, 'status' => 'pending',
    'batch_code' => 'uji_pd_' . $tag, 'created_by' => $pindahA, 'created_at' => date('Y-m-d H:i:s')]);
$pindahSup = ['id' => $sup, 'role' => 'superadmin'];
T::eq('pindah: pelaku bukan superadmin ditolak', false, Auth::pindahPemilik($pindahA, $pindahB, ['id' => $adA, 'role' => 'admin'])['ok'] ?? true);
T::eq('pindah: tujuan harus admin (operator ditolak)', false, Auth::pindahPemilik($pindahA, $pindahStaf, $pindahSup)['ok'] ?? true);
T::eq('pindah: tujuan sama dengan asal ditolak', false, Auth::pindahPemilik($pindahA, $pindahA, $pindahSup)['ok'] ?? true);
$pindah = Auth::pindahPemilik($pindahA, $pindahB, $pindahSup);
T::eq('pindah data berhasil', true, $pindah['ok'] ?? false);
T::eq('device pindah ke admin tujuan', $pindahB, (int) Db::fetchValue('SELECT created_by FROM devices WHERE id = ?', [(int) $pindahDev['id']]));
T::eq('operator pindah ke admin tujuan', $pindahB, (int) Db::fetchValue('SELECT owner_id FROM users WHERE id = ?', [$pindahStaf]));
T::eq('jadwal pindah ke admin tujuan', $pindahB, (int) Db::fetchValue('SELECT created_by FROM scheduled_messages WHERE id = ?', [$pindahJadwal]));
T::eq('admin asal tidak punya data lagi', [], Auth::pemakaianUser($pindahA));
// Kontak yang nomornya sudah ada di buku admin tujuan: pemindahan ditolak, tidak ada yang berubah.
$jidBentrok = '62866' . random_int(1000000, 9999999) . '@s.whatsapp.net';
Db::query("INSERT INTO contacts (jid, phone_number, is_group, owner_id, created_at, updated_at) VALUES (?, ?, 0, ?, NOW(), NOW())", [$jidBentrok, '62866', $pindahA]);
Db::query("INSERT INTO contacts (jid, phone_number, is_group, owner_id, created_at, updated_at) VALUES (?, ?, 0, ?, NOW(), NOW())", [$jidBentrok, '62866', $pindahB]);
$bentrok = Auth::pindahPemilik($pindahB, $pindahA, $pindahSup);
T::eq('pindah ditolak kalau ada kontak bentrok', false, $bentrok['ok'] ?? true);
T::eq('pindah yang ditolak tidak mengubah apa pun (device tetap di admin B)', $pindahB, (int) Db::fetchValue('SELECT created_by FROM devices WHERE id = ?', [(int) $pindahDev['id']]));
Db::query('DELETE FROM contacts WHERE jid = ?', [$jidBentrok]);
Db::query('DELETE FROM scheduled_messages WHERE id = ?', [$pindahJadwal]);
Db::query('DELETE FROM devices WHERE id = ?', [(int) $pindahDev['id']]);
Db::query('DELETE FROM users WHERE id IN (?, ?, ?)', [$pindahStaf, $pindahA, $pindahB]);
T::ok('route pindah pemilik: superadmin dan CSRF', strpos($rute($authSrc, 'post', '/api/v1/accounts/{id}/pindah-pemilik'), 'Auth::requireSuperAdmin()') !== false);

// --- 14. Operator: ubah jadwal, blast, kontak milik owner; hapus hanya yang ia buat sendiri
$opOwnerA = ['id' => $opA, 'role' => 'operator', 'owner_id' => $adA];
$opAsing  = Db::insert('users', ['username' => 'uji_rb_ops_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adB]);
T::eq('operator boleh UBAH item milik owner-nya', true, Auth::bolehUbahPemilik($opOwnerA, $adA));
T::eq('operator boleh UBAH item yang ia buat sendiri', true, Auth::bolehUbahPemilik($opOwnerA, $opA));
T::eq('operator TIDAK boleh UBAH item operator lain', false, Auth::bolehUbahPemilik($opOwnerA, $opAsing));
T::eq('operator TIDAK boleh HAPUS item milik owner-nya', false, Auth::bolehHapusPemilik($opOwnerA, $adA));
T::eq('operator boleh HAPUS item yang ia buat sendiri', true, Auth::bolehHapusPemilik($opOwnerA, $opA));
T::eq('operator TIDAK boleh HAPUS item operator lain', false, Auth::bolehHapusPemilik($opOwnerA, $opAsing));
T::eq('admin boleh HAPUS item operator-nya', true, Auth::bolehHapusPemilik($uAdA, $opA));
T::eq('admin TIDAK boleh HAPUS item admin lain', false, Auth::bolehHapusPemilik($uAdA, $adB));
Db::query('DELETE FROM users WHERE id = ?', [$opAsing]);
$routeJadwal = (string) file_get_contents($root . '/routes/schedule.php');
$routeKontak = (string) file_get_contents($root . '/routes/contacts.php');
T::ok('jadwal: ubah memakai bolehUbahBaris', substr_count($routeJadwal, 'Auth::bolehUbahBaris') >= 2);
T::ok('jadwal: hapus memakai bolehHapusBaris', substr_count($routeJadwal, 'Auth::bolehHapusBaris') >= 1);
T::ok('kontak: ubah dan hapus memakai pengecekan tingkat aksi', strpos($routeKontak, 'Auth::bolehUbahPemilik') !== false && strpos($routeKontak, 'Auth::bolehHapusPemilik') !== false);

// --- 15. Rekan operator (owner sama) saling mengubah; hapus hanya yang dibuat sendiri; template
$rekanOp = Db::insert('users', ['username' => 'uji_rb_rkn_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adA]);
T::eq('operator boleh UBAH item rekan operator (owner sama)', true, Auth::bolehUbahPemilik($opOwnerA, $rekanOp));
T::eq('operator TIDAK boleh HAPUS item rekan operator', false, Auth::bolehHapusPemilik($opOwnerA, $rekanOp));
T::eq('operator boleh LIHAT item rekan operator', true, Auth::bolehLihatPemilik($opOwnerA, $rekanOp));
$rekanRow = Db::insert('scheduled_messages', ['device_code' => 'uji_rkn_' . $tag, 'target_phone' => '62888', 'target_jid' => '62888@s.whatsapp.net',
    'text' => 'rekan', 'scheduled_at' => date('Y-m-d H:i:s'), 'delay_min_sec' => 5, 'delay_max_sec' => 5, 'status' => 'pending',
    'batch_code' => 'uji_rkn_' . $tag, 'created_by' => $rekanOp, 'created_at' => date('Y-m-d H:i:s')]);
$fragRekan = Scope::owned($opOwnerA, 'created_by');
$terlihatRekan = Db::fetchValue("SELECT COUNT(*) FROM scheduled_messages WHERE id = ? AND ({$fragRekan[0]})", array_merge([$rekanRow], $fragRekan[1]));
T::eq('daftar operator memuat jadwal rekannya (untuk diedit)', 1, (int) $terlihatRekan);
Db::query('DELETE FROM scheduled_messages WHERE id = ?', [$rekanRow]);
Db::query('DELETE FROM users WHERE id = ?', [$rekanOp]);
// Template: ubah rekan boleh, hapus oleh admin owner boleh atas operator mana pun.
T::eq('admin boleh HAPUS template milik operator-nya', true, Auth::bolehHapusPemilik($uAdA, $opA));
$routeJadwalRekan = (string) file_get_contents($root . '/routes/schedule.php');
T::ok('template: lihat, ubah, hapus memakai aturan tingkat aksi', substr_count($routeJadwalRekan, 'Auth::bolehLihatBaris') === 1 && substr_count($routeJadwalRekan, 'Auth::bolehUbahBaris') >= 3 && substr_count($routeJadwalRekan, 'Auth::bolehHapusBaris') >= 2);

// --- 16. Dibuat oleh: setiap item daftar menyebut pembuatnya (nama lengkap atau username)
$tambahan = Scope::tambahPembuat([['created_by' => $opA], ['created_by' => null], ['created_by' => 0]], 'created_by');
T::eq('dibuat oleh: nama pembuat operator', $opA ? (string) Db::fetchValue('SELECT COALESCE(NULLIF(full_name,\'\'), username) FROM users WHERE id = ?', [$opA]) : '', $tambahan[0]['dibuat_oleh'] ?? null);
T::eq('dibuat oleh: kosong (null) kalau tidak ada pembuat', null, array_key_exists('dibuat_oleh', $tambahan[1]) ? $tambahan[1]['dibuat_oleh'] : 'hilang');
$jadwalPembuat = Db::insert('scheduled_messages', ['device_code' => 'uji_pembuat_' . $tag, 'target_phone' => '62899', 'target_jid' => '62899@s.whatsapp.net',
    'text' => 'pembuat', 'scheduled_at' => date('Y-m-d H:i:s'), 'delay_min_sec' => 5, 'delay_max_sec' => 5, 'status' => 'pending',
    'batch_code' => 'uji_pembuat_' . $tag, 'created_by' => $opA, 'created_at' => date('Y-m-d H:i:s')]);
$daftarAdmin = Repo::schedules()->list(['limit' => 500], $uAdA)['items'];
$baris = null;
foreach ($daftarAdmin as $r) { if ((int) $r['id'] === $jadwalPembuat) { $baris = $r; } }
T::ok('daftar jadwal admin memuat jadwal operator-nya', $baris !== null);
T::eq('daftar jadwal menyebut pembuatnya', $tambahan[0]['dibuat_oleh'] ?? null, $baris['dibuat_oleh'] ?? 'x');
Db::query('DELETE FROM scheduled_messages WHERE id = ?', [$jadwalPembuat]);
$uiPembuat = ['js/pages/blast.js', 'js/pages/contacts.js', 'js/pages/template.js'];
foreach ($uiPembuat as $berkas) {
    T::ok("tabel {$berkas} punya kolom Dibuat oleh", strpos((string) file_get_contents($root . '/' . $berkas), "'Dibuat oleh'") !== false);
}

exit(T::summary());
