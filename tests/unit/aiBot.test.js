/**
 * Test modul AI BOT (src/whatsapp/aiBot.js).
 *
 * Yang diuji di sini adalah PERILAKU, bukan panggilan Gemini sungguhan.
 * Modul ini deciding apakah AI boleh menjawab, apa yang dikirim ke Gemini,
 * dan bagaimana balasannya dibersihkan - dan ketiganya bisa diuji tanpa
 * jaringan dengan menyuntik globalThis.fetch sementara.
 *
 * Tiga hal di modul ini yang paling mudah rusak kalau tidak dijaga:
 *
 *   1. COOLDOWN. Tanpa itu, orang yang nge-spam "halo" memicu beberapa
 *      panggilan Gemini sekaligus dan beberapa pesan keluar dalam hitungan
 *      detik. Itu pemborosan kuota sekaligus pola paling mudah bikin
 *      nomor kena ban.
 *   2. CIRCUIT BREAKER. Kalau API key salah, setiap pesan masuk akan
 *      menunggu timeout penuh sebelum gagal. Bot jadi lambat dan log penuh.
 *   3. MAAF: cooldown harus DITULIS saat memutuskan, bukan hanya dibaca.
 *      Kalau hanya dibaca, spam tetap menembus setiap kali breaker kedip.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const aiBot = require('../../src/whatsapp/aiBot');

/** Config yang lolos semua pemeriksaan. */
function goodConfig(extra) {
  return Object.assign({
    enabled: true,
    instruction: 'Kamu adalah admin toko.',
    model: 'gemini-2.5-flash',
    api_key: 'AIzaTESTKEY000000000000000',
  }, extra || {});
}

/** Ganti fetch global sebentar, lalu putuskan lagi. */
function withFetch(t, impl) {
  const asli = globalThis.fetch;
  globalThis.fetch = impl;
  t.after(() => { globalThis.fetch = asli; });
}

// ===========================================================================
test('isEligible - chat grup selalu ditolak', async (t) => {
  await t.test('grup ditolak walau config sempurna', () => {
    const r = aiBot.isEligible({
      isGroup: true, config: goodConfig(), chatJid: '120363@g.us', now: Date.now(),
    });
    assert.equal(r.ok, false);
    assert.equal(r.reason, 'group');
  });

  await t.test('grup tidak pernah menyentuh cooldown', () => {
    // Kalau cooldown terpasang untuk chat ini, pemanggilan kedua untuk
    // chat pribadi di JID yang sama harus tetap ditolak - dan itu diperiksa
    // di test cooldown, bukan di sini.
    const jid = '120363@g.us';
    aiBot.resetForTest();
    aiBot.isEligible({ isGroup: true, config: goodConfig(), chatJid: jid, now: Date.now() });
    const pribadi = aiBot.isEligible({
      isGroup: false, config: goodConfig(), chatJid: jid, now: Date.now(),
    });
    assert.equal(pribadi.ok, true, 'grup tidak boleh memasang cooldown untuk chat pribadi');
  });
});

// ===========================================================================
test('isEligible - config yang tidak bisa dipakai', () => {
  aiBot.resetForTest();

  const cases = [
    ['config null', null, 'no_config'],
    ['enabled false', goodConfig({ enabled: false }), 'disabled'],
    ['reason dari server', goodConfig({ enabled: false, reason: 'no_owner' }), 'no_owner'],
    ['rule kosong', goodConfig({ instruction: '   ' }), 'no_instruction'],
    ['kunci kosong', goodConfig({ api_key: '' }), 'no_api_key'],
  ];

  for (const [label, config, reason] of cases) {
    const r = aiBot.isEligible({
      isGroup: false, config, chatJid: '62811@s.whatsapp.net', now: Date.now(),
    });
    assert.equal(r.ok, false, label + ' harus ditolak');
    assert.equal(r.reason, reason, label + ' harus alasan ' + reason);
  }
});

// ===========================================================================
test('cooldown per chat', async (t) => {
  await t.test('pesan kedua dalam 10 detik ditolak', () => {
    aiBot.resetForTest();
    const ctx = {
      isGroup: false, config: goodConfig(),
      chatJid: '62811@s.whatsapp.net', now: 1_000_000,
    };
    assert.equal(aiBot.isEligible(ctx).ok, true, 'pesan pertama boleh');
    assert.equal(aiBot.isEligible(ctx).ok, false, 'pesan kedua ditolak');
  });

  await t.test('setelah 10 detik boleh lagi', () => {
    aiBot.resetForTest();
    const jid = '62811@s.whatsapp.net';
    const t0 = 1_000_000;
    assert.equal(aiBot.isEligible({ isGroup: false, config: goodConfig(), chatJid: jid, now: t0 }).ok, true);
    const r = aiBot.isEligible({
      isGroup: false, config: goodConfig(),
      chatJid: jid, now: t0 + aiBot.COOLDOWN_MS,
    });
    assert.equal(r.ok, true, 'tepat di batas cooldown harus boleh');
  });

  await t.test('cooldown per chat, bukan global', () => {
    aiBot.resetForTest();
    const now = 1_000_000;
    assert.equal(aiBot.isEligible({
      isGroup: false, config: goodConfig(), chatJid: '62811@s.whatsapp.net', now,
    }).ok, true);
    const lain = aiBot.isEligible({
      isGroup: false, config: goodConfig(), chatJid: '62822@s.whatsapp.net', now,
    });
    assert.equal(lain.ok, true, 'nomor lain tidak boleh ikut terkunci');
  });

  await t.test('pesan yang DITOLAK cooldown tidak memasang ulang cooldown', () => {
    // Kalau penolakan ikut memperpanjang cooldown, orang yang spam tiap
    // 5 detik akan terkunci selamanya: setiap percobaan memperpanjang
    // sendiri. Ini persis kebalikan dari yang diinginkan.
    aiBot.resetForTest();
    const jid = '62811@s.whatsapp.net';
    const t0 = 1_000_000;
    aiBot.isEligible({ isGroup: false, config: goodConfig(), chatJid: jid, now: t0 });
    for (let i = 1; i <= 5; i++) {
      aiBot.isEligible({
        isGroup: false, config: goodConfig(), chatJid: jid, now: t0 + i * 1000,
      });
    }
    const setelah = aiBot.isEligible({
      isGroup: false, config: goodConfig(), chatJid: jid, now: t0 + aiBot.COOLDOWN_MS,
    });
    assert.equal(setelah.ok, true, 'harus boleh tepat di batas awal cooldown');
  });
});

// ===========================================================================
test('circuit breaker', async (t) => {
  await t.test('5 kegagalan berturut-turut membuka breaker', () => {
    aiBot.resetForTest();
    for (let i = 0; i < aiBot.BREAKER_FAILS; i++) aiBot.noteFailure();
    const r = aiBot.isEligible({
      isGroup: false, config: goodConfig(), chatJid: '62811@s.whatsapp.net', now: Date.now(),
    });
    assert.equal(r.ok, false);
    assert.equal(r.reason, 'breaker_open');
  });

  await t.test('breaker menutup setelah 10 menit', () => {
    aiBot.resetForTest();
    for (let i = 0; i < aiBot.BREAKER_FAILS; i++) aiBot.noteFailure();
    const cooldownSelesai = Date.now() + aiBot.BREAKER_MS;
    const r = aiBot.isEligible({
      isGroup: false, config: goodConfig(),
      chatJid: '62833@s.whatsapp.net', now: cooldownSelesai,
    });
    assert.equal(r.ok, true, 'setelah 10 menit AI dicoba lagi tanpa restart Node');
  });

  await t.test('satu sukses mereset hitungan kegagalan', () => {
    aiBot.resetForTest();
    for (let i = 0; i < aiBot.BREAKER_FAILS - 1; i++) aiBot.noteFailure();
    aiBot.noteSuccess();
    for (let i = 0; i < aiBot.BREAKER_FAILS - 1; i++) aiBot.noteFailure();
    const r = aiBot.isEligible({
      isGroup: false, config: goodConfig(), chatJid: '62844@s.whatsapp.net', now: Date.now(),
    });
    assert.equal(r.ok, true, 'hitungannya harus mulai lagi dari nol');
  });
});

// ===========================================================================
test('buildPrompt', async (t) => {
  await t.test('rule dan pesan masuk ke prompt', () => {
    const p = aiBot.buildPrompt('Kamu admin toko jam 9-21.', 'Buka jam berapa?');
    assert.ok(p.system.includes('Kamu admin toko jam 9-21.'));
    assert.ok(p.user.includes('Buka jam berapa?'));
  });

  await t.test('system prompt memaksa Bahasa Indonesia', () => {
    const p = aiBot.buildPrompt('Rule apa saja.', 'Halo');
    assert.ok(/Bahasa Indonesia/i.test(p.system));
  });

  await t.test('rule panjang TIDAK ikut dipotong', () => {
    // Kalau rule dipotong ke MAX_REPLY_CHARS, operator menulis aturan
    // panjang lalu tidak pernah sampai ke Gemini, tanpa laporan sama sekali.
    const rule = 'R'.repeat(4000);
    const p = aiBot.buildPrompt(rule, 'Halo');
    assert.equal((p.system.match(/R/g) || []).length, 4000,
      'seluruh rule harus utuh di prompt');
  });
});

// ===========================================================================
test('cleanReply', async (t) => {
  await t.test('markdown dibuang', () => {
    assert.equal(aiBot.cleanReply('**tebal** dan _miring_'), 'tebal dan miring');
  });

  await t.test('garis bawah di dalam kata tidak dirusak', () => {
    // snake_case harus tetap snake_case. Menghapus semua underscore akan
    // mengubah nama kolom, nama file, atau handle yang dikirim AI.
    assert.equal(aiBot.cleanReply('cek kolom user_name sekarang'), 'cek kolom user_name sekarang');
  });

  await t.test('blok kode dibuang', () => {
    assert.equal(aiBot.cleanReply('lihat:\n```js\nconst a = 1;\n```\nOKE'), 'lihat: OKE');
  });

  await t.test('balasan kosong jadi string kosong', () => {
    assert.equal(aiBot.cleanReply(''), '');
    assert.equal(aiBot.cleanReply(null), '');
  });

  await t.test('dipotong tepat 4000 karakter', () => {
    const panjang = aiBot.cleanReply('x'.repeat(5000));
    assert.equal(panjang.length, aiBot.MAX_REPLY_CHARS);
  });

  await t.test('spasi berlebih dirapikan', () => {
    assert.equal(aiBot.cleanReply('  halo   dunia \n\n '), 'halo dunia');
  });
});

// ===========================================================================
test('askGemini', async (t) => {
  const url = 'https://generativelanguage.googleapis.com/v1beta/models/'
    + 'gemini-2.5-flash:generateContent';

  await t.test('respons normal menghasilkan teks', async () => {
    aiBot.resetForTest();
    let dipanggil = null;
    withFetch(t, async (u, opt) => {
      dipanggil = { u, opt };
      return {
        ok: true,
        json: async () => ({
          candidates: [{ content: { parts: [{ text: 'Buka jam 9.' }] } }],
        }),
      };
    });

    const r = await aiBot.askGemini(goodConfig(), 'Buka jam berapa?');
    assert.equal(r.ok, true);
    assert.equal(r.text, 'Buka jam 9.');
    assert.ok(dipanggil.u.startsWith(url), 'harus memanggil model yang dikunci spec');
    assert.equal(dipanggil.opt.headers['x-goog-api-key'], goodConfig().api_key);
  });

  await t.test('generationConfig dikunci: temperature 0.4, maxOutputTokens 500', async () => {
    aiBot.resetForTest();
    let body = null;
    withFetch(t, async (u, opt) => {
      body = JSON.parse(opt.body);
      return {
        ok: true,
        json: async () => ({ candidates: [{ content: { parts: [{ text: 'ok' }] } }] }),
      };
    });

    await aiBot.askGemini(goodConfig(), 'Halo');
    assert.equal(body.generationConfig.temperature, 0.4);
    assert.equal(body.generationConfig.maxOutputTokens, 500);
  });

  await t.test('respons 200 tanpa kandidat dianggap gagal', async () => {
    aiBot.resetForTest();
    withFetch(t, async () => ({ ok: true, json: async () => ({ candidates: [] }) }));
    const r = await aiBot.askGemini(goodConfig(), 'Halo');
    assert.equal(r.ok, false, 'AI yang tidak menjawab harus jatuh ke rule manual');
  });

  await t.test('respons 400 dan 429 dianggap gagal', async () => {
    for (const code of [400, 401, 429, 500]) {
      aiBot.resetForTest();
      withFetch(t, async () => ({ ok: false, status: code, text: async () => 'error' }));
      const r = await aiBot.askGemini(goodConfig(), 'Halo');
      assert.equal(r.ok, false, 'status ' + code + ' harus gagal');
      assert.ok(String(r.error).includes(String(code)), 'error harus menyebut status ' + code);
    }
  });

  await t.test('koneksi gagal dianggap gagal', async () => {
    aiBot.resetForTest();
    withFetch(t, async () => { throw new Error('ECONNREFUSED'); });
    const r = await aiBot.askGemini(goodConfig(), 'Halo');
    assert.equal(r.ok, false);
  });

  await t.test('kunci kosong tidak pernah dikirim ke Gemini', async () => {
    aiBot.resetForTest();
    let dipanggil = false;
    withFetch(t, async () => { dipanggil = true; return { ok: true, json: async () => ({}) }; });
    const r = await aiBot.askGemini(goodConfig({ api_key: '' }), 'Halo');
    assert.equal(r.ok, false);
    assert.equal(dipanggil, false, 'tanpa kunci tidak boleh ada request sama sekali');
  });
});