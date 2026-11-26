'use strict';

/**
 * Test: kartu Online / Offline / Total di halaman Devices.
 *
 * "Offline" di kartu berarti "tidak bisa kirim pesan sekarang", bukan hanya
 * status `offline` dari watchdog. Device yang menunggu scan QR atau sengaja
 * diputus juga tidak bisa dipakai, jadi kalau dihitung terpisah, Online +
 * Offline tidak sama dengan Total dan operator mengira ada device yang hilang.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const SRC = fs.readFileSync(
  path.join(__dirname, '..', '..', 'php', 'js', 'pages', 'devices.js'), 'utf8');

const deviceCounts = new Function(SRC + ';return deviceCounts;')();

test('hanya connected yang dihitung online', () => {
  const c = deviceCounts([
    { status: 'connected' }, { status: 'connected' },
    { status: 'offline' }, { status: 'disconnected' },
    { status: 'failed' }, { status: 'qr' }, { status: 'connecting' },
  ]);
  assert.deepEqual(c, { online: 2, offline: 5, total: 7 });
});

test('online + offline selalu sama dengan total', () => {
  const c = deviceCounts([{ status: 'connected' }, {}, { status: null }]);
  assert.equal(c.online + c.offline, c.total);
  assert.deepEqual(c, { online: 1, offline: 2, total: 3 });
});

test('belum termuat tidak melempar dan menghasilkan 0', () => {
  assert.deepEqual(deviceCounts(undefined), { online: 0, offline: 0, total: 0 });
  assert.deepEqual(deviceCounts([]), { online: 0, offline: 0, total: 0 });
});

test('halaman memakai tiga kartu dan tombol Buat Device', () => {
  for (const label of ['Online Devices', 'Offline Devices', 'Total Devices',
    'Buat Device', 'Riwayat Device']) {
    assert.ok(SRC.includes("'" + label + "'"), 'teks "' + label + '" tidak ada');
  }
});

test('kartu ikut diperbarui oleh polling, bukan hanya saat render', () => {
  // Polling adaptif (deviceAutoRefresh.test.js) menggambar ulang lewat paint().
  const paint = SRC.slice(SRC.indexOf('function paint('), SRC.indexOf('function schedule('));
  assert.ok(/deviceStatsGrid\(/.test(paint),
    'polling harus menggambar ulang kartu statistik lewat paint()');
});
