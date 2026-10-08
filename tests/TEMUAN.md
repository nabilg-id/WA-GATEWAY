# Temuan dari siklus TDD

Dicatat saat menyiapkan test harness (`node --test`, tanpa dependency baru).

## 1. `validate()` punya cabang mati - `GATEWAY_BASE_URL` salah tidak ketahuan

**Lokasi:** `src/config.js:35-37`

```js
baseUrl: process.env.GATEWAY_BASE_URL || 'http://localhost/wa-gateway/api.php/api/v1',  // baris 15
...
if (!cfg.gateway.baseUrl) {            // baris 35 - tidak pernah true
  throw new Error('GATEWAY_BASE_URL wajib diisi di .env.');
}
```

**Dampak:** karena baris 15 sudah memberi default, `GATEWAY_BASE_URL` yang kosong
atau salah ketik **tidak membuat gateway gagal start**. Gateway tetap jalan lalu
menembak host default. Di laptop lokal ini default-nya kebetulan benar, jadi
masalahnya baru muncul saat deploy ke hosting - persis saat tidak ada orang yang
bisa melihat log gateway.

**Status:** test `tests/smoke/config.test.js` mengunci perilaku yang ada (default
memenang). Belum diubah - ini perubahan perilaku, perlu keputusan.

**Opsi perbaikan:**
- (a) hapus cabang mati di baris 35-37 kalau memang tidak pernah dipakai;
- (b) jadikan default `''` (tanpa fallback) supaya `validate()` benar-benar
  enforce - **recommended**, karena membuat config salah ketahuan saat start;
- (c) biarkan saja, dokumentasikan.

**Catatan:** jangan pilih (a) sendirian. Kalau ada deployment yang bergantung pada
fallback localhost, (a)/(b) bisa menjatuhkan gateway di VPS.

## 2. Driver test belum ada

`npm test` sebelumnya `echo "Error: no test specified" && exit 1`. Repo ini belum
pernah punya test. Sekarang sudah ada: `node --test`, tanpa dependency tambahan.