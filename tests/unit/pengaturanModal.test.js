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
  assert.deepEqual(keys, ['akun', 'owner', 'token', 'antiban', 'ketik', 'schedule', 'ops', 'audit']);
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

test('saklar pendaftaran akun (ALLOW_REGISTER) tersambung di Operasional', () => {
  // ALLOW_REGISTER kini ada di Settings::writableKeys dan diatur lewat dropdown Operasional.
  assert.ok(/ALLOW_REGISTER/.test(SRC), 'kunci ALLOW_REGISTER ada di pengaturan');
  assert.ok(/id: 'set_ALLOW_REGISTER'/.test(SRC), 'elemen kontrol set_ALLOW_REGISTER ada');
});

// ---------------------------------------------------------------------------
// Responsif
// ---------------------------------------------------------------------------

/** Isi blok @media (max-width: Npx) { ... } dengan kurung seimbang. */
function mediaBlock(px) {
  const start = CSS.indexOf('@media (max-width: ' + px + 'px)');
  assert.ok(start >= 0, '@media (max-width: ' + px + 'px) tidak ada');
  let depth = 0;
  for (let i = CSS.indexOf('{', start); i < CSS.length; i++) {
    if (CSS[i] === '{') depth++;
    if (CSS[i] === '}' && --depth === 0) return CSS.slice(start, i + 1);
  }
  throw new Error('blok @media ' + px + ' tidak tertutup');
}

test('kotak menu tidak memakai grid-3 (di HP grid-3 dipaksa 3 kolom)', () => {
  assert.ok(/class: 'grid setting-grid'/.test(SRC));
  const m = CSS.match(/(^|\n)\.setting-grid\s*\{([^}]*)\}/);
  assert.ok(m && /repeat\(auto-fit,\s*minmax\(/.test(m[2]), '.setting-grid harus auto-fit');
});

test('tabel audit jadi kartu di HP', () => {
  const fn = SRC.slice(SRC.indexOf('function loadAudit('));
  assert.ok(/class: 'table-stack'/.test(fn));
  const labels = (fn.match(/'data-label': '([^']+)'/g) || []).map((s) => s.split("'")[3]);
  assert.deepEqual(labels, ['Waktu', 'Aksi', 'Oleh', 'IP']);
});

test('baris kunci Gemini: input dan tombol satu baris yang bisa turun', () => {
  const fn = SRC.slice(SRC.indexOf('function geminiKeyBlock('), SRC.indexOf('function geminiKeyBadge('));
  assert.ok(/class: 'gem-row'/.test(fn));
  assert.ok(/(^|\n)\.gem-row\s*\{[^}]*flex-wrap:\s*wrap/.test(CSS));
});

test('baris info (kv) di modal ditumpuk di HP', () => {
  assert.ok(/\.modal \.kv\s*\{[^}]*flex-direction:\s*column/.test(mediaBlock(560)));
});

// ---------------------------------------------------------------------------
// Lihat kunci Gemini (setelah password)
// ---------------------------------------------------------------------------

test('kunci Gemini bisa dilihat setelah memasukkan password', () => {
  const fn = SRC.slice(SRC.indexOf('function geminiKeyBlock('), SRC.indexOf('function geminiKeyBadge('));
  assert.ok(/id: 'gemKeyReveal'/.test(fn), 'tombol Lihat');
  assert.ok(/id: 'gemRevealPw'/.test(fn), 'kolom password');
  assert.ok(/Api\.revealGeminiKey\(/.test(SRC));
  const api = fs.readFileSync(path.join(PHP, 'js', 'core', 'api.js'), 'utf8');
  assert.ok(/revealGeminiKey\(password\)\s*\{\s*return Api\.post\('\/auth\/gemini-key\/reveal'/.test(api));
});

test('dialog konfirmasi tidak menutup modal di belakangnya', () => {
  // Hapus kunci Gemini dan Rotasi Token memunculkan confirmDialog dari
  // DALAM modal Akun/Token. Modal.closeAll() ikut menutup modal itu.
  const ui = fs.readFileSync(path.join(PHP, 'js', 'core', 'ui.js'), 'utf8');
  const fn = ui.slice(ui.indexOf('function confirmDialog('), ui.indexOf('STATUS_META'));
  assert.ok(!/Modal\.closeAll\(\)/.test(fn), 'confirmDialog tidak boleh memanggil Modal.closeAll()');
});

// ---------------------------------------------------------------------------
// Lihat token bridge Node.js (admin + password)
// ---------------------------------------------------------------------------

test('token bridge bisa dilihat setelah password, di modal Token Bridge', () => {
  assert.ok(/id: 'tokBox'/.test(SRC), 'kotak token ada di modal Token Bridge');
  assert.ok(/id: 'tokReveal'/.test(SRC) && /id: 'tokRevealPw'/.test(SRC), 'tombol Lihat + kolom password');
  assert.ok(/id: 'tokCopy'/.test(SRC), 'tombol Salin');
  assert.ok(/Api\.revealGatewayToken\(/.test(SRC));
  const api = fs.readFileSync(path.join(PHP, 'js', 'core', 'api.js'), 'utf8');
  assert.ok(/revealGatewayToken\(password\)\s*\{\s*return Api\.post\('\/settings\/gateway-token\/reveal'/.test(api));
});

test('token hasil rotasi tampil di modal Token Bridge, bukan di modal mati', () => {
  // #modalToken di app.html tidak pernah dibuka dari mana pun, jadi token
  // baru hasil rotasi ditulis ke kotak yang tidak pernah terlihat.
  const rot = SRC.slice(SRC.indexOf('function rotateToken('));
  const body = rot.slice(0, rot.indexOf('\n}\n'));
  // Token ditulis lewat showToken(), yang memegang #tokBox.
  assert.ok(/showToken\(r\.token\)/.test(body), 'rotasi harus menampilkan token baru');
  const show = SRC.slice(SRC.indexOf('function showToken('));
  assert.ok(/\$id\('tokBox'\)/.test(show.slice(0, show.indexOf('\n}\n'))));
  assert.ok(!/mTkBox|modalToken/.test(SRC), 'sisa modal token lama harus dihapus');
  const html = fs.readFileSync(path.join(PHP, 'app.html'), 'utf8');
  assert.ok(!/id="modalToken"/.test(html), '#modalToken yang tidak pernah dibuka dihapus');
});
