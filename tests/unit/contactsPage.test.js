'use strict';

/**
 * Test halaman Contact Management.
 *
 * Kontak berasal dari tiga tempat (Contact Management, Blast & Schedule,
 * pesan WhatsApp masuk). Kolom Sumber menunjukkan yang mana, dan kontak
 * tanpa nama tampil "No Name" - bukan nomornya diulang di kolom nama.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');
const SRC = read('js', 'pages', 'contacts.js');
const HTML = read('app.html');

function load() {
  const src = [read('js', 'core', 'helpers.js'), read('js', 'core', 'ui.js'), SRC].join('\n;\n');
  const stubEl = (tag, attrs, kids) => ({
    tag, attrs: attrs || {}, kids: Array.isArray(kids) ? kids : kids ? [kids] : [],
  });
  return new Function('__el', 'var document = {};\n' + src
    + '\nel = __el; icon = function () { return null; };'
    + '\nreturn { contactStatsGrid, contactSourceLabel, contactSourceNote, contactName, CONTACT_CATEGORIES };')(stubEl);
}

function textOf(node) {
  if (!node || typeof node !== 'object') return node == null ? '' : String(node);
  return [node.attrs.text || ''].concat(node.kids.map(textOf)).join(' ');
}

const { contactStatsGrid, contactSourceLabel, contactSourceNote, contactName, CONTACT_CATEGORIES } = load();

test('tiga kartu: Nomor Tanpa Nama, Nomor Dengan Nama, Total Nomor', () => {
  const grid = contactStatsGrid({ no_name: 4, with_name: 6, total: 10 });
  const [a, b, c] = grid.kids.map(textOf);
  assert.match(a, /Nomor Tanpa Nama/); assert.match(a, /\b4\b/);
  assert.match(b, /Nomor Dengan Nama/); assert.match(b, /\b6\b/);
  assert.match(c, /Total Nomor/); assert.match(c, /\b10\b/);
  assert.ok(!/undefined|NaN/.test(textOf(contactStatsGrid(undefined))));
});

test('sumber kontak terbaca jelas', () => {
  assert.equal(contactSourceLabel('manual'), 'Contact Management');
  assert.equal(contactSourceLabel('blast'), 'Blast & Schedule');
  assert.equal(contactSourceLabel('whatsapp'), 'Pesan Masuk');
  assert.equal(contactSourceLabel(undefined), 'Pesan Masuk', 'baris lama tanpa source = pesan masuk');
});

test('kontak tanpa nama tampil No Name', () => {
  // list() mengisi display_name dengan nomor kalau kosong, plus
  // name_is_fallback. Kolom nama tidak boleh mengulang nomor.
  assert.equal(contactName({ display_name: '0812-1', name_is_fallback: true }), 'No Name');
  assert.equal(contactName({ display_name: 'Ana' }), 'Ana');
  assert.equal(contactName({}), 'No Name');
});

test('kategori sama dengan ContactRepo::CATEGORIES di PHP', () => {
  const repo = read('lib', 'repository.php');
  const m = repo.match(/CATEGORIES = \[([^\]]+)\]/);
  const php = m[1].match(/'([a-z]+)'/g).map((s) => s.slice(1, -1));
  assert.deepEqual(CONTACT_CATEGORIES.map((c) => c.value), php,
    'kalau beda, pilihan di modal ditolak server dengan "Kategori tidak dikenal"');
});

test('menu Contact Management, route, modal, dan API terpasang', () => {
  assert.ok(/href="#\/contacts" data-nav="\/contacts"/.test(HTML), 'menu sidebar');
  assert.ok(/js\/pages\/contacts\.js/.test(HTML), 'script dimuat');
  assert.ok(/Router\.register\('\/contacts',\s*PageContacts\)/.test(read('js', 'app.js')));
  for (const id of ['modalContact', 'cPhone', 'cName', 'cCategory', 'cBlacklist', 'cSave']) {
    assert.ok(HTML.includes('id="' + id + '"'), 'app.html harus punya #' + id);
  }
  const api = read('js', 'core', 'api.js');
  for (const fn of ['contactStats', 'createContact', 'deleteContact']) {
    assert.ok(new RegExp('^\\s*' + fn + '\\(', 'm').test(api), 'Api.' + fn + ' harus ada');
  }
  assert.ok(SRC.includes("'Buat Kontak'"));
  assert.ok(/personal: 1/.test(SRC), 'grup WhatsApp tidak ikut ditampilkan');
});

test('Blast & Schedule menyimpan nomor tujuan ke kontak', () => {
  const blast = read('routes', 'blast.php');
  assert.ok(/saveFromBlast\(\$filtered\['items'\], \$sender \?/.test(blast),
    'nomor tujuan tersimpan beserta device pengirimnya');
  assert.ok(/recordIncoming\(/.test(read('routes', 'gateway.php')),
    'pesan masuk disimpan lewat recordIncoming (chat langsung saja)');
  assert.ok(!/upsertFromMessage\(\[\s*'jid'\s*=> \$senderJid/.test(read('routes', 'gateway.php')),
    'pengirim di grup tidak boleh lagi disimpan sebagai kontak pribadi');
});

test('sumber menyebut device: pesan masuk "ke", blast "via"', () => {
  assert.equal(contactSourceNote({ source: 'whatsapp', device_name: 'Nabil' }), 'ke Nabil');
  assert.equal(contactSourceNote({ source: 'blast', device_name: 'Toko' }), 'via Toko');
  assert.equal(contactSourceNote({ source: 'manual', device_name: 'Toko' }), '',
    'kontak manual tidak terikat device');
  assert.equal(contactSourceNote({ source: 'whatsapp' }), '', 'device belum tercatat: kosong, bukan "ke undefined"');
});
