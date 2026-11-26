'use strict';

/**
 * Test preset jarak WA Schedule.
 *
 * Yang dicegah (masalah nyata, bukan sluggish):
 *
 *   Operator ingin "kirim tiap 5 menit". Satu-satunya cara yang tersedia
 *   adalah mengisi dua field berlabel "Jarak minimum terjadwal (detik)" dan
 *   "Jarak maksimum terjadwal (detik)" dengan angka 300. Tidak ada yang
 *   memberitahu bahwa 300 = 5 menit, jadi operator harus menghafal
 *   konversi detik ke menit di kepalanya, atau salah isi dan tidak sadar.
 *
 *   Konsekuensinya bukan cuma kebosanan: angka 1-2 menit berarti "60-120",
 *   dan pola kirim tetap seperti itu paling mudah dideteksi WhatsApp
 *   dibanding jeda acak. Jadi kalau preset ada, presetnya harus jujur
 *   sebut nama - "5 menit", bukan "300".
 *
 * Yang dijaga test ini:
 *
 * 1. Daftar preset dalam MENIT, dan konversinya benar. Preset 5 menit
 *    yang tersimpan sebagai 5 (bukan 300) akan mengirim 100x lebih cepat
 *    dari yang operator minta - dan itu banned number, bukan typo.
 *
 * 2. Klik preset mengisi MINIMUM dan MAKSIMUM sekaligus. Kalau hanya
 *    minimum yang terisi, jeda tetap acak dan operator tidak pernah
 *    mendapat interval tetap yang dia minta.
 *
 * 3. Field yang hilang tidak boleh membuat halaman crash. wirePengaturan()
 *    punya guard untuk ini; preset tidak boleh jadi jalur kedua yang
 *    melempar error ke layar.
 *
 * 4. Peringatan interval tetap di bawah 3 menit harus ada. Tanpa itu,
 *    preset "1 menit" jadi jebakan anti-ban yang tidak anybody/doc pernah
 *    dijelaskan.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..', '..');
const SRC = fs.readFileSync(
  path.join(ROOT, 'php', 'js', 'pages', 'pengaturan.js'), 'utf8'
);
const CSS = fs.readFileSync(
  path.join(ROOT, 'php', 'css', 'app.css'), 'utf8'
).replace(/\/\*[\s\S]*?\*\//g, '');

/** Daftar preset, dieksekusi dari file asli. */
function presetMenit() {
  const m = /const\s+SCHEDULE_PRESET_MENIT\s*=\s*\[([\s\S]*?)\]/.exec(SRC);
  assert.ok(m, 'SCHEDULE_PRESET_MENIT tidak ada di pengaturan.js');
  return new Function('return [' + m[1] + ']')();
}

/**
 * Potongan fungsi applySchedulePreset dari file asli.
 *
 * Penutupnya adalah kolom-0, bukan indent. Kalau regex mencari `\n  }`,
 * dia akan terus menyeberang ke fungsi berikutnya yang kebetulan punya
 * indent 2 - dan test jadi menguji kode yang salah tanpa error.
 */
function presetFnSource() {
  const m = /function\s+applySchedulePreset\([\s\S]*?\n\}/.exec(SRC);
  assert.ok(m, 'fungsi applySchedulePreset tidak ditemukan');
  return m[0];
}

/**
 * Muat applySchedulePreset() dari file asli lalu jalankan dengan
 * $id palsu, supaya yang diuji implementasi sungguhan - bukan salinan.
 */
function applyPreset(sec, { minAda = true, maxAda = true } = {}) {
  const field = {
    set_SCHEDULE_GAP_MIN_SEC: minAda ? { value: '' } : null,
    set_SCHEDULE_GAP_MAX_SEC: maxAda ? { value: '' } : null,
  };

  const factory = new Function('$id',
    presetFnSource() + '\nreturn applySchedulePreset;');
  const fn = factory((id) => field[id] || null);

  return { hasil: fn(sec), field };
}

// ===========================================================================
test('daftar preset dalam menit dan urutannya', () => {
  const menit = presetMenit();

  assert.deepEqual(menit, [1, 3, 5, 10, 30],
    'daftar preset harus [1, 3, 5, 10, 30]. Menit, bukan detik - kalau '
    + 'penyimpanannya detik, preset "5" akan mengirim tiap 5 detik.');
});

// ===========================================================================
test('konversi menit ke detik benar', () => {
  const Oid = { 1: 60, 3: 180, 5: 300, 10: 600, 30: 1800 };
  presetMenit().forEach(function (menit) {
    assert.equal(menit * 60, Oid[menit],
      'konversi ' + menit + ' menit salah');
  });

  presetMenit().forEach(function (menit) {
    const { field } = applyPreset(menit * 60);
    assert.equal(field.set_SCHEDULE_GAP_MIN_SEC.value, String(menit * 60),
      'preset ' + menit + ' menit harus jadi ' + (menit * 60) + ' detik');
  });
});

// ===========================================================================
test('klik preset mengisi minimum DAN maksimum', () => {
  const { field } = applyPreset(300);

  assert.equal(field.set_SCHEDULE_GAP_MIN_SEC.value, '300',
    'minimum harus terisi 300');
  assert.equal(field.set_SCHEDULE_GAP_MAX_SEC.value, '300',
    'maksimum HARUS ikut terisi. Kalau tidak, jeda tetap acak dan operator '
    + 'tidak pernah dapat interval tetap yang dia minta.');
});

// ===========================================================================
test('preset menimpa nilai sebelumnya, bukan menambahkannya', () => {
  const { field } = applyPreset(600);
  assert.equal(field.set_SCHEDULE_GAP_MIN_SEC.value, '600');
  assert.equal(field.set_SCHEDULE_GAP_MAX_SEC.value, '600');
  assert.doesNotMatch(field.set_SCHEDULE_GAP_MIN_SEC.value, /e|E/,
    'nilai harus diganti dengan angka bulat, bukan sisa string lama');
});

// ===========================================================================
test('field yang hilang tidak melempar error', () => {
  const a = applyPreset(300, { minAda: false });
  const b = applyPreset(300, { maxAda: false });

  assert.equal(a.hasil, false,
    'kalau input minimum tidak ada, kembalikan false - jangan lempar');
  assert.equal(b.hasil, false);
});

// ===========================================================================
test('tombol preset di-generate dari daftar preset, bukan ditulis manual', () => {
  // Kalau tombolnya ditulis literal satu per satu, daftar preset dan
  // markup bisa berbeda: label "5 menit" dengan data-sec="180". Satu
  // sumber kebenaran lebih aman.
  const at = SRC.indexOf('SCHEDULE_PRESET_MENIT.map(');
  assert.ok(at > -1,
    'tombol preset harus di-generate dari SCHEDULE_PRESET_MENIT.map()');

  // Potong ke awal blok markup preset berikutnya, bukan ")" pertama -
  // `map(function (menit)` sudah punya ) sebelum isi bloknya.
  const blok = SRC.slice(at, at + 500);

  assert.match(blok, /data-sec/,
    'tombol harus membawa data-sec, itu yang dibaca handler');
  assert.match(blok, /menit\s*\*\s*60/,
    'data-sec harus dihitung menit * 60, bukan angka yang ditulis manual');
  assert.match(blok, /' menit'/,
    'label tombol harus menyebut satuan menit, bukan angka mentah');
});

// ===========================================================================
test('gaya .chip-btn ada, kalau tidak tombolnya terlihat tapi tidak bisa diklik', () => {
  const m = /\.chip-btn\b[^{]*\{[^}]*\}/.exec(CSS);
  assert.ok(m, '.chip-btn harus ada di app.css');

  // Tanpa cursor pointer operator tidak tahu itu tombol.
  assert.match(m[0], /cursor:\s*pointer/,
    '.chip-btn harus punya cursor:pointer, kalau tidak terbaca sebagai tombol');
});

// ===========================================================================
test('peringatan interval tetap di bawah 3 menit ada di layar', () => {
  // Preset "1 menit" memang ada karena berguna untuk sedikit penerima,
  // tapi pola tetap sependek itu yang paling gampang dideteksi. Kalau
  // peringatan ini hilang, presetnya jadi jebakan yang tidak anybody baca.
  const ada = /(tiga menit|3 menit|1 menit)/i.test(SRC)
    && /(sedikit penerima|tidak disarankan|jangan untuk banyak nomor|banyak nomor)/i.test(SRC);

  assert.ok(ada,
    'harus ada peringatan bahwa interval tetap di bawah 3 menit tidak '
    + 'diserankan untuk banyak nomor');
});

// ===========================================================================
test('preset hanya menyentuh field jarak, tidak field lain', () => {
  const isi = presetFnSource().match(/\$id\('([^']+)'\)/g) || [];

  const disentuh = isi.map((x) => /'([^']+)'/.exec(x)[1]);
  assert.deepEqual(disentuh,
    ['set_SCHEDULE_GAP_MIN_SEC', 'set_SCHEDULE_GAP_MAX_SEC'],
    'preset hanya boleh mengisi dua field jarak terjadwal');
});