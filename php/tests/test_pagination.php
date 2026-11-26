<?php
declare(strict_types=1);

/**
 * Pagination server untuk daftar yang belum punya: template, riwayat balasan bot
 * (messages dengan offset dan sources), dan LIST RULE bot. Data uji memakai token
 * unik dan dibersihkan.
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
require $root . '/lib/blast_migration.php';

T::group('Pagination daftar: template, riwayat bot, LIST RULE');

if (TestDb::pdo() === null) {
    T::skip('pagination', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);
BlastMigration::ensureTables();

$tok = 'PG' . bin2hex(random_bytes(3));
$cleanup = static function () use ($tok): void {
    Db::query('DELETE FROM message_templates WHERE name LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM messages WHERE text LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM devices WHERE device_code = ?', ['pg_dev_' . $tok]);
};
$cleanup();
register_shutdown_function($cleanup);

// --- template -----------------------------------------------------------------
for ($i = 1; $i <= 5; $i++) {
    Repo::templates()->create(['name' => 'Tpl ' . $i . ' ' . $tok, 'body' => 'isi']);
}
$tplHal1 = Repo::templates()->list(['q' => $tok, 'limit' => 2, 'offset' => 0]);
$tplHal3 = Repo::templates()->list(['q' => $tok, 'limit' => 2, 'offset' => 4]);
T::eq('template: halaman 1 berisi 2 item', 2, count($tplHal1['items']));
T::eq('template: total tetap 5 (bukan jumlah halaman)', 5, (int) $tplHal1['total']);
T::eq('template: halaman terakhir berisi sisa 1', 1, count($tplHal3['items']));
T::eq('template: tanpa limit tetap mengembalikan semua', 5,
    count(Repo::templates()->list(['q' => $tok])['items']));

// --- riwayat balasan bot: messages dengan offset dan sources --------------------
for ($i = 1; $i <= 5; $i++) {
    Repo::messages()->insertFromGateway([
        'device_id' => null, 'direction' => 'out', 'sender_jid' => 'bot@s.whatsapp.net',
        'chat_jid' => '6281211119961@s.whatsapp.net', 'text' => 'bot ' . $i . ' ' . $tok,
        'status' => 'sent', 'source' => $i % 2 === 0 ? 'ai' : 'bot',
    ]);
}
Repo::messages()->insertFromGateway([
    'device_id' => null, 'direction' => 'out', 'sender_jid' => 'bot@s.whatsapp.net',
    'chat_jid' => '6281211119961@s.whatsapp.net', 'text' => 'manual ' . $tok,
    'status' => 'sent', 'source' => 'manual',
]);
$botHal1 = Repo::messages()->list(['q' => $tok, 'sources' => 'bot,ai', 'limit' => 2, 'offset' => 0]);
$botHal3 = Repo::messages()->list(['q' => $tok, 'sources' => 'bot,ai', 'limit' => 2, 'offset' => 4]);
T::eq('riwayat bot: total hanya bot dan ai (5), manual tidak ikut', 5, (int) $botHal1['total']);
T::eq('riwayat bot: halaman 1 berisi 2 item', 2, count($botHal1['items']));
T::eq('riwayat bot: halaman terakhir berisi 1', 1, count($botHal3['items']));

// --- LIST RULE bot: paging di server ----------------------------------------------
Db::query("INSERT INTO devices (device_code, name, status, created_at, updated_at) VALUES (?, ?, 'connected', NOW(), NOW())",
    ['pg_dev_' . $tok, 'Dev ' . $tok]);
$devId = (int) Db::fetchValue('SELECT id FROM devices WHERE device_code = ?', ['pg_dev_' . $tok]);
$sebelum = BotRuleList::page(1, 0)['total'];
for ($i = 1; $i <= 3; $i++) {
    Repo::aiRules()->create($devId, 'Rule ' . $i . ' ' . $tok);
}
$sesudah = BotRuleList::page(1, 0)['total'];
T::eq('LIST RULE: total bertambah 3', 3, $sesudah - $sebelum);
T::eq('LIST RULE: halaman berisi paling banyak limit', 1, count(BotRuleList::page(1, 0)['items']));
$idsAll = array_map(static function ($r) { return (int) $r['id']; }, BotRuleList::page(1000, 0)['items']);
$idsHal = array_map(static function ($r) { return (int) $r['id']; }, BotRuleList::page(2, 1)['items']);
T::eq('LIST RULE: halaman dengan offset 1 cocok dengan urutan penuh',
    array_slice($idsAll, 1, 2), $idsHal);

// Validate::limit: batas jumlah baris dari query string (dipakai semua repository daftar).
T::group('Batas jumlah baris (Validate::limit)');
T::eq('tanpa limit: pakai default', 50, Validate::limit([], 50, 200));
T::eq('limit biasa dipakai apa adanya', 20, Validate::limit(['limit' => '20'], 50, 200));
T::eq('limit di atas maksimal dipotong', 200, Validate::limit(['limit' => '9999'], 50, 200));
T::eq('limit 0 atau negatif dinaikkan ke 1', 1, Validate::limit(['limit' => '0'], 50, 200));
T::eq('maksimal 500 untuk kontak', 500, Validate::limit(['limit' => '900'], 100, 500));

exit(T::summary());
