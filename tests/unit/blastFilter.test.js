'use strict';

/**
 * Filter riwayat blast (Blast & Schedule).
 *
 * Filter dikirim ke server (q, state, from, to). Bulan dan tahun hanya
 * mengisi rentang tanggal, jadi server tetap satu-satunya yang menyaring.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const SRC = fs.readFileSync(path.join(PHP, 'js', 'pages', 'blast.js'), 'utf8');

function extract(name) {
  const start = SRC.indexOf('function ' + name + '(');
  assert.ok(start > -1, name + ' harus ada');
  const end = SRC.indexOf('\n}\n', start) + 3;
  return new Function(SRC.slice(start, end) + '\nreturn ' + name + ';')();
}

test('filter riwayat punya kontrol: cari, status, bulan, tahun, dari, sampai, reset', () => {
  for (const id of ['blastFilterQ', 'blastFilterState', 'blastFilterMonth',
    'blastFilterYear', 'blastFilterFrom', 'blastFilterTo', 'blastFilterReset']) {
    assert.ok(SRC.indexOf("'" + id + "'") > -1, id + ' harus ada di markup filter');
  }
});

test('filter dikirim ke server, bukan disaring di browser', () => {
  assert.match(SRC, /const f = readBlastFilters\(\);/, 'load() membaca filter dari form');
  assert.match(SRC, /Api\.blastCampaigns\(Object\.assign\(\{ limit: page\.limit, offset: page\.offset \}, f\)\)/,
    'filter ikut ke request daftar');
});

test('bulan + tahun jadi rentang tanggal yang benar (termasuk tahun kabisat)', () => {
  const range = extract('blastMonthYearRange');
  assert.deepEqual(range('4', '2026'), { from: '2026-04-01', to: '2026-04-30' });
  assert.deepEqual(range('2', '2024'), { from: '2024-02-01', to: '2024-02-29' });
  assert.deepEqual(range('2', '2026'), { from: '2026-02-01', to: '2026-02-28' });
  assert.deepEqual(range('12', '2026'), { from: '2026-12-01', to: '2026-12-31' });
});

test('hanya tahun: 1 Januari sampai 31 Desember', () => {
  const range = extract('blastMonthYearRange');
  assert.deepEqual(range('', '2026'), { from: '2026-01-01', to: '2026-12-31' });
});

test('tanpa tahun, bulan dipakai di tahun berjalan', () => {
  const range = extract('blastMonthYearRange');
  const y = String(new Date().getFullYear());
  assert.deepEqual(range('3', ''), { from: y + '-03-01', to: y + '-03-31' });
});

test('tanpa bulan dan tahun: tidak ada rentang', () => {
  const range = extract('blastMonthYearRange');
  assert.equal(range('', ''), null);
});

test('daftar kosong karena filter punya pesan sendiri, bukan "belum ada blast"', () => {
  assert.match(SRC, /Tidak ada blast yang cocok dengan filter/);
});

test('filter satu baris dengan tombol Refresh: ada di dalam card-head, sebelum Refresh', () => {
  const head = SRC.indexOf("class: 'card-head");
  assert.ok(head > -1, 'card-head harus ada');
  const block = SRC.slice(head, SRC.indexOf("id: 'blastList'", head));
  const filterAt = block.indexOf('blastFilterBar()');
  const refreshAt = block.indexOf("'Refresh'");
  assert.ok(filterAt > -1, 'filter harus di dalam card-head');
  assert.ok(refreshAt > filterAt, 'Refresh harus berada sesudah filter (kanan)');
});

test('filter memakai gaya field yang sama dengan halaman lain (picker tanggal)', () => {
  assert.match(SRC, /function blastDatePicker\(/, 'tanggal dibuat dengan picker bersama');
  assert.match(SRC, /return filterDatePicker\(/, 'blastDatePicker memakai filterDatePicker (helpers.js)');
});

test('bar filter tidak turun ke baris sendiri di bawah judul', () => {
  const css = fs.readFileSync(path.join(PHP, 'css', 'app.css'), 'utf8');
  assert.match(css, /\.blast-filters\s*\{[^}]*flex-wrap:\s*wrap/, '.blast-filters harus flex-wrap');
  assert.match(css, /\.card-head\.blast-head\s*\{[^}]*flex-wrap:\s*wrap/, 'card-head blast bisa turun baris di layar kecil');
});

test('pilihan tahun dimulai dari 2026 dan berurutan ke tahun-tahun berikutnya', () => {
  const years = extract('blastYearList');
  const list = years(2026);
  assert.equal(list[0], 2026, 'mulai dari 2026');
  assert.equal(list[1], 2027, 'berurutan');
  assert.equal(list[list.length - 1], 2036, 'sampai 10 tahun setelah tahun berjalan');
  for (let i = 1; i < list.length; i++) assert.equal(list[i], list[i - 1] + 1);
});

test('tahun berjalan jauh di depan: daftar tetap sampai 10 tahun setelahnya', () => {
  const list = extract('blastYearList')(2030);
  assert.equal(list[0], 2026);
  assert.equal(list[list.length - 1], 2040);
});
