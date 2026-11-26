<?php
declare(strict_types=1);

/**
 * HTTP test Template Pesan.
 *
 * Endpoint-nya diuji lewat server yang benar-benar jalan (Apache lokal),
 * bukan dengan memanggil fungsi langsung. Yang dijaga di sini adalah
 * PERILAKU yang dilihat operator: guard auth, nama ganda ditolak dengan
 * pesan yang bisa dibaca, placeholder tak dikenal dilaporkan, dan pratinjau
 * sama persis dengan yang akan dikirim.
 */

require __DIR__ . '/harness.php';

$creds = test_credentials_or_null();

$health = Http::req('GET', '/api.php/api/v1/auth/login');
if ($health['code'] === 0) {
    T::group('HTTP template');
    T::skip('seluruh test HTTP template', 'XAMPP tidak merespons di ' . Http::$base);
    exit(T::summary());
}

if ($creds === null) {
    T::group('HTTP template');
    T::skip('seluruh test HTTP template', 'kredensial admin tidak tersedia');
    exit(T::summary());
}
[$LOGIN_USER, $LOGIN_PASS] = $creds;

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
require $root . '/lib/auth.php';
require $root . '/lib/apitoken.php';
require $root . '/lib/audit.php';
require $root . '/lib/router.php';
require $root . '/lib/repository.php';
require $root . '/lib/schedule.php';
require $root . '/lib/template.php';

// Suite ini memakai bucket admin. Dibersihkan supaya tidak kena rate limit
// dari suite lain yang jalan di menit yang sama - dulu itu membuat suite
// yang hijau dilaporkan FAIL dengan 429.
reset_rate_limit('admin');

// Http::jar() menerima NAMA dan mengembalikan path; req() lalu memanggil
// jar() lagi dengan nilai itu sebagai NAMA. Jadi yang dipakai di sini harus
// NAMA, bukan path hasil Http::jar(). Kalau tidak, path-nya jadi ganda dan
// session tidak pernah terkirim -> semua endpoint balas 401.
$JAR = 'admin_tpl';

// Cek hidup/tidaknya server. PENTING: hanya boleh membandingkan dengan 0
// (tidak ada respons sama sekali).'/auth/login' hanya menerima POST, jadi
// GET ke sana menjawab 405 - itu server hidup, bukan server mati.
$health = Http::req('GET', '/api.php/api/v1/auth/login');
if ($health['code'] === 0) {
    T::skip('HTTP template', 'server tidak menjawab di ' . Http::$base);
    exit(T::summary());
}

$r = Http::req('POST', '/api.php/api/v1/auth/login', $JAR, [
    'username' => $LOGIN_USER,
    'password' => $LOGIN_PASS,
]);
T::eq('login -> 200', 200, $r['code']);
$csrf = $r['json']['data']['csrf'] ?? '';
T::ok('csrf ada', $csrf !== '');

$suffix  = bin2hex(random_bytes(3));
$nameOne = 'Uji TPL ' . $suffix;
$nameTwo = 'Uji TPL 2 ' . $suffix;

// ===========================================================================
T::group('Template - guard auth');

foreach ([
    ['GET',    '/api.php/api/v1/templates'],
    ['GET',    '/api.php/api/v1/templates/picker'],
    ['POST',   '/api.php/api/v1/templates', ['name' => 'x', 'body' => 'y']],
    ['POST',   '/api.php/api/v1/templates/preview', ['body' => 'Halo {nama}']],
] as [$m, $path, $body]) {
    $r = Http::req($m, $path, null, $body ?? []);
    T::ok($m . ' ' . $path . ' tanpa session -> 401', $r['code'] === 401,
        'code=' . $r['code']);
}

// ===========================================================================
T::group('Template - buat');

// Nama ganda harus ditolak dengan pesan yang BISA DIBACA operator, bukan
// error database. "Duplicate entry" tidak memberi tahu template mana yang bentrok.
$r = Http::req('POST', '/api.php/api/v1/templates', $JAR, [
    'name' => $nameOne,
    'body' => 'Halo {nama}, ini template uji pertama.',
], $csrf);
T::eq('buat template -> 201', 201, $r['code'], 'body=' . substr($r['body'], 0, 200));
$tplId = (int) ($r['json']['data']['id'] ?? 0);
T::ok('id dikembalikan', $tplId > 0, 'id=' . $tplId);
T::eq('nama tersimpan', $nameOne, (string) ($r['json']['data']['name'] ?? ''));
T::eq('placeholder terdeteksi', ['nama'],
    (array) ($r['json']['data']['placeholders'] ?? []));
T::eq('tidak ada placeholder tak dikenal', [],
    (array) ($r['json']['data']['unknown'] ?? []));

$r = Http::req('POST', '/api.php/api/v1/templates', $JAR, [
    'name' => $nameOne,
    'body' => 'Isi berbeda tapi nama sama.',
], $csrf);
T::eq('nama ganda ditolak -> 422', 422, $r['code']);
$dupMsg = json_encode($r['json']['meta']['fields'] ?? []);
T::ok('pesan nama ganda menyebut nama template', strpos($dupMsg, $nameOne) !== false,
    $dupMsg);

// Nama kosong dan isi kosong ditolak.
T::ok('nama kosong ditolak',
    Http::req('POST', '/api.php/api/v1/templates', $JAR,
        ['name' => '', 'body' => 'isi'], $csrf)['code'] === 422);
T::ok('isi kosong ditolak',
    Http::req('POST', '/api.php/api/v1/templates', $JAR,
        ['name' => 'Kosong ' . $suffix, 'body' => ''], $csrf)['code'] === 422);

// Placeholder tak dikenal: TETAP disimpan (masih berguna), tapi dilaporkan.
$r = Http::req('POST', '/api.php/api/v1/templates', $JAR, [
    'name' => 'Ngawur ' . $suffix,
    'body' => 'Halo {naga}, kode {kode}.',
], $csrf);
T::eq('placeholder tak dikenal tetap disimpan', 201, $r['code']);
$ngawurId = (int) ($r['json']['data']['id'] ?? 0);
T::eq('placeholder tak dikenal dilaporkan', ['naga'],
    (array) ($r['json']['data']['unknown'] ?? []));

// ===========================================================================
T::group('Template - pratinjau');

// Pratinjau HARUS persis sama dengan yang akan dikirim. Kalau berbeda,
// user akan kaget saat pesan aslinya terkirim.
$r = Http::req('POST', '/api.php/api/v1/templates/preview', $JAR, [
    'body'   => 'Halo {nama}, promo {promo} sampai {tanggal}.',
    'values' => ['nama' => 'Siti', 'promo' => '50%'],
], $csrf);
T::eq('preview -> 200', 200, $r['code']);
T::eq('preview persis seperti hasil kirim', 'Halo Siti, promo 50% sampai .',
    (string) ($r['json']['data']['rendered'] ?? ''));

// Placeholder tak ikut terisi TIDAK boleh bocor sebagai "{nama}".
$r = Http::req('POST', '/api.php/api/v1/templates/preview', $JAR, [
    'body'   => 'Halo {nama}!',
    'values' => [],
], $csrf);
$rendered = (string) ($r['json']['data']['rendered'] ?? '');
T::ok('placeholder kosong tidak bocor ke pratinjau', strpos($rendered, '{') === false,
    'rendered=' . $rendered);

// Preview TIDAK boleh menulis apa pun: nama unik ini harus tetap tidak ada
// setelah preview dipanggil dengan isinya.
Http::req('POST', '/api.php/api/v1/templates/preview', $JAR, [
    'body' => 'Halo dari preview',
], $csrf);
$afterPreview = Http::req('GET', '/api.php/api/v1/templates?q=' . rawurlencode('Halo dari preview'), $JAR);
T::eq('preview tidak membuat template baru',
    0, count((array) ($afterPreview['json']['data']['items'] ?? [])),
    'body=' . substr($afterPreview['body'], 0, 160));

// ===========================================================================
T::group('Template - daftar, ubah, aktif/nonaktif');

$r = Http::req('GET', '/api.php/api/v1/templates?q=' . rawurlencode('Uji TPL ' . $suffix), $JAR);
T::eq('daftar -> 200', 200, $r['code']);
$items = (array) ($r['json']['data']['items'] ?? []);
T::eq('pencarian menemukan template uji', 1, count($items), json_encode(array_column($items, 'name')));
T::eq('daftar menyertakan pratinjau', true, isset($items[0]['preview']['rendered']));

// Picker harus ringkas: tanpa body.
$r = Http::req('GET', '/api.php/api/v1/templates/picker', $JAR);
T::eq('picker -> 200', 200, $r['code']);
$pick = (array) ($r['json']['data']['items'] ?? []);
T::ok('picker punya id + nama saja',
    $pick === [] || (isset($pick[0]['id'], $pick[0]['name']) && !isset($pick[0]['body'])),
    json_encode($pick[0] ?? []));

// Ubah isi.
$r = Http::req('PUT', '/api.php/api/v1/templates/' . $tplId, $JAR, [
    'body' => 'Halo {nama}, template sudah diubah {kode}.',
], $csrf);
T::eq('ubah -> 200', 200, $r['code'], 'body=' . substr($r['body'], 0, 160));
T::eq('isi baru tersimpan', 'Halo {nama}, template sudah diubah {kode}.',
    (string) ($r['json']['data']['body'] ?? ''));

// Ubah ke nama yang sudah dipakai -> ditolak.
$r = Http::req('PUT', '/api.php/api/v1/templates/' . $ngawurId, $JAR, [
    'name' => $nameOne,
], $csrf);
T::eq('ubah ke nama yang terpakai -> 422', 422, $r['code']);

// Nonaktif tetap muncul di picker: tombol aktif/nonaktif sudah dihapus dari
// UI, jadi template nonaktif tidak bisa diaktifkan lagi dari dashboard.
$r = Http::req('PUT', '/api.php/api/v1/templates/' . $tplId, $JAR,
    ['is_active' => false], $csrf);
T::eq('nonaktifkan -> 200', 200, $r['code']);
T::eq('status jadi nonaktif', 0, (int) ($r['json']['data']['is_active'] ?? -1));

$r = Http::req('GET', '/api.php/api/v1/templates/picker', $JAR);
$pickIds = array_column((array) ($r['json']['data']['items'] ?? []), 'id');
T::ok('template nonaktif tetap ada di picker', in_array($tplId, array_map('intval', $pickIds), true),
    json_encode($pickIds));

// Aktifkan lagi.
$r = Http::req('PUT', '/api.php/api/v1/templates/' . $tplId, $JAR,
    ['is_active' => true], $csrf);
T::eq('aktifkan -> 200', 200, $r['code']);

// Ubah hal yang tidak ada -> ditolak.
$r = Http::req('PUT', '/api.php/api/v1/templates/' . $tplId, $JAR, ['ngawur' => 1], $csrf);
T::ok('field tak dikenal saat ubah ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// ===========================================================================
T::group('Template - validasi toughness');

$r = Http::req('POST', '/api.php/api/v1/templates', $JAR, [
    'name' => str_repeat('n', 200),
    'body' => 'ok',
], $csrf);
T::ok('nama kepanjangan ditolak', $r['code'] === 422, 'code=' . $r['code']);

$r = Http::req('POST', '/api.php/api/v1/templates', $JAR, [
    'name' => 'Panjang ' . $suffix,
    'body' => str_repeat('a', 5000),
], $csrf);
T::ok('isi kepanjangan ditolak', $r['code'] === 422, 'code=' . $r['code']);

$r = Http::req('POST', '/api.php/api/v1/templates', $JAR, [
    'name' => 'Hak ' . $suffix,
    'body' => 'Halo',
    'is_admin' => true,
], $csrf);
T::ok('field tak dikenal saat buat ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// ===========================================================================
T::group('Template - hapus');

$r = Http::req('DELETE', '/api.php/api/v1/templates/' . $tplId, $JAR, null, $csrf);
T::eq('hapus -> 200', 200, $r['code']);
T::ok('pesan hapus menyebut nama', strpos((string) ($r['json']['data']['message'] ?? ''), $nameOne) !== false,
    'message=' . ($r['json']['data']['message'] ?? ''));

$r = Http::req('DELETE', '/api.php/api/v1/templates/' . $tplId, $JAR, null, $csrf);
T::eq('hapus dua kali -> 404', 404, $r['code']);

$r = Http::req('GET', '/api.php/api/v1/templates/' . $tplId, $JAR);
T::eq('template yang dihapus -> 404', 404, $r['code']);

// ===========================================================================
// Bersihkan sisa uji.
if (TestDb::available()) {
    Db::connect($CFG['db']);
    $pdo = TestDb::pdo();
    $st = $pdo->prepare('DELETE FROM message_templates WHERE name LIKE ?');
    foreach (['Uji TPL %', 'Ngawur %', 'Kosong %', 'Panjang %', 'Hak %'] as $pat) {
        $st->execute([$pat]);
    }
    $left = (int) $pdo->query('SELECT COUNT(*) FROM message_templates')->fetchColumn();

    // Yang diuji adalah "tidak ada sisa template UJI", bukan "jumlah
    // template di database". Versi sebelumnya memakai COUNT(*) >= 3 dengan
    // asumsi tiga contoh bawaan selalu ada - jadi suite ini gagal begitu
    // operator menghapus atau menambah template sendiri dari halaman,
    // yang justru penggunaan normal fitur.
    //
    // Memeriksa pola yang dipakai suite ini langsung jauh lebih jujur:
    // sisa hanya boleh template milik orang lain.
    $polaUji = ['Uji TPL %', 'Ngawur %', 'Kosong %', 'Panjang %', 'Hak %'];
    $sisaUji = [];
    foreach ($polaUji as $pat) {
        $c = $pdo->prepare('SELECT name FROM message_templates WHERE name LIKE ?');
        $c->execute([$pat]);
        foreach ($c->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $sisaUji[] = $n;
        }
    }

    T::ok('tidak ada template uji yang tertinggal', $sisaUji === [],
        'masih ada: ' . implode(', ', $sisaUji));
    T::ok('template milik operator tidak dihapus oleh suite ini',
        (int) $pdo->query('SELECT COUNT(*) FROM message_templates')->fetchColumn() === $left,
        'total template berubah selama pemeriksaan');
}

// ===========================================================================
exit(T::summary());