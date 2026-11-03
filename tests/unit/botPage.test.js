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

test('nama halaman sudah Bot Auto Reply', () => {
  const bot = read('js', 'pages', 'bot.js');
  assert.ok(/title:\s*'Bot Auto Reply'/.test(bot), 'PageBot.title harus Bot Auto Reply');

  const html = read('app.html');
  assert.ok(/>\s*Bot Auto Reply\s*</.test(html), 'label sidebar harus Bot Auto Reply');
});

// ===========================================================================
// Dua jalur jawaban: rule AI dan rule manual, dibuat dari modal yang sama
// ===========================================================================

function loadBot() {
  const src = [read('js', 'core', 'helpers.js'), read('js', 'core', 'ui.js'),
    read('js', 'pages', 'bot.js')].join('\n;\n');
  const stubEl = (tag, attrs, kids) => ({
    tag, attrs: attrs || {}, kids: Array.isArray(kids) ? kids : kids ? [kids] : [],
  });
  return new Function('__el', 'var document = {};\n' + src
    + '\nel = __el; icon = function () { return null; };'
    + '\nreturn { botStatsGrid, mergeBotHistory, aiKeyWarning, filterRuleRows };')(stubEl);
}

function textOf(node) {
  if (!node || typeof node !== 'object') return node == null ? '' : String(node);
  return [node.attrs.text || ''].concat(node.kids.map(textOf)).join(' ');
}

test('kartu Konfigurasi AI sudah tidak ada, rule AI dibuat lewat modal', () => {
  const bot = read('js', 'pages', 'bot.js');
  assert.ok(!/Konfigurasi AI|aiCard|saveAiBot/.test(bot),
    'kartu Konfigurasi AI harus dihapus; rule AI ditulis dari modal Buat Rule');
});

test('rule manual: keyword + balasan, default mengandung keyword', () => {
  const bot = read('js', 'pages', 'bot.js');
  assert.ok(/match_type:\s*'contains'/.test(bot),
    'rule manual dari modal harus match_type contains, bukan exact');
  assert.ok(/reply_text:/.test(bot), 'server mengharapkan reply_text, bukan answer');

  const html = read('app.html');
  for (const id of ['ruleKeyword', 'ruleReply', 'ruleAiText']) {
    assert.ok(html.includes('id="' + id + '"'), 'modal Buat Rule harus punya #' + id);
  }
});

test('rule AI memakai endpoint ai-rules', () => {
  const api = read('js', 'core', 'api.js');
  const bot = read('js', 'pages', 'bot.js');
  for (const fn of ['aiRules', 'createAiRule', 'toggleAiRule', 'deleteAiRule']) {
    assert.ok(new RegExp('^\\s*' + fn + '\\(', 'm').test(api), 'Api harus punya ' + fn + '()');
    assert.ok(bot.includes('Api.' + fn), 'bot.js harus memakai Api.' + fn);
  }
});

test('bot.js memakai endpoint /replies yang sudah ada', () => {
  const src = read('js', 'pages', 'bot.js');
  assert.ok(/const PageBot = \{/.test(src), 'PageBot harus didefinisikan');
  for (const fn of ['Api.replies(', 'Api.createReply(', 'Api.toggleReply', 'Api.deleteReply']) {
    assert.ok(src.includes(fn), 'bot.js harus memanggil ' + fn);
  }
});

test('riwayat balasan diambil dari source bot dan ai dalam satu permintaan (sources)', () => {
  const bot = read('js', 'pages', 'bot.js');
  assert.ok(/sources:\s*'bot,ai'/.test(bot), 'riwayat harus satu query untuk bot dan ai (sources=bot,ai)');
});

test('kartu statistik belum termuat tampil 0, bukan undefined', () => {
  const { botStatsGrid } = loadBot();
  const shown = textOf(botStatsGrid(undefined));
  assert.ok(!/undefined|NaN/.test(shown), shown);
  assert.match(textOf(botStatsGrid({ ai: 2, manual: 3 })), /\b5\b/, 'Total = AI + Manual');
});

test('riwayat AI dan manual digabung urut terbaru dulu', () => {
  const { mergeBotHistory } = loadBot();
  const rows = mergeBotHistory(
    [{ id: 1, created_at: '2026-10-30 09:00:00' }, { id: 3, created_at: '2026-10-30 11:00:00' }],
    [{ id: 2, created_at: '2026-10-30 10:00:00' }],
    2
  );
  assert.deepEqual(rows.map((r) => r.id), [3, 2]);
  assert.deepEqual(mergeBotHistory(undefined, null, 5), []);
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

// ---------------------------------------------------------------------------
// Peringatan kunci Gemini
//
// AI memakai kunci PEMILIK device, bukan kunci user yang sedang membuka
// halaman. Tanpa peringatan ini rule AI bisa dibuat, tampil aktif, lalu
// diam-diam tidak pernah menjawab.
// ---------------------------------------------------------------------------

test('peringatan muncul kalau ada rule AI aktif tapi pemilik device belum punya kunci', () => {
  const { aiKeyWarning } = loadBot();
  const aktif = [{ is_active: 1 }];
  assert.equal(aiKeyWarning(aktif, { owner_has_key: true, has_owner: true }), '');
  assert.equal(aiKeyWarning([{ is_active: 0 }], { owner_has_key: false, has_owner: true }), '',
    'rule AI nonaktif semua: tidak perlu peringatan');
  assert.equal(aiKeyWarning([], { owner_has_key: false }), '');
  assert.match(aiKeyWarning(aktif, { owner_has_key: false, has_owner: true, owner_is_me: true }),
    /kunci Gemini milikmu belum diisi/);
  assert.match(aiKeyWarning(aktif, { owner_has_key: false, has_owner: true, owner_is_me: false }),
    /pemilik device belum mengisi kunci Gemini/);
  assert.match(aiKeyWarning(aktif, { owner_has_key: false, has_owner: false }),
    /belum punya pemilik/);
  assert.equal(typeof aiKeyWarning(aktif, undefined), 'string', 'info belum termuat tidak boleh melempar');
});

test('status kunci diambil dari endpoint ai-rules, bukan dari user yang login', () => {
  const routes = read('routes', 'devices.php');
  const seg = routes.slice(routes.indexOf("/api/v1/devices/{id}/ai-rules'"));
  const getRoute = seg.slice(0, seg.indexOf('});'));
  assert.ok(/'owner_has_key'\s*=>/.test(getRoute), 'GET ai-rules harus mengirim owner_has_key');
  assert.ok(!/'api_key'|geminiKeyFor/.test(getRoute), 'nilai kunci tidak boleh ikut terkirim');
  const bot = read('js', 'pages', 'bot.js');
  assert.ok(/botAiWarn/.test(bot) && /aiKeyWarning\(/.test(bot));
});

// ---------------------------------------------------------------------------
// Pencarian rule di LIST RULE
// ---------------------------------------------------------------------------

test('cari rule: cocok di teks rule, tidak peduli huruf besar/kecil', () => {
  const { filterRuleRows } = loadBot();
  const rows = [
    { isAi: true, text: 'Kalau ditanya HARGA, jawab mulai 10rb' },
    { isAi: false, text: '"ongkir" -> Ongkir gratis' },
    { isAi: false, text: '"jam buka" -> Buka 08.00' },
  ];
  assert.equal(filterRuleRows(rows, 'harga').length, 1);
  assert.equal(filterRuleRows(rows, 'ONGKIR')[0].text, '"ongkir" -> Ongkir gratis');
  assert.equal(filterRuleRows(rows, '').length, 3, 'kosong = semua');
  assert.equal(filterRuleRows(rows, '   ').length, 3, 'spasi saja = semua');
  assert.equal(filterRuleRows(rows, 'tidak ada').length, 0);
});

test('cari rule: kata "ai" / "manual" menyaring kategori', () => {
  const { filterRuleRows } = loadBot();
  const rows = [{ isAi: true, text: 'x' }, { isAi: false, text: 'y' }, { isAi: false, text: 'z' }];
  assert.equal(filterRuleRows(rows, 'manual').length, 2);
  assert.equal(filterRuleRows(rows, 'ai').length, 1);
  assert.deepEqual(filterRuleRows(undefined, 'x'), []);
});

test('modal LIST RULE punya kotak cari', () => {
  const html = read('app.html');
  const m = html.match(/<div class="modal-overlay" id="modalRuleList">([\s\S]*?)<\/div>\s*<\/div>\s*<\/div>/);
  assert.ok(m && /id="ruleSearch"/.test(m[1]), '#ruleSearch harus di dalam #modalRuleList');
  assert.ok(/id="ruleListContent"/.test(m[1]), 'daftar tetap di #ruleListContent');
});

// ---------------------------------------------------------------------------
const BOT_SRC = read('js', 'pages', 'bot.js');
// Simpan kontak manual dari Riwayat balasan (kontak tidak disimpan otomatis).
// ---------------------------------------------------------------------------
test('Riwayat balasan punya tombol Simpan kontak yang memakai nomor pembalas', () => {
  const start = BOT_SRC.indexOf('function botHistoryTable');
  const fn = start >= 0 ? BOT_SRC.slice(start, BOT_SRC.indexOf('\n}\n', start)) : '';
  assert.match(fn, /'Simpan kontak'/, 'tombol Simpan kontak harus ada di baris Riwayat');
  assert.match(fn, /Api\.createContact\(/, 'tombol memanggil POST /contacts lewat Api');
  assert.match(fn, /m\.target_phone/, 'nomor yang disimpan adalah nomor pembalas');
});

test('Simpan kontak menangani kontak yang sudah ada (409) dan nomor kosong', () => {
  const start = BOT_SRC.indexOf('function botHistoryTable');
  const fn = start >= 0 ? BOT_SRC.slice(start, BOT_SRC.indexOf('\n}\n', start)) : '';
  assert.match(fn, /err.status === 409/, 'kontak yang sudah ada (409) tidak boleh dianggap error biasa');
  assert.match(fn, /disabled/, 'tombol nonaktif kalau nomor belum diketahui');
});
