'use strict';

/**
 * Test: integritas sidebar.
 *
 * PERUBAHAN: sebelumnya test ini mengunci sidebar BERKELOMPOK
 * (Umum / WhatsApp / Manajemen / Sistem). Sekarang sidebar mengikuti acuan
 * "beritahoo": menu DATAR tanpa judul kelompok.
 *
 * Yang tetap dijaga di sini bukan bentuk tampilannya - itu sudah diuji di
 * dashboardLayout.test.js - tapi hal-hal yang harus benar apa pun gayanya:
 *   - setiap route ada di Router.register (menu tanpa halaman = buntu)
 *   - badge ikut pada itemnya (kalau tidak, jadwal tertunda tak terlihat)
 *   - tidak ada route duplikat
 *   - label yang dijanjikan memang ada
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const appHtml = fs.readFileSync(path.join(PHP, 'app.html'), 'utf8');
const appJs = fs.readFileSync(path.join(PHP, 'js', 'app.js'), 'utf8');

function navItems() {
  const nav = appHtml.match(/<nav class="sidebar-nav">([\s\S]*?)<\/nav>/);
  assert.ok(nav, '<nav class="sidebar-nav"> harus ada di app.html');

  const tokens = nav[1].match(
    /<div class="nav-group-title">([\s\S]*?)<\/div>|<a class="nav-item"[\s\S]*?<\/a>/g
  ) || [];

  return tokens
    .filter((t) => !/nav-group-title/.test(t))
    .map((tok) => ({
      label: tok
        .replace(/<svg[\s\S]*?<\/svg>/g, ' ')
        .replace(/<span class="nav-badge"[\s\S]*?<\/span>/g, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim(),
      route: (tok.match(/data-nav="([^"]+)"/) || [])[1],
      badge: (tok.match(/id="([A-Za-z]+Badge)"/) || [])[1] || null,
      raw: tok,
    }));
}

const nav = navItems();

const find = (label) => nav.find((i) => i.label === label);

// ---------------------------------------------------------------------------
// Setiap menu punya halaman
// ---------------------------------------------------------------------------

test('setiap route sidebar terdaftar di Router.register', () => {
  for (const item of nav) {
    const re = new RegExp("Router\\.register\\('" + item.route + "'");
    assert.ok(re.test(appJs),
      'menu "' + item.label + '" menuju ' + item.route +
      ' tapi halaman itu tidak terdaftar di router');
  }
});

test('route sidebar unik', () => {
  const routes = nav.map((i) => i.route);
  const dupes = routes.filter((r, i) => routes.indexOf(r) !== i);
  assert.deepEqual(dupes, [], 'route duplikat: ' + dupes.join(', '));
});

test('semua route diawali /', () => {
  for (const item of nav) {
    assert.ok(item.route && item.route.startsWith('/'),
      '"' + item.label + '" punya route tidak valid: ' + item.route);
  }
});

test('sidebar tidak kosong', () => {
  assert.ok(nav.length >= 5, 'sidebar harus punya beberapa menu, dapat ' + nav.length);
});

// ---------------------------------------------------------------------------
// Badge harus menempel pada itemnya
// ---------------------------------------------------------------------------

test('badge jadwal menempel pada menu Pesan Terjadwal', () => {
  const item = find('Pesan Terjadwal');
  assert.ok(item, 'menu "Pesan Terjadwal" tidak ada');
  assert.equal(item.badge, 'scheduleBadge',
    'badge harus di dalam tag <a> yang sama - kalau tidak, jadwal yang '
    + 'menunggu akan terlihat seperti tidak ada pesan tertunda');
});

test('badge antrean menempel pada menu Antrean', () => {
  assert.equal(find('Antrean').badge, 'queueBadge');
});

test('badge device menempel pada menu Perangkat', () => {
  assert.equal(find('Perangkat').badge, 'deviceBadge');
});

test('tidak ada badge yang yatim', () => {
  const orphan = ['scheduleBadge', 'queueBadge', 'deviceBadge']
    .filter((id) => !nav.some((i) => i.badge === id));
  assert.deepEqual(orphan, [], 'badge ini tidak ada di sidebar manapun: ' + orphan.join(', '));
});

// ---------------------------------------------------------------------------
// Menu inti harus ada
// ---------------------------------------------------------------------------

test('menu inti lengkap', () => {
  for (const label of [
    'Dashboard', 'Perangkat', 'Pesan Terjadwal',
    'Daftar Kontak', 'Riwayat Pesan', 'WA Sender', 'Antrean', 'Pengaturan',
  ]) {
    assert.ok(find(label), 'menu "' + label + '" hilang dari sidebar');
  }
});

test('Pesan Terjadwal tetap ke route /jadwal', () => {
  // Pindah posisi/label tidak boleh mengganti route: router masih memakai
  // #/jadwal, dan bookmark lama harus tetap jalan.
  assert.equal(find('Pesan Terjadwal').route, '/jadwal');
});

test('Perangkat tetap ke route /devices', () => {
  assert.equal(find('Perangkat').route, '/devices');
});

test('Daftar Kontak tetap ke route /kontak', () => {
  assert.equal(find('Daftar Kontak').route, '/kontak');
});

// ---------------------------------------------------------------------------
// Tombol keluar
// ---------------------------------------------------------------------------

test('tombol Keluar ada di sidebar', () => {
  assert.ok(/id="btnLogout"/.test(appHtml), 'tombol Keluar hilang');
});