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
            'SELECT id, username, full_name, role, status, last_login_at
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
        return $u !== null && $u['role'] === 'admin';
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
        if ($u['role'] !== 'admin') {
            ApiResponse::forbidden('Endpoint ini hanya untuk admin.');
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
}