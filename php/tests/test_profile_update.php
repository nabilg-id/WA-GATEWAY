<?php
declare(strict_types=1);

/**
 * Test penulisan profil user: nama lengkap dan foto (avatar_url).
 *
 * Route /auth/profile dan /auth/avatar-upload dulu menulis SQL langsung.
 * Yang dijaga di sini: penulisan lewat Auth::updateProfile dan
 * Auth::setAvatarUrl benar-benar mengubah baris user, dan field yang tidak
 * ikut diubah tetap sama.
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

T::group('Penulisan profil user (Auth::updateProfile / setAvatarUrl)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test profil', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$uid = Db::insert('users', [
    'username'      => 'uji_prof_' . $tag,
    'password_hash' => 'x',
    'full_name'     => 'Nama Lama',
    'role'          => 'operator',
]);
register_shutdown_function(static function () use ($uid): void {
    Db::query('DELETE FROM users WHERE id = ?', [$uid]);
});

$baca = static function () use ($uid): array {
    return Db::fetchOne('SELECT full_name, avatar_url, username FROM users WHERE id = ?', [$uid]) ?? [];
};

Auth::updateProfile($uid, 'Nama Baru', 'uploads/avatars/a.png');
$r = $baca();
T::eq('updateProfile: nama tersimpan', 'Nama Baru', $r['full_name'] ?? '');
T::eq('updateProfile: avatar tersimpan', 'uploads/avatars/a.png', $r['avatar_url'] ?? '');

Auth::setAvatarUrl($uid, 'uploads/avatars/b.png');
$r = $baca();
T::eq('setAvatarUrl: avatar diganti', 'uploads/avatars/b.png', $r['avatar_url'] ?? '');
T::eq('setAvatarUrl: nama tidak ikut berubah', 'Nama Baru', $r['full_name'] ?? '');

Auth::updateProfile($uid, null, null);
$r = $baca();
T::ok('updateProfile null: nama dikosongkan', array_key_exists('full_name', $r) && $r['full_name'] === null);
T::ok('updateProfile null: avatar dikosongkan', array_key_exists('avatar_url', $r) && $r['avatar_url'] === null);
T::eq('username tidak pernah berubah', 'uji_prof_' . $tag, $r['username'] ?? '');

exit(T::summary());
