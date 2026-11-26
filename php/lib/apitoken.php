<?php
declare(strict_types=1);

/**
 * Autentikasi Node.js (VPS) -> api.php (hosting).
 *
 * Arah request SELALU Node -> api.php via HTTPS outbound, bukan sebaliknya.
 * Shared hosting sering memblokir outbound ke IP/port non-standar, jadi kalau
 * PHP yang memanggil VPS, request akan gagal atau timeout.
 *
 * Token dibaca dari tabel `settings` (diisi install.php), bukan hardcode.
 * Rotasi token = UPDATE settings, tanpa menyentuh kode.
 */

final class ApiToken
{
    /** @var array<string,mixed>|null */
    private static $principal = null;

    private function __construct()
    {
    }

    /**
     * Ambil token dari header Authorization: Bearer <token>
     */
    public static function bearerToken(): ?string
    {
        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

        if ($hdr === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $hdr = (string) $value;
                    break;
                }
            }
        }

        if ($hdr === '' || stripos($hdr, 'bearer ') !== 0) {
            return null;
        }

        $token = trim(substr($hdr, 7));
        // Token install.php = 64 hex char
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1 ? $token : null;
    }

    /**
     * Verifikasi token. Keluar dengan JSON 401 kalau tidak valid.
     *
     * @return array<string,mixed> baris user pemilik token
     */
    public static function require(): array
    {
        if (self::$principal !== null) {
            return self::$principal;
        }

        $token = self::bearerToken();
        if ($token === null) {
            ApiResponse::unauthorized('Token API tidak ditemukan. Kirim header Authorization: Bearer <token>.');
        }

        $expected = Settings::nodeApiToken();
        if ($expected === '') {
            error_log('[wagw-token] NODE_API_TOKEN kosong di tabel settings');
            ApiResponse::fail('Server belum dikonfigurasi.', 503);
        }

        // hash_equals = constant-time, mencegah timing attack
        if (!hash_equals($expected, (string) $token)) {
            Audit::log('gateway.token_invalid', 'system', null, [
                'ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'prefix' => substr((string) $token, 0, 8),
            ]);
            ApiResponse::unauthorized('Token API tidak valid.');
        }

        $user = Db::fetchOne(
            'SELECT id, username, role, status FROM users
             WHERE api_token = ? AND status = ? LIMIT 1',
            [$token, 'active']
        );

        if ($user === null) {
            ApiResponse::unauthorized('Token API tidak valid.');
        }

        self::$principal = $user;
        return $user;
    }

    /**
     * Rotasi token untuk sebuah user. Dipakai endpoint admin.
     * @return string token baru
     */
    public static function rotate(int $userId): string
    {
        $new = bin2hex(random_bytes(32));
        Db::query(
            'UPDATE users SET api_token = ?, api_token_created_at = ? WHERE id = ?',
            [$new, date('Y-m-d H:i:s'), $userId]
        );
        return $new;
    }

    /**
     * Pasang token bridge ke user yang sudah ada.
     * Token juga disalin ke settings supaya perbandingan di require()
     * tidak perlu scan tabel users.
     *
     * @return string token baru
     */
    public static function attachTo(int $userId): string
    {
        $new = bin2hex(random_bytes(32));
        Db::query(
            'UPDATE users SET api_token = ?, api_token_created_at = ? WHERE id = ?',
            [$new, date('Y-m-d H:i:s'), $userId]
        );
        Settings::set('NODE_API_TOKEN', $new);
        return $new;
    }

    /**
     * Fingerprint singkat untuk identifier rate limit.
     */
    public static function fingerprint(): string
    {
        $token = self::bearerToken();
        return $token === null ? 'anon' : substr($token, 0, 12);
    }
}