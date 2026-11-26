'use strict';

/**
 * Devices: auto-refresh yang mengikuti status device.
 *
 * Device yang sedang menyambung (initializing, waiting_scan, connecting,
 * reconnecting) diperbarui lebih sering. Perubahan status memunculkan notifikasi.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const SRC = fs.readFileSync(path.join(PHP, 'js', 'pages', 'devices.js'), 'utf8');

test('status transisi dikenali: initializing, waiting_scan, connecting, reconnecting', () => {
  assert.match(SRC, /TRANSITIONAL_STATUS\s*=\s*\[[^\]]*'initializing'[^\]]*'waiting_scan'[^\]]*'connecting'[^\]]*'reconnecting'/);
});

test('interval adaptif: cepat saat ada device transisi, lambat saat stabil', () => {
  assert.match(SRC, /DEVICE_POLL_BUSY_MS\s*=\s*2000/);
  assert.match(SRC, /DEVICE_POLL_IDLE_MS\s*=\s*6000/);
  assert.match(SRC, /allItems\.some\(isTransitionalDevice\)/);
});

test('polling tidak lagi memakai interval tetap 8 detik, dan berhenti saat halaman ditutup', () => {
  assert.doesNotMatch(SRC, /startPolling\(function \(\) \{[\s\S]{0,400}\}, 8000\)/);
  assert.match(SRC, /mount:\s*function[\s\S]*?return function \(\) \{[\s\S]*?clearTimeout/);
});

test('perubahan status memunculkan notifikasi', () => {
  assert.match(SRC, /Toast\.ok\(/);
  assert.match(SRC, /terhubung/);
  assert.match(SRC, /terputus/);
});

test('waktu pembaruan terakhir ditampilkan', () => {
  assert.match(SRC, /id: 'deviceUpdated'/);
  assert.match(SRC, /Diperbarui/);
});

test('posisi scroll dijaga dan DOM tidak dihancurkan jika data tidak berubah', () => {
  assert.match(SRC, /getTableSig/);
  assert.match(SRC, /lastTableSig/);
  assert.match(SRC, /prevScrollY/);
  assert.match(SRC, /window\.scrollTo/);
  assert.match(SRC, /minHeight/);
});
