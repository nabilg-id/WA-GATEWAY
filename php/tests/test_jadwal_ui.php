<?php
declare(strict_types=1);

/**
 * Test halaman Jadwal dan filter audit per kelompok di Pengaturan.
 *
 * Dicek dari sumber: alurnya butuh browser, dan logika query ada di JS.
 * Yang dikunci: halaman terdaftar di tiga tempat, parameter tanggal dipetakan
 * ke nama yang dipakai server, halaman hanya baca, dan nilai filter audit di UI
 * cocok dengan kunci yang dikenali server.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);

$jadwal = (string) file_get_contents($root . '/js/pages/jadwal.js');
$appJs  = (string) file_get_contents($root . '/js/app.js');
$html   = (string) file_get_contents($root . '/app.html');
$pengJs = (string) file_get_contents($root . '/js/pages/pengaturan.js');
$audit  = (string) file_get_contents($root . '/lib/audit.php');
$sched  = (string) file_get_contents($root . '/routes/schedule.php');

T::group('Halaman Jadwal: terdaftar');
T::ok('app.html memuat js/pages/jadwal.js', strpos($html, 'src="js/pages/jadwal.js"') !== false);
T::ok('app.js mendaftarkan route /jadwal', strpos($appJs, "Router.register('/jadwal', PageJadwal)") !== false);
T::ok('menu sidebar punya data-nav="/jadwal"', strpos($html, 'data-nav="/jadwal"') !== false);

T::group('Halaman Jadwal: query');
T::ok('mengambil daftar lewat Api.schedules', strpos($jadwal, 'Api.schedules(jadwalQuery())') !== false);
T::ok('rentang tanggal dikirim sebagai date_from/date_to (bukan from/to)',
    strpos($jadwal, 'q.date_from = tanggal.from') !== false && strpos($jadwal, 'q.date_to = tanggal.to') !== false);
T::ok('endpoint jadwal menerima date_from/date_to', strpos($sched, "['date_from', 'date_to']") !== false);
T::ok('endpoint jadwal dibatasi lewat Scope (per user)',
    strpos($sched, 'Repo::schedules()->list(sched_filters(Validate::query()), Auth::require())') !== false);

T::group('Halaman Jadwal: tampilan');
T::ok('kolom Dibuat oleh memakai fallback "-"', strpos($jadwal, "j.dibuat_oleh || '-'") !== false);
T::ok('status dicari di JADWAL_STATUS dengan fallback', strpos($jadwal, 'JADWAL_STATUS[status] ||') !== false);
T::ok('status tak dikenal tidak menampilkan "undefined"', strpos($jadwal, "label: status || '-'") !== false);

T::group('Halaman Jadwal: hanya baca');
T::ok('tidak memanggil ubah/batal/hapus jadwal', strpos($jadwal, 'updateSchedule') === false
    && strpos($jadwal, 'cancelSchedule') === false && strpos($jadwal, 'deleteSchedule') === false);

T::group('Filter audit per kelompok');
foreach (['blast', 'pesan', 'jadwal', 'template', 'kontak'] as $k) {
    T::ok("opsi UI '{$k}' dikenali server", strpos($audit, "'{$k}' => '") !== false);
}
T::ok('select grup ada di kartu audit', strpos($pengJs, "id: 'auditGrup'") !== false);
T::ok('loadAudit mengirim grup ke Api.auditLogs', strpos($pengJs, 'params.grup = grupEl.value') !== false
    && strpos($pengJs, 'Api.auditLogs(params)') !== false);
T::ok('kosong dengan filter aktif beda pesannya', strpos($pengJs, "'Tidak ada aktivitas di kelompok ini'") !== false);

exit(T::summary());
