<?php
declare(strict_types=1);

/**
 * Helper lingkungan suite HTTP: penulisan ulang config dan penjaga reset.
 * Bagian yang menyentuh MySQL dan htdocs dijalankan lewat run.php.
 */

require __DIR__ . '/harness.php';
require_once __DIR__ . '/prepare_http_test.php';

T::group('Lingkungan suite HTTP (salinan app + database uji)');

$cfg = <<<'PHP'
<?php
return [
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'wa_gateway',
        'user'    => 'root',
        'pass'    => '',
    ],
    'app' => [
        'name'    => 'WA-Gateway',
    ],
];
PHP;

$hasil = wagw_rewrite_db_name($cfg, 'wa_gateway_test');
T::ok('config: nama database diganti', strpos($hasil, "'name'    => 'wa_gateway_test'") !== false);
T::ok('config: nama aplikasi tidak ikut diganti', strpos($hasil, "'name'    => 'WA-Gateway'") !== false);
T::eq('config: hanya satu nama database yang berubah', 1, substr_count($hasil, 'wa_gateway_test'));

$tanpaDb = '<?php return ["app" => ["name" => "x"]];';
$gagal = 'lolos';
try { wagw_rewrite_db_name($tanpaDb, 'wa_gateway_test'); } catch (RuntimeException $e) { $gagal = $e->getMessage(); }
T::ok('config tanpa blok db ditolak', strpos($gagal, 'db') !== false);

$tolak = 'lolos';
try { wagw_assert_test_db('wa_gateway'); } catch (RuntimeException $e) { $tolak = $e->getMessage(); }
T::ok('reset menolak database aplikasi', strpos($tolak, 'wa_gateway_test') !== false);
T::eq('reset menerima database uji', null, wagw_assert_test_db('wa_gateway_test'));

// Token bridge diambil dari .env (dibaca saja) supaya cocok dengan Node.
$envFile = sys_get_temp_dir() . '/wagw_env_' . bin2hex(random_bytes(4));
file_put_contents($envFile, "NODE_ENV=production\nGATEWAY_TOKEN=\"abc123xyz\"\nAPI_BASE=http://x\n");
T::eq('token dari .env dibaca (tanpa tanda kutip)', 'abc123xyz', wagw_gateway_token_from_env($envFile));
file_put_contents($envFile, "GATEWAY_TOKEN=\n");
T::eq('token kosong di .env dianggap tidak ada', null, wagw_gateway_token_from_env($envFile));
unlink($envFile);
T::eq('.env tidak ada: null', null, wagw_gateway_token_from_env($envFile . '.tidak-ada'));

exit(T::summary());
