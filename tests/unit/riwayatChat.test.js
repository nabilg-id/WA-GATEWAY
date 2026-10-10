/**
 * Test tampilan Percakapan di halaman Riwayat.
 *
 * Test STATIS (baca sumber), sama seperti jadwalPage.test.js. Yang dijaga:
 *   - route /api/v1/conversations ada dan memanggil repo yang benar; kalau
 *     hilang, tab Percakapan diam-diam kosong dan tidak ada error di layar
 *   - Api.conversations() memanggil path yang sama dengan route PHP
 *   - status pesan keluar punya label untuk SEMUA nilai enum di skema,
 *     supaya gelembung tidak pernah menampilkan status mentah tanpa terjemahan
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...parts) => fs.readFileSync(path.join(PHP, ...parts), 'utf8');
/** api.php + semua rute di php/routes/ (rute dipisah sejak refactor api.php). */
const readApi = () => read('api.php') + '\n' + fs.readdirSync(path.join(PHP, 'routes'))
  .map((f) => read('routes', f)).join('\n');

test('api.php mendaftarkan route /api/v1/conversations', () => {
  const api = readApi();
  assert.ok(/\$R->get\('\/api\/v1\/conversations'/.test(api),
    'api.php harus punya route GET /api/v1/conversations');
  assert.ok(/Repo::messages\(\)->conversations\(/.test(api),
    'route conversations harus memanggil MessageRepo::conversations()');
});

test('repository conversations mengelompokkan per chat_jid', () => {
  const repo = read('lib', 'repository.php');
  const start = repo.indexOf('public function conversations(');
  assert.ok(start !== -1, 'MessageRepo::conversations() harus ada');

  const body = repo.slice(start, repo.indexOf('public function stats(', start));
  assert.ok(/GROUP BY chat_jid/.test(body), 'harus GROUP BY chat_jid');
  assert.ok(/Db::limit\(/.test(body), 'LIMIT harus ada agar daftar tidak tumbuh tanpa batas');
});

test('Api.conversations() memanggil /conversations', () => {
  const api = read('js', 'core', 'api.js');
  assert.ok(/conversations\(params\)\s*\{\s*return Api\.get\('\/conversations'/.test(api),
    'Api.conversations harus GET /conversations');
});

test('riwayat.js punya toggle, daftar, dan thread percakapan', () => {
  const src = read('js', 'pages', 'riwayat.js');
  assert.ok(/function viewToggle\(\)/.test(src), 'viewToggle() harus ada');
  assert.ok(/PageRiwayat\.loadChats = function/.test(src), 'loadChats() harus ada');
  assert.ok(/PageRiwayat\.openChat = function/.test(src), 'openChat() harus ada');
  assert.ok(/chat_jid: jid/.test(src), 'isi chat harus diambil lewat filter chat_jid');
  assert.ok(/reverse\(\)/.test(src), 'pesan harus dibalik ke urutan waktu naik');
});

test('PageRiwayat.reload memanggil tampilan yang sedang aktif', () => {
  const src = read('js', 'pages', 'riwayat.js');
  const m = src.match(/PageRiwayat\.reload = function \(\) \{[\s\S]*?\n\};/);
  assert.ok(m, 'PageRiwayat.reload harus ada');
  assert.ok(/loadChats/.test(m[0]) && /PageRiwayat\.load\(t\)/.test(m[0]),
    'reload harus bercabang ke loadChats atau load sesuai view');
});

test('label status gelembung mencakup semua nilai enum messages.status', () => {
  const src = read('js', 'pages', 'riwayat.js');
  const m = src.match(/const CHAT_STATUS_LABEL = \{([\s\S]*?)\};/);
  assert.ok(m, 'CHAT_STATUS_LABEL harus ada');

  const schema = fs.readFileSync(path.join(PHP, 'install', 'schema.sql'), 'utf8');
  const tableAt = schema.indexOf('CREATE TABLE IF NOT EXISTS `messages`');
  assert.ok(tableAt !== -1, 'tabel messages harus ada di schema');
  const table = schema.slice(tableAt, schema.indexOf(';', tableAt));
  const enumM = table.match(/`status`\s+ENUM\(([^)]*)\)/);
  assert.ok(enumM, 'enum status di tabel messages harus terbaca');
  const statuses = enumM[1].match(/'([a-z]+)'/g).map(s => s.slice(1, -1));

  for (const s of statuses) {
    assert.ok(new RegExp('\\b' + s + '\\s*:').test(m[1]),
      'status "' + s + '" belum punya label di CHAT_STATUS_LABEL');
  }
});

test('daftar percakapan punya tab Grup dan Kontak yang bisa dipilih', () => {
  const src = read('js', 'pages', 'riwayat.js');
  assert.ok(/chatTab\('group', 'Grup'/.test(src), 'tab Grup harus ada');
  assert.ok(/chatTab\('contact', 'Kontak'/.test(src), 'tab Kontak harus ada');
  assert.ok(/isGroupTab \? groups : contacts/.test(src), 'isi daftar mengikuti tab yang dipilih');
  assert.ok(/c\.is_group/.test(src), 'pemisahan harus memakai is_group dari API');
});

test('nama chat memakai nama dari WhatsApp, bukan JID', () => {
  const src = read('js', 'pages', 'riwayat.js');
  const m = src.match(/function chatDisplayName\(c\) \{[\s\S]*?\n\}/);
  assert.ok(m, 'chatDisplayName harus ada');
  assert.ok(/c\.chat_name/.test(m[0]), 'nama utama harus chat_name dari contacts');
  assert.ok(!/return c\.chat_jid/.test(m[0]), 'tidak boleh fallback ke JID mentah');
});

test('pesan masuk di grup menampilkan nama pengirim', () => {
  const src = read('js', 'pages', 'riwayat.js');
  assert.ok(/!isOut && isGroup/.test(src), 'nama pengirim hanya untuk pesan masuk di grup');
  assert.ok(/chatBubble\(m, isGroup\)/.test(src), 'chatBubble harus menerima flag grup');
});

test('export bisa dibatasi ke satu chat atau satu tipe', () => {
  const src = read('js', 'pages', 'riwayat.js');
  // Nama fungsi berubah dari exportCsv ke exportXlsx saat format filenya
  // berubah. Yang dijaga tetap sama: cakupannya harus diterima.
  assert.ok(/function exportXlsx\(scope, label\)/.test(src),
    'exportXlsx harus menerima cakupan');
  assert.ok(/chat_jid: jid/.test(src), 'tombol export chat harus mengirim chat_jid');
  assert.ok(/chat_type: PageRiwayat\.chatType/.test(src), 'tombol export tab harus mengirim chat_type');

  const repo = read('lib', 'repository.php');
  assert.ok(/\$q\['chat_type'\]/.test(repo), 'list() harus membaca filter chat_type');
});

test('grup disimpan dengan JID grupnya dan nama dari groupMetadata', () => {
  const api = readApi();
  assert.ok(/chat_name/.test(api) && /\$chatJid/.test(api) && /@g\.us/.test(api),
    'event pesan harus menyimpan nama grup dengan kunci chat_jid');

  const handler = fs.readFileSync(path.join(__dirname, '..', '..', 'src', 'whatsapp', 'handler.js'), 'utf8');
  assert.ok(/groupMetadata\(jid\)/.test(handler), 'handler harus mengambil subject grup');
  assert.ok(/chat_name: chatName/.test(handler), 'handler harus mengirim chat_name');
});

test('nama grup dikirim sekali saat sambungan terbuka dan diterima api.php', () => {
  const sm = fs.readFileSync(path.join(__dirname, '..', '..', 'src', 'whatsapp', 'sessionManager.js'), 'utf8');
  assert.ok(/groupFetchAllParticipating\(\)/.test(sm), 'harus mengambil semua grup saat connect');
  assert.ok(/syncGroupNames\(deviceCode, sock\)/.test(sm), 'sinkron nama dipanggil dari connection open');

  const client = fs.readFileSync(path.join(__dirname, '..', '..', 'src', 'gateway', 'client.js'), 'utf8');
  assert.ok(/\/gateway\/events\/chats/.test(client), 'client harus POST ke /gateway/events/chats');

  const api = readApi();
  assert.ok(/\$R->post\('\/api\/v1\/gateway\/events\/chats'/.test(api), 'route penerima nama grup harus ada');
  assert.ok(/upsertGroupNames\(\$chats\)/.test(api), 'route harus memanggil upsertGroupNames');
});

test('nama percakapan personal jatuh ke pesan masuk, dan grup tidak memakai nama pengirim', () => {
  const repo = read('lib', 'repository.php');
  const start = repo.indexOf('public function conversations(');
  const body = repo.slice(start, repo.indexOf('public function stats(', start));
  assert.ok(/WHEN lm\.chat_jid LIKE '%@g\.us' THEN ct\.display_name/.test(body),
    'grup hanya boleh pakai nama dari contacts');
  assert.ok(/x\.direction = 'in'/.test(body), 'fallback nama personal harus dari pesan masuk');
});

test('saluran dan status broadcast disembunyikan dari daftar percakapan', () => {
  const repo = read('lib', 'repository.php');
  const start = repo.indexOf('public function conversations(');
  const body = repo.slice(start, repo.indexOf('public function stats(', start));
  assert.ok(/@newsletter/.test(body) && /@broadcast/.test(body),
    'conversations() harus mengecualikan @newsletter dan @broadcast');
});
