'use strict';

/**
 * Test template pesan di form WA Schedule.
 *
 * Dua sisi yang diuji:
 *
 *  1. Sheet.toRows() harus bisa menerima file yang HANYA punya kolom nomor,
 *     asalkan operator sudah memilih template di form. Tanpa ini, dropdown
 *     template ada tapi tetap tidak berguna: operator masih dipaksa menulis
 *     kolom PESAN kosong 300 kali untuk file yang isinya cuma nomor.
 *
 *  2. jadwal.js harus mengirim template_id ke server, di kedua jalur
 *     (file .xlsx dan tempel). Kalau hanya salah satu, template diam-diam
 *     tidak berlaku untuk jalur yang lain.
 *
 * Yang TIDAK boleh terjadi: template menimpa pesan yang sudah diketik manual
 * per baris di Excel. Itu dijaga dari sisi server - test di
 * test_schedule.php yang menjaganya.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ROOT = path.join(__dirname, '..', '..');
const baca = (...p) => fs.readFileSync(path.join(ROOT, ...p), 'utf8');

const SHEET_SRC = baca('php', 'js', 'core', 'sheet.js');
const JADWAL_SRC = baca('php', 'js', 'pages', 'jadwal.js');
const API_SRC = baca('php', 'js', 'core', 'api.js');

// ===========================================================================
function muatSheet() {
  // sheet.js selesai sebagai "const Sheet = { ... }" - itu deklarasi
  // leksikal top-level, jadi TIDAK muncul di module.exports maupun
  // globalThis. Harus diekspor dari dalam script yang sama.
  const ctx = {};
  vm.createContext(ctx);
  vm.runInContext(SHEET_SRC + ';globalThis.__Sheet = Sheet;', ctx,
    { filename: 'sheet.js' });
  return ctx.__Sheet;
}

// ===========================================================================
test('file nomor-saja ditolak kalau tidak ada template', () => {
  const Sheet = muatSheet();
  const r = Sheet.toRows('nomor\n081234567890');

  assert.ok(r.error, 'tanpa opsi template, file tanpa kolom pesan tetap ditolak');
  assert.match(r.error, /pesan/);
});

// ===========================================================================
test('file nomor-saja diterima ketika pesan boleh datang dari template', () => {
  const Sheet = muatSheet();
  const r = Sheet.toRows('nomor\n081234567890\n081298765432',
    { requireMessage: false });

  assert.equal(r.error, '',
    'file dengan kolom nomor saja harus bisa diimpor kalau pesannya berasal '
    + 'dari template. Error: ' + r.error);

  assert.equal(r.rows.length, 2, 'dua baris harus terbaca');
  assert.equal(r.rows[0].to, '6281234567890',
    'nomor dinormalisasi seperti biasa: 081234567890 -> 6281234567890');
});

// ===========================================================================
test('opsi tidak mengubah jalur file yang sudah punya kolom pesan', () => {
  const Sheet = muatSheet();
  const r = Sheet.toRows('nomor,pesan\n081234567890,Halo', { requireMessage: false });

  assert.equal(r.error, '');
  assert.equal(r.rows.length, 1);
  assert.equal(r.rows[0].text, 'Halo', 'pesan dari file tetap ikut terkirim');
});

// ===========================================================================
test('kolom nomor tetap wajib walau pesan boleh dari template', () => {
  // Relaxation hanya boleh untuk kolom PESAN. Kalau nomor jadi opsional,
  // file yang isinya cuma tanggal akan lolos ke server dan ditolak
  // di sana dengan pesan yang jauh lebih membingungkan.
  const Sheet = muatSheet();
  const r = Sheet.toRows('tanggal\n2099-01-01', { requireMessage: false });

  assert.ok(r.error, 'kolom nomor tetap wajib');
  assert.match(r.error, /nomor/);
});

// ===========================================================================
// ===========================================================================
/** Muat templateOptions() dari jadwal.js dengan el() palsu. */
function muatTemplateOptions() {
  const m = /function templateOptions\([\s\S]*?\n\}/.exec(JADWAL_SRC);
  assert.ok(m, 'fungsi templateOptions tidak ditemukan di jadwal.js');

  const factory = new Function('el', m[0] + '\nreturn templateOptions;');
  return factory(function (tag, attrs, children) {
    return {
      tag, attrs: attrs || {},
      children: (Array.isArray(children) ? children : (children ? [children] : [])),
    };
  });
}

// ===========================================================================
test('picker membalas {items: [...]}, dan itu yang harus dibaca', () => {
  // Ini bug yang sudah terjadi: Api.request() membongkar envelope
  // {success, data}, jadi yang sampai ke halaman adalah {items: [...]}.
  // Menulis (templates || []).map(...) melempar
  // "templates.map is not a function" dan SELURUH halaman gagal render.
  const build = muatTemplateOptions();

  const opsi = build({ items: [{ id: 3, name: 'Promo Librari' }] });

  assert.equal(opsi.length, 2,
    'harus ada opsi bawaan + satu template. Panjang salah berarti isinya '
    + 'bukan objek .items');
  assert.equal(opsi[0].attrs.value, '',
    'opsi pertama selalu "pakai kolom PESAN dari file"');
  assert.equal(opsi[1].attrs.value, '3', 'value harus id template');
  assert.equal(opsi[1].attrs.text, 'Promo Librari', 'label harus nama template');
});

// ===========================================================================
test('dropdown tetap jalan untuk bentuk respons lain', () => {
  // Bentuk respons berubah adalah hal yang terjadi, dan tidak boleh
  // menjatuhkan seluruh halaman. Yang penting: selalu ada opsi bawaan.
  const build = muatTemplateOptions();

  [[], { items: [] }, null, undefined, {}, 'bukan json', { items: 'ngawur' }]
    .forEach(function (bentuk) {
      const opsi = build(bentuk);
      assert.equal(opsi.length, 1,
        'selalu harus ada minimal opsi bawaan untuk bentuk '
        + JSON.stringify(bentuk));
      assert.equal(opsi[0].attrs.value, '');
    });
});

// ===========================================================================
test('template tanpa id dilewati, bukan jadi value "undefined"', () => {
  // Value "undefined" terkirim ke server sebagai id, dan server akan
  // mencari template dengan id itu lalu menolaknya dengan pesan yang
  // tidak menjelaskan apa pun.
  const build = muatTemplateOptions();
  const opsi = build({ items: [{ name: 'Tanpa Id' }, null, { id: 7, name: 'Ada Id' }] });

  assert.equal(opsi.length, 2,
    'opsi bawaan + satu template yang valid. Entri tanpa id harus dilewati');
  assert.equal(opsi[1].attrs.value, '7');

  opsi.forEach(function (o) {
    assert.doesNotMatch(String(o.attrs.value), /undefined|null|NaN/,
      'value option tidak boleh berisi nilai sampah');
  });
});

// ===========================================================================
test('dropdown template ada di form WA Schedule', () => {
  assert.match(JADWAL_SRC, /schedTemplate/,
    'form harus punya kontrol template');

  assert.match(JADWAL_SRC, /Api\.templatePicker\(\)/,
    'dropdown diisi dari endpoint picker yang sudah ada');

  assert.match(API_SRC, /templatePicker:\s*function|templatePicker\(\)\s*\{/,
    'Api.templatePicker() harus masih ada');
});

// ===========================================================================
test('template_id dikirim di kedua jalur import', () => {
  const xlsxBlok = JADWAL_SRC.slice(
    JADWAL_SRC.indexOf('file_base64: PageJadwal.pickedFile.base64') - 400,
    JADWAL_SRC.indexOf('file_base64: PageJadwal.pickedFile.base64') + 400
  );
  assert.match(xlsxBlok, /template_id/,
    'jalur .xlsx harus mengirim template_id. Kalau tidak, operator memilih '
    + 'template tapi file .xlsx-nya tetap butuh kolom PESAN');

  const rowsBlok = JADWAL_SRC.slice(
    JADWAL_SRC.indexOf('rows: parsed.rows') - 500,
    JADWAL_SRC.indexOf('rows: parsed.rows') + 500
  );
  assert.match(rowsBlok, /template_id/,
    'jalur tempel/rows harus mengirim template_id');

  assert.match(JADWAL_SRC, /requireMessage:\s*!templateId|requireMessage/,
    'jalur tempel harus melonggarkan syarat kolom pesan kalau template dipilih');
});

// ===========================================================================
test('kontrol template punya penjelasan soal placeholder', () => {
  // Placeholder tidak bisa diisi di broadcast. Kalau tidak ada penjelasan di
  // layar, operator baru tahu setelah import ditolak.
  assert.match(JADWAL_SRC, /placeholder/i,
    'form harus menjelaskan bahwa template untuk jadwal tidak boleh '
    + 'memakai placeholder');
});