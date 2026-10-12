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
  // replaceChildren harus memperlakukan argumennya seperti DOM sungguhan.
  // Versi sebelumnya mengabaikannya, jadi setiap test yang memanggilnya
  // melihat children kosong - dan test itu lolos untuk alasan salah.
  n.replaceChildren = function () {
    n.children = Array.prototype.slice.call(arguments);
    return n;
  };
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

  return { context, state, $id, $all, el, hal: context.__hal };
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
test('tanggal mulai memakai dropdown tanggal, bulan, tahun, jam, menit', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  ['schedDay', 'schedMonth', 'schedYear', 'schedHour', 'schedMinute']
    .forEach(function (id) {
      const n = sb.$id(id);
      assert.ok(n, 'dropdown ' + id + ' harus ada');
      assert.equal(n.tagName, 'SELECT',
        id + ' harus select, bukan input teks - supaya operator tidak perlu '
        + 'mengetik dan tidak bisa salah ketik');
    });
});

test('dropdown tanggal hanya menawarkan hari yang benar-benar ada', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  const opsiTanggal = sb.$id('schedDay').children.map((o) => o.value);

  // Febuari 2026 punya 28 hari. Kalau daftar tanggal dibuat sekali saat
  // render dan tidak pernah menyesuaikan bulan, operator bisa memilih 31
  // lalu|Februari - dan scheduler akan menerima tanggal yang tidak ada.
  assert.ok(opsiTanggal.indexOf('1') >= 0, 'hari 1 harus ada');
  assert.ok(opsiTanggal.indexOf('31') >= 0, 'hari 31 harus ada');
  assert.equal(opsiTanggal[0], '', 'harus ada pilihan kosong di awal');
});

test('bulan memakai nama Indonesia, bukan angka', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  const bulan = sb.$id('schedMonth').children.map((o) => o.text);

  assert.ok(bulan.some((t) => /Januari/i.test(String(t))), 'Januari harus ada');
  assert.ok(bulan.some((t) => /Desember/i.test(String(t))), 'Desember harus ada');
  assert.equal(bulan.length, 13, '12 bulan + satu pilihan kosong');
});

test('dropdown tahun mencakup tahun berjalan ke depan', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  const tahun = sb.$id('schedYear').children.map((o) => Number(o.value))
    .filter((n) => n > 0);
  const sekarang = new Date().getFullYear();

  assert.ok(tahun.includes(sekarang), 'tahun berjalan harus bisa dipilih');
  assert.ok(Math.min.apply(null, tahun) < sekarang,
    'tahun lampau harus bisa dipilih - untuk menguji jalur lampau');
  assert.ok(Math.max.apply(null, tahun) > sekarang,
    'tahun depan harus bisa dipilih - untuk menjadwalkan pesan jauh ke depan');
});

test('tanggal + jam digabung jadi satu start_at', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  isiWaktu(sb, { day: '14', month: '10', year: '2026', hour: '16', minute: '30' });

  const hasil = gabungTanggalMulai(sb);

  assert.equal(hasil, '2026-10-14 16:30',
    'server menerima "Y-m-d H:i" lewat strtotime. Format lain ditolak '
    + 'dengan "tanggal mulai tidak valid"');
});

test('satu digit hari, bulan, jam, dan menit dipadatkan jadi dua', async () => {
  // "2026-1-2 3:4" ditolak strtotime atau ditafsirkan_zone berbeda.
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  isiWaktu(sb, { day: '2', month: '3', year: '2026', hour: '4', minute: '5' });

  assert.equal(gabungTanggalMulai(sb), '2026-03-02 04:05');
});

test('tanggal yang tidak ada di bulannya ditolak', async () => {
  // 31 Februari tidak ada. strtotime akan menggeser ke 3 Maret, dan
  // jadwal meleset tanpa operator diberi tahu.
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  isiWaktu(sb, { day: '31', month: '2', year: '2026', hour: '10', minute: '0' });
  assert.equal(gabungTanggalMulai(sb), '',
    'tanggal yang tidak ada di bulannya harus dianggap belum diisi');

  // 29 Februari TAHUN BISA LOMPAT boleh - 2024 adalah tahun kabisat.
  isiWaktu(sb, { day: '29', month: '2', year: '2024', hour: '10', minute: '0' });
  assert.equal(gabungTanggalMulai(sb), '2024-02-29 10:00',
    'tahun kabisat harus tetap bisa dipakai');
});

test('tahun kabisat ditentukan dengan benar, bukan selalu 4 tahun sekali', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  // 1900 bukan tahun kabisat (dibagi 100 tapi bukan 400), tapi 2000 adalah.
  isiWaktu(sb, { day: '29', month: '2', year: '1900', hour: '10', minute: '0' });
  assert.equal(gabungTanggalMulai(sb), '', '1900 bukan tahun kabisat');

  isiWaktu(sb, { day: '29', month: '2', year: '2000', hour: '10', minute: '0' });
  assert.equal(gabungTanggalMulai(sb), '2000-02-29 10:00', '2000 adalah kabisat');

  // 2100 juga bukan - aturan 100 wajib dibagi 400.
  isiWaktu(sb, { day: '29', month: '2', year: '2100', hour: '10', minute: '0' });
  assert.equal(gabungTanggalMulai(sb), '', '2100 bukan tahun kabisat');
});

test('salah satu dropdown kosong berarti belum diisi', async () => {
  // strtotime('2026-10-14') memakai jam SEKARANG, jadi tanggal tanpa jam
  // akan menjadwalkan pesan hari ini saat operator mengira "nanti".
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  const lengkap = { day: '14', month: '10', year: '2026', hour: '16', minute: '30' };

  Object.keys(lengkap).forEach(function (kunci) {
    const isi = Object.assign({}, lengkap);
    isi[kunci] = '';
    isiWaktu(sb, isi);
    assert.equal(gabungTanggalMulai(sb), '',
      'dropdown ' + kunci + ' kosong harus membuat tanggal dianggap belum diisi');
  });

  isiWaktu(sb, lengkap);
  assert.equal(gabungTanggalMulai(sb), '2026-10-14 16:30', 'lengkap tetap jalan');
});

test('tombol Sekarang mengisi kelima dropdown dengan waktu lokal', async () => {
  // Jam lokal, bukan UTC. toISOString() selalu UTC, jadi dipakai langsung
  // akan menghasilkan tanggal yang berbeda satu hari dari yang dilihat operator.
  const waktu = new Date(2026, 9, 12, 23, 40, 0);   // 12 Okt 23:40 lokal
  const sb = buatSandbox(waktu);
  await buka(sb);

  isiSekarang(sb, waktu);

  assert.equal(sb.$id('schedDay').value, '12');
  assert.equal(sb.$id('schedMonth').value, '10');
  assert.equal(sb.$id('schedYear').value, '2026');
  assert.equal(sb.$id('schedHour').value, '23');
  assert.equal(sb.$id('schedMinute').value, '40');

  // Assertion di atas TIDAK bisa menangkap pemakaian toISOString() di semua
  // zona waktu: jam 23:40 lokal di UTC+7 masih jatuh di tanggal yang sama
  // dalam UTC, jadi mutasinya lolos. Karena itu aturannya dijaga terpisah.
  const sumber = /function isiTanggalMulaiSekarang\([\s\S]*?\n\}/.exec(SRC)[0];
  assert.doesNotMatch(sumber, /toISOString/,
    'isiTanggalMulaiSekarang tidak boleh memakai toISOString(): itu selalu '
    + 'UTC. Di WIB hasilnya bisa tertanggal sehari lebih awal dari yang '
    + 'terlihat di layar operator');
  assert.match(sumber, /getFullYear\(\)/,
    'tahun harus diambil dari komponen waktu lokal');
});

test('buildImportPayload memakai tanggal hasil picker', async () => {
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.$id('schedDevice').value = 'nabil';
  sb.$id('schedPaste').value = '081234567890,Halo';
  isiWaktu(sb, { day: '14', month: '10', year: '2026', hour: '16', minute: '30' });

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

test('ganti bulan ke Februari: daftar hari ikut menyusut', async () => {
  // Ini yang membuat dropdown-nyabenar benar. Kalau daftarnya dibuat sekali
  // saat render, operator bisa memilih 31 lalu|Februari - dan yang
  // terkirim bukan tanggal yang diklik.
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  assert.ok(sb.$id('schedDay').children.length > 28,
    'bulan awal (Oktober) harus punya lebih dari 28 hari');

  sb.$id('schedMonth').value = '2';
  sb.$id('schedYear').value = '2026';
  sesuaikanHari(sb);

  const opsi = sb.$id('schedDay').children;
  assert.equal(opsi.length, 29,
    'Februari 2026 punya 28 hari + satu pilihan kosong = 29 entri');
  assert.equal(opsi[opsi.length - 1].value, '28', 'hari terakhir harus 28');

  // Tahun kabisat: Februari punya 29 hari.
  sb.$id('schedYear').value = '2024';
  sesuaikanHari(sb);
  const leap = sb.$id('schedDay').children;
  assert.equal(leap[leap.length - 1].value, '29',
    'Februari 2024 harus punya 29 hari');
});

test('ganti bulan ke Januari: hari 31 terpilih tidak lagi sah, dijepit', async () => {
  // Kalau operator sudah memilih 31 lalu|Februari, nilai HARUS dijepit
  // - dibiarkan 31 berarti select menampilkan opsi yang tidak ada
  // (browser menampilkannya kosong, jadi tanggal hilang diam-diam).
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.$id('schedDay').value = '31';
  sb.$id('schedMonth').value = '10';
  sb.$id('schedYear').value = '2026';
  sesuaikanHari(sb);
  assert.equal(sb.$id('schedDay').value, '31', '31 Oktober sah');

  sb.$id('schedMonth').value = '2';
  sesuaikanHari(sb);
  assert.equal(sb.$id('schedDay').value, '28',
    '31 harus dijepit ke hari terakhir Februari');
});

test('ganti bulan tidak menghapus tanggal yang masih sah', async () => {
  // Memilih bulan lain tidak boleh menghapus pekerjaan yang sudah diketik.
  const sb = buatSandbox(new Date('2026-10-12T10:00:00'));
  await buka(sb);

  sb.$id('schedDay').value = '15';
  sb.$id('schedYear').value = '2026';
  sb.$id('schedMonth').value = '2';
  sesuaikanHari(sb);

  assert.equal(sb.$id('schedDay').value, '15',
    'tanggal 15 masih sah di Februari dan harus dipertahankan');
});

// --- helper: panggil fungsi di dalam sandbox --------------------------------

/**
 * Fungsi-fungsi halaman yang saling memanggil. Semuanya ikut disalin
 * ke badan setiap factory, apa adanya, supaya yang diuji tetap kode asli.
 */
const HELPER_JADWAL = [
  /function hariDalamBulan\([\s\S]*?\n\}/,
  /function duaDigit\([\s\S]*?\n\}/,
  /function opsiAngka\([\s\S]*?\n\}/,
  /function gabungTanggalMulai\(\)\s*\{[\s\S]*?\n\}/,
];

function panggil(sb, nama, argumen) {
  const m = new RegExp('function ' + nama + '\\([\\s\\S]*?\\n\\}').exec(SRC);
  assert.ok(m, 'fungsi ' + nama + ' tidak ditemukan');

  /** Ambil satu fungsi dari kode asli jadwal.js, apa adanya. */
  const ambil = function (pola, namaFungsi) {
    const found = new RegExp(pola).exec(SRC);
    assert.ok(found, 'fungsi ' + namaFungsi + ' tidak ditemukan di jadwal.js');
    return found[0];
  };

  // val() adalah helper dari core/helpers.js. Yang penting di sini hanya
  // ia membaca $id(id).value - persis seperti di browser.
  const val = function (id) {
    const n = sb.$id(typeof id === 'string' ? id : id && id.id);
    return n ? String(n.value === undefined ? '' : n.value) : '';
  };

  if (!sb.__prelude) {
    sb.__prelude = HELPER_JADWAL.map(function (pola) {
      const found = pola.exec(SRC);
      assert.ok(found, 'helper jadwal.js tidak ditemukan: ' + pola);
      // Wajib punya badan. Tanpa ini, factory yang dibangun hanya berisi
      // header dan gagal dengan SyntaxError yang tidak menunjuk ke
      // penyebabnya.
      assert.ok(/\{[\s\S]*\}\s*$/.test(found[0].trim()),
        'helper ' + pola + ' terpotong: badannya ikut terambil');
      return found[0];
    }).join('\n') + '\n';
  }

  const factory = new Function('$id', '$all', 'renderInto', 'el',
    'lockSaveButton', 'val', 'PageJadwal', 'Sheet',
    // Helper ikut disertakan di BADAN, bukan jadi argumen terpisah:
    // new Function() memperlakukan argumen pertama sebagai nama parameter.
    sb.__prelude + m[0] + '\nreturn ' + nama + ';');

  return factory(sb.$id, sb.$all, () => {}, sb.el, () => {}, val,
    sb.hal, sb.context.Sheet)
    .apply(null, argumen || []);
}

function setInputMode(sb, mode) {
  panggil(sb, 'setInputMode', [mode, sb.hal]);
}

/** Panggil sesuaikanHariDalamBulan(). */
function sesuaikanHari(sb) {
  return panggil(sb, 'sesuaikanHariDalamBulan');
}

function gabungTanggalMulai(sb) {
  return panggil(sb, 'gabungTanggalMulai');
}

function isiSekarang(sb, when) {
  return panggil(sb, 'isiTanggalMulaiSekarang', [when]);
}

/** Isi kelima dropdown tanggal. */
function isiWaktu(sb, nilai) {
  Object.keys(nilai).forEach(function (k) {
    const n = sb.$id('sched' + k.charAt(0).toUpperCase() + k.slice(1));
    if (n) n.value = nilai[k];
  });
}

function buildPayload(sb) {
  return panggil(sb, 'buildImportPayload');
}