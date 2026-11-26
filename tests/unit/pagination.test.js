'use strict';

/**
 * Pagination di setiap menu daftar: komponen pager bersama, dan tiap halaman
 * memakai limit/offset ke server (bukan memuat semua data sekaligus).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const HELPERS = read('js', 'core', 'helpers.js');
const CSS = read('css', 'app.css');

test('komponen pager bersama: pagerBar dengan Sebelumnya, Berikutnya, dan jumlah per halaman', () => {
  assert.match(HELPERS, /function pagerBar\(/);
  assert.match(HELPERS, /Sebelumnya/);
  assert.match(HELPERS, /Berikutnya/);
  assert.match(HELPERS, /\[10, 20, 50, 100\]/);
});

test('CSS: pager sejajar dan bisa turun baris di layar sempit', () => {
  assert.match(CSS, /\.pager\s*\{[^}]*flex-wrap:\s*wrap/);
});

const MENU_PAGES = {
  'devices.js': 'Devices',
  'kirim.js': 'WA Sender',
  'blast.js': 'Blast & Schedule',
  'contacts.js': 'Contact Management',
  'template.js': 'Template Pesan',
  'antrean.js': 'Antrean',
  'bot.js': 'Bot Auto Reply',
};

for (const [file, label] of Object.entries(MENU_PAGES)) {
  test(label + ': memakai pagerBar', () => {
    const src = read('js', 'pages', file);
    assert.match(src, /pagerBar\(/, label + ' harus menampilkan pager');
  });
}

test('kontak dan template meminta satu halaman dari server (limit + offset)', () => {
  assert.match(read('js', 'pages', 'contacts.js'), /offset/);
  assert.match(read('js', 'pages', 'template.js'), /offset/);
  assert.match(read('js', 'pages', 'template.js'), /limit/);
});

test('LIST RULE dan riwayat bot meminta halaman dari server', () => {
  const bot = read('js', 'pages', 'bot.js');
  assert.match(bot, /botRules\(/);
  assert.match(bot, /sources: 'bot,ai'/, 'riwayat bot satu query untuk bot dan ai');
});
