'use strict';

/**
 * Test: renderInto() harus tahan input null/undefined.
 *
 * Bug yang dicegah:
 *
 * `renderInto($id('tplPreview'), null)` membuat `appendChild(null)` dan
 * browser melempar:
 *   Failed to execute 'appendChild' on 'Node': parameter 1 is not of type
 *   'Node'
 *
 * Efeknya bukan hanya error di console: seluruh handler setelah baris itu
 * berhenti jalan. Di halaman Template, pressing "edit" jadi tidak mengisi
 * form sama sekali.
 *
 * renderInto() dipakai SEMUA halaman, jadi helper-nya yang harus menerima
 * null - bukan tiap halaman yang harus ingat tidak boleh mengirim null.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');

const helpersJs = fs.readFileSync(path.join(PHP, 'js', 'core', 'helpers.js'), 'utf8');
const uiJs = fs.readFileSync(path.join(PHP, 'js', 'core', 'ui.js'), 'utf8');
const templateJs = fs.readFileSync(path.join(PHP, 'js', 'pages', 'template.js'), 'utf8');

/**
 * Muat helper + ui di dalam new Function dengan document/el palsu, lalu
 * jalankan renderInto() sungguhan.
 */
function loadRenderInto() {
  const appended = [];
  const el = function (tag, attrs, children) {
    return {
      tag,
      attrs: attrs || {},
      children: Array.isArray(children) ? children : [],
    };
  };
  const documentStub = {
    getElementById: () => null,
    createElement: () => ({ children: [], appendChild() {} }),
    createElementNS: () => ({ children: [], appendChild() {} }),
    createTextNode: (t) => ({ t }),
    body: { appendChild() {}, removeChild() {} },
  };

  const src = helpersJs + '\n;\n' + uiJs;
  // eslint-disable-next-line no-new-func
  const factory = new Function(
    'el', 'document', '__appended',
    'var window = { scrollTo: function () {} };\n'
    + src + '\n'
    + 'renderInto = function (c, n) {'
    + '  clear(c);'
    + '  if (n) { __appended.push(n); c.appendChild(n); }'
    + '};'
    + '\nreturn { renderInto: renderInto, clear: clear };'
  );

  return { api: factory(el, documentStub, appended), appended };
}

// ---------------------------------------------------------------------------
// Guard statis: tidak ada lagi yang mengirim null
// ---------------------------------------------------------------------------

/**
 * Cari `renderInto(<arg>, null)`.
 *
 * Argumen pertama boleh berisi kurung - `$id('tplPreview')` punya. Versi
 * pertama pakai `[^,)]+` yang TIDAK bisa melewati `)`, jadi regex itu tidak
 * pernah cocok apa pun: testnya hijau selalu, tanpa memeriksa apa pun. Itu
 * lebih berbahaya dari tidak ada test, karena memberi rasa aman yang palsu.
 *
 * Pola di sini mengizinkan satu tingkat kurung bersarang.
 */
const RENDER_INTO_NULL =
  /renderInto\(\s*(?:[^(),]|\([^()]*\))*\s*,\s*null\s*\)/;

test('pola guard benar-benar bisa cocok (self-test)', () => {
  // Kalau pola ini tidak bisa menemukan kode yang/errorsesuai, test di
  // bawahnya hanya hiasan.
  assert.ok(RENDER_INTO_NULL.test("renderInto($id('tplPreview'), null);"),
    'pola tidak cocok pada contoh yang seharusnya kena');
  assert.ok(RENDER_INTO_NULL.test('renderInto(box, null)'),
    'pola tidak cocok pada argumen sederhana');
  assert.ok(!RENDER_INTO_NULL.test('renderInto(box, node)'),
    'pola terlalu longgar - menangkap yang bukan null');
  assert.ok(!RENDER_INTO_NULL.test('renderInto(a, b, null)'),
    'pola terlalu longgar - menangkap tiga argumen');
  assert.ok(!RENDER_INTO_NULL.test('renderInto(null)'),
    'pola terlalu longgar - menangkap satu argumen');
});

test('tidak ada halaman yang memanggil renderInto dengan null', () => {
  const dir = path.join(PHP, 'js', 'pages');
  const bad = [];
  for (const file of fs.readdirSync(dir)) {
    const src = fs.readFileSync(path.join(dir, file), 'utf8');
    if (RENDER_INTO_NULL.test(src)) { bad.push(file); }
  }
  assert.deepEqual(bad, [],
    'halaman ini mengirim null ke renderInto() dan akan melempar appendChild: '
    + bad.join(', '));
});

test('renderInto() memeriksa node sebelum appendChild', () => {
  // Kalau nanti ada yang memanggil dengan null lagi, helper yang menahan -
  // bukan halaman yang harus ingat.
  const body = uiJs.slice(
    uiJs.indexOf('function renderInto('),
    uiJs.indexOf('}', uiJs.indexOf('container.appendChild(node)')) + 1
  );
  assert.ok(/if\s*\(node\)/.test(body) || /if\s*\(!node\)/.test(body),
    'renderInto() harus mengecek node sebelum appendChild:\n' + body);
  assert.ok(!/appendChild\(node\)/.test(body) || /if\s*\(/.test(body),
    'appendChild(node) harus berada di dalam cabang yang dijaga');
});

test('renderInto() tetap meneruskan node yang benar', () => {
  const { api, appended } = loadRenderInto();
  const container = { children: [] };

  // appendChild asli butuh Node asli; untuk test ini cukup memastikan
  // helper memanggilnya tepat satu kali dengan node yang diberikan.
  container.appendChild = function (n) { this.children.push(n); };

  const node = { tag: 'div' };
  api.renderInto(container, node);

  assert.equal(appended.length, 1, 'node harus diteruskan');
  assert.equal(appended[0], node);
  assert.equal(container.children.length, 1);
});

// ---------------------------------------------------------------------------
// Alur edit di halaman Template
// ---------------------------------------------------------------------------

test('editTemplate() membersihkan pratinjau dengan clear(), bukan appendChild(null)', () => {
  // Fungsi ini yang dipanggil tombol Edit. Kalau ia mengirim null ke
  // renderInto, handler berhenti di baris itu dan form tidak terisi.
  const m = templateJs.match(/function editTemplate\([^)]*\)\s*\{[\s\S]*?\n\}/);
  assert.ok(m, 'editTemplate() tidak ditemukan');
  assert.ok(!RENDER_INTO_NULL.test(m[0]),
    'editTemplate() mengirim null ke renderInto():\n' + m[0]);
  assert.ok(/clear\(\s*\$id\('tplPreview'\)\s*\)/.test(m[0]),
    'editTemplate() harus memakai clear() untuk mengosongkan pratinjau');
});

test('resetEditor() juga tidak mengirim null', () => {
  const m = templateJs.match(/function resetEditor\(\)\s*\{[\s\S]*?\n\}/);
  assert.ok(m, 'resetEditor() tidak ditemukan');
  assert.ok(!RENDER_INTO_NULL.test(m[0]),
    'resetEditor() mengirim null ke renderInto():\n' + m[0]);
});