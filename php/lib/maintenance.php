<?php
declare(strict_types=1);

/**
 * Maintenance & Freeze Guard Module
 * 
 * Mengatur perlindungan integritas data saat server sedang dalam pemeliharaan berkala:
 * 1. Pengecekan status pemeliharaan mobile/server.
 * 2. Database Freeze Guard: Menolak mutasi (POST, PUT, DELETE, PATCH) dari akun non-superadmin
 *    dengan response 503 Service Unavailable agar database tidak bentrok/rusak.
 * 3. Whitelist: Superadmin dan jalur gateway penting tetap diizinkan.
 */
final class MaintenanceGuard
{
    private static ?array $config = null;

    /**
     * Ambil status konfigurasi maintenance saat ini.
     *
     * @return array{enabled: bool, title: string, message: string, until: string, contact_url: string}
     */
    public static function status(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }

        try {
            $rows = Db::fetchAll("SELECT config_key, config_value FROM app_customizer WHERE config_key LIKE 'maintenance_%'");
            $map = [];
            foreach ($rows as $r) {
                $map[$r['config_key']] = $r['config_value'];
            }

            self::$config = [
                'enabled'     => ($map['maintenance_enabled'] ?? '0') === '1',
                'title'       => (string)($map['maintenance_title'] ?? 'Server Sedang Dalam Pemeliharaan'),
                'title_id'    => (string)($map['maintenance_title_id'] ?? ($map['maintenance_title'] ?? '')),
                'title_en'    => (string)($map['maintenance_title_en'] ?? ''),
                'message'     => (string)($map['maintenance_message'] ?? ''),
                'message_id'  => (string)($map['maintenance_message_id'] ?? ($map['maintenance_message'] ?? '')),
                'message_en'  => (string)($map['maintenance_message_en'] ?? ''),
                'until'       => (string)($map['maintenance_until'] ?? ''),
                'contact_url' => (string)($map['maintenance_contact_url'] ?? ''),
            ];
        } catch (Throwable $e) {
            self::$config = [
                'enabled'     => false,
                'title'       => 'Server Sedang Dalam Pemeliharaan',
                'message'     => '',
                'until'       => '',
                'contact_url' => '',
            ];
        }

        return self::$config;
    }

    /**
     * Cek apakah maintenance mode sedang aktif.
     */
    public static function isUnderMaintenance(): bool
    {
        return self::status()['enabled'] === true;
    }

    /**
     * Reset cache status (dipakai saat superadmin mengubah setting).
     */
    public static function clearCache(): void
    {
        self::$config = null;
    }

    /**
     * Terapkan proteksi pembekuan (Freeze Guard).
     * Jika maintenance aktif dan user bukan superadmin, hentikan request mutasi/transaksi
     * dengan balasan HTTP 503 Service Unavailable ramah.
     */
    public static function enforce(?array $user, string $method, string $path): void
    {
        if (!self::isUnderMaintenance()) {
            return;
        }

        // 1. Superadmin selalu lolos (Superadmin Whitelist)
        if ($user !== null && ($user['role'] ?? '') === 'superadmin') {
            return;
        }

        // 2. Endpoint yang selalu diperbolehkan walau maintenance
        $allowedPrefixes = [
            '/api/v1/app/customizer',
            '/api/v1/auth/login',
            '/api/v1/auth/logout',
            '/api/v1/auth/me',
            '/api/v1/gateway/',
        ];

        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return;
            }
        }

        // 3. Blokir semua mutasi data dan batasi akses non-superadmin
        $st = self::status();
        $msg = !empty($st['message']) ? $st['message'] : 'Server sedang dalam pemeliharaan berkala.';
        if (!empty($st['until'])) {
            $msg .= ' Estimasi selesai: ' . $st['until'] . '.';
        }

        ApiResponse::fail(
            $msg,
            503,
            [
                'maintenance' => [
                    'title'       => $st['title'],
                    'message'     => $st['message'],
                    'until'       => $st['until'],
                    'contact_url' => $st['contact_url'],
                ],
                'code' => 'SERVER_MAINTENANCE'
            ]
        );
    }
}
