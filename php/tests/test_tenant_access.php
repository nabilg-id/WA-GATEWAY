<?php
declare(strict_types=1);

/**
 * Akses lintas tenant lewat ID: user tidak boleh mengubah atau membaca data milik
 * tenant lain hanya karena tahu ID-nya.
 *
 * Bagian pertama memakai database (aturan kepemilikan dan daftar perintah).
 * Bagian kedua membaca sumber route, karena route HTTP tidak bisa dipanggil dari CLI.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';
require $root . '/lib/scope.php';
require $root . '/lib/repository.php';

T::group('Akses lintas tenant lewat ID');

if (TestDb::pdo() === null) {
    T::skip('seluruh test akses tenant', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$sup = Db::insert('users', ['username' => 'uji_tt_sup_' . $tag, 'password_hash' => 'x', 'role' => 'superadmin']);
$adA = Db::insert('users', ['username' => 'uji_tt_adA_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$adB = Db::insert('users', ['username' => 'uji_tt_adB_' . $tag, 'password_hash' => 'x', 'role' => 'admin']);
$opA = Db::insert('users', ['username' => 'uji_tt_opA_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adA]);
$opB = Db::insert('users', ['username' => 'uji_tt_opB_' . $tag, 'password_hash' => 'x', 'role' => 'operator', 'owner_id' => $adB]);

$codeA = 'uji_tt_a_' . $tag;
$codeB = 'uji_tt_b_' . $tag;
$dA = Repo::devices()->create(['device_code' => $codeA, 'name' => 'Uji A', 'phone_number' => null, 'created_by' => $adA]);
$dB = Repo::devices()->create(['device_code' => $codeB, 'name' => 'Uji B', 'phone_number' => null, 'created_by' => $adB]);

$batch = 'uji_tt_batch_' . $tag;
$now = date('Y-m-d H:i:s');
$noA = '62811' . random_int(1000000, 9999999);
$noB = '62822' . random_int(1000000, 9999999);
$jadwalA = Db::insert('scheduled_messages', ['device_code' => $codeA, 'target_phone' => $noA,
    'target_jid' => $noA . '@s.whatsapp.net', 'text' => 'uji', 'scheduled_at' => $now,
    'delay_min_sec' => 5, 'delay_max_sec' => 5, 'status' => 'pending', 'batch_code' => $batch, 'created_by' => $adA, 'created_at' => $now]);
$jadwalB = Db::insert('scheduled_messages', ['device_code' => $codeB, 'target_phone' => $noB,
    'target_jid' => $noB . '@s.whatsapp.net', 'text' => 'uji', 'scheduled_at' => $now,
    'delay_min_sec' => 5, 'delay_max_sec' => 5, 'status' => 'pending', 'batch_code' => $batch, 'created_by' => $adB, 'created_at' => $now]);
$perintahA = Db::insert('command_queue', ['device_code' => $codeA, 'command' => 'send_message', 'payload' => '{}', 'status' => 'pending', 'created_by' => $adA, 'created_at' => $now]);
$perintahB = Db::insert('command_queue', ['device_code' => $codeB, 'command' => 'send_message', 'payload' => '{}', 'status' => 'pending', 'created_by' => $adB, 'created_at' => $now]);

register_shutdown_function(static function () use ($sup, $adA, $adB, $opA, $opB, $dA, $dB, $jadwalA, $jadwalB, $perintahA, $perintahB, $codeA, $codeB): void {
    Db::query('DELETE FROM command_queue WHERE id IN (?, ?)', [$perintahA, $perintahB]);
    Db::query('DELETE FROM scheduled_messages WHERE id IN (?, ?)', [$jadwalA, $jadwalB]);
    Db::query('DELETE FROM devices WHERE device_code IN (?, ?)', [$codeA, $codeB]);
    Db::query('DELETE FROM users WHERE id IN (?, ?, ?, ?, ?)', [$opA, $opB, $adA, $adB, $sup]);
});

$uSup = ['id' => $sup, 'role' => 'superadmin'];
$uAdA = ['id' => $adA, 'role' => 'admin'];
$uAdB = ['id' => $adB, 'role' => 'admin'];
$uOpA = ['id' => $opA, 'role' => 'operator'];

// --- 1. Aturan kepemilikan terpusat --------------------------------------------
T::eq('superadmin boleh milik siapa pun', true, Auth::bolehAksesPemilik($uSup, $adB));
T::eq('admin boleh milik sendiri', true, Auth::bolehAksesPemilik($uAdA, $adA));
T::eq('admin boleh milik operatornya', true, Auth::bolehAksesPemilik($uAdA, $opA));
T::eq('admin TIDAK boleh milik admin lain', false, Auth::bolehAksesPemilik($uAdA, $adB));
T::eq('admin TIDAK boleh milik operator admin lain', false, Auth::bolehAksesPemilik($uAdA, $opB));
T::eq('operator boleh milik sendiri', true, Auth::bolehAksesPemilik($uOpA, $opA));
T::eq('operator TIDAK boleh milik admin pemiliknya', false, Auth::bolehAksesPemilik($uOpA, $adA));
T::eq('operator TIDAK boleh data tanpa pemilik', false, Auth::bolehAksesPemilik($uOpA, null));
T::eq('admin TIDAK boleh data tanpa pemilik (hanya superadmin, sejak data lama dipindah)', false, Auth::bolehAksesPemilik($uAdA, null));
T::eq('aturan device memakai aturan yang sama', Auth::bolehAksesPemilik($uAdA, $adB), Auth::canAccessDevice($uAdA, $dB));
T::eq('baris jadwal milik admin B tidak boleh diakses admin A', false,
    Auth::bolehAksesBaris($uAdA, ['created_by' => $adB]));
T::eq('baris milik sendiri boleh diakses', true, Auth::bolehAksesBaris($uAdA, ['created_by' => $adA]));

// --- 2. Batch dibatalkan hanya untuk baris milik pemanggil ---------------------
$dibatalkanB = Repo::schedules()->cancelBatch($batch, 'uji', $uAdB);
$stA = Db::fetchValue('SELECT status FROM scheduled_messages WHERE id = ?', [$jadwalA]);
$stB = Db::fetchValue('SELECT status FROM scheduled_messages WHERE id = ?', [$jadwalB]);
T::eq('admin B tidak membatalkan jadwal milik admin A dalam batch yang sama', 'pending', $stA);
T::eq('admin B membatalkan jadwalnya sendiri dalam batch', 'cancelled', $stB);
T::eq('jumlah yang dibatalkan hanya milik admin B', 1, $dibatalkanB);

// --- 3. Daftar perintah dibatasi pemilik device --------------------------------
$idDi = static function (array $items): array {
    return array_map(static function ($r) { return (int) $r['id']; }, $items);
};
$idAdA = $idDi(Repo::commands()->list(500, null, $uAdA)['items']);
T::ok('admin A melihat perintah device miliknya', in_array($perintahA, $idAdA, true));
T::ok('admin A TIDAK melihat perintah device admin B', !in_array($perintahB, $idAdA, true));
T::ok('operator A tidak melihat perintah device admin A', !in_array($perintahA, $idDi(Repo::commands()->list(500, null, $uOpA)['items']), true));
T::ok('superadmin melihat semua perintah', in_array($perintahB, $idDi(Repo::commands()->list(500, null, $uSup)['items']), true));

// --- 4. Sumber route: setiap jalur ID memanggil pengecekan pemilik ------------
/** Isi satu route: dari baris $R->metode('path' sampai penutup `});`. */
$rute = static function (string $src, string $metode, string $path): string {
    $awal = strpos($src, "\$R->{$metode}('{$path}'");
    if ($awal === false) {
        return '';
    }
    $akhir = strpos($src, "\n});", $awal);
    return substr($src, $awal, $akhir === false ? null : $akhir - $awal);
};

$jadwalSrc   = (string) file_get_contents($root . '/routes/schedule.php');
$blastSrc    = (string) file_get_contents($root . '/routes/blast.php');
$devicesSrc  = (string) file_get_contents($root . '/routes/devices.php');
$sendSrc     = (string) file_get_contents($root . '/routes/send.php');
$backupSrc   = (string) file_get_contents($root . '/routes/sessions_backup.php');
$settingsSrc = (string) file_get_contents($root . '/routes/settings.php');

$cek = [
    [$sendSrc, 'post', '/api/v1/send-message', 'Auth::bolehLihatPemilik'],
    [$blastSrc, 'post', '/api/v1/blast/campaigns', 'Auth::bolehLihatPemilik'],
    [$jadwalSrc, 'post', '/api/v1/schedules', 'sched_require_device'],
    [$jadwalSrc, 'put', '/api/v1/schedules/{id}', 'Auth::bolehUbahBaris'],
    [$jadwalSrc, 'post', '/api/v1/schedules/{id}/cancel', 'Auth::bolehUbahBaris'],
    [$jadwalSrc, 'delete', '/api/v1/schedules/{id}', 'Auth::bolehHapusBaris'],
    [$jadwalSrc, 'post', '/api/v1/schedules/batch/{code}/cancel', 'cancelBatch($code, \'Dibatalkan dari dashboard\', $user)'],
    [$blastSrc, 'post', '/api/v1/blast/campaigns/{id}/cancel', 'Auth::bolehUbahBaris'],
    [$blastSrc, 'post', '/api/v1/blast/feedbacks/{id}/forward', 'Auth::bolehAksesBaris'],
    [$devicesSrc, 'put', '/api/v1/ai-rules/{id}', 'ai_rule_guard'],
    [$devicesSrc, 'put', '/api/v1/ai-rules/{id}/toggle', 'ai_rule_guard'],
    [$devicesSrc, 'delete', '/api/v1/ai-rules/{id}', 'ai_rule_guard'],
    [$backupSrc, 'post', '/api/v1/sessions/backups', 'Auth::canAccessDevice'],
];
foreach ($cek as [$src, $metode, $path, $penanda]) {
    T::ok("pengecekan pemilik: {$metode} {$path}", strpos($rute($src, $metode, $path), $penanda) !== false);
}
$rutePerintah = $rute($settingsSrc, 'get', '/api/v1/commands');
T::ok('daftar perintah dibatasi pemanggil', strpos($rutePerintah, 'Repo::commands()->list($limit, ') !== false
    && strpos($rutePerintah, '$user)') !== false);
// Ringkasan dashboard berisi angka global lintas tenant: hanya superadmin.
T::ok('ringkasan dashboard hanya superadmin', strpos($rute($settingsSrc, 'get', '/api/v1/dashboard/summary'), 'Auth::requireSuperAdmin()') !== false);

exit(T::summary());
