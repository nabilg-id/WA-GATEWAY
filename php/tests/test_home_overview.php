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
T::group('Home: grafik chat per menu asal');

// Pesan keluar dikelompokkan menurut menu yang membuatnya (kolom source):
// manual = WA Sender, broadcast = Blast, schedule = Schedule, bot = Bot rule,
// ai = AI, api/system = Lainnya. Pesan masuk dihitung terpisah sebagai "in".
$tanggal = date('Y-m-d');
$bulanIni = date('Y-m');
$tahunIni = date('Y');
$chatJid = 'hmchat' . $tok . '@s.whatsapp.net';
$grupJid = 'hmgrp' . $tok . '@g.us';

$dev = Repo::devices()->create(['device_code' => 'hmdevM' . $tok, 'name' => 'Uji Menu', 'phone_number' => null, 'created_by' => null]);
$devId = (int) $dev['id'];
$devHapus = Repo::devices()->create(['device_code' => 'hmdevH' . $tok, 'name' => 'Uji Hapus', 'phone_number' => null, 'created_by' => null]);
$hapusId = (int) $devHapus['id'];
Db::query('UPDATE devices SET deleted_at = NOW() WHERE id = ?', [$hapusId]);

$seri = ['in', 'sender', 'blast', 'schedule', 'bot', 'ai', 'lainnya'];
$nilai = static function (array $buckets, string $kunci, string $tgl): int {
    foreach ($buckets as $b) { if ($b['key'] === $tgl) { return (int) $b[$kunci]; } }
    return -1;
};

$awal = HomeRepo::chatVolumeBySource('day');
$sebelum = [];
foreach ($seri as $k) { $sebelum[$k] = $nilai($awal['buckets'], $k, $tanggal); }

$c = $chatJid; $g = $grupJid;
Db::query("INSERT INTO messages (device_id, direction, sender_jid, chat_jid, text, message_type, status, source, created_at)
           VALUES ({$devId}, 'in', ?, ?, 'uji', 'text', 'received', 'manual', NOW()),
                  ({$devId}, 'in', ?, ?, 'uji', 'text', 'received', 'manual', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'manual', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'broadcast', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'schedule', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'bot', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'ai', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'api', NOW()),
                  ({$devId}, 'out', 'me', ?, 'uji', 'text', 'sent', 'manual', NOW()),
                  ({$devId}, 'in', ?, ?, 'grup', 'text', 'received', 'manual', NOW()),
                  ({$hapusId}, 'in', ?, ?, 'device hapus', 'text', 'received', 'manual', NOW())",
    [$c, $c, $c, $c, $c, $c, $c, $c, $c, $c, $g, $g, $g, $c, $c]);

$hari = HomeRepo::chatVolumeBySource('day');
$bulan = HomeRepo::chatVolumeBySource('month');
$tahun = HomeRepo::chatVolumeBySource('year');

T::eq('ada 7 seri (masuk + 6 menu)', 7, count($hari['series']));
T::eq('harian: 30 bucket', 30, count($hari['buckets']));
T::eq('bulanan: 12 bucket', 12, count($bulan['buckets']));
T::eq('tahunan: 5 bucket', 5, count($tahun['buckets']));

T::eq('masuk hari ini bertambah 2 (grup & device hapus tidak ikut)', 2, $nilai($hari['buckets'], 'in', $tanggal) - $sebelum['in']);
T::eq('WA Sender (manual) bertambah 1 (pesan ke grup tidak ikut)', 1, $nilai($hari['buckets'], 'sender', $tanggal) - $sebelum['sender']);
T::eq('Blast (broadcast) bertambah 1', 1, $nilai($hari['buckets'], 'blast', $tanggal) - $sebelum['blast']);
T::eq('Schedule bertambah 1', 1, $nilai($hari['buckets'], 'schedule', $tanggal) - $sebelum['schedule']);
T::eq('Bot Auto Reply bertambah 1', 1, $nilai($hari['buckets'], 'bot', $tanggal) - $sebelum['bot']);
T::eq('AI bertambah 1', 1, $nilai($hari['buckets'], 'ai', $tanggal) - $sebelum['ai']);
T::eq('Lainnya (api) bertambah 1', 1, $nilai($hari['buckets'], 'lainnya', $tanggal) - $sebelum['lainnya']);

T::eq('bulan ini masuk >= 2', true, $nilai($bulan['buckets'], 'in', $bulanIni) >= 2);
T::eq('tahun ini = bucket terakhir tahunan', $tahunIni, end($tahun['buckets'])['key']);
T::eq('rentang tidak dikenal jatuh ke harian', 30, count(HomeRepo::chatVolumeBySource('minggu')['buckets']));

Db::query('DELETE FROM messages WHERE chat_jid IN (?, ?)', [$c, $g]);
Db::query("DELETE FROM messages WHERE text = 'device hapus'");
Db::query('DELETE FROM devices WHERE id IN (?, ?)', [$devId, $hapusId]);

exit(T::summary());
