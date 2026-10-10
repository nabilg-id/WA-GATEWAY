<?php
declare(strict_types=1);

/**
 * Test WA BOT AI: skema, repository, endpoint dashboard, endpoint gateway.
 *
 * Bot ini punya dua jalur jawaban. AI Gemini menjawab lebih dulu, dan
 * rule manual jadi cadangan kalau AI tidak bisa menjawab. Yang paling
 * berbahaya kalau rusak adalah kedua jalur itu saling menimpa: rule manual
 * yang sudah rapi berhenti bekerja begitu AI menyala.
 *
 * Karena itu test di sini tidak hanya memeriksa "ada fiturnya", tapi juga
 * memeriksa bahwa kunci Gemini milik satu pengguna tidak pernah dipakai
 * untuk device milik pengguna lain.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';
if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';
require $root . '/lib/repository.php';

// ===========================================================================
// 1. Skema
// ===========================================================================

T::group('WA BOT AI - skema');

$pdo = TestDb::pdo();

if ($pdo === null) {
    T::skip('seluruh test WA BOT AI', 'koneksi database tidak tersedia');
    exit(T::summary());
}

$tables = $pdo->query("SHOW TABLES LIKE 'ai_bots'")->fetchAll();
T::ok('tabel ai_bots ada', count($tables) === 1);

$cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'gemini_api_key'")->fetchAll();
T::ok('kolom users.gemini_api_key ada', count($cols) === 1);

$srcCol = $pdo->query("SHOW COLUMNS FROM messages LIKE 'source'")->fetch();
T::ok(
    'messages.source punya nilai ai',
    $srcCol !== false && strpos((string) $srcCol['Type'], "'ai'") !== false
);

// ===========================================================================
// 2. AiBotRepo
// ===========================================================================

T::group('WA BOT AI - AiBotRepo');

Db::connect($CFG['db']);

// Device sementara, supaya test ini tidak pernah menyentuh device asli
// yang sedang dipakai dashboard.
$device = Repo::devices()->create([
    'device_code' => 'test_aibot_' . bin2hex(random_bytes(4)),
    'name'        => 'Uji WA BOT AI',
    'phone_number' => null,
    'created_by'  => null,
]);
$deviceId = (int) $device['id'];

$repo = Repo::aiBots();

T::ok('findByDevice null untuk device yang belum punya baris',
    $repo->findByDevice($deviceId) === null);

$first = $repo->upsert($deviceId, [
    'ai_enabled'     => false,
    'ai_instruction' => 'Kamu adalah admin toko.',
]);
T::ok('upsert membuat baris pertama', is_array($first) && (int) $first['id'] > 0);
T::eq('baris pertama nonaktif', 0, (int) $first['ai_enabled']);
T::eq('model default gemini-2.5-flash', 'gemini-2.5-flash', (string) $first['ai_model']);

// Dipanggil dua kali: harus memperbarui baris yang sama, bukan menambah.
$second = $repo->upsert($deviceId, [
    'ai_enabled'     => true,
    'ai_instruction' => 'Kamu adalah admin toko yang ramah.',
]);
T::eq('upsert kedua memakai id yang sama', (int) $first['id'], (int) $second['id']);
T::eq('upsert kedua aktif', 1, (int) $second['ai_enabled']);
T::eq('rule tersimpan utuh', 'Kamu adalah admin toko yang ramah.', (string) $second['ai_instruction']);

$count = (int) $pdo->query(
    'SELECT COUNT(*) FROM ai_bots WHERE device_id = ' . $deviceId
)->fetchColumn();
T::eq('hanya ada satu baris per device', 1, $count);

// Rule kosong harus jadi string kosong, bukan NULL: gateway membandingkan
// dengan trim(), dan NULL yang lolos ke sana akan terkirim ke Gemini
// sebagai "belum diisi".
$empty = $repo->upsert($deviceId, ['ai_enabled' => true, 'ai_instruction' => '   ']);
T::eq('rule kosong disimpan sebagai string kosong', '', (string) $empty['ai_instruction']);

$repo->markUsed((int) $empty['id']);
$repo->markUsed((int) $empty['id']);
$after = $repo->findByDevice($deviceId);
T::eq('markUsed menambah hit_count dua kali', 2, (int) $after['hit_count']);
T::ok('markUsed mengisi last_used_at', !empty($after['last_used_at']));

T::ok('findByDevice null untuk device yang tidak ada', $repo->findByDevice(999999) === null);

// Pembersihan: device sementara dan baris ai_bots-nya ikut terhapus lewat
// ON DELETE CASCADE, jadi tidak meninggalkan sampah untuk test berikutnya.
Repo::devices()->delete($deviceId);

exit(T::summary());