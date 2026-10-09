<?php
declare(strict_types=1);

/**
 * WA-Gateway Control Plane - front controller.
 *
 * Arah bridge (PENTING):
 *   Node.js (VPS) --> HTTPS --> api.php (hosting) --> MySQL
 *   PHP TIDAK PERNAH memanggil VPS. Shared hosting sering memblokir
 *   outbound ke IP/port non-standar, jadi kalau PHP yang inisiasi,
 *   request akan timeout.
 *
 * PHP hanya menulis row ke command_queue / message_queue; Node yang
 * menarik (poll) dan melaporkan hasilnya lewat ack/event.
 *
 * Format response konsisten: { success, data, error, meta }
 */

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$BASE = __DIR__;

$CFG = require $BASE . '/config.php';

// Zona waktu WAJIB diset sebelum kode apa pun menulis timestamp.
// Lihat catatan panjang di config.php -> app.timezone.
if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require_once $BASE . '/lib/db.php';
require_once $BASE . '/lib/response.php';
require_once $BASE . '/lib/settings.php';
require_once $BASE . '/lib/ratelimit.php';
require_once $BASE . '/lib/validate.php';
require_once $BASE . '/lib/auth.php';
require_once $BASE . '/lib/apitoken.php';
require_once $BASE . '/lib/audit.php';
require_once $BASE . '/lib/router.php';
require_once $BASE . '/lib/repository.php';
require_once $BASE . '/lib/schedule.php';
require_once $BASE . '/lib/template.php';

// Error handling: jangan pernah tampilkan stack trace ke user
ini_set('display_errors', '0');
error_reporting(E_ALL);

try {
    Db::connect($CFG['db']);
    Auth::startSession($CFG['app']);
} catch (Throwable $e) {
    ApiResponse::exception($e);
}

// ---------------------------------------------------------------------------
// Normalisasi path
// ---------------------------------------------------------------------------

$uri  = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

// Support pretty URL: /wa-gateway/api/v1/devices
// dan path langsung: /api.php/api/v1/devices
$path = preg_replace('#^.*?/api/v1#', '/api/v1', $path);
$path = rtrim((string) $path, '/');
if ($path === '') {
    $path = '/';
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// Endpoint tanpa auth sama sekali
if ($path === '/api/v1/gateway/health' || $path === '/health') {
    ApiResponse::ok([
        'status'  => 'ok',
        'time'    => date('c'),
        'version' => '1.0.0',
        'timezone'=> Settings::get('TIMEZONE', 'Asia/Jakarta'),
        'db'      => Db::isConnected() ? 'ok' : 'error',
    ]);
}

// ---------------------------------------------------------------------------
// Rate limit per zona
// ---------------------------------------------------------------------------

$isGatewayPath = strpos($path, '/api/v1/gateway/') === 0;
// Zona autentikasi. Login dan daftar punya batas rate limit yang
// BERBEDA, jadi dicek terpisah - kalau keduanya masuk satu daftar, cabang
// pertama selalu menang dan batas per-IP untuk daftar tidak pernah jalan.
$isLoginPath    = ($path === '/api/v1/auth/login');
$isRegisterPath = ($path === '/api/v1/auth/register');
$isAuthPath     = ($isLoginPath || $isRegisterPath);

// Rate limit: pakai helper agar tidak-copy-paste
$rateLimitAll = static function (string $profile, string $identifier) use ($path) {
    $r = RateLimit::hit($profile, $identifier);
    if (!$r['allowed']) {
        ApiResponse::tooManyRequests(
            'Terlalu banyak permintaan. Coba lagi dalam ' . $r['retry_after'] . ' detik.',
            $r['retry_after']
        );
    }
    return $r;
};

if ($isRegisterPath) {
    // Daftar: batas per IP SAJA. Kalau ikut per username, penyerang
    // cukup ganti username tiap request untuk lolos batas.
    $rateLimitAll(RateLimit::PROFILE_REGISTER, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
} elseif ($isLoginPath) {
    $rateLimitAll(RateLimit::PROFILE_LOGIN, ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . Validate::str(Validate::body(), 'username', 'x'));
} elseif ($isGatewayPath) {
    $rateLimitAll(RateLimit::PROFILE_GATEWAY, ApiToken::fingerprint());
} else {
    $rateLimitAll(RateLimit::PROFILE_ADMIN, (string) ($_SESSION['user_id'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'anon')));
}

// ---------------------------------------------------------------------------
// Guard per zona
// ---------------------------------------------------------------------------

// Endpoint publik: harus bisa dipanggil tanpa session
$publicPaths = [
    '/api/v1/auth/login',
    '/api/v1/auth/register',
    '/api/v1/auth/register-status',
];

// Zona QR pairing: /api/v1/qr/{code}/{token}
//
// Halaman qr.html sengaja dibuka tanpa session dashboard (dipindai dari
// HP atau jendela lain). Endpoint-nya diamakan token pendek yang dibuat
// dashboard, jadi tetap tidak terbuka untuk umum - hanya yang punya link.
$isQrPath = (bool) preg_match('#^/api/v1/qr/[^/]+/[a-f0-9]{16,64}$#', $path);

// Zona cron: /api/v1/cron/*
//
// Dipanggil scheduler (cPanel cron / Task Scheduler) yang TIDAK punya
// session dashboard - hanya bisa mengirim header X-Cron-Token. Kalau
// endpoint ini ikut kena Auth::require(), request dari scheduler selalu
// 401 dan retensi tidak akan pernah jalan.
//
// Keamanannya ada di handler-nya: hash_equals terhadap config['cron_token'].
// Di sini kita hanya melepas session + CSRF, bukan melepas autentikasi.
$isCronPath = (bool) preg_match('#^/api/v1/cron/[a-z0-9/_-]+$#', $path);

$requiresCsrf = in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true);

if ($isGatewayPath) {
    // Zona gateway: diawai Bearer token, bukan session. Tidak ada CSRF
    // karena pemanggilnya Node.js, bukan browser.
    ApiToken::require();
    $requiresCsrf = false;
} elseif ($isQrPath) {
    // Token dicek di dalam handler-nya (hash_equals). Lewati session + CSRF.
    $requiresCsrf = false;
} elseif ($isCronPath) {
    // Token dicek di dalam handler-nya (hash_equals). Lewati session + CSRF.
    $requiresCsrf = false;
} elseif (in_array($path, $publicPaths, true)) {
    // Login: memang tanpa auth (that's the point), tapi tetap butuh CSRF? Tidak -
    // belum ada session/token untuk dibandingkan. Rate limit yang melindungi.
    $requiresCsrf = false;
} else {
    Auth::require();
    if ($requiresCsrf) {
        Auth::requireCsrf();
    }
}

// ---------------------------------------------------------------------------
// Route table
// ---------------------------------------------------------------------------

$R = Router::make();

// ===================== AUTH ===============================================

$R->post('/api/v1/auth/login', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['username', 'password'], ['username', 'password']);

    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $username = Validate::str($body, 'username');
    $password = (string) ($body['password'] ?? '');
    $ip       = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $res = Auth::attemptLogin($username, $password, $ip);

    if (!$res['ok']) {
        Audit::log('login.rejected', 'users', null, ['username' => $username, 'ip' => $ip]);
        ApiResponse::fail($res['error'], 401, $res['retry_after'] ? ['retry_after' => $res['retry_after']] : null);
    }

    Audit::log('login.success', 'users', (string) ($_SESSION['user_id'] ?? ''), ['username' => $username]);

    $user = Auth::user();
    ApiResponse::ok([
        'user'  => [
            'id'       => (int) $user['id'],
            'username' => $user['username'],
            'full_name'=> $user['full_name'],
            'role'     => $user['role'],
        ],
        'csrf'  => Auth::csrfToken(),
    ]);
});

$R->post('/api/v1/auth/register', function (array $p): void {
    $body = Validate::body();

    // Field role TIDAK ada di daftar yang diizinkan. Kalau ikut diterima,
    // pemanggil bisa menulis role=admin dan mengambil alih dashboard.
    $errors = Validate::rejectUnknown(
        $body,
        ['username', 'password', 'full_name'],
        ['username', 'password']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $username = trim(Validate::str($body, 'username'));
    $password = (string) ($body['password'] ?? '');
    $fullName = mb_substr(trim(Validate::str($body, 'full_name')), 0, 128);
    $ip       = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $res = Auth::register($username, $password, $fullName);

    if (!$res['ok']) {
        if ($res['fields'] !== []) {
            ApiResponse::validation(['fields' => $res['fields']]);
        }
        Audit::log('register.rejected', 'users', null, [
            'username' => $username,
            'ip'       => $ip,
        ]);
        ApiResponse::fail($res['error'], 403);
    }

    Audit::log('register.success', 'users', (string) $res['id'], [
        'username' => $username,
        'role'     => $res['role'],
        'ip'       => $ip,
        'first'    => $res['role'] === 'admin',
    ]);

    // Password dan hash TIDAK ikut dibalas. Role dibalas supaya UI bisa
    // memberi tahu user pertama bahwa dia jadi admin.
    ApiResponse::ok([
        'user' => [
            'id'        => $res['id'],
            'username'  => $username,
            'full_name' => $fullName !== '' ? $fullName : null,
            'role'      => $res['role'],
        ],
        'message' => 'Akun dibuat. Silakan masuk.',
    ], null, 201);
});

$R->get('/api/v1/auth/register-status', function (array $p): void {
    // Endpoint publik tanpa session: halaman login memakainya untuk
    // memutuskan apakah form daftar ditampilkan.
    //
    // Pendaftaran selalu dibuka. Endpoint ini cuma memberi tahu apakah
    // ini instalasi baru (belum ada akun sama sekali), supaya UI bisa
    // menjelaskan bahwa orang pertama ini akan jadi admin.
    $total = (int) Db::fetchValue('SELECT COUNT(*) FROM users');

    ApiResponse::ok([
        'open'       => true,
        'first_user' => ($total === 0),
    ]);
});

$R->post('/api/v1/auth/logout', function (array $p): void {
    Auth::logout();
    ApiResponse::ok(['message' => 'Berhasil logout.']);
});

$R->get('/api/v1/auth/me', function (array $p): void {
    $user = Auth::require();
    ApiResponse::ok([
        'id'         => (int) $user['id'],
        'username'   => $user['username'],
        'full_name'  => $user['full_name'],
        'role'       => $user['role'],
        'last_login' => $user['last_login_at'],
        'csrf'       => Auth::csrfToken(),
    ]);
});

$R->get('/api/v1/auth/csrf', function (array $p): void {
    Auth::require();
    ApiResponse::ok(['csrf' => Auth::csrfToken()]);
});

$R->post('/api/v1/auth/change-password', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['old_password', 'new_password'], ['old_password', 'new_password']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $res = Auth::changePassword(
        (int) $user['id'],
        (string) $body['old_password'],
        (string) $body['new_password']
    );

    if (!$res['ok']) {
        ApiResponse::fail($res['error'], 422);
    }

    Audit::log('user.password_changed', 'users', (string) $user['id'], []);
    ApiResponse::ok(['message' => 'Password berhasil diubah.']);
});

// ===================== DEVICES ============================================

$R->get('/api/v1/devices', function (array $p): void {
    ApiResponse::ok(Repo::devices()->list(Validate::query()));
});

$R->post('/api/v1/devices', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'name', 'phone_number'],
        ['device_code', 'name']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $code = Validate::deviceCode((string) $body['device_code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Hanya huruf, angka, _ dan - (maks 64).']]);
    }

    $phone = null;
    if (!empty($body['phone_number'])) {
        $phone = Validate::normalizePhone((string) $body['phone_number']);
        if ($phone === null) {
            ApiResponse::validation(['fields' => ['phone_number' => 'Nomor tidak valid.']]);
        }
    }

    $device = Repo::devices()->create([
        'device_code'  => $code,
        'name'         => mb_substr(trim((string) $body['name']), 0, 128),
        'phone_number' => $phone,
        'created_by'   => (int) $user['id'],
    ]);

    Audit::log('device.created', 'devices', (string) $device['id'], ['device_code' => $code]);

    ApiResponse::ok($device, null, 201);
});

$R->get('/api/v1/devices/{id}', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok($device);
});

$R->put('/api/v1/devices/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['name', 'phone_number', 'notes']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $patch = [];
    if (isset($body['name'])) {
        $name = trim((string) $body['name']);
        if ($name === '') {
            ApiResponse::validation(['fields' => ['name' => 'Nama tidak boleh kosong.']]);
        }
        $patch['name'] = mb_substr($name, 0, 128);
    }
    if (array_key_exists('phone_number', $body)) {
        $patch['phone_number'] = empty($body['phone_number'])
            ? null
            : Validate::normalizePhone((string) $body['phone_number']);
    }
    if (isset($body['notes'])) {
        $patch['notes'] = mb_substr((string) $body['notes'], 0, 2000);
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::devices()->update((int) $device['id'], $patch);
    Audit::log('device.updated', 'devices', (string) $device['id'], $patch);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/devices/{id}', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    Repo::devices()->delete((int) $device['id']);
    Audit::log('device.deleted', 'devices', (string) $device['id'], [
        'device_code' => $device['device_code'],
    ]);

    ApiResponse::ok(['message' => 'Device dihapus.']);
});

// Buat token singkat untuk halaman QR tanpa login.
//
// Dashboard memanggil ini untuk mendapat link yang bisa dibuka di HP:
//     qr.html?code=<device_code>&token=<token>
// Token disimpan di settings supaya bisa dicabut dengan rotasi.
$R->post('/api/v1/devices/{id}/qr-link', function (array $p): void {
    $user = Auth::requireAdmin();
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    // Satu token per user, dirotasi tiap kali link dibuat supaya link lama
    // tidak bisa dipakai selamanya.
    $token = bin2hex(random_bytes(16));
    Settings::set('QR_SHARE_TOKEN', $token);

    $cfgApp = $CFG['app'];
    $url = rtrim((string) ($cfgApp['base_url'] ?? ''), '/');
    $url = preg_replace('#/api\.php/api/v1$#', '', $url);

    Audit::log('qr.link_created', 'devices', (string) $device['id'], [
        'by'    => $user['username'],
        'code'  => $device['device_code'],
    ]);

    ApiResponse::ok([
        'token' => $token,
        'url'   => $url . '/qr.html?code=' . urlencode($device['device_code'])
                    . '&token=' . $token,
        'note'  => 'Link ini hanya berlaku selama token tidak dirotasi. Jangan bagikan.',
    ], null, 201);
});

$R->post('/api/v1/devices/{id}/restart', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $cmdId = Repo::commands()->enqueue($device['device_code'], 'restart_session', ['requested_by' => 'dashboard']);
    Audit::log('device.restart', 'devices', (string) $device['id'], []);

    ApiResponse::ok([
        'message'    => 'Perintah restart diantrikan.',
        'command_id' => $cmdId,
        'note'       => 'Node.js mengambil perintah ini saat poll berikutnya.',
    ], null, 202);
});

// QR pairing - bisa diakses tanpa session dashboard.
//
// Halaman qr.html dibuka terpisah (misal di HP atau jendela lain) dan tidak
// punya cookie session. Endpoint ini diamakan token pendek yang dibuat
// dashboard, bukan session auth. Tanpa token, request tetap ditolak.
$R->get('/api/v1/qr/{code}/{token}', function (array $p): void {
    $code  = Validate::deviceCode((string) $p['code']);
    $token = (string) $p['token'];

    if ($code === null || !preg_match('/^[a-f0-9]{16,64}$/', $token)) {
        ApiResponse::forbidden('Token QR tidak valid.');
    }

    // Token harus cocok dengan qr_share_token yang dibuat dashboard saat
    // meminta link QR. Tanpa ini, siapa pun bisa melihat QR device.
    $expected = (string) Settings::get('QR_SHARE_TOKEN', '');
    if ($expected === '' || !hash_equals($expected, $token)) {
        Audit::log('qr.token_invalid', 'devices', $code, ['ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
        ApiResponse::forbidden('Token QR tidak valid.');
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    ApiResponse::ok([
        'device_id'     => (int) $device['id'],
        'device_code'   => $device['device_code'],
        'qr'            => $device['qr_data_url'],
        'status'        => $device['status'],
        'qr_updated_at' => $device['qr_updated_at'],
    ]);
});

$R->get('/api/v1/devices/{id}/qr', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    if (empty($device['qr_data_url'])) {
        ApiResponse::ok([
            'device_id' => (int) $device['id'],
            'qr'        => null,
            'status'    => $device['status'],
            'message'   => 'QR belum tersedia. Node.js akan mengirimnya saat device initializing.',
        ]);
    }

    ApiResponse::ok([
        'device_id'    => (int) $device['id'],
        'device_code'  => $device['device_code'],
        'qr'           => $device['qr_data_url'],
        'status'       => $device['status'],
        'qr_updated_at'=> $device['qr_updated_at'],
    ]);
});

// ===================== AUTO REPLIES =======================================

$R->get('/api/v1/devices/{id}/replies', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok(Repo::replies()->listForDevice((int) $device['id']));
});

$R->post('/api/v1/devices/{id}/replies', function (array $p): void {
    $user   = Auth::require();
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['keyword', 'reply_text', 'match_type', 'is_active', 'time_start', 'time_end', 'priority'],
        ['keyword', 'reply_text']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $matchType = Validate::str($body, 'match_type', 'exact');
    if (!in_array($matchType, ['exact', 'contains'], true)) {
        ApiResponse::validation(['fields' => ['match_type' => 'Harus exact atau contains.']]);
    }

    $timeStart = Validate::normalizeTime(Validate::str($body, 'time_start', '00:00'));
    $timeEnd   = Validate::normalizeTime(Validate::str($body, 'time_end', '23:59'));
    if ($timeStart === null || $timeEnd === null) {
        ApiResponse::validation(['fields' => ['Format waktu harus HH:MM.']]);
    }

    $reply = Repo::replies()->create([
        'device_id'  => (int) $device['id'],
        'keyword'    => mb_substr(trim((string) $body['keyword']), 0, 191),
        'reply_text' => (string) $body['reply_text'],
        'match_type' => $matchType,
        'is_active'  => Validate::bool($body, 'is_active', true) ? 1 : 0,
        'time_start' => $timeStart,
        'time_end'   => $timeEnd,
        'priority'   => Validate::int($body, 'priority', 100),
    ]);

    Audit::log('reply.created', 'auto_replies', (string) $reply['id'], [
        'device_code' => $device['device_code'],
        'keyword'     => $reply['keyword'],
    ]);

    ApiResponse::ok($reply, null, 201);
});

$R->put('/api/v1/replies/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['keyword', 'reply_text', 'match_type', 'is_active', 'time_start', 'time_end', 'priority']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $reply = Repo::replies()->findById($p['id']);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $patch = [];
    foreach (['keyword', 'reply_text'] as $f) {
        if (isset($body[$f])) {
            $v = trim((string) $body[$f]);
            if ($f === 'keyword' && $v === '') {
                ApiResponse::validation(['fields' => ['keyword' => 'Keyword tidak boleh kosong.']]);
            }
            $patch[$f] = $f === 'keyword' ? mb_substr($v, 0, 191) : (string) $body[$f];
        }
    }
    if (isset($body['match_type'])) {
        $mt = (string) $body['match_type'];
        if (!in_array($mt, ['exact', 'contains'], true)) {
            ApiResponse::validation(['fields' => ['match_type' => 'Harus exact atau contains.']]);
        }
        $patch['match_type'] = $mt;
    }
    if (array_key_exists('is_active', $body)) {
        $patch['is_active'] = Validate::bool($body, 'is_active') ? 1 : 0;
    }
    foreach (['time_start', 'time_end'] as $f) {
        if (isset($body[$f])) {
            $t = Validate::normalizeTime((string) $body[$f]);
            if ($t === null) {
                ApiResponse::validation(['fields' => [$f => 'Format waktu harus HH:MM.']]);
            }
            $patch[$f] = $t;
        }
    }
    if (isset($body['priority'])) {
        $patch['priority'] = Validate::int($body, 'priority', 100);
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::replies()->update((int) $reply['id'], $patch);
    Audit::log('reply.updated', 'auto_replies', (string) $reply['id'], $patch);

    ApiResponse::ok($updated);
});

$R->put('/api/v1/replies/{id}/toggle', function (array $p): void {
    $reply = Repo::replies()->findById($p['id']);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $newState = ((int) $reply['is_active']) === 1 ? 0 : 1;
    $updated  = Repo::replies()->update((int) $reply['id'], ['is_active' => $newState]);
    Audit::log('reply.toggled', 'auto_replies', (string) $reply['id'], ['is_active' => $newState]);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/replies/{id}', function (array $p): void {
    $reply = Repo::replies()->findById($p['id']);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    Repo::replies()->delete((int) $reply['id']);
    Audit::log('reply.deleted', 'auto_replies', (string) $reply['id'], ['keyword' => $reply['keyword']]);

    ApiResponse::ok(['message' => 'Rule dihapus.']);
});

// ===================== RIWAYAT / MESSAGES =================================

$R->get('/api/v1/messages', function (array $p): void {
    ApiResponse::ok(Repo::messages()->list(Validate::query()));
});

$R->get('/api/v1/messages/stats', function (array $p): void {
    ApiResponse::ok(Repo::messages()->stats(Validate::query()));
});

// Daftar percakapan untuk tampilan chat di Riwayat. Isi satu percakapan
// tetap diambil lewat /messages?chat_jid=... yang sudah ada.
$R->get('/api/v1/conversations', function (array $p): void {
    ApiResponse::ok(Repo::messages()->conversations(Validate::query()));
});

$R->get('/api/v1/messages/export', function (array $p): void {
    $csv = Repo::messages()->exportCsv(Validate::query());
    Audit::log('messages.exported', 'messages', null, []);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riwayat-' . date('Ymd-His') . '.csv"');
    echo $csv;
    exit;
});

// Method-nya POST, bukan DELETE, karena frontend memanggilnya lewat
// Api.post('/messages/bulk') di js/core/api.js. Selama backend daftar
// DELETE, tombol "Hapus" di halaman Riwayat selalu dibalas 405.
$R->post('/api/v1/messages/bulk', function (array $p): void {
    Auth::requireAdmin();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['device_id', 'date_to', 'before'], []);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $q = [];
    if (isset($body['device_id']) && $body['device_id'] !== '') {
        $q['device_id'] = (int) $body['device_id'];
    }
    foreach (['date_to', 'before'] as $f) {
        if (isset($body[$f]) && $body[$f] !== '') {
            $val = (string) $body[$f];
            if (!Validate::isDate($val)) {
                ApiResponse::validation(['fields' => [$f => 'Format tanggal harus YYYY-MM-DD.']]);
            }
            $q[$f] = $val;
        }
    }

    // Tanpa filter, bulkDelete() akan menolak sendiri - tapi lebih baik
    // ditolak di sini dengan pesan yang jelas, sebelum menyentuh DB.
    if (empty($q)) {
        ApiResponse::validation([
            'fields' => ['filter' => 'Pilih device atau rentang tanggal lebih dulu. '
                . 'Menghapus seluruh riwayat tanpa filter ditolak.'],
        ]);
    }

    $deleted = Repo::messages()->bulkDelete($q);
    Audit::log('messages.bulk_deleted', 'messages', null, [
        'filters' => $q,
        'deleted' => $deleted,
    ]);

    ApiResponse::ok(['deleted' => $deleted]);
});

// ===================== CONTACTS ===========================================

$R->get('/api/v1/contacts', function (array $p): void {
    ApiResponse::ok(Repo::contacts()->list(Validate::query()));
});

$R->put('/api/v1/contacts/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['display_name', 'phone_number', 'is_blacklisted']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $contact = Repo::contacts()->findById($p['id']);
    if ($contact === null) {
        ApiResponse::notFound('Kontak tidak ditemukan.');
    }

    $patch = [];
    if (isset($body['display_name'])) {
        $patch['display_name'] = mb_substr(trim((string) $body['display_name']), 0, 191);
    }
    if (array_key_exists('phone_number', $body)) {
        $patch['phone_number'] = empty($body['phone_number'])
            ? null
            : Validate::normalizePhone((string) $body['phone_number']);
    }
    if (array_key_exists('is_blacklisted', $body)) {
        $patch['is_blacklisted'] = Validate::bool($body, 'is_blacklisted') ? 1 : 0;
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::contacts()->update((int) $contact['id'], $patch);
    Audit::log('contact.updated', 'contacts', (string) $contact['id'], $patch);

    ApiResponse::ok($updated);
});

// ===================== KIRIM PESAN =======================================

$R->post('/api/v1/send-message', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $errors = Validate::rejectUnknown(
        $body,
        ['device_id', 'device_code', 'to', 'text', 'source'],
        ['to', 'text']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    // device_code atau device_id
    $device = null;
    if (!empty($body['device_code'])) {
        $device = Repo::devices()->findByCode((string) $body['device_code']);
    } elseif (!empty($body['device_id'])) {
        $device = Repo::devices()->findById($body['device_id']);
    }
    if ($device === null) {
        ApiResponse::validation(['fields' => ['device' => 'Device tidak ditemukan.']]);
    }

    $jid = Validate::toJid((string) $body['to']);
    if ($jid === null) {
        ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
    }

    $text = trim((string) $body['text']);
    if ($text === '') {
        ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
    }
    if (mb_strlen($text) > 4096) {
        ApiResponse::validation(['fields' => ['text' => 'Pesan maksimal 4096 karakter.']]);
    }

    // Blacklist contact
    if (Repo::contacts()->isBlacklisted($jid)) {
        ApiResponse::forbidden('Nomor ini ada di blacklist kontak.');
    }

    // Kuota anti-ban
    $quota = RateLimit::checkSendQuota($device['device_code']);
    if (!$quota['allowed']) {
        Audit::log('send.quota_blocked', 'devices', (string) $device['id'], [
            'reason' => $quota['reason'],
        ]);
        ApiResponse::tooManyRequests($quota['reason'], $quota['retry_after']);
    }

    $rq = RateLimit::checkRecipientQuota($device['device_code'], $jid);
    if (!$rq['allowed']) {
        ApiResponse::tooManyRequests($rq['reason'], $rq['retry_after']);
    }

    $source = Validate::str($body, 'source', 'manual');
    if (!in_array($source, ['manual', 'api', 'broadcast', 'schedule', 'bot'], true)) {
        $source = 'manual';
    }

    $queueId = Repo::queue()->enqueue([
        'device_code'  => $device['device_code'],
        'target_jid'   => $jid,
        'target_phone' => Validate::normalizePhone($jid),
        'text'         => $text,
        'source'       => $source,
        'created_by'   => (int) $user['id'],
    ]);

    Audit::log('send.queued', 'message_queue', (string) $queueId, [
        'device_code' => $device['device_code'],
        'target_jid'  => $jid,
        'source'      => $source,
    ]);

    ApiResponse::ok([
        'queue_id' => $queueId,
        'status'   => 'queued',
        'device'   => $device['device_code'],
        'to'       => $jid,
        'message'  => 'Pesan diantrikan. Node.js akan mengirimnya saat gilirannya.',
        'note'     => 'Antrean disimpan di MySQL, jadi tetap terkirim walau Node restart.',
    ], null, 202);
});

$R->get('/api/v1/queue', function (array $p): void {
    ApiResponse::ok(Repo::queue()->list(Validate::query()));
});

$R->get('/api/v1/queue/stats', function (array $p): void {
    ApiResponse::ok(Repo::queue()->stats());
});

// ===================== WA SCHEDULE =======================================
//
// Jadwal = pesan yang dijadwalkan untuk dikirim nanti: "0852..., pesan apa,
// kapan", dengan pengaturan jarak waktu antar pesan supaya tidak terdeteksi
// bot (lihat Schedule::normalizeGap dan ScheduleRepo::claimDue).
//
// Import file (XLS -> CSV) dan validasinya berada di lib/schedule.php;
// endpoint ini hanya thinner: baca body, panggil parser, simpan.
//
// Route literal (/stats, /import, /preview) WAJIB didaftarkan SEBELUM route
// placeholder (/{id}). Router mencocokkan dari atas, jadi kalau /{id} lebih
// dulu, "GET /schedules/stats" akan dianggap id = "stats".

$R->get('/api/v1/schedules/stats', function (array $p): void {
    ApiResponse::ok(Repo::schedules()->stats());
});

$R->get('/api/v1/schedules', function (array $p): void {
    ApiResponse::ok(Repo::schedules()->list(sched_filters(Validate::query())));
});

$R->post('/api/v1/schedules/preview', function (array $p): void {
    Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'device_id', 'rows', 'csv', 'delay_min_sec', 'delay_max_sec',
         'default_time', 'message', 'start_at']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = sched_require_device($body);
    $parsed = sched_spread($body, sched_parse($body));
    if ($parsed['error'] !== '') {
        ApiResponse::validation(['fields' => ['file' => $parsed['error']]]);
    }

    $gap = sched_gap($body);
    $checked = sched_drop_blacklisted($parsed['items'], $parsed['rejected']);

    ApiResponse::ok([
        // Sengaja TIDAK menulis apa pun: preview dipakai user untuk
        // memeriksa file sebelum menekan "Simpan".
        'valid'       => count($checked['items']),
        'rejected'    => $checked['rejected'],
        'duplicates'  => $parsed['duplicates'],
        'overflow'    => $parsed['overflow'],
        'total_rows'  => $parsed['total_rows'],
        'mapped'      => $parsed['mapped'],
        'header'      => $parsed['header'],
        'gap'         => ['min' => $gap['min'], 'max' => $gap['max']],
        'spread_from' => $parsed['spread_from'] ?? null,
        'items'       => array_map(static function (array $i): array {
            return [
                'row'          => $i['row'] ?? null,
                'phone'        => $i['data']['target_phone'] ?? null,
                'text'         => $i['data']['text'] ?? null,
                'scheduled_at' => $i['data']['scheduled_at'] ?? null,
            ];
        }, $checked['items']),
    ]);
});

$R->post('/api/v1/schedules/import', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'device_id', 'rows', 'csv', 'delay_min_sec', 'delay_max_sec',
         'default_time', 'message', 'start_at']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = sched_require_device($body);
    $parsed = sched_spread($body, sched_parse($body));
    if ($parsed['error'] !== '') {
        ApiResponse::validation(['fields' => ['file' => $parsed['error']]]);
    }

    $checked = sched_drop_blacklisted($parsed['items'], $parsed['rejected']);
    if ($checked['items'] === []) {
        ApiResponse::validation([
            'fields' => ['file' => 'Tidak ada baris yang bisa dijadwalkan. '
                . 'Perbaiki baris yang ditandai lalu import ulang.'],
        ]);
    }

    $gap  = sched_gap($body);
    $code = sched_batch_code();

    $ids = Repo::schedules()->createBulk($checked['items'], [
        'device_code'   => $device['device_code'],
        'batch_code'    => $code,
        'created_by'    => (int) $user['id'],
        'delay_min_sec' => $gap['min'],
        'delay_max_sec' => $gap['max'],
    ]);

    Audit::log('schedule.imported', 'scheduled_messages', $code, [
        'device_code' => $device['device_code'],
        'created'     => count($ids),
        'rejected'    => count($checked['rejected']),
        'gap'         => $gap,
    ]);

    $out = count($ids) . ' pesan dijadwalkan. Jarak antar pesan '
         . $gap['min'] . '-' . $gap['max'] . ' detik.';

    // Jumlah baris yang TIDAK jadi jadwal wajib disebut. "3 pesan
    // dijadwalkan" dari file 5 baris tanpa penjelasan membuat user
    // mengira 3 itu benar dan 2 hilang entah ke mana.
    $lost = count($checked['rejected']) + (int) ($parsed['duplicates'] ?? 0)
          + (int) ($parsed['overflow'] ?? 0);
    if ($lost > 0) {
        $reasons = [];
        foreach ($checked['rejected'] as $bad) {
            foreach ((array) ($bad['errors'] ?? []) as $why) {
                $reasons[] = $why;
            }
        }
        $out .= ' ' . $lost . ' baris tidak dijadwalkan';
        if ($reasons !== []) {
            $uniq = array_values(array_unique($reasons));
            $out .= ': ' . implode('; ', array_slice($uniq, 0, 3));
        }
        $out .= '. Lihat daftar baris yang ditandai.';
    }

    ApiResponse::ok([
        'created'     => count($ids),
        'batch_code'  => $code,
        'rejected'    => $checked['rejected'],
        'duplicates'  => $parsed['duplicates'],
        'overflow'    => $parsed['overflow'],
        'total_rows'  => $parsed['total_rows'],
        'gap'         => ['min' => $gap['min'], 'max' => $gap['max']],
        'spread_from' => $parsed['spread_from'] ?? null,
        'skipped'     => $lost,
        'message'     => $out,
    ], null, 201);
});

$R->post('/api/v1/schedules/batch/{code}/cancel', function (array $p): void {
    Auth::require();
    $code = preg_replace('/[^a-z0-9_-]/i', '', (string) $p['code']);
    if ($code === '') {
        ApiResponse::validation(['fields' => ['batch_code' => 'Kode batch tidak valid.']]);
    }

    $n = Repo::schedules()->cancelBatch($code, 'Dibatalkan dari dashboard');
    Audit::log('schedule.batch_cancelled', 'scheduled_messages', $code, ['cancelled' => $n]);

    ApiResponse::ok([
        'batch_code' => $code,
        'cancelled'  => $n,
        'message'    => $n > 0
            ? $n . ' pesan dibatalkan.'
            : 'Tidak ada pesan pending di batch ini (sisanya sudah dikirim atau dibatalkan).',
    ]);
});

$R->post('/api/v1/schedules', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'device_id', 'to', 'text', 'scheduled_at',
         'delay_min_sec', 'delay_max_sec', 'default_time'],
        ['to', 'text', 'scheduled_at']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = sched_require_device($body);

    $jid = Validate::toJid((string) $body['to']);
    if ($jid === null) {
        ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
    }
    if (Repo::contacts()->isBlacklisted($jid)) {
        ApiResponse::forbidden('Nomor ini ada di blacklist kontak.');
    }

    $text = trim((string) $body['text']);
    if ($text === '') {
        ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
    }
    if (mb_strlen($text) > Schedule::MAX_TEXT_LEN) {
        ApiResponse::validation([
            'fields' => ['text' => 'Pesan maksimal ' . Schedule::MAX_TEXT_LEN . ' karakter.'],
        ]);
    }

    // Waktu boleh ditulis bebas ("besok 09:00", "09/10/2026 14:30", dst).
    $defaultTime = Validate::str($body, 'default_time', '09:00');
    $when = Schedule::parseWhen((string) $body['scheduled_at'], '', null, $defaultTime);
    if ($when === null) {
        ApiResponse::validation([
            'fields' => ['scheduled_at' => 'Waktu kirim tidak valid. '
                . 'Contoh: 09/10/2026 14:30 atau "besok 09:00".'],
        ]);
    }

    $gap = sched_gap($body);
    $phone = Validate::normalizePhone($jid);
    if ($phone === null) {
        ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
    }

    $ids = Repo::schedules()->createBulk([[
        'row'  => 1,
        'ok'   => true,
        'data' => [
            'target_phone' => $phone,
            'target_jid'   => $jid,
            'text'         => $text,
            'scheduled_at' => $when,
        ],
    ]], [
        'device_code'   => $device['device_code'],
        'batch_code'    => '',
        'created_by'    => (int) $user['id'],
        'delay_min_sec' => $gap['min'],
        'delay_max_sec' => $gap['max'],
    ]);

    $row = Repo::schedules()->findById((int) ($ids[0] ?? 0));

    Audit::log('schedule.created', 'scheduled_messages', (string) ($ids[0] ?? ''), [
        'device_code' => $device['device_code'],
        'target_jid'  => $jid,
        'scheduled_at'=> $when,
    ]);

    ApiResponse::ok($row, null, 201);
});

$R->put('/api/v1/schedules/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['to', 'text', 'scheduled_at', 'delay_min_sec', 'delay_max_sec', 'default_time']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $row = Repo::schedules()->findById((int) $p['id']);
    if ($row === null) {
        ApiResponse::notFound('Jadwal tidak ditemukan.');
    }

    // Yang sudah masuk antrean kirim tidak boleh diubah diam-diam: worker
    // bisa saja sudah mengambilnya, jadi user akan mengira perubahannya
    // berlaku padahal pesan yang terkirim pesan yang lama.
    if ((string) $row['status'] !== ScheduleRepo::OPEN_STATUS) {
        ApiResponse::validation([
            'fields' => ['status' => 'Pesan sudah ' . $row['status']
                . '. Tidak bisa diubah lagi - batalkan saja lalu buat baru.'],
        ]);
    }

    $patch = [];

    if (array_key_exists('to', $body)) {
        $jid = Validate::toJid((string) $body['to']);
        if ($jid === null) {
            ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
        }
        if (Repo::contacts()->isBlacklisted($jid)) {
            ApiResponse::forbidden('Nomor ini ada di blacklist kontak.');
        }
        $phone = Validate::normalizePhone($jid);
        if ($phone === null) {
            ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
        }
        $patch['target_phone'] = $phone;
        $patch['target_jid']   = $jid;
    }

    if (array_key_exists('text', $body)) {
        $text = trim((string) $body['text']);
        if ($text === '') {
            ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
        }
        if (mb_strlen($text) > Schedule::MAX_TEXT_LEN) {
            ApiResponse::validation([
                'fields' => ['text' => 'Pesan maksimal ' . Schedule::MAX_TEXT_LEN . ' karakter.'],
            ]);
        }
        $patch['text'] = $text;
    }

    if (array_key_exists('scheduled_at', $body)) {
        $defaultTime = Validate::str($body, 'default_time', '09:00');
        $when = Schedule::parseWhen((string) $body['scheduled_at'], '', null, $defaultTime);
        if ($when === null) {
            ApiResponse::validation([
                'fields' => ['scheduled_at' => 'Waktu kirim tidak valid. '
                    . 'Contoh: 09/10/2026 14:30 atau "besok 09:00".'],
            ]);
        }
        $patch['scheduled_at'] = $when;
    }

    if (array_key_exists('delay_min_sec', $body) || array_key_exists('delay_max_sec', $body)) {
        $gap = Schedule::normalizeGap(
            $body['delay_min_sec'] ?? null,
            $body['delay_max_sec'] ?? null
        );
        $patch['delay_min_sec'] = $gap['min'];
        $patch['delay_max_sec'] = $gap['max'];
    }

    if ($patch === []) {
        ApiResponse::validation(['fields' => ['body' => 'Tidak ada field yang diubah.']]);
    }

    $updated = Repo::schedules()->updatePending((int) $row['id'], $patch);
    if ($updated === null) {
        ApiResponse::validation([
            'fields' => ['status' => 'Pesan sudah tidak bisa diubah.'],
        ]);
    }

    Audit::log('schedule.updated', 'scheduled_messages', (string) $row['id'], $patch);

    ApiResponse::ok($updated);
});

$R->post('/api/v1/schedules/{id}/cancel', function (array $p): void {
    Auth::require();
    $row = Repo::schedules()->findById((int) $p['id']);
    if ($row === null) {
        ApiResponse::notFound('Jadwal tidak ditemukan.');
    }

    $n = Repo::schedules()->cancel((int) $row['id'], 'Dibatalkan dari dashboard');
    if ($n === 0) {
        ApiResponse::validation([
            'fields' => ['status' => 'Pesan sudah ' . $row['status']
                . '. Tidak bisa dibatalkan lagi.'],
        ]);
    }

    Audit::log('schedule.cancelled', 'scheduled_messages', (string) $row['id'], []);

    ApiResponse::ok([
        'id'      => (int) $row['id'],
        'status'  => 'cancelled',
        'message' => 'Jadwal dibatalkan.',
    ]);
});

$R->delete('/api/v1/schedules/{id}', function (array $p): void {
    Auth::require();
    $row = Repo::schedules()->findById((int) $p['id']);
    if ($row === null) {
        ApiResponse::notFound('Jadwal tidak ditemukan.');
    }

    Db::query('DELETE FROM scheduled_messages WHERE id = ?', [(int) $row['id']]);
    Audit::log('schedule.deleted', 'scheduled_messages', (string) $row['id'], []);

    ApiResponse::ok(['message' => 'Jadwal dihapus.']);
});

// ---------------------------------------------------------------------------
// TEMPLATE PESAN
// ---------------------------------------------------------------------------
// Potongan teks yang disimpan lalu dipakai ulang di WA Sender dan WA Schedule.
//
// Semua endpoint zona SESSION: template adalah milik operator, bukan data
// yang dibaca Node.js. Kalau Node boleh DELETE template, satu token bridge
// yang bocor bisa menghapus semua template user.

$R->get('/api/v1/templates', function (array $p): void {
    Auth::require();

    $q = Validate::query();
    $data = Repo::templates()->list([
        'q'         => Validate::str($q, 'q', ''),
        'is_active' => Validate::str($q, 'is_active', ''),
    ]);

    ApiResponse::ok([
        'items' => $data['items'],
        'total' => $data['total'],
    ]);
});

// Daftar ringkas untuk dropdown di halaman kirim. Tanpa `body` supaya tidak
// mengirim seluruh isi template ke browser hanya untuk menampilkan namanya.
$R->get('/api/v1/templates/picker', function (array $p): void {
    Auth::require();

    $rows = Db::query(
        'SELECT id, name FROM message_templates
         WHERE is_active = 1 ORDER BY usage_count DESC, name ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    ApiResponse::ok(['items' => array_map(static function (array $r): array {
        return ['id' => (int) $r['id'], 'name' => (string) $r['name']];
    }, $rows)]);
});

$R->get('/api/v1/templates/{id}', function (array $p): void {
    Auth::require();

    $row = Repo::templates()->findById((int) $p['id']);
    if ($row === null) {
        ApiResponse::notFound('Template tidak ditemukan.');
    }

    ApiResponse::ok($row);
});

// Pratinjau: apa yang akan terkirim kalau placeholder diisi.
// Endpoint terpisah supaya halaman bisa menampilkan hasil render tanpa
// menyimpan apa pun - Pratinjau harus tidak mengubah state.
$R->post('/api/v1/templates/preview', function (array $p): void {
    Auth::require();

    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['body', 'values'], ['body']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $text = Validate::str($body, 'body', '');
    $check = Template::validateText($text);
    if ($check['error'] !== '') {
        ApiResponse::validation(['fields' => ['body' => $check['error']]]);
    }

    $values = isset($body['values']) && is_array($body['values']) ? $body['values'] : [];

    ApiResponse::ok(Template::preview($check['text'], $values));
});

$R->post('/api/v1/templates', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['name', 'body', 'is_active'], ['name', 'body']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $name = Template::validateName($body['name'] ?? '');
    if ($name['error'] !== '') {
        ApiResponse::validation(['fields' => ['name' => $name['error']]]);
    }

    $text = Template::validateText($body['body'] ?? '');
    if ($text['error'] !== '') {
        ApiResponse::validation(['fields' => ['body' => $text['error']]]);
    }

    // Nama ganda ditolak di sini, bukan dengan error database. Pesan
    // "Duplicate entry" tidak berguna bagi operator.
    if (Repo::templates()->findByName($name['name']) !== null) {
        ApiResponse::validation([
            'fields' => ['name' => 'Sudah ada template dengan nama "' . $name['name'] . '".'],
        ]);
    }

    $row = Repo::templates()->create([
        'name'       => $name['name'],
        'body'       => $text['text'],
        'is_active'  => !isset($body['is_active']) || Validate::bool($body, 'is_active', true),
        'created_by' => (int) $user['id'],
    ]);

    Audit::log('template.created', 'message_templates', (string) $row['id'], [
        'name'         => $row['name'],
        'placeholders' => $row['placeholders'],
    ]);

    // Placeholder tak dikenal dikembalikan di header supaya frontend bisa
    // memberi tahu tanpa gagalkan penyimpanan - template masih berguna,
    // hanya ada satu placeholder yang salah ketik.
    if ($row['unknown'] !== []) {
        header('X-Wagw-Template-Warning: unknown-placeholder: '
            . implode(',', $row['unknown']));
    }

    ApiResponse::ok($row, null, 201);
});

$R->put('/api/v1/templates/{id}', function (array $p): void {
    Auth::require();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['name', 'body', 'is_active']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $id  = (int) $p['id'];
    $row = Repo::templates()->findById($id);
    if ($row === null) {
        ApiResponse::notFound('Template tidak ditemukan.');
    }

    $patch = [];

    if (array_key_exists('name', $body)) {
        $name = Template::validateName($body['name']);
        if ($name['error'] !== '') {
            ApiResponse::validation(['fields' => ['name' => $name['error']]]);
        }
        if (Repo::templates()->findByName($name['name'], $id) !== null) {
            ApiResponse::validation([
                'fields' => ['name' => 'Sudah ada template dengan nama "' . $name['name'] . '".'],
            ]);
        }
        $patch['name'] = $name['name'];
    }

    if (array_key_exists('body', $body)) {
        $text = Template::validateText($body['body']);
        if ($text['error'] !== '') {
            ApiResponse::validation(['fields' => ['body' => $text['error']]]);
        }
        $patch['body'] = $text['text'];
    }

    if (array_key_exists('is_active', $body)) {
        $patch['is_active'] = Validate::bool($body, 'is_active', true);
    }

    if ($patch === []) {
        ApiResponse::validation(['fields' => ['body' => 'Tidak ada field yang diubah.']]);
    }

    $updated = Repo::templates()->update($id, $patch);
    Audit::log('template.updated', 'message_templates', (string) $id, $patch);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/templates/{id}', function (array $p): void {
    Auth::require();

    $id  = (int) $p['id'];
    $row = Repo::templates()->findById($id);
    if ($row === null) {
        ApiResponse::notFound('Template tidak ditemukan.');
    }

    Repo::templates()->delete($id);
    Audit::log('template.deleted', 'message_templates', (string) $id, [
        'name' => $row['name'],
    ]);

    ApiResponse::ok(['message' => 'Template "' . $row['name'] . '" dihapus.']);
});

// ---------------------------------------------------------------------------
// Helper WA SCHEDULE
// ---------------------------------------------------------------------------

/**
 * Filter daftar dari query string /schedules.
 *
 * @param array<string,mixed> $q
 */
function sched_filters(array $q): array
{
    $out = [
        'limit'  => max(1, min(200, Validate::int($q, 'limit', 50))),
        'offset' => max(0, Validate::int($q, 'offset', 0)),
    ];

    foreach (['device_code', 'status', 'batch_code'] as $f) {
        $v = Validate::str($q, $f, '');
        if ($v !== '') {
            $out[$f] = $v;
        }
    }

    foreach (['date_from', 'date_to'] as $f) {
        $v = Validate::str($q, $f, '');
        if ($v === '') {
            continue;
        }
        if (!Validate::isDate($v)) {
            ApiResponse::validation(['fields' => [$f => 'Format tanggal harus YYYY-MM-DD.']]);
        }
        $out[$f] = $v;
    }

    if (isset($out['status'])
        && !in_array($out['status'], ['pending', 'queued', 'sent', 'failed', 'cancelled'], true)) {
        ApiResponse::validation(['fields' => ['status' => 'Status tidak dikenal.']]);
    }

    return $out;
}

/**
 * Device tujuan jadwal (device_code atau device_id).
 *
 * @param array<string,mixed> $body
 * @return array<string,mixed>
 */
function sched_require_device(array $body): array
{
    $device = null;

    if (!empty($body['device_code'])) {
        $device = Repo::devices()->findByCode((string) $body['device_code']);
    } elseif (!empty($body['device_id'])) {
        $device = Repo::devices()->findById($body['device_id']);
    }

    if ($device === null) {
        ApiResponse::validation(['fields' => ['device' => 'Device tidak ditemukan.']]);
    }

    return $device;
}

/**
 * Parse body import (rows JSON atau csv mentah) menjadi daftar item.
 *
 * @param array<string,mixed> $body
 * @return array<string,mixed> hasil Schedule::itemsFromCsv/itemsFromRows
 */
function sched_parse(array $body): array
{
    $hasRows = isset($body['rows']) && is_array($body['rows']);
    $hasCsv  = isset($body['csv']) && is_string($body['csv']) && trim($body['csv']) !== '';

    // Dua-duanya sekaligus = ambigu. Lebih baik menolak supaya user
    // tidak diam-diam mengimport file yang salah.
    if ($hasRows && $hasCsv) {
        ApiResponse::validation([
            'fields' => ['file' => 'Kirim file sebagai csv ATAU rows, jangan keduanya.'],
        ]);
    }

    if (!$hasRows && !$hasCsv) {
        ApiResponse::validation([
            'fields' => ['file' => 'Tidak ada data. Unggah file (csv) atau kirim baris (rows).'],
        ]);
    }

    $defaults = [];
    $dt = Validate::str($body, 'default_time', '');
    if ($dt !== '') {
        $defaults['default_time'] = $dt;
    }
    $msg = Validate::str($body, 'message', '');
    if ($msg !== '') {
        $defaults['message'] = $msg;
    }

    // Tanggal mulai satu kali untuk seluruh file. Kalau ada, kolom
    // tanggal/jam di file jadi OPSIONAL dan jawabannya dihitung dari
    // titik ini memakai jarak antar pesan yang dipilih operator.
    $startRaw = Validate::str($body, 'start_at', '');
    if ($startRaw !== '') {
        $base = Schedule::normalizeBaseTime($startRaw);
        if ($base === null) {
            ApiResponse::validation([
                'fields' => ['start_at' => 'Tanggal mulai tidak valid. '
                    . 'Contoh: 09/10/2026 14:30 atau "besok 09:00".'],
            ]);
        }
        $defaults['start_at'] = $base;
    }

    $parsed = $hasCsv
        ? Schedule::itemsFromCsv((string) $body['csv'], $defaults)
        : Schedule::itemsFromRows((array) $body['rows'], $defaults);

    return sched_cap($parsed);
}

/**
 * Sebarkan jadwal dari satu tanggal mulai, kalau file tidak punya waktu sendiri.
 *
 * Dua sumber waktu, dan keduanya harus dipercaya dari sumbernya:
 *   - file punya kolom tanggal/jam  -> waktu itu yang dipakai, apa adanya
 *   - file tidak punya, ada start_at -> dihitung dari start_at + gap
 *
 * Kalau gap tidak dipakai di kasus kedua, `delay_min_sec`/`delay_max_sec`
 * hanya jadi angka yang tampil di UI tapi tidak pernah berefek.
 *
 * @param array<string,mixed> $body
 * @param array<string,mixed> $parsed
 * @return array<string,mixed>
 */
function sched_spread(array $body, array $parsed): array
{
    if (!empty($parsed['has_dates'])) {
        return $parsed;
    }

    $base = (string) ($parsed['items'][0]['data']['scheduled_at'] ?? '');
    if ($base === '') {
        // Tidak ada start_at dan tidak ada tanggal -> sudah ditolak di
        // sched_parse(). Kalau sampai sini, jangan menebak.
        return $parsed;
    }

    $gap = sched_gap($body);
    $parsed['items'] = Schedule::applyGap(
        $parsed['items'],
        $base,
        $gap['min'],
        $gap['max']
    );
    $parsed['spread_from'] = $base;

    return $parsed;
}

/**
 * Potong hasil import sesuai batas dari settings.
 *
 * Batas ikut dibaca dari settings (SCHEDULE_MAX_BATCH) supaya operator bisa
 * menurunkan batasnya tanpa menyentuh kode -IMPORT 10.000 baris di VPS
 * kecil akan menyimpan 10.000 baris dan menyendanya semua.
 *
 * @param array<string,mixed> $parsed
 * @return array<string,mixed>
 */
function sched_cap(array $parsed): array
{
    $max = max(1, Settings::getInt('SCHEDULE_MAX_BATCH', Schedule::MAX_BATCH));

    $extra = count($parsed['items']) - $max;
    if ($extra > 0) {
        $parsed['items']    = array_slice($parsed['items'], 0, $max);
        $parsed['overflow'] = $parsed['overflow'] + $extra;
    }

    return $parsed;
}

/**
 * Buang baris yang nomornya ada di blacklist.
 *
 * Dilakukan di server, bukan hanya di preview: nomor bisa saja masuk
 * blacklist SETELAH user melihat preview, dan import tetap harus aman.
 *
 * Baris yang sudah ditolak parser (nomor salah, waktu salah) TIDAK hilang -
 * keduanya dikembalikan bersama supaya user tahu SEMUA baris yang salah,
 * bukan cuma yang lolos ke tahap blacklist.
 *
 * @param array<int,array>     $items     item dari parser
 * @param array<int,array>     $rejected  baris yang sudah ditolak parser
 * @return array{items:array,rejected:array}
 */
function sched_drop_blacklisted(array $items, array $rejected = []): array
{
    $out  = ['items' => [], 'rejected' => array_values($rejected)];
    $seen = [];

    foreach ($items as $item) {
        $jid = (string) ($item['data']['target_jid'] ?? '');

        // Nomor yang sudah dipakai baris sebelumnya dibuang - sah, jangan
        // kirim dua pesan ke orang yang sama dalam satu import.
        //
        // TAPI jangan dibuang diam-diam. Daftar broadcast nyata sering punya
        // nomor dobel; kalau baris hilang tanpa laporan, user mengira semua
        // baris dijadwalkan padahal satu tidak, dan tidak akan pernah
        // mengetahuinya. Dilaporkan sebagai rejected supaya nomornya bisa
        // diperbaiki di Excel.
        if (isset($seen[$jid])) {
            $out['rejected'][] = [
                'row'    => (int) ($item['row'] ?? 0),
                'errors' => ['nomor sama sudah dipakai di baris sebelumnya - '
                             . 'hanya satu pesan per nomor per import'],
            ];
            continue;
        }
        $seen[$jid] = true;

        if ($jid !== '' && Repo::contacts()->isBlacklisted($jid)) {
            $out['rejected'][] = [
                'row'    => (int) ($item['row'] ?? 0),
                'errors' => ['nomor ada di blacklist kontak'],
            ];
            continue;
        }

        $out['items'][] = $item;
    }

    // Urutkan berdasarkan nomor baris supaya urutannya sama dengan file.
    usort($out['rejected'], static function (array $a, array $b): int {
        return ((int) $a['row']) <=> ((int) $b['row']);
    });

    return $out;
}

/**
 * Jarak antar pesan (detik) dari body, default dari settings.
 *
 * @param array<string,mixed> $body
 * @return array{min:int,max:int}
 */
function sched_gap(array $body): array
{
    $min = Settings::getInt('SCHEDULE_GAP_MIN_SEC', Schedule::GAP_MIN_DEFAULT);
    $max = Settings::getInt('SCHEDULE_GAP_MAX_SEC', Schedule::GAP_MAX_DEFAULT);

    if (isset($body['delay_min_sec']) && $body['delay_min_sec'] !== '') {
        $min = $body['delay_min_sec'];
    }
    if (isset($body['delay_max_sec']) && $body['delay_max_sec'] !== '') {
        $max = $body['delay_max_sec'];
    }

    return Schedule::normalizeGap($min, $max);
}

/**
 * Kode batch untuk satu kali import.
 *
 * Dipakai user untuk membatalkan seluruh isi satu file dengan satu klik,
 * dan muncul di log audit.
 */
function sched_batch_code(): string
{
    return 'b' . date('ymd') . bin2hex(random_bytes(4));
}

// ===================== GATEWAY BRIDGE (Node.js) ===========================

// Rotasi token bridge. Endpoint ini yang pasting-nya ke .env Node.js,
// jadi token yang tampil SELALU yang terbaru di tabel users.
// PENTING: path ini DI LUAR zona /api/v1/gateway/*, karena zona gateway
// diawai Bearer token Node.js - sedangkan rotasi ini aksi admin dari browser.
$R->post('/api/v1/settings/rotate-gateway-token', function (array $p): void {
    Auth::requireAdmin();
    $user = Auth::require();
    $new  = ApiToken::attachTo((int) $user['id']);

    Audit::log('gateway.token_rotated', 'users', (string) $user['id'], []);

    ApiResponse::ok([
        'token'  => $new,
        'note'   => 'Salin ke .env Node.js sebagai GATEWAY_TOKEN. Token lama langsung tidak berlaku.',
    ]);
});

// Laporkan hasil pengiriman satu pesan dari antrean.
//
// Dipisah dari /gateway/events/message karena yang ini hanya menyentuh
// status antrean (tidak membuat row baru di tabel messages - itu sudah
//(reportMessage yang melakukannya). Kalau pesan GAGAL, worker tetap perlu
// mengirim /gateway/events/message supaya jejaknya terlihat di Riwayat.
$R->post('/api/v1/gateway/queue/{id}/result', function (array $p): void {
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['ok', 'error'], ['ok']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $ok    = Validate::bool($body, 'ok', false);
    $error = Validate::str($body, 'error', '');

    $queueId = (int) $p['id'];
    $row = Db::fetchOne('SELECT id FROM message_queue WHERE id = ? LIMIT 1', [$queueId]);
    if ($row === null) {
        ApiResponse::notFound('Pesan antrean tidak ditemukan.');
    }

    Repo::queue()->markResult($queueId, $ok, $error);

    // Teruskan hasil itu balik ke jadwal asal, kalau pesan ini datang dari
    // WA Schedule.
    //
    // Tanpa baris ini, jadwal yang SUDAH terkirim tetap berstatus 'queued'
    // selamanya: dashboard menampilkan "Masuk antrean" padahal pesannya sudah
    // sampai, cancel() menolak baris queued sehingga user tidak bisa
    // membersihkannya, dan statistik jadwal selalu salah.
    $sched = Db::fetchOne(
        'SELECT id, status FROM scheduled_messages WHERE queue_id = ? LIMIT 1',
        [$queueId]
    );
    if ($sched !== null && $sched['status'] === 'queued') {
        Repo::schedules()->markResult((int) $sched['id'], $ok, $error);
    }

    $fresh = Db::fetchOne('SELECT status, attempts, error FROM message_queue WHERE id = ? LIMIT 1', [$queueId]);

    ApiResponse::ok([
        'id'       => $queueId,
        'status'   => $fresh['status'],
        'attempts' => (int) $fresh['attempts'],
        'error'    => $fresh['error'],
    ]);
});

// Tunda satu pesan tanpa menaikkan attempts.
//
// Dipakai worker ketika device-nya belum terhubung. Ini BUKAN kegagalan
// pengiriman - kalau attempts ikut naik, pesan akan habis percobaannya
// hanya dalam hitungan detik padahal device-nya cuma belum connect.
$R->post('/api/v1/gateway/queue/{id}/defer', function (array $p): void {
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['delay_ms', 'reason'], ['delay_ms']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $delayMs = max(1000, min(600000, Validate::int($body, 'delay_ms', 5000)));
    $reason  = Validate::str($body, 'reason', '');

    $queueId = (int) $p['id'];
    $row = Db::fetchOne(
        'SELECT id, status, created_at FROM message_queue WHERE id = ? LIMIT 1',
        [$queueId]
    );
    if ($row === null) {
        ApiResponse::notFound('Pesan antrean tidak ditemukan.');
    }

    // Jangan tunda pesan yang sudah selesai.
    if (in_array((string) $row['status'], ['sent', 'cancelled', 'failed'], true)) {
        ApiResponse::ok(['id' => $queueId, 'status' => $row['status'], 'skipped' => true]);
    }

    // BAWA TUAH: pesan yang sudah menunggu terlalu lama TIDAK boleh
    // ditunda selamanya.
    //
    // attempts sengaja tidak naik saat defer, supaya device yang belum
    // connect tidak menghabiskan budget retry. Tapi kalau tidak ada
    // pembatas waktu, satu pesan yang device-nya tidak pernah kembali
    // akan di-defer tanpa henti: statusnya tetap 'pending' berikutnya,
    // tidak pernah 'failed', dan tidak pernah muncul sebagai masalah di
    // halaman Antrean. Pesan itu hilang begitu saja.
    //
    // Jadi di sini batasnya dibuat eksplisit: sekali umurnya habis, pesan
    // gagal dengan alasan jelas supaya user bisa decide (kirim ulang,
    // ganti device, atau hapus).
    $maxAgeSec = max(300, (int) Settings::getInt('QUEUE_MAX_WAIT_OFFLINE_SEC', 21600));
    $ageSec    = time() - strtotime((string) $row['created_at']);
    if ($ageSec > $maxAgeSec) {
        $msg = 'Menunggu device online lebih dari ' . (int) round($maxAgeSec / 3600)
             . ' jam. Pesan dibatalkan - kirim ulang atau pilih device lain.';
        Db::query(
            "UPDATE message_queue
             SET status = 'failed', claimed_at = NULL, error = ? WHERE id = ?",
            [$msg, $queueId]
        );
        ApiResponse::ok([
            'id'      => $queueId,
            'status'  => 'failed',
            'expired' => true,
            'error'   => $msg,
        ]);
    }

    Db::query(
        "UPDATE message_queue
         SET status = 'pending', claimed_at = NULL, error = ?, next_attempt_at = ?
         WHERE id = ?",
        [mb_substr($reason, 0, 255), date('Y-m-d H:i:s', time() + ($delayMs / 1000)), $queueId]
    );

    ApiResponse::ok([
        'id'           => $queueId,
        'status'       => 'pending',
        'delay_ms'     => $delayMs,
        'next_attempt' => date('Y-m-d H:i:s', time() + ($delayMs / 1000)),
    ]);
});

// Daftar device untuk sinkronisasi boot Node.js.
//
// Endpoint /devices di atas dilindungi session login dashboard, jadi Node
// tidak bisa memakainya. Endpoint ini yang setara, tapi diawai Bearer token.
$R->get('/api/v1/gateway/devices', function (array $p): void {
    $res = Repo::devices()->list(['limit' => 200]);

    // Node hanya butuh identitas + status, bukan QR (ukurannya besar).
    $items = array_map(static function (array $d) {
        return [
            'id'            => (int) $d['id'],
            'device_code'   => $d['device_code'],
            'name'          => $d['name'],
            'phone_number'  => $d['phone_number'],
            'status'        => $d['status'],
            'last_seen_at'  => $d['last_seen_at'],
            'active_replies'=> (int) ($d['active_replies'] ?? 0),
        ];
    }, $res['items']);

    ApiResponse::ok($items, ['count' => count($items), 'total' => $res['total']]);
});

// Klaim pesan dari message_queue secara ATOMIK.
//
// Worker TIDAK boleh pakai GET /queue?status=pending karena itu list-only:
// kalau ada dua Node (atau satu Node dengan dua worker), keduanya bisa
// mengambil pesan yang sama lalu mengirim dua kali. Di sini klaimnya
// dilakukan lewat UPDATE bersyarat seperti command_queue.
$R->post('/api/v1/gateway/queue/claim', function (array $p): void {
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['limit', 'device_code'], []);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $limit     = max(1, min(50, Validate::int($body, 'limit', 10)));
    $deviceCode = Validate::str($body, 'device_code', '');

    $items = Repo::queue()->claimPending($limit, $deviceCode);
    if (empty($items)) {
        ApiResponse::ok([], ['count' => 0]);
    }

    ApiResponse::ok($items, ['count' => count($items)]);
});

// Pindahkan pesan terjadwal yang sudah waktunya tiba ke antrean kirim.
//
// Dipanggil dispatcher Node.js (src/gateway/scheduleDispatcher.js) setiap
// SCHEDULE_POLL_INTERVAL_SEC.
//
// SELURUH pekerjaan ini dalam SATU transaksi, dan itu bukan Detail kecil:
//
//   1. claimDue() menandai baris 'queued' dengan UPDATE bersyarat, jadi dua
//      dispatcher (mis. VPS lama yang belum mati + VPS baru) tidak bisa
//      mengambil baris yang sama. Kalau gagal di sini, satu pesan bisa
//      terkirim DUA KALI - untuk pesan promosi itu berarti pelanggan memblokir
//      nomor kita.
//   2. Jarak antar pesan dihitung di sini: pesan ke-2 dijadwalkan
//      now + gap, pesan ke-3 = pesan ke-2 + gap, dst. Kalau semua pesan
//      due diberi next_attempt_at = now, worker akan mengirimnya beruntun
//      dalam hitungan detik - pola paling cepat membuat nomor kena ban.
//   3. Device yang sudah dihapus tidak mungkin mengirim apa pun. Barisnya
//      ditandai failed dengan alasan, bukan dibiarkan menggantung "Menunggu"
//      selamanya di dashboard.
$R->post('/api/v1/gateway/schedules/dispatch', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['limit'], []);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $limit = max(1, min(200, Validate::int($body, 'limit', 50)));
    $now   = date('Y-m-d H:i:s');

    $claimed = Repo::schedules()->claimDue($limit, $now);
    if ($claimed === []) {
        ApiResponse::ok([
            'dispatched'    => 0,
            'skipped'       => 0,
            'remaining_due' => 0,
        ]);
    }

    $stats = Db::transaction(static function () use ($claimed, $now): array {
        $dispatched = 0;
        $skipped    = 0;
        $failed     = 0;

        // next_attempt_at terakhir per device: pesan berikutnya dijadwalkan
        // relatif terhadap ini, bukan terhadap "sekarang".
        $lastAt = [];

        foreach ($claimed as $row) {
            $id     = (int) $row['id'];
            $code   = (string) $row['device_code'];

            $device = Repo::devices()->findByCode($code);
            if ($device === null) {
                Repo::schedules()->markResult(
                    $id,
                    false,
                    'Device ' . $code . ' tidak ada atau sudah dihapus. '
                    . 'Jadwal dibatalkan - pilih device lain lalu import ulang.'
                );
                $skipped++;
                continue;
            }

            $gapMin = max(Schedule::GAP_FLOOR, (int) $row['delay_min_sec']);
            $gapMax = max($gapMin, (int) $row['delay_max_sec']);

            $nextAt = $now;
            if (isset($lastAt[$code])) {
                $nextAt = Schedule::nextSendAt($lastAt[$code], $gapMin, $gapMax);
                // Jadwal tidak boleh mundur ke masa lalu: kalau gap yang
                // terjadi sangat kecil dan antrean sudah lewat, worker akan
                // mengambilnya pada poll berikutnya - tetap dengan jeda.
                if ($nextAt < $now) {
                    $nextAt = $now;
                }
            }

            try {
                $queueId = Db::insert('message_queue', [
                    'device_code'     => $code,
                    'target_jid'      => $row['target_jid'],
                    'target_phone'    => $row['target_phone'],
                    'text'            => $row['text'],
                    'message_type'    => 'text',
                    'source'          => 'schedule',
                    'status'          => 'pending',
                    'priority'        => 90,
                    'next_attempt_at' => $nextAt,
                    'created_by'      => $row['created_by'],
                    'created_at'      => $now,
                ]);
            } catch (Throwable $e) {
                // Satu baris gagal (mis. teks melebihi kolom) tidak boleh
                // membatalkan seluruh dispatch - sisa jadwal tetap jalan.
                Repo::schedules()->markResult($id, false, 'Gagal masuk antrean: ' . $e->getMessage());
                $failed++;
                continue;
            }

            Db::query('UPDATE scheduled_messages SET queue_id = ? WHERE id = ?', [$queueId, $id]);

            $lastAt[$code] = $nextAt;
            $dispatched++;
        }

        return ['dispatched' => $dispatched, 'skipped' => $skipped, 'failed' => $failed];
    });

    // Sisa yang masih due akan diambil pada panggilan berikutnya (limit
    // per panggilan). Node memakai angka ini untuk log, jadi dashboard
    // bisa menampilkan "N masih menunggu giliran".
    $remaining = (int) Db::fetchValue(
        "SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at <= ?",
        [date('Y-m-d H:i:s')]
    );

    if ($stats['dispatched'] > 0) {
        Audit::log('schedule.dispatched', 'scheduled_messages', null, [
            'dispatched' => $stats['dispatched'],
            'skipped'    => $stats['skipped'],
            'failed'     => $stats['failed'],
            'remaining'  => $remaining,
        ]);
    }

    ApiResponse::ok([
        'dispatched'    => $stats['dispatched'],
        'skipped'       => $stats['skipped'],
        'failed'        => $stats['failed'],
        'remaining_due' => $remaining,
    ]);
});

$R->get('/api/v1/gateway/commands', function (array $p): void {
    $q      = Validate::query();
    $limit  = max(1, min(50, Validate::int($q, 'limit', 20)));
    $device = Validate::str($q, 'device_code', '');

    $commands = Repo::commands()->claim($limit, $device);
    if (empty($commands)) {
        ApiResponse::ok([], ['count' => 0]);
    }

    ApiResponse::ok($commands, ['count' => count($commands)]);
});

$R->post('/api/v1/gateway/commands/{id}/ack', function (array $p): void {
    $body = Validate::body();

    $ok      = Validate::bool($body, 'ok', false);
    $error   = Validate::str($body, 'error', '');
    $result  = $body['result'] ?? null;

    $cmd = Repo::commands()->ack((int) $p['id'], $ok, $error, $result);
    if ($cmd === null) {
        ApiResponse::notFound('Command tidak ditemukan.');
    }

    if (!$ok) {
        Audit::log('gateway.command_failed', 'command_queue', (string) $cmd['id'], [
            'command' => $cmd['command'],
            'error'   => $error,
        ]);
    }

    ApiResponse::ok([
        'id'     => (int) $cmd['id'],
        'status' => $cmd['status'],
        'attempts' => (int) $cmd['attempts'],
    ]);
});

$R->post('/api/v1/gateway/events/status', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'status', 'note', 'phone_number'],
        ['device_code', 'status']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $code = Validate::deviceCode((string) $body['device_code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format device_code tidak valid.']]);
    }

    $valid = ['initializing', 'waiting_scan', 'connecting', 'connected',
              'reconnecting', 'disconnected', 'offline', 'failed'];
    $status = (string) $body['status'];
    if (!in_array($status, $valid, true)) {
        ApiResponse::validation(['fields' => ['status' => 'Status tidak dikenal.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        // JANGAN resurrected device yang sudah di-soft-delete.
        //
// findByCode() menyaring deleted_at IS NULL, jadi device yang dihapus
        // selalu "tidak ditemukan" di sini. Kalau tetap
        // create(), DeviceRepo::create() akan set deleted_at = NULL DAN
        // enqueue create_session lagi - itu feedback loop:
        //   status report -> resurrect -> create_session -> QR -> status report
        // dan Node akan membuat QR tanpa henti untuk device yang user sudah
        // hapus.
        //
        // Status dari device yang tidak terdaftar/udah dihapus diabaikan
        // saja: laporan status tidak boleh mengubah daftar device.
        ApiResponse::ok(['ignored' => true], ['reason' => 'device tidak terdaftar']);
    }

    $patch = [
        'status'              => $status,
        'gateway_status_note' => Validate::str($body, 'note', '') ?: null,
        'last_seen_at'        => date('Y-m-d H:i:s'),
    ];

    if (!empty($body['phone_number'])) {
        $phone = Validate::normalizePhone((string) $body['phone_number']);
        if ($phone !== null) {
            $patch['phone_number'] = $phone;
        }
    }

    Repo::devices()->update((int) $device['id'], $patch);

    ApiResponse::ok(['device_id' => (int) $device['id'], 'status' => $status]);
});

$R->post('/api/v1/gateway/events/qr', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    // qr boleh null = sesi sudah connected, hapus QR lama
    $qr = isset($body['qr']) && $body['qr'] !== '' ? (string) $body['qr'] : null;
    if ($qr !== null && strlen($qr) > 500000) {
        ApiResponse::validation(['fields' => ['qr' => 'Data QR terlalu besar.']]);
    }

    Repo::devices()->update((int) $device['id'], [
        'qr_data_url'   => $qr,
        'qr_updated_at' => date('Y-m-d H:i:s'),
    ]);

    ApiResponse::ok(['device_id' => (int) $device['id'], 'qr_stored' => $qr !== null]);
});

$R->post('/api/v1/gateway/events/message', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    $direction = Validate::str($body, 'direction', 'in');
    if (!in_array($direction, ['in', 'out'], true)) {
        ApiResponse::validation(['fields' => ['direction' => 'Harus in atau out.']]);
    }

    $senderJid = Validate::str($body, 'sender_jid', '');
    $chatJid   = Validate::str($body, 'chat_jid', '');
    if ($senderJid === '' || $chatJid === '') {
        ApiResponse::validation(['fields' => ['sender_jid dan chat_jid wajib diisi.']]);
    }
    if (mb_strlen($senderJid) > 128 || mb_strlen($chatJid) > 128) {
        ApiResponse::validation(['fields' => ['JID terlalu panjang.']]);
    }

    $source = Validate::str($body, 'source', 'manual');
    if (!in_array($source, ['manual', 'api', 'broadcast', 'schedule', 'bot', 'system'], true)) {
        $source = 'manual';
    }

    $matchedReplyId = null;
    if (!empty($body['matched_reply_id'])) {
        $matchedReplyId = (int) $body['matched_reply_id'];
    }

    $messageId = Repo::messages()->insertFromGateway([
        'device_id'        => (int) $device['id'],
        'direction'        => $direction,
        'sender_jid'       => $senderJid,
        'chat_jid'         => $chatJid,
        'sender_phone'     => Validate::str($body, 'sender_phone', '') ?: Validate::normalizePhone($senderJid),
        'sender_name'      => Validate::str($body, 'sender_name', '') ?: null,
        'text'             => Validate::str($body, 'text', ''),
        'message_type'     => Validate::str($body, 'message_type', 'text'),
        'is_reply'         => Validate::bool($body, 'is_reply') ? 1 : 0,
        'matched_reply_id' => $matchedReplyId,
        'source'           => $source,
        'status'           => $direction === 'in' ? 'received' : 'sent',
        'wa_message_id'    => Validate::str($body, 'wa_message_id', '') ?: null,
        'queue_id'         => !empty($body['queue_id']) ? (int) $body['queue_id'] : null,
    ]);

    if ($direction === 'in') {
        Repo::contacts()->upsertFromMessage([
            'jid'            => $senderJid,
            'sender_name'    => Validate::str($body, 'sender_name', ''),
            'sender_phone'   => Validate::str($body, 'sender_phone', '') ?: Validate::normalizePhone($senderJid),
            'chat_jid'       => $chatJid,
            'message_type'   => Validate::str($body, 'message_type', 'text'),
        ]);

        // Grup disimpan dengan JID grupnya sendiri, bukan JID pengirim. Tanpa
        // ini grup tidak pernah punya nama di daftar Percakapan.
        if (strpos($chatJid, '@g.us') !== false) {
            $chatName = Validate::str($body, 'chat_name', '');
            if ($chatName !== '') {
                Repo::contacts()->upsertFromMessage([
                    'jid'            => $chatJid,
                    'sender_name'    => $chatName,
                    'sender_phone'   => null,
                    'chat_jid'       => $chatJid,
                    'message_type'   => 'system',
                ]);
            }
        }
    }

    ApiResponse::ok(['message_id' => $messageId], null, 201);
});

// Node mengirim daftar nama grup sekali saat sambungan terbuka. Tanpa ini,
// grup yang belum pernah kirim pesan baru tidak punya nama di Percakapan.
$R->post('/api/v1/gateway/events/chats', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }
    if (Repo::devices()->findByCode($code) === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    // Batasi jumlah per request supaya satu panggilan tidak membebani DB.
    $chats = is_array($body['chats'] ?? null) ? array_slice($body['chats'], 0, 1000) : [];
    $saved = Repo::contacts()->upsertGroupNames($chats);

    ApiResponse::ok(['saved' => $saved]);
});

$R->get('/api/v1/gateway/replies/{code}', function (array $p): void {
    $code = Validate::deviceCode((string) $p['code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::ok([]);
    }

    ApiResponse::ok(Repo::replies()->activeForDevice((int) $device['id']));
});

// ===================== SETTINGS & AUDIT ===================================

$R->get('/api/v1/settings', function (array $p): void {
    Auth::requireAdmin();
    $all = Settings::all();

    // Jangan pernah kirim NODE_API_TOKEN lewat endpoint ini
    unset($all['NODE_API_TOKEN']);

    ApiResponse::ok($all);
});

$R->put('/api/v1/settings', function (array $p): void {
    Auth::requireAdmin();
    $body = Validate::body();

    $allowed = Settings::writableKeys();
    $errors  = Validate::rejectUnknown($body, $allowed);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $saved = [];
    foreach ($body as $k => $v) {
        $val = is_scalar($v) ? (string) $v : '';
        Settings::set((string) $k, $val);
        $saved[(string) $k] = $val;
    }

    Audit::log('settings.updated', 'settings', null, ['keys' => array_keys($saved)]);
    ApiResponse::ok($saved);
});

$R->get('/api/v1/audit-logs', function (array $p): void {
    Auth::requireAdmin();
    $q = Validate::query();

    $limit  = max(1, min(200, Validate::int($q, 'limit', 50)));
    $offset = max(0, Validate::int($q, 'offset', 0));

    $filters = [];
    foreach (['action', 'entity', 'user_id', 'date_from', 'date_to'] as $f) {
        if (!empty($q[$f])) {
            $filters[$f] = $q[$f];
        }
    }

    $res = Audit::paginate($limit, $offset, $filters);

    ApiResponse::ok($res['items'], [
        'total'   => $res['total'],
        'limit'   => $limit,
        'offset'  => $offset,
        'has_more'=> ($offset + $limit) < $res['total'],
    ]);
});

$R->get('/api/v1/dashboard/summary', function (array $p): void {
    ApiResponse::ok(Repo::dashboardSummary());
});

$R->get('/api/v1/commands', function (array $p): void {
    Auth::requireAdmin();
    $q     = Validate::query();
    $limit = max(1, min(200, Validate::int($q, 'limit', 50)));

    $res = Repo::commands()->list($limit, Validate::int($q, 'status', 0) !== 0 ? Validate::str($q, 'status', '') : null);

    ApiResponse::ok($res['items'], ['total' => $res['total']]);
});

// ===================== CRON ===============================================

// Handler closure tidak selalu bisa melihat variabel top-level api.php, jadi
// nilai yang dipakai handler diambil dari sumbernya sendiri di dalam
// handler - bukan dari $CFG/ variabel luar scope.
$R->post('/api/v1/cron/retention', function (array $p): void {
    // Auth: header X-Cron-Token (bukan session, dipanggil dari cPanel cron)
    //
    // Config dibaca DI DALAM handler, bukan memakai $CFG dari scope luar.
    // Handler closure tidak selalu bisa melihat variabel top-level api.php -
    // dulu $CFG terbaca sebagai kosong di sini, sehingga endpoint diam-diam
    // menolak semua token. Pola ini rapuh di file mana pun, jadi setiap
    // nilai yang dipakai handler sebaiknya diambil dari sumbernya sendiri.
    $cfg      = require __DIR__ . '/config.php';
    $sent     = $_SERVER['HTTP_X_CRON_TOKEN'] ?? '';
    $expected = (string) ($cfg['cron_token'] ?? '');

    // Token contoh dari config hanya ada di file config. Kalau dibiarkan,
    // siapa pun yang bisa membaca source punya akses ke cron - dan cron
    // bisa menghapus seluruh riwayat. Jadi nilainya ditolak secara
    // eksplisit, bukan sekadar "tidak sengaja cocok".
    if ($expected === 'GANTI-DENGAN-TOKEN-RANDOM-SOBEL' || strlen($expected) < 32) {
        error_log('[cron] cron_token di config.php belum diganti. Endpoint dinonaktifkan.');
        ApiResponse::forbidden('cron_token belum dikonfigurasi. Set cron_token di config.php.');
    }

    if ($sent === '' || !hash_equals($expected, $sent)) {
        ApiResponse::unauthorized('Token cron tidak valid.');
    }

    $days = Settings::getInt('RETENTION_DAYS', 0);
    $result = ['retention_days' => $days, 'messages_deleted' => 0, 'rate_limit_deleted' => 0];

    // Default 0 = simpan selamanya, tidak ada yang dihapus
    if ($days > 0) {
        $result['messages_deleted'] = Repo::messages()->purgeOlderThan($days);
    }

    $result['rate_limit_deleted'] = RateLimit::purgeOldWindows(10);
    $result['queue_cancelled']    = Repo::queue()->cancelStale(3600);

    // command_queue juga harus dipurge, kalau tidak tabel ini tumbuh tanpa
    // batas - satu device yang bermasalah bisa menghasilkan ribuan row.
    $result['commands_purged']    = Repo::commands()->purgeOld(7);

    // Jadwal yang sudah selesai ikut dibersihkan. Tanpa ini tabel
    // scheduled_messages tumbuh tanpa batas: satu import 500 baris setiap
    // hari akan menumpuk ribuan baris yang tidak pernah dibaca lagi.
    $result['schedules_deleted']  = Repo::schedules()->purgeFinished(30);

    ApiResponse::ok($result);
});

// ---------------------------------------------------------------------------
// Dispatch
// ---------------------------------------------------------------------------

try {
    $R->dispatch($method, $path, []);
} catch (ConflictException $e) {
    ApiResponse::fail($e->getMessage(), 409);
} catch (ApiException $e) {
    ApiResponse::fail($e->getMessage(), $e->status());
} catch (Throwable $e) {
    ApiResponse::exception($e);
}