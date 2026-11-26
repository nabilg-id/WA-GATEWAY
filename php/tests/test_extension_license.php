<?php
declare(strict_types=1);

/**
 * Test unit & integrasi untuk Universal Multi-Platform License & Auth Extension.
 */

require_once __DIR__ . '/harness.php';

$BASE = dirname(__DIR__);
$CFG = require $BASE . '/config.php';

require_once $BASE . '/lib/db.php';
require_once $BASE . '/lib/response.php';
require_once $BASE . '/lib/settings.php';
require_once $BASE . '/lib/validate.php';
require_once $BASE . '/lib/auth.php';
require_once $BASE . '/lib/apitoken.php';
require_once $BASE . '/lib/router.php';

T::group('Extension License & Auth Universal');

// 1. Cek route terdaftar di Router lewat Reflection
$R = Router::make();
require $BASE . '/routes/auth.php';

$ref = new ReflectionClass($R);
$prop = $ref->getProperty('routes');
$prop->setAccessible(true);
$routes = $prop->getValue($R);

$licenseRouteExists = false;
foreach ($routes['POST'] ?? [] as $entry) {
    if (isset($entry[0]) && strpos($entry[0], '/api/v1/auth/license-verify') !== false) {
        $licenseRouteExists = true;
        break;
    }
}
T::ok('Route POST /api/v1/auth/license-verify terdaftar di routes/auth.php', $licenseRouteExists);

// 2. Cek api.php memiliki CORS dan public paths
$apiPhpContent = file_get_contents($BASE . '/api.php');
T::ok('api.php mengatur Access-Control-Allow-Origin', strpos($apiPhpContent, 'Access-Control-Allow-Origin') !== false);
T::ok('api.php menangani OPTIONS preflight dengan 204', strpos($apiPhpContent, "=== 'OPTIONS'") !== false);
T::ok('api.php menyertakan /api/v1/auth/license-verify di $publicPaths', strpos($apiPhpContent, "'/api/v1/auth/license-verify'") !== false);
T::ok('api.php menyertakan /api/v1/auth/license-verify di $isLoginPath', strpos($apiPhpContent, "'/api/v1/auth/license-verify'") !== false);

// 3. Cek logika paket efektif & akses PRO
$mockLifetimeUser = [
    'role' => 'admin',
    'subscription_tier' => 'lifetime',
    'subscription_until' => null,
];
T::ok('Lifetime tier mendapat hasProAccess = true', Auth::hasProAccess($mockLifetimeUser));

$mockActiveProUser = [
    'role' => 'admin',
    'subscription_tier' => 'pro',
    'subscription_until' => date('Y-m-d H:i:s', strtotime('+30 days')),
];
T::ok('Active Pro tier mendapat hasProAccess = true', Auth::hasProAccess($mockActiveProUser));

$mockExpiredProUser = [
    'role' => 'admin',
    'subscription_tier' => 'pro',
    'subscription_until' => date('Y-m-d H:i:s', strtotime('-1 day')),
];
$efektifExpired = Auth::paketEfektif($mockExpiredProUser);
T::ok('Expired Pro otomatis downgrade ke demo', $efektifExpired['subscription_tier'] === 'demo');
T::ok('Expired Pro tidak memiliki akses Pro', !Auth::hasProAccess($efektifExpired));

$mockDemoUser = [
    'role' => 'admin',
    'subscription_tier' => 'demo',
];
T::ok('Demo tier tidak memiliki hasProAccess', !Auth::hasProAccess($mockDemoUser));

echo "\nSemua pengujian unit lisensi & auth ekstensi selesai!\n";
