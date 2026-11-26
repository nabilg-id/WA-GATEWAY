<?php
declare(strict_types=1);

/**
 * Batas jenis chat WhatsApp. Program ini hanya untuk chat personal.
 *
 * Grup (@g.us), newsletter, status, dan broadcast tidak pernah boleh masuk ke
 * database, memicu bot, atau dikirimi pesan. Penjagaan ada di PHP karena
 * kode Node tidak boleh diubah.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/repository.php';

T::group('Penjagaan grup: hanya chat personal');

if (TestDb::pdo() === null) {
    T::skip('seluruh test penjagaan grup', 'koneksi database tidak tersedia');
    exit(T::summary());
}
Db::connect($CFG['db']);

T::ok('personal s.whatsapp.net boleh dikirim', Validate::isSendableJid('6281234567890@s.whatsapp.net'));
T::eq('grup @g.us tidak boleh dikirim', false, Validate::isSendableJid('120363000000000000@g.us'));
T::eq('newsletter tidak boleh dikirim', false, Validate::isSendableJid('123@newsletter'));
T::eq('broadcast tidak boleh dikirim', false, Validate::isSendableJid('status@broadcast'));
T::eq('jid kosong tidak boleh dikirim', false, Validate::isSendableJid(''));

T::ok('personal s.whatsapp.net boleh masuk', Validate::isPersonalJid('6281234567890@s.whatsapp.net'));
T::ok('personal @lid boleh masuk', Validate::isPersonalJid('123456789@lid'));
T::eq('grup @g.us tidak boleh masuk', false, Validate::isPersonalJid('120363000000000000@g.us'));
T::eq('newsletter tidak boleh masuk', false, Validate::isPersonalJid('123@newsletter'));

// Antrean kirim menolak grup sebelum apa pun ditulis ke database.
$tolak = false;
try {
    Repo::queue()->enqueue([
        'device_code' => 'uji_grup', 'target_jid' => '120363000000000000@g.us', 'text' => 'uji',
    ]);
} catch (ApiException $e) {
    $tolak = $e->status() === 422;
}
T::ok('enqueue: grup ditolak dengan 422', $tolak);

// Perintah send_message ke grup juga ditolak sebelum masuk antrean command.
$tolakCmd = false;
try {
    Repo::commands()->enqueue('uji_grup', 'send_message', ['to' => '120363000000000000@g.us', 'text' => 'uji']);
} catch (ApiException $e) {
    $tolakCmd = $e->status() === 422;
}
T::ok('perintah send_message ke grup ditolak sebelum antrean', $tolakCmd);

// Jadwal menolak grup.
$tolakJadwal = false;
try {
    Repo::schedules()->createBulk([[
        'row' => 1, 'ok' => true,
        'data' => ['target_jid' => '120363000000000000@g.us', 'target_phone' => null, 'text' => 'uji', 'scheduled_at' => date('Y-m-d H:i:s', time() + 3600)],
    ]], ['device_code' => 'uji_grup', 'batch_code' => 'uji_grup_' . bin2hex(random_bytes(2)), 'created_by' => null, 'delay_min_sec' => 30, 'delay_max_sec' => 90]);
} catch (ApiException $e) {
    $tolakJadwal = $e->status() === 422;
}
T::ok('jadwal: grup ditolak dengan 422', $tolakJadwal);

// Route pesan masuk harus menyaring grup sebelum menyimpan atau memicu bot.
$srcGw = (string) file_get_contents($root . '/routes/gateway.php');
$posGuard = strpos($srcGw, "Validate::isPersonalJid(\$chatJid)");
$posSimpan = strpos($srcGw, 'recordIncoming(');
T::ok('events/message: penyaring grup ada', $posGuard !== false);
T::ok('events/message: penyaring dijalankan sebelum disimpan', $posGuard !== false && $posSimpan !== false && $posGuard < $posSimpan);

exit(T::summary());
