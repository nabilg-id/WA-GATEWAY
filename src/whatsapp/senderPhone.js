'use strict';

/**
 * Nomor telepon pengirim pesan masuk.
 *
 * WhatsApp sekarang sering mengirim pengirim sebagai @lid - id privasi yang
 * BUKAN nomor. Baileys 7 tetap membawa nomor aslinya:
 *   - chat pribadi : msg.key.remoteJidAlt
 *   - grup         : msg.key.participantAlt
 *   - cadangan     : sock.signalRepository.lidMapping.getPNForLID(lid)
 * Tanpa ini kontak "Pesan Masuk" tersimpan tanpa nomor dan tidak bisa
 * dikirimi blast.
 */

/** '628xx@s.whatsapp.net' / '628xx:12@s.whatsapp.net' -> '628xx'. Selain itu null. */
function phoneFromJid(jid) {
  const s = String(jid || '');
  if (!s.endsWith('@s.whatsapp.net')) return null;
  const user = s.split('@')[0].split(':')[0];
  return /^\d{6,20}$/.test(user) ? user : null;
}

/**
 * @param {object|null} sock    socket Baileys (boleh null di test)
 * @param {object}      key     msg.key
 * @param {string}      senderJid
 * @param {boolean}     isGroup
 * @returns {Promise<string|null>}
 */
async function resolveSenderPhone(sock, key, senderJid, isGroup) {
  const direct = phoneFromJid(senderJid);
  if (direct) return direct;

  const k = key || {};
  const alt = phoneFromJid(isGroup ? k.participantAlt : k.remoteJidAlt);
  if (alt) return alt;

  const mapping = sock && sock.signalRepository && sock.signalRepository.lidMapping;
  if (mapping && typeof mapping.getPNForLID === 'function' && String(senderJid).endsWith('@lid')) {
    try {
      return phoneFromJid(await mapping.getPNForLID(senderJid));
    } catch (e) {
      // Mapping belum ada / store error: lebih baik tanpa nomor daripada
      // pesan masuk gagal dilaporkan sama sekali.
      return null;
    }
  }
  return null;
}

module.exports = { phoneFromJid, resolveSenderPhone };
