'use strict';

/**
 * Endpoint kompatibilitas GET /send-message?tujuan=&pesan=&device_id=.
 *
 * Endpoint ini ada di versi lama proyek (index.js.bak) dan dipakai banyak
 * aplikasi eksternal yang sudah berjalan. Dikembalikan persis sama (nama
 * parameter, bentuk respons) supaya aplikasi itu tidak perlu diubah.
 *
 * Sengaja TANPA token - keputusan operator, bukan default aman. Siapa pun
 * yang tahu device_id bisa kirim pesan dari device itu. Test di sini TIDAK
 * menguji keamanan karena memang tidak ada; yang dijaga adalah kompatibilitas
 * bentuk request/respons dengan aplikasi lama.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const { sendMessageQuery } = require('../../src/webApi/sendMessageQuery');

function fakeSessionManager(sock) {
  return { get: function (code) { return code === 'dev1' ? sock : null; } };
}

function fakeGateway(opts) {
  const o = opts || {};
  const calls = [];
  return {
    calls,
    reportMessage: function (deviceCode, payload) {
      calls.push({ deviceCode, payload });
      return o.reportFails ? Promise.reject(new Error('lapor gagal')) : Promise.resolve();
    },
  };
}

function fakeSock(opts) {
  const o = opts || {};
  const sent = [];
  return {
    sent,
    user: { id: '628119999999:1@s.whatsapp.net' },
    sendMessage: function (jid, content) {
      if (o.throwMsg) return Promise.reject(new Error(o.throwMsg));
      sent.push({ jid, content });
      return Promise.resolve({ key: { id: 'WAID123' } });
    },
  };
}

test('parameter wajib hilang -> 400 dengan pesan yang sama seperti versi lama', async () => {
  const r = await sendMessageQuery({}, { sessionManager: fakeSessionManager(null), gateway: fakeGateway() });
  assert.equal(r.httpStatus, 400);
  assert.equal(r.body.error, 'Pastikan parameter "?device_id=[id]", "?tujuan=[nomor]" dan "?pesan=[isi]"');
});

test('device tidak terkoneksi -> 500, pesan menyebut device_code', async () => {
  const r = await sendMessageQuery(
    { device_id: 'dev-salah', tujuan: '628123', pesan: 'halo' },
    { sessionManager: fakeSessionManager(null), gateway: fakeGateway() }
  );
  assert.equal(r.httpStatus, 500);
  assert.equal(r.body.status, false);
  assert.match(r.body.error, /dev-salah tidak valid\/belum terkoneksi/);
});

test('session= menang atas device_id= kalau dua-duanya dikirim (sama seperti versi lama)', async () => {
  const sock = fakeSock();
  const r = await sendMessageQuery(
    { device_id: 'dev-lain', session: 'dev1', tujuan: '628123', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: fakeGateway() }
  );
  assert.equal(r.httpStatus, 200, 'harus memakai session=dev1, bukan device_id=dev-lain');
});

test('nomor tanpa @ otomatis jadi @s.whatsapp.net', async () => {
  const sock = fakeSock();
  await sendMessageQuery({ device_id: 'dev1', tujuan: '628123456', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: fakeGateway() });
  assert.equal(sock.sent[0].jid, '628123456@s.whatsapp.net');
});

test('nomor yang sudah punya @ dipakai apa adanya', async () => {
  const sock = fakeSock();
  await sendMessageQuery({ device_id: 'dev1', tujuan: '628123456@s.whatsapp.net', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: fakeGateway() });
  assert.equal(sock.sent[0].jid, '628123456@s.whatsapp.net');
});

test('kirim berhasil -> 200 dengan bentuk respons yang sama seperti versi lama', async () => {
  const sock = fakeSock();
  const r = await sendMessageQuery({ device_id: 'dev1', tujuan: '628123456', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: fakeGateway() });
  assert.deepEqual(r.body, { status: true, message: 'Pesan berhasil dikirim via GET!' });
  assert.equal(sock.sent[0].content.text, 'halo');
});

test('kirim berhasil tetap melapor ke Riwayat/Home dengan source api', async () => {
  const sock = fakeSock();
  const gw = fakeGateway();
  await sendMessageQuery({ device_id: 'dev1', tujuan: '628123456', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: gw });
  assert.equal(gw.calls.length, 1);
  assert.equal(gw.calls[0].deviceCode, 'dev1');
  assert.equal(gw.calls[0].payload.direction, 'out');
  assert.equal(gw.calls[0].payload.source, 'api');
  assert.equal(gw.calls[0].payload.chat_jid, '628123456@s.whatsapp.net');
  assert.equal(gw.calls[0].payload.wa_message_id, 'WAID123');
});

test('lapor ke Riwayat gagal TIDAK boleh menggagalkan respons ke pemanggil', async () => {
  const sock = fakeSock();
  const r = await sendMessageQuery({ device_id: 'dev1', tujuan: '628123456', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: fakeGateway({ reportFails: true }) });
  assert.equal(r.httpStatus, 200, 'aplikasi pemanggil tetap harus dapat respons sukses');
});

test('sock.sendMessage gagal -> 500 dengan bentuk pesan yang sama seperti versi lama', async () => {
  const sock = fakeSock({ throwMsg: 'Connection Closed' });
  const r = await sendMessageQuery({ device_id: 'dev1', tujuan: '628123456', pesan: 'halo' },
    { sessionManager: fakeSessionManager(sock), gateway: fakeGateway() });
  assert.equal(r.httpStatus, 500);
  assert.deepEqual(r.body, { status: false, message: 'error saat kirim, Connection Closed' });
});
