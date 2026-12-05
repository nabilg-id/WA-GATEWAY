<?php
// Rute auth. Auth: login, logout, register, csrf, profil.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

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

    Audit::log('login.success', 'users', (string) ($_SESSION['user_id'] ?? ''), [
        'username' => $username,
        'platform' => detect_register_platform(),
    ]);
    try {
        require_once __DIR__ . '/../lib/device_tracker.php';
        DeviceTracker::record((int) ($_SESSION['user_id'] ?? 0), 'login');
        if (detect_register_platform() === 'Chrome Ext') {
            Repo::devices()->touchExtensionDevice((int) ($_SESSION['user_id'] ?? 0));
        }
    } catch (\Throwable $e) {
    }

    $user = Auth::user();
    $userId = (int) $user['id'];
    $uRow = Db::fetchOne('SELECT api_token, phone, subscription_tier, subscription_until FROM users WHERE id = ? LIMIT 1', [$userId]);
    $apiToken = !empty($uRow['api_token']) ? (string) $uRow['api_token'] : ApiToken::rotate($userId);
    $quotaStats = RateLimit::getQuotaStats($user);

    ApiResponse::ok([
        'user'  => [
            'id'                 => $userId,
            'username'           => $user['username'],
            'full_name'          => $user['full_name'],
            'phone'              => $uRow['phone'] ?? ($user['phone'] ?? ''),
            'role'               => $user['role'],
            'subscription_tier'  => $user['subscription_tier'] ?? ($uRow['subscription_tier'] ?? 'demo'),
            'subscription_until' => $user['subscription_until'] ?? ($uRow['subscription_until'] ?? null),
            'is_pro'             => Auth::hasProAccess($user),
        ],
        'quota'     => $quotaStats,
        'api_token' => $apiToken,
        'csrf'      => Auth::csrfToken(),
    ]);
});

function detect_register_platform(): string
{
    $hdr = strtolower(trim((string) ($_SERVER['HTTP_X_APP_PLATFORM'] ?? '')));
    $clientHdr = strtolower(trim((string) ($_SERVER['HTTP_X_CLIENT_PLATFORM'] ?? '')));
    if ($hdr === 'android' || $hdr === 'flutter' || $clientHdr === 'android' || $clientHdr === 'flutter') {
        return 'Android';
    }
    if (
        $hdr === 'extension' || $hdr === 'chrome-extension'
        || $clientHdr === 'extension' || $clientHdr === 'chrome-extension'
        || Auth::isExtensionRequest()
    ) {
        return 'Chrome Ext';
    }
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (stripos($ua, 'Dart/') !== false) {
        return 'Android';
    }
    return 'Website';
}

$R->post('/api/v1/auth/register', function (array $p): void {
    $body = Validate::body();

    // Field role TIDAK ada di daftar yang diizinkan. Kalau ikut diterima,
    // pemanggil bisa menulis role=admin dan mengambil alih dashboard.
    $errors = Validate::rejectUnknown(
        $body,
        ['username', 'password', 'phone', 'full_name', 'gender', 'birth_date', 'accepted_terms'],
        ['username', 'password', 'phone', 'accepted_terms']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }
    if (!Validate::bool($body, 'accepted_terms', false)) {
        ApiResponse::validation(['fields' => ['accepted_terms' => 'Persetujuan Syarat & Ketentuan wajib dicentang.']]);
    }

    $username  = trim(Validate::str($body, 'username'));
    $password  = (string) ($body['password'] ?? '');
    $phone     = trim((string) Validate::str($body, 'phone'));
    $fullName  = mb_substr(trim(Validate::str($body, 'full_name')), 0, 128);
    $gender    = isset($body['gender']) ? trim((string) $body['gender']) : null;
    $birthDate = isset($body['birth_date']) ? trim((string) $body['birth_date']) : null;
    $ip        = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $res = Auth::register($username, $password, $fullName, $gender, $birthDate, $phone, true);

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
        'platform' => detect_register_platform(),
    ]);
    try {
        require_once __DIR__ . '/../lib/device_tracker.php';
        DeviceTracker::record((int) $res['id'], 'register');
    } catch (\Throwable $e) {
    }

    // Password dan hash TIDAK ikut dibalas. Role dibalas supaya UI bisa
    // memberi tahu user pertama bahwa dia jadi admin.
    ApiResponse::ok([
        'user' => [
            'id'        => $res['id'],
            'username'  => $username,
            'phone'     => $res['phone'] ?? null,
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
    // Bawaan terbuka, bisa ditutup admin lewat Pengaturan > Operasional
    // (ALLOW_REGISTER). Saklarnya ditegakkan di Auth::register() sendiri -
    // nilai 'open' di sini hanya untuk UI, menyembunyikan form tidak pernah
    // jadi satu-satunya pertahanan.
    $total = (int) Db::fetchValue('SELECT COUNT(*) FROM users');

    ApiResponse::ok([
        'open'       => Auth::registrationAllowed(),
        'first_user' => ($total === 0),
    ]);
});

// ===================== GOOGLE OAUTH =======================================

$R->get('/api/v1/auth/google/config', function (array $p): void {
    $cfg = GoogleAuth::getConfig();
    ApiResponse::ok([
        'enabled'   => ($cfg['client_id'] !== ''),
        'client_id' => $cfg['client_id'],
    ]);
});

$R->post('/api/v1/auth/google', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, [
        'credential', 'code', 'redirect_uri', 'action',
        'username', 'full_name', 'phone', 'gender', 'birth_date', 'accepted_terms'
    ]);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $action = trim(Validate::str($body, 'action'));
    if (in_array($action, ['', 'auto', 'register'], true) && !Validate::bool($body, 'accepted_terms', false)) {
        ApiResponse::validation(['fields' => ['accepted_terms' => 'Persetujuan Syarat & Ketentuan wajib dicentang.']]);
    }

    $credential  = trim(Validate::str($body, 'credential'));
    $code        = trim(Validate::str($body, 'code'));
    $redirectUri = trim(Validate::str($body, 'redirect_uri'));
    $action      = trim(Validate::str($body, 'action')); // 'auto' | 'login' | 'register'
    if ($action === '') {
        $action = 'auto';
    }
    $ip          = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if ($credential === '' && $code === '') {
        ApiResponse::validation(['fields' => ['credential' => 'ID Token (credential) atau authorization code wajib diisi.']]);
    }

    // 1. Verifikasi ID Token atau Code
    if ($credential !== '') {
        $verify = GoogleAuth::verifyIdToken($credential);
    } else {
        $verify = GoogleAuth::exchangeCode($code, $redirectUri);
    }

    if (!$verify['ok']) {
        Audit::log('login.google.rejected', 'users', null, [
            'ip'    => $ip,
            'error' => $verify['error'],
        ]);
        ApiResponse::fail($verify['error'], 401);
    }

    // 2. Extra data untuk registrasi
    $extra = [
        'username'   => trim(Validate::str($body, 'username')),
        'full_name'  => trim(Validate::str($body, 'full_name')),
        'phone'      => trim(Validate::str($body, 'phone')),
        'gender'     => trim(Validate::str($body, 'gender')),
        'birth_date' => trim(Validate::str($body, 'birth_date')),
        'accepted_terms' => Validate::bool($body, 'accepted_terms', false),
    ];

    // 3. Login atau register
    $login = GoogleAuth::loginOrRegister($verify['data'], $ip, $action, $extra);
    if (!$login['ok']) {
        if (!empty($login['unregistered'])) {
            ApiResponse::fail($login['error'], 404, [
                'unregistered'   => true,
                'google_profile' => $login['profile'] ?? [],
            ]);
        }
        if (!empty($login['fields'])) {
            ApiResponse::validation(['fields' => $login['fields']]);
        }
        ApiResponse::fail($login['error'], 403);
    }

    $userId = (int) $login['user']['id'];
    if ($action === 'register' || !empty($login['registered'])) {
        Audit::log('register.success', 'users', (string) $userId, [
            'username' => $login['user']['username'] ?? '',
            'role'     => $login['user']['role'] ?? 'admin',
            'ip'       => $ip,
            'platform' => detect_register_platform(),
            'method'   => 'google',
        ]);
    }
    try {
        require_once __DIR__ . '/../lib/device_tracker.php';
        $trackAction = ($action === 'register' || !empty($login['registered'])) ? 'register_google' : 'login_google';
        DeviceTracker::record($userId, $trackAction);
        if (detect_register_platform() === 'Chrome Ext') {
            Repo::devices()->touchExtensionDevice($userId, $login['user']['phone'] ?? null);
        }
    } catch (\Throwable $e) {
    }
    $uRow = Db::fetchOne('SELECT id, api_token, phone, subscription_tier, subscription_until, role, owner_id, status FROM users WHERE id = ? LIMIT 1', [$userId]);
    $apiToken = !empty($uRow['api_token']) ? (string) $uRow['api_token'] : ApiToken::rotate($userId);
    $effGoogleUser = $uRow ? Auth::paketEfektif($uRow) : $login['user'];
    $quotaStats = RateLimit::getQuotaStats($effGoogleUser);

    ApiResponse::ok([
        'user' => [
            'id'                 => $userId,
            'username'           => $login['user']['username'],
            'full_name'          => $login['user']['full_name'],
            'phone'              => $uRow['phone'] ?? '',
            'role'               => $login['user']['role'],
            'subscription_tier'  => $effGoogleUser['subscription_tier'] ?? 'demo',
            'subscription_until' => $effGoogleUser['subscription_until'] ?? null,
            'is_pro'             => Auth::hasProAccess($effGoogleUser),
        ],
        'quota'     => $quotaStats,
        'api_token' => $apiToken,
        'csrf'      => Auth::csrfToken(),
    ]);
});

$R->post('/api/v1/auth/logout', function (array $p): void {
    Auth::logout();
    ApiResponse::ok(['message' => 'Berhasil logout.']);
});

$R->post('/api/v1/auth/logout-all', function (array $p): void {
    $user = Auth::require();
    Auth::requireCsrf();
    $uid = (int) $user['id'];
    ApiToken::rotate($uid);
    Audit::log('auth.logout_all', 'users', (string) $uid, []);
    Auth::logout();
    ApiResponse::ok(['message' => 'Semua sesi di Web, Ekstensi Chrome, dan Mobile telah diputus.']);
});

/**
 * Verifikasi Lisensi & Akun Universal Multi-Platform (Extension, Web, Mobile).
 * Mendukung login via token lisensi (api_token) atau kredensial (username/phone + password).
 * Mengembalikan status paket efektif (pro/lifetime/demo), expiry, dan token akses.
 */
$R->post('/api/v1/auth/license-verify', function (array $p): void {
    $body = Validate::body();

    $token    = isset($body['token']) ? trim((string) $body['token']) : '';
    $account  = isset($body['username']) ? trim((string) $body['username']) : (isset($body['phone']) ? trim((string) $body['phone']) : '');
    $password = (string) ($body['password'] ?? '');
    $ip       = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $user = null;

    if ($token !== '' && preg_match('/^[a-f0-9]{32,64}$/', $token) === 1) {
        $user = Db::fetchOne(
            'SELECT id, username, full_name, phone, email, role, status,
                    subscription_tier, subscription_until, api_token
             FROM users WHERE api_token = ? AND status = ? LIMIT 1',
            [$token, 'active']
        );
        if (!$user) {
            ApiResponse::fail('Token lisensi tidak valid atau kedaluwarsa. Silakan login ulang.', 401);
        }
    } elseif ($account !== '' && $password !== '') {
        $found = Db::fetchOne(
            'SELECT id, username, password_hash, role, status, failed_login_attempts, locked_until
             FROM users WHERE (username = ? OR phone = ?) LIMIT 1',
            [$account, $account]
        );

        $hash = $found['password_hash'] ?? '$2y$10$usesomesillystringforsalt0000000000000000000000000000000000';
        if ($found === null || !password_verify($password, $hash)) {
            if ($found !== null) {
                $attempts = (int) ($found['failed_login_attempts'] ?? 0) + 1;
                $lockedUntil = $attempts >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
                Db::query(
                    'UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?',
                    [$attempts >= 5 ? 0 : $attempts, $lockedUntil, (int) $found['id']]
                );
            }
            Audit::log('license.rejected', 'users', $found !== null ? (string) $found['id'] : null, ['account' => $account, 'ip' => $ip]);
            ApiResponse::fail('Username / No WhatsApp atau password salah.', 401);
        }

        if (($found['status'] ?? '') !== 'active') {
            ApiResponse::fail('Akun dinonaktifkan.', 403);
        }

        if (!empty($found['locked_until']) && strtotime((string) $found['locked_until']) > time()) {
            ApiResponse::fail('Akun terkunci karena percobaan gagal. Coba lagi nanti.', 429);
        }

        $user = Db::fetchOne(
            'SELECT id, username, full_name, phone, email, role, status,
                    subscription_tier, subscription_until, api_token
             FROM users WHERE id = ? LIMIT 1',
            [(int) $found['id']]
        );

        if (empty($user['api_token'])) {
            $user['api_token'] = ApiToken::rotate((int) $user['id']);
        }

        Db::query(
            'UPDATE users SET failed_login_attempts = 0, locked_until = NULL,
                    last_login_at = ?, last_login_ip = ? WHERE id = ?',
            [date('Y-m-d H:i:s'), $ip, (int) $user['id']]
        );
        Audit::log('license.login_success', 'users', (string) $user['id'], ['username' => $user['username'], 'ip' => $ip]);
    } else {
        ApiResponse::validation([
            'fields' => ['username' => 'Masukkan username / nomor WhatsApp dan password, atau token lisensi.']
        ]);
    }

    $paketEfektif = Auth::paketEfektif($user);
    $hasPro = Auth::hasProAccess($paketEfektif);
    try {
        Repo::devices()->touchExtensionDevice((int) $user['id'], isset($user['phone']) ? (string) $user['phone'] : null);
        if (Auth::isExtensionRequest()) {
            require_once __DIR__ . '/../lib/device_tracker.php';
            DeviceTracker::record((int) $user['id'], 'extension_verify');
        }
    } catch (\Throwable $e) {
    }
    $quotaUser = array_merge($user, $paketEfektif);
    $quotaStats = RateLimit::getQuotaStats($quotaUser);

    if (!$hasPro && (int) ($quotaStats['remaining'] ?? 1) <= 0) {
        ApiToken::rotate((int) $user['id']);
        $lim = (int) ($quotaStats['limit'] ?? 10);
        ApiResponse::fail(
            'Kuota paket Free (' . $lim . ' pesan) sudah habis - token lisensi tidak valid lagi. Silakan Upgrade ke Paket Pro.',
            403,
            [
                'upgrade_required' => true,
                'quota'            => $quotaStats,
                'checkout_url'     => 'https://wablast.mikro.co.id/app/checkout.php',
            ]
        );
    }

    ApiResponse::ok([
        'user' => [
            'id'        => (int) $user['id'],
            'username'  => $user['username'],
            'full_name' => $user['full_name'],
            'phone'     => $user['phone'] ?? null,
            'email'     => $user['email'] ?? null,
            'role'      => $user['role'],
        ],
        'token'              => $user['api_token'],
        'subscription_tier'  => $paketEfektif['subscription_tier'],
        'subscription_until' => $paketEfektif['subscription_until'] ?? null,
        'is_pro'             => $hasPro,
        'has_pro_access'     => $hasPro,
        'quota'              => $quotaStats,
        'dashboard_url'      => 'https://wablast.mikro.co.id/app/index.html',
        'checkout_url'       => 'https://wablast.mikro.co.id/app/checkout.php',
    ]);
});

/**
 * Klaim Free Trial Pro 7 Hari Gratis untuk user yang masih berada di Paket Free / Demo
 * dan belum pernah mengklaim trial sebelumnya.
 */
$R->post('/api/v1/auth/claim-trial', function (array $p): void {
    $user = Auth::require();
    Auth::requireCsrf();

    if ($user['role'] === 'superadmin') {
        ApiResponse::fail('Akun Superadmin sudah memiliki akses penuh seumur hidup.', 400);
    }
    if ($user['role'] === 'operator') {
        ApiResponse::forbidden('Akun operator mengikuti paket pemilik usaha.');
    }

    $raw = Db::fetchOne('SELECT id, subscription_tier, trial_claimed_at FROM users WHERE id = ?', [(int) $user['id']]);
    if (!$raw) {
        ApiResponse::notFound('User tidak ditemukan.');
    }

    if (($raw['subscription_tier'] ?? 'demo') !== 'demo') {
        ApiResponse::fail('Akun Anda sudah memiliki paket aktif (' . ($raw['subscription_tier'] ?? '') . ').', 400);
    }

    if (!empty($raw['trial_claimed_at'])) {
        ApiResponse::fail('Anda sudah pernah mengklaim Free Trial 7 Hari sebelumnya. Silakan upgrade ke Paket Pro untuk melanjutkan fitur premium.', 400);
    }

    $now = date('Y-m-d H:i:s');
    $until = date('Y-m-d H:i:s', strtotime('+7 days'));

    $affected = Db::query(
        "UPDATE users
         SET subscription_tier = 'pro',
             subscription_until = ?,
             trial_claimed_at = ?,
             subscription_max_devices = GREATEST(subscription_max_devices, 5),
             subscription_max_users = GREATEST(subscription_max_users, 10)
         WHERE id = ? AND subscription_tier = 'demo' AND trial_claimed_at IS NULL",
        [$until, $now, (int) $user['id']]
    )->rowCount();

    if ($affected === 0) {
        ApiResponse::fail('Free Trial Pro sudah pernah diklaim.', 400);
    }

    Audit::log('trial.claimed', 'users', (string) $user['id'], [
        'claimed_at' => $now,
        'until'      => $until,
    ]);

    ApiResponse::ok([
        'message' => 'Selamat! Free Trial Pro 7 Hari Anda berhasil diaktifkan.',
        'subscription_tier' => 'pro',
        'subscription_until' => $until,
        'trial_claimed_at' => $now,
    ]);
});

$R->get('/api/v1/auth/me', function (array $p): void {
    $user = Auth::require();
    $userId = (int) $user['id'];

    // Hitung pemakaian AI (kuota harian Gemini free tier: 1500 request/hari)
    $pakaiAi = Repo::messages()->aiUsage($userId);
    $todayAiHits = $pakaiAi['today'];
    $totalAiHits = $pakaiAi['total'];

    $dailyLimit = 1500;
    $pct = min(100, round(($todayAiHits / $dailyLimit) * 100, 1));

    $tokenRow = Db::fetchOne('SELECT api_token FROM users WHERE id = ? LIMIT 1', [$userId]);
    $apiToken = !empty($tokenRow['api_token']) ? (string) $tokenRow['api_token'] : ApiToken::rotate($userId);

    ApiResponse::ok([
        'id'         => $userId,
        'username'   => $user['username'],
        'full_name'  => $user['full_name'],
        'avatar_url' => $user['avatar_url'] ?? null,
        'business_name' => Auth::namaUsaha($user),
        'role'       => $user['role'],
        'api_token'  => $apiToken,
        'subscription_tier' => $user['subscription_tier'] ?? 'demo',
        'subscription_until'=> $user['subscription_until'] ?? null,
        'trial_claimed_at'  => $user['trial_claimed_at'] ?? null,
        'has_pro_access'    => Auth::hasProAccess($user),
        'quota'             => RateLimit::getQuotaStats($user),
        'trial_days_left'   => Auth::trialDaysLeft($user),
        'can_claim_trial'   => (($user['role'] ?? '') !== 'superadmin' && ($user['subscription_tier'] ?? 'demo') === 'demo' && empty($user['trial_claimed_at'])),
        'subscription_max_devices' => (int) ($user['subscription_max_devices'] ?? 1),
        'subscription_max_users'   => (int) ($user['subscription_max_users'] ?? 1),
        'created_at' => $user['created_at'] ?? null,
        'last_login' => $user['last_login_at'],
        'csrf'       => Auth::csrfToken(),
        // Boolean saja. Nilai kuncinya tidak boleh ikut ke browser.
        'gemini_key_set' => Auth::hasGeminiKey($userId),
        'ai_usage'       => [
            'today_hits'  => $todayAiHits,
            'total_hits'  => $totalAiHits,
            'daily_limit' => $dailyLimit,
            'percent'     => $pct,
            'is_limit'    => ($todayAiHits >= $dailyLimit),
        ],
    ]);
});

/**
 * Daftar user aktif, untuk dropdown pemilik device.
 *
 * Admin saja. Kolom api_token dan gemini_api_key TIDAK ikut - endpoint ini
 * hanya perlu nama untuk ditampilkan, dan sekali kirimkan kunci lewat
 * daftar user, satu request cukup untuk mengambil kunci semua orang.
 *
 * Kunci Gemini milik user yang sedang login tidak diambil dari sini.
 * /auth/me sudah melaporkan gemini_key_set, dan itu milik dia sendiri.
 */
$R->post('/api/v1/accounts/{id}/pindah-pemilik', function (array $p): void {
    $pelaku = Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['ke'], ['ke']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }
    $res = Auth::pindahPemilik((int) $p['id'], (int) $body['ke'], $pelaku);
    if (!$res['ok']) {
        ApiResponse::fail($res['error'], 409);
    }
    ApiResponse::ok(['dipindah' => $res['dipindah']]);
});

$R->delete('/api/v1/accounts/{id}', function (array $p): void {
    $pelaku = Auth::requireAdmin();
    Auth::requireCsrf();
    $res = Auth::hapusUser((int) $p['id'], $pelaku);
    if (!$res['ok']) {
        ApiResponse::fail($res['error'], 409);
    }
    ApiResponse::ok(['message' => 'User dihapus.']);
});

$R->get('/api/v1/users', function (array $p): void {
    $viewer = Auth::requireAdmin();

    // Admin hanya melihat dirinya dan operator miliknya; superadmin semua.
    $batas = '';
    $param = [];
    if ($viewer['role'] !== 'superadmin') {
        $batas = " AND (id = ? OR (owner_id = ? AND role = 'operator'))";
        $param = [(int) $viewer['id'], (int) $viewer['id']];
    }
    $rows = Db::fetchAll(
        "SELECT id, username, full_name, role
           FROM users
          WHERE status = 'active'{$batas}
          ORDER BY username ASC",
        $param
    );

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'        => (int) $r['id'],
            'username'  => $r['username'],
            'full_name' => $r['full_name'],
            'role'      => $r['role'],
        ];
    }

    ApiResponse::ok($out);
});

// ===========================================================================
// Kelola User (admin) - tambah/ubah user dari dashboard, BUKAN pendaftaran
// publik. Role boleh dipilih langsung di sini karena pemanggilnya sudah
// lolos Auth::requireAdmin(); endpoint pendaftaran publik (/auth/register)
// tidak pernah menerima role dari request.
// ===========================================================================

/** Semua user, apa pun statusnya - beda dari /users di atas (hanya active). */
function detect_platform_from_ua(string $ua): string
{
    if ($ua === '') {
        return 'Website';
    }
    if (stripos($ua, 'Dart/') !== false) {
        return 'Android';
    }
    if (stripos($ua, 'chrome-extension') !== false) {
        return 'Chrome Ext';
    }
    return 'Website';
}

$R->get('/api/v1/accounts', function (array $p): void {
    $viewer = Auth::requireAdmin();
    $list = Auth::daftarAkunUntuk($viewer);
    $platformMap = [];
    $lastMap = [];
    try {
        $regRows = Db::fetchAll(
            "SELECT * FROM audit_logs WHERE action IN ('register.success', 'register.google.success')"
        );
        foreach ($regRows as $rr) {
            $eid = (string) ($rr['entity_id'] ?? $rr['target_id'] ?? '');
            $raw = (string) ($rr['meta'] ?? $rr['details'] ?? $rr['detail'] ?? '');
            $det = json_decode($raw, true);
            $plat = (is_array($det) && !empty($det['platform']))
                ? (string) $det['platform']
                : detect_platform_from_ua((string) ($rr['user_agent'] ?? ''));
            if ($eid !== '') {
                $platformMap[$eid] = $plat;
            }
        }
        $actRows = Db::fetchAll(
            "SELECT user_id, action, user_agent, created_at FROM audit_logs WHERE user_id IS NOT NULL ORDER BY id DESC LIMIT 500"
        );
        foreach ($actRows as $ar) {
            $uid = (string) ($ar['user_id'] ?? '');
            if ($uid !== '' && !isset($lastMap[$uid])) {
                $actName = (string) ($ar['action'] ?? '');
                $platFromAct = (strpos($actName, 'extension') !== false || strpos($actName, 'license.') === 0)
                    ? 'Chrome Ext'
                    : detect_platform_from_ua((string) ($ar['user_agent'] ?? ''));
                $lastMap[$uid] = [
                    'last_action'    => $actName,
                    'last_platform'  => $platFromAct,
                    'last_active_at' => (string) ($ar['created_at'] ?? ''),
                ];
            }
        }
    } catch (\Throwable $e) {
    }
    $devMap = [];
    $msgMap = [];
    $staffMap = [];
    $geoMap = [];
    if (($viewer['role'] ?? '') === 'superadmin') {
        try {
            $dRows = Db::fetchAll("SELECT created_by, COUNT(*) AS total, SUM(CASE WHEN status = 'connected' THEN 1 ELSE 0 END) AS online FROM devices WHERE deleted_at IS NULL AND created_by IS NOT NULL GROUP BY created_by");
            foreach ($dRows as $dr) {
                $devMap[(string) $dr['created_by']] = [
                    'total'  => (int) ($dr['total'] ?? 0),
                    'online' => (int) ($dr['online'] ?? 0),
                ];
            }
            $mRows = Db::fetchAll("SELECT d.created_by, COUNT(*) AS sent FROM messages m INNER JOIN devices d ON d.id = m.device_id WHERE m.direction = 'out' AND d.created_by IS NOT NULL GROUP BY d.created_by");
            foreach ($mRows as $mr) {
                $msgMap[(string) $mr['created_by']] = (int) ($mr['sent'] ?? 0);
            }
            $sRows = Db::fetchAll("SELECT owner_id, COUNT(*) AS c FROM users WHERE role = 'operator' AND owner_id IS NOT NULL GROUP BY owner_id");
            foreach ($sRows as $sr) {
                $staffMap[(string) $sr['owner_id']] = (int) ($sr['c'] ?? 0);
            }
        } catch (\Throwable $e) {
        }
        try {
            $gRows = Db::fetchAll('SELECT user_id, ip_address, city, region, country, isp, device_type, device_model, os_name, browser_name, created_at FROM user_access_logs ORDER BY id DESC LIMIT 500');
            foreach ($gRows as $gr) {
                $uid = (string) ($gr['user_id'] ?? '');
                if ($uid !== '' && !isset($geoMap[$uid])) {
                    $locParts = array_values(array_filter([$gr['city'] ?? '', $gr['region'] ?? '', $gr['country'] ?? ''], static function ($v) {
                        return $v !== '' && $v !== 'Unknown';
                    }));
                    $devParts = array_values(array_filter([$gr['device_type'] ?? '', $gr['device_model'] ?? '', $gr['os_name'] ?? '', $gr['browser_name'] ?? ''], static function ($v) {
                        return $v !== '' && $v !== 'Unknown';
                    }));
                    $geoMap[$uid] = [
                        'ip'       => (string) ($gr['ip_address'] ?? ''),
                        'location' => $locParts ? implode(', ', $locParts) : (string) ($gr['country'] ?? ''),
                        'isp'      => (string) ($gr['isp'] ?? ''),
                        'device'   => $devParts ? implode(' · ', $devParts) : '',
                        'seen_at'  => (string) ($gr['created_at'] ?? ''),
                    ];
                }
            }
        } catch (\Throwable $e) {
        }
    }
    foreach ($list as &$item) {
        $uid = (string) ($item['id'] ?? '');
        $item['registered_from'] = $platformMap[$uid] ?? null;
        $last = $lastMap[$uid] ?? null;
        $item['last_action']    = $last['last_action'] ?? null;
        $item['last_platform']  = $last['last_platform'] ?? null;
        $item['last_active_at'] = $last['last_active_at'] ?? null;
        $dv = $devMap[$uid] ?? ['total' => 0, 'online' => 0];
        $item['device_count']   = $dv['total'];
        $item['device_online']  = $dv['online'];
        $item['messages_sent']  = $msgMap[$uid] ?? 0;
        $item['staff_count']    = $staffMap[$uid] ?? 0;
        $geo = $geoMap[$uid] ?? null;
        $item['last_ip']        = $geo['ip'] ?? null;
        $item['last_location']  = $geo['location'] ?? null;
        $item['last_isp']       = $geo['isp'] ?? null;
        $item['last_device']    = $geo['device'] ?? null;
    }
    unset($item);
    ApiResponse::ok($list);
});

$R->get('/api/v1/accounts/{id}/activity', function (array $p): void {
    Auth::requireSuperAdmin();
    $uid = (int) $p['id'];
    $rows = Db::fetchAll(
        'SELECT id, action, entity, entity_id, ip_address, user_agent, meta, created_at
           FROM audit_logs
          WHERE user_id = ?
          ORDER BY id DESC
          LIMIT 50',
        [$uid]
    );
    ApiResponse::ok(['items' => $rows]);
});

$R->get('/api/v1/superadmin/users/{id}/messages', function (array $p): void {
    Auth::requireSuperAdmin();
    $uid = (int) $p['id'];
    $q = Validate::query();
    $limit = Validate::limit($q, 30, 100);
    $offset = max(0, (int) ($q['offset'] ?? 0));
    $direction = strtolower(trim((string) ($q['direction'] ?? 'all')));

    $where = [
        'd.created_by = ?',
        "(m.text IS NULL OR m.text NOT LIKE '%FEEDBACK BROADCAST MASUK%')",
    ];
    $params = [$uid];
    if ($direction === 'out' || $direction === 'in') {
        $where[] = 'm.direction = ?';
        $params[] = $direction;
    }
    $whereSql = implode(' AND ', $where);

    $total = (int) Db::fetchValue(
        "SELECT COUNT(*)
           FROM messages m
           INNER JOIN devices d ON d.id = m.device_id
          WHERE {$whereSql}",
        $params
    );

    $rows = Db::fetchAll(
        "SELECT m.*, d.name AS device_name, d.device_code
           FROM messages m
           INNER JOIN devices d ON d.id = m.device_id
          WHERE {$whereSql}
          ORDER BY m.id DESC
          " . Db::limit($limit, $offset),
        $params
    );

    ApiResponse::ok([
        'items'  => $rows,
        'total'  => $total,
        'limit'  => $limit,
        'offset' => $offset,
    ]);
});

$R->get('/api/v1/superadmin/messages', function (): void {
    Auth::requireSuperAdmin();
    $q = Validate::query();
    $limit = Validate::limit($q, 25, 100);
    $offset = max(0, (int) ($q['offset'] ?? 0));
    $direction = strtolower(trim((string) ($q['direction'] ?? 'all')));
    $search = trim((string) ($q['search'] ?? ''));

    $where = ["(m.text IS NULL OR m.text NOT LIKE '%FEEDBACK BROADCAST MASUK%')"];
    $params = [];

    if ($direction === 'out' || $direction === 'in') {
        $where[] = 'm.direction = ?';
        $params[] = $direction;
    }
    if ($search !== '') {
        $like = '%' . $search . '%';
        $where[] = '(m.phone LIKE ? OR m.chat_jid LIKE ? OR m.text LIKE ? OR d.name LIKE ? OR d.device_code LIKE ? OR u.username LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }

    $whereSql = implode(' AND ', $where);

    $total = (int) Db::fetchValue(
        "SELECT COUNT(*)
           FROM messages m
           INNER JOIN devices d ON d.id = m.device_id
           LEFT JOIN users u ON u.id = d.created_by
          WHERE {$whereSql}",
        $params
    );

    $rows = Db::fetchAll(
        "SELECT m.*, d.name AS device_name, d.device_code, u.username AS owner_username
           FROM messages m
           INNER JOIN devices d ON d.id = m.device_id
           LEFT JOIN users u ON u.id = d.created_by
          WHERE {$whereSql}
          ORDER BY m.id DESC
          " . Db::limit($limit, $offset),
        $params
    );

    ApiResponse::ok([
        'items'  => $rows,
        'total'  => $total,
        'limit'  => $limit,
        'offset' => $offset,
    ]);
});

$R->post('/api/v1/accounts/{id}/block', function (array $p): void {
    $curUser = Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $uid = (int) $p['id'];
    if ($uid === (int) $curUser['id']) {
        ApiResponse::fail('Tidak dapat memblokir akun sendiri.', 400);
    }
    $target = Db::fetchOne('SELECT id, username, role FROM users WHERE id = ? LIMIT 1', [$uid]);
    if ($target === null) {
        ApiResponse::notFound('User tidak ditemukan.');
    }
    if ($target['role'] === 'superadmin') {
        ApiResponse::forbidden('Tidak dapat memblokir Super Admin.');
    }
    Db::query("UPDATE users SET status = 'disabled', api_token = NULL WHERE id = ?", [$uid]);
    Db::query("UPDATE devices SET status = 'disconnected' WHERE created_by = ? AND deleted_at IS NULL", [$uid]);
    Audit::log('user.blocked', 'users', (string) $uid, ['username' => $target['username']]);
    ApiResponse::ok(['message' => 'User diblokir.', 'status' => 'disabled']);
});

$R->post('/api/v1/accounts/{id}/unblock', function (array $p): void {
    Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $uid = (int) $p['id'];
    $target = Db::fetchOne('SELECT id, username FROM users WHERE id = ? LIMIT 1', [$uid]);
    if ($target === null) {
        ApiResponse::notFound('User tidak ditemukan.');
    }
    Db::query("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
    Audit::log('user.unblocked', 'users', (string) $uid, ['username' => $target['username']]);
    ApiResponse::ok(['message' => 'Blokir user dibuka.', 'status' => 'active']);
});

$R->post('/api/v1/accounts', function (array $p): void {
    $curUser = Auth::requireAdmin();
    Auth::requireCsrf();

    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['username', 'password', 'full_name', 'role', 'subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users'],
        ['username', 'password', 'role']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    // Kuota operator per admin pembuat. Superadmin tidak dibatasi. Kuota hanya
    // berlaku saat membuat operator; membuat admin lain tidak dihitung di sini.
    $roleDiminta = (string) ($body['role'] ?? '');
    if (!Auth::bolehBuatRole($curUser, $roleDiminta)) {
        ApiResponse::forbidden('Admin hanya bisa menambah user dengan role operator (karyawan).');
    }
    if (Auth::memintaUbahPaket($body) && !Auth::bolehKelolaPaket($curUser)) {
        ApiResponse::forbidden('Paket, batas perangkat, dan batas staf hanya bisa diatur Super Admin.');
    }
    $paket = [];
    foreach (['subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users'] as $k) {
        if (array_key_exists($k, $body)) {
            $paket[$k] = $body[$k];
        }
    }
    $username    = trim(Validate::str($body, 'username'));
    $password    = (string) ($body['password'] ?? '');
    $namaLengkap = mb_substr(trim(Validate::str($body, 'full_name', '')), 0, 128);
    if ($curUser['role'] !== 'superadmin' && $roleDiminta === 'operator') {
        // Kuota dicek dan dikunci dalam satu transaksi, supaya tidak bisa terlewati
        // oleh dua permintaan yang datang bersamaan.
        $res = Auth::buatOperatorBerkuota($curUser, $username, $password, $namaLengkap, $paket);
        if (isset($res['kuota'])) {
            ApiResponse::fail("Batas kuota staf karyawan Anda telah tercapai ({$res['kuota']} pengguna). Silakan hubungi Super Admin untuk penambahan kuota.", 403);
        }
    } else {
        $res = Auth::createByAdmin($username, $password, $namaLengkap, (string) ($body['role'] ?? ''), (int) $curUser['id'], $paket);
    }
    if (!$res['ok']) {
        if (!empty($res['fields'])) {
            ApiResponse::validation(['fields' => $res['fields']]);
        }
        ApiResponse::fail($res['error'], 422);
    }

    Audit::log('user.created', 'users', (string) $res['id'], ['role' => $res['role']]);
    ApiResponse::ok(['id' => $res['id'], 'role' => $res['role']]);
});

$R->put('/api/v1/accounts/{id}', function (array $p): void {
    $curUser = Auth::requireAdmin();
    Auth::requireCsrf();

    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['full_name', 'role', 'status', 'new_password', 'subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $target = Db::fetchOne('SELECT id, role, owner_id FROM users WHERE id = ? LIMIT 1', [(int) $p['id']]);
    if ($target === null) {
        ApiResponse::fail('User tidak ditemukan.', 404);
    }
    if (!Auth::bolehKelolaAkun($curUser, $target)) {
        ApiResponse::forbidden('Admin hanya bisa mengubah operator yang dibuatnya sendiri.');
    }
    if (array_key_exists('role', $body) && !Auth::bolehBuatRole($curUser, (string) $body['role'])) {
        ApiResponse::forbidden('Admin hanya bisa memberi role operator.');
    }
    if (Auth::memintaUbahPaket($body) && !Auth::bolehKelolaPaket($curUser)) {
        ApiResponse::forbidden('Paket, batas perangkat, dan batas staf hanya bisa diatur Super Admin.');
    }

    $fields = [];
    foreach (['full_name', 'role', 'status', 'new_password', 'subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users'] as $k) {
        if (array_key_exists($k, $body)) {
            $fields[$k] = $body[$k];
        }
    }

    $res = Auth::updateByAdmin((int) $p['id'], $fields);
    if (!$res['ok']) {
        if (!empty($res['fields'])) {
            ApiResponse::validation(['fields' => $res['fields']]);
        }
        ApiResponse::fail($res['error'], 422);
    }

    Audit::log('user.updated', 'users', (string) $p['id'], ['fields' => array_keys($fields)]);
    ApiResponse::ok(['message' => 'User diperbarui.']);
});

/**
 * Simpan atau hapus API key Gemini milik user yang sedang login.
 *
 * Tidak ada endpoint untuk membaca kunci milik orang lain: kuncinya
 * mengikuti session, bukan parameter. Itu yang membuat "kunci device A
 * memakai kuota orang B" tidak mungkin terjadi lewat dashboard.
 */
$R->put('/api/v1/auth/gemini-key', function (array $p): void {
    $user  = Auth::require();
    Auth::requireCsrf();
    $body  = Validate::body();
    // Tidak ada field yang wajib: operator boleh mengirim api_key saja
    // (simpan) ATAU clear saja (hapus). Meminta keduanya sebagai wajib
    // akan menolak kedua bentuk di atas, jadi daftar required-nya kosong.
    $errors = Validate::rejectUnknown($body, ['api_key', 'clear']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $userId = (int) $user['id'];

    if (!empty($body['clear'])) {
        Auth::setGeminiKey($userId, null);
        // Detail audit sengaja kosong: nilai kuncinya tidak boleh masuk log.
        Audit::log('users.gemini_key_updated', 'users', (string) $userId, []);
        ApiResponse::ok(['gemini_key_set' => false]);
    }

    $key = trim((string) ($body['api_key'] ?? ''));

    // String kosong ditolak, bukan disimpan. Kunci kosong akan lolos ke
    // Gemini dan setiap jawabannya jadi 400 - bot hidup tapi tidak pernah
    // bisa menjawab, dan itu jauh lebih sulit dideteksi daripada
    // "tidak ada kunci".
    if ($key === '') {
        ApiResponse::validation(['fields' => ['api_key' => 'API key wajib diisi.']]);
    }
    if (mb_strlen($key) < 20 || mb_strlen($key) > 255) {
        ApiResponse::validation(['fields' => ['api_key' => 'Panjang API key tidak wajar.']]);
    }

    Auth::setGeminiKey($userId, $key);
    Audit::log('users.gemini_key_updated', 'users', (string) $userId, []);

    ApiResponse::ok(['gemini_key_set' => true]);
});

/**
 * Lihat kunci Gemini milik SENDIRI setelah memasukkan password.
 *
 * Id user diambil dari session, tidak ada parameter id: kunci orang lain
 * tidak bisa dibaca lewat sini. Rate limit memakai profil login supaya
 * endpoint ini tidak jadi jalan menebak password tanpa batas.
 */
$R->post('/api/v1/auth/gemini-key/reveal', function (array $p): void {
    $user = Auth::require();
    Auth::requireCsrf();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['password'], ['password']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $userId = (int) $user['id'];
    $rl = RateLimit::hit(RateLimit::PROFILE_LOGIN, 'gemini-reveal:' . $userId);
    if (!$rl['allowed']) {
        ApiResponse::fail('Terlalu banyak percobaan. Coba lagi dalam ' . $rl['retry_after'] . ' detik.', 429);
    }

    $res = Auth::revealGeminiKey($userId, (string) $body['password']);
    if ($res['reason'] === 'bad_password') {
        Audit::log('users.gemini_key_reveal_failed', 'users', (string) $userId, []);
        ApiResponse::fail('Password salah.', 422);
    }
    if ($res['reason'] === 'no_key') {
        ApiResponse::fail('Kunci Gemini belum diisi.', 404);
    }

    // Nilai kunci TIDAK ikut ke audit.
    Audit::log('users.gemini_key_revealed', 'users', (string) $userId, []);
    ApiResponse::ok(['api_key' => $res['key']]);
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

$R->post('/api/v1/auth/profile', function (array $p): void {
    $user = Auth::require();
    Auth::requireCsrf();
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['full_name', 'avatar_url', 'business_name']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }
    if (array_key_exists('business_name', $body) && !in_array($user['role'], ['admin', 'superadmin'], true)) {
        ApiResponse::forbidden('Hanya admin yang bisa mengatur nama usaha.');
    }
    // Alamat foto hanya dari upload lokal atau akun Google. Kutip/spasi ditolak
    // karena alamat ini ditampilkan ke browser.
    if (isset($body['avatar_url']) && !Validate::isSafeAvatarUrl(trim((string) $body['avatar_url']))) {
        ApiResponse::validation(['fields' => ['avatar_url' => 'Alamat foto tidak valid.']]);
    }

    $fullName = isset($body['full_name']) ? mb_substr(trim((string) $body['full_name']), 0, 128) : (string) ($user['full_name'] ?? '');
    $avatarUrl = isset($body['avatar_url']) ? trim((string) $body['avatar_url']) : (string) ($user['avatar_url'] ?? '');

    Auth::updateProfile(
        (int) $user['id'],
        $fullName !== '' ? $fullName : null,
        $avatarUrl !== '' ? $avatarUrl : null
    );

    if (array_key_exists('business_name', $body)) {
        $namaUsaha = mb_substr(trim((string) $body['business_name']), 0, 128);
        Auth::setBusinessName((int) $user['id'], $namaUsaha !== '' ? $namaUsaha : null);
    }

    Audit::log('user.profile_updated', 'users', (string) $user['id'], ['full_name' => $fullName]);
    ApiResponse::ok([
        'message' => 'Profil berhasil diperbarui.',
        'user'    => [
            'id'         => (int) $user['id'],
            'username'   => $user['username'],
            'full_name'  => $fullName !== '' ? $fullName : null,
            'avatar_url' => $avatarUrl !== '' ? $avatarUrl : null,
            'role'       => $user['role'],
        ]
    ]);
});

$R->post('/api/v1/auth/avatar-upload', function (array $p): void {
    $user = Auth::require();
    Auth::requireCsrf();

    if (empty($_FILES['avatar']) || !is_uploaded_file($_FILES['avatar']['tmp_name'])) {
        ApiResponse::badRequest('File avatar tidak ditemukan.');
    }

    $file = $_FILES['avatar'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        ApiResponse::badRequest('Gagal mengunggah file.');
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        ApiResponse::badRequest('Ukuran avatar maksimal 2MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!isset($allowed[$mime])) {
        ApiResponse::badRequest('Format gambar harus JPG, PNG, WEBP, atau GIF.');
    }

    $ext = $allowed[$mime];
    $uploadDir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $filename = 'avatar_' . $user['id'] . '_' . time() . '.' . $ext;
    $targetPath = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        ApiResponse::fail('Gagal menyimpan file avatar.', 500);
    }

    $publicUrl = 'uploads/avatars/' . $filename;

    Auth::setAvatarUrl((int) $user['id'], $publicUrl);
    Audit::log('user.avatar_uploaded', 'users', (string) $user['id'], ['avatar_url' => $publicUrl]);

    ApiResponse::ok([
        'message'    => 'Foto profil berhasil diunggah.',
        'avatar_url' => $publicUrl,
    ]);
});
