<?php
declare(strict_types=1);

/**
 * Perbaikan Bot Auto Reply untuk operator dan tampilan Pengaturan:
 *   - operator boleh MEMBACA balasan dan rule AI device pemiliknya, tapi tidak mengubahnya
 *     (GET replies dan GET ai-rules memakai devices_guard_baca, bukan devices_guard)
 *   - label device di pilihan Bot tidak menampilkan "(undefined)"
 *   - kartu token dan cadangan sesi hanya ada untuk superadmin
 *   - tombol tutup modal paket hanya satu (kelas modal-x mencegah wireModalDismiss menambah yang kedua)
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';

T::group('Operator membaca device pemilik (aturan akses)');

$adminId = 9101;
$opId    = 9102;
$device  = ['id' => 9201, 'created_by' => $adminId];
$operator = ['id' => $opId, 'role' => 'operator', 'owner_id' => $adminId];

T::eq('operator boleh MEMBACA device pemiliknya', true, Auth::bolehLihatPemilik($operator, $adminId));
T::eq('operator TIDAK boleh mengubah device pemiliknya (tetap read-only)', false, Auth::canAccessDevice($operator, $device));

T::group('Rute baca memakai guard baca');

$replies = (string) file_get_contents($root . '/routes/replies.php');
$devices = (string) file_get_contents($root . '/routes/devices.php');
T::ok('devices_guard_baca didefinisikan', strpos($devices, 'function devices_guard_baca(') !== false);
T::ok('GET replies memakai devices_guard_baca', preg_match("/get\\('\\/api\\/v1\\/devices\\/\\{id\\}\\/replies'.*?devices_guard_baca\\(\\\$device\\);/s", $replies) === 1);
T::ok('GET ai-rules memakai devices_guard_baca', preg_match("/get\\('\\/api\\/v1\\/devices\\/\\{id\\}\\/ai-rules'.*?devices_guard_baca\\(\\\$device\\);/s", $devices) === 1);
T::ok('POST replies tetap memakai guard tulis', preg_match("/post\\('\\/api\\/v1\\/devices\\/\\{id\\}\\/replies'.*?devices_guard\\(\\\$device\\);/s", $replies) === 1);

T::group('Tampilan Bot dan Pengaturan');

$bot = (string) file_get_contents($root . '/js/pages/bot.js');
T::ok('label device Bot tidak menulis "(undefined)": tanda kurung hanya bila ada nilainya',
    strpos($bot, "((d.pretty_phone || d.device_code) ? ' (' + (d.pretty_phone || d.device_code) + ')' : '')") !== false);

$pengaturan = (string) file_get_contents($root . '/js/pages/pengaturan.js');
T::ok('kartu token dan cadangan disaring dari grid untuk non-superadmin',
    strpos($pengaturan, "s !== tokenCard && s !== sessionBackupCard") !== false);
T::ok('daftar cadangan sesi hanya dimuat untuk superadmin',
    strpos($pengaturan, "if (me.role === 'superadmin') loadSessionBackups();") !== false);

$html = (string) file_get_contents($root . '/app.html');
T::eq('modal paket punya tepat satu tombol Tutup dari markup',
    1, substr_count($html, 'class="btn btn-ghost btn-icon modal-x" type="button" data-close="modalUpgrade"'));

exit(T::summary());
