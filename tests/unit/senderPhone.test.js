'use strict';

/**
 * Test penentuan nomor pengirim.
 *
 * WhatsApp sekarang sering mengirim pengirim sebagai @lid (id privasi,
 * BUKAN nomor). Tanpa ini, kontak "Pesan Masuk" di Contact Management
 * tersimpan tanpa nomor dan tidak bisa dikirimi blast.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const { phoneFromJid, resolveSenderPhone } = require('../../src/whatsapp/senderPhone');

test('phoneFromJid: hanya JID nomor yang menghasilkan nomor', () => {
  assert.equal(phoneFromJid('6281234567890@s.whatsapp.net'), '6281234567890');
  assert.equal(phoneFromJid('6281234567890:12@s.whatsapp.net'), '6281234567890',
    'akhiran device (:12) dibuang');
  assert.equal(phoneFromJid('67920679931907@lid'), null, '@lid bukan nomor');
  assert.equal(phoneFromJid('120363000000000000@g.us'), null);
  assert.equal(phoneFromJid(undefined), null);
});

test('JID nomor dipakai langsung', async () => {
  assert.equal(await resolveSenderPhone(null, {}, '628111@s.whatsapp.net', false), '628111');
});

test('chat pribadi @lid: nomor dari key.remoteJidAlt', async () => {
  const key = { remoteJid: '679@lid', remoteJidAlt: '628222@s.whatsapp.net' };
  assert.equal(await resolveSenderPhone(null, key, '679@lid', false), '628222');
});

test('grup @lid: nomor dari key.participantAlt, bukan remoteJidAlt', async () => {
  const key = { participant: '679@lid', participantAlt: '628333@s.whatsapp.net',
    remoteJidAlt: '628999@s.whatsapp.net' };
  assert.equal(await resolveSenderPhone(null, key, '679@lid', true), '628333');
});

test('tanpa field Alt: cadangan dari lidMapping.getPNForLID', async () => {
  const sock = { signalRepository: { lidMapping: {
    getPNForLID: async (lid) => (lid === '679@lid' ? '628444:0@s.whatsapp.net' : null),
  } } };
  assert.equal(await resolveSenderPhone(sock, {}, '679@lid', false), '628444');
});

test('tidak bisa ditentukan: null, dan error mapping tidak menjatuhkan handler', async () => {
  assert.equal(await resolveSenderPhone(null, {}, '679@lid', false), null);
  const broken = { signalRepository: { lidMapping: { getPNForLID: async () => { throw new Error('x'); } } } };
  assert.equal(await resolveSenderPhone(broken, {}, '679@lid', false), null);
});
