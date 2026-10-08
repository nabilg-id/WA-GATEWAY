/**
 * Poller: tarik command_queue dari api.php tiap POLL_INTERVAL_SEC.
 *
 * PHP menulis row ke command_queue (mis. user klik "Tambah Device"
 * di dashboard). Node menarik row itu, mengeksekusi (startWA/deleteWA),
 * lalu ack hasilnya. Atomic claim di sisi PHP mencegah dua worker
 * mengambil command yang sama.
 */

const { cfg } = require('../config');
const { Gateway, ApiError } = require('./client');
const { SessionManager } = require('../whatsapp/sessionManager');

let timer = null;
let running = false;
let stopped = false;

/** Mulai polling command queue. */
function start() {
  stopped = false;
  schedule(cfg.pollIntervalSec * 1000);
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

async function tick() {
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
  } catch (e) {
    if (e instanceof ApiError && e.status === 401) {
      // Token salah - berhenti, biar operator sadar. Jangan spam log.
      console.error('[poller] FATAL: token bridge tidak valid. Hentikan polling.');
      stop();
      return;
    }
    // Network error, retry di tick berikutnya.
    console.warn('[poller] gagal ambil command:', e.message);
  } finally {
    running = false;
    schedule(cfg.pollIntervalSec * 1000);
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
        await SessionManager.requestQr(code);
        await Gateway.ackCommand(cmd.id, true, null, { message: 'QR diminta ulang.' });
        break;

      case 'send_message':
        // Pesan pengiriman lewat message_queue, bukan command_queue.
        // Casus ini seharusnya jarang - tetap handle kalau ada.
        await SessionManager.sendDirect(code, payload.to, payload.text);
        await Gateway.ackCommand(cmd.id, true, null, { message: 'Pesan dikirim.' });
        break;

      default:
        await Gateway.ackCommand(cmd.id, false, 'Command tidak dikenal: ' + cmd.command);
    }
  } catch (e) {
    console.error(`[poller] command #${cmd.id} (${cmd.command}) gagal:`, e.message);
    await Gateway.ackCommand(cmd.id, false, e.message).catch(function () {});
  }
}

module.exports = { start, stop };