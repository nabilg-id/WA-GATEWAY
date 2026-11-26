/**
 * Test handler Pengaturan bertahan setelah render ulang.
 *
 * Bug yang dicegah (sudah terjadi dan dilaporkan operator):
 *
 *   "Preset menit untuk WA Schedule di Pengaturan, masih bug kalau di
 *    pencet presetnya tidak mengubah apa-apa."
 *
 * Penyebabnya bukan presetnya, tapi cara handler-nya dipasang. Di
 * PagePengaturan.render() ada:
 *
 *     if (!PagePengaturan._wired) {
 *       wirePengaturan();
 *       PagePengaturan._wired = true;
 *     }
 *
 * Router memanggil page.render() pada SETIAP navigasi
 * (core/router.js: `const result = await page.render();`) lalu mengganti
 * seluruh isi outlet dengan node yang baru. Jadi setiap kali operator
 * membuka Pengaturan, semua tombol dibangun ulang dengan element baru -
 * tapi wirePengaturan() sudah pernah jalan, jadi flag _wired membuatnya
 * dilewati. Listener yang terpasang menunjuk ke element LAMA yang sudah
 * lepas dari DOM, dan klik berikutnya jatuh ke element yang tidak terlihat.
 *
 * Efeknya bukan cuma preset mati: SEMUA tombol Simpan di halaman ini ikut
 * mati setelah pindah halaman sekali. Yang tetap jalan adalah tombol yang
 * memakai `onclick:` di dalam el(), karena itu menempel ke element-nya
 * sendiri - sehingga tombol Simpan Kunci Gemini tetap berfungsi dan
 * gejalanya jauh lebih membingungkan.
 *
 * Kenapa devices.js tidak kena:
 *
 *   wireDeviceModals() menambai modal yang ada di app.html, DI LUAR node
 *   halaman. Element itu tidak pernah dibangun ulang, jadi wiring sekali
 *   memang benar di sana. Flag _wired hanya salah di pengaturan.js.
 *
 * Yang dijaga test ini:
 *
 *  1. Setelah render kedua, listener preset terpasang pada element YANG
 *     BARU dibuat di render kedua - bukan pada element dari render pertama.
 *  2. Semua tombol Simpan punya listener di render kedua.
 *  3. Tidak ada listener ganda pada satu element.
 *
 * Cara mengujinya:
 *
 *   Yang dimodelkan bukan bentuk DOM, tapi SIAPA yang dilihat $id()/$all().
 *   Dua hal itu yang penting, dan keduanya bisa dimodelkan dengan
 *   palsu yang mengembalikan element BARU setiap dipanggil - persis seperti
 *   DOM yang dibangun ulang router.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ROOT = path.join(__dirname, '..', '..');
const SRC = fs.readFileSync(
  path.join(ROOT, 'php', 'js', 'pages', 'pengaturan.js'), 'utf8'
);

// ---------------------------------------------------------------------------
// Element palsu. Setiap pemanggilan $id/$all menghasilkan element BARU,
// meniru router yang membangun ulang DOM tiap navigasi.
// ---------------------------------------------------------------------------

function buatElementPalsu(id) {
  const el = { id, pendengar: {}, kelas: '' };
  el.classList = {
    add: function (cls) { el.kelas = (el.kelas ? el.kelas + ' ' : '') + cls; },
    remove: function (cls) { el.kelas = (el.kelas || '').replace(cls, '').trim(); },
    contains: function (cls) { return (el.kelas || '').indexOf(cls) !== -1; }
  };
  el.setAttribute = function (k, v) { el['at_' + k] = v; };
  el.getAttribute = function (k) { return el['at_' + k] === undefined ? null : el['at_' + k]; };
  el.addEventListener = function (ev, fn) {
    (el.pendengar[ev] = el.pendengar[ev] || []).push(fn);
  };
  el.removeEventListener = function () {};
  el.appendChild = function (c) { return c; };
  el.replaceChildren = function () {};
  el.jumlah = function (ev) { return (el.pendengar[ev] || []).length; };
  el.klik = function () { (el.pendengar.click || []).forEach((fn) => fn.call(el)); };
  return el;
}

/**
 * Sandbox: $id/$all selalu element baru. Semua element yang pernah dibuat
 * dicatat di `dibuat` supaya test bisa memeriksa "yang terakhir dibuat"
 * - yaitu element dari render yang sedang berjalan.
 */
function buatSandbox() {
  const dibuat = [];

  // Tombol preset yang dibuat el() pada render yang sedang berjalan.
  // $all('#schedPreset .chip-btn') harus mengembalikan element YANG SAMA -
  // di browser querySelectorAll tidak pernah membuat element baru. Kalau
  // stub-nya membuat element sendiri, test menguji element yang tidak
  // pernah ada di halaman.
  let chipSedang = [];

  const baru = function (id, kelas) {
    const e = buatElementPalsu(id);
    e.kelas = kelas || '';
    dibuat.push(e);
    if ((e.kelas || '').indexOf('chip-btn') !== -1) chipSedang.push(e);
    return e;
  };

  const $all = function (sel) {
    if (sel.indexOf('chip-btn') !== -1) {
      const hasil = chipSedang.slice();
      chipSedang.length = 0;
      return hasil;
    }
    return [];
  };

  const $id = function (id) { return baru(id, ''); };

  const settings = {
    HUMAN_TYPING: '1',
    HUMAN_REACTION_MIN_MS: '800',
    HUMAN_REACTION_MAX_MS: '2500',
    HUMAN_TYPING_MIN_MS: '1200',
    HUMAN_TYPING_MAX_MS: '25000',
    HUMAN_TYPING_CHAR_MS_MIN: '40',
    HUMAN_TYPING_CHAR_MS_MAX: '70',
    SCHEDULE_GAP_MIN_SEC: '30',
    SCHEDULE_GAP_MAX_SEC: '90',
    SCHEDULE_POLL_INTERVAL_SEC: '5',
    SCHEDULE_MAX_BATCH: '500',
  };

  const stub = () => {};
  stub.prototype = null;

  // Api dipakai dengan method yang bisa bertambah (auditLogs, saveGeminiKey,
  // dan lain-lain). Proxy supaya method yang belum kepakai di test ini
  // tetap menjawab async stub - kalau tidak, menambah method baru di
  // halaman akan membuat test ini gagal dengan alasan yang tidak jelas.
  const asyncStub = () => {};
  const Api = new Proxy({}, {
    get(_t, prop) {
      if (prop === 'settings') return async () => settings;
      if (prop === 'me') {
        return async () => ({
          username: 'admin', full_name: 'Nabil', role: 'admin',
          last_login: '2026-10-12 10:00', gemini_key_set: false,
        });
      }
      return async () => ({});
    },
  });

  const context = {
    console: { log: stub, warn: stub, error: stub },
    setTimeout, clearTimeout,
    document: { getElementById: $id, querySelectorAll: () => [] },
    window: { addEventListener: stub, location: { hash: '' }, isiFotoProfil: stub },
    isiFotoProfil: stub,
    $id, $all,
    $: stub,
    renderInto: stub,
    clear: stub,
    el: function (tag, attrs, children) {
      const n = baru(null, (attrs && attrs.class) || '');
      n.tag = tag;
      if (attrs) {
        Object.keys(attrs).forEach(function (k) {
          const v = attrs[k];
          if (v === null || v === undefined || v === false) return;
          if (k === 'class' || k === 'text' || k === 'value' || k === 'html') return;
          if (k.slice(0, 2) === 'on' && typeof v === 'function') {
            n.addEventListener(k.slice(2).toLowerCase(), v);
            return;
          }
          n.setAttribute(k, v);
        });
        if (attrs.value !== undefined) n.value = String(attrs.value);
        if (attrs.text !== undefined) n.text = attrs.text;
      }
      n.children = Array.isArray(children) ? children : [];
      return n;
    },
    emptyState: () => baru(null, 'empty'),
    loadingState: () => baru(null, 'loading'),
    errorState: () => baru(null, 'error'),
    icon: () => baru(null, 'icon'),
    fmtNum: (n) => String(n),
    fmtDateTime: (n) => String(n),
    confirmDialog: () => ({ then: (fn) => fn(false) }),
    setHeadActions: stub,
    Modal: { open: stub, close: stub },
    Toast: { ok: stub, error: stub, warn: stub, apiError: stub },
    ApiError: class extends Error {},
    WagwStore: { user: null },
    startPolling: () => () => {},
    Api,
  };

  vm.createContext(context);
  // `const PagePengaturan = {...}` di top-level TIDAK menjadi properti
  // globalThis - deklarasi const/let tinggal di scope leksikal global.
  // Dia tidak akan terlihat dari sini, jadi halaman diekspor dari dalam
  // script yang sama.
  vm.runInContext(SRC + '\n;globalThis.__halaman = PagePengaturan;',
    context, { filename: 'pengaturan.js' });
  context.PagePengaturan = context.__halaman;

  return { context, dibuat };
}

/** Satu putaran: render() lalu mount(), seperti yang dilakukan router. */
async function putaran(sb) {
  const hasil = await sb.context.PagePengaturan.render();
  if (typeof hasil.mount === 'function') {
    hasil.mount(hasil.ctx || {}, hasil.node);
  }
  return hasil;
}

/** Element yang dibuat pada putaran terakhir saja. */
function dibuatTerakhir(sb, sejak) {
  return sb.dibuat.slice(sejak);
}

// ===========================================================================
test('preset punya handler di setiap kunjungan halaman', async () => {
  const sb = buatSandbox();

  await putaran(sb);                      // kunjungan pertama
  const sejak = sb.dibuat.length;
  await putaran(sb);                      // kunjungan kedua

  const nodeBaru = dibuatTerakhir(sb, sejak);
  const tombolBaru = nodeBaru.filter((n) => n.kelas === 'chip-btn');

  assert.ok(tombolBaru.length > 0,
    'setiap render harus membangun ulang tombol preset - kalau tidak, '
    + 'node lama masih dipakai dan test ini tidak menguji apa pun');

  tombolBaru.forEach(function (t) {
    assert.equal(t.jumlah('click'), 1,
      'setiap tombol preset yang BARU dibuat harus punya tepat satu '
      + 'listener click. Yang kosong berarti handlernya menempel ke node '
      + 'lama yang sudah lepas dari DOM - itulah symptom yang dilaporkan');
  });
});

// ===========================================================================
test('tombol Simpan punya handler di kunjungan kedua', async () => {
  const sb = buatSandbox();
  await putaran(sb);

  const sejak = sb.dibuat.length;
  await putaran(sb);

  ['btnSaveAntiBan', 'btnSaveSchedule', 'btnSaveOps', 'btnSaveHumanTyping']
    .forEach(function (id) {
      const node = dibuatTerakhir(sb, sejak).filter((n) => n.id === id);
      assert.equal(node.length > 0, true,
        id + ' harus dibangun ulang di kunjungan kedua');
      assert.ok(node[node.length - 1].jumlah('click') > 0,
        id + ' tidak punya handler di element yang baru. Guard _wired '
        + 'membuat wirePengaturan() dilewati, jadi SEMUA tombol Simpan '
        + 'di halaman ini mati begitu pindah halaman sekali');
    });
});

// ===========================================================================
test('listener tidak dipasang dua kali pada element yang sama', async () => {
  // Kalau perbaikannya diisi denganmhadd event global yang menambahkan
  // listener berulang, satu klik akan mengisi field beberapa kali.
  const sb = buatSandbox();
  await putaran(sb);

  const sejak = sb.dibuat.length;
  await putaran(sb);

  const tombolBaru = dibuatTerakhir(sb, sejak).filter((n) => n.kelas === 'chip-btn');
  tombolBaru.forEach(function (t) {
    assert.equal(t.jumlah('click'), 1,
      'tepat satu listener per element, bukan ' + t.jumlah('click'));
  });
});

// ===========================================================================
test('klik preset mengisi kedua field', async () => {
  const sb = buatSandbox();
  await putaran(sb);

  const tombol = sb.dibuat.filter(
    (n) => n.kelas === 'chip-btn' && n.getAttribute('data-sec'));

  assert.equal(tombol.length, 5,
    'lima tombol preset harus dibangun, masing-masing dengan data-sec');

  const target = tombol.find((t) => String(t.getAttribute('data-sec')) === '300');
  assert.ok(target, 'tombol preset 5 menit (data-sec 300) harus ada');

  // applySchedulePreset() mencari field lewat $id(), jadi yang diperiksa
  // adalah element yang terakhir dibuat untuk id itu - bukan element dari
  // render sebelumnya, karena element lama sudah tidak dipegang siapa pun.
  target.klik();

  const terakhir = (id) => {
    const semua = sb.dibuat.filter((n) => n.id === id);
    return semua.length ? semua[semua.length - 1] : null;
  };

  const min = terakhir('set_SCHEDULE_GAP_MIN_SEC');
  const max = terakhir('set_SCHEDULE_GAP_MAX_SEC');

  assert.ok(min && max, 'kedua field jarak harus ditemukan');
  assert.equal(min.value, '300', 'klik preset harus mengisi jarak minimum');
  assert.equal(max.value, '300',
    'dan maksimum juga - kalau hanya minimum, jeda tetap acak');
});

// ===========================================================================
test('wire Pengaturan dipanggil dari mount(), bukan dijaga flag sekali', async () => {
  // Penjaga dokumentasi. Kalau _wired dipulihkan suatu saat, test di atas
  // akan gagal lagi; test ini menjelaskan kenapa flag itu salah di sini.
  assert.doesNotMatch(SRC, /if\s*\(!PagePengaturan\._wired\)/,
    'flag _wired tidak boleh dipakai di pengaturan.js: semua kontrol '
    + 'halaman ini dibangun ulang router tiap kali halaman dibuka');

  assert.match(SRC, /mount:\s*function[\s\S]{0,300}wirePengaturan\(\)/,
    'wirePengaturan() harus dipanggil dari mount(), bukan dari render(). '
    + 'router menjamin mount() jalan setelah node masuk dokumen, dan '
    + 'itulah syarat $id() bisa menemukan element yang benar');
});