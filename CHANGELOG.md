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

## `cron_token` masih nilai contoh

Diganti acak. Lihat bagian cron di atas.

---

# Test suite

Versi pertama tidak punya test yang bisa direproduksi. Klaim "143 PASS /
124 PASS / 7 PASS" yang pernah dipakai tidak bisa diulang karena skripnya
tidak pernah disimpan di repo — angka itu tidak ada dasarnya.

Sekarang ada dua suite, keduanya persisten:

**PHP** — `php tests/run.php`, 4 suite, 153 assertion:

| Suite | Assertion | Fokus |
|---|---|---|
| `test_unit.php` | 86 | Validasi, router, envelope respons, integrasi DB, zona waktu |
| `test_http.php` | 37 | Guard auth, CSRF, zona QR, loop resurrect |
| `test_watchdog.php` | 11 | Heartbeat basi vs segar vs status jujur |
| `test_safety.php` | 19 | Token cron, guard hapus riwayat, filter |

**Node** — `npm test`, 30 test, `node --test` bawaan (nol dependency baru):

| File | Fokus |
|---|---|
| `tests/smoke/config.test.js` | Characterisation test `src/config.js` |
| `tests/unit/antiBan.test.js` | Fungsi jeda + sanitasi setting |
| `tests/unit/worker.test.js` | Worker benar-benar memakai jeda |

## Validasi dengan mutation test

Test yang lulus tanpa menguji apa pun lebih berbahaya dari test yang gagal.
Karena itu tiap fix penting diverifikasi dengan **mematikan fix-nya sementara**
dan memastikan test gagal:

| Fix | Hasil saat dimatikan |
|---|---|
| Loop resurrect | Gagal: `deleted_at=NULL` (device di-resurrect) + `create_session` dibuat |
| Zona QR publik | Gagal: `401 "Anda harus login terlebih dahulu"` — persis gejala "Memuat..." |
| Jeda anti-ban | Gagal: 3 test, `delays.length` 0 |

Awalnya test resurrect **lulus padahal bug-nya masih ada**, karena path-nya
salah (`/gateway/status` tidak pernah ada; yang benar
`/gateway/events/status`). Test yang "lulus" karena salah alamat adalah
kelompok test paling berbahaya.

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
- Side PHP belum jadi repo git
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