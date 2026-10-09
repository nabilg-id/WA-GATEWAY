/**
 * Handler pesan masuk Baileys.
 *
 * Alur:
 *   1. Pesan masuk -> normalisasi jadi { sender_jid, chat_jid, text, ... }
 *   2. Laporkan ke api.php (/gateway/events/message) -> tersimpan di messages
 *   3. Kontak auto-upsert dari pesan masuk (di sisi api.php)
 *   4. Ambil rule balasan dari api.php (/gateway/replies/<code>)
 *   5. Kalau ada match (keyword + jam aktif) -> balas + lapor sebagai 'is_reply'
 *
 * Logika pencocokan rule tetap di Node (JS string compare), bukan SQL,
 * supaya match_type 'contains' tetap fleksibel dan tidak membebani DB.
 */

const { Gateway } = require('../gateway/client');

/**
 * @param {string} deviceCode
 * @param {object} sock   socket Baileys
 * @param {object} msg    objek pesan Baileys
 */
async function handleMessage(deviceCode, sock, msg) {
  if (!msg || !msg.message) return;
  if (msg.key && msg.key.fromMe) return; // pesan keluar, abaikan di sini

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

  // Nomor telepon dari JID personal (kalau bukan @lid atau grup)
  let senderPhone = null;
  if (senderJid.endsWith('@s.whatsapp.net')) {
    senderPhone = senderJid.split('@')[0];
  }

  // Tipe pesan (untuk statistik sederhana)
  let messageType = 'text';
  if (msg.message.imageMessage) messageType = 'image';
  else if (msg.message.videoMessage) messageType = 'video';
  else if (msg.message.audioMessage) messageType = 'audio';
  else if (msg.message.documentMessage) messageType = 'document';
  else if (msg.message.stickerMessage) messageType = 'sticker';

  // WA message id
  const waMessageId = msg.key && msg.key.id ? msg.key.id : null;

  // 1. Laporkan pesan masuk ke api.php
  const chatName = jid.endsWith('@g.us') ? await getGroupName(sock, jid) : null;

  await Gateway.reportMessage(deviceCode, {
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

  // 3. Ambil rule aktif dari api.php (cache di sisi PHP, tidak hit DB tiap kali)
  let rules = [];
  try {
    rules = await Gateway.getReplies(deviceCode);
  } catch (e) {
    console.warn(`[${deviceCode}] gagal ambil rule:`, e.message);
    return;
  }

  if (!rules || !rules.length) return;

  // 4. Cocokkan rule
  const matched = matchRule(rules, text);
  if (!matched) return;

  // 5. Balas
  try {
    await sock.sendMessage(jid, { text: matched.reply_text });

    // Lapor sebagai pesan keluar + is_reply (relasi ke matched rule)
    await Gateway.reportMessage(deviceCode, {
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

module.exports = { handleMessage, matchRule, inTimeWindow };