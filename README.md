# WA-Gateway

Gateway WhatsApp: dashboard web di hosting + bridge Node.js di VPS.

```
  WhatsApp  <-->  Node.js + Baileys  -->  HTTPS + Bearer token  -->  api.php + MySQL
   (akun)          (VPS, root repo)                            (hosting, php/)
```

Arahnya satu jalan dan itu disengaja. Shared hosting biasanya memblokir
outbound ke IP/port non-standar, jadi kalau PHP yang memulai request ke VPS
koneksinya akan timeout. Karena itu **Node selalu yang menghubungi hosting**,
dan PHP tidak pernah memanggil VPS.

Semua request dari Node memakai header `Authorization: Bearer <GATEWAY_TOKEN>`.

## Status kesiapan

| Bagian | Status |
|---|---|
| Test otomatis (Node 512, PHP 24 suite) | Lulus |
| Bot Auto Reply: rule manual, rule AI, balasan AI tersimpan sebagai `ai` | Sudah diuji sekali dengan device uji dan kunci Gemini asli |
| Dashboard di browser (termasuk Home, grafik, modal kategori, LIST RULE) | **Belum diuji di browser/HP** |
| Deploy ke hosting cPanel sungguhan | **Belum dilakukan** |
| Node di VPS membaca hosting dan membalas WhatsApp dalam alur penuh | **Belum diuji dari VPS** |
| Token bridge yang sempat bocor (commit lama) | **Harus dirotasi** sebelum produksi |

Jadi: siap dicoba bertahap di lingkungan uji. **Belum siap dipakai ke pelanggan**
sampai daftar di bagian "Checklist sebelum produksi" selesai.

## Isi repo

| Path | Jalan di | Isi |
|---|---|---|
| `index.js`, `src/` | VPS | Bridge Baileys: QR pairing, kirim/terima pesan, auto-reply, worker antrean |
| `php/` | Hosting | Dashboard + `api.php` + `lib/` + `routes/` + `install/` (schema SQL) |
| `tests/` | VPS | Test Node (`node --test`) |
| `php/tests/` | Lokal (XAMPP) | Test PHP (`php tests/run.php`) |

Node menarik antrean (`command_queue`, `scheduled_messages`) dari PHP dan
melaporkan hasilnya balik. Versi keduanya harus cocok.

## Prasyarat

- **VPS:** Node.js 20 atau lebih baru, npm, PM2 (untuk menjalankan terus-menerus).
- **Hosting:** PHP 7.4 (tanpa Composer), MySQL/MariaDB, Apache dengan
  `.htaccess` aktif, ekstensi `zip`, `pdo_mysql`, dan `mbstring`.
- **Lokal (untuk test):** XAMPP dengan Apache, PHP 7.4, dan MySQL.

## 1. Database (hosting)

Buat database dan user MySQL di cPanel, lalu jalankan:

```bash
mysql -u USER -p DBNAME < php/install/schema.sql
```

`schema.sql` aman dijalankan ulang (`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`).
Tabel `contact_categories` dibuat otomatis oleh aplikasi saat pertama dipakai.

**Upgrade dari versi lama saja:** jalankan migrasi di `php/install/` sesuai urutan:

1. `migration-2026-10-device-id.sql` — hanya kalau database lama belum punya
   `ON UPDATE CASCADE` pada FK device. Baca isinya dulu.
2. `migration-2026-11-ai-source.sql` — aman diulang. Mematikan baris `ai_bots`
   yang tidak punya rule AI aktif (sisa jalur lama). Wajib dijalankan sekali.

## 2. Upload dashboard (hosting)

Upload isi `php/` ke document root atau subfolder (contoh `wa-gateway/`):

- Ikut: `api.php`, `app.html`, `routes/`, `lib/`, `js/`, `css/`, `install/`,
  `.htaccess`, `config.example.php`.
- **Jangan ikut:** `tests/`, `config.php` lokal milik kamu, file `.env`, dan
  apa pun yang berisi kredensial.

`.htaccess` memblokir akses ke `config.php`, `*.sql`, `*.log`, `*.md`, `lib/`, dan
`install/` dari browser. Pastikan file itu ikut ter-upload dan `.htaccess` aktif.

### Konfigurasi di hosting

```bash
cp config.example.php config.php     # di hosting, lalu edit
```

Isi `config.php` atau pakai environment variable (lebih aman):

```
WA_DB_HOST, WA_DB_NAME, WA_DB_USER, WA_DB_PASS
WA_BASE_URL      # https://domainmu.tld/wa-gateway
WA_CRON_TOKEN    # php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

`config.php` sudah di-gitignore. Jangan pernah di-commit.

## 3. Token bridge (harus sama di tiga tempat)

`GATEWAY_TOKEN` di `.env` VPS, `settings.NODE_API_TOKEN`, dan `users.api_token`
harus sama persis. Kalau tidak, Node menerima `401` terus-menerus dan dashboard
tidak menunjukkan apa-apa — device tetap tampak `connected`.

Cara aman: di dashboard, **Pengaturan → Ganti Bridge Token**. Salin nilai baru
ke `.env` di VPS. Token yang pernah ada di repo git **harus** dirotasi.

## 4. Akun dan kunci Gemini

- Buat akun admin lewat halaman daftar dashboard, lalu login.
- **Matikan pendaftaran publik** setelah akun pertama dibuat. Fitur ini belum
  punya tombol di dashboard — sementara, batasi akses ke halaman daftar di
  level server.
- Setiap pemilik device mengisi **kunci Gemini sendiri** di Pengaturan. AI
  memakai kunci pemilik device, bukan kunci user yang sedang login.

## 5. VPS (bridge Node)

```bash
git clone <repo> wagateway && cd wagateway
cp .env.example .env                # lalu isi nilai sebenarnya
npm ci --omit=dev
```

Isi `.env`:

```
GATEWAY_BASE_URL=https://domainmu.tld/wa-gateway/api.php/api/v1
GATEWAY_TOKEN=<token dari langkah 3>
PORT=3000
TZ=Asia/Jakarta
BAILEYS_LOG_LEVEL=warn
POLL_INTERVAL_SEC=3
MAX_RETRY_ATTEMPTS=3
```

`GATEWAY_BASE_URL` harus alamat **hosting**, bukan `localhost`. Nilai `localhost`
hanya untuk pengembangan lokal.

Jalankan dengan PM2:

```bash
pm2 start index.js --name wagateway --time
pm2 save && pm2 startup
```

`/health` di `PORT` hanya untuk monitor lokal, tidak perlu dibuka ke internet.
Hanya butuh koneksi **keluar** ke hosting (HTTPS 443) dan ke
`generativelanguage.googleapis.com` (untuk AI).

**Restart Node:** `/health` berubah, tetapi session WhatsApp biasanya tetap.
Kalau WhatsApp meminta scan QR ulang setelah restart, itu bukan bug.

## 6. Pairing device

1. Dashboard → Devices → tambah device. Node membuat folder session di VPS.
2. Scan QR yang muncul di dashboard dari HP.
3. Tunggu status `connected`.

Jangan hapus folder `sessions/` di VPS, kecuali kamu memang ingin scan ulang.

## 7. Cron (opsional)

`POST /api/v1/cron/retention` membersihkan rate limit basi, antrean yang
menggantung, dan `command_queue` yang menumpuk. **Tidak menghapus pesan**
selama `RETENTION_DAYS = 0` (default).

```
curl -s -X POST -H "X-Cron-Token: <WA_CRON_TOKEN>" \
  https://domainmu.tld/wa-gateway/api.php/api/v1/cron/retention
```

## Checklist sebelum produksi

- [ ] Token bridge sudah dirotasi, dan token lama tidak dipakai lagi.
- [ ] `config.php` dan `.env` tidak ada di git.
- [ ] `GATEWAY_BASE_URL` dan `base_url` menunjuk ke domain HTTPS, bukan localhost.
- [ ] Migrasi `ai-source` sudah dijalankan di hosting.
- [ ] Pendaftaran publik sudah dimatikan.
- [ ] Dashboard sudah dibuka di browser desktop dan HP, dan tampilannya sudah dicek.
- [ ] Dari HP, kirim `halo` ke device uji: tidak ada balasan.
- [ ] Buat satu rule manual, kirim kata kuncinya: balasan dari rule.
- [ ] Nonaktifkan rule itu: tidak ada balasan lagi.
- [ ] Satu rule AI dengan kunci Gemini asli: balasan dengan `source = ai` tercatat di Riwayat.
- [ ] Satu blast kecil ke nomor sendiri: status terkirim dan balasannya masuk Home.
- [ ] Persetujuan pemilik nomor penerima (PDP) untuk blast ke nomor pelanggan.

## Test

```bash
npm test                      # Node: 512 test
cd php && php tests/run.php   # PHP: 24 suite, dijalankan di XAMPP
```

Test PHP membutuhkan XAMPP yang berjalan dan database uji (`WA_TEST_DB_NAME`,
mis. `wa_gateway_test`). Runner menyalin `php/` ke salinan uji dan membersihkan
database uji setelah selesai. Database aplikasi tidak disentuh.

File yang tidak masuk git tetapi dibutuhkan untuk test: `config.php` dan
`tests/credentials.php` (atau env `WAGW_TEST_USER` / `WAGW_TEST_PASS`).

## Catatan operasional

**`syncFullHistory: false` wajib** di `makeWASocket`. Default Baileys `true`
memicu `428 Connection Terminated`, dan QR tidak pernah muncul. Jangan hapus baris ini.

**Jeda anti-ban.** `MESSAGE_DELAY_MIN` / `MESSAGE_DELAY_MAX` di Pengaturan dipakai
worker untuk menunda antar pesan. Kalau muncul `428`, jangan restart berulang —
setiap percobaan baru memperpanjang penundaan.

**Balasan bot hanya lewat rule.** Tanpa rule manual atau rule AI yang aktif, bot
tidak membalas apa pun. Rule manual dicek dulu; AI hanya untuk pesan yang tidak
cocok dengan rule manual.

**Kontak tidak disimpan otomatis dari balasan bot.** Gunakan tombol **Simpan
kontak** di Riwayat Balasan untuk menyimpan nomor pembalas.

**Nomor HP dan isi chat muncul di log.** `sessions/` berisi kunci kripto yang
cukup untuk masuk ke akun WhatsApp kamu. Jangan pernah masuk git.

**Format file jadwal dan riwayat: Excel.** Import WA Schedule, ekspor Riwayat,
dan Unduh Template memakai `.xlsx` yang ditulis dan dibaca `php/lib/xlsx.php`
(`ZipArchive`, tanpa library tambahan). Saat mengisi `.xlsx`, format kolom nomor
dan tanggal sebagai **Teks**, supaya `0812...` tidak berubah jadi `812...` atau
tanggal jadi angka serial.

## Riwayat perubahan

Lengkap di [CHANGELOG.md](CHANGELOG.md).
