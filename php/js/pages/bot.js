/* =============================================================================
   Halaman: WA Bot

   Dua jalur jawaban, satu halaman:

   1. AI Bot     - Gemini menjawab berdasarkan rule yang ditulis operator.
                   Dicoba lebih dulu untuk chat pribadi.
   2. Rule Manual- keyword dicocokkan, seperti sebelumnya.

   AI menang dulu, rule manual jadi cadangan. Kalau AI dimatikan atau gagal,
   rule manual langsung berlaku lagi tanpa perubahan apa pun.

   Dua kartu, bukan tab. Tab menyembunyikan isi sampai diklik, dan operator
   sering lupa AI sedang mati karena tidak aktif melihatnya.

   Aturan yang dijaga di halaman ini:
   1. Semua data - rule dan AI alike - mengikuti device yang dipilih di
      dropdown. Device yang dipilih menentukan daftar yang tampil, device
      yang dipakai saat simpan, dan kunci Gemini yang jadi sumber biaya.
   2. Daftar dirender ulang dari server setelah setiap perubahan, jadi
      tampilan selalu sama dengan data yang tersimpan.
   ========================================================================== */

const PageBot = {
  title: 'WA Bot',
  sub: 'AI menjawab otomatis, rule manual jadi cadangan',

  deviceId: '',
  devices: [],
  editing: null,

  async render() {
    PageBot.devices = await loadDevices(true);
    if (!PageBot.deviceId && PageBot.devices.length) {
      PageBot.deviceId = String(PageBot.devices[0].id);
    }

    return {
      node: el('div', {}, [
        aiCard(),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('div', {}, [
              el('h3', { text: 'Rule Manual' }),
              el('div', { class: 'sub', id: 'botCount', text: '' })
            ]),
            el('div', { class: 'spacer' }),
            botDeviceSelect(),
            el('button', {
              class: 'btn btn-primary btn-sm', type: 'button',
              onclick: function () { PageBot.openForm(null); }
            }, [icon('plus', 13), 'Tambah Rule'])
          ]),
          el('div', { id: 'botForm' }),
          el('div', { id: 'botList' }, [loadingState('Memuat rule...')])
        ])
      ]),
      ctx: {},
      mount: function () { PageBot.load(); }
    };
  },

/** Muat ulang daftar rule untuk device yang dipilih. */
  load: function () {
    PageBot.loadAi();
    const list = $id('botList');
    if (!list) return;

    if (!PageBot.deviceId) {
      renderInto(list, emptyState('Belum ada device',
        'Tambahkan device dulu di halaman Device, lalu kembali ke sini.', 'device'));
      return;
    }

    renderInto(list, loadingState('Memuat rule...'));

    Api.replies(PageBot.deviceId).then(function (r) {
      const rules = Array.isArray(r) ? r : ((r && r.items) || []);
      const cnt = $id('botCount');
      if (cnt) {
        const active = rules.filter(function (x) { return Number(x.is_active) === 1; }).length;
        cnt.textContent = fmtNum(rules.length) + ' rule · ' + fmtNum(active) + ' aktif';
      }

      if (!rules.length) {
        renderInto(list, emptyState('Belum ada rule',
          'Tambahkan rule agar bot membalas otomatis saat pesan cocok.', 'bot'));
        return;
      }

      renderInto(list, el('div', { class: 'table-wrap' }, [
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
          el('tbody', {}, rules.map(botRuleRow))
        ])
      ]));
    }).catch(function (err) {
      renderInto(list, errorState(err, PageBot.load));
    });
  },

  /** Buka form tambah (rule = null) atau edit. */
  openForm: function (rule) {
    PageBot.editing = rule || null;
    const box = $id('botForm');
    if (!box) return;

    const isActive = rule ? !!Number(rule.is_active) : true;
    const keyword = el('input', {
      type: 'text', id: 'botKeyword', maxlength: '191', placeholder: 'ping',
      value: rule ? rule.keyword : ''
    });
    const match = el('select', { id: 'botMatch' }, [
      el('option', { value: 'exact', text: 'Sama persis', selected: !rule || rule.match_type === 'exact' }),
      el('option', { value: 'contains', text: 'Mengandung', selected: !!rule && rule.match_type === 'contains' })
    ]);
    const reply = el('textarea', { id: 'botText', rows: '3', placeholder: 'pong dari gateway' },
      [rule ? rule.reply_text : '']);
    const start = el('input', { type: 'time', id: 'botStart', value: rule ? fmtTime(rule.time_start) : '00:00' });
    const end = el('input', { type: 'time', id: 'botEnd', value: rule ? fmtTime(rule.time_end) : '23:59' });
    const prio = el('input', { type: 'number', id: 'botPriority', min: '1', max: '999', value: rule ? String(rule.priority) : '100' });
    const active = el('input', { type: 'checkbox', id: 'botActive', checked: isActive });

    box.replaceChildren(el('div', { class: 'card', style: 'margin:12px 0' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: rule ? 'Edit Rule' : 'Tambah Rule' })
      ]),
      el('div', { class: 'form-row' }, [
        el('div', { class: 'grow' }, [el('label', { for: 'botKeyword', text: 'Keyword *' }), keyword]),
        el('div', { style: 'min-width:170px' }, [el('label', { for: 'botMatch', text: 'Tipe pencocokan' }), match])
      ]),
      el('div', { style: 'margin-top:10px' }, [
        el('label', { for: 'botText', text: 'Balasan *' }), reply
      ]),
      el('div', { class: 'form-row', style: 'margin-top:10px' }, [
        el('div', {}, [el('label', { for: 'botStart', text: 'Jam mulai' }), start]),
        el('div', {}, [el('label', { for: 'botEnd', text: 'Jam selesai' }), end]),
        el('div', {}, [el('label', { for: 'botPriority', text: 'Prioritas' }), prio]),
        el('label', { style: 'align-self:end;display:flex;gap:6px;align-items:center' }, [active, 'Aktif'])
      ]),
      el('div', { class: 'chips', style: 'margin-top:14px;justify-content:flex-end' }, [
        el('button', {
          class: 'btn', type: 'button',
          onclick: function () { PageBot.closeForm(); }
        }, 'Batal'),
        el('button', {
          class: 'btn btn-primary', type: 'button', id: 'botSubmit',
          onclick: function () { PageBot.save(this); }
        }, 'Simpan Rule')
      ])
    ]));

    keyword.focus();
  },

  closeForm: function () {
    PageBot.editing = null;
    const box = $id('botForm');
    if (box) box.replaceChildren();
  },

  /** Validasi di sisi klien dulu, sisanya dicek server. */
  save: function (btn) {
    const keyword = $id('botKeyword').value.trim();
    const text = $id('botText').value;

    if (!keyword) {
      Toast.warn('Keyword wajib diisi.');
      $id('botKeyword').focus();
      return;
    }
    if (!text.trim()) {
      Toast.warn('Isi balasan wajib diisi.');
      $id('botText').focus();
      return;
    }

    const payload = {
      keyword: keyword,
      reply_text: text,
      match_type: $id('botMatch').value,
      time_start: $id('botStart').value || '00:00',
      time_end: $id('botEnd').value || '23:59',
      priority: parseInt($id('botPriority').value || '100', 10),
      is_active: $id('botActive').checked
    };

    btn.disabled = true;
    const rule = PageBot.editing;
    const req = rule
      ? Api.updateReply(rule.id, payload)
      : Api.createReply(PageBot.deviceId, payload);

    req.then(function () {
      Toast.ok('Rule disimpan.');
      PageBot.closeForm();
      PageBot.load();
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
  }
};

/**
 * Kartu AI. Berdiri sendiri di atas kartu rule manual.
 *
 * Isinya sengaja menampilkan alasan ketika AI tidak bisa jalan
 * (no_owner, no_api_key). Tanpa itu, operator sees AI aktif di toggle tapi
 * bot tidak menjawab, dan tidak ada yang bisa ditebak penyebabnya.
 */
function aiCard() {
const enabled = el('input', { type: 'checkbox', id: 'aiEnabled' });
const rule = el('textarea', {
  id: 'aiRule', rows: '4', maxlength: '4000',
  placeholder: 'Kamu adalah admin toko kami. Jawab dalam Bahasa Indonesia, singkat, dan ramah. '
    + 'Buka jam 09.00 sampai 21.00.'
});
const info = el('div', { class: 'sub', id: 'aiInfo', text: '' });
const warn = el('div', { id: 'aiWarn' });

return el('div', { class: 'card' }, [
  el('div', { class: 'card-head' }, [
    el('div', {}, [
      el('h3', { text: 'AI Bot' }),
      el('div', { class: 'sub', text: 'Gemini menjawab lebih dulu, hanya di chat pribadi' })
    ])
  ]),
  el('div', { class: 'form-row' }, [
    el('label', { style: 'align-self:center;display:flex;gap:6px;align-items:center' },
      [enabled, 'Aktifkan AI untuk device ini'])
  ]),
  el('div', { style: 'margin-top:10px' }, [
    el('label', { for: 'aiRule', text: 'Rule untuk AI *' }), rule
  ]),
  el('div', { style: 'margin-top:8px' }, [info, warn]),
  el('div', { class: 'chips', style: 'margin-top:14px;justify-content:flex-end' }, [
    el('button', {
      class: 'btn btn-primary', type: 'button', id: 'aiSave',
      onclick: function () { PageBot.saveAi(this); }
    }, 'Simpan AI')
  ])
]);
}

/** Ambil konfigurasi AI device terpilih dan isi formnya. */
PageBot.loadAi = function () {
  const info = $id('aiInfo');
  if (!info) return;

  if (!PageBot.deviceId) {
    info.textContent = '';
    renderInto($id('aiWarn'), '');
    return;
  }

  const me = WagwStore.user || {};
  const device = PageBot.devices.filter(function (d) {
    return String(d.id) === String(PageBot.deviceId);
  })[0];

  renderInto($id('aiWarn'), '');

  Api.aiBot(PageBot.deviceId).then(function (data) {
    const on = $id('aiEnabled');
    const txt = $id('aiRule');
    if (on) on.checked = !!data.ai_enabled;
    if (txt) txt.value = data.ai_instruction || '';

    info.textContent = 'Model ' + (data.ai_model || '-')
      + ' · ' + fmtNum(data.hit_count || 0) + ' balasan'
      + (data.last_used_at ? ' · terakhir ' + fmtDateTime(data.last_used_at) : ' · belum pernah dipakai');

    // Peringatan dihitung di sini, bukan di server, supaya tetap tampil
    // walau operator belum pernah menyimpan apa pun.
    const pesan = aiWarning(me, device, data);
    if (pesan) renderInto($id('aiWarn'), pesan);
  }).catch(function (err) {
    info.textContent = '';
    renderInto($id('aiWarn'), errorState(err, PageBot.loadAi));
  });
};

/**
   * Alasan AI tidak akan berjalan, atau null kalau tidak ada masalah.
   *
   * Urutannya dari yang paling sering dan paling mudah diperbaiki: kunci
   * belum diisi lebih sering daripada device yang belum punya pemilik.
   */
function aiWarning(me, device, data) {
  if (!device) return null;
  if (!me.gemini_key_set) {
    return el('div', { class: 'alert alert-warn', style: 'margin-top:8px;margin-bottom:0' },
      ['Kunci Gemini belum diisi. Isi di halaman Pengaturan - Akun; tanpa itu AI tidak akan menjawab.']);
  }
  if (data && !data.ai_enabled) {
    return el('div', { class: 'alert alert-info', style: 'margin-top:8px;margin-bottom:0' },
      ['AI sedang nonaktif untuk device ini. Bot hanya memakai rule manual.']);
  }
return null;
  }

PageBot.saveAi = function (btn) {
  const enabled = $id('aiEnabled');
  const rule = $id('aiRule');
  const payload = {
    ai_enabled: enabled.checked,
    ai_instruction: rule.value
};

if (!payload.ai_enabled && !payload.ai_instruction.trim()) {
  // Mematikan tanpa rule bukan kesalahan, tapi diam-diam menyimpan rule
  // kosong bisa membingungkan saat AI dinyalakan lagi nanti.
  Toast.warn('Rule AI masih kosong. Isi dulu kalau mau AI menyala.');
  rule.focus();
  return;
}

btn.disabled = true;
Api.saveAiBot(PageBot.deviceId, payload).then(function () {
  Toast.ok('Pengaturan AI disimpan.');
  btn.disabled = false;
  PageBot.loadAi();
}).catch(function (err) {
  btn.disabled = false;
  Toast.apiError(err);
});
}

/** Dropdown pilih device. Ganti device menutup form dan memuat ulang daftar. */
function botDeviceSelect() {
  return el('select', {
    id: 'botDevice',
    'aria-label': 'Pilih device',
    onchange: function () {
      PageBot.deviceId = this.value;
      PageBot.closeForm();
      PageBot.load();
    }
  }, PageBot.devices.map(function (d) {
    return el('option', {
      value: String(d.id),
      text: d.name + ' (' + d.device_code + ')',
      selected: String(d.id) === String(PageBot.deviceId)
    });
  }));
}

/** Satu baris rule: keyword, tipe, jam, prioritas, status, dan aksi. */
function botRuleRow(r) {
  const hits = Number(r.hit_count || 0);
  const active = Number(r.is_active) === 1;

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
    el('td', { class: 'nowrap', text: fmtNum(r.priority || 0) }),
    el('td', { class: 'nowrap' }, [
      el('span', { class: 'badge ' + (active ? 'badge-ok' : 'badge-muted'), text: active ? 'aktif' : 'nonaktif' }),
      hits > 0 ? el('div', { style: 'margin-top:4px' }, [
        el('span', { class: 'badge badge-muted', text: fmtNum(hits) + 'x kena' })
      ]) : null
    ]),
    el('td', { class: 'actions' }, [
      el('button', {
        class: 'btn btn-sm', type: 'button', title: active ? 'Nonaktifkan' : 'Aktifkan',
        onclick: function () {
          Api.toggleReply(r.id).then(function () { PageBot.load(); }).catch(Toast.apiError);
        }
      }, [icon(active ? 'x' : 'check', 13)]),
      el('button', {
        class: 'btn btn-sm', type: 'button', title: 'Edit',
        onclick: function () { PageBot.openForm(r); }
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
              PageBot.load();
            }).catch(Toast.apiError);
          });
        }
      }, [icon('trash', 13)])
    ])
  ]);
}
