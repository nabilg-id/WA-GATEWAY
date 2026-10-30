/* =============================================================================
   Halaman: WA Sender
   ========================================================================== */

const PageKirim = {
  title: 'WA Sender',
  sub: 'Kirim pesan manual ke satu nomor',

  async render() {
    const [devices, stats, history, settings] = await Promise.all([
      loadDevices(true),
      Api.queueStats({ source: 'manual' }),
      Api.queue({ source: 'manual', limit: 50 }),
      Api.settings().catch(function () { return {}; })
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

    const form = el('form', { id: 'sendForm', onsubmit: function (e) { e.preventDefault(); doSend(); } }, [
      el('div', { class: 'form-grid' }, [
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Device *' }),
          sel,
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
      ]),
      // Batas anti-ban ditampilkan saat menulis pesan, karena di situlah
      // operator memutuskan mengirim lagi atau tidak.
      el('div', { class: 'alert alert-warn', style: 'margin-bottom:14px' }, [
        el('strong', { text: 'Batas anti-ban: ' }),
        'delay ' + fmtSec(settings.MESSAGE_DELAY_MIN) + ' - ' + fmtSec(settings.MESSAGE_DELAY_MAX)
          + ' · maks ' + fmtNum(settings.MAX_MESSAGES_PER_MINUTE || 20) + '/menit'
          + ' · ' + fmtNum(settings.MAX_MESSAGES_PER_HOUR || 500) + '/jam'
          + ' · ' + fmtNum(settings.MAX_PER_RECIPIENT_HOUR || 10) + '/nomor/jam.'
      ]),
      el('div', { class: 'chips' }, [
        el('button', {
          class: 'btn btn-primary', type: 'submit',
          disabled: !connected.length
        }, [icon('send', 15), 'Kirim Sekarang']),
        el('button', { class: 'btn', type: 'button', onclick: toggleSendForm }, 'Tutup')
      ])
    ]);

    const node = el('div', {}, [
      el('div', { id: 'senderStats' }, sendStatsGrid(stats)),
      el('div', { class: 'page-action' }, el('button', {
        class: 'btn btn-primary', type: 'button', onclick: toggleSendForm
      }, [icon('plus', 15), 'Buat Pesan'])),
      el('div', { class: 'card', id: 'sendFormCard', style: 'display:none' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Buat Pesan' })
        ]),
        form
      ]),
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Riwayat Pesan' }),
          el('div', { class: 'spacer' }),
          el('button', {
            class: 'btn btn-sm', type: 'button', onclick: refreshSender
          }, [icon('refresh', 14), 'Refresh'])
        ]),
        el('div', { id: 'senderHistory' }, sendHistoryTable(history && history.items))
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

function toggleSendForm() {
  const card = $id('sendFormCard');
  if (!card) return;
  const open = card.style.display === 'none';
  card.style.display = open ? '' : 'none';
  if (open && $id('sendTo')) $id('sendTo').focus();
}

/** Gambar ulang kartu + riwayat. Dipakai polling dan tombol Refresh. */
function loadSenderPanels() {
  return Promise.all([
    Api.queueStats({ source: 'manual' }),
    Api.queue({ source: 'manual', limit: 50 })
  ]).then(function (r) {
    const s = $id('senderStats');
    const h = $id('senderHistory');
    if (s) { clear(s); s.appendChild(sendStatsGrid(r[0])); }
    if (h) { clear(h); h.appendChild(sendHistoryTable(r[1] && r[1].items)); }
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

  Api.sendMessage({ device_code: device, to: to, text: text, source: 'manual' })
    .then(function (r) {
      Toast.ok('Pesan diantrikan (#' + r.queue_id + ').');
      $id('sendText').value = '';
      $id('sendTo').value = '';
      refreshSender();
    })
    .catch(Toast.apiError);
}
