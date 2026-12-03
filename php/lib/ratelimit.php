<?php
declare(strict_types=1);

/**
 * Rate limiter berbasis MySQL (pengganti Redis).
 *
 * Repo acuan Pramtoxz/wa-gateway memakai Redis + rate-limit-redis. Kita
 * TIDAK menambah Redis karena target VPS hanya ~1 GB dan fitur ini hanya
 * butuh counter. Trade-off: satu write per request, bukan in-memory.
 *
 * Algoritma: fixed window counter per (bucket_key, window_start).
 * Bucket key = "<profile>:<identifier>".
 */

final class RateLimit
{
    /** Profil limit yang tersedia. */
    public const PROFILE_ADMIN    = 'admin';
    public const PROFILE_GATEWAY  = 'gateway';
    public const PROFILE_LOGIN    = 'login';
    public const PROFILE_REGISTER = 'register';

    private function __construct()
    {
    }

    /**
     * Batas per menit untuk sebuah profil.
     *
     * PENTING: ini hanya batas JUMLAH request. Sekarang ini juga
     * menentukan seberapa sering satu identitas boleh meminta. Untuk
     * pendaftaran, identitasnya IP SAJA - bukan IP+username seperti
     * login. Kalau memakai IP+username, penyerang cukup ganti username
     * tiap request untuk mendapat bucket baru, dan batasnya jadi tidak
     * berguna sama sekali.
     */
    public static function limitFor(string $profile): int
    {
        switch ($profile) {
            case self::PROFILE_ADMIN:
                return Settings::getInt('ADMIN_RATE_LIMIT', 240); // 60 terlalu rendah: polling dashboard ikut terhitung dan memicu 429
            case self::PROFILE_GATEWAY:
                return Settings::getInt('GATEWAY_RATE_LIMIT', 600);
            case self::PROFILE_LOGIN:
                return 10; // percobaan login per menit per IP+username
            case self::PROFILE_REGISTER:
                // 3 pendaftaran per menit per IP. Cukup untuk admin yang
                // sedang membuat beberapa akun, dan terlalu lambat untuk
                // diisi berguna.
                return 3;
            default:
                return 60;
        }
    }

    /**
     * Cek dan naikkan counter.
     *
     * @param string $profile    salah satu konstanta PROFILE_*
     * @param string $identifier unik per caller (user id, IP, token prefix)
     * @return array{allowed:bool,limit:int,remaining:int,retry_after:int}
     */
    public static function hit(string $profile, string $identifier): array
    {
        $limit    = self::limitFor($profile);
        $bucket   = $profile . ':' . $identifier;
        $window   = date('Y-m-d H:i:00'); // fixed window per menit
        $now      = date('Y-m-d H:i:s');

        try {
            // Atomic: insert kalau belum ada, kalau sudah ada naikkan count.
            Db::query(
                'INSERT INTO api_rate_limit (bucket_key, window_start, count, updated_at)
                 VALUES (?, ?, 1, ?)
                 ON DUPLICATE KEY UPDATE
                    count = IF(window_start = VALUES(window_start), count + 1, 1),
                    window_start = VALUES(window_start),
                    updated_at = VALUES(updated_at)',
                [$bucket, $window, $now]
            );

            $count = (int) Db::fetchValue(
                'SELECT count FROM api_rate_limit WHERE bucket_key = ? AND window_start = ?',
                [$bucket, $window]
            );

            $allowed    = $count <= $limit;
            $remaining  = max(0, $limit - $count);
            $retryAfter = $allowed ? 0 : 60 - (int) date('s');

            return [
                'allowed'     => $allowed,
                'limit'       => $limit,
                'remaining'   => $remaining,
                'retry_after' => max(1, $retryAfter),
            ];
        } catch (Throwable $e) {
            // Rate limiter TIDAK BOLEH menjatuhkan seluruh API kalau tabelnya
            // bermasalah. Fail-open dengan log, biar request tetap dilayani.
            error_log('[wagw-ratelimit] gagal: ' . $e->getMessage());
            return [
                'allowed'     => true,
                'limit'       => $limit,
                'remaining'   => 0,
                'retry_after' => 0,
            ];
        }
    }

    /**
     * Bersihkan window lama. Dipanggil dari /cron/retention.
     * @return int jumlah baris terhapus
     */
    public static function purgeOldWindows(int $keepMinutes = 10): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - ($keepMinutes * 60));
        return Db::query(
            'DELETE FROM api_rate_limit WHERE window_start < ?',
            [$cutoff]
        )->rowCount();
    }

    /**
     * Reset counter untuk satu bucket (dipakai setelah login berhasil).
     */
    public static function reset(string $profile, string $identifier): void
    {
        try {
            Db::query(
                'DELETE FROM api_rate_limit WHERE bucket_key = ?',
                [$profile . ':' . $identifier]
            );
        } catch (Throwable $e) {
            error_log('[wagw-ratelimit] reset gagal: ' . $e->getMessage());
        }
    }

    // --- Helper untuk rule anti-ban pengiriman ----------------------------

    /**
     * Apakah device boleh mengirim pesan lagi menit ini?
     * Memakai kolom created_at di message_queue sebagai sumber kebenaran,
     * supaya quota bertahan walau Node restart.
     *
     * @return array{allowed:bool,reason:string,retry_after:int}
     */
    /**
     * Kuota total pesan keluar (bukan per hari) untuk akun non-Pro / Free.
     */
    public static function getFreeMessageLimit(): int
    {
        return max(1, Settings::getInt('FREE_MESSAGE_LIMIT', 10));
    }

    public static function setFreeMessageLimit(int $limit): void
    {
        $limit = max(1, min(100000, $limit));
        Settings::set('FREE_MESSAGE_LIMIT', (string) $limit);
    }

    public static function getQuotaStats(array $user, ?int $freeLimitOverride = null): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if (($user['role'] ?? '') === 'superadmin') {
            return [
                'is_pro'    => true,
                'unlimited' => true,
                'limit'     => 999999999,
                'used'      => 0,
                'remaining' => 999999999,
            ];
        }
        if (Auth::hasProAccess($user)) {
            $tier = strtolower((string) ($user['subscription_tier'] ?? 'monthly'));
            if ($tier === 'lifetime') {
                return [
                    'is_pro'    => true,
                    'unlimited' => true,
                    'limit'     => 999999999,
                    'used'      => 0,
                    'remaining' => 999999999,
                ];
            }
            $proLimit = $tier === 'yearly'
                ? max(0, Settings::getInt('PRO_YEARLY_MESSAGE_LIMIT', 0))
                : max(0, Settings::getInt('PRO_MONTHLY_MESSAGE_LIMIT', 0));
            if ($proLimit <= 0) {
                return [
                    'is_pro'    => true,
                    'unlimited' => true,
                    'limit'     => 999999999,
                    'used'      => 0,
                    'remaining' => 999999999,
                ];
            }
            $monthStart = date('Y-m-01 00:00:00');
            $monthly = $uid > 0 ? (int) Db::fetchValue(
                "SELECT COUNT(*) FROM messages m INNER JOIN devices d ON d.id = m.device_id WHERE d.created_by = ? AND m.direction = 'out' AND m.created_at >= ?",
                [$uid, $monthStart]
            ) : 0;
            return [
                'is_pro'    => true,
                'unlimited' => false,
                'limit'     => $proLimit,
                'used'      => $monthly,
                'remaining' => max(0, $proLimit - $monthly),
            ];
        }

        $limit = $freeLimitOverride !== null ? max(1, $freeLimitOverride) : self::getFreeMessageLimit();
        $msgOut = 0;
        $extLegacy = 0;
        if ($uid > 0) {
            $msgOut = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM messages m INNER JOIN devices d ON d.id = m.device_id WHERE d.created_by = ? AND m.direction = 'out'",
                [$uid]
            );
            // Hitung juga selisih kampanye Chrome Extension lama (sebelum dicatat ke tabel messages)
            try {
                $extMsgOut = (int) Db::fetchValue(
                    "SELECT COUNT(*) FROM messages m INNER JOIN devices d ON d.id = m.device_id WHERE d.created_by = ? AND d.device_code LIKE 'CHROME_EXT%' AND m.direction = 'out'",
                    [$uid]
                );
                $extCampSent = (int) Db::fetchValue(
                    "SELECT COALESCE(SUM(sent_count), 0) FROM broadcast_campaigns WHERE created_by = ? AND device_code = 'CHROME_EXT'",
                    [$uid]
                );
                if ($extCampSent > $extMsgOut) {
                    $extLegacy = $extCampSent - $extMsgOut;
                }
            } catch (\Throwable $e) {
            }
        }
        $used = $msgOut + $extLegacy;
        return [
            'is_pro'    => false,
            'unlimited' => false,
            'limit'     => $limit,
            'used'      => $used,
            'remaining' => max(0, $limit - $used),
        ];
    }

    public static function checkTotalQuota(array $user, ?int $limit = null, int $requestedCount = 1): array
    {
        $requestedCount = max(1, $requestedCount);
        $stats = self::getQuotaStats($user, $limit);
        if (!empty($stats['unlimited'])) {
            return ['allowed' => true, 'reason' => null, 'stats' => $stats];
        }
        if ($stats['remaining'] <= 0) {
            $reason = $stats['is_pro']
                ? ("Kuota bulanan paket Pro (" . number_format((int) $stats['limit'], 0, ',', '.') . " pesan/bulan) sudah habis.")
                : ("Kuota total paket Free ({$stats['limit']} pesan) sudah habis ({$stats['used']}/{$stats['limit']}). Upgrade ke Pro untuk kirim tanpa batas.");
            return [
                'allowed' => false,
                'reason'  => $reason,
                'stats'   => $stats,
            ];
        }
        if ($requestedCount > $stats['remaining']) {
            $reason = $stats['is_pro']
                ? ("Sisa kuota bulanan paket Pro tinggal {$stats['remaining']} pesan (Anda mencoba mengirim {$requestedCount} pesan).")
                : ("Sisa kuota paket Free tinggal {$stats['remaining']} pesan dari batas {$stats['limit']} pesan (Anda mencoba mengirim {$requestedCount} nomor). Kurangi daftar nomor atau Upgrade ke Paket Pro!");
            return [
                'allowed' => false,
                'reason'  => $reason,
                'stats'   => $stats,
            ];
        }
        return ['allowed' => true, 'reason' => null, 'stats' => $stats];
    }

    public static function checkSendQuota(string $deviceCode): array
    {
        $perMinute = Settings::getInt('MAX_MESSAGES_PER_MINUTE', 20);
        $perHour   = Settings::getInt('MAX_MESSAGES_PER_HOUR', 500);

        $minuteAgo = date('Y-m-d H:i:s', time() - 60);
        $hourAgo   = date('Y-m-d H:i:s', time() - 3600);

        $cMinute = (int) Db::fetchValue(
            'SELECT COUNT(*) FROM message_queue
             WHERE device_code = ? AND status IN (?,?) AND created_at >= ?',
            [$deviceCode, 'processing', 'sent', $minuteAgo]
        );

        if ($cMinute >= $perMinute) {
            return [
                'allowed'     => false,
                'reason'      => "Kuota {$perMinute} pesan/menit per device tercapai.",
                'retry_after' => 60,
            ];
        }

        $cHour = (int) Db::fetchValue(
            'SELECT COUNT(*) FROM message_queue
             WHERE device_code = ? AND status IN (?,?) AND created_at >= ?',
            [$deviceCode, 'processing', 'sent', $hourAgo]
        );

        if ($cHour >= $perHour) {
            return [
                'allowed'     => false,
                'reason'      => "Kuota {$perHour} pesan/jam per device tercapai.",
                'retry_after' => 600,
            ];
        }

        return ['allowed' => true, 'reason' => '', 'retry_after' => 0];
    }

    /**
     * Kuota per penerima (anti spam 1 nomor).
     *
     * @return array{allowed:bool,reason:string,retry_after:int}
     */
    public static function checkRecipientQuota(string $deviceCode, string $targetJid): array
    {
        $max = Settings::getInt('MAX_PER_RECIPIENT_HOUR', 10);
        $hourAgo = date('Y-m-d H:i:s', time() - 3600);

        $count = (int) Db::fetchValue(
            'SELECT COUNT(*) FROM message_queue
             WHERE device_code = ? AND target_jid = ? AND status IN (?,?) AND created_at >= ?',
            [$deviceCode, $targetJid, 'processing', 'sent', $hourAgo]
        );

        if ($count >= $max) {
            return [
                'allowed'     => false,
                'reason'      => "Kuota {$max} pesan/jam ke nomor ini sudah tercapai.",
                'retry_after' => 600,
            ];
        }

        return ['allowed' => true, 'reason' => '', 'retry_after' => 0];
    }

    /**
     * Delay acak antar pesan (ms) - simulasi manusia, sesuai acuan repo.
     */
    public static function randomDelayMs(): int
    {
        $min = Settings::delayMinMs();
        $max = Settings::delayMaxMs();
        return random_int($min, $max);
    }
}