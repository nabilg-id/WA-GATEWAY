/**
 * Test frontend: helper format + komponen stat.
 *
 * Bug yang Dicegah: "Delay antar pesan" pernah tampil NaN.
 *
 * miniStat() dulu selalu memaksa fmtNum() pada nilainya. fmtNum() memanggil
 * Number(), jadi string_range seperti "3 detik - 7 detik" jadi NaN dan
 * kartu menampilkan "NaN". Jadi bukan salah data - salah pemformatan.
 *
 * File frontend ini bukan modul (script browser, global function), jadi
 * dimuat di dalam Function() dengan stub el() supaya bisa diuji di Node
 * tanpa browser.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP_DIR = path.join(__dirname, '..', '..', 'php', 'js');

function loadFrontend(files) {
  const nodes = [];

  // Stub el(): catat tag + children supaya bisa diperiksa test.
  const stubEl = function (tag, attrs, children) {
    const kids = Array.isArray(children)
      ? children
      : (children ? [children] : []);
    const node = { tag, attrs: attrs || {}, children: kids.filter(Boolean) };
    nodes.push(node);
    return node;
  };
  const stubIcon = function () { return { tag: 'i' }; };
  const stubDocument = {
    getElementById: function () { return null; },
    createElement: function (tag) { return { tag, children: [], appendChild() {} }; },
    createElementNS: function () { return { children: [], appendChild() {} }; },
    createTextNode: function (t) { return { t }; },
    body: { appendChild() {}, removeChild() {} },
    execCommand: function () { return true; },
  };

  const src = files
    .map((f) => fs.readFileSync(path.join(PHP_DIR, f), 'utf8'))
    .join('\n;\n');

  // el() dan icon() dideklarasikan `function` di helpers.js, jadi
  //-hoisting-nya menimpa parameter. Timestruzinject memberika stub SETELAH
  // sumber dievaluasi, baru binder-nya diganti.
  // eslint-disable-next-line no-new-func
  const factory = new Function(
    '__stubEl', '__stubIcon', '__stubDocument',
    'var document = __stubDocument;\n' + src + '\n'
    + 'el = __stubEl;\n'
    + 'icon = __stubIcon;\n'
    + 'return { miniStat, fmtNum, fmtSec };'
  );

  const api = factory(stubEl, stubIcon, stubDocument);
  return { api, nodes };
}

const { api } = loadFrontend(['core/helpers.js', 'core/ui.js']);

// ---------------------------------------------------------------------------
// fmtSec
// ---------------------------------------------------------------------------

test('fmtSec mengubah ms jadi detik', () => {
  assert.equal(api.fmtSec(3000), '3 detik');
  assert.equal(api.fmtSec(7000), '7 detik');
  assert.equal(api.fmtSec('3000'), '3 detik', 'string dari DB harus dikonversi');
  assert.equal(api.fmtSec(1500), '1,5 detik');
});

test('fmtSec tidak menghasilkan NaN untuk input buruk', () => {
  for (const bad of [undefined, null, '', 'abc', 0, -5, NaN]) {
    const out = api.fmtSec(bad);
    assert.ok(!out.includes('NaN'), 'fmtSec(' + String(bad) + ') = ' + out);
    assert.ok(!out.includes('undefined'), 'fmtSec(' + String(bad) + ') = ' + out);
  }
});

// ---------------------------------------------------------------------------
// miniStat
// ---------------------------------------------------------------------------

test('miniStat menampilkan string range tanpa jadi NaN', () => {
  // Inilah nilai yang dipakai kirim.js untuk "Delay antar pesan".
  const value = api.fmtSec('3000') + ' - ' + api.fmtSec('7000');

  const node = api.miniStat('Delay antar pesan', value);
  const shown = node.children.find((c) => c.attrs.class === 'stat-value').attrs.text;

  assert.equal(shown, '3 detik - 7 detik');
  assert.ok(!shown.includes('NaN'), 'miniStat tidak boleh menampilkan NaN');
});

test('miniStat tetap memformat angka (termasuk ribuan)', () => {
  const cases = [
    [20, '20'],
    [500, '500'],
    [1234567, '1.234.567'],
    ['20', '20'],
    [0, '0'],
  ];
  for (const [input, expected] of cases) {
    const node = api.miniStat('x', input);
    const shown = node.children.find((c) => c.attrs.class === 'stat-value').attrs.text;
    assert.equal(shown, expected, String(input) + ' harus jadi ' + expected);
  }
});

test('miniStat tidak pernah menampilkan NaN atau undefined', () => {
  const bad = [
    undefined, null, '', 'abc', 'NaN', {}, [], true,
    '3 detik - 7 detik', '-', 'a - b', 0, -1, 1.5,
  ];
  for (const input of bad) {
    const node = api.miniStat('x', input);
    const shown = node.children.find((c) => c.attrs.class === 'stat-value').attrs.text;
    assert.ok(!shown.includes('NaN'), JSON.stringify(input) + ' -> ' + shown);
    assert.ok(!shown.includes('undefined'), JSON.stringify(input) + ' -> ' + shown);
  }
});

test('miniStat nilai kosong tetap "0" (perilaku lama)', () => {
  // Dashboard memanggil miniStat('Total kontak', c.total). Kalau API belum
  // sempat jawab, c.total undefined. Harus tampil 0, bukan "undefined".
  for (const empty of [undefined, null, '']) {
    const node = api.miniStat('Total kontak', empty);
    const shown = node.children.find((c) => c.attrs.class === 'stat-value').attrs.text;
    assert.equal(shown, '0', JSON.stringify(empty) + ' harus jadi "0"');
  }
});

// ---------------------------------------------------------------------------
// Guard statis: tidak boleh ada pemformatan angka paksa pada string range
// ---------------------------------------------------------------------------

test('kirim.js tidak memaksa fmtTime pada nilai numerik', () => {
  const src = fs.readFileSync(path.join(PHP_DIR, 'pages', 'kirim.js'), 'utf8');
  assert.ok(!/fmtTime\(settings\.MESSAGE_DELAY/.test(src),
    'fmtTime()-cutting "3000" menghasilkan "3 - 7" tanpa satuan; pakai fmtSec()');
  // Kotak "Batas anti-ban" yang menampilkan delay sudah dihapus dari modal
  // Buat Pesan (lihat kirimPage.test.js), jadi tidak ada lagi fmtSec() di sini.
});