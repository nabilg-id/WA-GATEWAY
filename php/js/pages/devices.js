/* =============================================================================
   Halaman: Devices
   ========================================================================== */

const PageDevices = {
  title: 'Devices',
  sub: 'Kelola akun WhatsApp yang ditautkan',

  async render() {
    const [res, devices] = await Promise.all([
      Api.devices({ limit: 100 }),
      loadDevices(true)
    ]);

    const rows = (res && res.items) || [];

    const addBtn = el('button', {
      class: 'btn btn-primary', type: 'button', onclick: openAddDevice
    }, [icon('plus', 15), 'Tambah Device']);

    setHeadActions(addBtn);

    const body = el('div', { id: 'deviceTable' }, rows.length
      ? deviceTable(rows)
      : emptyState('Belum ada device',
          'Klik "Tambah Device" untuk membuat device pertama, lalu scan QR-nya.',
          'device')
    );

    // ---- modal handlers (sekali saja, thanks flag) ----
    if (!PageDevices._wired) {
      wireDeviceModals();
      PageDevices._wired = true;
    }

    const node = el('div', {}, [
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Daftar Device' }),
            el('div', { class: 'sub', text: 'Total ' + fmtNum(res.total || 0) + ' device' })
          ]),
          el('div', { class: 'spacer' }),
          el('button', {
            class: 'btn btn-sm', type: 'button',
            onclick: function () { PageDevices.refresh(); }
          }, [icon('refresh', 14), 'Refresh'])
        ]),
        body
      ])
    ]);

    return {
      node: node,
      mount: function () {
        // Polling status: device bisa berubah status tanpa interaksi user
        return startPolling(function () {
          return Api.devices({ limit: 100 }).then(function (r) {
            const t = $id('deviceTable');
            if (!t) return;
            const items = (r && r.items) || [];
            clear(t);
            t.appendChild(items.length
              ? deviceTable(items)
              : emptyState('Belum ada device', 'Klik "Tambah Device" untuk memulai.', 'device'));
          });
        }, 8000);
      }
    };
  },

  refresh: function () { Router.resolve(); }
};

/* --------------------------------------------------------------- table -- */

function deviceTable(rows) {
  return el('div', { class: 'table-wrap' }, [
    el('table', {}, [
      el('thead', {}, [
        el('tr', {}, [
          el('th', { text: 'Device' }),
          el('th', { text: 'Nomor' }),
          el('th', { text: 'Status' }),
          el('th', { text: 'Terakhir Seen' }),
          el('th', { class: 'nowrap', text: 'Rule' }),
          el('th', { class: 'nowrap', text: 'Pesan' }),
          el('th', { class: 'actions', text: 'Aksi' })
        ])
      ]),
      el('tbody', {}, rows.map(deviceRow))
    ])
  ]);
}

function deviceRow(d) {
  return el('tr', {}, [
    el('td', {}, [
      el('div', { class: 'cell-strong', text: d.name || d.device_code }),
      el('div', { class: 'cell-sub mono', text: d.device_code })
    ]),
    el('td', { class: 'nowrap' }, d.pretty_phone
      ? el('span', { class: 'mono', text: d.pretty_phone })
      : el('span', { class: 'badge badge-muted', text: 'belum diisi' })),
    el('td', { class: 'nowrap' }, [
      statusBadge(d.status),
      d.gateway_status_note
        ? el('div', { class: 'cell-sub', text: truncate(d.gateway_status_note, 40) })
        : null
    ]),
    el('td', { class: 'nowrap' }, [
      el('div', { class: 'cell-sub', text: d.last_seen_at ? fmtAgo(d.last_seen_at) : 'belum pernah' }),
      d.last_seen_at ? el('div', { class: 'cell-sub', text: fmtShort(d.last_seen_at) }) : null
    ]),
    el('td', { class: 'nowrap', text: fmtNum(d.active_replies || 0) }),
    el('td', { class: 'nowrap', text: fmtNum(d.message_count || 0) }),
    el('td', { class: 'actions' }, [
      deviceActionBtn('QR', 'qr', d, showQr),
      deviceActionBtn('Rule', 'bot', d, openReplyList),
      deviceActionBtn('Edit', 'edit', d, openEditDevice),
      deviceActionBtn('Restart', 'refresh', d, restartDevice),
      deviceActionBtn('Hapus', 'trash', d, deleteDevice)
    ])
  ]);
}

function deviceActionBtn(label, iconName, d, handler) {
  const btn = el('button', {
    class: 'btn btn-sm' + (iconName === 'trash' ? ' btn-danger' : ''),
    type: 'button',
    title: label,
    onclick: function () { handler(d); }
  }, [icon(iconName, 13), label]);
  return btn;
}

/* ---------------------------------------------------------------- modal -- */

function openAddDevice() {
  const code = $id('mAdCode');
  const name = $id('mAdName');
  code.value = '';
  name.value = '';
  $id('mAdPhone').value = '';
  Modal.open('modalAddDevice');
}

/**
 * Pasang handler modal. Aman dipanggil lebih dari sekali.
 * Element markup modal ada di app.html; kalau halaman ini dirender
 * di luar app (mis. smoke test), element tidak ada dan kita lewati saja.
 */
function wireDeviceModals() {
  const need = ['mAdSubmit', 'mEdSubmit', 'qrRefresh', 'mRySubmit']
    .map(function (id) { return $id(id); });
  if (need.some(function (n) { return !n; })) {
    console.warn('[devices] markup modal tidak ditemukan, handler dilewati');
    return;
  }

  /* ---- tambah device ---- */
  $id('mAdSubmit').addEventListener('click', function () {
    const btn = this;
    let code = val('mAdCode');
    const name = val('mAdName');

    if (!name) {
      Toast.warn('Nama tampilan wajib diisi.');
      $id('mAdName').focus();
      return;
    }
    if (!code) {
      // Device code dibuat otomatis: device_<epoch> seperti format lama
      code = 'device_' + Date.now();
      $id('mAdCode').value = code;
    }

    btn.disabled = true;
    Api.createDevice(code, name, val('mAdPhone'))
      .then(function (d) {
        Modal.close('modalAddDevice');
        Toast.ok('Device "' + d.name + '" dibuat. Menunggu Node.js memproses.');
        return loadDevices(true).then(function () {
          PageDevices.refresh();
          // Buka QR otomatis supaya user tinggal scan
          setTimeout(function () { showQr(d); }, 700);
        });
      })
      .catch(function (err) {
        btn.disabled = false;
        if (err instanceof ApiError && err.fields) {
          if (err.fields.device_code) {
            Toast.error('Device code tidak valid: ' + err.fieldText('device_code'));
          } else if (err.fields.name) {
            Toast.error('Nama tidak valid: ' + err.fieldText('name'));
          } else {
            Toast.error(err.message);
          }
        } else {
          Toast.apiError(err);
        }
      });
  });

  /* ---- edit device ---- */
  $id('mEdSubmit').addEventListener('click', function () {
    const btn = this;
    const id = $id('modalEditDevice').getAttribute('data-id');
    const patch = {
      name: val('mEdName'),
      phone_number: val('mEdPhone'),
      notes: val('mEdNotes')
    };

    btn.disabled = true;
    Api.updateDevice(id, patch)
      .then(function () {
        Modal.close('modalEditDevice');
        Toast.ok('Device diperbarui.');
        loadDevices(true);
        PageDevices.refresh();
      })
      .catch(function (err) {
        btn.disabled = false;
        Toast.apiError(err);
      });
  });

  /* ---- refresh QR ---- */
  $id('qrRefresh').addEventListener('click', function () {
    const id = $id('modalQr').getAttribute('data-id');
    loadQr(id);
  });

  /* ---- rule reply ---- */
  $id('mRySubmit').addEventListener('click', function () {
    const btn = this;
    const deviceId = $id('mRyDeviceId').value;
    const ruleId = $id('mRyId').value;
    const payload = {
      keyword: val('mRyKeyword'),
      reply_text: $id('mRyText').value,
      match_type: val('mRyMatch'),
      time_start: val('mRyStart'),
      time_end: val('mRyEnd'),
      priority: parseInt(val('mRyPriority') || '100', 10),
      is_active: $id('mRyActive').checked
    };

    if (!payload.keyword) {
      Toast.warn('Keyword wajib diisi.');
      $id('mRyKeyword').focus();
      return;
    }
    if (!payload.reply_text.trim()) {
      Toast.warn('Isi balasan wajib diisi.');
      $id('mRyText').focus();
      return;
    }

    btn.disabled = true;
    const p = ruleId
      ? Api.updateReply(ruleId, payload)
      : Api.createReply(deviceId, payload);

    p.then(function () {
      Modal.close('modalReply');
      Toast.ok('Rule disimpan.');
      PageDevices.refresh();
    }).catch(function (err) {
      btn.disabled = false;
      if (err instanceof ApiError && err.fields) {
        const f = err.fields;
        if (f.time_start || f.time_end) {
          Toast.error('Format jam harus HH:MM, contoh 08:00 atau 22:30.');
        } else if (f.match_type) {
          Toast.error('Tipe pencocokan tidak valid.');
        } else {
          Toast.error(err.message);
        }
      } else {
        Toast.apiError(err);
      }
    });
  });
}

/* --------------------------------------------------------------- aksi --- */

function openEditDevice(d) {
  const m = $id('modalEditDevice');
  m.setAttribute('data-id', d.id);
  $id('mEdName').value = d.name || '';
  $id('mEdPhone').value = d.phone_number || '';
  $id('mEdNotes').value = d.notes || '';
  $id('mEdSubmit').disabled = false;
  Modal.open('modalEditDevice');
}

function showQr(d) {
  const m = $id('modalQr');
  m.setAttribute('data-id', d.id);
  loadQr(d.id);
  Modal.open('modalQr');

  // Buat link QR tanpa session supaya bisa dibuka di HP / window lain.
  Api.deviceQrLink(d.id).then(function (r) {
    const box = $id('qrShareBox');
    if (!box) return;
    box.innerHTML = '';

    const input = el('input', {
      type: 'text', readonly: true, value: r.url,
      style: 'font-family:var(--mono);font-size:.76rem'
    });

    box.appendChild(el('div', { class: 'form-row' }, [
      el('label', { text: 'Link QR (bisa dibuka di HP)' }),
      el('div', { style: 'display:flex;gap:6px' }, [
        el('div', { style: 'flex:1' }, [input]),
        el('button', {
          class: 'btn', type: 'button', title: 'Salin link',
          onclick: function () {
            copyText(r.url).then(function () { Toast.ok('Link disalin.'); })
              .catch(function () { Toast.error('Gagal menyalin.'); });
          }
        }, [icon('copy', 14)]),
        el('a', {
          class: 'btn btn-primary', href: r.url, target: '_blank',
          title: 'Buka di jendela baru'
        }, [icon('qr', 14), 'Buka'])
      ]),
      el('div', { class: 'help', text: r.note })
    ]));
  }).catch(function (err) {
    Toast.apiError(err);
  });
}

function loadQr(deviceId) {
  const box = $id('qrBody');
  renderInto(box, loadingState('Mengambil QR dari Node.js...'));

  const tick = function () {
    Api.deviceQr(deviceId).then(function (r) {
      if (!r || !r.qr) {
        renderInto(box, el('div', { class: 'qr-center' }, [
          el('div', { class: 'alert alert-warn' }, [
            el('strong', { text: 'QR belum tersedia. ' }),
            'Node.js akan mengirim QR saat device sedang diinisialisasi. ' +
            'Kalau menunggu lama, cek apakah Node.js di VPS sedang jalan.'
          ]),
          el('div', { class: 'cell-sub', style: 'margin-top:10px', text: 'Status: ' + (r && r.status ? r.status : '-') })
        ]));
        return;
      }

      renderInto(box, el('div', { class: 'qr-center' }, [
        el('div', { class: 'qr-box' }, [
          el('img', { src: r.qr, alt: 'QR Code WhatsApp' })
        ]),
        el('div', { style: 'margin-top:14px' }, [
          el('strong', { text: 'WhatsApp → Settings → Linked Devices' }),
          el('div', { class: 'cell-sub', style: 'margin-top:4px', text: 'Pilih "Link a Device" lalu scan QR ini.' })
        ]),
        el('div', { class: 'cell-sub', style: 'margin-top:8px',
          text: 'Status: ' + (r.status || '-') + (r.qr_updated_at ? ' · QR dibuat ' + fmtAgo(r.qr_updated_at) : '') })
      ]));
    }).catch(function (err) {
      renderInto(box, errorState(err, function () { loadQr(deviceId); }));
    });
  };

  tick();
  // QR WA expire cepat (~20 detik), jadi poll While modal terbuka
  return startPolling(function () {
    const m = $id('modalQr');
    if (!m.classList.contains('open')) throw new Error('closed');
    return Api.deviceQr(deviceId);
  }, 5000);
}

function restartDevice(d) {
  confirmDialog({
    title: 'Restart device "' + d.name + '"?',
    body: 'Node.js akan menutup sesi dan membuka ulang koneksi WhatsApp. Device mungkin perlu scan QR lagi.',
    okText: 'Restart'
  }).then(function (yes) {
    if (!yes) return;
    Api.restartDevice(d.id).then(function (r) {
      Toast.ok(r.message || 'Perintah restart diantrikan.');
    }).catch(Toast.apiError);
  });
}

function deleteDevice(d) {
  confirmDialog({
    title: 'Hapus device "' + d.name + '"?',
    body: el('div', {}, [
      el('p', { text: 'Node akan logout dari WhatsApp dan menghapus folder session di VPS.' }),
      el('p', { style: 'margin-top:10px;color:var(--warn)' }, [
        'Riwayat pesan TIDAK ikut terhapus.',
        ' Kontak juga tetap tersimpan.'
      ])
    ]),
    okText: 'Hapus Device'
  }).then(function (yes) {
    if (!yes) return;
    Api.deleteDevice(d.id).then(function () {
      Toast.ok('Device dihapus.');
      loadDevices(true);
      PageDevices.refresh();
    }).catch(Toast.apiError);
  });
}

/* -------------------------------------------------------- daftar rule --- */

function openReplyList(d) {
  const box = el('div', { id: 'replyListModal' });

  const addBtn = el('button', {
    class: 'btn btn-primary btn-sm', type: 'button',
    onclick: function () { openReplyForm(d, null); }
  }, [icon('plus', 13), 'Tambah Rule']);

  buildModal({
    id: 'replyListModal',
    title: 'Balasan Otomatis - ' + d.name,
    body: box,
    footer: [addBtn, el('button', {
      class: 'btn', type: 'button',
      onclick: function () { Modal.close('replyListModal'); }
    }, 'Tutup')]
  });

  Modal.open('replyListModal');
  renderReplyList(d, box);
}

function renderReplyList(d, box) {
  renderInto(box, loadingState('Memuat rule...'));

  Api.replies(d.id).then(function (rules) {
    if (!rules.length) {
      renderInto(box, emptyState('Belum ada rule',
        'Tambahkan rule agar bot membalas otomatis saat pesan cocok.', 'bot'));
      return;
    }

    const rows = rules.map(function (r) {
      const hit = r.hit_count > 0
        ? el('span', { class: 'badge badge-muted', text: fmtNum(r.hit_count) + 'x kena' })
        : null;

      return el('tr', {}, [
        el('td', {}, [
          el('div', { class: 'cell-strong', text: r.keyword }),
          el('div', { class: 'cell-sub', text: truncate(r.reply_text, 60) })
        ]),
        el('td', { class: 'nowrap' }, [
          el('span', {
            class: 'badge ' + (r.match_type === 'exact' ? 'badge-info' : 'badge-ok'),
            text: r.match_type === 'exact' ? 'sama persis' : 'mengandung'
          })
        ]),
        el('td', { class: 'nowrap mono', text: fmtTime(r.time_start) + ' - ' + fmtTime(r.time_end) }),
        el('td', { class: 'nowrap', text: fmtNum(r.priority) }),
        el('td', { class: 'nowrap' }, [
          el('span', { class: 'badge ' + (r.is_active ? 'badge-ok' : 'badge-muted'),
            text: r.is_active ? 'aktif' : 'nonaktif' }),
          hit ? el('div', { style: 'margin-top:4px' }, [hit]) : null
        ]),
        el('td', { class: 'actions' }, [
          el('button', {
            class: 'btn btn-sm', type: 'button', title: 'Aktif/nonaktif',
            onclick: function () {
              Api.toggleReply(r.id).then(function () { renderReplyList(d, box); })
                .catch(Toast.apiError);
            }
          }, [icon(r.is_active ? 'x' : 'check', 13)]),
          el('button', {
            class: 'btn btn-sm', type: 'button', title: 'Edit',
            onclick: function () { openReplyForm(d, r); }
          }, [icon('edit', 13)]),
          el('button', {
            class: 'btn btn-sm btn-danger', type: 'button', title: 'Hapus',
            onclick: function () {
              confirmDialog({
                title: 'Hapus rule "' + r.keyword + '"?',
                body: 'Bot tidak akan lagi membalas pesan yang cocok dengan keyword ini.',
                okText: 'Hapus'
              }).then(function (yes) {
                if (!yes) return;
                Api.deleteReply(r.id).then(function () {
                  Toast.ok('Rule dihapus.');
                  renderReplyList(d, box);
                }).catch(Toast.apiError);
              });
            }
          }, [icon('trash', 13)])
        ])
      ]);
    });

    renderInto(box, el('div', { class: 'table-wrap' }, [
      el('table', {}, [
        el('thead', {}, [
          el('tr', {}, [
            el('th', { text: 'Keyword / Balasan' }),
            el('th', { text: 'Tipe' }),
            el('th', { text: 'Jam' }),
            el('th', { text: 'Prioritas' }),
            el('th', { text: 'Status' }),
            el('th', { class: 'actions', text: 'Aksi' })
          ])
        ]),
        el('tbody', {}, rows)
      ])
    ]));
  }).catch(function (err) {
    renderInto(box, errorState(err, function () { renderReplyList(d, box); }));
  });
}

function openReplyForm(d, rule) {
  $id('mRyId').value = rule ? rule.id : '';
  $id('mRyDeviceId').value = d.id;
  $id('mRyKeyword').value = rule ? rule.keyword : '';
  $id('mRyText').value = rule ? rule.reply_text : '';
  $id('mRyMatch').value = rule ? rule.match_type : 'exact';
  $id('mRyStart').value = rule ? fmtTime(rule.time_start) : '00:00';
  $id('mRyEnd').value = rule ? fmtTime(rule.time_end) : '23:59';
  $id('mRyPriority').value = rule ? rule.priority : 100;
  $id('mRyActive').checked = rule ? !!Number(rule.is_active) : true;
  $id('mRySubmit').disabled = false;
  $id('mRyTitle').textContent = (rule ? 'Edit Rule' : 'Tambah Rule') + ' - ' + d.name;

  Modal.open('modalReply');
}