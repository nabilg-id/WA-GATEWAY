/**
 * Health jembatan Node.js <-> api.php.
 *
 * Kenapa file ini ada:
 *
 * Worker, poller, dan scheduleDispatcher semuanya dulunya memanggil
 * `stop()` begitu dapat 401, lalu tidak pernah mencoba lagi. Satu kali
 * token tidak cocok berarti pengiriman mati sampai proses Node di-restart.
 *
 * Yang membuat itu berbahaya bukan mati-nya worker, tapi TIDAK TAMPANYA:
 * status device tetap `connected` dan `last_seen_at` tetap segar, karena
 * itu jalur event WhatsApp yang terpisah dari worker. Dashboard terlihat
 * sehat sementara pesan menumpuk di antrean tanpa pernah keluar.
 *
 * Aturan di sini:
 *   - 401 TIDAK pernah menghentikan apa pun. Itu kondisi yang bisa
 *     diperbaiki (token diubah, PHP restart), jadi harus ditunggu.
 *   - Jeda antar percobaan naik bertahap supaya tidak membanjiri log/API
 *     saat bridge mati lama, tapi tetap pulih cepat kalau hanya sesaat.
 *     transisi, bukan setiap poll - supaya tidak spam log.
 *   - Error yang SAMA berulang tidak dihitung ulang. Kalau tidak, satu
 *     gangguan panjang akan dilaporkan sebagai ribuan masalah berbeda.
 */

'use strict';

/** Jeda paling singkat antar percobaan (ms). */
const MIN_DELAY_MS = 2000;

/** Jeda terpanjang (ms). Setelah ini,_polling_ sama saja saja. */
const MAX_DELAY_MS = 120000;

/**
 * Error yang SAMA berulang tidak menambah penghitung kegagalan.
 *
 * Tanpa ini, satu outage 10 menit dengan poll tiap 3 detik akan dilaporkan
 * sebagai 200 masalah berbeda, dan operator mengejarshield yang tidak ada.
 */
const REPEAT_AFTER = 12;

/** @type {{failures:number,lastError:?string,lastOkAt:?number,degradedSince:?number,lastNoticeAt:?number,wasDegraded:boolean}} */
const state = {
  failures: 0,
  lastError: null,
  lastOkAt: null,
  degradedSince: null,
  lastNoticeAt: null,
  wasDegraded: false,
};

/**
 * Jeda sebelum percobaan berikutnya.
 *
 * 2s, 4s, 8s, 16s, ... sampai 120s lalu berhenti di situ.
 *
 * @returns {number} milidetik
 */
function nextDelayMs() {
  const n = Math.max(1, state.failures);
  // 2^n * MIN, dibatasi MAX. Shift dihitung manual supaya tidak jadi
  // Infinity pada attempt yang sangat besar.
  const scaled = MIN_DELAY_MS * Math.pow(2, Math.min(n - 1, 20));
  return Math.min(MAX_DELAY_MS, Math.max(MIN_DELAY_MS, Math.round(scaled)));
}

/**
 * Catat satu kegagalan.
 *
 * @param {Error|string} err
 * @param {(msg:string, snapshot:object)=>void} [onDegrade] dipanggil sekali
 *        saat masuk kondisi degraded
 * @returns {boolean} true kalau ini transisi MASUK degraded
 */
function recordFailure(err, onDegrade) {
  const message = err && err.message ? err.message : String(err || 'tidak diketahui');

  const repeat = state.lastError === message;
  state.failures = repeat ? state.failures + 1 : 1;
  state.lastError = message;

  // Beri tahu saat pertama kali bermasalah, lalu diulang setiap REPEAT_AFTER
  // kegagalan. Tanpa pengingat berkala, operator akan melupakan masalah
  // yang masih berlangsung - dan tidak ada yang berubah di dashboard.
  //
  // Jangan pakai `degradedSince` sebagai syarat di sini: field itu sudah
  // terisi sejak kegagalan pertama, jadi高的 pemeriksaan kedua tidak akan
  // pernah terjadi.
  const shouldNotice = state.failures === 1 || state.failures === REPEAT_AFTER;

  if (!state.degradedSince) {
    state.degradedSince = Date.now();
  }

  if (shouldNotice && typeof onDegrade === 'function') {
    onDegrade(
      `[bridge] Jembatan ke api.php bermasalah (${state.failures}x berturut-turut): `
      + message + '. Trying lagi dalam ' + Math.round(nextDelayMs() / 1000) + ' detik.',
      snapshot()
    );
  }

  return shouldNotice;
}

/**
 * Catat satu keberhasilan.
 *
 * @param {(msg:string, snapshot:object)=>void} [onRecovered]
 * @returns {boolean} true kalau ini transisi KELUAR degraded
 */
function recordSuccess(onRecovered) {
  const wasDegraded = state.degradedSince !== null;
  const howLong = wasDegraded ? Math.round((Date.now() - state.degradedSince) / 1000) : 0;
  const reason = state.lastError;

  state.failures = 0;
  state.lastError = null;
  state.lastOkAt = Date.now();
  state.degradedSince = null;
  state.wasDegraded = false;

  if (wasDegraded && typeof onRecovered === 'function') {
    onRecovered(
      `[bridge] Jembatan pulih setelah ${howLong} detik`
      + (reason ? ` (sebelumnya: ${reason})` : '') + '.',
      snapshot()
    );
    return true;
  }

  return false;
}

/**
 * Cuplikan state untuk /health dan log.
 *
 * Selalu objek BARU, jadi pemanggil tidak bisa mengubah state internal.
 *
 * @returns {{failures:number,degraded:boolean,lastError:?string,
 *            lastOkAt:?number,degradedSince:?number,degradedForSec:?number,
 *            nextDelayMs:number}}
 */
function snapshot() {
  return {
    failures: state.failures,
    degraded: state.degradedSince !== null,
    lastError: state.lastError,
    lastOkAt: state.lastOkAt,
    degradedSince: state.degradedSince,
    degradedForSec: state.degradedSince === null
      ? null
      : Math.round((Date.now() - state.degradedSince) / 1000),
    nextDelayMs: nextDelayMs(),
  };
}

/** Kembalikan ke keadaan awal (dipakai test). */
function reset() {
  state.failures = 0;
  state.lastError = null;
  state.lastOkAt = null;
  state.degradedSince = null;
  state.lastNoticeAt = null;
  state.wasDegraded = false;
}

module.exports = {
  nextDelayMs,
  recordFailure,
  recordSuccess,
  snapshot,
  reset,
  MIN_DELAY_MS,
  MAX_DELAY_MS,
  REPEAT_AFTER,
};