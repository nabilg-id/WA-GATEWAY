'use strict';

const crypto = require('node:crypto');

/**
 * Id deduplikasi untuk pesan masuk.
 *
 * Pakai key.id WhatsApp. Kalau tidak ada, id sintetis dari device, pengirim,
 * waktu pesan, dan isinya. Tanpa waktu pesan tidak ada id yang aman: dua
 * pesan "ok" sah dari orang yang sama akan terbaca duplikat.
 *
 * @returns {string|null}
 */
function incomingMessageId(deviceCode, msg, senderJid, text) {
  const keyId = msg && msg.key && msg.key.id;
  if (keyId) return keyId;

  const ts = msg && msg.messageTimestamp;
  if (ts === undefined || ts === null || ts === '') return null;

  const pushName = (msg && msg.pushName) || '';
  const basis = [deviceCode, senderJid || '', String(ts), String(text || ''), pushName].join('\u0001');
  const digest = crypto.createHash('sha256').update(basis, 'utf8').digest('hex').slice(0, 32);
  return 'synth:' + digest;
}

module.exports = { incomingMessageId };
