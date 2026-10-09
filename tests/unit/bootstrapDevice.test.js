'use strict';

/**
 * Test: device harus connect sendiri setelah Node restart.
 *
 * Bug yang dicegah:
 *
 * `bootstrap` melewati device yang statusnya `offline`. Tapi status
 * `offline` itu di-set OTOMATIS oleh watchdog saat heartbeat basi -
 * termasuk ketika Node-nya sendiri yang mati.
 *
 * Akibatnya: Node restart -> watchdog menandai device offline ->
 * bootstrap memakai status itu sebagai alasan untuk tidak	start ->
 * device tidak pernah connect lagi sampai operator menekan tombol manual
 * di dashboard. Setiap restart Node butuh intervensi manual.
 *
 * Yang harus tetap dilewati hanya device yang SENGAJA dimatikan operator
 * (`disconnected`, `failed`).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..', '..');
const indexJs = fs.readFileSync(path.join(ROOT, 'index.js'), 'utf8');

// Blok loop bootstrap sampai sebelum langkah berikutnya ("Mulai poller").
// Dipotong ke penanda yang stabil, bukan `} catch` - setelah perbaikannya
// ada catch DI DALAM loop, jadi memotong di situ akan menghilangkan
// try/catch dan sleep dari teks yang diuji.
const loopStart = indexJs.indexOf('for (const d of list)');
const loopEnd = indexJs.indexOf('[bootstrap] poller', loopStart);
const loop = indexJs.slice(loopStart, loopEnd);

assert.ok(loopStart > 0 && loopEnd > loopStart,
  'blok loop bootstrap tidak ditemukan di index.js');

/**
 * @param {string} status
 * @returns {boolean} true kalau device ini dilewati saat bootstrap
 */
function skipped(status) {
  const re = new RegExp(
    "d\\.status\\s*===\\s*'" + status + "'\\s*"
  );
  const ifs = loop.match(/if\s*\(([^)]*)\)/g) || [];
  return ifs.some((cond) => re.test(cond));
}

// ---------------------------------------------------------------------------

test('device offline TIDAK dilewati saat bootstrap', () => {
  // Ini inti bugnya. `offline` = watchdog menandai heartbeat basi, bukan
  // keputusan operator. Kalau dilewati, device tidak pernah pulih sendiri.
  assert.equal(skipped('offline'), false,
    'bootstrap masih melewati status offline - device tidak akan connect '
    + 'sendiri setelah Node restart');
});

test('device disconnected tetap dilewati (operator sengaja mati)', () => {
  assert.equal(skipped('disconnected'), true,
    'device yang operator sengaja matikan tidak boleh auto-start');
});

test('device failed tetap dilewati (QR gagal)', () => {
  assert.equal(skipped('failed'), true,
    'device dengan QR gagal tidak boleh spam reconnect tiap restart');
});

test('loop bootstrap benar-benar memanggil SessionManager.start', () => {
  assert.ok(/await SessionManager\.start\(/.test(loop),
    'loop harus memanggil SessionManager.start()');
});

test('device gagal connect tidak menghentikan proses', () => {
  // Satu device rusak tidak boleh membuat gateway mati total - dashboard
  // masih harus bisa menyuruh operator memperbaiki device itu.
  assert.ok(/try\s*\{[\s\S]*SessionManager\.start[\s\S]*\}\s*catch/.test(loop),
    'SessionManager.start() harus dibungkus try/catch');
});

test('setiap device tetap diberi jeda antar start', () => {
  assert.ok(/await sleep\(/.test(loop),
    'tanpa jeda, beberapa koneksi Baileys akan spawn bersamaan di VPS kecil');
});