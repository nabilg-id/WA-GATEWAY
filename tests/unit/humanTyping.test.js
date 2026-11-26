/**
 * Test ketik-manusia: indikator "sedang mengetik" + jeda realistis.
 *
 * Yang dicegah (alasan fitur ini ada):
 *
 *   Ketiga jalur balasan - rule manual, menu flow, dan AI - mengirim
 *   pesan dengan `await sock.sendMessage(...)` langsung setelah pesan
 *   masuk diproses. Semua itu berarti balasan tiba dalam ~80 milidetik.
 *
 *   Balasan instan adalah sinyal bot paling mencolok yang ada. jauh lebih
 *   mencolok daripada jumlah pesan per jam, dan tidak bisa disembunyikan
 *   oleh jeda antar pesan yang sudah ada di worker.
 *
 * Catatan jujur soal "anti ban":
 *
 *   Yang menurunkan risiko adalah JEDA SEBELUM KIRIM, bukan indikator
 *   ketik. Indikator "sedang mengetik..." hanya dilihat lawan bicara di
 *   layarnya; tidak ada yang dikirim ke server WhatsApp untukPurpose itu.
 *   Jadi urutan yang benar: jeda reaksi -> tunjukkan composing -> jeda
 *   ketik -> kirim. Indikatornya membuat terlihat natural; jeda yang
 *   membuatnya tidak terlihat seperti mesin.
 *
 * Yang dijaga test ini:
 *
 *  1. Urutan presence: composing SEBELUM jeda ketik, available SESUDAH
 *     pesan terkirim. Kalau available dikirim lebih dulu,versation
 *     berantakan danavicoba membalas saat belum ngetik.
 *
 *  2. Jeda ketik mengikuti panjang balasan. Balasan 300 karakter yang
 *     terkirim dalam 1 detik sama saja terlihat seperti bot.
 *
 *  3. Jeda ketik punya plafon. WhatsApp menghapus indikator sekitar 25
 *     detik, jadi teks yang sangat panjang tidak boleh membuat
 *     "sedang mengetik" hilang sebelum pesan dikirim.
 *
 *  4. Gaganya presence TIDAK BOLEH menggagalkan pengiriman. Presence
 *     tidak didukung untuk semua tipe chat (@lid, sebagian grup). Kalau
 *     sendPresenceUpdate melempar dan kita melempar juga, operator
 *     kehilangan balasan hanya karena indikatornya tidak didukung.
 *
 *  5. Matikan lewat setting = tidak ada presence, tidak ada jeda.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const ht = require('../../src/whatsapp/humanTyping');

/** Socket palsu yang mencatat presence DAN pesan, dengan urutan. */
function fakeSock(opts) {
  const o = opts || {};
  const jejak = [];
  const sock = {
    jejak,
    async sendPresenceUpdate(type, jid) {
      jejak.push({ aksi: 'presence', type, jid });
      if (o.presenceThrows) throw new Error('presence tidak didukung');
    },
    async sendMessage(jid, content) {
      jejak.push({ aksi: 'pesan', jid, text: content.text });
    },
  };
  return sock;
}

/** sleep palsu: mencatat durasi tanpa benar-benar menunggu. */
function fakeSleep() {
  const tunggu = [];
  return {
    tunggu,
    fn: async (ms) => { tunggu.push(ms); },
  };
}

/** Setting operator yang/default. */
const settingAwal = {
  HUMAN_TYPING: '1',
  HUMAN_REACTION_MIN_MS: '800',
  HUMAN_REACTION_MAX_MS: '2500',
  HUMAN_TYPING_MIN_MS: '1200',
  HUMAN_TYPING_MAX_MS: '25000',
  HUMAN_TYPING_CHAR_MS_MIN: '40',
  HUMAN_TYPING_CHAR_MS_MAX: '70',
};

/** Config hasil parsing setting, untuk uji yang tidak mau pakai HTTP. */
function cfgDari(settings) {
  return ht.resolveConfig(settings);
}

// ===========================================================================
test('urutan presence: composing dulu, baru pesan, baru available', async () => {
  const sock = fakeSock();
  const slp = fakeSleep();
  const cfg = cfgDari(settingAwal);

  await ht.sendHumanLike(sock, '628@s.whatsapp.net', 'Halo kak', cfg, {
    sleep: slp.fn,
    rand: () => 0.5,
  });

  const aksi = sock.jejak.map((j) => j.aksi + (j.type ? ':' + j.type : ''));
  assert.deepEqual(aksi,
    ['presence:composing', 'pesan', 'presence:available'],
    'harus composing -> kirim -> available. available sebelum pesan kirim '
    + 'membuat percakapan terlihat tidak sinkron');
});

// ===========================================================================
test('jeda reaksi terjadi sebelum composing', async () => {
  const sock = fakeSock();
  const slp = fakeSleep();

  await ht.sendHumanLike(sock, '628@s.whatsapp.net', 'Halo', cfgDari(settingAwal), {
    sleep: slp.fn,
    rand: () => 0.5,
  });

  assert.equal(slp.tunggu.length, 2,
    'harus ada dua jeda: reaksi lalu ketik');
  assert.ok(slp.tunggu[0] > 0, 'jeda pertama (reaksi) tidak boleh nol');
  assert.ok(slp.tunggu[1] > 0, 'jeda kedua (ketik) tidak boleh nol');
});

// ===========================================================================
test('jeda ketik naik seiring panjang balasan', async () => {
  const slp = fakeSleep();
  const cfg = cfgDari(settingAwal);

  async function ketikUntuk(panjang) {
    const s = fakeSleep();
    await ht.sendHumanLike(fakeSock(), '628@s.whatsapp.net',
      'x'.repeat(panjang), cfg, { sleep: s.fn, rand: () => 0.5 });
    return s.tunggu[1];   // jeda kedua = ketik
  }

  const pendek = await ketikUntuk(10);
  const sedang = await ketikUntuk(100);
  const panjang = await ketikUntuk(400);

  assert.ok(pendek < sedang, 'balasan pendek harus lebih cepat');
  assert.ok(sedang < panjang, 'balasan lebih panjang harus lebih lambat');
  assert.ok(pendek >= 1200,
    'tapi tetap ada lantai ' + '1200ms, balasan 10 karakter juga butuh waktu');
});

// ===========================================================================
test('jeda ketik tidak melewati plafon', async () => {
  const s = fakeSleep();
  const cfg = cfgDari(settingAwal);

  await ht.sendHumanLike(fakeSock(), '628@s.whatsapp.net',
    'x'.repeat(5000), cfg, { sleep: s.fn, rand: () => 1 });

  assert.ok(s.tunggu[1] <= 25000,
    'WhatsApp menghapus indikator sekitar 25 detik. Teks sangat panjang '
    + 'harus di-clamp, kalau tidak "sedang mengetik" hilang sebelum pesan '
    + 'terkirim dan yang tersisa cuma jeda panjang tanpa alasan');
});

// ===========================================================================
test('presence gagal TIDAK menggagalkan pengiriman pesan', async () => {
  const sock = fakeSock({ presenceThrows: true });
  const slp = fakeSleep();

  const hasil = await ht.sendHumanLike(sock, '628@s.whatsapp.net', 'Halo',
    cfgDari(settingAwal), { sleep: slp.fn, rand: () => 0.5 });

  const terkirim = sock.jejak.filter((j) => j.aksi === 'pesan');
  assert.equal(terkirim.length, 1,
    'pesan HARUS tetap terkirim walau presence tidak didukung. Chat @lid '
    + 'dan sebagian grup tidak mendukung presence, dan operator tidak '
    + 'kehilangan balasan karena itu');
  assert.equal(hasil.sent, true);
});

test('presence gagal di tengah jalan juga tidak menggagalkan pesan', async () => {
  // Kegagalan yang paling jarang kepikiran: composing berhasil, tapi
  // available (yang dipanggil SETELAH pesan) melempar.
  const slp = fakeSleep();
  const sock = {
    jejak: [],
    async sendPresenceUpdate(type) {
      sock.jejak.push(type);
      if (type === 'available') throw new Error('putus saat menutup');
    },
    async sendMessage(jid, c) { sock.jejak.push('pesan:' + c.text); },
  };

  await ht.sendHumanLike(sock, '628@s.whatsapp.net', 'Halo',
    cfgDari(settingAwal), { sleep: slp.fn, rand: () => 0.5 });

  assert.ok(sock.jejak.includes('pesan:Halo'),
    'pesan harus terkirim sebelum available dipanggil');
});

// ===========================================================================
test('setting dimatikan: langsung kirim, tanpa presence, tanpa jeda', async () => {
  const sock = fakeSock();
  const slp = fakeSleep();

  const cfg = cfgDari(Object.assign({}, settingAwal, { HUMAN_TYPING: '0' }));

  await ht.sendHumanLike(sock, '628@s.whatsapp.net', 'Halo', cfg, {
    sleep: slp.fn,
    rand: () => 0.5,
  });

  assert.equal(slp.tunggu.length, 0, 'tidak boleh ada jeda sama sekali');
  assert.equal(sock.jejak.length, 1, 'hanya satu aksi: kirim pesan');
  assert.equal(sock.jejak[0].aksi, 'pesan');
});

// ===========================================================================
test('setting ngawur tidak membuat reply menggantung', async () => {
  const busuk = {
    HUMAN_TYPING: '1',
    HUMAN_REACTION_MIN_MS: 'abc',
    HUMAN_REACTION_MAX_MS: '-50',
    HUMAN_TYPING_MIN_MS: 'null',
    HUMAN_TYPING_MAX_MS: '',
    HUMAN_TYPING_CHAR_MS_MIN: 'NaN',
    HUMAN_TYPING_CHAR_MS_MAX: '999999999',
  };

  const cfg = cfgDari(busuk);
  const s = fakeSleep();

  await ht.sendHumanLike(fakeSock(), '628@s.whatsapp.net', 'Halo', cfg, {
    sleep: s.fn,
    rand: () => 0.5,
  });

  assert.equal(s.tunggu.length, 2, 'harus tetap ada dua jeda');
  s.tunggu.forEach((ms) => {
    assert.ok(Number.isFinite(ms) && ms >= 0, 'jeda harus angka finite: ' + ms);
  });
});

// ===========================================================================
test('setting hilang total jatuh ke default yang masuk akal', () => {
  const cfg = cfgDari(null);

  assert.equal(cfg.enabled, true, 'default harus aktif - inifitur anti bot');
  assert.ok(cfg.reactionMin > 0);
  assert.ok(cfg.reactionMax >= cfg.reactionMin);
  assert.ok(cfg.typingMin > 0);
  assert.ok(cfg.typingMax > cfg.typingMin);
  assert.ok(cfg.typingMax <= 25000,
    'plafon default harus di bawah batas WhatsApp');
});

// ===========================================================================
test('min lebih besar dari max ditukar, bukan dipakai apa adanya', () => {
  const cfg = cfgDari({
    HUMAN_TYPING: '1',
    HUMAN_REACTION_MIN_MS: '5000',
    HUMAN_REACTION_MAX_MS: '900',
    HUMAN_TYPING_MIN_MS: '9000',
    HUMAN_TYPING_MAX_MS: '1500',
  });

  assert.ok(cfg.reactionMin <= cfg.reactionMax,
    'operator salah ketik di dashboard, sistem yang menukar');
  assert.ok(cfg.typingMin <= cfg.typingMax);
});

// ===========================================================================
test('teks kosong tetap mendapat jeda minimum', () => {
  const cfg = cfgDari(settingAwal);
  assert.ok(ht.pickTypingMs('', cfg) >= cfg.typingMin,
    'pesan kosong tidak mungkin terjadi, tapi kalau terjadi tidak boleh '
    + 'menghasilkan NaMs yang membuat setTimeout tidak pernah dipanggil');
});

// ===========================================================================
test('cache settings tidak memanggil API setiap pesan', async () => {
  // Kalau setiap pesan masuk memanggil /settings, satu percakapan aktif
  // berarti dua request ke api.php per pesan. Cache dengan TTL supaya
  // settings yang diubah operator tetap terbaca tanpa membanjiri.
  ht.resetCache();

  let panggilan = 0;
  const api = {
    async getAllSettings() { panggilan += 1; return settingAwal; },
  };

  const fakeNow = { t: 0 };
  const deps = {
    now: () => fakeNow.t,
    ttlMs: 60000,
  };

  await ht.loadConfig(api, deps);
  await ht.loadConfig(api, deps);
  await ht.loadConfig(api, deps);
  assert.equal(panggilan, 1, 'tiga panggilan loadConfig, satu request HTTP');

  // Setelah TTL lewat, settings dibaca lagi supaya perubahan operator
  // Eventually terlihat tanpa perlu restart Node.
  fakeNow.t = 61000;
  await ht.loadConfig(api, deps);
  assert.equal(panggilan, 2, 'setelah TTL lewat harus baca lagi');
});

// ===========================================================================
test('settings gagal dibaca tidak membuat bot diam', async () => {
  ht.resetCache();

  let panggilan = 0;
  const api = {
    async getAllSettings() {
      panggilan += 1;
      if (panggilan === 1) throw new Error('api.php tidak terjangkau');
      return settingAwal;
    },
  };

  const deps = { now: () => 0, ttlMs: 60000 };

  const gagal = await ht.loadConfig(api, deps);
  assert.ok(gagal, 'harus tetap mengembalikan config - pakai default');

  // Hasil gagal TIDAK boleh di-cache, supayaastekan dipulihkan pada
  // pesan berikutnya begitu api.php hidup lagi.
  const kedua = await ht.loadConfig(api, deps);
  assert.equal(panggilan, 2, 'kegagalan tidak boleh di-cache');
  assert.equal(kedua.enabled, true);
});

// ===========================================================================
test('balasViaHuman dipakai di ketiga jalur, bukan cuma AI', async () => {
  // Kalau hanya AI yang memakai, rule manual dan menu - yang justru
  // paling sering dikirim - tetap instan. Perbedaan kecepatan antar
  // jalur lebih mencurigakan daripada semuanya konsisten.
  const fs = require('node:fs');
  const path = require('node:path');
  const src = fs.readFileSync(
    path.join(__dirname, '..', '..', 'src', 'whatsapp', 'handler.js'), 'utf8'
  );

  const kirimMentah = src.match(/await sock\.sendMessage\(/g) || [];
  assert.equal(kirimMentah.length, 0,
    'TIDAK BOLEH ada sock.sendMessage langsung di handler. Semua jalur '
    + 'harus lewat balasViaHuman, kalau tidakiov saja yang mendapat '
    + 'efek ketik-manusia dan sisanya terlihat seperti bot');

  assert.match(src, /balasViaHuman/,
    'handler harus memakai pembungkus balasViaHuman');
});