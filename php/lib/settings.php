<?php
declare(strict_types=1);

/**
 * Pembaca tabel `settings` dengan cache in-memory per-request.
 *
 * Semua parameter anti-ban (delay, kuota, rate limit) ada di sini,
 * bukan di kode, supaya bisa diubah dari dashboard tanpa edit source.
 */

final class Settings
{
    /** @var array<string,string>|null */
    private static $cache = null;

    private function __construct()
    {
    }

    /**
     * Buat cache setting invalid.
     *
     * WAJIB dipanggil setiap kali koneksi database berubah. Cache-nya
     * static per proses, jadi kalau database diganti (test yang memindah
     * ke database uji, atau migrasi), setting yang tersimpan dari
     * database lama akan terus terbaca - memakai nilai dari database yang
     * sudah tidak lagi dipakai.
     */
    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * Muat semua setting sekali per request.
     *
     * @return array<string,string>
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $out = [];
        try {
            $rows = Db::fetchAll('SELECT skey, svalue FROM settings');
            foreach ($rows as $r) {
                $out[(string) $r['skey']] = (string) ($r['svalue'] ?? '');
            }
        } catch (Throwable $e) {
            error_log('[wagw-settings] gagal memuat: ' . $e->getMessage());
        }

        self::$cache = $out;
        return $out;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        return $default;
    }

    public static function getInt(string $key, int $default): int
    {
        $v = self::get($key);
        if ($v === null || $v === '' || !is_numeric($v)) {
            return $default;
        }
        return (int) $v;
    }

    /**
     * Tulis setting (upsert).
     */
    public static function set(string $key, string $value): void
    {
        Db::query(
            'INSERT INTO settings (skey, svalue) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)',
            [$key, $value]
        );
        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }

    /**
     * Daftar key yang boleh diubah lewat /settings.
     * Mencegah klien menulis key bebas (mis. NODE_API_TOKEN).
     *
     * @return array<int,string>
     */
    public static function writableKeys(): array
    {
        return [
            'ALLOW_REGISTER',
            'MESSAGE_DELAY_MIN',
            'MESSAGE_DELAY_MAX',
            'MAX_MESSAGES_PER_MINUTE',
            'MAX_MESSAGES_PER_HOUR',
            'MAX_PER_RECIPIENT_HOUR',
            'MAX_RETRY_ATTEMPTS',
            'ADMIN_RATE_LIMIT',
            'GATEWAY_RATE_LIMIT',
            'POLL_INTERVAL_SEC',
            'CLAIM_TIMEOUT_SEC',
            'RETENTION_DAYS',
            'TIMEZONE',
            'GATEWAY_BASE_URL',
            'OFFLINE_AFTER_SEC',
            // WA SCHEDULE
            'SCHEDULE_GAP_MIN_SEC',
            'SCHEDULE_GAP_MAX_SEC',
            'SCHEDULE_POLL_INTERVAL_SEC',
            'SCHEDULE_MAX_BATCH',
            // KETIK-MANUSIA: jeda + indikator "sedang mengetik" sebelum
            // mengirim balasan. Berlaku untuk AI, menu flow, dan rule manual.
            'HUMAN_TYPING',
            'HUMAN_REACTION_MIN_MS',
            'HUMAN_REACTION_MAX_MS',
            'HUMAN_TYPING_MIN_MS',
            'HUMAN_TYPING_MAX_MS',
            'HUMAN_TYPING_CHAR_MS_MIN',
            'HUMAN_TYPING_CHAR_MS_MAX',
            // WA BLAST & FORWARD FEEDBACK
            'OWNER_PHONE',
            'FORWARD_FEEDBACK_ENABLED',
            // PAYMENT GATEWAY (PAYWUZ) - Khusus Superadmin
            'PAYWUZ_API_KEY',
            'PAYWUZ_ENV',
            'PAYWUZ_DEFAULT_METHOD',
            'PAYWUZ_QRIS_STATUS',
            'PAYWUZ_QRIS_ENABLED',
            // TARIF PAKET LANGGANAN (PRO & TAHUNAN)
            'PLAN_PRICE_MONTHLY',
            'PLAN_PRICE_YEARLY',
            'PLAN_PRICE_MONTHLY_ORIGINAL',
            'PLAN_PRICE_YEARLY_ORIGINAL',
            'PRO_MONTHLY_MESSAGE_LIMIT',
            'PRO_YEARLY_MESSAGE_LIMIT',
            'PRO_MONTHLY_LABEL',
            'PRO_YEARLY_LABEL',
            'PROMO_COUPON_CODE',
            'PROMO_COUPON_PERCENT',
            'PROMO_COUPONS',
            'UPGRADE_NOTIFY_WA',
        ];
    }

    // --- Akses cepat ke parameter anti-ban ---------------------------------

    public static function delayMinMs(): int
    {
        return self::getInt('MESSAGE_DELAY_MIN', 3000);
    }

    public static function delayMaxMs(): int
    {
        return max(self::delayMinMs(), self::getInt('MESSAGE_DELAY_MAX', 7000));
    }

    public static function maxRetryAttempts(): int
    {
        return self::getInt('MAX_RETRY_ATTEMPTS', 3);
    }

    /**
     * Token bridge Node.js. Dibaca dari tabel settings (dibuat install.php),
     * BUKAN dari config.php, supaya token bisa dirotasi tanpa sentuh kode.
     */
    public static function nodeApiToken(): string
    {
        return (string) self::get('NODE_API_TOKEN', '');
    }
}