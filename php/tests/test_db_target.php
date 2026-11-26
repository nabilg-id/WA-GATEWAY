<?php
declare(strict_types=1);

/**
 * Database tujuan test: WA_TEST_DB_NAME mengarahkan koneksi CLI ke database
 * uji, dan nama database aplikasi ditolak.
 *
 * Dulu koneksi test selalu ke database aplikasi karena config.php menulis
 * nama database secara tetap. Akibatnya data uji tertinggal di database asli.
 */

require __DIR__ . '/harness.php';
require dirname(__DIR__) . '/lib/db.php';

T::group('Database tujuan test (WA_TEST_DB_NAME)');

$app = ['host' => 'localhost', 'name' => 'wa_gateway'];

$tanpaEnv = 'lolos';
try {
    Db::testDbOverride($app, 'cli', '');
} catch (RuntimeException $e) {
    $tanpaEnv = $e->getMessage();
}
T::ok('CLI tanpa env: ditolak (gagal tertutup, tidak menulis ke database aplikasi)', strpos($tanpaEnv, 'belum diset') !== false);
T::eq('HTTP tanpa env: tetap database aplikasi (jalur api.php tidak berubah)', 'wa_gateway',
    Db::testDbOverride($app, 'apache2handler', '')['name']);
T::eq('CLI + env uji: diarahkan ke database uji', 'wa_gateway_test',
    Db::testDbOverride($app, 'cli', 'wa_gateway_test')['name']);
T::eq('bukan CLI (Apache): env diabaikan', 'wa_gateway',
    Db::testDbOverride($app, 'apache2handler', 'wa_gateway_test')['name']);
T::eq('spasi di env dibuang', 'wa_gateway_test',
    Db::testDbOverride($app, 'cli', '  wa_gateway_test  ')['name']);

$tolak = 'lolos';
try {
    Db::testDbOverride($app, 'cli', 'wa_gateway');
} catch (RuntimeException $e) {
    $tolak = $e->getMessage();
}
T::ok('env = database aplikasi ditolak', strpos($tolak, 'menolak') !== false);

// Skema instalasi baru harus memuat semua kolom yang dipakai kode. Kolom
// google_id/email dulu hanya ditambah lewat ALTER saat runtime, jadi instalasi
// baru tidak punya kolom itu sampai fitur Google dipakai.
$schema = (string) file_get_contents(dirname(__DIR__) . '/install/schema.sql');
preg_match('/CREATE TABLE IF NOT EXISTS `users` \((.*?)\) ENGINE/s', $schema, $mUsers);
$usersDef = $mUsers[1] ?? '';
T::ok('schema users memuat kolom email', preg_match('/`email`\s+VARCHAR\(128\)/', $usersDef) === 1);
T::ok('schema users memuat kolom google_id', preg_match('/`google_id`\s+VARCHAR\(64\)/', $usersDef) === 1);
T::ok('schema users: google_id unik', strpos($usersDef, 'UNIQUE KEY `uq_users_google_id` (`google_id`)') !== false);
T::ok('schema users: email terindeks', strpos($usersDef, 'KEY `idx_users_email` (`email`)') !== false);
T::ok('schema memuat tabel blast (broadcast_campaigns)', strpos($schema, 'CREATE TABLE IF NOT EXISTS `broadcast_campaigns`') !== false);
T::ok('schema memuat tabel blast (broadcast_recipients)', strpos($schema, 'CREATE TABLE IF NOT EXISTS `broadcast_recipients`') !== false);

exit(T::summary());
