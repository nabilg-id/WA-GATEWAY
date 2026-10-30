'use strict';

/**
 * Test halaman Pengaturan versi kotak menu + modal.
 *
 * Halaman hanya menampilkan kotak per bagian; isi formnya ada di modal.
 * Modal sengaja ditaruh DI DALAM node halaman, bukan di document.body:
 * router mengganti node itu setiap navigasi, jadi modal ikut hilang dan
 * tidak menumpuk dengan id kembar setiap kali Pengaturan dibuka ulang.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const SRC = fs.readFileSync(path.join(PHP, 'js', 'pages', 'pengaturan.js'), 'utf8');
const CSS = fs.readFileSync(path.join(PHP, 'css', 'app.css'), 'utf8');

test('setiap bagian jadi kotak menu yang membuka modal sendiri', () => {
  const keys = (SRC.match(/settingModal\('([a-z]+)'/g) || []).map((s) => s.split("'")[1]);
  assert.deepEqual(keys, ['akun', 'token', 'antiban', 'ketik', 'schedule', 'ops', 'audit']);
  assert.ok(/Modal\.open\(id\)/.test(SRC), 'kotak membuka modal');
  assert.ok(/class: 'card setting-tile'/.test(SRC));
  assert.ok(/(^|\n)\.setting-tile\s*\{/.test(CSS), '.setting-tile harus punya gaya');
});

test('modal punya tombol X dan menutup saat area luar diklik', () => {
  const fn = SRC.slice(SRC.indexOf('function settingModal('));
  const body = fn.slice(0, fn.indexOf('\n}\n'));
  assert.ok(/modal-x/.test(body) && /'aria-label': 'Tutup'/.test(body));
  assert.ok(/e\.target === this/.test(body), 'hanya klik pada overlay yang menutup');
});

test('modal ada di dalam node halaman, tidak ditempel ke document.body', () => {
  assert.ok(!/document\.body\.appendChild/.test(SRC));
  assert.ok(!/buildModal\(/.test(SRC));
});

test('checkbox pendaftaran yang tidak pernah tersimpan sudah dihapus', () => {
  // ALLOW_REGISTER tidak ada di Settings::writableKeys dan tidak dibaca
  // server mana pun - pendaftaran selalu dibuka. Checkbox yang mengaku
  // menyembunyikan form Daftar menyesatkan operator.
  assert.ok(!/ALLOW_REGISTER/.test(SRC));
});
