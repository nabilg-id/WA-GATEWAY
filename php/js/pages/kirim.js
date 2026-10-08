/* =============================================================================
   Halaman: WA Sender
   ========================================================================== */

const PageKirim = {
  title: 'WA Sender',
  sub: 'Kirim pesan manual dan antrean massal',

  async render() {
    const [devices, stats, settings] = await Promise.all([
      loadDevices(true),
      Api.queueStats(),
      Api.settings().catch(function () { return {}; })
    ]);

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
      el('div', { class: 'chips' }, [
        el('button', {
          class: 'btn btn-primary', type: 'submit',
          disabled: !connected.length
        }, [icon('send', 15), 'Kirim Sekarang']),
        el('button', {
          class: 'btn', type: 'button', onclick: addQueueRow
        }, [icon('plus', 14), 'Tambah ke Antrean Massal'])
      ])
    ]);

    /* ---- panel aturan anti-ban ---- */
    const antiBan = el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('div', {}, [
          el('h3', { text: 'Aturan Anti-Ban' }),
          el('div', { class: 'sub', text: 'Batas otomatis dari database, bisa diubah di Pengaturan' })
        ])
      ]),
      el('div', { class: 'grid grid-4' }, [
        miniStat('Delay antar pesan',
          fmtTime(settings.MESSAGE_DELAY_MIN) + ' - ' + fmtTime(settings.MESSAGE_DELAY_MAX)),
        miniStat('Maks / menit', fmtNum(settings.MAX_MESSAGES_PER_MINUTE || 20)),
        miniStat('Maks / jam', fmtNum(settings.MAX_MESSAGES_PER_HOUR || 500)),
        miniStat('Maks / nomor / jam', fmtNum(settings.MAX_PER_RECIPIENT_HOUR || 10))
      ]),
      el('div', { class: 'alert alert-warn', style: 'margin-top:14px' }, [
        el('strong', { text: 'Jangan lewatkan batas di atas. ' }),
        'Nomor WhatsApp bisa kena ban 3-7 hari kalau pengiriman terlalu agresif.'
      ])
    ]);

    /* ---- status antrean ---- */
    const queueCard = el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('div', {}, [
          el('h3', { text: 'Status Antrean' }),
          el('div', { class: 'sub', id: 'senderQueueNote', text: '' })
        ]),
        el('div', { class: 'spacer' }),
        el('a', { class: 'btn btn-sm', href: '#/antrean' }, [icon('queue', 13), 'Detail'])
      ]),
      el('div', { class: 'grid grid-5', id: 'senderQueueStats' }, queueStatBoxes(stats))
    ]);

    const node = el('div', {}, [
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Kirim Pesan' }),
            el('div', { class: 'sub', text: 'Pesan diantrikan di MySQL lalu dikirim Node.js' })
          ])
        ]),
        form
      ]),
      antiBan,
      queueCard,
      el('div', { class: 'card', id: 'bulkCard', style: 'display:none' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Antrean Massal' }),
            el('div', { class: 'sub', text: 'Satu pesan ke banyak nomor. Semua masuk antrean dengan delay antar pesan.' })
          ]),
          el('div', { class: 'spacer' }),
          el('button', { class: 'btn btn-sm', type: 'button', onclick: removeBulkRow }, [icon('trash', 13), 'Hapus Baris'])
        ]),
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Nomor Tujuan (satu per baris)' }),
          el('textarea', { id: 'bulkNumbers', placeholder: '081234567890\n081298765432\n628112233445',
            style: 'min-height:150px' }),
          el('div', { class: 'help', text: 'Format 08xx / 62xx / +62xx, satu per baris. Duplikat dan baris kosong diabaikan.' })
        ]),
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Isi Pesan *' }),
          el('textarea', { id: 'bulkText', placeholder: 'Promo untuk pelanggan...' })
        ]),
        el('div', { class: 'chips' }, [
          el('button', {
            class: 'btn btn-primary', type: 'button', onclick: doBulkSend
          }, [icon('send', 15), 'Masukkan Antrean']),
          el('button', {
            class: 'btn', type: 'button', onclick: previewBulk
          }, [icon('search', 14), 'Periksa Nomor Dulu'])
        ]),
        el('div', { id: 'bulkPreview', style: 'margin-top:14px' })
      ])
    ]);

    return {
      node: node,
      mount: function () {
        return startPolling(function () {
          return Api.queueStats().then(function (q) {
            const target = $id('senderQueueStats');
            if (target) {
              clear(target);
              queueStatBoxes(q).forEach(function (n) { target.appendChild(n); });
            }
            const note = $id('senderQueueNote');
            if (note) {
              note.textContent = fmtNum(q.total) + ' total · ' + fmtNum(q.pending) + ' menunggu';
            }
          });
        }, 10000);
      }
    };
  }
};

function queueStatBoxes(q) {
  return [
    miniStat('Menunggu', q.pending || 0),
    miniStat('Proses', q.processing || 0),
    miniStat('Terkirim', q.sent || 0, '', 'accent'),
    miniStat('Gagal', q.failed || 0, '', (q.failed || 0) > 0 ? 'danger' : ''),
    miniStat('Batal', q.cancelled || 0)
  ];
}

/* ---------------------------------------------------------------- aksi --- */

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
    })
    .catch(Toast.apiError);
}

function addQueueRow() {
  const card = $id('bulkCard');
  if (card) {
    card.style.display = card.style.display === 'none' ? '' : 'none';
    if (card.style.display === '') $id('bulkNumbers').focus();
  }
}

function removeBulkRow() {
  const card = $id('bulkCard');
  if (card) card.style.display = 'none';
}

/** Parse input textarea jadi daftar nomor unik. */
function parseNumbers(text) {
  const seen = {};
  const out = [];
  String(text || '').split(/[\n,;]+/).forEach(function (raw) {
    const v = raw.trim();
    if (!v) return;
    const digits = v.replace(/\D+/g, '');
    if (digits.length < 8) return;
    if (seen[digits]) return;
    seen[digits] = 1;
    out.push(v);
  });
  return out;
}

function previewBulk() {
  const list = parseNumbers($id('bulkNumbers').value);
  const box = $id('bulkPreview');

  if (!list.length) {
    renderInto(box, el('div', { class: 'alert alert-warn', text: 'Belum ada nomor yang valid.' }));
    return;
  }

  renderInto(box, el('div', { class: 'chips' }, [
    el('span', { class: 'chip', text: fmtNum(list.length) + ' nomor unik terbaca' })
  ]));

  Toast.show(fmtNum(list.length) + ' nomor siap dimasukkan ke antrean.', 'ok');
}

function doBulkSend() {
  const device = val('sendDevice');
  const text = $id('bulkText').value.trim();
  const list = parseNumbers($id('bulkNumbers').value);

  if (!device) { Toast.warn('Pilih device dulu.'); return; }
  if (!list.length) { Toast.warn('Belum ada nomor valid.'); return; }
  if (!text) { Toast.warn('Isi pesan dulu.'); $id('bulkText').focus(); return; }

  const tooMany = list.length > 400;
  if (tooMany) {
    Toast.warn('Maksimal 400 nomor sekaligus. Lebih dari itu akan kena batas kuota.');
    return;
  }

  confirmDialog({
    title: 'Masukkan ' + list.length + ' nomor ke antrean?',
    body: el('div', {}, [
      el('p', { text: 'Semua pesan masuk antrean dengan status pending. Node.js mengirimnya satu per satu dengan delay acak ' }),
      el('p', { style: 'margin-top:8px;color:var(--warn)' }, [
        'Kalau kuota per menit/jam tercapai, sisanya akan ditolak otomatis.'
      ])
    ]),
    okText: 'Masukkan Antrean',
    danger: false
  }).then(function (yes) {
    if (!yes) return;

    // Kirim satu per satu supaya bisa laporkan nomor yang gagal
    let ok = 0;
    let blocked = 0;
    const failed = [];

    const chain = list.reduce(function (p, num) {
      return p.then(function () {
        return Api.sendMessage({
          device_code: device, to: num, text: text, source: 'broadcast'
        }).then(function () {
          ok++;
        }).catch(function (err) {
          if (err && err.status === 429) {
            blocked++;
          } else {
            failed.push(num + ': ' + ((err && err.message) || 'error'));
          }
        });
      });
    }, Promise.resolve());

    chain.then(function () {
      const parts = [fmtNum(ok) + ' masuk antrean'];
      if (blocked) parts.push(fmtNum(blocked) + ' kena batas kuota');
      if (failed.length) parts.push(fmtNum(failed.length) + ' gagal');

      if (failed.length) {
        Toast.show(parts.join(' · ') + ' - lihat daftar untuk detail.', 'warn', 6000);
        renderInto($id('bulkPreview'), el('div', { class: 'alert alert-warn' }, [
          el('strong', { text: 'Nomor yang gagal:' }),
          el('ul', {}, failed.slice(0, 20).map(function (f) {
            return el('li', { text: f });
          }))
        ]));
      } else {
        Toast.ok(parts.join(' · ') + '.');
      }

      $id('bulkNumbers').value = '';
      $id('bulkText').value = '';
    });
  });
}