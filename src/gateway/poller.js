/**
 * Poller: tarik command_queue dari api.php tiap POLL_INTERVAL_SEC.
 *
 * PHP menulis row ke command_queue (mis. user klik "Tambah Device"
 * di dashboard). Node menarik row itu, mengeksekusi (startWA/deleteWA),
 * lalu ack hasilnya. Atomic claim di sisi PHP mencegah dua worker
 * mengambil command yang sama.
 */

const { cfg } = require('../config');
const { Gateway } = require('./client');
const { SessionManager } = require('../whatsapp/sessionManager');
const { exportSession, importSession } = require('../whatsapp/sessionBackup');
const bridgeHealth = require('./bridgeHealth');

let timer = null;
let running = false;
let stopped = false;

// Jeda khusus untuk putaran berikutnya. null = pakai interval normal.
let nextMs = null;

/** Mulai polling command queue (tick awal dipercepat 400ms agar tombol QR langsung responsif). */
function start() {
  stopped = false;
  nextMs = null;
  if (timer) { clearTimeout(timer); timer = null; }
  schedule(400);
}

/** Hentikan polling. */
function stop() {
  stopped = true;
  if (timer) { clearTimeout(timer); timer = null; }
}

function schedule(ms) {
  if (stopped) return;
  timer = setTimeout(tick, ms);
}

async function tick(opts) {
  if (stopped || running) return;
  running = true;

  try {
    const commands = await Gateway.claimCommands(20);
    if (commands && commands.length) {
      for (const cmd of commands) {
        if (stopped) break;
        await handleCommand(cmd);
      }
    }
    bridgeHealth.recordSuccess(function (msg) { console.log(msg); });
    nextMs = null;
  } catch (e) {
    // Tidak berhenti sendiri. 401 = token salah, itu kondisi yang bisa
    // diperbaiki dari dashboard; mati permanen hanya menunggu restart
    // manual dan tidak kelihatan dari dashboard karena device tetap
    // `connected`.
    bridgeHealth.recordFailure(e, function (msg) { console.error(msg); });
    nextMs = bridgeHealth.nextDelayMs();
  } finally {
    running = false;
    // opts diisi test -> jangan pasang timer.
    if (opts) return;
    schedule(nextMs !== null ? nextMs : cfg.pollIntervalSec * 1000);
  }
}

/**
 * Eksekusi satu command dari antrean.
 */
async function handleCommand(cmd) {
  const code = cmd.device_code;
  const payload = cmd.payload || {};

  console.log(`[poller] command #${cmd.id} ${cmd.command} -> ${code}`);

  try {
    switch (cmd.command) {
      case 'create_session':
        await SessionManager.start(code, payload.name || code);
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Session dibuat.' });
        break;

      case 'delete_session':
        await SessionManager.stop(code, { logout: true });
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Session dihapus.' });
        break;

      case 'restart_session':
        await SessionManager.restart(code);
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Session direstart.' });
        break;

      case 'rename_session':
        await SessionManager.rename(code, payload.name || '');
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Session di-rename.' });
        break;

      case 'refresh_qr':
        if (payload && payload.action === 'pairing_code') {
          const pairingPhone = String(payload.phone || payload.phone_number || '').trim();
          const pCode = await SessionManager.requestPairingCode(code, pairingPhone);
          await Gateway.ackCommand(cmd.id, true, null, { code: pCode, phone: pairingPhone });
        } else {
          await SessionManager.requestQr(code);
          await Gateway.ackCommand(cmd.id, true, null, { message: 'QR diminta ulang.' });
        }
        break;

      case 'request_pairing_code':
        const pairingPhone = String(payload.phone || payload.phone_number || '').trim();
        const pCode = await SessionManager.requestPairingCode(code, pairingPhone);
        await Gateway.ackCommand(cmd.id, true, null, { code: pCode, phone: pairingPhone });
        break;

      case 'send_message':
        // Pesan pengiriman lewat message_queue, bukan command_queue.
        // Casus ini seharusnya jarang - tetap handle kalau ada.
        await SessionManager.sendDirect(code, payload.to, payload.text);
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Pesan dikirim.' });
        break;

      case 'backup_session':
        const backupData = await exportSession(code);
        await Gateway.ackCommand(cmd.id, true, null, backupData);
        break;

      case 'restore_session':
        const restoreRes = await importSession(code, payload.bundle);
        await SessionManager.restart(code).catch(function () {});
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Sesi berhasil dipulihkan.', restoredFiles: restoreRes.restoredFiles });
        break;

      default:
        await Gateway.ackCommand(cmd.id, false, 'Command tidak dikenal: ' + cmd.command);
    }
  } catch (e) {
    console.error(`[poller] command #${cmd.id} (${cmd.command}) gagal:`, e.message);
    await Gateway.ackCommand(cmd.id, false, e.message).catch(function () {});
  }
}

module.exports = {
  start,
  stop,
  tick,
  getHealth: function () {
    return {
      running: !stopped,
      stopped: stopped,
      bridge: bridgeHealth.snapshot(),
    };
  },
};