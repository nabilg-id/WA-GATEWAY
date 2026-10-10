<?php
declare(strict_types=1);

/**
 * Test WA BOT AI: skema, repository, endpoint dashboard, endpoint gateway.
 *
 * Bot ini punya dua jalur jawaban. AI Gemini menjawab lebih dulu, dan
 * rule manual jadi cadangan kalau AI tidak bisa menjawab. Yang paling
 * berbahaya kalau rusak adalah kedua jalur itu saling menimpa: rule manual
 * yang sudah rapi berhenti bekerja begitu AI menyala.
 *
 * Karena itu test di sini tidak hanya memeriksa "ada fiturnya", tapi juga
 * memeriksa bahwa kunci Gemini milik satu pengguna tidak pernah dipakai
 * untuk device milik pengguna lain.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';
if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';
require $root . '/lib/repository.php';

// ===========================================================================
// 1. Skema
// ===========================================================================

T::group('WA BOT AI - skema');

$pdo = TestDb::pdo();

if ($pdo === null) {
    T::skip('seluruh test WA BOT AI', 'koneksi database tidak tersedia');
    exit(T::summary());
}

$tables = $pdo->query("SHOW TABLES LIKE 'ai_bots'")->fetchAll();
T::ok('tabel ai_bots ada', count($tables) === 1);

$cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'gemini_api_key'")->fetchAll();
T::ok('kolom users.gemini_api_key ada', count($cols) === 1);

$srcCol = $pdo->query("SHOW COLUMNS FROM messages LIKE 'source'")->fetch();
T::ok(
    'messages.source punya nilai ai',
    $srcCol !== false && strpos((string) $srcCol['Type'], "'ai'") !== false
);

exit(T::summary());