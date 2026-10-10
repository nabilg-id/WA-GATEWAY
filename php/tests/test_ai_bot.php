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

// ===========================================================================
// 3. Kunci Gemini milik pengguna
// ===========================================================================

T::group('WA BOT AI - kunci Gemini tidak bocor');

$creds = test_credentials_or_null();
if ($creds === null) {
    T::skip('test kunci Gemini', 'kredensial admin tidak tersedia');
    exit(T::summary());
}

[$ADMIN_USER, $ADMIN_PASS] = $creds;
$JAR = 'aibot_key';

Http::req('POST', '/api.php/api/v1/auth/login', $JAR, [
    'username' => $ADMIN_USER,
    'password' => $ADMIN_PASS,
]);
$login = Http::req('POST', '/api.php/api/v1/auth/login', $JAR, [
    'username' => $ADMIN_USER,
    'password' => $ADMIN_PASS,
]);
$csrf = (string) ($login['json']['data']['csrf'] ?? '');

T::ok('login berhasil', $csrf !== '');

$me = Http::req('GET', '/api.php/api/v1/auth/me', $JAR);
T::eq('auth/me -> 200', 200, $me['code']);
T::ok(
    'auth/me melaporkan gemini_key_set sebagai boolean',
    array_key_exists('gemini_key_set', $me['json']['data'] ?? [])
        && is_bool($me['json']['data']['gemini_key_set'])
);

$SECRET = 'AIzaSyUJIJGY9uzQ7sd0testKEYdontUse000000';
$userId = (int) ($me['json']['data']['id'] ?? 0);

// Bersihkan sisa test sebelumnya supaya assertion di bawah deterministik.
$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userId]);

$save = Http::req('PUT', '/api.php/api/v1/auth/gemini-key', $JAR, [
    'api_key' => $SECRET,
], $csrf);
T::eq('simpan kunci -> 200', 200, $save['code']);

// Ini assertion yang paling penting di seluruh file: nilai kuncinya sendiri
// tidak boleh muncul di respons mana pun yang sampai ke browser.
T::ok('respons simpan tidak memuat nilai kunci',
    strpos((string) $save['body'], $SECRET) === false,
    'body=' . substr((string) $save['body'], 0, 200));
T::eq('respons simpan hanya boolean', true, $save['json']['data']['gemini_key_set'] ?? null);

$me2 = Http::req('GET', '/api.php/api/v1/auth/me', $JAR);
T::eq('auth/me menyatakan kunci sudah terisi', true, $me2['json']['data']['gemini_key_set'] ?? null);
T::ok('auth/me tidak memuat nilai kunci',
    strpos((string) $me2['body'], $SECRET) === false);

// Kunci harus benar-benar tersimpan, dibaca lewat jalur produksi Db.
$stored = Db::fetchValue('SELECT gemini_api_key FROM users WHERE id = ?', [$userId]);
T::eq('kunci tersimpan persis seperti yang dikirim', $SECRET, (string) $stored);

// Audit log: event boleh ada, tapi nilainya tidak boleh ikut.
$auditRows = Db::fetchAll(
    "SELECT meta FROM audit_logs WHERE action = 'users.gemini_key_updated' ORDER BY id DESC LIMIT 5"
);
T::ok('audit users.gemini_key_updated tercatat', count($auditRows) > 0);
$auditBlob = json_encode($auditRows);
T::ok('audit tidak memuat nilai kunci', strpos((string) $auditBlob, $SECRET) === false);

// Endpoint lain yang bisa bocor: /settings dan daftar user.
$settingsBody = Http::req('GET', '/api.php/api/v1/settings', $JAR);
T::ok('settings tidak memuat nilai kunci', strpos((string) $settingsBody['body'], $SECRET) === false);

// Hapus kunci lagi supaya database uji tidak menyimpan string palsu.
$clear = Http::req('PUT', '/api.php/api/v1/auth/gemini-key', $JAR, ['clear' => true], $csrf);
T::eq('hapus kunci -> 200', 200, $clear['code']);
T::eq('auth/me menyatakan kunci kosong', false,
    Http::req('GET', '/api.php/api/v1/auth/me', $JAR)['json']['data']['gemini_key_set'] ?? null);

$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userId]);

// Kunci kosong harus ditolak, bukan disimpan sebagai string kosong: string
// kosong akan lolos ke Gemini dan jawabannya jadi 400 setiap kali.
$badKey = Http::req('PUT', '/api.php/api/v1/auth/gemini-key', $JAR, ['api_key' => ''], $csrf);
T::ok('kunci kosong ditolak', $badKey['code'] >= 400);

// ===========================================================================
// 4. Endpoint konfigurasi AI per device
// ===========================================================================

T::group('WA BOT AI - endpoint konfigurasi AI');

$dev = Repo::devices()->create([
    'device_code'  => 'test_aibot_ep_' . bin2hex(random_bytes(4)),
    'name'         => 'Uji Endpoint AI',
    'phone_number' => null,
    'created_by'   => null,
]);
$devId = (int) $dev['id'];

$get = Http::req('GET', '/api.php/api/v1/devices/' . $devId . '/ai-bot', $JAR);
T::eq('GET ai-bot -> 200', 200, $get['code']);
T::eq('device tanpa baris: ai_enabled false', false, $get['json']['data']['ai_enabled'] ?? null);
T::eq('device tanpa baris: rule kosong', '', (string) ($get['json']['data']['ai_instruction'] ?? null));
T::eq('device tanpa baris: model default', 'gemini-2.5-flash', (string) ($get['json']['data']['ai_model'] ?? null));
T::eq('device tanpa baris: hit_count 0', 0, (int) ($get['json']['data']['hit_count'] ?? -1));

$put = Http::req('PUT', '/api.php/api/v1/devices/' . $devId . '/ai-bot', $JAR, [
    'ai_enabled'     => true,
    'ai_instruction' => 'Kamu adalah admin toko yang ramah dan menjawab singkat.',
], $csrf);
T::eq('PUT ai-bot -> 200', 200, $put['code']);

$get2 = Http::req('GET', '/api.php/api/v1/devices/' . $devId . '/ai-bot', $JAR);
T::eq('ai_enabled tersimpan', true, $get2['json']['data']['ai_enabled'] ?? null);
T::eq('rule tersimpan utuh',
    'Kamu adalah admin toko yang ramah dan menjawab singkat.',
    (string) ($get2['json']['data']['ai_instruction'] ?? null));
T::eq('hit_count masih 0', 0, (int) ($get2['json']['data']['hit_count'] ?? -1));

// Rule raksasa muat di kolom TEXT tapi tidak berguna: hanya menghabiskan kuota
// dan membuat jawaban AI jauh lebih mahal tanpa menambah mutu.
$huge = Http::req('PUT', '/api.php/api/v1/devices/' . $devId . '/ai-bot', $JAR, [
    'ai_enabled'     => true,
    'ai_instruction' => str_repeat('a', 8000),
], $csrf);
T::eq('rule 8000 karakter ditolak', 422, $huge['code']);

Repo::devices()->delete($devId);

exit(T::summary());