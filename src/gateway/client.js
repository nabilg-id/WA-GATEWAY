/**
 * Klien HTTP untuk api.php di hosting.
 *
 * Arah PENTING: Node (VPS) SELALU yang inisiasi request ke api.php.
 * PHP TIDAK PERNAH memanggil VPS. Shared hosting sering memblokir
 * outbound ke IP/port non-standar, jadi kalau PHP yang memulai,
 * request akan timeout.
 *
 * Semua request memakai header Authorization: Bearer <token>.
 * Retry dengan backoff eksponensial kalau koneksi gagal (VPS <-> hosting
 * kadang drop; tidak boleh menjatuhkan seluruh gateway).
 */

const { cfg } = require('../config');

/** Status code yang TIDAK boleh di-retry. Lain dari itu coba lagi. */
const NO_RETRY_STATUS = [400, 401, 403, 404, 405, 409, 422];

/** Rem bersama saat api.php mengembalikan 429 supaya puluhan request paralel tidak ikut menabrak kuota. */
let rateLimitedUntil = 0;

/** Minimal yang dianggap sukses. */
function ok(res) {
  return res.status >= 200 && res.status < 300;
}

/**
 * Request inti ke api.php.
 *
 * @param {string} method GET/POST/PUT/DELETE
 * @param {string} path   path relatif dari /api/v1
 * @param {object|null} body
 * @param {object} opts   { timeoutMs, retries, signal }
 * @returns {Promise<object>} data saja (envelope sudah dibongkar)
 */
async function request(method, path, body, opts) {
  const o = opts || {};
  const url = cfg.gateway.baseUrl.replace(/\/$/, '') + path;

  const init = {
    method: method.toUpperCase(),
    headers: {
      'Authorization': 'Bearer ' + cfg.gateway.token,
      'Accept': 'application/json',
    },
  };

  if (body !== null && body !== undefined) {
    init.headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(body);
  }

  const maxRetries = o.retries !== undefined ? o.retries : 4;
  let attempt = 0;
  let lastErr = null;

  while (attempt <= maxRetries) {
    try {
      const waitGateMs = rateLimitedUntil - Date.now();
      if (waitGateMs > 0) {
        await sleep(Math.min(waitGateMs, 60000));
      }

      const controller = new AbortController();
      const timeout = setTimeout(function () { controller.abort(); }, o.timeoutMs || cfg.httpTimeoutMs);
      if (o.signal) {
        if (o.signal.aborted) { clearTimeout(timeout); throw new Error('aborted'); }
        o.signal.addEventListener('abort', function () { controller.abort(); }, { once: true });
      }

      let res;
      try {
        res = await fetch(url, Object.assign({}, init, { signal: controller.signal }));
      } finally {
        clearTimeout(timeout);
      }

      const text = await res.text();
      let json = null;
      try { json = text ? JSON.parse(text) : null; } catch (e) { /* bukan JSON */ }

      if (ok(res) && json && json.success) {
        return json.data;
      }

      // 401 -> token bridge salah. Jangan retry, tampilkan apa adanya.
      if (res.status === 401) {
        const err = new ApiError(
          (json && json.error) || 'Token bridge tidak valid. Periksa GATEWAY_TOKEN di .env.',
          401
        );
        err.response = json;
        throw err;
      }

      // 409 conflict / 422 validasi / 404 -> tidak retry.
      if (NO_RETRY_STATUS.indexOf(res.status) !== -1) {
        const err = new ApiError((json && json.error) || ('HTTP ' + res.status), res.status);
        err.response = json;
        err.meta = (json && json.meta) || {};
        throw err;
      }

      // 429 -> rate limit. Tunggu sesuai Retry-After lalu coba lagi.
      if (res.status === 429) {
        const retryAfter = (json && json.meta && json.meta.retry_after)
          || parseInt(res.headers.get('Retry-After') || '5', 10);
        const pauseMs = Math.min(Math.max(1, retryAfter), 60) * 1000;
        rateLimitedUntil = Math.max(rateLimitedUntil, Date.now() + pauseMs);
        await sleep(pauseMs);
        attempt++;
        lastErr = new ApiError('Rate limited, menunggu ' + retryAfter + 's', 429);
        continue;
      }

      // Lainnya (5xx, network error) -> retry dengan backoff.
      lastErr = new ApiError((json && json.error) || ('HTTP ' + res.status), res.status);
      lastErr.response = json;
      attempt++;
      if (attempt <= maxRetries) {
        await sleep(backoff(attempt));
      }
    } catch (e) {
      if (e instanceof ApiError) throw e;
      if (e && e.name === 'AbortError') {
        lastErr = new ApiError('Request timeout ke api.php', 0);
      } else {
        lastErr = e;
      }
      attempt++;
      if (attempt <= maxRetries) {
        await sleep(backoff(attempt));
      }
    }
  }

  // Semua retry habis.
  if (!(lastErr instanceof ApiError)) {
    lastErr = new ApiError(lastErr && lastErr.message ? lastErr.message : 'Gagal menghubungi api.php setelah ' + maxRetries + ' retry.', 0);
  }
  throw lastErr;
}

class ApiError extends Error {
  constructor(message, status) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.response = null;
    this.meta = {};
  }
}

function backoff(attempt) {
  const ms = cfg.retryBackoffMs * Math.pow(2, attempt - 1);
  // jitter supaya banyak worker tidak retry di saat yang sama
  return Math.min(ms + Math.floor(Math.random() * 500), cfg.retryMaxBackoffMs);
}

function sleep(ms) {
  return new Promise(function (r) { setTimeout(r, ms); });
}

// ----------------------------------------------------------- helper ----

const Gateway = {
  ApiError: ApiError,
  request: request,

  get(path, opts) { return request('GET', path, null, opts); },
  post(path, body, opts) { return request('POST', path, body || {}, opts); },
  put(path, body, opts) { return request('PUT', path, body || {}, opts); },

  // ---- command queue (Node menarik) -----------------------------------
  claimCommands(limit) {
    const q = limit ? '?limit=' + encodeURIComponent(String(limit)) : '';
    return request('GET', '/gateway/commands' + q, null, { retries: 2 });
  },

  ackCommand(commandId, okFlag, error, result) {
    return request('POST', '/gateway/commands/' + encodeURIComponent(String(commandId)) + '/ack', {
      ok: !!okFlag,
      error: error || '',
      result: result || null,
    }, { retries: 2 });
  },

  // ---- event push (Node melaporkan ke api.php) ------------------------
  reportStatus(deviceCode, status, note, phoneNumber) {
    const body = { device_code: deviceCode, status: status };
    if (note) body.note = note;
    if (phoneNumber) body.phone_number = phoneNumber;
    return request('POST', '/gateway/events/status', body, { retries: 3 });
  },

  reportQr(deviceCode, qr) {
    return request('POST', '/gateway/events/qr', {
      device_code: deviceCode, qr: qr || null,
    }, { retries: 3 });
  },

  reportPairingCode(deviceCode, code, phone) {
    return request('POST', '/gateway/events/pairing-code', {
      device_code: deviceCode, code: code, phone: phone
    }, { retries: 3 });
  },

  reportMessage(deviceCode, payload) {
    const body = Object.assign({ device_code: deviceCode }, payload);
    return request('POST', '/gateway/events/message', body, { retries: 3 });
  },

  // Daftar nama grup [{ jid, name }]. Dikirim sekali per sambungan.
  reportChats(deviceCode, chats) {
    return request('POST', '/gateway/events/chats', {
      device_code: deviceCode, chats: chats,
    }, { retries: 2 });
  },

  // ---- device & queue ------------------------------------------------

  // Daftar device untuk sinkronisasi boot. Endpoint /devices di api.php
  // dilindungi session dashboard, jadi Node butuh route /gateway/devices.
  listDevices() {
    return request('GET', '/gateway/devices', null, { retries: 2 });
  },

  // Klaim pesan pending secara atomik. WAJIB dipakai worker, bukan
  // GET /queue?status=pending (list-only, rawan double-kirim).
  claimQueue(limit, deviceCode) {
    return request('POST', '/gateway/queue/claim', {
      limit: limit || 10,
      device_code: deviceCode || '',
    }, { retries: 2 });
  },

  // Laporkan hasil kirim satu pesan (sukses/gagal + retry backoff).
  queueResult(queueId, ok, error) {
    return request('POST',
      '/gateway/queue/' + encodeURIComponent(String(queueId)) + '/result',
      { ok: !!ok, error: error || '' },
      { retries: 3 });
  },

  // Tunda pesan tanpa menaikkan attempts (device belum terhubung).
  deferQueue(queueId, delayMs, reason) {
    return request('POST',
      '/gateway/queue/' + encodeURIComponent(String(queueId)) + '/defer',
      { delay_ms: Math.round(delayMs), reason: reason || '' },
      { retries: 3 });
  },
  // ---- rule bot (Node ambil saat pesan masuk) -------------------------

  getReplies(deviceCode) {
    return request('GET', '/gateway/replies/' + encodeURIComponent(deviceCode), null, { retries: 2 })
      .catch(function () { return []; });
  },

  // ---- WA SCHEDULE ---------------------------------------------------

  /**
   * Minta api.php memindahkan jadwal yang sudah waktunya tiba ke antrean
   * kirim. Endpoint itu yang memutuskan pesan mana yang due dan menghitung
   * jarak antar pesannya - Node tidak punya akses tulis ke MySQL, dan juga
   * tidak boleh, karena itu bisa ter-kirim dua kali (lihat scheduleDispatcher.js).
   *
   * retries: 1. Kalau hosting lambat, putaran berikutnya (15 detik lagi)
   * akan mengambilnya - retry berlapis di sini cuma menambah beban saat
   * hosting sedang bermasalah.
   */
  dispatchSchedules(limit) {
    return request('POST', '/gateway/schedules/dispatch', {
      limit: limit || 50,
    }, { retries: 1, timeoutMs: 20000 });
  },

  // ---- settings (Node baca konfigurasi dinamis) -----------------------
  getSetting(key) {
    return request('GET', '/settings', null, { retries: 2 })
      .then(function (s) { return s && s[key]; })
      .catch(function () { return null; });
  },

  /**
   * Semua setting sekaligus.
   *
   * Dipakai worker untuk membaca rentang jeda anti-ban
   * (MESSAGE_DELAY_MIN / MESSAGE_DELAY_MAX) dalam satu panggilan,
   * bukan satu request per setting.
   */
  getAllSettings() {
    return request('GET', '/settings', null, { retries: 2 })
      .catch(function () { return null; });
  },

  // ---- WA BOT AI -----------------------------------------------------------

  /**
   * Konfigurasi AI + kunci Gemini untuk satu device.
   *
   * Responsnya {enabled, instruction, model, api_key, reason}. Field reason
   * hanya diisi kalau AI tidak bisa jalan (no_owner, no_api_key, dan
   * seterusnya) supaya Node tidak perlu menebak.
   *
   * Timeout sengaja pendek (5 detik, bukan 8 seperti ke Gemini): endpoint
   * ini hanya baca database, dan selama dia lambat pemesan sudah menunggu
   * sebelum AI sempat menjawab. Retry 1 supaya satu kegagalan sesaat tidak
   * langsung mematikan AI untuk satu pesan.
   *
   * Kembalikan null kalau gagal. null berarti "AI tidak bisa dipakai",
   * dan pemanggil harus fell back ke rule manual - bukan melempar error.
   */
  getAiBot(deviceCode) {
    return request('GET', '/gateway/ai-bot/' + encodeURIComponent(deviceCode), null, {
      retries: 1, timeoutMs: 5000,
    }).catch(function () { return null; });
  },

  /**
   * Catat satu balasan AI yang benar-benar terkirim.
   *
   * Sengaja tidak melempar error: gagalnya penghitungan tidak boleh
   * mengubah apa yang terjadi pada pengirim pesan.
   */
  noteAiHit(deviceCode) {
    return request('POST', '/gateway/ai-bot/' + encodeURIComponent(deviceCode) + '/hit', null, {
      retries: 0, timeoutMs: 5000,
    }).catch(function () { return null; });
  },
};

module.exports = { Gateway, ApiError };