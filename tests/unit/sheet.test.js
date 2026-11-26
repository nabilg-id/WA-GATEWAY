/**
 * Test Sheet - parser import WA SCHEDULE di sisi browser.
 *
 * Kenapa parser ini diuji terpisah: preview yang user lihat HANYA
 *umbahan dari modul ini, sedangkan yang disimpan api.php. Kalau parser ini
 * salah baca file (header tidak ketemu, koma di dalam pesan memecah kolom),
 * user melihat "0 baris valid" lalu menganggap file itu sebenarnya benar.
 *
 * Ini bukan modul (script browser), jadi dimuat di dalam Function()
 * seperti test frontend yang sudah ada.
 *
 * Test terakhir membandingkan HEADER_ALIASES di sini dengan
 * Schedule::HEADER_ALIASES di php/lib/schedule.php. Itu bukan formalitas:
 * preview dan penyimpanan HARUS memakai kamus kolom yang sama, kalau tidak
 * baris yang hijau di preview akan ditolak saat disimpan.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP_DIR = path.join(__dirname, '..', '..', 'php', 'js');

const src = fs.readFileSync(path.join(PHP_DIR, 'core', 'sheet.js'), 'utf8');
const SHEET = path.join(PHP_DIR, 'core', 'sheet.js');
// eslint-disable-next-line no-new-func
const Sheet = new Function(src + '\nreturn Sheet;')();

// ---------------------------------------------------------------------------
// detectDelimiter
// ---------------------------------------------------------------------------

test('detectDelimiter mengenali koma', () => {
  assert.equal(Sheet.detectDelimiter('nomor,pesan\n0812,halo'), ',');
});

test('detectDelimiter mengenali tab (hasil copy-paste Excel)', () => {
  assert.equal(Sheet.detectDelimiter('nomor\tpesan\n0812\thalo'), '\t');
});

test('detectDelimiter mengenali semicolon (locale Excel Eropa)', () => {
  assert.equal(Sheet.detectDelimiter('nomor;pesan\n0812;halo'), ';');
});

test('detectDelimiter jatuh ke koma untuk file satu kolom', () => {
  assert.equal(Sheet.detectDelimiter('081234567890'), ',');
});

test('detectDelimiter tidak gagal untuk input kosong', () => {
  assert.equal(Sheet.detectDelimiter(''), ',');
  assert.equal(Sheet.detectDelimiter(null), ',');
  assert.equal(Sheet.detectDelimiter(undefined), ',');
});

// ---------------------------------------------------------------------------
// parse
// ---------------------------------------------------------------------------

test('parse membaca baris & kolom', () => {
  const rows = Sheet.parse('nomor,pesan\n0812,halo');
  assert.equal(rows.length, 2);
  assert.equal(rows[0][0], 'nomor');
  assert.equal(rows[1][1], 'halo');
});

test('parse menjaga koma di dalam quoted field', () => {
  // Ini yang paling sering merusak import: pesan Berpromosi, gratis ongkir
  // jadi tiga kolom kalau dipisah_split(',') biasa.
  const rows = Sheet.parse('nomor,pesan\n0812,"Halo, dunia"');
  assert.equal(rows[1][1], 'Halo, dunia');
});

test('parse menjaga baris baru di dalam quoted field', () => {
  const rows = Sheet.parse('nomor,pesan\n0812,"Halo\ndunia"');
  assert.equal(rows.length, 2, 'quoted newline tidak boleh menambah baris');
  assert.equal(rows[1][1], 'Halo\ndunia');
});

test('parse mengubah quote ganda di dalam field jadi satu karakter', () => {
  const rows = Sheet.parse('a,b\n"dia bilang ""halo""",x');
  assert.equal(rows[1][0], 'dia bilang "halo"');
});

test('parse menangani CRLF dari file Excel Windows', () => {
  const rows = Sheet.parse('nomor,pesan\r\n0812,halo\r\n0813,hai');
  assert.equal(rows.length, 3);
  assert.equal(rows[1][1], 'halo', 'CR tidak boleh menempel di field');
});

test('parse membuang BOM Excel Windows', () => {
  // Tanpa ini header pertama jadi "﻿nomor" dan kolom TIDAK ketemu -
  // file yang isinya benar akan dilaporkan "kolom wajib tidak ditemukan".
  const rows = Sheet.parse('﻿nomor,pesan\n0812,halo');
  assert.equal(rows[0][0], 'nomor');
});

test('parse mengabaikan baris kosong', () => {
  const rows = Sheet.parse('nomor,pesan\n0812,halo\n\n\n0813,hai\n');
  assert.equal(rows.length, 3);
});

test('parse tidak gagal untuk baris dengan jumlah kolom berbeda', () => {
  const rows = Sheet.parse('nomor,pesan,jam\n0812,halo');
  assert.equal(rows.length, 2);
  assert.equal(rows[1][2], '', 'kolom kurang diisi string kosong');
});

test('parse tidak gagal untuk input kosong / bukan string', () => {
  assert.deepEqual(Sheet.parse(''), []);
  assert.deepEqual(Sheet.parse(null), []);
  assert.deepEqual(Sheet.parse(undefined), []);

  // Angka diparse sebagai teksnya: satu kolom berisi "123". Yang penting
  // tidak melempar - output seperti ini tidak akan dipakai sebagai file
  // import (toRows akan menolak kolomnya), tapi parse() tidak boleh crash
  // hanya karena pemanggil mengirim angka.
  assert.doesNotThrow(() => Sheet.parse(123));
});

test('parse tab tidak memecah pesan yang berisi koma', () => {
  const rows = Sheet.parse('nomor\tpesan\n0812\tHalo, dunia', '\t');
  assert.equal(rows[1][1], 'Halo, dunia');
});

// ---------------------------------------------------------------------------
// normalizeHeader & mapHeader
// ---------------------------------------------------------------------------

test('normalizeHeader merapikan spasi, case, dan karakter dekoratif', () => {
  assert.equal(Sheet.normalizeHeader('  No HP '), 'no hp');
  assert.equal(Sheet.normalizeHeader('ISI PESAN'), 'isi pesan');
  assert.equal(Sheet.normalizeHeader('scheduled_at'), 'scheduled at');
  assert.equal(Sheet.normalizeHeader('No. HP *'), 'no hp');
  assert.equal(Sheet.normalizeHeader(null), '');
});

test('mapHeader memetakan kolom Indonesia', () => {
  const m = Sheet.mapHeader(['nomor', 'pesan', 'tanggal', 'jam']);
  assert.equal(m.phone, 0);
  assert.equal(m.message, 1);
  assert.equal(m.date, 2);
  assert.equal(m.time, 3);
});

test('mapHeader memetakan alias Inggris', () => {
  const m = Sheet.mapHeader(['no', 'message', 'date', 'time']);
  assert.equal(m.phone, 0);
  assert.equal(m.message, 1);
  assert.equal(m.date, 2);
  assert.equal(m.time, 3);
});

test('mapHeader menerima kolom "kapan" sebagai tanggal', () => {
  const m = Sheet.mapHeader(['nomor', 'pesan', 'kapan']);
  assert.equal(m.date, 2);
  assert.equal(m.time, null);
});

test('mapHeader mengabaikan kolom yang tidak dikenal', () => {
  const m = Sheet.mapHeader(['nomor', 'pesan', 'kota', 'operator']);
  assert.equal(m.phone, 0);
  assert.equal(m.date, null);
  assert.equal(m.time, null);
});

test('mapHeader tidak gagal untuk header kosong', () => {
  const m = Sheet.mapHeader([]);
  assert.equal(m.phone, null);
  assert.equal(m.message, null);
});

// ---------------------------------------------------------------------------
// toRows - file -> payload untuk server
// ---------------------------------------------------------------------------

test('toRows mengubah file CSV menjadi baris kanonik untuk server', () => {
  const res = Sheet.toRows('nomor,pesan,tanggal,jam\n081234567890,Halo,09/10/2026,14:30');

  assert.equal(res.error, '');
  assert.equal(res.rows.length, 1);
  assert.equal(res.rows[0].to, '6281234567890', 'nomor harus ternormalisasi');
  assert.equal(res.rows[0].text, 'Halo');
  assert.equal(res.rows[0].scheduled_at, '09/10/2026');
  assert.equal(res.rows[0].time, '14:30');
});

test('toRows memakai kunci kanonik sehingga nama kolom file tidak berpengaruh', () => {
  // Dua file dengan header berbeda harus berakhir di payload yang sama,
  // supaya server tidak perlu tahu myriad nama kolom dari tiap user.
  const a = Sheet.toRows('nomor,pesan,tanggal\n0812,A,09/10/2026');
  const b = Sheet.toRows('No HP,Message,Date\n0812,A,09/10/2026');
  const c = Sheet.toRows('to,text,scheduled_at\n0812,A,09/10/2026');

  assert.deepEqual(a.rows, b.rows, 'header Indonesia vs Inggris harus sama');
  assert.deepEqual(a.rows, c.rows, 'header taksonom vs kanonik harus sama');
});

test('toRows membuang kolom yang tidak dikenal agar payload tetap kecil', () => {
  const res = Sheet.toRows('nomor,pesan,tanggal,kota,catatan\n0812,Halo,09/10/2026,Bandung,abc');

  assert.equal(res.error, '');
  assert.deepEqual(Object.keys(res.rows[0]).sort(), ['scheduled_at', 'text', 'time', 'to'],
    'hanya kolom kanonik yang dikirim');
});

test('toRows melewati baris kosong tanpa mengubah nomor baris lain', () => {
  const res = Sheet.toRows('nomor,pesan,tanggal\n0812,A,09/10/2026\n\n0813,B,09/10/2026');

  assert.equal(res.rows.length, 2);
  assert.equal(res.rows[1].text, 'B');
});

test('toRows menandai nomor tidak valid sebagai kosong, bukan "undefined"', () => {
  // Dikirim sebagai string kosong supaya sisi server yang memutuskan
  // (dan menempelkan nomor baris file aslinya di pesan error).
  const res = Sheet.toRows('nomor,pesan,tanggal\nbukan-nomor,A,09/10/2026');

  assert.equal(res.rows.length, 1);
  assert.equal(res.rows[0].to, '');
});

test('toRows memberi pesan jelas saat kolom wajib tidak ada', () => {
  // User harus tahu KOLOM mana yang kurang - "import gagal" saja tidak
  // membantu dia memperbaiki file-nya.
  const res = Sheet.toRows('kota,catatan\nBandung,halo');

  assert.equal(res.rows.length, 0);
  assert.ok(res.error.length > 0);
  assert.ok(res.error.indexOf('nomor') !== -1, 'pesan menyebut kolom nomor: ' + res.error);
});

test('toRows memberi pesan jelas untuk file kosong', () => {
  const res = Sheet.toRows('');
  assert.equal(res.rows.length, 0);
  assert.ok(res.error.length > 0);
});

test('toRows memberi pesan jelas untuk file tanpa baris data', () => {
  const res = Sheet.toRows('nomor,pesan,tanggal\n');
  assert.equal(res.rows.length, 0);
  assert.ok(res.error.length > 0);
});

// Template jadwal DIHAPUS dari modul ini.
//
// Dulu template dibuat di browser sebagai string CSV. Sekarang formatnya
// .xlsx asli, yang tidak bisa ditulis tanpa library ZIP/XML di browser -
// jadi template dibuat server dan diunduh lewat Api.scheduleTemplate().
//
// Dua test yang menjaga template bisa diimpor ulang TIDAK dihapus, tapi
// pindah ke sisi PHP: test_schedule.php memverifikasi Schedule::templateRows()
// lewat Schedule::itemsFromXlsx(). Menjaminkan format template bukan
// tanggung jawab parser CSV.

test('template jadwal tidak lagi dibuat di browser', () => {
  assert.equal(typeof Sheet.template, 'undefined',
    'Sheet.template() harus dihapus - template sekarang dari server');
  assert.equal(typeof Sheet.templateSimple, 'undefined',
    'Sheet.templateSimple() harus dihapus - template sekarang dari server');
});

test('parser ini tidak boleh punya sisa template yang tidak terpakai', () => {
  // Kalau ada sisa, berarti ada pemanggil yang masih mengira template
  // dibuat di browser dan akan gagal saat tombol ditekan.
  const src = fs.readFileSync(SHEET, 'utf8');
  const sisa = src.match(/^\s*template\w*:\s*function/gm);
  assert.equal(sisa, null,
    'masih ada fungsi template di sheet.js: ' + JSON.stringify(sisa));
});

// ---------------------------------------------------------------------------
// normalizePhoneCell
// ---------------------------------------------------------------------------

test('normalizePhoneCell menerima format Indonesia yang berbeda', () => {
  const expected = '6281234567890';
  const inputs = ['081234567890', '+62 812-3456-7890', '6281234567890', '81234567890'];
  for (const input of inputs) {
    assert.equal(Sheet.normalizePhoneCell(input), expected, input + ' harus jadi ' + expected);
  }
});

test('normalizePhoneCell membuang sufiks float Excel', () => {
  assert.equal(Sheet.normalizePhoneCell('081234567890.0'), '6281234567890');
});

test('normalizePhoneCell menerima scientific notation Excel', () => {
  assert.equal(Sheet.normalizePhoneCell('8.12346E+10'), '6281234600000');
});

test('normalizePhoneCell menolak input yang bukan nomor Indonesia', () => {
  for (const bad of ['', '  ', 'bukan-nomor', '1234567', '00000']) {
    assert.equal(Sheet.normalizePhoneCell(bad), null, JSON.stringify(bad) + ' harus ditolak');
  }
});

test('normalizePhoneCell tidak gagal untuk input non-string', () => {
  assert.doesNotThrow(() => Sheet.normalizePhoneCell(null));
  assert.doesNotThrow(() => Sheet.normalizePhoneCell(undefined));
  assert.equal(Sheet.normalizePhoneCell(6281234567890), '6281234567890');
});

test('prettyPhone tidak gagal untuk input aneh', () => {
  for (const bad of ['', null, undefined, 'bukan', 123]) {
    const out = Sheet.prettyPhone(bad);
    assert.equal(typeof out, 'string');
    assert.ok(out.indexOf('NaN') === -1, JSON.stringify(bad) + ' -> ' + out);
    assert.ok(out.indexOf('undefined') === -1, JSON.stringify(bad) + ' -> ' + out);
  }
});

test('prettyPhone memformat nomor Indonesia dengan benar', () => {
  assert.equal(Sheet.prettyPhone('6281234567890'), '0812-3456-7890');
});

// ---------------------------------------------------------------------------
// GUARD: kamus kolom harus identik dengan sisi PHP
// ---------------------------------------------------------------------------

test('HEADER_ALIASES identik dengan Schedule::HEADER_ALIASES di PHP', () => {
  const phpPath = path.join(__dirname, '..', '..', 'php', 'lib', 'schedule.php');
  const phpSrc = fs.readFileSync(phpPath, 'utf8');

  // Ambil blok konstanta HEADER_ALIASES tanpa eval (file PHP tidak bisa
  // dijalankan dari sini, dan tidak perlu).
  const blockMatch = phpSrc.match(
    /public const HEADER_ALIASES = \[([\s\S]*?)\n    \];/
  );
  assert.ok(blockMatch, 'HEADER_ALIASES tidak ditemukan di schedule.php');

  const block = blockMatch[1];

  // Kunci field -> daftar alias
  const phpAliases = {};
  const fieldRe = /'(\w+)' => \[([\s\S]*?)\]/g;
  let m;
  while ((m = fieldRe.exec(block)) !== null) {
    const list = [];
    const aliasRe = /'([^']+)'/g;
    let a;
    while ((a = aliasRe.exec(m[2])) !== null) list.push(a[1]);
    phpAliases[m[1]] = list;
  }

  // Jumlah field harus sama.
  assert.deepEqual(
    Object.keys(phpAliases).sort(),
    Object.keys(Sheet.HEADER_ALIASES).sort(),
    'daftar field tidak sama antara PHP dan JS'
  );

  // Isi tiap daftar harus sama PERSIS, termasuk urutan - kalau tidak,
  // "kolom pertama yang cocok menang" bisa memilih kolom berbeda.
  for (const field of Object.keys(Sheet.HEADER_ALIASES)) {
    assert.deepEqual(
      Sheet.HEADER_ALIASES[field],
      phpAliases[field],
      'alias untuk "' + field + '" berbeda antara PHP dan JS'
    );
  }
});

test('batas batch & panjang pesan sama dengan sisi PHP', () => {
  const phpSrc = fs.readFileSync(
    path.join(__dirname, '..', '..', 'php', 'lib', 'schedule.php'), 'utf8');

  const maxBatch = phpSrc.match(/public const MAX_BATCH = (\d+)/);
  const maxText = phpSrc.match(/public const MAX_TEXT_LEN = (\d+)/);

  assert.ok(maxBatch, 'MAX_BATCH tidak ditemukan di schedule.php');
  assert.ok(maxText, 'MAX_TEXT_LEN tidak ditemukan di schedule.php');

  assert.equal(Sheet.MAX_BATCH, parseInt(maxBatch[1], 10),
    'Sheet.MAX_BATCH harus sama dengan Schedule::MAX_BATCH');
  assert.equal(Sheet.MAX_TEXT_LEN, parseInt(maxText[1], 10),
    'Sheet.MAX_TEXT_LEN harus sama dengan Schedule::MAX_TEXT_LEN');
});
