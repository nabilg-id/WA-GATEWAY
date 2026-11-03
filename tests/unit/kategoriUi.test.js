'use strict';

/**
 * Modal kategori kontak (Kelola Kategori, Pilih kategori, Kategori Baru, Detail, Hapus).
 * Test statis: memastikan elemen, fungsi, dan penanganan error ada di tempatnya.
 * Tidak ada dialog window.prompt, karena sudah diganti modal.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const CONTACTS = read('js', 'pages', 'contacts.js');
const API = read('js', 'core', 'api.js');
const HTML = read('app.html');

function fnBody(src, header) {
  const start = src.indexOf(header);
  assert.ok(start > -1, header + ' tidak ditemukan');
  const end = src.indexOf('\n}\n', start);
  assert.ok(end > -1, 'penutup ' + header + ' tidak ditemukan');
  return src.slice(start, end + 3);
}

test('api: endpoint kategori kontak tersedia', () => {
  assert.match(API, /contactCategories\(\)\s*\{[^}]*\/contacts\/categories/);
  assert.match(API, /createContactCategory\(label\)\s*\{[^}]*\/contacts\/categories/);
});

test('app.html: modal daftar, detail, dan Kategori Baru ada', () => {
  for (const id of ['modalKategori', 'modalKategoriDetail', 'modalKategoriBaru', 'kategoriBody', 'kbNama', 'kbSimpan', 'kbError', 'cCategoryPick']) {
    assert.ok(HTML.includes('id="' + id + '"'), 'elemen #' + id + ' harus ada');
  }
  assert.match(HTML, /<input type="hidden" id="cCategory">/, 'nilai kategori kontak disimpan di input tersembunyi');
});

test('tidak ada window.prompt untuk kategori baru (sudah diganti modal)', () => {
  assert.ok(!/window\.prompt\(/.test(CONTACTS), 'window.prompt tidak boleh dipakai lagi');
});

test('Kelola Kategori dan tombol Pilih kategori membuka modal yang benar', () => {
  assert.match(CONTACTS, /'Kelola Kategori'/);
  assert.match(CONTACTS, /openKategoriModal\(\{ pick: true \}\)/);
  assert.match(CONTACTS, /function openKategoriModal\(opts\)/);
});

test('mode pilih: baris punya tombol Pilih dan pilihan Tanpa kategori', () => {
  const table = fnBody(CONTACTS, 'function kategoriTable(list)');
  assert.match(table, /KATEGORI_MODE === .pick./);
  assert.match(table, /pilihKategori\(k\.value\)/);
  const load = fnBody(CONTACTS, 'function loadKategoriList()');
  assert.match(load, /pilihKategori\(''\)/);
});

test('pilihKategori mengisi kontak lalu menutup daftar', () => {
  const fn = fnBody(CONTACTS, 'function pilihKategori(value)');
  assert.match(fn, /\$id\('cCategory'\)/);
  assert.match(fn, /refreshCategoryField\(\)/);
  assert.match(fn, /Modal\.close\('modalKategori'\)/);
});

test('simpan kategori baru: nama kosong ditolak, 409 ditampilkan di modal', () => {
  const fn = fnBody(CONTACTS, 'function simpanKategoriBaru()');
  assert.match(fn, /Nama kategori wajib diisi/);
  assert.match(fn, /err && err\.status === 409/, 'kategori sudah ada (409) harus ditangani');
  assert.match(fn, /kategoriBaruError\('Kategori ini sudah ada\.'\)/);
  assert.match(fn, /Api\.createContactCategory\(nilai\)/);
});

test('hapus kategori memakai Api.del dengan nilai terenkode dan konfirmasi', () => {
  const fn = fnBody(CONTACTS, 'function hapusKategori(k)');
  assert.match(fn, /window\.confirm\(/);
  assert.match(fn, /Api\.del\('\/contacts\/categories\/' \+ encodeURIComponent\(k\.value\)\)/);
  assert.match(fn, /loadKategoriList\(\)/, 'daftar diperbarui setelah hapus');
});

test('kategori bawaan tidak bisa dihapus dari tombol (disabled)', () => {
  const table = fnBody(CONTACTS, 'function kategoriTable(list)');
  assert.match(table, /disabled: !!k\.is_default/);
});
