'use strict';

/**
 * Test halaman Template Pesan (versi modal).
 *
 * Pola sama dengan Devices / WA Sender: kartu statistik di atas, tombol
 * Buat, lalu daftar. Form tidak lagi menempel di halaman, tapi di modal.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const SRC = read('js', 'pages', 'template.js');
const HTML = read('app.html');

function load() {
  const src = [read('js', 'core', 'helpers.js'), read('js', 'core', 'ui.js'), SRC].join('\n;\n');
  const stubEl = (tag, attrs, kids) => ({
    tag, attrs: attrs || {}, kids: Array.isArray(kids) ? kids : kids ? [kids] : [],
  });
  return new Function('__el', 'var document = {};\n' + src
    + '\nel = __el; icon = function () { return null; };'
    + '\nreturn { templateStatsGrid };')(stubEl);
}

function textOf(node) {
  if (!node || typeof node !== 'object') return node == null ? '' : String(node);
  return [node.attrs.text || ''].concat(node.kids.map(textOf)).join(' ');
}

const { templateStatsGrid } = load();

test('kartu atas cukup satu: Total Template', () => {
  const grid = templateStatsGrid(7);
  assert.equal(grid.kids.length, 1, 'hanya satu kartu');
  assert.match(textOf(grid), /Total Template/);
  assert.match(textOf(grid), /\b7\b/);
  assert.ok(!/undefined|NaN/.test(textOf(templateStatsGrid(undefined))), 'belum termuat tampil 0');
});

test('tombol Buat Template Pesan membuka modal (satu tombol, tidak ada duplikat "Buat baru")', () => {
  assert.ok(SRC.includes("'Buat Template Pesan'"));
  assert.ok(!SRC.includes("'Buat baru'"), 'tombol duplikat tidak boleh lagi ada');
  assert.ok(/Modal\.open\('modalTemplate'\)/.test(SRC));
  assert.ok(!/function editorCard\(/.test(SRC), 'form tidak lagi menempel di halaman');
});

test('modal berisi Nama Template, Pesan, Bersihkan, Pratinjau, SIMPAN', () => {
  const m = HTML.match(/<div class="modal-overlay" id="modalTemplate">([\s\S]*?)<!-- \/modalTemplate -->/);
  assert.ok(m, '#modalTemplate harus ada di app.html');
  const body = m[1];
  for (const id of ['tplName', 'tplBody', 'tplResetBtn', 'tplPreviewBtn', 'tplSaveBtn', 'tplPreview']) {
    assert.ok(body.includes('id="' + id + '"'), 'modal harus punya #' + id);
  }
  assert.match(body, />\s*Bersihkan\s*</);
  assert.match(body, />\s*Pratinjau\s*</);
  assert.match(body, />\s*SIMPAN\s*</);
});

test('daftar: judul List Template Pesan, cari, klik nama untuk preview', () => {
  assert.ok(SRC.includes("'List Template Pesan'"));
  assert.ok(/id: 'tplSearch'/.test(SRC), 'pencarian tetap ada');
  assert.ok(/tplPrev_/.test(SRC), 'klik nama menampilkan pratinjau di bawahnya');
  assert.ok(/table-stack/.test(SRC), 'daftar jadi kartu di layar sempit');
});

test('chip placeholder dan input nilai contoh sudah dibersihkan', () => {
  assert.ok(!/TemplateHints|placeholderChips|buildValueInputs|tplValues/.test(SRC));
});
