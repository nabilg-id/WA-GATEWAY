<?php
declare(strict_types=1);

/**
 * Hapus balasan Bot dari riwayat: permanen dari database, dan hanya balasan bot.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/template.php';
require $root . '/lib/schedule.php';
require $root . '/lib/repository.php';

T::group('Riwayat balasan Bot: hapus permanen');

if (TestDb::pdo() === null) {
    T::skip('hapus balasan bot', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$tok = 'BH' . bin2hex(random_bytes(3));
$cleanup = static function () use ($tok): void {
    Db::query('DELETE FROM messages WHERE text LIKE ?', ['%' . $tok . '%']);
};
$cleanup();
register_shutdown_function($cleanup);

$tambah = static function (string $source, string $text): int {
    return Repo::messages()->insertFromGateway([
        'device_id' => null, 'direction' => 'out', 'sender_jid' => 'bot@s.whatsapp.net',
        'chat_jid' => '6281211119941@s.whatsapp.net', 'text' => $text, 'status' => 'sent',
        'source' => $source,
    ]);
};

$balasanBot = $tambah('bot', 'balasan bot ' . $tok);
$balasanAi = $tambah('ai', 'balasan ai ' . $tok);
$pesanManual = $tambah('manual', 'pesan manual ' . $tok);

T::eq('hapus balasan bot: berhasil (1 baris)', 1, Repo::messages()->deleteBotReply($balasanBot));
T::eq('balasan bot benar-benar hilang dari database', 0,
    (int) Db::fetchValue('SELECT COUNT(*) FROM messages WHERE id = ?', [$balasanBot]));
T::eq('balasan AI juga bisa dihapus', 1, Repo::messages()->deleteBotReply($balasanAi));
T::eq('pesan manual TIDAK bisa dihapus lewat riwayat bot', 0, Repo::messages()->deleteBotReply($pesanManual));
T::eq('pesan manual masih ada', 1,
    (int) Db::fetchValue('SELECT COUNT(*) FROM messages WHERE id = ?', [$pesanManual]));
T::eq('id yang tidak ada: 0 baris', 0, Repo::messages()->deleteBotReply(999999999));

// ---------------------------------------------------------------------------
// Nomor pembalas untuk chat @lid: diambil dari nomor pengirim pesan masuk
// terakhir di chat yang sama, bukan dari ID @lid (yang bukan nomor telepon).
// ---------------------------------------------------------------------------
T::group('Riwayat bot: nomor pembalas untuk chat @lid');

$devLid = Repo::devices()->create(['device_code' => 'hmlid' . $tok, 'name' => 'Uji LID', 'phone_number' => null, 'created_by' => null]);
$lidId = (int) $devLid['id'];
$chatLid = $tok . '999@lid';
$nomorPengirim = '6281234567890';
Db::query("INSERT INTO messages (device_id, direction, sender_jid, sender_phone, chat_jid, text, message_type, status, source, created_at)
           VALUES (?, 'in', ?, ?, ?, 'halo lid', 'text', 'received', 'manual', NOW() - INTERVAL 2 MINUTE)",
    [$lidId, $chatLid, $nomorPengirim, $chatLid]);
Db::query("INSERT INTO messages (device_id, direction, sender_jid, sender_phone, chat_jid, text, message_type, status, source, created_at)
           VALUES (?, 'out', 'me', NULL, ?, 'balasan lid', 'text', 'sent', 'bot', NOW() - INTERVAL 1 MINUTE)",
    [$lidId, $chatLid]);

$rLid = Repo::messages()->list(['device_id' => $lidId, 'direction' => 'out', 'sources' => 'bot,ai', 'limit' => 10, 'offset' => 0]);
$baris = array_values(array_filter($rLid['items'] ?? [], static function ($m) { return $m['text'] === 'balasan lid'; }));
T::eq('balasan ke @lid ada di riwayat', 1, count($baris));
T::eq('nomor pembalas = nomor pengirim, bukan ID @lid',
    Validate::prettyPhone($nomorPengirim), $baris[0]['target_phone'] ?? null);
T::ok('nomor pembalas tidak kosong', !empty($baris[0]['target_phone'] ?? ''));

Db::query('DELETE FROM messages WHERE device_id = ?', [$lidId]);
Repo::devices()->delete($lidId);

exit(T::summary());
