<?php
declare(strict_types=1);

/**
 * Test pemakaian AI per user (dipakai /api/v1/auth/me untuk kuota harian).
 *
 * Yang dijaga: hanya pesan source 'ai' yang dihitung, pesan 'manual' tidak,
 * hitungan 'hari ini' hanya mengambil pesan hari ini, dan hanya device milik
 * user itu yang dihitung.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/repository.php';

T::group('Pemakaian AI per user (MessageRepo::aiUsage)');

if (TestDb::pdo() === null) {
    T::skip('seluruh test pemakaian AI', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$userId = Db::insert('users', [
    'username'      => 'uji_ai_' . $tag,
    'password_hash' => 'x',
    'role'          => 'operator',
]);
$otherId = Db::insert('users', [
    'username'      => 'uji_ai_lain_' . $tag,
    'password_hash' => 'x',
    'role'          => 'operator',
]);
$devId = Db::insert('devices', [
    'device_code' => 'uji_ai_dev_' . $tag,
    'name'        => 'Uji AI',
    'created_by'  => $userId,
]);
$devOther = Db::insert('devices', [
    'device_code' => 'uji_ai_oth_' . $tag,
    'name'        => 'Uji AI lain',
    'created_by'  => $otherId,
]);

register_shutdown_function(static function () use ($userId, $otherId, $devId, $devOther): void {
    Db::query('DELETE FROM messages WHERE device_id IN (?, ?)', [$devId, $devOther]);
    Db::query('DELETE FROM devices WHERE id IN (?, ?)', [$devId, $devOther]);
    Db::query('DELETE FROM users WHERE id IN (?, ?)', [$userId, $otherId]);
});

$now = date('Y-m-d H:i:s');
$kemarin = date('Y-m-d H:i:s', time() - 86400 * 2);
$jejak = static function (int $device, string $source, string $at): void {
    Db::insert('messages', [
        'direction'  => 'out',
        'sender_jid' => 'bot@s.whatsapp.net',
        'chat_jid'   => '6281200000001@s.whatsapp.net',
        'device_id'  => $device,
        'source'     => $source,
        'status'     => 'sent',
        'created_at' => $at,
    ]);
};

$jejak($devId, 'ai', $now);
$jejak($devId, 'ai', $now);
$jejak($devId, 'ai', $kemarin);
$jejak($devId, 'manual', $now);
$jejak($devOther, 'ai', $now);

$pakai = Repo::messages()->aiUsage($userId);
T::eq('hari ini: hanya ai hari ini milik user', 2, $pakai['today']);
T::eq('total: semua ai milik user, termasuk lama, tanpa manual', 3, $pakai['total']);

$kosong = Repo::messages()->aiUsage($otherId + 999999);
T::eq('user tanpa device: nol', 0, $kosong['total']);

exit(T::summary());
