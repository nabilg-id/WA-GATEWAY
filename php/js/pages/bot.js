/* =============================================================================
   Halaman: Bot Auto Reply

   Dua jenis rule, satu modal:
   - Manual : keyword + balasan, cocok kalau pesan MENGANDUNG keyword.
   - AI     : kalimat rule untuk Gemini. Server menggabungkan semua rule AI
              aktif jadi satu instruksi, jadi Node tidak perlu tahu ada banyak.

   Semua data (kartu, list, riwayat, rule baru) mengikuti device yang dipilih
   di sebelah tombol. Setelah setiap perubahan data dimuat ulang dari server,
   supaya yang tampil sama dengan yang tersimpan.
   ========================================================================== */

const PageBot = {
  paging: { limit: 20, offset: 0 },
  rulePaging: { limit: 20, offset: 0, q: '' },
  title: 'Bot Auto Reply',
  sub: 'AI dan rule manual untuk jawaban otomatis',

  deviceId: '',
  devices: [],
  manual: [],
  ai: [],
  historyItems: [],
  filterQuery: '',
  filterCat: '',
  ruleType: 'manual',
  editingRule: null,

  async render() {
    const curUser = (typeof WagwStore !== 'undefined' && WagwStore.user) || {};
    const hasPro = !!(curUser.has_pro_access || curUser.role === 'superadmin');

    PageBot.devices = await loadDevices(true);
    const known = PageBot.devices.some(function (d) { return String(d.id) === PageBot.deviceId; });
    if (!known) {
      PageBot.deviceId = PageBot.devices.length ? String(PageBot.devices[0].id) : '';
    }

    setHeadActions(null);

    const hasAnyDevice = PageBot.devices && PageBot.devices.length > 0;
    if (!hasAnyDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum Ada Device',
            'Fitur Bot Auto Reply membutuhkan device WhatsApp yang terhubung. Silakan buat device di menu Devices terlebih dahulu untuk mengaktifkan bot.',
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

    return {
      node: el('div', {}, [
        el('div', { id: 'botStats' }, botStatsGrid()),
        el('div', { id: 'botAiWarn' }),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('div', {}, [
              el('h3', { text: 'Riwayat Balasan' }),
              el('div', { class: 'sub', text: 'Pesan yang dijawab otomatis oleh rule manual atau AI' })
            ]),
            el('div', { class: 'card-tools' }, [
              el('input', {
                type: 'search',
                id: 'botHistorySearch',
                placeholder: 'Cari nomor / isi balasan...',
                value: PageBot.filterQuery || '',
                style: 'width:190px;',
                oninput: function (e) {
                  PageBot.filterQuery = e.target.value;
                  PageBot.renderFilteredHistory();
                }
              }),
              el('select', {
                id: 'botHistoryCat',
                'aria-label': 'Filter kategori balasan',
                value: PageBot.filterCat || '',
                onchange: function (e) {
                  PageBot.filterCat = e.target.value;
                  PageBot.renderFilteredHistory();
                }
              }, [
                el('option', { value: '', text: 'Semua Kategori' }),
                el('option', { value: 'manual', text: 'Rule Manual' }),
                el('option', { value: 'ai', text: 'AI Gemini' })
              ]),
              botDeviceSelect(),
              el('button', { class: 'btn btn-primary btn-sm hanya-admin', type: 'button', onclick: PageBot.openRuleModal },
                [icon('plus', 14), 'Buat Rule']),
              el('button', { class: 'btn btn-sm hanya-admin', type: 'button', onclick: PageBot.openFlowModal, title: 'Pasang template alur bot interaktif ala VIRA BCA' },
                ['☰ Menu Flow']),
              el('button', { class: 'btn btn-sm', type: 'button', onclick: PageBot.openRuleList },
                [icon('history', 14), 'List Rule']),
              el('button', { class: 'btn btn-sm', type: 'button', onclick: PageBot.load },
                [icon('refresh', 14), 'Refresh'])
            ])
          ]),
          el('div', { id: 'botHistory' }, loadingState('Memuat riwayat...')),
          el('div', { id: 'botHistoryPager' })
        ])
      ]),
      mount: function () {
        PageBot.load();
        return startPolling(PageBot.load, 15000);
      }
    };
  },

  load: function () {
    const history = $id('botHistory');
    if (!PageBot.deviceId) {
      if (history) {
        renderInto(history, emptyState(
          'Belum ada device',
          'Fitur Bot Auto Reply membutuhkan device WhatsApp yang terhubung. Silakan buat device di menu Devices terlebih dahulu.',
          'device',
          { label: 'Ke Menu Devices', onclick: function () { window.location.hash = '/devices'; } }
        ));
      }
      return Promise.resolve();
    }

    const id = PageBot.deviceId;
    const out = { device_id: id, direction: 'out', limit: PageBot.paging.limit, offset: PageBot.paging.offset };
    return Promise.all([
      Api.replies(id),
      Api.aiRules(id),
      // Balasan bot dan AI dalam satu permintaan, supaya halaman dan total konsisten.
      Api.messages(Object.assign({ sources: 'bot,ai' }, out))
    ]).then(function (r) {
      // Device diganti saat request masih jalan: hasil lama dibuang.
      if (id !== PageBot.deviceId) return;
      PageBot.manual = asList(r[0]);
      PageBot.ai = asList(r[1]);

      const warn = $id('botAiWarn');
      if (warn) {
        const text = aiKeyWarning(PageBot.ai, r[1]);
        if (!text) {
          clear(warn);
        } else {
          renderInto(warn, el('div', { class: 'alert alert-warn', style: 'margin-bottom:18px;line-height:1.6' }, [
            el('div', { style: 'font-weight:700;display:flex;align-items:center;gap:6px;margin-bottom:4px;' }, [
              icon('warn', 16),
              'Kunci AI Gemini Belum Diisi'
            ]),
            el('div', { style: 'font-size:13px;margin-bottom:8px;' }, text),
            r[1] && r[1].owner_is_me ? el('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap;' }, [
              el('a', {
                href: '#/pengaturan?modal=akun',
                class: 'btn btn-primary btn-sm',
                style: 'display:inline-flex;align-items:center;gap:6px;text-decoration:none;'
              }, [
                icon('settings', 13),
                'Isi Kunci Gemini di Pengaturan Akun'
              ]),
              el('a', {
                href: 'https://aistudio.google.com/app/apikey',
                target: '_blank',
                rel: 'noopener noreferrer',
                class: 'btn btn-ghost btn-sm',
                style: 'display:inline-flex;align-items:center;gap:4px;text-decoration:none;'
              }, [
                'Buka Google AI Studio ↗'
              ])
            ]) : null
          ]));
        }
      }

      const stats = $id('botStats');
      if (stats) renderInto(stats, botStatsGrid({ ai: PageBot.ai.length, manual: PageBot.manual.length }));

      const rows = (r[2] && r[2].items) || [];
      PageBot.historyItems = rows;
      PageBot.renderFilteredHistory();
      const hp = $id('botHistoryPager');
      if (hp) renderInto(hp, botHistoryPager((r[2] && r[2].total) || 0));
      renderRuleList();
    }).catch(function (err) {
      if (history) renderInto(history, errorState(err, PageBot.load));
    });
  }
};

function asList(r) {
  return Array.isArray(r) ? r : ((r && r.items) || []);
}

/**
 * Teks peringatan kalau ada rule AI aktif tapi AI tidak akan bisa menjawab.
 *
 * Gateway memakai kunci Gemini PEMILIK device. Tanpa kunci itu rule AI
 * tetap tampil "Aktif" tapi tidak pernah dipakai - balasan jatuh ke rule
 * manual tanpa ada yang kelihatan salah. '' = tidak perlu peringatan.
 */
function aiKeyWarning(aiRules, info) {
  const active = (Array.isArray(aiRules) ? aiRules : []).some(function (r) {
    return Number(r.is_active) === 1;
  });
  const i = info || {};
  if (!active || i.owner_has_key) return '';
  if (!i.has_owner) return 'Rule AI tidak akan menjawab: device ini belum punya pemilik, jadi tidak ada kunci Gemini yang bisa dipakai.';
  if (i.owner_is_me) return 'Rule AI tidak akan menjawab: kunci Gemini milikmu belum diisi.';
  return 'Rule AI tidak akan menjawab: pemilik device belum mengisi kunci Gemini.';
}

function botStatsGrid(q) {
  const s = q || {};
  const ai = s.ai || 0;
  const manual = s.manual || 0;
  const curUser = (typeof WagwStore !== 'undefined' && WagwStore.user) || {};
  const hasPro = !!(curUser.has_pro_access || curUser.role === 'superadmin');
  const subInfo = hasPro ? 'Unlimited (Akses Pro/Lifetime)' : 'Limit Paket Free: 10 balasan/hari';

  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Rule AI', ai, '', 'bot', ''),
    statCard('Rule Manual', manual, '', 'bot', ''),
    statCard('Total Rule', ai + manual, subInfo, 'bot', '')
  ]);
}

function botDeviceSelect() {
  return el('select', {
    style: 'width:auto;min-width:200px;margin-left:auto',
    'aria-label': 'Pilih device',
    onchange: function () {
      PageBot.deviceId = this.value;
      PageBot.paging.offset = 0;
      PageBot.rulePaging.offset = 0;
      PageBot.load();
    }
  }, PageBot.devices.map(function (d) {
    return el('option', {
      value: d.id,
      text: d.name + ((d.pretty_phone || d.device_code) ? ' (' + (d.pretty_phone || d.device_code) + ')' : ''),
      selected: String(d.id) === PageBot.deviceId
    });
  }));
}

/* ------------------------------------------------------------- riwayat -- */

/** Gabung balasan manual + AI, terbaru dulu, dipotong ke `limit`. */
/** Pager riwayat balasan: pindah halaman lalu muat ulang dari server. */
function botHistoryPager(total) {
  return pagerBar({
    total: total,
    limit: PageBot.paging.limit,
    offset: PageBot.paging.offset,
    onChange: function (p) {
      PageBot.paging.limit = p.limit;
      PageBot.paging.offset = p.offset;
      PageBot.load();
    }
  });
}

/** Pager LIST RULE: pindah halaman lalu ambil ulang rule dari server. */
function rulePager(total) {
  return pagerBar({
    total: total,
    limit: PageBot.rulePaging.limit,
    offset: PageBot.rulePaging.offset,
    onChange: function (p) {
      PageBot.rulePaging.limit = p.limit;
      PageBot.rulePaging.offset = p.offset;
      PageBot.loadRules();
    }
  });
}

function mergeBotHistory(manual, ai, limit) {
  const all = (Array.isArray(manual) ? manual : []).concat(Array.isArray(ai) ? ai : []);
  all.sort(function (a, b) {
    return String(b.created_at || '').localeCompare(String(a.created_at || ''));
  });
  return all.slice(0, limit);
}

/** Detail satu balasan bot: nomor pembalas, device sumber, rule, dan isi balasan. */
function openBotDetail(m) {
  const body = $id('botDetailBody');
  if (body) {
    renderInto(body, el('div', {}, [
      botDetailField('Waktu', m.created_at ? fmtDateTime(m.created_at) : '-'),
      botDetailField('Nomor pembalas', m.target_phone || '-'),
      botDetailField('Kategori', m.source === 'ai' ? 'AI' : 'Manual'),
      botDetailField('Sumber device', (m.device_name || 'Device tidak ditemukan')
        + (m.device_code ? ' (' + m.device_code + ')' : '')),
      botDetailField('Rule', m.matched_reply_id ? 'Rule manual #' + m.matched_reply_id
        : (m.source === 'ai' ? 'Rule AI' : '-')),
      botDetailField('Status kirim', m.status || '-'),
      el('div', { class: 'cell-sub', style: 'margin:12px 0 4px', text: 'Isi balasan' }),
      el('div', { style: 'white-space:pre-wrap', text: m.text || '-' })
    ]));
  }
  const del = $id('botDetailDelete');
  if (del) del.onclick = function () { deleteBotReply(m, true); };
  Modal.open('modalBotDetail');
}

function botDetailField(label, value) {
  return el('div', { class: 'kv' }, [
    el('span', { class: 'k', text: label }),
    el('span', { class: 'v', text: String(value) })
  ]);
}

/** Hapus permanen satu balasan bot dari database, setelah konfirmasi. */
function deleteBotReply(m, fromDetail) {
  confirmDialog({
    title: 'Hapus balasan ini permanen?',
    body: 'Balasan ke ' + (m.target_phone || 'nomor ini') + ' akan dihapus dari database dan tidak bisa dikembalikan.',
    okText: 'Hapus Permanen'
  }).then(function (yes) {
    if (!yes) return;
    Api.deleteBotReply(m.id).then(function () {
      Toast.ok('Balasan dihapus permanen.');
      if (fromDetail) Modal.close('modalBotDetail');
      PageBot.load();
    }).catch(Toast.apiError);
  });
}

function kategoriBadge(isAi) {
  return el('span', { class: 'badge ' + (isAi ? 'badge-warn' : 'badge-info'), text: isAi ? 'AI' : 'Manual' });
}

function botHistoryTable(rows) {
  if (!rows.length) {
    return emptyState('Belum ada balasan otomatis',
      'Balasan dari rule manual dan AI akan muncul di sini.', 'bot');
  }
  return el('div', { class: 'table-wrap' }, [
    el('table', { class: 'table-stack' }, [
      el('thead', {}, el('tr', {}, [
        el('th', { text: 'Waktu' }),
        el('th', { text: 'Nomor' }),
        el('th', { text: 'Jawaban' }),
        el('th', { text: 'Kategori' }),
        el('th', { class: 'actions', text: 'Aksi' })
      ])),
      el('tbody', {}, rows.map(function (m) {
        return el('tr', {}, [
          el('td', { class: 'nowrap', 'data-label': 'Waktu' },
            el('div', { class: 'cell-sub', text: m.created_at ? fmtShort(m.created_at) : '-' })),
          el('td', { class: 'nowrap', 'data-label': 'Nomor' },
            el('span', { class: 'mono', text: m.target_phone || '-' })),
          el('td', { 'data-label': 'Jawaban', text: truncate(m.text || '', 80) }),
          el('td', { 'data-label': 'Kategori' }, kategoriBadge(m.source === 'ai')),
          el('td', { class: 'actions', 'data-label': 'Aksi' }, [
            el('button', { class: 'btn btn-sm', type: 'button', disabled: !m.target_phone,
              title: m.target_phone ? 'Simpan nomor pembalas ke Contact Management' : 'Nomor pembalas belum diketahui',
              onclick: function () {
                Api.createContact({ phone_number: m.target_phone, display_name: '' }).then(function () {
                  Toast.ok('Kontak disimpan ke Contact Management.');
                }).catch(function (err) {
                  if (err && err.status === 409) { Toast.warn('Kontak ini sudah ada.'); } else { Toast.apiError(err); }
                });
              } }, 'Simpan kontak'),
            el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { openBotDetail(m); } }, 'Detail'),
            el('button', { class: 'btn btn-sm btn-danger', type: 'button', onclick: function () { deleteBotReply(m); } }, 'Hapus')
          ])
        ]);
      }))
    ])
  ]);
}

/* ---------------------------------------------------------- buat rule -- */

PageBot.setRuleType = function (type) {
  PageBot.ruleType = type;
  $id('ruleTypeManual').className = 'btn' + (type === 'manual' ? ' btn-primary' : '');
  $id('ruleTypeAi').className = 'btn' + (type === 'ai' ? ' btn-primary' : '');
  $id('ruleManualFields').style.display = type === 'manual' ? '' : 'none';
  $id('ruleAiFields').style.display = type === 'ai' ? '' : 'none';
};

PageBot.openFlowModal = function () {
  if (!PageBot.deviceId) { Toast.warn('Pilih device terlebih dahulu.'); return; }
  const botInput = $id('flowBotName');
  const orgInput = $id('flowOrgName');
  if (botInput && !botInput.value) botInput.value = 'VIRA';
  if (orgInput && !orgInput.value) orgInput.value = 'Layanan Mandiri';

  const submitBtn = $id('flowBotSubmit');
  if (submitBtn) {
    submitBtn.onclick = function () {
      const bName = botInput ? botInput.value.trim() : 'VIRA';
      const oName = orgInput ? orgInput.value.trim() : 'Layanan Mandiri';
      submitBtn.disabled = true;
      submitBtn.textContent = 'Memasang...';

      Api.installFlowBot(PageBot.deviceId, { bot_name: bName, org_name: oName })
        .then(function (res) {
          Toast.ok(res.message || 'Menu Flow Bot berhasil dipasang!');
          Modal.close('modalFlowBot');
          PageBot.load();
          PageBot.openRuleList();
        })
        .catch(Toast.apiError)
        .finally(function () {
          submitBtn.disabled = false;
          submitBtn.textContent = 'PASANG MENU FLOW';
        });
    };
  }
  Modal.open('modalFlowBot');
};

PageBot.openRuleModal = function () {
  if (!PageBot.deviceId) { Toast.warn('Tambahkan device dulu di halaman Devices.'); return; }
  PageBot.editingRule = null;
  $id("ruleCancelBtn") && ($id("ruleCancelBtn").onclick = PageBot.cancelEditRule);
  $id('ruleKeyword').value = '';
  $id('ruleReply').value = '';
  $id('ruleAiText').value = '';
  $id('ruleTypeManual').style.display = '';
  $id('ruleTypeAi').style.display = '';
  $id('ruleTypeManual').onclick = function () { PageBot.setRuleType('manual'); };
  $id('ruleTypeAi').onclick = function () { PageBot.setRuleType('ai'); };
  $id('ruleSave').onclick = PageBot.saveRule;
  const headTitle = document.querySelector('#modalCreateRule .modal-head h3');
  if (headTitle) headTitle.textContent = 'Rule';
  PageBot.setRuleType('manual');
  Modal.open('modalCreateRule');
};

PageBot.openEditRule = function (r) {
  PageBot.editingRule = r;
  const raw = (r && r.raw) || {};
  const isAi = !!r.isAi;
  PageBot.setRuleType(isAi ? 'ai' : 'manual');
  
  if (isAi) {
    $id('ruleAiText').value = raw.instruction || raw.text || r.text || '';
  } else {
    $id('ruleKeyword').value = raw.keyword || '';
    $id('ruleReply').value = raw.reply_text || '';
  }

  $id('ruleTypeManual').onclick = function () { PageBot.setRuleType('manual'); };
  $id('ruleTypeAi').onclick = function () { PageBot.setRuleType('ai'); };
  $id('ruleSave').onclick = PageBot.saveRule;
  const headTitle = document.querySelector('#modalCreateRule .modal-head h3');
  if (headTitle) headTitle.textContent = 'Edit Rule (' + (isAi ? 'AI' : 'Manual') + ')';
  
  // Tutup modal List Rule agar modal Edit Rule tampil bersih di depan tanpa bertumpuk
  Modal.close('modalRuleList');
  Modal.open('modalCreateRule');
};

PageBot.saveRule = function () {
  let req;
  const isEditing = !!PageBot.editingRule;
  if (PageBot.ruleType === 'ai') {
    const text = $id('ruleAiText').value.trim();
    if (!text) { Toast.warn('Isi pesan rule untuk AI dulu.'); $id('ruleAiText').focus(); return; }
    if (isEditing) {
      req = Api.updateAiRule(PageBot.editingRule.id, { instruction: text });
    } else {
      req = Api.createAiRule(PageBot.deviceId, { instruction: text });
    }
  } else {
    const keyword = $id('ruleKeyword').value.trim();
    const reply = $id('ruleReply').value;
    if (!keyword) { Toast.warn('Isi keyword dulu.'); $id('ruleKeyword').focus(); return; }
    if (!reply.trim()) { Toast.warn('Isi balasan dulu.'); $id('ruleReply').focus(); return; }
    if (isEditing) {
      req = Api.updateReply(PageBot.editingRule.id, { keyword: keyword, reply_text: reply });
    } else {
      req = Api.createReply(PageBot.deviceId, { keyword: keyword, reply_text: reply, match_type: 'contains' });
    }
  }
  req.then(function () {
    Toast.ok(isEditing ? 'Rule berhasil diperbarui.' : 'Rule disimpan.');
    Modal.close('modalCreateRule');
    PageBot.editingRule = null;
    PageBot.load();
    // Buka kembali modal List Rule agar user langsung melihat data yang baru diperbarui
    PageBot.openRuleList();
  }).catch(Toast.apiError);
};

/* ---------------------------------------------------------- list rule -- */

PageBot.openRuleList = function () {
  const search = $id('ruleSearch');
  if (search) {
    search.value = '';
    search.oninput = PageBot.onRuleSearch;
  }
  PageBot.rulePaging.q = '';
  PageBot.rulePaging.offset = 0;
  Modal.open('modalRuleList');
  PageBot.loadRules();
  PageBot.load();

  // Auto-refresh selama modal terbuka: perubahan dari device lain (mis. rule
  // dinonaktifkan di tab lain) muncul sendiri. Modal tidak ditutup oleh ini.
  // Berhenti sendiri begitu modal ditutup.
  if (PageBot.ruleStop) PageBot.ruleStop();
  let stop = null;
  stop = startPolling(function () {
    const m = $id('modalRuleList');
    if (!m || !m.classList.contains('open')) {
      if (stop) stop();
      return;
    }
    return PageBot.loadRules();
  }, 5000);
  PageBot.ruleStop = stop;
};

/**
 * Semua rule dari semua device, termasuk device yang sudah dihapus. Kalau
 * gagal diambil, daftar memakai data device yang dipilih (cara lama).
 */
PageBot.loadRules = function () {
  return Api.botRules(PageBot.rulePaging).then(function (r) {
    PageBot.rules = Array.isArray(r && r.items) ? r.items : [];
    PageBot.rulesTotal = (r && r.total) || 0;
  }).catch(function () {
    PageBot.rules = null;
  }).then(renderRuleList);
};

/**
 * Kotak cari LIST RULE. Ditunda 300 ms supaya tiap ketukan tidak jadi satu
 * permintaan; kata cari baru selalu mulai dari halaman pertama.
 */
PageBot.onRuleSearch = function () {
  const search = $id('ruleSearch');
  clearTimeout(PageBot.ruleSearchTimer);
  PageBot.ruleSearchTimer = setTimeout(function () {
    PageBot.rulePaging.q = search ? search.value.trim() : '';
    PageBot.rulePaging.offset = 0;
    PageBot.loadRules();
  }, 300);
};


/**
 * Saring baris LIST RULE. Cocok di teks rule (isi AI, keyword, balasan);
 * kata "ai" / "manual" saja menyaring kategori. Di browser, bukan server:
 * kedua daftar sudah dimuat utuh untuk kartu statistik.
 */
function filterRuleRows(rows, q) {
  const list = Array.isArray(rows) ? rows : [];
  const term = String(q || '').trim().toLowerCase();
  if (!term) return list;
  if (term === 'ai') return list.filter(function (r) { return r.isAi; });
  if (term === 'manual') return list.filter(function (r) { return !r.isAi; });
  return list.filter(function (r) { return String(r.text || '').toLowerCase().indexOf(term) !== -1; });
}

function renderRuleList() {
  const content = $id('ruleListContent');
  if (!content) return;
  const rp = $id('ruleListPager');
  if (rp) renderInto(rp, rulePager(Array.isArray(PageBot.rules) ? (PageBot.rulesTotal || 0) : 0));

  const rows = Array.isArray(PageBot.rules)
    ? PageBot.rules.map(function (r) {
      return { isAi: r.kind === 'ai', id: r.id, text: r.text, active: !!r.is_active,
        source: r.device_name, state: r.device_state, code: r.device_code, raw: r };
    })
    : PageBot.ai.map(function (r) {
      return { isAi: true, id: r.id, text: r.instruction, active: Number(r.is_active) === 1, raw: r };
    }).concat(PageBot.manual.map(function (r) {
      return { isAi: false, id: r.id, text: '"' + r.keyword + '" → ' + (r.reply_text || ''),
        active: Number(r.is_active) === 1, raw: r };
    }));

  // Daftar lintas device sudah disaring server (rulePaging.q). Cara lama
  // (data per-device) belum punya filter server, jadi disaring di sini.
  const search = $id('ruleSearch');
  const q = search ? search.value : '';
  const shown = Array.isArray(PageBot.rules) ? rows : filterRuleRows(rows, q);
  if (!shown.length) {
    if (String(q).trim()) {
      renderInto(content, emptyState('Tidak ada rule yang cocok', 'Coba kata kunci lain.', 'bot'));
    } else {
      renderInto(content, emptyState(
        'Belum ada rule',
        'Balas otomatis pesan masuk berdasarkan kata kunci, atau dengan AI.',
        'bot',
        { label: 'Buat Rule Bot', onclick: PageBot.openRuleModal }
      ));
    }
    return;

  }

  renderInto(content, el('div', { class: 'table-wrap' }, [
    el('table', { class: 'table-stack' }, [
      el('thead', {}, el('tr', {}, [
        el('th', { text: 'Kategori' }),
        el('th', { text: 'Pesan / Rule' }),
        el('th', { text: 'Sumber device' }),
        el('th', { text: 'Status' }),
        el('th', { class: 'actions', text: 'Aksi' })
      ])),
      el('tbody', {}, shown.map(ruleListRow))
    ])
  ]));
}

/**
 * Sumber rule: nama device, kode, dan status (online / offline / dihapus).
 * Kalau tidak ada info sumber (cara lama), kolom ini kosong.
 */
/** Detail satu rule: isi lengkap, status, device, dan tanggal dibuat/diperbarui. */
function openRuleDetail(r) {
  const body = $id('ruleDetailBody');
  if (!body) return;
  const raw = (r && r.raw) || {};
  const isi = r.isAi
    ? String(raw.text || raw.instruction || r.text || '')
    : 'Kata kunci: ' + String(raw.keyword || '') + '\nBalasan: ' + String(raw.reply_text || '');
  const baris = function (k, v) {
    return el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: k }),
      el('span', { class: 'v', text: String(v === undefined || v === null || v === '' ? '-' : v) })
    ]);
  };
  const stateLabel = { online: 'Online', offline: 'Offline', deleted: 'Dihapus' };
  renderInto(body, el('div', {}, [
    baris('Kategori', r.isAi ? 'AI' : 'Manual'),
    baris('Status', r.active ? 'Aktif' : 'Nonaktif'),
    baris('Dibuat', raw.created_at ? fmtDateTime(raw.created_at) : '-'),
    baris('Diperbarui', raw.updated_at ? fmtDateTime(raw.updated_at) : '-'),
    baris('Device', (r.source || 'Device tidak ditemukan') + (r.code ? ' (' + r.code + ')' : '')),
    baris('Status device', stateLabel[r.state] || '-'),
    el('div', { class: 'cell-sub', style: 'margin:12px 0 4px', text: 'Isi lengkap' }),
    el('div', { style: 'white-space:pre-wrap;word-break:break-word', text: isi || '-' })
  ]));
  Modal.open('modalRuleDetail');
}

function sourceCell(r) {
  if (!r.source && !r.state) return el('span', { class: 'cell-sub', text: '-' });
  const map = {
    online: ['Online', 'badge-ok'],
    offline: ['Offline', 'badge-muted'],
    deleted: ['Dihapus', 'badge-danger']
  };
  const st = map[r.state] || ['-', 'badge-muted'];
  return el('div', {}, [
    el('div', { text: r.source || 'Device tidak ditemukan' }),
    el('div', { class: 'cell-sub mono', text: r.code || '' }),
    el('span', { class: 'badge ' + st[1], text: st[0] })
  ]);
}

function ruleListRow(r) {
  const toggle = r.isAi ? Api.toggleAiRule : Api.toggleReply;
  const remove = r.isAi ? Api.deleteAiRule : Api.deleteReply;
  return el('tr', {}, [
    el('td', { 'data-label': 'Kategori' }, kategoriBadge(r.isAi)),
    el('td', { 'data-label': 'Pesan / Rule', text: truncate(r.text || '', 80) }),
    el('td', { 'data-label': 'Sumber device' }, sourceCell(r)),
    el('td', { 'data-label': 'Status' },
      el('span', { class: 'badge ' + (r.active ? 'badge-ok' : 'badge-muted'), text: r.active ? 'Aktif' : 'Nonaktif' })),
    el('td', { class: 'actions', 'data-label': 'Aksi' }, [
      el('button', { class: 'btn btn-sm btn-primary hanya-admin', type: 'button', onclick: function () { PageBot.openEditRule(r); } }, 'Edit'),
      el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { openRuleDetail(r); } }, 'Detail'),
      el('button', { class: 'btn btn-sm hanya-admin', type: 'button', onclick: function () {
        toggle(r.id).then(function () { Toast.ok('Status rule diubah.'); PageBot.loadRules(); PageBot.load(); })
          .catch(Toast.apiError);
      } }, r.active ? 'Nonaktifkan' : 'Aktifkan'),
      el('button', { class: 'btn btn-sm hanya-admin', type: 'button', onclick: function () {
        if (!confirm('Hapus rule ini?')) return;
        remove(r.id).then(function () { Toast.ok('Rule dihapus.'); PageBot.loadRules(); PageBot.load(); })
          .catch(Toast.apiError);
      } }, 'Hapus')
    ])
  ]);
}

PageBot.cancelEditRule = function () {
  Modal.close("modalCreateRule");
  if (PageBot.editingRule) {
    PageBot.editingRule = null;
    PageBot.openRuleList();
  }
};

PageBot.renderFilteredHistory = function () {
  const history = $id('botHistory');
  if (!history) return;
  const all = Array.isArray(PageBot.historyItems) ? PageBot.historyItems : [];
  const q = String(PageBot.filterQuery || '').trim().toLowerCase();
  const cat = String(PageBot.filterCat || '').trim().toLowerCase();
  const filtered = all.filter(function (m) {
    if (cat === 'ai' && m.source !== 'ai') return false;
    if (cat === 'manual' && m.source === 'ai') return false;
    if (q) {
      const hit = String(m.target_phone || '').toLowerCase().indexOf(q) !== -1
        || String(m.text || '').toLowerCase().indexOf(q) !== -1
        || String(m.device_name || '').toLowerCase().indexOf(q) !== -1;
      if (!hit) return false;
    }
    return true;
  });
  renderInto(history, botHistoryTable(filtered));
};
