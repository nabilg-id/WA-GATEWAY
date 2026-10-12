/**
 * Test mode input WA Schedule dan picker tanggal/jam.
 *
 * Dua permintaan operator:
 *   1. "buat terpisah ... bisa menggunakan file dan kita juga bisa mengisi
 *      manual" - dua sumber input dicampur dalam satu form.
 *   2. "untuk tanggal mulai kasih pilihan yang biasa, jadi kita tinggal
 *      pilih tanggal berapa, bulan apa, dan jam berapa" - sekarang satu
 *      field teks dengan placeholder "09/10/2026 14:30".
 *
 * Test ini MENJALANKAN jadwal.js di sandbox vm, bukan membaca teks file.
 * Tiga bug sebelumnya lolos hanya karena test-nya statis: penempatan fungsi
 * di dalam scope yang salah, anak berupa array, dan bentuk respons yang
 * tidak sesuai. Semuanya butuh halaman yang benar-benar dieksekusi.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ROOT = path.join(__dirname, '..', '..');
const SRC = fs.readFileSync(
  path.join(ROOT, 'php', 'js', 'pages', 'jadwal.js'), 'utf8'
);

// ---------------------------------------------------------------------------

function buatElement(tag, attrs, children) {
  const n = {
    nodeType: 1, tagName: String(tag).toUpperCase(),
    id: '', className: '', value: '', text: '', type: '', style: {},
    disabled: false, attrs: {}, children: [], pendengar: {},
  };
  n.setAttribute = function (k, v) { n.attrs[k] = v; };
  n.getAttribute = function (k) {
    return Object.prototype.hasOwnProperty.call(n.attrs, k) ? n.attrs[k] : null;
  };
  n.addEventListener = function (e, f) { (n.pendengar[e] = n.pendengar[e] || []).push(f); };
  n.classList = {
    _kelas: new Set(),
    add: function (c) { this._kelas.add(c); },
    remove: function (c) { this._kelas.delete(c); },
    contains: function (c) { return this._kelas.has(c); },
    toggle: function (c, force) {
      const ada = this._kelas.has(c);
      const jadi = force === undefined ? !ada : !!force;
      if (jadi) this._kelas.add(c); else this._kelas.delete(c);
      return jadi;
    },
  };
  n.appendChild = function (c) { n.children.push(c); return c; };
  n.replaceChildren = function () { n.children = []; };
  n.removeEventListener = function () {};
  n.remove = function () {};
  n.focus = function () {};
  n.jumlah = function (e) { return (n.pendengar[e] || []).length; };
  n.klik = function () { (n.pendengar.click || []).forEach((f) => f.call(n)); };
  n.jumpai = function (predikat) {
    const out = [];
    (function jalan(x) {
      if (!x || x.nodeType !== 1) return;
      if (predikat(x)) out.push(x);
      x.children.forEach(jalan);
    })(n);
    return out;
  };
  return n;
}

function buatSandbox(sekarang) {
  const state = { root: null };

  const el = function (tag, attrs, children) {
    const n = buatElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        const v = attrs[k];
        if (v === null || v === undefined || v === false) return;
        if (k === 'class') n.className = v;
        else if (k === 'text') n.text = v;
        else if (k === 'value') n.value = String(v);
        else if (k === 'id') n.id = v;
        else if (k === 'type') n.type = v;
        else if (k === 'style') n.style = typeof v === 'string'
          ? v.split(';').reduce(function (o, bagian) {
            const [p, val2] = bagian.split(':');
            if (p && val2 !== undefined) o[p.trim()] = val2.trim();
            return o;
          }, {})
          : v;
        else if (k === 'disabled') n.disabled = !!v;
        else if (k.slice(0, 2) === 'on' && typeof v === 'function') {
          n.addEventListener(k.slice(2).toLowerCase(), v);
        } else n.setAttribute(k, v);
      });
    }
    (Array.isArray(children) ? children : (children ? [children] : []))
      .forEach(function (c) {
        if (c === null || c === undefined || c === false) return;
        if (Array.isArray(c)) { c.forEach((x) => n.appendChild(x)); return; }
        n.appendChild(c);
      });
    return n;
  };

  const cari = function (predikat) {
    if (!state.root) return [];
    return state.root.jumpai(predikat);
  };

  const $id = (id) => cari((n) => n.id === id)[0] || null;
  const $all = (sel) => cari((n) => {
    if (sel[0] === '#') return n.id === sel.slice(1);
    return String(n.className).split(/\s+/).indexOf(sel.slice(1)) !== -1;
  });

  const stub = () => {};
  const asyncStub = () => {};

  const context = {
    console: { log: stub, warn: stub, error: stub },
    setTimeout, clearTimeout, setInterval, clearInterval,
    Date: function () { return arguments.length === 0 ? new (Object.getPrototypeOf(sekarang).constructor)(sekarang.getTime()) : undefined; },
    document: { getElementById: $id, querySelectorAll: () => [], hidden: false, createElement: (t) => el(t) },
    window: { addEventListener: stub, location: { hash: '' } },
    $id, $all,
    $: stub,
    el,
    // renderInto SENGAJA tidak menyentuh state.root. mount() menulis ke
    // elemen pratinjau, dan kalau stub ini ikut menimpa root, test akan
    // mengukur isi pratinjau - bukan halaman WA Schedule.
    renderInto: () => {},
    clear: stub,
    emptyState: (...a) => el('div', { text: a.join(' ') }),
    loadingState: (...a) => el('div', { text: a.join(' ') }),
    errorState: (...a) => el('div', { text: a.join(' ') }),
    icon: () => el('span'),
    miniStat: (a) => el('div', { class: 'mini-stat' }),
    statusBadge: () => el('span'),
    fmtNum: (n) => String(n),
    fmtDateTime: (n) => String(n),
    fmtAgo: (n) => String(n),
    fmtShort: (n) => String(n),
    fmtTime: (n) => String(n),
    parseDate: (n) => n,
    truncate: (n) => String(n),
    Sheet: { toRows: () => ({ rows: [], mapped: {}, error: '' }) },
    startPolling: stub,
    confirmDialog: () => ({ then: (f) => f(false) }),
    Toast: { ok: stub, error: stub, warn: stub, apiError: stub },
    Modal: { open: stub, close: stub },
    ApiError: class extends Error {},
    Api: {
      scheduleStats: async () => ({}),
      settings: async () => ({ SCHEDULE_GAP_MIN_SEC: '300', SCHEDULE_GAP_MAX_SEC: '300' }),
      templatePicker: async () => ({ items: [] }),
      schedules: async () => ({ items: [], total: 0 }),
    },
    loadDevices: async () => [{ device_code: 'nabil', name: 'Nabil', pretty_phone: '0812' }],
  };

  vm.createContext(context);
  vm.runInContext(SRC + ';globalThis.__hal = PageJadwal;', context,
    { filename: 'jadwal.js' });

  return { context, state, $id, $all, hal: context.__hal };
}

/** Render + mount, lalu kembalikan hasil render. */
async function buka(sb) {
  const hasil = await sb.hal.render();
  sb.state.root = hasil.node;
  if (typeof hasil.mount === 'function') hasil.mount(hasil.ctx || {}, hasil.node);
  return hasil;
}

// ===========================================================================
test('ada pemindah mode: file dan manual terpisah', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  const modeFile = sb.$id('inputModeFile');
  const modeManual = sb.$id('inputModeManual');

  assert.ok(modeFile, 'harus ada tombol mode File');
  assert.ok(modeManual, 'harus ada tombol mode Manual');

  // Kedua mode punya wadah sendiri yang bisa disembunyikan.
  assert.ok(sb.$id('schedFileWrap'), 'wadah file harus ada, punya id sendiri');
  assert.ok(sb.$id('schedPasteWrap'), 'wadah tempel harus ada, punya id sendiri');
});

// ===========================================================================
test('mode awal File: tempel disembunyikan, dan sebaliknya', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  setInputMode(sb, 'manual');
  assert.equal(sb.$id('schedFileWrap').style.display, 'none',
    'wadah file harus disembunyikan di mode Manual');
  assert.equal(sb.$id('schedPasteWrap').style.display, '',
    'wadah tempel harus terlihat di mode Manual');

  setInputMode(sb, 'file');
  assert.equal(sb.$id('schedPasteWrap').style.display, 'none',
    'wadah tempel harus disembunyikan di mode File');
});

// ===========================================================================
test('berpindah mode mengosongkan sumber yang DITINGGALI', async () => {
  // Bug yang sudah ada sejak awal: memilih file MENGHAPUS isi textarea
  // tanpa pemberitahuan, dan sebaliknya. Kalau tidak dikosongkan eksplisit
  // saat berpindah, operator bisa mengira datanya masih ada padahal yang
  // terkirim yang lain.
  //
  // Yang dibuang adalah SUMBER YANG DITINGGALI, bukan yang baru dipilih.
  // Menghapus textarea saat operator baru pindah ke Manual berarti
  // memdestroy pekerjaan yang sedang diketik.
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.hal.pickedFile = { name: 'a.xlsx', base64: 'AAA', isXlsx: true };
  sb.$id('schedPaste').value = '0812,halo';

  setInputMode(sb, 'manual');

  assert.equal(sb.hal.pickedFile, null,
    'pindah ke Manual harus membuang file yang terlupa');
  assert.equal(sb.$id('schedPaste').value, '0812,halo',
    'isi textarea yang SEDANG diketik tidak boleh dihapus');

  // Sekarang balik ke File: textarea yang ditinggali harus dibuang.
  setInputMode(sb, 'file');
  assert.equal(sb.$id('schedPaste').value, '',
    'pindah ke File harus mengosongkan textarea yang ditinggali');
});

// ===========================================================================
test('tanggal mulai pakai picker tanggal dan jam', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  const tgl = sb.$id('schedStartDate');
  const jam = sb.$id('schedStartTime');

  assert.ok(tgl, 'harus ada input tanggal');
  assert.ok(jam, 'harus ada input jam');
  assert.equal(tgl.type, 'date', 'input tanggal harus type=date');
  assert.equal(jam.type, 'time', 'input jam harus type=time');
});

// ===========================================================================
test('tanggal + jam digabung jadi satu start_at', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.$id('schedStartDate').value = '2026-10-14';
  sb.$id('schedStartTime').value = '16:30';

  const hasil = gabungTanggalMulai(sb);

  assert.equal(hasil, '2026-10-14 16:30',
    'server menerima "Y-m-d H:i" lewat strtotime. Kalau formatnya salah, '
    + 'jadwal ditolak dengan "tanggal mulai tidak valid"');
});

// ===========================================================================
test('tanggal tanpa jam dianggap belum diisi', async () => {
  // Tanpa jam, strtotime('2026-10-14') menyalin jam SEKARANG - jadi
  // jadwal bisa terkirim hari ini kalau operator mengira belum diisi
  // berarti "nanti".
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.$id('schedStartDate').value = '2026-10-14';
  sb.$id('schedStartTime').value = '';
  assert.equal(gabungTanggalMulai(sb), '');

  sb.$id('schedStartTime').value = '16:30';
  sb.$id('schedStartDate').value = '';
  assert.equal(gabungTanggalMulai(sb), '');
});

// ===========================================================================
test('tombol Sekarang mengisi tanggal dan jam dengan waktu lokal', async () => {
  // Jam lokal, bukan UTC. toISOString() selalu UTC, jadi dipakai langsung
  // akan menghasilkan tanggal yang berbeda satu hari dari yang dilihat operator.
  const waktu = new Date(2026, 9, 12, 23, 40, 0);   // 12 Okt 23:40 lokal
  const sb = buatSandbox(waktu);
  await buka(sb);

  const hasil = isiSekarang(sb, waktu);

  assert.equal(hasil, '2026-10-12 23:40');
  assert.equal(sb.$id('schedStartDate').value, '2026-10-12',
    'tanggal harus lokal, bukan hasil toISOString() yang UTC');
  assert.equal(sb.$id('schedStartTime').value, '23:40',
    'jam harus dua digit dan lokal');

  // Assertion di atas TIDAK bisa menangkap pemakaian toISOString di semua
  // zona waktu: jam 23:40 lokal di UTC+7 masih jatuh di tanggal yang
  // sama dalam UTC, jadi mutasinya lolos. Karena itu aturannya dijaga
  // terpisah, tanpa bergantung jam mesin tempat test berjalan.
  const sumber = /function isiTanggalMulaiSekarang\([\s\S]*?\n\}/.exec(SRC)[0];
  assert.doesNotMatch(sumber, /toISOString/,
    'isiTanggalMulaiSekarang tidak boleh memakai toISOString(): itu selalu '
    + 'UTC. Di WIB hasilnya bisa tertanggal sehari lebih awal dari yang '
    + 'terlihat di layar operator - dan operator tidak akan menyadari '
    + 'jadwalnya meleset sehari');
  assert.match(sumber, /getFullYear\(\)/,
    'tanggal harus diambil dari komponen waktu lokal');
});

// ===========================================================================
test('buildImportPayload memakai tanggal hasil picker', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.$id('schedDevice').value = 'nabil';
  sb.$id('schedPaste').value = '081234567890,Halo';
  sb.$id('schedStartDate').value = '2026-10-14';
  sb.$id('schedStartTime').value = '16:30';

  const built = buildPayload(sb);

  assert.equal(built.ok, true, 'payload harus terbentuk: ' + built.error);
  assert.equal(built.payload.start_at, '2026-10-14 16:30',
    'payload harus membawa tanggal dari picker, bukan field teks lama');
});

test('setiap icon yang dipakai halaman ini benar-benar ada', () => {
  // icon() mengembalikan ICONS[name] || '' - icon yang tidak ada tidak
  // melempar error, hanya menghasilkan <svg> yang kosong. Jadi tombolnya
  // tetap bisa diklik, hanya ikonnya hilang tanpa jejak. Itu sebabnya
  // nama icon salah seperti ini lolos tanpa terdeteksi.
  const helpers = fs.readFileSync(
    path.join(ROOT, 'php', 'js', 'core', 'helpers.js'), 'utf8'
  );
  const a = helpers.indexOf('const ICONS');
  const b = helpers.indexOf('};', a);
  const ada = [...helpers.slice(a, b).matchAll(/^\s*([a-zA-Z0-9_]+)\s*:/gm)]
    .map((m) => m[1]);

  assert.ok(ada.length > 10, 'daftar ICONS harus terbaca dari helpers.js');

  const dipakai = [...new Set([...SRC.matchAll(/icon\('([a-zA-Z0-9_]+)'/g)]
    .map((m) => m[1]))];

  dipakai.forEach(function (n) {
    assert.ok(ada.includes(n),
      "icon '" + n + "' tidak ada di ICONS. icon() tidak melempar error, "
      + 'jadi hasilnya <svg> kosong yang tidak terlihat - bukan error');
  });
});

// --- helper: panggil fungsi di dalam sandbox --------------------------------

function panggil(sb, nama, argumen) {
  const m = new RegExp('function ' + nama + '\\([\\s\\S]*?\\n\\}').exec(SRC);
  assert.ok(m, 'fungsi ' + nama + ' tidak ditemukan');

  // Fungsi-fungsi ini memakai renderInto, el, lockSaveButton, dan val.
  // Semuanya disuntikkan; kalau nanti ada dependensi baru yang tidak
  // disuntikkan, hasilnya ReferenceError yang jelas - bukan assertion
  // yang gagal dengan alasan yang menyesatkan.
  const factory = new Function('$id', '$all', 'renderInto', 'el',
    'lockSaveButton', 'val', 'gabungTanggalMulai', 'PageJadwal', 'Sheet',
    m[0] + '\nreturn ' + nama + ';');

  // val() adalah helper dari core/helpers.js. Yang penting di sini hanya
  // ia membaca $id(id).value - persis seperti di browser.
  const val = function (id) {
    const n = sb.$id(typeof id === 'string' ? id : id && id.id);
    return n ? String(n.value === undefined ? '' : n.value) : '';
  };

  // buildImportPayload memanggil gabungTanggalMulai. Fungsi itu ikut
  // disuntikkan dari kode ASLI, bukan ditiru - kalau yang diuji cuma
  // payload-nya sementara tanggalnya datang dari fungsi tiruan, test ini
  // tidak membuktikan apa pun soal penggabungan tanggal.
  const gabungSrc = /function gabungTanggalMulai\(\)\s*\{[\s\S]*?\n\}/.exec(SRC);
  assert.ok(gabungSrc, 'fungsi gabungTanggalMulai tidak ditemukan');
  const gabung = new Function('$id', 'val',
    gabungSrc[0] + '\nreturn gabungTanggalMulai;')(sb.$id, val);

  return factory(sb.$id, sb.$all, () => {}, () => ({}), () => {}, val, gabung,
    sb.hal, sb.context.Sheet)
    .apply(null, argumen || []);
}

function setInputMode(sb, mode) {
  panggil(sb, 'setInputMode', [mode, sb.hal]);
}

function gabungTanggalMulai(sb) {
  return panggil(sb, 'gabungTanggalMulai');
}

function isiSekarang(sb, when) {
  return panggil(sb, 'isiTanggalMulaiSekarang', [when]);
}

function buildPayload(sb) {
  return panggil(sb, 'buildImportPayload');
}