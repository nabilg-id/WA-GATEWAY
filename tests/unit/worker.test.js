/**
 * Test integrasi worker: jeda anti-ban benar-benar dijalankan.
 *
 * test antiBan.test.js hanya menguji fungsi murni. Test ini menguji
 * bahwa worker benar-benar MEMAKAI jeda itu di antara pengiriman pesan -
 * karena jeda yang ada tapi tidak dipanggil sama saja tidak ada
 * (persis seperti randomDelayMs() di PHP yang tidak pernah dipanggil).
 *
 * WhatsApp sungguhan tidak dipakai. sock dan Gateway dipalsukan; yang
 * diukur adalah urutan pengiriman dan KEPUTUSAN menunda, bukan durasi
 * jeda yang sebenarnya (3-7 detik akan membuat test lambat tanpa
 * menambah keyakinan).
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const worker = require('../../src/gateway/worker');
const { shouldDelayAfter } = require('../../src/gateway/antiBan');

/** sock palsu yang mencatat setiap pesan yang dikirim. */
function fakeSock() {
  const sent = [];
  return {
    sent,
    user: { id: '6281234567890:1@s.whatsapp.net' },
    async sendMessage(jid, content) {
      sent.push({ jid, text: content.text });
      return { key: { id: 'FAKE_' + sent.length } };
    },
  };
}

/** Gateway palsu yang mencatat urutan kejadian. */
function fakeGateway(items) {
  const events = [];
  return {
    events,
    async claimQueue() {
      events.push('claim');
      return items;
    },
    async reportMessage(code, payload) {
      events.push('report:' + payload.queue_id);
    },
    async queueResult(id) {
      events.push('result:' + id);
    },
    async deferQueue(id) {
      events.push('defer:' + id);
    },
  };
}

function q(id, text) {
  return {
    id,
    device_code: 'nabil',
    target_jid: '628' + id + '@s.whatsapp.net',
    target_phone: '628' + id,
    text,
    message_type: 'text',
    source: 'manual',
  };
}

/**
 * Jalankan satu batch dengan jeda yang dicatat tapi tidak benar-benar
 * ditunggu (sleepFn instan).
 *
 * sock yang diberikan berarti device aktif (hasSock = true). null
 * berarti device offline dan worker akan menunda pesannya.
 */
async function run(gw, sock) {
  const delays = [];
  const stats = await worker.runBatch({
    gateway: gw,
    sock,
    hasSock: sock !== null,
    deviceCode: 'nabil',
    delayRange: { min: 3000, max: 7000 },
    onDelay: (ms) => { delays.push(ms); },
    sleepFn: async () => {},   // jeda dicatat, tidak ditunggu
  });
  return { delays, stats };
}

// ---------------------------------------------------------------------------
// Urutan pengiriman
// ---------------------------------------------------------------------------

test('worker mengirim semua pesan dalam batch', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'satu'), q(2, 'dua'), q(3, 'tiga')]);

  await run(gw, sock);

  assert.equal(sock.sent.length, 3);
  assert.deepEqual(sock.sent.map((m) => m.text), ['satu', 'dua', 'tiga']);
});

test('setiap pesan terkirim dilaporkan ke gateway', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'satu'), q(2, 'dua'), q(3, 'tiga')]);

  await run(gw, sock);

  for (const id of [1, 2, 3]) {
    assert.ok(gw.events.includes('report:' + id), `queue ${id} tidak dilaporkan`);
    assert.ok(gw.events.includes('result:' + id), `queue ${id} tidak di-result`);
  }
});

test('return value accommodate hitungan sent/deferred/failed', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'a'), q(2, 'b')]);

  const { stats } = await run(gw, sock);

  assert.equal(stats.sent, 2);
  assert.equal(stats.failed, 0);
  assert.equal(stats.deferred, 0);
});

// ---------------------------------------------------------------------------
// Jeda: inti anti-ban
// ---------------------------------------------------------------------------

test('worker menunda DI ANTARA pesan, bukan setelah yang terakhir', async () => {
  // 3 pesan -> tepat 2 jeda. Jeda setelah pesan terakhir tidak ada
  // gunanya: tidak ada pesan berikutnya yang menunggu.
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c')]);

  const { delays } = await run(gw, sock);

  assert.equal(delays.length, 2, `harusnya 2 jeda, dapat ${delays.length}`);
});

test('jeda antar pesan memakai nilai dari pickDelay (bukan 0)', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c')]);

  const { delays } = await run(gw, sock);

  for (const d of delays) {
    assert.ok(d >= 3000, `jeda ${d} terlalu pendek - nomor bisa kena ban`);
    assert.ok(d <= 7000, `jeda ${d} terlalu panjang`);
  }
});

test('batch satu pesan tidak menambah jeda sama sekali', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(9, 'tunggal')]);

  const { delays, stats } = await run(gw, sock);

  assert.equal(stats.sent, 1);
  assert.equal(delays.length, 0, 'satu pesan tidak perlu jeda setelahnya');
});

test('jeda tetap dipanggil walau pengiriman gagal', async () => {
  // Kalau pengiriman gagal tanpa jeda, batch berikutnya langsung
  // menembak lagi - justru pola yang memicu throttle.
  const sock = fakeSock();
  sock.sendMessage = async () => { throw new Error('kirim gagal'); };
  const gw = fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c')]);

  const { delays, stats } = await run(gw, sock);

  assert.equal(delays.length, 2, 'jeda harus tetap jalan meski kirim gagal');
  assert.equal(stats.failed, 3);
  assert.ok(gw.events.includes('result:1'), 'kegagalan harus dilaporkan');
});

test('jeda memakai rentang dari delayRange yang diberikan', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'a'), q(2, 'b')]);

  const delays = [];
  await worker.runBatch({
    gateway: gw,
    sock,
    hasSock: true,
    deviceCode: 'nabil',
    delayRange: { min: 10000, max: 10000 },  // setting kaku 10 detik
    onDelay: (ms) => { delays.push(ms); },
    sleepFn: async () => {},
  });

  assert.deepEqual(delays, [10000]);
});

// ---------------------------------------------------------------------------
// Device offline
// ---------------------------------------------------------------------------

test('device offline menunda pesan, tidak menandai gagal', async () => {
  const gw = fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c')]);

  const { stats, delays } = await run(gw, null);

  assert.equal(stats.deferred, 3);
  assert.equal(stats.sent, 0);
  assert.equal(stats.failed, 0, 'device offline bukan kegagalan');
  assert.equal(gw.events.filter((e) => e.startsWith('defer:')).length, 3);
  assert.equal(delays.length, 0, 'tidak ada yang dikirim, jadi tidak perlu jeda');
});

test('batch kosong tidak memicu jeda', async () => {
  const gw = fakeGateway([]);

  const { delays, stats } = await run(gw, fakeSock());

  assert.equal(delays.length, 0);
  assert.equal(stats.sent, 0);
  assert.equal(stats.total, 0);
});

test('semua pesan device offline ditunda dan tidak ada yang dikirim', async () => {
  // Tidak ada sock -> setiap pesan di-defer. Yang penting: tidak ada
  // satu pun yang ditandai 'failed' (device offline bukan kegagalan)
  // dan tidak ada jeda yang dijalankan (tidak ada yang terkirim).
  const gw = fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c'), q(4, 'd')]);
  const delays = [];

  const stats = await worker.runBatch({
    gateway: gw,
    sock: null,
    hasSock: false,
    deviceCode: 'tidak-ada',
    delayRange: { min: 3000, max: 7000 },
    onDelay: (ms) => { delays.push(ms); },
    sleepFn: async () => {},
  });

  assert.equal(stats.deferred, 4);
  assert.equal(stats.sent, 0);
  assert.equal(stats.failed, 0);
  assert.equal(delays.length, 0, 'tidak ada pesan terkirim, jadi tidak perlu jeda');
  assert.equal(gw.events.filter((e) => e.startsWith('defer:')).length, 4);
});

// ---------------------------------------------------------------------------
// shouldDelayAfter - kontrak indeks
// ---------------------------------------------------------------------------

test('shouldDelayAfter konsisten dengan jumlah pesan yang dikirim', () => {
  for (const total of [1, 2, 3, 10]) {
    let count = 0;
    for (let i = 0; i < total; i++) {
      if (shouldDelayAfter(i, total)) count++;
    }
    assert.equal(count, Math.max(0, total - 1),
      `total=${total} harusnya ${Math.max(0, total - 1)} jeda`);
  }
});

// ---------------------------------------------------------------------------
// Regresi: jalur produksi harus lewat runBatch
// ---------------------------------------------------------------------------
//
// Test di atas semuanya memanggil runBatch() secara langsung. Kalau
// produksi punya loop kirim sendiri yang tidak memanggil runBatch(),
// semua test itu tetap hijau padahal jeda tidak pernah dijalankan.
//
// Versi lama persis seperti itu: tick() punya loop
//     for (const q of items) await sendOne(q, {})
// tanpa jeda, sementara runBatch() (yang ada jeda-nya) hanya dipanggil
// test. Jadi test ini memanggil tick() - jalur yang dipakai index.js
// lewat Worker.start() - dan membuktikan jeda benar-benar terjadi.

test('tick() - jalur produksi - menjalankan jeda di antara pesan', async () => {
  const sock = fakeSock();
  const gw = fakeGateway([q(1, 'satu'), q(2, 'dua'), q(3, 'tiga')]);
  const delays = [];

  await worker.tick({
    gateway: gw,
    sock,
    hasSock: true,
    deviceCode: 'nabil',
    delayRange: { min: 3000, max: 7000 },
    onDelay: (ms) => { delays.push(ms); },
    sleepFn: async () => {},
  });

  assert.equal(sock.sent.length, 3, 'tick() harus mengirim semua pesan');
  assert.equal(delays.length, 2,
    'tick() harus menjeda 2x di antara 3 pesan. 0 = bug loop tanpa jeda.');

  for (const ms of delays) {
    assert.ok(ms >= 3000 && ms <= 7000,
      `jeda ${ms}ms di luar rentang 3000-7000`);
  }
});

test('tick() dan runBatch() mengirim pesan dalam urutan sama', async () => {
  const sockA = fakeSock();
  await worker.tick({
    gateway: fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c'), q(4, 'd')]),
    sock: sockA, hasSock: true, deviceCode: 'nabil',
    delayRange: { min: 3000, max: 7000 },
    onDelay: () => {}, sleepFn: async () => {},
  });

  const sockB = fakeSock();
  await worker.runBatch({
    gateway: fakeGateway([q(1, 'a'), q(2, 'b'), q(3, 'c'), q(4, 'd')]),
    sock: sockB, hasSock: true, deviceCode: 'nabil',
    delayRange: { min: 3000, max: 7000 },
    onDelay: () => {}, sleepFn: async () => {},
  });

  assert.deepEqual(
    sockA.sent.map((m) => m.text),
    sockB.sent.map((m) => m.text),
    'tick() tidak boleh punya jalur kirim yang berbeda dari runBatch()'
  );
});