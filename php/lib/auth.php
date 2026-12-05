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

        $loginAccount = trim($username);
        $phoneCand = preg_replace('/\D+/', '', $loginAccount);
        if ($phoneCand !== '' && str_starts_with($phoneCand, '0')) {
            $phoneCand = '62' . substr($phoneCand, 1);
        }
        $user = Db::fetchOne(
            'SELECT id, username, password_hash, role, status,
                    failed_login_attempts, locked_until
             FROM users WHERE (username = ? OR phone = ? OR phone = ?) LIMIT 1',
            [$loginAccount, $loginAccount, $phoneCand !== '' ? $phoneCand : $loginAccount]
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
            $fail['error'] = ($user['status'] ?? '') === 'disabled'
                ? 'AKUN DIBLOKIR (BANNED): Akun Anda telah diblokir oleh Admin karena melanggar ketentuan layanan.'
                : 'Akun dinonaktifkan.';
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
     *   - selain itu SELALU admin paket demo (1 perangkat, 1 staf), apa pun yang diminta di request
     *
     * Parameter $requestedRole sengaja diabaikan untuk akun kedua dan
     * seterusnya. Kalau tidak, siapa pun yang menemukan form daftar bisa
     * menulis role=admin dan mengambil alih dashboard.
     *
     * @return array{ok:bool,error:string,fields:array<string,string>,id:int,role?:string,phone?:string}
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
            if (!in_array('terms_accepted_at', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `terms_accepted_at` DATETIME NULL');
            }
            if (!in_array('terms_version', $cols, true)) {
                Db::query('ALTER TABLE `users` ADD COLUMN `terms_version` VARCHAR(64) NULL');
            }
        } catch (Throwable $e) {
            // Abaikan jika tabel belum ada atau izin terbatas
        }
    }

    public static function register(
        string $username,
        string $password,
        string $fullName = '',
        ?string $gender = null,
        ?string $birthDate = null,
        string $phone = '',
        bool $acceptedTerms = false
    ): array {
        self::ensureSchema();

        $fail = ['ok' => false, 'error' => '', 'fields' => [], 'id' => 0];
        if (!$acceptedTerms) {
            $fail['fields']['accepted_terms'] = 'Persetujuan Syarat & Ketentuan wajib dicentang.';
            return $fail;
        }

        // Akun pertama selalu boleh dibuat, walau saklar ditutup: tanpa itu
        // instalasi kosong tidak punya admin, dan tidak ada yang bisa
        // membuka saklar lagi. Sama dengan jalur Google (google_auth.php).
        $total = (int) Db::fetchValue('SELECT COUNT(*) FROM users');
        if ($total > 0 && !self::registrationAllowed()) {
            $fail['error'] = 'Pendaftaran akun baru sedang ditutup. Minta admin membuatkan akun lewat Kelola User.';
            return $fail;
        }

        // Batasi pendaftaran per IP (maksimal 2 akun per 24 jam) untuk mencegah spam akun Free
        $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        if ($total > 0 && $ip !== '' && $ip !== '127.0.0.1' && $ip !== '::1') {
            $rlFile = sys_get_temp_dir() . '/wagw_reg_ip_' . sha1($ip) . '.json';
            $now = time();
            $hits = [];
            if (is_file($rlFile)) {
                $decoded = json_decode((string) @file_get_contents($rlFile), true);
                if (is_array($decoded)) {
                    $hits = array_values(array_filter($decoded, static fn($ts) => is_int($ts) && ($now - $ts) < 86400));
                }
            }
            if (count($hits) >= 2) {
                $fail['error'] = 'Batas pendaftaran dari jaringan ini tercapai. Silakan coba lagi besok atau gunakan akun yang sudah ada.';
                return $fail;
            }
            $hits[] = $now;
            @file_put_contents($rlFile, json_encode($hits), LOCK_EX);
        }

        $credFields = self::validateCredentials($username, $password);
        if ($credFields !== []) {
            $fail['fields'] = $credFields;
            return $fail;
        }

        // Normalisasi dan validasi nomor HP (Standar Internasional E.164)
        $rawPhone = trim($phone);
        if ($rawPhone === '') {
            $fail['fields']['phone'] = 'Nomor HP wajib diisi.';
            return $fail;
        }

        $cleanPhone = preg_replace('/\D+/', '', $rawPhone);
        // Jika diawali 0 (fallback input lokal tanpa kode negara), konversi ke 62
        if (strpos($cleanPhone, '0') === 0) {
            $cleanPhone = '62' . substr($cleanPhone, 1);
        }
        // Koreksi jika terjadi duplikasi kode negara Indonesia (misal 62628... atau 6208...)
        if (strpos($cleanPhone, '62628') === 0) {
            $cleanPhone = '62' . substr($cleanPhone, 4);
        } elseif (strpos($cleanPhone, '6208') === 0) {
            $cleanPhone = '62' . substr($cleanPhone, 3);
        }
        $normalizedPhone = $cleanPhone;

        // Standar E.164: digit pertama 1-9, total 8 sampai 15 digit angka
        if (!preg_match('/^[1-9]\d{7,14}$/', $normalizedPhone)) {
            $fail['fields']['phone'] = 'Nomor HP tidak valid. Masukkan nomor WhatsApp aktif (8-15 digit).';
            return $fail;
        }

        $phoneExists = Db::fetchOne('SELECT id FROM users WHERE phone = ? LIMIT 1', [$normalizedPhone]);
        if ($phoneExists !== null) {
            $fail['fields']['phone'] = 'Nomor HP sudah terdaftar. Gunakan nomor lain.';
            return $fail;
        }

        // Pertahanan pendaftaran publik (saklar ALLOW_REGISTER hanya salah satu lapis):
        //   - rate limit 3 akun/menit per IP (bukan per username - kalau
        //     per username, penyerang tinggal ganti username tiap request)
        //   - akun pertama jadi admin, sisanya admin paket demo. Role tidak pernah
        //     bisa datang dari request; pendaftar publik dibatasi paket demo, bukan
        //     paket Pro atau Lifetime.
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

        // Akun pertama jadi admin (bootstrap). Pendaftar berikutnya juga admin, tapi paket demo:
        // 1 perangkat dan 1 staf, supaya akun uji coba bisa mencoba fitur device.
        $role = 'admin';
        $paketDemo = $total === 0 ? [] : ['subscription_tier' => 'demo', 'subscription_max_devices' => 1, 'subscription_max_users' => 1];
        $hash = password_hash($password, PASSWORD_BCRYPT);
        if ($hash === false) {
            $fail['error'] = 'Gagal membuat hash password.';
            return $fail;
        }

        if ($gender !== null && $gender !== '') {
            $gender = strtoupper(trim($gender));
            if (!in_array($gender, ['L', 'P'], true)) {
                $fail['fields']['gender'] = 'Jenis kelamin harus L (Laki-laki) atau P (Perempuan).';
                return $fail;
            }
        } else {
            $gender = null;
        }

        if ($birthDate !== null && $birthDate !== '') {
            $birthDate = trim($birthDate);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || !strtotime($birthDate)) {
                $fail['fields']['birth_date'] = 'Format tanggal lahir tidak valid (YYYY-MM-DD).';
                return $fail;
            }
        } else {
            $birthDate = null;
        }

        try {
            $id = Db::insert('users', [
                'username'      => $username,
                'password_hash' => $hash,
                'full_name'     => $fullName !== '' ? $fullName : null,
                'phone'         => $normalizedPhone,
                'gender'        => $gender,
                'birth_date'    => $birthDate,
                'role'          => $role,
                'status'        => 'active',
                'terms_accepted_at' => date('Y-m-d H:i:s'),
                'terms_version' => 'islamic-use-2026-12-05',
                'created_at'    => date('Y-m-d H:i:s'),
            ] + $paketDemo);
        } catch (PDOException $e) {
            // 1062 = duplicate key. Another request beat us to it.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $msg = $e->getMessage();
                if (stripos($msg, 'phone') !== false || stripos($msg, 'uq_users_phone') !== false) {
                    $fail['fields']['phone'] = 'Nomor HP sudah terdaftar. Gunakan nomor lain.';
                } else {
                    $fail['fields']['username'] = 'Username sudah dipakai.';
                }
                return $fail;
            }
            throw $e;
        }

        $fail['ok']    = true;
        $fail['id']    = $id;
        $fail['role']  = $role;
        $fail['phone'] = $normalizedPhone;
        return $fail;
    }

    /**
     * Semua user, apa pun statusnya (termasuk disabled) - untuk halaman
     * Kelola User. Beda dari endpoint /users lama yang hanya active, dipakai
     * untuk dropdown pemilik device.
     *
     * @return array<int,array{id:int,username:string,full_name:?string,role:string,status:string,created_at:string}>
     */
    /**
     * Daftar akun untuk pemanggil. Superadmin melihat semua. Admin hanya melihat
     * dirinya dan operator miliknya, supaya akun admin lain tidak terbuka.
     */
    public static function listAll(?array $viewer = null): array
    {
        $sql   = 'SELECT * FROM users';
        $param = [];
        if ($viewer !== null && ($viewer['role'] ?? '') !== 'superadmin') {
            $id    = (int) ($viewer['id'] ?? 0);
            $sql  .= " WHERE id = ? OR (owner_id = ? AND role = 'operator')";
            $param = [$id, $id];
        }
        $rows = Db::fetchAll($sql . ' ORDER BY created_at DESC, id DESC', $param);
        return array_map(static function (array $r): array {
            return [
                'id'                       => (int) $r['id'],
                'username'                 => (string) $r['username'],
                'full_name'                => $r['full_name'] ?? null,
                'phone'                    => $r['phone'] ?? null,
                'email'                    => $r['email'] ?? null,
                'business_name'            => $r['business_name'] ?? null,
                'gender'                   => $r['gender'] ?? null,
                'birth_date'               => $r['birth_date'] ?? null,
                'owner_id'                 => isset($r['owner_id']) && $r['owner_id'] !== null ? (int) $r['owner_id'] : null,
                'role'                     => (string) $r['role'],
                'subscription_tier'        => (string) ($r['subscription_tier'] ?? 'demo'),
                'subscription_until'       => $r['subscription_until'] ?? null,
                'subscription_max_devices' => (int) ($r['subscription_max_devices'] ?? 1),
                'subscription_max_users'   => (int) ($r['subscription_max_users'] ?? 1),
                'status'                   => (string) $r['status'],
                'judol_violation_count'    => (int) ($r['judol_violation_count'] ?? 0),
                'is_blocked_judol'         => (int) ($r['is_blocked_judol'] ?? 0),
                'blocked_reason'           => $r['blocked_reason'] ?? null,
                'created_at'               => (string) ($r['created_at'] ?? ''),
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
    /**
     * Apakah user boleh melihat dan mengubah device ini.
     *
     * superadmin: semua. admin: miliknya + yang tanpa pemilik (akun lama).
     * operator: miliknya saja. Dipakai daftar device dan setiap route satu device.
     */
    public static function canAccessDevice(array $user, array $device): bool
    {
        return self::bolehAksesPemilik($user, $device['created_by'] ?? null);
    }

    /**
     * Aturan kepemilikan terpusat untuk semua data yang punya kolom pemilik
     * (device, jadwal, blast, perintah). Dipakai di setiap route yang menerima ID:
     *   - superadmin: semua
     *   - admin: miliknya, operator miliknya, dan data tanpa pemilik (akun lama)
     *   - operator: miliknya saja
     */
    public static function bolehAksesPemilik(array $user, $pemilik): bool
    {
        $role = (string) ($user['role'] ?? '');
        if ($role === 'superadmin') {
            return true;
        }
        $id = (int) ($user['id'] ?? 0);
        if ($pemilik === null || $pemilik === '' || (int) $pemilik === 0) {
            // Data tanpa pemilik hanya milik superadmin (dulu admin juga, lihat CHANGELOG).
            return false;
        }
        if ((int) $pemilik === $id) {
            return true;
        }
        // Admin melihat data operator miliknya: karyawan tersinkron ke pemiliknya.
        return $role === 'admin' && (int) Db::fetchValue(
            "SELECT COUNT(*) FROM users WHERE id = ? AND owner_id = ? AND role = 'operator'",
            [(int) $pemilik, $id]
        ) > 0;
    }

    /** Sama dengan bolehAksesPemilik, untuk baris yang membawa kolom created_by. */
    public static function bolehAksesBaris(array $user, array $baris): bool
    {
        $pemilik = $baris['created_by'] ?? null;
        return self::bolehAksesPemilik($user, $pemilik === null ? null : (int) $pemilik);
    }

    /**
     * Ubah (edit, batalkan) item. Admin dan superadmin seperti biasa. Operator boleh
     * mengubah item milik owner-nya dan yang ia buat sendiri; item rekan operator tidak.
     * Aksinya tercatat di audit log dengan nama operator yang melakukannya.
     */
    public static function bolehUbahPemilik(array $user, $pemilik): bool
    {
        if (($user['role'] ?? '') !== 'operator') {
            return self::bolehAksesPemilik($user, $pemilik);
        }
        if ($pemilik === null || $pemilik === '' || (int) $pemilik === 0) {
            return false;
        }
        $id    = (int) ($user['id'] ?? 0);
        $owner = (int) ($user['owner_id'] ?? 0);
        if ((int) $pemilik === $id || ($owner > 0 && (int) $pemilik === $owner)) {
            return true;
        }
        // Rekan operator dalam owner yang sama boleh saling mengubah.
        return $owner > 0 && (int) Db::fetchValue(
            "SELECT COUNT(*) FROM users WHERE id = ? AND owner_id = ? AND role = 'operator'",
            [(int) $pemilik, $owner]
        ) > 0;
    }

    /** Lihat item: sama dengan ubah (operator melihat owner-nya dan rekannya). */
    public static function bolehLihatPemilik(array $user, $pemilik): bool
    {
        return self::bolehUbahPemilik($user, $pemilik);
    }

    public static function bolehLihatBaris(array $user, array $baris): bool
    {
        $pemilik = $baris['created_by'] ?? null;
        return self::bolehLihatPemilik($user, $pemilik === null ? null : (int) $pemilik);
    }

    /** Hapus item. Admin dan superadmin seperti biasa; operator hanya yang ia buat sendiri. */
    public static function bolehHapusPemilik(array $user, $pemilik): bool
    {
        if (($user['role'] ?? '') !== 'operator') {
            return self::bolehAksesPemilik($user, $pemilik);
        }
        return $pemilik !== null && $pemilik !== '' && (int) $pemilik !== 0 && (int) $pemilik === (int) ($user['id'] ?? 0);
    }

    public static function bolehUbahBaris(array $user, array $baris): bool
    {
        $pemilik = $baris['created_by'] ?? null;
        return self::bolehUbahPemilik($user, $pemilik === null ? null : (int) $pemilik);
    }

    public static function bolehHapusBaris(array $user, array $baris): bool
    {
        $pemilik = $baris['created_by'] ?? null;
        return self::bolehHapusPemilik($user, $pemilik === null ? null : (int) $pemilik);
    }


    /**
     * Berapa operator yang dimiliki admin ini (owner_id = admin). Dipakai
     * untuk kuota per admin. Operator tanpa owner_id tidak ikut dihitung.
     */
    public static function countOperatorsOwnedBy(int $adminId): int
    {
        return (int) Db::fetchValue(
            "SELECT COUNT(*) FROM users WHERE owner_id = ? AND role = 'operator'",
            [$adminId]
        );
    }

    /** Sisa kuota operator untuk admin ini. Tidak pernah negatif. */
    public static function operatorQuotaLeft(array $admin): int
    {
        $max = (int) ($admin['subscription_max_users'] ?? 5);
        $sisa = $max - self::countOperatorsOwnedBy((int) $admin['id']);
        return $sisa > 0 ? $sisa : 0;
    }

    /**
     * Paket awal akun baru. Admin (owner bisnis) yang didelegasikan superadmin
     * mulai di Pro: 5 device dan 10 karyawan. Nilai dari superadmin menang atas bawaan.
     * Hanya kolom paket yang diambil dari $paket.
     */
    public static function paketAwal(string $role, array $paket): array
    {
        $hasil = $role === 'admin'
            ? ['subscription_tier' => 'pro', 'subscription_until' => null, 'subscription_max_devices' => 5, 'subscription_max_users' => 10]
            : [];
        foreach (['subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users'] as $k) {
            if (array_key_exists($k, $paket)) {
                $hasil[$k] = $paket[$k];
            }
        }
        if (isset($hasil['subscription_max_devices'])) {
            $hasil['subscription_max_devices'] = max(1, (int) $hasil['subscription_max_devices']);
        }
        if (isset($hasil['subscription_max_users'])) {
            $hasil['subscription_max_users'] = max(1, (int) $hasil['subscription_max_users']);
        }
        return $hasil;
    }

    /**
     * Buat operator milik admin dengan kuota dicek dan dikunci dalam satu transaksi.
     * Baris admin dikunci (FOR UPDATE), jadi dua permintaan bersamaan tidak bisa
     * sama-sama lolos saat sisa kuota tinggal 1. Kalau kuota penuh, hasilnya
     * ['ok' => false, 'kuota' => batas] tanpa menyimpan apa pun.
     */
    public static function buatOperatorBerkuota(array $admin, string $username, string $password, string $fullName, array $paket = []): array
    {
        $adminId = (int) $admin['id'];
        return Db::transaction(static function () use ($adminId, $username, $password, $fullName, $paket) {
            $terkunci = Db::fetchOne('SELECT subscription_tier, subscription_until, subscription_max_users FROM users WHERE id = ? FOR UPDATE', [$adminId]);
            // Cek akses Pro aktif
            $hasPro = false;
            $tier = (string) ($terkunci['subscription_tier'] ?? 'demo');
            if ($tier === 'lifetime') {
                $hasPro = true;
            } elseif ($tier === 'pro') {
                $hasPro = empty($terkunci['subscription_until']) || (strtotime((string) $terkunci['subscription_until']) >= time());
            }

            // Paket Free (Selamanya) dibatasi maksimal 1 staf operator
            $maks = (int) ($terkunci['subscription_max_users'] ?? ($hasPro ? 10 : 1));
            if (!$hasPro && $maks > 1) {
                $maks = 1;
            }

            if ($maks - Auth::countOperatorsOwnedBy($adminId) <= 0) {
                return [
                    'ok' => false,
                    'kuota' => $maks,
                    'error' => $hasPro ? '' : 'Batas kuota staf untuk Paket Free adalah 1 orang staf. Upgrade ke Paket Pro untuk mengelola hingga 10 staf operator.',
                    'fields' => [],
                    'id' => 0
                ];
            }
            return Auth::createByAdmin($username, $password, $fullName, 'operator', $adminId, $paket);
        });
    }

    /** Akun yang boleh dilihat pemanggil (lihat listAll). */
    public static function daftarAkunUntuk(array $viewer): array
    {
        return self::listAll($viewer);
    }

    /**
     * Admin (pemilik bisnis) hanya boleh membuat operator (karyawan). Admin lain
     * dan superadmin hanya dibuat superadmin.
     */
    public static function bolehBuatRole(array $actor, string $role): bool
    {
        $peran = (string) ($actor['role'] ?? '');
        if ($peran === 'superadmin') {
            return true;
        }
        return $peran === 'admin' && $role === 'operator';
    }

    /**
     * Admin hanya boleh mengubah operator yang dibuatnya sendiri. Admin lain dan
     * superadmin tidak bisa diubah admin biasa.
     */
    public static function bolehKelolaAkun(array $actor, array $target): bool
    {
        $peran = (string) ($actor['role'] ?? '');
        if ($peran === 'superadmin') {
            return true;
        }
        if ($peran !== 'admin') {
            return false;
        }
        return ($target['role'] ?? '') === 'operator'
            && (int) ($target['owner_id'] ?? 0) === (int) ($actor['id'] ?? 0);
    }

    public static function createByAdmin(string $username, string $password, string $fullName, string $role, ?int $ownerId = null, array $paket = []): array
    {
        $fail = ['ok' => false, 'error' => '', 'fields' => [], 'id' => 0];

        if (!in_array($role, ['superadmin', 'admin', 'operator'], true)) {
            $fail['fields']['role'] = 'Role harus superadmin, admin, atau operator.';
            return $fail;
        }

        $paketBaru = self::paketAwal($role, $paket);
        if (isset($paketBaru['subscription_tier']) && !in_array($paketBaru['subscription_tier'], ['demo', 'pro', 'lifetime'], true)) {
            $fail['fields']['subscription_tier'] = 'Paket harus demo, pro, atau lifetime.';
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
                'owner_id'      => ($role === 'operator' && $ownerId !== null) ? $ownerId : null,
                'created_at'    => date('Y-m-d H:i:s'),
            ] + $paketBaru);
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

        $user = Db::fetchOne('SELECT id, role, status, owner_id FROM users WHERE id = ? LIMIT 1', [$userId]);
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

        // Superadmin aktif terakhir tidak boleh diturunkan atau dinonaktifkan.
        $jadiNonSuper = $user['role'] === 'superadmin' && ($roleBaru !== 'superadmin' || $statusBaru !== 'active');
        if ($jadiNonSuper) {
            $superAktifLain = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND status = 'active' AND id != ?",
                [$userId]
            );
            if ($superAktifLain === 0) {
                $fail['error'] = 'Tidak bisa menurunkan atau menonaktifkan Super Admin aktif terakhir.';
                return $fail;
            }
        }

        // Admin yang diturunkan tidak boleh meninggalkan data: device, operator, dan jadwal
        // akan kehilangan pemilik yang bisa melihatnya. Pindahkan dulu.
        if ($user['role'] === 'admin' && $roleBaru !== 'admin') {
            $terpakai = self::pemakaianUser($userId);
            if ($terpakai !== []) {
                $fail['error'] = 'Admin ini masih punya data: ' . implode(', ', $terpakai) . '. Pindahkan datanya dulu sebelum diturunkan.';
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
        if (array_key_exists('subscription_tier', $fields)) {
            $tier = (string) $fields['subscription_tier'];
            if (in_array($tier, ['demo', 'pro', 'lifetime'], true)) {
                $set['subscription_tier'] = $tier;
                if ($tier === 'lifetime') {
                    $set['subscription_until'] = null;
                }
                // Operator yang mendaftar sendiri (tanpa owner) jadi owner bisnisnya sendiri
                // saat paketnya Pro atau Lifetime. Staf milik admin tidak pernah naik sendiri.
                if (($tier === 'pro' || $tier === 'lifetime') && ($user['role'] ?? '') === 'operator' && empty($user['owner_id']) && !array_key_exists('role', $fields)) {
                    $set['role'] = 'admin';
                }
            }
        }
        if (array_key_exists('subscription_until', $fields)) {
            if (($set['subscription_tier'] ?? $user['subscription_tier'] ?? '') === 'lifetime') {
                $set['subscription_until'] = null;
            } else {
                $set['subscription_until'] = !empty($fields['subscription_until']) ? (string) $fields['subscription_until'] : null;
            }
        }
        if (array_key_exists('subscription_max_devices', $fields)) {
            $set['subscription_max_devices'] = max(1, (int) $fields['subscription_max_devices']);
        }
        if (array_key_exists('subscription_max_users', $fields)) {
            $set['subscription_max_users'] = max(1, (int) $fields['subscription_max_users']);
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
     * Ambil token autentikasi ekstensi/mobile dari header.
     * Mendukung X-Extension-Key atau Authorization: Bearer <token>.
     */
    public static function extractBearerToken(): ?string
    {
        // 1. Query parameter (?token= or ?api_token= or ?key=) - Kebal dari header-stripping di LiteSpeed/Apache/FastCGI
        $qToken = $_GET['token'] ?? $_GET['api_token'] ?? $_GET['key'] ?? '';
        if ($qToken !== '') {
            $t = trim((string) $qToken);
            if (preg_match('/^[a-f0-9]{32,64}$/', $t) === 1) {
                return $t;
            }
        }

        // 2. POST parameter
        $pToken = $_POST['token'] ?? $_POST['api_token'] ?? '';
        if ($pToken !== '') {
            $t = trim((string) $pToken);
            if (preg_match('/^[a-f0-9]{32,64}$/', $t) === 1) {
                return $t;
            }
        }

        // 3. Header X-Extension-Key
        $token = $_SERVER['HTTP_X_EXTENSION_KEY'] ?? $_SERVER['REDIRECT_HTTP_X_EXTENSION_KEY'] ?? $_SERVER['X_EXTENSION_KEY'] ?? '';
        if ($token !== '') {
            $t = trim((string) $token);
            if (preg_match('/^[a-f0-9]{32,64}$/', $t) === 1) {
                return $t;
            }
        }

        // 4. Header Authorization: Bearer <token>
        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($hdr === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $hdr = (string) $value;
                    break;
                }
                if (strcasecmp($name, 'X-Extension-Key') === 0) {
                    $t = trim((string) $value);
                    if (preg_match('/^[a-f0-9]{32,64}$/', $t) === 1) {
                        return $t;
                    }
                }
            }
        }

        if ($hdr !== '' && stripos($hdr, 'bearer ') === 0) {
            $t = trim(substr($hdr, 7));
            return preg_match('/^[a-f0-9]{32,64}$/', $t) === 1 ? $t : null;
        }

        return null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function isExtensionRequest(): bool
    {
        if (!empty($_SERVER['HTTP_X_EXTENSION_KEY']) || !empty($_SERVER['REDIRECT_HTTP_X_EXTENSION_KEY'])) {
            return true;
        }
        $origin = strtolower(trim((string) ($_SERVER['HTTP_ORIGIN'] ?? '')));
        if ($origin !== '' && strpos($origin, 'chrome-extension://') === 0) {
            return true;
        }
        $clientPlat = strtolower(trim((string) ($_SERVER['HTTP_X_CLIENT_PLATFORM'] ?? '')));
        if ($clientPlat === 'chrome-extension' || $clientPlat === 'extension') {
            return true;
        }
        $appPlat = strtolower(trim((string) ($_SERVER['HTTP_X_APP_PLATFORM'] ?? '')));
        if ($appPlat === 'chrome-extension' || $appPlat === 'extension') {
            return true;
        }
        return false;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        if (self::$sessionChecked) {
            return null;
        }
        self::$sessionChecked = true;

        // Token-based auth (Chrome Extension / Mobile API) diprioritaskan jika
        // header Authorization Bearer / ?token= dikirim eksplisit, agar tidak
        // pernah tertukar dengan cookie session akun lain di browser yang sama.
        $token = self::extractBearerToken();
        if ($token !== null) {
            $user = Db::fetchOne(
                'SELECT id, username, full_name, phone, avatar_url, role, owner_id, subscription_tier, subscription_until, trial_claimed_at, subscription_max_devices, subscription_max_users, status, last_login_at, created_at
                 FROM users WHERE api_token = ? AND status = ? LIMIT 1',
                [$token, 'active']
            );

            $user = $user === null ? null : self::paketEfektif($user);
            if ($user !== null && self::isExtensionRequest() && class_exists('Repo')) {
                try {
                    Repo::devices()->touchExtensionDevice(
                        (int) $user['id'],
                        !empty($user['phone']) ? (string) $user['phone'] : null
                    );
                } catch (\Throwable $e) {
                }
            }
            self::$user = $user;
            return $user;
        }

        $uid = $_SESSION['user_id'] ?? null;
        if ($uid !== null) {
            $user = Db::fetchOne(
                'SELECT id, username, full_name, phone, avatar_url, role, owner_id, subscription_tier, subscription_until, trial_claimed_at, subscription_max_devices, subscription_max_users, status, last_login_at, created_at
                 FROM users WHERE id = ? AND status = ? LIMIT 1',
                [$uid, 'active']
            );

            $user = $user === null ? null : self::paketEfektif($user);
            self::$user = $user;
            return $user;
        }

        return null;
    }

    /**
     * Cek apakah user saat ini memiliki akses Pro aktif (baik berlangganan Pro, Lifetime, Superadmin,
     * maupun sedang aktif dalam periode Free Trial 7 Hari).
     */
    public static function hasProAccess(?array $user = null): bool
    {
        if ($user === null) {
            $user = self::user();
        }
        if ($user === null) {
            return false;
        }
        if (($user['role'] ?? '') === 'superadmin') {
            return true;
        }
        $tier = (string) ($user['subscription_tier'] ?? 'demo');
        if ($tier === 'lifetime') {
            return true;
        }
        if ($tier === 'pro') {
            $until = $user['subscription_until'] ?? null;
            if ($until === null) {
                return true;
            }
            return strtotime((string) $until) >= time();
        }
        return false;
    }

    /**
     * Hitung sisa hari Free Trial jika akun berstatus Pro karena trial.
     */
    public static function trialDaysLeft(array $user): int
    {
        if (($user['subscription_tier'] ?? '') !== 'pro') {
            return 0;
        }
        $until = $user['subscription_until'] ?? null;
        if (!$until) {
            return 0;
        }
        $diff = strtotime((string) $until) - time();
        return max(0, (int) ceil($diff / 86400));
    }

    /**
     * Paket yang berlaku untuk akun ini. Operator mengikuti paket owner-nya (admin):
     * admin Pro berarti operatornya Pro, walau baris operator sendiri bernilai demo.
     * Operator tanpa owner aktif, dan semua akun selain operator, memakai paketnya sendiri.
     */
    public static function paketEfektif(array $user): array
    {
        // Jika akun Pro punya masa aktif (subscription_until), cek apakah sudah expired
        $tier = (string) ($user['subscription_tier'] ?? 'demo');
        if ($tier === 'pro' && !empty($user['subscription_until'])) {
            if (strtotime((string) $user['subscription_until']) < time()) {
                // Trial atau langganan Pro habis -> kembali otomatis ke paket Free / Demo
                $user['subscription_tier'] = 'demo';
                $user['subscription_max_devices'] = 1;
                $user['subscription_max_users'] = 1;
            }
        }

        if (($user['role'] ?? '') !== 'operator') {
            return $user;
        }
        $owner = (int) ($user['owner_id'] ?? 0);
        if ($owner <= 0) {
            return $user;
        }
        self::ensureSchema();
        $paket = Db::fetchOne(
            "SELECT subscription_tier, subscription_until, subscription_max_devices, subscription_max_users
             FROM users WHERE id = ? AND role = 'admin' AND status = 'active' LIMIT 1",
            [$owner]
        );
        if ($paket === null) {
            return $user;
        }
        // Jika owner pro expired, ikut demo
        if (($paket['subscription_tier'] ?? '') === 'pro' && !empty($paket['subscription_until'])) {
            if (strtotime((string) $paket['subscription_until']) < time()) {
                $paket['subscription_tier'] = 'demo';
                $paket['subscription_max_devices'] = 1;
                $paket['subscription_max_users'] = 1;
            }
        }
        foreach ($paket as $kolom => $nilai) {
            $user[$kolom] = $nilai;
        }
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
            if (self::isExtensionRequest()) {
                ApiResponse::fail('Token lisensi tidak valid atau kuota paket Free telah habis. Silakan login ulang atau Upgrade ke Paket Pro.', 401);
            }
            ApiResponse::unauthorized();
        }
        if (self::isExtensionRequest() && !self::hasProAccess($u) && class_exists('RateLimit')) {
            $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
            $allowPass = (
                strpos($reqUri, '/auth/') !== false
                || strpos($reqUri, '/billing/') !== false
                || strpos($reqUri, '/extension/heartbeat') !== false
                || strpos($reqUri, '/blast/extension-report') !== false
            );
            if (!$allowPass) {
                $qStats = RateLimit::getQuotaStats($u);
                if ((int) ($qStats['remaining'] ?? 1) <= 0) {
                    if (class_exists('ApiToken')) {
                        try {
                            ApiToken::rotate((int) $u['id']);
                        } catch (\Throwable $e) {
                        }
                    }
                    $lim = (int) ($qStats['limit'] ?? 10);
                    ApiResponse::fail(
                        'Kuota paket Free (' . $lim . ' pesan) sudah habis - token lisensi tidak valid lagi. Silakan Upgrade ke Paket Pro.',
                        403,
                        [
                            'upgrade_required' => true,
                            'quota'            => $qStats,
                            'checkout_url'     => 'https://wablast.mikro.co.id/app/checkout.php',
                        ]
                    );
                }
            }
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

    public static function regenerateCsrf(): void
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
    /**
     * Tulis nama lengkap dan foto user. Nilai null mengosongkan kolom.
     * Pemotongan dan trim dilakukan route, di sini hanya penulisan.
     */
    public static function updateProfile(int $userId, ?string $fullName, ?string $avatarUrl): void
    {
        Db::query(
            'UPDATE users SET full_name = ?, avatar_url = ? WHERE id = ?',
            [$fullName, $avatarUrl, $userId]
        );
    }

    /**
     * Hapus akun. Hanya superadmin. Akun yang masih punya data (device, operator,
     * jadwal, blast, template, antrean, kontak) tidak dihapus: foreign key memakai
     * SET NULL, jadi datanya diam-diam kehilangan pemilik. Pindahkan atau nonaktifkan dulu.
     *
     * @return array{ok:bool,error?:string}
     */
    public static function hapusUser(int $targetId, array $pelaku): array
    {
        $isSuper = ($pelaku['role'] ?? '') === 'superadmin';
        $isAdmin = ($pelaku['role'] ?? '') === 'admin';
        if (!$isSuper && !$isAdmin) {
            return ['ok' => false, 'error' => 'Hanya Admin atau Super Admin yang bisa menghapus akun.'];
        }
        if ((int) ($pelaku['id'] ?? 0) === $targetId) {
            return ['ok' => false, 'error' => 'Anda tidak bisa menghapus akun sendiri.'];
        }
        $target = Db::fetchOne('SELECT id, username, role, owner_id, status, avatar_url FROM users WHERE id = ? LIMIT 1', [$targetId]);
        if ($target === null) {
            return ['ok' => false, 'error' => 'User tidak ditemukan.'];
        }

        // Admin bisnis hanya bisa menghapus staf CS miliknya sendiri
        if ($isAdmin) {
            if ($target['role'] !== 'operator' || (int) ($target['owner_id'] ?? 0) !== (int) $pelaku['id']) {
                return ['ok' => false, 'error' => 'Admin hanya bisa menghapus staf CS miliknya sendiri.'];
            }
        }

        // Hanya superadmin aktif terakhir yang dijaga.
        if ($target['role'] === 'superadmin' && $target['status'] === 'active') {
            $sisa = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM users WHERE role = ? AND status = 'active' AND id != ?",
                [$target['role'], $targetId]
            );
            if ($sisa === 0) {
                return ['ok' => false, 'error' => 'Tidak bisa menghapus ' . $target['role'] . ' aktif terakhir.'];
            }
        }

        // Jika penghapus adalah Admin bisnis (menghapus staf CS miliknya): wariskan aset operasional ke owner bisnis, lalu hapus akun staf.
        if ($isAdmin && !$isSuper) {
            $ownerId = (int) $pelaku['id'];
            Db::transaction(static function () use ($ownerId, $targetId): void {
                Db::query('UPDATE devices SET created_by = ? WHERE created_by = ?', [$ownerId, $targetId]);
                Db::query('UPDATE scheduled_messages SET created_by = ? WHERE created_by = ?', [$ownerId, $targetId]);
                Db::query('UPDATE broadcast_campaigns SET created_by = ? WHERE created_by = ?', [$ownerId, $targetId]);
                Db::query('UPDATE message_templates SET created_by = ? WHERE created_by = ?', [$ownerId, $targetId]);
                Db::query('UPDATE message_queue SET created_by = ? WHERE created_by = ?', [$ownerId, $targetId]);
                Db::query('UPDATE contacts SET owner_id = ? WHERE owner_id = ?', [$ownerId, $targetId]);
                try { Db::query('DELETE FROM contact_categories WHERE owner_id = ?', [$targetId]); } catch (Throwable $e) {}
                Db::query('DELETE FROM audit_logs WHERE user_id = ?', [$targetId]);
                Db::query('DELETE FROM users WHERE id = ?', [$targetId]);
            });
            Audit::log('user.deleted', 'users', (string) $targetId, ['username' => $target['username'], 'role' => $target['role']]);
            return ['ok' => true];
        }

        // Jika penghapus adalah Super Admin: HAPUS BERSIH (Cascade Purge) seluruh jejak & data milik user tersebut
        // (termasuk staf operator di bawahnya, device, riwayat pesan masuk/keluar, auto-reply, AI bot, kontak,
        // kategori label, kampanye blast + penerima, jadwal, antrean pesan, template, invoice, setting, & log user).
        $avatarsToDelete = [];
        if (!empty($target['avatar_url'])) {
            $avatarsToDelete[] = (string) $target['avatar_url'];
        }
        $subRows = Db::fetchAll('SELECT id, avatar_url FROM users WHERE owner_id = ?', [$targetId]);
        $subIds = [];
        foreach ($subRows as $sr) {
            $subIds[] = (int) $sr['id'];
            if (!empty($sr['avatar_url'])) {
                $avatarsToDelete[] = (string) $sr['avatar_url'];
            }
        }
        $allUserIds = array_values(array_unique(array_merge([$targetId], $subIds)));
        $phUsers = implode(',', array_fill(0, count($allUserIds), '?'));

        $purgedSummary = Db::transaction(static function () use ($targetId, $subIds, $allUserIds, $phUsers): array {
            $devRows = Db::fetchAll("SELECT id, device_code FROM devices WHERE created_by IN ({$phUsers})", $allUserIds);
            $devIds = [];
            $devCodes = [];
            foreach ($devRows as $dr) {
                $devIds[] = (int) $dr['id'];
                if (!empty($dr['device_code'])) {
                    $devCodes[] = (string) $dr['device_code'];
                }
            }

            $msgDeleted = 0;
            if ($devIds !== []) {
                $phDevs = implode(',', array_fill(0, count($devIds), '?'));
                $msgDeleted = Db::query("DELETE FROM messages WHERE device_id IN ({$phDevs})", $devIds)->rowCount();
                Db::query("DELETE FROM auto_replies WHERE device_id IN ({$phDevs})", $devIds);
                foreach (['ai_rules', 'ai_bots', 'ai_usage'] as $optTbl) {
                    try { Db::query("DELETE FROM `{$optTbl}` WHERE device_id IN ({$phDevs})", $devIds); } catch (Throwable $e) {}
                }
                Db::query("DELETE FROM contacts WHERE device_id IN ({$phDevs})", $devIds);
            }

            if ($devCodes !== []) {
                $phCodes = implode(',', array_fill(0, count($devCodes), '?'));
                Db::query("DELETE FROM scheduled_messages WHERE device_code IN ({$phCodes})", $devCodes);
                Db::query("DELETE FROM message_queue WHERE device_code IN ({$phCodes})", $devCodes);
                try { Db::query("DELETE FROM command_queue WHERE device_code IN ({$phCodes})", $devCodes); } catch (Throwable $e) {}
                try { Db::query("DELETE FROM session_backups WHERE device_code IN ({$phCodes})", $devCodes); } catch (Throwable $e) {}
            }

            $campIds = array_map('intval', array_column(
                Db::fetchAll("SELECT id FROM broadcast_campaigns WHERE created_by IN ({$phUsers})", $allUserIds),
                'id'
            ));
            if ($campIds !== []) {
                $phCamps = implode(',', array_fill(0, count($campIds), '?'));
                try { Db::query("DELETE FROM broadcast_recipients WHERE campaign_id IN ({$phCamps})", $campIds); } catch (Throwable $e) {}
            }
            try { Db::query("DELETE FROM broadcast_campaigns WHERE created_by IN ({$phUsers})", $allUserIds); } catch (Throwable $e) {}

            Db::query("DELETE FROM scheduled_messages WHERE created_by IN ({$phUsers})", $allUserIds);
            Db::query("DELETE FROM message_queue WHERE created_by IN ({$phUsers})", $allUserIds);
            Db::query("DELETE FROM message_templates WHERE created_by IN ({$phUsers})", $allUserIds);
            try { Db::query("DELETE FROM command_queue WHERE created_by IN ({$phUsers})", $allUserIds); } catch (Throwable $e) {}
            try { Db::query("DELETE FROM session_backups WHERE created_by IN ({$phUsers})", $allUserIds); } catch (Throwable $e) {}
            Db::query("DELETE FROM contacts WHERE owner_id IN ({$phUsers})", $allUserIds);
            try { Db::query("DELETE FROM contact_categories WHERE owner_id IN ({$phUsers})", $allUserIds); } catch (Throwable $e) {}
            Db::query("DELETE FROM devices WHERE created_by IN ({$phUsers})", $allUserIds);

            foreach (['invoices', 'ai_usage'] as $uTbl) {
                try { Db::query("DELETE FROM `{$uTbl}` WHERE user_id IN ({$phUsers})", $allUserIds); } catch (Throwable $e) {}
            }
            foreach ($allUserIds as $uid) {
                try { Db::query('DELETE FROM settings WHERE skey LIKE ?', ['%\\_U' . (int) $uid]); } catch (Throwable $e) {}
            }
            Db::query("DELETE FROM audit_logs WHERE user_id IN ({$phUsers})", $allUserIds);

            if ($subIds !== []) {
                $phSubs = implode(',', array_fill(0, count($subIds), '?'));
                Db::query("DELETE FROM users WHERE id IN ({$phSubs})", $subIds);
            }
            Db::query('DELETE FROM users WHERE id = ?', [$targetId]);

            return [
                'devices'   => count($devIds),
                'messages'  => $msgDeleted,
                'campaigns' => count($campIds),
                'sub_users' => count($subIds),
            ];
        });

        foreach ($avatarsToDelete as $av) {
            if (str_starts_with($av, 'uploads/avatars/') && !str_contains($av, '..')) {
                $fullAv = dirname(__DIR__) . '/' . $av;
                if (is_file($fullAv)) {
                    @unlink($fullAv);
                }
            }
        }

        Audit::log('user.deleted', 'users', (string) $targetId, [
            'username' => $target['username'],
            'role'     => $target['role'],
            'purged'   => $purgedSummary,
        ]);
        return ['ok' => true, 'purged' => $purgedSummary];
    }

    /**
     * Data yang masih menempel pada user (pemilik): dipakai hapus dan turun role.
     * Hasilnya daftar ringkas, kosong kalau tidak ada.
     *
     * @return string[]
     */
    public static function pemakaianUser(int $userId): array
    {
        $pakai = [
            'device'   => 'SELECT COUNT(*) FROM devices WHERE created_by = ? AND deleted_at IS NULL',
            'operator' => 'SELECT COUNT(*) FROM users WHERE owner_id = ?',
            'jadwal'   => 'SELECT COUNT(*) FROM scheduled_messages WHERE created_by = ?',
            'blast'    => 'SELECT COUNT(*) FROM broadcast_campaigns WHERE created_by = ?',
            'template' => 'SELECT COUNT(*) FROM message_templates WHERE created_by = ?',
            'antrean'  => 'SELECT COUNT(*) FROM message_queue WHERE created_by = ?',
            'kontak'   => 'SELECT COUNT(*) FROM contacts WHERE owner_id = ?',
        ];
        $terpakai = [];
        foreach ($pakai as $label => $sql) {
            $n = (int) Db::fetchValue($sql, [$userId]);
            if ($n > 0) {
                $terpakai[] = $n . ' ' . $label;
            }
        }
        return $terpakai;
    }

    /**
     * Pindahkan semua data milik admin $dari ke admin $ke. Hanya superadmin.
     * Semua atau tidak sama sekali: kontak yang nomornya sudah ada di buku tujuan
     * membatalkan pemindahan sebelum ada yang berubah. Dicatat di audit log.
     *
     * @return array{ok:bool,error?:string,dipindah?:array<string,int>}
     */
    public static function pindahPemilik(int $dari, int $ke, array $pelaku): array
    {
        if (($pelaku['role'] ?? '') !== 'superadmin') {
            return ['ok' => false, 'error' => 'Hanya Super Admin yang bisa memindahkan data.'];
        }
        if ($dari === $ke) {
            return ['ok' => false, 'error' => 'Admin asal dan tujuan sama.'];
        }
        $asal   = Db::fetchOne('SELECT id, role, status FROM users WHERE id = ? LIMIT 1', [$dari]);
        $tujuan = Db::fetchOne('SELECT id, role, status FROM users WHERE id = ? LIMIT 1', [$ke]);
        if ($asal === null || $asal['role'] !== 'admin') {
            return ['ok' => false, 'error' => 'Asal pemindahan harus akun admin.'];
        }
        if ($tujuan === null || $tujuan['role'] !== 'admin' || $tujuan['status'] !== 'active') {
            return ['ok' => false, 'error' => 'Tujuan pemindahan harus admin yang aktif.'];
        }

        $bentrok = (int) Db::fetchValue(
            'SELECT COUNT(*) FROM contacts c JOIN contacts t ON t.jid = c.jid AND t.owner_id = ? WHERE c.owner_id = ?',
            [$ke, $dari]
        );
        if ($bentrok > 0) {
            return ['ok' => false, 'error' => $bentrok . ' kontak sudah ada di buku admin tujuan. Hapus atau gabungkan dulu, data tidak dipindah.'];
        }

        return Db::transaction(static function () use ($dari, $ke) {
            $dipindah = [];
            $langkah = [
                'devices'  => 'UPDATE devices SET created_by = ? WHERE created_by = ?',
                'operator' => "UPDATE users SET owner_id = ? WHERE owner_id = ? AND role = 'operator'",
                'jadwal'   => 'UPDATE scheduled_messages SET created_by = ? WHERE created_by = ?',
                'blast'    => 'UPDATE broadcast_campaigns SET created_by = ? WHERE created_by = ?',
                'template' => 'UPDATE message_templates SET created_by = ? WHERE created_by = ?',
                'antrean'  => 'UPDATE message_queue SET created_by = ? WHERE created_by = ?',
                'backup'   => 'UPDATE session_backups SET created_by = ? WHERE created_by = ?',
                'kontak'   => 'UPDATE contacts SET owner_id = ? WHERE owner_id = ?',
            ];
            foreach ($langkah as $label => $sql) {
                $dipindah[$label] = Db::query($sql, [$ke, $dari])->rowCount();
            }
            Audit::log('user.data_pindah', 'users', (string) $dari, ['ke' => $ke, 'dipindah' => $dipindah]);
            return ['ok' => true, 'dipindah' => $dipindah];
        });
    }

    /** Paket langganan (tier, batas device, batas staf) hanya milik Super Admin. */
    public static function bolehKelolaPaket(array $actor): bool
    {
        return ($actor['role'] ?? '') === 'superadmin';
    }

    /** Apakah body permintaan ubah akun menyentuh paket (tier, until, batas device, batas staf). */
    public static function memintaUbahPaket(array $body): bool
    {
        return array_intersect(array_keys($body), ['subscription_tier', 'subscription_until', 'subscription_max_devices', 'subscription_max_users']) !== [];
    }

    /** Tulis nama usaha. Kosong = dihapus. */
    public static function setBusinessName(int $userId, ?string $namaUsaha): void
    {
        Db::query('UPDATE users SET business_name = ? WHERE id = ?', [$namaUsaha, $userId]);
    }

    /**
     * Nama usaha yang ditampilkan untuk user ini. Operator memakai nama usaha
     * admin pemiliknya, jadi karyawan tampil di bisnis yang sama dengan ownernya.
     */
    public static function namaUsaha(array $user): ?string
    {
        $row = Db::fetchOne('SELECT role, owner_id, business_name FROM users WHERE id = ?', [(int) ($user['id'] ?? 0)]);
        if ($row === null) {
            return null;
        }
        $sumber = $row;
        if (($row['role'] ?? '') === 'operator' && !empty($row['owner_id'])) {
            $sumber = Db::fetchOne('SELECT business_name FROM users WHERE id = ?', [(int) $row['owner_id']]) ?? [];
        }
        $nama = trim((string) ($sumber['business_name'] ?? ''));
        return $nama === '' ? null : $nama;
    }


    /** Ganti hanya foto user; nama lengkap tidak disentuh. */
    public static function setAvatarUrl(int $userId, string $avatarUrl): void
    {
        Db::query('UPDATE users SET avatar_url = ? WHERE id = ?', [$avatarUrl, $userId]);
    }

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
