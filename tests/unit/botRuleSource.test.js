'use strict';

/**
 * LIST RULE Bot Auto Reply: rule dari semua device, dengan sumber device dan status.
 *
 * Rule dari device yang sudah dihapus tetap tampil. Setiap baris menyebut nama
 * device, kodenya, dan statusnya (Online / Offline / Dihapus).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const API = read('js', 'core', 'api.js');
const BOT = read('js', 'pages', 'bot.js');

test('api: botRules memanggil /bot/rules', () => {
  assert.match(API, /botRules\(\)\s*\{\s*return Api\.get\('\/bot\/rules'\)/);
});

test('LIST RULE memuat daftar lintas device saat modal dibuka', () => {
  assert.match(BOT, /PageBot\.openRuleList = function[\s\S]*?PageBot\.loadRules\(\)/);
  assert.match(BOT, /PageBot\.loadRules = function[\s\S]*?Api\.botRules\(\)/);
});

test('daftar tetap punya cara lama kalau data lintas device gagal dimuat', () => {
  assert.match(BOT, /Array\.isArray\(PageBot\.rules\)/, 'cek daftar baru dulu');
  assert.match(BOT, /PageBot\.ai\.map\(/, 'cara lama tetap ada');
});

test('kolom Sumber device ada di header dan di setiap baris', () => {
  assert.match(BOT, /text: 'Sumber device'/);
  assert.match(BOT, /'data-label': 'Sumber device'/);
  assert.match(BOT, /sourceCell\(r\)/);
});

test('status sumber: online, offline, dan dihapus dengan label yang jelas', () => {
  assert.match(BOT, /online: \['Online', 'badge-ok'\]/);
  assert.match(BOT, /offline: \['Offline', 'badge-muted'\]/);
  assert.match(BOT, /deleted: \['Dihapus', 'badge-danger'\]/);
});
