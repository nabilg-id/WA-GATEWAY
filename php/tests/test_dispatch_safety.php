<?php
declare(strict_types=1);

/**
 * Test keamanan dispatch jadwal / blast sebelum masuk antrean kirim.
 *
 * Dulu batas anti-ban (pesan/menit, pesan/jam, pesan/nomor/jam) hanya dicek
 * di WA Sender. Blast & Schedule langsung masuk antrean, jadi delay custom
 * 5 detik = ~720 pesan/jam dari satu nomor dan nomor pengirim bisa diblokir
 * WhatsApp. Yang dijaga di sini:
 *   - kuota device: kelebihan DITUNDA (kembali pending, jadwal mundur), bukan dibuang
 *   - kuota per penerima: nomor yang sama tidak dikirimi berulang dalam sejam
 *   - blacklist dicek ulang saat dispatch (nomor bisa minta STOP setelah dijadwalkan)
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
require $root . '/lib/schedule.php';
require $root . '/lib/repository.php';

T::group('Dispatch jadwal - kuota anti-ban + blacklist');

if (TestDb::pdo() === null) {
    T::skip('seluruh test dispatch', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$now   = date('Y-m-d H:i:s');
$other = (int) Db::fetchValue(
    "SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at <= ?", [$now]
);
if ($other > 0) {
    // dispatchDue mengambil SEMUA jadwal due. Jangan sampai test ini
    // mengirim jadwal sungguhan milik operator.
    T::skip('seluruh test dispatch', $other . ' jadwal lain sudah due - jalankan ulang setelah terkirim');
    exit(T::summary());
}

$code = 'test_disp_' . bin2hex(random_bytes(4));
Repo::devices()->create(['device_code' => $code, 'name' => 'Uji Dispatch',
    'phone_number' => null, 'created_by' => null]);

$keys = ['MAX_MESSAGES_PER_MINUTE', 'MAX_MESSAGES_PER_HOUR', 'MAX_PER_RECIPIENT_HOUR'];
$orig = [];
foreach ($keys as $k) {
    $orig[$k] = Settings::get($k, null);
}

$base = '62899' . random_int(1000000, 9999999);
$pA = $base . '1'; $pB = $base . '2'; $pC = $base . '3'; $pD = $base . '4';

register_shutdown_function(static function () use ($code, $orig, $pD): void {
    foreach ($orig as $k => $v) {
        Settings::set($k, $v === null ? '' : (string) $v);
    }
    Db::query('DELETE FROM message_queue WHERE device_code = ?', [$code]);
    Db::query('DELETE FROM scheduled_messages WHERE device_code = ?', [$code]);
    Db::query('DELETE FROM contacts WHERE jid = ?', [$pD . '@s.whatsapp.net']);
    Db::query('DELETE FROM devices WHERE device_code = ?', [$code]);
});

Settings::set('MAX_MESSAGES_PER_MINUTE', '2');
Settings::set('MAX_MESSAGES_PER_HOUR', '500');
Settings::set('MAX_PER_RECIPIENT_HOUR', '1');

// D sudah minta berhenti (blacklist) setelah blast dijadwalkan.
Db::query("INSERT INTO contacts (jid, phone_number, is_group, is_blacklisted, created_at, updated_at)
           VALUES (?, ?, 0, 1, NOW(), NOW())", [$pD . '@s.whatsapp.net', $pD]);

$past = date('Y-m-d H:i:s', time() - 60);
$ids  = [];
foreach ([$pA, $pB, $pD, $pC, $pA] as $i => $ph) {
    $ids[] = Db::insert('scheduled_messages', [
        'device_code' => $code, 'target_phone' => $ph, 'target_jid' => $ph . '@s.whatsapp.net',
        'text' => 'uji ' . $i, 'scheduled_at' => date('Y-m-d H:i:s', strtotime($past) + $i),
        'delay_min_sec' => 5, 'delay_max_sec' => 5, 'status' => 'pending',
        'batch_code' => 'test_disp', 'created_at' => $now,
    ]);
}
[$idA, $idB, $idD, $idC, $idA2] = $ids;
$st = static function (int $id): array {
    return Db::fetchOne('SELECT status, scheduled_at, error FROM scheduled_messages WHERE id = ?', [$id]) ?? [];
};

// --- putaran 1: kuota 2 pesan/menit per device -------------------------------
$r1 = Repo::schedules()->dispatchDue(50, $now);
T::eq('2 pesan pertama masuk antrean', 2, $r1['dispatched']);
T::eq('A masuk antrean', 'queued', $st($idA)['status'] ?? null);
T::eq('B masuk antrean', 'queued', $st($idB)['status'] ?? null);
T::eq('nomor blacklist dibatalkan, tidak dikirim', 'cancelled', $st($idD)['status'] ?? null);
T::ok('alasan blacklist tercatat', stripos((string) ($st($idD)['error'] ?? ''), 'blacklist') !== false);
T::eq('C melewati kuota menit: ditunda, BUKAN dibuang', 'pending', $st($idC)['status'] ?? null);
T::ok('C dijadwal ulang ke masa depan', strtotime((string) $st($idC)['scheduled_at']) > time());
T::ok('alasan tunda tercatat', stripos((string) ($st($idC)['error'] ?? ''), 'kuota') !== false);
T::eq('jumlah ditunda dilaporkan', 2, $r1['deferred']);
T::eq('antrean device hanya berisi 2', 2,
    (int) Db::fetchValue('SELECT COUNT(*) FROM message_queue WHERE device_code = ?', [$code]));

// --- putaran 2: kuota menit dilonggarkan, kuota per nomor tetap 1/jam -------
Settings::set('MAX_MESSAGES_PER_MINUTE', '10');
Db::query("UPDATE scheduled_messages SET scheduled_at = ? WHERE id IN (?, ?)", [$past, $idC, $idA2]);
$r2 = Repo::schedules()->dispatchDue(50, $now);
T::eq('C sekarang masuk antrean', 'queued', $st($idC)['status'] ?? null);
T::eq('A kedua ditunda: nomor yang sama sudah dikirimi dalam sejam', 'pending', $st($idA2)['status'] ?? null);
T::ok('alasan kuota per nomor', stripos((string) ($st($idA2)['error'] ?? ''), 'nomor') !== false);
T::eq('putaran 2: 1 masuk', 1, $r2['dispatched']);

exit(T::summary());
