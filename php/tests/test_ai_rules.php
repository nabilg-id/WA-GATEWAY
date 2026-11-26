<?php
declare(strict_types=1);

/**
 * Test rule AI: banyak rule per device, digabung ke ai_bots.
 *
 * Gateway dan Node tetap membaca satu instruksi dari ai_bots. Yang dijaga
 * di sini: setiap perubahan rule AI langsung menulis ulang instruksi itu.
 * Kalau sync terlewat, dashboard menampilkan rule nonaktif sementara AI
 * masih menjawab memakainya - dan tidak ada yang kelihatan salah.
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

T::group('Rule AI - repo + sync ke ai_bots');

if (TestDb::pdo() === null) {
    T::skip('seluruh test rule AI', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$device = Repo::devices()->create([
    'device_code'  => 'test_airule_' . bin2hex(random_bytes(4)),
    'name'         => 'Uji Rule AI',
    'phone_number' => null,
    'created_by'   => null,
]);
$deviceId = (int) $device['id'];
register_shutdown_function(static function () use ($deviceId): void {
    // ai_rules dan ai_bots ikut terhapus lewat FK ON DELETE CASCADE.
    Db::query('DELETE FROM devices WHERE id = ?', [$deviceId]);
});

$rules = Repo::aiRules();
$bot   = static function () use ($deviceId): array {
    return Repo::aiBots()->findByDevice($deviceId) ?? [];
};

T::eq('device baru belum punya rule', [], $rules->listForDevice($deviceId));
T::ok('tabel ai_rules dibuat otomatis', Db::tableExists('ai_rules'));

$a = $rules->create($deviceId, 'Jika ditanya harga, jawab mulai 10rb.');
$b = $rules->create($deviceId, 'Jawab dengan sopan dan singkat.');
T::eq('dua rule tersimpan', 2, count($rules->listForDevice($deviceId)));
T::eq('rule baru aktif', 1, (int) $a['is_active']);

T::eq('instruksi ai_bots = gabungan rule aktif',
    "Jika ditanya harga, jawab mulai 10rb.\n\nJawab dengan sopan dan singkat.",
    $bot()['ai_instruction'] ?? null);
T::eq('AI menyala begitu ada rule aktif', 1, (int) ($bot()['ai_enabled'] ?? 0));

$rules->setActive((int) $a['id'], false);
T::eq('rule nonaktif keluar dari instruksi',
    'Jawab dengan sopan dan singkat.', $bot()['ai_instruction'] ?? null);

$rules->setActive((int) $b['id'], false);
T::eq('semua nonaktif -> AI mati', 0, (int) ($bot()['ai_enabled'] ?? 1));
T::eq('semua nonaktif -> instruksi kosong', '', $bot()['ai_instruction'] ?? null);
T::eq('activeLength 0 saat semua nonaktif', 0, $rules->activeLength($deviceId));

$rules->setActive((int) $a['id'], true);
$rules->delete((int) $a['id']);
T::eq('rule dihapus keluar dari instruksi', '', $bot()['ai_instruction'] ?? null);
T::eq('sisa satu rule', 1, count($rules->listForDevice($deviceId)));

$rules->setActive((int) $b['id'], true);
T::eq('activeLength = panjang rule aktif',
    mb_strlen('Jawab dengan sopan dan singkat.'), $rules->activeLength($deviceId));

exit(T::summary());
