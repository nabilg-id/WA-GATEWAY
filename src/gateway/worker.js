/**
 * Worker: kirim pesan dari message_queue MySQL.
 *
 * PHP menulis row ke message_queue saat user kirim lewat WA Sender.
 * Node mengklaim row itu secara ATOMIK (/gateway/queue/claim), mengirim
 * lewat Baileys, lalu melaporkan hasilnya:
 *   - sukses  -> /gateway/events/message (status sent, queue_id terisi)
 *   - gagal   -> /gateway/events/message (status failed) + /queue/{id}/result
 *                supaya api.php tahu apakah harus retry atau mark failed
 *
 * Rate limit tetap di-enforce di PHP (per menit, per jam, per penerima).
 * Worker tidak mengulang kirim kalau PHP menolak - itu kuota, bukan retry.
 *
 * JEDA ANTAR PESAN (anti-ban):
 * Tanpa jeda, semua pesan dalam satu batch dikirim rapat-rapat dan
 * poll berikutnya cuma 700ms kemudian. Itu pola yang paling cepat
 * membuat nomor kena ban. Delay min/max diambil dari settings
 * MESSAGE_DELAY_MIN / MESSAGE_DELAY_MAX di dashboard - sebelum ini,
 * setting itu tidak pernah dipakai sama sekali meskipun tampil di UI.
 */

const { Gateway: RealGateway } = require('./client');
const { SessionManager: RealSessionManager } = require('../whatsapp/sessionManager');
const { pickDelayMs, resolveDelayRange } = require('./antiBan');
const bridgeHealth = require('./bridgeHealth');

const POLL_FAST_MS = 700;    // ada antrean -> poll cepat
const POLL_SLOW_MS = 3000;   // antrean kosong -> poll lambat

// Device offline BUKAN kegagalan pengiriman - ini kondisi yang akan berubah.
// Jadi tidak boleh memakai budget retry. Pesan cukup ditunda sebentar,
// lalu dicoba lagi setelah device connect (poll berikutnya akan mengaturnya).
const OFFLINE_DELAY_MS = 15000;

let timer = null;
let running = false;
let stopped = false;
let pollMs = POLL_SLOW_MS;

// Cache rentang jeda supaya tidak mengambil settings tiap pesan.
let delayRange = resolveDelayRange(null);

/** Dependensi aktif. Ditukar lewat setDeps() oleh test. */
let gateway = RealGateway;
let sessions = RealSessionManager;

/**
 * Ganti dependensi. Dipakai test supaya worker bisa dijalankan tanpa
 * WhatsApp sungguhan dan tanpa jadwal timer.
 *
 * @param {{gateway?: object, sessions?: object}|null} next null = kembali ke default
 */
function setDeps(next) {
  gateway = (next && next.gateway) || RealGateway;
  sessions = (next && next.sessions) || RealSessionManager;
}

function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

function start() {
  stopped = false;
  schedule(POLL_SLOW_MS);
}

function stop() {
  stopped = true;
  if (timer) { clearTimeout(timer); timer = null; }
}

function schedule(ms) {
  if (stopped) return;
  timer = setTimeout(tick, ms);
}

/**
 * Satu putaran: klaim antrean lalu kirim.
 *
 * Fungsi ini yang dipakai produksi dan test alike: tick() memanggilnya,
 * jadi tidak ada jalur kirim lain yang bisa melewatkan jeda. tick()
 * cuma lapisan tipis di atasnya (timer dan lifecycle), supaya logika
 * kirimnya bisa diuji tanpa menunggu dan tanpa WhatsApp sungguhan.
 *
 * @param {object} opts
 * @param {object} opts.gateway  klien API (fake-able)
 * @param {object|null} opts.sock  sock Baileys, null = device offline
 * @param {string} opts.deviceCode
 * @param {(ms:number)=>void} [opts.onDelay] pemanggil setiap jeda (test)
 * @returns {Promise<{sent:number, deferred:number, failed:number}>}
 */
async function runBatch(opts) {
  const gw = opts.gateway || gateway;
  const sock = opts.sock !== undefined ? opts.sock : null;
  const hasSock = !!opts.hasSock;
  const deviceCode = opts.deviceCode;
  const onDelay = opts.onDelay || function () {};
  const range = opts.delayRange || delayRange;
  const sleepFn = opts.sleepFn || sleep;

  const items = await gw.claimQueue(10);
  const stats = { total: items ? items.length : 0, sent: 0, deferred: 0, failed: 0 };
  if (!items || !items.length) {
    return stats;
  }

  for (let i = 0; i < items.length; i++) {
    if (stopped) break;
    const q = items[i];

    const outcome = await sendOne(q, {
      gateway: gw, sock, hasSock, deviceCode,
    });
    stats[outcome] = (stats[outcome] || 0) + 1;

    // Jeda HANYA di antara pesan yang benar-benar DIKIRIM (sent atau
    // failed). Kalau device offline pesannya ditunda, bukan dikirim -
    // menunda lagi hanya memperpanjang antrean tanpa alasan.
    if (outcome === 'sent' || outcome === 'failed') {
      if (shouldDelay(i, items.length)) {
        const ms = pickDelayMs(range.min, range.max);
        onDelay(ms);
        await sleepFn(ms);
      }
    }
  }

  return stats;
}

/**
 * apakah perlu jeda setelah pesan pada indeks `index` (0-based).
 *
 * Batch kosong / satu pesan -> tidak ada jeda. Pesan terakhir -> tidak
 * ada jeda. Hanya di antaranya.
 */
function shouldDelay(index, total) {
  if (total <= 0) return false;
  return index < total - 1;
}

async function tick(opts) {
  if (stopped || running) return;
  running = true;

  // opts hanya diisi test. Produksi memanggil tick() tanpa argumen.
  const o = opts || {};

  try {
    // refresh jeda dari settings sekali per putaran. kalau settings
    // berubah di dashboard, tidak perlu restart Node.
    try {
      const settings = await gateway.getAllSettings();
      if (settings) {
        delayRange = resolveDelayRange(settings);
      }
    } catch (e) { /* pakai cache terakhir */ }

    // WAJIB lewat runBatch(), bukan loop sendiri di sini.
    //
    // Versi sebelumnya punya loop `for (const q of items) await sendOne(q)`
    // yang mengirim seluruh batch rapat-rapat tanpa jeda. runBatch() yang
    // punya jeda hanya dipakai test - jadi Setting "delay 3-7 detik"
    // tampil di dashboard tapi tidak pernah benar-benar dijalankan di
    // produksi. 34/34 test tetap hijau karena yang diuji runBatch(),
    // sedangkan produksi menjalankan loop lain.
    const stats = await runBatch(o);
    pollMs = (stats && stats.total) ? POLL_FAST_MS : POLL_SLOW_MS;
    bridgeHealth.recordSuccess(function (msg) { console.log(msg); });
  } catch (e) {
    // 401 dulu berarti.call stop() dan mati permanen. Itu salah: token
    // salah adalah kondisi yang bisa diperbaiki, dan yangankedepan bukan
    // worker-nya mati tapi tidak ada yang memberi tahu.
    //
    // Device tetap `connected` dan last_seen_at tetap segar (jalur event
    // WhatsApp terpisah dari worker), jadi dashboard terlihat sehat
    // sementara pesan menumpuk di antrean tanpa pernah keluar.
    //
    // Sekarang: catat, beri tahu sekali, lalu coba lagi dengan jeda
    // bertingkat. Pulih sendiri begitu token dikembalikan.
    bridgeHealth.recordFailure(e, function (msg) { console.error(msg); });
    pollMs = bridgeHealth.nextDelayMs();
  } finally {
    running = false;
    // Tick yang dipanggil tanpa argumen = produksi, jadwalkan putaran
    // berikutnya. Tick dengan opts = test, jangan PASANG timer (nanti
    // test tidak berhenti dan poll-nya jalan sendiri).
    if (!opts) schedule(pollMs);
  }
}

/**
 * Kirim satu pesan.
 *
 * @returns {Promise<'sent'|'failed'|'deferred'>} hasil, dipakai untuk
 *          memutuskan apakah jeda perlu dijalankan (device offline
 *          tidak perlu - pesannya ditunda, bukan dikirim).
 */
async function sendOne(q, ctx) {
  const gw = ctx.gateway || gateway;
  const deviceCode = ctx.deviceCode || q.device_code;

  // Device belum siap -> tunda, jangan di-fail.
  // hasSock = true berarti pemanggil sudah menyodorkan sock secara
  // eksplisit (test, atau loop internal). Kalau tidak, sock dicari
  // dari SessionManager berdasarkan device_code.
  let sock = ctx.sock;
  if (!ctx.hasSock) {
    sock = sessions.get(deviceCode);
  }
  if (!sock) {
    await deferOffline(q, gw);
    return 'deferred';
  }

  const selfJid = sock.user && sock.user.id ? sock.user.id : deviceCode;

  try {
    const waMsg = await sock.sendMessage(q.target_jid, { text: q.text });

    await gw.reportMessage(deviceCode, {
      direction: 'out',
      sender_jid: selfJid,
      chat_jid: q.target_jid,
      target_phone: q.target_phone,
      text: q.text,
      message_type: q.message_type || 'text',
      source: q.source || 'manual',
      status: 'sent',
      is_reply: 0,
      wa_message_id: waMsg && waMsg.key && waMsg.key.id ? waMsg.key.id : null,
      queue_id: q.id,
    });

    // reportMessage sudah menandai queue_id jadi sent, tapi tetap panggil
    // queueResult supaya statusnya pasti (idempoten di sisi PHP).
    await gw.queueResult(q.id, true, '');
    return 'sent';

  } catch (e) {
    const msg = e && e.message ? e.message : String(e);
    console.error(`[worker] kirim ke ${q.target_jid} gagal:`, msg);

    // 1. Catat ke history (supaya ada jejak di Riwayat)
    await gw.reportMessage(deviceCode, {
      direction: 'out',
      sender_jid: selfJid,
      chat_jid: q.target_jid,
      target_phone: q.target_phone,
      text: q.text,
      message_type: q.message_type || 'text',
      source: q.source || 'manual',
      status: 'failed',
      is_reply: 0,
      error: msg,
      queue_id: q.id,
    }).catch(function () { /* abaikan */ });

    // 2. Biarkan PHP yang memutuskan retry atau mark failed
    await gw.queueResult(q.id, false, msg).catch(function () { /* abaikan */ });
    return 'failed';
  }
}

/**
 * Tunda pesan karena device-nya belum terhubung.
 *
 * Ini BUKAN kegagalan pengiriman: attempts tidak naik, pesan tidak akan
 * pernah jadi 'failed' karena device belum connect. Pesan tetap aman di
 * antrean MySQL dan otomatis terkirim begitu device tersedia.
 */
async function deferOffline(q, gw) {
  const client = gw || gateway;
  await client.deferQueue(q.id, OFFLINE_DELAY_MS,
    'Menunggu device ' + q.device_code + ' terhubung');

  console.log(
    `[worker] tunda (device ${q.device_code} belum terhubung): `
    + `-> ${q.target_jid}, coba lagi dalam ${OFFLINE_DELAY_MS / 1000}s`
  );
}

module.exports = {
  start,
  stop,
  // Dipakai produksi: start() -> schedule() -> tick() -> runBatch().
  tick,
  // Dipakai test: menjalankan satu batch tanpa timer.
  runBatch,
  setDeps,
  getDelayRange: function () { return delayRange; },
  // Untuk /health dan test: apakah worker masih hidup, dan kondisi bridge.
  getHealth: function () {
    return {
      running: !stopped,
      stopped: stopped,
      bridge: bridgeHealth.snapshot(),
    };
  },
};