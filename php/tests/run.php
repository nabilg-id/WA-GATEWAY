<?php
declare(strict_types=1);

/**
 * Runner semua test WA-Gateway.
 *
 *   php tests/run.php
 *
 * Keluar dengan kode 0 kalau semua lulus, 1 kalau ada yang gagal.
 *
 * Prasyarat (semua di-gitignore, harus dibuat manual):
 *   cp config.example.php config.php
 *   cp tests/credentials.example.php tests/credentials.php
 */

require_once __DIR__ . '/test_credentials.php';

$root = dirname(__DIR__);

$suites = [
    ['file' => __DIR__ . '/test_unit.php',     'label' => 'Unit + integrasi DB'],
    ['file' => __DIR__ . '/test_http.php',     'label' => 'Integrasi HTTP'],
    ['file' => __DIR__ . '/test_schedule.php',     'label' => 'WA SCHEDULE (unit + repo)'],
    ['file' => __DIR__ . '/test_schedule_http.php', 'label' => 'WA SCHEDULE (HTTP)'],
    ['file' => __DIR__ . '/test_template.php',     'label' => 'Template Pesan (unit)'],
    ['file' => __DIR__ . '/test_template_http.php', 'label' => 'Template Pesan (HTTP)'],
    ['file' => __DIR__ . '/test_xlsx.php',       'label' => 'XLSX (unit)'],
    ['file' => __DIR__ . '/test_xlsx_http.php', 'label' => 'XLSX (HTTP)'],
    ['file' => __DIR__ . '/test_xlsx_browser.php', 'label' => 'XLSX (alur browser)'],
    ['file' => __DIR__ . '/test_watchdog.php', 'label' => 'Watchdog heartbeat'],
    ['file' => __DIR__ . '/test_device_id.php', 'label' => 'Device ID bisa dipindah'],
    ['file' => __DIR__ . '/test_ai_bot.php', 'label' => 'WA BOT AI (skema, repo, endpoint)'],
    ['file' => __DIR__ . '/test_ai_rules.php', 'label' => 'Rule AI (repo + sync ke ai_bots)'],
    ['file' => __DIR__ . '/test_blast.php', 'label' => 'WA Blast & Schedule (repo)'],
    ['file' => __DIR__ . '/test_menu_filters.php', 'label' => 'Filter tanggal + pencarian daftar'],
    ['file' => __DIR__ . '/test_db_target.php', 'label' => 'Database tujuan test (WA_TEST_DB_NAME)'],
    ['file' => __DIR__ . '/test_gemini_reveal.php', 'label' => 'Kunci Gemini (lihat setelah password)'],
    ['file' => __DIR__ . '/test_contacts.php', 'label' => 'Contact Management (repo)'],
    ['file' => __DIR__ . '/test_dispatch_safety.php', 'label' => 'Dispatch jadwal (kuota + blacklist)'],
    ['file' => __DIR__ . '/test_safety.php',   'label' => 'Keamanan + endpoint destruktif'],
];

echo "WA-Gateway test suite\n";
echo str_repeat('=', 62) . "\n";

// ---------------------------------------------------------------------------
// Pre-flight: file yang WAJIB ada tapi sengaja tidak masuk git.
//
// config.php dan tests/credentials.php tidak pernah ter-commit - isinya
// kredensial. Di clone baru keduanya tidak ada, dan tanpa pemeriksaan di
// sini setiap suite akan fatal dengan "Failed opening required", yang
// tidak menjelaskan apa yang harus dilakukan.
// ---------------------------------------------------------------------------
$missing = [];

if (!is_file($root . '/config.php')) {
    $missing[] = 'config.php (salinan dari config.example.php)';
}
if (!test_credentials_or_null()) {
    $missing[] = 'tests/credentials.php (salinan dari credentials.example.php)';
}

if ($missing !== []) {
    echo "\n!! Prasyarat belum siap:\n";
    foreach ($missing as $m) {
        echo "   - {$m}\n";
    }
    echo "\n   Langkah:\n";
    echo "     cd php\n";
    echo "     cp config.example.php config.php\n";
    echo "     cp tests/credentials.example.php tests/credentials.php\n";
    echo "     (isi user + pass admin di credentials.php)\n";
    echo "\n   Alternatif tanpa file: set WAGW_TEST_USER dan WAGW_TEST_PASS,\n";
    echo "   dan ambil nilai config dari WA_DB_*/WA_BASE_URL/WA_CRON_TOKEN.\n";
    echo str_repeat('=', 62) . "\n";
    exit(1);
}

$totalFail = 0;
$totalSkip = 0;

// Suite yang request-nya dijawab Apache (XAMPP) dan karena itu menulis ke
// database APLIKASI, bukan database uji. Dijalankan hanya kalau diminta
// sengaja, supaya database asli tidak tercemar setiap kali tes jalan.
$httpSuites = ['test_http.php', 'test_schedule_http.php', 'test_template_http.php',
    'test_xlsx_http.php', 'test_xlsx_browser.php', 'test_watchdog.php',
    'test_safety.php', 'test_ai_bot.php'];
$httpAllowed = getenv('WAGW_HTTP_APP_DB') === '1';

foreach ($suites as $suite) {
    if (in_array(basename($suite['file']), $httpSuites, true) && !$httpAllowed) {
        echo "\n>>> {$suite['label']} ({$suite['file']})\n";
        echo "  SKIP  suite HTTP menulis ke database aplikasi lewat Apache.\n";
        echo "        Jalankan dengan WAGW_HTTP_APP_DB=1 bila memang disengaja.\n";
        $totalSkip++;
        continue;
    }
    if (!is_file($suite['file'])) {
        echo "\n!! suite hilang: {$suite['file']}\n";
        $totalFail++;
        continue;
    }

    echo "\n>>> {$suite['label']} ({$suite['file']})\n";

    // Dipisah ke subprocess supaya exit() di dalam ApiResponse dan
    // header() tidak mengacaukan test runner yang lain.
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($suite['file']);
    passthru($cmd, $code);
    $totalFail += $code === 0 ? 0 : 1;
}

echo "\n" . str_repeat('=', 62) . "\n";
if ($totalSkip > 0) {
    echo "  {$totalSkip} suite di-skip (HTTP, lihat di atas)\n";
}
if ($totalFail === 0) {
    echo "  SEMUA SUITE LULUS\n";
} else {
    echo "  {$totalFail} suite GAGAL\n";
}
echo str_repeat('=', 62) . "\n";

exit($totalFail === 0 ? 0 : 1);