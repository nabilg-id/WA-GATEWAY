<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/validate.php';

/**
 * Unit test logika sanitasi, normalisasi, dan validasi nomor telepon E.164.
 */

function normalizePhone(string $rawPhone): ?string {
    $cleanPhone = preg_replace('/\D+/', '', $rawPhone);
    if ($cleanPhone === '') {
        return null;
    }
    // Jika diawali 0 (fallback input lokal tanpa kode negara), konversi ke 62
    if (str_starts_with($cleanPhone, '0')) {
        $cleanPhone = '62' . substr($cleanPhone, 1);
    }
    // Koreksi jika terjadi duplikasi kode negara Indonesia (misal 62628... atau 6208...)
    if (str_starts_with($cleanPhone, '62628')) {
        $cleanPhone = '62' . substr($cleanPhone, 4);
    } elseif (str_starts_with($cleanPhone, '6208')) {
        $cleanPhone = '62' . substr($cleanPhone, 3);
    }
    // Standar E.164: 8-15 digit, digit pertama 1-9
    if (!preg_match('/^[1-9]\d{7,14}$/', $cleanPhone)) {
        return null;
    }
    return $cleanPhone;
}

$testCases = [
    // [input, expectedOutput, description]
    ['081234567890', '6281234567890', 'Lokal Indonesia 08xxx konversi ke 628xxx'],
    ['+62 812-3456-7890', '6281234567890', 'Format dengan spasi, strip, dan +'],
    ['6281234567890', '6281234567890', 'Format E.164 Indonesia bersih'],
    ['626281234567890', '6281234567890', 'Self-healing duplikasi kode 62628xxx'],
    ['62081234567890', '6281234567890', 'Self-healing duplikasi kode 6208xxx'],
    ['+1 (202) 555-0143', '12025550143', 'Amerika Serikat (+1)'],
    ['+60 12-345 6789', '60123456789', 'Malaysia (+60)'],
    ['+46 70 123 45 67', '46701234567', 'Swedia (+46)'],
    ['+379 1234567', '3791234567', 'Vatican City (+379, 10 digit E.164)'],
    ['+971 50 123 4567', '971501234567', 'UAE (+971)'],
    ['12345', null, 'Terlalu pendek (< 8 digit) -> ditolak'],
    ['62812345678901234', null, 'Terlalu panjang (> 15 digit) -> ditolak'],
    ['abcdefgh', null, 'Bukan angka -> ditolak'],
    ['', null, 'String kosong -> ditolak'],
];

$passed = 0;
$failed = 0;

echo "=== Menjalankan Test Logika Nomor Telepon ===\n";
foreach ($testCases as $i => [$input, $expected, $desc]) {
    $actual = normalizePhone($input);
    if ($actual === $expected) {
        echo " [PASS] #$i: $desc (input: '$input' -> '$actual')\n";
        $passed++;
    } else {
        echo " [FAIL] #$i: $desc (expected: " . var_export($expected, true) . ", got: " . var_export($actual, true) . ")\n";
        $failed++;
    }
}

echo "=============================================\n";
echo "Hasil: $passed PASS, $failed FAIL\n";

if ($failed > 0) {
    exit(1);
}
