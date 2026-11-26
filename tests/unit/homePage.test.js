'use strict';

/**
 * Menu Home: ringkasan tiap menu, paling atas di sidebar, auto-refresh.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const HTML = read('app.html');
const APP = read('js', 'app.js');
const API = read('js', 'core', 'api.js');
const SRC = read('js', 'pages', 'home.js');

test('sidebar: Home paling atas, sebelum Devices', () => {
  const home = HTML.indexOf('href="#/home"');
  const devices = HTML.indexOf('href="#/devices"');
  assert.ok(home > -1, 'item Home harus ada');
  assert.ok(home < devices, 'Home harus di atas Devices');
});

test('router: /home terdaftar, dan Devices tetap halaman awal', () => {
  assert.match(APP, /Router\.register\('\/home', PageHome\)/);
  assert.match(APP, /Router\.register\('\/devices', PageDevices\)/);
});

test('halaman Home dimuat sebelum app.js', () => {
  const homeAt = HTML.indexOf('js/pages/home.js');
  const appAt = HTML.indexOf('js/app.js');
  assert.ok(homeAt > -1 && homeAt < appAt);
});

test('api: homeOverview memanggil /home/overview', () => {
  assert.match(API, /homeOverview\(\)\s*\{\s*return Api\.get\('\/home\/overview'\)/);
});

test('kartu untuk tiap menu, masing-masing menaut ke halamannya', () => {
  for (const route of ['#/devices', '#/kirim', '#/blast', '#/antrean', '#/bot', '#/contacts', '#/template']) {
    assert.ok(SRC.indexOf(route) > -1, 'kartu harus menaut ke ' + route);
  }
});

test('Jadwal tidak punya kartu sendiri di Home (sudah digabung ke Blast & Schedule)', () => {
  assert.doesNotMatch(SRC, /title: 'Jadwal'/);
  assert.doesNotMatch(SRC, /#\/jadwal/);
});

test('ringkasan diperbarui otomatis tanpa menunggu klik', () => {
  assert.match(SRC, /startPolling\(/, 'polling dipasang');
  assert.match(SRC, /mount:\s*function/, 'polling dimulai saat halaman dipasang');
});

test('angka tidak pernah tampil sebagai undefined', () => {
  assert.match(SRC, /fmtNum\(/);
  assert.doesNotMatch(SRC, /\.text\(\s*undefined|text: undefined/);
});
