'use strict';

/**
 * Kartu WA Pemilik di Pengaturan.
 *
 * Daftar nomor pemilik ditampilkan di Pengaturan dan bisa ditambah/dipilih
 * dari sana. Pengaturan dan dropdown di Blast & Schedule memakai endpoint
 * yang sama (/blast/owners), jadi keduanya selalu melihat daftar yang sama.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const PENG = read('js', 'pages', 'pengaturan.js');
const BLAST = read('js', 'pages', 'blast.js');

test('Pengaturan punya kartu WA Pemilik di daftar kartu', () => {
  assert.match(PENG, /settingModal\('owner',\s*'WA Pemilik'/, 'kartu WA Pemilik harus dibuat');
  const start = PENG.indexOf('const sections = [');
  const sections = PENG.slice(start, PENG.indexOf('];', start));
  assert.match(sections, /ownerCard/, 'kartu WA Pemilik harus ikut sections');
});

test('daftar pemilik dimuat saat halaman dibuka (mount)', () => {
  assert.match(PENG, /mount:\s*function[\s\S]{0,400}loadPmOwners\(\)/,
    'mount() harus memanggil loadPmOwners() setelah node masuk DOM');
  assert.match(PENG, /id:\s*'pmOwnerList'/, 'wadah daftar harus ada');
});

test('kartu memakai endpoint blast yang sama dengan dropdown Blast & Schedule', () => {
  assert.match(PENG, /Api\.blastOwners\(\)/, 'baca daftar lewat Api.blastOwners');
  assert.match(PENG, /Api\.addBlastOwner\(/, 'tambah lewat Api.addBlastOwner');
  assert.match(PENG, /Api\.selectBlastOwner\(/, 'pilih lewat Api.selectBlastOwner');
  assert.doesNotMatch(PENG, /updateSettings\(\{\s*OWNER_/, 'tidak menulis OWNER_* lewat /settings (admin saja)');
});

test('dropdown Blast & Schedule tetap membaca daftar dari server setiap dibuka', () => {
  assert.match(BLAST, /function renderOwnerSlot\(\)[\s\S]{0,200}Api\.blastOwners\(\)/,
    'renderOwnerSlot harus mengambil daftar terbaru dari server');
  const at = BLAST.indexOf('PageBlast.loadDetail = function');
  assert.ok(at > -1, 'PageBlast.loadDetail harus ada');
  assert.match(BLAST.slice(at, at + 800), /renderOwnerSlot\(\)/,
    'modal Detail memanggil renderOwnerSlot saat dibuka');
});

test('pilih/tambah dari Pengaturan memuat ulang daftar agar langsung terlihat', () => {
  const sel = PENG.slice(PENG.indexOf('function selectPmOwner('), PENG.indexOf('function selectPmOwner(') + 400);
  assert.match(sel, /loadPmOwners\(\)/, 'setelah pilih, daftar dimuat ulang');
  const add = PENG.slice(PENG.indexOf('function addPmOwner('), PENG.indexOf('function addPmOwner(') + 600);
  assert.match(add, /loadPmOwners\(\)/, 'setelah tambah, daftar dimuat ulang');
  assert.match(add, /normalizeOwnerPhone\(/, 'nomor dinormalisasi sebelum dikirim');
});
