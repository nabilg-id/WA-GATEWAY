'use strict';

/**
 * Grafik volume chat di halaman Home: harian, bulanan, tahunan.
 *
 * Yang dijaga:
 *   - data datang dari /home/chat-volume dengan parameter range
 *   - grafik ikut auto refresh lewat polling Home yang sama
 *   - skala tidak pernah 0 atau NaN, walau semua bucket kosong atau data belum termuat
 *   - grafik dibuat dengan createElementNS dan teks lewat el(), bukan innerHTML
 *   - kelas CSS grafik ada di app.css (warna lewat custom property)
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const API = read('js', 'core', 'api.js');
const HOME = read('js', 'pages', 'home.js').replace(/\r\n/g, '\n');
const CSS = read('css', 'app.css');

test('api: chatVolume memanggil /home/chat-volume dengan range', () => {
  assert.match(API, /chatVolume\(range\)\s*\{[^}]*\/home\/chat-volume/);
});

test('grafik punya tiga rentang: Harian, Bulanan, Tahunan', () => {
  for (const label of ['Harian', 'Bulanan', 'Tahunan']) {
    assert.ok(HOME.includes("'" + label + "'"), 'tombol ' + label + ' harus ada');
  }
});

test('grafik ikut auto refresh: PageHome.load juga memuat grafik', () => {
  const m = HOME.match(/load: function \(\) \{[\s\S]*?\n  \}\n\};/);
  assert.ok(m, 'PageHome.load tidak ditemukan');
  assert.match(m[0], /loadChart\(/, 'load harus memanggil loadChart');
  assert.match(HOME, /startPolling\(PageHome\.load, 10000\)/, 'polling tetap 10 detik');
});

test('grafik dibuat dengan SVG dan tanpa innerHTML', () => {
  assert.match(HOME, /createElementNS\(/, 'bar dibuat sebagai elemen SVG');
  assert.ok(!/innerHTML/.test(HOME), 'home.js tidak boleh memakai innerHTML');
});

test('kelas CSS grafik ada di app.css', () => {
  for (const cls of ['.home-chart', '.home-chart-seg-keluar', '.home-chart-seg-masuk_bot', '.home-chart-seg-masuk_blast', '.home-chart-totals', '.home-chart-tabs']) {
    assert.ok(CSS.includes(cls), cls + ' harus ada di app.css');
  }
  assert.match(CSS, /\.home-chart-seg-keluar\s*\{[^}]*var\(--chart-keluar\)/, 'warna lewat custom property');
  for (const k of ['keluar', 'bot', 'blast']) {
    const n = (CSS.match(new RegExp('--chart-' + k + ':', 'g')) || []).length;
    assert.equal(n, 2, 'token --chart-' + k + ' harus ada di mode terang dan gelap');
  }
});


// ---------------------------------------------------------------------------
// Skala grafik: fungsi murni, dipanggil lewat konteks terisolasi
// ---------------------------------------------------------------------------
function loadHome() {
  const stub = function () { return {}; };
  return new Function('__el', 'var el = __el; var fmtNum = function (v) { return String(v); };\n'
    + HOME + '\nreturn { chartMax: chartMax };')(stub);
}

test('skala tidak pernah 0 atau NaN, walau semua bucket kosong', () => {
  const { chartMax } = loadHome();
  assert.equal(chartMax([{ in: 0, out: 0 }, { in: 0, out: 0 }]), 1);
  assert.equal(chartMax(undefined), 1);
  assert.equal(chartMax(null), 1);
  assert.equal(chartMax([{}]), 1, 'bucket tanpa angka tidak boleh NaN');
});

test('skala: keluar dan masuk tumpuk (Bot + Blast) dibandingkan, ambil yang terbesar', () => {
  const { chartMax } = loadHome();
  assert.equal(chartMax([{ keluar: 4, masuk_bot: 3 }, { keluar: 1, masuk_bot: 7, masuk_blast: 2 }]), 9);
  assert.equal(chartMax([{ keluar: 12 }, { masuk_blast: 5 }]), 12);
});
