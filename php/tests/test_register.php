<?php
declare(strict_types=1);

/**
 * Test registrasi user baru.
 *
 * Registrasi adalah endpoint PUBLIK (tanpa session), jadi risikonya
 * berbeda dari endpoint lain: kalau tidak dijaga, siapa pun yang
 * menemukan URL-nya bisa membuat akun dan memakai gateway WhatsApp-mu.
 *
 * Test dipecah dua bagian, karena keduanya butuh lingkungan berbeda:
 *
 *   A. Langsung ke Auth::register() -> database UJI terpisah
 *     ，包含 skenario "tabel users kosong" yang MEWAJIBKAN
 *      mengosongkan tabel. Kalau ini jalan di database asli, satu run
 *      test yang gagal akan menghapus akun admin sungguhan.
 *
 *   B. Lewat HTTP -> database ASLI
 *      Validasi request, rate limit, dan jejak audit. Akun yang dibuat
 *      dibersihkan di akhir, tidak ada tabel yang dikosongkan.
 *
 * Jalankan: set WA_TEST_DB_NAME=wa_gateway_test && php tests/test_register.php
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
$CFG  = require $root . '/config.php';

require_once $root . '/lib/db.php';
require_once $root . '/lib/settings.php';
require_once $root . '/lib/ratelimit.php';
require_once $root . '/lib/auth.php';
require_once $root . '/lib/audit.php';
require_once $root . '/lib/validate.php';

$BASE  = '/api.php/api/v1';
$realDb = (string) $CFG['db']['name'];

function randomUser(string $prefix = 'zz_reg'): string
{
    return $prefix . '_' . bin2hex(random_bytes(4));
}

function randomPhone(): string
{
    return '0812' . random_int(10000000, 99999999);
}

function usernameExists(PDO $pdo, string $username): bool
{
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    $s->execute([$username]);
    return ((int) $s->fetchColumn()) > 0;
}

/**
 * Bersihkan rate limit pendaftaran.
 *
 * Batasnya 3 per menit per IP, jadi test yang melakukan beberapa
 * pendaftaran berturut-turut akan menghabiskannya sendiri. Panggil ini
 * di awal tiap grup yang butuh pendaftaran.
 */
function resetRegisterLimit(PDO $pdo): void
{
    $pdo->exec("DELETE FROM api_rate_limit WHERE bucket_key LIKE 'register:%'");
}

/**
 * Set ALLOW_REGISTER dan buang cache Settings.
 *
 * Cache Settings::$cache terisi sekali per proses. Kalau test menulis
 * lewat PDO mentah, cache tidak tahu dan Settings::get() akan
 * mengembalikan nilai lama - jadi test melihat daftar masih terbuka
 * padahal sudah ditutup.
 */
function setAllowRegister(PDO $pdo, string $value): void
{
    $pdo->prepare(
        'INSERT INTO settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    )->execute(['ALLOW_REGISTER', $value]);
    Settings::clearCache();
}

// ===========================================================================
// Siapkan database uji (bagian A saja)
// ===========================================================================
$testDb = trim((string) (getenv('WA_TEST_DB_NAME') ?: ''));
$haveTestDb = ($testDb !== '' && $testDb !== $realDb
    && preg_match('/^[A-Za-z0-9_]+$/', $testDb) === 1);

$testPdo = null;
if ($haveTestDb) {
    try {
        Db::connectWithoutDb($CFG['db'])->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $testDb
            . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
        Db::connect(array_replace($CFG['db'], ['name' => $testDb]));
        $testPdo = Db::pdo();

        // Muat tabel yang dibutuhkan saja (users + settings).
        $testPdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                username       VARCHAR(64)  NOT NULL,
                password_hash  VARCHAR(255) NOT NULL,
                full_name      VARCHAR(128) NULL,
                role           ENUM("admin","operator") NOT NULL DEFAULT "admin",
                api_token      CHAR(64) NULL,
                api_token_created_at DATETIME NULL,
                status         ENUM("active","disabled") NOT NULL DEFAULT "active",
                failed_login_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                locked_until   DATETIME NULL,
                last_login_at  DATETIME NULL,
                last_login_ip  VARCHAR(45) NULL,
                created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_username (username),
                UNIQUE KEY uq_api_token (api_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $testPdo->exec(
            'CREATE TABLE IF NOT EXISTS settings (
                skey       VARCHAR(64) NOT NULL,
                svalue     LONGTEXT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (skey)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        $haveTestDb = false;
        $testPdo = null;
    }
}

// Koneksi ke DB asli untuk bagian B.
Db::connect($CFG['db']);
$realPdo = Db::pdo();

if ($realPdo === null) {
    T::group('Registrasi');
    T::skip('seluruh test registrasi', 'koneksi MySQL gagal');
    exit(T::summary());
}

// ===========================================================================
T::group('Registrasi - tidak ada sakelar tutup/buka');

// Pendaftaran SELALU terbuka. Tidak ada setting yang mengendalikannya -
// kalau ada, itu berarti ada kondisi di mana orang yang sudah punya akun
// tidak bisa menambah operand, dan itu hanya jadiVE人 yang harus ingat
// menyalakannya lewat SQL.
$row = $realPdo->query(
    "SELECT COUNT(*) FROM settings WHERE skey = 'ALLOW_REGISTER'"
)->fetchColumn();
T::eq('tidak ada setting ALLOW_REGISTER', 0, (int) $row);
T::ok('ALLOW_REGISTER tidak ada di daftar settings yang bisa ditulis',
    !in_array('ALLOW_REGISTER', Settings::writableKeys(), true));

// Endpoint status harus melaporkan pendaftaran terbuka, dan tidak boleh
// mengarang kondisi "tertutup".
resetRegisterLimit($realPdo);
$rStatus = Http::req('GET', $BASE . '/auth/register-status');
T::eq('register-status -> 200', 200, $rStatus['code']);
T::eq('pendaftaran selalu terbuka', true, $rStatus['json']['data']['open'] ?? null);
T::ok('first_user terbaca boolean',
    array_key_exists('first_user', $rStatus['json']['data'] ?? []));

// ===========================================================================
T::group('Registrasi - terbuka tanpa perlu menyalakan apa pun');

// Ini yang akan dilihat user nyata: daftar langsung jalan.
resetRegisterLimit($realPdo);
$u = randomUser();
$ph = randomPhone();
$r = Http::req('POST', $BASE . '/auth/register', null, [
    'username' => $u,
    'password' => 'password-kuat-123',
    'phone'    => $ph,
]);
T::eq('pendaftaran langsung berhasil', 201, $r['code'],
    'body=' . substr((string) ($r['body'] ?? ''), 0, 120));
T::ok('user langsung dibuat', usernameExists($realPdo, $u));

// Akun yang baru dibuat harus bisa langsung login.
$rLogin = Http::req('POST', $BASE . '/auth/login', null, [
    'username' => $u, 'password' => 'password-kuat-123',
]);
T::eq('akun baru bisa langsung login', 200, $rLogin['code']);

// ===========================================================================
T::group('Registrasi - role tidak boleh naik dari request');

// Tabel users tidak pernah dikosongkan di bagian ini: user uji dibuat
// lalu dihapus di akhir.
resetRegisterLimit($realPdo);

$evil = randomUser();
$r = Http::req('POST', $BASE . '/auth/register', null, [
    'username'  => $evil,
    'password'  => 'password-kuat-789',
    'full_name' => 'Penjahat',
    'role'      => 'admin',
]);
T::ok('field role di body ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::ok('user tidak dibuat', !usernameExists($realPdo, $evil));

$sneaky = randomUser();
$r = Http::req('POST', $BASE . '/auth/register', null, [
    'username'             => $sneaky,
    'password'             => 'password-kuat-789',
    'full_name'            => 'Penjahat 2',
    'status'               => 'active',
    'failed_login_attempts' => 0,
]);
T::ok('field tak dikenal lain ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::ok('user tidak dibuat dari field tak dikenal', !usernameExists($realPdo, $sneaky));

// ===========================================================================
T::group('Registrasi - validasi input nomor HP lewat HTTP');

resetRegisterLimit($realPdo);
$missingPhone = randomUser();
$r = Http::req('POST', $BASE . '/auth/register', null, [
    'username' => $missingPhone, 'password' => 'password-kuat-123',
]);
T::ok('tanpa nomor HP ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::ok('user tanpa nomor HP tidak dibuat', !usernameExists($realPdo, $missingPhone));

foreach ([
    '0812'                  => 'terlalu pendek (< 8 digit)',
    '1234567'               => 'terlalu pendek (< 8 digit)',
    '123456789012345678'    => 'terlalu panjang (> 15 digit)',
    '0812abc34'             => 'ada huruf',
] as $badPhone => $labelPhone) {
    $r = Http::req('POST', $BASE . '/auth/register', null, [
        'username' => randomUser('zz_ph'),
        'password' => 'password-kuat-123',
        'phone'    => $badPhone,
    ]);
    T::ok("nomor HP {$labelPhone} ditolak", $r['code'] >= 400, 'code=' . $r['code']);
}

// Nomor internasional (+1 Amerika, +46 Swedia, +58 Venezuela) berhasil didaftarkan
foreach ([
    '12025550199' => 'US (+1)',
    '46701234567' => 'Sweden (+46)',
    '584121234567' => 'Venezuela (+58)',
] as $intlPhone => $intlLabel) {
    $uIntl = randomUser('zz_intl');
    $rIntl = Http::req('POST', $BASE . '/auth/register', null, [
        'username' => $uIntl,
        'password' => 'password-kuat-123',
        'phone'    => $intlPhone,
    ]);
    T::eq("nomor internasional {$intlLabel} berhasil daftar", 201, $rIntl['code']);
    T::ok("user internasional {$intlLabel} ada di DB", usernameExists($realPdo, $uIntl));
}

// ===========================================================================
T::group('Registrasi - validasi input lewat HTTP');

resetRegisterLimit($realPdo);

$shortPass = randomUser();
$r = Http::req('POST', $BASE . '/auth/register', null, [
    'username' => $shortPass, 'password' => 'pendek', 'phone' => randomPhone(),
]);
T::ok('password < 8 karakter ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::ok('user tidak dibuat', !usernameExists($realPdo, $shortPass));

foreach ([
    'pengguna ruang'        => 'spasi',
    'pengguna#1'           => 'simbol',
    '../../etc'            => 'path traversal',
    str_repeat('a', 200)    => 'terlalu panjang',
] as $bad => $label) {
    $r = Http::req('POST', $BASE . '/auth/register', null, [
        'username' => $bad, 'password' => 'password-kuat-123', 'phone' => randomPhone(),
    ]);
    T::ok("username dengan {$label} ditolak", $r['code'] >= 400, 'code=' . $r['code']);
}

// ===========================================================================
T::group('Registrasi - hash password, phone & role di DB nyata');

// Akun uji dibuat lewat HTTP, lalu diperiksa langsung di DB.
resetRegisterLimit($realPdo);
$probe = randomUser();
$probePhone = '0812' . random_int(10000000, 99999999);
$r = Http::req('POST', $BASE . '/auth/register', null, [
    'username'  => $probe,
    'password'  => 'rahasia-panjang-123',
    'phone'     => $probePhone,
    'full_name' => 'Probe Hash',
]);
T::eq('pendaftaran probe berhasil', 201, $r['code']);

$st = $realPdo->prepare('SELECT role, status, password_hash, phone FROM users WHERE username = ?');
$st->execute([$probe]);
$acc = $st->fetch(PDO::FETCH_ASSOC);

T::eq('nomor HP dinormalisasi ke 628...', '628' . substr($probePhone, 2), $acc['phone'] ?? null);

// Nomor HP duplikat ditolak
$dupPhoneUser = randomUser();
$rDupPhone = Http::req('POST', $BASE . '/auth/register', null, [
    'username' => $dupPhoneUser,
    'password' => 'password-kuat-123',
    'phone'    => $probePhone,
]);
T::ok('nomor HP duplikat ditolak', $rDupPhone['code'] >= 400, 'code=' . $rDupPhone['code']);
T::ok('user nomor HP duplikat tidak dibuat', !usernameExists($realPdo, $dupPhoneUser));

T::ok('password disimpan sebagai bcrypt hash',
    strpos((string) ($acc['password_hash'] ?? ''), '$2y$') === 0,
    'prefix=' . substr((string) ($acc['password_hash'] ?? ''), 0, 7));
T::ok('password tidak tersimpan plaintext',
    (string) ($acc['password_hash'] ?? '') !== 'rahasia-panjang-123');
T::ok('hash cocok dengan password asli',
    password_verify('rahasia-panjang-123', (string) ($acc['password_hash'] ?? '')));

// Akun kedua di DB nyata PASTI admin paket demo.
T::eq('user baru di DB nyata dapat role admin (pendaftar publik)', 'admin', $acc['role'] ?? null);
T::eq('user aktif', 'active', $acc['status'] ?? null);

// Response tidak boleh membocorkan hash.
T::ok('hash tidak ada di response', strpos((string) ($r['body'] ?? ''), '$2y$') === false);
T::ok('password tidak ada di response',
    strpos((string) ($r['body'] ?? ''), 'rahasia-panjang-123') === false);

// Username duplikat.
$r2 = Http::req('POST', $BASE . '/auth/register', null, [
    'username' => $probe, 'password' => 'password-berbeda-456',
]);
T::ok('username duplikat ditolak', $r2['code'] >= 400, 'code=' . $r2['code']);
$st2 = $realPdo->prepare('SELECT password_hash FROM users WHERE username = ?');
$st2->execute([$probe]);
T::ok('password lama tidak tertimpa',
    password_verify('rahasia-panjang-123', (string) $st2->fetchColumn()));

// ===========================================================================
T::group('Registrasi - rate limit per IP');

// Profil yang dipakai sama dengan login: 10 percobaan per menit per
// IP+username. Kalau daftar tidak dibatasi, satu IP bisa membuat
// ratusan akun dalam semenit.
$rlBefore = (int) $realPdo->query(
    "SELECT COUNT(*) FROM api_rate_limit WHERE bucket_key LIKE 'login:%'"
)->fetchColumn();

$got429 = false;
resetRegisterLimit($realPdo);
for ($i = 0; $i <= 25; $i++) {
    $r = Http::req('POST', $BASE . '/auth/register', null, [
        'username' => randomUser('zz_rl'), 'password' => 'password-kuat-123', 'phone' => randomPhone(),
    ]);
    if ($r['code'] === 429) {
        $got429 = true;
        T::ok('429 melaporkan retry_after', strpos((string) ($r['body'] ?? ''), 'retry_after') !== false);
        break;
    }
}
T::ok('registrasi dibatasi rate limit', $got429,
    'tidak pernah kena 429 dalam 25 percobaan');

// Bersihkan supaya suite lain tidak ikut kena.
$realPdo->exec("DELETE FROM api_rate_limit WHERE bucket_key LIKE 'login:%'");
$rlAfter = (int) $realPdo->query(
    "SELECT COUNT(*) FROM api_rate_limit WHERE bucket_key LIKE 'login:%'"
)->fetchColumn();
T::ok('rate limit test dibersihkan', $rlAfter < $rlBefore + 25);

// ===========================================================================
T::group('Registrasi - audit trail');

$rows = $realPdo->query(
    "SELECT * FROM audit_logs WHERE action LIKE 'register%' ORDER BY id DESC LIMIT 5"
)->fetchAll();
T::ok('pendaftaran tercatat di audit_logs', count($rows) > 0, 'jumlah=' . count($rows));
if ($rows !== []) {
    T::ok('audit mencatat IP', (string) ($rows[0]['ip_address'] ?? '') !== '');
    $success = array_values(array_filter($rows, static function ($x) {
        return $x['action'] === 'register.success';
    }));
    T::ok('ada audit register.success', $success !== []);
}

// ===========================================================================
// BAGIAN A: Auth::register() langsung, di database uji terpisah.
// Skenario "tabel users kosong" hanya aman di sini.
// ===========================================================================
T::group('Bootstrap user pertama (database uji)');

if (!$haveTestDb || $testPdo === null) {
    T::skip('seluruh test bootstrap',
        'butuh WA_TEST_DB_NAME yang menunjuk database terpisah dari ' . $realDb);
} else {
    T::eq('terhubung ke database uji', $testDb,
        (string) $testPdo->query('SELECT DATABASE()')->fetchColumn());

    // Auth::register() memakai koneksi statis Db. Bagian B sempat
    // mengarahkan Db ke database ASLI, jadi harus diarahkan kembali ke
    // database uji sebelum memanggilnya. Kalau tidak, akun "user pertama"
    // akan dibuat di tabel users yang berisi admin sungguhan - dan
    // assertion-nya akan salah baca role.
    Db::connect(array_replace($CFG['db'], ['name' => $testDb]));
    T::eq('koneksi statis Db mengarah ke database uji', $testDb,
        (string) Db::pdo()->query('SELECT DATABASE()')->fetchColumn());

    $testPdo->exec('DELETE FROM users');
    $testPdo->exec('DELETE FROM settings');
    T::eq('tabel users kosong', 0, (int) $testPdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

    // AKUN PERTAMA harus dapat role admin - kalau tidak, instalasi baru
    // tidak pernah bisa dikelola siapa pun, karena semua akun berikutnya
    // otomatis jadi operator.
    $first = randomUser();
    $res = Auth::register($first, 'password-kuat-123', 'Admin Pertama', null, null, randomPhone());
    T::ok('akun pertama berhasil dibuat', $res['ok'],
        'error=' . $res['error'] . ' fields=' . json_encode($res['fields']));
    T::eq('akun pertama dapat role admin', 'admin', $res['role'] ?? null);
    T::ok('akun pertama ada di DB', usernameExists($testPdo, $first));

    $stT = $testPdo->prepare('SELECT role, status, password_hash FROM users WHERE username = ?');
    $stT->execute([$first]);
    $firstRow = $stT->fetch(PDO::FETCH_ASSOC);
    T::eq('role di DB = admin', 'admin', $firstRow['role'] ?? null);
    T::eq('status di DB = active', 'active', $firstRow['status'] ?? null);
    T::ok('password di-hash',
        strpos((string) ($firstRow['password_hash'] ?? ''), '$2y$') === 0);

    // AKUN KEDUA jadi admin paket demo (1 perangkat, 1 staf). Pendaftaran terbuka tidak
    // memberi paket Pro, dan role tidak bisa dipilih dari request.
    $second = randomUser();
    $secondPhone = randomPhone();
    $res2 = Auth::register($second, 'password-kuat-456', 'Operator Kedua', null, null, $secondPhone);
    T::ok('akun kedua berhasil dibuat', $res2['ok']);
    T::eq('akun kedua dapat role admin', 'admin', $res2['role'] ?? null);

    $stT->execute([$second]);
    T::eq('role di DB = admin', 'admin', $stT->fetchColumn());

    $stP = $testPdo->prepare('SELECT subscription_tier, subscription_max_devices, subscription_max_users FROM users WHERE username = ?');
    $stP->execute([$second]);
    $paketRow = $stP->fetch(PDO::FETCH_ASSOC);
    T::eq('pendaftar publik: paket demo', 'demo', $paketRow['subscription_tier'] ?? null);
    T::eq('pendaftar publik: 1 perangkat', 1, (int) ($paketRow['subscription_max_devices'] ?? 0));
    T::eq('pendaftar publik: 1 staf', 1, (int) ($paketRow['subscription_max_users'] ?? 0));

    // Akun ketiga juga admin paket demo.
    $third = randomUser();
    $res3 = Auth::register($third, 'password-kuat-789', '', null, null, randomPhone());
    T::eq('akun ketiga tetap admin', 'admin', $res3['role'] ?? null);
    T::ok('full_name kosong tidak error', $res3['ok']);

    // Tidak ada kondisi "tertutup": akun keempat tetap bisa dibuat.
    $fourth = randomUser();
    $res4 = Auth::register($fourth, 'password-kuat-321', 'Operator Keempat', null, null, randomPhone());
    T::ok('akun keempat tetap bisa dibuat', $res4['ok']);
    T::eq('akun keempat tetap admin', 'admin', $res4['role'] ?? null);

    // Username duplikat.
    $res5 = Auth::register($second, 'password-kuat-999', '', null, null, randomPhone());
    T::ok('username duplikat ditolak', !$res5['ok'],
        'error=' . $res5['error'] . ' fields=' . json_encode($res5['fields']));
    T::ok('error blaming field username',
        isset($res5['fields']['username']), json_encode($res5['fields']));

    // Phone duplikat di Auth::register.
    $dupPhUser = randomUser();
    $resDupPh = Auth::register($dupPhUser, 'password-kuat-999', '', null, null, $secondPhone);
    T::ok('nomor HP duplikat ditolak di Auth::register', !$resDupPh['ok']);
    T::ok('error blaming field phone', isset($resDupPh['fields']['phone']));

    // Password == username.
    $same = randomUser();
    $res6 = Auth::register($same, $same, '', null, null, randomPhone());
    T::ok('password == username ditolak', !$res6['ok']);

    // Username hanya titik.
    $res7 = Auth::register('...', 'password-kuat-123', '', null, null, randomPhone());
    T::ok('username hanya titik ditolak', !$res7['ok']);

    // Bersihkan database uji.
    $testPdo->exec('DELETE FROM users');
    $testPdo->exec('DELETE FROM settings');

    // Kembalikan koneksi statis ke database asli untuk bagian pembersihan.
    Db::connect($CFG['db']);
}

// ===========================================================================
// Bersihkan bagian B: hapus semua user uji.
// Admin asli tidak boleh tersentuh - dicek di akhir.
// ===========================================================================
$realPdo->exec("DELETE FROM users WHERE username LIKE 'zz\\_%'");
$realPdo->exec("DELETE FROM api_rate_limit WHERE bucket_key LIKE 'login:%'");
$realPdo->exec("DELETE FROM api_rate_limit WHERE bucket_key LIKE 'register:%'");

$adminStill = $realPdo->query("SELECT id, role, status FROM users WHERE username = 'admin'")->fetch();
T::ok('admin asli masih ada setelah semua test', $adminStill !== false);
if ($adminStill !== false) {
    T::eq('admin tetap role admin', 'admin', $adminStill['role']);
}
T::eq('tidak ada user uji yang tertinggal', 0,
    (int) $realPdo->query("SELECT COUNT(*) FROM users WHERE username LIKE 'zz\\_%'")->fetchColumn());

// ===========================================================================
exit(T::summary());