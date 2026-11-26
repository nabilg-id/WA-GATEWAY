'use strict';

/**
 * Test cascade CSS sidebar.
 *
 * Bug yang dicegah (sudah terjadi):
 *
 *   Tombol hamburger MUNCUL di desktop. Diklik, dan yang terjadi bukan
 *   sidebar terbuka, tapi seluruh layar jadi hitam.
 *
 *   Penyebabnya urutan cascade, bukan salah ketik. Di app.css:
 *
 *     baris 436   .menu-toggle { display: none; }
 *     baris 527   .btn        { display: inline-flex; }
 *
 *   Kedua selector punya specificity sama-sama 0,1,0 - satu kelas. Karena
 *   specificity sama, yang menang adalah yang ditulis TERAKHIR. `.btn`
 *   ditulis 90 baris kemudian, jadi tombolnya tampil di desktop.
 *
 *   Setelah itu, efeknya muncul di tempat yang salah:
 *
 *   - `sidebar.classList.toggle('open')` tidak terlihat apa-apa, karena
 *     `.sidebar.open` hanya ada DI DALAM @media (max-width: 900px).
 *   - `backdrop.classList.toggle('open')` langsung terlihat, karena
 *     `.overlay-backdrop.open` tidak ada batasan media query sama sekali.
 *     Overlay gelap menutup layar: dashboard jadi hitam.
 *
 *   Di HP keduanya ikut berjalan normal, jadi tidak ketahuan saat diuji di
 *   layar kecil saja.
 *
 * Test ini menjaga dua hal yang tidak bisa dijaga oleh test lain:
 *
 * 1. Selector hide dan selector show harus SAMA. Kalau berbeda, urutan
 *    cascade menentukan hasilnya dan perubahan kecil di file mana pun bisa
 *    membalik tanpa ada yang realized.
 *
 * 2. Rule hide harus punya specificity lebih tinggi dari `.btn`, bukan
 *    bergantung pada posisi. Memposer-fix dengan specificity lebih rendah
 *    hanya menahan masalah sampai ada aturan lain yang ditulis belakangan.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

/** CSS tanpa komentar. Komentar harus dibuang DULU: kalau tidak, blok
 *  komentar ikut terbaca sebagai bagian selector dan assertion selector
 *  jadi membandingkan komentar, bukan selector. */
const CSS_RAW = fs.readFileSync(
  path.join(__dirname, '..', '..', 'php', 'css', 'app.css'), 'utf8'
);
const CSS = CSS_RAW.replace(/\/\*[\s\S]*?\*\//g, '');

/** Posisi offset harus dicari di CSS asli supaya indeks tetap akurat. */

/** Hitung specificity CSS (a, b, c) dari satu selector sederhana. */
function specificity(sel) {
  const ids = (sel.match(/#[\w-]+/g) || []).length;
  const classes = (sel.match(/\.[\w-]+/g) || []).length;
  const tags = (sel.replace(/#[\w-]+/g, '').replace(/\.[\w-]+/g, '')
    .match(/\b[a-z][\w-]*/gi) || []).length;
  return { ids, classes, tags };
}

function cmp(a, b) {
  return (a.ids - b.ids) || (a.classes - b.classes) || (a.tags - b.tags);
}

/** Semua blok-rule yang deklarasikan display untuk sebuah selector. */
function displayRules(selectorNeedle) {
  const out = [];
  const re = /([^{}]+)\{([^{}]*)\}/g;
  let m;
  while ((m = re.exec(CSS)) !== null) {
    if (!m[2].includes('display:')) continue;
    const sel = m[1].trim().replace(/\s+/g, ' ');
    if (!sel.includes(selectorNeedle)) continue;
    out.push({
      selector: sel,
      at: m.index,
      inMedia: (() => {
        // Cukup cek apakah ada '@media' yang belum ditutup sebelum blok ini.
        // Pembuatan test ini untuk satu media query, jadi tidak perlu
        // menghitung level kurung kurawal.
        const upto = CSS.slice(0, m.index);
        const last = upto.lastIndexOf('@media');
        if (last === -1) return false;
        return upto.lastIndexOf('}', last) < last;
      })(),
      value: (/display:\s*([\w-]+)/.exec(m[2]) || [])[1],
    });
  }
  return out;
}

// ===========================================================================
test('tombol menu disembunyikan dengan specificity di atas .btn', () => {
  const btn = /\.btn\s*\{[^}]*display:\s*([\w-]+)/.exec(CSS);
  assert.ok(btn, '.btn harus ada di app.css');

  // Rule hide untuk menu-toggle HARUS di dalam media query ATAU punya
  // specificity lebih tinggi dari .btn.
  const rules = displayRules('.menu-toggle');
  assert.ok(rules.length > 0, 'tidak ada rule display untuk .menu-toggle');

  const baseHide = rules.find((r) => !r.inMedia && r.value === 'none');
  assert.ok(baseHide,
    'harus ada rule .menu-toggle { display: none } di luar media query');

  const spBtn = specificity('.btn');
  const spHide = specificity(baseHide.selector);
  const selisih = cmp(spHide, spBtn);

  assert.ok(selisih > 0,
    'rule hide .menu-toggle punya specificity ' + JSON.stringify(spHide)
    + ', sama dengan .btn ' + JSON.stringify(spBtn)
    + '. Specificity sama berarti urutan file yang menentukan, dan .btn '
    + 'ditulis lebih belakangan - jadi tombolnya SELALU tampil di desktop.');

  // Bonus: kalau specificity-nya lebih tinggi, posisi tidak boleh di
  // sebelum .btn kalau ternyata tetap boleh - dokumentasikan saja.
  assert.ok(baseHide.at !== 0);
});

// ===========================================================================
test('hide dan show memakai selector yang sama', () => {
  const rules = displayRules('.menu-toggle');
  const hide = rules.find((r) => !r.inMedia && r.value === 'none');
  const show = rules.find((r) => r.inMedia && (r.value === 'inline-flex'
    || r.value === 'flex' || r.value === 'block'));

  assert.ok(hide, 'tidak ada rule hide untuk .menu-toggle');
  assert.ok(show, 'tidak ada rule show untuk .menu-toggle di media query');

  assert.equal(hide.selector, show.selector,
    'selector hide (' + hide.selector + ') dan selector show ('
    + show.selector + ') harus sama, supaya yang menang hanya urutan '
    + 'cascade - bukan tebak-tebakan specificity');
});

// ===========================================================================
// Lapis kedua: perilaku JS, bukan cuma CSS.
//
// Test di atas тому masalah cascade-nya. Tapi ada masalah kedua yang
// tidak bisa terlihat dari CSS: JS yang men-toggle backdrop tanpa
// mengecek lebar jendela. Kalau sidebar dibuka di HP lalu jendela
// diperlebar ke desktop, .sidebar.open memang tidak berlaku lagi -
// tapi .overlay-backdrop.open tetap aktif dan menutup layar dengan
// gelap, dan satu-satunya jalan keluar adalah resize sekali lagi.
// ===========================================================================

/** Elemen DOM palsu yang mencatat class dan handler-nya. */
function buatEl(id) {
  const el = {
    id,
    handlers: {},
    classes: new Set(),
    setAttribute() {},
    getAttribute() { return null; },
    addEventListener(ev, fn) { el.handlers[ev] = fn; },
  };

  // classList ditulis setelah el ada, bukan lewat this di dalam arrow.
  // `this` di dalam arrow function mengikuti this dari tempat fungsi itu
  // DIBUAT, bukan tempat dipanggil - jadi el.classList.add() akan
  // mengUJI this yang salah dan gagal dengan "_el of undefined".
  el.classList = {
    add: (c) => el.classes.add(c),
    remove: (c) => el.classes.delete(c),
    toggle: (c, force) => {
      const ada = el.classes.has(c);
      const jadi = force === undefined ? !ada : !!force;
      if (jadi) el.classes.add(c); else el.classes.delete(c);
      return jadi;
    },
    contains: (c) => el.classes.has(c),
  };

  return el;
}

  /** Muat initSidebar() dari app.js dengan DOM dan window palsu. */
function loadSidebar(lebarAwal) {
  const appJs = fs.readFileSync(
    path.join(__dirname, '..', '..', 'php', 'js', 'app.js'), 'utf8'
  );

  const sidebar = buatEl('sidebar');
  const backdrop = buatEl('sidebarBackdrop');
  const toggle = buatEl('menuToggle');
  const map = { sidebar, sidebarBackdrop: backdrop, menuToggle: toggle };

  const pendengar = {};
  const windowStub = {
    innerWidth: lebarAwal,
    addEventListener(ev, fn) { pendengar[ev] = fn; },
  };

  // Ekstraksi harus pakai SATU Rentang. Menjalankan .slice() kedua
  // dengan indeks absolut pada string yang sudah dipotong memberi hasil
  // yang tidak terduga - dan kalau idx awal = -1, hasilnya string kosong
  // yang lalu gagal di-parse tanpa pesan yang berguna.
  const m = /function initSidebar\([\s\S]*?\n {2}\}/.exec(appJs);
  assert.ok(m, 'fungsi initSidebar tidak ditemukan di app.js');
  const src = m[0];

  const factory = new Function(
    '$id', '$all', 'window',
    src + '\nreturn initSidebar;'
  );
  // PANGGIL hasilnya. Panggil factory saja tidak mendaftarkan handler
  // apa pun - initSidebar() yang di-return itu yang harus dijalankan.
  factory((id) => map[id] || null, () => [], windowStub)();

  return { sidebar, backdrop, toggle, pendengar, windowStub };
}

test('klik tombol di desktop tidak memunculkan overlay hitam', () => {
  const s = loadSidebar(1440);
  s.toggle.handlers.click();

  assert.equal(s.backdrop.classes.has('open'), false,
    'di desktop overlay TIDAK boleh muncul - itu yang bikin layar jadi hitam');
  assert.equal(s.sidebar.classes.has('open'), false,
    'di desktop sidebar selalu terlihat, jadi tidak ada yang perlu dibuka');
});

test('klik tombol di HP tetap membuka sidebar dan overlay', () => {
  const s = loadSidebar(500);
  s.toggle.handlers.click();

  assert.equal(s.sidebar.classes.has('open'), true, 'sidebar harus terbuka di HP');
  assert.equal(s.backdrop.classes.has('open'), true, 'overlay harus muncul di HP');

  // Klik lagi harus menutupnya lagi.
  s.toggle.handlers.click();
  assert.equal(s.sidebar.classes.has('open'), false);
  assert.equal(s.backdrop.classes.has('open'), false);
});

test('memperbesar jendela dari HP ke desktop menutup overlay', () => {
  const s = loadSidebar(500);
  s.toggle.handlers.click();
  assert.equal(s.backdrop.classes.has('open'), true, 'sidebar terbuka dulu di HP');

  // Jendela diperlebar ke desktop.
  s.windowStub.innerWidth = 1440;
  s.pendengar.resize();

  assert.equal(s.backdrop.classes.has('open'), false,
    'overlay harus ikut tertutup - kalau tidak, layar desktop jadi hitam '
    + 'dan tidak ada tombol yang bisa menutupnya');
  assert.equal(s.sidebar.classes.has('open'), false);
});

test('resize yang tidak melewati batas tidak melakukan apa-apa', () => {
  const s = loadSidebar(500);
  s.toggle.handlers.click();

  // Masih di HP, hanya lebar yang berubah sedikit.
  s.windowStub.innerWidth = 480;
  s.pendengar.resize();

  assert.equal(s.backdrop.classes.has('open'), true,
    'masih di HP, sidebar harus tetap terbuka');
});

test('hashchange di desktop tidak menyentuh apa pun', () => {
  const s = loadSidebar(1440);
  s.toggle.handlers.click();
  s.pendengar.hashchange();

  assert.equal(s.backdrop.classes.has('open'), false);
  assert.equal(s.sidebar.classes.has('open'), false);
});

// ===========================================================================
test('overlay backdrop tidak menutup layar di desktop', () => {
  // Guard lapis kedua. Kalau suatu saat tombolnya benar-benar tampil di
  // desktop lagi, backdrop tetap tidak boleh jadi layar hitam: overlay
  // gelap hanya masuk akal di layar kecil.
  //
  // Aturan mainnya ada di JS (initSidebar), dan test itu ada di
  // sidebarDesktop.test.js. Test ini hanya memastikan CSS-nya sendiri
  // tidak ikut membuat overlay aktif hanya karena class .open.
  const backdrop = /\.overlay-backdrop\s*\{[\s\S]{0,400}?\}/.exec(CSS);
  assert.ok(backdrop, '.overlay-backdrop harus ada di app.css');
  assert.match(backdrop[0], /position:\s*fixed/,
    'overlay harus fixed, kalau tidak ikut mengalir dan menutup konten');
  assert.match(backdrop[0], /display:\s*none/,
    'overlay harus hidden secara default - class .open yang memunculkannya');
});

// ===========================================================================
test('sidebar.open hanya berlaku di layar kecil', () => {
  // Kalau .sidebar.open punya aturan di luar media query, sidebar desktop
  // ikut berubah transform dan gerakan "hide" jadi tidak terlihat.
  const at = CSS.indexOf('.sidebar.open');
  assert.ok(at > -1, '.sidebar.open harus ada');

  const upto = CSS.slice(0, at);
  const lastMedia = upto.lastIndexOf('@media');
  const adaMediaTidakTutup = upto.lastIndexOf('}', lastMedia) < lastMedia;

  assert.ok(adaMediaTidakTutup,
    '.sidebar.open harus berada DI DALAM @media (max-width: 900px). '
    + 'Kalau tidak, toggling .open di desktop tidak terlihat efeknya dan '
    + 'yang terlihat cuma overlay hitam.');
});