/* =============================================================================
   Halaman: Riwayat
   ========================================================================== */

const PageRiwayat = {
  title: 'Riwayat',
  sub: 'Semua pesan masuk dan keluar',
  filters: {
    device_id: '', direction: '', status: '', source: '', search: '',
    date_from: '', date_to: '', limit: 25, cursor: null
  },
  devices: [],
  view: 'tabel',
  chatType: 'contact',

  async render() {
    PageRiwayat.devices = await loadDevices(true);

    const isChat = PageRiwayat.view === 'chat';
    const filterBox = buildFilterBar();

    const table = el('div', { id: 'riwayatTable' }, loadingState(
      isChat ? 'Memuat percakapan...' : 'Memuat riwayat...'
    ));

    const node = el('div', {}, [
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Riwayat Pesan' }),
            el('div', { class: 'sub', id: 'riwayatCount', text: '' })
          ]),
          el('div', { class: 'spacer' }),
          viewToggle(),
          el('div', { class: 'chips' }, [
            el('button', {
              class: 'btn btn-sm', type: 'button',
              onclick: function () { exportXlsx(); }
            }, [icon('download', 14), 'Export Excel']),
            el('button', {
              class: 'btn btn-sm btn-danger', type: 'button',
              onclick: function () { bulkDelete(); }
            }, [icon('trash', 14), 'Hapus'])
          ])
        ]),
        filterBox,
        table
      ])
    ]);

    const refresh = function () { PageRiwayat.load(table); };

    // Initial load harus setelah node masuk DOM (lihat mount() di bawah).
    return {
      node: node,
      ctx: {},
      mount: function () {
        const box = $id('riwayatTable') || table;
        if (PageRiwayat.view === 'chat') PageRiwayat.loadChats(box);
        else PageRiwayat.load(box);
      }
    };
  },

  load: function (table) {
    const f = PageRiwayat.filters;
    const params = {
      limit: f.limit,
      device_id: f.device_id,
      direction: f.direction,
      status: f.status,
      source: f.source,
      search: f.search,
      date_from: f.date_from,
      date_to: f.date_to
    };

    if (f.cursor) {
      params.cursor_date = f.cursor.date;
      params.cursor_id = f.cursor.id;
    }

    renderInto(table, loadingState('Memuat riwayat...'));

    Api.messages(params).then(function (r) {
      const items = (r && r.items) || [];

      const cnt = $id('riwayatCount');
      if (cnt) {
        cnt.textContent = fmtNum(items.length) + ' ditampilkan dari total '
          + fmtNum((r && r.total) || 0) + ' pesan';
      }

      if (!items.length) {
        renderInto(table, emptyState(
          f.search || f.device_id || f.direction || f.source ? 'Tidak ada hasil' : 'Belum ada pesan',
          f.search || f.device_id || f.direction || f.source
            ? 'Coba ubah atau kosongkan filter pencarian.'
            : 'Pesan akan muncul di sini setelah Node.js mengirim event ke api.php.',
          'history'
        ));
        return;
      }

      // Arahkan kursor: untuk halaman berikutnya ambil pesan yang lebih lama
      const last = items[items.length - 1];
      PageRiwayat.nextCursor = (r && r.next_cursor) || { date: last.created_at, id: last.id };

      renderInto(table, el('div', {}, [
        messageTable(items),
        pagination(r)
      ]));
    }).catch(function (err) {
      renderInto(table, errorState(err, function () { PageRiwayat.load(table); }));
    });
  }
};

/* ------------------------------------------------------------- filter --- */

function buildFilterBar() {
  const f = PageRiwayat.filters;

  const deviceSel = el('select', {
    id: 'fDevice',
    onchange: function () { f.device_id = this.value; PageRiwayat.filters.cursor = null; PageRiwayat.reload(); }
  }, [el('option', { value: '', text: 'Semua device' })]
    .concat((PageRiwayat.devices || []).map(function (d) {
      return el('option', {
        value: d.id,
        text: d.name + (d.device_code !== d.name ? ' (' + d.device_code + ')' : ''),
        selected: String(f.device_id) === String(d.id)
      });
    })));

  const dirSel = el('select', {
    id: 'fDirection',
    onchange: function () { f.direction = this.value; PageRiwayat.filters.cursor = null; PageRiwayat.reload(); }
  }, [
    el('option', { value: '', text: 'Masuk & keluar' }),
    el('option', { value: 'in',  text: 'Masuk saja' }),
    el('option', { value: 'out', text: 'Keluar saja' })
  ]);
  dirSel.value = f.direction;

  const srcSel = el('select', {
    id: 'fSource',
    onchange: function () { f.source = this.value; PageRiwayat.filters.cursor = null; PageRiwayat.reload(); }
  }, [
    el('option', { value: '', text: 'Semua sumber' }),
    el('option', { value: 'manual', text: 'Manual' }),
    el('option', { value: 'api', text: 'API' }),
    el('option', { value: 'bot', text: 'Bot' }),
    el('option', { value: 'ai', text: 'AI' }),
    el('option', { value: 'broadcast', text: 'Broadcast' }),
    el('option', { value: 'schedule', text: 'Jadwal' }),
    el('option', { value: 'system', text: 'Sistem' })
  ]);
  srcSel.value = f.source;

  const statusSel = el('select', {
    id: 'fStatus',
    onchange: function () { f.status = this.value; PageRiwayat.filters.cursor = null; PageRiwayat.reload(); }
  }, [
    el('option', { value: '', text: 'Semua status' }),
    el('option', { value: 'sent', text: 'Berhasil (Terkirim)' }),
    el('option', { value: 'failed', text: 'Gagal' }),
    el('option', { value: 'received', text: 'Diterima' }),
    el('option', { value: 'queued', text: 'Antre / Menunggu' })
  ]);
  statusSel.value = f.status || '';

  const from = el('input', {
    type: 'date', id: 'fFrom', value: f.date_from,
    onchange: function () { f.date_from = this.value; PageRiwayat.filters.cursor = null; PageRiwayat.reload(); }
  });

  const to = el('input', {
    type: 'date', id: 'fTo', value: f.date_to,
    onchange: function () { f.date_to = this.value; PageRiwayat.filters.cursor = null; PageRiwayat.reload(); }
  });

  const search = el('input', {
    type: 'search', id: 'fSearch', placeholder: 'Cari isi pesan, nomor, atau nama...',
    value: f.search
  });

  search.addEventListener('input', debounce(function () {
    f.search = search.value.trim();
    PageRiwayat.filters.cursor = null;
    PageRiwayat.reload();
  }, 450));

  const limitSel = el('select', {
    onchange: function () {
      f.limit = parseInt(this.value, 10);
      PageRiwayat.filters.cursor = null;
      PageRiwayat.reload();
    }
  }, [25, 50, 100, 200].map(function (n) {
    return el('option', { value: n, text: n + ' / halaman', selected: n === f.limit });
  }));

  return el('div', { class: 'toolbar' }, [
    el('div', { class: 'grow' }, [el('label', { text: 'Cari' }), search]),
    el('div', { style: 'min-width:160px' }, [el('label', { text: 'Device' }), deviceSel]),
    el('div', { style: 'min-width:120px' }, [el('label', { text: 'Status' }), statusSel]),
    el('div', { style: 'min-width:120px' }, [el('label', { text: 'Arah' }), dirSel]),
    el('div', { style: 'min-width:120px' }, [el('label', { text: 'Sumber' }), srcSel]),
    el('div', {}, [el('label', { text: 'Dari' }), from]),
    el('div', {}, [el('label', { text: 'Sampai' }), to]),
    el('div', { style: 'min-width:110px' }, [el('label', { text: 'Per halaman' }), limitSel]),
    el('button', {
      class: 'btn', type: 'button', title: 'Reset filter',
      onclick: function () { PageRiwayat.resetFilters(); }
    }, [icon('refresh', 13), 'Reset'])
  ]);
}

PageRiwayat.reload = function () {
  const t = $id('riwayatTable');
  if (!t) return;
  if (PageRiwayat.view === 'chat') PageRiwayat.loadChats(t);
  else PageRiwayat.load(t);
};

PageRiwayat.resetFilters = function () {
  PageRiwayat.filters = {
    device_id: '', direction: '', status: '', source: '', search: '',
    date_from: '', date_to: '', limit: 25, cursor: null
  };
  PageRiwayat.nextCursor = null;
  Router.resolve();
};

/* --------------------------------------------------------------- table -- */

function messageTable(items) {
  return el('div', { class: 'table-wrap' }, [
    el('table', {}, [
      el('thead', {}, [
        el('tr', {}, [
          el('th', { class: 'nowrap', text: 'Waktu' }),
          el('th', { class: 'nowrap', text: 'Status' }),
          el('th', { class: 'nowrap', text: 'Arah' }),
          el('th', { text: 'Pengirim' }),
          el('th', { text: 'Penerima' }),
          el('th', { text: 'Isi' }),
          el('th', { class: 'nowrap', text: 'Sumber' }),
          el('th', { class: 'nowrap', text: 'Device' })
        ])
      ]),
      el('tbody', {}, items.map(function (m) {
        const isOut = m.direction === 'out';
        const senderPhone = m.pretty_phone || (m.sender_phone ? m.sender_phone : (m.sender_jid ? m.sender_jid.split('@')[0] : '-'));
        const senderUsername = m.sender_name && m.sender_name !== 'noname' ? m.sender_name : 'noname';

        // Target / Penerima
        const targetPhone = m.target_phone || (m.chat_jid ? m.chat_jid.split('@')[0] : '-');
        const targetUsername = m.target_name && m.target_name !== 'noname' ? m.target_name : 'noname';

        // Status Berhasil / Gagal
        const isSuccess = (m.status === 'sent' || m.status === 'delivered' || m.status === 'read' || m.status === 'received');
        const isFailed = (m.status === 'failed');
        const statusBadgeEl = isFailed
          ? el('span', { class: 'badge badge-danger', title: m.error || 'Pengiriman gagal' }, [
              el('span', { class: 'dot dot-danger' }), 'Gagal'
            ])
          : (isSuccess
              ? el('span', { class: 'badge badge-ok' }, [
                  el('span', { class: 'dot dot-ok' }), 'Berhasil'
                ])
              : el('span', { class: 'badge badge-warn' }, [
                  el('span', { class: 'dot dot-warn' }), 'Menunggu'
                ])
            );

        // Kolom Pengirim (Nomor + Username/noname)
        const senderCell = el('td', {}, [
          el('div', { class: 'cell-strong' }, [
            el('span', { text: senderUsername })
          ]),
          el('div', { class: 'cell-sub mono' }, [
            el('span', { text: senderPhone })
          ]),
          m.is_lid
            ? el('div', {}, [el('span', { class: 'badge badge-muted', title: 'WhatsApp memakai identitas LID', text: 'LID' })])
            : null
        ]);

        // Kolom Penerima (Nomor + Username/noname)
        const recipientCell = el('td', {}, [
          el('div', { class: 'cell-strong' }, [
            el('span', { text: targetUsername })
          ]),
          el('div', { class: 'cell-sub mono' }, [
            el('span', { text: targetPhone })
          ])
        ]);

        return el('tr', {}, [
          el('td', { class: 'nowrap' }, [
            el('div', { class: 'cell-sub', text: fmtDateTime(m.created_at) })
          ]),
          el('td', { class: 'nowrap' }, [statusBadgeEl]),
          el('td', { class: 'nowrap' }, [
            el('span', { class: 'badge ' + (isOut ? 'badge-info' : 'badge-muted') },
              [isOut ? 'Keluar' : 'Masuk']),
            m.is_reply ? el('div', { style: 'margin-top:3px' },
              [el('span', { class: 'badge badge-warn', text: 'bot' })]) : null
          ]),
          senderCell,
          recipientCell,
          el('td', {}, [
            el('div', { style: 'white-space:pre-wrap;word-break:break-word', text: truncate(m.text || '(tanpa teks)', 160) }),
            isFailed && m.error
              ? el('div', { class: 'cell-sub', style: 'color:var(--danger)', text: m.error })
              : null
          ]),
          el('td', { class: 'nowrap' }, [sourceBadge(m.source)]),
          el('td', { class: 'nowrap' }, [
            el('div', { class: 'cell-sub mono', text: m.device_code || '(device dihapus)' })
          ])
        ]);
      }))
    ])
  ]);
}

/* --------------------------------------------------------- pagination --- */

function pagination(r) {
  const f = PageRiwayat.filters;
  const wrap = el('div', { class: 'pagination' });
  const pageIdx = PageRiwayat.pageIndex || 0;
  const hasMore = !!(r && r.next_cursor);

  wrap.appendChild(el('button', {
    class: 'btn btn-sm', type: 'button', title: 'Kembali ke pesan terbaru',
    onclick: function () {
      f.cursor = null;
      PageRiwayat.pageIndex = 0;
      PageRiwayat.reload();
    }
  }, [icon('refresh', 13), 'Terbaru']));

  wrap.appendChild(el('button', {
    class: 'btn btn-sm', type: 'button', disabled: pageIdx === 0,
    onclick: function () {
      PageRiwayat.goToPage(pageIdx - 1);
    }
  }, [svgArrow('left', 13), 'Sebelumnya']));

  wrap.appendChild(el('button', {
    class: 'btn btn-sm', type: 'button', disabled: !hasMore,
    onclick: function () {
      f.cursor = PageRiwayat.nextCursor;
      PageRiwayat.pageIndex = pageIdx + 1;
      PageRiwayat.reload();
    }
  }, [svgArrow('right', 13), 'Berikutnya']));

  wrap.appendChild(el('span', {
    style: 'margin-left:6px',
    text: 'Halaman ' + (pageIdx + 1) + ' dari total ' + fmtNum((r && r.total) || 0) + ' pesan'
  }));

  return wrap;
}

/** Panah kiri/kanan tanpa ketergantungan icon(). */
function svgArrow(dir, size) {
  const ns = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(ns, 'svg');
  svg.setAttribute('width', size || 14);
  svg.setAttribute('height', size || 14);
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', '2');
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.innerHTML = dir === 'left'
    ? '<polyline points="15 18 9 12 15 6"/>'
    : '<polyline points="9 18 15 12 9 6"/>';
  return svg;
}

PageRiwayat.goToPage = function (idx) {
  const f = PageRiwayat.filters;
  PageRiwayat.pageIndex = idx;

  if (idx === 0) {
    f.cursor = null;
  } else {
    // Mundur: ambil offset (idx * limit) lalu ambil id terakhir dari sana
    Api.messages(Object.assign({}, f, { limit: idx * f.limit })).then(function (r) {
      const items = (r && r.items) || [];
      if (items.length) {
        const last = items[items.length - 1];
        f.cursor = { date: last.created_at, id: last.id };
      } else {
        f.cursor = null;
      }
      PageRiwayat.reload();
    }).catch(Toast.apiError);
    return;
  }
  PageRiwayat.reload();
};

/* ------------------------------------------------------------ percakapan --- */

/** Tombol pindah antara tampilan tabel dan tampilan chat. */
function viewToggle() {
  const mk = function (key, label) {
    return el('button', {
      class: 'btn btn-sm' + (PageRiwayat.view === key ? ' btn-primary' : ''),
      type: 'button',
      onclick: function () {
        if (PageRiwayat.view === key) return;
        PageRiwayat.view = key;
        PageRiwayat.activeChat = null;
        Router.resolve();
      }
    }, [label]);
  };
  return el('div', { class: 'chips' }, [mk('tabel', 'Tabel'), mk('chat', 'Percakapan')]);
}

/** Label status untuk gelembung pesan keluar. */
const CHAT_STATUS_LABEL = {
  queued: 'Antre', sent: 'Terkirim', delivered: 'Diterima',
  read: 'Dibaca', failed: 'Gagal', received: ''
};

PageRiwayat.loadChats = function (box) {
  const f = PageRiwayat.filters;
  renderInto(box, loadingState('Memuat percakapan...'));

  // Semua percakapan diambil sekali, lalu dipisah di klien supaya jumlah
  // Grup dan Kontak sama-sama terlihat di tab.
  Api.conversations({ device_id: f.device_id, search: f.search }).then(function (r) {
    PageRiwayat.chatItems = (r && r.items) || [];
    PageRiwayat.renderChatList(box);
  }).catch(function (err) {
    renderInto(box, errorState(err, function () { PageRiwayat.loadChats(box); }));
  });
};

PageRiwayat.renderChatList = function (box) {
  const f = PageRiwayat.filters;
  const all = PageRiwayat.chatItems || [];
  const groups = all.filter(function (c) { return c.is_group; });
  const contacts = all.filter(function (c) { return !c.is_group; });
  const isGroupTab = PageRiwayat.chatType === 'group';
  const list = isGroupTab ? groups : contacts;

  const cnt = $id('riwayatCount');
  if (cnt) cnt.textContent = fmtNum(groups.length) + ' grup · ' + fmtNum(contacts.length) + ' kontak';

  let emptyNode = null;
  if (!list.length) {
    const filtered = f.search || f.device_id;
    emptyNode = emptyState(
      filtered ? 'Tidak ada hasil' : (isGroupTab ? 'Belum ada grup' : 'Belum ada kontak'),
      'Muncul setelah ada pesan masuk atau keluar.',
      'history'
    );
  }

  const side = el('div', { class: 'chat-side' }, [
    el('div', { class: 'chat-tabs' }, [
      chatTab('contact', 'Kontak', contacts.length),
      chatTab('group', 'Grup', groups.length)
    ]),
    el('div', { class: 'chat-list' }, emptyNode ? [emptyNode] : list.map(chatListItem)),
    el('div', { class: 'chat-side-foot' }, [
      el('button', {
        class: 'btn btn-sm', type: 'button',
        title: 'Export pesan dari semua ' + (isGroupTab ? 'grup' : 'kontak') + ' (mengikuti filter Device)',
        onclick: function () { exportXlsx({ chat_type: PageRiwayat.chatType }, isGroupTab ? 'grup' : 'kontak'); }
      }, [icon('download', 14), 'Export semua ' + (isGroupTab ? 'grup' : 'kontak')])
    ])
  ]);

  renderInto(box, el('div', { class: 'chat-layout' }, [
    side,
    el('div', { class: 'chat-thread', id: 'chatThread' }, [
      emptyState('Pilih percakapan', 'Klik salah satu di sebelah kiri untuk membuka chat.', 'history')
    ])
  ]));
};

function chatTab(type, label, count) {
  const on = PageRiwayat.chatType === type;
  return el('button', {
    type: 'button',
    class: 'chat-tab' + (on ? ' active' : ''),
    onclick: function () {
      if (PageRiwayat.chatType === type) return;
      PageRiwayat.chatType = type;
      PageRiwayat.activeChat = null;
      PageRiwayat.renderChatList($id('riwayatTable'));
    }
  }, [label + ' ', el('span', { class: 'badge badge-muted', text: fmtNum(count) })]);
}

/** Nama yang ditampilkan: nama dari WhatsApp (contacts), bukan JID. */
function chatDisplayName(c) {
  if (c.chat_name) return c.chat_name;
  if (c.is_group) return 'Grup tanpa nama';
  return c.sender_name || c.pretty_phone || truncate(c.chat_jid, 22);
}

function chatListItem(c) {
  const active = PageRiwayat.activeChat === c.chat_jid;
  const name = chatDisplayName(c);

  return el('button', {
    type: 'button',
    class: 'chat-item' + (active ? ' active' : ''),
    onclick: function () { PageRiwayat.openChat(c.chat_jid, name, this, !!c.is_group); }
  }, [
    el('div', { class: 'chat-item-top' }, [
      el('span', { class: 'cell-strong', text: name }),
      el('span', { class: 'cell-sub', text: fmtDateTime(c.last_at) })
    ]),
    el('div', { class: 'chat-item-bottom' }, [
      el('span', { class: 'cell-sub', text: truncate(c.last_text || '(tanpa teks)', 60) }),
      el('span', { class: 'badge badge-muted', text: fmtNum(c.total) })
    ])
  ]);
}

PageRiwayat.openChat = function (jid, title, btn, isGroup) {
  PageRiwayat.activeChat = jid;
  document.querySelectorAll('.chat-item').forEach(function (b) {
    b.classList.toggle('active', b === btn);
  });

  const thread = $id('chatThread');
  if (!thread) return;
  renderInto(thread, loadingState('Memuat chat...'));

  // API mengembalikan terbaru dulu; chat dibaca dari atas ke bawah.
  Api.messages({ chat_jid: jid, limit: 200 }).then(function (r) {
    const items = ((r && r.items) || []).slice().reverse();

    renderInto(thread, el('div', {}, [
      el('div', { class: 'chat-head' }, [
        el('span', { class: 'cell-strong', text: title }),
        el('span', { class: 'chat-head-right' }, [
          el('span', {
            class: 'badge ' + (isGroup ? 'badge-info' : 'badge-muted'),
            text: isGroup ? 'Grup' : 'Kontak'
          }),
          el('button', {
            class: 'btn btn-sm', type: 'button',
            title: 'Export semua pesan di chat ini',
            onclick: function () { exportXlsx({ chat_jid: jid }, 'chat'); }
          }, [icon('download', 14), 'Export chat ini'])
        ])
      ]),
      el('div', { class: 'chat-body', id: 'chatBody' },
        items.length ? items.map(function (m) { return chatBubble(m, isGroup); }) : [
          emptyState('Belum ada pesan', '', 'history')
        ])
    ]));

    const body = $id('chatBody');
    if (body) body.scrollTop = body.scrollHeight;
  }).catch(function (err) {
    renderInto(thread, errorState(err, function () { PageRiwayat.openChat(jid, title, btn, isGroup); }));
  });
};

function chatBubble(m, isGroup) {
  const isOut = m.direction === 'out';
  const statusText = isOut ? (CHAT_STATUS_LABEL[m.status] || '') : '';
  // Di grup, pesan masuk bisa dari banyak orang: tampilkan siapa pengirimnya.
  const sender = !isOut && isGroup
    ? (m.sender_name || m.pretty_phone || truncate(m.sender_jid, 22) || '')
    : '';

  return el('div', { class: 'chat-row ' + (isOut ? 'out' : 'in') }, [
    el('div', { class: 'chat-bubble' }, [
      sender ? el('div', { class: 'chat-sender', text: sender }) : null,
      el('div', { class: 'chat-text', text: m.text || '(tanpa teks)' }),
      el('div', { class: 'chat-meta' }, [
        el('span', { text: fmtDateTime(m.created_at) + (statusText ? ' · ' + statusText : '') }),
        m.status === 'failed' && m.error
          ? el('div', { class: 'chat-error', text: m.error })
          : null
      ])
    ])
  ]);
}

/* --------------------------------------------------------------- aksi --- */

/**
 * Unduh riwayat sebagai .xlsx.
 *
 * Response dipakai apa adanya lewat Api.blob(). Kalau lewat text(), byte-nya
 * berubah dan Excel melaporkan "format tidak didukung" - bukan "file rusak",
 * jadi operator akan menyalahkan file-nya sendiri.
 */
function exportXlsx(scope, label) {
  const f = PageRiwayat.filters;
  Toast.show('Menyiapkan Excel...', 'ok', 1500);

  // Export per chat/tipe hanya memakai cakupannya. Filter tabel (arah, sumber,
  // tanggal) tidak ikut, supaya hasilnya tidak terpotong tanpa disadari.
  const params = scope
    ? Object.assign({ limit: 10000 }, scope)
    : {
      device_id: f.device_id,
      direction: f.direction,
      source: f.source,
      search: f.search,
      date_from: f.date_from,
      date_to: f.date_to,
      limit: 10000
    };

  Api.blob('/messages/export' + qs(params)).then(function (blob) {
    const url = URL.createObjectURL(blob);
    const a = el('a', {
      href: url,
      download: 'riwayat-' + (label ? label + '-' : '') + new Date().toISOString().slice(0, 10) + '.xlsx'
    });
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    Toast.ok('Excel terunduh.');
  }).catch(function (err) {
    Toast.apiError(err);
  });
}

function bulkDelete() {
  const f = PageRiwayat.filters;
  const body = el('div', {}, [
    el('p', { text: 'Hapus permanen pesan yang cocok dengan filter saat ini.' }),
    el('div', { class: 'alert alert-danger', style: 'margin-top:12px' }, [
      el('strong', { text: 'Tidak bisa dibatalkan. ' }),
      'Saran: export Excel dulu sebelum menghapus.'
    ]),
    el('div', { style: 'margin-top:12px;font-size:.85rem;color:var(--text-2)' }, [
      'Filter aktif: ',
      el('strong', {
        text: [
          f.device_id ? 'device#' + f.device_id : 'semua device',
          f.direction ? 'arah ' + f.direction : '',
          f.source ? 'sumber ' + f.source : '',
          f.search ? 'cari "' + f.search + '"' : '',
          f.date_from || f.date_to ? (f.date_from || 'awal') + ' s/d ' + (f.date_to || 'akhir') : ''
        ].filter(Boolean).join(' · ')
      })
    ])
  ]);

  confirmDialog({
    title: 'Hapus riwayat permanen?',
    body: body,
    okText: 'Hapus Permanen'
  }).then(function (yes) {
    if (!yes) return;

    const payload = {};
    if (f.device_id) payload.device_id = parseInt(f.device_id, 10);
    if (f.date_to) payload.date_to = f.date_to;

    Api.deleteMessages(payload).then(function (r) {
      Toast.ok(fmtNum(r.deleted) + ' pesan dihapus.');
      PageRiwayat.reload();
    }).catch(Toast.apiError);
  });
}