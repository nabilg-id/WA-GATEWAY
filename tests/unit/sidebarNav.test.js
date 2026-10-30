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
    assert.ok(current, 'item nav harus punya group');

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

test('WA Schedule ada di group WhatsApp', () => {
  assert.ok(labelsIn('WhatsApp').includes('WA Schedule'),
    'WA Schedule harus di group WhatsApp. Isi sekarang: ' +
    labelsIn('WhatsApp').join(', '));
});

test('WA Schedule tidak lagi ada di group Manajemen', () => {
  assert.ok(!labelsIn('Manajemen').includes('WA Schedule'),
    'WA Schedule masih terdaftar di Manajemen. Isi: ' +
    labelsIn('Manajemen').join(', '));
});

test('WA Schedule hanya muncul sekali di seluruh sidebar', () => {
  const all = sidebar.flatMap((g) => g.items).filter((i) => i.label === 'WA Schedule');
  assert.equal(all.length, 1,
    'WA Schedule harus tepat satu entri, ditemukan ' + all.length);
});

test('WA Schedule hanya ada di satu group', () => {
  const inGroups = sidebar
    .filter((g) => g.items.some((i) => i.label === 'WA Schedule'))
    .map((g) => g.title);
  assert.deepEqual(inGroups, ['WhatsApp'],
    'WA Schedule hanya boleh di group WhatsApp');
});

// ---------------------------------------------------------------------------
// urutan di dalam group
// ---------------------------------------------------------------------------

test('Devices adalah item pertama sidebar', () => {
  // Alur pakai dimulai dari scan QR; tanpa device terhubung menu lain belum
  // bisa dipakai, jadi Devices tidak boleh tenggelam di bawah Manajemen.
  const first = sidebar.flatMap((g) => g.items)[0];
  assert.equal(first.label, 'Devices', 'item pertama sekarang: ' + first.label);
  assert.equal(first.route, '/devices');
  assert.equal(first.badge, 'deviceBadge', 'badge device harus ikut pindah');
});

test('urutan di group Umum: Devices -> WA Sender', () => {
  assert.deepEqual(labelsIn('Umum'), ['Devices', 'WA Sender'],
    'WA Sender sekarang di group Umum, setelah Devices');
});

test('urutan di group WhatsApp: Schedule -> Blast -> Bot Auto Reply', () => {
  assert.deepEqual(labelsIn('WhatsApp'), ['WA Schedule', 'WA Blast', 'Bot Auto Reply'],
    'Bot Auto Reply pindah ke group WhatsApp bersama schedule dan blast');
});

test('Devices hanya muncul sekali dan tidak lagi di Manajemen', () => {
  const all = sidebar.flatMap((g) => g.items).filter((i) => i.label === 'Devices');
  assert.equal(all.length, 1, 'Devices harus tepat satu entri');
  assert.ok(!labelsIn('Manajemen').includes('Devices'));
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

test('badge jadwal menempel pada item WA Schedule', () => {
  const g = sidebar.find((x) => x.title === 'WhatsApp');
  const item = g.items.find((i) => i.label === 'WA Schedule');
  assert.ok(item, 'item WA Schedule tidak ditemukan');
  assert.equal(item.badge, 'scheduleBadge',
    'badge harus ikut pindah bersama itemnya, kalau tidak badge hilang');
  assert.ok(/id="scheduleBadge"/.test(item.raw),
    'scheduleBadge harus ada di dalam tag <a> WA Schedule');
});

// ---------------------------------------------------------------------------
//_integritas sidebar
// ---------------------------------------------------------------------------

test('setiap route nav unik', () => {
  const routes = sidebar.flatMap((g) => g.items).map((i) => i.route);
  const dupes = routes.filter((r, i) => routes.indexOf(r) !== i);
  assert.deepEqual(dupes, [], 'route nav duplikat: ' + dupes.join(', '));
});

test('route WA Schedule tetap #/jadwal', () => {
  const g = sidebar.find((x) => x.title === 'WhatsApp');
  const item = g.items.find((i) => i.label === 'WA Schedule');
  assert.equal(item.route, '/jadwal',
    'pindah posisi tidak boleh mengganti route - router masih pakai #/jadwal');
});

test('semua item punya route yang diawali /', () => {
  for (const g of sidebar) {
    for (const i of g.items) {
      assert.ok(i.route && i.route.startsWith('/'),
        'item "' + i.label + '" di group ' + g.title + ' route tidak valid: ' + i.route);
    }
  }
});

test('tidak ada item nav yang menggantung di luar group', () => {
  // Kalau ada item sebelum judul group pertama, dia tidak terlihat
  // sebagai bagian dari kelompok manapun.
  const html = fs.readFileSync(APP_HTML, 'utf8');
  const navMatch = html.match(/<nav class="sidebar-nav">([\s\S]*?)<\/nav>/);
  const firstTitle = navMatch[1].indexOf('nav-group-title');
  const firstItem = navMatch[1].indexOf('nav-item');
  assert.ok(firstTitle <= firstItem,
    'nav-group-title harus muncul sebelum nav-item pertama');
});

test('group yang ada tetap lengkap', () => {
  const titles = sidebar.map((g) => g.title);
  assert.deepEqual(titles, ['Umum', 'WhatsApp', 'Manajemen', 'Sistem'],
    'daftar group berubah - pastikan memang disengaja');
});