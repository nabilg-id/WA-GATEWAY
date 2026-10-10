'use strict';

/**
 * Test frontend: Sheet (parser CSV) + halaman Jadwal.
 *
 * Bug yang Dicegah: kolom tanggal/jam dulu WAJIB ada di setiap file, padahal
 * alur broadcast yang dipakai orang adalah "pilih satu tanggal, sebarkan N
 * pesan otomatis". Kalau parser frontend masih menolak file tanpa tanggal,
 * operator tidak pernah bisaindustri alur itu - dan pesan error muncul dari
 * browser, bukan dari server yang bisa menjelaskan.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP_DIR = path.join(__dirname, '..', '..', 'php', 'js');

function loadSheet() {
  const src = fs.readFileSync(path.join(PHP_DIR, 'core', 'sheet.js'), 'utf8');
  // eslint-disable-next-line no-new-func
  const factory = new Function(src + '\nreturn Sheet;');
  return factory();
}

const Sheet = loadSheet();

// ---------------------------------------------------------------------------
// Parser: kolom tanggal boleh tidak ada
// ---------------------------------------------------------------------------

test('file tanpa kolom tanggal diterima di browser', () => {
  const out = Sheet.toRows('nomor,pesan\n081234567890,halo\n081298765432,hai\n');
  assert.equal(out.error, '', out.error);
  assert.equal(out.rows.length, 2, JSON.stringify(out.rows));
});

test('baris tanpa tanggal mengirim scheduled_at kosong', () => {
  const out = Sheet.toRows('nomor,pesan\n081234567890,halo\n');
  assert.equal(out.rows[0].to, '6281234567890');
  assert.equal(out.rows[0].text, 'halo');
  assert.equal(out.rows[0].scheduled_at, '', 'tidak boleh mengarang tanggal');
});

test('file tanpa kolom NOMOR tetap ditolak', () => {
  const out = Sheet.toRows('pesan,tanggal\nhalo,09/10/2026\n');
  assert.ok(out.error !== '', 'kolom nomor wajib');
  assert.ok(out.error.indexOf('nomor') !== -1, out.error);
});

test('file tanpa kolom PESAN tetap ditolak', () => {
  const out = Sheet.toRows('nomor,tanggal\n081234567890,09/10/2026\n');
  assert.ok(out.error !== '', 'kolom pesan wajib');
  assert.ok(out.error.indexOf('pesan') !== -1, out.error);
});

test('file kosong tetap ditolak', () => {
  assert.ok(Sheet.toRows('').error !== '');
  assert.ok(Sheet.toRows('nomor,pesan\n').error !== '');
});

// ---------------------------------------------------------------------------
// Parser: kolom tanggal yang ADA tetap dihormati
// ---------------------------------------------------------------------------

test('file bertanggal meneruskan tanggal dan jam apa adanya', () => {
  const out = Sheet.toRows(
    'nomor,pesan,tanggal,jam\n081234567890,halo,09/10/2026,14:30\n'
  );
  assert.equal(out.error, '', out.error);
  assert.equal(out.rows[0].scheduled_at, '09/10/2026');
  assert.equal(out.rows[0].time, '14:30');
});

// ---------------------------------------------------------------------------
// Template jadwal
//
// Ketiga test di sini dihapus. Template tidak lagi dibuat di browser -
// formatnya .xlsx asli yang tidak bisa ditulis tanpa library ZIP/XML, jadi
// template dibuat server (Schedule::templateRows).
//
// Menjaga "template bisa diimpor ulang" TIDAK berarti menurunkan standar:
// itu pindah ke test_schedule.php, di mana Schedule::itemsFromXlsx()
// memverifikasi templateRows() bisa diimpor ulang, termasuk versi tanpa
// tanggal yang butuh start_at.
// ---------------------------------------------------------------------------

test('tidak ada fungsi template yang masih tersisa di parser', () => {
  // Kalau salah satunya masih ada, ada pemanggil yang mengira template dibuat
  // di browser dan akan gagal saat tombol Unduh Template ditekan.
  assert.equal(typeof Sheet.template, 'undefined', 'Sheet.template masih ada');
  assert.equal(typeof Sheet.templateSimple, 'undefined',
    'Sheet.templateSimple masih ada');
});

// ---------------------------------------------------------------------------
// Normalisasi nomor (regresi prefiks ganda)
// ---------------------------------------------------------------------------

test('nomor 08... tidak jadi prefiks 62 dua kali', () => {
  const out = Sheet.toRows('nomor,pesan\n081234567890,halo\n');
  assert.equal(out.rows[0].to, '6281234567890', out.rows[0].to);
  assert.equal(out.rows[0].to.indexOf('6262'), -1);
});

// ---------------------------------------------------------------------------
// Guard statis: halaman Jadwal harus mengirim start_at
// ---------------------------------------------------------------------------

test('halaman jadwal mengirim start_at ke server', () => {
  const src = fs.readFileSync(path.join(PHP_DIR, 'pages', 'jadwal.js'), 'utf8');
  assert.ok(src.indexOf('start_at') !== -1,
    'jadwal.js harus mengirim field start_at, tanpa itu alur satu tanggal mati');
});

test('halaman jadwal tidak mengirim fieldNgawur', () => {
  const src = fs.readFileSync(path.join(PHP_DIR, 'pages', 'jadwal.js'), 'utf8');
  // start_at harus dikirim dari input tanggal, bukan dari teks bebas apa pun.
  assert.ok(!/start_at\s*:\s*form\./.test(src),
    'start_at jangan diambil dari objek form bebas');
});