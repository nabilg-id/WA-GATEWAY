/**
 * Test kontrak ketik-manusia antara Node, dashboard, dan database.
 *
 * Modul humanTyping.js sudah diuji sendiri di humanTyping.test.js. Yang
 * diuji di sini adalah hal yang LEBIH MUDAH putus tanpa ada yang gagal:
 *
 *   - Kunci setting ditulis di src/ tapi tidak ada di Settings::writableKeys
 *     PHP. Simpan dari dashboard akan ditolak sebagai "key tidak dikenal",
 *     dan operator melihat form yang tidak bisa disimpan.
 *
 *   - Key ada di schema.sql tapi tidak ada di dashboard. Node memakai
 *     default diam-diam, dan operator tidak pernah bisa mengubahnya.
 *
 *   - Kartu baru ada di markup tapi tidak masuk daftar render, atau tombol
 *     simpannya tidak ada di daftar guard wirePengaturan(). Guard itu
 *     sengaja return lebih awal kalau ada kontrol yang hilang - jadi
 *    _handler_ untuk kartu itu TIDAK PERNAH terpasang, dan tombolnya diam
 *     tanpa pesan error apa pun.
 *
 * Yang dicegah di sini persis tiga hal itu.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ROOT = path.join(__dirname, '..', '..');
const baca = (...p) => fs.readFileSync(path.join(ROOT, ...p), 'utf8');

const PENGATURAN = baca('php', 'js', 'pages', 'pengaturan.js');
const SETTINGS_PHP = baca('php', 'lib', 'settings.php');
const SCHEMA = baca('php', 'install', 'schema.sql');
const HUMAN = baca('src', 'whatsapp', 'humanTyping.js');

/** Tujuh kunci yang harus ada di semua lapisan. */
const KUNCI = [
  'HUMAN_TYPING',
  'HUMAN_REACTION_MIN_MS',
  'HUMAN_REACTION_MAX_MS',
  'HUMAN_TYPING_MIN_MS',
  'HUMAN_TYPING_MAX_MS',
  'HUMAN_TYPING_CHAR_MS_MIN',
  'HUMAN_TYPING_CHAR_MS_MAX',
];

// ===========================================================================
test('pengaturan.js adalah JavaScript yang valid', () => {
  // Kartu baruLkelihood besar menambah tanda kurung yang tidak balance.
  // Gejalanya di browser: seluruh halaman mati dengan SyntaxError, sama
  // seperti bug appendChild yang sebelumnya.
  assert.doesNotThrow(function () {
    new vm.Script(PENGATURAN, { filename: 'pengaturan.js' });
  }, 'pengaturan.js harus bisa di-parse');
});

// ===========================================================================
test('tujuh kunci ada di Settings::writableKeys', () => {
  KUNCI.forEach(function (k) {
    assert.match(SETTINGS_PHP, new RegExp("'" + k + "'"),
      k + ' harus ada di Settings::writableKeys. Kalau tidak, operator '
      + 'mengisi form lalu Simpan ditolak karena key tidak dikenal');
  });
});

// ===========================================================================
test('tujuh kunci ada di schema.sql sebagai seed', () => {
  KUNCI.forEach(function (k) {
    assert.match(SCHEMA, new RegExp("\\('" + k + "',"),
      k + ' harus di-seed di schema.sql. Instalasi baru akan memakai '
      + 'default Node, dan operator tidak pernah bisa mengubahnya');
  });
});

// ===========================================================================
test('nilai seed masuk akal dan tidak melanggar plafon WhatsApp', () => {
  const ambil = (k) => {
    const m = new RegExp("\\('" + k + "',\\s*'([^']*)'\\)").exec(SCHEMA);
    return m ? m[1] : null;
  };

  assert.equal(ambil('HUMAN_TYPING'), '1',
    'harus aktif secara default - kalau modul gagal total, perilaku '
    + 'lama (balasan instan) yang muncul, dan itu yang tidak(dimaksud)');

  const maks = Number(ambil('HUMAN_TYPING_MAX_MS'));
  assert.ok(maks <= 25000,
    'plafon seed (' + maks + 'ms) melebihi 25 detik. WhatsApp menghapus '
    + 'indikator "sedang mengetik" sekitar itu, jadi teks panjang akan '
    + 'mengirim pesan saat tidak ada indikator sama sekali');

  const minKetik = Number(ambil('HUMAN_TYPING_MIN_MS'));
  assert.ok(minKetik > 0, 'lantai ketik harus di atas nol');

  const reaksiMin = Number(ambil('HUMAN_REACTION_MIN_MS'));
  const reaksiMax = Number(ambil('HUMAN_REACTION_MAX_MS'));
  assert.ok(reaksiMin <= reaksiMax, 'seed reaksi min harus <= maks');

  const perMin = Number(ambil('HUMAN_TYPING_CHAR_MS_MIN'));
  const perMax = Number(ambil('HUMAN_TYPING_CHAR_MS_MAX'));
  assert.ok(perMin > 0, 'kecepatan ketik harus di atas nol');
  assert.ok(perMin <= perMax, 'kecepatan ketik min harus <= maks');
  assert.ok(perMax <= 200,
    'kecepatan ketik di atas 200 ms/karakter membuat balasan pendek '
    + 'menginap jauh di bawah plafon dan terlihat tidak natural');
});

// ===========================================================================
test('Node dan seed memakai nama kunci yang sama persis', () => {
  KUNCI.forEach(function (k) {
    assert.ok(HUMAN.includes(k),
      k + ' dibaca humanTyping.js tapi tidak ada di daftar KUNCI test. '
      + 'Kalau nama di Node berbeda dari seed, setting operator diam-diam '
      + 'tidak terpakai');
  });
});

// ===========================================================================
test('kartu Ketik Manusia masuk daftar render', () => {
  assert.match(PENGATURAN, /humanTypingCard\s*=\s*settingModal\('ketik'/,
    'kartu harus dibangun sebagai kotak menu + modal');

  assert.match(PENGATURAN, /antiBanCard,\s*humanTypingCard/,
    'humanTypingCard HARUS ada di daftar yang dirender. Kalau hanya '
    + 'dideklarasikan tapi tidak dimasukkan, operator tidak pernah melihat '
    + 'pengaturannya dan tidak ada error apa pun');
});

// ===========================================================================
test('tombol simpan punya handler, bukan tombol mati', () => {
  assert.match(PENGATURAN, /id: 'btnSaveHumanTyping'/,
    'kartu harus punya tombol Simpan');

  // Baca daftar `need` sungguhan, bukan negerinya. Daftar itu dipecah ke
  // beberapa baris, jadi pola yang mengharuskan ']' tepat setelah nama
  // akan gagal walaupun itemnya ada.
  const m = /const need = \[([\s\S]*?)\]\s*\n/.exec(PENGATURAN);
  assert.ok(m, 'daftar need di wirePengaturan() tidak ditemukan');

  const daftar = m[1];
  assert.ok(daftar.includes("'btnSaveHumanTyping'"),
    'btnSaveHumanTyping HARUS ada di daftar `need` wirePengaturan(). '
    + 'Guard itu return lebih awal kalau ada kontrol yang hilang - jadi '
    + 'tanpa mendaftarkan di sini, TIDAK ADA handler yang terpasang dan '
    + 'tombolnya diam tanpa pesan error. Daftar sekarang: [' + daftar.trim() + ']');

  assert.match(PENGATURAN,
    /btnSaveHumanTyping'\)\.addEventListener/,
    'tombol harus punya addEventListener');
});

// ===========================================================================
test('handler simpan mengirim ketujuh kunci', () => {
  // Ekstrak blok handler btnSaveHumanTyping saja, bukan seluruh file:
  // kunci SCHEDULE_GAP_MIN_SEC juga ada di file dan akan cocok kalau
  // pencocokan dilakukan tanpa membatasi blok.
  const at = PENGATURAN.indexOf("btnSaveHumanTyping').addEventListener");
  assert.ok(at > -1, 'handler btnSaveHumanTyping tidak ditemukan');

  const akhir = PENGATURAN.indexOf('});', at);
  const blok = PENGATURAN.slice(at, akhir);

  KUNCI.forEach(function (k) {
    assert.ok(blok.includes("'" + k + "'"),
      k + ' tidak dikirim saat menyimpan. Kalau tidak dikirim, perubahan '
      + 'operator di layar tidak pernah sampai ke Node');
  });
});

// ===========================================================================
test('penyimpanan memperbolehkan 0 supaya switch bisa dimatikan', () => {
  // Batas minimum bawaan form adalah 1, yang artinya HUMAN_TYPING tidak
  // bisa diisi 0 dan fitur tidak bisa dimatikan dari dashboard.
  const at = PENGATURAN.indexOf("btnSaveHumanTyping').addEventListener");
  const akhir = PENGATURAN.indexOf('});', at);
  const blok = PENGATURAN.slice(at, akhir);

  assert.match(blok, /saveSettings\(keys, this,\s*0\)/,
    'harus menyimpan dengan batas bawah 0 - HUMAN_TYPING = 0 adalah '
    + 'caranya operator mematikan fitur ini');
});