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

## Isi repo

| Path | Runs on | Isi |
|---|---|---|
| `index.js`, `src/` | VPS | Bridge Baileys: QR pairing, kirim pesan, terima pesan, auto-reply |
| `php/` | Hosting | Dashboard 8 halaman + `api.php` + 11 library + schema MySQL |
| `tests/` | VPS | Test Node (`node --test`) |
| `php/tests/` | Hosting | Test PHP (12 suite) |

Keduanya harus punya versi yang cocok: Node menarik `command_queue` dari PHP,
PHP menulis antrean itu dan menerima laporan balik.

## Deploy

### 1. Hosting (cPanel)

```bash
cd php
cp config.example.php config.php      # isi kredensial DB
cp tests/credentials.example.php tests/credentials.php
```

`config.php` dan `tests/credentials.php` **sudah di-gitignore** dan tidak akan
pernah ikut ter-commit. Untuk produksi, nilai sensitif bisa datang dari
environment variable, jadi file config tidak perlu diubah sama sekali:

```
WA_DB_HOST, WA_DB_NAME, WA_DB_USER, WA_DB_PASS
WA_BASE_URL      # https://domainmu.tld/wa-gateway
WA_CRON_TOKEN    # php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Buat tabel:

```bash
mysql -u USER -p DBNAME < php/install/schema.sql
```

`schema.sql` aman dijalankan berulang (`CREATE TABLE IF NOT EXISTS` +
`INSERT IGNORE`).

Lalu upload `php/` ke document root. File sensitif (`config.php`, `lib/`,
`install/`) sudah diblokir `.htaccess`.

### 2. VPS

```bash
git clone <repo> wagateway && cd wagateway
cp .env.example .env
npm ci --omit=dev
```

`.env`:

```
GATEWAY_BASE_URL=https://domainmu.tld/wa-gateway/api.php/api/v1
GATEWAY_TOKEN=<dari dashboard: Settings -> Ganti Bridge Token>
PORT=3000
TZ=Asia/Jakarta
BAILEYS_LOG_LEVEL=warn
POLL_INTERVAL_SEC=3
```

Jalankan dengan PM2:

```bash
pm2 start index.js --name wagateway --time
pm2 save && pm2 startup
```

`/health` di `PORT` (default 3000) hanya untuk monitor lokal — tidak perlu
dibuka ke internet.

### 3. Cron (opsional)

`POST /api/v1/cron/retention` membersihkan rate limit basi, antrean
menggantung, dan `command_queue` yang menumpuk. **Tidak menghapus pesan**
selama `RETENTION_DAYS = 0` (default: simpan selamanya).

cPanel cron:

```
curl -s -X POST -H "X-Cron-Token: <token>" \
  https://domainmu.tld/wa-gateway/api.php/api/v1/cron/retention
```

## Test

```bash
npm test                      # Node: 34 test, nol dependency tambahan
cd php && php tests/run.php   # PHP: 4 suite, 155 assertion
```

Test PHP butuh XAMPP/Airy PHP yang bisa mengakses database, plus dua file
lokal yang tidak masuk git (`config.php` dan `tests/credentials.php`).
Keduanya tidak ada → runner berhenti dengan pesan langkah yang jelas, bukan
`require(): Failed opening required`.

## Yang perlu diubah sebelum produksi

- `php/config.php`: `base_url` masih `localhost` (dipakai untuk link QR dan
  nama file ekspor Excel) dan `force_https` masih `false`.
- `.env` Node: `GATEWAY_BASE_URL` masih `localhost`.
- `cron_token` di produksi: set lewat `WA_CRON_TOKEN`, jangan tulis di file.
  Handler menolak nilai contoh secara eksplisit, jadi kalau lupa diganti
  endpoint-nya mati — bukan terbuka.

## Catatan operasional

**`syncFullHistory: false` wajib** di `makeWASocket`. Default Baileys adalah
`true`, yang membuat Baileys meminta full history sync. Untuk koneksi yang
belum terdaftar (belum scan QR) WhatsApp menolak dan menutup socket dengan
`428 Connection Terminated` — gejalanya QR tidak pernah muncul sama sekali.
Jangan hapus baris ini.

**Jeda anti-ban.** `MESSAGE_DELAY_MIN` / `MESSAGE_DELAY_MAX` di halaman
Pengaturan benar-benar dipakai worker untuk menunda antar pesan. Kalau
muncul `428`, jangan me-restart berulang — setiap percobaan baru
memperpanjang penundaan. Worker sudah punya cooldown otomatis.

**Nomor HP dan isi chat muncul di log.** `sessions/` berisi kunci kripto
yang cukup untuk masuk ke akun WhatsApp kamu. Jangan pernah masuk git.

**Format file jadwal dan riwayat: Excel.** Import WA Schedule, ekspor
Riwayat, dan tombol Unduh Template semuanya memakai `.xlsx` asli, yang ditulis
dan dibaca `php/lib/xlsx.php` memakai `ZipArchive` — tanpa library tambahan,
tanpa Composer. Jalur CSV/TSV dan paste teks **tetap ada** sebagai cadangan,
dan preview-nya masih dihitung di browser supaya tidak terasa lambat.

Dua hal yang harus diketahui saat mengisi `.xlsx`:

- **Format kolom nomor sebagai Teks** (Format Cells > Text). Kalau tidak,
  Excel menyimpannya sebagai angka dan `0812...` bisa berubah jadi
  `812...` atau `8.12E+10`.
- **Format kolom tanggal sebagai Teks** juga sebaiknya. Kalau tidak, Excel
  menyimpannya sebagai angka serial (`2026-10-10` = `46306`), dan kode
  harus mengonversinya kembali sebelum menjadwalkan.

Keduanya sudah ditangani di kode, jadi tidak wajib — tapi jauh lebih murah
dicegah dari sisi user.

## Status

Sudah terverifikasi: pairing QR, persistensi session saat restart, kirim
pesan end-to-end dengan `wa_message_id` asli, test suite di kedua sisi.

Belum selesai: delivery/read receipt, `messages.error` belum ditulis
(alasan gagal tidak muncul di Riwayat), media sending (gambar/audio/dokumen),
contact saver belum menarik dari address book.

Riwayat perubahan lengkap di [CHANGELOG.md](CHANGELOG.md).