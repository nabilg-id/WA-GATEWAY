<?php
declare(strict_types=1);

// Polyfill fungsi string PHP 8.0+ untuk kompatibilitas lingkungan PHP 7.4
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool {
        return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
    }
}
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

/**
 * Validasi input: whitelist per-endpoint, bukan sekadar filter daftar hitam.
 *
 * Prinsip: untuk setiap endpoint kita declare field yang BOLEH ada beserta
 * tipenya. Field yang tidak terdaftar akan DITOLAK, bukan diabaikan diam-diam.
 * Ini mencegah mass-assignment (mis. klien mengiri api_token sendiri).
 */

final class Validate
{
    private function __construct()
    {
    }

    /**
     * Ambil body request sebagai array (mendukung JSON dan form-urlencoded).
     *
     * @return array<string,mixed>
     */
    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        $ct  = $_SERVER['CONTENT_TYPE'] ?? '';

        if (stripos($ct, 'application/json') !== false && $raw !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return [];
            }
            return $decoded;
        }

        return $_POST;
    }

    /**
     * Ambil query string sebagai array.
     *
     * @return array<string,mixed>
     */
    public static function query(): array
    {
        return $_GET;
    }

    /**
     * Bersihkan nilai menjadi string trimmed.
     */
    public static function str(array $data, string $key, string $default = ''): string
    {
        if (!isset($data[$key])) {
            return $default;
        }
        $v = $data[$key];
        if (is_array($v) || is_object($v)) {
            return $default;
        }
        return trim((string) $v);
    }

    public static function strOrNull(array $data, string $key): ?string
    {
        if (!isset($data[$key]) || $data[$key] === '') {
            return null;
        }
        return self::str($data, $key);
    }

    public static function int(array $data, string $key, int $default = 0): int
    {
        if (!isset($data[$key]) || !is_numeric($data[$key])) {
            return $default;
        }
        return (int) $data[$key];
    }

    /**
     * Batas jumlah baris dari query string: minimal 1, maksimal $maks. Dipakai
     * repository daftar (pesan, device, antrean, jadwal, kontak).
     */
    public static function limit(array $q, int $default, int $maks): int
    {
        return max(1, min($maks, self::int($q, 'limit', $default)));
    }

    public static function bool(array $data, string $key, bool $default = false): bool
    {
        if (!isset($data[$key])) {
            return $default;
        }
        $v = $data[$key];
        if (is_bool($v)) {
            return $v;
        }
        if (is_string($v)) {
            return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
        }
        return (bool) $v;
    }

    /**
     * Pastikan tidak ada field di luar whitelist.
     *
     * @param array              $data
     * @param array<int,string>  $allowed
     * @param array<int,string>  $required
     * @return array<int,string> daftar field yang tidak diizinkan
     */
    public static function rejectUnknown(array $data, array $allowed, array $required = []): array
    {
        $errors = [];

        foreach (array_keys($data) as $k) {
            if (!in_array((string) $k, $allowed, true)) {
                $errors[] = "Field '" . $k . "' tidak diizinkan.";
            }
        }

        foreach ($required as $k) {
            if (!isset($data[$k]) || $data[$k] === '') {
                $errors[] = "Field '" . $k . "' wajib diisi.";
            }
        }

        return $errors;
    }

    /**
     * @param array<string,array{min?:int,max?:int,pattern?:string,enum?:array}> $rules
     * @return array<int,string>
     */
    public static function check(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $rule) {
            $present = isset($data[$field]) && $data[$field] !== '';
            $val = self::str($data, $field);

            if (!$present) {
                if (!empty($rule['required'])) {
                    $errors[] = "Field '" . $field . "' wajib diisi.";
                }
                continue;
            }

            if (isset($rule['min']) && mb_strlen($val) < $rule['min']) {
                $errors[] = "Field '" . $field . "' minimal " . $rule['min'] . " karakter.";
            }

            if (isset($rule['max']) && mb_strlen($val) > $rule['max']) {
                $errors[] = "Field '" . $field . "' maksimal " . $rule['max'] . " karakter.";
            }

            if (isset($rule['enum']) && !in_array($val, $rule['enum'], true)) {
                $errors[] = "Field '" . $field . "' harus salah satu dari: " . implode(', ', $rule['enum']) . '.';
            }

            if (isset($rule['pattern']) && !preg_match($rule['pattern'], $val)) {
                $errors[] = "Field '" . $field . "' tidak valid.";
            }
        }

        return $errors;
    }

    /**
     * Chat yang boleh dikirimi pesan: nomor personal saja. Grup, newsletter,
     * status, dan broadcast ditolak. Program ini tidak dibuat untuk grup.
     */
    public static function isSendableJid(string $jid): bool
    {
        return substr($jid, -strlen('@s.whatsapp.net')) === '@s.whatsapp.net';
    }

    /**
     * Chat yang boleh masuk ke database dan memicu bot: personal, termasuk
     * @lid (ID privasi WhatsApp untuk nomor personal). Grup dan lainnya dibuang.
     */
    public static function isPersonalJid(string $jid): bool
    {
        return self::isSendableJid($jid) || substr($jid, -strlen('@lid')) === '@lid';
    }

    /**
     * URL foto profil yang boleh disimpan: kosong (hapus foto), file hasil upload
     * di uploads/avatars/, atau foto akun Google (https, domain googleusercontent.com).
     * Karakter kutip dan spasi ditolak supaya tidak bisa menyisipkan atribut HTML.
     */
    public static function isSafeAvatarUrl(string $url): bool
    {
        if ($url === '') {
            return true;
        }
        if (preg_match('#^uploads/avatars/[A-Za-z0-9_.-]+$#', $url)) {
            return true;
        }
        return (bool) preg_match('#^https://(?:[a-z0-9-]+\.)*googleusercontent\.com/[A-Za-z0-9._~:/?\#@!$&()*+,;=%-]+$#', $url);
    }

    /**
     * Normalisasi nomor telepon Indonesia ke format 62xx (tanpa +, tanpa 0).
     *
     * Terima: 081234567890 / 81234567890 / +6281234567890 / 6281234567890
     *
     * @return string|null null kalau tidak bisa dinormalisasi
     */
    public static function normalizePhone(string $input): ?string
    {
        // buang semua karakter non-digit
        $digits = preg_replace('/\D+/', '', $input);
        if ($digits === null || $digits === '') {
            return null;
        }

        // preg_replace di atas sudah membuang karakter non-digit termasuk '+'
        if (strpos($digits, '0') === 0) {
            $digits = substr($digits, 1);       // 0812... -> 812...
        }

        if (strpos($digits, '62') === 0) {
            $rest = substr($digits, 2);
        } elseif (strpos($digits, '8') === 0) {
            $digits = '62' . $digits;
            $rest = substr($digits, 2);
        } else {
            return null;                         // bukan nomor Indonesia
        }

        // sisa harus 8-13 digit dan tidak mengandung '0' di depan
        if (!preg_match('/^[1-9][0-9]{7,13}$/', $rest)) {
            return null;
        }

        return '62' . $rest;
    }

    /**
     * Nomor ke JID personal WhatsApp.
     */
    public static function toJid(string $input): ?string
    {
        if (strpos($input, '@') !== false) {
            // sudah berupa JID
            if (preg_match('/^[0-9]{5,20}@(s\.whatsapp\.net|lid|g\.us)$/', $input)) {
                return $input;
            }
            return null;
        }
        $norm = self::normalizePhone($input);
        return $norm === null ? null : $norm . '@s.whatsapp.net';
    }

    /**
     * Format tampilan Indonesia dari JID: 628123456789 -> 0812-3456-7890
     * Mengembalikan null kalau bukan nomor telepon (mis. @lid).
     */
    public static function prettyPhone(string $jid): ?string
    {
        if (strpos($jid, '@') !== false) {
            $parts = explode('@', $jid, 2);
            $num = $parts[0];
            $domain = $parts[1];
            if ($domain !== 's.whatsapp.net') {
                return null;   // @lid / grup tidak punya nomor telepon
            }
        } else {
            $num = $jid;
        }

        $norm = self::normalizePhone($num);
        if ($norm === null) {
            return null;
        }

        $local = '0' . substr($norm, 2);
        return preg_replace('/(\d{4})(\d{4})(\d+)/', '$1-$2-$3', $local);
    }

    /**
     * Validasi device_code yang aman untuk dipakai sebagai nama folder.
     * Mencegah path traversal (../) kalau nanti dipakai fs operations.
     */
    public static function deviceCode(string $input): ?string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $input)) {
            return null;
        }
        return $input;
    }

    /**
     * Validasi tanggal YYYY-MM-DD yang benar-benar ada di kalender.
     *
     * Regex saja tidak cukup: '2026-02-31' lolos pola YYYY-MM-DD padahal
     * tanggal itu tidak ada. checkdate() yangweisen tanggal aslinya, jadi
     * filter "sebelum tanggal ini" tidak bisa diam-diam jadi berarti lain.
     */
    public static function isDate(string $d): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Pesan error untuk filter tanggal from/to (YYYY-MM-DD) pada daftar.
     * Kosong = valid. Dipakai route sebelum repository menerima filter.
     *
     * @param array<string,mixed> $q
     * @return array<string,string>
     */
    public static function dateRangeErrors(array $q): array
    {
        $from = trim((string) ($q['from'] ?? ''));
        $to   = trim((string) ($q['to'] ?? ''));
        $errors = [];
        if ($from !== '' && !self::isDate($from)) {
            $errors['from'] = 'Tanggal mulai harus berformat YYYY-MM-DD.';
        }
        if ($to !== '' && !self::isDate($to)) {
            $errors['to'] = 'Tanggal akhir harus berformat YYYY-MM-DD.';
        }
        if (!$errors && $from !== '' && $to !== '' && $from > $to) {
            $errors['from'] = 'Tanggal mulai setelah tanggal akhir.';
        }
        return $errors;
    }

    /** Jawab 422 kalau filter tanggal salah. Dipanggil di awal route daftar. */
    public static function requireDateRange(array $q): void
    {
        $errors = self::dateRangeErrors($q);
        if ($errors) {
            ApiResponse::validation(['fields' => $errors]);
        }
    }

    /**
     * Tambahkan klausa rentang tanggal ke daftar. Batas atas inklusif sampai
     * akhir hari: 30 April jam 23:30 tetap ikut rentang sampai 30 April.
     * Input harus sudah lolos dateRangeErrors().
     *
     * @param array<string,mixed> $q
     * @param array<int,string>   $where
     * @param array<int,mixed>    $params
     */
    public static function dateRangeWhere(array $q, string $column, array &$where, array &$params): void
    {
        $from = trim((string) ($q['from'] ?? ''));
        $to   = trim((string) ($q['to'] ?? ''));
        if ($from !== '') {
            $where[]  = $column . ' >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $where[]  = $column . ' < ?';
            $params[] = (new DateTime($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
    }

    /**
     * Validasi format HH:MM atau HH:MM:SS.
     */
    public static function isTime(string $t): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
    }

    /**
     * Normalisasi HH:MM -> HH:MM:SS
     */
    public static function normalizeTime(string $t): ?string
    {
        if (!self::isTime($t)) {
            return null;
        }
        return strlen($t) === 5 ? $t . ':00' : $t;
    }
}