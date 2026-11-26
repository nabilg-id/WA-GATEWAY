'use strict';

/**
 * Baris judul kartu di setiap menu (kecuali Bot Auto Reply).
 *
 * Filter, pencarian, dan tombol aksi harus sejajar dengan Refresh di kanan
 * judul, bukan turun ke baris sendiri. Tombol "Buat ..." yang dulu berdiri
 * di atas kartu (page-action) ikut pindah ke baris itu.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const CSS = read('css', 'app.css');

const MENUS = ['contacts', 'template', 'antrean', 'kirim', 'devices', 'blast', 'bot'];

test('CSS: .card-tools sejajar di kanan judul dan hanya turun baris di layar sempit', () => {
  assert.match(CSS, /\.card-tools\s*\{[^}]*margin-left:\s*auto/, '.card-tools harus di kanan');
  assert.match(CSS, /\.card-tools\s*\{[^}]*flex-wrap:\s*wrap/, '.card-tools boleh turun baris');
  assert.match(CSS, /\.card-head\s*\{[^}]*flex-wrap:\s*wrap/, 'card-head boleh turun baris saat sempit');
});

for (const menu of MENUS) {
  test(menu + ': kontrol di baris judul (card-tools), tanpa page-action di atas kartu', () => {
    const src = read('js', 'pages', menu + '.js');
    assert.match(src, /class: 'card-tools'/, 'kontrol harus di card-tools');
    assert.doesNotMatch(src, /class: 'page-action'/, 'page-action tidak boleh lagi di atas kartu');
    assert.doesNotMatch(src, /class: 'card-head', style: 'flex-wrap/, 'tidak ada style flex-wrap inline di card-head');
  });
}

test('Jadwal: toolbar tidak lagi turun di bawah judul', () => {
  // Halaman Jadwal sudah digabung ke Blast & Schedule; file-nya dipindah ke tidak_dipakai/.
  const src = read('js', 'pages', 'blast.js');
  assert.doesNotMatch(src, /class: 'toolbar'/);
});

test('tombol Buat dan Refresh di Blast konsisten dengan Devices dan WA Sender (btn-sm, satu baris)', () => {
  const src = read('js', 'pages', 'blast.js');
  assert.match(src, /class: 'btn btn-primary btn-sm'[^}]*openForm|openForm[^}]*class: 'btn btn-primary btn-sm'/,
    'tombol Buat memakai btn-primary btn-sm');
  assert.match(src, /class: 'btn btn-sm', type: 'button', onclick: PageBlast\.load/, 'Refresh memakai btn-sm');
});
