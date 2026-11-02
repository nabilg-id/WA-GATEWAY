'use strict';

/**
 * Kontras token warna di php/css/app.css harus lulus WCAG AA (4.5:1 untuk
 * teks) di light DAN dark. Dibaca langsung dari CSS, jadi mengubah token di
 * :root tanpa sengaja akan membuat test ini gagal.
 *
 * Komponen (aksen, peringatan, info) juga dicek 4.5:1 karena dipakai sebagai
 * teks di badge dan pesan, bukan hanya ikon.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const CSS = fs.readFileSync(path.join(__dirname, '..', '..', 'php', 'css', 'app.css'), 'utf8');

function blockOf(selector) {
  const start = CSS.indexOf(selector + ' {');
  assert.ok(start > -1, selector + ' tidak ditemukan di app.css');
  const end = CSS.indexOf('\n}', start);
  return CSS.slice(start, end);
}

function token(block, name) {
  const m = block.match(new RegExp('--' + name + ':\\s*(#[0-9A-Fa-f]{6})\\b'));
  assert.ok(m, 'token --' + name + ' harus berupa hex 6 digit');
  return m[1];
}

function lum(hex) {
  const c = hex.slice(1).match(/../g).map(function (x) {
    const v = parseInt(x, 16) / 255;
    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
}

function ratio(a, b) {
  const x = lum(a); const y = lum(b);
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}

const PAIRS = [
  ['text', 'bg'], ['text', 'bg-2'],
  ['text-2', 'bg'], ['text-2', 'bg-2'],
  ['text-3', 'bg'], ['text-3', 'bg-2'],
  ['accent', 'bg'], ['accent', 'bg-2'],
  ['danger', 'bg'], ['danger', 'bg-2'],
  ['warn', 'bg-2'], ['info', 'bg-2'],
  ['on-accent', 'accent'],
];

const MODE = {
  light: blockOf(':root'),
  dark: blockOf(':root[data-theme="dark"]'),
};

for (const mode of Object.keys(MODE)) {
  test('kontras ' + mode + ' lulus 4.5:1 untuk semua pasangan teks dan komponen', () => {
    const gagal = [];
    for (const [fg, bg] of PAIRS) {
      const r = ratio(token(MODE[mode], fg), token(MODE[mode], bg));
      if (r < 4.5) gagal.push(fg + ' di ' + bg + ' = ' + r.toFixed(2));
    }
    assert.deepEqual(gagal, [], mode + ': ' + gagal.join('; '));
  });
}

test('danger dark tidak kembali ke #EF4444 (4.16:1 di kartu, gagal AA)', () => {
  assert.notEqual(token(MODE.dark, 'danger').toUpperCase(), '#EF4444');
});
