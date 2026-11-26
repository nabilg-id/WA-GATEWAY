<?php
declare(strict_types=1);

/**
 * TEMPLATE konfigurasi. Salin ke config.php lalu sesuaikan:
 *
 *   cp config.example.php config.php
 *
 * config.php sudah masuk .gitignore, jadi file hasil salinan tidak akan
 * ikut ter-commit. JANGAL menulis kredensial DB atau token langsung di
 * file lain di repo ini - file selain config.php selalu ikut ter-commit.
 *
 * Nilai sensitif juga bisa datang dari environment variable, yang lebih
 * aman untuk shared hosting karena tidak butuh file tambahan sama sekali:
 *   WA_DB_PASS, WA_BASE_URL, WA_CRON_TOKEN
 *
 * Untuk deployment di luar public_html, file ini tidak perlu dipindah -
 * .htaccess sudah memblokir akses web ke config.php.
 */

// ---------------------------------------------------------------------------
// Zona waktu - diset SEBELUM file ini di-return.
//
// Disini, bukan di api.php, karena ada banyak jalan masuk ke aplikasi:
// front controller, script test, cron, dan skrip maintenance. Kalau
// date_default_timezone_set() cuma dipanggil di satu tempat, entry point
// lain diam-diam memakai date.timezone dari php.ini / zona sistem.
//
// Akibatnya kalau zona itu beda dengan zona MySQL, dua kolom datetime
// di tabel yang sama jadi berbeda beberapa jam:
//
//   created_at     -> DEFAULT CURRENT_TIMESTAMP -> zona MySQL
//   last_seen_at   -> date() dari PHP           -> zona PHP
//
// Agregasi dan query "hari ini" jadi tidak bisa dipercaya.
// Satu-satunya sumber kebenaran harus di sini.
// ---------------------------------------------------------------------------
// config.php bisa di-require lebih dari sekali dalam satu proses (mis.
// skrip test yang butuh config di dua tahap), jadi constant-nya dijaga.
if (!defined('WAGW_TIMEZONE')) {
    define('WAGW_TIMEZONE', 'Asia/Jakarta');
}
date_default_timezone_set(WAGW_TIMEZONE);

/**
 * Ambil dari environment variable, fallback ke nilai bawaan.
 *
 * Env selalu menang kalau diisi. Ini yang membuat deploy ke shared
 * hosting bisa tanpa file config tambahan: set variabelnya di panel.
 *
 * Dijaga dengan function_exists() karena file ini bisa di-require lebih
 * dari sekali dalam satu proses - skrip test yang memuat config di dua
 * tahap akan fatal "Cannot redeclare" kalau tidak.
 */
if (!function_exists('wagw_env')) {
    function wagw_env(string $name, string $fallback): string
    {
        $v = getenv($name);
        return (is_string($v) && $v !== '') ? $v : $fallback;
    }
}

return [

    // ---- Database -------------------------------------------------------
    'db' => [
        // Hosting cPanel: biasanya 'localhost'
        'host'    => wagw_env('WA_DB_HOST', 'localhost'),
        'port'    => 3306,
        'name'    => wagw_env('WA_DB_NAME', 'wa_gateway'),
        'user'    => wagw_env('WA_DB_USER', 'root'),
        'pass'    => wagw_env('WA_DB_PASS', ''),
        'charset' => 'utf8mb4',
        // Collation WAJIB utf8mb4_unicode_ci (bukan ..._0900_ai_ci, tidak ada di MySQL 5.7)
        'collation' => 'utf8mb4_unicode_ci',
    ],

    // ---- Aplikasi --------------------------------------------------------
    'app' => [
        'name'  => 'WA-Gateway',

        // Zona waktu aplikasi. WAJIB eksplisit.
        //
        // Tanpa ini PHP memakai date.timezone dari php.ini / zona sistem.
        // Kalau zona itu beda dengan zona MySQL, kolom yang ditulis PHP
        // (last_seen_at, next_attempt_at, claimed_at) dan kolom yang ditulis
        // MySQL (created_at, updated_at, DEFAULT CURRENT_TIMESTAMP) jadi
        // berbeda beberapa jam - padahal tipenya sama dan berada di tabel
        // yang sama. Gejalanya: urutan timestamp tidak masuk akal, dan
        // penghitungan "hari ini" meleset.
        //
        // Lihat juga lib/db.php: koneksi MySQL ikut diset ke zona ini lewat
        // SET time_zone, jadi keduanya dijamin sama.
        'timezone' => WAGW_TIMEZONE,

        // Base URL dashboard. Tanpa trailing slash.
        // Contoh produksi: https://domainkamu.tld/wa-gateway
        //
        // WAJIB diubah saat deploy: nilai ini dipakai untuk membuat link QR
        // dan nama file ekspor CSV. Kalau dibiarkan localhost, QR yang
        // muncul di dashboard akan menunjuk ke localhost.
        'base_url' => wagw_env('WA_BASE_URL', 'http://localhost/wa-gateway'),

        // Umur session login dalam detik
        'session_idle_timeout'     => 3600,   // 1 jam idle -> logout
        'session_absolute_timeout' => 43200,  // 12 jam total
        'session_name'             => 'wagw_sid',

        // WAJIB true saat produksi (HTTPS).
        'force_https' => false,
    ],

    // ---- Anti-ban --------------------------------------------------------
    // Semua nilai ini juga di-seed ke tabel `settings` dan bisa diubah
    // lewat halaman Pengaturan tanpa menyentuh kode.
    'rate_limit' => [
        'message_delay_min_ms'   => 3000,
        'message_delay_max_ms'   => 7000,
        'max_messages_per_minute'=> 20,
        'max_messages_per_hour'  => 500,
        'max_per_recipient_hour' => 10,
        'max_retry_attempts'     => 3,
        'admin_per_minute'       => 60,
        'gateway_per_minute'     => 120,
    ],

    // ---- Bridge Node.js -> api.php ---------------------------------------
    // Token bridge TIDAK ada di sini. Disimpan di tabel `settings` dengan
    // nama kunci NODE_API_TOKEN, dibuat dari dashboard
    // (Settings -> Ganti Bridge Token) supaya bisa dirotasi tanpa deploy.
    'gateway' => [
        'poll_interval_sec' => 3,
        'claim_timeout_sec' => 60,
    ],

    // ---- Cron token (untuk /cron/retention) -----------------------------
    // Token dipakai scheduler (cPanel cron / Task Scheduler) yang tidak
    // punya session dashboard - jadi endpoint cron diawai header
    // X-Cron-Token, bukan session.
    //
    // Untuk produksi, set environment variable WA_CRON_TOKEN. Handler
    // secara eksplisit MENOLAK nilai contoh di bawah, jadi kalau lupa
    // diganti endpoint-nya mati, bukan terbuka ke siapa pun yang bisa
    // membaca source.
    //
    // Buat token baru: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    'cron_token' => wagw_env('WA_CRON_TOKEN', 'GANTI-DENGAN-TOKEN-RANDOM-SOBEL'),
];