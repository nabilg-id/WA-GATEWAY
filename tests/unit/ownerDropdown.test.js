'use strict';

/**
 * Nomor WA Pemilik (tujuan teruskan balasan) sebagai dropdown.
 *
 * Daftar nomor disimpan di pengaturan OWNER_PHONES (dipisah koma). Operator
 * menambah nomor sekali, lalu nanti tinggal memilih dari dropdown. Yang
 * dipilih disimpan sebagai OWNER_PHONE, tujuan Teruskan.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const SRC = read('js', 'pages', 'blast.js');

function loadNormalize() {
  const start = SRC.indexOf('function normalizeOwnerPhone(');
  assert.ok(start > -1, 'normalizeOwnerPhone harus ada');
  const end = SRC.indexOf('\n}\n', start) + 3;
  return new Function(SRC.slice(start, end) + '\nreturn normalizeOwnerPhone;')();
}

test('daftar nomor pemilik disimpan di pengaturan OWNER_PHONES', () => {
  assert.ok(/'OWNER_PHONES'/.test(read('lib', 'settings.php')),
    'OWNER_PHONES harus termasuk writableKeys agar bisa disimpan lewat PUT /settings');
});

test('normalisasi nomor: 0812 -> 62812, buang spasi/tanda', () => {
  const n = loadNormalize();
  assert.equal(n('0812-3456-7890'), '6281234567890');
  assert.equal(n('+62 812 3456 7890'), '6281234567890');
  assert.equal(n('6281234567890'), '6281234567890');
  assert.equal(n('abc'), '', 'bukan nomor');
  assert.equal(n('08'), '', 'terlalu pendek');
  assert.equal(n(''), '');
});

test('dropdown nomor pemilik menggantikan kolom ketik bebas', () => {
  const fn = SRC.slice(SRC.indexOf('function ownerPhoneRow('));
  const body = fn.slice(0, fn.indexOf('\n}\n') + 3);
  assert.ok(/el\('select',\s*\{[^}]*id:\s*'blastOwnerSelect'/.test(body), 'dropdown #blastOwnerSelect');
  assert.ok(/'Tambah'/.test(body), 'tombol Tambah nomor');
  assert.ok(!/id:\s*'blastOwnerPhone'/.test(body), 'kolom ketik bebas lama dihapus');
});

test('memilih nomor di dropdown menyimpan OWNER_PHONE', () => {
  assert.ok(/OWNER_PHONE:\s*/.test(SRC), 'pilihan disimpan sebagai OWNER_PHONE');
  assert.ok(/OWNER_PHONES:\s*/.test(SRC), 'daftar disimpan sebagai OWNER_PHONES');
});

test('route Teruskan memakai nomor pemilik yang dipilih (OWNER_PHONE)', () => {
  const blast = read('routes', 'blast.php');
  assert.ok(/Settings::get\('OWNER_PHONE'/.test(blast), 'default dari OWNER_PHONE');
});
