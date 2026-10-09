/**
 * Test halaman Balas Otomatis (sidebar) dan pemindahan dari halaman Device.
 *
 * Test STATIS (membaca sumber), sama seperti riwayatChat.test.js. Yang dijaga:
 *   - route /bot dan menu sidebar ada, dan bot.js dimuat di app.html
 *   - halaman memakai API /replies yang sudah ada (create, update, toggle, delete)
 *   - Device tidak lagi punya tombol atau modal Rule
 *   - wireDeviceModals tidak menunggu elemen modal Rule yang sudah dihapus;
 *     kalau masih ada, SEMUA handler device (tambah, edit, QR) ikut terlewati
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...parts) => fs.readFileSync(path.join(PHP, ...parts), 'utf8');

test('route /bot terdaftar dan menu sidebar mengarah ke sana', () => {
  const app = read('js', 'app.js');
  assert.ok(/Router\.register\('\/bot',\s*PageBot\)/.test(app), 'app.js harus mendaftarkan /bot');

  const html = read('app.html');
  assert.ok(/href="#\/bot"/.test(html), 'app.html harus punya menu Balas Otomatis');
  assert.ok(/js\/pages\/bot\.js/.test(html), 'app.html harus memuat bot.js');
});

test('bot.js memakai endpoint /replies yang sudah ada', () => {
  const src = read('js', 'pages', 'bot.js');
  assert.ok(/const PageBot = \{/.test(src), 'PageBot harus didefinisikan');
  for (const fn of ['Api.replies(', 'Api.createReply(', 'Api.updateReply(', 'Api.toggleReply(', 'Api.deleteReply(']) {
    assert.ok(src.includes(fn), 'bot.js harus memanggil ' + fn);
  }
  assert.ok(/mount:\s*function/.test(src), 'PageBot harus punya mount()');
});

test('Device tidak lagi punya tombol atau modal Rule', () => {
  const dev = read('js', 'pages', 'devices.js');
  assert.ok(!/deviceActionBtn\('Rule'/.test(dev), 'tombol Rule harus sudah dihapus');
  assert.ok(!/openReplyList|renderReplyList|openReplyForm/.test(dev), 'fungsi daftar rule harus sudah dihapus');

  const html = read('app.html');
  assert.ok(!/id="modalReply"/.test(html), 'modal modalReply harus sudah dihapus dari app.html');
});

test('wireDeviceModals tidak menunggu elemen modal yang sudah dihapus', () => {
  const dev = read('js', 'pages', 'devices.js');
  const m = dev.match(/const need = \[([^\]]*)\]/);
  assert.ok(m, 'daftar need harus ada');

  const ids = m[1].match(/'([^']+)'/g).map(s => s.slice(1, -1));
  const html = read('app.html');
  for (const id of ids) {
    assert.ok(html.includes('id="' + id + '"'),
      'elemen "' + id + '" di daftar need tidak ada di app.html; handler device akan terlewati');
  }
});
