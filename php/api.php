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
    }

    ApiResponse::ok(['message_id' => $messageId], null, 201);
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