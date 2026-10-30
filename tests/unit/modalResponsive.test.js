'use strict';

/**
 * Test: semua modal tetap bisa dipakai di HP.
 *
 * Yang dijaga:
 *   - Di bawah 560px modal menempel ke bawah layar selebar penuh. Padding
 *     overlay 20px di layar 360px menyisakan 320px - form Blast & Schedule
 *     dengan dua kolom jadi sempit sekali.
 *   - Tinggi memakai dvh. 90vh di HP dihitung SEBELUM toolbar browser
 *     dikurangi, jadi tombol SIMPAN di footer terdorong ke luar layar.
 *   - Input minimal 16px di HP. Di bawah itu Safari iOS memperbesar
 *     halaman saat input disentuh, dan tidak mengecil lagi sesudahnya.
 *   - Footer boleh pindah baris: modal Token punya 3 tombol.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const CSS = fs.readFileSync(path.join(__dirname, '..', '..', 'php', 'css', 'app.css'), 'utf8');

/** Isi blok @media (max-width: Npx) { ... } dengan kurung seimbang. */
function mediaBlock(px) {
  const start = CSS.indexOf('@media (max-width: ' + px + 'px)');
  assert.ok(start >= 0, '@media (max-width: ' + px + 'px) tidak ada');
  let depth = 0;
  for (let i = CSS.indexOf('{', start); i < CSS.length; i++) {
    if (CSS[i] === '{') depth++;
    if (CSS[i] === '}' && --depth === 0) return CSS.slice(start, i + 1);
  }
  throw new Error('blok @media ' + px + ' tidak tertutup');
}

/** Isi rule pertama yang selector-nya persis `sel` di luar @media. */
function rule(sel) {
  const m = CSS.match(new RegExp('(^|\\n)' + sel.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*\\{([^}]*)\\}'));
  assert.ok(m, 'rule ' + sel + ' tidak ada');
  return m[2];
}

test('tinggi modal memakai dvh, dengan vh sebagai cadangan', () => {
  const r = rule('.modal');
  assert.ok(/max-height:\s*90vh/.test(r), 'cadangan vh untuk browser lama');
  assert.ok(/max-height:\s*90dvh/.test(r), 'dvh supaya footer tidak tertutup toolbar HP');
});

test('footer modal boleh pindah baris', () => {
  assert.ok(/flex-wrap:\s*wrap/.test(rule('.modal-foot')));
});

test('judul panjang tidak mendorong tombol X keluar', () => {
  const r = rule('.modal-head h3');
  assert.ok(/min-width:\s*0/.test(r) && /overflow-wrap:\s*anywhere/.test(r));
});

test('di HP modal selebar layar, menempel ke bawah', () => {
  const m = mediaBlock(560);
  assert.ok(/\.modal-overlay\s*\{[^}]*padding:\s*0/.test(m), 'overlay tanpa padding');
  assert.ok(/\.modal-overlay\s*\{[^}]*align-items:\s*flex-end/.test(m), 'modal menempel ke bawah');
  assert.ok(/\.modal,\s*\.modal\.wide,\s*\.modal\.narrow\s*\{[^}]*max-width:\s*none/.test(m),
    'wide dan narrow juga harus selebar layar');
  assert.ok(/env\(safe-area-inset-bottom\)/.test(m), 'footer tidak tertutup garis home iPhone');
});

test('input di dalam modal minimal 16px di HP (iOS tidak zoom)', () => {
  const m = mediaBlock(560);
  assert.ok(/\.modal input,\s*\.modal select,\s*\.modal textarea\s*\{[^}]*font-size:\s*16px/.test(m));
});
