/**
 * Klien Gemini untuk WA BOT.
 *
 * Modul ini sengaja dipisah dari handler.js supaya semua yang bisa salah
 * diuji tanpa jaringan: apakah AI BOLEH menjawab, apa yang dikirim ke
 * Gemini, dan bagaimana balasannya dibersihkan.
 *
 * Empat pengaman di sini, semuanya lahir dari kegagalan nyata:
 *
 *   COOLDOWN_MS   Tanpa ini, orang yang nge-spam "halo" memicu beberapa
 *                 panggilan API sekaligus dan beberapa pesan keluar dalam
 *                 hitungan detik. Itu pemborosan kuota sekaligus pola
 *                 paling mudah bikin nomor kena ban.
 *   BREAKER       Kalau API key salah, setiap pesan masuk menunggu timeout
 *                 penuh sebelum gagal. Bot jadi lambat dan log penuh.
 *                 Setelah 10 menit AI dicoba lagi, jadi memperbaiki key
 *                 tidak butuh restart Node.
 *   TIMEOUT_MS    8 detik, bukan 15. Gemini biasanya menjawab dalam 1-3
 *                 detik; 15 detik terasa seperti kegagalan dan membuat
 *                 balasan rule manual yang jatuh ke cadangan datang
 *                 sangat terlambat.
 *   MAX_REPLY_CHARS  WhatsApp memotong sendiri di sekitar angka ini, jadi
 *                 lebih baik kita yang memotong.
 */

'use strict';

const COOLDOWN_MS = 10000;
const BREAKER_FAILS = 5;
const BREAKER_MS = 600000;
const MAX_REPLY_CHARS = 4000;
const TIMEOUT_MS = 12000;

const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

/** Aturan tetap yang menyertai rule operator di system prompt. */
const SYSTEM_RULES = [
  'Kamu adalah asisten WhatsApp yang menjawab pesan pelanggan.',
  'Selalu jawab dalam Bahasa Indonesia.',
  'Jawab dalam 1 sampai 3 kalimat. Jangan panjang-panjang.',
  'Jangan pernah bertanya balik nama orang yang menghubungi.',
  'Jangan mengatakan bahwa kamu tidak bisa membantu. Kalau memang tidak tahu,',
  'katakan kamu tidak tahu dan saran siapa yang bisa membantu.',
  'Jangan memakai markdown, asterisk, backtick, atau daftar bernomor.',
  'Jangan membalas dengan pertanyaan jika tidak ada yang perlu dikonfirmasi.',
].join('\n');

/** chatJid -> waktu (ms) balasan AI terakhir yang dikirim. */
const cooldowns = new Map();

let breakerFails = 0;
let breakerUntil = 0;

/**
 * Apakah AI boleh menjawab pesan ini?
 *
 * @param {{isGroup:boolean, config:object|null, chatJid:string, now:number}} ctx
 * @returns {{ok:boolean, reason:string|null}}
 */
function isEligible(ctx) {
  const c = ctx || {};
  const now = typeof c.now === 'number' ? c.now : Date.now();

  // Grup dicek lebih dulu supaya endpoint config AI tidak ikut dipanggil
  // untuk pesan grup. Bot yang menembak balasan ke semua orang di grup
  // adalah cara tercepat untuk kena ban.
  if (c.isGroup) return { ok: false, reason: 'group' };

  const cfg = c.config;
  if (!cfg) return { ok: false, reason: 'no_config' };
  if (!cfg.enabled) {
    // Server sudah menjelaskan kenapa tidak aktif (no_owner, no_api_key,
    // dan seterusnya). Alasan itu lebih berguna daripada 'disabled' generik.
    return { ok: false, reason: cfg.reason || 'disabled' };
  }
  if (!String(cfg.instruction || '').trim()) return { ok: false, reason: 'no_instruction' };
  if (!String(cfg.api_key || '').trim()) return { ok: false, reason: 'no_api_key' };

  if (breakerUntil > now) return { ok: false, reason: 'breaker_open' };

  const last = cooldowns.get(c.chatJid);
  if (typeof last === 'number' && now - last < COOLDOWN_MS) {
    // Penting: cooldown TIDAK ditulis ulang di sini. Kalau penolakan ikut
    // memperpanjang, orang yang spam tiap 5 detik terkunci selamanya karena
    // setiap percobaannya memperpanjang sendiri.
    return { ok: false, reason: 'cooldown' };
  }

  // Ditulis hanya setelah semua pemeriksaan lolos, supaya cooldown benar-benar
  // berarti "jarak antar dua balasan yang benar-benar terkirim".
  cooldowns.set(c.chatJid, now);

  return { ok: true, reason: null };
}

/**
 * Susun system prompt dan user content.
 *
 * Rule operator TIDAK pernah dipotong. Memotongnya berarti operator menulis
 * aturan panjang lalu diam-diam tidak pernah sampai ke Gemini, tanpa laporan
 * apa pun di layar.
 */
function buildPrompt(instruction, text) {
  return {
    system: String(instruction || '').trim() + '\n\n' + SYSTEM_RULES,
    user: String(text || '').trim(),
  };
}

/** Buang sisa markdown dan potong ke batas panjang WhatsApp. */
function cleanReply(raw) {
  let s = String(raw == null ? '' : raw);

  s = s.replace(/```[\s\S]*?```/g, ' ');
  s = s.replace(/\*\*/g, '').replace(/\*/g, '').replace(/__/g, '');
  s = s.replace(/(^|\s)_([^_\n]+)_/g, '$1$2');
  s = s.replace(/(^|\s)`([^`]*)`/g, '$1$2');
  s = s.replace(/\s+/g, ' ').trim();

  if (s.length > MAX_REPLY_CHARS) {
    s = s.slice(0, MAX_REPLY_CHARS - 1) + '…';
  }
  return s;
}

/**
 * Tanya Gemini satu pertanyaan.
 *
 * fetch global dipakai langsung, bukan lewat parameter. Kalau fetch
 * itu dijadikan parameter opsional, satu pemanggil yang lupa menyalakannya
 * akan menembak API sungguhan dari produksi. Test menyuntik
 * globalThis.fetch sementara.
 *
 * @returns {Promise<{ok:boolean, text:string, error:string}>}
 */
async function askGemini(config, text) {
  const cfg = config || {};
  const key = String(cfg.api_key || '').trim();

  if (!key) return { ok: false, text: '', error: 'no_api_key' };

  const prompt = buildPrompt(cfg.instruction, text);
  const model = String(cfg.model || 'gemini-3.5-flash-lite');
  const url = API_BASE + model + ':generateContent';

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);

  try {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'x-goog-api-key': key,
      },
      body: JSON.stringify({
        systemInstruction: { parts: [{ text: prompt.system }] },
        contents: [{ role: 'user', parts: [{ text: prompt.user }] }],
        generationConfig: {
          temperature: 0.4,
          maxOutputTokens: 500,
        },
      }),
      signal: controller.signal,
    });

    if (!res.ok) {
      return { ok: false, text: '', error: 'HTTP ' + res.status };
    }

    const json = await res.json();
    const parts = json && json.candidates && json.candidates[0]
      && json.candidates[0].content && json.candidates[0].content.parts;

    const raw = parts && parts[0] ? parts[0].text : '';
    const cleaned = cleanReply(raw);

    // AI yang tidak menjawab harus diperlakukan sebagai kegagalan, supaya
    // rule manual sempat menjawab. Membiarkan string kosong terkirim sama
    // sekali lebih buruk daripada tidak menjawab.
    if (!cleaned) return { ok: false, text: '', error: 'empty_reply' };

    return { ok: true, text: cleaned, error: '' };
  } catch (e) {
    const name = e && e.name === 'AbortError' ? 'timeout' : 'network';
    return { ok: false, text: '', error: name };
  } finally {
    clearTimeout(timer);
  }
}

function noteSuccess() {
  breakerFails = 0;
  breakerUntil = 0;
}

function noteFailure() {
  breakerFails += 1;
  if (breakerFails >= BREAKER_FAILS) {
    breakerUntil = Date.now() + BREAKER_MS;
  }
}

/** Bersihkan state in-memory. Dipakai test, tidak dipakai produksi. */
function resetForTest() {
  cooldowns.clear();
  breakerFails = 0;
  breakerUntil = 0;
}

module.exports = {
  COOLDOWN_MS,
  BREAKER_FAILS,
  BREAKER_MS,
  MAX_REPLY_CHARS,
  TIMEOUT_MS,
  isEligible,
  buildPrompt,
  cleanReply,
  askGemini,
  noteSuccess,
  noteFailure,
  resetForTest,
};