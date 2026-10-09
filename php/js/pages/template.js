/* =============================================================================
   Halaman: Template Pesan

   Potongan teks yang disimpan lalu dipakai ulang di WA Sender dan WA
   Schedule. Placeholder ditulis {nama}, {promo}, {tanggal}, dst.

   Dua hal yang dijaga di halaman ini:
   1. Pratinjau memakai endpoint yang sama dengan penyimpanan, jadi hasil
      di layar ini PERSIS apa yang akan terkirim. Kalau pratinjau dibuat
      terpisah dari logika server, keduanya akan menyimpang.
   2. Placeholder yang tidak diisi dibuang di server, jadi pratinjau ikut
      menampilkannya sebagai kosong - bukan "{nama}".
   ========================================================================== */

/**
 * Placeholder yang ditawarkan lewat chip.
 *
 * Daftar ini SAMA PERSIS dengan Template::PLACEHOLDERS di PHP. Kalau berbeda,
 * chip menawarkan nama yang server tidak kenal, dan user akan melihat
 * "placeholder tidak dikenal" padahal dia cuma klik chip yang ada.
 */
const TemplateHints = [
  'nama', 'produk', 'kode', 'promo', 'harga',
  'diskon', 'tanggal', 'jam', 'link', 'nomor',
];

const PageTemplate = {
  title: 'Template Pesan',
  sub: 'Simpan sekali, pakai berulang di WA Sender dan Jadwal',

  filter: { q: '' },
  editingId: 0,

  async render() {
    const data = await Api.templates({ q: PageTemplate.filter.q });

    return {
      node: el('div', {}, [
        editorCard(),
        listCard(data.items || [], data.total || 0)
      ]),
      mount: function () {
        // Nilai contoh dibangun ulang setelah render supaya placeholder yang
        // baru diketik langsung punya input.
        buildValueInputs();
      },
    };
  },

  /** Muat ulang daftar tanpa kehilangan isi editor. */
  load: function () {
    Api.templates({ q: PageTemplate.filter.q }).then(function (data) {
      const card = document.querySelector('.card:last-of-type');
      if (!card) { return; }
      const fresh = listCard(data.items || [], data.total || 0);
      card.replaceWith(fresh);
    }).catch(function (err) { Toast.apiError(err); });
  },
};

/* ------------------------------------------------------------- editor ---- */

function editorCard() {
  const editing = PageTemplate.editingId ? Api.template(PageTemplate.editingId) : Promise.resolve(null);

  return el('div', { class: 'card', style: 'margin-bottom:18px' }, [
el('div', { class: 'card-head' }, [
        icon('empty', 15),
        el('h3', { id: 'tplEditorTitle', text: 'Template Baru', style: 'margin-left:8px' })
      ]),
    el('div', {}, [
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Nama Template *' }),
        el('input', { type: 'text', id: 'tplName', maxlength: '64',
          placeholder: 'Promo Ramadan' }),
        el('div', { class: 'help', text: 'Harus unik. Dipakai untuk mengenali template di daftar.' })
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Isi Pesan *' }),
        el('textarea', {
          id: 'tplBody', style: 'min-height:150px',
          placeholder: 'Halo {nama}, ada promo di {produk}! Kode: {kode}',
          // Input nilai contoh dibangun ulang tiap kali placeholder berubah.
          // Kalau hanya saat render, placeholder yang diketik setelahnya
          // tidak akan punya input pratinjau.
          oninput: debounce(buildValueInputs, 400)
        }),
        el('div', { class: 'help', text:
          'Placeholder: ' + placeholderHint() + '. Yang tidak diisi akan dihapus '
          + 'saat pesan dikirim - bukan dikirim apa adanya sebagai "{nama}".' })
      ]),
      el('div', { class: 'chips', id: 'tplPlaceholders' }, placeholderChips()),
      el('div', { class: 'form-row', id: 'tplValuesRow', style: 'margin-top:12px' },
        placeholderValueInputs()),
      el('div', { class: 'chips' }, [
        el('button', {
          class: 'btn', type: 'button', onclick: doPreview
        }, [icon('search', 14), 'Pratinjau']),
        el('button', {
          class: 'btn btn-primary', type: 'button', onclick: doSave, id: 'tplSaveBtn'
        }, [icon('check', 14), 'Simpan Template']),
        el('button', {
          class: 'btn', type: 'button', onclick: resetEditor, id: 'tplResetBtn'
        }, 'Bersihkan')
      ]),
      el('div', { id: 'tplPreview', style: 'margin-top:14px' })
    ])
  ]);
}

function placeholderHint() {
  return (typeof TemplateHints !== 'undefined' && TemplateHints.length
    ? TemplateHints
    : ['nama', 'produk', 'kode', 'promo', 'harga', 'diskon', 'tanggal', 'jam', 'link', 'nomor']
  ).map(function (p) { return '{' + p + '}'; }).join(' ');
}

/** Chip yang menyisipkan placeholder ke kursor di textarea. */
function placeholderChips() {
  const list = typeof TemplateHints !== 'undefined' && TemplateHints.length
    ? TemplateHints
    : ['nama', 'produk', 'kode', 'promo', 'harga', 'diskon', 'tanggal', 'jam', 'link', 'nomor'];

  return list.map(function (name) {
    return el('button', {
      class: 'btn btn-sm', type: 'button',
      title: 'Sisipkan {' + name + '}',
      onclick: function () { insertAtCursor($id('tplBody'), '{' + name + '}'); }
    }, ['{' + name + '}']);
  });
}

/** Input nilai contoh per placeholder yang dipakai di template. */
function placeholderValueInputs() {
  const wrap = el('div', { class: 'form-grid', id: 'tplValues' }, [
    el('div', { class: 'help', text:
      'Isi nilai contoh untuk melihat hasil pratinjau. Ini HANYA untuk '
      + 'pratinjau - tidak ikut tersimpan.' })
  ]);

  // Placeholder di dalam template baru diketahui setelah diketik, jadi
  // pembaruan input dibuat lazy: cukup pesan "belum ada".
  return wrap;
}

/* ---------------------------------------------------------------- list --- */

function listCard(items, total) {
  const search = el('input', {
    type: 'search', id: 'tplSearch', placeholder: 'Cari nama atau isi template...',
    value: PageTemplate.filter.q,
    oninput: debounce(function () {
      PageTemplate.filter.q = val('tplSearch');
      PageTemplate.load();
    }, 350),
  });

  return el('div', { class: 'card' }, [
    el('div', { class: 'card-head' }, [
      icon('contact', 15),
      el('h3', { text: 'Daftar Template', style: 'margin-left:8px' }),
      el('div', { class: 'spacer' }),
      el('span', { class: 'badge badge-muted', text: total + ' template' }),
      el('div', { style: 'min-width:220px;margin-left:8px' }, [search])
    ]),
    items.length
      ? el('div', { class: 'table-wrap' }, [templateTable(items)])
      : emptyState(
          'Belum ada template',
          PageTemplate.filter.q
            ? 'Tidak ada template yang cocok dengan pencarian.'
            : 'Buat template di atas supaya tidak mengetik pesan yang sama berulang.',
          'empty'
        )
  ]);
}

function templateTable(items) {
  return el('table', {}, [
    el('thead', {}, [
      el('tr', {}, [
        el('th', { text: 'Nama' }),
        el('th', { text: 'Placeholder' }),
        el('th', { text: 'Pratinjau' }),
        el('th', { text: 'Dipakai' }),
        el('th', { text: 'Status' }),
        el('th', { text: '' }),
      ])
    ]),
    el('tbody', {}, items.map(function (t) {
      return el('tr', {}, [
        el('td', {}, [
          el('div', { class: 'cell-strong', text: t.name }),
          t.unknown && t.unknown.length
            ? el('div', { class: 'cell-sub', style: 'color:var(--warn)' },
                ['placeholder tak dikenal: ' + t.unknown.join(', ')])
            : null
        ]),
        el('td', {}, [
          t.placeholders && t.placeholders.length
            ? el('div', { class: 'chips' }, t.placeholders.map(function (p) {
                return el('span', { class: 'badge badge-info', text: '{' + p + '}' });
              }))
            : el('span', { class: 'cell-sub', text: '-' })
        ]),
        el('td', {}, [
          el('div', { class: 'cell-sub', text: truncate(t.preview ? t.preview.rendered : '', 90) })
        ]),
        el('td', { text: fmtNum(t.usage_count || 0) }),
        el('td', {}, [t.is_active
          ? el('span', { class: 'badge badge-ok' }, ['aktif'])
          : el('span', { class: 'badge badge-muted' }, ['nonaktif'])
        ]),
        el('td', { class: 'cell-actions' }, [
          el('button', {
            class: 'btn btn-sm', type: 'button', title: 'Muat ke editor',
            onclick: function () { editTemplate(t.id); }
          }, [icon('edit', 13)]),
          el('button', {
            class: 'btn btn-sm', type: 'button',
            title: t.is_active ? 'Nonaktifkan' : 'Aktifkan',
            onclick: function () { toggleTemplate(t); }
          }, [icon(t.is_active ? 'x' : 'search', 13)]),
          el('button', {
            class: 'btn btn-sm btn-danger', type: 'button', title: 'Hapus',
            onclick: function () { deleteTemplate(t); }
          }, [icon('trash', 13)]),
        ])
      ]);
    }))
  ]);
}

/* ------------------------------------------------------------- actions --- */

/**
 * Sisipkan teks di posisi kursor.
 *
 * Kalau textarea tidak difokus, teks ditambahkan di akhir - bukan di awal.
 * Menempelkan di awal tanpa kursor membuat placeholder masuk ke tempat yang
 * tidak dikehendaki, lalu user harus memindahkannya sendiri.
 */
function insertAtCursor(area, text) {
  if (!area) { return; }
  const start = area.selectionStart || 0;
  const end = area.selectionEnd || 0;
  const v = area.value || '';
  area.value = v.slice(0, start) + text + v.slice(end);
  const pos = start + text.length;
  area.focus();
  try { area.setSelectionRange(pos, pos); } catch (e) { /* bukan semua browser */ }
}

/** Kumpulkan nilai placeholder dari input pratinjau. */
function collectValues() {
  const wrap = $id('tplValues');
  const out = {};
  if (!wrap) { return out; }
  $all('[data-ph]', wrap).forEach(function (inp) {
    out[inp.getAttribute('data-ph')] = inp.value;
  });
  return out;
}

/** Bangun input nilai untuk setiap placeholder yang ada di template. */
function buildValueInputs() {
  const wrap = $id('tplValues');
  if (!wrap) { return; }
  clear(wrap);

  const body = val('tplBody') || '';
  const names = (String(body).match(/\{\s*([A-Za-z0-9_]+)\s*\}/g) || [])
    .map(function (m) { return m.replace(/[{}\s]/g, '').toLowerCase(); })
    .filter(function (v, i, a) { return a.indexOf(v) === i; });

  wrap.appendChild(el('div', { class: 'help', style: 'grid-column:1/-1' },
    names.length
      ? ['Nilai contoh untuk pratinjau (tidak ikut tersimpan):']
      : ['Template ini belum punya placeholder. Pratinjau akan menampilkan '
         + 'teks apa adanya.']));

  names.forEach(function (n) {
    wrap.appendChild(el('div', { class: 'form-row' }, [
      el('label', { text: '{' + n + '}' }),
      el('input', { type: 'text', 'data-ph': n, placeholder: 'nilai contoh' })
    ]));
  });
}

function doPreview() {
  const body = val('tplBody');
  if (!body) {
    Toast.show('Isi template dulu.', 'warn');
    return;
  }

  renderInto($id('tplPreview'), loadingState('Menyusun pratinjau...'));
  Api.previewTemplate({ body: body, values: collectValues() })
    .then(function (r) {
      renderInto($id('tplPreview'), previewPanel(r));
    })
    .catch(function (err) {
      renderInto($id('tplPreview'),
        el('div', { class: 'alert alert-danger', text: Toast.apiError(err) }));
    });
}

function previewPanel(r) {
  const kids = [];

  kids.push(el('div', { class: 'card-head' }, [
    icon('search', 15),
    el('h3', { text: 'Pratinjau', style: 'margin-left:8px' })
  ]));

  kids.push(el('div', {
    class: 'alert alert-info',
    style: 'white-space:pre-wrap;word-break:break-word'
  }, [r.rendered || '(kosong)']));

  if (r.unknown && r.unknown.length) {
    kids.push(el('div', { class: 'alert alert-warn' }, [
      'Placeholder tidak dikenal: ' + r.unknown.join(', ')
      + '. Ketik ulang, atau biarkan - yang tidak diisi akan dihapus saat kirim.'
    ]));
  }

  return el('div', { class: 'card' }, kids);
}

function doSave() {
  const name = val('tplName');
  const body = val('tplBody');

  if (!name) { Toast.show('Nama template wajib diisi.', 'warn'); return; }
  if (!body) { Toast.show('Isi template wajib diisi.', 'warn'); return; }

  const req = PageTemplate.editingId
    ? Api.updateTemplate(PageTemplate.editingId, { name: name, body: body })
    : Api.createTemplate({ name: name, body: body });

  req.then(function (t) {
    Toast.ok(PageTemplate.editingId ? 'Template diperbarui.' : 'Template disimpan.');
    if (t && t.unknown && t.unknown.length) {
      Toast.show('Placeholder tidak dikenal: ' + t.unknown.join(', '), 'warn', 6000);
    }
    PageTemplate.editingId = 0;
    PageTemplate.load();
  }).catch(Toast.apiError);
}

function resetEditor() {
  PageTemplate.editingId = 0;
  const n = $id('tplName'); if (n) { n.value = ''; }
  const b = $id('tplBody'); if (b) { b.value = ''; }
  const t = $id('tplEditorTitle'); if (t) { t.textContent = 'Template Baru'; }
  const r = $id('tplResetBtn'); if (r) { r.style.display = 'none'; }
  clear($id('tplPreview'));   // kosongkan pratinjau
  buildValueInputs();
}

function editTemplate(id) {
  Api.template(id).then(function (t) {
    PageTemplate.editingId = t.id;
    $id('tplName').value = t.name;
    $id('tplBody').value = t.body;
    $id('tplEditorTitle').textContent = 'Ubah: ' + t.name;
    $id('tplResetBtn').style.display = '';
    buildValueInputs();
    clear($id('tplPreview'));   // kosongkan pratinjau lama
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }).catch(Toast.apiError);
}

function toggleTemplate(t) {
  Api.updateTemplate(t.id, { is_active: !t.is_active })
    .then(function () {
      Toast.ok(t.is_active ? 'Template dinonaktifkan.' : 'Template diaktifkan.');
      PageTemplate.load();
    })
    .catch(Toast.apiError);
}

function deleteTemplate(t) {
  confirmDialog({
    title: 'Hapus template "' + t.name + '"?',
    body: el('p', { text:
      'Template yang dihapus tidak bisa dikembalikan. '
      + 'Pesan yang sudah terkirim tidak terpengaruh.' }),
    okText: 'Hapus Template',
    danger: true
  }).then(function (yes) {
    if (!yes) { return; }
    Api.deleteTemplate(t.id).then(function (r) {
      Toast.ok(r.message || 'Template dihapus.');
      if (PageTemplate.editingId === t.id) { resetEditor(); }
      PageTemplate.load();
    }).catch(Toast.apiError);
  });
}