/**
 * Ketik-manusia:jx_induk "sedang mengetik..." + jeda realistis sebelum kirim.
 *
 * Masalah yang diselesaikan:
 *
 *   Ketiga jalur balasan di handler.js mengirim pesan dengan
 *   `await sock.sendMessage(...)` tepat setelah pesan masuk diproses.
 *   Balasan tiba dalam ~80 milidetik, dan itu sinyal bot paling mencolok
 *   yang ada. Jeda antar pesan yang sudah ada di worker (MESSAGE_DELAY_MIN
 *   / MAX) tidak menolong di sini - itu jeda antar pesan broadcast, bukan
 *   jeda sebelum membalas.
 *
 * Urutan yang ditiru orang sungguhan:
 *
 *   1. Reaksi   - baca pesan, lalu memutuskan untuk membalas (0,8-2,5 dtk)
 *   2. Ketik    - "sedang mengetik..." muncul selama waktu mengetik teks
 *   3. Kirim
 *   4. Berhenti - presence kembali available
 *
 * Catatan jujur soal "anti ban":
 *
 *   Yang menurunkan risiko adalah JEDA SEBELUM KIRIM. Indikator
 *   "sedang mengetik..." hanya dilihat lawan bicara di layarnya; tidak
 *   ada yang dikirim ke server WhatsApp untuk keperluan itu. Jadi
 *   modul ini bukan penyembuh ban, cuma mengurangi salah satu sinyal bot
 *   yang paling keras.
 *
 * Module terpisah dari handler.js karena handler sudah Orchestrator
 * keputusan (pakai AI atau rule), sedangkan modul ini hanya soal waktu
 * dan presence.
 */

'use strict';

// Batas atas keras dari sisi WhatsApp: indikator composing hilang
// sendiri sekitar 25 detik. Setelah itu yang tersisa cuma jeda panjang
// tanpa ada alasan yang terlihat - justru lebih mencurigakan.
const PLAFON_TYPIUM_MS = 25000;

// Default kalau setting belum ada atau tidak terbaca. Default-nya AKTIF:
// kalau modul ini gagal total, perilaku sebelumnya (balasan instan) yang
// muncul, dan itu yang tidak kita mau.
const DEFAULT = {
  reactionMin: 800,
  reactionMax: 2500,
  typingMin: 1200,
  typingMax: 25000,
  charMsMin: 40,
  charMsMax: 70,
};

const DEFAULT_TTL_MS = 60000;

/**
 * Ubah nilai setting jadi angka yang aman.
 *
 * Settings datang dari api.php sebagai string, dan bisa berisi apa saja
 * kalau ada yang salah edit di dashboard. Semua nilai yang bukan angka
 * finite atau negatif jatuh ke `fallback` - bukan NaN, karena NaN yang
 * masuk ke setTimeout() berarti timer yang tidak pernah dipanggil.
 *
 * @param {unknown} value
 * @param {number} fallback
 * @returns {number}
 */
function toMs(value, fallback) {
  const n = Number(value);
  if (!Number.isFinite(n) || n < 0) return fallback;
  return Math.min(PLAFON_TYPIUM_MS, Math.round(n));
}

/**
 * Baca setting dashboard jadi config yang siap pakai.
 *
 * @param {Record<string, unknown>|null|undefined} settings
 * @returns {{
 *   enabled: boolean, reactionMin: number, reactionMax: number,
 *   typingMin: number, typingMax: number,
 *   charMsMin: number, charMsMax: number
 * }}
 */
function resolveConfig(settings) {
  const s = settings && typeof settings === 'object' ? settings : {};

  const enabled = String(s.HUMAN_TYPING === undefined ? '1' : s.HUMAN_TYPING) === '1';

  let reactionMin = toMs(s.HUMAN_REACTION_MIN_MS, DEFAULT.reactionMin);
  let reactionMax = toMs(s.HUMAN_REACTION_MAX_MS, DEFAULT.reactionMax);
  let typingMin = toMs(s.HUMAN_TYPING_MIN_MS, DEFAULT.typingMin);
  let typingMax = toMs(s.HUMAN_TYPING_MAX_MS, DEFAULT.typingMax);
  const charMsMin = toMs(s.HUMAN_TYPING_CHAR_MS_MIN, DEFAULT.charMsMin);
  const charMsMax = toMs(s.HUMAN_TYPING_CHAR_MS_MAX, DEFAULT.charMsMax);

  // Setting bisa terbalik karena operator salah ketik di dashboard.
  // Kita yang menukar - bukan menolak, karena itu akan mengembalikan
  // semua orang ke default tanpa memberitahu apa pun.
  if (reactionMin > reactionMax) {
    const t = reactionMin; reactionMin = reactionMax; reactionMax = t;
  }
  if (typingMin > typingMax) {
    const t = typingMin; typingMin = typingMax; typingMax = t;
  }

  return {
    enabled,
    reactionMin,
    reactionMax,
    typingMin,
    typingMax,
    charMsMin: Math.min(charMsMin, charMsMax),
    charMsMax: Math.max(charMsMin, charMsMax),
  };
}

/**
 * Jeda "reaksi": waktu baca pesan dan memutuskan akan membalas.
 *
 * @param {object} cfg
 * @param {() => number} [rand]
 * @returns {number} milidetik
 */
function pickReactionMs(cfg, rand) {
  const r = (rand || Math.random)();
  const span = cfg.reactionMax - cfg.reactionMin;
  return Math.round(cfg.reactionMin + span * r);
}

/**
 * Lamanya "sedang mengetik..." sebelum pesan dikirim.
 *
 * Dihitung dari panjang teks, seperti kecepatan mengetik orang: sekitar
 * 40-70 ms per karakter. Hasilnya tetap dijepit antara typingMin dan
 * typingMax supaya pesan pendek pun terasa manusia, dan teks sangat
 * panjang tidak membuat indikator hilang sebelum pesan dikirim.
 *
 * @param {string} text
 * @param {object} cfg
 * @param {() => number} [rand]
 * @returns {number} milidetik
 */
function pickTypingMs(text, cfg, rand) {
  const panjang = typeof text === 'string' ? text.length : 0;
  const r = (rand || Math.random)();
  const perChar = cfg.charMsMin + (cfg.charMsMax - cfg.charMsMin) * r;

  const target = perChar * panjang;
  return Math.round(Math.min(cfg.typingMax, Math.max(cfg.typingMin, target)));
}

// ---- cache settings -------------------------------------------------------
// Tanpa cache, setiap pesan masuk memanggil /settings ke api.php. Satu
// percakapan aktif berarti request tambahan di setiap pesan. TTL 60 detik
// cukup buat perubahan operator cepat terbaca tanpa membanjiri api.php.

let cache = { at: 0, config: null };

/**
 * Ambil config dari api.php, dengan cache ber-TTL.
 *
 * Hasil GAGAL sengaja tidak di-cache: kalau api.php sedang mati, satu
 * pesan berikutnya harus langsung mencoba lagi. Kalau kegagalannya
 * disimpan 60 detik, seluruh bot diam selama itu.
 *
 * @param {{getAllSettings: () => Promise<object|null>}} api
 * @param {{now?: () => number, ttlMs?: number}} [deps]
 * @returns {Promise<object>}
 */
async function loadConfig(api, deps) {
  const d = deps || {};
  const now = d.now || Date.now;
  const ttl = typeof d.ttlMs === 'number' ? d.ttlMs : DEFAULT_TTL_MS;

  if (cache.config && now() - cache.at < ttl) return cache.config;

  let settings = null;
  try {
    settings = await api.getAllSettings();
  } catch (e) {
    // Default dipakai, dan TIDAK dicache. Pesan berikutnya coba lagi.
    return resolveConfig(null);
  }

  const config = resolveConfig(settings);
  cache = { at: now(), config };
  return config;
}

/** Bersihkan cache. Hanya untuk test. */
function resetCache() {
  cache = { at: 0, config: null };
}

/** Ejecutori sleep yang bisa disuntik ke test. */
function sleepBawaan(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

/**
 * Kirim satu balasan dengan gaya mengetik manusia.
 *
 * Kegagalan presence TIDAK boleh menggagalkan pengiriman: presence tidak
 * didukung untuk chat @lid dan sebagian grup, dan operator tidak boleh
 * kehilangan balasan hanya karena indikatornya tidak bisa ditampilkan.
 *
 * @param {{sendPresenceUpdate: Function, sendMessage: Function}} sock
 * @param {string} jid
 * @param {string} text
 * @param {object} cfg hasil resolveConfig()
 * @param {{sleep?: Function, rand?: () => number}} [deps]
 * @returns {Promise<{sent: boolean, waitedMs: number}>}
 */
async function sendHumanLike(sock, jid, text, cfg, deps) {
  const d = deps || {};
  const sleep = d.sleep || sleepBawaan;

  // Dimatikan operator: kirim langsung, tanpa jeda dan tanpa presence.
  // Jalur ini harus persis seperti perilaku lama.
  if (!cfg.enabled) {
    await sock.sendMessage(jid, { text });
    return { sent: true, waitedMs: 0 };
  }

  const rand = d.rand;
  const reaksi = pickReactionMs(cfg, rand);
  const ketik = pickTypingMs(text, cfg, rand);

  await sleep(reaksi);

  // composingShown dipakai supaya failure di tengah jalan tidak
  // menggagalkan yang sudah berjalan.
  try {
    await sock.sendPresenceUpdate('composing', jid);
  } catch (e) {
    // Diabaikan: chat ini mungkin @lid / grup yang tidak mendukung.
  }

  await sleep(ketik);

  // Kirim DULU, tutup presence SESUDAH. Kalau dibalik, lawan bicara
  // melihat "mengetik" masih aktif padahal pesannya sudah sampai.
  await sock.sendMessage(jid, { text });

  try {
    await sock.sendPresenceUpdate('available', jid);
  } catch (e) {
    // Diabaikan. Pesan sudah terkirim; tidak ada yang bisa diperbaiki.
  }

  return { sent: true, waitedMs: reaksi + ketik };
}

module.exports = {
  resolveConfig,
  pickReactionMs,
  pickTypingMs,
  loadConfig,
  resetCache,
  sendHumanLike,
  PLAFON_TYPIUM_MS,
  DEFAULT,
  DEFAULT_TTL_MS,
};