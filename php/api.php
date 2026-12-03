<?php
declare(strict_types=1);

define('APP_SECURE', true);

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

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigin = '';
if ($origin !== '') {
    if (
        $origin === 'https://wablast.mikro.co.id'
        || $origin === 'https://web.whatsapp.com'
        || strpos($origin, 'chrome-extension://') === 0
    ) {
        $allowedOrigin = $origin;
    }
}
if ($allowedOrigin !== '') {
    header("Access-Control-Allow-Origin: $allowedOrigin");
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-CSRF-Token, X-Extension-Key, X-Client-Platform');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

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
require_once $BASE . '/lib/device_id.php';
require_once $BASE . '/lib/auth.php';
require_once $BASE . '/lib/apitoken.php';
require_once $BASE . '/lib/audit.php';
require_once $BASE . '/lib/router.php';
require_once $BASE . '/lib/repository.php';
require_once $BASE . '/lib/schedule.php';
require_once $BASE . '/lib/template.php';
require_once $BASE . '/lib/xlsx.php';
require_once $BASE . '/lib/google_auth.php';
require_once $BASE . '/lib/paywuz.php';
require_once $BASE . '/lib/blast_migration.php';
require_once $BASE . '/lib/blast_repo.php';
require_once $BASE . '/lib/campaign_dispatch.php';
require_once $BASE . '/lib/maintenance.php';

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
$isLoginPath    = ($path === '/api/v1/auth/login' || $path === '/api/v1/auth/google' || $path === '/api/v1/auth/license-verify');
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
    $rateLimitAll(RateLimit::PROFILE_LOGIN, ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . Validate::str(Validate::body(), 'username', 'google'));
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
    '/api/v1/auth/google',
    '/api/v1/auth/google/config',
    '/api/v1/auth/license-verify',
    '/api/v1/billing/webhook',
    '/api/v1/billing/config',
    '/api/v1/app/customizer',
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
$hasBearerAuth = (Auth::extractBearerToken() !== null);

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
    $sessionUser = Auth::require();
    if ($requiresCsrf && !$hasBearerAuth) {
        Auth::requireCsrf();
    }
    // Freeze Guard: Lindungi integritas database saat mode maintenance aktif
    MaintenanceGuard::enforce($sessionUser, $method, $path);
}

// ---------------------------------------------------------------------------
// Route table
// ---------------------------------------------------------------------------

$R = Router::make();

// Rute dipisah per area di php/routes/. Setiap file memakai $R dari sini.
foreach (['auth', 'devices', 'replies', 'messages', 'contacts', 'send', 'schedule', 'gateway', 'settings', 'cron', 'blast', 'servers', 'sessions_backup', 'reports', 'billing', 'app_customizer', 'judol', 'tracker', 'inbox'] as $__routeFile) {
    require __DIR__ . '/routes/' . $__routeFile . '.php';
}
unset($__routeFile);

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