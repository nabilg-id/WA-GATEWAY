/**
 * Test: tidak ada dependency yang tidak terpakai di package.json.
 *
 * FCA: dependency yang tidak di-require di mana pun menambah attack
 * surface dan waktu install tanpa memberi nilai. Test ini menjaga
 * supaya daftar itu tidak diam-diam tumbuh lagi.
 *
 * Cara: baca package.json, lalu scan seluruh file .js proyek (di luar
 * node_modules) untuk require() dari modul itu. Yang tidak ditemukan
 * = tidak terpakai.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..', '..');

/** Semua file .js proyek, node_modules dan tests masuk. */
function projectJsFiles(dir, out) {
  out = out || [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (entry.name === 'node_modules' || entry.name === '.git') continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      projectJsFiles(full, out);
    } else if (entry.isFile() && entry.name.endsWith('.js')) {
      out.push(full);
    }
  }
  return out;
}

/** Semua modul yang di-require kode proyek. */
function usedModules() {
  const used = new Set();
  const rx = /require\(\s*['"]([^'"]+)['"]\s*\)/g;
  for (const file of projectJsFiles(ROOT)) {
    const text = fs.readFileSync(file, 'utf8');
    let m;
    while ((m = rx.exec(text)) !== null) {
      used.add(m[1]);
    }
  }
  return used;
}

/**
 * require('socket.io') cocok dengan dependency "socket.io", tapi
 * require('express') juga cocok dengan "@scope/name"? Tidak - yang
 * penting Akar paketnya sama untuk modul unscoped, dan dua segmen
 * untuk scoped.
 */
function rootOf(name) {
  if (name.startsWith('@')) {
    return name.split('/').slice(0, 2).join('/');
  }
  return name.split('/')[0];
}

test('semua dependency di package.json benar-benar dipakai', () => {
  const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
  const declared = Object.keys(pkg.dependencies || {});
  const used = usedModules();
  const usedRoots = new Set(Array.from(used).map(rootOf));

  const unused = declared.filter((d) => !usedRoots.has(d));

  assert.deepEqual(
    unused,
    [],
    'dependency tidak terpakai: ' + unused.join(', ')
    + ' - hapus dari package.json lalu `npm install` untuk bersihkan lockfile'
  );
});

test('package.json menyebut engines node yang wajar', () => {
  const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
  // node --test (dipakai npm test) stabil sejak Node 18; global fetch
  // di client.js butuh 18+. 20 adalah batas yang aman.
  assert.ok(pkg.engines && pkg.engines.node, 'package.json harus punya engines.node');

  // Ambil angka versi minimum dari(range seperti ">=20", "^20", "20.x").
  const digits = String(pkg.engines.node).match(/\d+/);
  assert.ok(digits, 'engines.node tidak punya angka versi: ' + pkg.engines.node);

  const min = parseInt(digits[0], 10);
  assert.ok(min >= 20, 'minimum Node ' + min + ' terlalu rendah');
});

test('dependency inti yang dibutuhkan bridge ada', () => {
  const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
  const declared = Object.keys(pkg.dependencies || {});
  // Kalau salah satu hilang, aplikasi tidak bisa boot sama sekali.
  for (const needed of ['@whiskeysockets/baileys', 'dotenv', 'express', 'pino', 'qrcode']) {
    assert.ok(declared.includes(needed), 'dependency wajib hilang: ' + needed);
  }
});

test('script test memakai runner bawaan Node, bukan placeholder', () => {
  const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
  assert.ok(pkg.scripts.test, 'scripts.test harus ada');
  assert.ok(
    !/no test specified/.test(pkg.scripts.test),
    'scripts.test masih placeholder'
  );
  assert.ok(
    /node --test/.test(pkg.scripts.test),
    'scripts.test harus memakai runner bawaan Node'
  );
});