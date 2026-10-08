<?php
declare(strict_types=1);

/**
 * Probe terpisah untuk ApiResponse.
 *
 * Dua alasan file ini harus ada:
 *  1. ApiResponse::send() memanggil exit, jadi tidak bisa dipanggil dari
 *     proses test utama - prosesnya berhenti di assertion pertama.
 *  2. Kita juga mau tahu HTTP status yang benar-benar di-set, bukan cuma
 *     isi JSON-nya.
 *
 * Output buffering + shutdown function dipakai supaya keduanya bisa
 * dikumpulkan meskipun send() memanggil exit.
 *
 * Pemakaian: php probe_response.php <nama-kasus>
 */

$root = dirname(__DIR__);
require $root . '/lib/response.php';

ob_start();
register_shutdown_function(static function (): void {
    $body = (string) ob_get_contents();
    // Buang output buffer supaya tidak ikut tercetak dua kali.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode([
        '__status' => http_response_code(),
        '__body'   => $body,
    ], JSON_UNESCAPED_UNICODE);
});

$case = $argv[1] ?? 'ok';

switch ($case) {
    case 'ok':
        ApiResponse::ok(['x' => 1], ['count' => 1]);
        break;

    case 'notFound':
        ApiResponse::notFound('Tidak ada.');
        break;

    case 'csrf419':
        ApiResponse::fail('Token CSRF tidak valid.', 419);
        break;

    case 'tooMany':
        ApiResponse::tooManyRequests('K slowed down', 90);
        break;

    case 'validation':
        ApiResponse::validation(['fields' => ['to' => 'Nomor tidak valid.']]);
        break;

    case 'utf8':
        ApiResponse::ok(['teks' => "emoji \xF0\x9F\x98\x80 dan rusak \xB1\x31"]);
        break;

    case 'nulbyte':
        ApiResponse::ok(['teks' => "a\x00b"]);
        break;

    case 'noData':
        ApiResponse::ok();
        break;

    case 'teapot418':
        ApiResponse::fail('I am a teapot', 418);
        break;

    default:
        fwrite(STDERR, "kasus tidak dikenal: {$case}\n");
        exit(2);
}