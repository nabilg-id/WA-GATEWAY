'use strict';

/**
 * Test halaman Antrean (versi sederhana).
 *
 * Kotak statistik memakai kelas grid-5 yang dulu tidak punya aturan CSS,
 * sehingga lima kotak jatuh jadi satu kolom penuh. Jadwal memakai kelas
 * yang sama, jadi aturan ini menjaga dua halaman sekaligus.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const SRC = read('js', 'pages', 'antrean.js');
const CSS = read('css', 'app.css');

test('grid-5 punya aturan: kotak berjajar ke kanan lalu turun ke bawah', () => {
  const m = CSS.match(/(^|\n)\.grid-5\s*\{([^}]*)\}/);
  assert.ok(m, '.grid-5 tidak punya aturan CSS - kotak jatuh jadi satu kolom');
  assert.match(m[2], /repeat\(auto-fit,\s*minmax\(/, 'harus auto-fit supaya membungkus sendiri');
});

test('tabel antrean jadi kartu di HP, tiap kolom punya data-label', () => {
  assert.ok(/class: 'table-stack'/.test(SRC));
  const labels = (SRC.match(/'data-label': '([^']+)'/g) || []).map((s) => s.split("'")[3]);
  assert.deepEqual(labels, ['Waktu', 'Tujuan', 'Pesan', 'Status']);
});

test('disederhanakan: tanpa kolom Percobaan dan tanpa teks penjelasan MySQL', () => {
  assert.ok(!/Percobaan/.test(SRC));
  assert.ok(!/Disimpan di MySQL/.test(SRC));
});

test('filter tanpa label besar tetap terbaca screen reader', () => {
  const n = (SRC.match(/'aria-label': 'Filter /g) || []).length;
  assert.equal(n, 3, 'device, status, sumber masing-masing punya aria-label');
  assert.ok(!/el\('label', \{ text: 'Device' \}\)/.test(SRC));
});
