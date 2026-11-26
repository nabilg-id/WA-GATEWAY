<?php
declare(strict_types=1);

/**
 * Harness test WA-Gateway. Tanpa framework eksternal - PHP 7.4 + XAMPP,
 * jadi cukup assertion sendiri.
 *
 * Jalankan:  php C:\xampp\htdocs\wa-gateway\tests\run.php
 *
 * Test yang butuh HTTP (api.php) memakai BASE_URL di bawah dan boot
 * dashboard lewat XAMPP. Kalau XAMPP tidak jalan, test HTTP akan
 * di-skip dengan jelas, BUKAN lulus diam-diam.
 */

require_once __DIR__ . '/test_credentials.php';

/**
 * ApiResponse memanggil header() yang di CLI selalu gagal begitu output
 * sudah tercetak. Itu artefak harness, bukan bug produk, jadi warning
 * khusus itu ditelan. Warning lain tetap boleh muncul.
 */
set_error_handler(static function (int $no, string $msg): bool {
    if (stripos($msg, 'headers already sent') !== false) {
        return true;
    }
    return false;
});

final class T
{
    public static int $pass = 0;
    public static int $fail = 0;
    public static int $skip = 0;
    public static array $failures = [];
    private static string $group = '';

    public static function group(string $name): void
    {
        self::$group = $name;
        echo "\n-- {$name}\n";
    }

    public static function ok(string $label, bool $cond, string $detail = ''): bool
    {
        if ($cond) {
            self::$pass++;
            echo "  PASS  {$label}\n";
            return true;
        }
        self::$fail++;
        self::$failures[] = self::$group . ' :: ' . $label . ($detail !== '' ? ' -- ' . $detail : '');
        echo "  FAIL  {$label}" . ($detail !== '' ? "  ({$detail})" : '') . "\n";
        return false;
    }

    public static function eq(string $label, $expected, $actual): bool
    {
        return self::ok(
            $label,
            $expected === $actual,
            'harapan=' . var_export($expected, true) . ' sekarang=' . var_export($actual, true)
        );
    }

    public static function skip(string $label, string $why): void
    {
        self::$skip++;
        echo "  SKIP  {$label}  ({$why})\n";
    }

    public static function summary(): int
    {
        $total = self::$pass + self::$fail;
        echo "\n" . str_repeat('=', 62) . "\n";
        echo "  " . self::$pass . " PASS / " . self::$fail . " FAIL / " . self::$skip . " SKIP"
           . " (dari {$total} assertion)\n";
        if (self::$failures !== []) {
            echo "\n  Gagal:\n";
            foreach (self::$failures as $f) {
                echo "   - {$f}\n";
            }
        }
        echo str_repeat('=', 62) . "\n";
        return self::$fail === 0 ? 0 : 1;
    }
}

/** HTTP client kecil berbasis curl, dengan cookie jar per nama. */
final class Http
{
    // Salinan app untuk test (lihat prepare_http_test.php). Tanpa env, pakai app utama.
    public static string $base = 'http://localhost/wa-gateway';
    private static array $jars = [];

    /** Terapkan WAGW_BASE_URL kalau ada. Dipanggil sekali saat harness dimuat. */
    public static function fromEnv(): void
    {
        $env = trim((string) getenv('WAGW_BASE_URL'));
        if ($env !== '') {
            self::$base = rtrim($env, '/');
        }
    }

    public static function jar(string $name): string
    {
        $dir = sys_get_temp_dir() . '/wagw_test';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        if (!isset(self::$jars[$name])) {
            self::$jars[$name] = $dir . '/' . $name . '.txt';
            @unlink(self::$jars[$name]);
        }
        return self::$jars[$name];
    }

    /**
     * @param array<string,string> $extraHeaders header tambahan, mis. X-Cron-Token
     * @return array{code:int, body:string, json:?array, headers:string}
     *         `headers` adalah blok header respons mentah. Suite yang menguji
     *         unduhan biner (.xlsx) butuh membacanya: kalau server mengirim
     *         Content-Type csv, file .xlsx akan dibuka sebagai teks di browser
     *         dan tidak ada assertion lain yang menangkapnya.
     */
    public static function req(
        string $method,
        string $path,
        ?string $jar = null,
        ?array $body = null,
        ?string $csrf = null,
        array $extraHeaders = []
    ): array {
        $url = self::$base . $path;
        $headers = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($jar !== null) {
            curl_setopt($ch, CURLOPT_COOKIEJAR, self::jar($jar));
            curl_setopt($ch, CURLOPT_COOKIEFILE, self::jar($jar));
        }
        if ($csrf !== null) {
            $headers[] = 'X-CSRF-Token: ' . $csrf;
        }
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        foreach ($extraHeaders as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }
        if ($headers !== []) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $text = substr($raw, $hs);
        return [
            'code' => $code,
            'body' => $text,
            'json' => json_decode($text, true),
            'headers' => substr($raw, 0, $hs),
        ];
    }
}

/**
 * Bersihkan bucket rate limit untuk satu profil.
 *
 * Setiap suite berjalan sebagai subprocess dan bergantian memakai profil yang
 * sama (mis. 'admin:<user_id>'), sementara RateLimit memakai fixed window
 * per MENIT di MySQL. Suite yang butuh banyak request (test_schedule_http
 * memanggil ~35 endpoint dalam satu menit) akan kena 429 - dan suite
 * berikutnya yang berjalan di menit yang sama ikut gagal, karena bucket
 *-nya masih penuh.
 *
 * Efeknya: test yang benar GREEN tapi dilaporkan FAIL karena urutan suite.
 * Jadi window-nya dibersihkan sebelum suite yang memang butuh banyak
 * request, sama seperti test_register.php sudah membersihkan bucket
 * 'login:' dan 'register:'.
 *
 * Bucket yang DIBERSIHKAN harus yang dites suite itu juga. Kalau sebuah
 * suite menguji rate limit (test_register.php), JANGAN panggil ini.
 *
 * @param string $profile salah satu konstanta RateLimit::PROFILE_*
 * @return int jumlah bucket yang dihapus
 */
function reset_rate_limit(string $profile): int
{
    $pdo = TestDb::pdo();
    if ($pdo === null) {
        return 0;
    }

    $st = $pdo->prepare('DELETE FROM api_rate_limit WHERE bucket_key LIKE ?');
    $st->execute([$profile . ':%']);

    return $st->rowCount();
}

/** Akses DB langsung, dipakai test integrasi repository. */
final class TestDb
{
    public static ?PDO $pdo = null;

    public static function pdo(): ?PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $root = dirname(__DIR__);
        $cfg = require $root . '/config.php';
        // Harus sama dengan Db::connect(): WA_TEST_DB_NAME mengarahkan ke database uji.
        if (!class_exists('Db', false)) {
            require_once $root . '/lib/db.php';
        }
        $dbCfg = Db::testDbOverride($cfg['db']);
        try {
            self::$pdo = new PDO(
                'mysql:host=' . $dbCfg['host'] . ';port=' . $dbCfg['port']
                    . ';dbname=' . $dbCfg['name'] . ';charset=' . $dbCfg['charset'],
                $dbCfg['user'],
                $dbCfg['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (Throwable $e) {
            return null;
        }
        return self::$pdo;
    }

    public static function available(): bool
    {
        return self::pdo() !== null;
    }
}

Http::fromEnv();
