'use strict';

/**
 * Pencarian ikon dan filter tanggal di setiap menu, kecuali Bot Auto Reply.
 *
 * Bot sengaja tidak disentuh (ada pembahasan lain di menu itu).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const HELPERS = read('js', 'core', 'helpers.js');
const CSS = read('css', 'app.css');

const MENUS = ['contacts', 'template', 'antrean', 'jadwal', 'kirim', 'devices', 'blast'];

test('helpers: searchToggle, filterDatePicker, readDateFilter tersedia', () => {
  assert.match(HELPERS, /function searchToggle\(/);
  assert.match(HELPERS, /function filterDatePicker\(/);
  assert.match(HELPERS, /function readDateFilter\(/);
});

test('CSS: pencarian ikon menyempit dan terbuka saat diklik', () => {
  assert.match(CSS, /\.search-toggle\s+input\s*\{[^}]*display:\s*none/);
  assert.match(CSS, /\.search-toggle\.open\s+input\s*\{[^}]*display:\s*block/);
});

for (const menu of MENUS) {
  test(menu + ': pencarian ikon + filter tanggal dari/sampai', () => {
    const src = read('js', 'pages', menu + '.js');
    assert.match(src, /searchToggle\(\{/, 'pencarian harus berbentuk ikon (searchToggle)');
    assert.match(src, /filterDatePicker\(/, 'filter tanggal harus memakai picker bersama');
    assert.match(src, /readDateFilter\(/, 'nilai tanggal dibaca dari picker saat daftar dimuat');
  });
}

test('bot: tidak disentuh (pembahasan terpisah)', () => {
  const src = read('js', 'pages', 'bot.js');
  assert.doesNotMatch(src, /searchToggle\(/);
});

test('filter tanggal: tanpa placeholder mm/dd/yyyy saat kosong, hanya ikon dan label', () => {
  // Input date kosong menampilkan mm/dd/yyyy. Saat kosong teksnya disembunyikan,
  // jadi yang terlihat hanya ikon kalender dan label Dari/Sampai.
  assert.match(CSS, /\.date-filter:not\(\.has-value\)\s+input\[type=['"]?date['"]?\]\s*\{[^}]*color:\s*transparent/,
    'teks mm/dd/yyyy harus disembunyikan saat belum diisi');
  assert.match(HELPERS, /class:\s*'date-filter'/, 'filterDatePicker memakai wrapper .date-filter');
  assert.match(HELPERS, /classList\.toggle\('has-value'/, 'status diisi disinkronkan ke wrapper');
});
