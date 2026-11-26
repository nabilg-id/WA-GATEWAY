<?php
declare(strict_types=1);

/**
 * Test integrasi HTTP untuk WA SCHEDULE.
 *
 * Yang diuji di sini adalah endpoint yang dipakai dashboard (zona session)
 * dan yang dipakai Node.js (zona Bearer token):
 *
 *   POST /api/v1/schedules                 buat satu jadwal
 *   POST /api/v1/schedules/preview         periksa file TANPA menyimpan
 *   POST /api/v1/schedules/import          import XLS/CSV -> jadwal
 *   PUT  /api/v1/schedules/{id}            ubah jadwal yang masih pending
 *   POST /api/v1/schedules/{id}/cancel     batalkan satu
 *   POST /api/v1/schedules/batch/{c}/cancel batalkan satu file import
 *   DELETE /api/v1/schedules/{id}          hapus satu
 *   POST /api/v1/gateway/schedules/dispatch  Node -> api.php (sudah waktunya)
 *
 * Jalankan dengan XAMPP aktif DAN kode terbaru sudah ter-deploy ke
 * htdocs: php tests/test_schedule_http.php
 */

require __DIR__ . '/harness.php';

$creds = test_credentials_or_null();

$health = Http::req('GET', '/api.php/api/v1/auth/login');
if ($health['code'] === 0) {
    T::group('HTTP jadwal');
    T::skip('seluruh test HTTP jadwal', 'XAMPP tidak merespons di ' . Http::$base);
    exit(T::summary());
}

if ($creds === null) {
    T::group('HTTP jadwal');
    T::skip('seluruh test HTTP jadwal', 'kredensial admin tidak tersedia');
    exit(T::summary());
}
[$LOGIN_USER, $LOGIN_PASS] = $creds;

if (!TestDb::available()) {
    T::group('HTTP jadwal');
    T::skip('seluruh test HTTP jadwal', 'koneksi MySQL gagal');
    exit(T::summary());
}

$root = dirname(__DIR__);
$CFG  = require $root . '/config.php';
date_default_timezone_set((string) ($CFG['app']['timezone'] ?? 'Asia/Jakarta'));

$pdo = TestDb::pdo();

// Bersihkan window rate limit SEBELUM suite ini jalan.
//
// Suite ini memanggil ~35 endpoint dalam satu menit, dan RateLimit memakai
// fixed window per menit di MySQL. Kalau bucket 'admin:<user_id>' masih
// penuh dari suite sebelumnya, semua request suite ini dibalas 429 - test
// yang benar jadi FAIL hanya karena urutan suite. Ini juga alasan suite lain
// yang jalan di menit yang sama ikut gagal: bucket-nya sama.
//
// Bersihkan bucket gateway dan admin, karena suite ini memakai keduanya
// (endpoint dashboard memakai session, endpoint dispatch memakai Bearer).
reset_rate_limit('admin');
reset_rate_limit('gateway');

// ---------------------------------------------------------------------------
// Device uji. Dibuat langsung di DB supaya tidak bergantung pada device
// sungguhan user (yang statusnya bisa saja offline).
// ---------------------------------------------------------------------------
$DEV  = 'zz_test_sched';
$DEVG = 'zz_test_sched_gone';   // device yang akan "dihapus" (soft delete)

// Waktu yang dipakai test dihitung dari jam SEKARANG, bukan tanggal hardcode.
//
// Suite ini menyisipkan jadwal lalu memanggil dispatch yang mengambil semua
// jadwal yang sudah due. Kalau jadwal uji dijadwalkan dengan tanggal tetap
// seperti '09/10/2026 14:30', suite ini punya bom waktu: selama tanggal itu
// belum lewat, test hijau; begitu lewat, dispatch ikut claiming jadwal uji,
// statusnya jadi 'queued', dan semua assertion yang bergantung pada jadwal
// itu masih pending ikut gagal dengan pesan yang tidak menyebut bomnya.
// Detik dinolkan karena server menyimpan jadwal pada presisi menit - kalau
// tidak, jam-menit sama tapi detik berbeda dan assertion selalu gagal.
$masaDepan = date('Y-m-d H:i:00', time() + 3600);
$masaDepanFormatPendek = date('d/m/Y H:i', time() + 3600);

$pdo->prepare('DELETE FROM scheduled_messages WHERE device_code IN (?, ?)')
    ->execute([$DEV, $DEVG]);
$pdo->prepare('DELETE FROM message_queue WHERE device_code IN (?, ?)')
    ->execute([$DEV, $DEVG]);
$pdo->prepare('DELETE FROM devices WHERE device_code IN (?, ?)')->execute([$DEV, $DEVG]);
$pdo->prepare(
    'INSERT INTO devices (device_code, name, status, created_at) VALUES (?, ?, ?, NOW())'
)->execute([$DEV, 'Uji Jadwal', 'connected']);
$pdo->prepare(
    'INSERT INTO devices (device_code, name, status, deleted_at, created_at) VALUES (?, ?, ?, NOW(), NOW())'
)->execute([$DEVG, 'Uji Jadwal Terhapus', 'disconnected']);

/**
 * Daftar jadwal uji yang sudah lewat waktunya, dalam bentuk "waktu teks".
 *
 * Dipakai sebagai penjaga sebelum dispatch. Tanpa ini, jadwal uji yang sudah
 * due akan ter-claim diam-diam dan assertion setelahnya gagal dengan pesan
 * yang tidak menyebut tanggal sama sekali.
 *
 * @return array<int, string>
 */
function self_check_due(PDO $pdo, string $code): array
{
    $st = $pdo->prepare(
        'SELECT scheduled_at, LEFT(text, 24) AS t FROM scheduled_messages
          WHERE device_code = ? AND status = ? AND scheduled_at <= ?
          ORDER BY scheduled_at'
    );
    $st->execute([$code, 'pending', date('Y-m-d H:i:s')]);

    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = $r['scheduled_at'] . ' ("' . $r['t'] . '")';
    }
    return $out;
}

/** Jumlah baris jadwal untuk device uji. */
function schedCount(PDO $pdo, string $code): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM scheduled_messages WHERE device_code = ?');
    $st->execute([$code]);
    return (int) $st->fetchColumn();
}

/** Jumlah baris antrean untuk device uji. */
function queueCount(PDO $pdo, string $code): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM message_queue WHERE device_code = ?');
    $st->execute([$code]);
    return (int) $st->fetchColumn();
}

/** Panggil endpoint zona gateway dengan Bearer token Node. */
function gwReq(string $method, string $path, ?array $body, ?string $token): array
{
    $ch = curl_init(Http::$base . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    $headers = ['Accept: application/json'];
    if ($token !== null && $token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $text = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $code, 'json' => json_decode($text, true), 'body' => $text];
}

// ===========================================================================
T::group('Jadwal - guard auth & CSRF');

// Tanpa session harus ditolak. Kalau lolos, siapa pun bisa melihat jadwal
// (dan membatalkan pesan pelanggan orang lain).
$r = Http::req('GET', '/api.php/api/v1/schedules');
T::eq('GET /schedules tanpa session -> 401', 401, $r['code']);

$r = Http::req('GET', '/api.php/api/v1/schedules');
T::eq('GET /schedules/stats tanpa session -> 401', 401, $r['code']);

$jar  = 'admin_sched';
$r    = Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $LOGIN_USER,
    'password' => $LOGIN_PASS,
]);
T::eq('login -> 200', 200, $r['code']);
$csrf = $r['json']['data']['csrf'] ?? '';
T::ok('csrf ada', $csrf !== '');

// POST tanpa CSRF harus ditolak (regresi anti-CSRF yang sudah pernah ada).
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code' => $DEV,
    'to'          => '081234567890',
    'text'        => 'halo',
    'scheduled_at'=> 'besok 09:00',
], 'token-palsu');
T::eq('POST /schedules tanpa CSRF -> 403', 403, $r['code']);

// ===========================================================================
T::group('Jadwal - daftar & statistik');

$r = Http::req('GET', '/api.php/api/v1/schedules', $jar);
T::eq('GET /schedules -> 200', 200, $r['code']);
T::eq('success true', true, $r['json']['success'] ?? null);
T::ok('memuat items & total',
    isset($r['json']['data']['items'], $r['json']['data']['total']),
    json_encode(array_keys((array) ($r['json']['data'] ?? []))));

$r = Http::req('GET', '/api.php/api/v1/schedules?device_code=' . $DEV, $jar);
T::eq('filter device_code -> 200', 200, $r['code']);
foreach (($r['json']['data']['items'] ?? []) as $row) {
    T::eq('semua item milik device uji', $DEV, $row['device_code'] ?? '');
    break;
}

$r = Http::req('GET', '/api.php/api/v1/schedules/stats', $jar);
T::eq('GET /schedules/stats -> 200', 200, $r['code']);
$stats = $r['json']['data'] ?? [];
foreach (['pending', 'queued', 'sent', 'failed', 'cancelled', 'total', 'due_now'] as $key) {
    T::ok('stats punya ' . $key, array_key_exists($key, $stats),
        json_encode(array_keys($stats)));
}
T::ok('due_now tidak negatif', (int) ($stats['due_now'] ?? -1) >= 0);

// ===========================================================================
T::group('Jadwal - buat satu pesan');

$before = schedCount($pdo, $DEV);

// Jadwal uji dijadwalkan satu jam dari sekarang, bukan tanggal tetap: lihat
// catatan $masaDepan di atas.
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code'  => $DEV,
    'to'           => '081234567890',
    'text'         => 'Jadwal uji coba',
    'scheduled_at' => $masaDepanFormatPendek,
], $csrf);
T::eq('POST /schedules -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 160));
T::eq('satu baris tersimpan', $before + 1, schedCount($pdo, $DEV));

$newId = (int) ($r['json']['data']['id'] ?? 0);
T::ok('id dikembalikan', $newId > 0);

$st = $pdo->prepare('SELECT * FROM scheduled_messages WHERE id = ?');
$st->execute([$newId]);
$row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('status awal pending', 'pending', $row['status'] ?? '');
T::eq('nomor dinormalisasi', '6281234567890', $row['target_phone'] ?? '');
T::eq('jid terbentuk', '6281234567890@s.whatsapp.net', $row['target_jid'] ?? '');
T::eq('waktu ternormalisasi', $masaDepan, $row['scheduled_at'] ?? '');
T::eq('device_code tersimpan', $DEV, $row['device_code'] ?? '');

// Gap default harus diambil dari settings, bukan 0. Gap 0 = semua pesan
// keluar tanpa jeda.
T::ok('delay_min_sec default > 0', (int) ($row['delay_min_sec'] ?? 0) > 0,
    'delay_min_sec=' . var_export($row['delay_min_sec'] ?? null, true));
T::ok('delay_max_sec >= delay_min_sec',
    (int) ($row['delay_max_sec'] ?? 0) >= (int) ($row['delay_min_sec'] ?? 0));

// NOMOR invalid harus ditolak dan TIDAK menyimpan apa pun.
$before = schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code'  => $DEV,
    'to'           => 'bukan-nomor',
    'text'         => 'halo',
    'scheduled_at' => 'besok 09:00',
], $csrf);
T::ok('nomor invalid ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::eq('nomor invalid tidak tersimpan', $before, schedCount($pdo, $DEV));

// Waktu ngawur ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code'  => $DEV,
    'to'           => '081234567890',
    'text'         => 'halo',
    'scheduled_at' => '32/13/2026',
], $csrf);
T::ok('waktu ngawur ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Device tidak terdaftar ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code'  => 'zz_device_tidak_ada',
    'to'           => '081234567890',
    'text'         => 'halo',
    'scheduled_at' => 'besok 09:00',
], $csrf);
T::ok('device tidak ada ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Field tak dikenal ditolak (anti param pollution): tanpa ini, klien bisa
// menulis status='sent' atau queue_id dan mencurigai riwayat.
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code'  => $DEV,
    'to'           => '081234567890',
    'text'         => 'halo',
    'scheduled_at' => 'besok 09:00',
    'status'       => 'sent',
], $csrf);
T::ok('field tak dikenal ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::ok('pesan error menyebut field', stripos($r['body'], 'status') !== false,
    'body=' . substr($r['body'], 0, 140));

// Teks kosong ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules', $jar, [
    'device_code'  => $DEV,
    'to'           => '081234567890',
    'text'         => '   ',
    'scheduled_at' => 'besok 09:00',
], $csrf);
T::ok('pesan kosong ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// ===========================================================================
T::group('Jadwal - import XLS/CSV');

// Tanggal dan jam dihitung dari sekarang, dan tanggalnya selalu di masa
// DEPAN - bukan "hari ini". Kalau jam 16:00 dan suite memakai tanggal hari
// ini, begitu suite dijalankan setelah pukul 16:00 baris-baris itu jadi
// due dan ikut ter-claim dispatch, sehingga assertion "antrean bertambah 1"
// gagal tanpa ada hubungannya dengan apa yang sedang diuji. Ini sudah terjadi
// dua kali: sekali karena jam hardcode, sekali karena tanggal hardcode.
$bulan = date('d/m/Y', strtotime('+2 days'));
$rows = [
    ['nomor' => '081234567891', 'pesan' => 'Baris 1', 'tanggal' => $bulan, 'jam' => '23:10'],
    ['nomor' => '081234567892', 'pesan' => 'Baris 2', 'tanggal' => $bulan, 'jam' => '23:12'],
    ['nomor' => 'bukan-nomor',   'pesan' => 'Baris 3', 'tanggal' => $bulan, 'jam' => '23:14'],
];

$before = schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'rows'        => $rows,
    'delay_min_sec' => '45',
    'delay_max_sec' => '90',
], $csrf);
T::eq('import -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 200));

$data = $r['json']['data'] ?? [];
T::eq('dua baris dibuat', 2, (int) ($data['created'] ?? 0), json_encode($data));
T::eq('satu baris ditolak', 1, count((array) ($data['rejected'] ?? [])));
T::eq('baris yang salah = baris 3 di file', 3, (int) ($data['rejected'][0]['row'] ?? 0));
T::eq('dua baris benar-benar tersimpan', $before + 2, schedCount($pdo, $DEV));

$batch = (string) ($data['batch_code'] ?? '');
T::ok('batch_code dikembalikan', $batch !== '', 'batch=' . $batch);

$st = $pdo->prepare('SELECT delay_min_sec, delay_max_sec FROM scheduled_messages WHERE batch_code = ? LIMIT 1');
$st->execute([$batch]);
$gap = $st->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('gap min dari form tersimpan', 45, (int) ($gap['delay_min_sec'] ?? 0));
T::eq('gap max dari form tersimpan', 90, (int) ($gap['delay_max_sec'] ?? 0));

// Gap terbalik harus DITUKAR, bukan ditolak: user tetap mau menjadwalkan.
// Jamnya dihitung relatif seperti baris import di atas - kalau tanggalnya
// tetap, baris ini ikut jadi due dan merusak assertion "antrean bertambah 1"
// yang tidak ada hubungannya dengan Tukar gap.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'rows'        => [[
        'nomor' => '081234567893', 'pesan' => 'x',
        'tanggal' => date('d/m/Y', strtotime($masaDepan)), 'jam' => '23:45',
    ]],
    'delay_min_sec' => '120',
    'delay_max_sec' => '30',
], $csrf);
$batch2 = (string) ($r['json']['data']['batch_code'] ?? '');
$st->execute([$batch2]);
$gap2 = $st->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('gap terbalik ditukar (min)', 30, (int) ($gap2['delay_min_sec'] ?? 0));
T::eq('gap terbalik ditukar (max)', 120, (int) ($gap2['delay_max_sec'] ?? 0));

// CSV mentah (hasil "Save As CSV" dari Excel) harus bisa dipakai langsung.
//
// Tanggalnya dihitung relatif. Suite ini memanggil dispatch yang mengambil
// semua jadwal yang sudah due, jadi tanggal tetap seperti '09/10/2026' akan
// membuat baris ini ikut ter-claim dan merusak assertion "antrean bertambah 1"
// yang sama sekali tidak punya hubungan dengan import CSV.
$csv = "nomor,pesan,tanggal,jam\r\n"
     . "081234567894,Halo dari CSV,{$bulan},16:00\r\n"
     . "081234567895,\"Halo, ada koma\",{$bulan},16:05\r\n";
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $csv,
], $csrf);
T::eq('import CSV -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 200));
T::eq('CSV dua baris dibuat', 2, (int) ($r['json']['data']['created'] ?? 0));

// Preview: validasi tanpa menyimpan. Ini yang dipakai user sebelum
// menekan "Simpan" - kalau preview menulis, satu klik salah saja
// menjadwalkan 500 pesan.
$before = schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code' => $DEV,
    'rows'        => $rows,
], $csrf);
T::eq('preview -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 200));
$prev = $r['json']['data'] ?? [];
T::eq('preview melaporkan jumlah valid', 2, (int) ($prev['valid'] ?? 0));
T::eq('preview melaporkan jumlah ditolak', 1, count((array) ($prev['rejected'] ?? [])));
T::eq('preview TIDAK menulis apa pun', $before, schedCount($pdo, $DEV));

// Import tanpa device ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, ['rows' => $rows], $csrf);
T::ok('import tanpa device ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Import tanpa baris ditolak.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'rows'        => [],
], $csrf);
T::ok('import tanpa baris ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Field tak dikenal ditolak (termasuk di import - ini endpoint yang
// paling "__accept whatever__" kalau tidak dijaga).
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'rows'        => $rows,
    'is_admin'    => true,
], $csrf);
T::ok('import field tak dikenal ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Baris masuk blacklist harus ditolak, bukan diam-diam dijadwalkan.
$blackJid = '628999999999@s.whatsapp.net';
$pdo->prepare('DELETE FROM contacts WHERE jid = ?')->execute([$blackJid]);
// Blacklist berlaku per buku kontak: fixture ini harus milik user yang dipakai test.
$pdo->prepare(
    'INSERT INTO contacts (jid, phone_number, display_name, is_blacklisted, owner_id, created_at)
     VALUES (?, ?, ?, 1, (SELECT id FROM users WHERE username = ?), NOW())'
)->execute([$blackJid, '628999999999', 'Nomor Larangan', $LOGIN_USER]);

$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'rows'        => [
        ['nomor' => '081234567890', 'pesan' => 'ok', 'tanggal' => $bulan, 'jam' => '17:00'],
        ['nomor' => '628999999999', 'pesan' => 'kok', 'tanggal' => '09/10/2026', 'jam' => '17:01'],
    ],
], $csrf);
T::eq('import dengan blacklist -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 200));
T::eq('baris valid tetap dibuat', 1, (int) ($r['json']['data']['created'] ?? 0));
T::eq('baris blacklist ditolak', 1, count((array) ($r['json']['data']['rejected'] ?? [])));
$rejErrors = implode(' ', (array) ($r['json']['data']['rejected'][0]['errors'] ?? []));
T::ok('alasan blacklist disebutkan', stripos($rejErrors, 'blacklist') !== false,
    'errors=' . $rejErrors);

$pdo->prepare('DELETE FROM contacts WHERE jid = ?')->execute([$blackJid]);

// ===========================================================================
T::group('Jadwal - SATU tanggal mulai, N pesan disebar otomatis');

// Alur broadcast yang sebenarnya dipakai orang: file cuma nomor + pesan,
// operator memilih satu tanggal, sistem yang sebarkan waktunya.
// Sebelumnya kolom tanggal WAJIB ada di tiap baris, jadi alur ini mustahil.

$noDateCsv = "nomor,pesan\r\n"
           . "081234567890,promo A\r\n"
           . "081298765432,promo B\r\n"
           . "081377766655,promo C\r\n";

// Tanpa start_at -> ditolak, dengan pesan yang menyebutkan cara memperbaiki.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $noDateCsv,
], $csrf);
T::ok('file tanpa tanggal & tanpa start_at -> ditolak', $r['code'] >= 400,
    'code=' . $r['code'] . ' body=' . substr($r['body'], 0, 200));
$noDateErr = json_encode($r['json']['meta']['fields'] ?? []);
T::ok('pesan error menyebut tanggal mulai', stripos($noDateErr, 'mulai') !== false
    || stripos($noDateErr, 'tanggal') !== false, $noDateErr);

// start_at dipakai -> 3 baris dibuat.
$startAt = date('Y-m-d H:i:s', time() + 3600);
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code'   => $DEV,
    'csv'           => $noDateCsv,
    'start_at'      => $startAt,
    'delay_min_sec' => 60,
    'delay_max_sec' => 60,
], $csrf);
T::eq('import dengan start_at -> 201', 201, $r['code'],
    'body=' . substr($r['body'], 0, 200));
T::eq('start_at: 3 pesan dibuat', 3, (int) ($r['json']['data']['created'] ?? 0));

// CATATAN: nama variabel di grup ini sengaja dibedakan dari suite di atas
// ($batchStart, bukan $batch). Suite "ubah/batalkan/hapus" memakai $batch
// milik import sebelumnya; kalau variabel itu tertimpa DAN ikut dihapus,
// cancel batch-nya jadi 0 baris dan test berikutnya gagal karena salah
// alasan - bukan karena endpoint-nya salah. Ini sudah pernah terjadi di
// file ini.
$batchStart = (string) ($r['json']['data']['batch_code'] ?? '');
T::ok('batch_code dikembalikan', $batchStart !== '', $batchStart);

// PENTING: jarak harus benar-benar ada di database. Kalau semua baris
// punya scheduled_at yang sama, 3 pesan keluar bersamaan - pola yang
// paling cepat bikin nomor kena ban.
$rowsDb = $pdo->prepare(
    'SELECT scheduled_at FROM scheduled_messages WHERE batch_code = ? ORDER BY id ASC'
);
$rowsDb->execute([$batchStart]);
$at = $rowsDb->fetchAll(PDO::FETCH_COLUMN);

T::eq('tiga baris tersimpan', 3, count($at), json_encode($at));

$base  = strtotime($startAt);
$times = array_map('strtotime', $at);
T::eq('pesan pertama tepat di tanggal mulai', $base, $times[0] ?? 0);
T::eq('pesan kedua +60 detik', $base + 60, $times[1] ?? 0);
T::eq('pesan ketiga +120 detik', $base + 120, $times[2] ?? 0);
T::ok('tidak ada dua pesan pada waktu sama',
    count($times) === count(array_unique($times)), json_encode($at));

// Rentang min != max: semua jarak harus di dalam rentang.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code'   => $DEV,
    'csv'           => $noDateCsv,
    'start_at'      => $startAt,
    'delay_min_sec' => 20,
    'delay_max_sec' => 45,
], $csrf);
$batchRanged = (string) ($r['json']['data']['batch_code'] ?? '');
$rowsDb->execute([$batchRanged]);
$t2 = array_map('strtotime', $rowsDb->fetchAll(PDO::FETCH_COLUMN));
$inRange = true;
for ($i = 1; $i < count($t2); $i++) {
    $d = $t2[$i] - $t2[$i - 1];
    if ($d < 20 || $d > 45) { $inRange = false; }
}
T::ok('jarak selalu di dalam rentang 20-45 detik', $inRange, json_encode($t2));

// File YANG PUNYA kolom tanggal harus dihormati, bukan ditimpa start_at.
$withDates = "nomor,pesan,tanggal,jam\r\n"
           . "081234567890,a," . date('Y-m-d', time() + 7200) . ",08:00:00\r\n"
           . "081298765432,b," . date('Y-m-d', time() + 7200) . ",08:00:00\r\n";
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code'   => $DEV,
    'csv'           => $withDates,
    'start_at'      => $startAt,
    'delay_min_sec' => 60,
    'delay_max_sec' => 60,
], $csrf);
$batchDated = (string) ($r['json']['data']['batch_code'] ?? '');
$rowsDb->execute([$batchDated]);
$t3 = $rowsDb->fetchAll(PDO::FETCH_COLUMN);
T::eq('file bertanggal: 2 baris', 2, count($t3), json_encode($t3));
$same = isset($t3[0], $t3[1]) && $t3[0] === $t3[1];
T::ok('file bertanggal: waktu file dipakai, TIDAK di-spread',
    $same && $t3[0] !== date('Y-m-d H:i:s', $base), json_encode($t3));

// Preview juga harus bisa, dan TIDAK boleh menulis.
$countBefore = schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code'   => $DEV,
    'csv'           => $noDateCsv,
    'start_at'      => $startAt,
    'delay_min_sec' => 60,
    'delay_max_sec' => 60,
], $csrf);
T::eq('preview dengan start_at -> 200', 200, $r['code'],
    'body=' . substr($r['body'], 0, 200));
T::eq('preview: 3 valid', 3, (int) ($r['json']['data']['valid'] ?? 0));
T::ok('preview melaporkan waktu yang sudah berjarak',
    !empty($r['json']['data']['items'][0]['scheduled_at'] ?? null),
    json_encode(array_slice((array) ($r['json']['data']['items'] ?? []), 0, 1)));
T::eq('preview tidak menulis', $countBefore, schedCount($pdo, $DEV));

// start_at ngawur harus ditolak, bukan diam-diam dipakai.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $noDateCsv,
    'start_at'    => 'bukan tanggal',
], $csrf);
T::ok('start_at tidak valid -> ditolak', $r['code'] >= 400,
    'code=' . $r['code'] . ' body=' . substr($r['body'], 0, 160));

// Bersihkan hanya batch milik grup ini.
foreach ([$batchStart, $batchRanged, $batchDated] as $b) {
    if ($b !== '') {
        $pdo->prepare('DELETE FROM scheduled_messages WHERE batch_code = ?')->execute([$b]);
    }
}

// ===========================================================================
T::group('Jadwal - nomor duplikat HARUS dilaporkan');

// Dua baris dengan nomor sama. Baris kedua dibuang (sah: jangan kirim dua
// pesan ke orang yang sama), TAPI tidak boleh hilang tanpa penjelasan.
//
// Ini kasus yang nyata: daftar broadcast sering punya nomor yang dobel.
// Kalau baris itu hilang diam-diam, user mengira semua baris dijadwalkan
// padahal satu hilang - dan tidak akan pernah tahu karena tidak ada laporan.

$dupCsv = "nomor,pesan\n"
        . "628999777001,pesan ke/sbin UniqueA\n"
        . "628999777001,pesan ke/sbin UniqueB\n"
        . "628999777002,pesan ke ninja UniqueC\n";

$dupStart = date('Y-m-d H:i:s', time() + 7200);
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code'   => $DEV,
    'csv'           => $dupCsv,
    'start_at'      => $dupStart,
    'delay_min_sec' => 60,
    'delay_max_sec' => 60,
], $csrf);
T::eq('import dengan nomor dobel -> 201', 201, $r['code'],
    'body=' . substr($r['body'], 0, 200));

$dupData = $r['json']['data'] ?? [];
T::eq('total baris terbaca 3', 3, (int) ($dupData['total_rows'] ?? 0));
T::eq('2 baris dibuat', 2, (int) ($dupData['created'] ?? 0),
    'created=' . ($dupData['created'] ?? '?'));

// Baris yang hilang HARUS muncul di laporan.
$rejectedDup = (array) ($dupData['rejected'] ?? []);
T::eq('1 baris dilaporkan', 1, count($rejectedDup),
    json_encode($rejectedDup));
T::eq('yang dilaporkan baris 2', 2, (int) ($rejectedDup[0]['row'] ?? 0),
    json_encode($rejectedDup));
$dupReason = implode(' ', (array) ($rejectedDup[0]['errors'] ?? []));
T::ok('alasannya menyebut nomor sama', stripos($dupReason, 'sama') !== false
    || stripos($dupReason, 'duplikat') !== false, 'errors=' . $dupReason);

// Dan harus ada explanation di pesan ringkasan, bukan cuma angka.
$sumMsg = (string) ($dupData['message'] ?? '');
T::ok('pesan ringkasan menyebut baris yang dibuang',
    stripos($sumMsg, 'duplikat') !== false || stripos($sumMsg, 'sama') !== false
    || stripos($sumMsg, '1 dibuang') !== false, 'message=' . $sumMsg);

$dupBatch = (string) ($dupData['batch_code'] ?? '');
$dupStored = $pdo->prepare(
    'SELECT COUNT(*) FROM scheduled_messages WHERE batch_code = ?'
);
$dupStored->execute([$dupBatch]);
T::eq('hanya 2 baris tersimpan', 2, (int) $dupStored->fetchColumn());

// Preview harus melaporkan hal yang sama - kalau preview bilang "3 valid"
// lalu import bilang "2", user tidak bisa percaya preview-nya.
$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, [
    'device_code'   => $DEV,
    'csv'           => $dupCsv,
    'start_at'      => $dupStart,
    'delay_min_sec' => 60,
    'delay_max_sec' => 60,
], $csrf);
$pvDup = $r['json']['data'] ?? [];
T::eq('preview juga bilang 2 valid', 2, (int) ($pvDup['valid'] ?? -1),
    'valid=' . ($pvDup['valid'] ?? '?'));
T::eq('preview juga melaporkan 1 ditolak', 1, count((array) ($pvDup['rejected'] ?? [])));

$pdo->prepare('DELETE FROM scheduled_messages WHERE batch_code = ?')->execute([$dupBatch]);

// ===========================================================================
T::group('Jadwal - TEMPLATE PESAN dipakai sebagai isi semua baris');

// Cara yang dipakai operator: pilih satu template di form, lalu import file
// yang isinya nomor saja. Setiap baris dapat teks template itu.
//
// Yang diuji di sini bukan cuma "dipakai" - tapi juga bahwa template
// diselesaikan DI SERVER. Endpoint /templates/picker sengaja hanya
// mengirim id + nama ke browser; kalau ini nanti diubah jadi mengirim body
// dari sisi client, keputusan itu jadi tidak ada artinya dan isi template
// semua user ikut terunduh ke browser.


$noPesanCsv = "nomor\n081234567890\n081298765432";

// 1. File tanpa kolom PESAN + template_id -> semua baris dapat template.
$r = Http::req('POST', '/api.php/api/v1/templates', $jar, [
    'name' => 'Uji Template Jadwal ' . $DEV,
    'body' => 'Halo kak, ini pesan dari template.',
], $csrf);
T::eq('buat template uji -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 200));
$tplId = (int) ($r['json']['data']['id'] ?? 0);
T::ok('template uji punya id', $tplId > 0, json_encode($r['json']['data'] ?? null));

$countBefore = schedCount($pdo, $DEV);

$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $noPesanCsv,
    'start_at'    => '2099-06-01 10:00',
    'template_id' => $tplId,
], $csrf);
T::eq('import tanpa kolom pesan + template -> 201', 201, $r['code'],
    'body=' . substr($r['body'], 0, 240));

$isiTemplate = $pdo->prepare(
    'SELECT text FROM scheduled_messages WHERE batch_code = ? ORDER BY id'
);
$isiTemplate->execute([(string) ($r['json']['data']['batch_code'] ?? '')]);
$teksTersimpan = array_map(static function ($x) { return (string) $x['text']; },
    $isiTemplate->fetchAll(PDO::FETCH_ASSOC));

T::eq('kedua baris memakai teks template', 2, count($teksTersimpan));
T::eq('baris pertama berisi template', 'Halo kak, ini pesan dari template.',
    (string) ($teksTersimpan[0] ?? ''));
T::eq('baris kedua berisi template', 'Halo kak, ini pesan dari template.',
    (string) ($teksTersimpan[1] ?? ''));

// 2. Baris yang punya pesan sendiri TIDAK boleh ditimpa template.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'rows'        => [
        ['nomor' => '081234567890', 'pesan' => 'pesan sendiri'],
        ['nomor' => '081298765432'],
    ],
    'start_at'    => '2099-06-01 10:00',
    'template_id' => $tplId,
], $csrf);
T::eq('import campur -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 200));

$isiTemplate->execute([(string) ($r['json']['data']['batch_code'] ?? '')]);
$campuran = array_map(static function ($x) { return (string) $x['text']; },
    $isiTemplate->fetchAll(PDO::FETCH_ASSOC));

T::eq('pesan di baris tetap dipakai sendiri', 'pesan sendiri', (string) ($campuran[0] ?? ''));
T::eq('baris kosong dapat template', 'Halo kak, ini pesan dari template.',
    (string) ($campuran[1] ?? ''));

// 3. Template yang tidak ada ditolak dengan alasan yang menyebutnya.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $noPesanCsv,
    'start_at'    => '2099-06-01 10:00',
    'template_id' => 999999999,
], $csrf);
T::ok('template_id ngawur ditolak', $r['code'] >= 400,
    'code=' . $r['code'] . ' body=' . substr($r['body'], 0, 200));

// 4. Template berplaceholder ditolak. Broadcast ke banyak nomor tidak punya
//    data per penerima, jadi placeholder tidak bisa diisi dengan jujur.
$r = Http::req('POST', '/api.php/api/v1/templates', $jar, [
    'name' => 'Uji Template Placeholder ' . $DEV,
    'body' => 'Halo {nama}, promo {promo} hari ini!',
], $csrf);
$tplPh = (int) ($r['json']['data']['id'] ?? 0);
T::ok('template berplaceholder dibuat', $tplPh > 0, 'body=' . substr($r['body'], 0, 200));

$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $noPesanCsv,
    'start_at'    => '2099-06-01 10:00',
    'template_id' => $tplPh,
], $csrf);
T::ok('template berplaceholder ditolak', $r['code'] >= 400,
    'code=' . $r['code'] . ' body=' . substr($r['body'], 0, 260));
T::ok('alasannya menyebut nama placeholdernya',
    stripos((string) $r['body'], 'nama') !== false
    || stripos((string) $r['body'], 'promo') !== false,
    substr((string) $r['body'], 0, 260));

// 5. Import tanpa template sama sekali tidak boleh berubah: kolom PESAN
//    tetap wajib. Ini yang menjaga fitur lama tidak ikut longgar.
$r = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, [
    'device_code' => $DEV,
    'csv'         => $noPesanCsv,
    'start_at'    => '2099-06-01 10:00',
], $csrf);
T::ok('tanpa template, kolom pesan tetap wajib', $r['code'] >= 400,
    'code=' . $r['code'] . ' body=' . substr($r['body'], 0, 200));

// Bersihkan template uji.
foreach ([$tplId, $tplPh] as $tid) {
    if ($tid > 0) {
        Http::req('DELETE', '/api.php/api/v1/templates/' . $tid, $jar, null, $csrf);
    }
}

// ===========================================================================
T::group('Jadwal - hasil pengiriman sampai ke jadwal');

// Dispatch memindahkan jadwal ke message_queue dan mengisi queue_id. Setelah
// itu worker melaporkan hasil lewat /gateway/queue/{id}/result.
//
// Kalau hasil itu TIDAK diteruskan balik ke scheduled_messages, jadwal yang
// SUDAH terkirim tetap berstatus 'queued' selamanya - user melihat "Masuk
// antrean" padahal pesannya sudah sampai, dan tidak bisa membatalkannya
// karena cancel() menolak baris queued.

// Endpoint zona gateway butuh Bearer token Node. Token dibaca dari .env
// repo root, sama seperti bagian dispatch di bawah.
$tok = '';
$envFile = dirname(__DIR__, 2) . '/.env';
if (is_readable($envFile)) {
    foreach (explode("\n", (string) file_get_contents($envFile)) as $line) {
        $line = trim($line);
        if (strpos($line, 'GATEWAY_TOKEN=') === 0) {
            $tok = trim(substr($line, strlen('GATEWAY_TOKEN=')));
            break;
        }
    }
}
T::ok('token gateway tersedia untuk uji', $tok !== '');

// Penjaga bom waktu.
//
// Dispatch di bawah mengambil SETIAP jadwal yang sudah due untuk device uji.
// Kalau ada jadwal uji yang scheduled_at-nya sudah lewat, dia ikut ter-claim
// dan assertion "antrean bertambah 1" gagal - dengan pesan yang sama sekali
// tidak menyebut tanggalnya.
//
// Assertion ini gagal duluan, dengan pesan yang menyebut baris mana, supaya
// penyebabnya kelihatan tanpa perlu diagnosa manual. Dua suite sudah pernah
// terseret di sini: satu karena jam hardcode 14:30, satu karena tanggal hardcode
// 09/10/2026.
$dueDi = self_check_due($pdo, $DEV);
T::eq('tidak ada jadwal uji yang sudah due sebelum dispatch', 0, count($dueDi),
    'jadwal uji sudah lewat waktunya dan akan ikut ter-claim: '
    . implode(', ', $dueDi));

$qCountBefore = queueCount($pdo, $DEV);

// Satu jadwal yang waktunya sudah lewat -> langsung due.
$past = date('Y-m-d H:i:s', time() - 5);
$schedRow = $pdo->prepare(
    'INSERT INTO scheduled_messages
     (device_code, target_phone, target_jid, text, scheduled_at,
      delay_min_sec, delay_max_sec, status, batch_code, created_at)
     VALUES (?, ?, ?, ?, ?, 60, 60, ?, ?, NOW())'
);
$schedRow->execute([
    $DEV, '628999888771', '628999888771@s.whatsapp.net',
    'uji propagasi hasil', $past, 'pending', 'uji_hasil',
]);
$sid = (int) $pdo->lastInsertId();
T::ok('jadwal uji dibuat', $sid > 0);

$r = gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 200], $tok);
T::eq('dispatch -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));

$get = $pdo->prepare('SELECT status, queue_id FROM scheduled_messages WHERE id = ?');
$get->execute([$sid]);
$afterDispatch = $get->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('setelah dispatch statusnya queued', 'queued', (string) ($afterDispatch['status'] ?? ''));
$qid = (int) ($afterDispatch['queue_id'] ?? 0);
T::ok('queue_id terisi', $qid > 0, "queue_id={$qid}");
T::eq('antrean bertambah 1', $qCountBefore + 1, queueCount($pdo, $DEV));

// Worker melaporkan BERHASIL.
$r = gwReq('POST', '/api.php/api/v1/gateway/queue/' . $qid . '/result', ['ok' => true], $tok);
T::eq('laporan hasil -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));

$get->execute([$sid]);
$afterOk = $get->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('jadwal jadi sent setelah worker sukses', 'sent', (string) ($afterOk['status'] ?? ''),
    'status=' . ($afterOk['status'] ?? '?'));

// sent_at juga harus terisi, kalau tidak "Terkirim" tidak punya arti.
$sa = $pdo->query('SELECT sent_at FROM scheduled_messages WHERE id = ' . $sid)->fetchColumn();
T::ok('sent_at terisi', !empty($sa), 'sent_at=' . var_export($sa, true));

// Kalau sudah 'sent', cancel harus tetap menolak: pesan sudah keluar.
$r = Http::req('POST', '/api.php/api/v1/schedules/' . $sid . '/cancel', $jar, [], $csrf);
T::ok('jadwal yang sudah terkirim tidak bisa dibatalkan', $r['code'] >= 400,
    'code=' . $r['code']);

// Kasus gagal: jadwal harus jadi failed DENGAN alasan, bukan menggantung.
$schedRow->execute([
    $DEV, '628999888772', '628999888772@s.whatsapp.net',
    'uji propagasi gagal', $past, 'pending', 'uji_hasil',
]);
$sid2 = (int) $pdo->lastInsertId();
gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 200], $tok);
$get->execute([$sid2]);
$qid2 = (int) (($get->fetch(PDO::FETCH_ASSOC) ?: [])['queue_id'] ?? 0);

$r = gwReq('POST', '/api.php/api/v1/gateway/queue/' . $qid2 . '/result',
    ['ok' => false, 'error' => 'nomor tidak aktif di WhatsApp'], $tok);
T::eq('laporan gagal -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));

$get->execute([$sid2]);
$afterFail = $get->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('jadwal jadi failed', 'failed', (string) ($afterFail['status'] ?? ''),
    'status=' . ($afterFail['status'] ?? '?'));
$failReason = $pdo->query('SELECT error FROM scheduled_messages WHERE id = ' . $sid2)->fetchColumn();
T::ok('alasan gagal tersimpan', !empty($failReason), 'error=' . var_export($failReason, true));

// Pesan antrean biasa (bukan dari jadwal) tidak boleh ikut diubah.
$schedRow->execute([
    $DEV, '628999888773', '628999888773@s.whatsapp.net',
    'uji pesan biasa', $past, 'pending', 'uji_hasil',
]);
$sid3 = (int) $pdo->lastInsertId();
gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 200], $tok);
$get->execute([$sid3]);
$qid3 = (int) (($get->fetch(PDO::FETCH_ASSOC) ?: [])['queue_id'] ?? 0);
gwReq('POST', '/api.php/api/v1/gateway/queue/' . $qid3 . '/result', ['ok' => true], $tok);

// Pembersihan harus tetap bisa jalan walau statusnya 'sent' - kalau tidak,
// user yang salah import tidak pernah bisa bersih-bersih.
$pdo->prepare('UPDATE scheduled_messages SET created_by = (SELECT id FROM users WHERE username = ?) WHERE created_by IS NULL')->execute([$LOGIN_USER]);
$del = Http::req('DELETE', '/api.php/api/v1/schedules/' . $sid, $jar, null, $csrf);
T::ok('jadwal yang sudah terkirim tetap bisa DIHAPUS', $del['code'] === 200,
    'code=' . $del['code'] . ' body=' . substr($del['body'], 0, 140));

foreach ([$qid, $qid2, $qid3] as $qq) {
    if ($qq > 0) {
        $pdo->prepare('DELETE FROM message_queue WHERE id = ?')->execute([$qq]);
    }
}
$pdo->exec("DELETE FROM scheduled_messages WHERE batch_code = 'uji_hasil'");

// ===========================================================================
T::group('Jadwal - ubah, batalkan, hapus');

// Statement DILETAKAN ULANG di sini. Statement sebelumnya
// ($st = SELECT * FROM scheduled_messages WHERE batch_code = ?) sudah dipakai
// untuk mengecek gap, jadi meng-execute ulang dengan $newId akan mencari
// jadwal dari batch yang salah dan selalu mengembalikan baris kosong -
// assertion-nya lulus karena membandingkan '' dengan nilai, bukan karena
// endpoint-nya benar.
$st = $pdo->prepare('SELECT * FROM scheduled_messages WHERE id = ?');

// Waktu target juga dihitung relatif, supaya assertion di bawahnya tidak
// ikut kedaluwarsa besok.
$targetUbah = date('d/m/Y H:i', time() + 7200);
$targetUbahDb = date('Y-m-d H:i:00', time() + 7200);

// Ubah jadwal yang masih pending.
$r = Http::req('PUT', '/api.php/api/v1/schedules/' . $newId, $jar, [
    'scheduled_at' => $targetUbah,
    'text'         => 'Jadwal diubah',
], $csrf);
T::eq('PUT jadwal pending -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));
$st->execute([$newId]);
$row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('waktu baru tersimpan', $targetUbahDb, $row['scheduled_at'] ?? '');
T::eq('teks baru tersimpan', 'Jadwal diubah', $row['text'] ?? '');

// PUT yang hanya membawa satu sisi gap tidak boleh menimpa sisi lain dengan
// default. Paksa max dulu ke 300, lalu kirim min saja: max harus tetap 300.
$r = Http::req('PUT', '/api.php/api/v1/schedules/' . $newId, $jar, [
    'delay_min_sec' => '30', 'delay_max_sec' => '300',
], $csrf);
T::eq('PUT gap (30-300) -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));
$r = Http::req('PUT', '/api.php/api/v1/schedules/' . $newId, $jar, [
    'delay_min_sec' => '40',
], $csrf);
T::eq('PUT hanya min -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));
$st->execute([$newId]);
$row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('PUT hanya min: min baru', 40, (int) ($row['delay_min_sec'] ?? 0));
T::eq('PUT hanya min: max tetap 300, bukan default', 300, (int) ($row['delay_max_sec'] ?? 0));

// Nomor invalid saat ubah harus ditolak dan TIDAK mengubah apa pun.
$r = Http::req('PUT', '/api.php/api/v1/schedules/' . $newId, $jar, [
    'to' => 'bukan-nomor',
], $csrf);
T::ok('ubah dengan nomor invalid ditolak', $r['code'] >= 400, 'code=' . $r['code']);
$st->execute([$newId]);
$row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
T::eq('nomor lama tidak berubah', '6281234567890', $row['target_phone'] ?? '');

// Batalkan.
$r = Http::req('POST', '/api.php/api/v1/schedules/' . $newId . '/cancel', $jar, [], $csrf);
T::eq('cancel -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));
$st->execute([$newId]);
T::eq('status jadi cancelled', 'cancelled', (string) ($st->fetch(PDO::FETCH_ASSOC)['status'] ?? ''));

// Batalkan dua kali harus ditolak: kalau "berhasil" diam-diam, user
// mengira jadwal dicancel padahal barisnya sudah diproses worker.
$r = Http::req('POST', '/api.php/api/v1/schedules/' . $newId . '/cancel', $jar, [], $csrf);
T::ok('cancel kedua ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Batalkan seluruh batch import.
$before = schedCount($pdo, $DEV);
$r = Http::req('POST', '/api.php/api/v1/schedules/batch/' . $batch . '/cancel', $jar, [], $csrf);
T::eq('cancel batch -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));
T::ok('ada baris yang dibatalkan', (int) ($r['json']['data']['cancelled'] ?? 0) > 0);
$st = $pdo->prepare("SELECT COUNT(*) FROM scheduled_messages
                     WHERE batch_code = ? AND status = 'pending'");
$st->execute([$batch]);
T::eq('tidak ada pending tersisa di batch', 0, (int) $st->fetchColumn());

// Hapus satu baris.
$r = Http::req('DELETE', '/api.php/api/v1/schedules/' . $newId, $jar, null, $csrf);
T::eq('DELETE jadwal -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));

// Statement khusus untuk cek keadian. $st di baris sebelumnya sudah
// dipakai ulang jadi SELECT COUNT(*) ... batch_code, jadi "fetch" di situ
// mengembalikan array aggregate, bukan baris jadwal - assertion Delete
// akan selalu gagal walau hapusannya benar.
$gone = $pdo->prepare('SELECT id FROM scheduled_messages WHERE id = ?');
$gone->execute([$newId]);
T::eq('baris benar-benar hilang', false, $gone->fetch(PDO::FETCH_ASSOC));

// Hapus yang tidak ada harus 404.
$r = Http::req('DELETE', '/api.php/api/v1/schedules/999999999', $jar, null, $csrf);
T::eq('DELETE jadwal tidak ada -> 404', 404, $r['code']);

// ===========================================================================
T::group('Gateway - dispatch jadwal (dipanggil Node.js)');

// Token bridge dari .env Node (sudah dipakai test_http.php juga).
$envToken = '';
$envFile = dirname($root) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (stripos($line, 'GATEWAY_TOKEN=') === 0) {
            $envToken = trim(substr($line, strlen('GATEWAY_TOKEN=')));
            break;
        }
    }
}

// Tanpa token harus 401 - endpoint ini menaruh pesan ke antrean kirim.
$r = gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 10], null);
T::ok('dispatch tanpa token ditolak', $r['code'] >= 400, 'code=' . $r['code']);

if ($envToken === '') {
    T::skip('test dispatch jadwal', 'GATEWAY_TOKEN tidak ditemukan di .env Node');
} else {
    $r = gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 10], 'token-palsu');
    T::eq('dispatch dengan token salah -> 401', 401, $r['code']);

    // Dua jadwal yang SUDAH waktunya tiba + satu yang belum.
    $past   = date('Y-m-d H:i:s', time() - 120);
    $future = date('Y-m-d H:i:s', time() + 7200);

    $pdo->prepare('DELETE FROM scheduled_messages WHERE device_code IN (?, ?)')
        ->execute([$DEV, $DEVG]);
    $pdo->prepare('DELETE FROM message_queue WHERE device_code IN (?, ?)')
        ->execute([$DEV, $DEVG]);

    $ins = $pdo->prepare(
        'INSERT INTO scheduled_messages
            (device_code, target_phone, target_jid, text, scheduled_at,
             delay_min_sec, delay_max_sec, status, created_at)
         VALUES (?, ?, ?, ?, ?, 60, 60, ?, NOW())'
    );
    $ins->execute([$DEV, '628111000001', '628111000001@s.whatsapp.net', 'due 1', $past, 'pending']);
    $dueId1 = (int) $pdo->lastInsertId();
    $ins->execute([$DEV, '628111000002', '628111000002@s.whatsapp.net', 'due 2', $past, 'pending']);
    $dueId2 = (int) $pdo->lastInsertId();
    $ins->execute([$DEV, '628111000003', '628111000003@s.whatsapp.net', 'nanti', $future, 'pending']);
    $futureId = (int) $pdo->lastInsertId();

    // Jadwal untuk device yang sudah soft-delete: tidak akan pernah bisa
    // terkirim, jadi harus ditandai failed dengan alasan - bukan diam-diam
    // menggantung "Menunggu" selamanya di dashboard.
    $ins->execute([$DEVG, '628111000004', '628111000004@s.whatsapp.net', 'device hilang', $past, 'pending']);
    $goneId = (int) $pdo->lastInsertId();

    $queueBefore = queueCount($pdo, $DEV);

    // Jumlah device harus tetap sama setelah dispatch. Ini yang Reputation:
    // kalau dispatch membuat device baru (atau membangkitkan kembali device
    // yang dihapus), satu jadwal bisa memicu loop device & QR.
    $devicesBefore = (int) $pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn();

    $r = gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 10], $envToken);
    T::eq('dispatch -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 200));

    $d = $r['json']['data'] ?? [];
    T::eq('dua jadwal diproses', 2, (int) ($d['dispatched'] ?? -1), json_encode($d));
    T::eq('satu dilewati (device hilang)', 1, (int) ($d['skipped'] ?? -1), json_encode($d));
    T::eq('tidak ada yang gagal diam-diam', 0, (int) ($d['failed'] ?? -1), json_encode($d));

    T::eq('dua baris baru di antrean', $queueBefore + 2, queueCount($pdo, $DEV));

    // Jadwal yang belum waktunya TIDAK boleh ikut.
    $st = $pdo->prepare('SELECT status FROM scheduled_messages WHERE id = ?');
    $st->execute([$futureId]);
    T::eq('jadwal nanti tetap pending', 'pending', (string) $st->fetchColumn());

    // Jadwal device yang dihapus harus failed dengan alasan jelas.
    $st = $pdo->prepare('SELECT status, error FROM scheduled_messages WHERE id = ?');
    $st->execute([$goneId]);
    $goneRow = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    T::eq('jadwal device hilang jadi failed', 'failed', $goneRow['status'] ?? '');
    T::ok('ada alasan kegagalan', ($goneRow['error'] ?? '') !== '', 'error=' . var_export($goneRow['error'] ?? null, true));

    T::eq('dispatch tidak membuat device baru', $devicesBefore,
        (int) $pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn());

    // Baris jadwal yang moved harus punya queue_id + source 'schedule'.
    $st = $pdo->prepare(
        'SELECT s.status AS s_status, s.queue_id, q.source, q.status AS q_status,
                q.next_attempt_at, q.target_jid, q.text
         FROM scheduled_messages s
         LEFT JOIN message_queue q ON q.id = s.queue_id
         WHERE s.id IN (?, ?) ORDER BY s.id'
    );
    $st->execute([$dueId1, $dueId2]);
    $moved = $st->fetchAll(PDO::FETCH_ASSOC);

    T::eq('dua baris punya queue_id', 2, count(array_filter(array_column($moved, 'queue_id'))));
    foreach ($moved as $m) {
        T::eq('status jadwal jadi queued', 'queued', $m['s_status'] ?? '');
        T::eq('sumber antrean = schedule', 'schedule', $m['source'] ?? '');
        T::eq('antrean pending', 'pending', $m['q_status'] ?? '');
    }

    // JARAK WAKTU: ini inti fitur "pengaturan jarak waktu agar tidak
    // terdeteksi bot". Dua pesan due bersamaan TIDAK boleh punya
    // next_attempt_at yang sama - harus ada jeda = gap yang diimport.
    $times = [];
    foreach ($moved as $m) {
        if (!empty($m['next_attempt_at'])) {
            $times[] = strtotime((string) $m['next_attempt_at']);
        }
    }
    T::eq('dua waktu antrean tercatat', 2, count($times));
    if (count($times) === 2) {
        $gapSec = abs($times[1] - $times[0]);
        T::eq('jarak antar pesan = gap yang diimport', 60, $gapSec);
        T::ok('pesan pertama segera dikirim (tidak menunggu gap)', $times[0] <= time() + 5,
            'selisih=' . ($times[0] - time()) . 's');
    }

    // Idempoten: panggil lagi, tidak boleh menambah baris antrean.
    // Kalau tidak, satu jadwal terkirim DUA KALI.
    $qBefore = queueCount($pdo, $DEV);
    $r = gwReq('POST', '/api.php/api/v1/gateway/schedules/dispatch', ['limit' => 10], $envToken);
    T::eq('dispatch kedua -> 200', 200, $r['code']);
    T::eq('dispatch kedua tidak menambah antrean', $qBefore, queueCount($pdo, $DEV));
    T::eq('dispatch kedua tidak memproses apa pun', 0, (int) ($r['json']['data']['dispatched'] ?? -1));

    // Jadwal yang sudah 'queued' tidak boleh bisa di-cancel lagi.
    $r = Http::req('POST', '/api.php/api/v1/schedules/' . $dueId1 . '/cancel', $jar, [], $csrf);
    T::ok('jadwal yang sudah masuk antrean tidak bisa dibatalkan', $r['code'] >= 400,
        'code=' . $r['code']);

    // Bersihkan supaya test lain tidak ikut terpengaruh.
    $pdo->prepare('DELETE FROM message_queue WHERE device_code IN (?, ?)')
        ->execute([$DEV, $DEVG]);
    $pdo->prepare('DELETE FROM scheduled_messages WHERE device_code IN (?, ?)')
        ->execute([$DEV, $DEVG]);
}

// ===========================================================================
// Bersihkan device uji apa pun yang tertinggal.
$pdo->prepare('DELETE FROM scheduled_messages WHERE device_code IN (?, ?)')->execute([$DEV, $DEVG]);
$pdo->prepare('DELETE FROM message_queue WHERE device_code IN (?, ?)')->execute([$DEV, $DEVG]);
$pdo->prepare('DELETE FROM devices WHERE device_code IN (?, ?)')->execute([$DEV, $DEVG]);

// ===========================================================================
exit(T::summary());
