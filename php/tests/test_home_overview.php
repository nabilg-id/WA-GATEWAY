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
T::group('Home: grafik volume chat per device');

// Grafik dihitung per device yang ada di menu Devices. Chat masuk dan keluar
// hanya dari device itu sendiri, bukan gabungan semua device.
$tanggal = date('Y-m-d');
$bulanIni = date('Y-m');
$tahunIni = date('Y');
$chatJid = 'hmchat' . $tok . '@s.whatsapp.net';
$grupJid = 'hmgrp' . $tok . '@g.us';

$devA = Repo::devices()->create(['device_code' => 'hmdevA' . $tok, 'name' => 'Uji Chart A', 'phone_number' => null, 'created_by' => null]);
$devB = Repo::devices()->create(['device_code' => 'hmdevB' . $tok, 'name' => 'Uji Chart B', 'phone_number' => null, 'created_by' => null]);
$devC = Repo::devices()->create(['device_code' => 'hmdevC' . $tok, 'name' => 'Uji Chart C', 'phone_number' => null, 'created_by' => null]);
$idA = (int) $devA['id']; $idB = (int) $devB['id']; $idC = (int) $devC['id'];
Db::query('UPDATE devices SET deleted_at = NOW() WHERE id = ?', [$idC]);

$cari = static function (array $daftar, int $id): ?array {
    foreach ($daftar as $d) { if ((int) $d['id'] === $id) { return $d; } }
    return null;
};
// "masuk:keluar" untuk satu kunci bucket, atau '-' kalau bucket tidak ada.
$angka = static function (?array $seri, string $kunci): string {
    if ($seri === null) { return '-'; }
    foreach ($seri['buckets'] as $b) { if ($b['key'] === $kunci) { return $b['in'] . ':' . $b['out']; } }
    return '-';
};

$sebelum = HomeRepo::chatVolumeByDevice('day');
$masukA0 = (int) explode(':', $angka($cari($sebelum['devices'], $idA), $tanggal))[0];
$keluarA0 = (int) explode(':', $angka($cari($sebelum['devices'], $idA), $tanggal))[1];

Db::query("INSERT INTO messages (device_id, direction, sender_jid, chat_jid, text, message_type, status, source, created_at)
           VALUES ({$idA}, 'in', ?, ?, 'uji', 'text', 'received', 'manual', NOW()),
                  ({$idA}, 'in', ?, ?, 'uji', 'text', 'received', 'manual', NOW()),
                  ({$idA}, 'out', 'me', ?, 'uji', 'text', 'sent', 'manual', NOW()),
                  ({$idA}, 'in', ?, ?, 'grup', 'text', 'received', 'manual', NOW()),
                  ({$idC}, 'in', ?, ?, 'device hapus', 'text', 'received', 'manual', NOW()),
                  (NULL, 'in', ?, ?, 'tanpa device', 'text', 'received', 'manual', NOW())",
    [$chatJid, $chatJid, $chatJid, $chatJid, $chatJid, $grupJid, $grupJid, $chatJid, $chatJid, $chatJid, $chatJid]);

$hari = HomeRepo::chatVolumeByDevice('day');
$bulan = HomeRepo::chatVolumeByDevice('month');
$tahun = HomeRepo::chatVolumeByDevice('year');
$seriA = $cari($hari['devices'], $idA);
$seriB = $cari($hari['devices'], $idB);

T::ok('device yang dihapus tidak muncul di grafik', $cari($hari['devices'], $idC) === null);
T::ok('device aktif baru muncul di grafik', $seriB !== null);
T::eq('device A: 30 bucket harian', 30, count($seriA['buckets'] ?? []));
T::eq('device A: 12 bucket bulanan', 12, count($cari($bulan['devices'], $idA)['buckets'] ?? []));
T::eq('device A: 5 bucket tahunan', 5, count($cari($tahun['devices'], $idA)['buckets'] ?? []));

$masukA1 = (int) explode(':', $angka($seriA, $tanggal))[0];
$keluarA1 = (int) explode(':', $angka($seriA, $tanggal))[1];
T::eq('device A: masuk hari ini bertambah 2 (grup & device hapus tidak ikut)', 2, $masukA1 - $masukA0);
T::eq('device A: keluar hari ini bertambah 1', 1, $keluarA1 - $keluarA0);
T::eq('device B: tidak ikut menerima pesan A', '0:0', $angka($seriB, $tanggal));

$masukBulanA = (int) explode(':', $angka($cari($bulan['devices'], $idA), $bulanIni))[0];
T::ok('device A: bulan ini memuat pesan uji (masuk >= 2)', $masukBulanA >= 2);
$tahunTerakhir = end($cari($tahun['devices'], $idA)['buckets']);
T::eq('device A: tahun ini = bucket terakhir tahunan', $tahunIni, $tahunTerakhir['key']);

T::eq('rentang tidak dikenal jatuh ke harian', 30,
    count($cari(HomeRepo::chatVolumeByDevice('minggu')['devices'], $idA)['buckets'] ?? []));

Db::query('DELETE FROM messages WHERE chat_jid IN (?, ?)', [$chatJid, $grupJid]);
Db::query("DELETE FROM messages WHERE text = 'tanpa device' AND device_id IS NULL");
Db::query('DELETE FROM devices WHERE id IN (?, ?, ?)', [$idA, $idB, $idC]);

exit(T::summary());
