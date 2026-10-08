/* =============================================================================
   Halaman: Antrean
   ========================================================================== */

const PageAntrean = {
  title: 'Antrean',
  sub: 'Pesan yang menunggu dikirim Node.js',

  filters: { device_code: '', status: '', source: '', limit: 50, offset: 0 },

  async render() {
    const [devices, stats] = await Promise.all([loadDevices(true), Api.queueStats()]);

    const devSel = el('select', {
      onchange: function () { PageAntrean.filters.device_code = this.value; PageAntrean.filters.offset = 0; PageAntrean.load(); }
    }, [el('option', { value: '', text: 'Semua device' })]
      .concat(devices.map(function (d) {
        return el('option', { value: d.device_code, text: d.name });
      })));

    const statusSel = el('select', {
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
          el('div', {}, [
            el('h3', { text: 'Antrean Pesan' }),
            el('div', { class: 'sub', text: 'Disimpan di MySQL, tetap ada walau Node.js restart' })
          ]),
          el('div', { class: 'spacer' }),
          el('button', {
            class: 'btn btn-sm', type: 'button',
            onclick: function () { PageAntrean.load(); }
          }, [icon('refresh', 14), 'Refresh'])
        ]),
        el('div', { class: 'toolbar' }, [
          el('div', { style: 'min-width:180px' }, [el('label', { text: 'Device' }), devSel]),
          el('div', { style: 'min-width:150px' }, [el('label', { text: 'Status' }), statusSel]),
          el('div', { style: 'min-width:150px' }, [el('label', { text: 'Sumber' }), srcSel])
        ]),
        el('div', { id: 'antreanTable' }, loadingState('Memuat antrean...'))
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

    return Api.queue(PageAntrean.filters).then(function (r) {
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
        renderInto(box, emptyState('Antrean kosong',
          'Semua pesan sudah dikirim, atau belum ada yang masuk antrean.', 'queue'));
        return;
      }

      renderInto(box, el('div', {}, [
        el('div', { class: 'table-wrap' }, [
          el('table', {}, [
            el('thead', {}, [
              el('tr', {}, [
                el('th', { class: 'nowrap', text: 'Dibuat' }),
                el('th', { text: 'Tujuan' }),
                el('th', { text: 'Isi' }),
                el('th', { class: 'nowrap', text: 'Sumber' }),
                el('th', { class: 'nowrap', text: 'Status' }),
                el('th', { class: 'nowrap', text: 'Percobaan' })
              ])
            ]),
            el('tbody', {}, items.map(function (q) {
              return el('tr', {}, [
                el('td', { class: 'nowrap' }, [
                  el('div', { class: 'cell-sub', text: fmtDateTime(q.created_at) })
                ]),
                el('td', {}, [
                  el('div', { class: 'mono', text: q.target_phone || truncate(q.target_jid, 24) }),
                  el('div', { class: 'cell-sub mono', text: q.device_code })
                ]),
                el('td', {}, [
                  el('div', { style: 'white-space:pre-wrap;word-break:break-word',
                    text: truncate(q.text || '(kosong)', 110) }),
                  q.error ? el('div', { class: 'cell-sub', style: 'color:var(--danger)',
                    text: truncate(q.error, 70) }) : null
                ]),
                el('td', { class: 'nowrap' }, [sourceBadge(q.source)]),
                el('td', { class: 'nowrap' }, [statusBadge(q.status)]),
                el('td', { class: 'nowrap' }, [
                  el('div', { class: 'cell-sub', text: fmtNum(q.attempts || 0) + 'x' }),
                  q.sent_at ? el('div', { class: 'cell-sub', text: fmtShort(q.sent_at) }) : null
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