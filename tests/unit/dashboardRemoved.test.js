'use strict';

/**
 * Test: menu Dashboard dihapus tanpa ikut merusak halaman lain.
 *
 * dashboard.js dulu juga menyimpan statCard() dan miniStat(), yang dipakai
 * Devices, WA Sender, dan WA Schedule. Menghapus file itu tanpa memindahkan
 * helper-nya membuat ketiga halaman itu gagal render dengan ReferenceError.
 *
 * Route '/' juga dulu milik Dashboard dan jadi fallback untuk hash yang tidak
 * dikenal. Sekarang fallback-nya Router.home (Devices), dan menu Devices yang
 * disorot - bukan menu yang tidak ada.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');

test('menu dan script Dashboard tidak ada lagi di app.html', () => {
  const html = read('app.html');
  assert.ok(!/data-nav="\/"/.test(html), 'item nav Dashboard (data-nav="/") masih ada');
  assert.ok(!/>\s*Dashboard\s*</.test(html), 'label Dashboard masih ada di sidebar');
  assert.ok(!/pages\/dashboard\.js/.test(html), 'app.html masih memuat dashboard.js');
});

test('file dashboard.js sudah dihapus', () => {
  assert.ok(!fs.existsSync(path.join(PHP, 'js', 'pages', 'dashboard.js')));
});

test('app.js tidak lagi mendaftarkan PageDashboard', () => {
  assert.ok(!/PageDashboard/.test(read('js', 'app.js')));
});

test('statCard dan miniStat tinggal di core/ui.js yang dimuat sebelum halaman', () => {
  const ui = read('js', 'core', 'ui.js');
  assert.ok(/^function statCard\(/m.test(ui), 'statCard harus ada di core/ui.js');
  assert.ok(/^function miniStat\(/m.test(ui), 'miniStat harus ada di core/ui.js');

  const html = read('app.html');
  const uiAt = html.indexOf('js/core/ui.js');
  const firstPage = html.indexOf('js/pages/');
  assert.ok(uiAt >= 0 && uiAt < firstPage, 'core/ui.js harus dimuat sebelum js/pages/*');
});

test('statCard dari core/ui.js benar-benar bisa dipanggil', () => {
  const src = read('js', 'core', 'helpers.js') + '\n;\n' + read('js', 'core', 'ui.js');
  const stubEl = (tag, attrs, kids) => ({ tag, attrs: attrs || {}, kids: kids || [] });
  const fn = new Function('__el', 'var document = {};\n' + src
    + '\nel = __el; icon = function () { return null; };\nreturn statCard;');
  const node = fn(stubEl)('Online Devices', undefined, '', 'device', 'accent');
  const value = node.kids.find((k) => k && k.attrs.class === 'stat-value');
  assert.equal(value.attrs.text, '0', 'nilai belum termuat harus tampil 0');
});

test('hash kosong atau tidak dikenal jatuh ke Home dan Home yang disorot', () => {
  const r = read('js', 'core', 'router.js');
  assert.ok(/home:\s*'\/home'/.test(r), "Router.home harus '/home' (Home halaman pertama setelah login)");
  assert.ok(/Router\.routes\[requested\]\s*\|\|\s*Router\.routes\[Router\.home\]/.test(r),
    'fallback render harus ke Router.home');
  assert.ok(/Router\.routes\[requested\]\s*\?\s*requested\s*:\s*Router\.home/.test(r),
    'menu yang disorot untuk hash tidak dikenal harus Router.home');
});
