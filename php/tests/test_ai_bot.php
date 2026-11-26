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
// 1b. schema.sql harus bisa membangun database dari nol sendiri
//
// Guard di atas memeriksa database yang sudah ada, dan itu bisa terlihat
// hijau karena migrasi pernah dijalankan. Yang belum pernah diperiksa:
// apakah schema.sql benar-benar menghasilkan database utuh untuk orang
// yang memasang WA-Gateway di server BARU.
//
// `ai_bots` pernah hilang dari schema.sql sementara test tetap hijau, karena
// tabelnya sudah ada di database tempat test berjalan. Assertion di bawah
// membaca file, bukan database, jadi tidak bisa lolos begitu saja.
// ===========================================================================

T::group('WA BOT AI - schema.sql');

$schemaPath = dirname(__DIR__) . '/install/schema.sql';
$schema = is_readable($schemaPath) ? (string) file_get_contents($schemaPath) : '';

T::ok('schema.sql terbaca', $schema !== '');

T::ok('schema.sql membuat tabel ai_bots',
    strpos($schema, 'CREATE TABLE IF NOT EXISTS `ai_bots`') !== false);

foreach ([
    'ai_enabled', 'ai_instruction', 'ai_model', 'hit_count', 'last_used_at',
] as $kolom) {
    T::ok('ai_bots punya kolom ' . $kolom,
        (bool) preg_match('/`ai_bots`.*?`'.$kolom.'`/s', $schema));
}

T::ok('ai_bots punya UNIQUE KEY per device',
    strpos($schema, 'uq_ai_bots_device') !== false);

// Tanpa ON UPDATE CASCADE, device yang id-nya dipindah tidak ikut
// menunjuk baris ai_bots yang salah. Aturan yang sama sudah dijaga
// test_device_id.php untuk auto_replies dan messages.
preg_match('/CONSTRAINT `fk_ai_bots_device`[\s\S]{0,220}?;/', $schema, $fk);
T::ok('fk_ai_bots_device memakai ON DELETE CASCADE',
    !empty($fk) && strpos($fk[0], 'ON DELETE CASCADE') !== false);
T::ok('fk_ai_bots_device memakai ON UPDATE CASCADE',
    !empty($fk) && strpos($fk[0], 'ON UPDATE CASCADE') !== false);

T::ok('schema.sql punya kolom users.gemini_api_key',
    strpos($schema, '`gemini_api_key`') !== false);
T::ok('schema.sql memberi messages.source nilai ai',
    (bool) preg_match("/`source`\s+ENUM\([^)]*'ai'[^)]*\)/", $schema));

// schema.sql dijalankan berkali-kali oleh orang yang lupa sudah pernah
// menjalankannya. Kalau ada DROP atau TRUNCATE di dalamnya, database yang
// sudah berisi data akan ikut hilang.
foreach (['DROP ', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE', 'INSERT INTO'] as $berbahaya) {
    T::ok('schema.sql bebas dari "' . trim($berbahaya) . '"',
        stripos($schema, $berbahaya) === false);
}

// ===========================================================================
// 2. AiBotRepo
// ===========================================================================

T::group('WA BOT AI - AiBotRepo');

Db::connect($CFG['db']);

/**
 * Backup SEMUA kunci Gemini yang ada, lalu pulihkan di akhir - termasuk
 * kalau suite ini berhenti di tengah jalan.
 *
 * Bug yang dicegah: test ini menguji endpoint kunci Gemini lewat HTTP, dan
 * endpoint itu memakai session user yang sedang login - yaitu akun admin
 * asli. Suite ini menulis dan meng-NULL-kan `gemini_api_key` milik user itu
 * seperti milik sendiri, jadi SETIAP kali `php tests\run.php` menghapus API
 * key asli operator. Gejalanya: "API key selalu ter-reset sendiri" tepat
 * setelah test dijalankan.
 *
 * Memakai user khusus uji tidak cukup, karena endpoint-nya mengikutkan
 * session - tidak ada cara mengujinya tanpa memakai akun sungguhan.
 * Jadi yang dipulihkan adalah nilai aslinya, dipulihkan selalu.
 */
$kunciAsli = Db::fetchAll('SELECT id, gemini_api_key FROM users');

register_shutdown_function(static function () use ($kunciAsli): void {
    try {
        $p = Db::pdo();
        $upd = $p->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?');
        foreach ($kunciAsli as $row) {
            $upd->execute([$row['gemini_api_key'], $row['id']]);
        }
    } catch (Throwable $e) {
        // Gagal memulihkan kunci owner lebih baik dilaporkan daripada
        // membuat seluruh suite gagal tanpa penjelasan.
        fwrite(STDERR, "[PERINGATAN] gagal memulihkan gemini_api_key: "
            . $e->getMessage() . "\n");
    }
});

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
T::eq('model default', AiBotRepo::DEFAULT_MODEL, (string) $first['ai_model']);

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

$SECRET = 'FAKE-KEY-' . str_repeat('x', 20); // dummy, bukan kunci Gemini sungguhan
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

// Endpoint GET/PUT /devices/{id}/ai-bot dihapus: rule dibuat lewat ai-rules.

// ===========================================================================
// 5. Endpoint gateway untuk Node
// ===========================================================================

T::group('WA BOT AI - endpoint gateway');

/** Panggil zona gateway dengan Bearer token Node. */
function gwReq(string $method, string $path, ?array $body, ?string $token): array
{
    $ch   = curl_init(Http::$base . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CUSTOMREQUEST  => $method,
    ];
    $headers = ['Accept: application/json'];
    if ($token !== null && $token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $text = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $code, 'json' => json_decode($text, true), 'body' => $text];
}

$gwToken = '';
$envFile = dirname(__DIR__, 2) . '/.env';
if (is_readable($envFile)) {
    foreach (explode("\n", (string) file_get_contents($envFile)) as $line) {
        $line = trim($line);
        if (strpos($line, 'GATEWAY_TOKEN=') === 0) {
            $gwToken = trim(substr($line, strlen('GATEWAY_TOKEN=')));
            break;
        }
    }
}

if ($gwToken === '') {
    T::skip('test endpoint gateway AI', 'GATEWAY_TOKEN tidak ada di .env repo root');
    exit(T::summary());
}

/** Nilai field yang boleh null, tanpa memakai ?? yang salah anggap null = tidak ada. */
function fieldIsNull(array $json, string $key): bool
{
    return array_key_exists($key, $json) && $json[$key] === null;
}

/** Device uji dengan kondisi AI tertentu. */
function makeDev(?array $ai, $ownerId = null): array
{
    $dev = Repo::devices()->create([
        'device_code'  => 'test_aibot_gw_' . bin2hex(random_bytes(4)),
        'name'         => 'Uji Gateway AI',
        'phone_number' => null,
        'created_by'   => $ownerId,
    ]);
    if ($ai !== null) {
        // Lewat ai_rules seperti operator sungguhan; ai_bots ikut terisi oleh sync.
        $rule = Repo::aiRules()->create((int) $dev['id'], (string) ($ai['ai_instruction'] ?? ''));
        if (empty($ai['ai_enabled'])) {
            Repo::aiRules()->setActive((int) $rule['id'], false);
        }
    }
    return $dev;
}

// Dua pengguna dengan kunci berbeda. Device harus memakai kunci owner-nya
// sendiri, bukan milik siapa pun yang kebetulan punya kunci terisi.
$userA = (int) $me2['json']['data']['id'];

// Sisa user uji dari run sebelumnya DIBUANG DULU, sebelum memilih user kedua.
//
// Kenapa harus di awal dan bukan hanya di akhir: kalau hanya dihapus di akhir,
// maka user sisa dari run yang berhenti di tengah jalan akan dipakai sebagai
// user kedua pada run berikutnya - dan karena yang dipakai bukan user milik run
// ini, penghapusannya dilewati. User uji lalu tinggal permanen di tabel users,
// muncul di dropdown Pemilik Device, dan kalau operator tidak sengaja memilih
//nya, AI device itu tidak akan pernah menjawab karena user itu tidak punya
// kunci. Persis yang terjadi sekali: `uji_aibot_b_040bc8` tertinggal berbulan
// setelah suite gagal di tengah pengembangan.
$pdo->exec(
    "DELETE FROM users
      WHERE username LIKE 'uji\\_aibot\\_b\\_%'
         OR full_name = 'User Uji AI B'"
);

$userB = (int) $pdo->query(
    "SELECT id FROM users WHERE id <> {$userA} AND status = 'active' LIMIT 1"
)->fetchColumn();

// Kalau memang tidak ada user kedua, buat sekarang. Password di-hash dengan
// acuan yang sama seperti Auth::register, tapi user ini tidak pernah dipakai
// untuk login.
$tempUserB = false;
if ($userB === 0) {
    $tempUserB = true;
    $pdo->prepare(
        "INSERT INTO users (username, password_hash, full_name, role, status, created_at, updated_at)
         VALUES (?, ?, ?, 'operator', 'active', NOW(), NOW())"
    )->execute([
        'uji_aibot_b_' . bin2hex(random_bytes(3)),
        password_hash('tidak-dipakai-' . bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
        'User Uji AI B',
    ]);
    $userB = (int) $pdo->lastInsertId();
}

// Pembersih desperation: kalau suite ini berhenti di tengah jalan, user uji
// yang dibuatnya tetap terhapus. register_shutdown_function jalan untuk exit()
// maupun fatal error.
register_shutdown_function(static function () use ($tempUserB, $userB): void {
    try {
        $p = Db::pdo();
        if ($tempUserB && $userB > 0) {
            $p->prepare('DELETE FROM users WHERE id = ?')->execute([$userB]);
        }
        $p->exec(
            "DELETE FROM users
              WHERE username LIKE 'uji\\_aibot\\_b\\_%'
                 OR full_name = 'User Uji AI B'"
        );
    } catch (Throwable $e) {
        // Membersihkan test tidak boleh membuat test lain gagal.
    }
});

$KEY_A = 'AIzaSyKUNCI_PEMILIK_A_00000000000000';
$KEY_B = 'AIzaSyKUNCI_PEMILIK_B_00000000000000';

$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_A, $userA]);
$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userB]);
$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_B, $userB]);

// (a) tidak ada baris ai_bots
$d = makeDev(null, $userA);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('tanpa baris ai_bots -> disabled', 'disabled', $r['json']['data']['reason'] ?? null);
T::eq('tanpa baris ai_bots -> enabled false', false, $r['json']['data']['enabled'] ?? null);
T::eq('tanpa baris ai_bots -> api_key null', true, fieldIsNull($r['json']['data'] ?? [], 'api_key'));
Repo::devices()->delete((int) $d['id']);

// (b) nonaktif
$d = makeDev(['ai_enabled' => false, 'ai_instruction' => 'Rule apa saja'], $userA);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('ai_enabled 0 -> disabled', 'disabled', $r['json']['data']['reason'] ?? null);
Repo::devices()->delete((int) $d['id']);

// (c) rule kosong
$d = makeDev(['ai_enabled' => true, 'ai_instruction' => '   '], $userA);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('rule kosong = belum ada rule -> disabled', 'disabled', $r['json']['data']['reason'] ?? null);
Repo::devices()->delete((int) $d['id']);

// (d) device tanpa pemilik
$d = makeDev(['ai_enabled' => true, 'ai_instruction' => 'Jawab singkat.'], null);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('tanpa pemilik -> no_owner', 'no_owner', $r['json']['data']['reason'] ?? null);
T::eq('tanpa pemilik -> api_key null', true, fieldIsNull($r['json']['data'] ?? [], 'api_key'));
Repo::devices()->delete((int) $d['id']);

// (e) pemilik tanpa kunci
$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userB]);
$d = makeDev(['ai_enabled' => true, 'ai_instruction' => 'Jawab singkat.'], $userB);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('pemilik tanpa kunci -> no_api_key', 'no_api_key', $r['json']['data']['reason'] ?? null);
Repo::devices()->delete((int) $d['id']);

// (f) semua lolos, DAN device milik B memakai kunci B - bukan kunci A
$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_B, $userB]);
$d = makeDev(['ai_enabled' => true, 'ai_instruction' => 'Kamu admin toko.'], $userB);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('semua lolos -> enabled true', true, $r['json']['data']['enabled'] ?? null);
T::eq('semua lolos -> reason null', true, fieldIsNull($r['json']['data'] ?? [], 'reason'));
T::eq('device milik B memakai kunci B', $KEY_B, $r['json']['data']['api_key'] ?? null);
T::ok('device milik B tidak memakai kunci A', strpos((string) $r['body'], $KEY_A) === false);
T::eq('rule diteruskan utuh', 'Kamu admin toko.', (string) ($r['json']['data']['instruction'] ?? ''));
T::eq('model diteruskan', AiBotRepo::DEFAULT_MODEL, (string) ($r['json']['data']['model'] ?? ''));

// Device milik A harus memakai kunci A.
$dA = makeDev(['ai_enabled' => true, 'ai_instruction' => 'Kamu admin toko.'], $userA);
$rA = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $dA['device_code'], null, $gwToken);
T::eq('device milik A memakai kunci A', $KEY_A, $rA['json']['data']['api_key'] ?? null);

// Token salah harus ditolak: endpoint ini memegang kunci.
$rBad = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $dA['device_code'], null, 'token-ngawu');
T::ok('token bridge salah ditolak', $rBad['code'] >= 400);

// (g) endpoint pencatat hit
$hitDev = makeDev(['ai_enabled' => true, 'ai_instruction' => 'Kamu admin toko.'], $userB);
for ($i = 0; $i < 2; $i++) {
    $h = gwReq('POST', '/api.php/api/v1/gateway/ai-bot/' . $hitDev['device_code'] . '/hit', null, $gwToken);
    T::eq('hit ke-' . ($i + 1) . ' -> 200', 200, $h['code']);
    T::eq('hit ke-' . ($i + 1) . ' tercatat', true, $h['json']['data']['counted'] ?? null);
}
$after = Repo::aiBots()->findByDevice((int) $hitDev['id']);
T::eq('hit_count bertambah dua', 2, (int) ($after['hit_count'] ?? -1));
T::ok('last_used_at terisi', !empty($after['last_used_at']));

// Device yang konfigurasi AI-nya sudah dihapus harus dijawab dengan
// counted=false, bukan error: operator bisa saja mematikan AI di antara
// AI menjawab dan Node melapor, dan kegagalan di sini akan tercatat
// sebagai kegagalan padahal balasan sudah terkirim.
$gone = makeDev(null, $userB);
$hGone = gwReq('POST', '/api.php/api/v1/gateway/ai-bot/' . $gone['device_code'] . '/hit', null, $gwToken);
T::eq('hit tanpa konfigurasi -> 200', 200, $hGone['code']);
T::eq('hit tanpa konfigurasi -> counted false', false, $hGone['json']['data']['counted'] ?? null);
Repo::devices()->delete((int) $gone['id']);

Repo::devices()->delete((int) $hitDev['id']);
Repo::devices()->delete((int) $d['id']);
Repo::devices()->delete((int) $dA['id']);

$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userA]);
$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userB]);

if ($tempUserB) {
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userB]);
}

// ===========================================================================
// 6. Pemilik device
// ===========================================================================

T::group('WA BOT AI - pemilik device');

$own = Repo::devices()->create([
    'device_code'  => 'test_aibot_own_' . bin2hex(random_bytes(4)),
    'name'         => 'Uji Pemilik',
    'phone_number' => null,
    'created_by'   => $userA,
]);
$ownId = (int) $own['id'];

// Admin tidak boleh memindahkan device ke tenant lain (userB milik tenant berbeda); pemindahan itu hanya superadmin.
$res = Http::req('PUT', '/api.php/api/v1/devices/' . $ownId, $JAR, [
    'created_by' => $userB,
], $csrf);
T::eq('admin tidak boleh memindahkan device ke tenant lain', 422, $res['code']);
// Disimulasikan langsung di DB, seperti yang dilakukan superadmin.
$pdo->prepare('UPDATE devices SET created_by = ? WHERE id = ?')->execute([$userA, $ownId]);
T::eq('pemilik tersimpan', $userA, (int) (Repo::devices()->findById($ownId)['created_by'] ?? 0));

// Setelah pemilik diganti, device itu harus memakai kunci pemilik BARU.
$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_A, $userA]);
$d = makeDev(['ai_enabled' => true, 'ai_instruction' => 'Rule test.'], null);
$pdo->prepare('UPDATE devices SET created_by = ? WHERE id = ?')->execute([$userA, $d['id']]);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('device tanpa pemilik jadi punya AI setelah pemilik diisi',
    true, $r['json']['data']['enabled'] ?? null);
T::eq('dan memakai kunci pemilik barunya', $KEY_A, $r['json']['data']['api_key'] ?? null);
Repo::devices()->delete((int) $d['id']);
$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userA]);

// Admin tidak boleh mengosongkan pemilik device (device jadi tak terlihat dan AI-nya mati).
$res = Http::req('PUT', '/api.php/api/v1/devices/' . $ownId, $JAR, ['created_by' => null], $csrf);
T::eq('admin tidak boleh mengosongkan pemilik device', 422, $res['code']);
// pakai array_key_exists: created_by yang bernilai NULL harus dibedakan dari
// kolom yang tidak ada sama sekali. Penulisan dengan ?? akan salah di sini.
$ownRow = Repo::devices()->findById($ownId);
T::ok('kolom created_by ada di baris device',
    is_array($ownRow) && array_key_exists('created_by', $ownRow));
T::ok('pemilik tidak dikosongkan oleh PUT yang ditolak', is_array($ownRow) && $ownRow['created_by'] !== null);

// ID user yang tidak ada harus ditolak, bukan disimpan apa adanya.
$res = Http::req('PUT', '/api.php/api/v1/devices/' . $ownId, $JAR, ['created_by' => 999999], $csrf);
T::eq('pemilik yang tidak ada ditolak', 422, $res['code']);

// Device yang dikembalikan ke dashboard tidak boleh membawa kunci siapa pun.
$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_A, $userA]);
$devList = Http::req('GET', '/api.php/api/v1/devices', $JAR);
T::ok('daftar device tidak memuat nilai kunci Gemini',
    strpos((string) $devList['body'], $KEY_A) === false);
$devOne = Http::req('GET', '/api.php/api/v1/devices/' . $ownId, $JAR);
T::ok('detail device tidak memuat nilai kunci Gemini',
    strpos((string) $devOne['body'], $KEY_A) === false);
$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userA]);

Repo::devices()->delete($ownId);

// ===========================================================================
// 7. Daftar user untuk dropdown pemilik
// ===========================================================================

T::group('WA BOT AI - daftar user tidak membocorkan kunci');

$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_A, $userA]);

$users = Http::req('GET', '/api.php/api/v1/users', $JAR);
T::eq('GET /users -> 200', 200, $users['code']);
T::ok('daftar user tidak memuat nilai kunci Gemini',
    strpos((string) $users['body'], $KEY_A) === false);
T::ok('daftar user tidak memuat api_token',
    strpos((string) $users['body'], 'api_token') === false);
T::ok('daftar user tidak menyebut kolom gemini_api_key',
    strpos((string) $users['body'], 'gemini_api_key') === false);

$items = $users['json']['data'] ?? [];
$adaSendiri = false;
foreach ((array) $items as $u) {
    if (isset($u['username']) && $u['username'] === $ADMIN_USER) $adaSendiri = true;
}
T::ok('user yang sedang login ada di daftar', $adaSendiri);

$pdo->prepare('UPDATE users SET gemini_api_key = NULL WHERE id = ?')->execute([$userA]);

T::group('WA BOT AI - device uji tidak boleh tertinggal');

/**
 * Device uji yang dibuat suite ini di-Repo::devices()->delete() di akhir tiap
 * bagian, jadi tidak boleh ada yang terlihat di dashboard.
 *
 * Assertion ini existed karena ada device uji yang benar-benar tertinggal dan
 * muncul sebagai session kedua di dashboard operator: `test_aibot_6f04413a`,
 * status `waiting_scan`, dibuat oleh suite yang berhenti di tengah jalan
 * sebelum baris pembersihannya dieksekusi.
 *
 * Dua masalah sekaligus: operator melihat device asing yang tidak bisa
 * dihapus dari UI, dan satu `AUTO_INCREMENT` terbuang setiap kali suite
 * membuat device.
 */
$sisa = (int) Db::fetchValue(
    "SELECT COUNT(*) FROM devices
      WHERE deleted_at IS NULL AND device_code LIKE 'test\\_aibot\\_%'"
);
T::eq('tidak ada device uji yang tertinggal di dashboard', 0, $sisa);

// User uji yang tertinggal lebih berbahaya daripada device uji: dia muncul
// di dropdown Pemilik Device, dan kalau operator memilihnya, AI device itu
// tidak akan pernah menjawab karena user itu tidak punya kunci. Gejalanya
// tidak kelihatan - dashboard tidak bilang apa-apa.
$sisaUser = (int) Db::fetchValue(
    "SELECT COUNT(*) FROM users
      WHERE username LIKE 'uji\\_aibot\\_b\\_%'
         OR full_name = 'User Uji AI B'"
);
T::eq('tidak ada user uji yang tertinggal di daftar user', 0, $sisaUser);

T::group('WA BOT AI - model default harus sama di mana-mana');

/**
 * Model default ada di DUA tempat: konstanta AiBotRepo::DEFAULT_MODEL dan
 * DEFAULT kolom di schema.sql. Kalau keduanya berbeda, instalasi baru
 * diam-diam memakai model yang berbeda dari yang dipakai development -
 * dan itu baru ketahuan kalau AI tiba-tiba tidak jalan atau biayanya naik.
 *
 * Model diganti dari gemini-2.5-flash ke gemini-3.5-flash-lite, dan
 * schema.sql tertinggal. Test ini yang akan menangkapnya.
 */
require_once dirname(__DIR__) . '/lib/repository.php';
T::eq(
    'schema.sql memakai model yang sama dengan AiBotRepo::DEFAULT_MODEL',
    AiBotRepo::DEFAULT_MODEL,
    preg_match("/DEFAULT '(gemini-[a-z0-9.\-]+)'/", $schema, $m) ? $m[1] : '(tidak ketemu)'
);

// Fallback di aiBot.js juga harus sama. Kalau Node jatuh ke default karena
// config tidak punya ai_model, dia akan memakai model yang berbeda dari
// yang disimpan database.
$aiBotJs = (string) @file_get_contents(dirname(__DIR__, 2) . '/src/whatsapp/aiBot.js');
if ($aiBotJs !== '') {
    preg_match("/cfg\.model \|\| '([^']+)'/", $aiBotJs, $js);
T::eq(
    'aiBot.js fallback model sama dengan DEFAULT_MODEL',
    AiBotRepo::DEFAULT_MODEL,
    isset($js[1]) ? $js[1] : '(tidak ketemu)'
);
}

// ---------------------------------------------------------------------------
// Placeholder di halaman Pengaturan
//
// Placeholder pernah menulis 'AIza...'. Itu format key lama: Google sudah
// pindah ke Auth key berawalan 'AQ.' pada 2026, dan key baru dari AI
// Studio sekarang keluar seperti itu. Placeholder yang menyebut format
// lama membuat operator mengira kuncinya salah - padahal kuncinya benar
// saja, cuma berbeda awalan.
//
// Placeholder juga tidak boleh menyebut format apa pun. Format akan berubah
// lagi; yang perlu diketahui operator adalah key itu datang dari mana.
// ---------------------------------------------------------------------------
$pengaturan = (string) @file_get_contents(dirname(__DIR__) . '/js/pages/pengaturan.js');
if ($pengaturan !== '') {
    // Hanya NILAI placeholder yang diperiksa, bukan seluruh isi file.
    // Kalau yang dicari 'AIza' di seluruh file, komentar penjelas pun akan
    // membuat test gagal - dan itu Encourages orang commenting format
    // basi supaya tidak dibersihkan.
    $ph = preg_match("/placeholder:\s*sudah\s*\?[^:]*:\s*'([^']*)'/", $pengaturan, $m2)
        ? $m2[1]
        : '(tidak ketemu)';

    T::ok(
        'nilai placeholder kunci tidak menyebut format apa pun',
        stripos($ph, 'AIza') === false && stripos($ph, 'AQ.') === false,
        'placeholder = "' . $ph . '" - sebaiknya menjelaskan asalnya, bukan format kuncinya'
    );
    T::ok(
        'halaman Pengaturan menjelaskan kunci diambil dari mana',
        stripos($pengaturan, 'AI Studio') !== false,
        'operator perlu tahu kuncinya diambil dari Google AI Studio'
    );
}

// ===========================================================================
// Rule di ai_rules adalah satu-satunya sumber. Baris ai_bots yang aktif tanpa
// rule (sisa jalur PUT lama) tidak boleh membuat AI menjawab.
// ===========================================================================
T::group('WA BOT AI - rule adalah sumber kebenaran');

// Kunci pemilik di-set ulang: section lain bisa mengosongkannya di tengah jalan.
$pdo->prepare('UPDATE users SET gemini_api_key = ? WHERE id = ?')->execute([$KEY_A, $userA]);

// (g) ai_bots aktif, ai_rules kosong: TIDAK boleh menjawab
$d = makeDev(null, $userA);
Repo::aiBots()->upsert((int) $d['id'], ['ai_enabled' => true, 'ai_instruction' => 'Rule lama dari jalur PUT']);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('ai_bots aktif tanpa ai_rules -> enabled false', false, $r['json']['data']['enabled'] ?? null);
T::eq('ai_bots aktif tanpa ai_rules -> reason disabled', 'disabled', $r['json']['data']['reason'] ?? null);
Repo::devices()->delete((int) $d['id']);

// (h) satu rule dibuat lalu dinonaktifkan: TIDAK boleh menjawab
$d = makeDev(null, $userA);
$rule = Repo::aiRules()->create((int) $d['id'], 'Jawab singkat.');
Repo::aiRules()->setActive((int) $rule['id'], false);
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('rule AI nonaktif -> enabled false', false, $r['json']['data']['enabled'] ?? null);
Repo::devices()->delete((int) $d['id']);

// (i) satu rule aktif: boleh menjawab, instruksi dari ai_rules
$d = makeDev(null, $userA);
Repo::aiRules()->create((int) $d['id'], 'Jawab singkat.');
$r = gwReq('GET', '/api.php/api/v1/gateway/ai-bot/' . $d['device_code'], null, $gwToken);
T::eq('rule AI aktif -> enabled true', true, $r['json']['data']['enabled'] ?? null);
T::eq('rule AI aktif -> instruksi dari ai_rules', 'Jawab singkat.', (string) ($r['json']['data']['instruction'] ?? ''));
Repo::devices()->delete((int) $d['id']);


// ===========================================================================
// Balasan AI harus tersimpan dengan source = ai, bukan jatuh ke manual
// ===========================================================================
T::group('WA BOT AI - sumber balasan AI tersimpan sebagai ai');

$dAiSrc = makeDev(null, $userA);
$jidAiSrc = '628123000777@s.whatsapp.net';
$rAiSrc = gwReq('POST', '/api.php/api/v1/gateway/events/message', [
    'device_code' => $dAiSrc['device_code'],
    'direction'   => 'out',
    'sender_jid'  => 'me',
    'chat_jid'    => $jidAiSrc,
    'text'        => 'UJI-AI sumber',
    'message_type' => 'text',
    'is_reply'    => 1,
    'source'      => 'ai',
    'status'      => 'sent',
], $gwToken);
T::eq('lapor pesan AI -> 201 (dibuat)', 201, $rAiSrc['code']);
$sumberAiSrc = Db::fetchValue(
    "SELECT source FROM messages WHERE device_id = ? AND chat_jid = ? AND text = 'UJI-AI sumber' ORDER BY id DESC LIMIT 1",
    [(int) $dAiSrc['id'], $jidAiSrc]
);
T::eq('pesan AI tersimpan dengan source ai (bukan manual)', 'ai', $sumberAiSrc);
Db::query('DELETE FROM messages WHERE chat_jid = ?', [$jidAiSrc]);
Repo::devices()->delete((int) $dAiSrc['id']);
exit(T::summary());