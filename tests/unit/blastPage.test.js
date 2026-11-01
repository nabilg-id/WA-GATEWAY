'use strict';

/**
 * Test halaman WA Blast & Schedule (gabungan WA Blast + WA Schedule).
 *
 * Fungsi murni dimuat dengan stub el(), sama seperti kirimPage.test.js.
 * Yang paling berbahaya kalau salah: delay. Jeda yang terlalu pendek
 * membuat nomor pengirim diblokir WhatsApp, dan tidak ada yang kelihatan
 * salah di dashboard sampai itu terjadi.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const SRC = read('js', 'pages', 'blast.js');

function load() {
  const src = [read('js', 'core', 'helpers.js'), read('js', 'core', 'ui.js'), SRC].join('\n;\n');
  const stubEl = (tag, attrs, kids) => ({
    tag, attrs: attrs || {}, kids: Array.isArray(kids) ? kids : kids ? [kids] : [],
  });
  return new Function('__el', 'var document = {};\n' + src
    + '\nel = __el; icon = function () { return null; };'
    + '\nreturn { blastStatsGrid, blastDelay, parseRecipientLines, blastStartAt, campaignState, blastClock, assignTemplates, unknownPlaceholders, contactsToRecipients };')(stubEl);
}

const { blastStatsGrid, blastDelay, parseRecipientLines, blastStartAt, campaignState, blastClock,
  assignTemplates, unknownPlaceholders, contactsToRecipients } = load();

function textOf(node) {
  if (!node || typeof node !== 'object') return node == null ? '' : String(node);
  return [node.attrs.text || ''].concat(node.kids.map(textOf)).join(' ');
}

test('judul halaman Blast & Schedule', () => {
  assert.ok(/title:\s*'Blast & Schedule'/.test(SRC));
  assert.ok(SRC.includes("'Buat Blast & Schedule'"), 'tombol Buat Blast & Schedule harus ada');
});

test('kartu: Pesan Terkirim, Pesan Gagal, Total Pesan; belum termuat tampil 0', () => {
  const grid = blastStatsGrid({ sent: 4, failed: 1, total: 9, pending: 4 });
  const [ok, fail, total] = grid.kids.map(textOf);
  assert.match(ok, /Pesan Terkirim/); assert.match(ok, /\b4\b/);
  assert.match(fail, /Pesan Gagal/); assert.match(fail, /\b1\b/);
  assert.match(total, /Total Pesan/); assert.match(total, /\b9\b/);
  assert.ok(!/undefined|NaN/.test(textOf(blastStatsGrid(undefined))));
});

test('delay preset = N menit + random 0-59 detik', () => {
  assert.deepEqual(blastDelay('1'), { min: 60, max: 119 });
  assert.deepEqual(blastDelay('2'), { min: 120, max: 179 });
  assert.deepEqual(blastDelay('3'), { min: 180, max: 239 });
});

test('delay custom = jeda tetap dari jam/menit/detik', () => {
  assert.deepEqual(blastDelay('custom', 0, 0, 10), { min: 10, max: 10 });
  assert.deepEqual(blastDelay('custom', 1, 2, 3), { min: 3723, max: 3723 });
  assert.equal(blastDelay('custom', 0, 0, 4), null, 'di bawah 5 detik ditolak (batas server)');
  assert.equal(blastDelay('custom', 'a', '', undefined), null, 'input kosong/ngawur ditolak');
  assert.equal(blastDelay('custom', 19, 0, 0), null, 'di atas 65535 detik ditolak (SMALLINT)');
});

test('daftar nomor manual: satu per baris, nama opsional setelah koma', () => {
  assert.deepEqual(parseRecipientLines('0812-1, Ana\n\n  6281299 \n0813;Budi'), [
    { phone: '0812-1', name: 'Ana' },
    { phone: '6281299', name: '' },
    { phone: '0813', name: 'Budi' },
  ]);
  assert.deepEqual(parseRecipientLines(undefined), []);
});

test('tanggal mulai: kosong = sekarang, ada tanggal tanpa jam ditolak', () => {
  assert.equal(blastStartAt('', ''), '');
  assert.equal(blastStartAt('2026-11-01', '08:30'), '2026-11-01 08:30:00');
  assert.equal(blastStartAt('2026-11-01', ''), null);
});

test('jam mulai 24 jam: 20 = jam 8 malam, 08 = jam 8 pagi', () => {
  assert.equal(blastClock('20', '00'), '20:00');
  assert.equal(blastClock('08', '30'), '08:30');
  assert.equal(blastClock('', '15'), '', 'jam belum dipilih = belum ada jam');
  assert.equal(blastStartAt('2026-11-01', blastClock('20', '00')), '2026-11-01 20:00:00');
  // Input type="time" mengikuti locale browser (bisa AM/PM); dropdown tidak.
  assert.ok(!/type:\s*'time'/.test(SRC), 'jangan pakai input type=time');
  assert.ok(/blastHour/.test(SRC) && /blastMinute/.test(SRC));
});

test('status kampanye dari hitungan scheduled_messages', () => {
  const now = new Date('2026-10-30T10:00:00');
  assert.equal(campaignState({ pending_count: 3, start_at: '2026-11-01 08:00:00' }, now).label, 'Terjadwal');
  assert.equal(campaignState({ pending_count: 3, start_at: '2026-10-30 09:00:00' }, now).label, 'Berjalan');
  assert.equal(campaignState({ pending_count: 0, sent_count: 2 }, now).label, 'Selesai');
  assert.equal(campaignState({}, now).label, 'Selesai');
});

test('modal memakai backend yang sudah ada', () => {
  for (const fn of ['Api.blastStats(', 'Api.blastCampaigns(', 'Api.createBlastCampaign(',
    'Api.blastRecipients(', 'Api.forwardBlastFeedback(', 'Api.previewScheduleImport(',
    'Api.contacts(', 'Api.templatePicker(', 'Api.template(', 'Api.createTemplate(']) {
    assert.ok(SRC.includes(fn), 'blast.js harus memanggil ' + fn);
  }
  const html = read('app.html');
  for (const id of ['modalBlast', 'modalBlastTemplate', 'modalBlastDetail']) {
    assert.ok(html.includes('id="' + id + '"'), 'app.html harus punya #' + id);
  }
});

test('import xlsx lewat server, CSV juga - tidak ada parser ZIP di browser', () => {
  assert.ok(/file_base64/.test(SRC), 'xlsx dikirim sebagai base64 ke /schedules/preview');
  assert.ok(/body\.csv\s*=/.test(SRC), 'csv dikirim sebagai teks ke /schedules/preview');
});

// ---------------------------------------------------------------------------
// Pilih Template: centang banyak, diacak per nomor
// ---------------------------------------------------------------------------

test('dua template atau lebih: tiap nomor dapat salah satunya', () => {
  const seq = [0.1, 0.9, 0.5];
  let i = 0;
  const rnd = () => seq[i++ % seq.length];
  const out = assignTemplates(
    [{ phone: '1', name: 'A' }, { phone: '2', name: '' }, { phone: '3', name: '' }],
    ['Halo satu', 'Halo dua'], rnd);
  assert.deepEqual(out.map((r) => r.message), ['Halo satu', 'Halo dua', 'Halo dua']);
  assert.equal(out[0].name, 'A', 'nama penerima tidak boleh hilang');
});

test('nol atau satu template: pesan per nomor tidak diisi (pakai kolom PESAN)', () => {
  const r = [{ phone: '1', name: '' }];
  assert.ok(!('message' in assignTemplates(r, [], Math.random)[0]));
  assert.ok(!('message' in assignTemplates(r, ['satu'], Math.random)[0]));
});

test('placeholder yang tidak diganti blast terdeteksi', () => {
  // Blast hanya mengganti {nama} dan {nomor}. Sisanya terkirim apa adanya
  // ke pelanggan, misalnya "Diskon {promo}".
  assert.deepEqual(unknownPlaceholders('Halo {nama}, {promo} {nama:Kak} {nomor} {harga}'),
    ['promo', 'nama:Kak', 'harga']);
  assert.deepEqual(unknownPlaceholders('Halo {name} {phone}'), []);
  assert.deepEqual(unknownPlaceholders(undefined), []);
});

test('modal Pilih Template: cari, klik nama untuk preview, centang untuk memilih', () => {
  assert.ok(/blastTplSearch/.test(SRC), 'harus ada kotak cari template');
  assert.ok(/blastTplCheck/.test(SRC), 'pemilihan lewat checkbox');
  assert.ok(!/'Pakai'/.test(SRC), 'tombol Pakai per baris diganti centang');
  assert.ok(read('app.html').includes('id="blastTplUse"'), 'footer modal punya tombol Gunakan');
});

test('menu Template Pesan tidak lagi punya fitur aktif/nonaktif', () => {
  const tpl = read('js', 'pages', 'template.js');
  assert.ok(!/toggleTemplate|Nonaktifkan|'Status'/.test(tpl),
    'tombol dan kolom status aktif/nonaktif harus dihapus');
});

// ---------------------------------------------------------------------------
// Tombol Kontak -> modal List Kontak (data dari Contact Management)
// ---------------------------------------------------------------------------

test('kontak tanpa nama dikirim dengan nama kosong, bukan nomornya', () => {
  // list() mengisi display_name dengan nomor kalau kosong (name_is_fallback).
  // Kalau itu dikirim sebagai nama, {nama} jadi "0812-..." dan nomor itu
  // tersimpan sebagai nama kontak oleh saveFromBlast.
  assert.deepEqual(contactsToRecipients([
    { phone_number: '6281', display_name: 'Ana' },
    { phone_number: '6282', display_name: '0822', name_is_fallback: true },
    { phone_number: null, display_name: 'Tanpa Nomor' },
  ]), [
    { phone: '6281', name: 'Ana' },
    { phone: '6282', name: '' },
  ]);
  assert.deepEqual(contactsToRecipients(undefined), []);
});

test('tombol Kontak membuka modal List Kontak: cari, centang, SIMPAN', () => {
  const html = read('app.html');
  for (const id of ['modalBlastContacts', 'bcSearch', 'bcList', 'bcSave']) {
    assert.ok(html.includes('id="' + id + '"'), 'app.html harus punya #' + id);
  }
  assert.ok(html.indexOf('id="modalBlastContacts"') > html.indexOf('id="modalBlast"'),
    'harus SETELAH #modalBlast di DOM supaya tampil di atasnya');
  assert.match(html, /<h3>List Kontak<\/h3>/);
  assert.ok(/personal: 1/.test(SRC) && /blacklisted: 0/.test(SRC),
    'daftar sama dengan Contact Management, tanpa nomor blacklist');
  assert.ok(!/class: 'blastContact'/.test(SRC), 'daftar centang lama di dalam modal Blast diganti');
});

// ---------------------------------------------------------------------------
// Hentikan blast
// ---------------------------------------------------------------------------

test('blast yang dihentikan berstatus Dihentikan, bukan Berjalan', () => {
  const now = new Date('2026-10-30T10:00:00');
  assert.equal(campaignState({ status: 'cancelled', pending_count: 3 }, now).label, 'Dihentikan');
  assert.equal(campaignState({ status: 'cancelled', pending_count: 0 }, now).label, 'Dihentikan');
});

test('tombol Hentikan memanggil endpoint batal, dengan konfirmasi', () => {
  assert.ok(SRC.includes("'Hentikan'"), 'tombol Hentikan ada');
  assert.ok(/Api\.cancelBlastCampaign\(/.test(SRC));
  const fn = SRC.slice(SRC.indexOf('PageBlast.stop = function'));
  assert.ok(/confirmDialog\(/.test(fn.slice(0, 900)), 'harus ada konfirmasi sebelum menghentikan');
});
