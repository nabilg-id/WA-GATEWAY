/**
 * Konfigurasi aplikasi Node.js (VPS side).
 *
 * Membaca .env lewat dotenv. Fungsi getter memastikan setiap nilai
 * punya default yang aman supaya aplikasi tetap jalan walau .env
 * tidak lengkap - kecuali GATEWAY_TOKEN yang WAJIB ada.
 */

require('dotenv').config();

const REQUIRED = ['GATEWAY_TOKEN'];

const cfg = {
  gateway: {
    baseUrl: process.env.GATEWAY_BASE_URL || 'http://localhost/wa-gateway/api.php/api/v1',
    token:   process.env.GATEWAY_TOKEN   || '',
  },
  port:               parseInt(process.env.PORT || '3000', 10),
  timezone:           process.env.TZ || 'Asia/Jakarta',
  baileysLogLevel:    process.env.BAILEYS_LOG_LEVEL || 'warn',
  pollIntervalSec:    parseInt(process.env.POLL_INTERVAL_SEC || '3', 10),
  maxRetryAttempts:   parseInt(process.env.MAX_RETRY_ATTEMPTS || '3', 10),
  httpTimeoutMs:      20000,
  retryBackoffMs:     1500,
  retryMaxBackoffMs:  30000,
};

/** Validasi konfigurasi wajib. Lempar kalau GATEWAY_TOKEN kosong. */
function validate() {
  const missing = REQUIRED.filter(function (k) {
    return !cfg[k.split('_')[0].toLowerCase()] && !cfg.gateway.token;
  });
  if (!cfg.gateway.token) {
    throw new Error('GATEWAY_TOKEN wajib diisi di .env. Dapatkan dari Settings -> Rotate Token di dashboard.');
  }
  if (!cfg.gateway.baseUrl) {
    throw new Error('GATEWAY_BASE_URL wajib diisi di .env.');
  }
}

module.exports = { cfg, validate };