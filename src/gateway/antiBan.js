/**
 * Anti-ban: jeda antar pesan.
 *
 * Kenapa file ini terpisah dari worker.js:
 *
 * Worker mengirim pesan dengan pola
 *     for (const q of items) { await sendOne(q); }
 * lalu poll lagi 700ms kemudian. Itu pola yang paling cepat membuat
 * nomor kena ban WhatsApp. Setiap pesan dikirim secepat mesin bisa,
 * berulang, ke penerima yang sama.
 *
 * Settings MESSAGE_DELAY_MIN / MESSAGE_DELAY_MAX sudah ada di dashboard
 * ("Delay antar pesan 3-7 detik") dan di schema, tapi TIDAK PERNAH
 * dipakai: randomDelayMs() di lib/ratelimit.php tidak punya satu pun
 * pemanggil. Jadi yang tampil di UI adalah angka yang tidak berefek.
 *
 * Modul ini mengubah angka itu jadi jeda yang benar-benar dijalankan.
 */

'use strict';

// Batas atas jeda. 120 detik = 2 menit. Di atas itu, antrean menumpuk
// dan user mengira gateway-nya mati. Ini ceiling, bukan target.
const MAX_DELAY_MS = 120000;

// Default dipakai kalau settings belum ada / tidak terbaca.
const DEFAULT_MIN_MS = 3000;
const DEFAULT_MAX_MS = 7000;

/**
 * Jeda acak antara min dan max (milidetik, inklusif).
 *
 * @param {number} min
 * @param {number} max
 * @returns {number}
 */
function pickDelayMs(min, max) {
  const lo = Math.min(min, max);
  const hi = Math.max(min, max);
  return lo + Math.floor(Math.random() * (hi - lo + 1));
}

/**
 * Baca rentang jeda dari settings gateway.
 *
 * Settings datang dari api.php sebagai object string, dan bisa berisi
 * apa saja kalau ada yang salah edit. Jadi setiap nilai disanitasi:
 * bukan angka, negatif, nol, atau nilai yang berlebihan semuanya dijatuhkan.
 *
 * @param {Record<string, unknown>} settings
 * @returns {{min: number, max: number}}
 */
function resolveDelayRange(settings) {
  const src = settings && typeof settings === 'object' ? settings : {};

  const toMs = (value, fallback) => {
    const n = Number(value);
    if (!Number.isFinite(n) || n <= 0) {
      return fallback;
    }
    return Math.min(MAX_DELAY_MS, Math.round(n));
  };

  let min = toMs(src.MESSAGE_DELAY_MIN, DEFAULT_MIN_MS);
  let max = toMs(src.MESSAGE_DELAY_MAX, DEFAULT_MAX_MS);

  // Setting bisa terbalik (min > max) karena salah ketik di dashboard.
  if (min > max) {
    const t = min;
    min = max;
    max = t;
  }

  return { min, max };
}

/**
 * Apakah perlu menunda SETELAH mengirim pesan pada indeks `index`.
 *
 * Kalau ini true untuk pesan terakhir, satu pesan pun akan menunggu
 * 3-7 detik sebelum worker poll lagi - tidak ada gunanya.
 *
 * @param {number} index indeks 0-based dari pesan yang BARU dikirim
 * @param {number} total jumlah pesan dalam batch
 * @returns {boolean}
 */
function shouldDelayAfter(index, total) {
  if (total <= 0) {
    return false;
  }
  return index < total - 1;
}

module.exports = {
  pickDelayMs,
  resolveDelayRange,
  shouldDelayAfter,
  MAX_DELAY_MS,
};