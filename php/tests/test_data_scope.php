<?php
declare(strict_types=1);

/**
 * Test batas data per user untuk riwayat pesan.
 *
 * Bug yang dijaga: operator melihat pesan dari device milik superadmin, karena
 * repository riwayat tidak menerima viewer dan tidak memfilter kepemilikan.
 * Superadmin tetap melihat semuanya.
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
require $root . '/lib/repository.php';
require $root . '/lib/blast_repo.php';
require $root . '/lib/template.php';

T::group('Batas data per user: riwayat pesan');

if (TestDb::pdo() === null) {
    T::skip('seluruh test batas data', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tag = bin2hex(random_bytes(3));
$sup = Db::insert('users', ['username' => 'uji_sc_sup_' . $tag, 'password_hash' => 'x', 'role' => 'superadmin']);
$opr = Db::insert('users', ['username' => 'uji_sc_opr_' . $tag, 'password_hash' => 'x', 'role' => 'operator']);
$dSup = Repo::devices()->create(['device_code' => 'uji_sc_s_' . $tag, 'name' => 'Device superadmin', 'phone_number' => null, 'created_by' => $sup]);
$dOpr = Repo::devices()->create(['device_code' => 'uji_sc_o_' . $tag, 'name' => 'Device operator', 'phone_number' => null, 'created_by' => $opr]);

register_shutdown_function(static function () use ($sup, $opr, $dSup, $dOpr): void {
    Db::query('DELETE FROM messages WHERE device_id IN (?, ?)', [$dSup['id'], $dOpr['id']]);
    Db::query('DELETE FROM devices WHERE id IN (?, ?)', [$dSup['id'], $dOpr['id']]);
    Db::query('DELETE FROM users WHERE id IN (?, ?)', [$sup, $opr]);
});

$jejak = static function (int $device): void {
    Db::insert('messages', [
        'direction' => 'out', 'sender_jid' => 'bot@s.whatsapp.net',
        'chat_jid' => '6281200000001@s.whatsapp.net', 'device_id' => $device,
        'source' => 'manual', 'status' => 'sent', 'created_at' => date('Y-m-d H:i:s'),
    ]);
};
$jejak((int) $dSup['id']);
$jejak((int) $dSup['id']);
$jejak((int) $dOpr['id']);

$vOpr = ['id' => $opr, 'role' => 'operator'];
$vSup = ['id' => $sup, 'role' => 'superadmin'];
$idSup = (int) $dSup['id'];
$idOpr = (int) $dOpr['id'];

$daftarOpr = Repo::messages()->list(['limit' => 200], $vOpr);
$adaSupOpr = count(array_filter($daftarOpr['items'], static function ($it) use ($idSup) {
    return (int) $it['device_id'] === $idSup;
}));
T::eq('operator: riwayat tidak memuat pesan device superadmin', 0, $adaSupOpr);
T::ok('operator: riwayat memuat pesan device miliknya', count(array_filter($daftarOpr['items'], static function ($it) use ($idOpr) {
    return (int) $it['device_id'] === $idOpr;
})) >= 1);

$daftarSup = Repo::messages()->list(['limit' => 200], $vSup);
$adaSupSup = count(array_filter($daftarSup['items'], static function ($it) use ($idSup) {
    return (int) $it['device_id'] === $idSup;
}));
T::ok('superadmin: riwayat memuat pesan device superadmin', $adaSupSup >= 2);

$statOpr = Repo::messages()->stats([], $vOpr);
$devOpr = array_map(static function ($r) { return (int) ($r['device_id'] ?? 0); }, $statOpr['per_device'] ?? []);
T::ok('statistik operator: per_device tidak memuat device superadmin', !in_array($idSup, $devOpr, true));

T::group('Batas data per user: jadwal (scheduled_messages)');
$jadwal = static function (int $owner, string $code): int {
    return (int) Db::insert('scheduled_messages', [
        'device_code' => $code, 'target_jid' => '6281200000001@s.whatsapp.net',
        'text' => 'uji scope', 'scheduled_at' => date('Y-m-d H:i:s', time() + 86400),
        'status' => 'pending', 'created_by' => $owner, 'created_at' => date('Y-m-d H:i:s'),
        'delay_min_sec' => 30, 'delay_max_sec' => 90,
    ]);
};
$jSup = $jadwal($sup, (string) $dSup['device_code']);
$jOpr = $jadwal($opr, (string) $dOpr['device_code']);
register_shutdown_function(static function () use ($jSup, $jOpr): void {
    Db::query('DELETE FROM scheduled_messages WHERE id IN (?, ?)', [$jSup, $jOpr]);
});

$listOpr = Repo::schedules()->list(['limit' => 200], $vOpr);
$idsOpr = array_map(static function ($r) { return (int) $r['id']; }, $listOpr['items'] ?? []);
T::ok('operator: jadwal superadmin tidak tampil', !in_array($jSup, $idsOpr, true));
T::ok('operator: jadwal miliknya tampil', in_array($jOpr, $idsOpr, true));

$pendingOpr = (int) Db::fetchValue("SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending' AND created_by = ?", [$opr]);
$statOpr = Repo::schedules()->stats($vOpr);
T::eq('operator: statistik pending = jadwal pending miliknya', $pendingOpr, (int) ($statOpr['pending'] ?? -1));
T::group('Batas data per user: ringkasan Home');
$devOprDb = (int) Db::fetchValue('SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL AND created_by = ?', [$opr]);
$homeOpr = HomeRepo::overview($vOpr);
T::eq('home operator: jumlah device = miliknya', $devOprDb, (int) $homeOpr['devices']['total']);
$devSupDb = (int) Db::fetchValue('SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL AND created_by = ?', [$sup]);
$homeSup = HomeRepo::overview($vSup);
T::ok('home superadmin: jumlah device mencakup miliknya', (int) $homeSup['devices']['total'] >= $devSupDb + $devOprDb);
T::group('Batas data per user: kampanye blast');
$kampanye = static function (int $owner, string $code, string $nama): int {
    return (int) Db::insert('broadcast_campaigns', [
        'name' => $nama, 'device_code' => $code, 'message' => 'uji scope',
        'delay_min_sec' => 30, 'delay_max_sec' => 90, 'status' => 'done',
        'total_contacts' => 1, 'created_by' => $owner, 'created_at' => date('Y-m-d H:i:s'),
    ]);
};
$kSup = $kampanye($sup, (string) $dSup['device_code'], 'uji scope sup ' . $tag);
$kOpr = $kampanye($opr, (string) $dOpr['device_code'], 'uji scope opr ' . $tag);
register_shutdown_function(static function () use ($kSup, $kOpr): void {
    Db::query('DELETE FROM broadcast_campaigns WHERE id IN (?, ?)', [$kSup, $kOpr]);
});
$daftarKampanyeOpr = BlastRepo::listCampaigns(200, 0, [], $vOpr);
$idKampanyeOpr = array_map(static function ($r) { return (int) $r['id']; }, $daftarKampanyeOpr['items'] ?? []);
T::ok('operator: kampanye superadmin tidak tampil', !in_array($kSup, $idKampanyeOpr, true));
T::ok('operator: kampanye miliknya tampil', in_array($kOpr, $idKampanyeOpr, true));
$recOpr = BlastRepo::listRecipients($kSup, '', 50, 0, $vOpr);
T::eq('operator: penerima kampanye superadmin kosong', 0, count($recOpr['items'] ?? []));

T::group('Batas data per user: template pesan');
$tplSup = (int) Db::insert('message_templates', ['name' => 'uji scope tpl sup ' . $tag, 'body' => 'uji', 'is_active' => 1, 'created_by' => $sup, 'created_at' => date('Y-m-d H:i:s')]);
$tplOpr = (int) Db::insert('message_templates', ['name' => 'uji scope tpl opr ' . $tag, 'body' => 'uji', 'is_active' => 1, 'created_by' => $opr, 'created_at' => date('Y-m-d H:i:s')]);
register_shutdown_function(static function () use ($tplSup, $tplOpr): void {
    Db::query('DELETE FROM message_templates WHERE id IN (?, ?)', [$tplSup, $tplOpr]);
});
$daftarTplOpr = Repo::templates()->list(['limit' => 500], $vOpr);
$idTplOpr = array_map(static function ($r) { return (int) $r['id']; }, $daftarTplOpr['items'] ?? []);
T::ok('operator: template superadmin tidak tampil', !in_array($tplSup, $idTplOpr, true));
T::ok('operator: template miliknya tampil', in_array($tplOpr, $idTplOpr, true));

exit(T::summary());
