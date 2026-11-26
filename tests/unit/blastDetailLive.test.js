'use strict';

/**
 * Modal Detail blast harus refresh sendiri selama kampanye berjalan.
 *
 * Yang dijaga:
 *   - bagian yang berubah (jumlah terkirim/gagal/menunggu dan tabel nomor)
 *     diperbarui berkala, hanya selama modal masih terbuka
 *   - kolom nomor WA pemilik dan isi pesan TIDAK ikut digambar ulang, supaya
 *     teks yang sedang diketik operator tidak hilang saat auto refresh
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const SRC = fs.readFileSync(path.join(__dirname, '..', '..', 'php', 'js', 'pages', 'blast.js'), 'utf8');

// Potong satu fungsi dari penanda awalnya sampai penutup "}" di kolom 0.
function fnBody(startMarker) {
  const start = SRC.indexOf(startMarker);
  assert.ok(start > -1, startMarker + ' tidak ditemukan');
  const end = SRC.indexOf('\n}', start + startMarker.length);
  assert.ok(end > -1, 'penutup fungsi ' + startMarker + ' tidak ditemukan');
  return SRC.slice(start, end + 2);
}

test('modal Detail auto refresh selama terbuka', () => {
  const open = fnBody('PageBlast.openDetail = function');
  assert.ok(/startPolling\(/.test(open), 'openDetail harus memulai polling');
  const ms = open.match(/startPolling\([\s\S]*?,\s*(\d+)\s*\)/);
  assert.ok(ms, 'interval polling harus angka');
  assert.ok(Number(ms[1]) <= 10000, 'interval maksimal 10 detik, sekarang ' + ms[1]);
});

test('polling berhenti sendiri begitu modal ditutup', () => {
  const open = fnBody('PageBlast.openDetail = function');
  assert.ok(/classList\.contains\('open'\)/.test(open),
    'tiap tick harus memeriksa apakah modal masih terbuka');
  assert.ok(/stop\(\)/.test(open), 'polling harus dihentikan saat modal sudah tertutup');
});

test('polling detail sebelumnya dihentikan sebelum membuka detail lain', () => {
  const open = fnBody('PageBlast.openDetail = function');
  assert.ok(/PageBlast\.detailStop/.test(open), 'simpan dan hentikan polling detail sebelumnya');
});

test('refresh hanya menggambar ulang bagian yang berubah, bukan kolom pemilik', () => {
  const live = fnBody('function refreshDetailLive(');
  assert.ok(!/ownerPhoneRow\(|renderOwnerSlot\(/.test(live), 'kolom WA pemilik tidak boleh ikut refresh');
  assert.ok(!/c\.message/.test(live), 'isi pesan tidak perlu digambar ulang');
  assert.ok(/blastDetailLive/.test(live), 'refresh menulis ke wadah khusus blastDetailLive');
});

test('wadah refresh dan kolom pemilik terpisah di modal', () => {
  const load = fnBody('PageBlast.loadDetail = function');
  assert.ok(/id:\s*'blastDetailLive'/.test(load), 'wadah bagian live harus ada');
  assert.ok(/renderOwnerSlot\(\)/.test(load), 'kolom pemilik dibuat sekali di loadDetail');
});

test('semua pengambilan elemen memakai $id(), tidak ada yang jadi string biasa', () => {
  // Kalau $id('x') berubah jadi ('x'), kodenya tetap valid tapi elemennya
  // jadi string: m.classList melempar error tiap tick dan polling tidak pernah berhenti.
  const bad = SRC.match(/(?<![A-Za-z0-9_$])\('(blastDetail[A-Za-z]*|modalBlastDetail|blastOwnerSlot)'\)/g) || [];
  assert.deepEqual(bad, [], 'ditemukan pemanggilan tanpa $id: ' + bad.join(', '));
  const glued = SRC.match(/[A-Za-z0-9_]\$id\(/g) || [];
  assert.deepEqual(glued, [], 'ada $id yang menempel ke kata sebelumnya (mis. Modal.close$id): ' + glued.join(', '));
});

test('detail blast dipaging, tidak memuat 200 nomor sekaligus', () => {
  const live = fnBody('function refreshDetailLive(');
  assert.ok(!/limit:\s*200/.test(live), 'limit 200 membuat kampanye besar terpotong diam-diam');
  assert.ok(/detailPaging/.test(live), 'refresh memakai halaman detail');
  assert.ok(/blastDetailPager/.test(live), 'pager nomor dirender di modal detail');
});

test('jumlah membalas diambil dari server, bukan dihitung dari halaman yang tampil', () => {
  const live = fnBody('function refreshDetailLive(');
  assert.ok(/status:\s*'replied'/.test(live), 'hitung balasan lewat filter status=replied');
  assert.ok(!/items\.filter\(function \(r\) \{ return Number\(r\.has_replied\)/.test(live),
    'jangan hitung dari items halaman aktif');
});

test('pager detail memakai id yang tepat (tidak cocok dengan id mirip)', () => {
  const live = fnBody('function refreshDetailLive(');
  assert.match(live, /id:\s*'blastDetailPager'\s*\}/, 'id harus persis blastDetailPager');
});
