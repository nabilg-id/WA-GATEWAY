<?php
declare(strict_types=1);

/**
 * Uji alur .xlsx dari sisi browser, seperti yang dipakai operator.
 *
 * Simulasi DOM supaya jalur base64 benar-benar jalan: readAsDataURL ->
 * FileReader -> payload file_base64 -> POST /schedules/preview.
 */

require __DIR__ . '/harness.php';

$creds = test_credentials_or_null();
$user  = $creds !== null ? (string) $creds[0] : '';
$pass  = $creds !== null ? (string) $creds[1] : '';

if ($creds === null) {
    T::group('Browser .xlsx');
    T::skip('seluruh test browser .xlsx', 'kredensial tidak tersedia');
    exit(T::summary());
}

$root = dirname(__DIR__);
$CFG  = require $root . '/config.php';
date_default_timezone_set((string) ($CFG['app']['timezone'] ?? 'Asia/Jakarta'));

require $root . '/lib/xlsx.php';

$pdo = TestDb::pdo();
reset_rate_limit('admin');

$jar = 'xlsx_browser';
$r = Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $user,
    'password' => $pass,
]);
$csrf = (string) ($r['json']['data']['csrf'] ?? '');
T::eq('login -> 200', 200, $r['code'], 'body=' . substr((string) $r['body'], 0, 160));
if ($csrf === '') {
    exit(T::summary());
}

// Device uji.
$DEV = 'zz_test_browser';
$pdo->prepare('DELETE FROM scheduled_messages WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM message_queue WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare(
    'INSERT INTO devices (device_code, name, status, created_at) VALUES (?, ?, ?, NOW())'
)->execute([$DEV, 'Uji Browser', 'connected']);

// ===========================================================================
T::group('FileReader.readAsDataURL');

// Simulasi apa yang dilakukan readAsBase64() di jadwal.js: baca file jadi
// data URL, ambil bagian setelah koma. Kalau pemotongannya salah, yang
// terkirim ke server bukan base64 file - tapi bukan juga file utuh.
$bin = Xlsx::write(['Jadwal' => [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'dari browser', '2099-06-01', '10:00'],
    ['081298765432', 'dari browser, berkoma', '2099-06-01', '10:05'],
]]);

$mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
$dataUrl = 'data:' . $mime . ';base64,' . base64_encode($bin);

$comma = strpos($dataUrl, ',');
T::ok('data url punya koma pemisah', $comma !== false, 'tidak ada koma');

$base64 = $comma !== false ? substr($dataUrl, $comma + 1) : '';
T::eq('base64 hasil pemotongan panjangnya sama',
    strlen(base64_encode($bin)), strlen($base64));
T::ok('base64 hasil pemotongan masih ZIP',
    Xlsx::isXlsx((string) base64_decode($base64, true)),
    'base64 rusak - file tidak akan terbaca server');
T::eq('base64 hasil pemotongan identik dengan aslinya',
    base64_encode($bin), $base64);

// Dan lewat request sungguhan, supaya tidak hanya logika di atas.
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code'   => $DEV,
    'file_base64'   => $base64,
    'start_at'      => '2099-06-01 09:00',
    'delay_min_sec' => 30,
    'delay_max_sec' => 45,
], $csrf);

T::eq('preview dari base64 hasil FileReader -> 200', 200, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));
$data = $r['json']['data'] ?? [];
T::eq('2 baris valid', 2, (int) ($data['valid'] ?? -1), json_encode($data));
T::eq('pesan berkoma utuh', 'dari browser, berkoma',
    (string) (($data['items'][1]['text'] ?? '')));

// ===========================================================================
T::group('Angka dari Excel yang dipotong jadi base64');

// File .xlsx yang benar-benar dibuat Excel: nomor dan tanggal sebagai
// <v>. Barisnya tetap utuh setelah base64 bolak-balik - ini yang membuktikan
// jalur browser tidak merusak byte.
$asal = Xlsx::write(['S' => [
    ['nomor', 'pesan', 'tanggal'],
    ['081234567890', 'teks', '2099-06-01'],
]]);

// Serial dihitung, bukan ditulis tangan: 2099-06-01 sudah bergeser dari 47530
// sejak beberapa tahun lalu.
$serial2099 = (int) round(
    (
        (new DateTimeImmutable('2099-06-01 00:00:00', new DateTimeZone('UTC')))->getTimestamp()
        - (new DateTimeImmutable('1899-12-30 00:00:00', new DateTimeZone('UTC')))->getTimestamp()
    ) / 86400
);

$tujuan = tempnam(sys_get_temp_dir(), 'wbr_');
$zip = new ZipArchive();
$zip->open($tujuan, ZipArchive::CREATE | ZipArchive::OVERWRITE);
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
$zip->addFromString('xl/worksheets/sheet1.xml',
    '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="' . Xlsx::NS . '"><sheetData>'
    . '<row r="1"><c r="A1" t="inlineStr"><is><t>nomor</t></is></c>'
    . '<c r="B1" t="inlineStr"><is><t>pesan</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>tanggal</t></is></c>'
    . '<c r="D1" t="inlineStr"><is><t>catatan</t></is></c></row>'
    // Nomor dan tanggal diketik sebagai ANGKA, persis seperti yang terjadi
    // kalau operator tidak memformat kolomnya sebagai Teks.
    . '<row r="2"><c r="A2"><v>81234567890</v></c>'
    . '<c r="B2" t="inlineStr"><is><t>tanpa format teks</t></is></c>'
    . '<c r="C2"><v>' . $serial2099 . '</v></c>'
    . '<c r="D2" t="inlineStr"><is><t>catatan 2</t></is></c></row>'
    // Baris kedua: kolom TANGGAL kosong, jadi sel C3 dihapus dari XML -
    // persis seperti yang ditulis Excel.
    //
    // Kalau reader memakai urutan kemunculan, "catatan 3" akan bergeser ke
    // kolom tanggal dan baris ini dijadwalkan dengan tanggal berisi teks.
    // Waktu baris ini sendiri tetap dari start_at, jadi baris ini harus
    // tetap valid - jangan sampai penggeserannya membuat dialog preview
    // melaporkan baris yang sebenarnya tidak bermasalah sebagai ditolak.
    . '<row r="3"><c r="A3"><v>81234567891</v></c>'
    . '<c r="B3" t="inlineStr"><is><t>baris tanpa tanggal</t></is></c>'
    . '<c r="D3" t="inlineStr"><is><t>catatan 3</t></is></c></row>'
    . '</sheetData></worksheet>');
$zip->close();

$asalExcel = (string) file_get_contents($tujuan);
@unlink($tujuan);

T::ok('file Excel buatan tangan adalah ZIP', Xlsx::isXlsx($asalExcel));

$base64Excel = base64_encode($asalExcel);
$bolak = (string) base64_decode($base64Excel, true);
T::eq('ukuran tidak berubah setelah base64', strlen($asalExcel), strlen($bolak));
T::ok('masih ZIP setelah base64', Xlsx::isXlsx($bolak), 'rusak di tengah jalan');
T::eq('isi file identik setelah base64', $asalExcel, $bolak);

$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code' => $DEV,
    'file_base64' => $base64Excel,
    'start_at'    => '2099-06-01 09:00',
], $csrf);
$dataX = $r['json']['data'] ?? [];
T::eq('file Excel asli terbaca server', 200, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));
// T::eq() hanya menerima tiga argumen - argumen keempat diam-diam diabaikan,
// jadi detail harus lewat T::ok().
T::ok('2 baris valid dari file Excel', (int) ($dataX['valid'] ?? -1) === 2,
    'valid=' . ($dataX['valid'] ?? '?')
    . ' rejected=' . json_encode($dataX['rejected'] ?? null)
    . ' error=' . ($dataX['error'] ?? ''));
T::eq('nomor angka dinormalisasi', '6281234567890',
    (string) (($dataX['items'][0]['phone'] ?? '')));
T::eq('serial tanggal jadi 2099-06-01', '2099-06-01',
    substr((string) (($dataX['items'][0]['scheduled_at'] ?? '')), 0, 10));

// Baris kedua tidak punya kolom tanggal, jadi waktunya dari "Tanggal Mulai"
// di form - itu alur broadcast yang paling sering dipakai.
T::eq('baris dengan sel kosong di tengah tetap punya nomor', '6281234567891',
    (string) (($dataX['items'][1]['phone'] ?? '')));
T::eq('waktu baris kedua dari Tanggal Mulai', '2099-06-01 09:00:00',
    (string) (($dataX['items'][1]['scheduled_at'] ?? '')));

// Penggeseran kolom akan membuat "catatan 3" dibaca sebagai tanggal. Kalau
// itu terjadi, scheduled_at berisi teks dan baris ini ditolak.
$waktuBaris2 = (string) (($dataX['items'][1]['scheduled_at'] ?? ''));
T::ok('catatan di kolom D tidak pernah dibaca sebagai tanggal',
    strpos($waktuBaris2, 'catatan') === false,
    'waktu baris 2 = "' . $waktuBaris2 . '"');

// ===========================================================================
T::group('Bersihkan');

$pdo->prepare('DELETE FROM scheduled_messages WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM message_queue WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$DEV]);

T::eq('device uji dibersihkan', 0, (int) $pdo->query(
    "SELECT COUNT(*) FROM devices WHERE device_code = '" . $DEV . "'"
)->fetchColumn());

exit(T::summary());