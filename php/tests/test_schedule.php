<?php
declare(strict_types=1);

/**
 * Unit test WA SCHEDULE.
 *
 * Fokus: parsing import (CSV/TSV dari Excel), pemetaan header, normalisasi
 * waktu kirim, dan perhitungan jarak antar pesan (anti-ban).
 *
 * Semua fungsi di lib/schedule.php adalah fungsi MURNI - tidak butuh DB
 * maupun HTTP - jadi test ini bisa jalan di mesin tanpa MySQL.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/xlsx.php';
require $root . '/lib/repository.php';
require $root . '/lib/schedule.php';

/**
 * Rakit file .xlsx dengan isi sel yang dikendalikan penuh.
 *
 * Dipakai test yang harus meniru file yang BETULAN dibuat Excel: sel
 * kosong dihapus dari XML, dan angka ditulis sebagai <v> - bukan inline
 * string seperti yang selalu ditulis Xlsx::write().
 *
 * Tanpa helper ini, test cuma membuktikan writer dan reader-nya saling
 * kompatibel - bukan bahwa file dari Excel bisa dibaca.
 *
 * @param array<int, string> $barisXml isi tiap <row>
 */
function xlsx_buatan(array $barisXml): string
{
    if ($barisXml === []) {
        $barisXml = ['<c r="A1" t="inlineStr"><is><t></t></is></c>'];
    }

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="' . Xlsx::NS . '"><sheetData>';
    $r = 1;
    foreach ($barisXml as $isi) {
        $sheet .= '<row r="' . $r . '">' . $isi . '</row>';
        $r++;
    }
    $sheet .= '</sheetData></worksheet>';

    $tmp = tempnam(sys_get_temp_dir(), 'sched_xlsx_');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="' . Xlsx::NS . '"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Jadwal" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();

    $out = (string) file_get_contents($tmp);
    @unlink($tmp);

    return $out;
}

// ===========================================================================
T::group('Schedule::normalizeGap - jarak antar pesan (anti-ban)');

// Default harus dipakai kalau pemanggil tidak mengisi apa pun.
$g = Schedule::normalizeGap(null, null);
T::eq('default min', Schedule::GAP_MIN_DEFAULT, $g['min']);
T::eq('default max', Schedule::GAP_MAX_DEFAULT, $g['max']);

// Nilai STRING dari dashboard harus dikonversi (form kirim selalu string).
$g = Schedule::normalizeGap('45', '120');
T::eq('string angka dikonversi (min)', 45, $g['min']);
T::eq('string angka dikonversi (max)', 120, $g['max']);

// min > max = salah ketik di form. DITUKAR, bukan ditolak: user tetap mau
// kirim, dan menolak import karena urutan tertukar itu Multimedia.
$g = Schedule::normalizeGap(300, 30);
T::eq('min>max ditukar jadi 30', 30, $g['min']);
T::eq('min>max ditukar jadi 300', 300, $g['max']);

// Nilai tidak valid harus jatuh ke default, bukan jadi 0 (jeda 0 detik
// = kirim petikan tanpa jeda = nomor kena ban).
T::eq('min negatif jatuh ke default', Schedule::GAP_MIN_DEFAULT, Schedule::normalizeGap(-5, null)['min']);
T::eq('nol jatuh ke default', Schedule::GAP_MIN_DEFAULT, Schedule::normalizeGap(0, null)['min']);
T::eq('bukan angka jatuh ke default', Schedule::GAP_MIN_DEFAULT, Schedule::normalizeGap('abc', null)['min']);

// Ada ceiling supaya user tidak mengetik 999999 dan jadwalnya jadi 11 hari.
// Invariant yang diuji: TIDAK PERNAH melebihi ceiling, dan min <= max.
$g = Schedule::normalizeGap(999999, null);
T::ok('min dibatasi ceiling', $g['min'] <= Schedule::GAP_MAX_LIMIT, json_encode($g));
T::ok('max dibatasi ceiling', $g['max'] <= Schedule::GAP_MAX_LIMIT, json_encode($g));
T::ok('hasil tetap terurut setelah clamp', $g['min'] <= $g['max'], json_encode($g));
$g = Schedule::normalizeGap(5, 999999);
T::eq('min wajar dipertahankan', 5, $g['min']);
T::eq('max dibatasi ceiling', Schedule::GAP_MAX_LIMIT, $g['max']);

// min == max sah: jeda tetap (deterministik), bukan berarti "tanpa jeda".
$g = Schedule::normalizeGap(60, 60);
T::eq('min == max tetap dijaga', 60, $g['min']);
T::eq('min == max (max)', 60, $g['max']);

// ===========================================================================
T::group('Schedule::detectDelimiter - koma vs tab (Excel Copy as TSV)');

T::eq('koma terdeteksi', ',', Schedule::detectDelimiter("nomor,pesan\n0812,halo"));
T::eq('tab terdeteksi', "\t", Schedule::detectDelimiter("nomor\tpesan\n0812\thalo"));
T::eq('semicolon terdeteksi', ';', Schedule::detectDelimiter("nomor;pesan\n0812;halo"));
T::eq('satu kolom -> koma', ',', Schedule::detectDelimiter("081234567890"));
T::eq('input kosong -> koma', ',', Schedule::detectDelimiter(''));

// Yang penting: koma HARUS menang kalau jumlah koma lebih banyak daripada
// tab, karena pesan WhatsApp sering mengandung tab tapi jarang koma di
// file yang sengaja dipisah tab.
T::eq(
    'koma menang saat pesan berisi tab',
    ',',
    Schedule::detectDelimiter("nomor,pesan\tmulai\n0812,\"halo\tdunia\"")
);

// ===========================================================================
T::group('Schedule::parseDelimited - baca isi file');

// Quote RFC4180: koma di dalam pesan tidak boleh memecah kolom.
$rows = Schedule::parseDelimited("nomor,pesan\n0812,\"Halo, dunia\"");
T::eq('jumlah baris', 2, count($rows));
T::eq('kolom 1', 'nomor', $rows[0][0]);
T::eq('koma di dalam quote tetap satu field', 'Halo, dunia', $rows[1][1]);

// Escape quote ganda di dalam field: "" -> "
$rows = Schedule::parseDelimited("a,b\n\"dia bilang \"\"halo\"\"\",x");
T::eq('quote ganda di-escape', 'dia bilang "halo"', $rows[1][0]);

// Line ending Windows (CRLF) - file dari Excel selalu CRLF.
$rows = Schedule::parseDelimited("nomor,pesan\r\n0812,halo\r\n0813,hai");
T::eq('CRLF menghasilkan 3 baris', 3, count($rows));
T::eq('CRLF tidak menempel di field', 'halo', $rows[1][1]);

// BOM: Excel Windows menulis byte EF BB BF di awal file. Kalau tidak
// dibuang, header pertama jadi "\xEF\xBB\xBFnomor" dan kolom tidak ketemu.
$rows = Schedule::parseDelimited("\xEF\xBB\xBFnomor,pesan\n0812,halo");
T::eq('BOM dibuang dari header', 'nomor', $rows[0][0]);

// Baris kosong di tengah / di akhir tidak boleh jadi baris berisi null.
$rows = Schedule::parseDelimited("nomor,pesan\n0812,halo\n\n\n0813,hai\n");
T::eq('baris kosong diabaikan', 3, count($rows));

// Baris dengan jumlah kolom berbeda tidak boleh fatal (file Excel rusak).
$rows = Schedule::parseDelimited("nomor,pesan,jam\n0812,halo");
T::eq('kolom kurang tidak fatal', 2, count($rows));
T::eq('baris pendek diisi string kosong', '', $rows[1][2] ?? '');

// Input bukan string (null) tidak boleh fatal - ini batas sistem.
T::eq('input null -> array kosong', [], Schedule::parseDelimited((string) null));

// TSV: pesan mengandung koma tidak boleh terpecah.
$rows = Schedule::parseDelimited("nomor\tpesan\n0812\tHalo, dunia", "\t");
T::eq('TSV: koma aman', 'Halo, dunia', $rows[1][1]);

// ===========================================================================
T::group('Schedule::mapHeader - alias kolom Indonesia & Inggris');

// Alias Indonesia yang dipakai di template import.
$m = Schedule::mapHeader(['nomor', 'pesan', 'tanggal', 'jam']);
T::eq('nomor', 0, $m['phone']);
T::eq('pesan', 1, $m['message']);
T::eq('tanggal', 2, $m['date']);
T::eq('jam', 3, $m['time']);

// Alias Inggris (file dari sistem lain / user bik sendiri).
$m = Schedule::mapHeader(['no', 'message', 'date', 'time']);
T::eq('alias no', 0, $m['phone']);
T::eq('alias message', 1, $m['message']);
T::eq('alias date', 2, $m['date']);
T::eq('alias time', 3, $m['time']);

// Header case/spasi tidak boleh menggagalkan pemetaan kolom.
$m = Schedule::mapHeader(['  No HP ', 'ISI PESAN', 'Tgl', 'Waktu']);
T::eq('case + spasi di sekitar kata kunci', 0, $m['phone']);
T::eq('isi pesan', 1, $m['message']);
T::eq('tgl', 2, $m['date']);
T::eq('waktu', 3, $m['time']);

// Kolom "kapan" (tanggal+jam jadi satu) harus tetap diterima.
$m = Schedule::mapHeader(['nomor', 'pesan', 'kapan']);
T::eq('kolom kapan dipetakan ke date', 2, $m['date']);
T::eq('kolom kapan tidak jadi kolom time terpisah', null, $m['time']);

// Urutan kolom bebas: jam boleh sebelum tanggal.
$m = Schedule::mapHeader(['phone', 'text', 'time', 'date']);
T::eq('urutan bebas: date di kolom ke-3', 3, $m['date']);
T::eq('urutan bebas: time di kolom ke-2', 2, $m['time']);

// Kolom tak dikenal diabaikan, bukan dianggap error.
$m = Schedule::mapHeader(['nomor', 'pesan', 'kota', 'operator']);
T::eq('nomor tetap terpetakan', 0, $m['phone']);
T::eq('pesan tetap terpetakan', 1, $m['message']);
T::eq('kota tidak dipetakan sebagai tanggal', null, $m['date']);
T::eq('operator tidak dipetakan sebagai jam', null, $m['time']);

// Header kosong = tidak ada yang dipetakan.
$m = Schedule::mapHeader([]);
T::eq('header kosong aman', null, $m['phone']);
T::eq('header kosong: message null', null, $m['message']);

// ===========================================================================
T::group('Schedule::parseWhen - kapan pesan dikirim');

// 'now' dikunci supaya test tidak tergantung jam mesin.
$now = '2026-10-08 10:00:00';

T::eq('ISO lengkap', '2026-10-09 14:30:00', Schedule::parseWhen('2026-10-09 14:30', '', $now));
T::eq('dengan detik', '2026-10-09 14:30:55', Schedule::parseWhen('2026-10-09 14:30:55', '', $now));
T::eq('pakai huruf T', '2026-10-09 14:30:00', Schedule::parseWhen('2026-10-09T14:30', '', $now));
T::eq('slash ISO', '2026-10-09 14:30:00', Schedule::parseWhen('2026/10/09 14:30', '', $now));

// Format Indonesia: hari/bulan/tahun. Ini yang keluar dari Excel locale ID.
T::eq('DD/MM/YYYY', '2026-10-09 14:30:00', Schedule::parseWhen('09/10/2026 14:30', '', $now));
T::eq('DD-MM-YYYY', '2026-10-09 14:30:00', Schedule::parseWhen('09-10-2026 14:30', '', $now));

// Nama bulan bahasa Indonesia (kadang muncul dari Excel).
T::eq('9 Okt 2026', '2026-10-09 14:30:00', Schedule::parseWhen('9 Okt 2026 14:30', '', $now));
T::eq('bandingkan dengan nama bulan EN', '2026-10-09 14:30:00', Schedule::parseWhen('9 October 2026 14:30', '', $now));

// Kolom tanggal dan jam terpisah.
T::eq('tanggal + jam terpisah', '2026-10-09 08:05:00', Schedule::parseWhen('09/10/2026', '08:05', $now));

// Tanggal tanpa jam -> defaultTime, bukan 00:00 (yang menumpuk semua
// pesan di tengah malam).
T::eq('tanpa jam pakai defaultTime', '2026-10-09 09:00:00', Schedule::parseWhen('09/10/2026', '', $now));
T::eq('defaultTime dihormati', '2026-10-09 19:45:00', Schedule::parseWhen('09/10/2026', '', $now, '19:45'));

// Jam dengan titik (locale ID) dan jam 1 digit.
T::eq('jam dengan titik', '2026-10-09 14:30:00', Schedule::parseWhen('09/10/2026', '14.30', $now));
T::eq('jam 1 digit', '2026-10-09 09:05:00', Schedule::parseWhen('09/10/2026', '9:05', $now));

// Kata relatif - ini cara orang nulis jadwal di catatan manual.
T::eq('besok + jam', '2026-10-09 07:00:00', Schedule::parseWhen('besok 07:00', '', $now));
T::eq('lusa + jam', '2026-10-10 07:00:00', Schedule::parseWhen('lusa 07:00', '', $now));
T::eq('hari ini + jam', '2026-10-08 07:00:00', Schedule::parseWhen('hari ini 07:00', '', $now));
T::eq('Besok besar-kecil', '2026-10-09 07:00:00', Schedule::parseWhen('Besok 07:00', '', $now));
T::eq('besok tanpa jam', '2026-10-09 09:00:00', Schedule::parseWhen('besok', '', $now));

// Nilai TIDAK valid harus null, bukan diam-diam jadi tanggal yang salah.
T::eq('string ngawur', null, Schedule::parseWhen('besok lusa', '', $now));
T::eq('tanggal tidak ada di kalender', null, Schedule::parseWhen('2026-02-31 10:00', '', $now));
T::eq('bulan 13', null, Schedule::parseWhen('2026-13-01 10:00', '', $now));
T::eq('jam 25', null, Schedule::parseWhen('2026-10-09 25:00', '', $now));
T::eq('jam 60 menit', null, Schedule::parseWhen('2026-10-09 10:60', '', $now));
T::eq('jam ngawur', null, Schedule::parseWhen('2026-10-09', 'later', $now));
T::eq('kosong', null, Schedule::parseWhen('   ', '', $now));

// ===========================================================================
T::group('Schedule::itemFromRow - baris sheet -> item jadwal');

$now  = '2026-10-08 10:00:00';
$map  = ['phone' => 0, 'message' => 1, 'date' => 2, 'time' => 3];
$defs = ['default_time' => '09:00'];

$item = Schedule::itemFromRow(['081234567890', 'Halo', '09/10/2026', '14:30'], $map, $defs, $now);
T::ok('baris valid ok=true', $item['ok'] === true, json_encode($item['errors']));
T::eq('nomor dinormalisasi ke 62', '6281234567890', $item['data']['target_phone']);
T::eq('jid terbentuk', '6281234567890@s.whatsapp.net', $item['data']['target_jid']);
T::eq('pesan', 'Halo', $item['data']['text']);
T::eq('waktu kirim', '2026-10-09 14:30:00', $item['data']['scheduled_at']);

// Nomor dari Excel sering jadi float scientific (81234567890 -> 8.12346E+10).
// Digit yang hilang oleh Excel tidak bisa dikembalikan, tapi import tidak boleh
// ditolak - user cukup diberi tahu format kolomnya.
$item = Schedule::itemFromRow(['8.12346E+10', 'Halo', '09/10/2026', '14:30'], $map, $defs, $now);
T::ok('scientific notation diterima', $item['ok'] === true, json_encode($item['errors']));
T::eq('scientific -> nomor 62', '6281234600000', $item['data']['target_phone']);

// Artefak float Excel yang UMUM: "081234567890.0" -> harus jadi nomor asli.
$item = Schedule::itemFromRow(['081234567890.0', 'Halo', '09/10/2026', '14:30'], $map, $defs, $now);
T::ok('float .0 diterima', $item['ok'] === true, json_encode($item['errors']));
T::eq('float .0 -> nomor benar', '6281234567890', $item['data']['target_phone']);

// Semua error harus dikumpulkan, bukan berhenti di error pertama: user
// sekali import harus tahu SEMUA baris yang salah di sheet-nya.
$item = Schedule::itemFromRow(['bukan-nomor', '', '', ''], $map, $defs, $now);
T::ok('baris tidak lengkap ditolak', $item['ok'] === false);
T::ok('error nomor ada', in_array('nomor tidak valid', $item['errors'], true), json_encode($item['errors']));
T::ok('error pesan ada', in_array('pesan kosong', $item['errors'], true), json_encode($item['errors']));
T::ok('error waktu ada', in_array('waktu kirim tidak terisi', $item['errors'], true), json_encode($item['errors']));
T::eq('tidak ada data kalau gagal', null, $item['data']);

// Waktu yang ADA tapi ngawur harus dibedakan dari waktu kosong, supaya
// pesan errornya bisa menjelaskan apa yang harus diperbaiki.
$item = Schedule::itemFromRow(['081234567890', 'Halo', '32/13/2026', '14:30'], $map, $defs, $now);
T::ok('tanggal ngawur ditolak', $item['ok'] === false);
T::ok('error waktu tidak valid', in_array('waktu kirim tidak valid', $item['errors'], true), json_encode($item['errors']));

// Baris yang seluruhnya kosong (baris sisa di file Excel) harus DILEWATI,
// bukan dilaporkan sebagai ratusan baris error.
$item = Schedule::itemFromRow(['', '', '', ''], $map, $defs, $now);
T::ok('baris kosong total ditandai skip', $item['skip'] === true, json_encode($item));
T::eq('baris kosong tidak menghasilkan error', [], $item['errors']);

// Nomor non-Indonesia ditolak (validasi_normalize_phone juga menolak,
// tapi pesan errornya harus menyebut format).
$item = Schedule::itemFromRow(['1234567', 'Halo', '09/10/2026', '14:30'], $map, $defs, $now);
T::ok('nomor non-ID ditolak', $item['ok'] === false);
T::ok('error nomor non-ID', in_array('nomor tidak valid', $item['errors'], true), json_encode($item['errors']));

// Pesan terlalu panjang ditolak (WA maksimum 4096 karakter).
$long = str_repeat('a', 4097);
$item = Schedule::itemFromRow(['081234567890', $long, '09/10/2026', '14:30'], $map, $defs, $now);
T::ok('pesan > 4096 ditolak', $item['ok'] === false);
T::ok('error panjang pesan', in_array('pesan maksimal ' . Schedule::MAX_TEXT_LEN . ' karakter', $item['errors'], true), json_encode($item['errors']));

// Tepat di batas harus LOLOS.
$ok = str_repeat('a', 4096);
$item = Schedule::itemFromRow(['081234567890', $ok, '09/10/2026', '14:30'], $map, $defs, $now);
T::ok('pesan tepat 4096 lolos', $item['ok'] === true, json_encode($item['errors']));

// Baris dengan kolom lebih sedikit tidak boleh fatal (index hilang).
$item = Schedule::itemFromRow(['081234567890', 'Halo'], $map, $defs, $now);
T::ok('kolom kurang tidak fatal', isset($item['ok']));
T::ok('kolom kurang punya error waktu', in_array('waktu kirim tidak terisi', $item['errors'], true), json_encode($item['errors']));

// Baris dengan kolom lebih banyak juga tidak boleh fatal.
$item = Schedule::itemFromRow(['081234567890', 'Halo', '09/10/2026', '14:30', 'kota'], $map, $defs, $now);
T::ok('kolom lebih tidak fatal', $item['ok'] === true, json_encode($item['errors']));

// Message bawaan dari default (kolom pesan kosong di sheet).
$item = Schedule::itemFromRow(['081234567890', '', '09/10/2026', '14:30'], $map, ['message' => 'Promo default'] + $defs, $now);
T::ok('pesan default dipakai saat kolom kosong', $item['ok'] === true, json_encode($item['errors']));
T::eq('isi pesan default', 'Promo default', $item['data']['text']);

// ===========================================================================
T::group('Schedule::validateBatch - dedupe + batas ukuran');

$mk = static function (string $phone, string $text, string $at) {
    return [
        'ok' => true,
        'errors' => [],
        'data' => [
            'target_phone' => $phone,
            'target_jid' => $phone . '@s.whatsapp.net',
            'text' => $text,
            'scheduled_at' => $at,
        ],
    ];
};

$batch = [
    $mk('628111111111', 'Halo', '2026-10-09 10:00:00'),
    $mk('628111111111', 'Halo', '2026-10-09 10:00:00'), // duplikat persis
    $mk('628222222222', 'Halo', '2026-10-09 10:00:00'),
    $mk('628111111111', 'Halo', '2026-10-09 11:00:00'), // nomor sama, jam beda = BOLEH
    ['ok' => false, 'errors' => ['nomor tidak valid'], 'data' => null],
];

$res = Schedule::validateBatch($batch);
T::eq('duplikat persis dibuang', 3, count($res['items']));
T::eq('jumlah duplikat dilaporkan', 1, $res['duplicates']);
T::ok('baris invalid ikut dilaporkan', count($res['rejected']) === 1, json_encode($res['rejected']));
T::eq('nomor sama jam berbeda tetap 2', 3, count($res['items']));

// Batas ukuran batch: lebih dari MAX_BATCH dipotong, bukan error 500.
$many = [];
for ($i = 0; $i < Schedule::MAX_BATCH + 25; $i++) {
    $many[] = $mk('628' . str_pad((string) $i, 9, '0', STR_PAD_LEFT), 'p' . $i, '2026-10-09 10:00:00');
}
$res = Schedule::validateBatch($many);
T::eq('batch dipotong ke MAX_BATCH', Schedule::MAX_BATCH, count($res['items']));
T::eq('sisanya dilaporkan', 25, $res['overflow']);

// Batch kosong.
$res = Schedule::validateBatch([]);
T::eq('batch kosong -> items kosong', 0, count($res['items']));
T::eq('batch kosong -> rejected kosong', 0, count($res['rejected']));

// ===========================================================================
T::group('Schedule::pickGapSec / nextSendAt - jarak waktu antar pesan');

// Selalu di dalam rentang.
for ($i = 0; $i < 50; $i++) {
    $g = Schedule::pickGapSec(30, 90);
    T::ok('gap dalam rentang', $g >= 30 && $g <= 90, 'gap=' . $g);
}
T::eq('gap min==max deterministik', 60, Schedule::pickGapSec(60, 60));

// nextSendAt = pesan sebelumnya + gap. Ini yang membuat 50 pesan tidak
// keluar dalam 50 detik (pola paling cepat bikin kena ban).
T::ok(
    'nextSendAt dihitung dari gap',
    strtotime(Schedule::nextSendAt('2026-10-09 10:00:00', 30, 30)) === strtotime('2026-10-09 10:00:30')
);

// Gap 0 tidak boleh dipakai walau dioper: minimal 1 detik.
T::ok(
    'gap 0 dinaikkan ke minimal 1 detik',
    strtotime(Schedule::nextSendAt('2026-10-09 10:00:00', 0, 0)) >= strtotime('2026-10-09 10:00:01')
);

// Gelombang pesan: 100 pesan x gap 60s harus SELALU menaik dan tidak
// pernah dua pesan pada detik yang sama (itu yang bikin kena ban).
$at = '2026-10-09 10:00:00';
$prev = strtotime($at);
$monotonic = true;
for ($i = 0; $i < 100; $i++) {
    $at = Schedule::nextSendAt($at, 60, 60);
    $cur = strtotime($at);
    if ($cur <= $prev) { $monotonic = false; break; }
    $prev = $cur;
}
T::ok('gelombang 100 pesan selalu menaik', $monotonic);
T::eq('100 pesan x 60s = 100 menit', strtotime('2026-10-09 11:40:00'), $prev);

// ===========================================================================
T::group('Schedule::itemsFromCsv - file import jadi daftar item');

$now  = '2026-10-08 10:00:00';
$defs = ['default_time' => '09:00'];

$csv = "nomor,pesan,tanggal,jam\r\n"
     . "081234567890,Halo dunia,09/10/2026,14:30\r\n"
     . "081298765432,\"Halo, Formatsen lompat\",10/10/2026,08:00\r\n";

$res = Schedule::itemsFromCsv($csv, $defs, $now);
T::eq('dua baris valid terbaca', 2, count($res['items']));
T::eq('tidak ada yang ditolak', 0, count($res['rejected']));
T::eq('nomor baris 1 dinormalisasi', '6281234567890', $res['items'][0]['data']['target_phone']);
T::eq('waktu baris 1', '2026-10-09 14:30:00', $res['items'][0]['data']['scheduled_at']);
T::eq('koma di dalam pesan tidak memecah kolom',
    'Halo, Formatsen lompat', $res['items'][1]['data']['text']);
T::eq('header terdeteksi', 'nomor', $res['header'][0]);
T::ok('kolom nomor terpetakan', $res['mapped']['phone'] === 0);

// Baris salah dilaporkan DENGAN nomor baris di file Excel, supaya user
// bisa langsung_find ke baris itu. Baris data pertama = baris 1.
$csvBad = "nomor,pesan,tanggal,jam\n"
        . "081234567890,Halo,09/10/2026,14:30\n"
        . "bukan-nomor,,32/13/2026,99:99\n"
        . "081298765432,Hai,09/10/2026,15:00\n";

$res = Schedule::itemsFromCsv($csvBad, $defs, $now);
T::eq('dua baris lain tetap terbaca', 2, count($res['items']));
T::eq('satu baris ditolak', 1, count($res['rejected']));
T::eq('nomor baris yang dilaporkan = baris Excel', 2, $res['rejected'][0]['row']);
T::ok('alasan error ada', in_array('nomor tidak valid', $res['rejected'][0]['errors'], true),
    json_encode($res['rejected'][0]['errors']));

// TSV (hasil copy-paste dari Excel) harus bisa dibaca tanpa konfigurasi.
$tsv = "no\ttext\tdate\ttime\n081234567890\tHalo\t09/10/2026\t14:30";
$res = Schedule::itemsFromCsv($tsv, $defs, $now);
T::eq('TSV terbaca', 1, count($res['items']));

// Tanpa kolom nomor / pesan / waktu, file tidak bisa dipakai. Pesan
// error-nya harus menyebut kolom mana yang kurang - "import gagal"
// saja tidak membantu user memperbaiki file-nya.
$res = Schedule::itemsFromCsv("kota,catatan\nBandung,halo", $defs, $now);
T::eq('file tanpa kolom nomor ditolak', 0, count($res['items']));
T::ok('ada pesan kolom kurang', ($res['error'] ?? '') !== '', 'error=' . ($res['error'] ?? ''));
T::ok('pesan menyebut kolom nomor', stripos((string) ($res['error'] ?? ''), 'nomor') !== false,
    'error=' . ($res['error'] ?? ''));

// File kosong / tanpa baris data.
$res = Schedule::itemsFromCsv('', $defs, $now);
T::eq('file kosong -> tidak ada item', 0, count($res['items']));
T::ok('file kosong -> ada error', ($res['error'] ?? '') !== '');

$res = Schedule::itemsFromCsv("nomor,pesan,tanggal\n", $defs, $now);
T::eq('hanya header -> tidak ada item', 0, count($res['items']));
T::ok('hanya header -> ada error', ($res['error'] ?? '') !== '');

// Duplikat dihitung, bukan diam-diam dihapus.
$dup = "nomor,pesan,tanggal,jam\n"
     . "081234567890,Halo,09/10/2026,14:30\n"
     . "081234567890,Halo,09/10/2026,14:30\n";
$res = Schedule::itemsFromCsv($dup, $defs, $now);
T::eq('duplikat dihitung', 1, $res['duplicates']);
T::eq('duplikat tidak jadi item', 1, count($res['items']));

// Batas jumlah baris import.
$many = "nomor,pesan,tanggal,jam\n";
for ($i = 0; $i < Schedule::MAX_BATCH + 3; $i++) {
    $many .= '08123' . str_pad((string) $i, 6, '0', STR_PAD_LEFT) . ',p' . $i . ",09/10/2026,14:30\n";
}
$res = Schedule::itemsFromCsv($many, $defs, $now);
T::eq('dipotong ke MAX_BATCH', Schedule::MAX_BATCH, count($res['items']));
T::eq('kelebihan dilaporkan', 3, $res['overflow']);

// ===========================================================================
T::group('Schedule::itemsFromRows - JSON dari browser jadi daftar item');

$rows = [
    ['nomor' => '081234567890', 'pesan' => 'Halo', 'tanggal' => '09/10/2026', 'jam' => '14:30'],
    ['nomor' => '081298765432', 'pesan' => 'Hai', 'kapan' => 'besok 08:00'],
];
$res = Schedule::itemsFromRows($rows, $defs, $now);
T::eq('dua baris dari JSON', 2, count($res['items']));
T::eq('waktu relatif besok dari JSON', '2026-10-09 08:00:00', $res['items'][1]['data']['scheduled_at']);

// Kunci kanonik (dipakai API) juga harus diterima.
$rows = [
    ['to' => '081234567890', 'text' => 'Halo', 'scheduled_at' => '2026-10-09 14:30'],
];
$res = Schedule::itemsFromRows($rows, $defs, $now);
T::eq('kunci kanonik diterima', 1, count($res['items']));

// Baris yang bukan array (JSON rusak / form yang mengirim string) harus
// dilewati, bukan membuat seluruh import mati.
$rows = [
    ['nomor' => '081234567890', 'pesan' => 'Halo', 'tanggal' => '09/10/2026', 'jam' => '14:30'],
    'bukan-array',
    ['nomor' => '081298765432', 'pesan' => 'Hai', 'tanggal' => '09/10/2026', 'jam' => '14:30'],
];
$res = Schedule::itemsFromRows($rows, $defs, $now);
T::eq('baris rusak dilewati', 2, count($res['items']));
T::eq('baris rusak dilaporkan', 1, count($res['rejected']));

// Baris dengan kunci berbeda dari baris pertama: kolom yang tidak ada
// dianggap kosong (dan akan menghasilkan error yang jelas), bukan fatal.
$rows = [
    ['nomor' => '081234567890', 'pesan' => 'Halo', 'tanggal' => '09/10/2026', 'jam' => '14:30'],
    ['nomor' => '081298765432'],
];
$res = Schedule::itemsFromRows($rows, $defs, $now);
T::eq('kunci hilang di baris lain ditolak dengan error', 1, count($res['items']));
T::ok('baris kedua ada errornya', count($res['rejected']) === 1,
    json_encode($res['rejected']));

// Input bukan list sama sekali.
$res = Schedule::itemsFromRows([], $defs, $now);
T::eq('rows kosong -> tidak ada item', 0, count($res['items']));
T::ok('rows kosong -> ada error', ($res['error'] ?? '') !== '');

// ===========================================================================
// ===========================================================================
T::group('SCHEDULE SATU TANGGAL -> N PESAN BERJARAK');

// Alur broadcast yang sebenarnya dipakai: file cuma berisi nomor + pesan,
// operator memilih SATU tanggal/jam, dan sistem yangArabicingen sebarkan
// waktunya. Sebelumnya kolom tanggal WAJIB ada di tiap baris, jadi alur ini
// mustahil - padahal itulah yang dipakai orang untuk broadcast.

// --- 1. File tanpa kolom tanggal, tapi start_at diberikan -------------------

$noDateCsv = "nomor,pesan\n"
           . "081234567890,promo A\n"
           . "081298765432,promo B\n"
           . "081377766655,promo C\n";

$res = Schedule::itemsFromCsv($noDateCsv, ['start_at' => '2026-10-09 10:00:00'], $now);
T::eq('file tanpa kolom tanggal: tidak ada error', '', (string) ($res['error'] ?? 'x'));
T::eq('file tanpa kolom tanggal: 3 baris valid', 3, count($res['items']));
T::eq('file tanpa kolom tanggal: tidak ada yang ditolak', 0, count($res['rejected']));

// Semua baris mulai dari start_at yang sama;PENYEBARAN nanti di applyGap().
// Kalau langsung dipakai apa adanya, 3 pesan keluar pada detik yang sama.
$st = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $res['items']);
T::eq('semua baris mulai dari start_at', ['2026-10-09 10:00:00', '2026-10-09 10:00:00', '2026-10-09 10:00:00'], $st);

// --- 2. applyGap() benar-benar LATIH membuat jarak -------------------------

$spread = Schedule::applyGap($res['items'], '2026-10-09 10:00:00', 60, 60);
$times  = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $spread);
T::eq('gap 60s: tiga pesan tepat 60 detik apart', [
    '2026-10-09 10:00:00',
    '2026-10-09 10:01:00',
    '2026-10-09 10:02:00',
], $times);

// Tidak ada dua pesan pada waktu yang sama - itu yang bikin kena ban.
$dupes = count($times) !== count(array_unique($times));
T::ok('tidak ada dua pesan pada waktu sama', !$dupes, json_encode($times));

// Jarak pasti naik, tidak pernah sama/backwards.
$prev = null; $ascending = true;
foreach ($times as $t) {
    if ($prev !== null && strtotime($t) <= strtotime($prev)) { $ascending = false; break; }
    $prev = $t;
}
T::ok('jarak selalu menaik', $ascending, json_encode($times));

// --- 3. Rentang gap dipakai, bukan hanya min -------------------------------

$spread2 = Schedule::applyGap($res['items'], '2026-10-09 10:00:00', 30, 90);
$t2 = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $spread2);
$deltas = [];
for ($i = 1; $i < count($t2); $i++) {
    $deltas[] = strtotime($t2[$i]) - strtotime($t2[$i - 1]);
}
$inRange = true;
foreach ($deltas as $d) { if ($d < 30 || $d > 90) { $inRange = false; } }
T::ok('setiap jarak di dalam rentang 30-90 detik', $inRange, json_encode($deltas));

// --- 4. File TANPA tanggal dan TANPA start_at harus ditolak ---------------

$resBad = Schedule::itemsFromCsv($noDateCsv, [], $now);
T::ok('tanpa tanggal dan tanpa start_at -> ditolak', ($resBad['error'] ?? '') !== '',
    json_encode($resBad['error'] ?? ''));
T::ok('pesan error menyebut cara memperbaiki',
    stripos((string) ($resBad['error'] ?? ''), 'tanggal') !== false
    || stripos((string) ($resBad['error'] ?? ''), 'mulai') !== false,
    (string) ($resBad['error'] ?? ''));

// --- 5. File DENGAN tanggal per baris: file yang dipercaya, TIDAK di-spread

// Tanggal ditulis ISO supaya tidak ambigu: format file ini dd/mm/yyyy,
// jadi "10/11/2026" berarti 10 November, bukan 11 Oktober.
$d1 = '2026-10-11 08:00:00';
$d2 = '2026-10-11 08:00:00';   // sengaja sama: user yang menentukannya
$d3 = '2026-10-12 20:00:00';
$withDates = "nomor,pesan,tanggal,jam\n"
           . "081234567890,a,2026-10-11,08:00:00\n"
           . "081298765432,b,2026-10-11,08:00:00\n"
           . "081377766655,c,2026-10-12,20:00:00\n";

$resKeep = Schedule::itemsFromCsv($withDates, ['start_at' => '2026-10-09 10:00:00'], $now);
T::eq('file bertanggal: 3 baris valid', 3, count($resKeep['items']));
T::ok('file bertanggal ditandai punya tanggal', ($resKeep['has_dates'] ?? false) === true);
$kept = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $resKeep['items']);
T::eq('file bertanggal: waktu dari file dipakai, bukan start_at', [
    $d1, $d2, $d3,
], $kept);

// File tanpa kolom tanggal harus ditandai begitu, supaya api.php tahu
// boleh memakai applyGap().
T::ok('file tanpa tanggal ditandai tidak punya tanggal',
    ($res['has_dates'] ?? true) === false);

// Dan applyGap() TIDAK boleh dipakai kalau file sudah punya waktu sendiri.
$spreadKeep = Schedule::applyGap($resKeep['items'], '2026-10-09 10:00:00', 60, 60, false);
$keptAfter = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $spreadKeep);
T::eq('applyGap respect=false tidak mengubah waktu', $kept, $keptAfter);

// --- 6. Baris yang ditolak tidak membuat lompatan pada jadwal ---------------

$mixed = "nomor,pesan\n"
       . "081234567890,ok-1\n"
       . "bukan-nomor,akan ditolak\n"
       . "081298765432,ok-2\n"
       . "081377766655,ok-3\n";
$resMixed = Schedule::itemsFromCsv($mixed, ['start_at' => '2026-10-09 10:00:00'], $now);
T::eq('baris cacat ditolak', 1, count($resMixed['rejected']));
T::eq('baris sah tetap 3', 3, count($resMixed['items']));

$sp = Schedule::applyGap($resMixed['items'], '2026-10-09 10:00:00', 60, 60);
$tm = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $sp);
T::eq('baris yang ditolak tidak menambah jeda', [
    '2026-10-09 10:00:00',
    '2026-10-09 10:01:00',
    '2026-10-09 10:02:00',
], $tm);

// --- 7. Row/row tidak hilang dan urutan terjaga ---------------------------

$rowsIn = [
    ['nomor' => '081234567890', 'pesan' => 'satu'],
    ['nomor' => '081298765432', 'pesan' => 'dua'],
];
$resRows = Schedule::itemsFromRows($rowsIn, ['start_at' => '2026-10-09 10:00:00'], $now);
T::eq('itemsFromRows tanpa tanggal juga boleh', 2, count($resRows['items']));
$spRows = Schedule::applyGap($resRows['items'], '2026-10-09 10:00:00', 60, 60);
$tr = array_map(static function ($i) { return $i['data']['text']; }, $spRows);
T::eq('urutan pesan terjaga', ['satu', 'dua'], $tr);

// --- 8. Batch besar: 200 pesan x 60s harus monotonic -----------------------

$bigCsv = "nomor,pesan\n";
for ($i = 1; $i <= 200; $i++) {
    $bigCsv .= '0812345678' . str_pad((string) ($i % 100), 2, '0', STR_PAD_LEFT) . ",pesan {$i}\n";
}
$resBig = Schedule::itemsFromCsv($bigCsv, ['start_at' => '2026-10-09 00:00:00'], $now);
T::eq('200 baris terbaca', 200, count($resBig['items']));
$spBig = Schedule::applyGap($resBig['items'], '2026-10-09 00:00:00', 60, 60);
$tb = array_map(static function ($i) { return $i['data']['scheduled_at']; }, $spBig);
$prevB = null; $mono = true;
foreach ($tb as $t) {
    if ($prevB !== null && strtotime($t) <= strtotime($prevB)) { $mono = false; break; }
    $prevB = $t;
}
T::ok('200 pesan selalu menaik', $mono);
T::eq('200 pesan x 60s = 199 menit', strtotime('2026-10-09 03:19:00'), strtotime((string) $prevB));

// ===========================================================================
T::group('Integrasi DB - tabel scheduled_messages');

if (!TestDb::available()) {
    T::skip('test integrasi scheduled_messages', 'koneksi MySQL gagal');
} else {
    Db::connect($CFG['db']);
    $pdo = TestDb::pdo();
    $found = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    T::ok('tabel scheduled_messages ada', in_array('scheduled_messages', $found, true));

    // Device fixture sendiri, bukan 'nabil' (yang hanya ada di database aplikasi).
    $fixCode = 'uji_jadwal_' . bin2hex(random_bytes(3));
    Repo::devices()->create(['device_code' => $fixCode, 'name' => 'Uji Jadwal', 'phone_number' => null]);
    register_shutdown_function(static function () use ($fixCode): void {
        Db::query('DELETE FROM devices WHERE device_code = ?', [$fixCode]);
    });
    $dev = Repo::devices()->findByCode($fixCode);
    if ($dev === null) {
        T::skip('repo jadwal', 'fixture device tidak terbentuk');
    } else {
        $repo = Repo::schedules();

        // Sisipkan jadwal 1 menit lalu -> harusdue.
        $pastId = Db::insert('scheduled_messages', [
            'device_code' => $dev['device_code'],
            'target_phone' => '628999999001',
            'target_jid' => '628999999001@s.whatsapp.net',
            'text' => 'uji jadwal',
            'scheduled_at' => date('Y-m-d H:i:s', time() - 60),
            'delay_min_sec' => 30,
            'delay_max_sec' => 90,
            'status' => 'pending',
            'batch_code' => 'uji',
            'created_by' => null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Jadwal 1 jam lagi -> belum due.
        $futureId = Db::insert('scheduled_messages', [
            'device_code' => $dev['device_code'],
            'target_phone' => '628999999002',
            'target_jid' => '628999999002@s.whatsapp.net',
            'text' => 'uji jadwal nanti',
            'scheduled_at' => date('Y-m-d H:i:s', time() + 3600),
            'delay_min_sec' => 30,
            'delay_max_sec' => 90,
            'status' => 'pending',
            'batch_code' => 'uji',
            'created_by' => null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $due = $repo->claimDue(10);
        $dueIds = array_map(static function ($r) { return (int) $r['id']; }, $due);
        T::ok('jadwal yang sudah lewat waktu ikut ter-claim', in_array($pastId, $dueIds, true), json_encode($dueIds));
        T::ok('jadwal yang belum waktunya TIDAK ikut', !in_array($futureId, $dueIds, true), json_encode($dueIds));

        foreach ($due as $d) {
            T::ok('baris ter-claim statusnya queued', ($d['status'] ?? '') === 'queued', 'status=' . ($d['status'] ?? '?'));
        }

        // Klaim kedua tidak boleh mengambil baris yang sama (idempoten).
        $due2 = array_map(static function ($r) { return (int) $r['id']; }, $repo->claimDue(10));
        T::ok('klaim kedua tidak dobel', !in_array($pastId, $due2, true), json_encode($due2));

        // Batalkan jadwal yang belum dikirim.
        Db::query("UPDATE scheduled_messages SET status='pending' WHERE id=?", [$pastId]);
        $cancelled = $repo->cancel($futureId, 'uji');
        T::eq('cancel mengembalikan 1', 1, $cancelled);
        T::eq('status setelah cancel', 'cancelled', (string) Db::fetchValue('SELECT status FROM scheduled_messages WHERE id=?', [$futureId]));

        // Cancel jadwal yang sudah queued harus ditolak (sudah di antrean).
        Db::query("UPDATE scheduled_messages SET status='pending' WHERE id=?", [$pastId]);
        $repo->claimDue(10);
        T::eq('cancel jadwal queued ditolak', 0, $repo->cancel($pastId, 'uji'));

        // Bersihkan sisa data uji.
        Db::query('DELETE FROM scheduled_messages WHERE batch_code = ?', ['uji']);
    }
}

// ===========================================================================
T::group('Schedule::excelSerialToDate - tanggal Excel itu angka serial');

// Excel menyimpan tanggal sebagai angka, dihitung dari basis 1899-12-30 (bukan
// 12-31: Excel punya lompatan hari di 1900 yang sudah jadi bagian dari
// format). Angka spesifiknya DIHITUNG di bawah, bukan ditulis tangan - kalau
// basis suatu saat diganti, test ini ikut menyesuaikan sendiri.
T::eq('serial 1 = 1899-12-31', '1899-12-31',
    (string) Schedule::excelSerialToDate(1.0));
T::eq('serial 2 = 1900-01-01', '1900-01-01',
    (string) Schedule::excelSerialToDate(2.0));

// Serial DIHITUNG, bukan ditulis tangan. Dua detail yang bikin hitungan
// pertama meleset satu hari:
//   - hitungan berbasis timestamp ikut memperhitungkan jam, jadi pola di
//     sini mengunci jam ke 00:00 pada KEDUA sisi.
//   - zona waktu harus sama. Beda satu jam sudah cukup untuk menggeser
//     hasilnya.
$serialHariIni = (int) round(
    (
        (new DateTimeImmutable('2026-10-10 00:00:00', new DateTimeZone('UTC')))->getTimestamp()
        - (new DateTimeImmutable('1899-12-30 00:00:00', new DateTimeZone('UTC')))->getTimestamp()
    ) / 86400
);
T::eq('serial 2026-10-10 = ' . $serialHariIni, '2026-10-10',
    (string) Schedule::excelSerialToDate((float) $serialHariIni));
T::eq('pecahan dibulatkan ke bawah', '2026-10-10',
    (string) Schedule::excelSerialToDate((float) $serialHariIni + 0.75));

// Di luar rentang DITOLAK. Tanpa batas atas, angka yang sebenarnya kolom jam
// akan dikira tanggal dan lolos tanpa ada yang memperingatkan.
T::ok('serial 0 ditolak', Schedule::excelSerialToDate(0.0) === null);
T::ok('serial negatif ditolak', Schedule::excelSerialToDate(-5.0) === null);
T::ok('serial jauh di masa depan ditolak',
    Schedule::excelSerialToDate(9999999.0) === null,
    'tanpa batas atas, angka jam bisa jadi tanggal');

// ===========================================================================
T::group('Schedule::itemsFromXlsx - file .xlsx jadi daftar item');

$defs = ['default_time' => '09:00'];

// Bentuk normal: semua sel teks.
$xlsxDasar = Xlsx::write(['Jadwal' => [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'Halo kak', '2026-10-10', '09:00'],
    ['081298765432', 'Promo,koma di dalam', '2026-10-10', '09:01'],
]]);

$res = Schedule::itemsFromXlsx($xlsxDasar, $defs, $now);
T::eq('dua baris valid', 2, count($res['items']));
T::eq('tidak ada yang ditolak', 0, count($res['rejected']));
T::eq('kolom dengan koma utuh', 'Promo,koma di dalam',
    $res['items'][1]['data']['text']);
T::eq('nomor dinormalisasi', '6281234567890',
    $res['items'][0]['data']['target_phone']);
T::eq('tanggal jam terpisah dibaca', '2026-10-10 09:00:00',
    $res['items'][0]['data']['scheduled_at']);

// Bentuk dari Excel sungguhan: nomor dan tanggal diketik sebagai ANGKA.
// Xlsx::write() selalu menulis teks, jadi file di bawah dirakit manual. Kalau
// tidak, test ini hanya membuktikan writer dan reader saling kompatibel -
// bukan bahwa file dari Excel bisa dibaca.
$excelAsli = xlsx_buatan([
    '<c r="A1" t="inlineStr"><is><t>nomor</t></is></c>'
    . '<c r="B1" t="inlineStr"><is><t>pesan</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>tanggal</t></is></c>',
    '<c r="A2"><v>81234567890</v></c>'                    // nol depan hilang
    . '<c r="B2" t="inlineStr"><is><t>saya angka</t></is></c>'
    . '<c r="C2"><v>' . $serialHariIni . '</v></c>',     // tanggal serial
]);

$res = Schedule::itemsFromXlsx($excelAsli, $defs, $now);
T::eq('baris angka terbaca', 1, count($res['items']));
T::eq('nomor angka dinormalisasi', '6281234567890',
    (string) ($res['items'][0]['data']['target_phone'] ?? ''));
T::eq('serial di kolom tanggal jadi tanggal bener', '2026-10-10',
    substr((string) ($res['items'][0]['data']['scheduled_at'] ?? ''), 0, 10));

// Serial yang TIDAK masuk akal harus ditolak, bukan diam-diam jadi tanggal
// lain - dan sudah tentu tidak boleh jadi tahun 1902.
$serialNgawur = xlsx_buatan([
    '<c r="A1" t="inlineStr"><is><t>nomor</t></is></c>'
    . '<c r="B1" t="inlineStr"><is><t>pesan</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>tanggal</t></is></c>',
    '<c r="A2"><v>81234567890</v></c>'
    . '<c r="B2" t="inlineStr"><is><t>salah</t></is></c>'
    . '<c r="C2"><v>9999999</v></c>',
]);
$res = Schedule::itemsFromXlsx($serialNgawur, $defs, $now);
T::eq('serial ngawur ditolak', 1, count($res['rejected']));
T::ok('alasannya menyebut waktu', strpos((string) ($res['rejected'][0]['errors'][0] ?? ''), 'waktu') !== false,
    json_encode($res['rejected']));

// Kolom JAM yang diisi sebagai angka harus tetap ditolak dengan alasan yang
// benar - bukan diam-diam berubah jadi tanggal.
//
// Serial Excel dan jam numerik sama-sama "sekitar 1400". Kalau konversi
// terlalu longgar, `1400` di kolom jam akan jadi tanggal, dan operator akan
// melihat jadwal di hari yang salah tanpa ada pesan apa pun.
$jamAngka = xlsx_buatan([
    '<c r="A1" t="inlineStr"><is><t>nomor</t></is></c>'
    . '<c r="B1" t="inlineStr"><is><t>pesan</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>tanggal</t></is></c>'
    . '<c r="D1" t="inlineStr"><is><t>jam</t></is></c>',
    '<c r="A2"><v>81234567890</v></c>'
    . '<c r="B2" t="inlineStr"><is><t>jamnya angka</t></is></c>'
    . '<c r="C2"><v>' . $serialHariIni . '</v></c>'
    . '<c r="D2"><v>1400</v></c>',       // 14:00 dalam format numerik Excel
]);
$res = Schedule::itemsFromXlsx($jamAngka, $defs, $now);
T::eq('jam angka ditolak, bukan jadi tanggal lain', 1, count($res['rejected']),
    json_encode($res['items']));
T::eq('alasan penolakan menyebut waktu', 'waktu kirim tidak valid',
    (string) ($res['rejected'][0]['errors'][0] ?? ''));

// Dan harus tetap bisa menolak JAM TEKS dengan angka tanpa titik dua,
// supaya alasan penolakannya jelas untuk user juga.
$res = Schedule::itemsFromXlsx(Xlsx::write(['S' => [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'jam teks tanpa titik dua', '2026-10-10', '1400'],
]]), $defs, $now);
T::eq('jam teks "1400" juga ditolak', 1, count($res['rejected']));
T::eq('alasannya tetap waktu', 'waktu kirim tidak valid',
    (string) ($res['rejected'][0]['errors'][0] ?? ''));

// Tanggal yang berupa teks dengan pemisah lain tetap jalan - konversi serial
// tidak boleh merusak jalur yang sudah bekerja.
$res = Schedule::itemsFromXlsx(Xlsx::write(['S' => [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'tanggal dd/mm', '10/10/2026', '09:00'],
]]), $defs, $now);
T::eq('tanggal teks dengan slash tetap jalan', 1, count($res['items']));
T::eq('tanggal slash dibaca benar', '2026-10-10',
    substr((string) ($res['items'][0]['data']['scheduled_at'] ?? ''), 0, 10));

// ===========================================================================
T::group('Schedule::templateRows - contoh untuk template jadwal');

// Template harus bisa diimpor ulang. Kalau tidak, user yang mengunduh
// template lalu mengisinya akan ditolak dengan pesan yang tidak menunjuk
// template-nya.
$tr = Schedule::templateRows(true);
T::eq('versi bertanggal punya 4 kolom', 4, count($tr[0]));
T::eq('kolom tanggal', 'tanggal', $tr[0][2]);
T::eq('kolom jam', 'jam', $tr[0][3]);
T::ok('ada baris contoh', count($tr) > 1, 'tidak ada contoh');

$r = Schedule::itemsFromXlsx(Xlsx::write(['Jadwal' => $tr]), $defs, $now);
T::eq('template versi bertanggal bisa diimpor', 3, count($r['items']),
    json_encode($r['rejected']));
T::eq('tidak ada contoh yang ditolak', 0, count($r['rejected']));

$trS = Schedule::templateRows(false);
T::eq('versi tanpa tanggal punya 2 kolom', 2, count($trS[0]));
T::eq('header versi sederhana', ['nomor', 'pesan'], $trS[0]);

// Versi tanpa tanggal butuh start_at - itu yang operator isi di form.
$r = Schedule::itemsFromXlsx(
    Xlsx::write(['Jadwal' => $trS]),
    ['start_at' => '2099-01-01 08:00:00'],
    $now
);
T::eq('versi sederhana bisa diimpor dengan start_at', 3, count($r['items']),
    json_encode($r['rejected']));

// Tanpa start_at harus ditolak - dan pesannya harus menyebut apa yang kurang.
$r = Schedule::itemsFromXlsx(Xlsx::write(['Jadwal' => $trS]), $defs, $now);
T::ok('versi sederhana tanpa start_at ditolak dengan alasan', $r['error'] !== '',
    'error kosong');

// Contoh di template sengaja memuat koma DAN tanda petik - pesan WhatsApp
// memang begitu. Kalau escaping-nya rusak, kolom akan terbelah dan user akan
// mengira format template-nya yang salah.
$adaKoma = false;
$adaPetik = false;
foreach ($tr as $baris) {
    foreach ((array) $baris as $sel) {
        if (strpos((string) $sel, ',') !== false) {
            $adaKoma = true;
        }
        if (strpos((string) $sel, '"') !== false) {
            $adaPetik = true;
        }
    }
}
T::ok('contoh memuat pesan berkoma', $adaKoma, 'tidak ada koma di contoh');
T::ok('contoh memuat pesan dengan tanda petik', $adaPetik,
    'tidak ada petik di contoh');

// Setiap contoh harus punya jumlah kolom yang sama dengan header. Kalau tidak,
// barisnya akan terlihat tidak simetris di Excel.
foreach ($tr as $i => $baris) {
    if ($i === 0) {
        continue;
    }
    T::eq('contoh baris ' . $i . ' punya 4 kolom', 4, count($baris));
}
foreach ($trS as $i => $baris) {
    if ($i === 0) {
        continue;
    }
    T::eq('contoh sederhana baris ' . $i . ' punya 2 kolom', 2, count($baris));
}

// ===========================================================================
T::group('Schedule::itemsFromXlsx - penolakan');

$res = Schedule::itemsFromXlsx('bukan zip sama sekali', $defs, $now);
T::ok('file bukan zip ditolak dengan pesan', $res['error'] !== '', 'error kosong');
T::ok('pesan menyuruh pakai Excel atau CSV',
    stripos((string) $res['error'], 'csv') !== false
    || stripos((string) $res['error'], 'excel') !== false,
    'pesan: ' . $res['error']);

$res = Schedule::itemsFromXlsx(Xlsx::write(['S' => []]), $defs, $now);
T::eq('file kosong ditolak', 'File kosong. Tidak ada baris untuk dibaca.',
    (string) $res['error']);

$res = Schedule::itemsFromXlsx(
    Xlsx::write(['S' => [['nomor', 'pesan']]]),
    $defs,
    $now
);
T::eq('hanya header ditolak', 'File hanya berisi header, tidak ada baris data.',
    (string) $res['error']);

// Kolom wajib hilang harus menyebut kolomnya, seperti jalur CSV.
$res = Schedule::itemsFromXlsx(
    Xlsx::write(['S' => [['kolom1', 'kolom2'], ['a', 'b']]]),
    $defs,
    $now
);
T::ok('kolom wajib hilang dilaporkan',
    stripos((string) $res['error'], 'nomor') !== false, $res['error']);

// start_at masih dihormati - alur broadcast tidak boleh rusak.
$res = Schedule::itemsFromXlsx(Xlsx::write(['S' => [
    ['nomor', 'pesan'],
    ['081234567890', 'satu'],
    ['081298765432', 'dua'],
]]), ['start_at' => '2099-01-01 08:00:00'], $now);
T::eq('start_at dipakai untuk jadwal tanpa kolom tanggal', 2, count($res['items']));
T::eq('waktu pertama dari start_at', '2099-01-01 08:00:00',
    (string) ($res['items'][0]['data']['scheduled_at'] ?? ''));

// ===========================================================================
// TEMPLATE PESAN sebagai pesan bawaan import jadwal
//
// Alur: operator memilih satu template di form WA Schedule, lalu mengimpor
// file yang isinya nomor saja. Setiap baris memakai teks template itu.
//
// Aturan yang dijaga di sini:
//  1. Kalau ada pesan bawaan, kolom PESAN tidak lagi wajib --buyang tadinya
//     membuat file nomor-saja ditolak sebelum bisa dipakai.
//  2. Baris yang MEMANG sudah punya pesan tetap memakai pesan sendiri.
//     Ini yang membuat fitur ini aman: memilih template tidak bisa diam-diam
//     menimpa pesan yang sudah diketik per nomor di Excel.
//  3. Tanpa pesan bawaan, validasi lama tidak boleh berubah sama sekali.
// ===========================================================================

$defsTemplate = ['message' => 'Halo dari template', 'start_at' => '2099-01-01 08:00:00'];

$res = Schedule::itemsFromRows([
    ['nomor' => '081234567890'],
    ['nomor' => '081298765432'],
], $defsTemplate, $now);

T::eq('template: file tanpa kolom pesan diterima', 2, count($res['items']));
T::eq('template: baris pertama dapat isi template', 'Halo dari template',
    (string) ($res['items'][0]['data']['text'] ?? ''));
T::eq('template: baris kedua dapat isi template', 'Halo dari template',
    (string) ($res['items'][1]['data']['text'] ?? ''));

$res = Schedule::itemsFromRows([
    ['nomor' => '081234567890', 'pesan' => 'pesan sendiri'],
    ['nomor' => '081298765432'],
], $defsTemplate, $now);

T::eq('template: pesan di baris TIDAK ditimpa template', 'pesan sendiri',
    (string) ($res['items'][0]['data']['text'] ?? ''));
T::eq('template: baris kosong tetap dapat template', 'Halo dari template',
    (string) ($res['items'][1]['data']['text'] ?? ''));

// Tanpa pesan bawaan, kolom PESAN tetap wajib seperti sebelumnya.
$res = Schedule::itemsFromRows(
    [['nomor' => '081234567890']],
    ['start_at' => '2099-01-01 08:00:00'],
    $now
);
T::ok('tanpa template, kolom pesan tetap wajib',
    $res['items'] === [] && stripos((string) $res['error'], 'pesan') !== false,
    (string) $res['error']);

// .xlsx tanpa kolom pesan + template
$res = Schedule::itemsFromXlsx(
    Xlsx::write(['S' => [['nomor'], ['081234567890'], ['081298765432']]]),
    $defsTemplate,
    $now
);
T::eq('template: xlsx tanpa kolom pesan diterima', 2, count($res['items']));
T::eq('template: xlsx dapat isi template', 'Halo dari template',
    (string) ($res['items'][0]['data']['text'] ?? ''));

// CSV tanpa kolom pesan + template
$res = Schedule::itemsFromCsv("nomor\n081234567890\n081298765432", $defsTemplate, $now);
T::eq('template: csv tanpa kolom pesan diterima', 2, count($res['items']));
T::eq('template: csv dapat isi template', 'Halo dari template',
    (string) ($res['items'][0]['data']['text'] ?? ''));

// Pesan bawaan terlalu panjang harus ditolak, bukan dipotong diam-diam.
$res = Schedule::itemsFromRows(
    [['nomor' => '081234567890']],
    ['message' => str_repeat('a', 5000), 'start_at' => '2099-01-01 08:00:00'],
    $now
);
// Pesan bawaan terlalu panjang harus ditolak, bukan dipotong diam-diam.
// Dilaporkan lewat daftar rejected per baris, bukan error global - supaya
// operator tahu baris mana yang bermasalah.
$alasan = '';
foreach ((array) ($res['rejected'] ?? []) as $r) {
    foreach ((array) ($r['errors'] ?? []) as $e) { $alasan .= ' ' . $e; }
}
T::eq('template: pesan bawaan kepanjangan ditolak', 0, count($res['items']));
T::ok('template: alasannya menyebut batas panjang pesan',
    stripos($alasan, 'pesan') !== false, $alasan);

// ===========================================================================
T::group('Paritas nomor CSV dengan fixture (juga dibaca browser)');
$fxPhone = json_decode((string) file_get_contents(__DIR__ . '/fixtures/phone_cases.json'), true);
foreach ($fxPhone['cases'] as $i => $c) {
    T::eq('kasus ' . $i . ' "' . $c['in'] . '"', $c['out'], Schedule::normalizePhoneCell((string) $c['in']));
}

T::group('Schedule::resolveGap - body menang, setting jadi cadangan');

// Form mengirim nilai -> pakai nilai form, bukan setting.
$g = Schedule::resolveGap(['delay_min_sec' => '45', 'delay_max_sec' => '120'], 30, 90);
T::eq('body menang: min', 45, $g['min']);
T::eq('body menang: max', 120, $g['max']);

// Form kosong atau tidak dikirim -> setting yang berlaku.
$g = Schedule::resolveGap(['delay_min_sec' => '', 'delay_max_sec' => ''], 40, 200);
T::eq('string kosong: min dari setting', 40, $g['min']);
T::eq('string kosong: max dari setting', 200, $g['max']);

$g = Schedule::resolveGap([], 40, 200);
T::eq('tanpa field: min dari setting', 40, $g['min']);
T::eq('tanpa field: max dari setting', 200, $g['max']);

// Sebagian dikirim: sisi yang kosong ikut setting, bukan default konstanta.
$g = Schedule::resolveGap(['delay_max_sec' => '60'], 40, 200);
T::eq('hanya max dikirim: min dari setting', 40, $g['min']);
T::eq('hanya max dikirim: max dari form', 60, $g['max']);

// Setting yang tertukar tetap ditukar lewat normalizeGap.
$g = Schedule::resolveGap([], 300, 100);
T::eq('setting tertukar: min', 100, $g['min']);
T::eq('setting tertukar: max', 300, $g['max']);

T::group('Schedule::gapForUpdate - PUT jadwal hanya kirim satu sisi gap');

// Sisi yang tidak dikirim harus memegang nilai baris yang sudah ada, bukan
// default konstanta. Bug lama: PUT {delay_min_sec:40} menimpa max jadi 90.
$row = ['delay_min_sec' => 30, 'delay_max_sec' => 300];
$g = Schedule::gapForUpdate(['delay_min_sec' => '40'], $row);
T::eq('hanya min dikirim: min baru', 40, $g['min']);
T::eq('hanya min dikirim: max dari baris tetap 300', 300, $g['max']);

$g = Schedule::gapForUpdate(['delay_max_sec' => '60'], $row);
T::eq('hanya max dikirim: min dari baris tetap 30', 30, $g['min']);
T::eq('hanya max dikirim: max baru', 60, $g['max']);

$g = Schedule::gapForUpdate(['delay_min_sec' => 400], $row);
T::eq('min melebihi max baris: ditukar, min', 300, $g['min']);
T::eq('min melebihi max baris: ditukar, max', 400, $g['max']);

$g = Schedule::gapForUpdate(['delay_min_sec' => '45'], ['delay_min_sec' => null, 'delay_max_sec' => null]);
T::eq('baris tanpa nilai: min dari body', 45, $g['min']);
T::eq('baris tanpa nilai: max jatuh ke default', Schedule::GAP_MAX_DEFAULT, $g['max']);

exit(T::summary());
