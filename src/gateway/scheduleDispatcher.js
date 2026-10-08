/**
 * WA SCHEDULE - dispatcher di sisi Node.js (VPS).
 *
 * Ada JALUR SATU-SATUNYA yang mengubah pesan terjadwal menjadi pesan nyata:
 *
 *   scheduled_messages (status 'pending')
 *     -> Node menanyakan ke api.php tiap SCHEDULE_POLL_INTERVAL_SEC
 *        POST /api/v1/gateway/schedules/dispatch
 *     -> api.php memindahkan baris yang sudah waktunya tiba ke
 *        message_queue (status 'queued'), dengan next_attempt_at yang
 *        BERJEDA mengikuti gap yang diimport
 *     -> worker.js mengambil dari message_queue dan mengirim lewat WhatsApp
 *
 * Kenapa dispatcher-nya di Node, bukan cron di hosting:
 *   1. Node memang harus hidup supaya pesan bisa dikirim. Kalau Node mati,
 *      jadwal juga tidak akan terkirim - jadi cron di hosting tidak menambah
 *      kemampuan apa pun, hanya menambah konfigurasi yang bisa salah.
 *   2. Shared hosting sering tidak mengizinkan cron secepat itu.
 *
 * Kenapa pemindahan ke message_queue dilakukan api.php, bukan Node:
 *   Node tidak boleh menulis ke MySQL (arsitektur satu arah: Node menarik).
 *   Dan itu justru jadi satu titik sekaligus: api.php bisa memindahkan jadwal ke
 *   antrean dalam SATU transaksi. Kalau Node yang memutuskan "pDue" lalu
 *   melapor, ada jeda di mana dua proses bisa mengambil jadwal yang sama
 *   dan mengirim dua kali. Untuk pesan promosi, kirim dua kali = nomor
 *   pelanggan langsung memblokir.
 *
 * Test: tests/unit/scheduleDispatcher.test.js (gateway & timer dipalsukan).
 */

'use strict';

const { Gateway: RealGateway } = require('./client');
const bridgeHealth = require('./bridgeHealth');

/** Default interval penanyakan jadwal (detik). */
const POLL_FALLBACK_SEC = 15;

/**
 * Batas bawah interval. 1 detik berarti 60 request/menit ke hosting dan
 * akan kena rate limit tanpa ada manfaat.
 */
const POLL_MIN_SEC = 5;

/** Batas atas: tidak ada gunanya menanyakan lebih lambat dari ini. */
const POLL_MAX_SEC = 600;

/** Berapa banyak baris jadwal yang dipindahkan per satu panggilan. */
const DEFAULT_LIMIT = 50;

/** Batas atas limit yang boleh diminta (anti overwhelm per request). */
const MAX_LIMIT = DEFAULT_LIMIT * 4;

const DEFAULT_TIMER = {
  set: function (fn, ms) { return setTimeout(fn, ms); },
  clear: function (handle) { clearTimeout(handle); },
};

// ---------------------------------------------------------------- state --

let gw = RealGateway;
let timerApi = DEFAULT_TIMER;

let timer = null;
let running = false;
// Default-nya false (bukan true) supaya tick() bisa dipakai sebagai
// "jalankan satu putaran sekarang" tanpa harus start() dulu - itu yang
// dipakai dashboard untuk tombol "Kirim sekarang". Flag `stopped` governs
// loop, bukan satu kali jalan.
let stopped = false;
let intervalSec = POLL_FALLBACK_SEC;

// Jeda khusus untuk putaran berikutnya setelah bridge gagal. null = pakai
// interval normal.
let nextDelayMs = null;

/**
 * Ganti dependensi. Dipakai test supaya loop bisa dijalankan tanpa
 * api.php sungguhan dan tanpa menunggu waktu sungguhan.
 *
 * @param {{gateway?: object, timer?: {set:Function,clear:Function}}|null|undefined} next
 *        null/undefined/{}/key tidak ada = kembali ke default
 */
function setDeps(next) {
  const o = next || {};
  gw = o.gateway || RealGateway;
  timerApi = o.timer || DEFAULT_TIMER;
}

// -------------------------------------------------------------- helpers --

/** Hitung angka yang aman untuk ditampilkan (bukan NaN, bukan negatif). */
function toCount(value) {
  const n = Number(value);
  if (!Number.isFinite(n) || n <= 0) {
    return 0;
  }
  return Math.round(n);
}

/**
 * Ubah balasan api.php menjadi bentuk tetap.
 *
 * Balasan yang tidak lengkap TIDAK boleh jadi NaN: nilai NaN akan ikut
 * ke dashboard ("terkirim NaX pesan") dan operator tidak bisa membedakan
 * itu dari "benar-benar tidak ada yang terkirim".
 */
function normalizeStats(res) {
  const s = res && typeof res === 'object' ? res : {};
  return {
    dispatched: toCount(s.dispatched),
    queued: toCount(s.queued),
    skipped: toCount(s.skipped),
    remaining_due: toCount(s.remaining_due),
  };
}

/** Batasi limit supaya satu request tidak meminta ribuan baris. */
function clampLimit(value) {
  const n = Number(value);
  if (!Number.isFinite(n) || n <= 0) {
    return DEFAULT_LIMIT;
  }
  return Math.min(MAX_LIMIT, Math.max(1, Math.round(n)));
}

/**
 * Interval poll dari settings, dengan clamp.
 *
 * Setting datang dari dashboard sebagai string dan bisa berisi apa saja
 * kalau ada salah edit. Nilai ngawur harus jatuh ke default, bukan membuat
 * loop berhenti atau membanjiri hosting.
 *
 * @param {Record<string, unknown>|null} settings
 */
function resolveIntervalSec(settings) {
  const src = settings && typeof settings === 'object' ? settings : {};
  const n = Number(src.SCHEDULE_POLL_INTERVAL_SEC);

  if (!Number.isFinite(n) || n <= 0) {
    return POLL_FALLBACK_SEC;
  }
  return Math.min(POLL_MAX_SEC, Math.max(POLL_MIN_SEC, Math.round(n)));
}

// ------------------------------------------------------------- lifecycle --

function start() {
  stopped = false;
  nextDelayMs = null;
  // start() dua kali tidak boleh jadi dua loop: itu membuat proses jadwal
  // dua kali per detik dan membebani hosting.
  if (timer !== null) {
    return;
  }
  schedule(intervalSec * 1000);
}

function stop() {
  stopped = true;
  if (timer !== null) {
    timerApi.clear(timer);
    timer = null;
  }
}

function schedule(ms) {
  if (stopped) return;
  timer = timerApi.set(tick, ms);
}

/** Apakah loop sedang berjalan? Dipakai /health. */
function isRunning() {
  return !stopped && timer !== null;
}

// ------------------------------------------------------------------ tick --

/**
 * Satu kali percakapan dengan api.php.
 *
 * Tidak pernah melempar: dispatcher yang melempar akan mati diam-diam
 * (uncaughtRejection di index.js hanya menulis log), dan semua pesan
 * terjadwal berhenti terkirim tanpa ada yang diberi tahu.
 *
 * @param {{gateway?: object, limit?: number}} [opts]
 * @returns {Promise<{dispatched:number,queued:number,skipped:number,
 *                    remaining_due:number,error?:string,message?:string,
 *                    status?:number,fatal?:boolean}>}
 */
async function runOnce(opts) {
  const o = opts || {};
  const client = o.gateway || gw;

  try {
    const res = await client.dispatchSchedules(clampLimit(o.limit));
    return normalizeStats(res);
  } catch (e) {
    const status = e && typeof e.status === 'number' ? e.status : 0;
    const message = e && e.message ? e.message : String(e);

    // Dulu 401 dianggap "fatal" dan dispatcher dihentikan permanen. Itu
    // keliru: token salah bisa diperbaiki dari dashboard, dan dispatcher
    // yang mati berarti jadwal menumpuk tanpa pernah dikirim - tanpa error
    // yang terlihat dari dashboard. Sekarang ditandai supaya tick() tahu
    // cara 맡icornya: coba lagi dengan jeda bertingkat.
    return Object.assign(normalizeStats(null), {
      error: message,
      message: message,
      status: status,
      // Field ini tetap ada supaya tidak ada pemanggil yang rusak, tapi
      // tidak lagi berarti "hentikan dispatcher".
      fatal: false,
      authFailed: status === 401,
    });
  }
}

/**
 * Satu putaran loop: baca interval dari settings, panggil runOnce, lalu
 * jadwalkan putaran berikutnya.
 *
 * Dipanggil TANPA argumen = produksi, dan tunduk pada start()/stop():
 * begitu stop() dipanggil, tidak ada request lagi dan tidak ada timer baru.
 *
 * Dipanggil DENGAN {gateway} = satu kali jalan yang eksplisit (test, atau
 * pemicu manual). Ini TIDAK tunduk pada stop() dan TIDAK memasang timer -
 * kalau memasang timer, node --test tidak pernah selesai karena loop terus
 * hidup. Justru itu gunanya `running`: dua satu kali jalan yang bertumpuk
 * berarti jadwal bisa diproses dua kali.
 *
 * @param {{gateway?: object, limit?: number}} [opts]
 */
async function tick(opts) {
  const oneShot = !!opts;

  if (running || (!oneShot && stopped)) {
    return Object.assign(normalizeStats(null), { busy: true });
  }
  running = true;

  try {
    // Interval di-refresh satu kali per putaran supaya perubahan di
    // dashboard berlaku tanpa perlu restart Node.
    if (!opts || !opts.gateway) {
      try {
        const settings = await gw.getAllSettings();
        if (settings) {
          intervalSec = resolveIntervalSec(settings);
        }
      } catch (e) { /* pakai interval terakhir */ }
    }

    const stats = await runOnce(opts || {});

    if (stats.error) {
      bridgeHealth.recordFailure(
        new Error(stats.message),
        function (msg) { console.error(msg); }
      );
      nextDelayMs = bridgeHealth.nextDelayMs();
    } else {
      bridgeHealth.recordSuccess(function (msg) { console.log(msg); });
      nextDelayMs = null;
      if (stats.dispatched > 0) {
        console.log(
          `[schedule] ${stats.dispatched} pesan terjadwal masuk antrean`
          + (stats.remaining_due > 0 ? ` · ${stats.remaining_due} masih menunggu giliran` : '')
        );
      }
    }

    return stats;
  } finally {
    running = false;
    if (!opts) {
      schedule(nextDelayMs !== null ? nextDelayMs : intervalSec * 1000);
    }
  }
}

module.exports = {
  start,
  stop,
  tick,
  runOnce,
  getHealth: function () {
    return {
      running: !stopped,
      stopped: stopped,
      bridge: bridgeHealth.snapshot(),
    };
  },
  setDeps,
  isRunning,
  resolveIntervalSec,
  clampLimit,
  normalizeStats,
  POLL_FALLBACK_SEC,
  POLL_MIN_SEC,
  POLL_MAX_SEC,
  DEFAULT_LIMIT,
  MAX_LIMIT,
};
