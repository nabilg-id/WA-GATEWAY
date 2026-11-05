'use strict';

/**
 * Test: struktur sidebar harus konsisten dan WA Schedule di group WhatsApp.
 *
 * WA Schedule sebelumnya ada di group "Manajemen", padahal itu fitur
 * WhatsApp (import daftar lalu kirim terjadwal) - bukan manajemen. Menu
 * yang salah tempat itu bikin orang tidak finding fitur yang justru paling
 * sering dipakai untuk broadcast.
 *
 * Test ini mengunci POSISI menu, bukan cuma keberadaan menu: file yang
 * benar secara Isi tapi salah tempatnya akan lolos kalau yang diuji cuma
 * "ada tidak".
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const APP_HTML = path.join(__dirname, '..', '..', 'php', 'app.html');

/**
 * Parse sidebar jadi daftar group -> daftar item.
 *
 * Sengaja pakai regex sederhana, bukan DOM parser: tidak menambah
 * dependency, dan app.html tidak punya markup dinamis di sidebar.
 */
function parseSidebar(html) {
  const navMatch = html.match(/<nav class="sidebar-nav">([\s\S]*?)<\/nav>/);
  assert.ok(navMatch, '<nav class="sidebar-nav"> harus ada di app.html');

  const groups = [];
  let current = null;

  // Satu token per satu: judul group ATAU item nav. Urutan di file
  // menentukan group mana item itu terdaftar.
  const tokens = navMatch[1].match(
    /<div class="nav-group-title">([\s\S]*?)<\/div>|<a class="nav-item"[\s\S]*?<\/a>/g
  );
  assert.ok(tokens, 'sidebar harus punya minimal satu item');

  for (const tok of tokens) {
    const title = tok.match(/<div class="nav-group-title">([\s\S]*?)<\/div>/);
    if (title) {
      current = { title: title[1].trim(), items: [] };
      groups.push(current);
      continue;
    }
    // Item sebelum judul group pertama masuk group tanpa judul ('').
    if (!current) {
      current = { title: '', items: [] };
      groups.push(current);
    }

    const href = (tok.match(/data-nav="([^"]+)"/) || [])[1];
    const badge = (tok.match(/id="([A-Za-z]+Badge)"/) || [])[1];

    // Label = seluruh teks di dalam <a> setelah SVG dan badge dibuang.
    // Regex untuk "teks pertama sebelum <" tidak bisa dipakai: nama menu
    // berada SESUDAH <svg>...</svg>, jadi yang diambil malah isi SVG.
    const label = tok
      .replace(/<svg[\s\S]*?<\/svg>/g, ' ')
      .replace(/<span class="nav-badge"[\s\S]*?<\/span>/g, ' ')
      .replace(/<[^>]+>/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();

    current.items.push({
      route: href,
      label: label,
      badge: badge || null,
      raw: tok,
    });
  }

  return groups;
}

const sidebar = parseSidebar(fs.readFileSync(APP_HTML, 'utf8'));

/**
 * @param {string} title
 * @returns {string[]} label item dalam group itu
 */
function labelsIn(title) {
  const g = sidebar.find((x) => x.title === title);
  assert.ok(g, 'group "' + title + '" harus ada. Ada: ' +
    sidebar.map((s) => s.title).join(', '));
  return g.items.map((i) => i.label);
}

// ---------------------------------------------------------------------------
// Group
// ---------------------------------------------------------------------------

const MERGED = 'Blast & Schedule';

test('Blast & Schedule ada di group Umum, tepat satu kali', () => {
  const all = sidebar.flatMap((g) => g.items).filter((i) => i.label === MERGED);
  assert.equal(all.length, 1, 'menu gabungan harus tepat satu entri');
  assert.ok(labelsIn('').includes(MERGED),
    'menu gabungan harus di sidebar utama. Isi sekarang: ' + labelsIn('').join(', '));
});

test('menu lama WA Schedule dan WA Blast sudah tidak ada', () => {
  const all = sidebar.flatMap((g) => g.items).map((i) => i.label);
  assert.ok(!all.includes('WA Schedule'), 'menu WA Schedule lama masih ada');
  assert.ok(!all.includes('WA Blast'), 'menu WA Blast lama masih ada');
});

// ---------------------------------------------------------------------------
// urutan di dalam group
// ---------------------------------------------------------------------------

test('Home adalah item pertama sidebar, Devices tepat sesudahnya', () => {
  // Home = ringkasan semua menu. Devices tetap di posisi kedua: alur pakai dimulai
  // dari scan QR, jadi tidak boleh tenggelam di bawah Manajemen.
  const items = sidebar.flatMap((g) => g.items);
  assert.equal(items[0].label, 'Home', 'item pertama sekarang: ' + items[0].label);
  assert.equal(items[0].route, '/home');
  assert.equal(items[1].label, 'Devices', 'item kedua sekarang: ' + items[1].label);
  assert.equal(items[1].route, '/devices');
  assert.equal(items[1].badge, 'deviceBadge', 'badge device harus ikut pindah');
});

test('urutan sidebar utama', () => {
  assert.deepEqual(labelsIn(''),
    ['Home', 'Devices', 'WA Sender', MERGED, 'Bot Auto Reply', 'Contact Management']);
});

test('Devices hanya muncul sekali dan tidak lagi di Manajemen', () => {
  const all = sidebar.flatMap((g) => g.items).filter((i) => i.label === 'Devices');
  assert.equal(all.length, 1, 'Devices harus tepat satu entri');
});

test('WA Contact Saver tidak lagi muncul di sidebar', () => {
  // Halamannya dihapus, tapi tabel contacts TIDAK: Riwayat masih membacanya
  // untuk nama percakapan, dan blacklist masih memakainya di WA Sender dan
  // WA Schedule. Yang hilang hanya tempat managesnya.
  const all = sidebar.flatMap((g) => g.items).map((i) => i.label);
  assert.ok(!all.includes('WA Contact Saver'),
    'menu WA Contact Saver masih ada di sidebar');
  assert.ok(!fs.readFileSync(APP_HTML, 'utf8').includes('#/kontak'),
    'masih ada tautan #/kontak yang menuju halaman yang sudah dihapus');
});

test('badge jadwal menempel pada item WA Blast & Schedule', () => {
  const g = sidebar.find((x) => x.title === '');
  const item = g.items.find((i) => i.label === MERGED);
  assert.ok(item, 'item WA Blast & Schedule tidak ditemukan');
  assert.equal(item.badge, 'scheduleBadge',
    'badge harus ikut pindah bersama itemnya, kalau tidak badge hilang');
});

// ---------------------------------------------------------------------------
//_integritas sidebar
// ---------------------------------------------------------------------------

test('setiap route nav unik', () => {
  const routes = sidebar.flatMap((g) => g.items).map((i) => i.route);
  const dupes = routes.filter((r, i) => routes.indexOf(r) !== i);
  assert.deepEqual(dupes, [], 'route nav duplikat: ' + dupes.join(', '));
});

test('route menu gabungan memakai #/blast', () => {
  const g = sidebar.find((x) => x.title === '');
  const item = g.items.find((i) => i.label === MERGED);
  assert.equal(item.route, '/blast');
});

test('semua item punya route yang diawali /', () => {
  for (const g of sidebar) {
    for (const i of g.items) {
      assert.ok(i.route && i.route.startsWith('/'),
        'item "' + i.label + '" di group ' + g.title + ' route tidak valid: ' + i.route);
    }
  }
});

test('sidebar utama satu daftar tanpa judul group', () => {
  // Tinggal satu group, jadi judul "Umum" tidak membedakan apa pun.
  const titles = sidebar.map((g) => g.title);
  assert.deepEqual(titles, [''], 'daftar group berubah - pastikan memang disengaja');
});

test('nama aplikasi WA Blast, bukan WA Gateway, di semua tampilan', () => {
  const read = (...p) => fs.readFileSync(path.join(__dirname, '..', '..', 'php', ...p), 'utf8');
  const html = read('app.html');
  assert.ok(/<div class="logo">WA<span>·<\/span>Blast<\/div>/.test(html), 'logo sidebar');
  assert.ok(/<h1>WA<span class="brand-dot">-<\/span>Blast<\/h1>/.test(read('index.html')), 'judul login');
  for (const f of ['app.html', 'index.html', 'qr.html', '404.html']) {
    const t = (read(f).match(/<title>([^<]*)<\/title>/) || [])[1] || '';
    assert.ok(/WA Blast/.test(t) && !/Gateway/.test(t), f + ' <title> sekarang: ' + t);
  }
  assert.ok(/'WA Blast'/.test(read('js', 'core', 'router.js')) && !/'WA-Gateway'/.test(read('js', 'core', 'router.js')),
    'judul tab per halaman ditulis Router');
});
// ---------------------------------------------------------------------------
// Menu profil (bawah sidebar)
//
// Riwayat, Template Pesan, Antrean, dan Pengaturan dipindah ke menu yang
// dibuka dari kartu profil. Tetap .nav-item dengan data-nav: Router dan
// penutup sidebar mobile menyapu semua .nav-item di halaman, jadi sorotan
// menu aktif dan auto-close di HP tetap jalan tanpa kode tambahan.
// ---------------------------------------------------------------------------

const HTML = fs.readFileSync(APP_HTML, 'utf8');

function userMenuHtml() {
  const m = HTML.match(/<div class="user-menu" id="userMenu"[^>]*>([\s\S]*?)<\/div>\s*<button class="user-chip"/);
  assert.ok(m, '#userMenu harus ada tepat di atas tombol .user-chip');
  return m[1];
}

test('menu profil berisi Template Pesan, Antrean, Pengaturan, Kelola User, dan Pengaturan Server', () => {
  const menu = userMenuHtml();
  const routes = (menu.match(/data-nav="([^"]+)"/g) || []).map((x) => x.slice(10, -1));
  assert.deepEqual(routes, ['/template', '/antrean', '/pengaturan', '/servers', '/users']);
  assert.ok(/class="nav-item"/.test(menu), 'item tetap .nav-item supaya Router menyorotnya');
  assert.ok(/id="templateBadge"/.test(menu) && /id="queueBadge"/.test(menu),
    'badge Template dan Antrean ikut pindah');
  // Kelola User khusus admin: hidden default, ditampilkan JS lewat .admin-only.
  assert.match(menu, /class="nav-item admin-only" href="#\/users"[^>]*\bhidden\b/);
  assert.match(menu, /class="nav-item superadmin-only" href="#\/servers"[^>]*\bhidden\b/);
});

test('menu-menu itu tidak lagi ada di sidebar utama', () => {
  const routes = sidebar.flatMap((g) => g.items).map((i) => i.route);
  for (const r of ['/template', '/antrean', '/pengaturan']) {
    assert.ok(!routes.includes(r), r + ' masih ada di sidebar utama');
  }
});

test('kartu profil adalah tombol yang bisa dibaca screen reader', () => {
  assert.ok(/<button class="user-chip" id="userMenuToggle" type="button"[^>]*aria-expanded="false"[^>]*aria-controls="userMenu"/.test(HTML));
  assert.ok(/<div class="user-menu" id="userMenu" hidden>/.test(HTML), 'menu tertutup saat awal');
  const app = fs.readFileSync(path.join(__dirname, '..', '..', 'php', 'js', 'app.js'), 'utf8');
  assert.ok(/userMenuToggle/.test(app) && /aria-expanded/.test(app), 'app.js harus membuka/menutup menu profil');
  assert.ok(/hashchange/.test(app), 'menu terbuka sendiri kalau halaman aktif ada di dalamnya');
});

test('halaman Riwayat sudah dihapus seluruhnya', () => {
  const php = (...p) => path.join(__dirname, '..', '..', 'php', ...p);
  const html = fs.readFileSync(APP_HTML, 'utf8');
  assert.ok(!/#\/riwayat|data-nav="\/riwayat"/.test(html), 'link Riwayat masih ada di app.html');
  assert.ok(!/js\/pages\/riwayat\.js/.test(html), 'riwayat.js masih dimuat app.html');
  assert.ok(!fs.existsSync(php('js', 'pages', 'riwayat.js')), 'file riwayat.js masih ada');
  assert.ok(!/PageRiwayat/.test(fs.readFileSync(php('js', 'app.js'), 'utf8')), 'route /riwayat masih terdaftar');
  assert.ok(!/\.chat-layout/.test(fs.readFileSync(php('css', 'app.css'), 'utf8')), 'CSS chat-* Riwayat masih ada');
  // svgArrow dulu tinggal di riwayat.js tapi dipakai Antrean dan WA Schedule.
  assert.ok(/^function svgArrow\(/m.test(fs.readFileSync(php('js', 'core', 'ui.js'), 'utf8')),
    'svgArrow harus pindah ke ui.js, kalau tidak pagination Antrean/Jadwal rusak');
});
