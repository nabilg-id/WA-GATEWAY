<?php
declare(strict_types=1);

/**
 * Envelope response + error handling tanpa bocor detail internal.
 *
 * Semua endpoint api.php WAJIB membalas lewat kelas ini supaya format
 * konsisten: { success, data, error, meta }
 *
 * Aturan keamanan: pesan error ke CLIENT selalu generik. Detail teknis
 * (SQL, path, stack trace) hanya ditulis ke error_log server.
 */

final class ApiResponse
{
    /** @var bool */
    private static $sent = false;

    private function __construct()
    {
    }

    private static function send(int $status, array $payload): void
    {
        if (self::$sent) {
            return;
        }
        self::$sent = true;

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    /**
     * @param mixed                $data
     * @param array<string,mixed>|null $meta info pagination dll
     */
    public static function ok($data = null, ?array $meta = null, int $status = 200): void
    {
        $payload = ['success' => true, 'data' => $data, 'error' => null];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }
        self::send($status, $payload);
    }

    /**
     * @param array<string,mixed>|null $meta
     *
     * Apache tidak mengenal HTTP 418 dan 419. Kalau kita mengirim kode itu,
     * Apache membalas 500 walau PHP sudah set status yang benar.
     * Solusi: pakai kode yang STANDAR (403) plus penanda di body.
     *
     * @see self::isForbiddenCode()
     */
    private static function normalizeStatus(int $status): int
    {
        // 418 (teapot), 419 (CSRF), dll. tidak ada di status line HTTP/1.1
        $nonStandard = [418, 419, 420, 430, 440, 449, 450];
        if (in_array($status, $nonStandard, true)) {
            return 403;
        }
        return $status;
    }

    /**
     * Kode status yang Apache tidak kenal dan jadi dilipat ke 403.
     *
     * @return array{0:int,1:bool} [kode asli, perlu dilipat?]
     */
    private static function nonStandardCode(int $status): array
    {
        $nonStandard = [418, 419, 420, 430, 440, 449, 450];
        return [$status, in_array($status, $nonStandard, true)];
    }

    public static function fail(string $message, int $status = 400, ?array $meta = null): void
    {
        // Selalu ada 'meta', walau kosong, supaya bentuk envelope sama
        // persis di semua respons. Klien tidak perlu mengecek keberadaan
        // kunci sebelum membaca.
        if ($meta === null) {
            $meta = [];
        }

        // Kalau statusnya dilipat jadi 403, catat kode aslinya. Tanpa ini
        // klien menerima 403 dan tidak bisa membedakan "really forbidden"
        // dari "418 yang dinormalisasi" atau "419 CSRF yang dinormalisasi".
        [$original, $folded] = self::nonStandardCode($status);
        if ($folded) {
            $meta['status_original'] = $original;
            // 419 perlu label ramah untuk ditampilkan ke user.
            if ($original === 419) {
                $meta['reason'] = 'csrf_token_invalid';
            }
        }

        $payload = ['success' => false, 'data' => null, 'error' => $message, 'meta' => $meta];
        self::send(self::normalizeStatus($status), $payload);
    }

    // --- Helper status yang sering dipakai ---------------------------------

    public static function unauthorized(string $msg = 'Anda harus login terlebih dahulu.'): void
    {
        self::fail($msg, 401);
    }

    public static function forbidden(string $msg = 'Akses ditolak.'): void
    {
        self::fail($msg, 403);
    }

    public static function notFound(string $msg = 'Data tidak ditemukan.'): void
    {
        self::fail($msg, 404);
    }

    /**
     * @param array<int,string>|array<string,array<int,string>> $errors
     *        Boleh berupa list pesan, atau map field => list pesan.
     *        Kalau map, dibungkus sekali saja (tidak meta.fields.fields).
     */
    public static function validation(array $errors): void
    {
        // Toleransi pemanggil yang sudah membungkus sendiri
        if (isset($errors['fields'])) {
            self::fail('Validasi gagal.', 422, ['fields' => $errors['fields']]);
            return;
        }
        self::fail('Validasi gagal.', 422, ['fields' => $errors]);
    }

    public static function tooManyRequests(string $msg, int $retryAfter = 60): void
    {
        header('Retry-After: ' . $retryAfter);
        self::fail($msg, 429, ['retry_after' => $retryAfter]);
    }

    public static function methodNotAllowed(string $msg = 'Metode HTTP tidak diizinkan.'): void
    {
        header('Allow: GET, POST, PUT, DELETE, OPTIONS');
        self::fail($msg, 405);
    }

    /**
     * Tangani exception yang tidak tertangkap.
     *
     * Detail ditulis ke error_log, client hanya dapat pesan generik.
     * Kalau APP_DEBUG=true di environment, detail dikembalikan (hanya untuk dev).
     */
    public static function exception(Throwable $e): void
    {
        error_log(sprintf(
            '[wagw-api] %s: %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));

        $debug = (getenv('APP_DEBUG') === '1');
        if ($debug) {
            self::fail('Debug: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 500);
        }
        self::fail('Terjadi kesalahan pada server.', 500);
    }
}