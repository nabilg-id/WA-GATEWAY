/**
 * Anti-ban: jeda antar pesan di worker.
 *
 * Worker sebenarnya mengirim semua pesan dalam satu batch dengan loop
 * rapat tanpa jeda:
 *     for (const q of items) { await sendOne(q); }
 * lalu poll lagi hanya 700ms kemudian. Itu pola yang paling cepat
 * membuat nomor kena ban WhatsApp.
 *
 * Test ini mengunci bahwa jeda itu benar-benar ada, punya batas bawah
 * dan atas dari settings, dan tidak menambah delay setelah pesan terakhir
 * (kalau tidak, satu pesan pun akan menunggu 3-7 detik sia-sia).
 */

const test = require('node:test');
const assert = require('node:assert/strict');

const {
  pickDelayMs,
  shouldDelayAfter,
  resolveDelayRange,
} = require('../../src/gateway/antiBan');

// ---------------------------------------------------------------------------
// pickDelayMs: jeda acak di antara min dan max
// ---------------------------------------------------------------------------

test('pickDelayMs selalu di dalam rentang min..max', () => {
  for (let i = 0; i < 500; i++) {
    const ms = pickDelayMs(3000, 7000);
    assert.ok(ms >= 3000, `delay ${ms} di bawah min 3000`);
    assert.ok(ms <= 7000, `delay ${ms} di atas max 7000`);
  }
});

test('pickDelayMs menghasilkan nilai yang bervariasi', () => {
  // Kalau selalu sama, ini bukan jeda acak - polanya mudah dideteksi.
  const seen = new Set();
  for (let i = 0; i < 100; i++) {
    seen.add(pickDelayMs(3000, 7000));
  }
  assert.ok(seen.size > 10, `variasi terlalu kecil: ${seen.size} nilai berbeda`);
});

test('pickDelayMs dengan min == max mengembalikan nilai itu', () => {
  for (let i = 0; i < 20; i++) {
    assert.equal(pickDelayMs(5000, 5000), 5000);
  }
});

test('pickDelayMs menukar min/max yang terbalik', () => {
  // Setting salah ketik (min > max) tidak boleh membuat jeda acak
  // di luar salah satu batas.
  for (let i = 0; i < 200; i++) {
    const ms = pickDelayMs(7000, 3000);
    assert.ok(ms >= 3000 && ms <= 7000, `delay ${ms} di luar rentang setelah ditukar`);
  }
});

// ---------------------------------------------------------------------------
// resolveDelayRange: baca setting, sanitize nilai aneh
// ---------------------------------------------------------------------------

test('resolveDelayRange memakai setting yang wajar', () => {
  const r = resolveDelayRange({ MESSAGE_DELAY_MIN: '3000', MESSAGE_DELAY_MAX: '7000' });
  assert.equal(r.min, 3000);
  assert.equal(r.max, 7000);
});

test('resolveDelayRange memakai default saat setting hilang', () => {
  const r = resolveDelayRange({});
  assert.ok(r.min > 0);
  assert.ok(r.max >= r.min);
});

test('resolveDelayRange membuang nilai negatif dan nol', () => {
  const r = resolveDelayRange({ MESSAGE_DELAY_MIN: '-5000', MESSAGE_DELAY_MAX: '0' });
  assert.ok(r.min > 0, 'min harus positif');
  assert.ok(r.max >= r.min, 'max harus >= min');
});

test('resolveDelayRange membuang nilai bukan angka', () => {
  const r = resolveDelayRange({ MESSAGE_DELAY_MIN: 'abc', MESSAGE_DELAY_MAX: 'xyz' });
  assert.ok(Number.isFinite(r.min));
  assert.ok(Number.isFinite(r.max));
  assert.ok(r.min > 0);
});

test('resolveDelayRange menahan jeda dari overkill', () => {
  // Kalau setting dibuat 1 jam, user akan mengira gateway-nya mati.
  // Ada batas atas yang masuk akal.
  const r = resolveDelayRange({ MESSAGE_DELAY_MIN: '99999999', MESSAGE_DELAY_MAX: '99999999' });
  assert.ok(r.max <= 120000, `jeda ${r.max} terlalu lama`);
});

// ---------------------------------------------------------------------------
// shouldDelayAfter: jangan menunda setelah pesan terakhir
// ---------------------------------------------------------------------------

test('tidak ada jeda setelah pesan terakhir dalam batch', () => {
  // Kalau batch-nya 1 pesan, tidak ada alasan menunggu sebelum poll berikutnya.
  assert.equal(shouldDelayAfter(0, 1), false);
});

test('ada jeda di antara pesan dalam batch', () => {
  assert.equal(shouldDelayAfter(0, 5), true);
  assert.equal(shouldDelayAfter(3, 5), true);
});

test('tidak ada jeda setelah indeks terakhir', () => {
  assert.equal(shouldDelayAfter(4, 5), false);
});

test('batch kosong tidak menunda', () => {
  assert.equal(shouldDelayAfter(0, 0), false);
});