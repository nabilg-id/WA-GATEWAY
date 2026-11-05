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
    $errors = Validate::rejectUnknown($body, ['credential', 'code', 'redirect_uri']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $credential  = trim(Validate::str($body, 'credential'));
    $code        = trim(Validate::str($body, 'code'));
    $redirectUri = trim(Validate::str($body, 'redirect_uri'));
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

    // 2. Login atau register
    $login = GoogleAuth::loginOrRegister($verify['data'], $ip);
    if (!$login['ok']) {
        ApiResponse::fail($login['error'], 403);
    }

    ApiResponse::ok([
        'user' => [
            'id'        => (int) $login['user']['id'],
            'username'  => $login['user']['username'],
            'full_name' => $login['user']['full_name'],
            'role'      => $login['user']['role'],
        ],
        'csrf' => Auth::csrfToken(),
    ]);
});

$R->post('/api/v1/auth/logout', function (array $p): void {
    Auth::logout();
    ApiResponse::ok(['message' => 'Berhasil logout.']);
});

$R->get('/api/v1/auth/me', function (array $p): void {
    $user = Auth::require();
    $userId = (int) $user['id'];

    // Hitung pemakaian AI (kuota harian Gemini free tier: 1500 request/hari)
    $todayAiHits = (int) Db::fetchValue(
        "SELECT COUNT(*) FROM messages m
         JOIN devices d ON d.id = m.device_id
         WHERE d.created_by = ? AND m.source = 'ai' AND DATE(m.created_at) = CURDATE()",
        [$userId]
    );
    $totalAiHits = (int) Db::fetchValue(
        "SELECT COUNT(*) FROM messages m
         JOIN devices d ON d.id = m.device_id
         WHERE d.created_by = ? AND m.source = 'ai'",
        [$userId]
    );

    $dailyLimit = 1500;
    $pct = min(100, round(($todayAiHits / $dailyLimit) * 100, 1));

    ApiResponse::ok([
        'id'         => $userId,
        'username'   => $user['username'],
        'full_name'  => $user['full_name'],
        'avatar_url' => $user['avatar_url'] ?? null,
        'role'       => $user['role'],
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
$R->get('/api/v1/users', function (array $p): void {
    Auth::requireAdmin();

    $rows = Db::fetchAll(
        "SELECT id, username, full_name, role
           FROM users
          WHERE status = 'active'
          ORDER BY username ASC"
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
$R->get('/api/v1/accounts', function (array $p): void {
    Auth::requireAdmin();
    ApiResponse::ok(Auth::listAll());
});

$R->post('/api/v1/accounts', function (array $p): void {
    Auth::requireAdmin();
    Auth::requireCsrf();

    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['username', 'password', 'full_name', 'role'],
        ['username', 'password', 'role']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $res = Auth::createByAdmin(
        trim(Validate::str($body, 'username')),
        (string) ($body['password'] ?? ''),
        mb_substr(trim(Validate::str($body, 'full_name', '')), 0, 128),
        (string) ($body['role'] ?? '')
    );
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
    Auth::requireAdmin();
    Auth::requireCsrf();

    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['full_name', 'role', 'status', 'new_password']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $fields = [];
    foreach (['full_name', 'role', 'status', 'new_password'] as $k) {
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
    $errors = Validate::rejectUnknown($body, ['full_name', 'avatar_url']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $fullName = isset($body['full_name']) ? mb_substr(trim((string) $body['full_name']), 0, 128) : (string) ($user['full_name'] ?? '');
    $avatarUrl = isset($body['avatar_url']) ? trim((string) $body['avatar_url']) : (string) ($user['avatar_url'] ?? '');

    Db::query(
        'UPDATE users SET full_name = ?, avatar_url = ? WHERE id = ?',
        [$fullName !== '' ? $fullName : null, $avatarUrl !== '' ? $avatarUrl : null, $user['id']]
    );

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

    Db::query('UPDATE users SET avatar_url = ? WHERE id = ?', [$publicUrl, $user['id']]);
    Audit::log('user.avatar_uploaded', 'users', (string) $user['id'], ['avatar_url' => $publicUrl]);

    ApiResponse::ok([
        'message'    => 'Foto profil berhasil diunggah.',
        'avatar_url' => $publicUrl,
    ]);
});
