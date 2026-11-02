/* =============================================================================
   Halaman: WA Sender
   ========================================================================== */

const PageKirim = {
  paging: { limit: 20, offset: 0 },
  title: 'WA Sender',
  sub: 'Kirim pesan manual ke satu nomor',

  async render() {
    const [devices, stats, history] = await Promise.all([
      loadDevices(true),
      Api.queueStats({ source: 'manual' }),
      Api.queue(senderHistoryQuery())
    ]);

    setHeadActions(null);

    const connected = connectedDevices();

    /* ---- form kirim ---- */
    const sel = el('select', { id: 'sendDevice' });
    if (!connected.length) {
      sel.appendChild(el('option', { value: '', text: 'Tidak ada device terhubung' }));
    } else {
      connected.forEach(function (d) {
        sel.appendChild(el('option', {
          value: d.device_code,
          text: d.name + ' (' + (d.pretty_phone || d.device_code) + ')'
        }));
      });
    }

    const node = el('div', {}, [
      el('div', { id: 'senderStats' }, sendStatsGrid(stats)),
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Riwayat Pesan' }),
          el('div', { class: 'card-tools' }, [
            searchToggle({
              id: 'kirimSearch', placeholder: 'Cari nomor atau isi pesan...', label: 'Cari riwayat pesan',
              onSearch: function () { PageKirim.paging.offset = 0; refreshSender(); }
            }),
            filterDatePicker('kirimFrom', 'Dari', 'Dibuat dari tanggal', function () { PageKirim.paging.offset = 0; refreshSender(); }),
            filterDatePicker('kirimTo', 'Sampai', 'Dibuat sampai tanggal', function () { PageKirim.paging.offset = 0; refreshSender(); }),
            el('button', {
        class: 'btn btn-primary btn-sm', type: 'button',
        onclick: function () {
          const body = $id('sendMessageBody');
          if (body) clear(body);
          // Render form baru saat modal dibuka (supaya data fresh)
          const modalForm = el('form', { onsubmit: function (e) { e.preventDefault(); doSend(); } }, [
            el('div', { class: 'form-grid' }, [
              el('div', { class: 'form-row' }, [
                el('label', { text: 'Device *' }),
                sel.cloneNode(true),
                el('div', { class: 'help',
                  text: connected.length ? 'Hanya device dengan status Connected yang bisa kirim.'
                                        : 'Pair device dulu di halaman Devices.' })
              ]),
              el('div', { class: 'form-row' }, [
                el('label', { text: 'Nomor Tujuan *' }),
                el('input', { type: 'text', id: 'sendTo', placeholder: '0812-3456-7890', required: true })
              ])
            ]),
            el('div', { class: 'form-row' }, [
              el('label', { text: 'Isi Pesan *' }),
              el('textarea', { id: 'sendText', placeholder: 'Tulis pesan...', required: true }),
              el('div', { class: 'help', text: 'Maksimal 4096 karakter. Nomor otomatis diubah ke format 62xx.' })
            ])
          ]);
          if (body) body.appendChild(modalForm);

          // Tombol di modal-foot, di LUAR <form> ini (form hanya di-append
          // ke modal-body) - submit lewat form.onsubmit tidak akan terpicu
          // oleh tombol itu, jadi dihubungkan manual ke doSend().
          const submitBtn = $id('mSmSubmit');
          if (submitBtn) {
            submitBtn.style.display = '';
            submitBtn.onclick = doSend;
          }

          Modal.open('modalSendMessage');
          setTimeout(function () {
            const devSel = $id('sendDevice');
            if (devSel) devSel.focus();
          }, 100);
        }
      }, [icon('plus', 15), 'Buat Pesan']),
            el('button', {
              class: 'btn btn-sm', type: 'button', onclick: refreshSender
            }, [icon('refresh', 14), 'Refresh'])
          ])
        ]),
        el('div', { id: 'senderHistory' }, sendHistoryTable(history && history.items)),
        el('div', { id: 'senderPager' }, senderPager((history && history.total) || 0))
      ])
    ]);

    return {
      node: node,
      mount: function () {
        return startPolling(loadSenderPanels, 8000);
      }
    };
  }
};

/* --------------------------------------------------------------- stats -- */

function sendStatsGrid(q) {
  const s = q || {};
  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Pesan Terkirim', s.sent || 0, 'berhasil', 'send', 'accent'),
    statCard('Pesan Gagal', s.failed || 0, 'gagal terkirim', 'send',
             (s.failed || 0) > 0 ? 'danger' : ''),
    statCard('Total Pesan', s.total || 0,
             fmtNum((s.pending || 0) + (s.processing || 0)) + ' masih di antrean', 'send', '')
  ]);
}

/** Dipakai halaman Antrean juga. */
function queueStatBoxes(q) {
  return [
    miniStat('Menunggu', q.pending || 0),
    miniStat('Proses', q.processing || 0),
    miniStat('Terkirim', q.sent || 0, '', 'accent'),
    miniStat('Gagal', q.failed || 0, '', (q.failed || 0) > 0 ? 'danger' : ''),
    miniStat('Batal', q.cancelled || 0)
  ];
}

/* ------------------------------------------------------------- riwayat -- */

function sendHistoryTable(rows) {
  const list = Array.isArray(rows) ? rows : [];
  if (!list.length) {
    return emptyState('Belum ada pesan manual',
      'Klik "Buat Pesan" untuk mengirim pesan pertama.', 'send');
  }
  return el('div', { class: 'table-wrap' }, [
    el('table', { class: 'table-stack' }, [
      el('thead', {}, [
        el('tr', {}, [
          el('th', { text: 'Waktu' }),
          el('th', { text: 'Device' }),
          el('th', { text: 'Nomor' }),
          el('th', { text: 'Pesan' }),
          el('th', { text: 'Status' })
        ])
      ]),
      el('tbody', {}, list.map(sendHistoryRow))
    ])
  ]);
}

function sendHistoryRow(m) {
  return el('tr', {}, [
    el('td', { class: 'nowrap', 'data-label': 'Waktu' }, [
      el('div', { class: 'cell-sub', text: m.created_at ? fmtShort(m.created_at) : '-' })
    ]),
    el('td', { 'data-label': 'Device' },
      el('span', { class: 'mono', text: m.device_code || '-' })),
    el('td', { class: 'nowrap', 'data-label': 'Nomor' },
      el('span', { class: 'mono', text: m.target_phone || '-' })),
    el('td', { 'data-label': 'Pesan', text: truncate(m.text || '', 80) }),
    el('td', { 'data-label': 'Status' }, [
      statusBadge(m.status),
      m.error ? el('div', { class: 'cell-sub', text: truncate(m.error, 60) }) : null
    ])
  ]);
}

/* ---------------------------------------------------------------- aksi --- */

/** Gambar ulang kartu + riwayat. Dipakai polling dan tombol Refresh. */
function senderHistoryQuery() {
  const q = { source: 'manual', limit: PageKirim.paging.limit, offset: PageKirim.paging.offset };
  const s = $id('kirimSearch');
  const text = s ? String(s.value || '').trim() : '';
  if (text) q.q = text;
  return Object.assign(q, readDateFilter('kirimFrom', 'kirimTo'));
}

/** Pager riwayat WA Sender: pindah halaman lalu muat ulang. */
function senderPager(total) {
  return pagerBar({
    total: total,
    limit: PageKirim.paging.limit,
    offset: PageKirim.paging.offset,
    onChange: function (p) {
      PageKirim.paging.limit = p.limit;
      PageKirim.paging.offset = p.offset;
      refreshSender();
    }
  });
}

function loadSenderPanels() {
  return Promise.all([
    Api.queueStats({ source: 'manual' }),
    Api.queue(senderHistoryQuery())
  ]).then(function (r) {
    const s = $id('senderStats');
    const h = $id('senderHistory');
    const pg = $id('senderPager');
    if (s) { clear(s); s.appendChild(sendStatsGrid(r[0])); }
    if (h) { clear(h); h.appendChild(sendHistoryTable(r[1] && r[1].items)); }
    if (pg) renderInto(pg, senderPager((r[1] && r[1].total) || 0));
  });
}

function refreshSender() {
  return loadSenderPanels().catch(Toast.apiError);
}

function doSend() {
  const device = val('sendDevice');
  const to = val('sendTo');
  const text = $id('sendText').value;

  if (!device) { Toast.warn('Pilih device dulu.'); return; }
  if (!to.trim()) { Toast.warn('Isi nomor tujuan.'); $id('sendTo').focus(); return; }
  if (!text.trim()) { Toast.warn('Isi pesan dulu.'); $id('sendText').focus(); return; }

  // Modal ditutup sekarang juga, supaya operator tidak menunggu. Isinya
  // disimpan dulu: kalau kirim gagal, modal dibuka lagi dengan teks yang
  // tadi diketik, tidak hilang.
  Modal.close('modalSendMessage');

  Api.sendMessage({ device_code: device, to: to, text: text, source: 'manual' })
    .then(function (r) {
      Toast.ok('Pesan diantrikan (#' + r.queue_id + ').');
      refreshSender();
    })
    .catch(function (err) {
      Toast.apiError(err);
      Modal.open('modalSendMessage');
      $id('sendTo').value = to;
      $id('sendText').value = text;
      const dev = $id('sendDevice');
      if (dev) dev.value = device;
    });
}
