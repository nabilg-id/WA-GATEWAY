/**
 * Characterisation test untuk src/config.js.
 *
 * Ini BUKAN fitur baru - ini mengunci perilaku yang sudah ada supaya
 * refactor berikutnya tidak diam-diam mengubah konfigurasi gateway.
 *
 * Cara menjalankan:
 *   npm test
 *   node --test tests/smoke/config.test.js
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const CONFIG_PATH = path.join(__dirname, '..', '..', 'src', 'config.js');

/**
 * Muat ulang src/config.js dengan environment yang kita tentukan.
 *
 * Wajib reload: config.js membaca process.env SEKALI saat module di-load,
 * jadi mengubah env setelahnya tidak berefek.
 */
function loadConfig(env) {
  const saved = {};
  for (const k of Object.keys(env)) {
    saved[k] = process.env[k];
    if (env[k] === undefined) delete process.env[k];
    else process.env[k] = env[k];
  }

  delete require.cache[require.resolve(CONFIG_PATH)];
  const mod = require(CONFIG_PATH);

  for (const k of Object.keys(env)) {
    if (saved[k] === undefined) delete process.env[k];
    else process.env[k] = saved[k];
  }
  delete require.cache[require.resolve(CONFIG_PATH)];
  return mod;
}

test('validate() melempar error kalau GATEWAY_TOKEN kosong', () => {
  const { validate } = loadConfig({
    GATEWAY_TOKEN: '',
    GATEWAY_BASE_URL: 'http://localhost/api/v1',
  });

  assert.throws(() => validate(), /GATEWAY_TOKEN wajib diisi/);
});

test('GATEWAY_BASE_URL kosong jatuh ke default, bukan error', () => {
  // CATATAN TEMUAN: validate() punya cek `if (!cfg.gateway.baseUrl)` di
  // src/config.js:35-37, tapi cek itu MUSTAHIL kena karena baris 15 sudah
  // memberi default. Jadi kalau GATEWAY_BASE_URL kosong/salah, gateway TIDAK
  // gagal start - dia diam-diam menembak host default. Test ini mengunci
  // perilaku yang ADA, bukan yang seharusnya.
  // Lihat tests/TEMUAN.md.
  const { validate, cfg } = loadConfig({
    GATEWAY_TOKEN: 'token-uji',
    GATEWAY_BASE_URL: '',
  });

  assert.doesNotThrow(() => validate());
  assert.equal(cfg.gateway.baseUrl, 'http://localhost/wa-gateway/api.php/api/v1');
});

test('validate() lolos kalau token dan baseUrl terisi', () => {
  const { validate } = loadConfig({
    GATEWAY_TOKEN: 'token-uji',
    GATEWAY_BASE_URL: 'http://localhost/api/v1',
  });

  assert.doesNotThrow(() => validate());
});

test('nilai env dipakai untuk konfigurasi', () => {
  const { cfg } = loadConfig({
    GATEWAY_TOKEN: 'token-uji',
    GATEWAY_BASE_URL: 'http://localhost/api/v1',
    PORT: '4321',
    POLL_INTERVAL_SEC: '9',
    BAILEYS_LOG_LEVEL: 'silent',
  });

  assert.equal(cfg.gateway.token, 'token-uji');
  assert.equal(cfg.gateway.baseUrl, 'http://localhost/api/v1');
  assert.equal(cfg.port, 4321);
  assert.equal(cfg.pollIntervalSec, 9);
  assert.equal(cfg.baileysLogLevel, 'silent');
});

test('ada default yang aman kalau env tidak diisi', () => {
  const { cfg } = loadConfig({ PORT: undefined, POLL_INTERVAL_SEC: undefined });

  assert.equal(cfg.port, 3000);
  assert.equal(cfg.pollIntervalSec, 3);
  assert.equal(cfg.timezone, 'Asia/Jakarta');
});