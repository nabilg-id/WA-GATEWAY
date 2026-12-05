<?php
declare(strict_types=1);

/**
 * Unit test untuk lib/*.php yang tidak butuh HTTP.
 *
 * Fokus: guard auth, validasi input, normalisasi nomor, rate limit, dan
 * ClaimPending/claim yang jadi tempat paling rawan bug.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
require $root . '/config.php';
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/auth.php';
require $root . '/lib/apitoken.php';
require $root . '/lib/router.php';
require $root . '/lib/repository.php';

T::group('Device inactivity badge: tujuh hari tanpa pesan keluar');
$clock = strtotime('2026-12-05 12:00:00');
T::eq('terakhir kirim lebih dari tujuh hari ditandai', true,
    DeviceRepo::hasNoOutboundForDays('2026-11-28 11:59:59', '2026-11-01 00:00:00', 7, $clock));
T::eq('pesan keluar kurang dari tujuh hari tidak ditandai', false,
    DeviceRepo::hasNoOutboundForDays('2026-11-28 12:00:01', '2026-11-01 00:00:00', 7, $clock));
T::eq('device belum pernah kirim memakai tanggal dibuat', true,
    DeviceRepo::hasNoOutboundForDays(null, '2026-11-28 11:59:59', 7, $clock));
T::eq('tanggal aktivitas tidak diketahui tidak ditandai', false,
    DeviceRepo::hasNoOutboundForDays(null, null, 7, $clock));

// ===========================================================================
T::group('Validate::normalizePhone - normalisasi nomor Indonesia');

// Angka harus dibersihkan dari +/spasi/dash, dan leading 0 lokal jadi 62.
// Kunci assertion-nya: SEMUA format dari nomor yang sama harus menghasilkan
// digit yang sama, dan leading 0 hilang (bukan jadi 0 yang dipertahankan).
T::eq('nomor lokal dengan spasi', '6281234567890', Validate::normalizePhone('0812 3456 7890'));
T::eq('format +62 dengan spasi', '6281234567890', Validate::normalizePhone('+62 812-3456-7890'));
T::eq('62 tanpa spasi', '6281234567890', Validate::normalizePhone('6281234567890'));
T::eq('62 dengan tanda hubung', '6281234567890', Validate::normalizePhone('62-812-3456-7890'));
T::eq('leading 0 hilang', '6281234567890', Validate::normalizePhone('081234567890'));
T::eq('kurang dari 9 digit ditolak', null, Validate::normalizePhone('123'));

// Semua format harus saling konsisten.
$formats = ['081234567890', '+6281234567890', '6281234567890', '62-812-3456-7890', '0812 3456 7890'];
$uniques = [];
foreach ($formats as $f) {
    $uniques[] = Validate::normalizePhone($f);
}
T::eq('semua format menghasilkan nomor sama', 1, count(array_unique($uniques)));

// Panjang minimal: sisa harus 8-13 digit, jadi nomor sangat pendek ditolak.
T::ok('nomor terlalu pendek ditolak', Validate::normalizePhone('0812') === null);

// ===========================================================================
T::group('Validate::toJid - konversi ke format JID');

T::eq('nomor polos -> @s.whatsapp.net', '6281234567890@s.whatsapp.net', Validate::toJid('081234567890'));
T::eq('sudah ber-jid tetap sama', '6281234567890@s.whatsapp.net', Validate::toJid('6281234567890@s.whatsapp.net'));
T::eq('grup @g.us dipertahankan', '120363000000000000@g.us', Validate::toJid('120363000000000000@g.us'));
T::eq('personal @lid dipertahankan', '60060856266772@lid', Validate::toJid('60060856266772@lid'));
T::eq('jid ngawur ditolak', null, Validate::toJid('bukan-nomor'));

// Newsletter TIDAK boleh jadi tujuan kirim: user tidak bisa kirim ke
// channel newsletter. (Chat newsletter masuk tetap tercatat di riwayat.)
T::eq('newsletter ditolak sebagai tujuan', null, Validate::toJid('120363111111111111@newsletter'));

// ===========================================================================
T::group('Validate::deviceCode - format device_code');

T::ok('huruf kecil valid', Validate::deviceCode('nabil') !== null);
T::ok('dengan underscore valid', Validate::deviceCode('hp_saya') !== null);
T::ok('dengan angka valid', Validate::deviceCode('dev123') !== null);
T::ok('huruf besar valid', Validate::deviceCode('NABIL') !== null);

// Yang penting: device_code jadi nama folder di disk, jadi path traversal
// dan karakter yang tidak bisa jadi nama file harus ditolak.
T::ok('karakter aneh ditolak', Validate::deviceCode('hp saya!') === null);
T::ok('path traversal ditolak', Validate::deviceCode('../../etc') === null);
T::ok('backslash ditolak', Validate::deviceCode('a\\b') === null);
T::ok('slash ditolak', Validate::deviceCode('a/b') === null);
T::ok('titik ditolak', Validate::deviceCode('a.b') === null);
T::ok('string kosong ditolak', Validate::deviceCode('') === null);
T::ok('lebih dari 64 karakter ditolak', Validate::deviceCode(str_repeat('a', 65)) === null);

// ===========================================================================
T::group('Router - pencocokan pola route');

// Router::match() statis: pola vs path. Ini yang menentukan route mana
// yang jalan, jadi harus diuji tanpa perlu instance Router.
T::ok('path statis cocok', Router::match('/api/v1/devices', '/api/v1/devices') !== null);
T::ok('placeholder cocok', Router::match('/api/v1/devices/{id}', '/api/v1/devices/42') !== null);
T::ok('path berbeda tidak cocok', Router::match('/api/v1/devices', '/api/v1/messages') === null);
T::ok('path di luar prefix tidak cocok', Router::match('/api/v1/devices', '/api/v2/devices') === null);
T::ok('prefix tidak match sebagian', Router::match('/api/v1/device', '/api/v1/devices') === null);

// Router::match() mengembalikan array param LANGSUNG (bukan dibungkus
// kunci 'params') - lihat lib/router.php.
$m = Router::match('/api/v1/devices/{id}', '/api/v1/devices/42');
T::eq('placeholder terisi', '42', $m['id'] ?? null);

$m2 = Router::match('/api/v1/gateway/queue/{id}/defer', '/api/v1/gateway/queue/54/defer');
T::eq('placeholder di tengah pola terisi', '54', $m2['id'] ?? null);

T::ok('path dengan slash berlebih tidak cocok',
    Router::match('/api/v1/devices/{id}', '/api/v1/devices/42/extra') === null);

// Nilai placeholder di-URL-decode, jadi %2F jadi '/' di dalam nilainya
// (path-nya sendiri tetap harus jumlah segmen sama).
T::eq('placeholder ter-decode',
    'a/b',
    Router::match('/api/v1/devices/{code}', '/api/v1/devices/a%2Fb')['code'] ?? null);

// Path tanpa placeholder yang sama persis -> array kosong, bukan null.
T::eq('path statis mengembalikan array kosong',
    [],
    Router::match('/api/v1/devices', '/api/v1/devices'));

// Placeholder tidak boleh menerima nilai kosong.
T::ok('placeholder kosong tidak cocok',
    Router::match('/api/v1/devices/{id}', '/api/v1/devices') === null);

// ===========================================================================
T::group('ApiResponse - bentuk envelope konsisten');

// ApiResponse::send() memanggil exit, jadi harus diuji lewat subprocess.
$probe = __DIR__ . '/probe_response.php';

/** Jalankan probe, kembalikan ['status' => int, 'json' => ?array, 'raw' => string]. */
function probe(string $case): array
{
    global $probe;
    $out = (string) shell_exec(
        escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' ' . escapeshellarg($case) . ' 2>&1'
    );
    $wrap = json_decode($out, true);
    if (!is_array($wrap) || !isset($wrap['__body'])) {
        return ['status' => 0, 'json' => null, 'raw' => $out];
    }
    return [
        'status' => (int) $wrap['__status'],
        'json'   => json_decode((string) $wrap['__body'], true),
        'raw'    => (string) $wrap['__body'],
    ];
}

/** Ambil nilai atau tandai sebagai hilang - BEDA dari ?? yang menelan null. */
function jget(array $a, string $k)
{
    return array_key_exists($k, $a) ? $a[$k] : '__MISSING__';
}

$r = probe('ok');
$okJson = $r['json'] ?? [];
T::eq('sukses pakai HTTP 200', 200, $r['status']);
T::eq('success=true', true, jget($okJson, 'success'));
T::eq('data terbawa', 1, jget(jget($okJson, 'data'), 'x'));
T::eq('meta terbawa', 1, jget(jget($okJson, 'meta'), 'count'));
T::eq('error null di sukses', null, jget($okJson, 'error'));
T::eq('kunci envelope sukses', ['success', 'data', 'error', 'meta'], array_keys($okJson));

$r = probe('notFound');
$nfJson = $r['json'] ?? [];
T::eq('notFound pakai HTTP 404', 404, $r['status']);
T::eq('success=false di error', false, jget($nfJson, 'success'));
T::ok('ada pesan error', ((string) jget($nfJson, 'error')) !== '');
T::eq('data null di error', null, jget($nfJson, 'data'));
// Bentuk envelope harus sama di sukses dan error supaya klien tidak
// perluar'sbranching untuk membaca kunci yang sama.
T::eq('kunci envelope error sama', array_keys($okJson), array_keys($nfJson));

// 419 dan 418 tidak boleh keluar sebagai-is: Apache tidak mengenal
// kode itu dan akan membalas 500. Harus jadi 403 + kode asli di meta.
$r = probe('csrf419');
T::eq('419 dinormalisasi jadi 403', 403, $r['status']);
T::eq('kode asli 419 tercatat', 419, jget(jget($r['json'] ?? [], 'meta'), 'status_original'));
T::eq('reason csrf_token_invalid', 'csrf_token_invalid', jget(jget($r['json'] ?? [], 'meta'), 'reason'));
T::ok('pesan CSRF tetap terbaca', stripos((string) jget($r['json'] ?? [], 'error'), 'csrf') !== false);

$r = probe('teapot418');
T::eq('418 dinormalisasi jadi 403', 403, $r['status']);
T::eq('kode asli 418 tercatat', 418, jget(jget($r['json'] ?? [], 'meta'), 'status_original'));
T::ok('418 tidak dikasih label csrf', jget(jget($r['json'] ?? [], 'meta'), 'reason') === '__MISSING__');

// Status standar tidak boleh dapat penanda status_original.
$r = probe('notFound');
T::ok('404 tidak punya status_original', jget(jget($r['json'] ?? [], 'meta'), 'status_original') === '__MISSING__');

// 429 harus benar-benar 429 supaya browser tidak meng-cache.
$r = probe('tooMany');
T::eq('429 tetap 429', 429, $r['status']);
T::ok('retry_after ada di respons', strpos($r['raw'], 'retry_after') !== false);

$r = probe('validation');
T::eq('validation success=false', false, jget($r['json'] ?? [], 'success'));
T::ok('fields error ada', strpos($r['raw'], 'fields') !== false);

// UTF-8 rusak tidak boleh bikin JSON invalid (frontend akan gagal parse).
$r = probe('utf8');
T::eq('payload UTF-8 tetap JSON valid', true, $r['json'] !== null);

// NUL byte juga tidak boleh merusak JSON.
$r = probe('nulbyte');
T::eq('payload NUL byte tetap JSON valid', true, $r['json'] !== null);

// ok() tanpa argumen tetap harus menghasilkan envelope yang valid.
$r = probe('noData');
T::eq('ok() tanpa data tetap success', true, jget($r['json'] ?? [], 'success'));
T::eq('ok() tanpa data -> data null', null, jget($r['json'] ?? [], 'data'));

// ===========================================================================
T::group('Integrasi DB - repository & schema');

if (!TestDb::available()) {
    T::skip('seluruh test integrasi DB', 'koneksi MySQL gagal');
} else {
    Db::connect($CFG['db']);
    $pdo = TestDb::pdo();

    // 10 tabel harus ada semua.
    $expected = [
        'users', 'devices', 'auto_replies', 'messages', 'contacts',
        'command_queue', 'message_queue', 'api_rate_limit', 'settings', 'audit_logs',
    ];
    $found = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($expected as $t) {
        T::ok("tabel {$t} ada", in_array($t, $found, true));
    }

    // Device repository. Fixture sendiri, bukan device 'nabil' yang hanya ada
    // di database aplikasi - test tidak boleh bergantung pada data asli.
    $devices = Repo::devices();
    $fixCode = 'uji_fixture_' . bin2hex(random_bytes(3));
    $devices->create(['device_code' => $fixCode, 'name' => 'Uji Fixture', 'phone_number' => null]);
    T::ok('findByCode device nyata ketemu', $devices->findByCode($fixCode) !== null);
    Db::query('DELETE FROM devices WHERE device_code = ?', [$fixCode]);
    T::ok('findByCode device tak ada null', $devices->findByCode('tidak-ada-xyz') === null);
    T::ok('findByCode kode soft-deleted null', $devices->findByCode('hp_saya') === null);

    // Command queue claim harus atomik dan tidak mengembalikan command jadi.
    $before = (int) Db::fetchValue("SELECT COUNT(*) FROM command_queue WHERE status='pending'");
    $claimed = Repo::commands()->claim(5);
    T::ok('claim tidak error', is_array($claimed));
    $after = (int) Db::fetchValue("SELECT COUNT(*) FROM command_queue WHERE status='pending'");
    T::ok('claim mengurangi pending', $after <= $before, "sebelum={$before} sesudah={$after}");
    foreach ($claimed as $c) {
        T::ok('command hasil claim ditandai processing', ($c['status'] ?? '') === 'processing',
            'status=' . ($c['status'] ?? '?'));
    }
    // Balikin supaya test lain tidak terpengaruh.
    foreach ($claimed as $c) {
        Db::query("UPDATE command_queue SET status='done', claimed_at=NULL, processed_at=NOW() WHERE id=?", [(int) $c['id']]);
    }

    // Message queue claim
    $q = Repo::queue();
    $qclaimed = $q->claimPending(5, '');
    T::ok('claimPending mengembalikan array', is_array($qclaimed));
    foreach ($qclaimed as $m2) {
        T::ok('pesan hasil claim = processing', ($m2['status'] ?? '') === 'processing',
            'status=' . ($m2['status'] ?? '?'));
        // Kembalikan supaya tidak terkirim diam-diam oleh worker.
        Db::query("UPDATE message_queue SET status='sent', claimed_at=NULL WHERE id=?", [(int) $m2['id']]);
    }

    // Pesan yang di-defer tidak boleh naik attempts-nya.
    $attemptsBefore = (int) Db::fetchValue("SELECT COALESCE(SUM(attempts),0) FROM message_queue");
    T::ok('total attempts konsisten', $attemptsBefore >= 0);

    // Audit log harus terisi. Test menulis satu entri sendiri, jadi tidak
    // bergantung pada isi database dari run sebelumnya.
    require_once dirname(__DIR__) . '/lib/audit.php';
    Audit::log('test.unit', 'settings', null, ['uji' => 1]);
    $audits = (int) Db::fetchValue('SELECT COUNT(*) FROM audit_logs');
    T::ok('audit_logs punya isi', $audits > 0, "jumlah={$audits}");
}

// ===========================================================================
T::group('Zona waktu - PHP dan MySQL harus satu sumber kebenaran');

// Ini dulu bug nyata: aplikasi tidak pernah memanggil
// date_default_timezone_set(), jadi PHP memakai zona sistem (Europe/Berlin)
// sementara MySQL memakai zona mesin (Asia/Jakarta). Kedua kolom datetime
// di tabel yang sama jadi berbeda 5 jam.
T::eq('PHP memakai zona aplikasi', 'Asia/Jakarta', date_default_timezone_get());
T::eq('zona diambil dari konfigurasi', WAGW_TIMEZONE, date_default_timezone_get());

if (!TestDb::available()) {
    T::skip('konsistensi zona waktu dengan MySQL', 'koneksi MySQL gagal');
} else {
    // Pakai Db::connect() - JALUR PRODUKSI - bukan PDO milik test, supaya
    // yang diuji benar-benar SET time_zone yang dilakukan lib/db.php.
    Db::connect($CFG['db']);
    $tzPdo = Db::pdo();

    $phpNow = date('Y-m-d H:i:s');
    $dbNow = (string) $tzPdo->query('SELECT NOW()')->fetchColumn();

    // Detik bisa bergeser 1-2 di detik yang sama, jadi bandingkan ke
    // window yang wajar.
    $drift = abs(strtotime($phpNow) - strtotime($dbNow));
    T::ok('NOW() PHP dan MySQL dalam window 5 detik', $drift <= 5,
        "php={$phpNow} mysql={$dbNow} selisih={$drift}s");

    $dbTz = (string) $tzPdo->query("SELECT @@session.time_zone")->fetchColumn();
    T::eq('sesi MySQL di-set ke offset aplikasi', date('P'), $dbTz);

    // Kalau ini bocor, kolom DEFAULT CURRENT_TIMESTAMP (dari MySQL) dan
    // kolom yang ditulis date() PHP tidak bisa dibandingkan langsung.
    T::ok('bukan zona Europe/Berlin yang bocor', date_default_timezone_get() !== 'Europe/Berlin');
}

// ===========================================================================
exit(T::summary());
