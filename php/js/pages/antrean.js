/* =============================================================================
   Halaman: Antrean
   ========================================================================== */

/** Filter antrean + pencarian + rentang tanggal dari form. */
function antreanQuery() {
  const q = Object.assign({}, PageAntrean.filters);
  const s = $id('antreanSearch');
  const text = s ? String(s.value || '').trim() : '';
  if (text) q.q = text;
  return Object.assign(q, readDateFilter('antreanFrom', 'antreanTo'));
}

/** Pager antrean: pindah halaman lalu muat ulang. */
function antreanPager(total) {
  return pagerBar({
    total: total,
    limit: PageAntrean.filters.limit,
    offset: PageAntrean.filters.offset,
    onChange: function (p) {
      PageAntrean.filters.limit = p.limit;
      PageAntrean.filters.offset = p.offset;
      PageAntrean.load();
    }
  });
}

const PageAntrean = {
  title: 'Antrean',
  sub: 'Daftar pesan yang sedang menunggu giliran untuk dikirim secara otomatis',

  filters: { device_code: '', status: '', source: '', limit: 20, offset: 0 },

  async render() {
    const [devices, stats] = await Promise.all([loadDevices(true), Api.queueStats()]);

    const hasAnyDevice = devices && devices.length > 0;
    if (!hasAnyDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum Ada Device',
            'Antrean pesan membutuhkan device WhatsApp terhubung. Silakan buat device di menu Devices terlebih dahulu.',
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
      onchange: function () { PageAntrean.filters.device_code = this.value; PageAntrean.filters.offset = 0; PageAntrean.load(); }
    }, [el('option', { value: '', text: 'Semua device' })]
      .concat(devices.map(function (d) {
        return el('option', { value: d.device_code, text: d.name });
      })));
    devSel.value = PageAntrean.filters.device_code;

    const statusSel = el('select', {
      'aria-label': 'Filter status', style: 'width:auto',
      onchange: function () { PageAntrean.filters.status = this.value; PageAntrean.filters.offset = 0; PageAntrean.load(); }
    }, [
      el('option', { value: '', text: 'Semua status' }),
      el('option', { value: 'pending', text: 'Menunggu' }),
      el('option', { value: 'processing', text: 'Sedang proses' }),
      el('option', { value: 'sent', text: 'Terkirim' }),
      el('option', { value: 'failed', text: 'Gagal' }),
      el('option', { value: 'cancelled', text: 'Dibatalkan' })
    ]);
    statusSel.value = PageAntrean.filters.status;

    const srcSel = el('select', {
      'aria-label': 'Filter sumber', style: 'width:auto',
      onchange: function () { PageAntrean.filters.source = this.value; PageAntrean.filters.offset = 0; PageAntrean.load(); }
    }, [
      el('option', { value: '', text: 'Semua sumber' }),
      el('option', { value: 'manual', text: 'Manual' }),
      el('option', { value: 'broadcast', text: 'Broadcast' }),
      el('option', { value: 'api', text: 'API' }),
      el('option', { value: 'schedule', text: 'Jadwal' }),
      el('option', { value: 'bot', text: 'Bot' })
    ]);
    srcSel.value = PageAntrean.filters.source;

    const node = el('div', {}, [
      el('div', { class: 'grid grid-5', style: 'margin-bottom:18px', id: 'antreanStats' },
        queueStatBoxes(stats)),

      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Antrean Pesan' }),
          el('div', { class: 'card-tools' }, [
            searchToggle({
              id: 'antreanSearch', placeholder: 'Cari nomor atau isi pesan...', label: 'Cari antrean',
              onSearch: function () { PageAntrean.filters.offset = 0; PageAntrean.load(); }
            }),
            filterDatePicker('antreanFrom', 'Dari', 'Dibuat dari tanggal',
              function () { PageAntrean.filters.offset = 0; PageAntrean.load(); }),
            filterDatePicker('antreanTo', 'Sampai', 'Dibuat sampai tanggal',
              function () { PageAntrean.filters.offset = 0; PageAntrean.load(); }),
            devSel, statusSel, srcSel,
            el('button', {
              class: 'btn btn-sm', type: 'button',
              onclick: function () { PageAntrean.load(); }
            }, [icon('refresh', 14), 'Refresh'])
          ])
        ]),
        el('div', { id: 'antreanTable' }, loadingState('Memuat antrean...')),
        el('div', { id: 'antreanPager' })
      ])
    ]);

    // Initial load di mount(), bukan di render(): node belum ada di DOM
    // saat render() selesai, jadi $id('antreanTable') masih null.

    return {
      node: node,
      mount: function () {
        PageAntrean.load();

        return startPolling(function () {
          if (document.hidden) throw new Error('skip');
          return PageAntrean.load(true);
        }, 7000);
      }
    };
  },

  load: function (silent) {
    const box = $id('antreanTable');
    if (!box) return Promise.resolve();
    if (!silent) renderInto(box, loadingState('Memuat antrean...'));

    return Api.queue(antreanQuery()).then(function (r) {
      const pg = $id('antreanPager');
      if (pg) renderInto(pg, antreanPager((r && r.total) || 0));
      const items = (r && r.items) || [];

      // stats header
      Api.queueStats().then(function (q) {
        const s = $id('antreanStats');
        if (s) {
          clear(s);
          queueStatBoxes(q).forEach(function (n) { s.appendChild(n); });
        }
      });

      if (!items.length) {
        renderInto(box, emptyState(
          'Antrean kosong',
          'Pesan yang menunggu, sedang dikirim, terkirim, atau gagal akan muncul di sini.',
          'queue',
          { label: 'Kirim Pesan', onclick: function () { window.location.hash = '/kirim'; } }
        ));
        return;
      }

      renderInto(box, el('div', {}, [
        el('div', { class: 'table-wrap' }, [
          el('table', { class: 'table-stack' }, [
            el('thead', {}, [
              el('tr', {}, [
                el('th', { class: 'nowrap', text: 'Waktu' }),
                el('th', { text: 'Tujuan' }),
                el('th', { text: 'Pesan' }),
                el('th', { class: 'nowrap', text: 'Status' })
              ])
            ]),
            el('tbody', {}, items.map(function (q) {
              return el('tr', {}, [
                el('td', { class: 'nowrap', 'data-label': 'Waktu' },
                  el('div', { class: 'cell-sub', text: fmtShort(q.created_at) })),
                el('td', { 'data-label': 'Tujuan' }, [
                  el('div', { class: 'mono', text: q.target_phone || truncate(q.target_jid, 24) }),
                  el('div', { class: 'cell-sub mono', text: q.device_code })
                ]),
                el('td', { 'data-label': 'Pesan', style: 'white-space:pre-wrap;word-break:break-word',
                  text: truncate(q.text || '(kosong)', 110) }),
                el('td', { class: 'nowrap', 'data-label': 'Status' }, [
                  statusBadge(q.status),
                  ' ',
                  sourceBadge(q.source),
                  q.error ? el('div', { class: 'cell-sub', style: 'color:var(--danger);white-space:normal',
                    text: truncate(q.error, 70) }) : null
                ])
              ]);
            }))
          ])
        ]),
        antreanPagination(r)
      ]));
    }).catch(function (err) {
      if (!silent) {
        renderInto(box, errorState(err, function () { PageAntrean.load(); }));
      }
    });
  }
};

function antreanPagination(r) {
  const f = PageAntrean.filters;
  const pages = Math.max(1, Math.ceil((r.total || 0) / f.limit));
  const page = Math.floor(f.offset / f.limit) + 1;

  return el('div', { class: 'pagination' }, [
    el('button', {
      class: 'btn btn-sm', type: 'button', disabled: f.offset === 0,
      onclick: function () { f.offset = Math.max(0, f.offset - f.limit); PageAntrean.load(); }
    }, [svgArrow('left', 13), 'Sebelumnya']),
    el('span', { text: 'Halaman ' + page + ' dari ' + pages + ' · total ' + fmtNum(r.total || 0) }),
    el('button', {
      class: 'btn btn-sm', type: 'button', disabled: f.offset + f.limit >= (r.total || 0),
      onclick: function () { f.offset = f.offset + f.limit; PageAntrean.load(); }
    }, [svgArrow('right', 13), 'Berikutnya'])
  ]);
}