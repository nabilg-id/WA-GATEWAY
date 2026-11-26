'use strict';

/**
 * Test: halaman WA Sender hanya untuk pesan manual.
 *
 * Kartu Terkirim / Gagal / Total dan Riwayat Pesan harus dibatasi ke
 * source=manual. /send-message hanya memasukkan pesan ke message_queue, dan
 * pesan yang gagal tidak pernah sampai ke tabel messages - jadi angka Gagal
 * dari /messages akan selalu 0. Sumbernya harus /queue dan /queue/stats.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const JS_DIR = path.join(__dirname, '..', '..', 'php', 'js');
const read = (...p) => fs.readFileSync(path.join(JS_DIR, ...p), 'utf8');
const SRC = read('pages', 'kirim.js');

function load() {
  const src = [read('core', 'helpers.js'), read('core', 'ui.js'), SRC].join('\n;\n');
  const stubEl = (tag, attrs, kids) => ({
    tag, attrs: attrs || {}, kids: Array.isArray(kids) ? kids : kids ? [kids] : [],
  });
  return new Function('__el', 'var document = {};\n' + src
    + '\nel = __el; icon = function () { return null; };'
    + '\nreturn { sendStatsGrid, sendHistoryRow };')(stubEl);
}

const { sendStatsGrid, sendHistoryRow } = load();

function textOf(node) {
  if (!node || typeof node !== 'object') return node == null ? '' : String(node);
  return [node.attrs.text || ''].concat(node.kids.map(textOf)).join(' ');
}

test('tiga kartu: Pesan Terkirim, Pesan Gagal, Total Pesan', () => {
  const grid = sendStatsGrid({ sent: 7, failed: 2, total: 12 });
  assert.equal(grid.kids.length, 3);
  const [ok, fail, total] = grid.kids.map(textOf);
  assert.match(ok, /Pesan Terkirim/);  assert.match(ok, /\b7\b/);
  assert.match(fail, /Pesan Gagal/);   assert.match(fail, /\b2\b/);
  assert.match(total, /Total Pesan/);  assert.match(total, /\b12\b/);
});

test('statistik belum termuat tampil 0, bukan undefined', () => {
  const shown = textOf(sendStatsGrid(undefined));
  assert.ok(!/undefined|NaN/.test(shown), shown);
});

test('kartu dan riwayat diambil dari antrean dengan source=manual', () => {
  assert.ok(/Api\.queueStats\(\{\s*source:\s*'manual'\s*\}\)/.test(SRC),
    'kartu harus memakai Api.queueStats({ source: \'manual\' })');
  assert.ok(/Api\.queue\(senderHistoryQuery\(\)\)/.test(SRC),
    'riwayat harus memakai senderHistoryQuery() (source manual + pencarian + tanggal)');
  assert.ok(/function senderHistoryQuery\(\)[\s\S]{0,200}source:\s*'manual'/.test(SRC),
    'senderHistoryQuery() harus tetap membatasi ke source manual');
  assert.ok(/queueStats\(params\)\s*\{\s*return Api\.get\('\/queue\/stats' \+ qs\(params\)\)/
    .test(read('core', 'api.js')), 'Api.queueStats harus meneruskan parameter');
});

test('polling memperbarui kartu dan riwayat sekaligus', () => {
  assert.ok(/startPolling\(loadSenderPanels, 8000\)/.test(SRC),
    'polling 8 detik harus memanggil loadSenderPanels');
  const start = SRC.indexOf('function loadSenderPanels(');
  const body = SRC.slice(start, SRC.indexOf('\n}\n', start));
  assert.ok(/sendStatsGrid\(/.test(body), 'loadSenderPanels harus menggambar ulang kartu');
  assert.ok(/sendHistoryTable\(/.test(body), 'loadSenderPanels harus menggambar ulang riwayat');
  assert.ok(!/Toast/.test(body), 'polling tidak boleh memunculkan toast tiap 8 detik saat offline');
});

test('baris riwayat punya data-label di setiap kolom dan menampilkan error', () => {
  const row = sendHistoryRow({
    created_at: '2026-10-30 10:00:00', device_code: 'hp1', target_phone: '6281200000000',
    text: 'halo', status: 'failed', error: 'Nomor tidak terdaftar di WhatsApp',
  });
  assert.ok(row.kids.length >= 5);
  for (const td of row.kids) {
    assert.ok(td.attrs['data-label'], 'ada td tanpa data-label');
  }
  assert.match(textOf(row), /Nomor tidak terdaftar/);
});

test('tombol Buat Pesan membuka modal kirim, riwayat dan kartu tetap ada', () => {
  assert.ok(SRC.includes("'Buat Pesan'"));
  assert.ok(SRC.includes("'Riwayat Pesan'"));
  assert.ok(/Modal\.open\(['"]modalSendMessage['"]/.test(SRC), 'tombol Buat Pesan harus buka modal');
  assert.ok(!/sendFormCard|toggleSendForm/.test(SRC),
    'form sudah dipindah ke modal, tidak ada card hidden di page');
});

test('queueStatBoxes tetap ada karena dipakai halaman Antrean', () => {
  assert.ok(/^function queueStatBoxes\(/m.test(SRC));
});

test('modal Buat Pesan tanpa kotak peringatan anti-ban', () => {
  // Batasnya tetap berlaku di Node.js; hanya kotaknya yang disembunyikan.
  // Api.settings() ikut dibuang karena satu-satunya pemakainya kotak itu.
  assert.ok(!/Batas anti-ban/.test(SRC), 'kotak peringatan anti-ban masih ada');
  assert.ok(!/Api\.settings\(/.test(SRC), 'settings tidak dipakai lagi, jangan dimuat');
});

test('tombol Kirim di modal Buat Pesan ditampilkan dan terhubung ke doSend', () => {
  // #mSmSubmit di app.html mulai dengan style="display:none" dan TIDAK
  // pernah dipasangi onclick di mana pun - operator tidak punya tombol
  // kirim yang terlihat, satu-satunya jalan adalah menekan Enter di kolom
  // Nomor Tujuan (textarea pesan tidak memicu submit form dengan Enter).
  const appHtml = fs.readFileSync(path.join(JS_DIR, '..', 'app.html'), 'utf8');
  assert.ok(/id="mSmSubmit"/.test(appHtml), 'tombol #mSmSubmit harus ada di app.html');

  assert.ok(/\$id\('mSmSubmit'\)/.test(SRC), 'kirim.js harus mengambil referensi #mSmSubmit');
  assert.ok(/\.onclick\s*=\s*doSend/.test(SRC) || /\.addEventListener\('click',\s*doSend/.test(SRC),
    'tombol #mSmSubmit harus memanggil doSend() saat diklik');
  assert.ok(/\.style\.display\s*=\s*('|")('|")/.test(SRC),
    'tombol harus ditampilkan kembali (style.display dikosongkan) saat modal dibuka');
});

test('tombol Kirim langsung menutup modal setelah validasi lolos', () => {
  const fn = SRC.slice(SRC.indexOf('function doSend('));
  const body = fn.slice(0, fn.indexOf('\n}\n') + 3);
  const close = body.indexOf("Modal.close('modalSendMessage')");
  const send = body.indexOf('Api.sendMessage(');
  assert.ok(close > -1, 'doSend harus menutup modalSendMessage');
  assert.ok(close < send, 'modal ditutup SEBELUM request dikirim, bukan menunggu hasilnya');
  const warnAt = body.indexOf('Toast.warn');
  assert.ok(warnAt > -1 && warnAt < close, 'validasi tetap di atas: input kosong tidak menutup modal');
});

test('kalau kirim gagal, modal dibuka lagi dengan isi yang sudah diketik', () => {
  const fn = SRC.slice(SRC.indexOf('function doSend('));
  const body = fn.slice(0, fn.indexOf('\n}\n') + 3);
  assert.ok(/Modal\.open\('modalSendMessage'\)/.test(body.slice(body.indexOf('.catch('))),
    'di jalur error modal harus dibuka lagi');
  assert.ok(/sendText/.test(body.slice(body.indexOf('.catch('))), 'isi pesan dikembalikan');
});
