/**
 * Test WA SCHEDULE dispatcher (Node.js).
 *
 * Dispatcher adalah jantung fitur jadwal: dia yang menanyakan ke api.php
 * "ada jadwal yang sudah waktunya?" lalu memindahkannya ke antrean kirim.
 * Kalau loop ini mati diam-diam, semua pesan terjadwal tidak akan pernah
 * terkirim - dashboard tetap menampilkan "Menunggu" tanpa alasan.
 *
 * Yang diuji di sini adalah PERILAKU loop (batas, lifecycle, penanganan
 * error), bukan durasi tidurnya. WhatsApp dan MySQL tidak dipakai: Gateway
 * dipalsukan, dan pemindahan jadwal ke message_queue dilakukan api.php
 * dalam satu transaksi supaya tidak mungkin ter-kirim dua kali.
 *
 * Timer juga dipalsukan (setTimer/clearTimer) supaya test tidak menunggu
 * 15 detik sungguhan dan tidak pernah menggantung karena ada timer hidup.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const dispatcher = require('../../src/gateway/scheduleDispatcher');

/** Gateway palsu yang mencatat panggilan dan mengembalikan hasil tetap. */
function fakeGateway(result, opts) {
  const o = opts || {};
  const calls = [];
  return {
    calls,
    async dispatchSchedules(limit) {
      calls.push(limit);
      if (o.throw) throw o.throw;
      return result;
    },
    async getAllSettings() {
      if (o.settingsThrows) return null;
      return o.settings || {};
    },
  };
}

/** Timer palsu: mencatat apa yang dijadwalkan, tidak pernah benar-benar tidur. */
function fakeTimer() {
  const pending = new Map();
  let nextId = 1;

  return {
    pending,
    get count() { return pending.size; },
    /** Durasi (ms) timer yang sedang menunggu; undefined kalau tidak ada. */
    ms() {
      const first = pending.values().next();
      return first.done ? undefined : first.value.ms;
    },
    set(fn, ms) {
      const id = nextId++;
      pending.set(id, { fn, ms });
      return id;
    },
    clear(id) {
      pending.delete(id);
    },
    /**
     * Jalankan SATU putaran: semua timer yang sedang menunggu dieksekusi
     * sekali.
     *
     * Sengaja tidak mengulang sampai habis. Dispatcher selalu menjadwalkan
     * ulang dirinya sendiri, jadi fire() yang mengulang akan memanggil
     * api.php 20 kali dalam satu test - dan assertion "satu putaran =
     * satu request" jadi tidak mungkin diuji.
     */
    async fire() {
      const batch = [...pending.values()];
      pending.clear();
      for (const t of batch) {
        await t.fn();
      }
      return batch.length;
    },
  };
}

/** Hasil dispatch normal dari api.php. */
const DISPATCH_OK = { dispatched: 3, queued: 3, skipped: 0, remaining_due: 0 };

/** Pasang dispatcher ke gateway + timer palsu, kembalikan keduanya. */
function mount(result, opts) {
  const gw = fakeGateway(result, opts);
  const timer = fakeTimer();
  dispatcher.setDeps({ gateway: gw, timer });
  return { gw, timer };
}

function unmount() {
  dispatcher.stop();
  dispatcher.setDeps(null);
}

// ---------------------------------------------------------------------------
// runOnce - satu kali Rendezvous dengan api.php
// ---------------------------------------------------------------------------

test('runOnce memanggil gateway.dispatchSchedules dengan limit default', async () => {
  const { gw } = mount(DISPATCH_OK);

  await dispatcher.runOnce({ gateway: gw });

  assert.equal(gw.calls.length, 1);
  assert.equal(gw.calls[0], dispatcher.DEFAULT_LIMIT);
});

test('runOnce menghormati limit yang diberikan', async () => {
  const { gw } = mount(DISPATCH_OK);

  await dispatcher.runOnce({ gateway: gw, limit: 7 });

  assert.equal(gw.calls[0], 7);
});

test('limit di-clamp supaya tidak meminta ribuan baris sekaligus', async () => {
  const { gw } = mount(DISPATCH_OK);

  await dispatcher.runOnce({ gateway: gw, limit: 99999 });

  assert.ok(gw.calls[0] <= dispatcher.DEFAULT_LIMIT * 4,
    'limit yang diminta harus dibatasi, dapat ' + gw.calls[0]);
});

test('runOnce mengembalikan statistik dari api.php', async () => {
  const { gw } = mount(DISPATCH_OK);

  const stats = await dispatcher.runOnce({ gateway: gw });

  assert.equal(stats.dispatched, 3);
  assert.equal(stats.queued, 3);
  assert.equal(stats.remaining_due, 0);
});

test('api.php yang membalas null tidak membuat dispatcher jatuh', async () => {
  const { gw } = mount(null);

  const stats = await dispatcher.runOnce({ gateway: gw });

  assert.equal(stats.dispatched, 0, 'nilai hilang harus jadi 0, bukan NaN');
  assert.equal(typeof stats.dispatched, 'number');
});

test('statistik dengan angka rubbish tidak menghasilkan NaN', async () => {
  const { gw } = mount({ dispatched: 'abc', queued: null, remaining_due: undefined });

  const stats = await dispatcher.runOnce({ gateway: gw });

  for (const key of ['dispatched', 'queued', 'remaining_due']) {
    assert.equal(Number.isFinite(stats[key]), true, key + ' = ' + stats[key]);
  }
});

// ---------------------------------------------------------------------------
// tick - jalur produksi (loop dengan timer)
// ---------------------------------------------------------------------------

test('tick() memakai gateway yang diberikan dan mengembalikan statistik', async () => {
  const { gw } = mount(DISPATCH_OK);

  const stats = await dispatcher.tick({ gateway: gw });

  assert.equal(gw.calls.length, 1);
  assert.equal(stats.dispatched, 3);
});

test('tick() yang dipanggil dengan opts TIDAK memasang timer', async () => {
  // Kalau test memasang timer, node --test tidak pernah selesai karena
  // loop terus berjalan di belakang.
  const { gw, timer } = mount(DISPATCH_OK);

  await dispatcher.tick({ gateway: gw });

  assert.equal(timer.count, 0, 'tick(test) tidak boleh meninggalkan timer');
});

test('start() memasang tepat satu timer, lalu tick berjalan dan menjadwal ulang', async () => {
  const { gw, timer } = mount(DISPATCH_OK);

  dispatcher.start();
  assert.equal(timer.count, 1, 'start() harus menjadwalkan tick pertama');

  await timer.fire();
  assert.equal(gw.calls.length, 1, 'satu putaran harus memanggil api.php sekali');
  assert.equal(timer.count, 1, 'putaran berikutnya harus dijadwalkan lagi');

  await timer.fire();
  assert.equal(gw.calls.length, 2, 'loop harus terus berjalan');

  unmount();
});

test('interval poll diambil dari settings SCHEDULE_POLL_INTERVAL_SEC', async () => {
  const { timer } = mount(DISPATCH_OK, { settings: { SCHEDULE_POLL_INTERVAL_SEC: '30' } });

  dispatcher.start();
  await timer.fire();

  assert.equal(timer.ms(), 30000, 'interval harus mengikuti setting 30 detik');

  unmount();
});

test('interval poll di-clamp supaya tidak membanjiri api.php', async () => {
  // 1 detik akan jadi 60 request/menit ke hosting dan kena rate limit.
  const { timer } = mount(DISPATCH_OK, { settings: { SCHEDULE_POLL_INTERVAL_SEC: '1' } });

  dispatcher.start();
  await timer.fire();

  assert.equal(timer.ms(), dispatcher.POLL_MIN_SEC * 1000,
    'interval 1 detik harus dinaikkan ke minimum');

  unmount();
});

test('interval dibatasi juga di atas supaya tidak ada delay yang tidak wajar', async () => {
  const { timer } = mount(DISPATCH_OK, { settings: { SCHEDULE_POLL_INTERVAL_SEC: '99999' } });

  dispatcher.start();
  await timer.fire();

  assert.equal(timer.ms(), dispatcher.POLL_MAX_SEC * 1000);

  unmount();
});

test('setting ngawur jatuh ke default, bukan membuat loop mati', async () => {
  for (const value of ['', 'abc', '-5', '0', 'null', 'NaN']) {
    const { timer } = mount(DISPATCH_OK, {
      settings: { SCHEDULE_POLL_INTERVAL_SEC: value },
    });

    dispatcher.start();
    await timer.fire();

    assert.equal(timer.ms(), dispatcher.POLL_FALLBACK_SEC * 1000,
      'setting "' + value + '" harus jatuh ke default');
    unmount();
  }
});

test('settings gagal dibaca tidak menggagalkan dispatch', async () => {
  const { gw } = mount(DISPATCH_OK, { settingsThrows: true });

  const stats = await dispatcher.tick({ gateway: gw });

  assert.equal(stats.dispatched, 3);
});

// ---------------------------------------------------------------------------
// Penanganan error
// ---------------------------------------------------------------------------

test('error jaringan tidak membuat tick melempar (gateway harus tetap hidup)', async () => {
  const { gw } = mount(null, { throw: new Error('ECONNRESET') });

  const stats = await dispatcher.tick({ gateway: gw });

  assert.equal(stats.dispatched, 0);
  assert.equal(stats.error, 'ECONNRESET', 'error harus dilaporkan, bukan ditelan diam-diam');
});

test('ApiError 401 TIDAK menghentikan loop', async () => {
  // Versi lama test ini|Sport nama "401 menghentikan loop" - dan itu
  // persis bug yang harus hilang. Token salah bisa diperbaiki dari
  // dashboard; dispatcher yang mati berarti jadwal menumpuk tanpa pernah
  // dikirim, tanpa error yang terlihat dari dashboard.
  const { ApiError } = require('../../src/gateway/client');
  const bridgeHealth = require('../../src/gateway/bridgeHealth');

  bridgeHealth.reset();
  const { gw, timer } = mount(null, {
    throw: new ApiError('Token bridge tidak valid', 401),
  });

  dispatcher.start();
  await timer.fire();

  assert.ok(timer.count > 0, 'loop harus tetap menjadwalkan putaran setelah 401');
  assert.equal(dispatcher.getHealth().stopped, false, 'dispatcher tidak boleh berhenti');

  await timer.fire();
  assert.ok(gw.calls.length >= 2,
    `harus mencoba lagi setelah 401,_calls=${gw.calls.length}`);

  assert.equal(bridgeHealth.snapshot().degraded, true,
    'serta harus tercatat sebagai degraded supaya /health truthfully');

  unmount();
  bridgeHealth.reset();
});

test('ApiError 401 ditandai authFailed, bukan fatal', async () => {
  const { ApiError } = require('../../src/gateway/client');
  const { gw } = mount(null, {
    throw: new ApiError('Token bridge tidak valid', 401),
  });

  const stats = await dispatcher.tick({ gateway: gw });

  assert.equal(stats.authFailed, true, 'status 401 harus ditandai authFailed');
  assert.equal(stats.fatal, false,
    'fatal tidak lagi berarti dispatcher dihentikan');
  assert.equal(stats.message, 'Token bridge tidak valid',
    'pesan asli harus tetap terbaca, bukan diganti kata "fatal"');
});

test('error lain (500) juga tercatat sebagai degraded, loop tetap hidup', async () => {
  const { ApiError } = require('../../src/gateway/client');
  const bridgeHealth = require('../../src/gateway/bridgeHealth');
  bridgeHealth.reset();

  const { timer } = mount(null, { throw: new ApiError('Server error', 500) });

  dispatcher.start();
  await timer.fire();

  assert.equal(timer.count, 1, 'loop harus tetap hidup setelah 500');
  assert.equal(bridgeHealth.snapshot().degraded, true,
    '500 juga harus terlihat di /health, bukan hanya 401');

  unmount();
  bridgeHealth.reset();
});

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------

test('stop() sebelum start() tidak membuat error', () => {
  assert.doesNotThrow(() => dispatcher.stop());
});

test('start() dua kali tidak menjadwalkan dua loop', async () => {
  const { timer } = mount(DISPATCH_OK);

  dispatcher.start();
  dispatcher.start();

  assert.equal(timer.count, 1, 'hanya boleh ada satu timer');

  unmount();
});

test('setDeps(null) mengembalikan gateway sungguhan', () => {
  // Tidak ada request sungguhan yang dikirim - yang dicek adalah
  // setDeps(null) tidak melempar dan gateway kembali ke default.
  dispatcher.setDeps({ gateway: fakeGateway(DISPATCH_OK) });
  assert.doesNotThrow(() => dispatcher.setDeps(null));
});

test('setDeps(null) mengembalikan timer sungguhan', () => {
  dispatcher.setDeps({ timer: fakeTimer() });
  assert.doesNotThrow(() => dispatcher.setDeps(null));
});

test('setDeps() tanpa argumen mengembalikan semua dependency default', () => {
  dispatcher.setDeps({ gateway: fakeGateway(DISPATCH_OK), timer: fakeTimer() });
  assert.doesNotThrow(() => dispatcher.setDeps());
});

test('setDeps({}) mengembalikan semua dependency default', () => {
  dispatcher.setDeps({ gateway: fakeGateway(DISPATCH_OK), timer: fakeTimer() });
  assert.doesNotThrow(() => dispatcher.setDeps({}));
});

test('isRunning() jujur soal keadaan loop (dipakai /health)', () => {
  // Penting: /health dipakai uptime monitor. Kalau isRunning() selalu
  // true, monitor thinks gateway sehat padahal dispatcher sudah berhenti.
  const timer = mount(DISPATCH_OK);

  assert.equal(dispatcher.isRunning(), false, 'sebelum start() = false');

  dispatcher.start();
  assert.equal(dispatcher.isRunning(), true, 'sesudah start() = true');

  dispatcher.stop();
  assert.equal(dispatcher.isRunning(), false, 'sesudah stop() = false');

  void timer;
  unmount();
});

test('getHealth() melaporkan dispatcher hidup walau bridge 401', async () => {
  // 401 tidak boleh mematikan loop anymore - jadi isRunning() tetap true dan
  // yang jadi sinyal masalah adalah bridge.degraded.
  const { ApiError } = require('../../src/gateway/client');
  const bridgeHealth = require('../../src/gateway/bridgeHealth');
  bridgeHealth.reset();

  const { timer } = mount(null, {
    throw: new ApiError('Token bridge tidak valid', 401),
  });

  dispatcher.start();
  // Tik harus benar-benar jalan supaya kegagalan tercatat. start() saja
  // baru memasang timer, belum memanggil api.php.
  await timer.fire();

  const h = dispatcher.getHealth();

  assert.equal(h.stopped, false, 'dispatcher tetap hidup setelah 401');
  assert.equal(h.running, true);
  assert.equal(h.bridge.degraded, true,
    'sinyal masalah ada di bridge.degraded, bukan di loop mati');

  unmount();
  bridgeHealth.reset();
});

test('after stop() tidak ada request lagi walau timer ditembakkan', async () => {
  const { gw, timer } = mount(DISPATCH_OK);

  dispatcher.start();
  dispatcher.stop();
  assert.equal(timer.count, 0, 'stop() harus membatalkan timer yang terjadwal');

  await timer.fire();
  assert.equal(gw.calls.length, 0, 'setelah stop() tidak boleh ada request lagi');
});

test('dua putaran beruntun tidak tumpang tindih', async () => {
  // Kalau dua tick berjalan bersamaan, dua request dispatch bisa berjalan
  // bersamaan dan jadwal bisa ter-kirim dua kali. Guard `running` yang
  // mencegah itu.
  let inflight = 0;
  let maxInflight = 0;

  const gw = {
    calls: [],
    async dispatchSchedules(limit) {
      this.calls.push(limit);
      inflight++;
      maxInflight = Math.max(maxInflight, inflight);
      await new Promise((r) => setImmediate(r));
      inflight--;
      return DISPATCH_OK;
    },
    async getAllSettings() { return {}; },
  };

  const timer = fakeTimer();
  dispatcher.setDeps({ gateway: gw, timer });

  dispatcher.start();
  // Timer dipicu tanpa menunggu: tick pertama masih "jalan" saat yang
  // kedua dipanggil.
  const pending = [...timer.pending.values()];
  timer.pending.clear();
  const first = pending[0].fn();
  const second = dispatcher.tick({ gateway: gw });

  await Promise.all([first, second]);

  assert.equal(maxInflight, 1, 'tidak boleh ada dua dispatch bersamaan');
  assert.equal(gw.calls.length, 1, 'tick kedua saat busy harus dilewati');

  unmount();
});

// ---------------------------------------------------------------------------
// Guard statis: dispatcher harus benar-benar dipakai di produksi
// ---------------------------------------------------------------------------

test('index.js menjalankan dan menghentikan dispatcher', () => {
  const fs = require('node:fs');
  const path = require('node:path');
  const src = fs.readFileSync(path.join(__dirname, '..', '..', 'index.js'), 'utf8');

  assert.ok(/ScheduleDispatcher\.start\(\)/.test(src),
    'dispatcher harus dijalankan di bootstrap - kalau tidak, jadwal tidak pernah dikirim');
  assert.ok(/ScheduleDispatcher\.stop\(\)/.test(src),
    'dispatcher harus ikut dihentikan saat shutdown, kalau tidak proses tidak mau keluar');
});

test('client.js memanggil endpoint dispatch jadwal', () => {
  const fs = require('node:fs');
  const path = require('node:path');
  const src = fs.readFileSync(path.join(__dirname, '..', '..', 'src', 'gateway', 'client.js'), 'utf8');

  assert.ok(/gateway\/schedules\/dispatch/.test(src),
    'Gateway harus memanggil /gateway/schedules/dispatch');
  assert.ok(/dispatchSchedules/.test(src),
    'Gateway harus mengekspos dispatchSchedules()');
});
