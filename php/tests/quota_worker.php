<?php
declare(strict_types=1);

/**
 * Worker untuk test_quota_concurrency.php. Dijalankan sebagai proses PHP sendiri,
 * jadi punya koneksi database sendiri. Argumen: id admin, username operator.
 * Hasilnya dicetak sebagai JSON ke stdout.
 */

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';

Db::connect($CFG['db']);

$adminId  = (int) ($argv[1] ?? 0);
$username = (string) ($argv[2] ?? '');
$hasil    = Auth::buatOperatorBerkuota(['id' => $adminId], $username, 'password123', '', []);

echo json_encode(['ok' => (bool) ($hasil['ok'] ?? false), 'kuota' => (int) ($hasil['kuota'] ?? 0)]);
