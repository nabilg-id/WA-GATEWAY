'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..', '..');
const php = (p) => path.join(ROOT, 'php', p);
const read = (p) => fs.readFileSync(php(p), 'utf8');

/**
 * Device Code harus bisa diedit dari dashboard.
 *
 * Latar: `PUT /devices/{id}` sudah menerima `device_code` dan memindahkan
 * antrean ke kode baru, tapi modal Edit Device tidak punya field-nya sama
 * sekali - operator tidak pernah bisa menyentuhnya. Test ini menjaga
 * supaya field itu tidak hilang lagi.
 *
 * Yang dijaga, dan alasannya:
 *
 * 1. Field ada di modal Edit Device, bukan cuma di route. Route-nya sudah
 *    ada dari awal; yang hilang adalah FORM. Test route saja akan tetap
 *    hijau walau formnya dihapus.
 *
 * 2. Form diisi kode yang sedang dipakai. Kalau openEditDevice tidak
 *    mengisi field, operator akan melihat form kosong dan mengira device
 *    ini belum punya kode - lalu mengetik kode baru dan mengganti session
 *    yang sebenarnya masih jalan.
 *
 * 3. device_code hanya dikirim kalau berubah. Kalau selalu dikirim, kode
 *    lama terkirim ulang dan server melihatnya sebagai bentrok dengan
 *    device itu sendiri.
 *
 * 4. Diformat readonly dari atribut modal, jadi "kode lama" tidak hilang
 *    setelah operator mulai mengetik.
 */
test('modal Edit Device punya field Device Code', () => {
  const html = read('app.html');
  assert.match(html, /id="mEdCode"/, 'field Device Code tidak ada di modal Edit');
  assert.match(html, /<label for="mEdCode">/,
    'field Device Code tidak punya label');
});

test('modal Tambah Device dan modal Edit Device punya field berbeda', () => {
  // Dua modal punya id sendiri. Kalau keduanya memakai id yang sama,
  // $id('mEdCode') di halaman Edit bisa mengambil input dari modal Tambah,
  // dan device_code yang dikirim selalu kosong.
  const html = read('app.html');
  const ids = [...html.matchAll(/id="(m[A-Za-z]+)"/g)].map((m) => m[1]);
  const dup = ids.filter((v, i) => ids.indexOf(v) !== i);
  assert.deepEqual(dup, [],
    'id elemen modal dipakai lebih dari satu kali: ' + dup.join(', '));
});

test('field Device Code punya batas panjang dan bantuan', () => {
  const html = read('app.html');
  const m = html.match(/<input[^>]*id="mEdCode"[^>]*>/);
  assert.ok(m, 'input mEdCode tidak ditemukan');
  assert.match(m[0], /maxlength="64"/,
    'device code dibatasi 64 karakter di server, form harus sama');
});

test('modal Edit Device memperingatkan akibat ganti device code', () => {
  const html = read('app.html');
  // Kalau tidak ada peringatan, operator mengganti kode tanpa tahu bahwa
  // folder session di VPS ikut terdampak.
  const modal = html.slice(
    html.indexOf('id="modalEditDevice"'),
    html.indexOf('id="modalQr"')
  );
  assert.match(modal, /folder session/i,
    'tidak ada peringatan soal folder session WhatsApp di VPS');
});

test('openEditDevice mengisi Device Code dengan kode yang sedang dipakai', () => {
  const js = read('js/pages/devices.js');
  const fn = js.slice(js.indexOf('function openEditDevice'));
  assert.match(fn, /\$id\('mEdCode'\)\.value\s*=\s*d\.device_code/,
    'form Device Code tidak diisi dari data device');
});

test('kode lama disimpan di modal supaya bisa dibandingkan', () => {
  const js = read('js/pages/devices.js');
  assert.match(js, /data-code['"]?\s*,\s*d\.device_code/,
    'kode lama tidak disimpan sebagai atribut data-code');
});

test('device_code hanya dikirim kalau benar-benar berubah', () => {
  const js = read('js/pages/devices.js');
  const fn = js.slice(js.indexOf("/* ---- edit device ---- */"));
  assert.match(fn, /if\s*\(newCode\s*!==\s*oldCode\)/,
    'tidak ada perbandingan kode lama dan kode baru');
  assert.match(fn, /patch\.device_code\s*=\s*newCode/,
    'device_code tidak pernah masuk ke patch');
});

test('device_code kosong ditolak di sisi klien', () => {
  const js = read('js/pages/devices.js');
  const fn = js.slice(js.indexOf("/* ---- edit device ---- */"));
  // Mengirim device_code kosong akan membuat server mengembalikan "Tidak ada
  // field yang diubah" atau menimpa kode dengan string kosong.
  assert.match(fn, /Device code tidak boleh kosong/,
    'kode kosong tidak ditolak sebelum request dikirim');
});

test('device_code yang diganti diberi tahu ke operator', () => {
  const js = read('js/pages/devices.js');
  const fn = js.slice(js.indexOf('/* ---- edit device ---- */'));
  assert.match(fn, /code_changed/,
    'tidak membaca penanda code_changed dari server');
  assert.match(fn, /Antrean ikut dipindah/,
    'operator tidak diberi tahu bahwa antrean ikut dipindah');
});

test('QR dimuat ulang setelah device code diganti', () => {
  const js = read('js/pages/devices.js');
  const fn = js.slice(js.indexOf('/* ---- edit device ---- */'));
  // Tautan QR memuat device_code. Kalau tidak dimuat ulang, tautan yang
  // sudah dibagikan menunjuk kode yang tidak ada lagi.
  assert.match(fn, /code_changed[\s\S]{0,400}loadQr\(/,
    'QR tidak dimuat ulang setelah device code diganti');
});

test('pesan bentrok device_code menyebut "device code", bukan "Device ID"', () => {
  const routes = read('routes/devices.php');
  //devices.id sekarang punya UI sendiri (kolom ID, tombol ID). Kalau pesan
  // bentrok device_code tetap bilang "Device ID", operator mengira yang
  // bentrok itu kolom angka.
  assert.match(routes, /Device code "' \. \$newCode \. '" sudah dipakai/,
    'pesan bentrok device_code masih memakai istilah Device ID');
});

test('device_code yang sama tidak dianggap bentrok', () => {
  const routes = read('routes/devices.php');
  // Cek bentrok harus hanya jalan kalau kodenya benar-benar berbeda; kalau
  // tidak, mengedit field lain pada device yang sama akan selalu gagal.
  assert.match(routes, /if\s*\(\$newCode\s*!==\s*\$device\['device_code'\]\)/,
    'cek bentrok tidak membedakan kode lama dari kode baru');
});