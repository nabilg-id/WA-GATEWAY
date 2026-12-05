<?php
declare(strict_types=1);

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require_once $root . '/lib/db.php';
require_once $root . '/lib/settings.php';
require_once $root . '/lib/paywuz.php';

Db::connect($CFG['db']);

T::group('Payment Gateway Paywuz: Helper & Signature Verification');

// 1. Verifikasi tanda tangan HMAC-SHA256
$fakeApiKey = 'pk_sand_testing1234567890';
Settings::set('PAYWUZ_API_KEY', $fakeApiKey);
Settings::set('PAYWUZ_ENV', 'sandbox');

$payload = json_encode([
    'event' => 'transaction.paid',
    'data' => [
        'orderId' => 'WAGW-TEST-001',
        'status' => 'PAID',
        'amount' => 49999
    ]
]);

$validSignature = 'sha256=' . hash_hmac('sha256', $payload, $fakeApiKey);
$invalidSignature = 'sha256=' . hash_hmac('sha256', $payload, 'wrong_key');

T::eq('Paywuz terkonfigurasi saat API Key terisi', true, Paywuz::isConfigured());
T::eq('Paywuz getEnv membaca mode sandbox', 'sandbox', Paywuz::getEnv());
T::eq('Verifikasi signature valid menghasilkan true', true, Paywuz::verifyWebhookSignature($payload, $validSignature));
T::eq('Verifikasi signature dengan key berbeda menghasilkan false', false, Paywuz::verifyWebhookSignature($payload, $invalidSignature));
T::eq('Verifikasi signature null/kosong menghasilkan false', false, Paywuz::verifyWebhookSignature($payload, null));
T::eq('Verifikasi signature format tidak cocok menghasilkan false', false, Paywuz::verifyWebhookSignature($payload, 'invalid_header'));

// 2. Proteksi Settings Paywuz khusus superadmin
$routesSettingsSrc = file_get_contents(__DIR__ . '/../routes/settings.php');
T::ok('Route settings menyaring PAYWUZ_API_KEY untuk non-superadmin',
    strpos($routesSettingsSrc, 'if (!$isSuper)') !== false
    && strpos($routesSettingsSrc, 'unset(') !== false
    && strpos($routesSettingsSrc, "'PAYWUZ_API_KEY'") !== false);
T::ok('Route settings melarang non-superadmin menulis PAYWUZ_API_KEY',
    strpos($routesSettingsSrc, 'array_diff($allowed, [') !== false
    && strpos($routesSettingsSrc, "'PAYWUZ_API_KEY'") !== false);

// 3. Route billing dan webhook terdaftar
$apiSrc = file_get_contents(__DIR__ . '/../api.php');
T::ok('billing webhook ada di publicPaths api.php', strpos($apiSrc, "'/api/v1/billing/webhook'") !== false);
T::ok('routes/billing.php di-require di api.php', strpos($apiSrc, "'billing'") !== false);

// 4. Modal pembayaran paywuz ada di app.html
$appHtml = file_get_contents(__DIR__ . '/../app.html');
T::ok('modalPaywuzPayment ada di app.html', strpos($appHtml, 'id="modalPaywuzPayment"') !== false);
T::ok('script paywuz_billing.js dimuat di app.html', strpos($appHtml, 'paywuz_billing.js') !== false);

T::summary();
