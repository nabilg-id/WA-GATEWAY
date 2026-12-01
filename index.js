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

const os = require('os');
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

// ---------------------------------------------------------------- root / ---
// Status page tampilan modern jika IP VPS diakses langsung via browser.
// Mengikuti design-system & identik dengan tampilan WA-Blast PHP (Light / Dark switch).
app.get('/', function (req, res) {
  const uptimeSec = Math.floor(process.uptime());
  const h = Math.floor(uptimeSec / 3600);
  const m = Math.floor((uptimeSec % 3600) / 60);
  const s = uptimeSec % 60;
  const uptimeFormatted = `${h}j ${m}m ${s}d`;
  const connectedDevices = SessionManager.listConnected ? SessionManager.listConnected().length : 0;
  const bridge = bridgeHealth ? bridgeHealth.snapshot() : { degraded: false };
  const isHealthy = !bridge.degraded;

  // Deteksi Host / IP dan Spesifikasi Server VPS secara dinamis
  const clientHost = req.headers['x-forwarded-host'] || req.headers.host || `localhost:${cfg.port}`;
  const totalRamGb = Math.round((os.totalmem() / (1024 * 1024 * 1024)) * 10) / 10;
  const cpuCores = os.cpus() ? os.cpus().length : 1;
  const osType = os.type();
  const osRelease = os.release();
  const osLabel = osType === 'Linux' ? 'Linux VPS' : (osType === 'Windows_NT' ? 'Windows' : osType);
  const serverSpec = `${osLabel} (${cpuCores} vCPU, ${totalRamGb} GB RAM)`;
  const hostname = os.hostname();

  const html = `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title>WA-Blast Server Status</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600;700&family=Fira+Sans:wght@300;400;500;600;700&display=swap">
  <script>(function(){try{if(localStorage.getItem("wagw-theme")==="dark")document.documentElement.setAttribute("data-theme","dark");}catch(e){}})();</script>
  <style>
    :root {
      color-scheme: light;
      --bg: #F1F5F9;
      --bg-2: #FFFFFF;
      --bg-rgb: 241, 245, 249;
      --surface: rgba(255, 255, 255, 0.94);
      --surface-2: rgba(255, 255, 255, 0.98);
      --accent: #15803D;
      --accent-2: #166534;
      --accent-rgb: 21, 128, 61;
      --accent-dim: rgba(21, 128, 61, 0.10);
      --accent-glow: rgba(21, 128, 61, 0.25);
      --on-accent: #FFFFFF;
      --secondary: #E2E8F0;
      --secondary-rgb: 226, 232, 240;
      --danger: #B91C1C;
      --danger-dim: rgba(185, 28, 28, 0.08);
      --text: #0F172A;
      --text-2: #334155;
      --text-3: #5B6779;
      --muted: #E2E8F0;
      --border: rgba(15, 23, 42, 0.10);
      --border-2: rgba(15, 23, 42, 0.18);
      --shadow: 0 1px 2px rgba(15, 23, 42, 0.06), 0 8px 24px rgba(15, 23, 42, 0.08);
      --shadow-lg: 0 16px 40px rgba(15, 23, 42, 0.14);
      --font: "Fira Sans", Inter, -apple-system, sans-serif;
      --mono: "Fira Code", Consolas, monospace;
    }
    :root[data-theme="dark"] {
      color-scheme: dark;
      --bg: #0F172A;
      --bg-2: #1B2336;
      --bg-rgb: 15, 23, 42;
      --surface: rgba(27, 35, 54, 0.85);
      --surface-2: rgba(15, 23, 42, 0.90);
      --accent: #22C55E;
      --accent-2: #16A34A;
      --accent-rgb: 34, 197, 94;
      --accent-dim: rgba(34, 197, 94, 0.14);
      --accent-glow: rgba(34, 197, 94, 0.30);
      --on-accent: #0F172A;
      --secondary: #334155;
      --secondary-rgb: 51, 65, 85;
      --danger: #F87171;
      --danger-dim: rgba(248, 113, 113, 0.14);
      --text: #F8FAFC;
      --text-2: #CBD5E1;
      --text-3: #94A3B8;
      --muted: #272F42;
      --border: rgba(71, 85, 105, 0.45);
      --border-2: rgba(71, 85, 105, 0.80);
      --shadow: 0 8px 32px rgba(0, 0, 0, 0.30);
      --shadow-lg: 0 16px 48px rgba(0, 0, 0, 0.42);
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: var(--font);
      background-color: var(--bg);
      background-image:
        radial-gradient(circle at 12% -5%, rgba(var(--accent-rgb), 0.12) 0%, transparent 45%),
        radial-gradient(circle at 100% 100%, rgba(var(--secondary-rgb), 0.12) 0%, transparent 50%);
      background-attachment: fixed;
      color: var(--text);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
      transition: background-color 0.25s ease, color 0.25s ease;
    }
    .container {
      width: 100%;
      max-width: 680px;
      background: var(--surface);
      backdrop-filter: blur(18px);
      -webkit-backdrop-filter: blur(18px);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 32px;
      box-shadow: var(--shadow-lg);
      transition: background 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
    }
    .header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-bottom: 1px solid var(--border);
      padding-bottom: 20px;
      margin-bottom: 24px;
      gap: 16px;
    }
    .brand {
      display: flex;
      align-items: center;
      gap: 14px;
    }
    .icon-box {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      background: var(--accent-dim);
      border: 1px solid rgba(var(--accent-rgb), 0.3);
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--accent);
      flex-shrink: 0;
    }
    .brand-title {
      font-size: 1.25rem;
      font-weight: 700;
      letter-spacing: -0.02em;
      color: var(--text);
      line-height: 1.2;
    }
    .brand-title span {
      color: var(--accent);
    }
    .brand-sub {
      font-size: 0.82rem;
      color: var(--text-3);
      margin-top: 2px;
    }
    .header-actions {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-shrink: 0;
    }
    .theme-toggle {
      width: 38px;
      height: 38px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--bg-2);
      color: var(--text-2);
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }
    .theme-toggle:hover {
      background: var(--muted);
      color: var(--text);
    }
    .badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 6px 14px;
      border-radius: 9999px;
      font-size: 0.8rem;
      font-weight: 600;
      background: ${isHealthy ? 'var(--accent-dim)' : 'var(--danger-dim)'};
      color: ${isHealthy ? 'var(--accent)' : 'var(--danger)'};
      border: 1px solid ${isHealthy ? 'rgba(var(--accent-rgb), 0.35)' : 'rgba(185, 28, 28, 0.35)'};
      white-space: nowrap;
    }
    .badge-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: ${isHealthy ? 'var(--accent)' : 'var(--danger)'};
      box-shadow: 0 0 10px ${isHealthy ? 'var(--accent)' : 'var(--danger)'};
      animation: pulse 2s infinite;
      flex-shrink: 0;
    }
    @keyframes pulse {
      0%, 100% { opacity: 1; transform: scale(1); }
      50% { opacity: 0.4; transform: scale(0.9); }
    }
    .grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 14px;
      margin-bottom: 22px;
    }
    .card {
      background: var(--bg-2);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 16px;
      transition: all 0.2s ease;
      box-shadow: var(--shadow);
    }
    .card:hover {
      border-color: var(--border-2);
      transform: translateY(-1px);
    }
    .card-label {
      font-size: 0.72rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: var(--text-3);
      margin-bottom: 6px;
    }
    .card-value {
      font-size: 1.02rem;
      font-weight: 600;
      color: var(--text);
      font-family: var(--mono);
      word-break: break-word;
    }
    .dashboard-banner {
      background: linear-gradient(135deg, var(--accent-dim) 0%, rgba(var(--secondary-rgb), 0.2) 100%);
      border: 1px solid rgba(var(--accent-rgb), 0.28);
      border-radius: 14px;
      padding: 18px 20px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      margin-bottom: 22px;
    }
    .dashboard-banner-title {
      font-size: 0.95rem;
      font-weight: 700;
      color: var(--text);
      margin-bottom: 3px;
    }
    .dashboard-banner-sub {
      font-size: 0.8rem;
      color: var(--text-3);
    }
    .btn-dashboard {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: var(--accent);
      color: var(--on-accent);
      font-size: 0.84rem;
      font-weight: 700;
      font-family: var(--font);
      padding: 10px 18px;
      border-radius: 10px;
      text-decoration: none;
      white-space: nowrap;
      transition: all 0.2s ease;
      box-shadow: 0 4px 14px var(--accent-glow);
      flex-shrink: 0;
    }
    .btn-dashboard:hover {
      background: var(--accent-2);
      transform: translateY(-1px);
      box-shadow: 0 6px 20px var(--accent-glow);
      text-decoration: none;
      color: var(--on-accent);
    }
    .endpoints-box {
      background: var(--bg-2);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 18px;
      box-shadow: var(--shadow);
    }
    .endpoints-title {
      font-size: 0.74rem;
      font-weight: 700;
      color: var(--text-3);
      margin-bottom: 12px;
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    .endpoint-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 0.85rem;
      padding: 9px 0;
      border-bottom: 1px solid var(--border);
      font-family: var(--mono);
      color: var(--text);
      gap: 12px;
    }
    .endpoint-item:last-child {
      border-bottom: none;
      padding-bottom: 0;
    }
    .method-get {
      color: var(--accent);
      background: var(--accent-dim);
      padding: 2px 8px;
      border-radius: 6px;
      font-size: 0.72rem;
      font-weight: 700;
      margin-right: 8px;
      font-family: var(--font);
    }
    .footer {
      margin-top: 24px;
      padding-top: 18px;
      border-top: 1px solid var(--border);
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 0.76rem;
      color: var(--text-3);
      flex-wrap: wrap;
      gap: 8px;
    }
    a.link {
      color: var(--accent);
      text-decoration: none;
      transition: color 0.15s;
    }
    a.link:hover {
      text-decoration: underline;
    }

    /* Responsif mobile */
    @media (max-width: 600px) {
      .container { padding: 20px 16px; border-radius: 16px; }
      .grid { grid-template-columns: 1fr; gap: 10px; }
      .header { flex-direction: column; align-items: flex-start; gap: 14px; }
      .header-actions { width: 100%; justify-content: space-between; }
      .dashboard-banner { flex-direction: column; align-items: stretch; text-align: left; gap: 14px; }
      .btn-dashboard { justify-content: center; width: 100%; }
      .endpoint-item { font-size: 0.78rem; flex-wrap: wrap; gap: 6px; }
      .card-value { font-size: 0.95rem; }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div class="brand">
        <div class="icon-box">
          <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
          </svg>
        </div>
        <div>
          <div class="brand-title">WA<span>·</span>Blast</div>
          <div class="brand-sub">WhatsApp Engine Node.js Service</div>
        </div>
      </div>
      <div class="header-actions">
        <button class="theme-toggle" id="themeToggle" type="button" aria-label="Ganti tema" title="Ganti tema"></button>
        <div class="badge">
          <span class="badge-dot"></span>
          <span id="healthBadgeText">${isHealthy ? 'Operational' : 'Degraded'}</span>
        </div>
      </div>
    </div>

    <div class="grid">
      <div class="card">
        <div class="card-label">Server OS & Spec</div>
        <div class="card-value">${serverSpec}</div>
      </div>
      <div class="card">
        <div class="card-label">Server Host / Port</div>
        <div class="card-value">${clientHost}</div>
      </div>
      <div class="card">
        <div class="card-label">Active Baileys Devices</div>
        <div class="card-value" id="valDevices">${connectedDevices} Connected</div>
      </div>
      <div class="card">
        <div class="card-label">Engine Uptime</div>
        <div class="card-value" id="valUptime">${uptimeFormatted}</div>
      </div>
    </div>

    <div class="dashboard-banner">
      <div>
        <div class="dashboard-banner-title">Web Dashboard & Management</div>
        <div class="dashboard-banner-sub">Kelola blast, template, kontak & jadwal pesan di hosting utama</div>
      </div>
      <a class="btn-dashboard" href="https://wablast.mikro.co.id/" target="_blank" rel="noopener noreferrer">
        Buka Dashboard
        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
        </svg>
      </a>
    </div>

    <div class="endpoints-box">
      <div class="endpoints-title">Available Public API Endpoints</div>
      <div class="endpoint-item">
        <div><span class="method-get">GET</span>/health</div>
        <a class="link" href="/health" target="_blank">Health Check JSON &rarr;</a>
      </div>
      <div class="endpoint-item">
        <div><span class="method-get">GET</span>/send-message</div>
        <span style="color: var(--text-3); font-size: 0.78rem;">Legacy API</span>
      </div>
    </div>

    <div class="footer">
      <span>WA-Blast Service v2.0</span>
      <span>Node: ${hostname}</span>
    </div>
  </div>

  <script>
  (function () {
    // 1. Theme toggle
    var btn = document.getElementById("themeToggle");
    var MOON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
    var SUN = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
    function syncTheme() {
      if (!btn) return;
      var dark = document.documentElement.getAttribute("data-theme") === "dark";
      var label = dark ? "Ganti ke mode terang" : "Ganti ke mode gelap";
      btn.setAttribute("aria-label", label);
      btn.setAttribute("title", label);
      btn.innerHTML = dark ? SUN : MOON;
    }
    if (btn) {
      btn.addEventListener("click", function () {
        var dark = document.documentElement.getAttribute("data-theme") !== "dark";
        if (dark) document.documentElement.setAttribute("data-theme", "dark");
        else document.documentElement.removeAttribute("data-theme");
        try { localStorage.setItem("wagw-theme", dark ? "dark" : "light"); } catch (e) {}
        syncTheme();
      });
      syncTheme();
    }

    // 2. Realtime Uptime & Live Status Polling
    var uptimeSec = ${uptimeSec};
    var uptimeEl = document.getElementById("valUptime");
    var devicesEl = document.getElementById("valDevices");

    function formatUptime(totalSec) {
      var d = Math.floor(totalSec / 86400);
      var rem = totalSec % 86400;
      var h = Math.floor(rem / 3600);
      var m = Math.floor((rem % 3600) / 60);
      var s = rem % 60;
      var parts = [];
      if (d > 0) parts.push(d + "h");
      parts.push(h + "j");
      parts.push(m + "m");
      parts.push(s + "d");
      return parts.join(" ");
    }

    // Tick setiap 1 detik secara akurat
    setInterval(function () {
      uptimeSec++;
      if (uptimeEl) {
        uptimeEl.textContent = formatUptime(uptimeSec);
      }
    }, 1000);

    // Sync berkala dengan /health setiap 15 detik agar sinkron dengan status server & device
    function syncHealth() {
      fetch('/health')
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (typeof data.uptime === 'number') {
            uptimeSec = data.uptime;
            if (uptimeEl) uptimeEl.textContent = formatUptime(uptimeSec);
          }
          if (typeof data.devices === 'number' && devicesEl) {
            devicesEl.textContent = data.devices + " Connected";
          }
          var badgeText = document.getElementById("healthBadgeText");
          if (badgeText && data.status) {
            badgeText.textContent = data.status === 'ok' ? 'Operational' : 'Degraded';
          }
        })
        .catch(function() {});
    }
    setInterval(syncHealth, 15000);
  })();
  </script>
</body>
</html>`;

  res.setHeader('Content-Type', 'text/html; charset=utf-8');
  res.send(html);
});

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

  // 1b. Nyalakan Poller & Heartbeat lebih awal supaya klik QR / Restart dari dashboard
  // langsung dilayani instan tanpa menunggu antrean boot puluhan device selesai.
  Poller.start();
  startHeartbeat();

  // 2. Sinkron daftar device dari api.php
  // Node TIDAK memakai /devices (itu route dashboard, butuh session login).
  // Route khusus Node adalah /gateway/devices yang diawai Bearer token.
  try {
    const items = await Gateway.listDevices();
    const list = (Array.isArray(items) ? items : (items && items.items) || []).slice();
    console.log(`[bootstrap] ${list.length} device terdaftar di api.php`);

    // Prioritaskan device yang SUDAH pernah tertaut WhatsApp (punya creds.json registered)
    // dan urutkan dari ID paling awal (device utama Superadmin / WA-Gateway jalan nomor #1!),
    // sehingga tidak tertahan di belakang puluhan device demo kosong.
    list.sort(function (a, b) {
      const regA = SessionManager.hasRegisteredCreds(a.device_code) ? 0 : 1;
      const regB = SessionManager.hasRegisteredCreds(b.device_code) ? 0 : 1;
      if (regA !== regB) return regA - regB;
      return (Number(a.id) || 0) - (Number(b.id) || 0);
    });

    for (const d of list) {
      if (String(d.device_code || '').startsWith('CHROME_EXT')) {
        continue;
      }

      const hasCreds = SessionManager.hasRegisteredCreds(d.device_code);

      // Device yang belum punya kredensial tertaut (device demo kosong yang belum scan QR)
      // dan sedang tidak baru saja dibuat ('initializing') cukup masuk mode standby hemat RAM.
      // Begitu user membuka modal Scan QR atau klik Muat ulang, poller otomatis menyalakannya.
      if (!hasCreds && d.status !== 'initializing') {
        if (d.status === 'disconnected' || d.status === 'failed') {
          console.log(`[bootstrap] lewati ${d.device_code} (status: ${d.status})`);
          continue;
        }
        console.log(`[bootstrap] standby ${d.device_code} (${d.name}) - belum tertaut WA, tunggu klik QR`);
        Gateway.reportQr(d.device_code, null).catch(function () {});
        if (d.status !== 'offline') {
          Gateway.reportStatus(d.device_code, 'offline', 'Belum tertaut. Klik QR untuk menyiapkan kode baru.').catch(function () {});
        }
        continue;
      }

      // Jika device masih punya kredensial tertaut di disk (misal WA-Gateway sempat terdampak
      // error jaringan / restart sebelumnya sehingga statusnya sempat failed/disconnected),
      // pulihkan koneksinya secara otomatis! Sedangkan device tanpa creds tetap dilewati di atas.
      if (!hasCreds && (d.status === 'disconnected' || d.status === 'failed')) {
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

  // 3. Pastikan poller command queue aktif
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
}

let heartbeatTimer = null;
function startHeartbeat() {
  if (heartbeatTimer) clearInterval(heartbeatTimer);
  heartbeatTimer = setInterval(async function () {
    // Lapor sesi yang hidup namun hanya jika belum melapor dalam 38 detik terakhir,
    // supaya tidak menghabiskan kuota GATEWAY_RATE_LIMIT (429) di api.php!
    const now = Date.now();
    const active = SessionManager.listActive();
    for (const item of active) {
      if (item.lastReportedAt && (now - item.lastReportedAt) < 38000) {
        continue;
      }
      const code = item.device_code;
      const status = item.status;
      try {
        await Gateway.reportStatus(code, status, status === 'connected' ? 'Heartbeat' : null);
        SessionManager.touchReported(code);
      } catch (e) { /* diam - heartbeat gagal tidak fatal */ }
      await sleep(150);
    }
  }, 45000);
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