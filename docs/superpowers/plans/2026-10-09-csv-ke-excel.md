# CSV → Excel (.xlsx) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ganti CSV/TSV dengan file `.xlsx` asli untuk import WA Schedule, ekspor Riwayat, dan Unduh Template, sambil mempertahankan CSV/TSV/paste sebagai jalur cadangan.

**Architecture:** Modul baru `php/lib/xlsx.php` menulis dan membaca `.xlsx` (ZIP + XML) dengan `ZipArchive` dan `SimpleXMLElement`, tanpa library tambahan. Import: browser mengirim file mentah sebagai base64 di body JSON, PHP mem-parsing; preview untuk `.xlsx` dihitung di server (jalur CSV/paste tetap di browser). Ekspor: PHP menulis binary `.xlsx`; template diunduh lewat route server baru.

**Tech Stack:** PHP 7.4 (ZipArchive, SimpleXMLElement, gzcompress), MySQL, JavaScript browser (FileReader.readAsDataURL), `node --test`, harness PHP sendiri.

**Spec:** `docs/superpowers/specs/2026-10-09-csv-ke-excel-design.md`

## Global Constraints

- PHP 7.4. **Jangan** memakai fitur PHP 8: named arguments, constructor promotion, `match`, nullsafe `?->`, union types.
- **Tanpa Composer.** Tidak ada dependency PHP baru. Yang dipakai: `ZipArchive`, `SimpleXMLElement`, `gzcompress` — semuanya sudah ada di XAMPP (diverifikasi).
- Node dependency **tidak boleh** bertambah. `package.json` hanya Baileys, express, dotenv, pino, qrcode.
- Semua komentar, teks UI, dan pesan commit dalam **Bahasa Indonesia**. Istilah teknis (endpoint, nama kolom, `device_code`) boleh Inggris.
- Komentar menjelaskan **kenapa**, bukan apa. Kalau kodenya sudah jelas, jangan tambahkan komentar.
- Setiap task: tulis test RED dulu, buktikan gagal, implementasi, buktikan hijau, commit.
- Setelah mengubah file di `php\`, salin ke `C:\xampp\htdocs\wa-gateway\`: `api.php`, `lib\*.php`, `routes\*.php`, `js\core\*.js`, `js\pages\*.js`, `app.html`.
- Update `CHANGELOG.md` di setiap task yang mengubah perilaku yang dilihat operator.
- Jangan pernah commit: `.env`, `php/config.php`, `php/tests/credentials.php`, `sessions/`, `auth_info_baileys/`, `*.log`, `*.png`, `*.bak`.
- Semua test CSV/TSV yang sudah ada **tetap harus jalan**. Jalur itu masih dipakai.

## Review Focus

Lima input yang paling mungkin menggigit orang yang memakai produk ini. Masing-masing dipinyai test-nya di task yang memiliki kodenya.

- **Nomor HP diketik sebagai angka di Excel.** `081234567890` bisa jadi `81234567890` (nol hilang) atau `8.12346E+10` (scientific). Harus tetap menjadi `62812314567890`, bukan ditolak.
- **Tanggal diketik sebagai tanggal di Excel.** Excel menyimpan `2026-10-10` sebagai angka `45900`. Kalau tidak dikonversi, jadwal ditolak atau — lebih buruk — dijadwalkan di tahun 1902.
- **Pesan mengandung koma, kutip, atau baris baru.** Teks WhatsApp sangat sering begini. Kolom tidak boleh terpecah, dan isi sel tidak boleh berubah saat ditulis lalu dibaca ulang.
- **Nomor ditulis dengan format Indonesia** (`0812-3456-7890`) atau dengan spasi. Harus diterima.
- **File bukan Excel sama sekali** — user salah pilih file, atau file rusak/terpotong. Pesan error harus menyebut apa yang salah, bukan fatal error atau teks kosong.

---

## Struktur File

| File | Tanggung jawab |
|---|---|
| `php/lib/xlsx.php` (baru) | Tulis + baca `.xlsx`. Tidak tahu apa itu jadwal, pesan, atau device. |
| `php/lib/schedule.php` | `itemsFromXlsx()` bridging `Xlsx::read` ke `itemsFromCells`. Header alias dan validasi tetap di sini. |
| `php/lib/repository.php` | `exportXlsx()` mengganti `exportCsv()`. |
| `php/routes/messages.php` | Route export: MIME + nama file `.xlsx`. |
| `php/routes/schedule.php` | Terima `file_base64`; route `GET /schedules/template.xlsx`. |
| `php/js/core/api.js` | `Api.blob()` untuk unduhan biner. |
| `php/js/pages/jadwal.js` | Baca `.xlsx` sebagai base64; template dari server; label UI. |
| `php/js/pages/riwayat.js` | Unduh `.xlsx`; label UI. |
| `php/tests/test_xlsx.php` (baru) | Test modul `Xlsx`. |
| `php/tests/test_xlsx_http.php` (baru) | Test integrasi import `.xlsx` + template. |

`Xlsx` tidak boleh tahu apa pun tentang jadwal. Itu yang menjaga supaya `HEADER_ALIASES` PHP tetap satu-satunya sumber kebenaran.

---

### Task 1: Modul `Xlsx::write()` dan `Xlsx::read()`

Fondasi. Semua task lain bergantung pada ini, jadi harus benar dulu.

**Files:**
- Create: `php/lib/xlsx.php`
- Create: `php/tests/test_xlsx.php`
- Modify: `php/tests/run.php` (tambah suite baru)
- Modify: `php/api.php` (baris `require_once`)

**Interfaces:**
- Consumes: tidak ada.
- Produces:
  - `Xlsx::write(array $sheets): string` — `$sheets` adalah `array<string, array<int, array<int, string>>>`: nama sheet → baris → sel (string). Mengembalikan binary `.xlsx`.
  - `Xlsx::read(string $binary): array` — mengembalikan `array{0: array<int, string>, 1: array<int, array<int,string>>}`: `[namaSheet, baris]`. Setiap sel adalah string; sel kosong adalah `''`.
  - `Xlsx::isXlsx(string $binary): bool` — true kalau byte pertama adalah `PK\x03\x04`.

- [ ] **Step 1: Tulis test yang gagal**

Buat `php/tests/test_xlsx.php`. Ikuti pola `php/tests/test_template.php` (baris 1-27): `require __DIR__ . '/harness.php'`, set `$CFG`, timezone dari config, lalu `require` lib yang dipakai. Tambahkan `require $root . '/lib/xlsx.php';` setelahnya.

Assertion wajib:

```php
T::group('Xlsx round-trip - tulis lalu baca kembali');

$rows = [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'Halo kak, promo hari ini', '2026-10-10', '09:00'],
    ['081298765432', 'Promo,koma di dalam', '2026-10-10', '09:01'],
];
[$sheetName, $back] = Xlsx::read(Xlsx::write(['Jadwal' => $rows]));
T::eq('nama sheet terbaca', 'Jadwal', $sheetName);
T::eq('jumlah baris', 3, count($back));
T::eq('sel koma tidak memecah kolom', 'Promo,koma di dalam', $back[2][1]);
```

Lalu, sebagai assertion terpisah (satu failure = satu penyebab):

- Teks dengan baris baru di dalam sel: `Halo\nkak` → utuh setelah round-trip.
- Teks non-ASCII: `Promo 50% — hari ini` → utuh.
- Kutip ganda di dalam teks: ` dia bilang "halo"` → utuh.
- Sel kosong di tengah baris: `['a', '', 'c']` → posisi tengah tetap kosong, tidak menggeser kolom.
- Baris dengan jumlah kolom berbeda-kan sudah dealt oleh padRows di Schedule, jadi **tidak** diuji di sini.
- Teks yang mengandung `&`, `<`, `>`: `a & b < c` → utuh (melindungi escaping XML).

```php
T::group('Xlsx::isXlsx');
T::ok('file xlsx dikenali', Xlsx::isXlsx(Xlsx::write(['S' => [['a']]])) === true);
T::ok('teks biasa bukan xlsx', Xlsx::isXlsx('nomor,pesan') === false);
T::ok('string kosong bukan xlsx', Xlsx::isXlsx('') === false);
```

```php
T::group('Xlsx::read - file rusak ditolak dengan pesan terbaca');

//Bukan ZIP sama sekali.
$threw = null;
try { Xlsx::read('ini bukan zip'); } catch (Throwable $e) { $threw = $e; }
T::ok('file bukan zip ditolak', $threw !== null, 'tidak melempar');
T::ok('pesan menyebut zip', $threw !== null && stripos($threw->getMessage(), 'zip') !== false,
    $threw === null ? '-' : $threw->getMessage());

// ZIP yang bukan spreadsheet (misal .docx) - punya entry, tapi tidak ada workbook.
$zip = new ZipArchive();
$p = sys_get_temp_dir() . '/xlsx_bukan_' . bin2hex(random_bytes(3)) . '.zip';
$zip->open($p, ZipArchive::CREATE);
$zip->addFromString('dokumen.xml', '<x/>');
$zip->close();
$threw = null;
try { Xlsx::read((string) file_get_contents($p)); } catch (Throwable $e) { $threw = $e; }
T::ok('zip tanpa workbook ditolak', $threw !== null, 'tidak melempar');
@unlink($p);
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_xlsx.php
```

Expected: fatal error `Class "Xlsx" not found`.

- [ ] **Step 3: Implementasikan `php/lib/xlsx.php`**

Buat class `final class Xlsx` dengan constructor private.

`Xlsx::write(array $sheets): string`

Semua sel ditulis sebagai **inline string** (`t="inlineStr"`, `<is><t>`), bukan shared string dan bukan angka. Alasannya: isi jadwal, isi riwayat, dan apa pun yang lain bisa berupa apa adanya — termasuk koma, kutip, dan baris baru — sedangkan Excel membaca inline string tanpa masalah. Konsekuensinya tanggal harus dikirim sebagai teks — itu ditangani di Task 2.

Lima part wajib dalam ZIP, semuanya string XML:

1. `[Content_Types].xml`
2. `_rels/.rels`
3. `xl/workbook.xml`
4. `xl/_rels/workbook.xml.rels`
5. `xl/worksheets/sheet1.xml`

Struktur XML persis seperti yang sudah terbukti di spike (lihat `C:\Users\ASUSOL~1\AppData\Local\Temp\opencode\spike_xlsx.php` — **jangan dihapus file itu sebelum Task 1 selesai**, itu bukti yang bekerja).

Detail yang harus benar:
- Escape XML di dalam `<t>`: `htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8')`.
- Baris diberi nomor `r`, sel diberi referensi `A1`, `B1`, dst. Kolom > Z di-handle dengan konversi nomor kolom ke huruf.
- Baris kosong di tengah **harus ditulis** sebagai `<row r="N"/>`, kalau tidak semua baris setelahnya bergeser.
- Nama sheet di-escape untuk XML dan dibersihkan dari karakter terlarang Excel (`[]:*?/\`).
- Tulis ke `php://temp`, lalu `rewind` + `stream_get_contents`. Jangan `return` string XML.

`Xlsx::read(string $binary): array`

1. Cek magic byte ZIP; kalau bukan, lempar `RuntimeException` dengan pesan yang menyebut zip.
2. `ZipArchive::open()` pada file sementara di `sys_get_temp_dir()`. **Hapus file itu di `finally`** — kalau bocor, `sys_get_temp_dir` penuh dan setiap preview gagal.
3. Baca `xl/workbook.xml` untuk nama sheet pertama. Kalau tidak ada, lempar exception yang menyebut workbook.
4. Baca `xl/worksheets/sheet1.xml` (nama sheet pertama).
5. Parse dengan `SimpleXMLElement`, daftarkan namespace
   `http://schemas.openxmlformats.org/spreadsheetml/2006/main`.
6. Untuk setiap `<c>`, ambil teks dari `<is><t>` (inline string) atau `<v>` (angka/bool). Gabungkan beberapa `<t>` dalam satu `<is>` dengan cara iterate — Excel kadang memecah teks panjang.
7. **Gunakan referensi sel `<c r="A3">` untuk menentukan kolom**, bukan urutan kemunculan. Sel kosong yang tidak punya elemen `<c>` harus tetap mengisi posisi, kalau tidak kolom akan bergeser ke kiri dan nomor bisa masuk ke kolom pesan. Ini adalah bug yang paling mungkin terjadi dan harus ada test-nya.
8. Baris pertama yang benar-benar ada = header.

`Xlsx::isXlsx(string $binary): bool` — cek 4 byte pertama `PK\x03\x04`.

- [ ] **Step 4: Jalankan test, pastikan hijau**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_xlsx.php
```

Expected: semua PASS.

- [ ] **Step 5: Mutation test — buktikan test benar-benar bekerja**

Buat file sementara yang membalik `Xlsx::read` agar mengabaikan referensi `<c r="...">` dan memakai urutan kemunculan saja. Jalankan `tests/test_xlsx.php`.

Expected: assertion "sel kosong di tengah tidak menggeser kolom" GAGAL. Kalau tetap hijau, `Xlsx::read` tidakunjaga posisi kolom dan test-nya perlu diperketat. Setelah itu kembalikan `read` ke versi yang benar dan pastikan hijau lagi.

- [ ] **Step 6: Daftarkan suite dan require lib**

`php/api.php`: tambahkan `require_once $BASE . '/lib/xlsx.php';` setelah `require_once $BASE . '/lib/template.php';`.

`php/tests/run.php`: tambahkan di array `$suites`, setelah `test_template_http.php`:

```php
['file' => __DIR__ . '/test_xlsx.php', 'label' => 'XLSX (unit)'],
```

- [ ] **Step 7: Jalankan suite penuh**

```bat
cd php && "C:\xampp\php\php.exe" tests\run.php
```

Expected: 10 suite, semua PASS, tidak ada suite lama yang ikut gagal.

Salin ke XAMPP:

```bat
copy /y lib\xlsx.php C:\xampp\htdocs\wa-gateway\lib\
```

- [ ] **Step 8: Commit**

```bash
git add php/lib/xlsx.php php/tests/test_xlsx.php php/tests/run.php php/api.php CHANGELOG.md
git commit -m "feat: modul Xlsx tulis dan baca .xlsx tanpa library"
```

---

### Task 2: Import jadwal dari `.xlsx`

Reader sudah ada. Sekarang_schedule_ yang memakainya.

**Files:**
- Modify: `php/lib/schedule.php` (tambah `itemsFromXlsx` + konversi serial tanggal)
- Modify: `php/tests/test_schedule.php` (tambah group baru)
- Create: `php/tests/test_xlsx_http.php`

**Interfaces:**
- Consumes: `Xlsx::read(string): array` dari Task 1, `Xlsx::isXlsx(string): bool` dari Task 1.
- Produces:
  - `Schedule::itemsFromXlsx(string $binary, array $defaults = [], ?string $now = null): array` — bentuk kembalian **sama persis** dengan `itemsFromCsv()`.
  - `Schedule::excelSerialToDate(float $serial): ?string` — serial Excel → `Y-m-d`, atau null kalau di luar rentang masuk akal (1..2958465).

  Keduanya `public static`. Perhatikan `emptyResult()` dan `itemsFromCells()`
  yang sudah ada di `schedule.php` bersifat **private** — jangan dipanggil
  dari test, dan jangan diubah jadi public.

- [ ] **Step 1: Tulis test yang gagal**

Di `php/tests/test_schedule.php`, tambahkan group baru. Butuh `require $root . '/lib/xlsx.php';` di bagian atas file.

```php
T::group('Schedule::excelSerialToDate - tanggal Excel itu angka serial');

// 45900 = 2026-10-10. Dihitung dari basis 1899-12-30.
T::eq('serial 45900 jadi 2026-10-10', '2026-10-10',
    (string) Schedule::excelSerialToDate(45900));
T::eq('serial 1 = 1899-12-31', '1899-12-31',
    (string) Schedule::excelSerialToDate(1));
T::ok('serial 0 ditolak', Schedule::excelSerialToDate(0) === null);
T::ok('serial negatif ditolak', Schedule::excelSerialToDate(-5) === null);
T::ok('serial jauh di masa depan ditolak',
    Schedule::excelSerialToDate(9999999.0) === null);
```

```php
T::group('Schedule::itemsFromXlsx - file Excel jadi daftar item');

//Buat file .xlsx di dalam test supaya tidak bergantung file fixture.
$rows = [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'Halo kak', '2026-10-10', '09:00'],
    ['081298765432', 'Promo,koma di dalam', '2026-10-10', '09:01'],
];
$r = Schedule::itemsFromXlsx(Xlsx::write(['Jadwal' => $rows]), [
    'default_time' => '09:00',
]);
T::eq('dua baris valid', 2, count($r['items']));
T::eq('tidak ada yang ditolak', 0, count($r['rejected']));
T::eq('kolom dengan koma utuh', 'Promo,koma di dalam', $r['items'][1]['message']);
```

Lalu test yang mengunci masalah Excel.

`Xlsx::write` menulis setiap sel sebagai inline string, jadi file yang dibuatnya
tidak bisa punya tanggal sebagai angka serial. Untuk menguji jalur serial, tulis
file `.xlsx` dengan `ZipArchive` secara langsung di dalam test — ini memberi
kendali penuh atas isi sel, dan membuktikan kode produksi benar-benar
menangani file yang dibuat Excel (bukan hanya file yang dibuat writer sendiri):

```php
T::group('Angka Excel - sel numerik dari file .xlsx');

// Sel '45900' ditulis sebagai <v> (angka), persis seperti yang dilakukan
// Excel ketika operator mengetik tanggal pada kolom yang diformat sebagai
// tanggal. Kalau ini tidak ditangani, jadwalnya jatuh di tahun 1902.
$zip = new ZipArchive();
$p = sys_get_temp_dir() . '/xlsx_serial_' . bin2hex(random_bytes(3)) . '.xlsx';
$zip->open($p, ZipArchive::CREATE);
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
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="Jadwal" sheetId="1" r:id="rId1"/></sheets></workbook>');
$zip->addFromString('xl/_rels/workbook.xml.rels',
    '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '</Relationships>');
$zip->addFromString('xl/worksheets/sheet1.xml',
    '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
    . '<row r="1">'
    . '<c r="A1" t="inlineStr"><is><t>nomor</t></is></c>'
    . '<c r="B1" t="inlineStr"><is><t>pesan</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>tanggal</t></is></c>'
    . '</row>'
    . '<row r="2">'
    . '<c r="A2"><v>81234567890</v></c>'          // nomor sebagai angka
    . '<c r="B2" t="inlineStr"><is><t>saya angka</t></is></c>'
    . '<c r="C2"><v>45900</v></c>'               // tanggal sebagai serial
    . '</row>'
    . '</sheetData></worksheet>');
$zip->close();

$r = Schedule::itemsFromXlsx((string) file_get_contents($p), ['default_time' => '09:00']);
@unlink($p);

T::eq('baris numerik tetap terbaca', 1, count($r['items']));
T::eq('nomor angka dinormalisasi', '6281234567890',
    (string) ($r['items'][0]['phone'] ?? ''));
T::eq('serial di kolom tanggal jadi tanggal bener', '2099-01-01', substr(
    (string) ($r['items'][0]['scheduled_at'] ?? ''), 0, 10));
```

Nilai 45900 dipetakan ke `2026-10-10`; kalau test memakai angka tetap yang lain,
cek dulu hasil `excelSerialToDate(45900)` dan sesuaikan — jangan memakai
tanggal hardcoded yang tidak berasal dari perhitungan serial.

Assertion penolakan:

```php
$r = Schedule::itemsFromXlsx('bukan zip sama sekali', []);
T::ok('file rusak ditolak dengan pesan', $r['error'] !== '', 'error kosong');

$headerOnly = Xlsx::write(['S' => [['nomor', 'pesan']]]);
$r = Schedule::itemsFromXlsx($headerOnly, ['default_time' => '09:00']);
T::eq('hanya header ditolak', 'File hanya berisi header, tidak ada baris data.',
    (string) $r['error']);

$r = Schedule::itemsFromXlsx(Xlsx::write(['S' => []]), []);
T::eq('file kosong ditolak', 'File kosong. Tidak ada baris untuk dibaca.',
    (string) $r['error']);
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_schedule.php
```

Expected: fatal error `Call to undefined method Schedule::excelSerialToDate()`.

- [ ] **Step 3: Implementasikan di `php/lib/schedule.php`**

Tambahkan dua method public static.

`excelSerialToDate(float $serial): ?string`

Basis Excel adalah `1899-12-30` (bukan `1899-12-31` — Excel punya bug lompatan hari di 1900 yang sudah jadi bagian dari format). Konversi:

```
$days = (int) floor($serial);
if ($days < 1 || $days > 2958465) { return null; }
$dt = \DateTimeImmutable::createFromFormat('Y-m-d', '1899-12-30')
    ->modify('+' . $days . ' days');
return $dt->format('Y-m-d');
```

Melewati rentang itu wajib. Tanpa itu, `120000` (yang sah sebagai kolom jam kalau salah tulis) akan jadi tanggal di tahun 2228 dan lolos tanpa dippedrotes.

`itemsFromXlsx(string $binary, array $defaults = [], ?string $now = null): array`

Bentuk kembalian **harus sama persis** dengan `itemsFromCsv()` — hasilnya langsung dikirim ke `sched_cap()` dan seterusnya, jadi bentuk yang beda akan merusak route.

```php
public static function itemsFromXlsx(string $binary, array $defaults = [], ?string $now = null): array
{
    if (!Xlsx::isXlsx($binary)) {
        $out          = self::emptyResult();
        $out['error'] = 'File bukan .xlsx yang valid. Unggah file Excel, atau pakai CSV.';
        return $out;
    }

    try {
        [, $rows] = Xlsx::read($binary);
    } catch (Throwable $e) {
        $out          = self::emptyResult();
        $out['error'] = 'File .xlsx tidak bisa dibaca. ' . $e->getMessage();
        return $out;
    }

    if ($rows === []) {
        $out          = self::emptyResult();
        $out['error'] = 'File kosong. Tidak ada baris untuk dibaca.';
        return $out;
    }

    $header = array_shift($rows);
    if ($rows === []) {
        $out          = self::emptyResult();
        $out['header'] = $header;
        $out['error'] = 'File hanya berisi header, tidak ada baris data.';
        return $out;
    }

    return self::itemsFromCells($header, $rows, $defaults, $now);
}
```

Lalu **di dalam `itemsFromCells`**, ubah cara kolom tanggal dibaca: kalau nilai tanggal adalah string yang seluruhnya angka dan punya panjang 5 (serial Excel), konversi dulu dengan `excelSerialToDate()` sebelum masuk ke parser tanggal yang sudah ada. Sel non-tanggal tidak boleh ikut dikonversi.

Cara paling aman: lakukan konversi **hanya** kalau header kolom itu sudah dipetakan ke field `date`/`when`, bukan untuk semua sel numerik. Kalau tidak, kolom `jam` yang berisi `900` akan ikut jadi tanggal.

- [ ] **Step 4: Jalankan test, pastikan hijau**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_schedule.php
```

Expected: semua PASS, termasuk seluruh test CSV/TSV yang lama.

- [ ] **Step 5: Mutation test konversi serial**

Ubah `excelSerialToDate` supaya tidak memeriksa rentang (hapus dua baris guard). Jalankan test.

Expected: assertion "serial 0 ditolak" atau "serial jauh di masa depan ditolak" GAGAL. Kalau hijau, guard itu tidak benar-benar dipanggil oleh test. Kembalikan setelahnya.

- [ ] **Step 6: Tulis test HTTP import `.xlsx`**

Buat `php/tests/test_xlsx_http.php`. Salin pola dari `php/tests/test_schedule_http.php`: login, ambil `$csrf`, `$jar = tempnam()`, panggil `Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, $body, $csrf)`.

Body untuk import `.xlsx`:

```php
$binary = Xlsx::write(['Jadwal' => [
    ['nomor', 'pesan', 'tanggal', 'jam'],
    ['081234567890', 'Halo dari xlsx', '2099-01-01', '10:00'],
    ['081298765432', 'Promo,koma di dalam', '2099-01-01', '10:05'],
]]);

$body = [
    'device_code' => $deviceCode,
    'file_base64' => base64_encode($binary),
    'delay_min_sec' => 30,
    'delay_max_sec' => 45,
];

$r = Http::req('POST', '/api.php/api/v1/schedules/preview', $jar, $body, $csrf);
T::eq('preview .xlsx -> 200', 200, $r['code']);
T::eq('preview melaporkan 2 valid', 2, $r['json']['data']['valid'] ?? -1);
T::eq('tidak ada yang ditolak', 0, $r['json']['data']['rejected_count'] ?? -1);

// Baris dengan koma harus utuh, tidak jadi dua baris.
T::eq('pesan berkoma utuh',
    'Promo,koma di dalam', $r['json']['data']['items'][1]['message'] ?? '');
```

Lalu penolakan:

- `file_base64` berisi base64 dari teks biasa (`base64_encode('nomor,pesan')`) → 200 dengan `error` terisi, **bukan** 500.
- `rows` dan `file_base64` diisi berdua → 422 dengan `fields.file`.
- Tanpa `device_code` → 422.

Tambahkan juga suite ini ke `php/tests/run.php` setelah `test_xlsx.php`.

- [ ] **Step 7: Sambungkan route**

Di `php/routes/schedule.php`, `sched_parse()`:

- Tambahkan `$hasFile = isset($body['file_base64']) && is_string($body['file_base64']) && trim($body['file_base64']) !== '';`
- `rejectUnknown` di `/preview` dan `/import` (sekitar baris 31 dan 75) harus menambah `'file_base64'`.
- Tolak `rows` + `file_base64` berdua dengan 422, pesan menyebut keduanya.
- Tolak `csv` + `file_base64` berdua dengan 422 juga — jangan diam-diam mengabaikan salah satu.
- Dispatch:

```php
$parsed = $hasFile
    ? Schedule::itemsFromXlsx((string) base64_decode($body['file_base64'], true), $defaults)
    : ($hasCsv
        ? Schedule::itemsFromCsv((string) $body['csv'], $defaults)
        : Schedule::itemsFromRows((array) $body['rows'], $defaults));
```

`base64_decode($v, true)` mode strict: kalau inputnya bukan base64 valid, dia mengembalikan false, dan `Xlsx::isXlsx(false)` akan menolak dengan pesan jelas. Tanpa mode strict, input rusak jadi byte acak yang mungkin kebetulan lolos.

- [ ] **Step 8: Jalankan test HTTP dan suite penuh**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_xlsx_http.php
cd php && "C:\xampp\php\php.exe" tests\run.php
```

Expected: semua PASS.

Salin `lib\schedule.php` dan `routes\schedule.php` ke XAMPP, lalu jalankan test HTTP lagi terhadap kode yang benar-benar dilayani Apache.

- [ ] **Step 9: Commit**

```bash
git add php/lib/schedule.php php/routes/schedule.php php/tests/test_schedule.php php/tests/test_xlsx_http.php php/tests/run.php CHANGELOG.md
git commit -m "feat: import jadwal dari file .xlsx"
```

---

### Task 3: Ekspor Riwayat jadi `.xlsx`

**Files:**
- Modify: `php/lib/repository.php:920-958` (`exportCsv` → `exportXlsx`)
- Modify: `php/routes/messages.php:21-29`
- Modify: `php/tests/test_xlsx.php` (tambah test)

**Interfaces:**
- Consumes: `Xlsx::write(array): string` dari Task 1.
- Produces: `MessageRepo::exportXlsx(array $q): string` — mengembalikan binary `.xlsx`. `exportCsv` dihapus.

- [ ] **Step 1: Tulis test yang gagal**

Tambahkan ke `php/tests/test_xlsx.php`. Butuh `require $root . '/lib/repository.php';` dan koneksi DB — tapi bagian ini bisa diuji tanpa DB kalau cukup memanggil `Xlsx::write` dengan baris dummy. Yang penting lewat repo adalah header dan pemetaan kolom.

Buat test yang benar-benar memanggil repo:

```php
if (TestDb::available()) {
    T::group('MessageRepo::exportXlsx');
    // Sisipkan satu pesan uji ke device uji, lalu export.
    // (pola INSERT sudah ada di tests/test_device_id.php)

    $bin = Repo::messages()->exportXlsx(['device_id' => $testDeviceId]);
    T::ok('hasil adalah biner zip', Xlsx::isXlsx($bin), 'bukan PK zip');
    T::ok('bukan teks csv', strpos($bin, 'id,waktu') === false, 'masih csv');

    [$sheet, $rows] = Xlsx::read($bin);
    T::eq('satu sheet', 'Riwayat', $sheet);
    T::eq('14 kolom di header', 14, count($rows[0]));
    T::eq('kolom pertama id', 'id', $rows[0][0]);
    T::eq('kolom terakhir jenis_chat', 'jenis_chat', $rows[0][13]);
    T::ok('ada baris data', count($rows) > 1, 'hanya header');
    T::ok('teks pesan ada di baris data', strpos((string) $rows[1][11], 'uji') !== false,
        'kolom teks kosong: ' . ($rows[1][11] ?? '-'));
    // Bersihkan pesan uji.
}
else {
    T::skip('export riwayat', 'koneksi MySQL gagal');
}
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_xlsx.php
```

Expected: fatal error `Call to undefined method MessageRepo::exportXlsx()`.

- [ ] **Step 3: Implementasikan `exportXlsx`**

Di `php/lib/repository.php`, ganti `exportCsv` dengan:

```php
public function exportXlsx(array $q): string
{
    $res  = $this->list($q + ['limit' => 10000]);
    $rows = $res['items'];

    $out = [[
        'id', 'waktu', 'device', 'arah', 'sumber', 'status',
        'pengirim_jid', 'nomor', 'nama', 'tipe', 'is_reply', 'teks',
        'chat', 'jenis_chat',
    ]];

    foreach ($rows as $r) {
        $out[] = [
            (string) $r['id'],
            (string) $r['created_at'],
            (string) ($r['device_code'] ?? ''),
            $r['direction'] === 'in' ? 'masuk' : 'keluar',
            (string) $r['source'],
            (string) $r['status'],
            (string) $r['sender_jid'],
            (string) ($r['sender_phone'] ?? ''),
            (string) ($r['sender_name'] ?? ''),
            (string) $r['message_type'],
            ((int) $r['is_reply']) === 1 ? 'ya' : 'tidak',
            str_replace(["\r\n", "\n"], ' ', (string) $r['text']),
            (string) ($r['chat_name'] ?? ''),
            strpos((string) $r['chat_jid'], '@g.us') !== false ? 'grup' : 'kontak',
        ];
    }

    return Xlsx::write(['Riwayat' => $out]);
}
```

Perhatikan: BOM UTF-8 (`\xEF\xBB\xBF`) **dihapus**. BOM itu hanya perlu untuk CSV, karena Excel menebak encoding file teks. Di dalam XML, encoding ditentukan oleh header `<?xml ... encoding="UTF-8"?>` yang sudah ditulis `Xlsx::write`.

Kolom teks pesan tetap dirapikan (`\r\n` → spasi) karena baris baru di dalam sel XML complicates hal yang tidak perlu untuk laporan riwayat.

Header kolom **tidak berubah** — keputusan spec.

- [ ] **Step 4: Ubah route export**

`php/routes/messages.php`:

```php
$R->get('/api/v1/messages/export', function (array $p): void {
    $xlsx = Repo::messages()->exportXlsx(Validate::query());
    Audit::log('messages.exported', 'messages', null, []);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="riwayat-' . date('Ymd-His') . '.xlsx"');
    echo $xlsx;
    exit;
});
```

- [ ] **Step 5: Jalankan test, pastikan hijau**

```bat
cd php && "C:\xampp\php\php.exe" tests\test_xlsx.php
cd php && "C:\xampp\php\php.exe" tests\run.php
```

Expected: semua PASS. Kalau ada suite lama yang gagal karena `exportCsv` hilang, cari dan perbarui — tapi jangan hapus test-nya.

Salin `lib\repository.php` dan `routes\messages.php` ke XAMPP.

- [ ] **Step 6: Commit**

```bash
git add php/lib/repository.php php/routes/messages.php php/tests/test_xlsx.php CHANGELOG.md
git commit -m "feat: ekspor Riwayat jadi .xlsx"
```

---

### Task 4: Template jadwal diunduh sebagai `.xlsx`

**Files:**
- Modify: `php/routes/schedule.php` (route baru)
- Modify: `php/lib/schedule.php` (pembuat isi template, supaya server yang menentukan)
- Modify: `php/tests/test_xlsx_http.php`
- Modify: `php/js/pages/jadwal.js:550-586`

**Interfaces:**
- Consumes: `Xlsx::write()` (Task 1).
- Produces:
  - `Schedule::templateRows(bool $withDate): array` — baris template sebagai array dua dimensi.
  - Route `GET /api/v1/schedules/template.xlsx?with_date=1|0`.

`$withDate = true` memberi header `['nomor','pesan','tanggal','jam']` beserta
contoh; `false` memberi `['nomor','pesan']` beserta contoh.

- [ ] **Step 1: Tulis test yang gagal**

Di `php/tests/test_xlsx_http.php`:

```php
T::group('GET /schedules/template.xlsx');

$r = Http::req('GET', '/api.php/api/v1/schedules/template.xlsx?with_date=1', $jar);
T::eq('template -> 200', 200, $r['code']);
T::ok('isi adalah biner zip', Xlsx::isXlsx($r['text']), 'bukan PK zip');
T::ok('header csv tidak ada', strpos($r['text'], 'nomor,pesan') === false, 'masih csv');

$rows = Xlsx::read($r['text'])[1];
T::eq('versi bertanggal punya 4 kolom', 4, count($rows[0]));
T::eq('kolom tanggal ada', 'tanggal', $rows[0][2]);
T::ok('ada baris contoh', count($rows) > 1, 'tidak ada contoh');

$r = Http::req('GET', '/api.php/api/v1/schedules/template.xlsx?with_date=0', $jar);
$rows = Xlsx::read($r['text'])[1];
T::eq('versi tanpa tanggal punya 2 kolom', 2, count($rows[0]));
```

`Http::req` harus mengembalikan `text` mentah. Kalau harness sekarang hanya menyimpan JSON, tambahkan key `text` berisi body mentah — **jangan mengubah bentuk `json`**, karena puluhan test lain bergantung padanya.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Expected: 404 atau JSON error.

- [ ] **Step 3: Implementasikan `templateRows` dan route**

Di `php/lib/schedule.php`, tambahkan:

```php
/**
 * Baris contoh untuk template jadwal.
 *
 * Dipisah dari template CSV lama supaya format file bisa berubah tanpa
 * mengubah isi contoh yang harus dibaca user.
 */
public static function templateRows(bool $withDate): array
{
    $rows = $withDate
        ? [['nomor', 'pesan', 'tanggal', 'jam']]
        : [['nomor', 'pesan']];

    $rows[] = ['081234567890', 'Halo kak, promo hari ini',
        $withDate ? '2026-10-10' : '', $withDate ? '09:00' : ''];
    $rows[] = ['081298765432', 'Halo kak juga',
        $withDate ? '2026-10-10' : '', $withDate ? '09:05' : ''];

    if (!$withDate) {
        foreach ($rows as $i => $r) {
            $rows[$i] = array_slice($r, 0, 2);
        }
    }

    return $rows;
}
```

Pesan contoh **memuat koma** (`promo, hari ini`) dengan sengaja. Kalau pemallisial Excel rusak, koma itu akan memecah kolom dan user akan mengira format template-nya salah.

Route di `php/routes/schedule.php`:

```php
$R->get('/api/v1/schedules/template.xlsx', function (array $p): void {
    $withDate = ($p['query']['with_date'] ?? '1') !== '0';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'
        . 'template-wa-schedule' . ($withDate ? '' : '-tanpa-tanggal') . '.xlsx"');
    echo Xlsx::write(['Jadwal' => Schedule::templateRows($withDate)]);
    exit;
});
```

Cek bentuk `$p` yang diterima Router untuk query string sebelum menulis — kalau query tidak ada di situ, pakai `Validate::query()` seperti route lain.

- [ ] **Step 4: Jalankan test, pastikan hijau**

- [ ] **Step 5: Ubah `jadwal.js` supaya template dari server**

Ganti isi `downloadTemplate()` (`php/js/pages/jadwal.js:560-586`): pertahankan dialog `confirm()` dua versi **apa adanya**, tapi Instead of membangun string CSV di browser, panggil route server.

Butuh `Api.blob()` di `php/js/core/api.js` — versi biner dari `Api.text()`:

```js
/** Ambil response sebagai Blob (untuk unduhan biner seperti .xlsx). */
blob(path, opts) {
  return fetch(API_BASE + path, Object.assign({
    credentials: 'same-origin'
  }, opts || {})).then(function (res) {
    if (!res.ok) throw new ApiError('Gagal unduh (' + res.status + ')', res.status, {});
    return res.blob();
  });
},
```

Lalu `downloadTemplate()` mengambil `Api.blob('/schedules/template.xlsx?with_date=' + (withDate ? 1 : 0))`, membuat object URL, dan mengunduh dengan nama `.xlsx`. Toast diubah: hapus "simpan ulang sebagai CSV".

`Sheet.template()` dan `Sheet.templateSimple()` di `php/js/core/sheet.js:231-252` **dihapus**, dan test-nya di `tests/unit/sheet.test.js:246-260` ikut dihapus (keduanya hanya menguji template CSV yang tidak lagi dipakai).

- [ ] **Step 6: Jalankan test Node dan suite PHP**

```bat
npm test
cd php && "C:\xampp\php\php.exe" tests\run.php
```

Expected: semua hijau. Assertion `jadwalPage.test.js:133-142` yang mengecek `accept: '.csv` masih harus hijau — jangan diubah sebelum Task 5.

- [ ] **Step 7: Commit**

```bash
git add php/lib/schedule.php php/routes/schedule.php php/tests/test_xlsx_http.php php/js/core/api.js php/js/pages/jadwal.js php/js/core/sheet.js tests/unit/sheet.test.js CHANGELOG.md
git commit -m "feat: template jadwal diunduh sebagai .xlsx"
```

---

### Task 5: Browser menerima dan mengirim `.xlsx`, label UI

Bagian yang dilihat operator. Reader dan writer sudah ada; ini yang menyambungkannya.

**Files:**
- Modify: `php/js/pages/jadwal.js:60-65, 341-367, 375-418`
- Modify: `php/js/pages/riwayat.js:36-39, 556-589`
- Create: `tests/unit/xlsxUpload.test.js`

**Interfaces:**
- Consumes: `Api.post()` (body JSON biasa), `Api.blob()` (Task 4), `Sheet.toRows()` (tetap ada, untuk CSV/paste).
- Produces: `PageJadwal.pickedFile` — `{name, base64, isXlsx}` atau null. Disimpan di modul ini seperti `PageJadwal.draft`.

- [ ] **Step 1: Tulis test yang gagal**

Buat `tests/unit/xlsxUpload.test.js`. Semua assertion membaca sumber (pola yang dipakai `tests/unit/jadwalPage.test.js`).

```js
const src = fs.readFileSync(path.join(PHP, 'js', 'pages', 'jadwal.js'), 'utf8');
const riwayat = fs.readFileSync(path.join(PHP, 'js', 'pages', 'riwayat.js'), 'utf8');
```

Assertion:

- `accept` menerima `.xlsx`: assert `/accept: '[^']*\.xlsx/` pada `src`.
- `.xlsx` **tidak** lagi masuk daftar yang dibaca sebagai teks: assert `!/\.xlsx[^\n]*readAsText/` pada `src`.
- Ada percabangan base64: assert `/toBase64|readAsDataURL/` pada `src`.
- `.csv` **masih** diterima: assert `/accept: '[^']*\.csv/` pada `src` — jalur cadangan harus tetap ada.
- `readAsText` **masih** ada untuk file non-xlsx: assert `/readAsText/` pada `src`.
- `buildImportPayload` mengirim `file_base64` untuk file `.xlsx`: assert `/file_base64/` pada `src`.
- `rows` **masih** dikirim untuk jalur CSV/paste: assert `/rows:/` atau `rows =` pada `src`.
- Tombol export bukan "Export CSV": assert `!/Export CSV/.test(riwayat)` dan `assert(/Export Excel|Export .xlsx/.test(riwayat))`.
- Nama file export berakhiran `.xlsx`: assert `/'\.xlsx'/` pada `riwayat`.
- Bantuan tidak lagi menyuruh Save As CSV: assert `!/Save As/.test(src)`.
- Judul input file tidak lagi menunjuk CSV saja: assert `!/'File \(CSV\)/.test(src)`.
- Pesan di dialog hapus massal riwayat tidak lagi menyebut CSV: assert `!/export CSV/i.test(riwayat)`.
- Sub-judul halaman jadwal menyebut Excel: assert `/Excel/.test(src)`.

Nama variabel di dalam blok kode dan di dalam regex juga memakai Bahasa
Indonesia.

- [ ] **Step 2: Jalankan test, pastikan gagal**

```bat
node --test tests/unit/xlsxUpload.test.js
```

Expected: beberapa assertion GAGAL (accept belum ada `.xlsx`, masih ada "Save As", masih "Export CSV").

- [ ] **Step 3: Ubah `readPickedFile` di `jadwal.js`**

Sekarang (baris 346-367) selalu `readAsText` dan menempelkan ke textarea. Logika baru:

```js
function readPickedFile() {
  const input = $id('schedFile');
  if (!input || !input.files || !input.files[0]) return;

  const file = input.files[0];

  if (/\.xlsx?$/i.test(file.name)) {
    // .xlsx tidak bisa dibaca di browser tanpa library ZIP/XML. Yang
    // bisa dilakukan hanya mengirim byte-nya apa adanya ke server.
    readAsBase64(file);
    return;
  }

  // CSV/TSV dan teks yang ditempel tetap lewat parser di browser supaya
  // preview-nya tidak perlu round-trip ke server.
  const reader = new FileReader();
  reader.onload = function (e) { /* seperti sekarang */ };
  reader.onerror = function () { Toast.error('Gagal membaca file.'); };
  reader.readAsText(file);
}
```

`readAsBase64(file)`:

```js
function readAsBase64(file) {
  const reader = new FileReader();
  reader.onload = function (e) {
    // readAsDataURL memberi "data:<mime>;base64,<isi>".
    const dataUrl = String(e.target.result || '');
    const comma = dataUrl.indexOf(',');
    PageJadwal.pickedFile = {
      name: file.name,
      base64: comma >= 0 ? dataUrl.slice(comma + 1) : '',
      isXlsx: true
    };
    $id('schedPaste').value = '';
    PageJadwal.draft = null;
    lockSaveButton(false);
    renderInto($id('schedPreview'), el('div', { class: 'help' },
      'File .xlsx terbaca (' + fmtNum(file.size) + ' byte). '
      + 'Klik "Periksa File" untuk melihat hasilnya.'));
  };
  reader.onerror = function () { Toast.error('Gagal membaca file .xlsx.'); };
  reader.readAsDataURL(file);
}
```

`PageJadwal.pickedFile` **wajib** di-reset jadi null di `openAddDevice`/reset form, kalau tidak file lama ikut terkirim saat operator memilih file baru.

- [ ] **Step 4: Ubah `buildImportPayload`**

Sekarang (baris 380-418) selalu memanggil `Sheet.toRows($id('schedPaste').value)`. Logika baru:

- Kalau `PageJadwal.pickedFile` ada (jalur `.xlsx`): payload memakai `file_base64`, **tidak** memakai `rows`.
- Kalau tidak: payload memakai `rows` seperti sekarang.

Untuk jalur `.xlsx`, `hasDateCol` tidak diketahui di browser (file belum di-parse). Jadi aturannya: `start_at` **wajib** diisi kalau ada `file_base64`, dan server yang memutuskan apakah kolom tanggalnya ada. Kalau ternyata file punya kolom tanggal, `sched_spread()` di server sudah mengaturnya — tidak perlu logika tambahan di browser.

Pesan error untuk jalur `.xlsx` harus berbeda: bukan "Tempel data dulu", tapi "Isi 'Tanggal Mulai', atau tambahkan kolom tanggal/jam di file."

- [ ] **Step 5: Ubah `accept` dan teks UI**

`accept` (baris 62-65) menjadi:

```js
accept: '.xlsx,.xls,.csv,.tsv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain'
```

Teks yang berubah:
- Baris 85: `'Format Excel (.xlsx). Wajib: nomor, pesan. Tanggal/jam opsional.'`
- Baris 124: `'File (.xlsx / .csv) atau Tempel Teks'`
- Baris 127: `'Pilih file .xlsx langsung, atau salin blok data lalu tempel di bawah.'`
- Sub-judul baris 27 sudah menyebut Excel — tidak diubah.

Tambahkan bantuan singkat bahwa kolom tanggal/jam sebaiknya diisi sebagai **Teks** di Excel, supaya nomor dan tanggal tidak jadi angka. Ini mencegah masalah serial tanggal, yang kode ini tangani tapi lebih baik dihindari dari sisi user.

- [ ] **Step 6: Ubah unduhan di `riwayat.js`**

`exportCsv` (baris 556-589) → `exportXlsx` dan ganti pemanggilannya (baris 39, 436, 515).

Perubahan intinya: `Api.text(...)` → `Api.blob(...)`, tipe Blob dibiarkan apa adanya (dari server), nama file `.csv` → `.xlsx`, toast "MenyPreparing CSV..." → "Menyiapkan Excel..." dan "CSV terunduh." → "Excel terunduh.".

Dialog hapus massal baris 597: "export CSV dulu" → "export Excel dulu".

`tests/unit/riwayatChat.test.js:107-115` mengecek `function exportCsv(scope, label)` — **update assertion itu** ke nama baru, jangan hapus testnya.

- [ ] **Step 7: Jalankan test, pastikan hijau**

```bat
node --test tests/unit/xlsxUpload.test.js
npm test
cd php && "C:\xampp\php\php.exe" tests\run.php
```

- [ ] **Step 8: Mutation test label UI**

Ubah teks "Export Excel" kembali jadi "Export CSV" di `riwayat.js`, jalankan `node --test tests/unit/xlsxUpload.test.js`.

Expected: assertion label GAGAL. Kalau hijau, assertion-nya tidak benar-benar membaca sumber yang sama. Kembalikan setelahnya.

- [ ] **Step 9: Salin ke XAMPP dan uji manual**

```bat
copy /y js\core\api.js C:\xampp\htdocs\wa-gateway\js\core\
copy /y js\pages\jadwal.js C:\xampp\htdocs\wa-gateway\js\pages\
copy /y js\pages\riwayat.js C:\xampp\htdocs\wa-gateway\js\pages\
```

Uji manual di `http://localhost/wa-gateway/`:
1. Buka WA Schedule → Unduh Template (kedua versi) → buka di Excel → pastikan kolom terbaca dan contoh berkoma utuh.
2. Simpan template itu tanpa perubahan, unggah kembali → Preview harus melaporkan semua valid.
3. Ekspor Riwayat → buka di Excel → pastikan `chat` dan `jenis_chat` ada dan teksnya utuh.

- [ ] **Step 10: Commit**

```bash
git add php/js/pages/jadwal.js php/js/pages/riwayat.js tests/unit/xlsxUpload.test.js tests/unit/riwayatChat.test.js CHANGELOG.md
git commit -m "feat: dashboard menerima dan mengunduh .xlsx"
```

---

### Task 6: Migration, dokumentasi, dan verifikasi akhir

**Files:**
- Modify: `README.md:117-118`, `CLAUDE.md`, `CHANGELOG.md`

**Interfaces:**
- Consumes: semuanya.
- Produces: tidak ada kode.

- [ ] **Step 1: Update dokumentasi**

`README.md:117-118`: "nama file ekspor CSV" → "nama file ekspor Excel".

`CLAUDE.md`, bagian "Test": tambahkan catatan bahwa `php/tests/test_xlsx.php` dan `test_xlsx_http.php` butuh `ZipArchive`, dan bahwa suite test_xlsx ikut `run.php`.

Tambahkan di `CLAUDE.md` bagian "Yang sering jadi jebakan" satu subbagian baru:

```markdown
### Format file jadwal: Excel, bukan CSV

Jadwal masuk lewat `Schedule::itemsFromXlsx()` yang memanggil `Xlsx::read()`.
Semua sel ditulis sebagai inline string, jadi **kolom tanggal dan nomor HP
akan sampai sebagai teks** — kecuali operator mengetiknya sebagai angka di
Excel.

Kalau tanggal sampai sebagai angka serial (mis. `45900`), `itemsFromCells`
konversi dulu sebelum mem-parse. Jangan hapus konversi itu: tanpa itu,
tanggal akan ditolak atau dijadwalkan di tahun 1902.

Jalur CSV/TSV/paste **tetap ada** dan tidak boleh dihapus. Preview-nya
dihitung di browser, jalur `.xlsx` dihitung di server — itu sebabnya
`HEADER_ALIASES` masih ada di dua tempat dan harus dijaga `sheet.test.js`.
```

- [ ] **Step 2: Jalankan semuanya sekali lagi**

```bat
npm test
cd php && "C:\xampp\php\php.exe" tests\run.php
cd php && "C:\xampp\php\php.exe" tests\test_xlsx.php
```

Expected: Node semua hijau, PHP 11 suite semua PASS.

- [ ] **Step 3: Pastikan tidak ada sisa CSV yang salah label**

```bash
git grep -n "Export CSV" -- php/
git grep -n "Save As" -- php/
git grep -n "File (CSV)" -- php/
```

Expected: tidak ada hasil, atau hanya catatan CHANGELOG yang menjelaskan
masa lalu. Kalau masih ada di UI, itu bug yang belum selesai.

`git grep -n "csv" -- php/js/` boleh menemukan sisa selama ini masih jalur
cadangan yang benar.

- [ ] **Step 4: Scan secret**

```bash
git diff HEAD~6 --stat
git diff HEAD~6 | grep -iE "password|secret|api[_-]?key|GATEWAY_TOKEN=[0-9a-f]"
```

Expected: tidak ada secret yang masuk.

- [ ] **Step 5: Commit dan push**

```bash
git add README.md CLAUDE.md CHANGELOG.md
git commit -m "docs: excel menggantikan csv di seluruh jalur jadwal dan riwayat"
git push origin master
```

---

## Self-Review

**Spec coverage.** Setiap bagian spec punya task:

| Bagian spec | Task |
|---|---|
| Modul `Xlsx::write`/`read` | 1 |
| `.xlsx` dikirim base64, bukan multipart | 2 (Step 7), 5 (Step 4) |
| Nomor HP jadi angka | 2 (Step 1, 3) — reuse `normalizePhoneCell` |
| Tanggal jadi serial | 2 (Step 1, 3) |
| Preview `.xlsx` di server | 2 (Step 7), 5 (Step 4) |
| Ekspor riwayat `.xlsx` | 3 |
| Template dua versi | 4 |
| Header tidak berubah | 3 (Step 3) |
| Error file rusak terbaca | 1 (Step 1), 2 (Step 1) |
| Test CSV tidak dihapus | Global Constraints; diperiksa di Step 7 tiap task |
| Tanpa Composer / tanpa dependency baru | Global Constraints; Task 1 Step 3 |

**Type consistency.** `Xlsx::read` mengembalikan `[$namaSheet, $baris]` — Task 1 mendefinisinya, Task 2/3/4 semuanyaXi mendestrukur `[0]`/`[1]` dengan cara yang sama. `templateRows(bool)` dipakai konsisten di Task 4. `exportXlsx(array $q): string` didefinisikan di Task 3 dan langsung dipakai di route pada task yang sama.

**Proportion.** Spec 243 baris; plan ini lebih panjang karena memuat langkah test yang konkret. Yang dihindari: tidak ada blok kode untuk body `Xlsx::write`/`read` (hanya signature + bagian yang tidak ditentukan test), tidak ada kode `openEditDevice` atau fungsi UI lain yang jelas.

**Review Focus ke test.**

| Input | Test-nya di |
|---|---|
| Nomor scientific notation | Task 2 Step 1 (`81234567890` jadi `6281234567890`) |
| Tanggal serial | Task 2 Step 1 (`45900` → `2026-10-10`, plus rentang ditolak) |
| Koma/kutip/baris baru | Task 1 Step 1 (round-trip) + Task 4 (contoh template berkoma) |
| Format Indonesia | Review Focus, diuji lewat `normalizePhoneCell` yang sudah ada |
| File rusak | Task 1 Step 1 (bukan ZIP, ZIP tanpa workbook) + Task 2 Step 1 (header only, kosong) |