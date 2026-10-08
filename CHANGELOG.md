# WA-Gateway — Changelog

Riwayat perubahan dari konsep awal sampai sekarang.

Dua bagian berbeda ada di project ini, dan keduanya sekarang sudah satu repo:

- **Node.js / Baileys** (root repo) — bridge WhatsApp, berjalan di VPS.
- **PHP / MySQL** (`php/`) — dashboard + API, berjalan di hosting cPanel.

Keduanya dulu terpisah: PHP ada di `C:\xampp\htdocs\wa-gateway\` di luar
version control sama sekali, sementara repo Node belum punya commit. Sekarang
digabung supaya fix di satu sisi tidak lepas dari sisi lain.

## Arsitektur

```
WhatsApp  <-->  Node.js + Baileys (VPS)  -->  HTTPS + Bearer token
                                                     |
                                                     v
                                        api.php + MySQL (hosting)
                                                     |
                                                     v
                                              dashboard (browser)
```

Arahnya satu jalan dan sengaja begitu: shared hosting biasanya memblokir
outbound ke IP/port non-standar. Kalau PHP yang memulai request ke VPS,
koneksinya timeout. Jadi Node selalu yang menghubungi hosting.

Semua request dari Node memakai header `Authorization: Bearer <GATEWAY_TOKEN>`.

Repo ini monorepo. `php/` berisi control plane yang jalan di hosting; sisanya
bridge Node.js yang jalan di VPS. Cara deploy ada di [README.md](README.md).

---

## Fase 1 — Backend PHP

Dibangun dari nol. 10 tabel MySQL, tanpa Composer, PHP 7.4 compatible.
Berada di `php/`.

**Library** (`lib/`): `db`, `response`, `settings`, `ratelimit`, `validate`,
`auth`, `apitoken`, `audit`, `router`, `repository`. Semua tanpa dependency
eksternal.

**Tabel**: `users`, `devices`, `auto_replies`, `messages`, `contacts`,
`command_queue`, `message_queue`, `api_rate_limit`, `settings`, `audit_logs`.

`install/schema.sql` aman dijalankan berulang (`CREATE TABLE IF NOT EXISTS` +
`INSERT IGNORE`).

## Fase 2 — Dashboard

Delapan halaman: Login, Dashboard, Devices, Riwayat, WA Sender, Contact Saver,
Antrean, Pengaturan. Sidebar kiri.

## Fase 3 — Perbaikan awal

**Bug router.** `page.mount()` dipanggil sebelum node masuk DOM, jadi tidak
semuanya ter-render. Diganti `result.mount()` setelah node masuk DOM.

**Cache `.htaccess`** serving versi JS lama. Header cache diperbaiki.

## Fase 4 — Node.js bridge

File: `src/config.js`, `src/gateway/{client,poller,worker}.js`,
`src/whatsapp/{sessionManager,handler}.js`, rewrite `index.js`.

Berhasil: bootstrap, health endpoint, pull `command_queue`, push status,
push QR, push message, atomic message queue claim.

**`syncFullHistory: false` wajib** di `makeWASocket`. Default Baileys adalah
`true`, yang membuat Baileys meminta full history sync. Untuk koneksi yang belum
terdaftar (belum scan QR) WhatsApp menolak dan menutup socket dengan
`428 Connection Terminated` — gejalanya QR tidak pernah muncul sama sekali.
Jangan hapus baris ini.

## Fase 5 — Pairing QR

**Bug "Memuat..." di `qr.html`.** Route `/api/v1/qr/{code}/{token}` ada di
router tapi tidak masuk daftar zona publik, jadi ikut kena `Auth::require()`
dan selalu balas `401`. Diperbaiki dengan mengecualikan pola QR sebelum guard
session; token tetap dicek di dalam handler dengan `hash_equals`.

**`install.php` dihapus** setelah instalasi. Sempat masih HTTP 200, padahal
file itu bisa membuat ulang database.

**`QR_SHARE_TOKEN` dirotasi** karena sempat tercetak di terminal.

Hasil akhir: device terhubung dan pesan masuk real-time. Nomor HP
disensor di changelog ini karena repo bisa jadi publik - nomor aslinya
ada di `.env` lokal dan tidak boleh ikut tersalin ke riwayat git.

---

# Perubahan setelah versi pertama bekerja

## Loop resurrect `/gateway/events/status`

Handler status memanggil `Repo::devices()->create()` kalau `findByCode()`
tidak menemukan device. Tapi `findByCode()` menyaring `deleted_at IS NULL`,
sehingga device yang sudah di-soft-delete **selalu** "tidak ditemukan".

Akibatnya: `create()` → `deleted_at = NULL` lagi **dan** enqueue
`create_session` → Node bikin QR → status report → loop. Device yang sudah
dihapus dari dashboard membuat QR tanpa henti.

Perbaikan: laporan status diabaikan untuk device yang tidak terdaftar.
Laporan status tidak boleh mengubah daftar device.

## `unhandledRejection` yang bisa menjatuhkan seluruh Node

`Gateway.reportQr()` dipanggil tanpa try/catch di dalam handler
`connection.update` — yang merupakan async listener di EventEmitter biasa,
jadi tidak ada yang await. Error jadi `unhandledRejection` → Node keluar →
**semua device mati**, bukan cuma device yang bermasalah.

Perbaikan:(reportQrSafe()` dan `reportStatusSafe()`, dipakai di semua jalur
pelaporan.

## Zombie device setelah Node mati

Kalau proses Node mati, tidak ada yang mengubah status di database. Dashboard
tetap menampilkan `connected` padahal tidak ada yang benar-benar terhubung.

Perbaikan dua sisi:
- **Node**: heartbeat melapor **semua** sesi yang hidup dengan status
  sebenarnya, bukan cuma yang `connected`. Sebelumnya device yang menunggu
  scan QR tidak pernah heartbeat, sehingga `last_seen_at` selalu basi.
- **PHP**: `DeviceRepo::markStaleOffline()` menandai device jadi `offline`
  kalau heartbeat-nya basi >2 menit. Dipanggil dari `list()`, jadi dashboard
  selalu menampilkan kenyataan.

## Antrean pesan tertahan selamanya

`attempts` sengaja tidak naik saat pesan ditunda, supaya device yang belum
connect tidak menghabiskan budget retry. Tapi tanpa batas waktu, satu pesan
yang device-nya tidak pernah kembali akan ditunda tanpa henti: status tetap
`pending`, tidak pernah `failed`, dan tidak pernah muncul sebagai masalah di
halaman Antrean.

Perbaikan: `QUEUE_MAX_WAIT_OFFLINE_SEC` (default 6 jam). Setelah itu pesan
di-fail dengan alasan yang jelas.

## `DeviceRepo::delete()` tidak membatalkan antrean

Perbaikan: soft delete sekarang membatalkan `command_queue` dan
`message_queue` yang masih pending/processing untuk device tersebut, dan
enqueue `delete_session` supaya Node menutup socket-nya.

## Bug zona waktu — 5 jam

Aplikasi **tidak pernah** memanggil `date_default_timezone_set()`. PHP jatuh
ke `date.timezone` dari php.ini (Europe/Berlin), sementara MySQL memakai zona
sistem (Asia/Jakarta).

Akibatnya di tabel yang sama: `created_at` (default MySQL) dan `last_seen_at`
(tulis PHP) berbeda beberapa jam. `UNIX_TIMESTAMP()` cocok, jadi bugnya
tersembunyi. Angka "hari ini" dan agregasi dashboard tidak bisa dipercaya.

Perbaikan: zona diset di `config.php` (bukan di `api.php`, supaya cron dan
test ikut benar), dan `Db::connect()` menjalankan `SET time_zone` dengan
offset numerik agar sama dijamin.

## Endpoint cron tidak bisa dipakai sama sekali

`/cron/retention` punya validasi `X-Cron-Token` sendiri, tapi route-nya tetap
kena `Auth::require()`. Job cron tidak punya session → selalu dapat 401.
Komentar di kode mengklaim dipanggil dari cPanel cron, padahal mustahil.

Perbaikan: route cron dikecualikan dari session guard (validasi token tetap di
handler via `hash_equals`).

`cron_token` juga masih bernilai contoh `GANTI-DENGAN-TOKEN-RANDOM-SOBEL`.
Sekarang di-generate secara acak, dan handler secara eksplisit **menolak** nilai
contoh itu — jadi kalau lupa diganti, endpoint mati, bukan terbuka ke siapa
pun yang bisa baca source.

`command_queue` ikut dipurge (tumbuh tanpa batas sebelumnya).

## Closure handler tidak bisa melihat variabel top-level

`$CFG` dan `$BASE` ada di global scope, tapi closure handler tidak
tidak melihat keduanya. `$CFG['cron_token']` terbaca `''`, jadi cron
menolak semua token tanpa error yang mencurigakan. Terverifikasi lewat log:
`GLOBALS_CFG=set / local_CFG=UNSET`.

Perbaikan: cron membaca config di dalam handler. Pola "bergantung pada variabel
scope luar di dalam closure" rapuh dan sebaiknya tidak diulang.

## `markStaleOffline()` casting salah

`(int) Db::query(...)` — `Db::query()` mengembalikan `PDOStatement`, bukan
jumlah baris. Hasilnya `1`/`0` yang tidak berguna plus PHP notice
`Object of class PDOStatement could not be converted to int` setiap dashboard
dimuat. Diperbaiki ke `->rowCount()`.

## `OFFLINE_AFTER_SEC` diabaikan

Ada di whitelist `Settings::writableKeys()`, tampil di halaman Pengaturan,
diedit user — tapi `markStaleOffline()` hardcode 120 detik. Setting jadi
hiasan. Sekarang dibaca dari settings.

## Pesan `failed` di Riwayat tidak pernah menampilkan alasannya

`js/pages/riwayat.js` menampilkan `m.error` saat status `failed`, tapi kolom
`error` tidak pernah ditulis ke tabel `messages`. `worker.js` sudah mengirim
`error`, PHP tidak meneruskannya.

**Status: belum diperbaiki.**

## Delivery / read receipt belum pernah ditulis

Schema sudah punya enum `delivered` dan `read`, label badge di UI sudah ada,
`wa_message_id` sudah ada. Yang belum ada: listener `messages.update` di
Node, endpoint receipt, dan `UPDATE messages SET status`. Badge-nya akan
tampil tapi tidak akan pernah terisi.

**Status: belum diperbaiki.**

---

# Keamanan

## `bulkDelete()` bisa menghapus SELURUH riwayat

Bug yang paling berbahaya di daftar ini.

```php
$where = ['1=1'];
// filter kosong -> tidak ada yang masuk $where
return Db::query('DELETE FROM messages WHERE ' . implode(' AND ', $where));
// -> DELETE FROM messages WHERE 1=1
```

Filter kosong bukan berarti "hapus semua" — itu berarti request-nya tidak
lengkap. Tidak ada guard.

Perbaikan: request tanpa filter yang bermakna ditolak dengan pesan jelas,
`device_id <= 0` ditolak, tanggal divalidasi dengan `checkdate()`.

## Mismatch method `messages/bulk`

`api.php` mendaftarkan `DELETE`, tapi `js/core/api.js` memanggil `Api.post()`.
Tombol "Hapus" di halaman Riwayat selalu gagal dengan 405. Diperbaiki ke
`POST`, dan `DELETE` sekarang ditolak 405 supaya hanya ada satu method yang
benar.

## `index.js.bak` berisi kredensial plaintext

Login admin di-hardcode langsung di kode lama (`if (username === ... && password === ...)`)
dan file `.bak`-nya tidak ter-ignore git, jadi passwordnya bisa ikut
ter-commit. Sekarang `*.bak` di-ignore, dan password admin untuk test
dipindah ke `tests/credentials.php` yang juga gitignored — bukan
ditulis di file test, karena file test selalu ikut ter-commit.

**Status: file masih ada di disk, belum dihapus.**

## `randomDelayMs()` tidak pernah dipanggil — anti-ban tidak berfungsi

`MESSAGE_DELAY_MIN` / `MESSAGE_DELAY_MAX` tampil di halaman Pengaturan
("Delay antar pesan 3-7 detik") dan seeded di schema, tapi tidak ada satu pun
pemanggil. Worker mengirim pesan dalam loop rapat tanpa jeda, lalu poll lagi
700ms kemudian.

Perbaikan: `src/gateway/antiBan.js` (fungsi murni + sanitasi setting) dan jeda
di worker — hanya di antara pesan, tidak setelah yang terakhir, dan tetap
jalan meski pengiriman gagal (skip-after-failure justru memicu throttle).

> **Catatan koreksi (lihat bagian "Anti-ban tidak jalan di produksi" di bawah).**
> Perbaikan di atas dipasang ke `runBatch()`, yang saat itu **hanya dipanggil
> test**. Produksi menjalankan `tick()` yang punya loop sendiri tanpa jeda.
> jadi bug-nya belum benar-benar hilang saat entri ini ditulis.

## `cron_token` masih nilai contoh

Diganti acak. Lihat bagian cron di atas.

---

## Registrasi user normal (tanpa sakelar)

Dulu ada `ALLOW_REGISTER` di `settings`, dan registrasi ditolak kalau flag itu
false. Jadi tidak ada yang bisa mendaftar tanpa menyalakan sakelar dulu lewat
database.

Sekarang flag itu dihapus seluruhnya: dari kode, dari
`Settings::writableKeys()`, dan dari database. `POST /api/v1/auth/register`
selalu terbuka, dan form Daftar selalu tampil di halaman login.
`GET /auth/register-status` masih ada — sekarang hanya melaporkan
`first_user`, bukan membuka/menutup akses.

Yang tetap membatasi, karena pendaftaran terbuka tidak berarti tanpa kontrol:

| Yang dijaga | Nilai |
|---|---|
| Rate limit | 3 permintaan/menit **per IP** |
| Role | Tidak boleh dikirim dari request (422). User pertama `admin`, sisanya `operator` |
| Password | bcrypt, minimal 8 karakter, tidak boleh sama dengan username |
| Username | 3-64 karakter, huruf/angka/titik/underscore/strip |

Rate limit sengaja **per IP**, bukan per username. Kalau per username,
penyerang cukup ganti username tiap request untuk mendapat bucket baru dan
batasnya jadi tidak berguna. Ini bug yang ketemu dan diperbaiki saat mengerjakan
fitur ini.

Konsekuensi yang harus disadari: kalau dashboard dipublikasikan, siapa pun
bisa membuat akun operator. Rate limit menahan volume, bukan niat.

## Rate limit registrasi per IP, bukan per username

Lihat di atas. Ini terverifikasi: 3 request pertama `201`, sisanya `429`.

## Test registrasi

`php/tests/test_register.php`, 57 assertion, database uji terpisah
(`WA_TEST_DB_NAME`). Skenario tabel kosong hanya boleh jalan di DB uji —
versi sebelumnya `TRUNCATE users` pada database sungguhan dan sempat
menghapus akun admin.

## `tick()` mengirim tanpa jeda — anti-ban tidak jalan di produksi

Ini bug paling serius yang ditemukan, dan masuk kategori bug yang sama seperti
`randomDelayMs()`: **angka tampil di UI, tidak ada yang memakainya.**

`worker.js` punya dua jalur kirim:

| Fungsi | Dipanggil oleh | Ada jeda? |
|---|---|---|
| `runBatch()` | test saja | Ya |
| `tick()` | `index.js` → `Worker.start()` — **produksi** | Tidak sama sekali |

`tick()` punya loop sendiri:

```js
for (const q of items) { await sendOne(q, {}); }
```

Seluruh batch dikirim rapat-rapat, lalu poll lagi 700ms kemudian. Persis pola
yang paling cepat membuat nomor kena ban.

Yang membuatnya menyesatkan: **34/34 test tetap hijau.** Semua test memanggil
`runBatch()`, sedangkan produksi menjalankan loop yang lain. Test mengukur kode
yang tidak pernah dieksekusi.

Perbaikan: `tick()` sekarang memanggil `runBatch()`, jadi tidak ada jalur kirim
kedua yang bisa melewatkan jeda.

Regresi ditambahkan: `tests/unit/worker.test.js` memanggil `tick()` — jalur
yang dipakai produksi — lalu memastikan jeda benar-benar dipanggil. Dibuktikan
dengan **mutation test**: loop lama dipasang kembali → test gagal
(`delays.length` 0). Dipasang lagi → lolos.

Yang sudah bekerja sejak awal dan tidak berubah: kuota 20/menit, 500/jam,
10/nomor/jam ditegakkan di `php/api.php` (`checkSendQuota`,
`checkRecipientQuota`), dan retry 3x di `repository.php::markResult()`.
Kalau ada yang perlu diperiksa, kuota yang menahan — bukan delay.

Belum terukur: jeda 3-7 detik asli belum diuji lewat pengiriman Baileys
sungguhan. Yang diuji adalah keputusan menundanya, bukan durasi wall-clock.

## "Delay antar pesan" tampil NaN

Bukan data rusak — `MESSAGE_DELAY_MIN`/`MAX` di database benar (`3000`/`7000`).
Yang salah format tampilnya.

`miniStat()` memaksa semua nilai lewat `fmtNum()`, dan `fmtNum()` memanggil
`Number()`. Nilai yang masuk ke sana adalah string rentang dari `fmtTime()`:

```
fmtTime('3000') + ' - ' + fmtTime('7000')  ->  "3 - 7"
fmtNum("3 - 7")                             ->  Number("3 - 7")  ->  NaN
```

Jadi tampilannya `NaN`, sementara angka mentah tidak pernah sampai ke user.

Perbaikan dua bagian:

- `fmtSec()` baru di `helpers.js` — ubah ms ke detik dengan satuan
  (`3000` → `"3 detik"`), dan tidak menghasilkan `NaN` untuk input buruk.
- `miniStat()` tidak lagi memaksa `fmtNum()` pada string non-numerik, tapi
  nilai kosong (`undefined`/`null`/`""`) tetap jadi `"0"` seperti perilaku lama.

Regresi dari perbaikan pertama: `undefined` sempat tampil sebagai teks
`"undefined"` di kartu dashboard (sebelumnya `0`). Test frontend
menangkapnya sebelum commit.

## Test frontend baru

`tests/unit/frontend.test.js`, 7 test. File frontend bukan modul (script
browser dengan global function), jadi dimuat lewat `new Function()` dengan
stub `el()`/`document` supaya bisa diuji di Node tanpa browser.

Menutup: `fmtSec()` untuk input buruk, `miniStat()` tidak pernah menghasilkan
`NaN`/`undefined`, nilai kosong tetap `"0"`, dan guard statis bahwa `kirim.js`
tidak memakai `fmtTime()` untuk nilai numerik.

## WA SCHEDULE — import daftar lalu kirim terjadwal

Kotak **WA Schedule** (import XLS → jadwalkan pesan), bukan contact saver.

Alur data mengikuti arsitektur satu arah repo:

```
Dashboard (hosting)                    VPS (Node.js)
api.php  <- scheduled_messages        scheduleDispatcher.js  (loop 15s)
  POST /gateway/schedules/dispatch <-'
  '+ SATU TRANSAKSI: claimDue() atomik -> message_queue + next_attempt_at berjarak
                                        |
                                        v
                                  worker.js -> WhatsApp
```

Pemindahan jadwal → antrean sengaja di `api.php` **dalam satu transaksi**,
bukan dipecah di Node. Kalau Node yang memutuskan "due" lalu melapor, ada jeda
di mana dua proses bisa mengambil jadwal yang sama → **pesan terkirim dua kali**.

### Bagian baru

| File | Isi |
|---|---|
| `php/lib/schedule.php` | Parse header/CSV/TSV, normalisasi nomor, hitung jadwal berjarak |
| `php/js/core/sheet.js` | Parser CSV/TSV di browser + template unduh |
| `php/js/pages/jadwal.js` | Halaman Jadwal |
| `src/gateway/scheduleDispatcher.js` | Loop 15 detik di Node |
| `php/install/migration-2026-10-schedule.sql` | Tabel `scheduled_messages` |

### Bug yang ditemukan test, bukan dari review manual

1. **Baris import yang ditolak hilang dari respons** — user tidak pernah tahu
   baris mana di Excel yang salah.
2. **`ScheduleRepo::updatePending()`** — urutan nama kolom dan nilai bergeser,
   `PUT` balas **500**, jadi jadwal sama sekali tidak bisa diedit.
3. **`Sheet.normalizePhoneCell()`** menambah prefiks `62` dua kali:
   `081234567890` → `626281234567890`. Nomor yang tidak bisa dikirim ke siapa pun.
4. **Test suite saling sabot** — suite baru memakai rate-limit window yang sama,
   membuat 3 suite lain **hijau** dilaporkan `FAIL` (`429`). Diperbaiki dengan
   `reset_rate_limit()`.

### Yang dijaga test

- Jarak antar pesan **benar-benar dihitung**: dua pesan due bersamaan →
  `next_attempt_at` berbeda **tepat 60 detik**, pesan pertama langsung, bukan
  semua menumpuk.
- Dispatch **idempoten** — panggilan kedua menambah 0 baris antrean.
- Device terhapus → jadwal jadi `failed` **dengan alasan**, bukan menggantung.
- Nomor di **blacklist** ditolak di server saat import, bukan hanya di preview.
- `HEADER_ALIASES` PHP vs JS dibandingkan **otomatis** tiap test, jadi keduanya
  tidak bisa berbeda diam-diam.

### Verifikasi manual di server Apache lokal

Dijalankan langsung ke `http://localhost/wa-gateway/`, bukan ke test harness:

| Yang diuji | Hasil |
|---|---|
| Import CSV 3 baris | HTTP 201, 3 pesan |
| Nomor `0812…` | jadi `6281234567890`, bukan `6262…` |
| Jarak antar pesan | 14:20:42 → 14:21:42 → 14:22:42 (tepat 60 detik) |
| Dispatch | hanya **1** pesan due yang masuk antrean, 2 sisanya masih menunggu |
| Dispatch kedua | 0 tambahan, antrean tetap 1 |
| Status jadwal | `queued` 1, `pending` 2 (tidak menggantung) |

### Batasan yang perlu diketahui

- `.xlsx` asli tidak bisa dibaca tanpa library. Yang didukung **CSV** (*Save As*
  dari Excel) atau **TSV** (copy-paste). Tombol **Unduh Template** disediakan,
  dan test menjamin template itu harus bisa diimpor ulang.
- Migrasi wajib dijalankan di hosting:
  `php/install/migration-2026-10-schedule.sql`. Instalasi baru otomatis dapat
  dari `schema.sql`.

---

## WA Schedule — satu tanggal, N pesan disebar otomatis

Versi pertama memaksa kolom `tanggal` **dan** `jam` ada di setiap baris file.
Artinya alur broadcast yang sebenarnya dipakai orang mustahil: pilih satu
tanggal, unggah daftar, dan sistem yang sebarkan waktunya.

Lebih buruk, `delay_min_sec`/`delay_max_sec` **tidak pernah dipakai menghitung
waktu** — `createBulk()` menulis `scheduled_at` apa adanya dari file. Jadi
"jarak antar pesan" yang tampil di Pengaturan hanya metadata. Ini kelas bug
yang sama seperti `MESSAGE_DELAY_MIN`: angka tampil, tidak berefek. Difference-nya
saja, di versi pertama test tetap hijau karena gap-nya memang tidak diuji.

### Yang ditambahkan

| Lapis | Perubahan |
|---|---|
| `lib/schedule.php` | `normalizeBaseTime()`, `applyGap()`, kolom tanggal jadi opsional, `has_dates` |
| `api.php` | `start_at` diterima di `import`/`preview`, `sched_spread()` |
| `js/core/sheet.js` | Parser tidak mewajibkan tanggal, `templateSimple()` |
| `js/pages/jadwal.js` | Input **Tanggal Mulai**, kirim `start_at`, template dua versi |

### Dua sumber waktu, keduanya dipercaya dari sumbernya

| Isi file | Yang dipakai |
|---|---|
| Punya kolom `tanggal`/`jam`/`kapan` | Waktu itu apa adanya — **tidak** dihitung ulang |
| Tidak punya, ada `Tanggal Mulai` | Dihitung dari titik itu memakai jarak |

Kalau file bertanggal ikut di-"sebar", pilihan eksplisit user ditimpa.
`applyGap(..., spread: false)` ada supaya jalur itu tidak terpakai; test
menassert-nya.

### Yang dijaga test

- 3 pesan dari 1 tanggal → `14:38:00`, `14:39:00`, `14:40:00` (gap 60s).
- Tidak ada dua pesan pada detik yang sama.
- Rentang acak 30-90 dipakai: semua jarak di dalam rentang.
- Baris cacat **tidak** memakai satu slot jeda pun.
- 200 pesan × 60s tetap menaik.
- Tanpa tanggal **dan** tanpa `Tanggal Mulai` → ditolak, dengan pesan yang
  menyebut kedua jalan keluar.
- File bertanggal tidak di-spread.
- `start_at` tidak valid → 422.
- Preview mengembalikan waktu yang sudah berjarak dan tidak menulis apa pun.

Mutation test: `applyGap()` dimatikan → 4 assertion gagal, ketiganya
menunjukkan `["14:30:48","14:30:48","14:30:48"]` — tiga pesan keluar pada
detik yang sama persis, pola paling cepat bikin nomor kena ban.

### Bug yang ditemukan test (lagi sabotage, bukan kode)

`$batch` di `test_schedule_http.php` tertimpa variabel milik suite lain, lalu
ikut dihapus di blok pembersihan. Akibatnya `cancel batch` di grup berikutnya
menerima batch yang sudah tidak ada — **lulus karena salah alasan**. Nama
variabel dipisah dan alasannya ditulis di komentar supaya tidak terulang.

Dua kegagalan lain di smoke test manual juga salah di test-nya sendiri:
statement SQL mengambil tiga kolom tapi `FETCH_COLUMN` dipakai, jadi yang
dibandingkan `import_row`, bukan `scheduled_at` — assertion diam-diam salah
walaupun hijau.

## Uji nyata — WA Sender dan WA Schedule

Di sini bukan test harness: pesan dikirim beneran lewat WhatsApp ke nomor
sendiri, lalu hasilnya dibuktikan sampai punya `wa_message_id` asli.

### Dua bug yang HANYA ketahuan karena benar-benar mengirim

**1. Worker mati permanen saat token bridge 401.**

`tick()` memanggil `stop()` saat dapat 401, dan tidak pernah mencoba lagi.
Node sempat start 11:34 saat token belum cocok → worker berhenti diam-diam.
Device tetap `connected` dan `last_seen_at` tetap segar (itu jalur event
WhatsApp, terpisah dari worker), jadi dashboard tampak sehat. Pesan menumpuk
di antrean tanpa pernah terkirim — dan tidak ada error yang terlihat.

Diperbaiki lengkap di bagian "Worker mati permanen saat token bridge 401" di
bawah.

Perbaikan ada di bagian bawah daftar ini.

**2. Jadwal yang sukses terkirim tetap `queued` selamanya.**

`/gateway/schedules/dispatch` mengisi `scheduled_messages.queue_id`, tapi
tidak ada jalur yang meneruskan hasil pengiriman balik ke jadwal.
`ScheduleRepo::markResult()` hanya terpanggil di jalur gagal (device hilang,
gagal insert). Akibatnya:

- dashboard menampilkan "Masuk antrean" padahal pesannya sudah sampai
- `cancel()` menolak baris `queued`, jadi user tidak bisa membersihkan
- statistik jadwal selalu salah
- test tetap hijau karena tidak ada yang mengeceknya

Perbaikan: `/gateway/queue/{id}/result` sekarang meneruskan hasil ke
`scheduled_messages` lewat `queue_id`.

### Bug data-loss: nomor duplikat dibuang tanpa laporan

`sched_drop_blacklisted()` membuang nomor yang sudah muncul di baris
sebelumnya dengan `continue` polos — tidak masuk `rejected`, tidak masuk
`duplicates`, tidak masuk `overflow`. Hasil import file 5 baris dengan satu
nomor dobel:

```
created: 1, total_rows: 2, rejected: [], duplicates: 0, overflow: 0
```

Tidak ada cara pengguna tahu satu baris hilang. Untuk daftar broadcast yang
memang sering punya nomor dobel, ini kehilangan data tanpa jejak.

Perbaikan: baris duplikat dilaporkan sebagai `rejected` dengan nomor baris
dan alasannya, dan `message` menyebut berapa baris yang tidak jadi jadwal.

### Bukti di dunia nyata

| Yang diukur | Hasil |
|---|---|
| WA Sender | pesan keluar dari antrean → `sent`, `wa_message_id` asli |
| Schedule pesan 1 | dikirim tepat pada waktunya |
| Schedule pesan 2 | dikirim **62 detik** setelahnya (gap 60 + delay dispatch 15 detik) |
| `wa_message_id` | `3EB0FA9E6BC445AF8C0D2A` dan `3EB0B8F31596E90DBEB9A7` |
| Status jadwal | `sent`, bukan menggantung di `queued` |

Jadi jarak antar pesan terbukti jalan di produksi, bukan hanya di test.

### Test yang ditambahkan

`test_schedule_http.php` +24 assertion:

- dispatch → `queue_id` terisi, status jadi `queued`
- worker lapor sukses → jadwal jadi `sent` **dan `sent_at` terisi**
- worker lapor gagal → jadwal jadi `failed` **dengan alasan**
- jadwal yang sudah terkirim tidak bisa dibatalkan, tapi tetap bisa DIHAPUS
- nomor dobel dilaporkan, bukan dibuang diam-diam
- preview dan import melaporkan hal yang sama

## Worker mati permanen saat token bridge 401

Bug yang ditemukan waktu uji nyata: pesan 107 masuk antrean tapi tidak pernah
terkirim. Log Node menunjukky penyebabnya:

```
[worker] FATAL: token bridge tidak valid.
[poller] FATAL: token bridge tidak valid. Hentikan polling.
```

Tiga modul — `worker.js`, `poller.js`, `scheduleDispatcher.js` — memanggil
`stop()` begitu dapat 401, lalu **tidak pernah mencoba lagi**. Node sempat start
pada 11:34 saat token di `.env` belum cocok dengan `settings.NODE_API_TOKEN`.
Efeknya:

- Pengiriman mati sampai proses Node di-restart manual
- **Device tetap `connected` dan `last_seen_at` tetap segar**, karena itu
  jalur event WhatsApp yang terpisah dari worker. Dashboard terlihat sehat
  sementara pesan menumpuk di antrean tanpa pernah keluar
- `/health` tetap menjawab `status: ok`, jadi uptime monitor tidak pernah
  melihat masalah

### Perbaikan

`src/gateway/bridgeHealth.js` — satu helper dipakai ketiga modul:

| Aturan | Kenapa |
|---|---|
| 401 tidak pernah menghentikan apa pun | Token salah bisa diperbaiki dari dashboard |
| Jeda naik: 2s → 4s → 8s … → 120s | Tidak membanjiri API/log saat bridge mati lama, tetap pulih cepat kalau hanya sesaat |
| Pemberitahuan 1× saat masuk degraded, lalu diulang tiap 12× | Tidak spam log, tapi operator tidak lupa masalah yang masih berjalan |
| Error **yang sama** berulang = satu masalah | Satu outage 10 menit tidak dilaporkan sebagai ratusan masalah |
| Sukses pertama = reset semua + lapor pemulihan | Pemulihan tidak diam-diam |

`/health` sekarang menjawab `status: 'degraded'` dan menambah field `bridge`
(failures, lastError, degradedForSec, nextDelayMs) plus `worker` dan `poller`
yang jujur soal keadaan loop.

### Bukti di dunia nyata

Token sengaja dirusak di PHP, dipulihkan 45 detik kemudian, **tanpa restart
Node**:

| | |
|---|---|
| Token salah | `status: degraded`, `failures: 8`, `lastError: "Token API tidak valid."`, `worker: true` |
| Log | `[bridge] Jembatan ke api.php bermasalah (1x berturut-turut): … Trying lagi dalam 2 detik.` — bukan `FATAL` |
| Backoff | tumbuh sampai ceiling 120 detik |
| Token dikembalikan | `status: ok`, `failures: 0` |
| Log | `[bridge] Jembatan pulih setelah 77 detik (sebelumnya: Token API tidak valid.).` |
| Restart? | **Tidak.** `StartTime` Node sama, uptime kontinyu 963 → 1008 → 1054 |
| Setelah pulih | pesan nyata terkirim lagi tanpa restart, `wa_message_id` asli |

### Test

`tests/unit/bridgeHealth.test.js`, 19 test: backoff naik & berbatas, error sama
dihitung satu masalah, notifikasi transisi tidak spam, snapshot tidak bocor
state internal, dan ketiga modul terbukti tidak `stop()` saat 401 lalu pulih
otomatis.

Test lama `scheduleDispatcher.test.js` ikut ditulis ulang — sebelumnya ada test
bernama *"ApiError 401 menghentikan loop"* yang **mengunci perilaku salah itu**.
Test yang mengunci bug hampir lebih berbahaya daripada tidak ada test.

## WA Schedule pindah ke group "WhatsApp" di sidebar

Menu `WA Schedule` sebelumnya ada di group **Manajemen**, padahal itu fitur
WhatsApp — import daftar lalu kirim terjadwal. Menu yang salah tempat bikin
fitur yang paling sering dipakai untuk broadcast justru tidak kelihatan.

Posisi baru mengikuti urutan pakai: kirim manual → broadcast terjadwal →
Contacts. Ini juga sesuai urutan di diagram arsitektur
(WA SENDER / WA BOT / WA SCHEDULE / WA CONTACT SAVER).

Route `#/jadwal` tidak berubah, dan `scheduleBadge` ikut pindah bersama itemnya
— kalau badge tidak ikut, jadwal yang menunggu akan terlihat seperti tidak ada
pesan tertunda.

### Test

`tests/unit/sidebarNav.test.js`, 11 test. Parser sidebar dari `app.html`
(regex, tanpa dependency) lalu memeriksa:

- `WA Schedule` ada di group `WhatsApp`, tidak ada di `Manajemen`
- hanya muncul **satu kali** di seluruh sidebar
- urutan di group WhatsApp: Sender → Schedule → Contact Saver
- badge `scheduleBadge` masih menempel di dalam tag `<a>` WA Schedule
- route tetap `/jadwal`
- setiap route nav unik dan diawali `/`
- tidak ada item nav sebelum judul group pertama (item yang menggantung)

Yang menguji **posisi**, bukan hanya keberadaan: file yang isinya benar tapi
salah tempat akan lolos kalau yang diperiksa cuma "ada tidak".

Parser label di test sempat salah: regex `>([^<]+)<` mengambil isi `<svg>`
karena nama menu ada SESUDAH icon. Diperbaiki dengan membuang `<svg>` dan
badge dulu sebelum sisa tag dibersihkan.

## Layout dashboard mengikuti acuan "beritahoo"

Acuan: sidebar biru langit dengan menu datar, dan dashboard berisi blok
**Ringkasan** (tiga kartu angka) + daftar **Riwayat Pesan Terbaru**.

Broadcast / Billing / Pembayaran di acuan **dilewati** — produk ini tidak punya
fitur seperti itu, dan membuat menunya berarti link ke halaman yang tidak ada
(router diam-diam mengalihkan ke dashboard).

### Yang berubah

| File | Perubahan |
|---|---|
| `css/app.css` | `:root` → tema terang; variabel sidebar biru langit; `.stat-icon`, `.section-title`, `.recent-*` |
| `app.html` | Sidebar jadi menu datar, urutan & label mengikuti acuan |
| `js/pages/dashboard.js` | `ringkasanStat()`, `recentRow()`, `sectionTitle()`; blok Kontak / Balasan Otomatis / Aksi Cepat dihapus |

Tema terang cukup menukar variabel di `:root` — semua komponen dibangun dari
`--bg`, `--surface`, `--text`, `--border`, bukan warna langsung. Sisa warna
gelap yang masih ditulis langsung sudah diganti (hover tombol, baris tabel,
pilihan dropdown, badge muted); yang tetap gelap hanya scram/backdrop yang memang
harus gelap.

### Menu di acuan yang TIDAK ada fiturnya

| Menu di acuan | Kenapa tidak dibuat |
|---|---|
| Broadcast | Tidak ada; fungsinya sudah dicakup WA Schedule (import + jadwal) |
| Billing / Pembayaran |Diminta dilewati |
| Auto Reply | Fiturnya ada, tapi dikelola di dalam halaman Perangkat — belum ada halaman sendiri |
| Daftar Grup | belum ada; contact saver hanya mencatat orang yang sudah chat |
| API Playground | belum ada |
| Template Pesan | Hanya tombol unduh di dalam WA Schedule, belum halaman sendiri |
| Manajemen User | Belum ada UI, padahal tabel `users` sudah ada |

Menu tidak dibuat untuk yang belum punya halaman: routerDiam-diam diarahkan ke
dashboard, jadi user menekan "Daftar Grup" lalu mendarat di halaman yang tidak
berisi apa-apa.

### Urutan sidebar

`Dashboard → Perangkat → Pesan Terjadwal → Daftar Kontak → Riwayat Pesan →
WA Sender → Antrean → Pengaturan`

Mengikuti urutan di acuan. `WA Sender`, `Antrean`, `Pengaturan` dipertahankan
karena memang fitur yang ada dan tidak ada padanannya di acuan.

Badge (`deviceBadge`, `scheduleBadge`, `queueBadge`) pindah bersama itemnya —
kalau tidak, jadwal dan antrean yang menunggu terlihat seperti tidak ada.

### Halaman yang hampir ikut rusak

`statCard()` dihapus dari `dashboard.js` karena dashboard baru tidak memakainya.
Ternyata `kontak.js` memakainya — halaman Kontak akan error saat dibuka.
Fungsinya dikembalikan, dan ada test yang memeriksa **setiap** helper yang
dipanggil halaman lain masih terdefinisi.

### Test

- `tests/unit/dashboardLayout.test.js` — 16 test: menu datar, urutan, tiga
  kartu ringkasan, Riwayat Pesan dari `Api.messages()`, blok lama hilang, warna
  sidebar, tema terang, dan helper lintas halaman.
- `tests/unit/sidebarNav.test.js` — ditulis ulang. Sebelumnya mengunci struktur
  berkelompok; sekarang yang dijaga justru yang tetap benar apa pun gayanya:
  setiap route terdaftar di `Router.register`, route unik, badge menempel,
  label inti ada.

Verifikasi: sidebar dibaca ulang dari halaman yang **benar-benar tersaji** di
`http://localhost/wa-gateway/`, dan bentuk data `/dashboard/summary` +
`/messages?limit=12` dicek langsung ke API.

---

# Test suite

Versi pertama tidak punya test yang bisa direproduksi. Klaim "143 PASS /
124 PASS / 7 PASS" yang pernah dipakai tidak bisa diulang karena skripnya
tidak pernah disimpan di repo — angka itu tidak ada dasarnya.

Sekarang ada dua suite, keduanya persisten:

**PHP** — `php tests/run.php`, 6 suite, 533 assertion:

| Suite | Assertion | Fokus |
|---|---|---|
| `test_unit.php` | 86 | Validasi, router, envelope respons, integrasi DB, zona waktu |
| `test_http.php` | 41 | Guard auth, CSRF, zona QR, loop resurrect, konsistensi token bridge |
| `test_schedule.php` | 235 | Parse header/CSV/TSV, normalisasi nomor, jadwal berjarak |
| `test_schedule_http.php` | 139 | Import, satu tanggal → N pesan, dispatch, propagasi hasil, duplikat |
| `test_watchdog.php` | 11 | Heartbeat basi vs segar vs status jujur |
| `test_safety.php` | 21 | Token cron, guard hapus riwayat, filter |

Plus `test_register.php` — 57 assertion, **belum** masuk `run.php` (butuh
`WA_TEST_DB_NAME` dan tidak boleh ikut database produksi):

```bat
set WA_TEST_DB_NAME=wa_gateway_test
php tests\test_register.php
```

- **Node** — `npm test`, 189 test, `node --test` bawaan (nol dependency baru):

| File | Fokus |
|---|---|
| `tests/smoke/config.test.js` | Characterisation test `src/config.js` |
| `tests/unit/antiBan.test.js` | Fungsi jeda + sanitasi setting |
| `tests/unit/worker.test.js` | Worker memakai jeda **di jalur produksi (`tick()`)** |
| `tests/unit/frontend.test.js` | `fmtSec()`/`miniStat()` tidak menghasilkan `NaN` |
| `tests/unit/bridgeHealth.test.js` | Tidak mati saat 401, backoff, pemulihan otomatis |
| `tests/unit/dashboardLayout.test.js` | Layout dashboard + helper lintas halaman |
| `tests/unit/sidebarNav.test.js` | Route sidebar valid, badge menempel, menu inti ada |
| `tests/unit/scheduleDispatcher.test.js` | Dispatcher tidak bisa kirim dua kali |
| `tests/unit/sheet.test.js` | Parser CSV/TSV + normalisasi nomor |
| `tests/unit/sheetStartAt.test.js` | Kolom tanggal opsional + template bisa diimpor ulang |
| `tests/unit/jadwalPage.test.js` | Halaman jadwal |
| `tests/unit/dependencies.test.js` | Hygiene dependency |

## Validasi dengan mutation test

Test yang lulus tanpa menguji apa pun lebih berbahaya dari test yang gagal.
Karena itu tiap fix penting diverifikasi dengan **mematikan fix-nya sementara**
dan memastikan test gagal:

| Fix | Hasil saat dimatikan |
|---|---|
| Loop resurrect | Gagal: `deleted_at=NULL` (device di-resurrect) + `create_session` dibuat |
| Zona QR publik | Gagal: `401 "Anda harus login terlebih dahulu"` — persis gejala "Memuat..." |
| Jeda anti-ban | Gagal: 3 test, `delays.length` 0 |
| `tick()` lewat `runBatch()` | Gagal: 2 test, `delays.length` 0 — jeda tidak jalan di produksi |
| `fmtSec()` + `miniStat()` | Gagal: `NaN` + regresi `undefined` tampil sebagai teks |
| `applyGap()` (sebar dari 1 tanggal) | Gagal: 4 test — 3 pesan pada detik yang sama |

Awalnya test resurrect **lulus padahal bug-nya masih ada**, karena path-nya
salah (`/gateway/status` tidak pernah ada; yang benar
`/gateway/events/status`). Test yang "lulus" karena salah alamat adalah
kelompok test paling berbahaya.

Kasus `tick()` adalah contoh kedua dari pola yang sama: test hijau karena
yang diuji bukan jalur yang dijalankan produksi. Karena itu test baru sengaja
memanggil `tick()` — bukan `runBatch()` — supaya tidak bisa lolos lagi.

---

# Ringkasan status

**Selesai dan terverifikasi**

- Pairing WhatsApp (device `nabil`, nomor disensor)
- Rename device_code + persistensi session saat restart
- Kirim pesan end-to-end dengan `wa_message_id` asli dari WhatsApp
- Test suite persisten di kedua sisi, tervalidasi mutation test
- Semua bug di daftar di atas

**Belum selesai**

- Delivery / read receipt (semua sudah disiapkan, tinggal 3 bagian)
- `messages.error` tidak pernah ditulis → Riwayat tidak menampilkan alasan gagal
- `index.js.bak` masih di disk (sudah di-ignore)
- `cron_token` masih di `config.php` (untuk produksi sebaiknya environment variable)
- `GATEWAY_BASE_URL` dan `base_url` masih `localhost` — wajib diubah saat deploy
- `test_register.php` belum masuk `run.php`
- `config.maxRetryAttempts` di Node (`src/config.js`) mati — keputusan retry
  diambil PHP dari `MAX_RETRY_ATTEMPTS`. Tidak berbahaya, tapi duplikat
- `.xlsx` asli tidak bisa diimport (butuh library); hanya CSV/TSV
- XAMPP menyajikan salinan terpisah, bukan symlink — kode harus disalin manual
  tiap perubahan. Tidak ada script sync di repo
- Media sending (gambar/audio/dokumen/sticker) — butuh kolom baru di 2 tabel,
  endpoint upload di PHP, dan `downloadMediaMessage` di Node. Proyek tersendiri.
- Contact saver hanya mencatat orang yang **sudah chat** ke device, tidak
  mengambil dari address book
- Auto-reply bot bypass rate limit dan blacklist (nilai yang sama dengan
  pesan manual harusnya ikut dibatasi)

**Belum diuji**

- Auto-reply bot: tidak pernah ada test yang memicu balasan otomatis
- Antrean message_queue end-to-end di bawah beban (batch besar, device mati
  di tengah pengiriman)
- Jalur ekspor CSV 441+ baris (test `exportCsv` hanya data kecil)
- Jeda 3-7 detik diukur hanya sebagai keputusan menunda, bukan durasi
  wall-clock pada pengiriman Baileys sungguhan
- Registrasi end-to-end lewat browser (UI form Daftar) — API-nya sudah diuji
  langsung terhadap server Apache lokal