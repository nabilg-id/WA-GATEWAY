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

test('daftar nomor pemilik lewat endpoint blast (bisa dipakai operator, bukan hanya admin)', () => {
  const routes = read('routes', 'blast.php');
  const seg = (sig) => {
    const i = routes.indexOf(sig);
    assert.ok(i > -1, sig + ' harus ada');
    return routes.slice(i, routes.indexOf('\n});', i));
  };
  for (const sig of ["R->get('/api/v1/blast/owners'", "R->post('/api/v1/blast/owners'", "R->put('/api/v1/blast/owners/selected'"]) {
    const body = seg(sig);
    assert.ok(/Auth::require\(\)/.test(body), sig + ' harus Auth::require()');
    assert.ok(!/requireAdmin/.test(body), sig + ' tidak boleh hanya admin');
  }
  assert.ok(/'OWNER_PHONES'/.test(routes), 'daftar disimpan di OWNER_PHONES');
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

test('dropdown punya pilihan "+ Tambah nomor baru" di dalam dropdown itu sendiri', () => {
  const fn = SRC.slice(SRC.indexOf('function ownerPhoneRow('));
  const body = fn.slice(0, fn.indexOf('\n}\n') + 3);
  assert.ok(/'__new__'/.test(body), 'opsi tambah baru di dalam dropdown');
  assert.ok(/'Tambah/.test(body), 'tombol Tambah nomor');
  assert.ok(!/id:\s*'blastOwnerPhone'/.test(body), 'kolom ketik bebas lama dihapus');
});

test('memilih dan menambah nomor memakai endpoint blast, bukan pengaturan admin', () => {
  assert.ok(/Api\.addBlastOwner\(/.test(SRC), 'tambah lewat Api.addBlastOwner');
  assert.ok(/Api\.selectBlastOwner\(/.test(SRC), 'pilih lewat Api.selectBlastOwner');
  assert.ok(!/Api\.updateSettings\(\{\s*OWNER_/.test(SRC), 'tidak lagi lewat PUT /settings (admin saja)');
  assert.ok(!/Api\.settings\(\)/.test(SRC.slice(SRC.indexOf('function ownerPhoneRow('), SRC.indexOf('function renderOwnerSlot('))),
    'dropdown tidak boleh memanggil GET /settings (admin saja)');
});

test('route Teruskan memakai nomor pemilik yang dipilih (OWNER_PHONE)', () => {
  const blast = read('routes', 'blast.php');
  assert.ok(/Settings::get\('OWNER_PHONE'/.test(blast), 'default dari OWNER_PHONE');
});
