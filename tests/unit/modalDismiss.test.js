'use strict';

/**
 * Test penutup modal: tombol X dan klik di luar modal.
 *
 * Dua jebakan yang dijaga di sini:
 *   1. Klik di DALAM modal tidak boleh menutupnya. Kalau penutup dipasang
 *      tanpa memeriksa e.target, modal tertutup begitu user menekan tombol
 *      apa pun di dalamnya - termasuk saat memilih device di dropdown.
 *   2. Tombol X tidak boleh dipasang dua kali. Modal dinamis (buildModal)
 *      sudah punya X sendiri; kalau pemasang ini tidak memeriksa, muncul
 *      dua X bertumpuk di judul.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const PHP = path.join(__dirname, '..', '..', 'php');
const read = (...p) => fs.readFileSync(path.join(PHP, ...p), 'utf8');

/** DOM tiruan secukupnya untuk wireModalDismiss(). */
function fakeNode(cls) {
  const node = {
    className: cls || '',
    children: [],
    listeners: {},
    classList: {
      contains: (c) => node.className.split(' ').includes(c),
      add: (c) => { node.className += ' ' + c; },
      remove: (c) => {
        node.className = node.className.split(' ').filter((x) => x !== c).join(' ');
      },
    },
    appendChild: (c) => { node.children.push(c); return c; },
    addEventListener: (ev, fn) => { (node.listeners[ev] = node.listeners[ev] || []).push(fn); },
    querySelector: (sel) => {
      const want = sel.replace(/^\./, '').split(',')[0].trim().replace(/^\./, '');
      const hit = (n) => n.className.split(' ').includes(want)
        ? n : n.children.map(hit).find(Boolean);
      return node.children.map(hit).find(Boolean) || null;
    },
    fire: (ev, e) => (node.listeners[ev] || []).forEach((fn) => fn(e)),
  };
  return node;
}

function load() {
  const src = [read('js', 'core', 'helpers.js'), read('js', 'core', 'ui.js')].join('\n;\n');
  const stubEl = (tag, attrs, kids) => {
    const n = fakeNode((attrs || {}).class || '');
    n.tag = tag;
    n.attrs = attrs || {};
    (Array.isArray(kids) ? kids : kids ? [kids] : []).forEach((k) => {
      if (k) n.children.push(k);
    });
    return n;
  };
  return new Function('__el', 'var document = { body: { style: {} } };\n' + src
    + '\nel = __el; icon = function () { return null; };'
    + '\nreturn { wireModalDismiss };')(stubEl);
}

const { wireModalDismiss } = load();

/** Overlay > modal > modal-head, seperti struktur di app.html. */
function makeOverlay() {
  const overlay = fakeNode('modal-overlay open');
  const modal = fakeNode('modal');
  const head = fakeNode('modal-head');
  modal.appendChild(head);
  overlay.appendChild(modal);
  return { overlay, modal, head };
}

test('tombol X ditambahkan ke modal-head dan menutup modal', () => {
  const { overlay, head } = makeOverlay();
  wireModalDismiss(overlay);

  assert.equal(head.children.length, 1, 'harus ada satu tombol tutup');
  const btn = head.children[0];
  assert.equal(btn.attrs['aria-label'], 'Tutup', 'tombol X harus punya label untuk screen reader');

  btn.attrs.onclick();
  assert.ok(!overlay.classList.contains('open'), 'klik X harus menutup modal');
});

test('klik di luar modal menutup, klik di dalam tidak', () => {
  const { overlay, modal } = makeOverlay();
  wireModalDismiss(overlay);

  overlay.fire('click', { target: modal });
  assert.ok(overlay.classList.contains('open'), 'klik di dalam modal tidak boleh menutup');

  overlay.fire('click', { target: overlay });
  assert.ok(!overlay.classList.contains('open'), 'klik di area blur harus menutup');
});

test('modal yang sudah punya tombol tutup tidak ditambahi lagi', () => {
  const { overlay, head } = makeOverlay();
  head.appendChild(fakeNode('btn btn-ghost btn-icon modal-x'));
  wireModalDismiss(overlay);
  assert.equal(head.children.length, 1, 'tidak boleh ada dua tombol X');
});

test('semua modal statis di app.html dipasangi penutup saat start', () => {
  const app = read('js', 'app.js');
  assert.ok(/wireModalDismiss/.test(app), 'app.js harus memanggil wireModalDismiss');
  assert.ok(/\$all\('\.modal-overlay'\)/.test(app),
    'pemasangan harus menyapu semua .modal-overlay, bukan per id - '
    + 'modal baru di app.html otomatis ikut dapat tombol X');
});
