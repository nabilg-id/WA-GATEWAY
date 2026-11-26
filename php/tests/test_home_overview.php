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
T::group('Home: grafik pesan keluar dan masuk per menu');

// Pesan keluar: total semua menu (satu seri). Pesan masuk: dihitung ke menu yang
// menerimanya, masing-masing pesan hanya sekali.
//   - Blast & Schedule: masuk setelah ada pesan blast/schedule ke nomor itu.
//   - Bot Auto Reply : masuk yang dibalas bot/AI dalam 10 menit, dan BUKAN balasan blast.
//   - WA Sender      : tidak punya pesan masuk.
$tanggal = date('Y-m-d');
$bulanIni = date('Y-m');
$tahunIni = date('Y');
$grupJid = 'hmgrp' . $tok . '@g.us';
$jid = function (string $n) use ($tok): string { return 'hm' . $n . $tok . '@s.whatsapp.net'; };

$dev = Repo::devices()->create(['device_code' => 'hmdevM' . $tok, 'name' => 'Uji Menu', 'phone_number' => null, 'created_by' => null]);
$devId = (int) $dev['id'];
$devHapus = Repo::devices()->create(['device_code' => 'hmdevH' . $tok, 'name' => 'Uji Hapus', 'phone_number' => null, 'created_by' => null]);
$hapusId = (int) $devHapus['id'];
Db::query('UPDATE devices SET deleted_at = NOW() WHERE id = ?', [$hapusId]);

$seri = ['keluar', 'masuk_bot', 'masuk_blast'];
$nilai = static function (array $buckets, string $kunci, string $tgl): int {
    foreach ($buckets as $b) { if ($b['key'] === $tgl) { return (int) $b[$kunci]; } }
    return -1;
};
$awal = HomeRepo::chatVolume('day');
$sebelum = [];
foreach ($seri as $k) { $sebelum[$k] = $nilai($awal['buckets'], $k, $tanggal); }

// Setiap baris: [device, arah, sumber, chat, menit yang lalu]
$baris = [
    [$devId, 'out', 'manual', $jid('a'), 10],   // WA Sender ke A: keluar saja
    [$devId, 'in', 'manual', $jid('a'), 5],     // balasan A: TIDAK dihitung (WA Sender tanpa masuk)
    [$devId, 'out', 'broadcast', $jid('b'), 10],// blast ke B: keluar
    [$devId, 'in', 'manual', $jid('b'), 5],     // balasan B: masuk Blast & Schedule
    [$devId, 'in', 'manual', $jid('c'), 5],     // chat masuk C
    [$devId, 'out', 'bot', $jid('c'), 3],       // bot balas C: keluar + masuk Bot
    [$devId, 'out', 'broadcast', $jid('d'), 12],// blast ke D: keluar
    [$devId, 'in', 'manual', $jid('d'), 6],     // balasan D: masuk Blast (bukan Bot)
    [$devId, 'out', 'bot', $jid('d'), 4],       // bot balas D: keluar saja, masuk tidak dobel
    [$devId, 'out', 'broadcast', $grupJid, 10], // grup: diabaikan
    [$devId, 'in', 'manual', $grupJid, 5],      // grup: diabaikan
    [$hapusId, 'in', 'manual', $jid('e'), 5],   // device dihapus: diabaikan
];
foreach ($baris as $r) {
    Db::query("INSERT INTO messages (device_id, direction, sender_jid, chat_jid, text, message_type, status, source, created_at)
               VALUES (?, ?, ?, ?, 'uji', 'text', 'received', ?, NOW() - INTERVAL ? MINUTE)",
        [$r[0], $r[1], $r[1] === 'out' ? 'me' : $r[3], $r[3], $r[2], $r[4]]);
}

$hari = HomeRepo::chatVolume('day');
$bulan = HomeRepo::chatVolume('month');
$tahun = HomeRepo::chatVolume('year');

T::eq('tiga seri: keluar, masuk dari Bot, masuk dari Blast & Schedule', 3, count($hari['series']));
T::eq('harian: 30 bucket', 30, count($hari['buckets']));
T::eq('bulanan: 12 bucket', 12, count($bulan['buckets']));
T::eq('tahunan: 5 bucket', 5, count($tahun['buckets']));

T::eq('pesan keluar hari ini bertambah 5 (semua menu digabung)', 5, $nilai($hari['buckets'], 'keluar', $tanggal) - $sebelum['keluar']);
T::eq('masuk dari Blast & Schedule bertambah 2 (B dan D)', 2, $nilai($hari['buckets'], 'masuk_blast', $tanggal) - $sebelum['masuk_blast']);
T::eq('masuk dari Bot bertambah 1 (C saja, D tidak dobel)', 1, $nilai($hari['buckets'], 'masuk_bot', $tanggal) - $sebelum['masuk_bot']);

T::eq('bulan ini: keluar >= 5', true, $nilai($bulan['buckets'], 'keluar', $bulanIni) >= 5);
T::eq('tahun ini = bucket terakhir tahunan', $tahunIni, end($tahun['buckets'])['key']);
T::eq('rentang tidak dikenal jatuh ke harian', 30, count(HomeRepo::chatVolume('minggu')['buckets']));

Db::query('DELETE FROM messages WHERE chat_jid IN (?, ?, ?, ?, ?, ?)', [$jid('a'), $jid('b'), $jid('c'), $jid('d'), $jid('e'), $grupJid]);
Db::query('DELETE FROM devices WHERE id IN (?, ?)', [$devId, $hapusId]);

exit(T::summary());
