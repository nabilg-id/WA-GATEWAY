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

// ===========================================================================
// Grafik volume chat: harian, bulanan, tahunan
// ===========================================================================
T::group('Home: grafik volume chat');

$chatJid = 'hmchat' . $tok . '@s.whatsapp.net';
$hariIni = date('Y-m-d');
$bulanIni = date('Y-m');
$tahunIni = date('Y');

$sebelum = HomeRepo::chatVolume('day');
$inSebelum = 0; $outSebelum = 0;
foreach ($sebelum['buckets'] as $b) {
    if ($b['key'] === $hariIni) { $inSebelum = $b['in']; $outSebelum = $b['out']; }
}

// Hanya chat personal ke device yang ada di menu Devices yang dihitung.
// Grup dan pesan tanpa device (device sudah hilang / NULL) diabaikan.
$devUji = Repo::devices()->create([
    'device_code' => 'hmdev' . $tok, 'name' => 'Uji Chart', 'phone_number' => null, 'created_by' => null,
]);
$devId = (int) $devUji['id'];
$grupJid = 'hmgrp' . $tok . '@g.us';

Db::query("INSERT INTO messages (device_id, direction, sender_jid, chat_jid, text, message_type, status, source, created_at)
           VALUES ({$devId}, 'in', ?, ?, 'uji', 'text', 'received', 'manual', NOW()),
                  ({$devId}, 'in', ?, ?, 'uji', 'text', 'received', 'manual', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'manual', NOW()),
                  ({$devId}, 'in', ?, ?, 'grup', 'text', 'received', 'manual', NOW()),
                  (NULL, 'in', ?, ?, 'tanpa device', 'text', 'received', 'manual', NOW())",
    [$chatJid, $chatJid, $chatJid, $chatJid, $chatJid, $grupJid, $grupJid, $chatJid, $chatJid]);

$hari = HomeRepo::chatVolume('day');
$bulan = HomeRepo::chatVolume('month');
$tahun = HomeRepo::chatVolume('year');

T::eq('harian: 30 bucket (30 hari terakhir)', 30, count($hari['buckets']));
T::eq('bulanan: 12 bucket (12 bulan terakhir)', 12, count($bulan['buckets']));
T::eq('tahunan: 5 bucket (5 tahun terakhir)', 5, count($tahun['buckets']));

$inSesudah = 0; $outSesudah = 0;
foreach ($hari['buckets'] as $b) {
    if ($b['key'] === $hariIni) { $inSesudah = $b['in']; $outSesudah = $b['out']; }
}
T::eq('hari ini: masuk bertambah 2', 2, $inSesudah - $inSebelum);
T::eq('hari ini: keluar bertambah 1', 1, $outSesudah - $outSebelum);

$bulanKini = null;
foreach ($bulan['buckets'] as $b) { if ($b['key'] === $bulanIni) { $bulanKini = $b; } }
T::ok('bulan ini ada sebagai bucket terakhir', $bulanKini !== null
    && $bulan['buckets'][count($bulan['buckets']) - 1]['key'] === $bulanIni);
T::ok('bulan ini memuat pesan uji', $bulanKini !== null && $bulanKini['in'] >= 2 && $bulanKini['out'] >= 1);

$tahunKini = end($tahun['buckets']);
T::eq('tahun ini = bucket terakhir tahunan', $tahunIni, $tahunKini['key']);

$urut = true;
foreach ([$hari['buckets'], $bulan['buckets'], $tahun['buckets']] as $seri) {
    $keys = array_column($seri, 'key');
    if ($keys !== array_values(array_unique($keys)) || $keys !== array_values($keys)) { $urut = false; }
    $sorted = $keys; sort($sorted, SORT_STRING);
    if ($sorted !== $keys) { $urut = false; }
}
T::ok('bucket berurutan naik dan tidak ganda', $urut);

$kosong = true;
foreach ($hari['buckets'] as $b) {
    if (!is_int($b['in']) || !is_int($b['out']) || $b['label'] === '') { $kosong = false; }
}
T::ok('setiap bucket punya label dan angka int (tidak null)', $kosong);

T::eq('rentang tidak dikenal jatuh ke harian', 30, count(HomeRepo::chatVolume('minggu')['buckets']));

Db::query('DELETE FROM messages WHERE chat_jid = ?', [$chatJid]);
Db::query('DELETE FROM messages WHERE chat_jid = ?', [$grupJid]);
Db::query('DELETE FROM devices WHERE id = ?', [$devId]);

exit(T::summary());
