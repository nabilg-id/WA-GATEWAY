<?php
declare(strict_types=1);

/**
 * Autentikasi dashboard: session + CSRF + lockout.
 *
 * Perbandingan password memakai password_verify (bcrypt, timing-safe).
 * Token bridge Node.js TIDAK lewat sini - lihat lib/apitoken.php.
 */

final class Auth
{
    /** @var array<string,mixed>|null */
    private static $user = null;

    /** @var bool */
    private static $sessionChecked = false;

    private function __construct()
    {
    }

    // -----------------------------------------------------------------
    // Session bootstrap
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $appCfg config['app']
     */
    public static function startSession(array $appCfg): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = (!empty($appCfg['force_https']))
            || (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name((string) ($appCfg['session_name'] ?? 'wagw_sid'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $https,      // hanya true saat HTTPS
            'httponly' => true,        // JS tidak bisa baca cookie -> mitigating XSS
            'samesite' => 'Lax',       // blocking CSRF lintas situs
        ]);

        session_start();

        // Ganti ID session setelah login untuk mencegah session fixation
        if (!empty($_SESSION['last_seen'])) {
            $idleMax = (int) ($appCfg['session_idle_timeout'] ?? 3600);
            $absMax  = (int) ($appCfg['session_absolute_timeout'] ?? 43200);

            $idle = time() - (int) $_SESSION['last_seen'];
            $age = time() - (int) ($_SESSION['started_at'] ?? time());

            if ($idle > $idleMax) {
                self::destroy();
                return;
            }
            if ($age > $absMax) {
                self::destroy();
                return;
            }
        }
        $_SESSION['last_seen'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        self::$user = null;
        self::$sessionChecked = true;
    }

    // -----------------------------------------------------------------
    // Login / logout
    // -----------------------------------------------------------------

    /**
     * @return array{ok:bool,error:string,retry_after:int}
     */
    public static function attemptLogin(string $username, string $password, string $ip): array
    {
        $fail = ['ok' => false, 'error' => '', 'retry_after' => 0];

        $user = Db::fetchOne(
            'SELECT id, username, password_hash, role, status,
                    failed_login_attempts, locked_until
             FROM users WHERE username = ? LIMIT 1',
            [$username]
        );

        // Timing-safe-ish: kalau user tidak ada, tetap jalankan password_verify
        // terhadap dummy hash supaya waktu respons tidak membocorkan keberadaan user.
        $hash = $user['password_hash'] ?? '$2y$10$usesomesillystringforsalt0000000000000000000000000000000000';

        if (!password_verify($password, $hash)) {
            self::registerFailure($user, $ip);
            $fail['error'] = 'Username atau password salah.';
            return $fail;
        }

        if ($user === null) {
            $fail['error'] = 'Username atau password salah.';
            return $fail;
        }

        if (($user['status'] ?? '') !== 'active') {
            $fail['error'] = 'Akun dinonaktifkan.';
            return $fail;
        }

        if (!empty($user['locked_until'])) {
            $lockedUntil = strtotime((string) $user['locked_until']);
            if ($lockedUntil > time()) {
                $wait = $lockedUntil - time();
                $fail['error'] = 'Akun terkunci. Coba lagi dalam ' . ceil($wait / 60) . ' menit.';
                $fail['retry_after'] = $wait;
                return $fail;
            }
        }

        // Sukses
        session_regenerate_id(true);
        $_SESSION['user_id']    = (int) $user['id'];
        $_SESSION['username']   = $user['username'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['started_at'] = time();
        $_SESSION['last_seen']  = time();
        self::regenerateCsrf();

        Db::query(
            'UPDATE users SET failed_login_attempts = 0, locked_until = NULL,
                    last_login_at = ?, last_login_ip = ? WHERE id = ?',
            [date('Y-m-d H:i:s'), $ip, $user['id']]
        );

        RateLimit::reset(RateLimit::PROFILE_LOGIN, $ip . '|' . $username);

        self::$user = null;
        self::$sessionChecked = false;

        return ['ok' => true, 'error' => '', 'retry_after' => 0];
    }

    /**
     * Validasi username + password. Dipakai register() (pendaftaran publik)
     * dan createByAdmin() (dibuat admin dari dashboard) supaya aturannya
     * tidak pernah berbeda di dua jalur. Berhenti di kegagalan pertama,
     * sama seperti urutan pengecekan lama di register().
     *
     * @return array{username?:string,password?:string}
     */
    private static function validateCredentials(string $username, string $password): array
    {
        // Titik dan underscore ikut karena device_code boleh keduanya, dan
        // memakai aturan yang sama membuat tidak ada dua IEC berbeda.
        if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
            return ['username' => 'Username 3-64 karakter: huruf, angka, titik, underscore, atau strip.'];
        }
        if (preg_match('/^\.+$/', $username)) {
            return ['username' => 'Username tidak boleh hanya berisi titik.'];
        }
        if (strlen($password) < 8) {
            return ['password' => 'Password minimal 8 karakter.'];
        }
        if (strlen($password) > 200) {
            // bcrypt hanya memakai 72 byte; lebih dari itu dipotong diam-diam.
            return ['password' => 'Password maksimal 200 karakter.'];
        }
        if (strcasecmp($password, $username) === 0) {
            return ['password' => 'Password tidak boleh sama dengan username.'];
        }
        return [];
    }

    /**
     * Apakah form daftar publik (index.html) masih menerima akun baru.
     *
     * Bawaan TERBUKA - termasuk kalau baris ALLOW_REGISTER belum ada sama
     * sekali di tabel settings (instalasi lama yang belum menjalankan
     * schema.sql terbaru). Hanya admin yang bisa menutupnya lewat
     * Pengaturan > Operasional, dan hanya admin pula yang bisa membukanya
     * lagi - keduanya lewat Settings::set(), bukan di sini.
     *
     * TIDAK memengaruhi createByAdmin(): itu jalur terpisah yang sudah
     * terkunci di belakang Auth::requireAdmin(), bukan form publik.
     */
    public static function registrationAllowed(): bool
    {
        return Settings::get('ALLOW_REGISTER', '1') !== '0';
    }

    /**
     * Buat akun baru.
     *
     * PENTING soal role:
     *   - kalau tabel users masih kosong, akun pertama jadi 'admin'
     *     (bootstrap - tanpa ini tidak ada yang bisa kelola device/token)
     *   - selain itu SELALU 'operator', apa pun yang diminta di request
     *
     * Parameter $requestedRole sengaja diabaikan untuk akun kedua dan
     * seterusnya. Kalau tidak, siapa pun yang menemukan form daftar bisa
     * menulis role=admin dan mengambil alih dashboard.
     *
     * @return array{ok:bool,error:string,fields:array<string,string>,id:int,role?:string}
     */
    public static function register(
        string $username,
        string $password,
        string $fullName = ''
    ): array {
        $fail = ['ok' => false, 'error' => '', 'fields' => [], 'id' => 0];

        if (!self::registrationAllowed()) {
            $fail['error'] = 'Pendaftaran akun baru sedang ditutup. Minta admin membuatkan akun lewat Kelola User.';
            return $fail;
        }

        $credFields = self::validateCredentials($username, $password);
        if ($credFields !== []) {
            $fail['fields'] = $credFields;
            return $fail;
        }

        $total = (int) Db::fetchValue('SELECT COUNT(*) FROM users');

        // Pendaftaran SELALU terbuka. Tidak ada sakelar.
        //
        // Pertahanan yang dipakai bukan "tutup akses", tapi:
        //   - rate limit 3 akun/menit per IP (bukan per username - kalau
        //     per username, penyerang tinggal ganti username tiap request)
        //   - akun pertama jadi admin, sisanya operator. Role tidak pernah
        //     bisa datang dari request, jadi pendaftaran terbuka tidak
        //     berarti orang bisa naik jadi admin.
        //   - password di-hash bcrypt, minimal 8 karakter
        //
        // Kalau nanti butuh daftar tertutup, itu keputusan sadar: tambah
        // sakelar di sini, bukan dengan menyembunyikan form saja.

        // Username unik dicek dulu supaya pesannya ramah; UNIQUE key di
        // level database tetap yang sesungguhnya (menutup race condition).
        $exists = Db::fetchOne('SELECT id FROM users WHERE username = ? LIMIT 1', [$username]);
        if ($exists !== null) {
            $fail['fields']['username'] = 'Username sudah dipakai.';
            return $fail;
        }

        $role = $total === 0 ? 'admin' : 'operator';
        $hash = password_hash($password, PASSWORD_BCRYPT);
        if ($hash === false) {
            $fail['error'] = 'Gagal membuat hash password.';
            return $fail;
        }

        try {
            $id = Db::insert('users', [
                'username'      => $username,
                'password_hash' => $hash,
                'full_name'     => $fullName !== '' ? $fullName : null,
                'role'          => $role,
                'status'        => 'active',
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            // 1062 = duplicate key. Another request beat us to it.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $fail['fields']['username'] = 'Username sudah dipakai.';
                return $fail;
            }
            throw $e;
        }

        $fail['ok']  = true;
        $fail['id']  = $id;
        $fail['role'] = $role;
        return $fail;
    }

    /**
     * Semua user, apa pun statusnya (termasuk disabled) - untuk halaman
     * Kelola User. Beda dari endpoint /users lama yang hanya active, dipakai
     * untuk dropdown pemilik device.
     *
     * @return array<int,array{id:int,username:string,full_name:?string,role:string,status:string,created_at:string}>
     */
    public static function listAll(): array
    {
        $rows = Db::fetchAll(
            'SELECT id, username, full_name, role, status, created_at FROM users ORDER BY username ASC'
        );
        return array_map(static function (array $r): array {
            return [
                'id'         => (int) $r['id'],
                'username'   => (string) $r['username'],
                'full_name'  => $r['full_name'],
                'role'       => (string) $r['role'],
                'status'     => (string) $r['status'],
                'created_at' => (string) $r['created_at'],
            ];
        }, $rows);
    }

    /**
     * Buat user dari dashboard admin. Beda dari register(): role boleh
     * dipilih langsung lewat parameter, karena pemanggil sudah lolos
     * Auth::requireAdmin() di level route - bukan dari pendaftaran publik.
     *
     * @return array{ok:bool,error?:string,fields?:array<string,string>,id?:int,role?:string}
     */
    public static function createByAdmin(string $username, string $password, string $fullName, string $role): array
    {
        $fail = ['ok' => false, 'error' => '', 'fields' => [], 'id' => 0];

        if (!in_array($role, ['superadmin', 'admin', 'operator'], true)) {
            $fail['fields']['role'] = 'Role harus superadmin, admin, atau operator.';
            return $fail;
        }

        $credFields = self::validateCredentials($username, $password);
        if ($credFields !== []) {
            $fail['fields'] = $credFields;
            return $fail;
        }

        $exists = Db::fetchOne('SELECT id FROM users WHERE username = ? LIMIT 1', [$username]);
        if ($exists !== null) {
            $fail['fields']['username'] = 'Username sudah dipakai.';
            return $fail;
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        if ($hash === false) {
            $fail['error'] = 'Gagal membuat hash password.';
            return $fail;
        }

        try {
            $id = Db::insert('users', [
                'username'      => $username,
                'password_hash' => $hash,
                'full_name'     => $fullName !== '' ? $fullName : null,
                'role'          => $role,
                'status'        => 'active',
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $fail['fields']['username'] = 'Username sudah dipakai.';
                return $fail;
            }
            throw $e;
        }

        $fail['ok']   = true;
        $fail['id']   = $id;
        $fail['role'] = $role;
        return $fail;
    }

    /**
     * Ubah data user lain dari dashboard admin. Username TIDAK bisa diubah
     * di sini - itu identitas login, dan mengubahnya tanpa alasan kuat cuma
     * menambah risiko salah ketik yang mengunci orang dari akunnya sendiri.
     *
     * Admin aktif terakhir TIDAK BOLEH diturunkan jadi operator atau
     * dinonaktifkan lewat perubahan ini. Tanpa penjagaan ini, sistem bisa
     * berakhir tanpa admin sama sekali - dan endpoint inilah satu-satunya
     * jalan membuat admin baru, jadi tidak akan ada yang bisa memulihkannya.
     *
     * @param array{full_name?:string,role?:string,status?:string,new_password?:string} $fields
     * @return array{ok:bool,error?:string,fields?:array<string,string>}
     */
    public static function updateByAdmin(int $userId, array $fields): array
    {
        $fail = ['ok' => false, 'error' => '', 'fields' => []];

        $user = Db::fetchOne('SELECT id, role, status FROM users WHERE id = ? LIMIT 1', [$userId]);
        if ($user === null) {
            $fail['error'] = 'User tidak ditemukan.';
            return $fail;
        }

        $roleBaru   = array_key_exists('role', $fields) ? (string) $fields['role'] : $user['role'];
        $statusBaru = array_key_exists('status', $fields) ? (string) $fields['status'] : $user['status'];

        if (array_key_exists('role', $fields) && !in_array($roleBaru, ['superadmin', 'admin', 'operator'], true)) {
            $fail['fields']['role'] = 'Role harus superadmin, admin, atau operator.';
            return $fail;
        }
        if (array_key_exists('status', $fields) && !in_array($statusBaru, ['active', 'disabled'], true)) {
            $fail['fields']['status'] = 'Status harus active atau disabled.';
            return $fail;
        }

        $jadiNonAdmin = $user['role'] === 'admin' && ($roleBaru !== 'admin' || $statusBaru !== 'active');
        if ($jadiNonAdmin) {
            $adminAktifLain = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND id != ?",
                [$userId]
            );
            if ($adminAktifLain === 0) {
                $fail['error'] = 'Tidak bisa menurunkan atau menonaktifkan admin aktif terakhir.';
                return $fail;
            }
        }

        $set = [];
        if (array_key_exists('full_name', $fields)) {
            $nama = mb_substr(trim((string) $fields['full_name']), 0, 128);
            $set['full_name'] = $nama !== '' ? $nama : null;
        }
        if (array_key_exists('role', $fields)) {
            $set['role'] = $roleBaru;
        }
        if (array_key_exists('status', $fields)) {
            $set['status'] = $statusBaru;
        }
        if (!empty($fields['new_password'])) {
            $pw = (string) $fields['new_password'];
            if (strlen($pw) < 8) {
                $fail['fields']['new_password'] = 'Password minimal 8 karakter.';
                return $fail;
            }
            if (strlen($pw) > 200) {
                $fail['fields']['new_password'] = 'Password maksimal 200 karakter.';
                return $fail;
            }
            $hash = password_hash($pw, PASSWORD_BCRYPT);
            if ($hash === false) {
                $fail['error'] = 'Gagal membuat hash password.';
                return $fail;
            }
            $set['password_hash'] = $hash;
        }

        if ($set !== []) {
            Db::update('users', $userId, $set);
        }

        $fail['ok'] = true;
        return $fail;
    }

    /**
     * @param array<string,mixed>|null $user
     */
    private static function registerFailure(?array $user, string $ip): void
    {
        if ($user === null) {
            Audit::log('login.failed', 'users', null, ['username_unknown' => true, 'ip' => $ip]);
            return;
        }

        $attempts = (int) $user['failed_login_attempts'] + 1;
        $lockedUntil = null;

        // Kunci setelah 5 kegagalan
        if ($attempts >= 5) {
            $lockedUntil = date('Y-m-d H:i:s', time() + (15 * 60));
            $attempts = 0;
        }

        Db::query(
            'UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?',
            [$attempts, $lockedUntil, $user['id']]
        );

        Audit::log('login.failed', 'users', (string) $user['id'], [
            'username' => $user['username'],
            'ip'       => $ip,
            'attempts' => $attempts,
            'locked'   => $lockedUntil !== null,
        ]);
    }

    public static function logout(): void
    {
        $uid = $_SESSION['user_id'] ?? null;
        if ($uid !== null) {
            Audit::log('logout', 'users', (string) $uid, []);
        }
        self::destroy();
    }

    // -----------------------------------------------------------------
    // Status login
    // -----------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        if (self::$sessionChecked) {
            return null;
        }
        self::$sessionChecked = true;

        $uid = $_SESSION['user_id'] ?? null;
        if ($uid === null) {
            return null;
        }

        $user = Db::fetchOne(
            'SELECT id, username, full_name, avatar_url, role, status, last_login_at
             FROM users WHERE id = ? AND status = ? LIMIT 1',
            [$uid, 'active']
        );

        self::$user = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && ($u['role'] === 'admin' || $u['role'] === 'superadmin');
    }

    /**
     * Pastikan user login. Panggil dari awal setiap handler yang butuh auth.
     * Keluar otomatis dengan JSON 401 kalau tidak login.
     */
    public static function require(): array
    {
        $u = self::user();
        if ($u === null) {
            ApiResponse::unauthorized();
        }
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::require();
        if ($u['role'] !== 'admin' && $u['role'] !== 'superadmin') {
            ApiResponse::forbidden('Endpoint ini hanya untuk admin.');
        }
        return $u;
    }

    public static function requireSuperAdmin(): array
    {
        $u = self::require();
        if ($u['role'] !== 'superadmin') {
            ApiResponse::forbidden('Endpoint ini hanya untuk Super Admin.');
        }
        return $u;
    }

    // -----------------------------------------------------------------
    // CSRF
    // -----------------------------------------------------------------

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            self::regenerateCsrf();
        }
        return (string) $_SESSION['csrf'];
    }

    private static function regenerateCsrf(): void
    {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    /**
     * Verifikasi token CSRF dari header X-CSRF-Token atau body _csrf.
     * Panggil di setiap request mutating yang pakai session auth.
     */
    public static function requireCsrf(): void
    {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($sent === '') {
            $sent = (string) ($_POST['_csrf'] ?? '');
        }
        if ($sent === '') {
            $raw = file_get_contents('php://input');
            if ($raw !== false && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['_csrf'])) {
                    $sent = (string) $decoded['_csrf'];
                }
            }
        }

        $expected = $_SESSION['csrf'] ?? '';
        if ($expected === '' || $sent === '' || !hash_equals($expected, $sent)) {
            // 419 di-normalisasi jadi 403 + meta.reason oleh ApiResponse,
            // karena Apache tidak mengenal kode 419.
            ApiResponse::fail('Token CSRF tidak valid. Reload halaman lalu coba lagi.', 419);
        }
    }

    // -----------------------------------------------------------------
    // Ganti password
    // -----------------------------------------------------------------

    /**
     * @return array{ok:bool,error:string}
     */
    public static function changePassword(int $userId, string $oldPass, string $newPass): array
    {
        $user = Db::fetchOne(
            'SELECT id, password_hash FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );

        if ($user === null || !password_verify($oldPass, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'Password lama salah.'];
        }

        if (strlen($newPass) < 8) {
            return ['ok' => false, 'error' => 'Password baru minimal 8 karakter.'];
        }

        Db::query(
            'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
            [password_hash($newPass, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $userId]
        );

        return ['ok' => true, 'error' => ''];
    }

    // -----------------------------------------------------------------
    // Kunci Gemini
    //
    // Disimpan per pengguna, bukan global di tabel settings. Bot memakai
    // kunci pemilik device, jadi kuota Gemini dibayar oleh orang yang
    // device-nya - bukan oleh siapa saja yang menyalakan AI.
    //
    // Nilai kuncinya TIDAK PERNAH ikut di respons /auth/me. Yang dikirim
    // cuma boolean "sudah terisi atau belum"; kalau nilai ikut, satu
    // request ke dashboard sudah cukup untuk mencuri seluruh kuota.
    // -----------------------------------------------------------------

    public static function geminiKeyFor(int $userId): ?string
    {
        $key = Db::fetchValue(
            'SELECT gemini_api_key FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );

        $key = $key === null ? '' : trim((string) $key);

        return $key === '' ? null : $key;
    }

    public static function hasGeminiKey(int $userId): bool
    {
        return self::geminiKeyFor($userId) !== null;
    }

    /**
     * Password user ini benar? Dipakai aksi yang membuka rahasia (kunci
     * Gemini, token bridge) supaya sesi yang tertinggal tidak cukup.
     */
    public static function passwordMatches(int $userId, string $password): bool
    {
        $hash = Db::fetchValue('SELECT password_hash FROM users WHERE id = ? LIMIT 1', [$userId]);
        return $hash !== null && $hash !== false && password_verify($password, (string) $hash);
    }

    /**
     * Kunci Gemini milik user ini, hanya kalau password-nya benar.
     *
     * Password diminta ulang walau sesi sudah login: sesi yang tertinggal di
     * laptop lain tidak boleh cukup untuk menyalin kunci dan memakai kuota.
     * $userId selalu dari session di pemanggil, bukan dari body request.
     *
     * @return array{ok:bool, key:?string, reason:string}
     *   reason: '' | 'bad_password' | 'no_key'
     */
    public static function revealGeminiKey(int $userId, string $password): array
    {
        if (!self::passwordMatches($userId, $password)) {
            return ['ok' => false, 'key' => null, 'reason' => 'bad_password'];
        }
        $key = (string) self::geminiKeyFor($userId);
        if ($key === '') {
            return ['ok' => false, 'key' => null, 'reason' => 'no_key'];
        }
        return ['ok' => true, 'key' => $key, 'reason' => ''];
    }

    /**
     * @param string|null $key null berarti hapus kunci
     */
    public static function setGeminiKey(int $userId, ?string $key): void
    {
        Db::query(
            'UPDATE users SET gemini_api_key = ?, updated_at = ? WHERE id = ?',
            [$key, date('Y-m-d H:i:s'), $userId]
        );
    }
}