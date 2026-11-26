<?php
declare(strict_types=1);

/**
 * Test melihat kunci Gemini milik sendiri setelah memasukkan password.
 *
 * Yang dijaga:
 *   - Password salah = kunci TIDAK dikembalikan. Sesi dashboard yang
 *     tertinggal di laptop lain tidak cukup untuk menyalin kunci.
 *   - Yang dikembalikan hanya kunci milik user itu sendiri; fungsi ini
 *     tidak menerima id user lain dari luar selain user yang login.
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

T::group('Kunci Gemini - lihat setelah password');

if (TestDb::pdo() === null) {
    T::skip('seluruh test lihat kunci', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$mk = static function (string $suffix, ?string $key): int {
    return Db::insert('users', [
        'username'       => 'uji_gemreveal_' . $suffix . '_' . bin2hex(random_bytes(3)),
        'password_hash'  => password_hash('rahasia-uji-123', PASSWORD_DEFAULT),
        'role'           => 'operator',
        'gemini_api_key' => $key,
        'created_at'     => date('Y-m-d H:i:s'),
    ]);
};

$withKey = $mk('a', 'AIzaUJIrevealKEYdontUse0000000000000');
$noKey   = $mk('b', null);
register_shutdown_function(static function () use ($withKey, $noKey): void {
    Db::query('DELETE FROM users WHERE id IN (?, ?)', [$withKey, $noKey]);
});

$bad = Auth::revealGeminiKey($withKey, 'password-salah');
T::eq('password salah ditolak', false, $bad['ok']);
T::eq('password salah tidak membocorkan kunci', null, $bad['key']);

$good = Auth::revealGeminiKey($withKey, 'rahasia-uji-123');
T::eq('password benar diterima', true, $good['ok']);
T::eq('kunci milik sendiri dikembalikan utuh', 'AIzaUJIrevealKEYdontUse0000000000000', $good['key']);

$none = Auth::revealGeminiKey($noKey, 'rahasia-uji-123');
T::eq('belum ada kunci: ok=false', false, $none['ok']);
T::eq('belum ada kunci: alasan jelas', 'no_key', $none['reason']);

$ghost = Auth::revealGeminiKey(0, 'rahasia-uji-123');
T::eq('user tidak ada ditolak', false, $ghost['ok']);

// Dipakai juga oleh "lihat token bridge" - satu tempat verifikasi password.
T::eq('passwordMatches: benar', true, Auth::passwordMatches($withKey, 'rahasia-uji-123'));
T::eq('passwordMatches: salah', false, Auth::passwordMatches($withKey, 'bukan-ini'));
T::eq('passwordMatches: user tidak ada', false, Auth::passwordMatches(0, 'rahasia-uji-123'));

exit(T::summary());
