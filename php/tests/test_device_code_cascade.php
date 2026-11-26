<?php
declare(strict_types=1);

/**
 * Test cascade device_code: saat device diganti kode, semua antrean yang masih
 * menunjuk kode lama harus ikut pindah ke kode baru (command_queue,
 * message_queue, scheduled_messages). Tanpa ini, pesan yang sudah antre tidak
 * akan pernah diambil worker karena kodenya tidak cocok lagi.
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

T::group('Cascade device_code ke tabel antrean');

if (TestDb::pdo() === null) {
    T::skip('seluruh test cascade device_code', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$kodeLama = 'uji_cas_a_' . $tag;
$kodeBaru = 'uji_cas_b_' . $tag;
$now = date('Y-m-d H:i:s');

register_shutdown_function(static function () use ($kodeLama, $kodeBaru): void {
    foreach (['command_queue', 'message_queue', 'scheduled_messages'] as $tb) {
        Db::query("DELETE FROM {$tb} WHERE device_code IN (?, ?)", [$kodeLama, $kodeBaru]);
    }
});

Db::insert('command_queue', [
    'device_code' => $kodeLama, 'payload' => '{}', 'command' => 'send_message',
    'status' => 'pending', 'created_at' => $now,
]);
Db::insert('message_queue', [
    'device_code' => $kodeLama, 'target_jid' => '6281200000001@s.whatsapp.net',
    'text' => 'uji', 'status' => 'pending', 'source' => 'api', 'created_at' => $now,
]);
Db::insert('scheduled_messages', [
    'device_code' => $kodeLama, 'target_jid' => '6281200000001@s.whatsapp.net',
    'text' => 'uji', 'scheduled_at' => $now, 'status' => 'pending', 'created_at' => $now,
]);

Repo::devices()->renameCodeCascade($kodeLama, $kodeBaru);

foreach (['command_queue', 'message_queue', 'scheduled_messages'] as $tb) {
    $sisaLama = (int) Db::fetchValue("SELECT COUNT(*) FROM {$tb} WHERE device_code = ?", [$kodeLama]);
    $pindah   = (int) Db::fetchValue("SELECT COUNT(*) FROM {$tb} WHERE device_code = ?", [$kodeBaru]);
    T::eq($tb . ': tidak ada yang tertinggal di kode lama', 0, $sisaLama);
    T::eq($tb . ': baris pindah ke kode baru', 1, $pindah);
}

exit(T::summary());
