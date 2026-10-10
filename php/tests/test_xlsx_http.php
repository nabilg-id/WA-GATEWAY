<?php
declare(strict_types=1);

/**
 * Test integrasi HTTP untuk import jadwal dari file .xlsx.
 *
 * Suite ini memeriksa jalur yang dipakai dashboard setelah Task 5: browser
 * membaca file sebagai base64 dan mengirimkannya apa adanya, tanpa parsing
 * di sisi browser.
 *
 * Yang diuji di sini:
 *   - preview .xlsx tidak menulis apa pun
 *   - import .xlsx menyimpan baris yang benar
 *   - pesan dengan koma tidak memecah kolom
 *   - base64 rusak ditolak dengan pesan, bukan 500
 *   - .xlsx dan csv/rows berdua ditolak
 *
 * Jalankan dengan XAMPP aktif DAN kode terbaru sudah ter-deploy ke htdocs:
 *   php tests/test_xlsx_http.php
 */

require __DIR__ . '/harness.php';

// test_credentials() mengembalikan [username, password], bukan array dengan
// kunci. Salah akses ini bikin login terkirim tanpa password dan suite gagal
// dengan 422 yang sama sekali tidak menyebut kredensial.
$creds = test_credentials_or_null();
$user  = $creds !== null ? (string) $creds[0] : '';
$pass  = $creds !== null ? (string) $creds[1] : '';

$health = Http::req('GET', '/api.php/api/v1/auth/login');
if ($health['code'] === 0) {
    T::group('HTTP import .xlsx');
    T::skip('seluruh test HTTP .xlsx', 'XAMPP tidak merespons di ' . Http::$base);
    exit(T::summary());
}
if ($creds === null) {
    T::group('HTTP import .xlsx');
    T::skip('seluruh test HTTP .xlsx', 'kredensial tidak tersedia');
    exit(T::summary());
}
if (!TestDb::available()) {
    T::group('HTTP import .xlsx');
    T::skip('seluruh test HTTP .xlsx', 'koneksi MySQL gagal');
    exit(T::summary());
}

$root = dirname(__DIR__);
$CFG  = require $root . '/config.php';
date_default_timezone_set((string) ($CFG['app']['timezone'] ?? 'Asia/Jakarta'));

require $root . '/lib/xlsx.php';

$pdo = TestDb::pdo();

reset_rate_limit('admin');

// Http::jar() menerima NAMA, bukan path - req() memanggil Http::jar($jar)
// sendiri. Kalau yang dikirim path hasil tempnam(), path-nya jadi ganda
// dan cookie session tidak pernah tersimpan, jadi semua request berikutnya
// dibalas 401.
$jar = 'xlsx_http';
$r = Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $user,
    'password' => $pass,
]);
$csrf = (string) ($r['json']['data']['csrf'] ?? '');
T::eq('login -> 200', 200, $r['code'], 'body=' . substr((string) $r['body'], 0, 160));
T::ok('csrf ada', $csrf !== '');
if ($csrf === '') {
    exit(T::summary());
}

// Device uji, dibuat langsung di DB supaya tidak bergantung device asli.
$DEV = 'zz_test_xlsx';
$pdo->prepare('DELETE FROM scheduled_messages WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM message_queue WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare(
    'INSERT INTO devices (device_code, name, status, created_at) VALUES (?, ?, ?, NOW())'
)->execute([$DEV, 'Uji XLSX', 'connected']);

// Tanggal dihitung relatif supaya suite ini tidak punya bom waktu: kalau
// jadwal uji jadi due, assertion "antrean tidak bertambah" ikut gagal dengan
// pesan yang tidak menjelaskan apa pun.
// Tanggal dihitung relatif supaya suite ini tidak punya bom waktu: kalau
// jadwal uji jadi due, assertion lain ikut gagal dengan pesan yang tidak
// menjelaskan apa pun.
//
// Tanggal dikirim ke Excel sebagai Y-m-d (format tanggal di Excel), lalu
// dibandingkan dengan hasil server yang ternormalisasi ke 'Y-m-d H:i:s'.
$besok        = date('Y-m-d', strtotime('+1 day'));
$besokDb      = date('Y-m-d', strtotime('+1 day'));
$besokLusaDb  = date('Y-m-d', strtotime('+2 days'));

/** Hitung jadwal sebelum dan sesudah, untuk membuktikan preview tidak menulis. */
$schedCount = static function (PDO $pdo, string $code): int {
    $st = $pdo->prepare('SELECT COUNT(*) FROM scheduled_messages WHERE device_code = ?');
    $st->execute([$code]);
    return (int) $st->fetchColumn();
};

// ===========================================================================
T::group('Preview .xlsx');

$bin = Xlsx::write(['Jadwal' => [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'Halo dari xlsx', $besok, '10:00'],
    ['081298765432', 'Promo,koma di dalam', $besok, '10:05'],
]]);

$body = [
    'device_code'    => $DEV,
    'file_base64'    => base64_encode($bin),
    'delay_min_sec'  => 30,
    'delay_max_sec'  => 45,
];

$sebelum = $schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, $body, $csrf);

T::eq('preview .xlsx -> 200', 200, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));
$data = $r['json']['data'] ?? [];
T::eq('preview melaporkan 2 valid', 2, (int) ($data['valid'] ?? -1),
    json_encode($data));
T::eq('tidak ada yang ditolak', 0, count((array) ($data['rejected'] ?? [])));
T::eq('preview TIDAK menulis apa pun', $sebelum, $schedCount($pdo, $DEV));

// Pesan berkoma harus utuh - kalau tidak, satu pesan jadi dua dan operator
// melihat jumlah baris yang tidak sesuai isi file-nya.
$items = (array) ($data['items'] ?? []);
T::eq('pesan berkoma utuh', 'Promo,koma di dalam',
    (string) ($items[1]['text'] ?? ''));
T::eq('nomor dinormalisasi', '6281234567890', (string) ($items[0]['phone'] ?? ''));
T::eq('waktu dari kolom tanggal+jam', $besokDb . ' 10:00:00',
    (string) ($items[0]['scheduled_at'] ?? ''));
T::eq('nomor baris dimulai dari 1', 1, (int) ($items[0]['row'] ?? 0));

// ===========================================================================
T::group('Import .xlsx');

$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, $body, $csrf);
T::eq('import .xlsx -> 201', 201, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));

$imp = $r['json']['data'] ?? [];
T::eq('dua baris dibuat', 2, (int) ($imp['created'] ?? -1),
    json_encode($imp));
// Kunci penolakan di respons import adalah array `rejected`, bukan angka -
// suffix _count dipakai endpoint lain.
T::eq('tidak ada yang ditolak', 0, count((array) ($imp['rejected'] ?? [])),
    json_encode($imp['rejected'] ?? null));

$batch = (string) ($imp['batch_code'] ?? '');
T::ok('batch_code dikembalikan', $batch !== '');

$st = $pdo->prepare(
    'SELECT target_phone, text, scheduled_at FROM scheduled_messages
      WHERE batch_code = ? ORDER BY id'
);
$st->execute([$batch]);
$baris = $st->fetchAll(PDO::FETCH_ASSOC);
T::eq('dua baris benar-benar tersimpan', 2, count($baris));

if ($baris) {
    T::eq('nomor tersimpan dinormalisasi', '6281234567890',
        (string) $baris[0]['target_phone']);
    T::eq('pesan berkoma tersimpan utuh', 'Promo,koma di dalam',
        (string) $baris[1]['text']);
    T::eq('waktu tersimpan dari kolom file', $besokDb . ' 10:00:00',
        (string) $baris[0]['scheduled_at']);
}

// ===========================================================================
T::group('Import .xlsx dengan start_at (alur broadcast)');

// File tanpa kolom tanggal + tanggal mulai di form = alur yang paling sering
// dipakai. Jalur .xlsx harus tetap bisa mengaturnya.
$binTanpaTanggal = Xlsx::write(['Jadwal' => [
    ['nomor', 'pesan'],
    ['081234567890', 'satu'],
    ['081298765432', 'dua'],
]]);

$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code'    => $DEV,
    'file_base64'    => base64_encode($binTanpaTanggal),
    'start_at'       => date('Y-m-d H:i:s', strtotime('+1 day 08:00')),
    'delay_min_sec'  => 60,
    'delay_max_sec'  => 60,
], $csrf);
T::eq('import tanpa kolom tanggal -> 201', 201, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));
T::eq('dua baris dibuat', 2,
    (int) ($r['json']['data']['created'] ?? -1));

$batchTanpa = (string) ($r['json']['data']['batch_code'] ?? '');
$st->execute([$batchTanpa]);
$barisTanpa = $st->fetchAll(PDO::FETCH_ASSOC);
if (count($barisTanpa) === 2) {
    T::eq('baris pertama dari tanggal mulai',
        date('Y-m-d', strtotime('+1 day')) . ' 08:00:00',
        (string) $barisTanpa[0]['scheduled_at']);
    T::eq('baris kedua dijauhkan 60 detik',
        date('Y-m-d', strtotime('+1 day')) . ' 08:01:00',
        (string) $barisTanpa[1]['scheduled_at']);
}

// ===========================================================================
T::group('Penolakan .xlsx');

// Base64 yang bukan .xlsx: harus ditolak dengan pesan, BUKAN 500.
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code' => $DEV,
    'file_base64' => base64_encode('nomor,pesan'),
], $csrf);
T::ok('file non-xlsx ditolak tanpa 500',
    $r['code'] === 200 || ($r['code'] >= 400 && $r['code'] < 500),
    'code=' . $r['code'] . ' body=' . substr((string) $r['body'], 0, 200));

// Kalau ditolak, pesannya harus menyebut file - bukan "tidak ada data".
if ($r['code'] !== 200) {
    // Pesan "Validasi gagal." saja tidak membantu: user tidak tahu file yang
// salah atau kenapa. Field errors di dalam meta yang dicari.
$fields = (array) (($r['json']['meta']['fields'] ?? $r['json']['fields'] ?? []));
T::ok('pesan menyebut file',
        stripos((string) ($fields['file'] ?? ''), 'file') !== false,
        'fields=' . json_encode($fields));
} else {
    $err = (string) ($r['json']['data']['error'] ?? '');
    T::ok('preview melaporkan file bukan xlsx',
        stripos($err, '.xlsx') !== false, 'error: ' . $err);
}

// Base64 rusak (bukan base64 sama sekali).
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code' => $DEV,
    'file_base64' => 'bukan@@base64@@sama@@sekali',
], $csrf);
T::ok('base64 rusak ditolak tanpa 500',
    $r['code'] === 200 || ($r['code'] >= 400 && $r['code'] < 500),
    'code=' . $r['code']);

// .xlsx bareng csv -> ambigu, harus ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'file_base64' => base64_encode($bin),
    'csv'         => "nomor,pesan\n0812,Halo",
], $csrf);
T::eq('.xlsx dan csv berdua ditolak', 422, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));

// .xlsx bareng rows -> juga ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'file_base64' => base64_encode($bin),
    'rows'        => [['nomor' => '0812', 'pesan' => 'Halo']],
], $csrf);
T::eq('.xlsx dan rows berdua ditolak', 422, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));

// Field asing bersama file_base64 harus tetap ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'file_base64' => base64_encode($bin),
    'ngawur'      => 1,
], $csrf);
T::eq('field asing ditolak', 422, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));

// Tanpa device harus ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'file_base64' => base64_encode($bin),
], $csrf);
T::ok('tanpa device ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Tanpa session harus ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', null, [
    'device_code' => $DEV,
    'file_base64' => base64_encode($bin),
]);
T::ok('tanpa session ditolak', $r['code'] === 401 || $r['code'] === 403,
    'code=' . $r['code']);

// ===========================================================================
T::group('Jalur CSV lama tidak rusak');

// Goal dari perubahan ini: jalur cadangan tetap jalan. Kalau ini gagal,
// berarti import .xlsx merusak jalur yang sudah dipakai.
$sebelum = $schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code'   => $DEV,
    'csv'           => "nomor,pesan\n081234567890,lewat csv",
    'start_at'      => date('Y-m-d H:i:s', strtotime('+2 days 09:00')),
    'delay_min_sec' => 60,
    'delay_max_sec' => 60,
], $csrf);
T::eq('import csv masih jalan -> 201', 201, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));
T::eq('satu baris csv tersimpan', $sebelum + 1, $schedCount($pdo, $DEV));

// ===========================================================================
T::group('Template jadwal .xlsx');

// Dua versi template: dengan kolom tanggal/jam, dan tanpa. Keduanya dulu
// dibuat di browser sebagai string CSV; sekarang file-nya dibuat server.
$r = Http::req('GET', '/api.php/api/v1/schedules/template.xlsx?with_date=1', $jar);
T::eq('template bertanggal -> 200', 200, $r['code'],
    'body=' . substr((string) $r['body'], 0, 200));
T::ok('isi adalah biner zip', Xlsx::isXlsx((string) $r['body']),
    'bukan PK zip - mungkin masih csv');

$hdrT = (string) ($r['headers'] ?? '');
T::ok('MIME template adalah xlsx',
    stripos($hdrT, 'application/vnd.openxmlformats-officedocument') !== false,
    'header: ' . str_replace("\r\n", ' | ', $hdrT));
T::ok('nama file template berakhiran .xlsx',
    stripos($hdrT, 'template-wa-schedule') !== false
    && stripos($hdrT, '.xlsx') !== false,
    'header: ' . str_replace("\r\n", ' | ', $hdrT));

$tr = Xlsx::read((string) $r['body'])[1];
T::eq('versi bertanggal punya 4 kolom', 4, count($tr[0]));
T::eq('kolom tanggal', 'tanggal', $tr[0][2]);
T::eq('kolom jam', 'jam', $tr[0][3]);
T::eq('tiga baris contoh', 4, count($tr));

// Contohnya harus utuh - koma dan petik di dalam pesan tidak boleh membuat
// kolom terbelah.
$adaKoma = false;
$adaPetik = false;
foreach ($tr as $b) {
    foreach ($b as $s) {
        if (strpos((string) $s, ',') !== false) { $adaKoma = true; }
        if (strpos((string) $s, '"') !== false) { $adaPetik = true; }
    }
}
T::ok('contoh template memuat koma', $adaKoma, 'tidak ada koma');
T::ok('contoh template memuat tanda petik', $adaPetik, 'tidak ada petik');

// Versi tanpa tanggal.
$r = Http::req('GET', '/api.php/api/v1/schedules/template.xlsx?with_date=0', $jar);
T::eq('template tanpa tanggal -> 200', 200, $r['code']);
$trS = Xlsx::read((string) $r['body'])[1];
T::eq('versi tanpa tanggal punya 2 kolom', 2, count($trS[0]));
T::eq('header versi sederhana', ['nomor', 'pesan'], $trS[0]);
T::ok('nama file tanpa tanggal dibedakan',
    stripos((string) ($r['headers'] ?? ''), 'tanpa-tanggal') !== false,
    'header: ' . str_replace("\r\n", ' | ', (string) ($r['headers'] ?? '')));

// Tanpa with_date harus memakai versi bertanggal (default).
$r = Http::req('GET', '/api.php/api/v1/schedules/template.xlsx', $jar);
$trD = Xlsx::read((string) $r['body'])[1];
T::eq('tanpa with_date -> versi bertanggal', 4, count($trD[0]));

// Tanpa session harus ditolak.
$rTanpa = Http::req('GET', '/api.php/api/v1/schedules/template.xlsx', null);
T::ok('template tanpa session ditolak',
    $rTanpa['code'] === 401 || $rTanpa['code'] === 403,
    'code=' . $rTanpa['code']);

// ===========================================================================
T::group('Ekspor riwayat .xlsx lewat HTTP');

// Yang diuji di sini adalah route-nya. Isi filenya sudah dijaga di
// test_xlsx.php; yang hilang dari sana adalah MIME dan nama file - dua hal
// yang menentukan apakah browser membuka file di Excel atau menampilkannya
// sebagai teks.
$r = Http::req('GET', '/api.php/api/v1/messages/export?limit=50', $jar);
T::eq('export -> 200', 200, $r['code'], 'body=' . substr((string) $r['body'], 0, 160));

T::ok('isi adalah biner zip', Xlsx::isXlsx((string) $r['body']),
    'body bukan PK zip - mungkin masih csv');

$hdr = (string) ($r['headers'] ?? '');
T::ok('MIME adalah xlsx',
    stripos($hdr, 'application/vnd.openxmlformats-officedocument') !== false,
    'header: ' . str_replace("\r\n", ' | ', $hdr));
T::ok('nama file berakhiran .xlsx',
    stripos($hdr, 'riwayat-') !== false && stripos($hdr, '.xlsx') !== false,
    'header: ' . str_replace("\r\n", ' | ', $hdr));
T::ok('tidak ada lagi Content-Type csv',
    stripos($hdr, 'text/csv') === false,
    'header masih csv: ' . str_replace("\r\n", ' | ', $hdr));

// Filenya harus benar-benar bisa dibaca, dengan isi yang tidak kacau.
$ekspor = Xlsx::read((string) $r['body'])[1];
T::ok('file punya header 14 kolom',
    !empty($ekspor) && count($ekspor[0]) === 14,
    'jumlah kolom: ' . (!empty($ekspor) ? count($ekspor[0]) : 0));
T::eq('kolom pertama id', 'id', (string) ($ekspor[0][0] ?? ''));
T::eq('kolom terakhir jenis_chat', 'jenis_chat', (string) ($ekspor[0][13] ?? ''));

// Setiap baris data harus punya 14 kolom juga - kalau tidak, ada nilai yang
// hilang di tengah dan Excel akan menampilkannya di kolom yang salah.
$kolomRata = true;
foreach (array_slice($ekspor, 1) as $baris) {
    if (count($baris) !== 14) {
        $kolomRata = false;
    }
}
T::ok('semua baris data punya 14 kolom', $kolomRata);

// Tanpa session harus ditolak.
$rTanpa = Http::req('GET', '/api.php/api/v1/messages/export', null);
T::ok('tanpa session ditolak', $rTanpa['code'] === 401 || $rTanpa['code'] === 403,
    'code=' . $rTanpa['code']);

// ===========================================================================
T::group('Bersihkan sisa data uji');

foreach ([$batch, $batchTanpa] as $b) {
    if ($b !== '') {
        $pdo->prepare('DELETE FROM scheduled_messages WHERE batch_code = ?')->execute([$b]);
    }
}
$pdo->prepare('DELETE FROM scheduled_messages WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM message_queue WHERE device_code = ?')->execute([$DEV]);
$pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$DEV]);

T::eq('semua jadwal uji dibersihkan', 0, $schedCount($pdo, $DEV));
T::eq('device uji dibersihkan', 0, (int) $pdo->query(
    "SELECT COUNT(*) FROM devices WHERE device_code = '" . $DEV . "'"
)->fetchColumn());

exit(T::summary());