# CSV → Excel: .xlsx asli untuk import dan ekspor

Status: menunggu review
Tanggal: 2026-10-09

## Masalah

Semua spreadsheet di produk ini berputar di sekitar CSV:

- Import WA Schedule menerima `.csv`, `.tsv`, `.txt`, atau teks yang ditempel.
- Ekspor Riwayat mengunduh `.csv`.
- Unduh Template menghasilkan `.csv`.

Operator harus melakukan langkah tambahan sebelum bisa dipakai: **File > Save As >
CSV**. Itu langkah yang mudah salah, dan kalau salah, yang muncul adalah
pesan error di dashboard yang tidak menyebut file-nya.

Yang lebih buruk, ada langkah yang tidak bisa dihilangkan: **`.xlsx` asli tidak
bisa dibaca di browser tanpa library.** Itu sebabnya semua jalur jadi CSV —
sebagaiidin workaround, bukan pilihan.

Batasan yang sudah ada di `CLAUDE.md`:

- PHP 7.4, **tanpa Composer**.
- Node dependency hanya Baileys, express, dotenv, pino, qrcode.

## Keputusan

1. **Import dan ekspor keduanya jadi `.xlsx` asli.**
2. **CSV, TSV, dan paste teks tetap jalan** sebagai jalur cadangan.
3. **Tombol Unduh Template tetap punya dua versi** (dengan kolom tanggal, tanpa
   kolom tanggal), seperti sekarang.
4. **Header kolom tidak diubah.** File yang diunduh memakai header yang sama
   persis dengan sekarang (`nomor, pesan, tanggal, jam`).

## Kenapa reader/writer PHP, bukan library

`.xlsx` adalah file ZIP berisi XML. Yang perlu dicek: apakah PHP bisa menulis
dan membaca tanpa library?

Sudah dicek di XAMPP (PHP 7.4.33):

```
ZipArchive:       ADA
SimpleXMLElement: ADA
```

Dan spike tulis-baca berhasil: file `.xlsx` 1.709 byte, 12 sel terbaca kembali
lengkap, termasuk sel yang berisi koma di dalam teks.

Jadi **batasan Composer tidak menghalangi apa pun.** Yang membutuhkan library
hanyalah membaca `.xlsx` di browser — dan itu memang tidak akan kita lakukan
(lihat "Arsitektur").

## Arsitektur

### Dua jalur, dua arah

|                  | Sekarang                                       | Jadi                                                   |
| ---------------- | ---------------------------------------------- | ------------------------------------------------------ |
| Import jadwal    | Browser baca teks → parse JS → kirim `rows`    | `.xlsx`: file mentah ke PHP, PHP parse. CSV/paste: jalur lama |
| Ekspor riwayat   | PHP tulis string CSV                            | PHP tulis binary `.xlsx`                              |
| Template jadwal  | Browser bikin string CSV                       | PHP bikin `.xlsx`, diunduh lewat endpoint baru         |

**Kenapa file `.xlsx` dikirim dari browser ke PHP, bukan dibaca di browser:**

Browser harus punya library untuk membaca ZIP dan XML. Itu berarti menambah
dependency Node, yang tidak ada di `package.json` sekarang dan tidak ada
alasan lain untuk menambahkannya. Sebaliknya, PHP sudah punya keduanya, dan
preview untuk CSV sudah dihitung di PHP juga (`POST /schedules/preview` sudah
ada dan sudah dipakai test).

### Modul baru: `php/lib/xlsx.php`

Dua fungsi murni:

```
Xlsx::write(array $sheets): string    // binary .xlsx
Xlsx::read(string $binary): array     // array baris, semua sel string
```

`sheets` berbentuk:

```php
['Jadwal' => [['nomor', 'pesan', 'tanggal', 'jam'], ['0812...', 'Halo', ...], ...]]
```

Modul ini **tidak tahu apa itu jadwal atau pesan**. Pemetaan header dan
validasi tetap milik `Schedule`.

Konsekuensi yang diinginkan: `HEADER_ALIASES` di PHP (`php/lib/schedule.php`)
semakin jadi satu-satunya sumber kebenaran. Saat ini ada dua salinan yang
harus identik — `Sheet.HEADER_ALIASES` (JS) dan `Schedule::HEADER_ALIASES`
(PHP), dijaga test `tests/unit/sheet.test.js`. Setelah perubahan ini, jalur
`.xlsx` hanya melewati PHP, jadi penjaga itu hanya perlu berlaku untuk jalur
CSV/TSV.

### Kontrak upload baru

`.xlsx` dikirim sebagai **base64 di body JSON**, bukan `multipart/form-data`.

Alasan:
- API sekarang JSON-saja. `Validate::body()` membaca `php://input` dan
  `json_decode`, jatuh ke `$_POST` kalau bukan JSON. Tidak ada jalur multipart
  di mana pun di repo.
- `php/.htaccess` sudah menetapkan `post_max_size 10M`.
- Base64 menambah 33%. Batas efektif jadi sekitar 7,5 MB per file. Jadwal
  maksimum adalah 500 baris (`Schedule::MAX_BATCH`), jadi realistically jauh
  di bawah itu.

Field baru di body: `file_base64` (string) dan `file_name` (string, hanya
untuk pesan error).

Both `csv` dan `file_base64` diterima pada `preview` dan `import`. Kalau
keduanya diisi, ditolak 422 — persis seperti sekarang `rows` dan `csv` yang
berdua ditolak.

### Template diunduh lewat server

Route baru:

```
GET /api/v1/schedules/template.xlsx?with_date=1
```

`with_date=1` (default) memberi versi dengan kolom `tanggal, jam`.
`with_date=0` memberi versi `nomor, pesan` saja. Dialog `confirm()` yang
sekarang ada tetap dipakai untuk memilih — tidak ada perubahan UX di sana.

## Dua jebakan Excel yang harus ditangani

Kalau diabaikan, dua hal ini akan menggigit di produksi.

### 1. Nomor HP tersimpan sebagai angka

Excel menyimpan `081234567890` sebagai angka. Depending on column width,
Excel bisa menampilkannya sebagai `8.12346E+10`, atau menghapusan nol
depan jadi `81234567890`.

Penanganan:
- Sel numerik dibaca dari elemen `<v>`, bukan `<is><t>` seperti sel teks.
- Nilainya diteruskan ke `Schedule::normalizePhoneCell()`, yang **sudah ada**
  dan sudah menangani scientific notation serta sufiks `.0`. Masalah ini sudah
  pernah terjadi pada jalur CSV, jadi perbaikannya tidak perlu ditulis ulang.

### 2. Tanggal tersimpan sebagai angka serial

`2026-10-10` di Excel adalah angka `45900`, bukan teks. Kalau diteruskan
apa adanya, tanggal akan ditolak — atau lebih buruk, dijadwalkan di tahun
1902 karena PHP mengira itu offset hari.

Penanganan: sel numerik di kolom tanggal dikonversi dari serial Excel
(basis `1899-12-30`) menjadi `Y-m-d`.

Bantuan di UI akan recommending kolom tanggal dan jam diisi sebagai **Teks**
(Format Cells > Text), tapi kode tidak bergantung pada itu.

### 3. Angka nol di depan dan format Indonesia

Sel yang diisi sebagai teks (`0812-3456-789`) harus dibaca apa adanya.
`normalizePhoneCell()` sudah membuang karakter non-digit, jadi format ini
sudah aman.

## Alur import `.xlsx`

1. Operator memilih file. Validasi ekstensi berubah menjadi
   `.xlsx,.xls,.csv,.tsv,.txt` plus MIME yang sesuai.
2. Browser membaca file sebagai ArrayBuffer dan meng-encode-nya ke base64.
   **Tidak ada parsing di browser.**
3. Teks file (jika CSV/paste) tetap masuk ke textarea seperti sekarang.
4. Preview untuk `.xlsx` dikirim ke server. Preview untuk CSV/paste tetap
   dihitung di browser, jadi tidak ada yang melambat.
5. Import memakai payload yang sama seperti langkah preview.

Teks bantuan di UI berubah dari "Buka file di Excel > File > Save As > CSV"
menjadi "Pilih file .xlsx langsung".

## Yang dijaga test

### Modul Xlsx

- **Round-trip**: `write` lalu `read` mengembalikan nilai yang sama, termasuk
  teks dengan koma, teks dengan baris baru di dalam sel, teks non-ASCII, dan
  sel kosong di tengah baris.
- Tanggal sebagai sel teks `2026-10-10` terbaca apa adanya.
- Sel numerik terbaca sebagai angka yang diformat dengan benar (bukan
  `4.59E+04`).
- File yang bukan ZIP ditolak dengan pesan yang bisa dibaca.
- ZIP tanpa `xl/workbook.xml` ditolak dengan pesan yang bisa dibaca.
- XML yang rusak ditolak, tidak menyebabkan fatal error.
- Sel kosong yangonicsspread di tengah baris tidak menggeser kolom.

### Serial tanggal

- `45900` → `2026-10-10`.
- Angka yang bukan tanggal (misal `120000`) ditolak atau dipertahankan
  sebagai teks, tapi **tidak pernah** diam-diam menjadi tahun 1902.

### Integrasi jadwal

- Import `.xlsx` → 201 dengan jumlah baris yang benar.
- Baris dengan koma di dalam pesan tidak memecah kolom.
- Nomor dengan scientific notation tetap dinormalisasi.
- `HEADER_ALIASES` PHP masih sama isinya — tidak ada perubahan.

### Ekspor riwayat

- File yang dihasilkan bisa dibuka sebagai `.xlsx` yang valid.
- Kolom `chat` dan `jenis_chat` tetap ada.
- Nama file dan MIME berubah ke `.xlsx` dan
  `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.

### Yang TIDAK dihapus

Seluruh test CSV/TSV yang ada tetap jalan, karena jalur itu masih dipakai.
`tests/unit/sheet.test.js`, `sheetStartAt.test.js`, dan bagian CSV di
`php/tests/test_schedule.php` tidak boleh dihapus atau dilewati.

## Yang berubah di file

| File                                                | Perubahan                                                   |
| --------------------------------------------------- | ----------------------------------------------------------- |
| `php/lib/xlsx.php`                                  | **Baru.** Tulis + baca `.xlsx`                              |
| `php/lib/schedule.php`                              | `itemsFromFile()` membaca base64 `.xlsx`; konversi serial tanggal |
| `php/lib/repository.php`                            | `exportCsv()` → `exportXlsx()`                              |
| `php/routes/schedule.php`                           | Terima `file_base64`; route template baru                   |
| `php/routes/messages.php`                           | `.xlsx` + MIME baru                                         |
| `php/js/pages/jadwal.js`                            | Baca `.xlsx` sebagai base64; Preview ke server              |
| `php/js/pages/riwayat.js`                           | Minta `.xlsx`, nama file `.xlsx`                            |
| `php/js/core/api.js`                                | `Api.blob()` untuk unduhan biner; `Api.post` dengan base64  |
| `php/tests/test_xlsx.php`                           | **Baru.** Test modul                                          |
| `php/tests/run.php`                                 | Tambah suite baru                                            |
| `tests/unit/xlsxUpload.test.js`                     | **Baru.** Test sisi browser                                   |

## Di luar lingkup

- Tidak ada styling sel (warna, lebar kolom, angka bold). Sheet produced
  Minimal supaya/refleksi.
- Tidak ada lebih dari satu worksheet untuk import — hanya sheet pertama yang
  dibaca. Ekspor juga satu sheet.
- Tidak ada password pada file.
- Tidak ada formula di file yang dihasilkan; semua nilai ditulis literal.
- Tidak ada perubahan pada Node.js. Bridge tidak pernah menyentuh file.