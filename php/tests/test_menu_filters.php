<?php
declare(strict_types=1);

/**
 * Filter tanggal dan pencarian untuk daftar di setiap menu (kecuali Bot).
 *
 * Setiap daftar menerima from/to (YYYY-MM-DD, batas atas inklusif) dan q
 * (pencarian teks). Data uji memakai token unik dan dibersihkan di akhir.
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

T::group('Filter tanggal + pencarian daftar');

// --- validasi (tanpa database) ------------------------------------------------
T::eq('tanggal kosong: valid', [], Validate::dateRangeErrors([]));
T::eq('rentang benar: valid', [], Validate::dateRangeErrors(['from' => '2026-04-01', 'to' => '2026-04-30']));
T::ok('format salah ditolak', isset(Validate::dateRangeErrors(['from' => '01-04-2026'])['from']));
T::ok('bulan 13 ditolak', isset(Validate::dateRangeErrors(['to' => '2026-13-01'])['to']));
T::ok('mulai setelah akhir ditolak', isset(Validate::dateRangeErrors(['from' => '2026-05-01', 'to' => '2026-04-01'])['from']));

$where = ['1=1'];
$params = [];
Validate::dateRangeWhere(['from' => '2026-04-01', 'to' => '2026-04-30'], 'x.created_at', $where, $params);
T::eq('klausa: batas bawah + batas atas eksklusif hari berikut',
    ['2026-04-01 00:00:00', '2026-05-01 00:00:00'], $params);

if (TestDb::pdo() === null) {
    T::skip('daftar dengan database', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);
BlastMigration::ensureTables();

$tok = 'FLT' . bin2hex(random_bytes(4));
$cleanup = static function () use ($tok): void {
    Db::query('DELETE FROM message_queue WHERE text LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM contacts WHERE display_name LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM message_templates WHERE name LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM messages WHERE text LIKE ?', ['%' . $tok . '%']);
    Db::query('DELETE FROM scheduled_messages WHERE text LIKE ?', ['%' . $tok . '%']);
};
$cleanup();
register_shutdown_function($cleanup);

$ids = static function (array $rows): array {
    $out = array_map(static function ($r) { return (int) $r['id']; }, $rows);
    sort($out);
    return $out;
};
$sorted = static function (array $a): array { sort($a); return $a; };

// --- antrean (message_queue) ---------------------------------------------------
$qIds = [];
foreach ([['2026-03-15 09:00:00', 'a'], ['2026-04-02 10:00:00', 'b'], ['2026-04-30 23:30:00', 'c']] as [$at, $s]) {
    $qid = Repo::queue()->enqueue([
        'device_code' => 'test_blast_dev', 'target_jid' => '6281211119901@s.whatsapp.net',
        'target_phone' => '6281211119901', 'text' => $s . ' ' . $tok, 'message_type' => 'text', 'source' => 'manual',
    ]);
    Db::query('UPDATE message_queue SET created_at = ? WHERE id = ?', [$at, $qid]);
    $qIds[] = $qid;
}
$qAprIds = [$qIds[1], $qIds[2]];
T::eq('antrean: rentang April (30 April 23:30 ikut)', $sorted($qAprIds),
    $ids(Repo::queue()->list(['q' => $tok, 'from' => '2026-04-01', 'to' => '2026-04-30'])['items'] ?? []));
T::eq('antrean: cari teks', [$qIds[0]],
    $ids(Repo::queue()->list(['q' => 'a ' . $tok])['items'] ?? []));
T::eq('antrean: total mengikuti filter', 2,
    (int) Repo::queue()->list(['q' => $tok, 'from' => '2026-04-01', 'to' => '2026-04-30'])['total']);

// --- kontak -----------------------------------------------------------------------
$cIds = [];
foreach ([['2026-03-15 09:00:00', '6281211119911'], ['2026-04-02 10:00:00', '6281211119912']] as [$at, $ph]) {
    Repo::contacts()->createManual($ph, 'Kontak ' . $tok, null);
    Db::query('UPDATE contacts SET created_at = ? WHERE phone_number = ?', [$at, $ph]);
    $cIds[] = (int) Db::fetchValue('SELECT id FROM contacts WHERE phone_number = ?', [$ph]);
}
T::eq('kontak: rentang April', [$cIds[1]],
    $ids(Repo::contacts()->list(['search' => $tok, 'from' => '2026-04-01', 'to' => '2026-04-30'])['items'] ?? []));

// --- template ---------------------------------------------------------------------
$tA = Repo::templates()->create(['name' => 'Tpl A ' . $tok, 'body' => 'isi']);
$tB = Repo::templates()->create(['name' => 'Tpl B ' . $tok, 'body' => 'isi']);
$tIdA = (int) $tA['id'];
$tIdB = (int) $tB['id'];
Db::query('UPDATE message_templates SET created_at = ? WHERE id = ?', ['2026-03-15 09:00:00', $tIdA]);
Db::query('UPDATE message_templates SET created_at = ? WHERE id = ?', ['2026-04-02 10:00:00', $tIdB]);
T::eq('template: rentang April', [$tIdB],
    $ids(Repo::templates()->list(['q' => $tok, 'from' => '2026-04-01', 'to' => '2026-04-30'])['items'] ?? []));
T::eq('template: cari nama (q)', [$tIdA],
    $ids(Repo::templates()->list(['q' => 'Tpl A ' . $tok])['items'] ?? []));

// --- pesan (riwayat WA Sender) -----------------------------------------------------
$mIds = [];
foreach ([['2026-03-15 09:00:00', 'x'], ['2026-04-02 10:00:00', 'y']] as [$at, $s]) {
    $mid = Repo::messages()->insertFromGateway([
        'device_id' => null, 'direction' => 'in', 'sender_jid' => '6281211119921@s.whatsapp.net',
        'chat_jid' => '6281211119921@s.whatsapp.net', 'text' => $s . ' ' . $tok, 'status' => 'received',
    ]);
    Db::query('UPDATE messages SET created_at = ? WHERE id = ?', [$at, $mid]);
    $mIds[] = $mid;
}
T::eq('pesan: rentang April', [$mIds[1]],
    $ids(Repo::messages()->list(['q' => $tok, 'from' => '2026-04-01', 'to' => '2026-04-30'])['items'] ?? []));
T::eq('pesan: cari isi (q)', [$mIds[0]], $ids(Repo::messages()->list(['q' => 'x ' . $tok])['items'] ?? []));

// --- jadwal (scheduled_messages, difilter lewat scheduled_at) -----------------------
$batch = 'blast_flt_' . bin2hex(random_bytes(3));
Repo::schedules()->createBulk([
    ['row' => 1, 'ok' => true, 'data' => ['target_phone' => '6281211119931', 'target_jid' => '6281211119931@s.whatsapp.net',
        'text' => 'j1 ' . $tok, 'scheduled_at' => '2026-03-15 08:00:00']],
    ['row' => 2, 'ok' => true, 'data' => ['target_phone' => '6281211119932', 'target_jid' => '6281211119932@s.whatsapp.net',
        'text' => 'j2 ' . $tok, 'scheduled_at' => '2026-04-02 08:00:00']],
], ['device_code' => 'test_blast_dev', 'batch_code' => $batch, 'delay_min_sec' => 5, 'delay_max_sec' => 10]);
$jadwal = Repo::schedules()->list(['q' => $tok, 'date_from' => '2026-04-01', 'date_to' => '2026-04-30']);
T::eq('jadwal: rentang scheduled_at April (date_from/date_to)', 1, (int) $jadwal['total']);
T::eq('jadwal: cari teks (q)', 2, (int) Repo::schedules()->list(['q' => $tok])['total']);

exit(T::summary());
