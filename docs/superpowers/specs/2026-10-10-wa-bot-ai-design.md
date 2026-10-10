# WA Bot — Balasan Otomatis Berbasis Gemini

Tanggal: 2026-10-10
Status: disetujui, siap ditulis jadi implementation plan

## 1. Latar belakang

Halaman "Balas Otomatis" sekarang hanya bisa membalas pesan yang **keyword-nya
cocok persis**. Itu sangat sempit: pertanyaan yang tidak terduga tidak bisa
dijawab, dan setiap variasi kalimat harus ditulis sebagai rule baru.

Kebutuhan sebenarnya: ada satu **rule** yang ditulis operator, dan AI
menerjemahkan rule itu jadi jawaban untuk pertanyaan siapa pun yang masuk.

Rule manual **tidak dibuang**. Ia tetap ada sebagai cadangan yang pasti,
dikenal, dan tidak bergantung pada jaringan pihak ketiga.

## 2. Keputusan yang sudah diambil

| Keputusan | Nilai | Alasan |
|---|---|---|
| Prioritas | AI dulu, rule manual cadangan | Yang Anda minta. Rule manual tetap utuh dan langsung berfungsi lagi begitu AI dimatikan. |
| Konfigurasi AI | Tabel baru `ai_bots`, satu baris per device | `matchRule()` sekarang tidak tersentuh sama sekali. |
| Ingatan percakapan | Tidak ada — rule + satu pesan | Murah, cepat, jawaban selalu sesuai rule. |
| Cakupan chat | Chat pribadi saja | Bot yang menembak balasan ke grup cepat kena ban. |
| Model | `gemini-2.5-flash` | Murah dan cepat; lebih dari cukup untuk membalas chat. |
| Penyimpanan kunci | Tabel `users`, kolom `gemini_api_key` | Kunci adalah milik orang, bukan milik device. |
| Device tanpa pemilik | AI mati | Kunci tidak boleh dipinjam diam-diam ke kuota orang lain. |
| Kegagalan Gemini | Jatuh ke rule manual | Orang tetap dapat jawaban. |
| Timeout | 8 detik | 1–3 detik itu normal; 15 detik terasa seperti kegagalan. |
| Circuit breaker | 5 gagal berturut-turut → skip 10 menit | API key salah tidak boleh membuat setiap pesan menunggu 8 detik. |
| Cooldown per chat | 10 detik | Spam "halo" tidak boleh jadi 3 panggilan API sekaligus. |
| Panjang balasan | Dipotong 4000 karakter | WhatsApp memotong sendiri di angka itu juga. |
| Retry inline | Tidak ada | Retry hanya menggandakan biaya dan menunda balasan. |
| Nama halaman | "WA Bot" | Route `/bot` dan file `bot.js` sudah benar. |

## 3. Arsitektur dan alur data

Alur di `src/whatsapp/handler.js` sekarang:

```
lapor pesan masuk → getReplies() → matchRule() → kirim
```

Alur baru:

```
pesan masuk
  ├─ lapor ke api.php                              (tidak berubah)
  ├─ tidak ada teks? STOP                          (tidak berubah)
  │
  ├─ chat grup?  ya  ──→ skip AI, langsung rule manual
  │         tidak
  ├─ ambil config AI + kunci owner  ← endpoint BARU
  │     tidak aktif / kunci kosong / device tanpa pemilik?
  │        ya  ──→ langsung rule manual
  │
  ├─ cooldown per chat masih aktif?
  │        ya  ──→ langsung rule manual
  │        tidak
  ├─ circuit breaker sedang terbuka?
  │        ya  ──→ langsung rule manual
  │        tidak
  ├─ panggil Gemini (rule + isi pesan, timeout 8 detik)
  │     berhasil ──→ KIRIM, lapor source='ai', STOP
  │     gagal ─────→ rule manual
  │
  └─ rule manual (kode sekarang, tidak diubah)
```

Yang **tidak berubah**: `reportMessage()`, ekstraksi teks, `getReplies()`,
`matchRule()`, `inTimeWindow()`, dan seluruh kode pengiriman rule manual.

## 4. Model data

### 4.1 Tabel baru `ai_bots`

Satu baris per device.

```sql
CREATE TABLE IF NOT EXISTS `ai_bots` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id`      INT UNSIGNED NOT NULL,
  `ai_enabled`     TINYINT(1)   NOT NULL DEFAULT 0,
  `ai_instruction` TEXT         NULL,
  `ai_model`       VARCHAR(64)  NOT NULL DEFAULT 'gemini-2.5-flash',
  `hit_count`      INT UNSIGNED NOT NULL DEFAULT 0,
  `last_used_at`   DATETIME     NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_bots_device` (`device_id`),
  CONSTRAINT `fk_ai_bots_device` FOREIGN KEY (`device_id`)
    REFERENCES `devices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Tidak ada baris = AI mati untuk device itu. Halaman WA Bot membuat baris saat
operator pertama kali menyimpan.

### 4.2 `users.gemini_api_key`

```sql
ALTER TABLE `users` ADD COLUMN `gemini_api_key` VARCHAR(255) NULL AFTER `api_token_created_at`;
```

Disimpan polos, tanpa enkripsi, karena repo ini sudah menyimpan `password_hash`
dan `api_token` dengan cara yang sama. Enkripsi tanpa kunci yang disimpan di
tempat lain hanya menambahIlustrasi keamanan, bukan keamanan.

### 4.3 `messages.source` menambah `'ai'`

```sql
ALTER TABLE `messages`
  MODIFY COLUMN `source` ENUM('manual','api','broadcast','schedule','bot','ai','system')
  NOT NULL DEFAULT 'manual';
```

Balasan AI mengisi `is_reply = 1` dan `matched_reply_id = NULL`, karena tidak
ada rule yang dicocokkan — itulah pembeda kedua setelah `source`.

**Peringatan:** mengubah `ENUM` membuat MySQL membangun ulang tabel `messages`.
Sebelum migrasi ini dijalankan, jumlah baris `messages` harus diperiksa. Kalau
sudah ratusan ribu baris, jalankan di jam sepi. Alternatifnya `source='bot'`
untuk keduanya tidak dipakai: bedanya jadi tidak langsung dibaca dan mudah
salah baca.

### 4.4 `devices.created_by` ditulis ulang

Tidak ada kolom baru. Kolom yang sudah ada sekarang jadi sumber relasi
device → pemilik → API key, dan bisa diubah dari modal Edit Device.
Harapan: `audit_logs` `device.updated` sekarang bisa berarti perubahan
pemilik juga.

## 5. Kontrak API

### Untuk dashboard (bearer sesi + CSRF)

| Metode | Rute | Fungsi |
|---|---|---|
| GET | `/api/v1/users/me` | Ditambah `gemini_key_set` (boolean). Tidak pernah mengirim kunci. |
| PUT | `/api/v1/users/me/gemini-key` | Body `{api_key}` atau `{clear:true}`. Membalas boolean. |
| GET | `/api/v1/devices/{id}/ai-bot` | Config AI device, atau `null` kalau belum ada. |
| PUT | `/api/v1/devices/{id}/ai-bot` | Simpan `ai_enabled` + `ai_instruction`. |
| PUT | `/api/v1/devices/{id}` | Menerima `created_by` baru sebagai pemilik. |

### Untuk Node (bridge token)

| Metode | Rute | Fungsi |
|---|---|---|
| GET | `/api/v1/gateway/ai-bot/{code}` | `{enabled, instruction, model, api_key, reason}` |

`reason` hanya diisi kalau AI tidak bisa jalan: `disabled`, `no_instruction`,
`no_owner`, atau `no_api_key`. Node tidak perlu menebak.

Kunci API ikut di respons ini. Endpoint `/gateway/*` hanya bisa dipanggil Node
dengan bridge token, dan dengan begini hanya satu HTTP per pesan masuk, bukan dua.

## 6. Klien Gemini — `src/whatsapp/aiBot.js`

Node 20 punya `fetch` global, jadi tidak ada dependency baru.

### Seam untuk pengujian

`handler.js` sekarang mengimpor Gateway di baris paling atas
(`const { Gateway } = require('../gateway/client')`), sehingga `handleMessage`
tidak bisa diuji tanpa memalsukan `require.cache`.

Repo ini sudah punya polanya: `scheduleDispatcher` menerima Gateway sebagai
parameter dan diuji dengan `fakeGateway()`. `handleMessage` diubah jadi
`handleMessage(deviceCode, sock, msg, gateway)` dengan `gateway` defaulted ke
instance asli. Semua pemanggil lama tidak berubah karena parameternya opsional.

Fungsi yang dipisah supaya bisa diuji tanpa jaringan:

| Fungsi | Tanggung jawab |
|---|---|
| `isEligible(ctx)` | Grup, nonaktif, cooldown, breaker → boleh atau tidak |
| `buildPrompt(instruction, text)` | Menyusun system + user content |
| `askGemini(config, text)` | Satu request HTTP, timeout 8 detik |
| `cleanReply(raw)` | Buang markdown, potong 4000 karakter |
| `noteSuccess()` / `noteFailure()` | State machine breaker |

Bentuk panggilan:

```
POST https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent
Header: x-goog-api-key: <kunci>
Body: { contents: [{ role: 'user', parts: [{ text: ... }] }],
        generationConfig: { temperature: 0.4, maxOutputTokens: 500 } }
```

`temperature` 0,4 supaya jawaban tidak melebar. `maxOutputTokens` 500 cukup
untuk balasan chat dan membatasi biaya kalau AI mulai bertele-tele.

System instruction memuat rule operator dan aturan: jawab dalam Bahasa
Indonesia, balas dalam 1–3 kalimat, jangan Asking balik nama, jangan
mengclaiming tidak bisa, dan jangan menambahkan markdown.

### State in-memory

Cooldown dan breaker disimpan di `Map` pada proses Node. Keduanya hilang saat
Node restart, dan itu tidak masalah: restart juga membangun ulang semua
koneksi Baileys. Node berjalan sebagai satu proses, jadi tidak ada keadaan yang
bisa tidak sinkron antar proses.

## 7. Penanganan kegagalan

| Situasi | Hasil |
|---|---|
| Gemini 400 (API key salah) | Gagal → rule manual. Naikkan penghitung breaker. |
| Gemini 429 (kuota habis) | Gagal → rule manual. Naikkan penghitung breaker. |
| Timeout 8 detik | Gagal → rule manual. Naikkan penghitung breaker. |
| Network error | Gagal → rule manual. Naikkan penghitung breaker. |
| Respons kosong / diblokir | Gagal → rule manual. |
| Breaker terbuka | Langsung rule manual, tanpa memanggil Gemini sama sekali. |

Tidak ada balasan "sistem sedang sibuk". Kalau Gemini tumbang, orang tetap
mendapat rule manual; kalau tidak ada rule pun, tidak ada balasan — persis
seperti perilaku bot sekarang.

## 8. Keamanan

- `gemini_api_key` tidak pernah masuk respons mana pun ke browser. Yang dikirim
  hanya `gemini_key_set: true|false`.
- `GET /api/v1/users/me` tidak berubah bentuknya, hanya menambah satu boolean.
- Audit log `users.gemini_key_updated` **tanpa nilai kunci**.
- Menghapus kunci: `PUT` dengan `{clear:true}`, kolom di-`NULL`.
- Node tidak pernah menulis kunci ke log. Kegagalan Gemini yang dilog hanya
  kode status dan pesan error, tanpa body respons.

## 9. Antarmuka

### Halaman `/bot` — dua kartu, bukan tab

**Kartu 1 — "AI Bot"**

- Toggle aktif/nonaktif
- Textarea untuk rule (placeholder: aturan persona dan gaya jawaban)
- Baris informasi: model, jumlah balasan, terakhir dipakai
- Peringatan kalau device ini tidak punya pemilik atau pemiliknya belum
  mengisi kunci

**Kartu 2 — "Rule Manual"**

Tabel yang sekarang, tidak berubah satu baris pun.

Kartu AI di atas, bukan tab, karena tab menyembunyikan isi sampai diklik dan
operator sering lupa AI sedang mati karena tidak aktif melihatnya.

### Halaman Pengaturan — kartu "Akun"

Tambah bagian "Kunci Gemini Saya": satu input password, tombol simpan, dan
teks "sudah diisi" kalau kuncinya ada. Sumber koin kuncinya milik orang,
jadi tempatnya halaman akun, bukan halaman WA Bot.

### Rename

"Balas Otomatis" → "WA Bot" di lima tempat: `PageBot.title`, `PageBot.sub`,
label sidebar, heading kartu di dashboard, dan heading "Rule Balasan Otomatis".
Route `/bot` dan file `bot.js` sudah benar.

## 10. Strategi pengujian

**Node — `tests/unit/aiBot.test.js`**, tanpa jaringan:

- `isEligible`: grup ditolak, nonaktif ditolak, cooldown ditolak, breaker
  terbuka ditolak, kondisi normal diterima
- `buildPrompt`: rule dan pesan masuk ke prompt
- `cleanReply`: markdown dibuang, lebih dari 4000 karakter dipotong
- `askGemini` dengan fetch yang dipalsukan: 200, 400, 429, respons kosong,
  timeout
- Breaker: 5 kegagalan membuka, 10 menit lalu menutup, satu sukses
  mereset

**Node — `tests/unit/handlerAiFlow.test.js`**, alur `handleMessage` dengan
`gateway` dan `sock` dipalsukan lewat seam di atas: grup tidak memanggil
Gemini, AI berhasil melewati `matchRule()` sepenuhnya, AI gagal jatuh ke rule
manual, laporan pakai `source='ai'` dan `matched_reply_id` null.

**PHP — `tests/test_ai_bot.php`**: endpoint `ai-bot` CRUD, `gemini_key_set`
tidak pernah bernilai kunci, `PUT` kunci tidak membalas kunci, audit log
tidak memuat nilai, device tanpa `created_by` menghasilkan `reason=no_owner`,
pemilik bisa diubah lewat `PUT /devices/{id}`.

**Statis — `tests/unit/botPage.test.js`**: judul "WA Bot", urutan dua kartu,
label sidebar.

**Di luar `npm test`:** panggilan Gemini sungguhan. Butuh API key asli dan
jaringan; tidak boleh jadi bagian test otomatis.

## 11. Di luar lingkup

- Riwayat percakapan untuk AI (ditolak eksplisit)
- Balasan AI di grup (ditolak eksplisit)
- Embedding, memori jangka panjang, atau basis data vektor
- Streaming balasan
- Berpindah model lain tanpa perlu mengubah kode
- Statistik penggunaan token dan sisa kuota Gemini

Hal-hal di atas ditambahkan setelah kebutuhan nyatanya muncul. Menambahkannya
sekarang berarti menambah tabel, endpoint, dan UI yang belum ada pemakainya.