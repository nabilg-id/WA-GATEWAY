<?php
declare(strict_types=1);

/**
 * Home: ringkasan tiap menu. Angkanya dihitung sebagai selisih sebelum dan sesudah
 * data uji ditambahkan, supaya test tidak bergantung pada isi database.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/template.php';
require $root . '/lib/schedule.php';
require $root . '/lib/repository.php';
require $root . '/lib/blast_migration.php';

T::group('Home: ringkasan semua menu');

if (TestDb::pdo() === null) {
    T::skip('home overview', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);
BlastMigration::ensureTables();

$tok = 'HM' . bin2hex(random_bytes(3));
$codes = ['hm_on_' . $tok, 'hm_off_' . $tok, 'hm_del_' . $tok];
$cleanup = static function () use ($codes, $tok): void {
    Db::query('DELETE FROM devices WHERE device_code IN (?, ?, ?)', $codes);
    Db::query('DELETE FROM message_queue WHERE text LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM message_templates WHERE name LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM contacts WHERE display_name LIKE ?', ['%' . $tok . '%']);
};
$cleanup();
register_shutdown_function($cleanup);

$before = HomeRepo::overview();

Db::query("INSERT INTO devices (device_code, name, status, created_at, updated_at) VALUES (?, ?, 'connected', NOW(), NOW())", [$codes[0], 'On ' . $tok]);
Db::query("INSERT INTO devices (device_code, name, status, created_at, updated_at) VALUES (?, ?, 'disconnected', NOW(), NOW())", [$codes[1], 'Off ' . $tok]);
Db::query("INSERT INTO devices (device_code, name, status, deleted_at, created_at, updated_at) VALUES (?, ?, 'connected', NOW(), NOW(), NOW())", [$codes[2], 'Del ' . $tok]);
Repo::queue()->enqueue([
    'device_code' => $codes[0], 'target_jid' => '6281211119951@s.whatsapp.net', 'target_phone' => '6281211119951',
    'text' => 'antre ' . $tok, 'message_type' => 'text', 'source' => 'manual',
]);
Repo::templates()->create(['name' => 'Tpl ' . $tok, 'body' => 'isi', 'is_active' => 1]);
Repo::contacts()->createManual('6281211119952', 'Kontak ' . $tok, null);

$after = HomeRepo::overview();
$selisih = static function (string $grup, string $kunci) use ($before, $after): int {
    return (int) $after[$grup][$kunci] - (int) $before[$grup][$kunci];
};

T::eq('devices: total bertambah 2 (tanpa yang dihapus)', 2, $selisih('devices', 'total'));
T::eq('devices: online bertambah 1', 1, $selisih('devices', 'online'));
T::eq('devices: offline bertambah 1', 1, $selisih('devices', 'offline'));
T::eq('devices: dihapus bertambah 1', 1, $selisih('devices', 'deleted'));
T::eq('antrean: menunggu bertambah 1', 1, $selisih('antrean', 'pending'));
T::eq('sender: antre bertambah 1 (source manual)', 1, $selisih('sender', 'queued'));
T::eq('template: total bertambah 1', 1, $selisih('template', 'total'));
T::eq('template: aktif bertambah 1', 1, $selisih('template', 'active'));
T::eq('kontak: bertambah 1', 1, $selisih('contacts', 'total'));
T::ok('setiap menu punya bagian (7: Jadwal sudah digabung ke Blast & Schedule)', count($after) === 7);
T::ok('bagian devices punya penanda perhatian', array_key_exists('attention', $after['devices']));

exit(T::summary());
