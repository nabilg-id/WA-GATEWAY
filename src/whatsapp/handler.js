/**
 * Handler pesan masuk Baileys.
 *
 * Alur:
 *   1. Pesan masuk -> normalisasi jadi { sender_jid, chat_jid, text, ... }
 *   2. Laporkan ke api.php (/gateway/events/message) -> tersimpan di messages
 *   3. Kontak auto-upsert dari pesan masuk (di sisi api.php)
 *   4. Chat pribadi: coba AI dulu (WA BOT). Kalau AI tidak bisa
 *      menjawab, alur turun ke rule manual seperti biasa
 *   5. Ambil rule balasan dari api.php (/gateway/replies/<code>)
 *   6. Kalau ada match (keyword + jam aktif) -> balas + lapor sebagai 'is_reply'
 *
 * Logika pencocokan rule tetap di Node (JS string compare), bukan SQL,
 * supaya match_type 'contains' tetap fleksibel dan tidak membebani DB.
 *
 * Gateway bisa di-inject lewat parameter keempat supaya handleMessage
 * bisa diuji tanpa HTTP sungguhan. Repo ini sudah punya pola yang sama di
 * scheduleDispatcher. Semua pemanggil lama tidak berubah karena
 * parameternya opsional.
 */

const { Gateway } = require('../gateway/client');
const aiBot = require('./aiBot');
const menuFlow = require('./menuFlow');
const humanTyping = require('./humanTyping');
const { resolveSenderPhone } = require('./senderPhone');
const { incomingMessageId } = require('./messageId');

/**
 * @param {string} deviceCode
 * @param {object} sock   socket Baileys
 * @param {object} msg    objek pesan Baileys
 * @param {object} [gw]   client gateway, default ke instance asli
 */
async function handleMessage(deviceCode, sock, msg, gw) {
  if (!msg || !msg.message) return;
  if (msg.key && msg.key.fromMe) return; // pesan keluar, abaikan di sini

  const api = gw || Gateway;

  const jid = msg.key && msg.key.remoteJid ? msg.key.remoteJid : null;
  if (!jid) return;

  // Ekstrak teks pesan (text atau extendedTextMessage)
  let text = '';
  if (msg.message.conversation) {
    text = msg.message.conversation;
  } else if (msg.message.extendedTextMessage && msg.message.extendedTextMessage.text) {
    text = msg.message.extendedTextMessage.text;
  } else if (msg.message.imageMessage && msg.message.imageMessage.caption) {
    text = msg.message.imageMessage.caption;
  } else if (msg.message.videoMessage && msg.message.videoMessage.caption) {
    text = msg.message.videoMessage.caption;
  }

  // Ekstrak nama pengirim (pushName)
  const pushName = msg.pushName || null;

  // sender_jid untuk pesan grup = participant, untuk personal = remoteJid
  let senderJid = jid;
  if (jid.endsWith('@g.us') && msg.key && msg.key.participant) {
    senderJid = msg.key.participant;
  }

  // Nomor telepon pengirim. Untuk @lid diambil dari remoteJidAlt /
  // participantAlt / lidMapping - tanpa ini kontak tersimpan tanpa nomor.
  const senderPhone = await resolveSenderPhone(sock, msg.key, senderJid, jid.endsWith('@g.us'));

  // Tipe pesan (untuk statistik sederhana)
  let messageType = 'text';
  if (msg.message.imageMessage) messageType = 'image';
  else if (msg.message.videoMessage) messageType = 'video';
  else if (msg.message.audioMessage) messageType = 'audio';
  else if (msg.message.documentMessage) messageType = 'document';
  else if (msg.message.stickerMessage) messageType = 'sticker';

  // WA message id. Kalau key.id tidak ada, id sintetis dari isi + waktu pesan
  // supaya retry Node tidak tersimpan dua kali di dashboard.
  const waMessageId = incomingMessageId(deviceCode, msg, senderJid, text);

  // 1. Laporkan pesan masuk ke api.php
  const chatName = jid.endsWith('@g.us') ? await getGroupName(sock, jid) : null;

  await api.reportMessage(deviceCode, {
    direction: 'in',
    sender_jid: senderJid,
    chat_jid: jid,
    chat_name: chatName,
    sender_phone: senderPhone,
    sender_name: pushName,
    text: text,
    message_type: messageType,
    is_reply: 0,
    source: 'manual', // pesan masuk dari pengguna
    status: 'received',
    wa_message_id: waMessageId,
  });

  // 2. Hanya cari rule kalau ada teks. Sticker/audio tanpa caption tidak match.
  if (!text) return;

  // 3. MENU FLOW BOT - Cek interaksi alur menu bertingkat (khusus chat pribadi)
  if (!jid.endsWith('@g.us') && !jid.endsWith('@newsletter') && !jid.endsWith('@broadcast')) {
    if (await replyWithMenu(deviceCode, sock, jid, text, api)) return;
  }

  // 4. WA BOT - AI dicoba berikutnya, HANYA untuk chat pribadi.
  //
  // Urutan ini disengaja. Flow menu menang dulu jika user memilih nomor menu,
  // lalu AI menjawab pesan bebas, dan jika AI nonaktif akan turun ke auto-reply manual.
  //
  // Di grup AI dilewati sepenuhnya: bot yang menembak balasan ke semua
  // orang di grup adalah cara tercepat untuk kena ban. Endpoint config AI
  // juga tidak dipanggil untuk grup, jadi tidak ada request sia-sia.
  if (await replyWithAi(deviceCode, sock, jid, text, api)) return;

  // 4. Ambil rule aktif dari api.php (cache di sisi PHP, tidak hit DB tiap kali)
  let rules = [];
  try {
    rules = await api.getReplies(deviceCode);
  } catch (e) {
    console.warn(`[${deviceCode}] gagal ambil rule:`, e.message);
    return;
  }

  if (!rules || !rules.length) return;

  // 5. Cocokkan rule
  const matched = matchRule(rules, text);
  if (!matched) return;

  // 6. Balas
  try {
    await balasViaHuman(deviceCode, sock, jid, matched.reply_text, api);

    // Lapor sebagai pesan keluar + is_reply (relasi ke matched rule)
    await api.reportMessage(deviceCode, {
      direction: 'out',
      sender_jid: sock.user ? sock.user.id : deviceCode,
      chat_jid: jid,
      sender_phone: null,
      sender_name: null,
      text: matched.reply_text,
      message_type: 'text',
      is_reply: 1,
      matched_reply_id: matched.id,
      source: 'bot',
      status: 'sent',
      wa_message_id: null,
    });

    console.log(`[${deviceCode}] balas ke ${jid}: "${truncate(matched.reply_text, 40)}"`);
  } catch (e) {
    console.error(`[${deviceCode}] gagal kirim balasan:`, e.message);
  }
}

/**
 * Kirim balasan dengan gaya mengetik manusia.
 *
 * Semua jalur keluar WAJIB lewat sini - rule manual, menu flow, dan AI.
 * Kalau hanya AI yang memakai, rule manual dan menu (yang justru paling
 * sering dikirim) tetap tiba dalam ~80 milidetik, dan perbedaan kecepatan
 * antar jalur lebih mencurigakan daripada semuanya konsisten.
 *
 * Setting diambil dari api.php dengan cache TTL, jadi tidak ada request
 * tambahan per pesan. Kalau settings gagal dibaca, fungsi ini tetap jalan
 * dengan default - tidak ada jalur yang boleh berhenti hanya karena
 * konfigurasi tidak terbaca.
 *
 * @param {string} deviceCode
 * @param {object} sock
 * @param {string} jid
 * @param {string} text
 * @param {object} api
 */
async function balasViaHuman(deviceCode, sock, jid, text, api) {
  const cfg = await humanTyping.loadConfig(api);
  const hasil = await humanTyping.sendHumanLike(sock, jid, text, cfg);

  if (hasil.waitedMs > 0) {
    console.log(`[${deviceCode}] ketik-manusia: tunggu ${Math.round(hasil.waitedMs / 100) / 10}s sebelum kirim`);
  }
}

/**
 * Coba menjawab pesan dengan alur interactive menu flow.
 *
 * @returns {Promise<boolean>} true jika ditangani oleh flow menu, false jika diabaikan.
 */
async function replyWithMenu(deviceCode, sock, jid, text, api) {
  const result = menuFlow.handleMenuFlow(jid, text);
  if (!result.handled || !result.reply) return false;

  try {
    await balasViaHuman(deviceCode, sock, jid, result.reply, api);

    await api.reportMessage(deviceCode, {
      direction: 'out',
      sender_jid: sock.user ? sock.user.id : deviceCode,
      chat_jid: jid,
      sender_phone: null,
      sender_name: null,
      text: result.reply,
      message_type: 'text',
      is_reply: 1,
      matched_reply_id: null,
      source: 'bot',
      status: 'sent',
      wa_message_id: null,
    });

    console.log(`[${deviceCode}] menu flow balas ke ${jid}: "${truncate(result.reply, 40)}"`);
    return true;
  } catch (e) {
    console.error(`[${deviceCode}] gagal kirim balasan menu flow:`, e.message);
    return false;
  }
}

/**
 * Coba menjawab satu pesan dengan AI.
 *
 * @returns {Promise<boolean>} true kalau AI yang menjawab dan pemanggil
 *   harus berhenti. false kalau AI tidak bisa dipakai, dan pemanggil
 *   harus lanjut ke rule manual.
 */
async function replyWithAi(deviceCode, sock, jid, text, api) {
  const isGroup = jid.endsWith('@g.us');
  const isChannel = jid.endsWith('@newsletter') || jid.endsWith('@broadcast');
  if (isGroup || isChannel) return false;

  let config = null;
  try {
    config = await api.getAiBot(deviceCode);
  } catch (e) {
    // api.php tidak bisa dihubungi. Ini harus turun ke rule manual,
    // bukan mematikan pemrosesan pesan.
    config = null;
  }

  // Penting: isEligible mengembalikan OBJEK {ok, reason}, bukan boolean.
  // Menulis `if (!aiBot.isEligible(...))` akan selalu salah karena objeknya
  // selalu truthy, dan AI akan tetap dipanggil untuk device yang AI-nya mati.
  const eligible = aiBot.isEligible({ isGroup, config, chatJid: jid, now: Date.now() });
  if (!eligible.ok) return false;

  const r = await aiBot.askGemini(config, text);

  if (!r.ok) {
    aiBot.noteFailure();
    // Log hanya kode kesalahannya. Body respons Gemini tidak boleh ikut:
    // isinya bisa memantulkan sebagian rule operator atau pesan pengguna.
    console.warn(`[${deviceCode}] AI gagal (${r.error}), turun ke rule manual`);
    return false;
  }

  try {
    // Kirim dulu, lapor kemudian. Urutan yang sama dengan rule manual di
    // bawah: kalau dibalik, Riwayat mencatat pesan keluar yang
    // sebenarnya gagal terkirim.
    await balasViaHuman(deviceCode, sock, jid, r.text, api);

    await api.reportMessage(deviceCode, {
      direction: 'out',
      sender_jid: sock.user ? sock.user.id : deviceCode,
      chat_jid: jid,
      sender_phone: null,
      sender_name: null,
      text: r.text,
      message_type: 'text',
      is_reply: 1,
      // Tidak ada rule keyword yang dicocokkan, jadi relasinya kosong.
      // Inilah pembeda kedua dari balasan rule manual setelah source.
      matched_reply_id: null,
      source: 'ai',
      status: 'sent',
      wa_message_id: null,
    });

    // Pencatatan jumlah balasan tidak boleh menggagalkan yang sudah
    // terkirim, jadi kegagalan diam-diam diabaikan oleh client.
    await api.noteAiHit(deviceCode);

    aiBot.noteSuccess();
    console.log(`[${deviceCode}] balas AI ke ${jid}: "${truncate(r.text, 40)}"`);
    return true;
  } catch (e) {
    console.error(`[${deviceCode}] gagal kirim balasan AI:`, e.message);
    return false;
  }
}

/**
 * Cari rule yang cocok dengan teks.
 * Rule aktif saja, urutan priority ASC, sort_order ASC.
 *
 * @param {Array} rules
 * @param {string} text
 * @returns {object|null} rule yang match, atau null
 */
/**
 * Nama grup (subject) dari WhatsApp, di-cache supaya tidak memanggil
 * groupMetadata() untuk setiap pesan. Kalau gagal, pakai nilai lama bila ada.
 */
const groupNameCache = new Map();
const GROUP_NAME_TTL_MS = 60 * 60 * 1000;

async function getGroupName(sock, jid) {
  const hit = groupNameCache.get(jid);
  if (hit && Date.now() - hit.at < GROUP_NAME_TTL_MS) return hit.name;

  try {
    const meta = await sock.groupMetadata(jid);
    const name = meta && meta.subject ? meta.subject : null;
    if (name) groupNameCache.set(jid, { name, at: Date.now() });
    return name || (hit ? hit.name : null);
  } catch (e) {
    return hit ? hit.name : null;
  }
}

function matchRule(rules, text) {
  if (!rules || !rules.length) return null;

  const lower = text.toLowerCase();
  const now = new Date();

  for (const rule of rules) {
    // Lewati rule nonaktif (seharusnya sudah difilter di api.php)
    if (rule.is_active === false || Number(rule.is_active) === 0) continue;

    // Cek window waktu (HH:MM:SS). @lid/group tetap diproses.
    if (!inTimeWindow(rule.time_start, rule.time_end, now)) continue;

    const kw = String(rule.keyword || '').toLowerCase();
    if (!kw) continue;

    let match = false;
    if (rule.match_type === 'exact') {
      match = (lower === kw);
    } else if (rule.match_type === 'contains') {
      match = (lower.indexOf(kw) !== -1);
    }

    if (match) return rule;
  }

  return null;
}

/**
 * Apakah waktu sekarang berada di dalam [start, end]?
 * Mendukung jendela lintas hari (mis. 22:00 - 05:00).
 *
 * @param {string} start "HH:MM:SS"
 * @param {string} end   "HH:MM:SS"
 * @param {Date} now
 */
function inTimeWindow(start, end, now) {
  if (!start || !end) return true;

  const s = parseTime(start);
  const e = parseTime(end);
  if (s === null || e === null) return true;

  const cur = now.getHours() * 60 + now.getMinutes();

  if (s <= e) {
    return cur >= s && cur <= e;
  }
  // Lintas hari: 22:00 - 05:00
  return cur >= s || cur <= e;
}

function parseTime(t) {
  if (!t) return null;
  const m = String(t).match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
  if (!m) return null;
  return parseInt(m[1], 10) * 60 + parseInt(m[2], 10);
}

function truncate(s, n) {
  s = String(s || '');
  return s.length > n ? s.slice(0, n - 1) + '…' : s;
}

module.exports = { handleMessage, replyWithMenu, replyWithAi, matchRule, inTimeWindow };