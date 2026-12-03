/* =============================================================================
   Halaman: Template Pesan

   Potongan teks yang disimpan lalu dipakai ulang di Blast & Schedule.
   Pola halaman sama dengan Devices: satu kartu Total Template, tombol Buat,
   lalu daftar. Form buat/ubah ada di modal #modalTemplate.

   Pratinjau memakai endpoint server (/templates/preview), jadi hasilnya
   PERSIS apa yang akan terkirim. Nilai contoh {nama}/{nomor} diisi tetap,
   supaya pratinjau tidak tampil "Halo , ..." karena placeholder kosong.
   ========================================================================== */

/** Query daftar template: pencarian, rentang tanggal, dan halaman. */
function templateQuery() {
  return Object.assign({
    q: PageTemplate.filter.q,
    limit: PageTemplate.paging.limit,
    offset: PageTemplate.paging.offset
  }, readDateFilter('tplFrom', 'tplTo'));
}

/** Pager template: pindah halaman lalu muat ulang dari server. */
function templatePager(total) {
  return pagerBar({
    total: total,
    limit: PageTemplate.paging.limit,
    offset: PageTemplate.paging.offset,
    onChange: function (p) {
      PageTemplate.paging.limit = p.limit;
      PageTemplate.paging.offset = p.offset;
      PageTemplate.load();
    }
  });
}

const PageTemplate = {
  title: 'Template Pesan',
  sub: 'Simpan sekali, pakai berulang di Blast & Schedule',

  filter: { q: '' },
  paging: { limit: 20, offset: 0 },
  editingId: 0,

  async render() {
    setHeadActions(null);
    wireTemplateModal();

    const hasAnyDevice = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
    if (!hasAnyDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum Ada Device',
            'Template Pesan membutuhkan device WhatsApp yang terhubung. Silakan buat device di menu Devices terlebih dahulu.',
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

    const data = await Api.templates(templateQuery());
    const total = await templateTotal(data);

    return {
      node: el('div', {}, [
        el('div', { id: 'tplStats' }, templateStatsGrid(total)),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'List Template Pesan' }),
            el('div', { class: 'card-tools' }, [
              el('button', {
                class: 'btn btn-sm', type: 'button',
                onclick: function () {
                  const d = $id('templateFilterDrawer');
                  if (d) d.style.display = d.style.display === 'none' ? '' : 'none';
                }
              }, [icon('filter', 14), 'Filter']),
              el('button', { class: 'btn btn-primary btn-sm', type: 'button',
                onclick: function () { openTemplateModal(); } }, [icon('plus', 14), 'Buat Template Pesan'])
            ])
          ]),
          el('div', { id: 'templateFilterDrawer', class: 'dev-filter-bar', style: 'display:none;margin-bottom:12px;' }, [
            searchToggle({
              id: 'tplSearch', placeholder: 'Cari nama atau isi...', label: 'Cari template',
              value: PageTemplate.filter.q,
              onSearch: function () {
                PageTemplate.filter.q = val('tplSearch');
                PageTemplate.paging.offset = 0;
                PageTemplate.load();
              }
            }),
            filterDatePicker('tplFrom', 'Dari', 'Dibuat dari tanggal',
              function () { PageTemplate.paging.offset = 0; PageTemplate.load(); }),
            filterDatePicker('tplTo', 'Sampai', 'Dibuat sampai tanggal',
              function () { PageTemplate.paging.offset = 0; PageTemplate.load(); })
          ]),
          el('div', { id: 'tplList' }, templateTable(data.items || [])),
          el('div', { id: 'tplPager' }, templatePager(data.total || 0))
        ])
      ])
    };
  },

  /** Muat ulang kartu + daftar tanpa merender ulang kotak cari (fokus tidak hilang). */
  load: function () {
    return Api.templates(templateQuery()).then(function (data) {
      const list = $id('tplList');
      if (list) renderInto(list, templateTable(data.items || []));
      const pg = $id('tplPager');
      if (pg) renderInto(pg, templatePager(data.total || 0));
      return templateTotal(data);
    }).then(function (total) {
      const stats = $id('tplStats');
      if (stats) renderInto(stats, templateStatsGrid(total));
    }).catch(Toast.apiError);
  }
};

/**
 * Total SEMUA template. `total` dari /templates ikut terfilter pencarian,
 * jadi saat sedang mencari kartu "Total Template" akan menampilkan jumlah
 * hasil cari - satu request tambahan hanya saat filter aktif.
 */
function templateTotal(data) {
  if (!PageTemplate.filter.q) return Promise.resolve((data && data.total) || 0);
  return Api.templates({ limit: 1 }).then(function (all) { return (all && all.total) || 0; });
}

function templateStatsGrid(total) {
  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Total Template', total || 0, 'template tersimpan', 'empty', '')
  ]);
}

/* ---------------------------------------------------------------- list --- */

function templateTable(items) {
  if (!items.length) {
    if (PageTemplate.filter.q) {
      return emptyState('Belum ada template', 'Tidak ada template yang cocok dengan pencarian.', 'empty');
    }
    return emptyState(
      'Belum ada template',
      'Simpan pesan yang sering dipakai, lalu pakai ulang di Blast & Schedule tanpa mengetik lagi.',
      'empty',
      { label: 'Buat Template', onclick: function () { openTemplateModal(); } }
    );
  }
  return el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
    el('thead', {}, el('tr', {}, [
      el('th', { text: 'Nama' }),
      el('th', { text: 'Dipakai' }),
      el('th', { text: 'Dibuat oleh' }),
      el('th', { class: 'actions', text: 'Aksi' })
    ])),
    el('tbody', {}, items.map(function (t) {
      return el('tr', {}, [
        el('td', { 'data-label': 'Nama' }, [
          el('button', { class: 'btn btn-ghost btn-sm', type: 'button', title: 'Klik untuk preview',
            style: 'padding-left:0;text-align:left',
            onclick: function () { toggleListPreview(t); } }, t.name),
          el('div', { class: 'cell-sub', id: 'tplPrev_' + t.id, style: 'white-space:pre-wrap' })
        ]),
        el('td', { 'data-label': 'Dipakai', text: fmtNum(t.usage_count || 0) + 'x' }),
        el('td', { 'data-label': 'Dibuat oleh', text: t.dibuat_oleh || '-' }),
        el('td', { class: 'actions', 'data-label': 'Aksi' }, [
          el('button', { class: 'btn btn-sm', type: 'button',
            onclick: function () { editTemplate(t.id); } }, 'Edit'),
          el('button', { class: 'btn btn-sm btn-danger', type: 'button',
            onclick: function () { deleteTemplate(t); } }, 'Hapus')
        ])
      ]);
    }))
  ]));
}

function toggleListPreview(t) {
  const box = $id('tplPrev_' + t.id);
  if (!box) return;
  box.textContent = box.textContent ? '' : (t.body || '(kosong)');
}

/* --------------------------------------------------------------- modal --- */

/** Tombol modal statis dipasang lewat onclick: render() bisa jalan berkali-kali. */
function wireTemplateModal() {
  const save = $id('tplSaveBtn');
  const prev = $id('tplPreviewBtn');
  const reset = $id('tplResetBtn');
  if (save) save.onclick = doSave;
  if (prev) prev.onclick = doPreview;
  if (reset) reset.onclick = resetEditor;
}

function openTemplateModal() {
  resetEditor();
  PageTemplate.editingId = 0;
  $id('tplModalTitle').textContent = 'Template Pesan';
  Modal.open('modalTemplate');
}

function doPreview() {
  const body = val('tplBody');
  if (!body.trim()) { Toast.warn('Isi pesan dulu.'); return; }

  renderInto($id('tplPreview'), loadingState('Menyusun pratinjau...'));
  Api.previewTemplate({ body: body, values: { nama: 'Budi', nomor: '6281234567890' } })
    .then(function (r) {
      const other = (String(body).match(/\{([^{}]+)\}/g) || [])
        .map(function (m) { return m.slice(1, -1).trim(); })
        .filter(function (n, i, a) { return n !== 'nama' && n !== 'nomor' && a.indexOf(n) === i; });
      renderInto($id('tplPreview'), el('div', {}, [
        el('div', { class: 'cell-sub', text: 'Pratinjau (contoh: nama = Budi):' }),
        el('div', { class: 'alert alert-info', style: 'white-space:pre-wrap;word-break:break-word' },
          [r.rendered || '(kosong)']),
        other.length
          ? el('div', { class: 'alert alert-warn' }, ['Blast & Schedule hanya mengganti {nama} dan {nomor}. '
              + 'Template berisi {' + other.join('}, {') + '} akan ditolak saat dikirim.'])
          : null
      ]));
    })
    .catch(function (err) {
      clear($id('tplPreview'));
      Toast.apiError(err);
    });
}

function doSave() {
  const name = val('tplName');
  const body = val('tplBody');
  if (!name.trim()) { Toast.warn('Nama template wajib diisi.'); return; }
  if (!body.trim()) { Toast.warn('Pesan wajib diisi.'); return; }

  const editing = PageTemplate.editingId;
  const req = editing
    ? Api.updateTemplate(editing, { name: name, body: body })
    : Api.createTemplate({ name: name, body: body });

  req.then(function () {
    Toast.ok(editing ? 'Template diperbarui.' : 'Template disimpan.');
    PageTemplate.editingId = 0;
    Modal.close('modalTemplate');
    PageTemplate.load();
  }).catch(Toast.apiError);
}

function resetEditor() {
  const n = $id('tplName'); if (n) { n.value = ''; }
  const b = $id('tplBody'); if (b) { b.value = ''; }
  clear($id('tplPreview'));
}

function editTemplate(id) {
  Api.template(id).then(function (t) {
    PageTemplate.editingId = t.id;
    $id('tplName').value = t.name;
    $id('tplBody').value = t.body;
    $id('tplModalTitle').textContent = 'Ubah: ' + t.name;
    clear($id('tplPreview'));
    Modal.open('modalTemplate');
  }).catch(Toast.apiError);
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
      Toast.ok((r && r.message) || 'Template dihapus.');
      PageTemplate.load();
    }).catch(Toast.apiError);
  });
}
