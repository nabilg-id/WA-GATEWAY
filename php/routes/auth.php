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
