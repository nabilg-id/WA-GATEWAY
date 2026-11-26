<?php
declare(strict_types=1);

/**
 * Unit test modul Xlsx - tulis dan baca .xlsx tanpa library.
 *
 * Latar: import jadwal dan ekspor riwayat memakai .xlsx asli. Dulu semua
 * formatnya CSV, karena .xlsx (ZIP + XML) tidak bisa dibaca di browser tanpa
 * library - dan `CLAUDE.md` melarang menambah dependency. Side PHP sudah
 * punya ZipArchive dan SimpleXMLElement, jadi sisi server cukup.
 *
 * Yang paling rawan di modul ini: **posisi kolom**. Kalau reader memakai
 * urutan kemunculan sel, satu sel kosong di tengah akan menggeser semua
 * kolom setelahnya ke kiri - nomor HP bisa masuk ke kolom pesan, dan import
 * akan gagal dengan pesan yang tidak menunjuk masalahnya. Test round-trip di
 * bawah sengaja menyisipkan sel kosong di tengah.
 *
 * Dan: teks WhatsApp BRUTAL. Koma, kutip, baris baru, `&`, `<` - semuanya
 * harus utuh. Kalau salah satu pecah, operator melihat data yang berbeda dari
 * yang dia isi.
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
require $root . '/lib/xlsx.php';
require $root . '/lib/repository.php';

/**
 * Rakit file .xlsx dari XML worksheet yang ditulis manual.
 *
 * Dipakai test yang harus meniru file Excel sungguhan, termasuk sel kosong
 * yang DIHAPUS dari XML - bentuk yang tidak pernah dihasilkan Xlsx::write.
 *
 * @param array<int, string> $barisXml isi tiap <row>
 */
function xlsx_dengan_sel_bolong(array $barisXml): string
{
    // Sheet kosong harus tetap punya satu worksheet; kalau tidak, file yang
    // dihasilkan bukan spreadsheet yang valid.
    if ($barisXml === []) {
        $barisXml = ['<c r="A1" t="inlineStr"><is><t></t></is></c>'];
    }

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="' . Xlsx::NS . '"><sheetData>';
    $r = 1;
    foreach ($barisXml as $isi) {
        $sheet .= '<row r="' . $r . '">' . $isi . '</row>';
        $r++;
    }
    $sheet .= '</sheetData></worksheet>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx_raw_');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="' . Xlsx::NS . '"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Jadwal" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();

    $out = (string) file_get_contents($tmp);
    @unlink($tmp);

    return $out;
}

// ===========================================================================
T::group('Xlsx::isXlsx - file mana yang boleh lewat');

$sample = Xlsx::write(['S' => [['a']]]);
T::ok('file xlsx dikenali', Xlsx::isXlsx($sample) === true,
    'tidak dikenali sebagai zip');

foreach ([
    ['teks csv', 'nomor,pesan'],
    ['string kosong', ''],
    ['json', '{"a":1}'],
    ['saya csv yang biasa', "nomor,pesan\r\n0812,Halo"],
] as [$label, $val]) {
    T::ok($label . ' bukan xlsx', Xlsx::isXlsx($val) === false, 'salah dikenali');
}

// ===========================================================================
T::group('Xlsx round-trip - nilai utuh setelah tulis lalu baca');

$sumber = [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'Halo kak, promo hari ini', '2026-10-10', '09:00'],
    ['081298765432', 'Promo,koma di dalam', '2026-10-10', '09:01'],
];

[$nama, $balik] = Xlsx::read(Xlsx::write(['Jadwal' => $sumber]));

T::eq('nama sheet terbaca', 'Jadwal', $nama);
T::eq('jumlah baris', 3, count($balik));
T::eq('header utuh', ['nomor', 'pesan', 'tanggal', 'jam'], $balik[0]);
T::eq('nomor utuh', '081234567890', $balik[1][0]);
T::eq('pesan berkoma utuh', 'Halo kak, promo hari ini', $balik[1][1]);
T::eq('koma tidak memecah kolom', 'Promo,koma di dalam', $balik[2][1]);

// Baris kedua harus tetap punya 4 kolom - kalau reader menggeser kolom,
// nilai setelah sel kosong akan pindah ke kolom yang salah.
T::eq('baris data punya 4 kolom', 4, count($balik[1]));
T::eq('baris kedua punya 4 kolom', 4, count($balik[2]));

// ===========================================================================
T::group('Xlsx round-trip - teks yang biasanya merusak file');

// Setiap kasus adalah bentuk yang benar-benar muncul di pesan WhatsApp.
$berat = [
    ['tipe', 'isi'],
    ['baris baru', "Halo kak\npromo hari ini"],
    ['kutip ganda', 'dia bilang "halo"'],
    ['kutip di awal', '"mulai dengan kutip'],
    ['karakter xml', 'a & b < c > d'],
    ['pakai strip', '5 - 10 - 50%'],
    ['emoji', 'promo hari ini 🎉🔥'],
    ['sudah di-quote', 'sudah "escaped" jadi satu'],
];

[$nama2, $balik2] = Xlsx::read(Xlsx::write(['Data' => $berat]));
foreach ($berat as $i => $row) {
    if ($i === 0) {
        continue;
    }
    T::eq('utuh: ' . $row[0], $row[1], (string) ($balik2[$i][1] ?? '(hilang)'));
}

// ===========================================================================
T::group('Xlsx round-trip - sel kosong TIDAK boleh menggeser kolom');

// Ini bug yang paling mungkin terjadi dan paling sulit dibaca dariPesan
// errornya. Sel kosong di tengah harus tetap menjadi kolom kosong.
$bolong = [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', '', '2026-10-10', '09:00'],   // pesan kosong
    ['', 'isi tanpa nomor', '2026-10-10', '09:00'], // nomor kosong
    ['081298765432', 'ada isinya', '', '09:00'],   // tanggal kosong
];

[, $hasilBolong] = Xlsx::read(Xlsx::write(['S' => $bolong]));

T::eq('jumlah baris', 4, count($hasilBolong));
T::eq('pesan kosong tetap di kolom 1', '', (string) $hasilBolong[1][1]);
T::eq('kolom setelah sel kosong tidak bergeser',
    '2026-10-10', (string) $hasilBolong[1][2]);
T::eq('nomor kosong tidak menggeser isi', 'isi tanpa nomor',
    (string) $hasilBolong[2][1]);
T::eq('kolom terakhir tetap jam', '09:00', (string) $hasilBolong[2][3]);
T::eq('tanggal kosong tidak menggeser jam', '09:00',
    (string) $hasilBolong[3][3]);
T::eq('setiap baris tetap 4 kolom', 4, count($hasilBolong[3]));

// Baris yang benar-benar kosong di tengah harus ada, tapi tidak boleh
// menghapus baris-baris setelahnya.
$denganBarisKosong = [
    ['nomor', 'pesan'],
    ['081234567890', 'pertama'],
    [],
    ['081298765432', 'terakhir'],
];
[, $denganKosong] = Xlsx::read(Xlsx::write(['S' => $denganBarisKosong]));
T::eq('baris kosong tidak menghapus baris setelahnya', 4, count($denganKosong));
T::eq('isi baris terakhir tetap di baris keempat', 'terakhir',
    (string) ($denganKosong[3][1] ?? '(hilang)'));

// --- VERSI YANG BENAR-BENAR MENYAKSI ---
//
// Test di atas memakai file dari Xlsx::write, dan file itu SELALU menulis
// <c r="A1"> untuk setiap sel termasuk yang kosong. Urutan kemunculan masih
// sama dengan posisi kolom, jadi test itu tidak bisa membedakan reader yang
// benar dari yang salah.
//
// Excel yang sesungguhnya TIDAK begitu: sel kosong dihapus seluruhnya dari
// XML. Baris yang kolom A dan B kosong tapi C berisi hanya punya <c r="C2">.
//
// Kalau reader memakai urutan kemunculan, "isi tanpa nomor" akan terbaca
// sebagai kolom nomor, dan nomor tersebut masuk ke kolom pesan. Import gagal
// dengan pesan yang sama sekali tidak menunjuk masalahnya.
$sparse = sys_get_temp_dir() . '/xlsx_sparse_' . bin2hex(random_bytes(3)) . '.xlsx';
file_put_contents($sparse, xlsx_dengan_sel_bolong([
    '<c r="A1" t="inlineStr"><is><t>nomor</t></is></c>'
    . '<c r="B1" t="inlineStr"><is><t>pesan</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>tanggal</t></is></c>',
    // A2 dan B2 TIDAK ADA - persis seperti yang ditulis Excel.
    '<c r="C2" t="inlineStr"><is><t>2026-10-10</t></is></c>',
    '<c r="A3" t="inlineStr"><is><t>081234567890</t></is></c>'
    . '<c r="B3" t="inlineStr"><is><t>ada isinya</t></is></c>',
    '<c r="A4" t="inlineStr"><is><t>081298765432</t></is></c>'
    . '<c r="C4" t="inlineStr"><is><t>2026-10-12</t></is></c>',
]));

[, $sparseBaca] = Xlsx::read((string) file_get_contents($sparse));
@unlink($sparse);

T::eq('baris dengan sel awal yang hilang: kolom pesan kosong',
    '', (string) ($sparseBaca[1][1] ?? '(hilang)'));
T::eq('kolom tanggal tidak bergeser ke kolom pesan',
    '2026-10-10', (string) ($sparseBaca[1][2] ?? '(hilang)'));
T::eq('baris biasa tidak terpengaruh', 'ada isinya',
    (string) ($sparseBaca[2][1] ?? '(hilang)'));
T::eq('baris terakhir: tanggal ada, jam tidak menggeser apa pun',
    '2026-10-12', (string) ($sparseBaca[3][2] ?? '(hilang)'));
T::eq('jumlah kolom baris paling pendek ikut benar', 3,
    count($sparseBaca[3] ?? []));

// ===========================================================================
T::group('Xlsx - banyak baris dan banyak kolom');

// Batas import 500 baris, jadi 600 baris harus utuh. Ini yang akan terjadi
// kalau user mengimpor file besar - bukan kasus tepi.
$banyak = [['kolom1', 'kolom2', 'kolom3']];
for ($i = 1; $i <= 600; $i++) {
    $banyak[] = ['a' . $i, 'b' . $i, 'c' . $i];
}
[, $hasilBanyak] = Xlsx::read(Xlsx::write(['S' => $banyak]));
T::eq('601 baris (600 data + header)', 601, count($hasilBanyak));
T::eq('baris terakhir benar', 'c600', (string) $hasilBanyak[600][2]);
T::eq('baris tengah benar', 'b300', (string) $hasilBanyak[300][1]);

// Kolom melewati Z (huruf ke-26) - referensi sel harus jadi AA, AB, dst.
$lebar = [array_fill(0, 30, 'x')];
[, $hasilLebar] = Xlsx::read(Xlsx::write(['S' => $lebar]));
T::eq('30 kolom utuh', 30, count($hasilLebar[0]));

// ===========================================================================
T::group('Xlsx::read - file rusak ditolak dengan pesan yang terbaca');

// Bukan ZIP sama sekali - ini yang terjadi kalau user salah pilih file.
$threw = null;
try {
    Xlsx::read('ini bukan file zip sama sekali');
} catch (Throwable $e) {
    $threw = $e;
}
T::ok('file bukan zip ditolak', $threw !== null, 'tidak melempar');
T::ok('pesan menyebut zip',
    $threw !== null && stripos($threw->getMessage(), 'zip') !== false,
    $threw === null ? '(tidak melempar)' : $threw->getMessage());

// ZIP sungguhan tapi bukan spreadsheet (misal .docx).
$pDoc = sys_get_temp_dir() . '/xlsx_dok_' . bin2hex(random_bytes(3)) . '.zip';
$zip  = new ZipArchive();
$zip->open($pDoc, ZipArchive::CREATE);
$zip->addFromString('word/document.xml', '<w:document/>');
$zip->close();
$threw = null;
try {
    Xlsx::read((string) file_get_contents($pDoc));
} catch (Throwable $e) {
    $threw = $e;
}
T::ok('zip tanpa workbook ditolak', $threw !== null, 'tidak melempar');
T::ok('pesan menyebut workbook',
    $threw !== null && stripos($threw->getMessage(), 'workbook') !== false,
    $threw === null ? '(tidak melempar)' : $threw->getMessage());
@unlink($pDoc);

// XML yang rusak - harus exception, bukan PHP warning lalu array aneh.
$pXml = sys_get_temp_dir() . '/xlsx_rusak_' . bin2hex(random_bytes(3)) . '.xlsx';
$zip  = new ZipArchive();
$zip->open($pXml, ZipArchive::CREATE);
$zip->addFromString('[Content_Types].xml', '<Types');
$zip->addFromString('xl/workbook.xml',
    '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheets><sheet name="S" sheetId="1"/></sheets></workbook>');
$zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet><sheetData><row r="1">');
$zip->close();
$threw = null;
try {
    Xlsx::read((string) file_get_contents($pXml));
} catch (Throwable $e) {
    $threw = $e;
}
T::ok('xml rusak ditolak', $threw !== null, 'tidak melempar');
@unlink($pXml);

// String kosong harus ditolak, bukan menghasilkan sheet kosong yang lolos.
$threw = null;
try {
    Xlsx::read('');
} catch (Throwable $e) {
    $threw = $e;
}
T::ok('string kosong ditolak', $threw !== null, 'tidak melempar');

// ===========================================================================
T::group('Xlsx::write - input tidak wajar tidak bikin fatal');

// File dari database bisa berisi null, angka, atau array. Penulis tidak boleh
// berhenti di tengah - kalau sampai, file .xlsx yang dihasilkan rusak dan
// operator tidak tahu kenapa.
$aneh = [
    ['a', 'b', 'c'],
    [null, 123, 1.5],
    ['k SIR', 0, ''],
    [true, false, 'teks'],
];
$threw = null;
try {
    $bin = Xlsx::write(['S' => $aneh]);
    [, $hasilAneh] = Xlsx::read($bin);
} catch (Throwable $e) {
    $threw = $e;
}
T::ok('nilai aneh tidak melempar', $threw === null,
    $threw === null ? '' : $threw->getMessage());
T::eq('semua baris tetap ada', 4, count($hasilAneh ?? []));
T::eq('null jadi string kosong', '', (string) ($hasilAneh[1][0] ?? 'x'));
T::eq('angka jadi teks', '123', (string) ($hasilAneh[1][1] ?? 'x'));
T::eq('float jadi teks', '1.5', (string) ($hasilAneh[1][2] ?? 'x'));

// Sheet kosong harus menghasilkan file yang valid, bukan rusak.
$threw = null;
try {
    Xlsx::write([]);
    Xlsx::write(['S' => []]);
} catch (Throwable $e) {
    $threw = $e;
}
T::ok('sheet kosong tidak melempar', $threw === null,
    $threw === null ? '' : $threw->getMessage());

// ===========================================================================
T::group('Xlsx::write - nama sheet liar dibersihkan');

// Excel menolak nama sheet yang memuat []:*?/\ - dan operator bisa saja
// menaruh nama device di situ. Nama jadi rusak = file tidak bisa dibuka.
$namaAneh = Xlsx::write(['Sheet[1]:lt/bs?lt*' => [['a']]]);
$bin = Xlsx::write(['Paling/Lama*?[]:' => [['a', 'b']]]);
T::ok('nama sheet aneh tidak membuat file rusak',
    Xlsx::isXlsx($bin) === true, 'bukan PK zip');
[, $hasilNama] = Xlsx::read($bin);
T::eq('data tetap terbaca meski nama dibersihkan', 'a', (string) $hasilNama[0][0]);

// ===========================================================================
T::group('MessageRepo::exportXlsx - ekspor riwayat jadi .xlsx');

// Diuji lewat file yang dihasilkan, bukan lewat nilai balik internal: yang
// penting file-nya benar-benar bisa dibuka Excel dan isinya utuh.
if (!TestDb::available()) {
    T::skip('ekspor riwayat', 'koneksi MySQL gagal');
} else {
    Db::connect($CFG['db']);
    $pdo = TestDb::pdo();

    $devCode = 'zz_xlsx_exp';
    $pdo->prepare('DELETE FROM messages WHERE device_id IN (SELECT id FROM devices WHERE device_code = ?)')
        ->execute([$devCode]);
    $pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$devCode]);
    $pdo->prepare(
        'INSERT INTO devices (device_code, name, status, created_at) VALUES (?, ?, ?, NOW())'
    )->execute([$devCode, 'Uji Ekspor', 'connected']);
    $devId = (int) $pdo->query(
        'SELECT id FROM devices WHERE device_code = ' . $pdo->quote($devCode)
    )->fetchColumn();

    // Teks dengan koma, kutip, dan karakter XML - bentuk yang benar-benar
    // muncul di pesan WhatsApp dan yang paling mudah merusak format file.
    $teksUji = 'Halo "kak", promo 5% & <hemat> hari ini';

    $pdo->prepare(
        'INSERT INTO messages (device_id, direction, sender_jid, chat_jid,
                               sender_phone, sender_name, text, message_type,
                               source, status, created_at)
         VALUES (?, "out", "628@s.whatsapp.net", "628@s.whatsapp.net",
                 "628123456789", "Nabil", ?, "text", "manual", "sent", NOW())'
    )->execute([$devId, $teksUji]);
    $msgId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO messages (device_id, direction, sender_jid, chat_jid,
                               sender_phone, sender_name, text, message_type,
                               source, status, created_at)
         VALUES (?, "in", "628998@s.whatsapp.net", "628998@s.whatsapp.net",
                 "628998877665", "Budi", "Halo juga", "text",
                 "bot", "received", NOW())'
    )->execute([$devId]);
    $msgId2 = (int) $pdo->lastInsertId();

    $bin = Repo::messages()->exportXlsx(['device_id' => $devId]);

    T::ok('hasil adalah biner zip', Xlsx::isXlsx($bin),
        'bukan PK zip - mungkin masih csv');
    T::ok('bukan teks csv', strpos($bin, 'id,waktu') === false,
        'masih menghasilkan csv');
    T::ok('bukan json', strpos($bin, '{"success"') === false, 'terbungkus json');

    [$sheet, $baris] = Xlsx::read($bin);

    T::eq('satu sheet', 'Riwayat', $sheet);
    T::eq('header punya 14 kolom', 14, count($baris[0]));
    T::eq('kolom pertama id', 'id', $baris[0][0]);
    T::eq('kolom waktu', 'waktu', $baris[0][1]);
    T::eq('kolom device', 'device', $baris[0][2]);
    T::eq('kolom arah', 'arah', $baris[0][3]);
    T::eq('kolom sumber', 'sumber', $baris[0][4]);
    T::eq('kolom status', 'status', $baris[0][5]);
    T::eq('kolom pengirim', 'pengirim_jid', $baris[0][6]);
    T::eq('kolom nomor', 'nomor', $baris[0][7]);
    T::eq('kolom nama', 'nama', $baris[0][8]);
    T::eq('kolom tipe', 'tipe', $baris[0][9]);
    T::eq('kolom is_reply', 'is_reply', $baris[0][10]);
    T::eq('kolom teks', 'teks', $baris[0][11]);
    T::eq('kolom chat', 'chat', $baris[0][12]);
    T::eq('kolom jenis_chat', 'jenis_chat', $baris[0][13]);

    // Dua pesan uji harus ada, newest first (list() mengurutkan DESC).
    T::eq('tiga baris: header + dua pesan', 3, count($baris));

    $teks = '';
    foreach ($baris as $b) {
        if ((int) $b[0] === $msgId) {
            $teks = (string) $b[11];
        }
    }
    T::eq('teks pesan utuh: koma, kutip, & dan <>',
        $teksUji, $teks);

    // Arah harus diterjemahkan ke bahasa manusia, bukan 'in'/'out' mentah.
    $arah = '';
    foreach ($baris as $b) {
        if ((int) $b[0] === $msgId2) {
            $arah = (string) $b[3];
        }
    }
    T::eq('arah "in" jadi masuk', 'masuk', $arah);

    // Jenis chat: personal harus 'kontak', bukan '@s.whatsapp.net' mentah.
    $jenis = '';
    foreach ($baris as $b) {
        if ((int) $b[0] === $msgId2) {
            $jenis = (string) $b[13];
        }
    }
    T::eq('jenis chat personal jadi kontak', 'kontak', $jenis);

    // Grup harus terdeteksi juga - ini yang membedakan dua kolom terakhir.
    $pdo->prepare(
        'INSERT INTO messages (device_id, direction, sender_jid, chat_jid,
                               sender_phone, sender_name, text, message_type,
                               source, status, created_at)
         VALUES (?, "in", "628998@g.us", "628998-1600@g.us",
                 NULL, "Grup Uji", "Halo grup", "text",
                 "manual", "received", NOW())'
    )->execute([$devId]);
    $grupId = (int) $pdo->lastInsertId();

    $binGrup = Repo::messages()->exportXlsx(['device_id' => $devId]);
    [, $barisGrup] = Xlsx::read($binGrup);
    // Program hanya untuk chat personal: pesan grup TIDAK ikut diekspor.
    // (Dulu test ini memastikan grup diberi label 'grup'; sekarang grup dibuang.)
    $jenisGrup = '';
    $adaGrup = false;
    foreach ($barisGrup as $b) {
        if ((int) $b[0] === $grupId) {
            $adaGrup = true;
            $jenisGrup = (string) $b[13];
        }
    }
    T::eq('pesan grup tidak ikut ekspor', false, $adaGrup);

    // Filter harus benar-benar dipakai: pesan device lain tidak boleh bocor
    // ke file. Ini yang membuat "Export semua" tidak diam-diam menggabungkan
// pesan dari device yang tidak sengaja dipilih.
    $pdo->prepare(
        'INSERT INTO messages (device_id, direction, sender_jid, chat_jid,
                               text, message_type, source, status, created_at)
         VALUES (NULL, "in", "628777@s.whatsapp.net", "628777@s.whatsapp.net",
                 "pesan tanpa device", "text", "manual", "received", NOW())'
    )->execute();
    $tanpaDevId = (int) $pdo->lastInsertId();

    [, $barisFilter] = Xlsx::read(Repo::messages()->exportXlsx(['device_id' => $devId]));
    $bocor = false;
    foreach ($barisFilter as $b) {
        if ((int) $b[0] === $tanpaDevId) {
            $bocor = true;
        }
    }
    T::ok('pesan tanpa device tidak ikut diekspor', !$bocor,
        'pesan tanpa device bocor ke file');

    // Ekspor tanpa filter harus mengambil semuanya, termasuk yang tanpa device.
    [, $barisSemua] = Xlsx::read(Repo::messages()->exportXlsx([]));
    $adaSemua = false;
    foreach ($barisSemua as $b) {
        if ((int) $b[0] === $tanpaDevId) {
            $adaSemua = true;
        }
    }
    T::ok('export tanpa filter mengambil pesan tanpa device', $adaSemua,
        'pesan tanpa device hilang dari export total');

    // Bersihkan.
    foreach ([$msgId, $msgId2, $grupId, $tanpaDevId] as $mid) {
        $pdo->prepare('DELETE FROM messages WHERE id = ?')->execute([$mid]);
    }
    $pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$devCode]);
}

// ===========================================================================
exit(T::summary());