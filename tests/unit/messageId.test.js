'use strict';

/**
 * Id pesan masuk untuk deduplikasi di sisi dashboard.
 *
 * Pesan WhatsApp normal selalu punya key.id, dan itu yang dipakai. Kalau
 * key.id hilang, dibuat id sintetis dari isi pesan + waktu pesan. Retry
 * mengirim pesan yang sama persis, jadi timestampnya sama dan id-nya sama.
 * Pesan sah yang kebetulan isinya sama punya timestamp berbeda.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const { incomingMessageId } = require('../../src/whatsapp/messageId');

const base = {
  key: { id: 'ABC123', remoteJid: '6281@s.whatsapp.net' },
  messageTimestamp: 1767000000,
  pushName: 'Dimas',
};

test('pakai key.id WhatsApp kalau ada', () => {
  assert.equal(incomingMessageId('dev1', base, '6281@s.whatsapp.net', 'halo'), 'ABC123');
});

test('tanpa key.id: id sintetis yang sama untuk pesan yang sama (retry)', () => {
  const msg = { key: {}, messageTimestamp: 1767000000, pushName: 'Dimas' };
  const a = incomingMessageId('dev1', msg, '6281@s.whatsapp.net', 'ok');
  const b = incomingMessageId('dev1', { ...msg }, '6281@s.whatsapp.net', 'ok');
  assert.ok(a && a.startsWith('synth:'), 'harus ada id sintetis');
  assert.equal(a, b);
});

test('tanpa key.id: pesan dengan isi sama tapi waktu beda tidak dianggap duplikat', () => {
  const m1 = { key: {}, messageTimestamp: 1767000000 };
  const m2 = { key: {}, messageTimestamp: 1767000005 };
  assert.notEqual(
    incomingMessageId('dev1', m1, '6281@s.whatsapp.net', 'ok'),
    incomingMessageId('dev1', m2, '6281@s.whatsapp.net', 'ok')
  );
});

test('tanpa key.id: device berbeda tidak bertabrakan', () => {
  const msg = { key: {}, messageTimestamp: 1767000000 };
  assert.notEqual(
    incomingMessageId('dev1', msg, '6281@s.whatsapp.net', 'ok'),
    incomingMessageId('dev2', msg, '6281@s.whatsapp.net', 'ok')
  );
});

test('tanpa key.id dan tanpa waktu: tidak dibuat id (tidak ada dedupe yang aman)', () => {
  assert.equal(incomingMessageId('dev1', { key: {} }, '6281@s.whatsapp.net', 'ok'), null);
});

test('waktu berupa objek (Long dari protobuf) tetap menghasilkan id yang stabil', () => {
  const long = { toString: () => '1767000000' };
  const a = incomingMessageId('dev1', { key: {}, messageTimestamp: long }, 'j', 'x');
  const b = incomingMessageId('dev1', { key: {}, messageTimestamp: 1767000000 }, 'j', 'x');
  assert.equal(a, b);
});

test('handler memakai id deduplikasi, bukan key.id saja', () => {
  const fs = require('node:fs');
  const path = require('node:path');
  const src = fs.readFileSync(path.join(__dirname, '..', '..', 'src', 'whatsapp', 'handler.js'), 'utf8');
  assert.match(src, /const waMessageId = incomingMessageId\(/, 'waMessageId harus dari incomingMessageId');
  assert.doesNotMatch(src, /const waMessageId = msg\.key && msg\.key\.id \? msg\.key\.id : null/,
    'baris lama (null kalau key.id hilang) tidak boleh kembali');
});
