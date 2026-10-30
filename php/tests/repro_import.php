<?php
/**
 * Reproduce import WA Schedule dengan template_id.
 * Jalankan: php php/tests/repro_import.php
 */
declare(strict_types=1);

require_once __DIR__ . '/harness.php';

$jar = __DIR__ . '/cookies.txt';
@unlink($jar);

$r = Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $WAGW_TEST_USER ?? 'admin',
    'password' => $WAGW_TEST_PASS ?? '',
]);

echo "LOGIN: " . ($r['code'] ?? 0) . " " . substr((string) $r['body'], 0, 200) . "\n\n";

$payload = [
    'device_code' => 'nabil',
    'rows'        => [
        ['nomor' => '0895405330035'],
        ['nomor' => '089526313580'],
        ['nomor' => '081231317906'],
    ],
    'start_at'    => '2026-10-14 16:30',
    'template_id' => 118,
    'delay_min_sec' => 300,
    'delay_max_sec' => 300,
];

foreach ([['dengan template_id', $payload]] as [$label, $body]) {
    $res = Http::req('POST', '/api.php/api/v1/schedules/import', $jar, $body, $csrf ?? '');
    echo "=== $label ===\nHTTP " . ($res['code'] ?? '?') . "\n" . substr((string) $res['body'], 0, 1200) . "\n\n";
}