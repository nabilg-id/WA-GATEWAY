<?php
declare(strict_types=1);

/**
 * Test saklar pendaftaran akun (ALLOW_REGISTER).
 *
 * Bawaan TERBUKA (sama seperti sebelum saklar ini ada) - supaya instalasi
 * yang sudah berjalan tidak mendadak tertutup tanpa ada yang mengubah apa
 * pun. Hanya admin yang bisa menutupnya lewat Pengaturan > Operasional,
 * dan hanya admin pula yang bisa membukanya lagi.
 *
 * Yang dijaga:
 *   - bawaan terbuka, baik saat baris setting belum ada sama sekali
 *     (database lama yang belum menjalankan schema.sql terbaru) maupun
 *     saat baris itu ada dengan nilai '1'
 *   - saklar ditutup -> Auth::register() ditolak di server, bukan hanya
 *     form yang disembunyikan
 *   - saklar ditutup TIDAK memengaruhi Auth::createByAdmin() - itu jalur
 *     terpisah yang sudah terkunci di belakang Auth::requireAdmin()
 *
 * Tidak men-TRUNCATE users (beda dengan test_register.php): hanya membuat
 * dan menghapus akun uji buatannya sendiri.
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

T::group('Saklar pendaftaran akun (ALLOW_REGISTER)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test saklar pendaftaran', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

// Saklar hanya berarti sesuatu kalau sudah ada akun: akun pertama selalu
// boleh dibuat (Auth::register). Jadi pastikan ada minimal satu akun dulu,
// supaya skenario 'tertutup' di bawah benar-benar menguji penolakan.
$baseName = 'uji_regsw_base_' . bin2hex(random_bytes(3));
$basePhone = '08' . random_int(100000000, 999999999);
$baseMade = false;
if ((int) Db::fetchValue('SELECT COUNT(*) FROM users') === 0) {
    Settings::set('ALLOW_REGISTER', '1');
    $seedRes = Auth::register($baseName, 'rahasia-uji-123', 'Uji Dasar', null, null, $basePhone, true);
    $baseMade = (bool) ($seedRes['ok'] ?? false);
}

$orig = Settings::get('ALLOW_REGISTER', null);
$name = 'uji_regsw_' . bin2hex(random_bytes(3));
$phone = '08' . random_int(100000000, 999999999);
register_shutdown_function(static function () use ($orig, $name, $baseName): void {
    if ($orig === null) {
        Db::query("DELETE FROM settings WHERE skey = 'ALLOW_REGISTER'");
    } else {
        Settings::set('ALLOW_REGISTER', $orig);
    }
    Db::query('DELETE FROM users WHERE username = ?', [$name]);
    Db::query('DELETE FROM users WHERE username = ?', [$baseName]);
});

// Baris belum ada sama sekali (database lama) -> tetap dianggap terbuka.
Db::query("DELETE FROM settings WHERE skey = 'ALLOW_REGISTER'");
T::eq('baris belum ada: dianggap terbuka', true, Auth::registrationAllowed());

Settings::set('ALLOW_REGISTER', '1');
T::eq('ALLOW_REGISTER=1: terbuka', true, Auth::registrationAllowed());
$r1 = Auth::register($name, 'rahasia-uji-123', 'Uji', null, null, $phone, true);
T::eq('terbuka: register berhasil', true, $r1['ok'] ?? false);
Db::query('DELETE FROM users WHERE username = ?', [$name]);

Settings::set('ALLOW_REGISTER', '0');
T::eq('ALLOW_REGISTER=0: tertutup', false, Auth::registrationAllowed());
$r2 = Auth::register($name, 'rahasia-uji-123', 'Uji', null, null, $phone, true);
T::eq('tertutup: register ditolak di server', false, $r2['ok'] ?? true);
T::ok('alasan jelas', stripos((string) ($r2['error'] ?? ''), 'ditutup') !== false, (string) ($r2['error'] ?? ''));
T::eq('tidak ada akun yang terbuat', 0,
    (int) Db::fetchValue('SELECT COUNT(*) FROM users WHERE username = ?', [$name]));

// Saklar tertutup TIDAK memengaruhi jalur admin (Kelola User).
$resAdmin = Auth::createByAdmin($name, 'rahasia-uji-123', 'Uji Admin', 'operator');
T::eq('tertutup: createByAdmin tetap berhasil (jalur terpisah)', true, $resAdmin['ok'] ?? false);
if ($resAdmin['ok']) {
    Db::query('DELETE FROM users WHERE id = ?', [$resAdmin['id']]);
}

exit(T::summary());
