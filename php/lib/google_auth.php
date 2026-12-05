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
        $allowedAuds = array_filter([
            $expectedAud,
            '836380532650-jr2u5anldnknf4m7e1qqqes57ovjd0b2.apps.googleusercontent.com', // Mobile App Client ID
            '836380532650-540j1hugj02mhp0hin978v5u7i3ssvqc.apps.googleusercontent.com', // Play Store Client ID
            '836380532650-ft34nsglpqkqfi2i09qkvmick45m25li.apps.googleusercontent.com', // Web Client ID
        ]);
        if (!empty($allowedAuds) && !in_array($json['aud'] ?? '', $allowedAuds, true)) {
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
            if (!in_array('phone', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(32) NULL AFTER `full_name`');
                try {
                    Db::query('ALTER TABLE `users` ADD UNIQUE KEY `uq_users_phone` (`phone`)');
                } catch (Throwable $e) {}
            }
            if (!in_array('gender', $cols, true)) {
                Db::query("ALTER TABLE `users` ADD COLUMN `gender` ENUM('L','P') NULL AFTER `full_name`");
            }
            if (!in_array('birth_date', $cols, true)) {
                Db::query("ALTER TABLE `users` ADD COLUMN `birth_date` DATE NULL AFTER `gender`");
            }
            if (!in_array('email', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `email` VARCHAR(128) NULL AFTER `full_name`');
            }
            if (!in_array('google_id', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `google_id` VARCHAR(64) NULL AFTER `email`');
            }
            if (!in_array('terms_accepted_at', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `terms_accepted_at` DATETIME NULL');
            }
            if (!in_array('terms_version', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `terms_version` VARCHAR(64) NULL');
            }
        } catch (Throwable $e) {
            // Abaikan jika sudah ada atau izin terbatas
        }
    }

    /**
     * Autentikasi atau buat akun baru berdasarkan profil Google.
     *
     * @param array{google_id:string,email:string,name:string,picture?:string} $profile
     * @param string $ip
     * @param string $action 'auto' | 'login' | 'register'
     * @param array{username?:string,full_name?:string,gender?:string,birth_date?:string,accepted_terms?:bool} $extra
     * @return array{ok:bool,error:string,unregistered?:bool,profile?:array<string,mixed>,fields?:array<string,string>,user?:array<string,mixed>}
     */
    /** Foto profil dari Google kalau aman dipakai; null kalau tidak ada. */
    private static function fotoGoogle(array $profile): ?string
    {
        $foto = trim((string) ($profile['picture'] ?? ''));
        return ($foto !== '' && Validate::isSafeAvatarUrl($foto)) ? $foto : null;
    }

    public static function loginOrRegister(array $profile, string $ip, string $action = 'auto', array $extra = []): array
    {
        self::ensureSchema();

        $googleId = trim($profile['google_id'] ?? '');
        $email    = strtolower(trim($profile['email'] ?? ''));
        $name     = trim($profile['name'] ?? '');

        if ($googleId === '' || $email === '') {
            return ['ok' => false, 'error' => 'Data profil Google tidak lengkap (email/sub kosong).'];
        }

        if (in_array($action, ['', 'auto', 'register'], true) && empty($extra['accepted_terms'])) {
            return [
                'ok' => false,
                'error' => 'Persetujuan Syarat & Ketentuan wajib dicentang.',
                'fields' => ['accepted_terms' => 'Persetujuan Syarat & Ketentuan wajib dicentang.'],
            ];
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

        // Akun yang sudah ada tetapi belum punya foto: isi dari foto Google.
        // Foto yang sudah dipilih user tidak pernah ditimpa.
        if ($user !== null) {
            $fotoGoogle = self::fotoGoogle($profile);
            if ($fotoGoogle !== null) {
                Db::query('UPDATE users SET avatar_url = ? WHERE id = ? AND avatar_url IS NULL', [$fotoGoogle, $user['id']]);
            }
        }

        // 3. Jika belum ada akun sama sekali:
        if ($user === null) {
            // Generate saran username unik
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
            $suggestedUsername = $cand;

            // Jika action login dan akun belum pernah ada, beri sinyal unregistered ke frontend
            if ($action === 'login') {
                return [
                    'ok'           => false,
                    'unregistered' => true,
                    'error'        => 'Akun Google Anda belum pernah terdaftar. Silakan lengkapi pendaftaran.',
                    'profile'      => [
                        'google_id'          => $googleId,
                        'email'              => $email,
                        'name'               => $name,
                        'suggested_username' => $suggestedUsername,
                    ],
                ];
            }

            // Hitung total user: jika belum ada akun, user pertama jadi admin
            $totalUsers = (int) Db::fetchValue('SELECT COUNT(*) FROM users');
            if ($totalUsers > 0 && class_exists('Auth', false) && method_exists('Auth', 'registrationAllowed') && !Auth::registrationAllowed()) {
                return ['ok' => false, 'error' => 'Pendaftaran akun baru sedang ditutup. Minta admin membuatkan akun lewat Kelola User.'];
            }
            // Akun pertama jadi admin (bootstrap). Pendaftar Google berikutnya admin paket demo, sama seperti pendaftaran biasa.
            $role = 'admin';
            $paketDemo = $totalUsers === 0 ? [] : ['subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1];

            $username = trim($extra['username'] ?? '');
            if ($username === '') {
                $username = $suggestedUsername;
            } else {
                if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
                    $uErr = 'Username 3-64 karakter: huruf, angka, titik, underscore, atau strip.';
                    return ['ok' => false, 'error' => $uErr, 'fields' => ['username' => $uErr]];
                }
                if (preg_match('/^\.+$/', $username)) {
                    $uErr = 'Username tidak boleh hanya berisi titik.';
                    return ['ok' => false, 'error' => $uErr, 'fields' => ['username' => $uErr]];
                }
                if (Db::fetchValue('SELECT COUNT(*) FROM users WHERE username = ?', [$username]) > 0) {
                    return ['ok' => false, 'error' => 'Username sudah digunakan.', 'fields' => ['username' => 'Username sudah dipakai.']];
                }
            }

            $fullName = trim($extra['full_name'] ?? '');
            if ($fullName === '') {
                $fullName = $name !== '' ? mb_substr($name, 0, 128) : $username;
            } else {
                $fullName = mb_substr($fullName, 0, 128);
            }

            $gender = trim($extra['gender'] ?? '');
            if ($gender !== '') {
                $gender = strtoupper($gender);
                if (!in_array($gender, ['L', 'P'], true)) {
                    return ['ok' => false, 'error' => 'Jenis kelamin harus L atau P.', 'fields' => ['gender' => 'Pilih L atau P.']];
                }
            } else {
                $gender = null;
            }

            $birthDate = trim($extra['birth_date'] ?? '');
            if ($birthDate !== '') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || !strtotime($birthDate)) {
                    return ['ok' => false, 'error' => 'Format tanggal lahir tidak valid (YYYY-MM-DD).', 'fields' => ['birth_date' => 'Format tanggal lahir harus YYYY-MM-DD.']];
                }
            } else {
                $birthDate = null;
            }

            $phone = trim($extra['phone'] ?? '');
            if ($phone === '') {
                $pErr = 'Nomor HP / WhatsApp wajib diisi.';
                return ['ok' => false, 'error' => $pErr, 'fields' => ['phone' => $pErr]];
            }
            $cleanPhone = preg_replace('/\D+/', '', $phone);
            if (strpos($cleanPhone, '0') === 0) {
                $cleanPhone = '62' . substr($cleanPhone, 1);
            }
            if (strpos($cleanPhone, '62628') === 0) {
                $cleanPhone = '62' . substr($cleanPhone, 4);
            } elseif (strpos($cleanPhone, '6208') === 0) {
                $cleanPhone = '62' . substr($cleanPhone, 3);
            }
            $normPhone = $cleanPhone;
            if (!preg_match('/^[1-9]\d{7,14}$/', $normPhone)) {
                $pErr = 'Nomor HP tidak valid. Masukkan nomor WhatsApp aktif (8-15 digit).';
                return ['ok' => false, 'error' => $pErr, 'fields' => ['phone' => $pErr]];
            }
            $phoneExists = Db::fetchValue('SELECT COUNT(*) FROM users WHERE phone = ?', [$normPhone]);
            if ($phoneExists > 0) {
                $pErr = 'Nomor HP sudah terdaftar. Gunakan nomor lain.';
                return ['ok' => false, 'error' => $pErr, 'fields' => ['phone' => $pErr]];
            }
            $phone = $normPhone;

            $randomPass = password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT);

            $newId = Db::insert('users', [
                'username'      => $username,
                'password_hash' => $randomPass,
                'full_name'     => $fullName,
                'phone'         => $phone,
                'gender'        => $gender,
                'birth_date'    => $birthDate,
                'email'         => $email,
                'google_id'     => $googleId,
                'avatar_url'    => self::fotoGoogle($profile),
                'role'          => $role,
                'status'        => 'active',
                'terms_accepted_at' => date('Y-m-d H:i:s'),
                'terms_version' => 'islamic-use-2026-12-05',
                'created_at'    => date('Y-m-d H:i:s'),
                ] + $paketDemo);

            $user = [
                'id'         => $newId,
                'username'   => $username,
                'full_name'  => $fullName,
                'gender'     => $gender,
                'birth_date' => $birthDate,
                'email'      => $email,
                'role'       => $role,
                'status'     => 'active',
            ];

            Audit::log('register.google.success', 'users', (string) $newId, [
                'username'   => $username,
                'email'      => $email,
                'gender'     => $gender,
                'birth_date' => $birthDate,
                'role'       => $role,
                'google_id'  => $googleId,
                'ip'         => $ip,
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
