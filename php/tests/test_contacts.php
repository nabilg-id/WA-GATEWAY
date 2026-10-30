<?php
declare(strict_types=1);

/**
 * Test Contact Management: simpan otomatis dari Blast, sumber, kategori.
 *
 * Yang paling penting dijaga: menyimpan dari Blast TIDAK BOLEH menimpa nama
 * atau sumber kontak yang sudah ada. Operator merapikan nama di Contact
 * Management, lalu satu blast dengan nama kosong menghapus semuanya - itu
 * tidak akan pernah kelihatan sampai daftar kontak dibuka lagi.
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

T::group('Contact Management - repo');

if (TestDb::pdo() === null) {
    T::skip('seluruh test kontak', 'koneksi database tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

$repo = Repo::contacts();
$base = '62899' . random_int(1000000, 9999999);
$pA = $base . '1';
$pB = $base . '2';
$pC = $base . '3';
register_shutdown_function(static function () use ($pA, $pB, $pC): void {
    Db::query('DELETE FROM contacts WHERE phone_number IN (?, ?, ?)', [$pA, $pB, $pC]);
});

$repo->ensureColumns();
$cols = array_column(Db::fetchAll('SHOW COLUMNS FROM contacts'), 'Field');
T::ok('kolom source ada', in_array('source', $cols, true));
T::ok('kolom category ada', in_array('category', $cols, true));

$before = $repo->stats();

// --- buat manual -------------------------------------------------------------
$a = $repo->createManual($pA, 'Ana Manual', 'pelanggan');
T::eq('buat manual ok', true, $a['ok']);
T::eq('sumber manual', 'manual', $a['row']['source'] ?? null);
T::eq('kategori tersimpan', 'pelanggan', $a['row']['category'] ?? null);

$dup = $repo->createManual($pA, 'Ana Lagi', null);
T::eq('nomor yang sudah ada ditolak', false, $dup['ok']);

// --- simpan dari blast -------------------------------------------------------
$repo->saveFromBlast([
    ['phone' => $pA, 'name' => ''],          // sudah ada: nama + sumber tetap
    ['phone' => $pB, 'name' => ''],          // baru, tanpa nama
    ['phone' => $pC, 'name' => 'Cici Blast'],// baru, dengan nama
]);

$rowA = Db::fetchOne('SELECT * FROM contacts WHERE phone_number = ?', [$pA]);
T::eq('blast tidak menimpa nama kontak lama', 'Ana Manual', $rowA['display_name'] ?? null);
T::eq('blast tidak menimpa sumber kontak lama', 'manual', $rowA['source'] ?? null);

$rowB = Db::fetchOne('SELECT * FROM contacts WHERE phone_number = ?', [$pB]);
T::ok('nomor tanpa nama tetap tersimpan', $rowB !== null);
T::ok('tanpa nama disimpan NULL (tampil No Name)',
    array_key_exists('display_name', (array) $rowB) && $rowB['display_name'] === null);
T::eq('sumber blast', 'blast', $rowB['source'] ?? null);
T::eq('jid nomor pribadi', $pB . '@s.whatsapp.net', $rowB['jid'] ?? null);

$repo->saveFromBlast([['phone' => $pB, 'name' => 'Budi Diisi']]);
$rowB2 = Db::fetchOne('SELECT display_name FROM contacts WHERE phone_number = ?', [$pB]);
T::eq('blast berikutnya mengisi nama yang masih kosong', 'Budi Diisi', $rowB2['display_name'] ?? null);

// --- statistik ---------------------------------------------------------------
Db::query('UPDATE contacts SET display_name = NULL WHERE phone_number = ?', [$pB]);
$after = $repo->stats();
T::eq('total +3', 3, $after['total'] - $before['total']);
T::eq('dengan nama +2 (Ana, Cici)', 2, $after['with_name'] - $before['with_name']);
T::eq('tanpa nama +1 (pB)', 1, $after['no_name'] - $before['no_name']);

// --- list memberi tanda No Name ---------------------------------------------
$list = $repo->list(['search' => $pB, 'personal' => '1']);
T::eq('list menemukan kontak', 1, count($list['items']));
T::eq('list menandai nama fallback', true, !empty($list['items'][0]['name_is_fallback']));

// --- hapus ---------------------------------------------------------------------
$repo->delete((int) $rowA['id']);
T::eq('hapus kontak', null, $repo->findById((int) $rowA['id']));

exit(T::summary());
