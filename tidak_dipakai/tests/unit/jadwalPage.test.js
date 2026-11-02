/**
 * Test integrasi halaman WA Schedule.
 *
 * Dua-duanya test STATIS (baca sumber file), bukan menjalankan DOM. Itu
 * disengaja: bug yang paling merusak di halaman ini bukan "tombolnya
 * salah warna", tapi
 *   - halaman tidak terdaftar di router -> menu "WA Schedule" diredirect
 *     ke Dashboard tanpa penjelasan
 *   - sheet.js tidak dimuat -> Sheet undefined -> seluruh halaman mati
 *     dengan "Sheet is not defined"
 *   - endpoint yang dipanggil tidak ada di api.php -> 404 setiap import
 *
 * Yang diuji: wiring. Logika parsing-nya ada di tests/unit/sheet.test.js.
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

// ---------------------------------------------------------------------------
// Halaman terdaftar & bisa dimuat
// ---------------------------------------------------------------------------

test('halaman WA Schedule terdaftar di router', () => {
  const app = read('js', 'app.js');
  assert.ok(/Router\.register\('\/jadwal',\s*PageJadwal\)/.test(app),
    'app.js harus mendaftarkan Route /jadwal -> PageJadwal');
});

test('file halaman jadwal.js ada dan mendefinisikan PageJadwal', () => {
  const src = read('js', 'pages', 'jadwal.js');
  assert.ok(/const PageJadwal = \{/.test(src), 'jadwal.js harus mendefinisikan PageJadwal');
  assert.ok(/title:/.test(src) && /render:/.test(src === '' ? '' : '') || /async render\(\)/.test(src),
    'PageJadwal harus punya title + render()');
});

test('jadwal.js lengkap dengan method yang dipakai router', () => {
  const src = read('js', 'pages', 'jadwal.js');

  // Router memanggil render() lalu mount(). Kalau mount() hilang, polling
  // tidak jalan dan angka di halaman tidak pernah berubah tanpa refresh.
  assert.ok(/mount:\s*function\s*\(\)/.test(src), 'PageJadwal harus punya mount()');
  assert.ok(/load:\s*function/.test(src), 'PageJadwal harus punya load()');
});

test('app.html memuat sheet.js sebelum halaman yang memakainya', () => {
  const html = read('app.html');

  const sheetAt = html.indexOf('js/core/sheet.js');
  const jadwalAt = html.indexOf('js/pages/jadwal.js');

  assert.ok(sheetAt !== -1, 'app.html harus memuat js/core/sheet.js');
  assert.ok(jadwalAt !== -1, 'app.html harus memuat js/pages/jadwal.js');
  assert.ok(sheetAt < jadwalAt,
    'sheet.js harus dimuat SEBELUM jadwal.js - urutan script menentukan mana yang terdefinisi');
});

test('menu WA Schedule digabung ke WA Blast & Schedule, route #/jadwal tetap ada', () => {
  // Menu dilepas, tapi halaman tetap bisa dibuka lewat URL: jadwal yang
  // sudah diimport dari halaman lama hanya bisa dibatalkan per batch di sana.
  const html = read('app.html');
  assert.ok(!/href="#\/jadwal"/.test(html), 'sidebar tidak lagi punya link ke #/jadwal');
  assert.ok(/Router\.register\('\/jadwal',\s*PageJadwal\)/.test(read('js', 'app.js')),
    'route /jadwal harus tetap terdaftar');
});

// ---------------------------------------------------------------------------
// Endpoint yang dipanggil harus benar-benar ada di api.php
// ---------------------------------------------------------------------------

test('endpoint yang dipakai jadwal.js terdaftar di api.php', () => {
  const js = read('js', 'pages', 'jadwal.js');
  const php = readApi();

  const used = [
    ['Api.scheduleStats()', '/api/v1/schedules/stats'],
    ['Api.schedules(', '/api/v1/schedules'],
    ['Api.previewScheduleImport(', '/api/v1/schedules/preview'],
    ['Api.importSchedules(', '/api/v1/schedules/import'],
    ['Api.cancelSchedule(', '/api/v1/schedules/'],
  ];

  for (const [fn, path] of used) {
    assert.ok(js.indexOf(fn) !== -1, 'jadwal.js memakai ' + fn);
    assert.ok(php.indexOf("'" + path) !== -1, 'api.php harus punya route ' + path);
  }
});

test('method Api untuk jadwal semuanya ada di core/api.js', () => {
  const api = read('js', 'core', 'api.js');
  const js = read('js', 'pages', 'jadwal.js');

  const calls = js.match(/Api\.(schedules|scheduleStats|cancelSchedule|previewScheduleImport|importSchedules)\b/g) || [];
  for (const call of calls) {
    const method = call.replace('Api.', '');

    // Dua bentuk penulisan sah di objek Api: shorthand method
    // (scheduleStats() {}) dan properti (scheduleStats: fn).
    const shorthand = new RegExp('\\b' + method + '\\s*\\(');
    const property = new RegExp('\\b' + method + '\\s*:');

    assert.ok(shorthand.test(api) || property.test(api),
      'core/api.js harus punya method ' + method + '()');
  }
});

test('preview dan import memakai endpoint yang BERBEDA', () => {
  // Kalau keduanya memanggil endpoint yang sama, preview akan ikut
  // menyimpan - satu klik "Periksa File" bisa menjadwalkan ratusan pesan.
  const api = read('js', 'core', 'api.js');

  const preview = api.match(/previewScheduleImport[^{]*\{\s*return\s*Api\.post\('([^']+)'/);
  const save = api.match(/importSchedules[^{]*\{\s*return\s*Api\.post\('([^']+)'/);

  assert.ok(preview, 'previewScheduleImport harus memanggil Api.post');
  assert.ok(save, 'importSchedules harus memanggil Api.post');
  assert.notEqual(preview[1], save[1],
    'preview dan import harus ke endpoint berbeda, dapat keduanya ' + preview[1]);
});

// ---------------------------------------------------------------------------
// Form: hal yang harus benar-benar ada supaya fitur bisa dipakai
// ---------------------------------------------------------------------------

test('form import punya input device, jarak, dan file', () => {
  const src = read('js', 'pages', 'jadwal.js');

  assert.ok(/id: 'schedDevice'/.test(src), 'harus ada input device');
  assert.ok(/id: 'schedGapMin'/.test(src), 'harus ada input jarak minimum');
  assert.ok(/id: 'schedGapMax'/.test(src), 'harus ada input jarak maksimum');
  assert.ok(/id: 'schedFile'/.test(src), 'harus ada input file');
  // .xlsx ada di depan daftar, tapi .csv/.tsv/.txt TIDAK boleh hilang.
  // Jalur itu masih dipakai: menyalin blok dari Excel menghasilkan
  // tab-separated, dan banyak operator masih punya file CSV lama.
  assert.ok(/accept: '\.xlsx/.test(src),
    'input file harus menerima .xlsx');
  assert.ok(/accept: '[^']*\.csv/.test(src),
    'jalur cadangan .csv harus tetap ada - paste dari Excel menghasilkan tab');
});

test('input jarak dibatasi supaya user tidak mengetik angka absurd', () => {
  const src = read('js', 'pages', 'jadwal.js');

  // min/max keduanya wajib: tanpa batas atas, "999999" akan menjadwalkan
  // pesan 11 hari kemudian dan user tidak sadar.
  const gapMin = src.match(/id: 'schedGapMin'[^}]*min: '(\d+)'[^}]*max: '(\d+)'/);
  assert.ok(gapMin, 'input jarak minimum harus punya min & max');

  const lo = parseInt(gapMin[1], 10);
  const hi = parseInt(gapMin[2], 10);
  assert.ok(lo >= 1, 'jarak minimum tidak boleh 0 (itu berarti tanpa jeda)');
  assert.ok(hi > lo, 'jarak maksimum harus lebih besar dari minimum');
});

test('tombol Simpan terkunci sampai preview berhasil', () => {
  const src = read('js', 'pages', 'jadwal.js');

  assert.ok(/lockSaveButton/.test(src), 'harus ada mekanisme kunci tombol simpan');
  assert.ok(/if \(!PageJadwal\.draft\)/.test(src),
    'saveImport() harus menolak jalan tanpa draft hasil preview');
});

test('isi file yang dipilih masuk ke textarea, bukan langsung dikirim', () => {
  // Dua alasan: user bisa MEMERIKSA isinya sebelum preview, dan tetap ada
  // satu jalur kode untuk file maupun tempel.
  const src = read('js', 'pages', 'jadwal.js');
  assert.ok(/readPickedFile/.test(src), 'harus ada handler file yang dipilih');
  assert.ok(/schedPaste'\)\.value = text/.test(src),
    'isi file harus masuk ke textarea schedPaste');
});

test('laporan preview menampilkan NOMOR BARIS untuk setiap baris yang ditolak', () => {
  // Tanpa nomor baris, user tidak akan pernah menemukan baris yang salah
  // di file Excel-nya.
  const src = read('js', 'pages', 'jadwal.js');

  assert.ok(/x\.row/.test(src), 'preview harus menampilkan field row');
  assert.ok(/Baris yang ditolak/.test(src), 'preview harus memberi tahu baris mana yang ditolak');
});

// ---------------------------------------------------------------------------
// Integritas dengan sisi server
// ---------------------------------------------------------------------------

test('payload import memakai nama field yang api.php Terima', () => {
  const js = read('js', 'pages', 'jadwal.js');
  const php = readApi();

  // Field yang dikirim form import.
  assert.ok(/device_code: device/.test(js), 'payload harus mengirim device_code');
  assert.ok(/rows: parsed\.rows/.test(js), 'payload harus mengirim rows');
  assert.ok(/delay_min_sec:/.test(js) && /delay_max_sec:/.test(js),
    'payload harus mengirim delay_min_sec & delay_max_sec');

  // api.php harus menerima semuanya di whitelist-nya.
  const importBlock = php.slice(php.indexOf("'/api/v1/schedules/import'"),
    php.indexOf("'/api/v1/schedules/batch/"));
  for (const field of ['device_code', 'rows', 'delay_min_sec', 'delay_max_sec']) {
    assert.ok(importBlock.indexOf("'" + field + "'") !== -1,
      'whitelist import harus mengizinkan ' + field);
  }
});

test('status "pending" di jadwal ditampilkan sebagai "Terjadwal"', () => {
  // Label "Menunggu" sama dengan status antrean, jadi user bisa salah
  // mengira pesannya sudah ditunda padahal belum waktunya dikirim.
  const ui = read('js', 'core', 'ui.js');
  const jadwal = read('js', 'pages', 'jadwal.js');

  assert.ok(/waiting:/.test(ui), 'ui.js harus punya status waiting');
  assert.ok(/label: 'Terjadwal'/.test(ui), 'status waiting harus berlabel Terjadwal');
  assert.ok(/statusBadge\(item\.status === 'pending' \? 'waiting'/.test(jadwal),
    'jadwal.js harus memetakan pending -> waiting');
});

test('jadwal.js tidak pernah menampilkan undefined di kolom yang bisa kosong', () => {
  const src = read('js', 'pages', 'jadwal.js');

  // Pola yang pernah merusak halaman lain: item.status === 'pending'
  // dan item.text di-string-kan langsung tanpa penjaga.
  assert.ok(/item\.text \|\| '\(kosong\)'/.test(src), 'teks kosong harus punya label pengganti');
  assert.ok(/Sheet\.prettyPhone\(item\.target_phone\)/.test(src),
    'nomor harus diformat lewat prettyPhone yang aman');
});
