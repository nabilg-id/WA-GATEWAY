# WA-Gateway

Bridge WhatsApp (Baileys) di VPS, terhubung ke dashboard PHP + MySQL di
hosting cPanel. Satu repo, dua proses.

```
WhatsApp  <-->  Node.js + Baileys (VPS)  -->  HTTPS + Bearer token
                                                     |
                                                     v
                                        api.php + MySQL (hosting)
                                                     |
                                                     v
                                              dashboard (browser)
```

**Arahnya satu jalan, dan itu bukan pilihan.** Shared hosting biasanya
memblokir outbound ke IP/port non-standar, jadi kalau PHP yang memulai
request ke VPS, koneksinya timeout. Node selalu yang menghubungi hosting.

---

## WAJIB BACA DULU: repo ini bukan yang dilayani Apache

```
D:\PROJEK RIDIKC\WA-GATEWAY-main\   <- repo git, tempat kamu edit
C:\xampp\htdocs\wa-gateway\         <- SALINAN yang dilayani Apache
```

Test PHP (`php tests\run.php`) dan HTTP test **menjalankan kode di XAMPP, bukan
di repo**. Kalau kamu edit di repo lalu menjalankan test tanpa menyalin,
test akan hijau sementara browser masih menampilkan versi lama — dan user
melihat kode yang berbeda dari yang supposedly sudah diuji.

Setelah mengubah file di `php\`, selalu:

```bat
copy /y php\api.php          C:\xampp\htdocs\wa-gateway\api.php
copy /y php\lib\*.php       C:\xampp\htdocs\wa-gateway\lib\
copy /y php\js\**\*.js      C:\xampp\htdocs\wa-gateway\js\
copy /y php\css\*.css        C:\xampp\htdocs\wa-gateway\css\
copy /y php\app.html         C:\xampp\htdocs\wa-gateway\app.html
```

Before menyalin `api.php`, cek dulu `C:\xampp\htdocs\wa-gateway\error_log`
atau `C:\xampp\apache\logs\error.log` — pesan error dari request terakhir
ada di sana, dan jauh lebih cepat daripada menebak.

## Test

```bat
npm test                                    :: Node, dari root repo
php tests\run.php                           :: PHP, dari folder php\
set WA_TEST_DB_NAME=wa_gateway_test
php tests\run.php
```

`php tests\run.php` menjalankan 12 suite sebagai subprocess. Kalau sebuah suite
butuh HTTP, XAMPP harus hidup di `http://localhost/wa-gateway`.

Suite `.xlsx` (`test_xlsx`, `test_xlsx_http`, `test_xlsx_browser`) memakai
`ZipArchive` dan menjavascript `XAMPP`, jadi harus hidup di server yang sama
dengan yang menjalankan test.

**`test_schedule_http.php` punya penjaga bom waktu.** Suite itu memanggil
dispatch yang mengambil semua jadwal yang due — kalau ada jadwal uji yang
sudah lewat waktunya, jadwal itu ikut ter-claim dan assertion lain ikut gagal
dengan pesan yang tidak menyebut tanggal. Assertion
"tidak ada jadwal uji yang sudah due sebelum dispatch" dibuat untuk menangkap
itu lebih dulu. Kalau suite itu gagal, baca pesan assertion itu sebelum
mencari masalah lain.

**`php tests\test_register.php` TIDAK ikut `run.php` dan tidak boleh dijalankan
sembarangan.** Suite itu me-`TRUNCATE` tabel `users` untuk menguji bootstrap
instalasi baru, jadi HANYA boleh jalan dengan `WA_TEST_DB_NAME` yang menunjuk
database uji. Menjalankannya tanpa env var itu berarti menghapus akun admin
sungguhan.

Test yang butuh login membaca kredensial dari `php/tests/credentials.php`
(lokal, ter-ignore) atau env `WAGW_TEST_USER` / `WAGW_TEST_PASS`. Kalau tidak
ada, suite **skip dengan alasan jelas** — bukan lulus diam-diam.

## Aturan teknis

- **PHP 7.4**, tanpa Composer, tanpa autoloader, tanpa build step. Jangan
  pakai fitur PHP 8 (named arguments, constructor promotion, `match`).
- **Node.js >= 20**, dependency hanya Baileys + express + dotenv. Tidak ada
  test framework eksternal — semuanya `node --test` bawaan.
- **Semua fungsi UI wajib defensive terhadap `undefined`.** Kalau nilainya
  belum termuat, tampilkan `0`, bukan teks `"undefined"`. `fmtNum()` memanggil
  `Number()`, jadi string rentang seperti `"3 detik - 7 detik"` akan jadi
  `NaN` dan muncul di layar.
- CSS dibangun dari custom property di `:root`. Ganti tema di sana, jangan
  menimpa warna per kelas.

## Yang sering jadi jebakan

### Format file jadwal dan riwayat: Excel, bukan CSV

Import WA Schedule, ekspor Riwayat, dan Unduh Template semuanya `.xlsx`
asli. Tulis dan bacanya di `php/lib/xlsx.php` (`Xlsx::write` /
`Xlsx::read`) memakai `ZipArchive` + `DOMXPath` — **tanpa library tambahan**.

`Xlsx` sengaja tidak tahu apa itu jadwal atau pesan. Yang dipanggilnya hanya
ZIP dan XML, supaya `HEADER_ALIASES` di `Schedule` tetap satu-satunya sumber
benar. Jangan dipindahkan pemetaan kolom ke dalam `Xlsx`.

Tiga hal yang harus dijaga kalau nanti modul ini diubah:

**Posisi kolom dibaca dari atribut sel `r="B3"`, bukan dari urutan `<c>`.**
Excel menghapus sel kosong dari XML. Kalau reader memakai urutan kemunculan,
satu sel kosong menggeser semua kolom setelahnya — nomor HP masuk ke kolom
pesan. `tests/unit/xlsxUpload.test.js` dan `test_xlsx.php` menjaga ini.

**Tanggal dari Excel itu angka, bukan teks.** Kolom berformat Tanggal
menyimpan `2026-10-10` sebagai `46306` dari basis `1899-12-30`. Tanpa
konversi di `Schedule::excelSerialToDate()`, jadwal ditolak — atau lebih
buruk, mendarat di tahun 1902. Rentangnya dibatasi `1..2958465`; tanpa batas
atas, `1400` di kolom jam ikut dikira tanggal dan jadi tahun 2153.

**Jalur CSV/TSV/paste jangan dihapus.** Preview-nya dihitung di browser
supaya cepat; jalur `.xlsx` dihitung di server karena browser tidak punya
library ZIP/XML. Dua jalur itu tidak bisa disatukan tanpa kehilangan salah
satunya.

### `syncFullHistory` WA

`src/whatsapp/` harus `syncFullHistory: false`. Mengaktifkannya memicu
`428 Connection Terminated` dari WhatsApp.

### Token bridge harus tiga tempat yang sama

`.env` `GATEWAY_TOKEN` == `settings.NODE_API_TOKEN` == `users.api_token`.

Pencocokan token dilakukan per-sesi di PHP. Kalau satu tidak cocok, Node
dapat `401` terus-menerus dan **tidak ada yang kelihatan dari dashboard** —
device tetap `connected` karena itu jalur event WhatsApp yang terpisah dari
worker. Kalau saja worker/bridge bermasalah, cek `/health` lebih dulu.

### Device tidak auto-start kalau statusnya `offline`

Status `offline` di-set otomatis oleh watchdog saat heartbeat basi. Jadi
`offline` **tidak boleh** dipakai sebagai alasan melewati device di
bootstrap — kalau iya, tiap restart Node butuh operator menekan tombol manual
(`tests/unit/bootstrapDevice.test.js` menjaga hal ini).

Status yang benar-benar berarti "operator sengaja_dimatikan": `disconnected`
dan `failed`.

### `devices.id` vs `devices.device_code` bukan hal yang sama

`id` = kolom `INT` (primary key). `device_code` = string, nama folder session
WhatsApp di VPS. Keduanya punya UI sendiri karena operator biasa tertukar.

- `device_code` dipindah lewat `PUT /devices/{id}`, formnya di modal Edit
  Device. `command_queue`, `message_queue`, dan `scheduled_messages` ikut
  dipindah dalam satu transaksi. Folder `sessions/<kode>` di VPS **tidak**
  ikut dipindah — kalau tidak, device perlu scan QR ulang.
- `id` dipindah lewat `PUT /devices/{id}/device-id`, yang menolak id yang sudah
  dipakai device lain.

Memindah `id` hanya bisa jalan kalau FK `fk_replies_device` dan
`fk_msg_device` sudah `ON UPDATE CASCADE`. Tanpa itu MySQL menolak dengan
error 1451. Migration-nya: `php/install/migration-2026-10-device-id.sql`.
`tests/test_device_id.php` menjaga aturan FK ini.

### Server restart = perangkat baru

`/health` changed, tapi session WhatsApp tidak. Kalau WhatsApp tiba-tiba
meminta scan ulang setelah restart Node, itu bukan bug — device Baileys
menganggapnya device baru karena tidak ada yang bilang "ini yang sudah
terhubung".

## Alur kerja

1. Baca `CHANGELOG.md` bagian terakhir — itu catatan bug yang sudah
   diperbaiki beserta alasannya. Jangan mengulanginya.
2. Tulis test yang gagal dulu, baru implementasi.
3. Jalankan `npm test` + `php tests\run.php`.
4. Kalau ada bugfix penting: **matikan fix-nya sementara**, buktikan test
   gagal, pasang lagi. Fix yang tidak pernah gagal sama sekali belum
   terbukti bekerja. Lihat tabel "Validasi dengan mutation test" di
   `CHANGELOG.md`.
5. Update `CHANGELOG.md` — selalu. Termasuk test yang sempat hijau tanpa
   memeriksa apa pun, dan bug di test itu sendiri.
6. Commit + push setelah setiap perubahan yang sudah hijau.

Format commit: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`.
Subject dalam bahasa Indonesia, cuerpo/body bullet di bawahnya.

## Jangan pernah commit

`.env`, `php/config.php`, `php/tests/credentials.php`, `sessions/`,
`auth_info_baileys/`, `*.log`, `*.png`, `*.bak`.

File-file itu sudah ter-ignore, tapi `git add -A` tetap bisa memasukkan kalau
.gitignore-nya berubah. Cek `git status` sebelum commit.

## Bahasa

Semua komentar, teks UI, dan pesan commit dalam **Bahasa Indonesia**. Ini
memang gaya repo ini — jangan campur dengan Inggris kecuali nama API/istilah
teknis yang memang Inggris.

Komentar menjelaskan **kenapa**, bukan apa. Kalau kodenya sudah cukup jelas,
jangan tambahkan komentar.