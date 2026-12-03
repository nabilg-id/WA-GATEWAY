/* =============================================================================
   Halaman: Contact Management

   Satu daftar nomor dari tiga sumber:
     manual   - ditambah dari halaman ini
     blast    - ikut tersimpan saat nomor dipakai di Blast & Schedule
     whatsapp - tersimpan otomatis dari pesan masuk

   Nomor boleh tanpa nama. Yang tanpa nama tampil "No Name" dan bisa
   dilengkapi di sini; blast tetap bisa mengirim ke nomor tanpa nama, dan
   {nama} di pesan diganti "Kak" oleh server.

   Grup WhatsApp tidak ditampilkan (personal: 1): grup tidak bisa dijadikan
   tujuan blast, jadi kehadirannya di daftar ini hanya mengaburkan hitungan.
   ========================================================================== */

/** Kategori per akun (dimuat dari server, kosongan untuk akun baru). */
let CONTACT_CATEGORIES = [];

const CONTACT_SOURCES = {
  manual: 'Contact Management',
  blast: 'Blast & Schedule',
  // Hanya orang yang chat langsung ke nomor device, bukan peserta grup.
  whatsapp: 'Pesan Masuk'
};

const PageContacts = {
  title: 'Contact Management',
  sub: 'Nomor tujuan blast, otomatis tersimpan dari Blast & Schedule',

  filter: { search: '', source: '', category: '' },
  paging: { limit: 20, offset: 0 },
  editingId: 0,

  async render() {
    setHeadActions(null);
    wireContactModal();

    const hasAnyDevice = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
    if (!hasAnyDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum Ada Device',
            'Contact Management membutuhkan device WhatsApp yang terhubung. Silakan buat device di menu Devices terlebih dahulu untuk mengelola kontak.',
            'device',
            {
              label: 'Ke Menu Devices',
              onclick: function () { window.location.hash = '/devices'; }
            },
            true
          )
        ])
      };
    }

    const [stats, data, cats] = await Promise.all([
      Api.contactStats(),
      Api.contacts(contactQuery()),
      Api.contactCategories().catch(function () { return []; })
    ]);
    if (Array.isArray(cats)) {
      CONTACT_CATEGORIES = cats.map(function (c) { return { value: c.value, label: c.label }; });
    }

    return {
      node: el('div', {}, [
        el('div', { id: 'contactStats' }, contactStatsGrid(stats)),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'Daftar Kontak' }),
            el('div', { class: 'card-tools' }, [
              el('button', {
                class: 'btn btn-sm', type: 'button',
                onclick: function () {
                  const d = $id('contactsFilterDrawer');
                  if (d) d.style.display = d.style.display === 'none' ? '' : 'none';
                }
              }, [icon('filter', 14), 'Filter']),
              el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { openKategoriModal(); } }, 'Kelola Kategori'),
              el('button', {
                class: 'btn btn-primary btn-sm', type: 'button', onclick: function () { openContactModal(); }
              }, [icon('plus', 14), 'Buat Kontak'])
            ])
          ]),
          el('div', { id: 'contactsFilterDrawer', class: 'dev-filter-bar', style: 'display:none;margin-bottom:12px;' }, [
            searchToggle({
              id: 'cSearch', placeholder: 'Cari nomor atau nama...', label: 'Cari kontak',
              value: PageContacts.filter.search,
              onSearch: function () {
                PageContacts.filter.search = val('cSearch');
                PageContacts.paging.offset = 0;
                PageContacts.load();
              }
            }),
            filterDatePicker('cFrom', 'Dari', 'Dibuat dari tanggal',
              function () { PageContacts.paging.offset = 0; PageContacts.load(); }),
            filterDatePicker('cTo', 'Sampai', 'Dibuat sampai tanggal',
              function () { PageContacts.paging.offset = 0; PageContacts.load(); }),
            contactFilterSelect('source', 'Semua sumber',
              Object.keys(CONTACT_SOURCES).map(function (k) {
                return { value: k, label: CONTACT_SOURCES[k] };
              })),
            contactFilterSelect('category', 'Semua kategori', CONTACT_CATEGORIES)
          ]),
          el('div', { id: 'contactList' }, contactTable(data.items || [])),
          el('div', { id: 'contactPager' }, contactPager(data.total || 0))
        ])
      ])
    };
  },

  load: function () {
    return Promise.all([
      Api.contactStats(),
      Api.contacts(contactQuery()),
      Api.contactCategories().catch(function () { return null; })
    ]).then(function (r) {
      if (Array.isArray(r[2])) {
        CONTACT_CATEGORIES = r[2].map(function (c) { return { value: c.value, label: c.label }; });
        refreshCategoryControls();
      }
      const stats = $id('contactStats');
      const list = $id('contactList');
      if (stats) renderInto(stats, contactStatsGrid(r[0]));
      if (list) renderInto(list, contactTable((r[1] && r[1].items) || []));
      const pg = $id('contactPager');
      if (pg) renderInto(pg, contactPager((r[1] && r[1].total) || 0));
    }).catch(function (err) {
      const list = $id('contactList');
      if (list) renderInto(list, errorState(err, PageContacts.load));
    });
  }
};

/** Pager kontak: pindah halaman lalu muat ulang dari server. */
function contactPager(total) {
  return pagerBar({
    total: total,
    limit: PageContacts.paging.limit,
    offset: PageContacts.paging.offset,
    onChange: function (p) {
      PageContacts.paging.limit = p.limit;
      PageContacts.paging.offset = p.offset;
      PageContacts.load();
    }
  });
}

function contactQuery() {
  const f = PageContacts.filter;
  return Object.assign({
    personal: 1,
    limit: PageContacts.paging.limit,
    offset: PageContacts.paging.offset,
    search: f.search || undefined,
    source: f.source || undefined,
    category: f.category || undefined
  }, readDateFilter('cFrom', 'cTo'));
}

function contactFilterSelect(key, allLabel, options) {
  return el('select', {
    'aria-label': allLabel, style: 'width:auto',
    onchange: function () {
      PageContacts.filter[key] = this.value;
      PageContacts.paging.offset = 0;
      PageContacts.load();
    }
  }, [el('option', { value: '', text: allLabel })].concat(options.map(function (o) {
    return el('option', { value: o.value, text: o.label, selected: PageContacts.filter[key] === o.value });
  })));
}

/* --------------------------------------------------------------- kartu -- */

function contactStatsGrid(q) {
  const s = q || {};
  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Nomor Tanpa Nama', s.no_name || 0, 'perlu dilengkapi', 'contact',
             (s.no_name || 0) > 0 ? 'warn' : ''),
    statCard('Nomor Dengan Nama', s.with_name || 0, 'siap dipakai {nama}', 'contact', 'accent'),
    statCard('Total Nomor', s.total || 0, '', 'contact', '')
  ]);
}

/* -------------------------------------------------------------- daftar -- */

function contactSourceLabel(source) {
  return CONTACT_SOURCES[source] || CONTACT_SOURCES.whatsapp;
}

/**
 * Device yang terkait: pesan masuk = device yang dichat LANGSUNG, blast =
 * device yang dipilih di Blast & Schedule. Kontak manual tidak terikat device.
 */
function contactSourceNote(c) {
  const name = c && c.device_name;
  if (!name) return '';
  if (c.source === 'whatsapp') return 'ke ' + name;
  if (c.source === 'blast') return 'via ' + name;
  return '';
}

/** list() mengisi display_name dengan nomor kalau kosong; jangan diulang. */
function contactName(c) {
  if (!c || !c.display_name || c.name_is_fallback) return 'No Name';
  return c.display_name;
}

function contactCategoryLabel(value) {
  const found = CONTACT_CATEGORIES.filter(function (c) { return c.value === value; })[0];
  return found ? found.label : '';
}

function contactTable(items) {
  if (!items.length) {
    if (PageContacts.filter.search || PageContacts.filter.source || PageContacts.filter.category) {
      return emptyState('Belum ada kontak', 'Tidak ada kontak yang cocok dengan filter.', 'contact');
    }
    return emptyState(
      'Belum ada kontak',
      'Kumpulkan dan kelola kontak penerima, termasuk daftar blokir.',
      'contact',
      { label: 'Tambah Kontak', onclick: function () { openContactModal(); } }
    );
  }
  return el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
    el('thead', {}, el('tr', {}, [
      el('th', { text: 'Nomor' }),
      el('th', { text: 'Nama' }),
      el('th', { text: 'Sumber' }),
      el('th', { text: 'Dibuat oleh' }),
      el('th', { text: 'Kategori' }),
      el('th', { class: 'actions', text: 'Aksi' })
    ])),
    el('tbody', {}, items.map(contactRow))
  ]));
}

function contactRow(c) {
  const name = contactName(c);
  return el('tr', {}, [
    el('td', { class: 'nowrap', 'data-label': 'Nomor' }, [
      el('span', { class: 'mono', text: c.pretty_phone || c.phone_number || '-' }),
      Number(c.is_blacklisted) === 1
        ? el('div', {}, el('span', { class: 'badge badge-danger', text: 'blacklist' }))
        : null
    ]),
    el('td', { 'data-label': 'Nama' }, name === 'No Name'
      ? el('span', { class: 'cell-sub', text: 'No Name' })
      : el('span', { text: name })),
    el('td', { 'data-label': 'Dibuat oleh', text: c.dibuat_oleh || '-' }),
    el('td', { 'data-label': 'Sumber' }, [
      el('span', { class: 'badge badge-info', text: contactSourceLabel(c.source) }),
      contactSourceNote(c) ? el('div', { class: 'cell-sub', text: contactSourceNote(c) }) : null
    ]),
    el('td', { 'data-label': 'Kategori' }, c.category
      ? el('span', { class: 'badge badge-muted', text: contactCategoryLabel(c.category) })
      : el('span', { class: 'cell-sub', text: '-' })),
    el('td', { class: 'actions', 'data-label': 'Aksi' }, [
      el('button', { class: 'btn btn-sm', type: 'button',
        onclick: function () { openContactModal(c); } }, 'Edit'),
      el('button', { class: 'btn btn-sm btn-danger', type: 'button',
        onclick: function () { deleteContact(c); } }, 'Hapus')
    ])
  ]);
}

/* --------------------------------------------------------------- modal -- */

function wireContactModal() {
  const save = $id('cSave');
  if (save) save.onclick = saveContact;
  const pick = $id('cCategoryPick');
  if (pick) pick.onclick = function () { openKategoriModal({ pick: true }); };
  const kAdd = $id('kategoriAdd');
  if (kAdd) kAdd.onclick = openKategoriBaru;
  const kSimpan = $id('kbSimpan');
  if (kSimpan) kSimpan.onclick = simpanKategoriBaru;
  const kNama = $id('kbNama');
  if (kNama) kNama.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); simpanKategoriBaru(); } };
  refreshCategoryField();
}

/** Label tombol pemilih kategori di modal kontak, dari nilai yang tersimpan di input tersembunyi. */
function refreshCategoryField() {
  const btn = $id('cCategoryPick');
  if (!btn) return;
  const v = val('cCategory');
  btn.textContent = v ? (contactCategoryLabel(v) || v) : 'Tanpa kategori';
}

/** Ganti dropdown filter kategori dan dropdown modal setelah daftar berubah. */
function refreshCategoryControls() {
  const lama = document.querySelector('select[aria-label="Semua kategori"]');
  if (lama) {
    const baru = contactFilterSelect('category', 'Semua kategori', CONTACT_CATEGORIES);
    baru.value = PageContacts.filter.category || '';
    lama.parentNode.replaceChild(baru, lama);
  }
  refreshCategoryField();
}

/** Modal kecil untuk nama kategori baru. Dibuka dari Kelola Kategori dan modal kontak. */
function openKategoriBaru() {
  const nama = $id('kbNama');
  if (nama) nama.value = '';
  kategoriBaruError('');
  Modal.open('modalKategoriBaru');
}

function kategoriBaruError(pesan) {
  const box = $id('kbError');
  if (!box) return;
  box.textContent = pesan || '';
  box.hidden = !pesan;
}

function simpanKategoriBaru() {
  const nama = $id('kbNama');
  const nilai = nama ? nama.value.trim() : '';
  if (!nilai) { kategoriBaruError('Nama kategori wajib diisi.'); return; }
  Api.createContactCategory(nilai).then(function (r) {
    const baru = (r && r.value) || '';
    Modal.close('modalKategoriBaru');
    Toast.ok('Kategori ditambahkan.');
    return loadKategoriList().then(function () {
      const modalKontak = $id('modalContact');
      if (baru && modalKontak && modalKontak.classList.contains('open')) {
        const field = $id('cCategory');
        if (field) field.value = baru;
        refreshCategoryField();
      }
    });
  }).catch(function (err) {
    if (err && err.status === 409) { kategoriBaruError('Kategori ini sudah ada.'); return; }
    kategoriBaruError((err && err.message) || 'Gagal menyimpan kategori.');
  });
}

function openContactModal(c) {
  const phone = $id('cPhone');
  PageContacts.editingId = c ? Number(c.id) : 0;
  // Nomor kontak lama tidak diubah dari sini: jid dibentuk dari nomor, dan
  // mengganti nomor tanpa mengganti jid membuat barisnya tidak cocok lagi.
  phone.value = c ? (c.pretty_phone || c.phone_number || '') : '';
  phone.disabled = !!c;
  $id('cName').value = c && contactName(c) !== 'No Name' ? c.display_name : '';
  $id('cCategory').value = (c && c.category) || '';
  refreshCategoryField();
  $id('cBlacklist').checked = !!(c && Number(c.is_blacklisted) === 1);
  $id('cModalTitle').textContent = c ? 'Ubah Kontak' : 'Buat Kontak';
  Modal.open('modalContact');
}

function saveContact() {
  const name = val('cName').trim();
  const category = val('cCategory');
  const blacklist = $id('cBlacklist').checked;
  const btn = $id('cSave');
  const editing = PageContacts.editingId;

  let req;
  if (editing) {
    req = Api.updateContact(editing, {
      display_name: name, category: category, is_blacklisted: blacklist
    });
  } else {
    const phone = val('cPhone').trim();
    if (!phone) { Toast.warn('Isi nomor dulu.'); $id('cPhone').focus(); return; }
    req = Api.createContact({
      phone_number: phone, display_name: name, category: category, is_blacklisted: blacklist
    });
  }

  btn.disabled = true;
  req.then(function () {
    Toast.ok(editing ? 'Kontak diperbarui.' : 'Kontak disimpan.');
    PageContacts.editingId = 0;
    Modal.close('modalContact');
    PageContacts.load();
  }).catch(Toast.apiError).then(function () {
    btn.disabled = false;
  });
}

function deleteContact(c) {
  confirmDialog({
    title: 'Hapus kontak ini?',
    body: el('p', { text: 'Nomor ' + (c.pretty_phone || c.phone_number)
      + ' dihapus dari daftar kontak. Pesan yang sudah terkirim tidak terpengaruh, '
      + 'dan nomornya bisa tersimpan lagi kalau dipakai di Blast & Schedule.' }),
    okText: 'Hapus Kontak',
    danger: true
  }).then(function (yes) {
    if (!yes) return;
    Api.deleteContact(c.id).then(function (r) {
      Toast.ok((r && r.message) || 'Kontak dihapus.');
      PageContacts.load();
    }).catch(Toast.apiError);
  });
}

/* ------------------------------------------------------- kelola kategori -- */

/** Modal daftar kategori: nama, jumlah kontak, Detail, dan Hapus. */
let KATEGORI_MODE = 'kelola';

/** Buka daftar kategori. opts.pick = true dari modal kontak: baris bisa dipilih. */
function openKategoriModal(opts) {
  KATEGORI_MODE = opts && opts.pick ? 'pick' : 'kelola';
  Modal.open('modalKategori');
  loadKategoriList();
}

/** Isi kategori kontak yang sedang diubah, lalu tutup daftar. */
function pilihKategori(value) {
  const field = $id('cCategory');
  if (field) field.value = value || '';
  refreshCategoryField();
  Modal.close('modalKategori');
}

function loadKategoriList() {
  const body = $id('kategoriBody');
  if (!body) return Promise.resolve();
  return Api.contactCategories().then(function (list) {
    const daftar = Array.isArray(list) ? list : [];
    CONTACT_CATEGORIES = daftar.map(function (c) { return { value: c.value, label: c.label }; });
    refreshCategoryControls();
    renderInto(body, el('div', {}, [
      KATEGORI_MODE === 'pick'
        ? el('div', { style: 'margin-bottom:10px' }, el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { pilihKategori(''); } }, 'Tanpa kategori'))
        : null,
      kategoriTable(daftar)
    ]));
  }).catch(function (err) {
    renderInto(body, errorState(err, loadKategoriList));
  });
}

function kategoriTable(list) {
  if (!list.length) {
    return emptyState('Belum ada kategori', 'Tambahkan lewat tombol + Kategori baru.', 'contact');
  }
  return el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
    el('thead', {}, el('tr', {}, [
      el('th', { text: 'Nama' }),
      el('th', { text: 'Jumlah kontak' }),
      el('th', { class: 'actions', text: 'Aksi' })
    ])),
    el('tbody', {}, list.map(function (k) {
      return el('tr', {}, [
        el('td', { 'data-label': 'Nama' }, [
          el('div', { text: String(k.label || k.value || '') }),
          el('div', { class: 'cell-sub mono', text: String(k.value || '') })
        ]),
        el('td', { 'data-label': 'Jumlah kontak', text: fmtNum(k.usage || 0) }),
        el('td', { class: 'actions', 'data-label': 'Aksi' }, [
          KATEGORI_MODE === 'pick'
            ? el('button', { class: 'btn btn-sm btn-primary', type: 'button', onclick: function () { pilihKategori(k.value); } }, 'Pilih')
            : null,
          el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { openKategoriDetail(k); } }, 'Detail'),
          el('button', {
            class: 'btn btn-sm btn-danger', type: 'button', disabled: !!k.is_default,
            title: k.is_default ? 'Kategori bawaan tidak bisa dihapus' : '',
            onclick: function () { hapusKategori(k); }
          }, 'Hapus')
        ])
      ]);
    }))
  ]));
}

function openKategoriDetail(k) {
  const body = $id('kategoriDetailBody');
  if (!body) return;
  const baris = function (a, b) {
    return el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: a }),
      el('span', { class: 'v', text: String(b) })
    ]);
  };
  renderInto(body, el('div', {}, [
    baris('Nama', k.label || '-'),
    baris('Nilai', k.value || '-'),
    baris('Jenis', k.is_default ? 'Bawaan' : 'Buatan operator'),
    baris('Jumlah kontak', fmtNum(k.usage || 0)),
    baris('Dibuat', k.created_at ? fmtDateTime(k.created_at) : '-')
  ]));
  Modal.open('modalKategoriDetail');
}

/** Hapus kategori. Server menolak kalau masih dipakai kontak atau kategori bawaan. */
function hapusKategori(k) {
  if (!window.confirm('Hapus kategori "' + (k.label || k.value) + '"?')) return;
  Api.del('/contacts/categories/' + encodeURIComponent(k.value)).then(function () {
    Toast.ok('Kategori dihapus.');
    return loadKategoriList();
  }).catch(function (err) {
    Toast.apiError(err);
  });
}
