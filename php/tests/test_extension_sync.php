<?php
declare(strict_types=1);

/**
 * Test unit untuk Ekstensi Sync (Bearer auth, bulk contacts, templates, blast report).
 */

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/ratelimit.php';
require_once __DIR__ . '/../lib/validate.php';
require_once __DIR__ . '/../lib/device_id.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/apitoken.php';
require_once __DIR__ . '/../lib/audit.php';
require_once __DIR__ . '/../lib/router.php';
require_once __DIR__ . '/../lib/repository.php';
require_once __DIR__ . '/../lib/schedule.php';
require_once __DIR__ . '/../lib/template.php';
require_once __DIR__ . '/../lib/google_auth.php';
require_once __DIR__ . '/../lib/paywuz.php';
require_once __DIR__ . '/../lib/blast_migration.php';
require_once __DIR__ . '/../lib/blast_repo.php';
require_once __DIR__ . '/../lib/campaign_dispatch.php';
require_once __DIR__ . '/../lib/maintenance.php';

final class T
{
    public static function ok(string $label, bool $condition): void
    {
        if ($condition) {
            echo "  PASS  {$label}\n";
        } else {
            echo "  FAIL  {$label}\n";
            exit(1);
        }
    }
}

echo "\n-- Extension Sync & Token Auth Tests\n";

// 1. Uji extractBearerToken via X-Extension-Key
$_SERVER['HTTP_X_EXTENSION_KEY'] = 'abcdef1234567890abcdef1234567890';
T::ok('extractBearerToken membaca X-Extension-Key', Auth::extractBearerToken() === 'abcdef1234567890abcdef1234567890');

// 2. Uji extractBearerToken via Authorization: Bearer
unset($_SERVER['HTTP_X_EXTENSION_KEY']);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer 11223344556677889900aabbccddeeff11223344556677889900aabbccddeeff';
T::ok('extractBearerToken membaca Authorization: Bearer', Auth::extractBearerToken() === '11223344556677889900aabbccddeeff11223344556677889900aabbccddeeff');

// 3. Uji extractBearerToken via query parameter ?token=
unset($_SERVER['HTTP_AUTHORIZATION']);
$_GET['token'] = 'aabbccddeeff00112233445566778899aabbccddeeff00112233445566778899';
T::ok('extractBearerToken membaca $_GET[token]', Auth::extractBearerToken() === 'aabbccddeeff00112233445566778899aabbccddeeff00112233445566778899');

// 4. Uji extractBearerToken via POST body
unset($_GET['token']);
$_POST['token'] = '99887766554433221100ffeeddccbbaa99887766554433221100ffeeddccbbaa';
T::ok('extractBearerToken membaca $_POST[token]', Auth::extractBearerToken() === '99887766554433221100ffeeddccbbaa99887766554433221100ffeeddccbbaa');
unset($_POST['token']);

// 3. Uji Router registrasi endpoint bulk contacts & extension report
$R = Router::make();
require __DIR__ . '/../routes/contacts.php';
require __DIR__ . '/../routes/blast.php';
require __DIR__ . '/../routes/schedule.php';

$ref = new ReflectionClass($R);
$prop = $ref->getProperty('routes');
$prop->setAccessible(true);
$routes = $prop->getValue($R);

$bulkContactFound = false;
$allContactFound = false;
$extReportFound = false;
$templatesFound = false;

foreach ($routes as $method => $list) {
    foreach ($list as $entry) {
        $pattern = $entry[0];
        if ($method === 'POST' && $pattern === '/api/v1/contacts/bulk') {
            $bulkContactFound = true;
        }
        if ($method === 'GET' && $pattern === '/api/v1/contacts/all') {
            $allContactFound = true;
        }
        if ($method === 'POST' && $pattern === '/api/v1/blast/extension-report') {
            $extReportFound = true;
        }
        if ($method === 'GET' && $pattern === '/api/v1/templates') {
            $templatesFound = true;
        }
    }
}

T::ok('Route POST /api/v1/contacts/bulk terdaftar', $bulkContactFound);
T::ok('Route GET /api/v1/contacts/all terdaftar', $allContactFound);
T::ok('Route POST /api/v1/blast/extension-report terdaftar', $extReportFound);
T::ok('Route GET /api/v1/templates terdaftar', $templatesFound);

echo "\nSemua pengujian Extension Sync selesai!\n";
