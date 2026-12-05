# Integrasi WA Contact Saver

Dokumen ini menjelaskan pengiriman daftar kontak dari WA Contact Saver ke WA Gateway.

## 1. Ambil API token akun Superadmin

API token akun dibuat otomatis oleh WA Gateway dan dikirim di response saat Superadmin login, pada properti `api_token`.

1. Login ke WA Gateway menggunakan akun Superadmin.
2. Di browser, buka Developer Tools → **Network**.
3. Muat ulang dashboard atau login kembali, lalu pilih request `GET /api.php/api/v1/auth/me` (atau request login).
4. Buka tab **Response** dan salin nilai `api_token`.

Jangan gunakan token di menu **Pengaturan → Token Bridge Node.js**. Token itu hanya untuk koneksi server Node.js. Jangan tempel API token ke chat, repository, atau aplikasi yang tidak dipercaya. Jika bocor, logout/suspend/rotasi akun sesuai prosedur operasional dan buat token baru.

## 2. Endpoint import kontak

URL produksi:

```text
POST https://wablast.mikro.co.id/api.php/api/v1/blast/import-json/contacts
```

Headers:

```http
Authorization: Bearer <API_TOKEN_AKUN_SUPERADMIN>
Content-Type: application/json
Accept: application/json
```

Body menerima `contacts` atau `recipients`, maksimal 5.000 item per request. Setiap item menerima nomor pada `phone`, `phone_number`, atau `nomor`; nama pada `name`, `display_name`, atau `nama`.

```json
{
  "contacts": [
    { "phone_number": "081234567890", "display_name": "Budi" },
    { "phone": "+6281398765432", "name": "Sari" }
  ]
}
```

Nomor dinormalisasi ke format 62. Nomor yang tidak valid dilewati. Kontak disimpan pada buku kontak Superadmin dan dapat dipilih melalui **Blast & Schedule → Kontak**.

Contoh `curl`:

```sh
curl -X POST "https://wablast.mikro.co.id/api.php/api/v1/blast/import-json/contacts" \
  -H "Authorization: Bearer $WABLAST_API_TOKEN" \
  -H "Content-Type: application/json" \
  --data '{"contacts":[{"phone_number":"081234567890","display_name":"Budi"}]}'
```

Response sukses berisi `imported` dan daftar `contacts`. Token salah/tidak ada mendapat HTTP 401; token bukan milik Superadmin mendapat HTTP 403. Gunakan HTTPS.

## 3. Memakai file JSON langsung di dashboard

Untuk penggunaan manual, buka **Blast & Schedule → Buat Blast & Schedule → Import (csv/xlsx/json)**, lalu pilih file `.json` dengan struktur `contacts` atau `recipients` seperti contoh di atas. Atau pilih **By API (JSON)** (khusus Superadmin), tempelkan JSON dan klik **Muat JSON**. Setelah itu lanjut isi pesan/jadwal dan pilih device pengirim.

Import file/textarea browser hanya memuat data ke form. Agar WA Contact Saver mengirim data dan menyimpannya ke buku kontak, gunakan endpoint pada bagian 2.
