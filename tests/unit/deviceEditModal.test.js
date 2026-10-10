'use strict';

/**
 * Test runtime: modal Edit Device harus tetap terbuka.
 *
 * Bug yang dicegah (sudah terjadi sekali):
 *
 *   openEditDevice() memanggil fillOwnerSelect() secara sinkron, dan
 *   fillOwnerSelect() meng-iterate `activeUsers()` dengan for...of.
 *   activeUsers() mengembalikan PROMISE, dan Promise tidak iterable, jadi
 *   browser melempar:
 *
 *     TypeError: activeUsers is not a function or its return value is
 *     not iterable
 *
 *   Pelemparannya terjadi SEBELUM Modal.open(), jadi modal tidak pernah
 *   dibuka: tombol Edit mati total. Tidak ada error yang terlihat, tidak
 *   ada toast, tidak ada apa pun - operator hanya melihat tombol yang tidak
 *  -Isbereaksi.
 *
 * Kenapa test ini harus runtime, bukan statis seperti test devices yang
 * lain: grep sumber tidak bisa membedakan "memanggil fungsi yang
 * synchronous" dari "memanggil fungsi yang mengembalikan Promise". Semua
 * test devices.js yang ada hanya membaca teks file, dan karena itu tidak
 * satu pun dari sana menangkap bug ini.
 *
 * Test di sini memuat devices.js sungguhan ke new Function dengan
 * document/el/Api/Modal palsu, lalu memanggil openEditDevice() dan
 * memeriksa apa yang benar-benar terjadi.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const devicesJs = fs.readFileSync(path.join(PHP, 'js', 'pages', 'devices.js'), 'utf8');

/** Elemen DOM palsu yang mencatat perubahan atribut dan nilai. */
function fakeEl(tag) {
  return {
    tag,
    attrs: {},
    value: '',
    disabled: false,
    children: [],
    setAttribute(k, v) { this.attrs[k] = v; },
    getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; },
    replaceChildren(...kids) { this.children = kids; },
    appendChild(k) { this.children.push(k); },
    addEventListener() {},
    querySelectorAll() { return []; },
    querySelector() { return null; },
    closest() { return null; },
    classList: { add() {}, remove() {}, contains() { return false; } },
  };
}

/**
 * Muat devices.js di new Function dengan seluruh dependensi dipalsukan.
 *
 * @param {object} opts
 *   usersApi  nilai yang dikembalikan Api.users()
 *   usersThrows kalau true, Api.users() menolak
 */
function loadDevices(opts) {
  const o = opts || {};
  const elements = new Map();
  const dibuka = [];

  const doc = {
    getElementById(id) {
      if (!elements.has(id)) elements.set(id, fakeEl('input'));
      return elements.get(id);
    },
    querySelectorAll() { return []; },
    querySelector() { return null; },
    createElement: (t) => fakeEl(t),
    createElementNS: (ns, t) => fakeEl(t),
    createTextNode: (t) => ({ t }),
    addEventListener() {},
    body: { appendChild() {}, removeChild() {}, classList: { add() {}, remove() {} } },
  };

  const el = function (tag, attrs, kids) {
    const n = fakeEl(tag);
    n.attrs = attrs || {};
    n.children = Array.isArray(kids) ? kids : [];
    return n;
  };

  const Api = {
    users: function () {
      return o.usersThrows
        ? Promise.reject(new Error('users gagal'))
        : Promise.resolve(o.users || []);
    },
    devices: function () { return Promise.resolve({ items: [] }); },
    updateDevice: function () { return Promise.resolve({}); },
    updateDeviceCode: function () { return Promise.resolve({}); },
    deviceQr: function () { return Promise.resolve(null); },
    deleteDevice: function () { return Promise.resolve({}); },
    refreshDevice: function () { return Promise.resolve({}); },
  };

  const Modal = {
    open: function (id) { dibuka.push(id); },
    close() {},
    closeAll() {},
  };

  const Toast = { ok() {}, warn() {}, error() {}, apiError() {}, info() {} };

  const stubs = {
    el, document: doc, Api, Modal, Toast,
    $id: function (id) { return doc.getElementById(id); },
    $all: function () { return []; },
    icon: function () { return {}; },
    loadingState: function () { return {}; },
    emptyState: function () { return {}; },
    errorState: function () { return {}; },
    confirmDialog: function () { return Promise.resolve(false); },
    loadDevices: function () { return Promise.resolve([]); },
    renderInto: function () {},
    setHeadActions: function () {},
    fmtNum: function (n) { return String(n); },
    fmtTime: function (t) { return t || ''; },
    fmtDateTime: function (t) { return t || ''; },
    copyText: function () { return Promise.resolve(true); },
    window: { location: { hash: '' }, addEventListener() {}, innerWidth: 1400 },
    setInterval: function () { return 0; },
    clearInterval: function () {},
  };

  const nama = Object.keys(stubs);
  const factory = new Function(
    nama.join(','),
    'var window = arguments[' + nama.indexOf('window') + '];\n'
    + 'var document = arguments[' + nama.indexOf('document') + '];\n'
    + devicesJs
    + '\nreturn { openEditDevice: openEditDevice, fillOwnerSelect: fillOwnerSelect };'
  );

  const api = factory.apply(null, nama.map((k) => stubs[k]));
  return { api, dibuka, elements, doc };
}

const DEVICE = {
  id: 7,
  name: 'Toko Utama',
  device_code: 'toko_utama',
  phone_number: '081234567890',
  notes: '',
  created_by: 1,
};

// ===========================================================================
test('openEditDevice membuka modal walau daftar user belum siap', async () => {
  // Syarat minimum: tidak boleh melempar, dan Modal.open harus dipanggil.
  // Kalau ini gagal, tombol Edit mati total di browser.
  const { api, dibuka } = loadDevices({ users: [{ id: 1, username: 'admin', full_name: 'Admin' }] });

  let error = null;
  try {
    api.openEditDevice(DEVICE);
  } catch (e) {
    error = e;
  }

  assert.equal(error, null,
    'openEditDevice melempar: ' + (error && (error.name + ': ' + error.message)));
  assert.ok(dibuka.includes('modalEditDevice'),
    'modal Edit Device tidak dibuka - tombol Edit akan terlihat mati');
});

// ===========================================================================
test('dropdown pemilik terisi setelah daftar user datang', async () => {
  const { api, elements } = loadDevices({
    users: [
      { id: 1, username: 'admin', full_name: 'Admin Toko' },
      { id: 2, username: 'kasir', full_name: 'Kasir' },
    ],
  });

  api.openEditDevice(DEVICE);

  // Beri waktu microtask supaya .then pada Api.users() selesai.
  await new Promise((r) => setTimeout(r, 0));

  const sel = elements.get('mEdOwner');
  const nilai = (sel.children || []).map((c) => String(c.attrs && c.attrs.value));
  assert.ok(nilai.includes('1'), 'pemilik saat ini harus ada di dropdown');
  assert.ok(nilai.includes('2'), 'user aktif lain harus bisa dipilih');
  assert.ok(nilai.includes(''),
    'harus ada opsi tanpa pemilik - device tanpa pemilik berarti AI mati');
});

// ===========================================================================
test('modal tetap terbuka walau daftar user GAGAL', async () => {
  // Endpoint /users adalah admin-only. Kalau operator biasa atau session
  // sudah habis, pemanggilannya ditolak - dan modal Edit Device tidak
  // boleh ikut mati hanya karena satu dropdown pelengkap.
  const { api, dibuka } = loadDevices({ usersThrows: true });

  let error = null;
  try {
    api.openEditDevice(DEVICE);
  } catch (e) {
    error = e;
  }
  assert.equal(error, null, 'openEditDevice melempar saat daftar user gagal');

  await new Promise((r) => setTimeout(r, 0));
  assert.ok(dibuka.includes('modalEditDevice'),
    'modal harus tetap terbuka walau daftar user gagal');
});

// ===========================================================================
test('pemilik yang sedang dipakai tidak hilang walau daftar user gagal', async () => {
  // Kehilangan data yang paling halus dari bug ini: kalau dropdown hanya
  // berisi "Tanpa pemilik" sementara daftar user gagal dimuat, operator yang
  // menekan Simpan akan melepas pemiliknya tanpa sengaja - dan AI device itu
  // langsung mati tanpa ada yang mengubah apa pun.
  const { api, elements } = loadDevices({ usersThrows: true });

  api.openEditDevice(DEVICE);
  await new Promise((r) => setTimeout(r, 0));

  const sel = elements.get('mEdOwner');
  const nilai = (sel.children || []).map((c) => String(c.attrs && c.attrs.value));
  assert.ok(nilai.includes('1'),
    'pemilik saat ini (#1) harus tetap bisa dipilih ulang; '
    + 'nilai yang ada: ' + nilai.join(','));
});

// ===========================================================================
test('fillOwnerSelect TIDAK boleh meng-iterate activeUsers() langsung', () => {
  // activeUsers() mengembalikan Promise. Meng-iterate hasilnya dengan
  // for...of melempar TypeError, dan karena pemanggilnya sinkron, satu baris
  // ini mematikan seluruh modal Edit Device.
  //
  // Test runtime di atas sudah membuktikan akibatnya. Guard ini variações
  // statisnya: menangkap pola yang salah tepat di tempatnya, supaya bug ini
  // kelihatan dari diff, bukan dari laporan "tombol Edit tidak jalan".
  const m = devicesJs.match(/function fillOwnerSelect\([^)]*\)\s*\{[\s\S]*?\n\}/);
  assert.ok(m, 'fungsi fillOwnerSelect tidak ditemukan');

  assert.ok(!/\bfor\s*\(\s*(const|let|var)\s+\w+\s+of\s+activeUsers\(\)/.test(m[0]),
    'fillOwnerSelect meng-iterate activeUsers() secara langsung. '
    + 'activeUsers() mengembalikan Promise - pakai .then().');

  // Pemakaian sah: .then atau await.
  const sah = /\.then\s*\(|await\s+activeUsers\s*\(/.test(m[0]);
  assert.ok(sah,
    'fillOwnerSelect harus mengonsumsi activeUsers() lewat .then() atau await');
});

test('openEditDevice tetap memanggil Modal.open() walau dropdown pemilik gagal', () => {
  // Urutan baris di openEditDevice menentukan hidup mati tombol Edit.
  // fillOwnerSelect() dipanggil sebelum Modal.open(), jadi kalau suatu saat
  // ia melempar sinkron, baris Modal.open() tidak akan pernah dieksekusi.
  const m = devicesJs.match(/function openEditDevice\(d\)\s*\{[\s\S]*?\n\}/);
  assert.ok(m, 'fungsi openEditDevice tidak ditemukan');

  const isiFill = m[0].indexOf('fillOwnerSelect(');
  const isiOpen = m[0].indexOf('Modal.open(');
  assert.ok(isiFill > -1, 'openEditDevice tidak mengisi dropdown pemilik');
  assert.ok(isiOpen > -1, 'openEditDevice tidak membuka modal');
  assert.ok(isiOpen > isiFill,
    'Modal.open() harus SESUDAH fillOwnerSelect(), bukan sebaliknya');
});