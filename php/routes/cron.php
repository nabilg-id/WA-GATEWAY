<?php
// Rute cron. Endpoint cron: retensi dan pembersihan.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== CRON ===============================================

// Handler closure tidak selalu bisa melihat variabel top-level api.php, jadi
// nilai yang dipakai handler diambil dari sumbernya sendiri di dalam
// handler - bukan dari $CFG/ variabel luar scope.
$R->post('/api/v1/cron/retention', function (array $p): void {
    // Auth: header X-Cron-Token (bukan session, dipanggil dari cPanel cron)
    //
    // Config dibaca DI DALAM handler, bukan memakai $CFG dari scope luar.
    // Handler closure tidak selalu bisa melihat variabel top-level api.php -
    // dulu $CFG terbaca sebagai kosong di sini, sehingga endpoint diam-diam
    // menolak semua token. Pola ini rapuh di file mana pun, jadi setiap
    // nilai yang dipakai handler sebaiknya diambil dari sumbernya sendiri.
    $cfg      = require dirname(__DIR__) . '/config.php';
    $sent     = $_SERVER['HTTP_X_CRON_TOKEN'] ?? '';
    $expected = (string) ($cfg['cron_token'] ?? '');

    // Token contoh dari config hanya ada di file config. Kalau dibiarkan,
    // siapa pun yang bisa membaca source punya akses ke cron - dan cron
    // bisa menghapus seluruh riwayat. Jadi nilainya ditolak secara
    // eksplisit, bukan sekadar "tidak sengaja cocok".
    if ($expected === 'GANTI-DENGAN-TOKEN-RANDOM-SOBEL' || strlen($expected) < 32) {
        error_log('[cron] cron_token di config.php belum diganti. Endpoint dinonaktifkan.');
        ApiResponse::forbidden('cron_token belum dikonfigurasi. Set cron_token di config.php.');
    }

    if ($sent === '' || !hash_equals($expected, $sent)) {
        ApiResponse::unauthorized('Token cron tidak valid.');
    }

    $days = Settings::getInt('RETENTION_DAYS', 0);
    $result = ['retention_days' => $days, 'messages_deleted' => 0, 'rate_limit_deleted' => 0];

    // Default 0 = simpan selamanya, tidak ada yang dihapus
    if ($days > 0) {
        $result['messages_deleted'] = Repo::messages()->purgeOlderThan($days);
    }

    $result['rate_limit_deleted'] = RateLimit::purgeOldWindows(10);
    $result['queue_cancelled']    = Repo::queue()->cancelStale(3600);

    // command_queue juga harus dipurge, kalau tidak tabel ini tumbuh tanpa
    // batas - satu device yang bermasalah bisa menghasilkan ribuan row.
    $result['commands_purged']    = Repo::commands()->purgeOld(7);

    // Jadwal yang sudah selesai ikut dibersihkan. Tanpa ini tabel
    // scheduled_messages tumbuh tanpa batas: satu import 500 baris setiap
    // hari akan menumpuk ribuan baris yang tidak pernah dibaca lagi.
    $result['schedules_deleted']  = Repo::schedules()->purgeFinished(30);

    ApiResponse::ok($result);
});
