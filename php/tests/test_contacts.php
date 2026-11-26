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

// --- pesan masuk: hanya chat LANGSUNG ke device ---------------------------
//
// Pesan di grup punya sender_jid personal. Kalau itu disimpan, semua peserta
// grup tampil sebagai "Pesan Masuk" padahal tidak pernah chat ke device.
$dev = Repo::devices()->create([
    'device_code' => 'test_contact_' . bin2hex(random_bytes(4)),
    'name' => 'Uji Kontak', 'phone_number' => null, 'created_by' => null,
]);
$devId = (int) $dev['id'];
register_shutdown_function(static function () use ($devId): void {
    Db::query('DELETE FROM devices WHERE id = ?', [$devId]);
});

$pD = $base . '4';
$pE = $base . '5';
register_shutdown_function(static function () use ($pD, $pE): void {
    Db::query('DELETE FROM contacts WHERE phone_number IN (?, ?)', [$pD, $pE]);
});
$jidD = $pD . '@s.whatsapp.net';
$jidE = $pE . '@s.whatsapp.net';

$repo->recordIncoming($jidD, '120363000000000000@g.us', 'Dodi Grup', $pD, $devId);
$rowD = Db::fetchOne('SELECT * FROM contacts WHERE jid = ?', [$jidD]);
T::ok('pesan di grup tidak membuat kontak pribadi', $rowD === null);

$repo->recordIncoming($jidE, $jidE, 'Eka Langsung', $pE, $devId);
$rowE = Db::fetchOne('SELECT * FROM contacts WHERE jid = ?', [$jidE]);
T::eq('chat langsung tersimpan sebagai pesan masuk', 'whatsapp', $rowE['source'] ?? null);
T::eq('device penerima tercatat', $devId, (int) ($rowE['device_id'] ?? 0));

// Peserta grup lama (dari sebelum perbaikan) ditandai 'group' dan tersembunyi.
// Begitu dia chat langsung, sumbernya naik jadi pesan masuk.
Db::query("UPDATE contacts SET source = 'group', device_id = NULL WHERE jid = ?", [$jidE]);
$hidden = $repo->list(['search' => $pE, 'personal' => '1']);
T::eq('sumber group tidak tampil di Contact Management', 0, count($hidden['items']));
$repo->recordIncoming($jidE, $jidE, '', $pE, $devId);
$rowE2 = Db::fetchOne('SELECT source, device_id FROM contacts WHERE jid = ?', [$jidE]);
T::eq('chat langsung menaikkan group -> pesan masuk', 'whatsapp', $rowE2['source'] ?? null);
T::eq('device diisi kalau sebelumnya kosong', $devId, (int) ($rowE2['device_id'] ?? 0));

$shown = $repo->list(['search' => $pE, 'personal' => '1']);
T::eq('list menyertakan nama device', 'Uji Kontak', $shown['items'][0]['device_name'] ?? null);

// Blast mencatat device pengirim, tapi tidak menimpa device yang sudah ada.
$repo->saveFromBlast([['phone' => $pE, 'name' => '']], 999999);
$rowE3 = Db::fetchOne('SELECT device_id FROM contacts WHERE jid = ?', [$jidE]);
T::eq('blast tidak menimpa device kontak lama', $devId, (int) ($rowE3['device_id'] ?? 0));

// --- @lid: nomor wajib tampil, satu orang satu kontak ---------------------
$pF  = $base . '6';
$lid = random_int(10000000, 99999999) . '0001@lid';
register_shutdown_function(static function () use ($pF, $lid): void {
    Db::query('DELETE FROM contacts WHERE phone_number = ? OR jid = ?', [$pF, $lid]);
});

// Baris @lid lama dari sebelum nomor bisa dibaca: tanpa nomor, blacklist.
Db::query("INSERT INTO contacts (jid, phone_number, display_name, is_group, source, is_blacklisted, created_at, updated_at)
           VALUES (?, NULL, 'Fani Lid', 0, 'whatsapp', 1, NOW(), NOW())", [$lid]);
$noPhone = $repo->list(['search' => 'Fani Lid', 'personal' => '1']);
T::eq('kontak tanpa nomor tidak tampil di Contact Management', 0, count($noPhone['items']));

$repo->recordIncoming($lid, $lid, 'Fani', $pF, $devId);
$rowF = Db::fetchOne('SELECT * FROM contacts WHERE phone_number = ?', [$pF]);
T::eq('kontak disimpan dengan JID nomor, bukan @lid', $pF . '@s.whatsapp.net', $rowF['jid'] ?? null);
T::eq('baris @lid lama dipindah, bukan diduplikasi', null,
    Db::fetchOne('SELECT id FROM contacts WHERE jid = ?', [$lid]));
T::eq('blacklist ikut terbawa', 1, (int) ($rowF['is_blacklisted'] ?? 0));
$shownF = $repo->list(['search' => $pF, 'personal' => '1']);
T::eq('setelah nomor terbaca, kontak tampil', 1, count($shownF['items']));

// Blast ke nomor yang sama tidak membuat baris kedua.
$repo->saveFromBlast([['phone' => $pF, 'name' => '']], $devId);
T::eq('satu orang satu kontak', 1,
    (int) Db::fetchValue('SELECT COUNT(*) FROM contacts WHERE phone_number = ?', [$pF]));

// --- hapus ---------------------------------------------------------------------
$repo->delete((int) $rowA['id']);
T::eq('hapus kontak', null, $repo->findById((int) $rowA['id']));

// ---------------------------------------------------------------------------
// Kategori kontak bisa ditambah dari dashboard (disimpan di database).
// ---------------------------------------------------------------------------
T::group('Kategori kontak bisa ditambah');

$labelUji = 'Uji Kat ' . bin2hex(random_bytes(2));
$hasilBuat = Repo::contacts()->createCategory($labelUji);
T::eq('kategori baru berhasil dibuat', true, $hasilBuat['ok'] ?? false);
$nilaiUji = (string) ($hasilBuat['value'] ?? '');

$daftarKat = array_column(Repo::contacts()->categories(), 'value');
T::ok('kategori baru muncul di daftar', in_array($nilaiUji, $daftarKat, true));
T::ok('kategori bawaan tetap ada', in_array('pelanggan', $daftarKat, true) && in_array('lainnya', $daftarKat, true));
T::eq('nama yang sama ditolak (tidak dobel)', false, Repo::contacts()->createCategory($labelUji)['ok'] ?? true);
T::eq('nama kosong ditolak', false, Repo::contacts()->createCategory('   ')['ok'] ?? true);

Db::query('DELETE FROM contact_categories WHERE value = ?', [$nilaiUji]);

// ---------------------------------------------------------------------------
// Hapus kategori: ditolak kalau masih dipakai kontak, dan kategori bawaan tidak bisa dihapus.
// ---------------------------------------------------------------------------
T::group('Kategori: detail dan hapus');

$namaHapus = 'Uji Hapus ' . bin2hex(random_bytes(2));
$katHapus = Repo::contacts()->createCategory($namaHapus);
$nilaiHapus = (string) ($katHapus['value'] ?? '');
$telpHapus = '62899' . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
Repo::contacts()->createManual($telpHapus, 'Uji Pemakai', $nilaiHapus);

$barisHapus = null;
foreach (Repo::contacts()->categories() as $k) { if ($k['value'] === $nilaiHapus) { $barisHapus = $k; } }
T::eq('detail kategori: jumlah kontak yang memakai = 1', 1, (int) ($barisHapus['usage'] ?? -1));
T::eq('detail kategori: kategori buatan bukan bawaan', false, (bool) ($barisHapus['is_default'] ?? true));

$tolakDipakai = Repo::contacts()->deleteCategory($nilaiHapus);
T::eq('kategori yang masih dipakai kontak ditolak', 'in_use', $tolakDipakai['code'] ?? null);

Db::query('DELETE FROM contacts WHERE phone_number = ?', [$telpHapus]);
$hapusOk = Repo::contacts()->deleteCategory($nilaiHapus);
T::eq('kategori tanpa pemakai bisa dihapus', true, $hapusOk['ok'] ?? false);
T::ok('kategori hilang dari daftar setelah dihapus',
    !in_array($nilaiHapus, array_column(Repo::contacts()->categories(), 'value'), true));

T::eq('kategori bawaan tidak bisa dihapus', 'default', Repo::contacts()->deleteCategory('pelanggan')['code'] ?? null);
T::eq('kategori yang tidak ada: not_found', 'not_found', Repo::contacts()->deleteCategory('tidak_ada_sama_sekali')['code'] ?? null);

// Impor dari laporan: nomor baru dibuat, nomor yang sudah ada diperbarui
// tanpa mengosongkan nama atau kategori yang sudah terisi.
T::group('Import kontak dari laporan (importUpsert)');
$pD = $base . '4';
$jidD = $pD . '@s.whatsapp.net';
register_shutdown_function(static function () use ($pD): void {
    Db::query('DELETE FROM contacts WHERE phone_number = ?', [$pD]);
});
$now = date('Y-m-d H:i:s');

$hasil1 = $repo->importUpsert($pD, $jidD, 'Budi', 'pelanggan', $now, null);
T::eq('nomor baru: hasil imported', 'imported', $hasil1);
$baris = Db::fetchOne('SELECT display_name, category, source FROM contacts WHERE phone_number = ?', [$pD]) ?? [];
T::eq('nomor baru: nama tersimpan', 'Budi', $baris['display_name'] ?? '');
T::eq('nomor baru: source import', 'import', $baris['source'] ?? '');

$hasil2 = $repo->importUpsert($pD, $jidD, '', '', $now, null);
T::eq('nomor sama: hasil updated', 'updated', $hasil2);
$baris = Db::fetchOne('SELECT display_name, category FROM contacts WHERE phone_number = ?', [$pD]) ?? [];
T::eq('nama kosong tidak menimpa', 'Budi', $baris['display_name'] ?? '');
T::eq('kategori kosong tidak menimpa', 'pelanggan', $baris['category'] ?? '');

$repo->importUpsert($pD, $jidD, 'Sinta', '', $now, null);
$baris = Db::fetchOne('SELECT display_name FROM contacts WHERE phone_number = ?', [$pD]) ?? [];
T::eq('nama baru menimpa nama lama', 'Sinta', $baris['display_name'] ?? '');

// Route impor laporan dulu memanggil Db::fetch/Db::exec yang tidak pernah ada,
// jadi setiap baris valid fatal. Guard ini menjaga pemanggilan itu tidak kembali.
$srcReports = (string) file_get_contents($root . '/routes/reports.php');
T::ok('reports.php tidak memanggil Db::fetch/Db::exec', strpos($srcReports, 'Db::fetch(') === false && strpos($srcReports, 'Db::exec(') === false);
T::ok('reports.php memakai importUpsert', strpos($srcReports, 'importUpsert(') !== false);

exit(T::summary());
