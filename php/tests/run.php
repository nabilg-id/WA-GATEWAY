<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Akses ditolak: Test suite hanya dapat dijalankan melalui CLI.');
}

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
require_once __DIR__ . '/prepare_http_test.php';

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
    ['file' => __DIR__ . '/test_bot_rule_list.php', 'label' => 'Daftar rule bot dengan sumber device'],
    ['file' => __DIR__ . '/test_bot_history.php', 'label' => 'Riwayat balasan bot: hapus permanen'],
    ['file' => __DIR__ . '/test_home_overview.php', 'label' => 'Home: ringkasan semua menu'],
    ['file' => __DIR__ . '/test_pagination.php', 'label' => 'Pagination daftar: template, riwayat bot, LIST RULE'],
    ['file' => __DIR__ . '/test_gemini_reveal.php', 'label' => 'Kunci Gemini (lihat setelah password)'],
    ['file' => __DIR__ . '/test_contacts.php', 'label' => 'Contact Management (repo)'],
    ['file' => __DIR__ . '/test_user_accounts.php', 'label' => 'Kelola User (admin: tambah/ubah, penjagaan admin terakhir)'],
    ['file' => __DIR__ . '/test_register_switch.php', 'label' => 'Saklar pendaftaran akun (ALLOW_REGISTER)'],
    ['file' => __DIR__ . '/test_ai_usage.php', 'label' => 'Pemakaian AI per user (kuota harian)'],
    ['file' => __DIR__ . '/test_profile_update.php', 'label' => 'Penulisan profil user (nama dan foto)'],
    ['file' => __DIR__ . '/test_owner_quota.php', 'label' => 'Kuota operator per admin (owner_id)'],
    ['file' => __DIR__ . '/test_device_code_cascade.php', 'label' => 'Cascade device_code ke tabel antrean'],
    ['file' => __DIR__ . '/test_device_owner.php', 'label' => 'Kepemilikan device (per user)'],
    ['file' => __DIR__ . '/test_ui_css.php', 'label' => 'Aturan tampilan dasar (teks 12px, target sentuh 44px)'],
    ['file' => __DIR__ . '/test_data_scope.php', 'label' => 'Batas data per user (riwayat pesan)'],
    ['file' => __DIR__ . '/test_group_guard.php', 'label' => 'Penjagaan grup: hanya chat personal'],
    ['file' => __DIR__ . '/test_contacts_owner.php', 'label' => 'Buku kontak per user (nomor sama boleh di dua buku)'],
    ['file' => __DIR__ . '/test_avatar.php', 'label' => 'Foto profil (validasi URL, foto Google, tampilan aman)'],
    ['file' => __DIR__ . '/test_dispatch_safety.php', 'label' => 'Dispatch jadwal (kuota + blacklist)'],
    ['file' => __DIR__ . '/test_role_boundaries.php', 'label' => 'Batas peran (admin = pemilik, operator = karyawan, rahasia superadmin)'],
    ['file' => __DIR__ . '/test_tenant_access.php', 'label' => 'Akses lintas tenant lewat ID (jadwal, blast, AI rule, backup, perintah)'],
    ['file' => __DIR__ . '/test_jadwal_ui.php', 'label' => 'Halaman Jadwal (read-only, date_from/date_to) dan filter audit per kelompok'],
    ['file' => __DIR__ . '/test_quota_concurrency.php', 'label' => 'Kuota operator dengan dua koneksi bersamaan (FOR UPDATE)'],
    ['file' => __DIR__ . '/test_bot_operator_read.php', 'label' => 'Bot operator: baca balasan device pemilik, label device, kartu Pengaturan, modal paket'],
    ['file' => __DIR__ . '/test_qr_flow.php', 'label' => 'QR Devices: tampil otomatis, polling dihentikan dengan benar, pesan error untuk pengguna awam'],
    ['file' => __DIR__ . '/test_paket_operator.php', 'label' => 'Operator mengikuti paket owner (admin), bukan paket demo sendiri'],
    ['file' => __DIR__ . '/test_pemberitahuan.php', 'label' => 'Kartu pemberitahuan per menu (sekali per sesi, Home sembunyikan ringkasan tanpa device)'],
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
if ($missing === []) {
    // Lingkungan test: semua suite (CLI dan HTTP) memakai database uji.
    // Salinan app untuk suite HTTP dibangun dulu, karena akun test dibuat di sana
    // dan pemeriksaan kredensial di bawah membutuhkannya.
    if (trim((string) getenv('WA_TEST_DB_NAME')) === '') {
        putenv('WA_TEST_DB_NAME=wa_gateway_test');
    }
    $htdocsRoot = trim((string) getenv('WAGW_HTDOCS')) ?: 'C:/xampp/htdocs';
    try {
        foreach (wagw_prepare_http_env($root, $htdocsRoot) as $k => $v) {
            putenv($k . '=' . $v);
        }
    } catch (Throwable $e) {
        $missing[] = 'persiapan lingkungan test gagal: ' . $e->getMessage();
    }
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

// Suite yang request-nya dijawab Apache. Apache menunjuk ke salinan app
// (wa-gateway-test) yang databasenya database uji, jadi aman dijalankan.
// Kalau salinan itu tidak menjawab, suite ini di-skip dengan alasan tercetak,
// bukan dianggap lulus.
$httpSuites = ['test_http.php', 'test_schedule_http.php', 'test_template_http.php',
    'test_xlsx_http.php', 'test_xlsx_browser.php', 'test_watchdog.php',
    'test_safety.php', 'test_ai_bot.php'];
$httpBase = (string) getenv('WAGW_BASE_URL');
$httpUp = $httpBase !== '' && wagw_http_reachable($httpBase);

foreach ($suites as $suite) {
    if (in_array(basename($suite['file']), $httpSuites, true) && !$httpUp) {
        echo "\n>>> {$suite['label']} ({$suite['file']})\n";
        echo "  SKIP  salinan app tidak menjawab di " . ($httpBase ?: '(tidak diset)') . "\n";
        echo "        Jalankan php tests/prepare_http_test.php atau cek Apache.\n";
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
    echo "  {$totalSkip} suite di-skip (lihat di atas)\n";
}
if ($totalFail === 0) {
    echo $totalSkip > 0 ? "  TIDAK ADA YANG GAGAL, tapi ada yang di-skip\n" : "  SEMUA SUITE LULUS\n";
} else {
    echo "  {$totalFail} suite GAGAL\n";
}
echo str_repeat('=', 62) . "\n";

// Database uji dibangun ulang setiap run dan dibersihkan di sini. Database
// aplikasi tidak pernah disentuh oleh run ini.
try {
    wagw_teardown_test_db($root);
} catch (Throwable $e) {
    echo "!! Pembersihan database uji gagal: " . $e->getMessage() . "\n";
}

exit($totalFail === 0 ? 0 : 1);
