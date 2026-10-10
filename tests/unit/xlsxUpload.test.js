'use strict';

/**
 * Test: browser menerima .xlsx dan mengunduh .xlsx.
 *
 * Bagian yang dilihat operator ada di sini. Server sudah bisa baca dan tulis
 * .xlsx (lihat test_xlsx.php dan test_xlsx_http.php) - tapi kalau tombol
 * "Pilih File" masih hanya menerima .csv, dan tombol export masih mengunduh
 * .csv, semua pekerjaan di sisi server tidak terlihat oleh siapa pun.
 *
 * Test ini membaca sumber, bukan menjalankan browser. Alasannya tidak ada
 * DOM di lingkungan test, dan yang perlu dijaga di sini adalah KONTRAK
 * antara form dan server: nama field yang dikirim, ekstensi yang diterima,
 * dan label yang dilihat user.
 *
 * Yang paling rawan di sini:
 *
 * 1. `.xlsx` masuk daftar `accept` TAPI tetap dibaca sebagai teks. Gejalanya
 *    file terpotong dan isinya rubbish - tidak ada error yang menyentuhnya.
 *
 * 2. Label masih menyebut CSV padahal file-nya .xlsx. Murah, tapi operator
 *    tetap melakukan langkah "Save As CSV" yang tidak perlu.
 *
 * 3. Jalur CSV/paste dihapus saat menambah .xlsx. Itu fitur yang masih dipakai
 *    (paste dari Excel menghasilkan tab-separated, bukan file), jadi menghapusnya
 *    adalah regresi, bukan penyederhanaan.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..', '..');
const php = (p) => path.join(ROOT, 'php', p);
const read = (p) => fs.readFileSync(php(p), 'utf8');

const jadwal = read('js/pages/jadwal.js');
const riwayat = read('js/pages/riwayat.js');
const api = read('js/core/api.js');
const appHtml = read('app.html');

// ---------------------------------------------------------------------------
// Input: .xlsx harus diterima DAN dibaca sebagai biner
// ---------------------------------------------------------------------------

test('input file menerima .xlsx dan .xls', () => {
  assert.match(jadwal, /accept:\s*'[^']*\.xlsx/,
    'input file harus menerima .xlsx - kalau tidak, operator tidak bisa memilihnya');
  assert.match(jadwal, /accept:\s*'[^']*\.xls/,
    '.xls (Excel lama) juga harus diterima');
});

test('jalur cadangan CSV/TSV tetap diterima', () => {
  // Paste dari Excel menghasilkan tab-separated, dan banyak operator masih
  // punya file CSV lama. Menghapus ini akan jadi regresi.
  assert.match(jadwal, /accept:\s*'[^']*\.csv/,
    'jalur cadangan .csv harus tetap ada');
  assert.match(jadwal, /accept:\s*'[^']*\.tsv/,
    'jalur cadangan .tsv harus tetap ada');
  assert.match(jadwal, /accept:\s*'[^']*\.txt/,
    'jalur cadangan .txt harus tetap ada');
});

test('.xlsx dibaca sebagai biner, bukan sebagai teks', () => {
  // Ini bug yang paling merusak dan paling tidak terlihat: file .xlsx yang
  // dibaca dengan readAsText menghasilkan byte acak, lalu dikirim ke server,
  // lalu ditolak dengan pesan "file rusak" - padahal file-nya baik-baik saja.
  assert.match(jadwal, /readAsDataURL/,
    '.xlsx harus dibaca lewat readAsDataURL untuk dapat base64');
  assert.match(jadwal, /\.xlsx\?\$\/i\.test\(/,
    'harus ada pengecekan ekstensi .xlsx sebelum memilih jalur baca');
});

test('file non-xlsx tetap dibaca sebagai teks', () => {
  // Kalau readAsText dihapus total, jalur CSV/paste ikut mati.
  assert.match(jadwal, /readAsText/,
    'file csv/tsv/txt tetap harus dibaca sebagai teks');
});

test('payload .xlsx mengirim file_base64, bukan rows', () => {
  assert.match(jadwal, /file_base64/,
    'payload untuk .xlsx harus memakai field file_base64');
  // rows hanya boleh untuk jalur csv/paste.
  const fn = jadwal.slice(jadwal.indexOf('function buildImportPayload'));
  assert.match(fn, /rows/,
    'jalur csv/paste harus tetap mengirim rows');
});

// ---------------------------------------------------------------------------
// Label: yang dilihat user
// ---------------------------------------------------------------------------

test('label dan bantuan tidak lagi menyuruh Save As CSV', () => {
  // Langkah "File > Save As > CSV" hanya ada karena .xlsx tidak bisa dibaca
  // browser. Sekarang bisa, jadi langkah itu tidak perlu lagi dan hanya
  // membuat operator ragu.
  assert.ok(!/Save As/.test(jadwal),
    'jadwal.js masih menyuruh operator melakukan Save As CSV');
  assert.ok(!/Save As/.test(appHtml),
    'app.html masih menyuruh operator melakukan Save As CSV');
});

test('judul input file menyebut Excel, bukan CSV saja', () => {
  assert.ok(!/'File \(CSV\)/.test(jadwal),
    'judul input masih "File (CSV)"');
  assert.match(jadwal, /\.xlsx/,
    'judul atau bantuan harus menyebut .xlsx');
});

test('sub-judul halaman jadwal tetap menyebut Excel', () => {
  assert.match(jadwal, /Excel/,
    'sub-judul halaman jadwal harus menyebut Excel');
});

test('tempatkan catatan kolom tanggal dan nomor sebaiknya format Teks', () => {
  // Dua jebakan Excel yang hanya bisa-coding: kolom tanggal jadi angka serial,
  // dan nomor jadi scientific notation. Kode sudah menanganinya, tapi jauh lebih
  // murah dicegah dari sisi user.
  assert.match(jadwal, /Teks/,
    'butuh catatan agar kolom tanggal/nomor diisi sebagai Teks di Excel');
});

// ---------------------------------------------------------------------------
// Output: export harus .xlsx
// ---------------------------------------------------------------------------

test('export riwayat tidak lagi bernama Export CSV', () => {
  assert.ok(!/Export CSV/.test(riwayat),
    'tombol masih bernama "Export CSV" padahal file-nya .xlsx');
  assert.match(riwayat, /Export Excel|\.xlsx/,
    'tombol export harus menyebut Excel');
});

test('export riwayat mengunduh .xlsx, bukan csv', () => {
  assert.match(riwayat, /\.xlsx/,
    'nama file export harus berakhiran .xlsx');
  assert.ok(!/text\/csv/.test(riwayat),
    'Blob masih memakai tipe text/csv');
});

test('export riwayat memakai Api.blob, bukan Api.text', () => {
  // Response .xlsx harus dipakai apa adanya. Kalau lewat text(), byte-nya
  // berubah dan Excel melaporkan "format tidak didukung".
  assert.match(riwayat, /Api\.blob\(/,
    'export harus memakai Api.blob');
  assert.ok(!/Api\.text\(/.test(riwayat),
    'export tidak boleh memakai Api.text - file biner jadi rusak');
});

test('pesan dialog hapus massal tidak lagi menyebut CSV', () => {
  assert.ok(!/export CSV/i.test(riwayat),
    'saran "export CSV dulu" di dialog hapus masih ada');
});

// ---------------------------------------------------------------------------
// Api.blob
// ---------------------------------------------------------------------------

test('Api.blob ada dan mengembalikan Blob', () => {
  assert.match(api, /blob\(path\)/,
    'Api.blob tidak ada');
  assert.match(api, /res\.blob\(\)/,
    'Api.blob harus mengembalikan res.blob(), bukan res.text()');
});

test('Api.blob melempar ApiError saat gagal', () => {
  const m = api.slice(api.indexOf('blob(path)'));
  assert.match(m.slice(0, 400), /ApiError/,
    'Api.blob harus melempar ApiError, bukan diam-diam mengembalikan undefined');
});

test('Api.text dihapus - tidak ada pemanggilnya lagi', () => {
  // Kalau dibiarkan, ada pemanggil yang masih mengira unduhan biner bisa
  // lewat text() dan file-nya akan rusak.
  assert.ok(!/\btext\(path\)/.test(api),
    'Api.text masih ada padahal tidak ada pemanggilnya');
});

test('Api.scheduleTemplate memanggil route template', () => {
  assert.match(api, /scheduleTemplate/,
    'Api.scheduleTemplate tidak ada');
  assert.match(api, /schedules\/template\.xlsx/,
    'scheduleTemplate harus memanggil route template .xlsx');
});

// ---------------------------------------------------------------------------
// Pesan error jalur .xlsx harus berbeda dari jalur teks
// ---------------------------------------------------------------------------

test('pesan "belum ada data" untuk .xlsx menyebut Tanggal Mulai', () => {
  // Untuk file .xlsx, browser tidak tahu apakah file itu punya kolom tanggal
  // - parsing-nya di server. Jadi operator harus diberi tahu lebih awal.
  const fn = jadwal.slice(jadwal.indexOf('function buildImportPayload'));
  assert.match(fn, /Tanggal Mulai/,
    'pesan untuk jalur .xlsx harus menyebut Tanggal Mulai');
});

test('error handling .xlsx memakai Toast, tidak melempar keluar', () => {
  const fn = jadwal.slice(jadwal.indexOf('function readPickedFile'));
  assert.match(fn, /\.catch\(/,
    'pembacaan .xlsx harus punya .catch - kalau tidak, operator tidak tahu file gagal dibaca');
  assert.match(fn, /reader\.onerror/,
    'FileReader harus punya onerror');
});
