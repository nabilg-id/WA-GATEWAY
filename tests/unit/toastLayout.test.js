'use strict';

/**
 * Notifikasi (toast) harus terlihat jelas: posisi tengah atas, cukup besar,
 * dan tetap pas di layar sekecil apa pun. Dulu di pojok kanan bawah dengan
 * teks kecil, jadi mudah terlewat, dan di HP bisa terpotong keluar layar.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const CSS = fs.readFileSync(path.join(PHP, 'css', 'app.css'), 'utf8');

function escapeRe(s) {
  return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

// Isi semua rule dengan selector persis `sel` di luar @media.
function rule(sel) {
  const re = new RegExp('(^|\\n)' + escapeRe(sel) + '\\s*\\{([^}]*)\\}', 'g');
  const out = [];
  let m;
  while ((m = re.exec(CSS))) out.push(m[2]);
  return out.join('\n');
}

// Isi blok @media (max-width: Npx) { ... } dengan kurung seimbang.
function mediaBlock(px) {
  const start = CSS.indexOf('@media (max-width: ' + px + 'px)');
  assert.ok(start >= 0, '@media (max-width: ' + px + 'px) tidak ada');
  let depth = 0;
  for (let i = CSS.indexOf('{', start); i < CSS.length; i++) {
    if (CSS[i] === '{') depth++;
    if (CSS[i] === '}' && --depth === 0) return CSS.slice(start, i + 1);
  }
  throw new Error('blok tidak tertutup');
}

test('notifikasi di tengah atas layar, bukan pojok kanan bawah', () => {
  const wrap = rule('.toast-wrap');
  assert.match(wrap, /top:\s*\d+px/, 'harus menempel di atas');
  assert.match(wrap, /left:\s*0/);
  assert.match(wrap, /right:\s*0/);
  assert.match(wrap, /align-items:\s*center/, 'isi di tengah horizontal');
  assert.doesNotMatch(wrap, /bottom:\s*\d/, 'tidak boleh di bawah lagi');
});

test('teks notifikasi cukup besar dan tebal untuk dibaca sekilas', () => {
  const t = rule('.toast');
  const size = parseFloat((t.match(/font-size:\s*([\d.]+)rem/) || [])[1]);
  assert.ok(size >= 0.95, 'font-size minimal 0.95rem, sekarang ' + size);
  assert.match(t, /font-weight:\s*(600|650|700)/);
});

test('di HP notifikasi melebar hampir selebar layar dan tetap di dalam layar', () => {
  const m = mediaBlock(560);
  assert.match(m, /\.toast-wrap\s*\{[^}]*padding:\s*0\s+\d+px/, 'jarak kiri-kanan kecil di HP');
  assert.match(m, /\.toast\s*\{[^}]*max-width:\s*none/);
  assert.match(m, /env\(safe-area-inset-top\)/, 'aman dari poni/notch HP');
});

test('warna jenis notifikasi tetap dibedakan', () => {
  assert.ok(/\.toast\.error\s*\{[^}]*border-left-color/.test(CSS));
  assert.ok(/\.toast\.warn\s*\{[^}]*border-left-color/.test(CSS));
});

test('notifikasi di atas modal (z-index lebih tinggi dari modal)', () => {
  const wrapZ = parseInt((rule('.toast-wrap').match(/z-index:\s*(\d+)/) || [])[1], 10);
  const modalZ = parseInt((rule('.modal-overlay').match(/z-index:\s*(\d+)/) || [])[1], 10);
  assert.ok(wrapZ > modalZ, 'toast ' + wrapZ + ' harus di atas modal ' + modalZ);
});
