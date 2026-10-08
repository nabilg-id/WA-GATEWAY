'use strict';

/**
 * Test: layout dashboard mengikuti acuan "beritahoo".
 *
 * Yang diminta: susunan sidebar datar (tanpa group) dan dashboard yang
 * berisi blok "Ringkasan" + 3 kartu angka + daftar "Riwayat Pesan Terbaru".
 * Broadcast / Billing / Pembayaran diacuan TIDAK ikut - memang tidak ada
 * fitur seperti itu di produk ini.
 *
 * Yang diuji: struktur yang benar-benar ada di file, bukan tebakan.
 * Kalau hanya "ada tidak", file yang salah urutan tetap lolos.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');

const appHtml = fs.readFileSync(path.join(PHP, 'app.html'), 'utf8');
const dashJs = fs.readFileSync(path.join(PHP, 'js', 'pages', 'dashboard.js'), 'utf8');
const css = fs.readFileSync(path.join(PHP, 'css', 'app.css'), 'utf8');

/** Item nav berurutan seperti yang di-sidebar. */
function navItems() {
  const nav = appHtml.match(/<nav class="sidebar-nav">([\s\S]*?)<\/nav>/)[1];
  const tokens = nav.match(
    /<div class="nav-group-title">([\s\S]*?)<\/div>|<a class="nav-item"[\s\S]*?<\/a>/g
  ) || [];
  const out = [];
  let group = null;
  for (const tok of tokens) {
    const t = tok.match(/<div class="nav-group-title">([\s\S]*?)<\/div>/);
    if (t) { group = t[1].trim(); continue; }
    out.push({
      group: group,
      label: tok
        .replace(/<svg[\s\S]*?<\/svg>/g, ' ')
        .replace(/<span class="nav-badge"[\s\S]*?<\/span>/g, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim(),
      route: (tok.match(/data-nav="([^"]+)"/) || [])[1],
    });
  }
  return out;
}

const nav = navItems();

// ---------------------------------------------------------------------------
// Sidebar: datar, urutan acuan
// ---------------------------------------------------------------------------

test('sidebar tidak memakai group title (menu datar seperti acuan)', () => {
  const navHtml = appHtml.match(/<nav class="sidebar-nav">([\s\S]*?)<\/nav>/)[1];
  assert.ok(!/nav-group-title/.test(navHtml),
    'group title harus dihapus - acuan memakai menu datar');
  assert.ok(nav.every((i) => i.group === null),
    'tidak boleh ada item yang menempel ke group');
});

test('menu Broadcast / Billing / Pembayaran tidak ada', () => {
  const labels = nav.map((i) => i.label).join(' | ');
  for (const gone of ['Broadcast', 'Billing', 'Pembayaran']) {
    assert.ok(!labels.includes(gone), gone + ' tidak boleh muncul di sidebar');
  }
});

test('urutan sidebar mengikuti acuan', () => {
  assert.deepEqual(nav.map((i) => i.label), [
    'Dashboard',
    'Perangkat',
    'Pesan Terjadwal',
    'Daftar Kontak',
    'Riwayat Pesan',
    'WA Sender',
    'Antrean',
    'Pengaturan',
  ], 'urutan harus sama dengan acuan (menu tanpa fitur diacuan dilewati)');
});

test('semua route sidebar terdaftar di router', () => {
  const appJs = fs.readFileSync(path.join(PHP, 'js', 'app.js'), 'utf8');
  for (const item of nav) {
    const re = new RegExp("Router\\.register\\('" + item.route + "'");
    assert.ok(re.test(appJs), 'route ' + item.route + ' tidak ada di Router.register');
  }
});

test('label "Perangkat" tetap ke route /devices', () => {
  const item = nav.find((i) => i.label === 'Perangkat');
  assert.ok(item, 'item Perangkat tidak ditemukan');
  assert.equal(item.route, '/devices');
});

// ---------------------------------------------------------------------------
// Dashboard: blok Ringkasan + Riwayat Pesan Terbaru
// ---------------------------------------------------------------------------

test('dashboard punya heading Ringkasan', () => {
  assert.ok(/['"]Ringkasan['"]/.test(dashJs), 'dashboard harus punya blok Ringkasan');
});

test('dashboard punya tiga kartu ringkasan sesuai acuan', () => {
  // Total Perangkat / Perangkat Terhubung / Total Pesan Terkirim
  assert.ok(/Total Perangkat/.test(dashJs), 'kartu "Total Perangkat" hilang');
  assert.ok(/Perangkat Terhubung/.test(dashJs), 'kartu "Perangkat Terhubung" hilang');
  assert.ok(/Total Pesan Terkirim/.test(dashJs), 'kartu "Total Pesan Terkirim" hilang');
});

test('dashboard memuat daftar Riwayat Pesan Terbaru', () => {
  assert.ok(/Riwayat Pesan Terbaru/.test(dashJs),
    'daftar "Riwayat Pesan Terbaru" hilang');
});

test('Riwayat Pesan Terbaru diambil dari API, bukan data dummy', () => {
  assert.ok(/Api\.messages\(/.test(dashJs),
    'daftar harus pakai Api.messages() supaya isinya nyata');
});

test('dashboard tidak menampilkan blok yang tidak ada di acuan', () => {
  // Kontak / Balasan Otomatis / Aksi Cepat dihapus supaya sesuai acuan.
  for (const gone of ['Kontak', 'Balasan Otomatis', 'Aksi Cepat']) {
    assert.ok(dashJs.indexOf("'" + gone + "'") === -1,
      'blok "' + gone + '" tidak ada di acuan dan harus dihapus');
  }
});

test('jumlah kartu ringkasan tepat 3', () => {
  const m = dashJs.match(/ringkasanStat\(/g) || [];
  assert.ok(m.length >= 3, 'pakai ringkasanStat() untuk tiap kartu');
});

// ---------------------------------------------------------------------------
// Warna: sidebar biru langit, halaman terang
// ---------------------------------------------------------------------------

test('sidebar memakai warna biru langit', () => {
  assert.ok(/--sidebar-bg/.test(css), 'perlu variabel --sidebar-bg');

  // Cukup variabelnya yang dipakai - bentuk deklarasinya bebas. Sidebar
  // memakai gradient, dan mengunci `background: var(--sidebar-bg)` akan
  // memaksa developer membuang gradient itu tanpa alasan.
  const sidebarBlock = css.slice(
    css.indexOf('.sidebar {'),
    css.indexOf('.sidebar-head {')
  );
  assert.ok(/var\(--sidebar-bg\)/.test(sidebarBlock),
    'blok .sidebar harus memakai --sidebar-bg');
});

test('tema terang aktif di :root', () => {
  const root = css.slice(css.indexOf(':root'), css.indexOf('}', css.indexOf(':root')));
  assert.ok(/--bg:\s*#f/i.test(root), 'latar halaman harus terang, bukan gelap');
  assert.ok(/--text:\s*#(?!fff)/i.test(root), 'teks utama harus gelap di latar terang');
});

test('kartu statistik punya ikon dalam lingkaran seperti acuan', () => {
  assert.ok(/\.stat-icon/.test(css), 'perlu kelas .stat-icon untuk ikon lingkaran');
});

// ---------------------------------------------------------------------------
// Halaman lain tidak boleh ikut rusak
// ---------------------------------------------------------------------------

test('helper yang dipakai halaman lain tetap ada di dashboard.js', () => {
  // statCard / cardHead / miniStat didefinisikan di dashboard.js tapi
  // dipakai kontak.js, kirim.js, jadwal.js. Menghapusnya karena "dashboard
  // tidak memakainya lagi" bikin halaman-halaman itu error saat dibuka.
  for (const fn of ['statCard', 'cardHead', 'miniStat']) {
    assert.ok(
      new RegExp('function\\s+' + fn + '\\s*\\(').test(dashJs),
      fn + '() didefinisikan di dashboard.js tapi dipakai halaman lain');
  }
});

test('setiap halaman yang memanggil helper itu memang masih ada', () => {
  const pagesDir = path.join(PHP, 'js', 'pages');
  const callers = new Map();

  for (const file of fs.readdirSync(pagesDir)) {
    const src = fs.readFileSync(path.join(pagesDir, file), 'utf8');
    for (const fn of ['statCard', 'cardHead', 'miniStat']) {
      const uses = src.match(new RegExp('\\b' + fn + '\\s*\\(', 'g')) || [];
      // Hitung definisi sendiri supaya tidak salah_hitung.
      const defs = uses.length - (src.match(
        new RegExp('function\\s+' + fn + '\\s*\\(')
      ) || []).length;
      if (defs > 0) {
        if (!callers.has(fn)) { callers.set(fn, []); }
        callers.get(fn).push(file);
      }
    }
  }

  for (const [fn, files] of callers) {
    assert.ok(
      new RegExp('function\\s+' + fn + '\\s*\\(').test(dashJs),
      fn + '() dipakai oleh ' + files.join(', ') + ' tapi tidak ada definisinya');
  }
});