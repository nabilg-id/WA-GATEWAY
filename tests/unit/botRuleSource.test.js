'use strict';

/**
 * LIST RULE Bot Auto Reply: rule dari semua device, dengan sumber device dan status.
 *
 * Rule dari device yang sudah dihapus tetap tampil. Setiap baris menyebut nama
 * device, kodenya, dan statusnya (Online / Offline / Dihapus).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const API = read('js', 'core', 'api.js');
const BOT = read('js', 'pages', 'bot.js');

test('api: botRules memanggil /bot/rules dengan limit dan offset', () => {
  assert.match(API, /botRules\(params\)\s*\{\s*return Api\.get\('\/bot\/rules' \+ qs\(params\)\)/);
});

test('LIST RULE memuat daftar lintas device saat modal dibuka', () => {
  assert.match(BOT, /PageBot\.openRuleList = function[\s\S]*?PageBot\.loadRules\(\)/);
  assert.match(BOT, /PageBot\.loadRules = function[\s\S]*?Api\.botRules\(PageBot\.rulePaging\)/);
});

test('daftar tetap punya cara lama kalau data lintas device gagal dimuat', () => {
  assert.match(BOT, /Array\.isArray\(PageBot\.rules\)/, 'cek daftar baru dulu');
  assert.match(BOT, /PageBot\.ai\.map\(/, 'cara lama tetap ada');
});

test('kolom Sumber device ada di header dan di setiap baris', () => {
  assert.match(BOT, /text: 'Sumber device'/);
  assert.match(BOT, /'data-label': 'Sumber device'/);
  assert.match(BOT, /sourceCell\(r\)/);
});

test('status sumber: online, offline, dan dihapus dengan label yang jelas', () => {
  assert.match(BOT, /online: \['Online', 'badge-ok'\]/);
  assert.match(BOT, /offline: \['Offline', 'badge-muted'\]/);
  assert.match(BOT, /deleted: \['Dihapus', 'badge-danger'\]/);
});

test('tombol Aktifkan/Nonaktifkan/Hapus langsung memuat ulang daftar di dalam modal', () => {
  const row = BOT.slice(BOT.indexOf('function ruleListRow('), BOT.indexOf('function ruleListRow(') + 1500);
  assert.match(row, /toggle\(r\.id\)\.then\(function \(\) \{[^}]*PageBot\.loadRules\(\)/,
    'setelah toggle, daftar rule dimuat ulang (bukan hanya halaman)');
  assert.match(row, /remove\(r\.id\)\.then\(function \(\) \{[^}]*PageBot\.loadRules\(\)/,
    'setelah hapus, daftar rule dimuat ulang');
});

test('modal LIST RULE auto-refresh selama terbuka, dan berhenti saat ditutup', () => {
  assert.match(BOT, /PageBot\.openRuleList = function[\s\S]*?startPolling\(/,
    'polling dimulai saat modal dibuka');
  assert.match(BOT, /getElementById\(['"]modalRuleList['"]\)|\$id\('modalRuleList'\)/,
    'polling memeriksa apakah modal masih terbuka');
  assert.match(BOT, /\.classList\.contains\('open'\)/);
});

test('riwayat balasan: kolom Nomor menampilkan nomor pembalas saja, bukan nama kontak', () => {
  const fn = BOT.slice(BOT.indexOf('function botHistoryTable('), BOT.indexOf('function botHistoryTable(') + 1200);
  assert.match(fn, /text: m\.target_phone \|\| '-'/, 'nomor dari target_phone');
  assert.doesNotMatch(fn, /m\.chat_name/, 'nama kontak tidak lagi menggantikan nomor');
});

test('riwayat balasan: tombol Detail dan Hapus per baris, hapus permanen lewat API', () => {
  assert.match(API, /deleteBotReply\(id\)\s*\{\s*return Api\.post\('\/bot\/history\/'/);
  assert.match(BOT, /\}, 'Detail'\)/);
  assert.match(BOT, /function openBotDetail\(m\)/);
  assert.match(BOT, /Api\.deleteBotReply\(m\.id\)/);
  assert.match(BOT, /Modal\.close\('modalBotDetail'\)/, 'modal detail ditutup setelah hapus');
});

test('modal detail balasan ada di app.html dan terhubung ke bot.js', () => {
  const html = read('app.html');
  assert.match(html, /id="modalBotDetail"/);
  assert.match(html, /id="botDetailBody"/);
  assert.match(html, /id="botDetailDelete"/);
  assert.match(BOT, /\$id\('botDetailBody'\)/);
});

test('pencarian LIST RULE dikirim ke server, bukan hanya disaring di browser', () => {
  // Disaring di browser, rule di halaman lain tidak ikut tercari. Pencarian
  // dan total harus lewat parameter q ke /bot/rules.
  assert.match(BOT, /rulePaging:\s*\{[^}]*\bq:\s*''/, 'rulePaging harus punya q');
  assert.match(BOT, /PageBot\.rulePaging\.q\s*=/, 'kotak cari harus mengisi rulePaging.q');
  assert.match(BOT, /PageBot\.rulePaging\.offset\s*=\s*0[\s\S]*?PageBot\.loadRules/,
    'ganti kata cari harus kembali ke halaman pertama');
});

// Pemeriksaan di bawah membatasi ke isi fungsi tertentu. Test di atas hanya
// mencari teks di seluruh file, sehingga perubahan di fungsi lain lolos.
function fnBlock(src, startMarker) {
  const start = src.indexOf(startMarker);
  assert.ok(start > -1, startMarker + ' tidak ditemukan');
  const end = src.indexOf('\n};', start);
  assert.ok(end > -1, 'penutup ' + startMarker + ' tidak ditemukan');
  return src.slice(start, end + 3);
}

test('onRuleSearch: q dari kotak cari, kembali ke halaman 1, lalu ambil ulang', () => {
  const fn = fnBlock(BOT, 'PageBot.onRuleSearch = function');
  assert.match(fn, /PageBot\.rulePaging\.q\s*=\s*search\b/, 'q harus dari nilai kotak cari');
  assert.match(fn, /PageBot\.rulePaging\.offset\s*=\s*0;\s*PageBot\.loadRules\(\);/,
    'offset harus di-reset ke 0 sebelum loadRules');
  assert.match(fn, /\}, 300\);/, 'ditunda 300 ms, tidak per ketukan');
});

test('openRuleList memasang onRuleSearch, bukan renderRuleList langsung', () => {
  const fn = fnBlock(BOT, 'PageBot.openRuleList = function');
  assert.match(fn, /search\.oninput = PageBot\.onRuleSearch;/);
  assert.doesNotMatch(fn, /search\.oninput = renderRuleList/);
});

test('renderRuleList memakai hasil server apa adanya saat daftar dari server ada', () => {
  assert.match(BOT, /const shown = Array\.isArray\(PageBot\.rules\) \? rows : filterRuleRows\(rows, q\);/,
    'kalau daftar dari server ikut disaring lagi di browser, rule di halaman lain tetap hilang');
});

// ---------------------------------------------------------------------------
// Tombol Detail di LIST RULE (manual dan AI)
// ---------------------------------------------------------------------------
test('tiap baris LIST RULE punya tombol Detail yang membuka detail rule', () => {
  const row = BOT.slice(BOT.indexOf('function ruleListRow(r)'), BOT.indexOf('\n}\n', BOT.indexOf('function ruleListRow(r)')));
  assert.match(row, /'Detail'/, 'tombol Detail harus ada di baris');
  assert.match(row, /openRuleDetail\(r\)/, 'Detail memanggil openRuleDetail');
});

test('modal detail rule ada di app.html', () => {
  const html = read('app.html');
  assert.match(html, /id="modalRuleDetail"/);
  assert.match(html, /id="ruleDetailBody"/);
});

test('detail menampilkan isi, status, tanggal dibuat, dan tanggal diperbarui', () => {
  const fn = BOT.slice(BOT.indexOf('function openRuleDetail(r)'), BOT.indexOf('\n}\n', BOT.indexOf('function openRuleDetail(r)')));
  assert.match(fn, /Status/);
  assert.match(fn, /Dibuat/);
  assert.match(fn, /Diperbarui/);
  assert.match(fn, /Isi/);
  assert.match(fn, /Device/);
});

test('detail membaca created_at dan kosong-aman kalau data belum termuat', () => {
  const fn = BOT.slice(BOT.indexOf('function openRuleDetail(r)'), BOT.indexOf('\n}\n', BOT.indexOf('function openRuleDetail(r)')));
  assert.match(fn, /created_at/);
  assert.match(fn, /'-'/, 'tanggal yang kosong tampil "-", bukan undefined');
});
