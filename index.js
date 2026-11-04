/**
 * WA-Gateway Node.js (VPS side) - bootstrap.
 *
 * Arsitektur (PENTING):
 *   Node (VPS) ---HTTPS---> api.php (cPanel hosting) ---MySQL
 *   PHP TIDAK PERNAH memanggil VPS. Node selalu yang inisiasi request.
 *
 * Bootstrap:
 *   1. Validasi .env
 *   2. Sinkron daftar device dari api.php -> startWA untuk tiap device
 *   3. Mulai poller (tarik command dari api.php)
 *   4. Mulai worker (kirim pesan dari message_queue)
 *   5. Express minimal untuk /health (dipakai PM2/uptime monitor)
 *
 * Express versi lama (auth, api/sessions, dashboard, dan folder public/)
 * sudah TIDAK dipakai - semua logika bisnis pindah ke api.php + dashboard
 * di hosting. Express sekarang hanya untuk /health dan /send-message.
 *
 * /send-message TETAP ADA (lihat src/webApi/sendMessageQuery.js) karena
 * sudah dipakai banyak aplikasi eksternal. Sengaja tanpa token - keputusan
 * operator, bukan default aman.
 *
 * Folder public/ beserta isinya sudah dihapus: tidak ada express.static,
 * jadi tidak pernah tersaji, dan HTML-nya masih memanggil /api/sessions
 * yang sudah tidak ada (bikin 404 kalau tidak sengaja dibuka).
 */

const express = require('express');
const { cfg, validate } = require('./src/config');

// Validasi konfigurasi dulu - kalau GATEWAY_TOKEN kosong, hentikan.
try {
  validate();
} catch (e) {
  console.error('\n  KONFIGURASI TIDAK VALID');
  console.error('  ' + e.message);
  console.error('  Salin .env.example ke .env lalu isi nilai sebenarnya.\n');
  process.exit(1);
}

const { Gateway } = require('./src/gateway/client');
const Poller = require('./src/gateway/poller');
const Worker = require('./src/gateway/worker');
const ScheduleDispatcher = require('./src/gateway/scheduleDispatcher');
const bridgeHealth = require('./src/gateway/bridgeHealth');
const { SessionManager } = require('./src/whatsapp/sessionManager');
const { sendMessageQuery } = require('./src/webApi/sendMessageQuery');

const app = express();
app.use(express.json());

// ---------------------------------------------------------------- health ---
// Dipakai PM2 / uptime monitor. Tidak butuh auth.
//
// `status` sengaja TIDAK hanya "ok". Dulu worker bisa mati permanen karena
// token bridge 401 sementara device tetap `connected`, jadi endpoint ini
// tetap bilang "ok" - padahal pesan menumpuk di antrean tanpa pernah keluar.
// Monitor yang hanya melihat `status` tidak akan pernah tahu.
//
// Jadi sekarang `status` = 'degraded' kalau jembatan ke api.php bermasalah,
// dan `bridge` berisi detailnya (berapa detik, sejak kapan, error apa).
app.get('/health', function (req, res) {
  const bridge = bridgeHealth.snapshot();
  const degraded = bridge.degraded;

  res.json({
    status: degraded ? 'degraded' : 'ok',
    uptime: Math.floor(process.uptime()),
    devices: SessionManager.listConnected().length,
    schedule_dispatcher: ScheduleDispatcher.isRunning(),
    // Kalau worker/poller berhenti karena alasan lain (mis. SIGTERM), itu
    // juga harus terlihat - bukan dilaporkan "ok".
    worker: Worker.getHealth().running,
    poller: Poller.getHealth().running,
    bridge: bridge,
    timezone: cfg.timezone,
    gateway: cfg.gateway.baseUrl,
    time: new Date().toISOString(),
  });
});

// ---------------------------------------------------------- send-message ---
// Kompatibilitas dengan aplikasi eksternal yang sudah berjalan (lihat
// src/webApi/sendMessageQuery.js). Sengaja tanpa token.
app.get('/send-message', async function (req, res) {
  const result = await sendMessageQuery(req.query, {
    sessionManager: SessionManager,
    gateway: Gateway,
  });
  res.status(result.httpStatus).json(result.body);
});

// ---------------------------------------------------------------- boot -----

async function bootstrap() {
  console.log('==============================================================');
  console.log('  WA-Gateway Node.js (VPS) - bootstrap');
  console.log('  Gateway: ' + cfg.gateway.baseUrl);
  console.log('  Timezone: ' + cfg.timezone);
  console.log('==============================================================\n');

  // 1. Verifikasi koneksi ke api.php
  try {
    const health = await Gateway.get('/gateway/health');
    console.log('[bootstrap] api.php terhubung:', health && health.status, '·', health && health.timezone);
  } catch (e) {
    console.error('[bootstrap] GAGAL menghubungi api.php:', e.message);
    console.error('  Periksa GATEWAY_BASE_URL dan GATEWAY_TOKEN di .env.');
    console.error('  Lanjut boot - poller akan retry.');
  }

  // 2. Sinkron daftar device dari api.php
  // Node TIDAK memakai /devices (itu route dashboard, butuh session login).
  // Route khusus Node adalah /gateway/devices yang diawai Bearer token.
  try {
    const items = await Gateway.listDevices();
    const list = Array.isArray(items) ? items : (items && items.items) || [];
    console.log(`[bootstrap] ${list.length} device terdaftar di api.php`);

    for (const d of list) {
      // Device yang SENGAJA dimatikan operator tidak auto-start; operator
      // harus klik "Restart" di dashboard yang membuat command
      // restart_session.
      //
      // `offline` TIDAK ikut daftar skip itu. Status `offline` di-set
      // otomatis oleh watchdog saat heartbeat basi - termasuk ketika Node
      // saja yang mati. Kalau `offline` ikut dilewati, setiap restart Node
      // membuat device tidak pernah connect lagi sampai operator menekan
      // tombol manual. Itu_loop_: watchdog menandai offline, lalu bootstrap
      // memakai status itu sebagai alasan tidak shredded.
      //
      // `disconnected` dan `failed` = operator berhenti / QR gagal, itu
      // memang perludit Andres bredan manual.
      if (d.status === 'disconnected' || d.status === 'failed') {
        console.log(`[bootstrap] lewati ${d.device_code} (status: ${d.status})`);
        continue;
      }

      console.log(`[bootstrap] start ${d.device_code} (${d.name})`);
      try {
        await SessionManager.start(d.device_code, d.name);
      } catch (e) {
        // Satu device gagal connect tidak boleh menghentikan device lain
        // atau prosesnya: gateway harus tetap bisa menerima perintah
        // dashboard untuk device itu.
        console.error(`[bootstrap] gagal start ${d.device_code}:`, e.message);
      }
      // Jeda kecil: jangan spawn beberapa koneksi Baileys bersamaan di VPS kecil.
      await sleep(800);
    }
  } catch (e) {
    console.error('[bootstrap] gagal sinkron device:', e.message);
    console.error('  Device yang sudah ada tetap bisa dibuat dari dashboard.');
  }

  // 3. Mulai poller command queue
  Poller.start();
  console.log('[bootstrap] poller command queue dimulai (' + cfg.pollIntervalSec + 's)');

  // 4. Mulai worker message queue
  Worker.start();
  console.log('[bootstrap] worker message queue dimulai');

  // 5. WA SCHEDULE: dispatcher yang memindahkan pesan terjadwal yang sudah
  //    waktunya tiba ke message_queue. Harus hidup sepanjang waktu - kalau
  //    tidak, semua pesan terjadwal akan menggantung "Menunggu" selamanya
  //    walau device sudah online.
  ScheduleDispatcher.start();
  console.log('[bootstrap] dispatcher jadwal (WA SCHEDULE) dimulai');

  // 6. Heartbeat status: tiap 30 detik, lapor status + last_seen
  // supaya dashboard tahu Node masih jalan.
  startHeartbeat();
}

function startHeartbeat() {
  setInterval(async function () {
    // Lapor SEMUA sesi yang hidup, bukan hanya yang 'connected'.
    //
    // Kalau hanya 'connected' yang dilapor, device yang sedang menunggu
    // scan QR tidak pernah memperbarui last_seen_at. Setelah beberapa menit
    // PHP menganggapnya stale dan menandai offline - padahal QR-nya
    // masih berlaku dan Node-nya masih jalan.
    //
    // Status yang dilapor harus status sebenarnya. Men报告会
    // 'connected' untuk device yang Sebenarnya waiting_scan/connecting
    // membuat dashboard berbohong.
    const active = SessionManager.listActive();
    for (const item of active) {
      const code = item.device_code;
      const status = item.status;
      try {
        await Gateway.reportStatus(code, status, status === 'connected' ? 'Heartbeat' : null);
      } catch (e) { /* diam - heartbeat gagal tidak fatal */ }
    }
  }, 30000);
}

function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

// ------------------------------------------------------- lifecycle ---

const server = app.listen(cfg.port, function () {
  console.log(`\n[server] listening di port ${cfg.port}\n`);
  bootstrap().catch(function (e) {
    console.error('[bootstrap] fatal:', e);
  });
});

// Graceful shutdown
function shutdown(signal) {
  console.log(`\n[shutdown] ${signal} diterima, menutup...`);
  Poller.stop();
  Worker.stop();
  ScheduleDispatcher.stop();
  server.close(function () {
    console.log('[shutdown] server berhenti.');
    process.exit(0);
  });

  // Force exit setelah 8 detik kalau ada yang hang.
  setTimeout(function () { process.exit(1); }, 8000).unref();
}

process.on('SIGINT', function () { shutdown('SIGINT'); });
process.on('SIGTERM', function () { shutdown('SIGTERM'); });
process.on('uncaughtException', function (e) {
  console.error('[uncaughtException]', e);
});
process.on('unhandledRejection', function (e) {
  console.error('[unhandledRejection]', e);
});