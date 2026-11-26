<?php
declare(strict_types=1);

/**
 * WhatsApp OTP Service for registration verification across Website, Mobile, and Extension.
 * Uses file-backed storage in sys_get_temp_dir() to avoid DB schema migrations,
 * and queues OTP messages via the first connected WA Gateway device.
 */
final class OtpService
{
    private const OTP_TTL_SECONDS = 600; // 10 minutes
    private const PHONE_WINDOW_SECONDS = 600;
    private const PHONE_MAX_HITS = 3;
    private const IP_WINDOW_SECONDS = 600;
    private const IP_MAX_HITS = 10;

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    }

    /**
     * @return array{ok:bool, error?:string, retry_after?:int}
     */
    private static function checkRateLimit(string $bucketKey, int $maxHits, int $windowSeconds): array
    {
        $file = sys_get_temp_dir() . '/wagw_otp_rl_' . sha1($bucketKey) . '.json';
        $now = time();
        $hits = [];
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $hits = array_values(array_filter($decoded, static fn($ts) => is_int($ts) && ($now - $ts) < $windowSeconds));
            }
        }
        if (count($hits) >= $maxHits) {
            $oldest = $hits[0] ?? $now;
            $retryAfter = max(1, $windowSeconds - ($now - $oldest));
            return ['ok' => false, 'retry_after' => $retryAfter];
        }
        $hits[] = $now;
        @file_put_contents($file, json_encode($hits), LOCK_EX);
        return ['ok' => true];
    }

    /**
     * @return array{ok:bool, error?:string, status?:int, expires_in?:int}
     */
    public static function send(string $rawPhone, string $ip): array
    {
        $phone = self::normalizePhone($rawPhone);
        if (strlen($phone) < 9 || strlen($phone) > 15) {
            return ['ok' => false, 'status' => 422, 'error' => 'Format nomor WhatsApp tidak valid.'];
        }

        $existing = Db::fetchOne('SELECT id FROM users WHERE phone = ? LIMIT 1', [$phone]);
        if ($existing !== null) {
            return ['ok' => false, 'status' => 409, 'error' => 'Nomor HP sudah terdaftar. Gunakan nomor lain.'];
        }

        $phoneRl = self::checkRateLimit('phone:' . $phone, self::PHONE_MAX_HITS, self::PHONE_WINDOW_SECONDS);
        if (!$phoneRl['ok']) {
            return [
                'ok' => false,
                'status' => 429,
                'error' => 'Terlalu banyak permintaan OTP untuk nomor ini. Coba lagi dalam ' . ceil(($phoneRl['retry_after'] ?? 60) / 60) . ' menit.',
            ];
        }

        if ($ip !== '' && $ip !== '127.0.0.1' && $ip !== '::1') {
            $ipRl = self::checkRateLimit('ip:' . $ip, self::IP_MAX_HITS, self::IP_WINDOW_SECONDS);
            if (!$ipRl['ok']) {
                return [
                    'ok' => false,
                    'status' => 429,
                    'error' => 'Terlalu banyak permintaan OTP dari jaringan ini. Coba lagi beberapa menit lagi.',
                ];
            }
        }

        $device = Db::fetchOne("SELECT id FROM devices WHERE status = 'connected' ORDER BY id ASC LIMIT 1");
        if ($device === null || empty($device['id'])) {
            return [
                'ok' => false,
                'status' => 503,
                'error' => 'Sistem pengirim OTP belum siap (tidak ada device WA yang terhubung).',
            ];
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpFile = sys_get_temp_dir() . '/wagw_otp_' . sha1($phone) . '.json';
        $payload = [
            'hash' => hash('sha256', $otp),
            'expires_at' => time() + self::OTP_TTL_SECONDS,
            'attempts' => 0,
            'verified' => false,
        ];
        @file_put_contents($otpFile, json_encode($payload), LOCK_EX);

        $message = "Kode OTP WA Blast Anda: *{$otp}*\nBerlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.";
        Db::insert(
            'INSERT INTO message_queue (device_id, recipient, message, status, created_at) VALUES (?, ?, ?, ?, NOW())',
            [(int) $device['id'], $phone, $message, 'pending']
        );

        return ['ok' => true, 'expires_in' => self::OTP_TTL_SECONDS];
    }

    /**
     * @return array{ok:bool, error?:string, status?:int}
     */
    public static function verify(string $rawPhone, string $code, bool $consume = false): array
    {
        $phone = self::normalizePhone($rawPhone);
        $cleanCode = preg_replace('/\D+/', '', trim($code)) ?? '';
        if ($phone === '' || strlen($cleanCode) !== 6) {
            return ['ok' => false, 'status' => 422, 'error' => 'Kode OTP harus 6 digit angka.'];
        }

        $otpFile = sys_get_temp_dir() . '/wagw_otp_' . sha1($phone) . '.json';
        if (!is_file($otpFile)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Kode OTP tidak ditemukan atau sudah kedaluwarsa.'];
        }

        $data = json_decode((string) @file_get_contents($otpFile), true);
        if (!is_array($data) || empty($data['hash']) || empty($data['expires_at'])) {
            return ['ok' => false, 'status' => 400, 'error' => 'Kode OTP tidak valid.'];
        }

        if (time() > (int) $data['expires_at']) {
            @unlink($otpFile);
            return ['ok' => false, 'status' => 400, 'error' => 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang.'];
        }

        $attempts = (int) ($data['attempts'] ?? 0);
        if ($attempts >= 5) {
            @unlink($otpFile);
            return ['ok' => false, 'status' => 429, 'error' => 'Terlalu banyak percobaan salah. Silakan kirim ulang OTP.'];
        }

        if (!hash_equals((string) $data['hash'], hash('sha256', $cleanCode))) {
            $data['attempts'] = $attempts + 1;
            @file_put_contents($otpFile, json_encode($data), LOCK_EX);
            return ['ok' => false, 'status' => 400, 'error' => 'Kode OTP salah.'];
        }

        if ($consume) {
            @unlink($otpFile);
        } else {
            $data['verified'] = true;
            @file_put_contents($otpFile, json_encode($data), LOCK_EX);
        }

        return ['ok' => true];
    }
}
