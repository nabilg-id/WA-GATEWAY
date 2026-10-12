'use strict';

/**
 * Test yang benar-benar MENJALANKAN el() untuk baris preset.
 *
 * Bug yang dicegah (sudah terjadi):
 *
 *   Halaman Pengaturan gagal total saat dibuka:
 *
 *     Failed to execute 'appendChild' on 'Node':
 *     parameter 1 is not of type 'Node'.
 *
 *   Penyebabnya susunan anak, bukan salah ketik nama. Baris preset
 *   dibangun begini:
 *
 *     el('div', {...}, [
 *       el('span', ...),
 *       SCHEDULE_PRESET_MENIT.map(function (menit) { return el('button', ...) })
 *     ])
 *
 *   `children` di sini adalah array yang ISINYA satu element dan satu
 *   ARRAY. el() hanya meratakan satu level:
 *
 *     (Array.isArray(children) ? children : [children]).forEach(function (c) {
 *       node.appendChild(typeof c === 'object' ? c : createTextNode(String(c)));
 *     });
 *
 *   Array itu lolos `typeof c === 'object'` - dan appendChild() memang
 *   menolak array. Hasilnya: seluruh halaman tidak render, bukan cuma
 *   preset yang hilang.
 *
 * Kenapa test sebelumnya tidak menangkapnya:
 *
 *   Sembilan assertion di schedulePreset.test.js semuanya membaca
 *   TEKS file (cocokkan deklarasi preset, pola data-sec, gaya CSS).
 *   Semuanya hijau sementara halamannya tidak bisa dibuka sama sekali.
 *   Test statis hanya membuktikan kodenya TULIS benar, bukan bahwa
 *   DOM-nya terbentuk.
 *
 * Yang dijaga test ini:
 *
 * 1. Baris preset dibangun tanpa error Node.
 * 2. Tiap anak yang masuk appendChild() adalah Node atau teks - tidak
 *    pernah array. Ini yang bikin halaman gagal total.
 * 3. Jumlah tombol preset sesuai daftar preset.
 *
 * el() dimuat dari file aslinya, dengan document palsu yang mencatat
 * apa saja yang benar-benar dikirim ke appendChild().
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..', '..');

/** document palsu: mencatat appendChild, dan melempar kalau dapat non-Node. */
function buatSandbox() {
  const jejak = [];

  function createElement(tag) {
    const node = {
      tagName: String(tag).toUpperCase(),
      nodeType: 1,
      className: '',
      textContent: '',
      innerHTML: '',
      children: [],
      attrs: {},
      setAttribute(k, v) { node.attrs[k] = v; },
      addEventListener() {},
      appendChild(child) {
        // Ini persis pemeriksaan yang dilakukan DOM browser.
        if (child === null || typeof child !== 'object'
            || Array.isArray(child) || child.nodeType === undefined) {
          throw new TypeError(
            "Failed to execute 'appendChild' on 'Node': parameter 1 is "
            + 'not of type \'Node\'. (dari ' + tag + ')');
        }
        node.children.push(child);
        jejak.push(child);
        return child;
      },
    };
    return node;
  }

  return {
    jejak,
    document: {
      createElement,
      createTextNode: (t) => ({ nodeType: 3, text: String(t) }),
    },
  };
}

/**
 * Potong sebuah blok fungsi dengan menghitung kurung kurawal.
 *
 * Regex tidak bisa dipakai di sini: el() punya callback bersarang dan
 * penutup di beberapa tingkat indentasi. `[\s\S]*?\n\}` yang seemedal
 * berakhir di kurung kurawal pertama yang kebetulan di kolom-0, dan
 * hasilnya potongan yang tidak bisa di-parse.
 */
function potongFungsi(src, awal) {
  const buka = src.indexOf('{', awal);
  if (buka === -1) throw new Error('tidak ada { setelah ' + src.slice(awal, awal + 40));

  let depth = 0;
  for (let i = buka; i < src.length; i++) {
    const c = src[i];
    if (c === '{') depth++;
    else if (c === '}') {
      depth--;
      if (depth === 0) return src.slice(awal, i + 1);
    }
  }
  throw new Error('kurung kurawal tidak balance');
}

/** Muat el() asli dari helpers.js ke sandbox, lalu bangun baris preset. */
function bangunPresetRow() {
  const helpers = fs.readFileSync(
    path.join(ROOT, 'php', 'js', 'core', 'helpers.js'), 'utf8'
  );
  const pengaturan = fs.readFileSync(
    path.join(ROOT, 'php', 'js', 'pages', 'pengaturan.js'), 'utf8'
  );

  // el() asli, apa adanya.
  const atEl = helpers.indexOf('function el(');
  assert.ok(atEl > -1, 'fungsi el() tidak ditemukan di helpers.js');
  const srcEl = potongFungsi(helpers, atEl);

  // Baris preset dari pengaturan.js, apa adanya.
  const at = pengaturan.indexOf('const schedulePresetRow');
  assert.ok(at > -1, 'schedulePresetRow tidak ada di pengaturan.js');
  const akhir = pengaturan.indexOf('\n]);', at);
  assert.ok(akhir > -1, 'blok schedulePresetRow tidak tertutup');
  const blokRow = pengaturan.slice(at, akhir + 4);

  const presetMenit = /const\s+SCHEDULE_PRESET_MENIT\s*=\s*\[([\s\S]*?)\]/
    .exec(pengaturan);
  assert.ok(presetMenit, 'SCHEDULE_PRESET_MENIT tidak ada');

  const sb = buatSandbox();

  // srcEl HARUS digabung ke badan fungsi. new Function('document', srcEl, ...)
  // akan memperlakukan srcEl sebagai NAMA PARAMETER - kode el()-nya tidak
  // pernah dieksekusi, dan yang gagal adalah hal yang tidak ada hubungannya
  // dengan bug aslinya.
  const factory = new Function('document',
    srcEl + '\n'
    + 'const SCHEDULE_PRESET_MENIT = [' + presetMenit[1] + '];\n'
    + blokRow
    + '\nreturn { row: schedulePresetRow, jejak: null };');

  const hasil = factory(sb.document);
  return Object.assign(hasil, sb);
}

// ===========================================================================
test('baris preset tidak membuat halaman gagal total', () => {
  // Kalau ini gagal, thrown-nya akan persis error yang dilihat operator
  // di browser - bukan assertion error yang abstrak.
  let baris = null;
  assert.doesNotThrow(function () { baris = bangunPresetRow().row; },
    'membangun baris preset tidak boleh melempar error Node');

  assert.ok(baris, 'baris preset harus terbentuk');
  assert.equal(baris.nodeType, 1);
});

// ===========================================================================
test('tidak ada array yang masuk ke appendChild', () => {
  const { row, jejak } = bangunPresetRow();

  const arrayDiAnak = jejak.filter((n) => Array.isArray(n));
  assert.equal(arrayDiAnak.length, 0,
    'array tidak boleh masuk appendChild - itu yang bikin halaman gagal '
    + 'dengan "parameter 1 is not of type Node". Butuh spread "..." '
    + 'ketika map() dipakai di dalam daftar anak.');

  jejak.forEach(function (n) {
    assert.notEqual(n.nodeType, undefined,
      'semua anak harus punya nodeType');
  });
});

// ===========================================================================
test('jumlah tombol preset sama dengan daftar preset', () => {
  const { row } = bangunPresetRow();

  const tombol = row.children.filter(
    (n) => n.nodeType === 1 && n.tagName === 'BUTTON');

  assert.equal(tombol.length, 5,
    'harus ada 5 tombol preset (1, 3, 5, 10, 30 menit). Yang dihitung '
    + 'adalah anak LANGSUNG dari baris preset - kalau map() tidak di-spread, '
    + 'tombolnya ada tapi menjadi satu anak array, dan angka ini jadi 1.');

  const detik = tombol.map((b) => b.attrs['data-sec']);
  assert.deepEqual(detik, ['60', '180', '300', '600', '1800']);
});

// ===========================================================================
test('label tombol menyebut menit', () => {
  const { row } = bangunPresetRow();
  const tombol = row.children.filter(
    (n) => n.nodeType === 1 && n.tagName === 'BUTTON');

  const label = tombol.map((b) => b.children[0].textContent);
  assert.deepEqual(label,
    ['1 menit', '3 menit', '5 menit', '10 menit', '30 menit']);
});

// ===========================================================================
test('guard-nya nyata, bukan formalitas', () => {
  // Kalau appendChild di sandbox ini tidak melempar saat dikasih array,
  // test di atas jadi hijau karena tidak ada yang dicek - bukan karena
  // kodenya benar. Buktikan sandbox-nya punya gigi.
  const sb = buatSandbox();
  const node = sb.document.createElement('div');

  assert.throws(function () { node.appendChild([1, 2, 3]); }, TypeError,
    'sandbox harus menolak array, sama seperti browser');
  assert.throws(function () { node.appendChild(null); }, TypeError);
  assert.throws(function () { node.appendChild('teks'); }, TypeError);

  assert.doesNotThrow(function () {
    node.appendChild(sb.document.createElement('span'));
  }, 'tapi Node asli harus diterima');
});