'use strict';

/**
 * Halaman Kelola User (admin): tambah/ubah user dari dashboard, bukan lewat
 * pendaftaran publik. Test statis: elemen, fungsi, dan aturan "jangan sampai
 * operator mengunci dirinya sendiri" ada di tempatnya.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const USERS = read('js', 'pages', 'users.js');
const API = read('js', 'core', 'api.js');
const APP = read('js', 'app.js');
const HTML = read('app.html');

function fnBody(src, header) {
  src = src.replace(/\r\n/g, '\n');
  const start = src.indexOf(header);
  assert.ok(start > -1, header + ' tidak ditemukan');
  const end = src.indexOf('\n}\n', start);
  assert.ok(end > -1, 'penutup ' + header + ' tidak ditemukan');
  return src.slice(start, end + 3);
}

test('api: endpoint accounts tersedia (list, buat, ubah)', () => {
  assert.match(API, /accounts\(\)\s*\{[^}]*\/accounts/);
  assert.match(API, /createAccount\(data\)\s*\{[^}]*\/accounts/);
  assert.match(API, /updateAccount\(id, data\)\s*\{[^}]*\/accounts/);
});

test('app.html: nav Kelola User disembunyikan default, bukan ikut sidebar yang selalu tampil', () => {
  const m = HTML.match(/<a class="nav-item admin-only" href="#\/users"[^]*?<\/a>/);
  assert.ok(m, 'nav item Kelola User tidak ditemukan');
  assert.match(m[0], /\bhidden\b/, 'harus hidden secara default, baru ditampilkan JS untuk admin');
});

test('app.html: modal tambah/edit user punya field yang dipakai users.js', () => {
  for (const id of ['modalUserAccount', 'uUsername', 'uFullName', 'uRole', 'uStatus', 'uStatusRow', 'uPassword', 'uSelfNote', 'uSave', 'uModalTitle']) {
    assert.ok(HTML.includes('id="' + id + '"'), 'elemen #' + id + ' harus ada');
  }
});

test('app.js: route /users didaftarkan dan .admin-only di-toggle dari role', () => {
  assert.match(APP, /Router\.register\('\/users', PageUsers\)/);
  // renderUser() di app.js diapit IIFE (indentasi 2 spasi, bukan 0), jadi
  // dicek langsung di seluruh file - fnBody() di sini mengasumsikan fungsi
  // top-level tanpa indentasi dan tidak cocok untuk app.js.
  assert.match(APP, /\$all\('\.admin-only'\)\.forEach\(function \(el\) \{ el\.hidden = u\.role !== 'admin'; \}\);/);
});

test('openUserModal: username dikunci saat edit, tidak saat tambah', () => {
  const fn = fnBody(USERS, 'function openUserModal(u)');
  assert.match(fn, /uUsername'\)\.disabled = !!u/);
});

test('openUserModal: role dan status dikunci kalau mengedit akun sendiri', () => {
  const fn = fnBody(USERS, 'function openUserModal(u)');
  assert.match(fn, /diriSendiri = !!\(u && WagwStore\.user && WagwStore\.user\.id === u\.id\)/);
  assert.match(fn, /uRole'\)\.disabled = diriSendiri/);
  assert.match(fn, /uStatus'\)\.disabled = diriSendiri/);
});

test('saveUserAccount: mode tambah mengirim role, mode edit tidak mengirim role/status yang dikunci', () => {
  const fn = fnBody(USERS, 'function saveUserAccount()');
  assert.match(fn, /Api\.createAccount\(\{ username: username, password: password, full_name: fullName, role: role \}\)/);
  assert.match(fn, /if \(!\$id\('uRole'\)\.disabled\) body\.role = role;/);
  assert.match(fn, /if \(!\$id\('uStatus'\)\.disabled\) body\.status = status;/);
});

test('saveUserAccount: password baru opsional saat edit, wajib saat tambah', () => {
  const fn = fnBody(USERS, 'function saveUserAccount()');
  assert.match(fn, /if \(password\) body\.new_password = password;/);
  assert.match(fn, /if \(!password\) \{ Toast\.warn\('Isi password dulu\.'\); \$id\('uPassword'\)\.focus\(\); return; \}/);
});

test('saveUserAccount: kegagalan ditangani lewat Toast.apiError (menunjukkan pesan field dari server)', () => {
  const fn = fnBody(USERS, 'function saveUserAccount()');
  assert.match(fn, /\.catch\(Toast\.apiError\)/);
});
