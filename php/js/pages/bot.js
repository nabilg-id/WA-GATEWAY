/* =============================================================================
   Halaman: Bot Auto Reply

   Dua jalur jawaban, satu halaman:

   1. AI Bot     - Gemini menjawab berdasarkan rule yang ditulis operator.
                   Dicoba lebih dulu untuk chat pribadi.
   2. Rule Manual- keyword dicocokkan, seperti sebelumnya.

   AI menang dulu, rule manual jadi cadangan. Kalau AI dimatikan atau gagal,
   rule manual langsung berlaku lagi tanpa perubahan apa pun.

   Tiga kartu statistik: Rule AI, Rule Manual, Total Rule.
   Dua button: Buat Rule, List Rule (Yg Sudah Pernah Di Buat).
   Riwayat feedback di bawah.

   Aturan yang dijaga di halaman ini:
   1. Semua data - rule dan AI alike - mengikuti device yang dipilih di
      dropdown. Device yang dipilih menentukan daftar yang tampil, device
      yang dipakai saat simpan, dan kunci Gemini yang jadi sumber biaya.
   2. Daftar dirender ulang dari server setelah setiap perubahan, jadi
      tampilan selalu sama dengan data yang tersimpan.
   ========================================================================== */

const PageBot = {
  title: 'Bot Auto Reply',
  sub: 'AI dan rule manual untuk jawaban otomatis',

  deviceId: '',
  devices: [],
  editing: null,

  async render() {
    PageBot.devices = await loadDevices(true);
    if (!PageBot.deviceId && PageBot.devices.length) {
      PageBot.deviceId = String(PageBot.devices[0].id);
    }

    setHeadActions(null);

    return {
      node: el('div', {}, [
        el('div', { id: 'botStats' }, botStatsGrid({ ai: 0, manual: 0, total: 0 })),
        el('div', { class: 'page-action', style: 'gap:12px; flex-wrap:wrap; align-items:center' }, [
          el('button', {
            class: 'btn btn-primary', type: 'button',
            onclick: function () { PageBot.openRuleModal(); }
          }, [icon('plus', 15), 'Buat Rule']),
          el('button', {
            class: 'btn', type: 'button',
            onclick: function () { Modal.open('modalRuleList'); PageBot.loadRuleList(); }
          }, [icon('list', 15), 'List Rule'])
        ]),
        aiCard(),
        el('div', { class: 'card', id: 'ruleListCard', style: 'display:none' }, [
          el('div', { class: 'card-head' }, [
            el('div', {}, [
              el('h3', { text: 'Daftar Rule' }),
              el('div', { class: 'sub', id: 'botCount', text: '' })
            ]),
            el('div', { class: 'spacer' }),
            botDeviceSelect()
          ]),
          el('div', { id: 'botList' }, [loadingState('Memuat rule...')])
        ])
      ]),
      ctx: {},
      mount: function () { PageBot.load(); }
    };
  },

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

      const aiRules = rules.filter(function (x) { return x.type === 'ai'; });
      const manualRules = rules.filter(function (x) { return x.type === 'manual'; });
      const stats = $id('botStats');
      if (stats) {
        clear(stats);
        stats.appendChild(botStatsGrid({ ai: aiRules.length, manual: manualRules.length, total: rules.length }));
      }

      if (!rules.length) {
        renderInto(list, emptyState('Belum ada rule',
          'Tambahkan rule agar bot membalas otomatis saat pesan cocok.', 'bot'));
        return;
      }

      renderInto(list, el('div', { class: 'table-wrap' }, [
        el('table', { class: 'table-stack' }, [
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
  }
};

function botStatsGrid(q) {
  const s = q || {};
  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Rule AI', s.ai || 0, '', 'bot', ''),
    statCard('Rule Manual', s.manual || 0, '', 'bot', ''),
    statCard('Total Rule', s.total || 0, '', 'bot', '')
  ]);
}

function botRuleRow(r) {
  return el('tr', {}, [
    el('td', { 'data-label': 'Keyword / Balasan' },
      el('div', { class: 'cell-sub', text: truncate((r.keyword || r.answer || ''), 60) })),
    el('td', { 'data-label': 'Tipe' }, el('span', { class: 'badge', text: r.type || '-' })),
    el('td', { 'data-label': 'Jam' }, r.time_start ? r.time_start + ' - ' + r.time_end : '24 jam'),
    el('td', { 'data-label': 'Prioritas' }, r.priority || 0),
    el('td', { 'data-label': 'Status' }, [
      el('span', { class: 'badge ' + (r.is_active ? 'accent' : ''),
        text: r.is_active ? 'Aktif' : 'Nonaktif' })
    ]),
    el('td', { class: 'actions' }, [
      el('button', { class: 'btn btn-sm', type: 'button',
        onclick: function () { PageBot.openForm(r); }
      }, 'Edit'),
      el('button', { class: 'btn btn-sm', type: 'button',
        onclick: function () { PageBot.deleteRule(r.id); }
      }, 'Hapus')
    ])
  ]);
}

function aiCard() {
  return el('div', { class: 'card' }, [
    el('div', { class: 'card-head' }, [
      el('div', {}, [
        el('h3', { text: 'Konfigurasi AI' }),
        el('div', { class: 'sub', text: 'Atur sistem prompt dan kunci Gemini' })
      ]),
      el('div', { class: 'spacer' }),
      botDeviceSelect()
    ]),
    el('div', { id: 'aiSettings', style: 'padding:14px' }, [loadingState('Memuat...')])
  ]);
}

function botDeviceSelect() {
  return el('select', {
    style: 'width:200px',
    onchange: function (e) {
      PageBot.deviceId = this.value;
      PageBot.load();
    }
  }, PageBot.devices.map(function (d) {
    return el('option', {
      value: d.id,
      text: d.name + ' (' + (d.pretty_phone || d.device_code) + ')',
      selected: String(d.id) === PageBot.deviceId
    });
  }));
}

PageBot.loadAi = function () {
  if (!PageBot.deviceId) return;
  const settings = $id('aiSettings');
  if (!settings) return;

  Api.aiBot(PageBot.deviceId).then(function (data) {
    const config = data || {};
    renderInto(settings, el('div', {}, [
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Sistem Prompt' }),
        el('textarea', {
          id: 'aiPrompt',
          placeholder: 'Tulis instruksi untuk AI...',
          style: 'min-height:100px',
          text: config.system_prompt || ''
        })
      ]),
      el('div', { class: 'chips' }, [
        el('button', { class: 'btn btn-primary', type: 'button',
          onclick: function () { PageBot.saveAi(); }
        }, 'Simpan'),
        el('button', { class: 'btn', type: 'button',
          onclick: function () { PageBot.loadAi(); }
        }, 'Batal')
      ])
    ]));
  }).catch(function (err) {
    renderInto(settings, errorState(err, PageBot.loadAi));
  });
}

PageBot.saveAi = function () {
  const prompt = val('aiPrompt');
  Api.saveAiBot(PageBot.deviceId, { system_prompt: prompt })
    .then(function () {
      Toast.ok('Konfigurasi AI disimpan.');
      PageBot.loadAi();
    })
    .catch(Toast.apiError);
}

PageBot.openForm = function (rule) {
  const form = $id('botForm');
  if (!form) return;
  renderInto(form, rule ? botEditForm(rule) : botNewForm());
}

function botNewForm() {
  return el('div', { class: 'form-row' }, [
    el('label', { text: 'Keyword' }),
    el('input', { type: 'text', id: 'botKeyword', placeholder: 'kata kunci untuk dicocokkan' }),
    el('label', { text: 'Balasan' }),
    el('textarea', { id: 'botAnswer', placeholder: 'apa yang dibalas bot' }),
    el('div', { class: 'chips' }, [
      el('button', { class: 'btn btn-primary', type: 'button',
        onclick: function () { PageBot.saveRule(null); }
      }, 'Simpan'),
      el('button', { class: 'btn', type: 'button',
        onclick: function () { clear($id('botForm')); }
      }, 'Batal')
    ])
  ]);
}

function botEditForm(rule) {
  return el('div', { class: 'form-row' }, [
    el('label', { text: 'Keyword' }),
    el('input', { type: 'text', id: 'botKeyword', value: rule.keyword || '', placeholder: 'kata kunci' }),
    el('label', { text: 'Balasan' }),
    el('textarea', { id: 'botAnswer', text: rule.answer || '', placeholder: 'balasan' }),
    el('div', { class: 'chips' }, [
      el('button', { class: 'btn btn-primary', type: 'button',
        onclick: function () { PageBot.saveRule(rule.id); }
      }, 'Simpan'),
      el('button', { class: 'btn', type: 'button',
        onclick: function () { clear($id('botForm')); }
      }, 'Batal')
    ])
  ]);
}

PageBot.saveRule = function (id) {
  const keyword = val('botKeyword');
  const answer = val('botAnswer');

  if (!keyword || !answer) {
    Toast.warn('Keyword dan balasan harus diisi.');
    return;
  }

  const data = { keyword: keyword, answer: answer, type: 'manual' };

  if (id) {
    Api.updateReply(id, data)
      .then(function () {
        Toast.ok('Rule diperbarui.');
        clear($id('botForm'));
        PageBot.load();
      })
      .catch(Toast.apiError);
  } else {
    Api.createReply(PageBot.deviceId, data)
      .then(function () {
        Toast.ok('Rule ditambahkan.');
        clear($id('botForm'));
        PageBot.load();
      })
      .catch(Toast.apiError);
  }
}

PageBot.deleteRule = function (id) {
  confirmDialog({
    title: 'Hapus rule?',
    body: 'Rule akan dihapus dan tidak bisa dikembalikan.',
    okText: 'Hapus'
  }).then(function (yes) {
    if (!yes) return;
    Api.deleteReply(id)
      .then(function () {
        Toast.ok('Rule dihapus.');
        PageBot.load();
      })
      .catch(Toast.apiError);
  });
}

PageBot.openRuleModal = function () {
  const ruleType = $id('ruleTypeManual');
  const ruleTypeAi = $id('ruleTypeAi');
  const msg = $id('ruleMessage');
  const submit = $id('ruleSave');

  if (!ruleType || !ruleTypeAi || !msg || !submit) return;

  msg.value = '';
  ruleType.className = 'btn btn-primary';
  ruleTypeAi.className = 'btn';
  PageBot.currentRuleType = 'manual';

  ruleType.onclick = function () {
    PageBot.currentRuleType = 'manual';
    ruleType.className = 'btn btn-primary';
    ruleTypeAi.className = 'btn';
  };

  ruleTypeAi.onclick = function () {
    PageBot.currentRuleType = 'ai';
    ruleTypeAi.className = 'btn btn-primary';
    ruleType.className = 'btn';
  };

  submit.onclick = function () {
    const text = msg.value.trim();
    if (!text) {
      Toast.warn('Isi pesan dulu.');
      msg.focus();
      return;
    }
    const data = {
      keyword: text,
      answer: '',
      type: PageBot.currentRuleType || 'manual'
    };
    Api.createReply(PageBot.deviceId, data)
      .then(function () {
        Toast.ok('Rule ditambahkan.');
        Modal.close('modalCreateRule');
        PageBot.load();
      })
      .catch(Toast.apiError);
  };

  Modal.open('modalCreateRule');
  msg.focus();
};

PageBot.loadRuleList = function () {
  if (!PageBot.deviceId) return;
  const content = $id('ruleListContent');
  if (!content) return;

  renderInto(content, loadingState('Memuat...'));

  Api.replies(PageBot.deviceId).then(function (r) {
    const rules = Array.isArray(r) ? r : ((r && r.items) || []);
    if (!rules.length) {
      renderInto(content, emptyState('Belum ada rule', 'Buat rule baru untuk mulai.', 'bot'));
      return;
    }
    renderInto(content, el('div', { class: 'table-wrap' }, [
      el('table', { class: 'table-stack' }, [
        el('thead', {}, [
          el('tr', {}, [
            el('th', { text: 'Kategori' }),
            el('th', { text: 'Pesan / Rule' }),
            el('th', { text: 'Status' }),
            el('th', { class: 'actions', text: 'Aksi' })
          ])
        ]),
        el('tbody', {}, rules.map(function (r) {
          return el('tr', {}, [
            el('td', { 'data-label': 'Kategori' }, el('span', { class: 'badge', text: (r.type || 'manual').toUpperCase() })),
            el('td', { 'data-label': 'Pesan / Rule', text: truncate(r.keyword || r.answer || '', 60) }),
            el('td', { 'data-label': 'Status' }, el('span', { class: 'badge ' + (r.is_active ? 'accent' : ''), text: r.is_active ? 'Aktif' : 'Nonaktif' })),
            el('td', { class: 'actions' }, [
              el('button', { class: 'btn btn-sm', type: 'button',
                onclick: function () {
                  Api.toggleReply(r.id).then(function () {
                    Toast.ok('Status rule diubah.');
                    PageBot.loadRuleList();
                  }).catch(Toast.apiError);
                }
              }, r.is_active ? 'Nonaktifkan' : 'Aktifkan'),
              el('button', { class: 'btn btn-sm', type: 'button',
                onclick: function () {
                  if (confirm('Hapus rule ini?')) {
                    Api.deleteReply(r.id).then(function () {
                      Toast.ok('Rule dihapus.');
                      PageBot.loadRuleList();
                    }).catch(Toast.apiError);
                  }
                }
              }, 'Hapus')
            ])
          ]);
        }))
      ])
    ]));
  }).catch(function (err) {
    renderInto(content, errorState(err, PageBot.loadRuleList));
  });
};

