'use strict';

/**
 * Test: halaman Devices tetap bisa dipakai di HP.
 *
 * Tabel device punya 8 kolom dan 5 tombol aksi. Di layar sempit tabel itu
 * hanya bisa di-scroll ke samping, sehingga tombol Restart/Hapus tersembunyi
 * di luar layar. Di bawah 760px tiap baris jadi kartu, dan label kolomnya
 * diambil dari data-label - jadi td tanpa data-label muncul tanpa judul.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const JS = fs.readFileSync(path.join(PHP, 'js', 'pages', 'devices.js'), 'utf8');
const CSS = fs.readFileSync(path.join(PHP, 'css', 'app.css'), 'utf8');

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

function fnBody(name) {
  const start = JS.indexOf('function ' + name + '(');
  assert.ok(start >= 0, 'function ' + name + ' tidak ada');
  return JS.slice(start, JS.indexOf('\n}\n', start));
}

test('tabel device memakai mode kartu bertumpuk', () => {
  assert.ok(/table-stack/.test(fnBody('deviceTable')),
    'deviceTable harus memberi kelas table-stack');
});

test('setiap kolom device punya data-label', () => {
  const row = fnBody('deviceRow');
  const tds = row.match(/el\('td'/g) || [];
  const labelled = row.match(/el\('td', \{[^}]*'data-label'/g) || [];
  assert.ok(tds.length >= 5, 'jumlah td tidak masuk akal: ' + tds.length);
  assert.equal(labelled.length, tds.length,
    'ada td tanpa data-label: di HP kolom itu tampil tanpa judul');
});

test('tabel device ringkas: 5 kolom, bukan 8', () => {
  // 8 kolom + 5 tombol membuat tabel melebar di laptop dan jadi 8 baris
  // label per device di HP. ID ikut di sel Device, Terakhir Seen di sel
  // Status, Rule + Pesan jadi satu kolom Aktivitas.
  const labels = (fnBody('deviceRow').match(/'data-label': '([^']+)'/g) || [])
    .map((s) => s.split("'")[3]);
  assert.deepEqual(labels, ['Device', 'Nomor', 'Status', 'Aktivitas', 'Aksi']);
  assert.ok(/'#' \+ d\.id/.test(fnBody('deviceRow')), 'ID tetap terlihat di sel Device');
});

test('tombol QR ditonjolkan kalau device belum terhubung', () => {
  assert.ok(/d\.status !== 'connected'/.test(fnBody('deviceRow')));
});

test('tabel table-stack jadi kartu berlabel saat kotaknya sempit', () => {
  // Container query, bukan media query: di laptop 900-1100px sidebar terlihat
  // dan kotak tabel lebih sempit dari layarnya. Media query 760px tidak
  // menangkap itu, dan tombol aksi terpotong di kanan.
  assert.ok(/\.table-wrap:has\(> \.table-stack\)\s*\{[^}]*container-type:\s*inline-size/.test(CSS),
    'pembungkus table-stack harus jadi container supaya ukurannya yang menentukan');
  assert.ok(!/\.table-wrap\s*\{[^}]*container-type/.test(CSS),
    'container-type jangan di semua .table-wrap: tabel di dalam flex bisa menyusut ke 0');
  const start = CSS.indexOf('@container (max-width: 820px)');
  assert.ok(start >= 0, '@container (max-width: 820px) tidak ada');
  const b = CSS.slice(start, CSS.indexOf('\n}\n', start));
  assert.ok(/\.table-stack thead\s*\{[^}]*display:\s*none/.test(b), 'thead harus disembunyikan');
  assert.ok(/\.table-stack td::before\s*\{[^}]*attr\(data-label\)/.test(b),
    'label kolom harus diambil dari data-label');
  assert.ok(/\.table-stack td > \*\s*\{[^}]*grid-column:\s*2/.test(b),
    'isi sel bertingkat (nama + kode) harus ditumpuk di kolom kanan, bukan berdampingan');
});

test('di HP tiga kartu statistik tetap satu baris, bukan 2+1', () => {
  const b = mediaBlock(560);
  assert.ok(/\.grid-3\s*\{[^}]*repeat\(3, minmax\(0, 1fr\)\)/.test(b),
    '.grid-3 di 560px harus 3 kolom yang boleh menyusut. Blok sekarang:\n' + b);
});

test('hanya layar 320px yang menumpuk kartu statistik', () => {
  // 360px adalah lebar HP Android paling umum - jangan ditumpuk di sana.
  assert.ok(/\.grid-3\s*\{[^}]*grid-template-columns:\s*1fr/.test(mediaBlock(340)));
  assert.ok(!CSS.includes('@media (max-width: 360px)'));
});

test('konten di layar lebar berada di tengah', () => {
  const content = CSS.match(/\n\.content\s*\{[^}]*\}/);
  assert.ok(content && /margin:\s*0 auto/.test(content[0]),
    '.content harus margin: 0 auto supaya tidak mentok kiri di monitor lebar');
});

test('modal Buat Device: Nama Tampilan, Nomor HP, Device Code, lalu Device ID', () => {
  // Nama paling atas karena itu satu-satunya yang wajib; Modal.open juga
  // memfokuskan input pertama, jadi kursor langsung di field wajib.
  const html = fs.readFileSync(path.join(PHP, 'app.html'), 'utf8');
  const m = html.match(/<div class="modal-overlay" id="modalAddDevice">([\s\S]*?)<!-- Edit device -->/);
  assert.ok(m, '#modalAddDevice tidak ditemukan');
  const order = (m[1].match(/<input[^>]*id="(mAd[A-Za-z]+)"/g) || [])
    .map((s) => s.match(/id="([^"]+)"/)[1]);
  assert.deepEqual(order, ['mAdName', 'mAdPhone', 'mAdCode', 'mAdId']);
});

// ---------------------------------------------------------------------------
// Detail device
//
// Kolom Status memotong catatan gateway dengan truncate(..., 40), jadi alasan
// device offline berakhir "...". Operator butuh teks lengkapnya.
// ---------------------------------------------------------------------------

test('ada tombol Detail, dan nama + catatan status bisa diklik', () => {
  const row = fnBody('deviceRow');
  assert.ok(/deviceActionBtn\('Detail'/.test(row), 'tombol Detail di kolom Aksi');
  const klik = (row.match(/showDeviceDetail\(d\)/g) || []).length;
  assert.ok(klik >= 2, 'nama device dan catatan status juga membuka detail, ada ' + klik);
});

test('modal detail device ada di app.html', () => {
  const html = fs.readFileSync(path.join(PHP, 'app.html'), 'utf8');
  assert.ok(html.includes('id="modalDeviceDetail"'));
  assert.ok(html.includes('id="devDetailBody"'));
  assert.ok(html.includes('id="devDetailTitle"'));
});

test('detail menampilkan catatan gateway UTUH, bukan dipotong', () => {
  const JSNOW = fs.readFileSync(path.join(PHP, 'js', 'pages', 'devices.js'), 'utf8');
  const start = JSNOW.indexOf('function showDeviceDetail(');
  assert.ok(start > -1, 'showDeviceDetail tidak ada');
  const body = JSNOW.slice(start, JSNOW.indexOf('\n}\n', start));
  assert.ok(/gateway_status_note/.test(body), 'catatan gateway harus ditampilkan');
  assert.ok(!/truncate\(/.test(body), 'di detail tidak boleh ada truncate()');
  for (const f of ['device_code', 'last_seen_at', 'created_at', 'notes']) {
    assert.ok(body.includes(f), 'detail harus memuat ' + f);
  }
});
