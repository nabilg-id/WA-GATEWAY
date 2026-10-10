/**
 * Test halaman WA Bot (sidebar) dan pemindahan dari halaman Device.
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
  assert.ok(/href="#\/bot"/.test(html), 'app.html harus punya menu WA Bot');
  assert.ok(/js\/pages\/bot\.js/.test(html), 'app.html harus memuat bot.js');
});

// ===========================================================================
// Rename "Balas Otomatis" -> "WA Bot"
//
// Nama lama menyesatkan: sejak AI masuk, halaman ini bukan lagi soal
// keyword, tapi soal "bot ini menjawab sendiri". Kalau operator masih
// mencari "Balas Otomatis" di sidebar dan tidak menemukannya, dia akan
// menyimpulkan fiturnya hilang.
// ===========================================================================

test('nama halaman sudah WA Bot, bukan Balas Otomatis', () => {
  const bot = read('js', 'pages', 'bot.js');
  assert.ok(/title:\s*'WA Bot'/.test(bot), 'PageBot.title harus WA Bot');

  // Tidak ada lagi sebutan "Balas Otomatis" yang menyesatkan operator.
  assert.ok(!/Balas Otomatis/.test(bot), 'bot.js tidak boleh lagi menyebut Balas Otomatis');

  const html = read('app.html');
  assert.ok(/>\s*WA Bot\s*</.test(html), 'label sidebar harus WA Bot');
  assert.ok(!/Balas Otomatis/.test(html), 'app.html tidak boleh lagi menyebut Balas Otomatis');

  const dash = read('js', 'pages', 'dashboard.js');
  assert.ok(!/Balas Otomatis/.test(dash), 'dashboard tidak boleh lagi menyebut Balas Otomatis');
});

// ===========================================================================
// Dua jalur jawaban: AI dan rule manual
// ===========================================================================
test('halaman punya kartu AI dan kartu rule manual, AI di atas', () => {
  const bot = read('js', 'pages', 'bot.js');

  const idxAi = bot.indexOf('AI Bot');
  const idxRule = bot.indexOf('Rule Manual');

  assert.ok(idxAi > -1, 'harus ada kartu AI Bot');
  assert.ok(idxRule > -1, 'kartu rule harus ada dan tidak lagi bernama Rule Balasan Otomatis');
  assert.ok(idxAi < idxRule,
    'kartu AI harus di atas kartu rule. Tab menyembunyikan isi sampai diklik, '
    + 'dan operator sering lupa AI sedang mati karena tidak aktif melihatnya.');
});

test('Riwayat bisa membedakan dan menyaring balasan AI', () => {
  // Tanpa ini, balasan AI tampil sebagai teks mentah "ai" di kolom sumber
  // dan tidak bisa disaring - padahal itu satu-satunya cara operator
  // membuktikan AI sedang jalan, bukan diam-diam jatuh ke rule manual.
  const ui = read('js', 'core', 'ui.js');
  assert.ok(/ai:\s*\{ label: 'AI'/.test(ui),
    'sourceBadge harus punya label untuk source=ai');

  const riwayat = read('js', 'pages', 'riwayat.js');
  assert.ok(/value: 'ai', text: 'AI'/.test(riwayat),
    'filter sumber di Riwayat harus punya pilihan AI');
});

// ===========================================================================
test('kartu AI memanggil endpoint konfigurasi AI', () => {
  const api = read('js', 'core', 'api.js');
  assert.ok(/aiBot\s*\(/.test(api), 'Api harus punya aiBot()');
  assert.ok(/saveAiBot\s*\(/.test(api), 'Api harus punya saveAiBot()');

  const bot = read('js', 'pages', 'bot.js');
  assert.ok(/Api\.aiBot\(/.test(bot), 'bot.js harus memanggil Api.aiBot()');
  assert.ok(/Api\.saveAiBot\(/.test(bot), 'bot.js harus menyimpan lewat Api.saveAiBot()');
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
