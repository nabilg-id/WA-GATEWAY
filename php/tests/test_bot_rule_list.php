<?php
declare(strict_types=1);

/**
 * Daftar rule bot lintas device, dengan sumber device dan statusnya.
 *
 * Rule dari device yang sudah dihapus tetap tampil, ditandai "deleted", supaya
 * operator tahu asalnya. Device online dan offline juga disebut di setiap rule.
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

T::group('Daftar rule bot dengan sumber device');

// Pemetaan status (tanpa database).
T::eq('status connected = online', 'online', BotRuleList::state(null, 'connected'));
T::eq('status disconnected = offline', 'offline', BotRuleList::state(null, 'disconnected'));
T::eq('status offline = offline', 'offline', BotRuleList::state(null, 'offline'));
T::eq('deleted_at terisi = dihapus, apa pun statusnya', 'deleted', BotRuleList::state('2026-10-31 21:54:18', 'connected'));

if (TestDb::pdo() === null) {
    T::skip('daftar rule dengan database', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);
BlastMigration::ensureTables();

$tok = 'RL' . bin2hex(random_bytes(3));
$codes = ['rl_on_' . $tok, 'rl_off_' . $tok, 'rl_del_' . $tok];
$cleanup = static function () use ($codes): void {
    Db::query('DELETE FROM devices WHERE device_code IN (?, ?, ?)', $codes);
};
$cleanup();
register_shutdown_function($cleanup);

$mk = static function (string $code, string $name, string $status, ?string $deletedAt): int {
    Db::query(
        'INSERT INTO devices (device_code, name, status, deleted_at, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
        [$code, $name, $status, $deletedAt]
    );
    return (int) Db::fetchValue('SELECT id FROM devices WHERE device_code = ?', [$code]);
};
$on  = $mk($codes[0], 'Toko Online ' . $tok, 'connected', null);
$off = $mk($codes[1], 'Toko Offline ' . $tok, 'disconnected', null);
$del = $mk($codes[2], 'Toko Dihapus ' . $tok, 'connected', '2026-10-31 21:54:18');

Repo::aiRules()->create($on, 'Jawab jam buka ' . $tok);
Repo::aiRules()->create($del, 'Jawab ongkir ' . $tok);
Repo::replies()->create([
    'device_id' => $off, 'keyword' => 'harga' . $tok, 'reply_text' => 'Hubungi kami ' . $tok,
    'match_type' => 'contains', 'is_active' => 1, 'time_start' => '00:00', 'time_end' => '23:59',
]);

$items = array_values(array_filter(
    BotRuleList::all(),
    static function (array $r) use ($tok): bool {
        return strpos((string) $r['text'], $tok) !== false || strpos((string) $r['device_name'], $tok) !== false;
    }
));
$byDevice = [];
foreach ($items as $r) {
    $byDevice[(int) $r['device_id']] = $r;
}

T::eq('ketiga device punya rule di daftar', 3, count($items));

// Detail rule: tanggal dibuat/diperbarui, dan untuk rule manual keyword + balasan terpisah.
$aiItem = $byDevice[$on] ?? [];
$manualItem = $byDevice[$off] ?? [];
T::ok('rule AI punya created_at', !empty($aiItem['created_at']));
T::ok('rule AI punya updated_at', array_key_exists('updated_at', $aiItem));
T::eq('rule manual: keyword terpisah', 'harga' . $tok, $manualItem['keyword'] ?? null);
T::eq('rule manual: balasan terpisah', 'Hubungi kami ' . $tok, $manualItem['reply_text'] ?? null);
T::ok('rule manual punya created_at', !empty($manualItem['created_at']));
T::eq('rule device online: state online', 'online', $byDevice[$on]['device_state'] ?? null);
T::eq('rule device offline: state offline', 'offline', $byDevice[$off]['device_state'] ?? null);
T::eq('rule device terhapus: tetap tampil, state deleted', 'deleted', $byDevice[$del]['device_state'] ?? null);
T::eq('rule device terhapus: sumber = nama device', 'Toko Dihapus ' . $tok, $byDevice[$del]['device_name'] ?? null);
T::eq('rule manual: kategori manual', 'manual', $byDevice[$off]['kind'] ?? null);
T::eq('rule AI: kategori ai', 'ai', $byDevice[$on]['kind'] ?? null);

// Pencarian dan paging dilakukan di server, supaya rule di halaman lain
// ikut tercari dan total mengikuti hasil cari (bukan semua rule).
T::group('LIST RULE: cari dan paging di server');
$rowsCari = [
    ['kind' => 'ai', 'text' => 'Kalau ditanya HARGA, jawab 10rb'],
    ['kind' => 'manual', 'text' => '"ongkir" -> Ongkir gratis'],
    ['kind' => 'manual', 'text' => '"jam buka" -> Buka 08.00'],
];
T::eq('cari kosong = semua rule', 3, count(BotRuleList::filter($rowsCari, '')));
T::eq('cari spasi saja = semua rule', 3, count(BotRuleList::filter($rowsCari, '   ')));
T::eq('cari teks tidak peduli huruf besar/kecil', 1, count(BotRuleList::filter($rowsCari, 'harga')));
T::eq('cari "ai" = kategori AI saja', 1, count(BotRuleList::filter($rowsCari, 'ai')));
T::eq('cari "manual" = kategori manual saja', 2, count(BotRuleList::filter($rowsCari, 'manual')));
T::eq('cari tanpa hasil', 0, count(BotRuleList::filter($rowsCari, 'tidak ada')));

$hasilCari = BotRuleList::paginate($rowsCari, 1, 1, 'manual');
T::eq('paging memakai total hasil cari, bukan semua rule', 2, $hasilCari['total']);
T::eq('paging halaman kedua dari hasil cari', '"jam buka" -> Buka 08.00', $hasilCari['items'][0]['text'] ?? null);

$semuaRule = BotRuleList::all();
$jumlahManual = count(array_filter($semuaRule, function ($r) { return $r['kind'] === 'manual'; }));
T::eq('page(): cari "manual" di server = jumlah rule manual di database', $jumlahManual,
    BotRuleList::page(1000, 0, 'manual')['total']);
T::ok('page(): cari menyaring, total lebih kecil dari semua rule',
    BotRuleList::page(1000, 0, 'manual')['total'] < count($semuaRule));

exit(T::summary());
