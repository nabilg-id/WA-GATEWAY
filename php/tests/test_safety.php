<?php
declare(strict_types=1);

/**
 * Test keamanan & endpoint destruktif.
 *
 * Fokusnya: hal-hal yang bisa menghapus data atau membuka endpoint tanpa
 * auth yang benar. Test di sini sengaja memakai data asli di DB - jadi
 * setiap test WAJIB mengembalikan kondisi DB seperti semula, dan tidak
 * boleh mengirim request yang bisa menghapus seluruh tabel.
 *
 * Jalankan: php tests/test_safety.php
 */

require __DIR__ . '/harness.php';

$creds = test_credentials_or_null();

if (!TestDb::available()) {
    T::group('Keamanan');
    T::skip('seluruh test keamanan', 'koneksi MySQL gagal');
    exit(T::summary());
}

if ($creds === null) {
    T::group('Keamanan');
    T::skip('seluruh test keamanan', 'kredensial admin tidak tersedia');
    exit(T::summary());
}
[$ADMIN_USER, $ADMIN_PASS] = $creds;

$cfg = require dirname(__DIR__) . '/config.php';
$jar = 'safety';
$pdo = TestDb::pdo();

Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $ADMIN_USER,
    'password' => $ADMIN_PASS,
]);
$login = Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $ADMIN_USER,
    'password' => $ADMIN_PASS,
]);
$csrf = $login['json']['data']['csrf'] ?? '';

// ===========================================================================
T::group('cron_token - tidak boleh dibiarkan sebagai placeholder');

// Token cron pernah bernilai 'GANTI-DENGAN-TOKEN-RANDOM-SOBEL'. Kalau
// begitu, /cron/retention terbuka ke siapa pun yang bisa baca source -
// dan cron bisa menghapus seluruh riwayat.
$placeholder = 'GANTI-DENGAN-TOKEN-RANDOM-SOBEL';
$tok = (string) ($cfg['cron_token'] ?? '');
T::ok('cron_token bukan placeholder', $tok !== $placeholder, 'nilai=' . $tok);
T::ok('cron_token cukup panjang (>=32)', strlen($tok) >= 32, 'panjang=' . strlen($tok));

// Token placeholder harus DITOLAK, tidak diterima.
$r = Http::req('POST', '/api.php/api/v1/cron/retention', $jar, ['days' => 30], null, ['X-Cron-Token' => $placeholder]);
T::ok('token placeholder ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Tanpa token juga ditolak.
$r = Http::req('POST', '/api.php/api/v1/cron/retention', $jar, ['days' => 30]);
T::ok('tanpa token ditolak', $r['code'] >= 400, 'code=' . $r['code']);

// Token placeholder tidak boleh bisa menghapus pesan.
$before = (int) $pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn();
$r = Http::req('POST', '/api.php/api/v1/cron/retention', $jar, ['days' => 30], null, ['X-Cron-Token' => $placeholder]);
$after = (int) $pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn();
T::eq('cron dengan placeholder tidak menghapus pesan', $before, $after);

// Token yang benar (dari config) harus diterima. RETENTION_DAYS = 0 jadi
// tidak ada yang dihapus.
$r = Http::req('POST', '/api.php/api/v1/cron/retention', $jar, ['days' => 0], null, ['X-Cron-Token' => $tok]);
T::eq('cron dengan token benar diterima', 200, $r['code']);

// ===========================================================================
T::group('Hapus riwayat - HARUS ada filter');

// bulkDelete() dulu menyusun 'WHERE 1=1' lalu DELETE. Filter kosong berarti
// DELETE FROM messages WHERE 1=1 - menghapus SELURUH tabel riwayat.
//
// Test ini menyisipkan pesan uji, lalu mencoba hapus tanpa filter, lalu
// memastikan pesan uji itu MASIH ADA. Kalau hilang, endpointnya berbahaya.
$marker = 'ZZ_TEST_MARKER_' . bin2hex(random_bytes(4));
$pdo->prepare(
    'INSERT INTO messages (device_id, direction, sender_jid, chat_jid, text, message_type, status, source, created_at)
     SELECT id, ?, ?, ?, ?, ?, ?, ?, NOW() FROM devices WHERE deleted_at IS NULL ORDER BY id LIMIT 1'
)->execute([
    'out', '6289999999999@s.whatsapp.net', '6289999999999@s.whatsapp.net',
    $marker, 'text', 'sent', 'manual',
]);
$testMsgId = (int) $pdo->lastInsertId();
T::ok('pesan uji dibuat', $testMsgId > 0, 'id=' . $testMsgId);

$markerCount = static function () use ($pdo, $marker): int {
    $s = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE text = ?');
    $s->execute([$marker]);
    return (int) $s->fetchColumn();
};

// 1. POST tanpa filter sama sekali - harus DITOLAK, tidak boleh menghapus.
$r = Http::req('POST', '/api.php/api/v1/messages/bulk', $jar, []);
T::ok('hapus tanpa filter ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::eq('pesan uji masih ada setelah hapus tanpa filter', 1, $markerCount());

// 2. Filter yang tidak masuk akal (device_id 0) harus ditolak, bukan
//    berarti "hapus semua".
$r = Http::req('POST', '/api.php/api/v1/messages/bulk', $jar, ['device_id' => 0]);
T::ok('device_id=0 ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::eq('pesan uji masih ada setelah device_id=0', 1, $markerCount());

// 3. Tanggal yang tidak valid harus ditolak.
$r = Http::req('POST', '/api.php/api/v1/messages/bulk', $jar, ['date_from' => 'bukan-tanggal']);
T::ok('tanggal ngawur ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::eq('pesan uji masih ada setelah tanggal ngawur', 1, $markerCount());

// 4. Tanggal format benar tapi tidak ada di kalender harus ditolak.
$r = Http::req('POST', '/api.php/api/v1/messages/bulk', $jar, ['date_to' => '2026-02-31']);
T::ok('tanggal tidak ada di kalender ditolak', $r['code'] >= 400, 'code=' . $r['code']);
T::eq('pesan uji masih ada setelah tanggal ngawur kalender', 1, $markerCount());

// 5. Filter yang sah harus BEKERJA - ini kontrak normalnya.
$r = Http::req('POST', '/api.php/api/v1/messages/bulk', $jar, ['device_id' => -999999]);
T::ok('filter device_id sah tidak error', $r['code'] < 500, 'code=' . $r['code']);
T::eq('pesan uji tidak ikut terhapus oleh filter device_id lain', 1, $markerCount());

// Bersihkan pesan uji.
$pdo->prepare('DELETE FROM messages WHERE id = ?')->execute([$testMsgId]);
T::eq('pesan uji dibersihkan', 0, $markerCount());

// ===========================================================================
T::group('Hapus riwayat - method harus sama dengan frontend');

// js/core/api.js memanggil Api.post('/messages/bulk'). Kalau backend daftar
// delete, tombol Hapus di halaman Riwayat selalu gagal dengan 405.
$r = Http::req('POST', '/api.php/api/v1/messages/bulk', $jar, ['device_id' => -999999]);
T::ok('POST (method frontend) tidak 405', $r['code'] !== 405, 'code=' . $r['code']);

// Dan DELETE harus ditolak supaya ada SATU method yang benar, bukan dua.
$r = Http::req('DELETE', '/api.php/api/v1/messages/bulk', $jar, null, $csrf);
T::eq('DELETE ditolak (hanya POST yang didukung)', 405, $r['code']);

// ===========================================================================
T::group('Endpoint lain - tidak boleh bisa dihapus tanpa batas');

// Guard umum: setiap endpoint hapus harus punya minimal satu filter.
// Di sini cukup dicek yang paling berbahaya: retensi cron.
$totalBefore = (int) $pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn();
$r = Http::req('POST', '/api.php/api/v1/cron/retention', $jar, ['days' => 0], null, ['X-Cron-Token' => 'token-ngawu']);
$totalAfter = (int) $pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn();
T::eq('cron dengan token ngawu tidak menghapus apa pun', $totalBefore, $totalAfter);

// ===========================================================================
exit(T::summary());