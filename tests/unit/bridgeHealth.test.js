/**
 * Test: worker/poller/dispatcher TIDAK boleh mati permanen saat token 401.
 *
 * Bug yang dicegah:
 *
 * `tick()` di worker.js memanggil `stop()` begitu dapat 401, lalu tidak pernah
 * mencoba lagi. Poller dan scheduleDispatcher melakukan hal yang sama.
 *
 * Akibatnya satu kali token tidak cocok berarti pengiriman mati sampai proses
 * Node di-restart. Yang lebih buruk, device tetap `connected` dan
 * `last_seen_at` tetap segar (itu jalur event WhatsApp, terpisah dari
 * worker), jadi dashboard terlihat sehat sementara pesan menumpuk di antrean.
 *
 * Test ini memeriksa perilaku yang benar: mencoba lagi dengan jeda
 * bertingkat, memberi tahu kalau sedang bermasalah, dan pulih sendiri begitu
 * token dikembalikan.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const health = require('../../src/gateway/bridgeHealth');
const { ApiError } = require('../../src/gateway/client');

function authError() {
  return new ApiError('Token API tidak valid.', 401);
}

// ---------------------------------------------------------------------------
// Backoff
// ---------------------------------------------------------------------------

test('backoff naik saat gagal beruntun', () => {
  health.reset();
  const seen = [];
  for (let i = 0; i < 5; i++) {
    health.recordFailure(new Error('a'));
    seen.push(health.nextDelayMs());
  }
  for (let i = 1; i < seen.length; i++) {
    assert.ok(seen[i] >= seen[i - 1],
      `attempt ${i + 1} (${seen[i]}ms) harus >= attempt ${i} (${seen[i - 1]}ms)`);
  }
});

test('backoff dibatasi, tidak tumbuh tanpa henti', () => {
  health.reset();
  for (let i = 0; i < 60; i++) {
    const d = health.nextDelayMs();
    assert.ok(d <= health.MAX_DELAY_MS,
      `attempt ${i + 1} = ${d}ms lewat ceiling ${health.MAX_DELAY_MS}ms`);
    assert.ok(d >= health.MIN_DELAY_MS,
      `attempt ${i + 1} = ${d}ms di bawah floor ${health.MIN_DELAY_MS}ms`);
    health.recordFailure(new Error('a'));
  }
});

test('backoff mulai cepat supaya pemulihan tidak lambat', () => {
  health.reset();
  assert.ok(health.nextDelayMs() <= 5000,
    'percobaan pertama harus dalam 5 detik, bukan menunggu lama');
});

test('jeda benar-benar dipakai, bukan cuma dihitung', async () => {
  // Kegagalan -> jeda harus mengikuti backoff, bukan interval normal 3 detik.
  // Pesan error HARUS sama supaya dihitung sebagai kelanjutan, bukan masalah
  // baru (error baru selalu kembali ke attempt 1).
  health.reset();
  const worker = require('../../src/gateway/worker');

  const broken = {
    async getAllSettings() { throw authError(); },
    async claimQueue() { throw authError(); },
  };

  await worker.tick({ gateway: broken, sleepFn: async () => {} });
  await worker.tick({ gateway: broken, sleepFn: async () => {} });
  await worker.tick({ gateway: broken, sleepFn: async () => {} });

  const s = health.snapshot();
  assert.equal(s.failures, 3, 'tiga kegagalan berturut-turut');
  assert.ok(s.nextDelayMs > 3000,
    `backoff setelah 3 kegagalan harus > 3 detik, dapat ${s.nextDelayMs}`);
  assert.ok(s.nextDelayMs <= health.MAX_DELAY_MS, 'tapi tetap di bawah ceiling');
});

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------

test('kegagalan tercatat sebagai degraded', () => {
  health.reset();
  health.recordFailure(new Error('Token API tidak valid.'));

  const s = health.snapshot();
  assert.equal(s.failures, 1);
  assert.equal(s.degraded, true);
  assert.equal(s.lastError, 'Token API tidak valid.');
  assert.ok(s.degradedSince, 'degradedSince harus terisi');
  assert.ok(s.degradedForSec >= 0, 'degradedForSec harus dihitung');
});

test('berhasil resets semua state', () => {
  health.reset();
  health.recordFailure(new Error('x'));
  health.recordFailure(new Error('y'));
  health.recordSuccess();

  const s = health.snapshot();
  assert.equal(s.failures, 0, 'kegagalan lama harus dihapus');
  assert.equal(s.degraded, false);
  assert.equal(s.lastError, null, 'error lama tidak boleh menggantung di UI');
  assert.ok(s.lastOkAt, 'lastOkAt harus terisi');
  assert.equal(s.degradedSince, null);
});

test('snapshot tidak bocor objek internal', () => {
  health.reset();
  health.recordFailure(new Error('a'));
  const a = health.snapshot();
  const b = health.snapshot();
  assert.notEqual(a, b, 'snapshot harus objek baru tiap dipanggil');
  assert.deepEqual(a, b, 'isinya harus sama');

  a.failures = 999;
  assert.equal(health.snapshot().failures, 1,
    'mengubah hasil snapshot tidak boleh mengubah state internal');
});

test('reset mengembalikan keadaan awal', () => {
  health.reset();
  health.recordFailure(new Error('a'));
  health.reset();
  const s = health.snapshot();
  assert.equal(s.failures, 0);
  assert.equal(s.degraded, false);
  assert.equal(s.lastError, null);
});

test('error yang sama berulang dihitung sebagai satu masalah', () => {
  health.reset();
  for (let i = 0; i < 5; i++) {
    health.recordFailure(new Error('Token API tidak valid.'));
  }
  assert.equal(health.snapshot().failures, 5,
    'frekuensi tetap dihitung, hanya pemberitahuan yang dibatasi');

  // Error BERUDAH dihitung sebagai masalah baru.
  health.recordFailure(new Error('Jaringan unreachable'));
  assert.equal(health.snapshot().failures, 1,
    'error berbeda = masalah baru, bukan lanjutan yang lama');
});

// ---------------------------------------------------------------------------
// Notifikasi transisi (jangan spam log tiap poll)
// ---------------------------------------------------------------------------

test('masuk degraded hanya memberi tahu sekali', () => {
  health.reset();
  let notices = 0;
  for (let i = 0; i < 5; i++) {
    health.recordFailure(new Error('Token API tidak valid.'), function () { notices++; });
  }
  assert.equal(notices, 1,
    '5 kegagalan berturut-turut harus 1 pemberitahuan, bukan 5 spam log');
});

test('outage panjang masih diberi tahu ulang setelah jeda', () => {
  health.reset();
  let notices = 0;
  // 30 kegagalan beruntun. Tanpa pengingat berkala, operator akan
  // melupakan masalah yang masih berlangsung.
  for (let i = 0; i < 30; i++) {
    health.recordFailure(new Error('Token API tidak valid.'), function () { notices++; });
  }
  assert.ok(notices >= 2,
    `outage panjang harus diberi tahu ulang, baru ${notices}x`);
});

test('keluar dari degraded juga diberi tahu sekali', () => {
  health.reset();
  let recovered = 0;
  health.recordFailure(new Error('a'), function () {});
  for (let i = 0; i < 3; i++) {
    health.recordSuccess(function () { recovered++; });
  }
  assert.equal(recovered, 1, 'pemulihan harus dilaporkan sekali');
});

test('gagal lagi setelah pulih = pemberitahuan baru', () => {
  health.reset();
  let down = 0;
  let up = 0;
  health.recordFailure(new Error('a'), function () { down++; });
  health.recordSuccess(function () { up++; });
  health.recordFailure(new Error('b'), function () { down++; });
  assert.equal(down, 2, 'dua kali masuk degraded');
  assert.equal(up, 1);
});

// ---------------------------------------------------------------------------
// Integrasi: modul yang dulu MATI saat 401
// ---------------------------------------------------------------------------

test('worker tidak berhenti sendiri saat token 401', async () => {
  const worker = require('../../src/gateway/worker');
  health.reset();

  await worker.tick({
    gateway: {
      async getAllSettings() { throw authError(); },
      async claimQueue() { throw authError(); },
    },
    sleepFn: async () => {},
  });

  assert.ok(health.snapshot().failures >= 1, 'kegagalan harus tercatat');
  assert.equal(health.snapshot().degraded, true);

  const h = worker.getHealth();
  assert.equal(h.stopped, false,
    'worker tidak boleh `stop()` hanya karena 401');
  assert.equal(h.bridge.degraded, true,
    '/health harus bisa menunjukkan worker sedang bermasalah');
});

test('worker tetap mencoba setelah 401 lalu pulih saat token dikembalikan', async () => {
  const worker = require('../../src/gateway/worker');
  health.reset();

  const broken = {
    async getAllSettings() { throw authError(); },
    async claimQueue() { throw authError(); },
  };
  const fixed = {
    async getAllSettings() { return {}; },
    async claimQueue() { return []; },
  };

  await worker.tick({ gateway: broken, sleepFn: async () => {} });
  assert.equal(health.snapshot().degraded, true, 'harus degraded setelah 401');

  await worker.tick({ gateway: fixed, sleepFn: async () => {} });
  assert.equal(health.snapshot().degraded, false,
    'harus pulih sendiri tanpa restart begitu token benar');
  assert.equal(worker.getHealth().stopped, false, 'worker tetap hidup');
});

test('poller tidak berhenti sendiri saat token 401', async () => {
  const poller = require('../../src/gateway/poller');
  const { Gateway } = require('../../src/gateway/client');
  health.reset();

  const orig = Gateway.claimCommands;
  Gateway.claimCommands = async () => { throw authError(); };
  try {
    // opts={} supaya TIDAK memasang timer sungguhan (kalau tidak, test hang).
    await poller.tick({});
  } finally {
    Gateway.claimCommands = orig;
  }

  assert.equal(poller.getHealth().stopped, false,
    'poller tidak boleh `stop()` hanya karena 401');
  assert.equal(health.snapshot().degraded, true);
});

test('dispatcher jadwal tidak berhenti sendiri saat token 401', async () => {
  const dispatcher = require('../../src/gateway/scheduleDispatcher');
  health.reset();

  await dispatcher.tick({
    gateway: {
      async getAllSettings() { throw authError(); },
      async dispatchSchedules() { throw authError(); },
    },
  });

  assert.equal(dispatcher.getHealth().stopped, false,
    'dispatcher harus tetap berjalan setelah 401');
  assert.equal(health.snapshot().degraded, true);
});

  test('dispatcher menandai authFailed tanpa arti "hentikan"', async () => {
  const dispatcher = require('../../src/gateway/scheduleDispatcher');

  const stats = await dispatcher.runOnce({
    gateway: {
      async dispatchSchedules() { throw authError(); },
    },
  });

  assert.equal(stats.authFailed, true, 'status 401 harus ditandai authFailed');
  assert.equal(stats.fatal, false,
    'fatal tidak lagi berarti dispatcher dihentikan');
  assert.ok(stats.message.includes('Token API'), stats.message);
});

test('error jaringan biasa juga tercatat, bukan hanya 401', async () => {
  health.reset();
  await require('../../src/gateway/worker').tick({
    gateway: {
      async getAllSettings() { throw new Error('ECONNRESET'); },
      async claimQueue() { throw new Error('ECONNRESET'); },
    },
    sleepFn: async () => {},
  });
  const s = health.snapshot();
  assert.equal(s.degraded, true, 'jaringan putus juga harus terlihat');
  assert.equal(s.lastError, 'ECONNRESET');
});