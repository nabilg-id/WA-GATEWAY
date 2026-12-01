/**
 * SessionManager: lifecycle koneksi Baileys per device.
 *
 * Setiap device_code punya satu sock Baileys. Reconnect dengan guard
 * anti-duplicate (kalau startWA dipanggil dua kali untuk code yang
 * sama, yang kedua no-op). Auth state disimpan di sessions/<code>.
 *
 * Semua event (QR, status, pesan masuk, balasan) dilaporkan ke
 * api.php lewat Gateway client - bukan ke Socket.IO seperti versi lama.
 */

const path = require('path');
const fs = require('fs');
const { default: makeWASocket, useMultiFileAuthState, DisconnectReason, Browsers, fetchLatestBaileysVersion, fetchLatestWaWebVersion } = require('@whiskeysockets/baileys');
const pino = require('pino');
const qrcode = require('qrcode');
const { cfg } = require('../config');
const { Gateway } = require('../gateway/client');
const { handleMessage } = require('./handler');

const SESSIONS_DIR = path.join(process.cwd(), 'sessions');

// Cooldown setelah kena throttle WhatsApp (428).
// Sengaja besar: mencoba connecting saat sedang dibatasi hanya memperpanjang
// penundaan. Mending diam beberapa menit daripada mengirim permintaan
// berulang ke IP sendiri.
const THROTTLE_COOLDOWN_MS = 5 * 60 * 1000;      // 5 menit
const THROTTLE_COOLDOWN_MAX_MS = 20 * 60 * 1000;  // 20 menit

/** @type {Map<string, { sock: object, status: string, connecting: boolean }>} */
const sessions = new Map();

let cachedWaVersion = null;
let cachedWaVersionAt = 0;
const WA_VERSION_TTL_MS = 60 * 60 * 1000; // cache 1 jam agar 40+ device tidak spam sw.js

async function resolveLiveWaVersion() {
  if (cachedWaVersion && (Date.now() - cachedWaVersionAt) < WA_VERSION_TTL_MS) {
    return cachedWaVersion;
  }

  // 1. Ambil langsung dari web.whatsapp.com/sw.js (paling akurat saat JSON statis Baileys tertinggal)
  if (typeof fetchLatestWaWebVersion === 'function') {
    try {
      const res = await fetchLatestWaWebVersion({});
      if (res && Array.isArray(res.version) && res.version.length === 3 && res.isLatest) {
        cachedWaVersion = res.version;
        cachedWaVersionAt = Date.now();
        return cachedWaVersion;
      }
    } catch (_) { /* lanjut ke direct sw.js fetch */ }
  }

  try {
    const resp = await fetch('https://web.whatsapp.com/sw.js', {
      method: 'GET',
      headers: {
        'sec-fetch-site': 'none',
        'user-agent': 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
      },
    });
    if (resp && resp.ok) {
      const text = await resp.text();
      const match = text.match(/\\?"client_revision\\?":\s*(\d+)/);
      if (match && match[1]) {
        cachedWaVersion = [2, 3000, Number(match[1])];
        cachedWaVersionAt = Date.now();
        return cachedWaVersion;
      }
    }
  } catch (_) { /* lanjut ke fallback Baileys */ }

  try {
    const fallback = await fetchLatestBaileysVersion();
    if (fallback && Array.isArray(fallback.version)) {
      cachedWaVersion = fallback.version;
      cachedWaVersionAt = Date.now();
      return cachedWaVersion;
    }
  } catch (_) { /* gunakan konstanta darurat */ }

  return [2, 3000, 1056653580];
}

/** Cek apakah device sudah punya kredensial WhatsApp tertaut di disk. */
function hasRegisteredCreds(deviceCode) {
  if (!deviceCode || String(deviceCode).startsWith('CHROME_EXT')) {
    return false;
  }
  try {
    const credsFile = path.join(SESSIONS_DIR, String(deviceCode), 'creds.json');
    if (!fs.existsSync(credsFile)) return false;
    const parsed = JSON.parse(fs.readFileSync(credsFile, 'utf8'));
    return !!(parsed && (parsed.registered === true || (parsed.me && parsed.me.id)));
  } catch (_) {
    return false;
  }
}

function cleanupSocket(sock) {
  if (!sock) return;
  try {
    if (sock.ev && typeof sock.ev.removeAllListeners === 'function') {
      sock.ev.removeAllListeners('connection.update');
      sock.ev.removeAllListeners('creds.update');
      sock.ev.removeAllListeners('messages.upsert');
    }
  } catch (_) { /* abaikan */ }
  try {
    sock.end(undefined);
  } catch (_) { /* abaikan */ }
}

/** Sinkron mulai/restart - cegah panggilan paralel untuk code yang sama. */
async function start(deviceCode, displayName) {
  if (String(deviceCode || '').startsWith('CHROME_EXT')) {
    return null;
  }
  if (sessions.has(deviceCode) && sessions.get(deviceCode).connecting) {
    return sessions.get(deviceCode);
  }

  await ensureDir(SESSIONS_DIR);
  const sessionPath = path.join(SESSIONS_DIR, deviceCode);

  // attempts  = jumlah gagal reconnect (untuk backoff biasa)
  // throttled = jumlah kena 428 (untuk cooldown panjang)
  const entry = {
    sock: null, status: 'initializing', connecting: true,
    attempts: 0, throttled: 0,
  };
  sessions.set(deviceCode, entry);

  try {
    await _startInternal(deviceCode, sessionPath, displayName);
  } catch (e) {
    entry.connecting = false;
    console.error(`[${deviceCode}] start gagal:`, e.message);
    await reportStatusSafe(deviceCode, 'failed', e.message);
  }
}

async function _startInternal(deviceCode, sessionPath, displayName) {
  const entry = sessions.get(deviceCode);
  if (!entry) return;

  if (entry.sock) {
    cleanupSocket(entry.sock);
    entry.sock = null;
  }

  const { state, saveCreds } = await useMultiFileAuthState(sessionPath);
  const version = await resolveLiveWaVersion();

  const sock = makeWASocket({
    auth: state,
    logger: pino({ level: cfg.baileysLogLevel }),
    browser: Browsers.ubuntu('Chrome'),
    printQRInTerminal: false,
    version,

    // WAJIB. Default Baileys adalah `true`, dan itu membuat Baileys
    // meminta full history sync ke WhatsApp. Untuk koneksi yang BELUM
    // terdaftar (belum scan QR), WhatsApp menolak permintaan itu dan
    // menutup socket dengan:
    //     428 Connection Terminated
    // Gejalanya: QR tidak pernah muncul sama sekali, dan reconnect
    // terus-menerus. Jangan hapus baris ini.
    syncFullHistory: false,

    markOnlineOnConnect: false,
    connectTimeoutMs: 60000,
  });

  entry.sock = sock;

  // ---- creds.update ----
  sock.ev.on('creds.update', saveCreds);

  // ---- connection.update: QR, status, reconnect ----
  sock.ev.on('connection.update', async function (update) {
    const { connection, lastDisconnect, qr } = update;

    if (qr) {
      console.log(`[${deviceCode}] QR siap, menunggu scan.`);
      try {
        // PENTING: batalkan semua timer reconnect/cooldown yang terjadwal.
        // Kalau tidak, timer itu akan menyalakan socket BARU beberapa
        // detik lagi, dan QR yang sedang user scan jadi tidak berlaku -
        // user akan endless scan QR yang selalu kedaluwarsa.
        cancelTimers(entry);
        entry.connecting = false;
        entry.status = 'waiting_scan';
        entry.attempts = 0;
        entry.throttled = 0;

        const dataUrl = await qrcode.toDataURL(qr, { margin: 2, width: 232 });
        await reportQrSafe(deviceCode, dataUrl);
        await reportStatusSafe(deviceCode, 'waiting_scan', 'Scan QR di WhatsApp (berlaku ~20 detik)');
      } catch (e) {
        console.error(`[${deviceCode}] gagal encode QR:`, e.message);
      }
    }

    if (connection === 'connecting') {
      const prevStatus = entry.status;
      entry.status = 'connecting';
      if (prevStatus !== 'connecting' && prevStatus !== 'reconnecting') {
        await reportStatusSafe(deviceCode, 'connecting');
      }
    }

    if (connection === 'open') {
      entry.connecting = false;
      entry.status = 'connected';
      entry.attempts = 0;   // backoff direset setelah berhasil
      entry.throttled = 0;  // throttle juga sudah selesai
      cancelTimers(entry);
      // Reset hitungan konflik 440 hanya jika koneksi bertahan stabil minimal 15 detik
      entry.stableTimer = setTimeout(function () {
        entry.conflicts = 0;
        entry.stableTimer = null;
      }, 15000);
      if (entry.stableTimer.unref) entry.stableTimer.unref();
      // QR tidak relevan lagi setelah connect
      await reportQrSafe(deviceCode, null);
      const phone = sock.user && sock.user.id ? sock.user.id.split(':')[0] : null;
      await reportStatusSafe(deviceCode, 'connected', 'Tersambung', phone);
      console.log(`[${deviceCode}] tersambung sebagai ${sock.user ? sock.user.id : '?'}`);

      // Nama grup dikirim di latar belakang: kegagalan di sini tidak boleh
      // menggagalkan status "connected" yang sudah dilaporkan di atas.
      syncGroupNames(deviceCode, sock).catch(function (e) {
        console.warn(`[${deviceCode}] gagal sinkron nama grup:`, e.message);
      });
    }

    if (connection === 'close') {
      entry.connecting = false;
      if (entry.stableTimer) {
        clearTimeout(entry.stableTimer);
        entry.stableTimer = null;
      }
      const statusCode = lastDisconnect && lastDisconnect.error
        ? lastDisconnect.error.output && lastDisconnect.error.output.statusCode
        : null;
      const errMsg = lastDisconnect && lastDisconnect.error && lastDisconnect.error.message
        ? String(lastDisconnect.error.message)
        : '';
      const isIntentional = errMsg === 'Intentional Logout';

      // Selalu catat penyebabnya. Tanpa ini, nomor yang gagal karena
      // throttle WhatsApp terlihat sama saja dengan yang gagal karena
      // jaringan, jadi tidak bisa dibedakan dari dashboard.
      const reason = lastDisconnect && lastDisconnect.error
        ? `${statusCode || '?'} ${errMsg}`
        : 'penutupan tidak diketahui';
      console.log(`[${deviceCode}] koneksi tertutup: ${reason}`);

      const isRegistered = !!(state.creds && (state.creds.registered === true || (state.creds.me && state.creds.me.id)))
        || hasRegisteredCreds(deviceCode);

      // Jika device BELUM pernah tertaut (belum scan QR) dan jatah QR habis (408 QR refs attempts ended),
      // hentikan loop reconnect otomatis supaya puluhan device demo tidak memakan RAM VPS 24 jam nonstop.
      // Begitu user membuka modal Scan QR atau klik Muat ulang, poller otomatis menyalakannya lagi.
      if (!isRegistered && (statusCode === 408 || errMsg.indexOf('QR refs attempts ended') !== -1)) {
        cancelTimers(entry);
        cleanupSocket(sock);
        sessions.delete(deviceCode);
        await reportQrSafe(deviceCode, null);
        await reportStatusSafe(deviceCode, 'offline', 'Waktu scan QR habis. Klik QR / Muat ulang untuk membuat QR baru.');
        console.log(`[${deviceCode}] QR timeout (belum di-scan), masuk mode standby hemat RAM.`);
        return;
      }

      const shouldReconnect = statusCode !== DisconnectReason.loggedOut
        && statusCode !== 401
        && !isIntentional;

      if (shouldReconnect) {
        // Error 515 (restartRequired): Sinyal WhatsApp bahwa pairing code berhasil diverifikasi
        // dan socket wajib segera reconnect sekarang juga untuk menyelesaikan handshake!
        if (statusCode === DisconnectReason.restartRequired || statusCode === 515) {
          console.log(`[${deviceCode}] Kode 515 (restartRequired). Pairing code diterima WhatsApp, menghubungkan ulang instan...`);
          entry.status = 'connecting';
          _startInternal(deviceCode, sessionPath, displayName).catch(function (e) {
            console.error(`[${deviceCode}] sambung ulang 515 gagal:`, e.message);
          });
          return;
        }

        // 428 "Connection Terminated" BUKAN error jaringan biasa: itu
        // throttle WhatsApp. Yang paling memperburuk throttle adalah
        // mencoba lagi - setiap percobaan baru memperpanjang penundaan.
        // Jadi kalau kena 428, kita masuk cooldown panjang dan BERHENTI
        // mencoba, supaya throttle punya kesempatan lift.
        if (statusCode === 428) {
          entry.throttled = (entry.throttled || 0) + 1;
          const coolMs = Math.min(
            THROTTLE_COOLDOWN_MS * Math.pow(2, Math.min(entry.throttled - 1, 2)),
            THROTTLE_COOLDOWN_MAX_MS
          );

          entry.status = 'reconnecting';
          const mins = Math.round(coolMs / 60000);
          await reportStatusSafe(deviceCode, 'reconnecting',
            'WhatsApp membatasi koneksi (428). Menunggu ' + mins + ' menit.');

          console.log(`[${deviceCode}] THROTTLE 428. Berhenti mencoba selama `
            + `${mins} menit (percobaan throttle ke-${entry.throttled}).`);
          console.log(`[${deviceCode}] Jangan tambah device lain selama cooldown.`);

          const coolTimer = setTimeout(function () {
            if (!sessions.has(deviceCode)) return;
            _startInternal(deviceCode, sessionPath, displayName).catch(function (e) {
              console.error(`[${deviceCode}] percobaan setelah cooldown gagal:`, e.message);
            });
          }, coolMs);
          if (coolTimer.unref) coolTimer.unref();
          entry.timer = coolTimer;

          return;
        }

        // 440 (connectionReplaced / conflict): Nomor WA ini dibuka bersamaan oleh sesi gateway lain.
        // Jangan ping-pong tiap 3 detik karena akan menghabiskan rate limit api.php dan WA!
        if (statusCode === DisconnectReason.connectionReplaced || statusCode === 440) {
          entry.conflicts = (entry.conflicts || 0) + 1;
          if (entry.conflicts >= 4) {
            cancelTimers(entry);
            cleanupSocket(sock);
            sessions.delete(deviceCode);
            await reportStatusSafe(deviceCode, 'offline',
              'Sesi bentrok (440): Nomor WA aktif di perangkat/gateway lain. Klik Restart untuk mengambil alih.');
            console.warn(`[${deviceCode}] Konflik 440 beruntun (${entry.conflicts}x). Berhenti auto-reconnect agar tidak sikut-sikutan.`);
            return;
          }
          const conflictWaitMs = Math.min(15000 * entry.conflicts, 60000);
          entry.status = 'reconnecting';
          await reportStatusSafe(deviceCode, 'reconnecting',
            'Sesi WA bentrok (440), mencoba ulang dalam ' + Math.round(conflictWaitMs / 1000) + ' detik');
          console.log(`[${deviceCode}] konflik sesi (440) ke-${entry.conflicts}, tunggu ${Math.round(conflictWaitMs / 1000)} detik...`);
          const cTimer = setTimeout(function () {
            if (!sessions.has(deviceCode)) return;
            _startInternal(deviceCode, sessionPath, displayName).catch(function (e) {
              console.error(`[${deviceCode}] reconnect pasca-440 gagal:`, e.message);
            });
          }, conflictWaitMs);
          if (cTimer.unref) cTimer.unref();
          entry.timer = cTimer;
          return;
        }

        // Backoff eksponensial untuk error lain (jaringan putus, dll).
        entry.status = 'reconnecting';
        entry.attempts = (entry.attempts || 0) + 1;

        const backoffMs = Math.min(
          3000 * Math.pow(2, Math.min(entry.attempts - 1, 5)),
          120000
        );

        await reportStatusSafe(deviceCode, 'reconnecting',
          'Menyambung ulang dalam ' + Math.round(backoffMs / 1000) + ' detik');

        console.log(`[${deviceCode}] reconnect percobaan ke-${entry.attempts} `
          + `dalam ${Math.round(backoffMs / 1000)} detik (${statusCode})`);

        // Jangan jadwalkan reconnect kalau sesi sudah dihapus.
        const timer = setTimeout(function () {
          if (!sessions.has(deviceCode)) return;
          _startInternal(deviceCode, sessionPath, displayName).catch(function (e) {
            console.error(`[${deviceCode}] reconnect gagal:`, e.message);
          });
        }, backoffMs);
        if (timer.unref) timer.unref();
        entry.timer = timer;

        return; // jangan jatuh ke blok logout di bawah
      } else {
        entry.status = 'disconnected';
        await reportStatusSafe(deviceCode, 'disconnected',
          isIntentional ? 'Logout disengaja' : 'Sesi tidak valid (401)');
        await reportQrSafe(deviceCode, null);
        // Hapus folder auth -> device butuh scan QR baru kalau start lagi
        try {
          fs.rmSync(sessionPath, { recursive: true, force: true });
          console.log(`[${deviceCode}] folder auth dihapus.`);
        } catch (e) { /* abaikan */ }

        sessions.delete(deviceCode);
      }
    }
  });

  // ---- messages.upsert: pesan masuk ----
  sock.ev.on('messages.upsert', async function (upsert) {
    if (upsert.type !== 'notify') return;

    for (const msg of upsert.messages || []) {
      try {
        await handleMessage(deviceCode, sock, msg);
      } catch (e) {
        console.error(`[${deviceCode}] handler pesan error:`, e.message);
      }
    }
  });
}

/** Hentikan dan logout sesi (dipanggil saat command delete_session). */
async function stop(deviceCode, opts) {
  const entry = sessions.get(deviceCode);
  if (entry) {
    cancelTimers(entry);
    if (entry.sock) {
      try {
        if (opts && opts.logout) {
          await entry.sock.logout();
        } else {
          cleanupSocket(entry.sock);
        }
      } catch (e) { /* abaikan */ }
    }
  }
  if (opts && opts.logout) {
    try {
      fs.rmSync(path.join(SESSIONS_DIR, String(deviceCode)), { recursive: true, force: true });
    } catch (_) { /* abaikan */ }
  }
  sessions.delete(deviceCode);
  if (!(opts && opts.silent)) {
    await reportStatusSafe(deviceCode, 'disconnected', (opts && opts.note) || 'Device dihapus dari dashboard');
  }
}

/** Restart: stop tanpa logout lalu start lagi. */
async function restart(deviceCode) {
  await stop(deviceCode, { logout: false, silent: true });
  await reportQrSafe(deviceCode, null);
  await reportStatusSafe(deviceCode, 'initializing', 'Memuat ulang sesi WhatsApp...');
  await sleep(1000);
  await start(deviceCode, deviceCode);
}

/** Ganti nama tampilan (tidak ada API Baileys; cuma catat di log). */
async function rename(deviceCode, newName) {
  console.log(`[${deviceCode}] rename -> ${newName} (metadata lokal, tidak ada API WA)`);
}

/** Minta kode pairing WhatsApp resmi dari Baileys socket. */
async function requestPairingCode(deviceCode, phoneNumber) {
  let entry = sessions.get(deviceCode);
  if (!entry || !entry.sock) {
    await start(deviceCode, deviceCode);
    await sleep(3500); // beri jeda lebih agar socket dan websocket benar-benar siap
    entry = sessions.get(deviceCode);
  }

  if (!entry || !entry.sock) {
    throw new Error('Sesi WhatsApp belum siap untuk device: ' + deviceCode);
  }

  // Jika socket baru saja dibuat, tunggu 2 detik agar WS handshake stabil
  await sleep(2000);

  // Bersihkan format nomor ke digit internasional murni (contoh: 628123456789)
  let cleanPhone = String(phoneNumber || '').replace(/\D/g, '');
  if (cleanPhone.startsWith('0')) {
    cleanPhone = '62' + cleanPhone.slice(1);
  }
  if (!cleanPhone || cleanPhone.length < 9) {
    throw new Error('Nomor telepon tidak valid untuk pairing: ' + phoneNumber);
  }

  console.log(`[${deviceCode}] meminta kode pairing untuk nomor: ${cleanPhone}`);
  const code = await entry.sock.requestPairingCode(cleanPhone);
  console.log(`[${deviceCode}] kode pairing didapatkan: ${code}`);

  // Laporkan pairing code ke api.php agar bisa ditarik oleh Flutter app
  await Gateway.reportPairingCode(deviceCode, code, cleanPhone).catch(function () { });
  return code;
}

/** Paksa ambil QR ulang (nyalakan sesi baru meski sebelumnya standby/mati). */
async function requestQr(deviceCode) {
  const entry = sessions.get(deviceCode);
  if (entry && (entry.sock || entry.timer)) {
    await restart(deviceCode);
  } else {
    await reportQrSafe(deviceCode, null);
    await start(deviceCode, deviceCode);
  }
}

/** Kirim pesan langsung (untuk command 'send_message' yang jarang). */
async function sendDirect(deviceCode, to, text) {
  const entry = sessions.get(deviceCode);
  if (!entry || !entry.sock) {
    throw new Error('Device tidak aktif: ' + deviceCode);
  }
  return entry.sock.sendMessage(to, { text: text });
}

/** Ambil sock untuk device_code (dipakai worker message_queue). */
function get(deviceCode) {
  const entry = sessions.get(deviceCode);
  if (!entry || !entry.sock || entry.status !== 'connected') return null;
  return entry.sock;
}

/** Cek status koneksi. */
function isConnected(deviceCode) {
  const e = sessions.get(deviceCode);
  return !!e && e.status === 'connected' && !!e.sock;
}

/**
 * Batalkan timer reconnect/cooldown yang masih terjadwal.
 *
 * Dipanggil saat QR diterima atau koneksi terbuka. Tanpa ini, timer yang
 * tertunda akan menyalakan socket baru dan membatalkan QR yang sedang
 * dicoba scan user.
 */
function cancelTimers(entry) {
  if (entry && entry.timer) {
    clearTimeout(entry.timer);
    entry.timer = null;
  }
  if (entry && entry.stableTimer) {
    clearTimeout(entry.stableTimer);
    entry.stableTimer = null;
  }
}

async function reportStatusSafe(deviceCode, status, note, phone) {
  try {
    await Gateway.reportStatus(deviceCode, status, note, phone);
    const entry = sessions.get(deviceCode);
    if (entry) entry.lastReportedAt = Date.now();
  } catch (e) {
    // Status gagal dilaporkan tidak boleh menjatuhkan koneksi.
    console.warn(`[${deviceCode}] gagal report status ${status}:`, e.message);
  }
}

/**
 * Ambil nama semua grup yang diikuti akun, lalu kirim ke api.php. Dengan ini
 * grup lama langsung punya nama, tidak menunggu pesan baru masuk.
 */
async function syncGroupNames(deviceCode, sock) {
  if (typeof sock.groupFetchAllParticipating !== 'function') return;

  const groups = (await sock.groupFetchAllParticipating()) || {};
  const chats = Object.keys(groups)
    .map(function (jid) {
      return { jid: jid, name: groups[jid] && groups[jid].subject ? groups[jid].subject : null };
    })
    .filter(function (c) { return c.name; });

  if (!chats.length) return;
  await Gateway.reportChats(deviceCode, chats);
  console.log(`[${deviceCode}] nama ${chats.length} grup dikirim ke dashboard`);
}

/**
 * Laporkan QR (atau null untuk menghapus).
 *
 * Dipisah dari reportStatusSafe karena jalur ini dipanggil di dalam
 * handler connection.update yang tidak dibungkus try/catch. Kalau api.php
 * membalas error (mis. device sudah dihapus -> 404), rejection-nya jadi
 * unhandledRejection dan bisa menjatuhkan proses Node.
 */
async function reportQrSafe(deviceCode, qr) {
  try {
    await Gateway.reportQr(deviceCode, qr);
  } catch (e) {
    console.warn(`[${deviceCode}] gagal report QR:`, e.message);
  }
}

function ensureDir(p) {
  try { fs.mkdirSync(p, { recursive: true }); } catch (e) { /* abaikan */ }
}

function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

/**
 * API publik module ini.
 *
 * Bentuknya { SessionManager: {...} } supaya pemanggil bisa menulis
 *   const { SessionManager } = require('../whatsapp/sessionManager')
 */
const SessionManager = {
  start, stop, restart, rename, requestQr, requestPairingCode, sendDirect,
  get, isConnected, hasRegisteredCreds,

  listConnected: function () {
    return Array.from(sessions.keys()).filter(function (code) {
      return isConnected(code);
    });
  },

  /**
   * Semua sesi yang hidup di proses ini, apa pun statusnya.
   *
   * Dipakai heartbeat. Kalau heartbeat hanya melapor sesi 'connected',
   * maka device yang sedang menunggu scan QR tidak pernah heartbeat ->
   * last_seen_at di PHP jadi basi -> PHP menganggap Node mati dan
   * menandai device offline padahal QR-nya masih berlaku.
   */
  listActive: function () {
    return Array.from(sessions.entries()).map(function (entry) {
      return {
        device_code: entry[0],
        status: entry[1].status,
        lastReportedAt: entry[1].lastReportedAt || 0,
      };
    });
  },

  touchReported: function (deviceCode) {
    const entry = sessions.get(deviceCode);
    if (entry) entry.lastReportedAt = Date.now();
  },

  list: function () {
    const out = [];
    sessions.forEach(function (entry, code) {
      out.push({ device_code: code, status: entry.status });
    });
    return out;
  },
};

module.exports = { SessionManager };
