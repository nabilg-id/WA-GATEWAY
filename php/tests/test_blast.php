<?php
declare(strict_types=1);

/**
 * Test WA Blast & Schedule: penyaringan penerima, statistik, detail.
 *
 * Kampanye blast menulis ke scheduled_messages, dan cron jadwal yang
 * mengirimnya. Status di broadcast_recipients tidak pernah diperbarui siapa
 * pun, jadi angka di dashboard WAJIB dihitung dari scheduled_messages -
 * kalau tidak, semua kampanye tampak "0 terkirim" selamanya.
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
require $root . '/lib/blast_migration.php';
require $root . '/lib/blast_repo.php';

T::group('WA Blast & Schedule - repo');

if (TestDb::pdo() === null) {
    T::skip('seluruh test blast', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);
BlastMigration::ensureTables();

$blackPhone = '6289900' . random_int(100000, 999999);
$blackJid   = $blackPhone . '@s.whatsapp.net';
Db::query(
    'INSERT INTO contacts (jid, phone_number, display_name, is_group, is_blacklisted, created_at, updated_at)
     VALUES (?, ?, ?, 0, 1, NOW(), NOW())',
    [$blackJid, $blackPhone, 'Uji Blacklist']
);

$campaignIds = [];
register_shutdown_function(static function () use (&$campaignIds, $blackJid): void {
    foreach ($campaignIds as $id) {
        Db::query('DELETE FROM scheduled_messages WHERE batch_code LIKE ?', ['blast_' . $id . '_%']);
        Db::query('DELETE FROM broadcast_recipients WHERE campaign_id = ?', [$id]);
        Db::query('DELETE FROM broadcast_campaigns WHERE id = ?', [$id]);
    }
    Db::query('DELETE FROM contacts WHERE jid = ?', [$blackJid]);
});

// --- penyaringan -----------------------------------------------------------

$f = BlastRepo::filterRecipients([
    ['phone' => '0812-1111-0001', 'name' => 'Ana'],
    ['phone' => '6281211110001', 'name' => 'Ana dobel'],
    ['phone' => $blackPhone],
    ['phone' => 'bukan nomor'],
    ['phone' => '081211110002'],
]);
T::eq('hanya nomor sah, unik, dan bukan blacklist yang lolos',
    ['6281211110001', '6281211110002'], array_column($f['items'], 'phone'));
T::eq('nama dari baris pertama dipertahankan', 'Ana', $f['items'][0]['name'] ?? null);
T::eq('jumlah yang dilewati dilaporkan', 3, $f['skipped']);

// Pesan per nomor (template diacak) harus ikut, kalau tidak semua nomor
// mendapat pesan default dan pilihan template di modal tidak berefek.
$fm = BlastRepo::filterRecipients([['phone' => '081211110003', 'message' => 'Halo varian B']]);
T::eq('pesan per nomor dipertahankan', 'Halo varian B', $fm['items'][0]['message'] ?? null);

// --- statistik + detail dari scheduled_messages ----------------------------

$before = BlastRepo::stats();

$c = BlastRepo::createCampaign([
    'name' => 'Uji Blast', 'device_code' => 'test_blast_dev', 'message' => 'Halo {nama}',
    'delay_min_sec' => 60, 'delay_max_sec' => 119, 'start_at' => '2099-01-01 08:00:00',
], $f['items']);
$campaignIds[] = (int) $c['id'];

// Kampanye lain dengan id berawalan sama tidak boleh ikut terhitung
// (LIKE 'blast_1_%' juga cocok dengan 'blast_12_...').
$other = BlastRepo::createCampaign([
    'name' => 'Uji Blast Lain', 'device_code' => 'test_blast_dev', 'message' => 'x',
    'start_at' => '2099-01-01 08:00:00',
], [['phone' => '081211110009']]);
$campaignIds[] = (int) $other['id'];

$like = 'blast_' . (int) $c['id'] . '_%';
Db::query("UPDATE scheduled_messages SET status = 'sent' WHERE batch_code LIKE ? AND target_phone = ?",
    [$like, '6281211110001']);
Db::query("UPDATE scheduled_messages SET status = 'failed', error = 'Nomor tidak terdaftar' WHERE batch_code LIKE ? AND target_phone = ?",
    [$like, '6281211110002']);

$after = BlastRepo::stats();
T::eq('stats: terkirim +1', 1, $after['sent'] - $before['sent']);
T::eq('stats: gagal +1', 1, $after['failed'] - $before['failed']);
T::eq('stats: total +3 (dua kampanye)', 3, $after['total'] - $before['total']);

$list = BlastRepo::listCampaigns(50, 0);
$row = null;
foreach ($list['items'] as $it) {
    if ((int) $it['id'] === (int) $c['id']) {
        $row = $it;
    }
}
T::ok('kampanye ada di daftar', $row !== null);
T::eq('daftar: sent dari scheduled_messages', 1, (int) ($row['sent_count'] ?? -1));
T::eq('daftar: failed dari scheduled_messages', 1, (int) ($row['failed_count'] ?? -1));
T::eq('daftar: jadwal mulai', '2099-01-01 08:00:00', $row['start_at'] ?? null);

$rec = BlastRepo::listRecipients((int) $c['id']);
$byPhone = array_column($rec['items'], null, 'phone');
T::eq('detail: status kirim ikut scheduled_messages', 'sent', $byPhone['6281211110001']['send_status'] ?? null);
T::eq('detail: alasan gagal tampil', 'Nomor tidak terdaftar', $byPhone['6281211110002']['send_error'] ?? null);
T::eq('detail: tidak tercampur kampanye lain', 2, count($rec['items']));

// --- Hentikan blast -----------------------------------------------------------
// cancelBatch lama hanya membatalkan jadwal 'pending'. Pesan yang sudah
// dipindah dispatcher ke antrean (belum terkirim) tetap jalan - tombol
// Hentikan yang hanya membatalkan sebagian itu menyesatkan.
register_shutdown_function(static function (): void {
    Db::query("DELETE FROM message_queue WHERE device_code = 'test_blast_dev'");
});
$stop = BlastRepo::createCampaign([
    'name' => 'Uji Hentikan', 'device_code' => 'test_blast_dev', 'message' => 'x',
    'start_at' => '2099-01-01 08:00:00',
], [['phone' => '081211110021'], ['phone' => '081211110022'], ['phone' => '081211110023']]);
$campaignIds[] = (int) $stop['id'];
$rowsS = Db::fetchAll('SELECT id, target_phone, target_jid FROM scheduled_messages
                       WHERE batch_code LIKE ? ORDER BY id', ['blast\_' . (int) $stop['id'] . '\_%']);
// baris 1 sudah terkirim, baris 2 sudah di antrean, baris 3 masih menunggu jadwal.
Db::query("UPDATE scheduled_messages SET status = 'sent' WHERE id = ?", [$rowsS[0]['id']]);
$qid = Db::insert('message_queue', [
    'device_code' => 'test_blast_dev', 'target_jid' => $rowsS[1]['target_jid'],
    'target_phone' => $rowsS[1]['target_phone'], 'text' => 'x', 'message_type' => 'text',
    'source' => 'schedule', 'status' => 'pending', 'priority' => 90,
    'next_attempt_at' => '2099-01-01 08:00:00', 'created_at' => date('Y-m-d H:i:s'),
]);
Db::query("UPDATE scheduled_messages SET status = 'queued', queue_id = ? WHERE id = ?", [$qid, $rowsS[1]['id']]);

$res = BlastRepo::cancelCampaign((int) $stop['id']);
$sOf = static function ($id): ?string {
    return Db::fetchValue('SELECT status FROM scheduled_messages WHERE id = ?', [$id]);
};
T::eq('hentikan: 2 pesan yang belum terkirim dibatalkan', 2, $res['cancelled']);
T::eq('yang sudah terkirim tidak diubah', 'sent', $sOf($rowsS[0]['id']));
T::eq('yang sudah di antrean ikut dibatalkan', 'cancelled', $sOf($rowsS[1]['id']));
T::eq('baris antreannya juga dibatalkan (worker tidak mengirim)', 'cancelled',
    Db::fetchValue('SELECT status FROM message_queue WHERE id = ?', [$qid]));
T::eq('yang masih menunggu jadwal dibatalkan', 'cancelled', $sOf($rowsS[2]['id']));
T::eq('status kampanye jadi cancelled', 'cancelled',
    Db::fetchValue('SELECT status FROM broadcast_campaigns WHERE id = ?', [(int) $stop['id']]));

// --- Teruskan balasan ke nomor pemilik ----------------------------------------
// Dulu route ini memanggil enqueue() dengan kunci 'recipient' dan tanpa
// 'target_jid' -> "Undefined index: target_jid" -> 500 "terjadi masalah pada server".
$fw = BlastRepo::createCampaign([
    'name' => 'Uji Teruskan', 'device_code' => 'test_blast_dev', 'message' => 'x',
    'start_at' => '2099-01-01 08:00:00',
], [['phone' => '081211110031', 'name' => 'Rini']]);
$campaignIds[] = (int) $fw['id'];
$recFw = (int) Db::fetchValue('SELECT id FROM broadcast_recipients WHERE campaign_id = ?', [(int) $fw['id']]);
Db::query("UPDATE broadcast_recipients SET has_replied = 1, last_reply_text = 'mau tanya harga' WHERE id = ?", [$recFw]);

$qidFw = BlastRepo::forwardFeedback($recFw, '6289900111222');
$qFw = Db::fetchOne('SELECT * FROM message_queue WHERE id = ?', [$qidFw]) ?? [];
T::ok('teruskan berhasil masuk antrean (tidak error)', $qidFw > 0);
T::eq('tujuan = nomor pemilik', '6289900111222@s.whatsapp.net', $qFw['target_jid'] ?? null);
T::eq('sumber antrean valid (broadcast)', 'broadcast', $qFw['source'] ?? null);
T::ok('isi memuat balasan', strpos((string) ($qFw['text'] ?? ''), 'mau tanya harga') !== false);
T::eq('ditandai sudah diteruskan', 1,
    (int) Db::fetchValue('SELECT forwarded_to_owner FROM broadcast_recipients WHERE id = ?', [$recFw]));

// Nomor pemilik belum diisi: harus pesan yang jelas, bukan TypeError (500).
// Dulu normalizePhone('') mengembalikan null dan masuk ke parameter string.
$noOwner = 'tidak error';
try {
    BlastRepo::forwardFeedback($recFw, null);
} catch (RuntimeException $e) {
    $noOwner = $e->getMessage();
}
T::eq('tanpa nomor pemilik: pesan jelas, bukan error server', 'Nomor WA Pemilik belum ditentukan.', $noOwner);

// --- Teruskan otomatis: hanya balasan yang benar-benar baru --------------------
// Balasan dari penerima blast langsung diteruskan ke nomor pemilik. Tidak ada
// balasan = tidak ada yang diteruskan (fungsi ini hanya dipanggil dari jalur
// pesan masuk yang sudah cocok dengan penerima).
$prevFwdOn = Settings::get('FORWARD_FEEDBACK_ENABLED');
$prevOwner = Settings::get('OWNER_PHONE');
Settings::set('FORWARD_FEEDBACK_ENABLED', '1');
Settings::set('OWNER_PHONE', '6289900111222');

$au = BlastRepo::createCampaign([
    'name' => 'Uji Auto Teruskan', 'device_code' => 'test_blast_dev', 'message' => 'x',
    'start_at' => '2099-01-01 08:00:00',
], [['phone' => '081211110032', 'name' => 'Dimas']]);
$campaignIds[] = (int) $au['id'];
$fromAu = '6281211110032';

$m1 = BlastRepo::recordReply($fromAu, 'mau tanya harga');
$q1 = $m1 === null ? null : BlastRepo::autoForwardReply((int) $m1['id'], $fromAu);
$qa = $q1 === null ? [] : (Db::fetchOne('SELECT * FROM message_queue WHERE id = ?', [$q1]) ?? []);
T::ok('balasan baru otomatis masuk antrean pemilik', $q1 !== null && $q1 > 0);
T::eq('auto: tujuan = nomor pemilik', '6289900111222@s.whatsapp.net', $qa['target_jid'] ?? null);
T::ok('auto: isi memuat balasan', strpos((string) ($qa['text'] ?? ''), 'mau tanya harga') !== false);

// Balasan kedua dari orang yang sama juga diteruskan, dan yang dikirim adalah
// balasan baru itu sendiri.
$m2 = BlastRepo::recordReply($fromAu, 'harga paket berapa');
$q2 = $m2 === null ? null : BlastRepo::autoForwardReply((int) $m2['id'], $fromAu);
T::ok('balasan kedua diteruskan juga (antrean baru)', $q2 !== null && $q2 !== $q1);
$qb = $q2 === null ? [] : (Db::fetchOne('SELECT text FROM message_queue WHERE id = ?', [$q2]) ?? []);
T::ok('auto: balasan kedua yang dikirim', strpos((string) ($qb['text'] ?? ''), 'harga paket berapa') !== false);

// Penerima tidak membalas: recordReply tidak menemukan apa-apa, jadi
// tidak ada yang diteruskan.
T::eq('tanpa balasan dari penerima: tidak ada yang cocok', null,
    BlastRepo::recordReply('6281299990000', 'halo'));

// Pemilik sendiri yang membalas jangan diteruskan ke dirinya sendiri.
T::eq('pengirim = pemilik: tidak diteruskan', null,
    BlastRepo::autoForwardReply((int) $m2['id'], '6289900111222'));

Settings::set('FORWARD_FEEDBACK_ENABLED', '0');
T::eq('fitur dimatikan: tidak diteruskan', null, BlastRepo::autoForwardReply((int) $m2['id'], $fromAu));
Settings::set('FORWARD_FEEDBACK_ENABLED', '1');
Settings::set('OWNER_PHONE', '');
T::eq('belum ada nomor pemilik: tidak diteruskan', null, BlastRepo::autoForwardReply((int) $m2['id'], $fromAu));

// Jalur gateway: tidak boleh memanggil recordReply dengan null (dulu TypeError
// di log untuk setiap pesan masuk yang tidak punya nomor pengirim).
$gw = file_get_contents($root . '/routes/gateway.php');
T::ok('gateway: cek null sebelum recordReply', strpos((string) $gw, '$cleanPhone !== null') !== false);
T::ok('gateway: tidak lagi memakai kunci recipient', strpos((string) $gw, "'recipient'") === false);
T::ok('gateway: memanggil autoForwardReply', strpos((string) $gw, 'autoForwardReply(') !== false);

Settings::set('FORWARD_FEEDBACK_ENABLED', $prevFwdOn ?? '1');
Settings::set('OWNER_PHONE', $prevOwner ?? '');

exit(T::summary());
