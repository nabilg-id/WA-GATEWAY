# WA-Gateway & WA Blast Ecosystem

Solusi lengkap WhatsApp Gateway, Web Dashboard, Chrome Extension (WA Blast Pro), dan Mobile App (Flutter).

```
┌──────────────────────────────────────────────────────────────────────────────────┐
│                             EKOSISTEM WA-GATEWAY                                 │
├─────────────────────────┬────────────────────────────┬───────────────────────────┤
│    KLIEN PENGGUNA       │        BACKEND             │     WHATSAPP BRIDGE       │
├─────────────────────────┼────────────────────────────┼───────────────────────────┤
│  Chrome Extension       │  Web Dashboard & REST API  │  Node.js + Baileys Engine │
│  (WA-GATEWAY-extension) │  (php/ + MySQL)            │  (index.js, src/ - VPS)   │
│  - Docked Drawer WA Web │  - Multi-device manager    │  - Multi-device pairing   │
│  - Blast massal & delay │  - Scheduled blasts        │  - Kirim/terima pesan     │
│  - Template & Auto-Bot  │  - Gemini AI Auto Reply    │  - Worker antrean blast   │
│  - WA Saver scraper     │  - Contact categories      │  - Webhook reporting      │
│                         │                            │                           │
│  Mobile App (Flutter)   │                            │                           │
│  (flutter_app/)         │                            │                           │
│  - Device monitoring    │                            │                           │
│  - Blast trigger & QR   │                            │                           │
└─────────────────────────┴────────────────────────────┴───────────────────────────┘
```

Arah komunikasi backend disengaja **satu arah**: shared hosting biasanya memblokir outbound ke IP/port non-standar VPS. Oleh karena itu, **Node.js selalu yang mengambil antrean dari hosting via HTTPS + Bearer token**, dan PHP tidak pernah membuka koneksi langsung ke VPS.

---

## Isi Repositori (Monorepo)

| Direktori / Path | Lingkungan | Komponen & Fungsi |
|---|---|---|
| `index.js`, `src/` | VPS (Node.js 20+) | **Gateway Engine (Baileys):** QR pairing, sinkronisasi pesan, auto-reply bot, worker antrean pesan (`command_queue`). |
| `php/` | Hosting (PHP 7.4+ & MySQL) | **Web Dashboard & Core API:** Manajemen akun, device, kontak/kategori, template, scheduler blast, integrasi AI Gemini. |
| `WA-GATEWAY-extension/` | Browser Google Chrome (MV3) | **WA Blast Pro Extension:** Ekstensi docked drawer WhatsApp Web untuk broadcast instan, campaign, template pesan, scraper kontak, dan bot. |
| `flutter_app/` | Android / iOS (Flutter 3.x) | **Mobile Application:** Aplikasi mobile untuk monitoring status gateway, pairing QR, dan pengiriman pesan cepat. |
| `tests/` | VPS / Lokal | **Automated Tests (Node.js):** Pengujian unit & integrasi Baileys bridge (`node --test`). |
| `php/tests/` | Lokal (XAMPP / CLI) | **Automated Tests (PHP):** 24 test suite untuk validasi API, database, dan rule matching. |

---

## Fitur Utama

### 1. WA Blast Pro Chrome Extension (`WA-GATEWAY-extension/`)
- **Docked Sidebar Drawer:** Terintegrasi langsung di dalam antarmuka WhatsApp Web (`web.whatsapp.com`) dengan toggle floating action button.
- **Kirim Blast Massal:** Pengiriman pesan massal teks dan media dengan random delay anti-banned.
- **Campaign & Penjadwalan:** Pelacakan status broadcast dan riwayat pengiriman.
- **Label & Kategori Kontak:** Manajemen kontak dengan dukungan import & export file Excel (`.xlsx`) dan CSV.
- **Template Pesan Dinamis:** Pengelolaan template pesan dengan placeholder (contoh: `{nama}`), auto-persistence across session, serta backup vault lokal otomatis.
- **Auto Reply Bot:** Balasan otomatis berbasis kata kunci / regex langsung dari browser.
- **WA Saver (Scrap Kontak):** Ekstraksi kontak chat, kontak buku telepon, serta anggota grup WA ke CSV / Excel.
- **Tools & Ekosistem:** Quick launcher menuju Web Dashboard dan integrasi ekosistem.

### 2. WhatsApp Gateway Engine (`src/` & `index.js`)
- Ditenagai Baileys multi-device socket.
- Polling antrean otomatis (`command_queue`) dari database hosting.
- Penanganan anti-banned dengan random delay (`MESSAGE_DELAY_MIN` & `MESSAGE_DELAY_MAX`).
- Endpoint `/health` lokal untuk monitoring proses PM2.

### 3. Web Dashboard & REST API (`php/`)
- Antarmuka web responsif untuk pengelolaan kampanye blast dan kontak.
- Bot Auto Reply cerdas: Rule manual (keyword/regex) dan fallback AI (Google Gemini).
- Import & Export Excel native tanpa dependensi Composer eksternal (menggunakan `ZipArchive`).
- Keamanan token terpusat (`GATEWAY_TOKEN` / `WA_CRON_TOKEN`).

### 4. Mobile Client (`flutter_app/`)
- Monitoring koneksi device WhatsApp dari smartphone.
- Scan QR code langsung dari layar HP.
- Pengaturan profil dan pemicu kampanye blast cepat.

---

## Panduan Instalasi & Penggunaan

### A. Chrome Extension (WA Blast Pro)

1. Buka browser Google Chrome dan buka `chrome://extensions/`.
2. Aktifkan **Developer mode** di pojok kanan atas.
3. Klik tombol **Load unpacked** di pojok kiri atas.
4. Pilih folder `WA-GATEWAY-extension/` dari repositori ini.
5. Buka tab baru ke `https://web.whatsapp.com/` dan login ke akun WhatsApp Anda.
6. Drawer WA Blast Pro akan otomatis terpasang di sisi kiri WhatsApp Web dengan ikon floating switch yang elegan. Anda juga bisa mengklik icon ekstensi di toolbar Chrome untuk membuka menu cepat.

### B. Database & Web Dashboard (Hosting cPanel)

1. **Import Database:**
   Buat database MySQL di cPanel, lalu import skema:
   ```bash
   mysql -u USER -p DBNAME < php/install/schema.sql
   ```
2. **Upload Berkas:**
   Upload isi folder `php/` ke direktori web Anda (misal `public_html/wa-gateway/`).
   - Berkas yang diupload: `api.php`, `app.html`, `routes/`, `lib/`, `js/`, `css/`, `install/`, `.htaccess`, `config.example.php`.
   - **Jangan upload:** berkas `.env`, kredensial lokal, atau folder `tests/`.
3. **Konfigurasi Server:**
   Salin `config.example.php` menjadi `config.php`:
   ```bash
   cp config.example.php config.php
   ```
   Lengkapi kredensial database (`WA_DB_HOST`, `WA_DB_NAME`, `WA_DB_USER`, `WA_DB_PASS`), `WA_BASE_URL`, dan buat `WA_CRON_TOKEN`.

### C. Gateway Engine (VPS Node.js)

1. **Clone dan Install Dependensi:**
   ```bash
   git clone <repo-url> wagateway && cd wagateway
   cp .env.example .env
   npm ci --omit=dev
   ```
2. **Konfigurasi `.env`:**
   ```ini
   GATEWAY_BASE_URL=https://domainanda.com/wa-gateway/api.php/api/v1
   GATEWAY_TOKEN=<token_dari_dashboard_pengaturan>
   PORT=3000
   TZ=Asia/Jakarta
   BAILEYS_LOG_LEVEL=warn
   POLL_INTERVAL_SEC=3
   MAX_RETRY_ATTEMPTS=3
   ```
3. **Jalankan via PM2:**
   ```bash
   pm2 start index.js --name wagateway --time
   pm2 save && pm2 startup
   ```

### D. Mobile App (`flutter_app/`)

1. Pastikan Flutter SDK 3.13+ sudah terpasang di sistem.
2. Masuk ke direktori `flutter_app/`:
   ```bash
   cd flutter_app
   flutter pub get
   flutter run
   ```

---

## Token & Keamanan Bridge

`GATEWAY_TOKEN` di `.env` VPS, `settings.NODE_API_TOKEN`, dan `users.api_token` di database harus sinkron. Jika tidak cocok, Node akan mendapatkan respons `401 Unauthorized`.
- Untuk mengganti: Masuk ke Web Dashboard, buka menu **Pengaturan -> Ganti Bridge Token**.
- Salin token baru ke berkas `.env` di VPS, lalu restart daemon PM2.

---

## Pengujian (Testing)

```bash
# Uji coba Node.js Gateway Engine
npm test

# Uji coba PHP Backend (di lingkungan lokal / XAMPP)
cd php && php tests/run.php
```

---

## Catatan Operasional & Anti-Banned

- **`syncFullHistory: false` Wajib:** Parameter ini dikonfigurasi di socket Baileys untuk mencegah error `428 Connection Terminated` dari WhatsApp.
- **Anti-Ban Interval Jeda:** Selalu atur jeda antar pesan blast (`MESSAGE_DELAY_MIN` dan `MESSAGE_DELAY_MAX`) minimal 5-15 detik agar akun WhatsApp tidak terdeteksi sebagai spammer.
- **Kerahasiaan Kredensial:** Folder `sessions/`, file `.env`, `config.php`, dan file kredensial lainnya sudah masuk dalam `.gitignore` dan tidak boleh di-commit ke publik.

---

## Lisensi & Kontribusi

Dikelola untuk kebutuhan integrasi internal dan ekosistem WA Blast. Lihat [CHANGELOG.md](CHANGELOG.md) untuk catatan rilis versi.
