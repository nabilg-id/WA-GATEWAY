/* =============================================================================
   Halaman: Jadwal

   Daftar pesan terjadwal (hasil import WA Schedule). Hanya baca: ubah dan batal
   tetap lewat alur Blast/Schedule. Batas data mengikuti peran di server: operator
   melihat jadwal tim, admin melihat jadwal miliknya dan operator-nya.
   ========================================================================== */

/** Status jadwal (scheduled_messages.status), bukan status antrean pesan. */
const JADWAL_STATUS = {
  pending:   { label: 'Menunggu',      cls: 'badge-info' },
  queued:    { label: 'Masuk antrean', cls: 'badge-warn' },
  sent:      { label: 'Terkirim',      cls: 'badge-ok' },
  failed:    { label: 'Gagal',         cls: 'badge-danger' },
  cancelled: { label: 'Dibatalkan',    cls: 'badge-muted' }
};

/** Query daftar jadwal. readDateFilter memakai from/to, endpoint memakai date_from/date_to. */
function jadwalQuery() {
  const q = Object.assign({}, PageJadwal.filters);
  const s = $id('jadwalSearch');
  const text = s ? String(s.value || '').trim() : '';
  if (text) q.q = text;
  const tanggal = readDateFilter('jadwalFrom', 'jadwalTo');
  if (tanggal.from) q.date_from = tanggal.from;
  if (tanggal.to) q.date_to = tanggal.to;
  return q;
}

/** Pager jadwal: pindah halaman lalu muat ulang dari server. */
function jadwalPager(total) {
  return pagerBar({
    total: total,
    limit: PageJadwal.filters.limit,
    offset: PageJadwal.filters.offset,
    onChange: function (p) {
      PageJadwal.filters.limit = p.limit;
      PageJadwal.filters.offset = p.offset;
      PageJadwal.load();
    }
  });
}

function jadwalStatusBadge(status) {
  const m = JADWAL_STATUS[status] || { label: status || '-', cls: 'badge-muted' };
  return el('span', { class: 'badge ' + m.cls, text: m.label });
}

const PageJadwal = {
  title: 'Jadwal',
  sub: 'Pesan terjadwal dari import WA Schedule',

  filters: { device_code: '', status: '', limit: 20, offset: 0 },

  async render() {
    const devices = await loadDevices(true);

    const hasAnyDevice = devices && devices.length > 0;
    if (!hasAnyDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum Ada Device',
            'Daftar jadwal pesan membutuhkan device WhatsApp terhubung. Silakan buat device di menu Devices terlebih dahulu.',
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

    const devSel = el('select', {
      'aria-label': 'Filter device', style: 'width:auto',
      onchange: function () { PageJadwal.filters.device_code = this.value; PageJadwal.filters.offset = 0; PageJadwal.load(); }
    }, [el('option', { value: '', text: 'Semua device' })]
      .concat(devices.map(function (d) {
        return el('option', { value: d.device_code, text: d.name });
      })));
    devSel.value = PageJadwal.filters.device_code;

    const statusOpsi = [['', 'Semua status']].concat(Object.keys(JADWAL_STATUS).map(function (k) {
      return [k, JADWAL_STATUS[k].label];
    }));
    const statusSel = el('select', {
      'aria-label': 'Filter status', style: 'width:auto',
      onchange: function () { PageJadwal.filters.status = this.value; PageJadwal.filters.offset = 0; PageJadwal.load(); }
    }, statusOpsi.map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
    statusSel.value = PageJadwal.filters.status;

    const node = el('div', {}, [
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Daftar Jadwal' }),
          el('div', { class: 'card-tools' }, [
            el('button', {
              class: 'btn btn-sm', type: 'button',
              onclick: function () {
                const d = $id('jadwalFilterDrawer');
                if (d) d.style.display = d.style.display === 'none' ? '' : 'none';
              }
            }, [icon('filter', 14), 'Filter']),
            el('button', { class: 'btn btn-sm', type: 'button',
              onclick: function () { PageJadwal.load(); } }, [icon('refresh', 14), 'Refresh'])
          ])
        ]),
        el('div', { id: 'jadwalFilterDrawer', class: 'dev-filter-bar', style: 'display:none;margin-bottom:12px;' }, [
          searchToggle({
            id: 'jadwalSearch', placeholder: 'Cari nomor atau isi pesan...', label: 'Cari jadwal',
            onSearch: function () { PageJadwal.filters.offset = 0; PageJadwal.load(); }
          }),
          filterDatePicker('jadwalFrom', 'Dari', 'Jadwal dari tanggal',
            function () { PageJadwal.filters.offset = 0; PageJadwal.load(); }),
          filterDatePicker('jadwalTo', 'Sampai', 'Jadwal sampai tanggal',
            function () { PageJadwal.filters.offset = 0; PageJadwal.load(); }),
          devSel, statusSel
        ]),
        el('div', { id: 'jadwalTable' }, loadingState('Memuat jadwal...')),
        el('div', { id: 'jadwalPager' })
      ])
    ]);

    // Muat di mount(): node belum ada di DOM saat render() selesai.
    return { node: node, mount: function () { PageJadwal.load(); } };
  },

  load: function () {
    const box = $id('jadwalTable');
    if (!box) return Promise.resolve();

    return Api.schedules(jadwalQuery()).then(function (r) {
      const pg = $id('jadwalPager');
      if (pg) renderInto(pg, jadwalPager((r && r.total) || 0));
      const items = (r && r.items) || [];

      if (!items.length) {
        renderInto(box, emptyState(
          'Belum ada jadwal',
          'Daftar pesan terjadwal dari import WA Schedule. Ubah dan batalkan dilakukan dari Blast & Schedule.',
          'schedule',
          { label: 'Buat Pesan Terjadwal', onclick: function () { window.location.hash = '/blast'; } }
        ));
        return;
      }

      renderInto(box, el('div', { class: 'table-wrap' }, [
        el('table', { class: 'table-stack' }, [
          el('thead', {}, [
            el('tr', {}, [
              el('th', { class: 'nowrap', text: 'Jadwal' }),
              el('th', { text: 'Tujuan' }),
              el('th', { text: 'Pesan' }),
              el('th', { text: 'Status' }),
              el('th', { text: 'Dibuat oleh' })
            ])
          ]),
          el('tbody', {}, items.map(function (j) {
            return el('tr', {}, [
              el('td', { class: 'nowrap', 'data-label': 'Jadwal',
                text: fmtDateTime(j.scheduled_at) }),
              el('td', { 'data-label': 'Tujuan' }, [
                el('div', { class: 'mono', text: j.target_phone || truncate(j.target_jid || '-', 24) }),
                el('div', { class: 'cell-sub mono', text: j.device_code || '-' })
              ]),
              el('td', { 'data-label': 'Pesan', style: 'white-space:pre-wrap;word-break:break-word',
                text: truncate(j.text || '(kosong)', 110) }),
              el('td', { class: 'nowrap', 'data-label': 'Status' }, [
                jadwalStatusBadge(j.status),
                j.error ? el('div', { class: 'cell-sub', style: 'color:var(--danger);white-space:normal',
                  text: truncate(j.error, 70) }) : null
              ]),
              el('td', { 'data-label': 'Dibuat oleh', text: j.dibuat_oleh || '-' })
            ]);
          }))
        ])
      ]));
    }).catch(function (err) {
      renderInto(box, errorState(err, function () { PageJadwal.load(); }));
    });
  }
};
