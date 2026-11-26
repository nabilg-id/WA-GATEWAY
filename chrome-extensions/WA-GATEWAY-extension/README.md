# WA Blast Pro - Chrome Extension (Manifest V3)

Ekstensi Google Chrome resmi untuk **WA Blast Pro & WA Saver**, dirancang dengan Manifest V3 murni untuk berjalan mulus di atas **WhatsApp Web** (`https://web.whatsapp.com/`).

Memberikan antarmuka sidebar drawer modern yang docked langsung di sisi kiri WhatsApp Web beserta popup kontrol cepat di toolbar browser.

---

## Fitur Utama

1. **Docked Sidebar Drawer:**
   - Panel navigasi docked di sisi kiri WhatsApp Web dengan floating toggle button.
   - Desain responsif, clean, dan mendukung navigasi instan antar modul.
2. **Kirim Blast Massal:**
   - Kirim pesan teks dan lampiran file/gambar secara massal ke daftar nomor kontak.
   - Dilengkapi random delay proteksi anti-banned.
3. **Campaign Management:**
   - Manajemen daftar kampanye broadcast dan pemantauan riwayat pengiriman pesan.
4. **Label Kontak & Import-Export:**
   - Kelola kategori dan label penerima broadcast.
   - Dukungan penuh import dan export file Excel (`.xlsx`) dan file CSV.
5. **Template Pesan Cerdas:**
   - Manajemen draft template pesan dengan variabel placeholder (seperti `{nama}`).
   - Sistem auto-persistence (template tidak hilang saat logout/refresh) disertai proteksi vault backup lokal otomatis.
6. **Auto Reply Bot:**
   - Aturan balasan otomatis pesan masuk berdasarkan kata kunci dan pencocokan teks.
7. **WA Saver (Scrap Kontak):**
   - Ekstraksi kontak obrolan, kontak tersimpan, dan seluruh anggota grup WhatsApp ke format CSV/Excel.
8. **Integrasi Ekosistem:**
   - Shortcut langsung ke Web Dashboard Advanced dan aplikasi pendukung.

---

## Struktur Direktori

```text
WA-GATEWAY-extension/
├── manifest.json              # Definisi Manifest V3, permissions, CSP
├── background.js              # Service Worker (manajemen background & relay)
├── content-script.js          # Content script isolated world (injeksi drawer & bridge)
├── _locales/                  # Lokalisasi bahasa (id)
├── assets/                    # Styling konten & ikon antarmuka
│   └── content.css
├── icons/                     # Aset ikon ekstensi (16, 48, 128)
└── www/                       # UI antarmuka web ekstensi
    ├── popup.html             # Tampilan popup browser toolbar
    ├── popup.js               # Event handler popup (CSP compliant)
    ├── popup.css              # Styling popup
    └── assets/                # Modul drawer, views, style theme
        ├── wablast-drawer-nav.js
        └── wablast-theme.css
```

---

## Cara Instalasi di Google Chrome

1. Buka browser Google Chrome dan kunjungi alamat `chrome://extensions/`.
2. Aktifkan sakelar **Developer mode** di pojok kanan atas.
3. Klik tombol **Load unpacked** di pojok kiri atas.
4. Pilih folder `WA-GATEWAY-extension/` dari repositori ini.
5. Buka tab baru dan akses `https://web.whatsapp.com/`, lalu login ke akun WhatsApp Anda.
6. Panel drawer **WA Blast Pro** akan otomatis muncul di sisi kiri layar WhatsApp Web dan siap digunakan.
