<?php
declare(strict_types=1);

/**
 * Autentikasi Google OAuth / Gmail Sign-In.
 *
 * Mendukung:
 *  1. Google Identity Services (GIS) / One Tap via ID Token (credential).
 *  2. Standar OAuth 2.0 Authorization Code flow (code + redirect_uri).
 *
 * Kredensial dibaca otomatis dari:
 *  - WEB WA Gateway.json (di root proyek)
 *  - config.php ['google']
 *  - Environment variables (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET)
 */

final class GoogleAuth
{
    private function __construct()
    {
    }

    /**
     * Ambil kredensial Google OAuth.
     *
     * @return array{client_id:string,client_secret:string,project_id:string}
     */
    public static function getConfig(): array
    {
        $clientId     = '';
        $clientSecret = '';
        $projectId    = '';

        // 1. Coba baca dari file WEB WA Gateway.json
        $jsonPaths = [
            dirname(__DIR__, 2) . '/WEB WA Gateway.json',
            dirname(__DIR__) . '/WEB WA Gateway.json',
            __DIR__ . '/WEB WA Gateway.json',
        ];

        foreach ($jsonPaths as $path) {
            if (is_file($path)) {
                $raw = @file_get_contents($path);
                if ($raw) {
                    $data = json_decode($raw, true);
                    $web = $data['web'] ?? $data['installed'] ?? $data;
                    if (!empty($web['client_id'])) {
                        $clientId     = (string) ($web['client_id'] ?? '');
                        $clientSecret = (string) ($web['client_secret'] ?? '');
                        $projectId    = (string) ($web['project_id'] ?? '');
                        break;
                    }
                }
            }
        }

        // 2. Fallback ke config.php jika belum ada
        if ($clientId === '') {
            $cfg = require dirname(__DIR__) . '/config.php';
            if (!empty($cfg['google']['client_id'])) {
                $clientId     = (string) $cfg['google']['client_id'];
                $clientSecret = (string) ($cfg['google']['client_secret'] ?? '');
                $projectId    = (string) ($cfg['google']['project_id'] ?? '');
            }
        }

        // 3. Fallback ke ENV
        if ($clientId === '' && !empty($_ENV['GOOGLE_CLIENT_ID'])) {
            $clientId     = (string) $_ENV['GOOGLE_CLIENT_ID'];
            $clientSecret = (string) ($_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
            $projectId    = (string) ($_ENV['GOOGLE_PROJECT_ID'] ?? '');
        }

        return [
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'project_id'    => $projectId,
        ];
    }

    /**
     * Verifikasi Google ID Token (JWT) lewat Google TokenInfo API.
     *
     * @return array{ok:bool,error:string,data?:array<string,mixed>}
     */
    public static function verifyIdToken(string $idToken): array
    {
        if (trim($idToken) === '') {
            return ['ok' => false, 'error' => 'ID Token kosong.'];
        }

        $cfg = self::getConfig();
        $expectedAud = $cfg['client_id'];

        $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $err !== '') {
            return ['ok' => false, 'error' => 'Gagal menghubungi server Google: ' . $err];
        }

        $json = json_decode((string) $body, true);
        if ($code !== 200 || !is_array($json)) {
            $msg = $json['error_description'] ?? $json['error'] ?? 'Token tidak valid.';
            return ['ok' => false, 'error' => 'Verifikasi Google gagal: ' . $msg];
        }

        // Validasi aud (Client ID)
        if ($expectedAud !== '' && ($json['aud'] ?? '') !== $expectedAud) {
            return ['ok' => false, 'error' => 'Client ID Google tidak cocok (aud mismatch).'];
        }

        // Validasi issuer
        $iss = (string) ($json['iss'] ?? '');
        if ($iss !== 'accounts.google.com' && $iss !== 'https://accounts.google.com') {
            return ['ok' => false, 'error' => 'Issuer Google tidak sah.'];
        }

        // Validasi expired
        if (isset($json['exp']) && (int) $json['exp'] < (time() - 300)) {
            return ['ok' => false, 'error' => 'Token Google telah kedaluwarsa.'];
        }

        $emailVerified = ($json['email_verified'] === 'true' || $json['email_verified'] === true || $json['email_verified'] === 1);
        if (!$emailVerified) {
            return ['ok' => false, 'error' => 'Email Google belum diverifikasi.'];
        }

        return [
            'ok'   => true,
            'error'=> '',
            'data' => [
                'google_id' => (string) ($json['sub'] ?? ''),
                'email'     => (string) ($json['email'] ?? ''),
                'name'      => (string) ($json['name'] ?? ''),
                'picture'   => (string) ($json['picture'] ?? ''),
            ],
        ];
    }

    /**
     * Tukar authorization code menjadi ID token dan userinfo.
     *
     * @return array{ok:bool,error:string,data?:array<string,mixed>}
     */
    public static function exchangeCode(string $code, string $redirectUri): array
    {
        $cfg = self::getConfig();
        if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return ['ok' => false, 'error' => 'Kredensial Google OAuth belum dikonfigurasi.'];
        }

        $postData = http_build_query([
            'code'          => $code,
            'client_id'     => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'redirect_uri'  => $redirectUri,
            'grant_type'    => 'authorization_code',
        ]);

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $err !== '') {
            return ['ok' => false, 'error' => 'Gagal menghubungi server Google Token: ' . $err];
        }

        $json = json_decode((string) $body, true);
        if ($code !== 200 || !is_array($json)) {
            $msg = $json['error_description'] ?? $json['error'] ?? 'Gagal menukar kode otorisasi.';
            return ['ok' => false, 'error' => 'OAuth Google gagal: ' . $msg];
        }

        if (!empty($json['id_token'])) {
            return self::verifyIdToken((string) $json['id_token']);
        }

        return ['ok' => false, 'error' => 'Google tidak mengembalikan id_token.'];
    }

    /**
     * Pastikan kolom email & google_id tersedia di tabel users.
     */
    public static function ensureSchema(): void
    {
        try {
            $cols = array_column(Db::fetchAll('DESCRIBE users'), 'Field');
            if (!in_array('email', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `email` VARCHAR(128) NULL AFTER `full_name`');
            }
            if (!in_array('google_id', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `google_id` VARCHAR(64) NULL AFTER `email`');
            }
        } catch (Throwable $e) {
            // Abaikan jika sudah ada atau izin terbatas
        }
    }

    /**
     * Autentikasi atau buat akun baru berdasarkan profil Google.
     *
     * @param array{google_id:string,email:string,name:string,picture?:string} $profile
     * @return array{ok:bool,error:string,user?:array<string,mixed>}
     */
    public static function loginOrRegister(array $profile, string $ip): array
    {
        self::ensureSchema();

        $googleId = trim($profile['google_id'] ?? '');
        $email    = strtolower(trim($profile['email'] ?? ''));
        $name     = trim($profile['name'] ?? '');

        if ($googleId === '' || $email === '') {
            return ['ok' => false, 'error' => 'Data profil Google tidak lengkap (email/sub kosong).'];
        }

        // 1. Cari user berdasarkan google_id
        $user = Db::fetchOne(
            'SELECT id, username, full_name, email, role, status FROM users WHERE google_id = ? LIMIT 1',
            [$googleId]
        );

        // 2. Jika tidak ada, cari berdasarkan email
        if ($user === null && $email !== '') {
            $user = Db::fetchOne(
                'SELECT id, username, full_name, email, role, status FROM users WHERE email = ? LIMIT 1',
                [$email]
            );
            if ($user !== null) {
                // Tautkan google_id ke akun ini
                Db::query('UPDATE users SET google_id = ? WHERE id = ?', [$googleId, $user['id']]);
            }
        }

        // 3. Jika belum ada akun sama sekali, buat user baru
        if ($user === null) {
            // Hitung total user: jika belum ada akun, user pertama jadi admin
            $totalUsers = (int) Db::fetchValue('SELECT COUNT(*) FROM users');
            if ($totalUsers > 0 && class_exists('Auth', false) && method_exists('Auth', 'registrationAllowed') && !Auth::registrationAllowed()) {
                return ['ok' => false, 'error' => 'Pendaftaran akun baru sedang ditutup. Minta admin membuatkan akun lewat Kelola User.'];
            }
            $role = ($totalUsers === 0) ? 'admin' : 'operator';

            // Generate username unik dari bagian sebelum @ pada email
            $baseUser = preg_replace('/[^a-zA-Z0-9._-]/', '', explode('@', $email)[0]);
            if (strlen($baseUser) < 3) {
                $baseUser = 'user_' . substr($googleId, -4);
            }
            $baseUser = substr($baseUser, 0, 50);

            $cand = $baseUser;
            $seq  = 1;
            while (Db::fetchValue('SELECT COUNT(*) FROM users WHERE username = ?', [$cand]) > 0) {
                $cand = $baseUser . '_' . $seq;
                $seq++;
            }
            $username = $cand;

            $fullName = $name !== '' ? mb_substr($name, 0, 128) : $username;
            $randomPass = password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT);

            Db::query(
                'INSERT INTO users (username, password_hash, full_name, email, google_id, role, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, "active", NOW(), NOW())',
                [$username, $randomPass, $fullName, $email, $googleId, $role]
            );

            $newId = (int) Db::lastInsertId();
            $user = [
                'id'        => $newId,
                'username'  => $username,
                'full_name' => $fullName,
                'email'     => $email,
                'role'      => $role,
                'status'    => 'active',
            ];

            Audit::log('register.google.success', 'users', (string) $newId, [
                'username'  => $username,
                'email'     => $email,
                'role'      => $role,
                'google_id' => $googleId,
                'ip'        => $ip,
            ]);
        }

        // Cek status akun
        if (($user['status'] ?? '') !== 'active') {
            return ['ok' => false, 'error' => 'Akun dinonaktifkan. Hubungi administrator.'];
        }

        // Buat sesi login
        session_regenerate_id(true);
        $_SESSION['user_id']    = (int) $user['id'];
        $_SESSION['username']   = $user['username'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['started_at'] = time();
        $_SESSION['last_seen']  = time();
        Auth::regenerateCsrf();

        Db::query(
            'UPDATE users SET failed_login_attempts = 0, locked_until = NULL,
                    last_login_at = ?, last_login_ip = ? WHERE id = ?',
            [date('Y-m-d H:i:s'), $ip, $user['id']]
        );

        RateLimit::reset(RateLimit::PROFILE_LOGIN, $ip . '|' . $user['username']);

        Audit::log('login.google.success', 'users', (string) $user['id'], [
            'username'  => $user['username'],
            'email'     => $email,
            'google_id' => $googleId,
            'ip'        => $ip,
        ]);

        return [
            'ok'   => true,
            'error'=> '',
            'user' => [
                'id'        => (int) $user['id'],
                'username'  => $user['username'],
                'full_name' => $user['full_name'],
                'role'      => $user['role'],
            ],
        ];
    }
}
