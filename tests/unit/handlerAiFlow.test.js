/**
 * Test alur AI di handler pesan masuk.
 *
 * Test ini butuh seam: handleMessage mengimpor Gateway di baris paling atas,
 * jadi tanpa parameter opsional dia tidak bisa diuji tanpa memalsukan
 * require.cache. Repo ini sudah punya polanya di scheduleDispatcher, jadi
 * handleMessage menerima Gateway sebagai parameter keempat yang defaulted ke
 * instance asli.
 *
 * Yang paling penting diuji di sini bukan "AI jalan", tapi TIDAKNYA jalur lama
 * ikut rusak. Rule manual yang sudah rapi HARUS tetap jalan kalau AI mati,
 * dan tidak boleh jalan dua kali kalau AI menyala. Dua kutu yang paling
 * mahal di fitur ini bukan "AI tidak menjawab", tapi "rule manual ikut hilang".
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const { handleMessage } = require('../../src/whatsapp/handler');
const aiBot = require('../../src/whatsapp/aiBot');

/** Gateway palsu yang mencatat semua panggilan dan mengembalikan hasil tetap. */
function fakeGateway(opts) {
  const o = opts || {};
  const calls = {
    getAiBot: 0, getReplies: 0, reportMessage: [], noteAiHit: 0, settings: 0,
  };
  return {
    calls,
    async getAiBot() {
      calls.getAiBot += 1;
      if (o.aiThrows) return null;
      return o.ai === undefined ? null : o.ai;
    },
    async getReplies() {
      calls.getReplies += 1;
      return o.replies || [];
    },
    /**
     * Ketik-manusia DIMATIKAN di sini dengan sengaja.
     *
     * Semua balasan di handler sekarang lewat balasViaHuman, yang menambah
     * jeda reaksi + ketik beberapa detik. Tanpa baris ini, suite ini
     * berjalan 25 detik dengan semua test tetap hijau - lambatnya tidak
     * terlihat di assertion, hanya di duration_ms.
     *
     * Jalur ketik-manusia sendiri diuji di humanTyping.test.js dengan
     * sleep palsu, jadi tidak ada yang hilang dengan mematikan di sini.
     */
    async getAllSettings() {
      calls.settings += 1;
      return { HUMAN_TYPING: '0' };
    },
    async reportMessage(code, payload) {
      calls.reportMessage.push(payload);
    },
    async noteAiHit() {
      calls.noteAiHit += 1;
    },
  };
}

/** Socket palsu yang mencatat pesan yang benar-benar dikirim. */
function fakeSock() {
  const sent = [];
  return {
    sent,
    user: { id: '628119999999:1@s.whatsapp.net' },
    async sendMessage(jid, content) {
      sent.push({ jid, text: content.text });
    },
  };
}

/** Pesan masuk pribadi. */
function personalMsg(text) {
  return {
    key: { remoteJid: '628123456789@s.whatsapp.net', id: 'WA1', fromMe: false },
    pushName: 'Budi',
    message: { conversation: text },
  };
}

/** Pesan masuk grup. */
function groupMsg(text) {
  return {
    key: { remoteJid: '120363001234567890@g.us', id: 'WA2', fromMe: false, participant: '628123456789@s.whatsapp.net' },
    pushName: 'Budi',
    message: { conversation: text },
  };
}

const AI_OK = {
  enabled: true,
  instruction: 'Kamu admin toko.',
  model: 'gemini-2.5-flash',
  api_key: 'AIzaFAKE0000000000000000',
};

const RULE_MANUAL = [{ id: 7, keyword: 'ping', reply_text: 'pong', match_type: 'exact', is_active: 1 }];

// Cooldown dan breaker aiBot menyimpan state antar pesan. Kalau tidak
// dibersihkan di antara test, satu test bisa membuat test berikutnya gagal
// karena pesan kedua ke chat yang sama masih terkunci.
test.beforeEach(() => { aiBot.resetForTest(); });

// ===========================================================================
// ===========================================================================
test('suite ini tidak boleh menunggu jeda humansimuasi sungguhan', async () => {
  // Penjaga regresi untuk jeda yang muncul tiba-tiba.
  //
  // Semua balasan di handler sudah lewat balasViaHuman, yang menambah
  // beberapa detik jeda nyata. Suite ini pernah berjalan 25 detik dengan
  // SEMUA assertion hijau - tidak ada yang gagal, cuma lambat. Regresi
  // seperti itu lolos karena tidak ada assertion tentang waktu.
  //
  // Test ini tidak mengukur durasi (itu rapuh di CI lambat). Yang diuji
  // adalah penyebabnya: setting ketik-manusia harus mati di fakeGateway.
  const humanTyping = require('../../src/whatsapp/humanTyping');
  humanTyping.resetCache();

  // Dulu diukur dengan Date.now() < 1000. Itu rapuh: suite ini jalan paralel
  // dengan file lain, jadi beban CPU bisa membuatnya gagal tanpa ada jeda
  // sungguhan. Yang diperiksa sekarang penyebabnya langsung: konfigurasi
  // ketik-manusia harus mati, dan kalau itu mati sendHumanLike tidak tidur.
  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });

  await handleMessage('dev1', fakeSock(), personalMsg('ping'), gw);

  assert.equal(gw.calls.settings > 0, true,
    'fakeGateway harus punya getAllSettings, kalau tidak balasViaHuman '
    + 'memakai default dan suite ini diam beberapa detik per balasan');

  const cfg = await humanTyping.loadConfig(gw);
  assert.equal(cfg.enabled, false,
    'HUMAN_TYPING di fakeGateway harus 0. Kalau menyala, setiap balasan di test menunggu jeda sungguhan');
});

test('grup tidak pernah mencoba AI', async () => {
  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
  const sock = fakeSock();

  await handleMessage('dev1', sock, groupMsg('ping'), gw);

  assert.equal(gw.calls.getAiBot, 0, 'grup tidak boleh memanggil endpoint config AI');
  assert.equal(sock.sent.length, 1);
  assert.equal(sock.sent[0].text, 'pong', 'rule manual harus tetap jalan di grup');
});

// ===========================================================================
test('AI berhasil: rule manual TIDAK dipanggil, pesan dikirim sekali', async () => {
  const asli = globalThis.fetch;
  globalThis.fetch = async () => ({
    ok: true,
    json: async () => ({ candidates: [{ content: { parts: [{ text: 'Buka jam 9.' }] } }] }),
  });

  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
  const sock = fakeSock();

  try {
    await handleMessage('dev1', sock, personalMsg('apa kabar'), gw);
  } finally {
    globalThis.fetch = asli;
  }

  assert.equal(gw.calls.getReplies, 1, 'rule dibaca dulu; karena tidak cocok, AI yang menjawab');
  assert.equal(sock.sent.length, 1, 'tepat satu pesan terkirim');
  assert.equal(sock.sent[0].text, 'Buka jam 9.');

  const keluar = gw.calls.reportMessage.filter((m) => m.direction === 'out');
  assert.equal(keluar.length, 1);
  assert.equal(keluar[0].source, 'ai');
  assert.equal(keluar[0].is_reply, 1);
  assert.equal(keluar[0].matched_reply_id, null, 'tidak ada rule yang dicocokkan');
  assert.equal(gw.calls.noteAiHit, 1, 'balasan AI harus tercatat');
});

// ===========================================================================
test('AI gagal: jatuh ke rule manual', async () => {
  const asli = globalThis.fetch;
  globalThis.fetch = async () => ({ ok: false, status: 429, text: async () => 'kuota habis' });

  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
  const sock = fakeSock();

  try {
    await handleMessage('dev1', sock, personalMsg('ping'), gw);
  } finally {
    globalThis.fetch = asli;
  }

  assert.equal(gw.calls.getReplies, 1, 'AI gagal harus jatuh ke rule manual');
  assert.equal(sock.sent.length, 1);
  assert.equal(sock.sent[0].text, 'pong');

  const keluar = gw.calls.reportMessage.filter((m) => m.direction === 'out');
  assert.equal(keluar[0].source, 'bot', 'balasan cadangan tetap bot, bukan ai');
  assert.equal(keluar[0].matched_reply_id, 7, 'harus tetap menunjuk rule yang cocok');
  assert.equal(gw.calls.noteAiHit, 0, 'balasan cadangan tidak dihitung sebagai balasan AI');
});

// ===========================================================================
test('AI tidak aktif: langsung rule manual, tanpa panggilan jaringan', async () => {
  const asli = globalThis.fetch;

  const cases = [
    ['no_owner', { enabled: false, reason: 'no_owner', instruction: 'x', api_key: 'k', model: 'm' }],
    ['no_api_key', { enabled: false, reason: 'no_api_key', instruction: 'x', api_key: '', model: 'm' }],
    ['no_instruction', { enabled: false, reason: 'no_instruction', instruction: '   ', api_key: 'k', model: 'm' }],
    ['disabled tanpa alasan', { enabled: false, instruction: 'x', api_key: 'k', model: 'm' }],
  ];

  const offenders = [];

  for (const [label, ai] of cases) {
    aiBot.resetForTest();
    let dipanggil = false;
    globalThis.fetch = async () => { dipanggil = true; return { ok: true, json: async () => ({}) }; };

    const gw = fakeGateway({ ai, replies: RULE_MANUAL });
    const sock = fakeSock();
    await handleMessage('dev1', sock, personalMsg('ping'), gw);

    assert.equal(sock.sent.length, 1, label + ' harus tetap membalas');
    assert.equal(sock.sent[0].text, 'pong', label + ' harus jatuh ke rule manual');
    if (dipanggil) offenders.push(label);
  }

  globalThis.fetch = asli;
  assert.deepEqual(offenders, [],
    'AI tidak boleh memanggil Gemini: ' + offenders.join(', '));
});

// ===========================================================================
test('pesan tanpa teks tidak pernah menyentuh AI', async () => {
  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
  const sock = fakeSock();

  const stiker = {
    key: { remoteJid: '628123456789@s.whatsapp.net', id: 'WA3', fromMe: false },
    pushName: 'Budi',
    message: { stickerMessage: {} },
  };

  await handleMessage('dev1', sock, stiker, gw);

  assert.equal(gw.calls.getAiBot, 0);
  assert.equal(sock.sent.length, 0);
});

// ===========================================================================
test('pesan dari akun sendiri diabaikan total', async () => {
  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
  const sock = fakeSock();

  const own = personalMsg('ping');
  own.key.fromMe = true;

  await handleMessage('dev1', sock, own, gw);

  assert.equal(gw.calls.getAiBot, 0);
  assert.equal(gw.calls.getReplies, 0);
  assert.equal(sock.sent.length, 0, 'bot tidak boleh membalas pesannya sendiri');
});

// ===========================================================================
test('endpoint config AI yang error tidak mematikan alur', async () => {
  const gw = fakeGateway({ aiThrows: true, replies: RULE_MANUAL });
  const sock = fakeSock();

  await handleMessage('dev1', sock, personalMsg('ping'), gw);

  assert.equal(sock.sent.length, 1);
  assert.equal(sock.sent[0].text, 'pong', 'api.php tidak bisa dihubungi harus jatuh ke rule manual');
});

// ===========================================================================
// ===========================================================================
test('lima kegagalan AI membuka breaker dan AI berhenti dipanggil', async () => {
  // Tanpa test ini, menghapus noteFailure() dari handler tidak mengubah
  // satu pun test yang ada - padahal artinya circuit breaker tidak pernah
  // terbuka, dan setiap pesan masuk akan menunggu timeout 8 detik
  // selamanya. Bot terlihat hidup tapi lambat sekali, tanpa error apa pun.
  const asli = globalThis.fetch;
  let panggilanGemini = 0;
  globalThis.fetch = async () => {
    panggilanGemini += 1;
    return { ok: false, status: 429, text: async () => 'kuota habis' };
  };

  const nomor = ['a', 'b', 'c', 'd', 'e'].map(function (h) { return '62800000' + h + '@s.whatsapp.net'; });

  // Lima pesan dari nomor berbeda: cooldown per chat tidak akan menahan
  // apa pun di sini, jadi satu-satunya pembatas adalah breaker.
  for (let i = 0; i < aiBot.BREAKER_FAILS; i++) {
    const gw = fakeGateway({ ai: AI_OK, replies: [] });
    const sock = fakeSock();
    const msg = personalMsg('apa kabar');
    msg.key.remoteJid = nomor[i];
    await handleMessage('dev1', sock, msg, gw);
  }

  assert.equal(panggilanGemini, aiBot.BREAKER_FAILS,
    'lima pesan pertama harus benar-benar memanggil Gemini');

// Pesan berikutnya dari nomor yang BELUM dipakai: kalau nomor yang sama
// dipakai lagi, cooldown yang menahannya, bukan breaker, dan test ini
// akan hijau untuk alasan yang salah.
panggilanGemini = 0;
const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
const sock = fakeSock();
const msg = personalMsg('ping');
msg.key.remoteJid = '62800000z@s.whatsapp.net';
await handleMessage('dev1', sock, msg, gw);

  globalThis.fetch = asli;

  assert.equal(panggilanGemini, 0, 'setelah breaker terbuka, Gemini tidak boleh dipanggil');
  assert.equal(sock.sent.length, 1, 'rule manual tetap menjawab');
  assert.equal(sock.sent[0].text, 'pong');
});

test('pesan masuk tetap tercatat walau AI tidak dipakai', async () => {
  const gw = fakeGateway({ ai: AI_OK, replies: [] });
  const sock = fakeSock();

  const asli = globalThis.fetch;
  globalThis.fetch = async () => ({ ok: true, json: async () => ({ candidates: [] }) });
  try {
    await handleMessage('dev1', sock, personalMsg('apa kabar'), gw);
  } finally {
    globalThis.fetch = asli;
  }

  const masuk = gw.calls.reportMessage.filter((m) => m.direction === 'in');
  assert.equal(masuk.length, 1, 'penyimpanan riwayat tidak boleh bergantung pada AI');
  assert.equal(sock.sent.length, 0, 'respons kosong harus dianggap gagal, bukan terkirim');
});
// ===========================================================================
// Bot hanya membalas lewat rule. Tanpa rule AI maupun manual yang aktif,
// tidak ada balasan otomatis apa pun - termasuk menu bawaan (halo/menu).
// ===========================================================================
test('tanpa rule apa pun, "halo" dan "menu" tidak dibalas', async () => {
  for (const teks of ['halo', 'menu', '0']) {
    const gw = fakeGateway({ ai: null, replies: [] });
    const sock = fakeSock();
    await handleMessage('dev1', sock, personalMsg(teks), gw);
    assert.equal(sock.sent.length, 0, '"' + teks + '" tidak boleh dibalas tanpa rule');
  }
});

test('rule manual nonaktif tidak dipakai untuk membalas', async () => {
  const nonaktif = [{ id: 9, keyword: 'ping', reply_text: 'pong', match_type: 'exact', is_active: 0 }];
  const gw = fakeGateway({ ai: null, replies: nonaktif });
  const sock = fakeSock();
  await handleMessage('dev1', sock, personalMsg('ping'), gw);
  assert.equal(sock.sent.length, 0, 'rule yang dinonaktifkan tidak boleh membalas');
});

// Rule manual menang atas AI: kalau kata kunci cocok, AI tidak dipanggil sama sekali.
test('kata kunci rule manual cocok: dibalas dari rule, AI tidak dipanggil', async () => {
  const asli = globalThis.fetch;
  let panggilanGemini = 0;
  globalThis.fetch = async () => { panggilanGemini += 1; return { ok: true, json: async () => ({ candidates: [{ content: { parts: [{ text: 'AI' }] } }] }) }; };
  const gw = fakeGateway({ ai: AI_OK, replies: RULE_MANUAL });
  const sock = fakeSock();
  try {
    await handleMessage('dev1', sock, personalMsg('ping'), gw);
  } finally {
    globalThis.fetch = asli;
  }
  assert.equal(panggilanGemini, 0, 'AI tidak boleh dipanggil untuk pesan yang cocok rule manual');
  assert.equal(sock.sent.length, 1);
  assert.equal(sock.sent[0].text, 'pong');
  const keluar = gw.calls.reportMessage.filter((m) => m.direction === 'out');
  assert.equal(keluar[0].source, 'bot');
  assert.equal(keluar[0].matched_reply_id, 7);
});
