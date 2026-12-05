/* =============================================================================
   Halaman: Devices
   ========================================================================== */

/** Daftar device + pencarian + rentang tanggal dibuat dari form. */
function devicesQuery() {
  const q = { limit: PageDevices.paging.limit, offset: PageDevices.paging.offset };
  const s = $id('devSearch');
  const text = s ? String(s.value || '').trim() : '';
  if (text) q.search = text;
  const st = $id('devStatusFilter');
  if (st && st.value) q.status = st.value;
  const tp = $id('devTypeFilter');
  if (tp && tp.value) q.type = tp.value;
  return Object.assign(q, readDateFilter('devFrom', 'devTo'));
}

/* ---- auto-refresh: mengikuti status device ----------------------------------
   Device yang sedang menyambung (initializing, waiting_scan, connecting,
   reconnecting) diperbarui lebih sering supaya perubahannya langsung terlihat.
   Kalau semua sudah stabil, cukup jarang. Perubahan status memunculkan
   notifikasi, dan waktu pembaruan terakhir ditampilkan. */
const TRANSITIONAL_STATUS = ['initializing', 'waiting_scan', 'connecting', 'reconnecting'];
const DEVICE_POLL_BUSY_MS = 2000;
const DEVICE_POLL_IDLE_MS = 6000;

function isTransitionalDevice(d) {
  return !!d && TRANSITIONAL_STATUS.indexOf(d.status) !== -1;
}

/** Notifikasi saat status berubah antar-pembaruan. Pembacaan pertama hanya mencatat. */
function announceDeviceChanges(prev, items) {
  items.forEach(function (d) {
    const before = prev[d.id];
    if (before === undefined || before === d.status) return;
    if (d.status === 'connected') {
      Toast.ok('"' + d.name + '" terhubung.');

      // Jika modal QR / Tautkan WhatsApp sedang terbuka untuk device ini,
      // tutup modal secara otomatis agar pengalaman pengguna lebih responsif & premium.
      const mQr = $id('modalQr');
      if (mQr && mQr.classList.contains('open')) {
        const activeDevId = mQr.getAttribute('data-id');
        if (!activeDevId || String(activeDevId) === String(d.id)) {
          Modal.close('modalQr');
          if (pairingPollTimer) {
            clearInterval(pairingPollTimer);
            pairingPollTimer = null;
          }
          if (pairingConnectedTimer) {
            clearInterval(pairingConnectedTimer);
            pairingConnectedTimer = null;
          }
        }
      }
    } else if (d.status === 'disconnected' || d.status === 'failed') {
      Toast.warn('"' + d.name + '" terputus.');
    }
  });
}

function clockNow() {
  const t = new Date();
  const p = function (n) { return String(n).padStart(2, '0'); };
  return p(t.getHours()) + ':' + p(t.getMinutes()) + ':' + p(t.getSeconds());
}

/** Semua device (sampai 200) untuk statistik dan notifikasi: tidak ikut dipaging. */
const DEVICE_ALL_LIMIT = 200;

/** Pager device: pindah halaman lalu muat ulang dari server. */
function devicePager(total) {
  return pagerBar({
    total: total,
    limit: PageDevices.paging.limit,
    offset: PageDevices.paging.offset,
    onChange: function (p) {
      PageDevices.paging.limit = p.limit;
      PageDevices.paging.offset = p.offset;
      PageDevices.refresh();
    }
  });
}

const PageDevices = {
  paging: { limit: 20, offset: 0 },
  title: 'Devices',
  sub: 'Kelola akun WhatsApp yang ditautkan',

  async render() {
    const [res, all, devices] = await Promise.all([
      Api.devices(devicesQuery()),
      Api.devices({ limit: DEVICE_ALL_LIMIT }),
      loadDevices(true)
    ]);

    const rows = (res && res.items) || [];
    const allRows = (all && all.items) || [];

    // Header dikosongkan: tombol utama ada di bawah kartu, sesuai pola tiap menu.
    setHeadActions(null);

    const body = el('div', { id: 'deviceTable' }, deviceTableOrEmpty(rows));

    // ---- modal handlers (sekali saja, thanks flag) ----
    if (!PageDevices._wired) {
      wireDeviceModals();
      PageDevices._wired = true;
    }

    // Jika belum ada device sama sekali: sembunyikan tabel riwayat dan statistik kosong,
    // gantikan dengan halaman penuh ajakan membuat device baru.
    if (!allRows.length && !devicesQuery().search && !devicesQuery().from && !devicesQuery().to) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum ada device',
            'Device adalah satu nomor WhatsApp yang ditautkan lewat QR. Tanpa device, WA Sender, Blast, Bot, dan menu lain belum bisa dipakai.',
            'device',
            perangkatHanyaLihat() ? null : {
              label: 'Buat Device Sekarang',
              onclick: function () { if (typeof openAddDevice === 'function') openAddDevice(); }
            },
            true
          )
        ]),
        mount: function () { return function () {}; }
      };
    }

    const node = el('div', {}, [
      el('div', { id: 'deviceStats' }, deviceStatsGrid(allRows)),
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Riwayat Device' }),
          el('div', { class: 'card-tools' }, [
            el('button', {
              class: 'btn btn-sm',
              type: 'button',
              id: 'btnToggleDevFilter',
              onclick: function () {
                const d = $id('devFilterDrawer');
                if (d) d.style.display = d.style.display === 'none' ? 'flex' : 'none';
              }
            }, [icon('filter', 14), el('span', { class: 'btn-text', text: 'Filter' })]),
            el('button', {
              class: 'btn btn-primary btn-sm hanya-admin', type: 'button', onclick: openAddDevice
            }, [icon('plus', 14), el('span', { class: 'btn-text', text: 'Buat Device' })]),
            el('button', {
              class: 'btn btn-sm btn-icon-mobile', type: 'button',
              onclick: function () { PageDevices.refresh(); },
              title: 'Refresh Data', 'aria-label': 'Refresh Data'
            }, [icon('refresh', 14), el('span', { class: 'btn-text', text: 'Refresh' })])
          ])
        ]),
        el('div', { id: 'devFilterDrawer', class: 'dev-filter-bar', style: 'display:none;margin-bottom:12px;' }, [
          searchToggle({
            id: 'devSearch', placeholder: 'Cari nama, device code, atau nomor...', label: 'Cari device',
            onSearch: function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }
          }),
          el('select', {
            id: 'devStatusFilter',
            'aria-label': 'Filter status device',
            onchange: function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }
          }, [
            el('option', { value: '', text: 'Semua Status' }),
            el('option', { value: 'connected', text: 'Terhubung (Online)' }),
            el('option', { value: 'waiting_group', text: 'Menunggu QR / Sync' }),
            el('option', { value: 'offline_group', text: 'Offline / Terputus' }),
            (typeof WagwStore !== 'undefined' && WagwStore.user && WagwStore.user.role === 'superadmin')
              ? el('option', { value: 'judol', text: '⚠ Terindikasi Judol' })
              : null
          ]),
          el('select', {
            id: 'devTypeFilter',
            'aria-label': 'Filter tipe device',
            onchange: function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }
          }, [
            el('option', { value: '', text: 'Semua Tipe' }),
            el('option', { value: 'wa', text: 'WhatsApp QR' }),
            el('option', { value: 'chrome', text: 'Ekstensi Chrome' })
          ]),
          dateFilterGroup('devFrom', 'devTo', function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }, 'Filter Riwayat Device'),
          el('button', {
            class: 'btn btn-sm', type: 'button',
            onclick: function () {
              ['devSearch', 'devStatusFilter', 'devTypeFilter', 'devFrom', 'devTo'].forEach(function (id) {
                const node = $id(id);
                if (node) node.value = '';
              });
              PageDevices.paging.offset = 0;
              PageDevices.refresh();
            }
          }, 'Reset')
        ]),
        el('div', { id: 'deviceUpdated', class: 'cell-sub', style: 'margin-bottom:8px' }),
        body,
        el('div', { id: 'devicePager' }, devicePager((res && res.total) || 0))
      ])
    ]);

    return {
      node: node,
      mount: function () {
        // Auto-refresh adaptif (lihat konstanta di atas). Berhenti saat halaman ditutup.
        let stopped = false;
        let timer = null;
        let primed = false;
        const prev = {};

        function getTableSig(items, total) {
          if (!Array.isArray(items)) return '';
          let sig = 'total:' + (total || 0) + ';';
          for (let i = 0; i < items.length; i++) {
            const d = items[i];
            if (!d) continue;
            sig += (d.id || '') + ':' + (d.status || '') + ':' + (d.name || '') + ':' +
                   (d.pretty_phone || d.phone_number || '') + ':' + (d.last_seen_at || '') + ':' +
                   (d.active_replies || 0) + ':' + (d.message_count || 0) + ':' +
                   (d.message_today_count || 0) + ':' + (d.message_in_count || 0) + ':' +
                   (d.queue_pending_count || 0) + ':' + (d.gateway_status_note || '') + ';';
          }
          return sig;
        }

        function getStatsSig(items) {
          const c = deviceCounts(items);
          return c.online + ':' + c.waiting + ':' + c.offline + ':' + c.chrome + ':' + c.total;
        }

        let lastTableSig = getTableSig(rows, (res && res.total) || 0);
        let lastStatsSig = getStatsSig(allRows);

        function paint(page, allItems) {
          const t = $id('deviceTable');
          const s = $id('deviceStats');
          const u = $id('deviceUpdated');
          const pg = $id('devicePager');

          const newTableSig = getTableSig(page.items, page.total || 0);
          const newStatsSig = getStatsSig(allItems);

          // Simpan posisi scroll sebelum mutasi DOM agar di mobile layar tidak mental ke atas
          const prevScrollY = window.scrollY || window.pageYOffset || (document.documentElement && document.documentElement.scrollTop) || (document.body && document.body.scrollTop) || 0;

          if (t && newTableSig !== lastTableSig) {
            lastTableSig = newTableSig;
            // Kunci tinggi kontainer sementara agar scroll position tidak di-clamp ke 0 saat DOM direfresh
            const prevHeight = t.offsetHeight;
            if (prevHeight > 0) t.style.minHeight = prevHeight + 'px';

            const newContent = deviceTableOrEmpty(page.items);
            if (typeof t.replaceChildren === 'function') {
              t.replaceChildren(newContent);
            } else {
              clear(t);
              t.appendChild(newContent);
            }

            if (prevHeight > 0) {
              if (typeof requestAnimationFrame === 'function') {
                requestAnimationFrame(function () { if (t) t.style.minHeight = ''; });
              } else {
                setTimeout(function () { if (t) t.style.minHeight = ''; }, 0);
              }
            }
          }

          if (s && newStatsSig !== lastStatsSig) {
            lastStatsSig = newStatsSig;
            const newStats = deviceStatsGrid(allItems);
            if (typeof s.replaceChildren === 'function') {
              s.replaceChildren(newStats);
            } else {
              clear(s);
              s.appendChild(newStats);
            }
          }

          if (pg) renderInto(pg, devicePager(page.total || 0));
          if (u) u.textContent = 'Diperbarui ' + clockNow();

          // Kembalikan posisi scroll jika sempat bergeser karena pergantian elemen
          if (prevScrollY > 0) {
            const currentScrollY = window.scrollY || window.pageYOffset || (document.documentElement && document.documentElement.scrollTop) || (document.body && document.body.scrollTop) || 0;
            if (Math.abs(currentScrollY - prevScrollY) > 2) {
              window.scrollTo({ top: prevScrollY, left: 0, behavior: 'instant' });
            }
          }
        }

        function schedule(ms) {
          if (!stopped) timer = setTimeout(tick, ms);
        }

        function tick() {
          if (stopped) return;
          clearTimeout(timer);
          Promise.all([
            Api.devices(devicesQuery()),
            Api.devices({ limit: DEVICE_ALL_LIMIT })
          ]).then(function (r) {
            if (stopped) return;
            const page = r[0] || {};
            const allItems = (r[1] && r[1].items) || [];
            if (primed) announceDeviceChanges(prev, allItems);
            allItems.forEach(function (d) { prev[d.id] = d.status; });
            primed = true;
            paint({ items: page.items || [], total: page.total || 0 }, allItems);
            schedule(allItems.some(isTransitionalDevice) ? DEVICE_POLL_BUSY_MS : DEVICE_POLL_IDLE_MS);
          }).catch(function () {
            schedule(DEVICE_POLL_IDLE_MS);
          });
        }

        PageDevices._reloadTable = tick;
        tick();
        return function () {
          stopped = true;
          clearTimeout(timer);
          PageDevices._reloadTable = null;
        };
      }
    };
  },

  refresh: function () {
    if (typeof PageDevices._reloadTable === 'function') {
      PageDevices._reloadTable();
    } else {
      Router.resolve();
    }
  }
};

/* --------------------------------------------------------------- stats -- */

/**
 * Offline = semua yang bukan connected (offline, disconnected, failed, menunggu
 * QR), supaya Online + Offline selalu sama dengan Total.
 *
 * shortcut: dihitung dari halaman pertama (limit 100), naikkan ke endpoint
 * agregat kalau device pernah lebih dari 100.
 */
function deviceCounts(rows) {
  const list = Array.isArray(rows) ? rows : [];
  const online = list.filter(function (d) { return d && d.status === 'connected'; }).length;
  const waiting = list.filter(function (d) { return d && TRANSITIONAL_STATUS.indexOf(d.status) !== -1; }).length;
  const chrome = list.filter(function (d) { return d && String(d.device_code || '').indexOf('CHROME_EXT') === 0; }).length;
  const offline = Math.max(0, list.length - online - waiting);
  return { online: online, waiting: waiting, offline: offline, chrome: chrome, total: list.length };
}

function deviceStatsGrid(rows) {
  const c = deviceCounts(rows);
  const waCount = Math.max(0, c.total - c.chrome);
  return el('div', { class: 'grid grid-4', style: 'margin-bottom:18px' }, [
    statCard('Online (Siap Kirim)', c.online, 'terhubung aktif', 'device', 'accent'),
    statCard('Menunggu QR / Sync', c.waiting, 'sedang menyambung / scan', 'device', c.waiting > 0 ? 'warn' : ''),
    statCard('Offline / Terputus', c.offline, 'perlu scan QR / restart', 'device', c.offline > 0 ? 'danger' : ''),
    statCard('Total Devices', c.total, waCount + ' WA QR · ' + c.chrome + ' Chrome Ext', 'device', '')
  ]);
}

function deviceTableOrEmpty(rows) {
  return rows.length
    ? deviceTable(rows)
    : emptyState(
        'Belum ada device',
        'Device adalah satu nomor WhatsApp yang ditautkan lewat QR. Tanpa device, WA Sender, Blast, Bot, dan menu lain belum bisa dipakai.',
        'device',
        perangkatHanyaLihat() ? null : {
          label: 'Buat Device Sekarang',
          onclick: function () { if (typeof openAddDevice === 'function') openAddDevice(); }
        }
      );
}

/* --------------------------------------------------------------- table -- */

/** Operator hanya melihat status device owner-nya; tidak ada tombol atau detail. */
function perangkatHanyaLihat() {
  const u = (typeof WagwStore !== 'undefined' && WagwStore.user) ? WagwStore.user : null;
  return !!u && u.role === 'operator';
}

function deviceTableOperator(rows) {
  return el('div', { class: 'table-wrap' }, [
    el('table', { class: 'table-stack' }, [
      el('thead', {}, [
        el('tr', {}, [el('th', { text: 'Device' }), el('th', { text: 'Status' })])
      ]),
      el('tbody', {}, rows.map(deviceRowOperator))
    ])
  ]);
}

function deviceRowOperator(d) {
  return el('tr', {}, [
    el('td', { 'data-label': 'Device' },
      el('span', { class: 'cell-strong', text: d.name || ('Device #' + (d.id || 0)) })),
    el('td', { 'data-label': 'Status' }, statusBadge(d.status || 'offline'))
  ]);
}

function deviceTable(rows) {
  if (perangkatHanyaLihat()) return deviceTableOperator(rows);
  return el('div', { class: 'table-wrap' }, [
    el('table', { class: 'table-stack' }, [
      el('thead', {}, [
        el('tr', {}, [
          el('th', { text: 'Device' }),
          el('th', { text: 'Nomor' }),
          el('th', { text: 'Status' }),
          el('th', { class: 'nowrap', text: 'Aktivitas' }),
          el('th', { class: 'actions', text: 'Aksi' })
        ])
      ]),
      el('tbody', {}, rows.map(deviceRow))
    ])
  ]);
}

function deviceRow(d) {
  const isSuper = !!(WagwStore.user && WagwStore.user.role === 'superadmin');
  let ownerBadge = null;
  if (isSuper) {
    const ownerName = d.owner_name || d.owner_username || 'Tanpa Pemilik';
    const ownerSub = d.owner_business ? ' (' + d.owner_business + ')' : (d.owner_username ? ' @' + d.owner_username : '');
    const tierLbl = d.owner_tier ? ' [' + String(d.owner_tier).toUpperCase() + ']' : '';
    const isOwnerJudol = Number(d.owner_blocked_judol || 0) === 1 || Number(d.owner_judol_count || 0) > 0;
    ownerBadge = el('div', {}, [
      el('div', { class: 'cell-sub', style: 'color:#0284c7;font-weight:600;margin-top:2px;' }, [
        icon('user', 12),
        ' ' + ownerName + ownerSub + tierLbl
      ]),
      isOwnerJudol ? el('div', {
        style: 'margin-top:3px;display:inline-block;padding:1px 7px;border-radius:6px;background:rgba(239,68,68,0.14);color:#ef4444;font-size:11px;font-weight:700;',
        text: '⚠ Terindikasi Judol (' + Number(d.owner_judol_count || 0) + 'x)'
      }) : null
    ]);
  }

  return el('tr', {}, [
    // ID tetap terlihat: ini devices.id (angka, bisa diubah lewat "Ubah ID"),
    // bukan device_code (nama folder session) - keduanya sering tertukar.
    el('td', { 'data-label': 'Device' }, [
      el('button', { class: 'link-btn cell-strong', type: 'button', title: 'Lihat detail',
        text: d.name || d.device_code, onclick: function () { showDeviceDetail(d); } }),
      el('div', { class: 'cell-sub mono', text: '#' + d.id + ' · ' + d.device_code }),
      d.created_at ? el('div', { class: 'cell-sub', text: 'Dibuat: ' + fmtDateTime(d.created_at) }) : null,
      (d.device_code || '').startsWith('CHROME_EXT')
        ? el('div', { style: 'margin-top:4px;' }, [
            el('span', { class: 'badge badge-info', style: 'font-size:10px;padding:1px 7px;', text: 'Ekstensi Chrome' })
          ])
        : null,
      ownerBadge
    ]),
    el('td', { class: 'nowrap', 'data-label': 'Nomor' }, d.pretty_phone
      ? el('span', { class: 'mono', text: d.pretty_phone })
      : el('span', { class: 'badge badge-muted', text: 'belum diisi' })),
    el('td', { 'data-label': 'Status' }, [
      statusBadge(d.status),
      (d.status === 'connected' && d.is_inactive_7d)
        ? el('div', {
            style: 'margin-top:3px;display:inline-block;padding:1px 7px;border-radius:6px;background:rgba(245,158,11,0.16);color:#b45309;font-size:11px;font-weight:700;',
            text: '⚠ Tidak mengirim 7 hari'
          })
        : null,
      el('div', { class: 'cell-sub',
        text: d.last_seen_at ? 'Heartbeat: ' + fmtAgo(d.last_seen_at) : 'Belum pernah aktif' }),
      // Dipotong di tabel; klik untuk membaca utuh di detail.
      d.gateway_status_note
        ? el('button', { class: 'link-btn cell-sub', type: 'button', title: 'Lihat catatan lengkap',
            text: truncate(d.gateway_status_note, 45), onclick: function () { showDeviceDetail(d); } })
        : null
    ]),
    el('td', { 'data-label': 'Aktivitas' },
      el('div', { class: 'cell-sub', style: 'line-height:1.5;' }, [
        el('div', {}, [
          el('strong', { style: 'color:var(--text);', text: fmtNum(d.message_today_count || 0) }),
          ' keluar hari ini · ',
          isSuper
            ? el('button', {
                class: 'link-btn',
                type: 'button',
                title: 'Lihat riwayat pesan keluar device (Super Admin)',
                text: fmtNum(d.message_count || 0) + ' total keluar',
                onclick: function () { showDeviceMessages(d); }
              })
            : el('span', { text: fmtNum(d.message_count || 0) + ' total keluar' })
        ]),
        el('div', {}, [
          isSuper
            ? el('button', {
                class: 'link-btn',
                type: 'button',
                title: 'Lihat riwayat pesan masuk device (Super Admin)',
                text: fmtNum(d.message_in_count || 0) + ' masuk',
                onclick: function () { showDeviceMessages(d, 'in'); }
              })
            : el('span', { text: fmtNum(d.message_in_count || 0) + ' masuk' }),
          ' · ' +
          fmtNum(d.active_replies || 0) + ' rule bot · ' +
          fmtNum(d.queue_pending_count || 0) + ' antre'
        ])
      ])),
    el('td', { class: 'actions', 'data-label': 'Aksi' },
      el('div', { class: 'device-actions' }, [
        // Belum terhubung = langkah berikutnya pasti scan QR, jadi tombolnya
        // ditonjolkan; kalau sudah terhubung QR hanya tombol biasa.
        deviceActionBtn('QR', 'qr', d, showQr, d.status !== 'connected', true),
        deviceActionBtn('Detail', 'search', d, showDeviceDetail),
        deviceActionBtn('Edit', 'edit', d, openEditDevice, false, true),
        deviceActionBtn('Ubah ID', 'hash', d, changeDeviceId, false, true),
        deviceActionBtn('Restart', 'refresh', d, restartDevice, false, true),
        (isSuper && d.status === 'connected' && d.is_inactive_7d && typeof PageHome !== 'undefined')
          ? el('button', {
              class: 'btn btn-sm btn-primary',
              type: 'button',
              title: 'Kirim pesan promo/peringatan ke pemilik device',
              'data-action': 'device-send-promo',
              'data-id': String(d.id),
              onclick: function () { PageHome.openDevicePromoModal(d, 'inactive'); }
            }, [icon('send', 13), 'Kirim Promo'])
          : null,
        (isSuper && d.status === 'connected') ? deviceActionBtn('Disconnect', 'x', d, disconnectDevice, false, true) : null,
        deviceActionBtn('Hapus', 'trash', d, deleteDevice, false, true)
      ]))
  ]);
}

/** Pengaturan device hanya untuk admin. Kalau data user belum termuat, dianggap admin: server tetap menolak. */
function perangkatBisaKelola(user) {
  return !user || user.role === 'admin' || user.role === 'superadmin';
}

function deviceActionBtn(label, iconName, d, handler, primary, hanyaAdmin) {
  const btn = el('button', {
    class: 'btn btn-sm' + (iconName === 'trash' ? ' btn-danger' : '') + (primary ? ' btn-primary' : '') + (hanyaAdmin ? ' hanya-admin' : ''),
    type: 'button',
    title: label,
    // Penanda ini dipakai changeDeviceId untuk menonaktifkan tombolnya
    // selama request berjalan, supaya klik ganda tidak mengirim dua
    // permintaan pindah id.
    'data-action': 'device-' + iconName,
    'data-id': String(d.id),
    onclick: function () { handler(d); }
  }, [icon(iconName, 13), label]);
  return btn;
}

/* --------------------------------------------------------------- detail -- */

/** Semua info satu device, tanpa dipotong seperti di tabel. */
function showDeviceDetail(d) {
  const kv = function (label, value) {
    return el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: label }),
      el('span', { class: 'v', style: 'white-space:pre-wrap', text: value })
    ]);
  };
  const title = $id('devDetailTitle');
  if (title) title.textContent = d.name || d.device_code;

  renderInto($id('devDetailBody'), el('div', {}, [
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Status' }),
      el('span', { class: 'v' }, statusBadge(d.status))
    ]),
    d.gateway_status_note
      ? el('div', { class: 'alert alert-info', style: 'white-space:pre-wrap;word-break:break-word;margin:10px 0' },
          ['Catatan gateway: ' + d.gateway_status_note])
      : null,
    kv('Nama', d.name || '-'),
    kv('Pemilik / User', (d.owner_name ? d.owner_name + ' (@' + (d.owner_username || '') + ')' : (d.owner_username || 'Tanpa Pemilik')) + (d.owner_business ? ' · ' + d.owner_business : '')),
    kv('Device ID', '#' + d.id),
    kv('Device Code', d.device_code || '-'),
    kv('Nomor', d.pretty_phone || 'belum diisi'),
    kv('Terakhir aktif', d.last_seen_at
      ? fmtDateTime(d.last_seen_at) + ' (' + fmtAgo(d.last_seen_at) + ')' : 'belum pernah aktif'),
    kv('Rule aktif', fmtNum(d.active_replies || 0)),
    kv('Total pesan', fmtNum(d.message_count || 0)),
    kv('Catatan', d.notes || '-'),
    kv('Dibuat', d.created_at ? fmtDateTime(d.created_at) : '-'),
    kv('Diperbarui', d.updated_at ? fmtDateTime(d.updated_at) : '-')
  ]));
  Modal.open('modalDeviceDetail');
}

/* ---------------------------------------------------------------- modal -- */

function openAddDevice() {
  const code = $id('mAdCode');
  const name = $id('mAdName');
  if (code) code.value = '';
  if (name) name.value = '';
  const phone = $id('mAdPhone');
  if (phone) phone.value = '';
  // Dikosongkan: device baru boleh membiarkan AUTO_INCREMENT yang memberi
  // nomor. Diisi hanya saat ingin menyalin id dari program lama.
  const id = $id('mAdId');
  if (id) id.value = '';
  Modal.open('modalAddDevice');
}

/**
 * Pasang handler modal. Aman dipanggil lebih dari sekali.
 * Element markup modal ada di app.html; kalau halaman ini dirender
 * di luar app (mis. smoke test), element tidak ada dan kita lewati saja.
 */
function wireDeviceModals() {
  const need = ['mAdSubmit', 'mEdSubmit', 'qrRefresh']
    .map(function (id) { return $id(id); });
  if (need.some(function (n) { return !n; })) {
    console.warn('[devices] markup modal tidak ditemukan, handler dilewati');
    return;
  }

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

    const wantedId = val('mAdId');

    btn.disabled = true;
    Api.createDevice(code, name, val('mAdPhone'), wantedId)
      .then(function (d) {
        btn.disabled = false; // tombol dikunci saat submit; harus dibuka lagi supaya device berikutnya bisa dibuat
        Modal.close('modalAddDevice');
        Toast.ok('Device "' + d.name + '" dibuat. Sedang disiapkan. QR akan muncul sebentar lagi.');
        return loadDevices(true).then(function () {
          PageDevices.refresh();
          // Buka QR otomatis supaya user tinggal scan
          setTimeout(function () { showQr(d); }, 700);
        });
      })
      .catch(function (err) {
        btn.disabled = false;
        if (err instanceof ApiError && err.fields) {
          if (err.fields.device_id) {
            Toast.error('Device ID: ' + err.fieldText('device_id'));
          } else if (err.fields.device_code) {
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

    // Pemilik menentukan kunci Gemini yang dipakai bot device ini.
    // Hanya admin/superadmin yang bisa mengatur pemilik device.
    const currentUser = (typeof WagwStore !== 'undefined' && WagwStore.user) ? WagwStore.user : null;
    const isAdmin = perangkatBisaKelola(currentUser);
    if (isAdmin) {
      patch.created_by = $id('mEdOwner').value || null;
    }

    // Device code hanya dikirim kalau berubah. Kalau selalu dikirim, kode
    // lama ikut terkirim ulang dan server menganggapnya bentrok dengan
    // dirinya sendiri.
    const oldCode = $id('modalEditDevice').getAttribute('data-code') || '';
    const newCode = val('mEdCode');
    if (newCode !== oldCode) {
      if (!newCode) {
        Toast.warn('Device code tidak boleh kosong.');
        $id('mEdCode').focus();
        return;
      }
      patch.device_code = newCode;
    }

    btn.disabled = true;
    Api.updateDevice(id, patch)
      .then(function (res) {
        btn.disabled = false; // sama seperti tambah device: dibuka lagi setelah sukses
        Modal.close('modalEditDevice');
        // code_changed hanya true kalau device_code benar-benar diganti.
        // Kalau tidak, pesan singkat tetap cukup.
        if (res && res.code_changed) {
          Toast.ok('Device code "' + oldCode + '" -> "' + patch.device_code
            + '". Antrean ikut dipindah.');
        } else {
          Toast.ok('Device diperbarui.');
        }
        return loadDevices(true).then(function () {
          PageDevices.refresh();
          // QR ikut memakai kode baru, jadi harus dimuat ulang supaya
          // tautan yang dibagikan tidak menunjuk folder yang sudah tidak ada.
          if (res && res.code_changed) {
            loadQr(id);
          }
        });
      })
      .catch(function (err) {
        btn.disabled = false;
        if (err instanceof ApiError && err.fields && err.fields.device_code) {
          Toast.error('Device code: ' + err.fieldText('device_code'));
        } else {
          Toast.apiError(err);
        }
      });
  });

  /* ---- refresh QR ---- */
  $id('qrRefresh').addEventListener('click', function () {
    const id = $id('modalQr').getAttribute('data-id');
    loadQr(id);
  });

  /* ---- tab switcher di modal QR/Pairing ---- */
  const tabBtnQr = $id('tabBtnQr');
  const tabBtnPairing = $id('tabBtnPairing');
  const tabContentQr = $id('tabContentQr');
  const tabContentPairing = $id('tabContentPairing');

  function switchConnectTab(tab) {
    if (tab === 'qr') {
      if (tabBtnQr) tabBtnQr.className = 'btn btn-sm btn-primary';
      if (tabBtnPairing) tabBtnPairing.className = 'btn btn-sm';
      if (tabContentQr) tabContentQr.style.display = '';
      if (tabContentPairing) tabContentPairing.style.display = 'none';
      const id = $id('modalQr').getAttribute('data-id');
      if (id) loadQr(id);
    } else {
      if (tabBtnQr) tabBtnQr.className = 'btn btn-sm';
      if (tabBtnPairing) tabBtnPairing.className = 'btn btn-sm btn-primary';
      if (tabContentQr) tabContentQr.style.display = 'none';
      if (tabContentPairing) tabContentPairing.style.display = '';
    }
  }

  if (tabBtnQr) tabBtnQr.addEventListener('click', function () { switchConnectTab('qr'); });
  if (tabBtnPairing) tabBtnPairing.addEventListener('click', function () { switchConnectTab('pairing'); });

  /* ---- request pairing code ---- */
  const btnPairing = $id('btnRequestPairing');
  if (btnPairing) {
    btnPairing.addEventListener('click', function () {
      const id = $id('modalQr').getAttribute('data-id');
      const phone = ($id('pairingPhone') && $id('pairingPhone').value) || '';
      if (!phone.trim()) {
        Toast.warn('Nomor WhatsApp wajib diisi.');
        if ($id('pairingPhone')) $id('pairingPhone').focus();
        return;
      }

      btnPairing.disabled = true;
      btnPairing.innerHTML = '<span class="spinner" style="display:inline-block;width:14px;height:14px;margin:0 6px 0 0;vertical-align:middle;border-width:2px;"></span> Sedang meminta kode ke server...';

      Api.requestPairingCode(id, phone.trim())
        .then(function (res) {
          if (res && res.code) {
            btnPairing.disabled = false;
            btnPairing.textContent = 'Dapatkan Kode Pairing (8 Digit)';
            tampilPairingCode(res.code);
            Toast.ok('Kode pairing berhasil didapatkan!');
            startPairingConnectedPolling(id);
          } else {
            btnPairing.disabled = true;
            btnPairing.innerHTML = '<span class="spinner" style="display:inline-block;width:14px;height:14px;margin:0 6px 0 0;vertical-align:middle;border-width:2px;"></span> Menghubungkan ke WhatsApp...';
            Toast.ok('Permintaan terkirim ke WhatsApp. Sedang mengambil kode...');
            pollPairingCode(id, btnPairing);
          }
        })
        .catch(function (err) {
          btnPairing.disabled = false;
          btnPairing.textContent = 'Dapatkan Kode Pairing (8 Digit)';
          Toast.apiError(err);
        });
    });
  }

  /* ---- copy pairing code ---- */
  const btnCopy = $id('btnCopyPairingCode');
  if (btnCopy) {
    btnCopy.addEventListener('click', function () {
      const code = ($id('pairingCodeDisplay') && $id('pairingCodeDisplay').textContent) || '';
      if (code) {
        copyText(code.trim())
          .then(function () { Toast.ok('Kode pairing disalin!'); })
          .catch(function () { Toast.error('Gagal menyalin.'); });
      }
    });
  }
}

let pairingPollTimer = null;
let pairingConnectedTimer = null;

function stopPairingTimers() {
  if (pairingPollTimer) {
    clearInterval(pairingPollTimer);
    pairingPollTimer = null;
  }
  if (pairingConnectedTimer) {
    clearInterval(pairingConnectedTimer);
    pairingConnectedTimer = null;
  }
}

function startPairingConnectedPolling(deviceId) {
  if (pairingConnectedTimer) clearInterval(pairingConnectedTimer);
  let pollCount = 0;
  pairingConnectedTimer = setInterval(function () {
    pollCount++;
    const m = $id('modalQr');
    if (!m || !m.classList.contains('open')) {
      stopPairingTimers();
      return;
    }
    // Cek status pairing code dan device status
    Api.getPairingCode(deviceId).then(function (res) {
      if (res && res.status === 'connected') {
        stopPairingTimers();
        const namaDevice = res.name ? ('"' + res.name + '" ') : '';
        Toast.ok(namaDevice + 'berhasil terhubung ke WhatsApp!');
        Modal.close('modalQr');
        loadDevices(true).then(function () {
          PageDevices.refresh();
        });
      } else if (pollCount >= 90) { // Berhenti setelah 3 menit (90 * 2 detik)
        stopPairingTimers();
      }
    }).catch(function () {
      if (pollCount >= 90) {
        stopPairingTimers();
      }
    });
  }, 2000);
}

function pollPairingCode(deviceId, btnElement) {
  if (pairingPollTimer) clearInterval(pairingPollTimer);
  let count = 0;
  pairingPollTimer = setInterval(function () {
    count++;
    Api.getPairingCode(deviceId).then(function (res) {
      if (res && res.code) {
        clearInterval(pairingPollTimer);
        pairingPollTimer = null;
        if (btnElement) {
          btnElement.disabled = false;
          btnElement.textContent = 'Dapatkan Kode Pairing (8 Digit)';
        }
        tampilPairingCode(res.code);
        Toast.ok('Kode pairing didapatkan!');
        startPairingConnectedPolling(deviceId);
      } else if (res && res.status === 'connected') {
        stopPairingTimers();
        if (btnElement) {
          btnElement.disabled = false;
          btnElement.textContent = 'Dapatkan Kode Pairing (8 Digit)';
        }
        const namaDevice = res.name ? ('"' + res.name + '" ') : '';
        Toast.ok(namaDevice + 'berhasil terhubung ke WhatsApp!');
        Modal.close('modalQr');
        loadDevices(true).then(function () {
          PageDevices.refresh();
        });
      } else if (count >= 12) {
        clearInterval(pairingPollTimer);
        pairingPollTimer = null;
        if (btnElement) {
          btnElement.disabled = false;
          btnElement.textContent = 'Dapatkan Kode Pairing (8 Digit)';
        }
        Toast.warn('Belum ada kode dari WhatsApp. Pastikan gateway NodeJS aktif atau coba Scan QR.');
      }
    }).catch(function () {
      if (count >= 12) {
        clearInterval(pairingPollTimer);
        pairingPollTimer = null;
        if (btnElement) {
          btnElement.disabled = false;
          btnElement.textContent = 'Dapatkan Kode Pairing (8 Digit)';
        }
      }
    });
  }, 2000);
}

function tampilPairingCode(code) {
  const box = $id('pairingCodeResult');
  const disp = $id('pairingCodeDisplay');
  if (box && disp) {
    disp.textContent = code;
    box.style.display = '';
  }
}

/* --------------------------------------------------------------- aksi --- */

/**
 * Pindahkan device ke devices.id lain.
 *
 * Bedanya dari Edit: yang dipindah bukan kolom biasa, tapi primary key yang
 * dirujuk messages dan auto_replies. Karena itu konfirmasi menyebut device
 * code yang ikut terbawa, supaya operator tahu device_code tidak berubah.
 */
function changeDeviceId(d) {
  const next = window.prompt(
    'Device ID baru untuk "' + (d.name || d.device_code) + '".\n'
    + 'ID sekarang: ' + d.id + '\n\n'
    + 'Riwayat pesan dan aturan balasan ikut terbawa. '
    + 'Device code ("' + d.device_code + '") tidak berubah.\n\n'
    + 'ID baru:',
    String(d.id)
  );
  if (next === null) return;                 // dibatalkan

  const trimmed = String(next).trim();
  if (trimmed === '') {
    Toast.warn('ID baru tidak boleh kosong.');
    return;
  }
  // Dicek di server juga; ini cuma biar umpan baliknya cepat.
  if (!/^\d+$/.test(trimmed) || Number(trimmed) < 1) {
    Toast.warn('ID harus bilangan bulat positif.');
    return;
  }

  const btn = document.querySelector(
    'button[data-action="device-hash"][data-id="' + d.id + '"]');
  if (btn) btn.disabled = true;

  Api.updateDeviceId(d.id, trimmed)
    .then(function (dev) {
      Toast.ok('Device ID ' + d.id + ' -> ' + dev.id + '.');
      return loadDevices(true).then(function () { PageDevices.refresh(); });
    })
    .catch(function (err) {
      if (btn) btn.disabled = false;
      if (err instanceof ApiError && err.fields && err.fields.device_id) {
        Toast.error(err.fieldText('device_id'));
      } else {
        Toast.apiError(err);
      }
    });
}

function openEditDevice(d) {
  const m = $id('modalEditDevice');
  m.setAttribute('data-id', d.id);
  // Disimpan supaya Submit bisa membandingkan kode lama dengan yang diketik
  // dan hanya mengirim device_code kalau benar-benar berubah.
  m.setAttribute('data-code', d.device_code || '');
  $id('mEdCode').value = d.device_code || '';
  $id('mEdName').value = d.name || '';
  $id('mEdPhone').value = d.phone_number || '';
  $id('mEdNotes').value = d.notes || '';

  // Dropdown pemilik dipanggil SEBELUM Modal.open, tapi isinya sendiri
  // tidak Serialize: fillOwnerSelect() meng-return sebelum daftar user
  // datang. Kalau isi dropdown ikut di-await di sini, satu kegagalan
  // network akan membuat baris Modal.open() tidak pernah dieksekusi -
  // tombol Edit mati total tanpa pesan apa pun.
  fillOwnerSelect(d.created_by || null);
  $id('mEdSubmit').disabled = false;
  Modal.open('modalEditDevice');
}

/**
 * Isi dropdown pemilik device.
 *
 * Fungsi ini SENGAJA sinkron: daftar user datang dari server dan tidak
 * boleh menahan modal terbuka. Yang asinkron hanya perakitannya, lewat
 * .then di bawah.
 *
 * Device boleh tanpa pemilik: itu berarti WA Bot-nya hanya pakai rule
 * manual. Jadi ada opsi kosong yang eksplisit, bukan sekadar dropdown
 * yang kebetulan tidak berisi device ini.
 *
 * @param {number|string|null} current pemilik device ini sekarang
 */
function fillOwnerSelect(current) {
  const sel = $id('mEdOwner');
  if (!sel) return;

  const row = sel.closest('.form-row');
  const currentUser = (typeof WagwStore !== 'undefined' && WagwStore.user) ? WagwStore.user : null;
  const isAdmin = perangkatBisaKelola(currentUser);

  if (!isAdmin) {
    if (row) row.style.display = 'none';
    return;
  }
  if (row) row.style.display = '';

  // Versi minimal langsung dipasang: pemilik saat ini harus bisa
  // dipilih ulang walau daftar user belum datang.
  renderOwnerOptions(sel, [], current);

  activeUsers().then(function (users) {
    renderOwnerOptions(sel, users, current);
  });
}

/**
 * Susun <option> untuk dropdown pemilik.
 *
 * Pemilik yang sedang dipakai SELALU diberi opsi, walau tidak ada di
 * daftar user. Tanpa itu, operator yang menekan Simpan saat daftar user
 * gagal dimuat akan diam-diam melepas pemiliknya - dan AI device itu
 * langsung mati tanpa ada yang mengubah apa pun.
 */
function renderOwnerOptions(sel, users, current) {
  const list = Array.isArray(users) ? users : [];
  const opts = [el('option', { value: '', text: 'Tanpa pemilik (AI nonaktif)' })];

  const sudahAda = {};
  for (const u of list) {
    sudahAda[String(u.id)] = true;
    opts.push(el('option', {
      value: String(u.id),
      text: u.full_name || (u.username + ' (' + u.username + ')'),
      selected: String(u.id) === String(current || '')
    }));
  }

  if (current && !sudahAda[String(current)]) {
    opts.push(el('option', {
      value: String(current),
      text: 'Pemilik saat ini (#' + current + ')',
      selected: true
    }));
  }

  sel.replaceChildren(...opts);
}

/**
 * Daftar user aktif, diambil sekali lalu dipakai ulang.
 *
 * Cache dibuang kalau pemanggilannya gagal, supaya Transient error tidak
 * membuat dropdown kosong sampai halaman di-reload.
 *
 * Mengembalikan Promise - pemanggil WAJIB .then atau await, tidak boleh
 * meng-iterate langsung.
 */
let _usersCache = null;
function activeUsers() {
  if (_usersCache) return _usersCache;

  _usersCache = Api.users().catch(function () {
    _usersCache = null;
    return [];
  });

  return _usersCache;
}

function showQr(d) {
  const m = $id('modalQr');
  m.setAttribute('data-id', d.id);
  
  // Set nomor telepon otomatis di tab pairing jika sudah ada
  const phoneInput = $id('pairingPhone');
  if (phoneInput) {
    phoneInput.value = d.phone_number || '';
  }
  const pairingRes = $id('pairingCodeResult');
  if (pairingRes) {
    pairingRes.style.display = 'none';
  }

  // Reset tab kembali ke QR (utama)
  const tabBtnQr = $id('tabBtnQr');
  const tabBtnPairing = $id('tabBtnPairing');
  const tabContentQr = $id('tabContentQr');
  const tabContentPairing = $id('tabContentPairing');
  if (tabBtnQr) tabBtnQr.className = 'btn btn-sm btn-primary';
  if (tabBtnPairing) tabBtnPairing.className = 'btn btn-sm';
  if (tabContentQr) tabContentQr.style.display = '';
  if (tabContentPairing) tabContentPairing.style.display = 'none';

  loadQr(d.id);
  Modal.open('modalQr');

  const box = $id('qrShareBox');
  const currentUser = (typeof WagwStore !== 'undefined' && WagwStore.user) ? WagwStore.user : null;
  const isAdmin = perangkatBisaKelola(currentUser);

  if (!isAdmin) {
    if (box) box.style.display = 'none';
    return;
  }
  if (box) box.style.display = '';

  // Buat link QR tanpa session supaya bisa dibuka di HP / window lain.
  Api.deviceQrLink(d.id).then(function (r) {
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
    // Abaikan silently jika bukan hak akses agar tidak mengganggu proses scan QR
    if (!(err && err.status === 403)) {
      Toast.apiError(err);
    }
  });
}

/* ---- QR: tampilan dan pesan error untuk pengguna non-teknis ---- */

let qrStop = null;    // berhenti polling QR yang sedang jalan; dipanggil sebelum QR dibuka ulang
let qrTerakhir = '';  // tanda isi QR terakhir yang tampil; polling tidak menggambar ulang yang sama

/** Ubah error teknis jadi kalimat yang bisa dipahami orang awam, lengkap dengan langkahnya. */
function pesanErrorQr(err) {
  if (!(err instanceof ApiError)) {
    return { judul: 'Tidak bisa terhubung ke server', sub: 'Periksa koneksi internet Anda, lalu tekan "Coba lagi".' };
  }
  if (err.needLogin) {
    return { judul: 'Sesi login Anda sudah habis', sub: 'Silakan login ulang, lalu buka lagi QR device ini.' };
  }
  if (err.status === 403) {
    return { judul: 'Anda tidak punya akses ke device ini', sub: 'Minta pemilik akun untuk membuka QR device ini.' };
  }
  if (err.status === 404) {
    return { judul: 'Device tidak ditemukan', sub: 'Mungkin device ini sudah dihapus. Tutup jendela ini, lalu muat ulang daftar device.' };
  }
  if (err.status === 429) {
    return { judul: 'Terlalu sering meminta QR', sub: 'Tunggu sekitar satu menit, lalu tekan "Coba lagi".' };
  }
  if (err.status >= 500) {
    return { judul: 'Server sedang bermasalah', sub: 'Coba lagi beberapa saat lagi. Jika tetap gagal, hubungi admin.' };
  }
  return { judul: 'QR belum bisa ditampilkan', sub: 'Tekan "Coba lagi". Jika tetap gagal, hubungi admin.' };
}

function tampilQrError(box, err, onRetry) {
  const p = pesanErrorQr(err);
  renderInto(box, el('div', { class: 'empty' }, [
    icon('alert', 36),
    el('div', { class: 'empty-title', text: p.judul }),
    el('div', { class: 'empty-sub', text: p.sub }),
    el('button', { class: 'btn btn-sm', style: 'margin-top:14px', type: 'button', onclick: onRetry },
      [icon('refresh', 14), 'Coba lagi'])
  ]));
}

/** Gambar isi QR sesuai keadaan: sudah terhubung, QR siap dipindai, atau masih disiapkan.
 * Pembaruan DOM dilakukan secara parsial/smooth agar gambar QR tidak berkedip jika string QR sama.
 */
function tampilQr(box, r, sudahLama) {
  const status = (r && r.status === 'initializing') ? 'Sedang disiapkan' : statusMeta(r && r.status).label;

  if (r && r.status === 'connected') {
    renderInto(box, el('div', { class: 'qr-center' }, [
      el('div', { class: 'alert alert-info' }, [
        el('strong', { text: 'Device ini sudah terhubung ke WhatsApp.' }),
        ' Tidak perlu scan QR lagi.'
      ])
    ]));
    // Tutup modal secara otomatis agar pengalaman lebih responsif dan premium
    setTimeout(function () {
      const m = $id('modalQr');
      if (m && m.classList.contains('open')) {
        Modal.close('modalQr');
        if (typeof stopPairingTimers === 'function') stopPairingTimers();
        loadDevices(true).then(function () {
          PageDevices.refresh();
        });
      }
    }, 600);
    return;
  }

  if (!r || !r.qr) {
    renderInto(box, el('div', { class: 'qr-center' }, [
      el('div', { class: 'alert alert-info' }, [
        el('strong', { text: 'QR sedang disiapkan, mohon tunggu.' }),
        ' Halaman ini akan menampilkan QR-nya sendiri, biasanya dalam 10 sampai 30 detik.'
      ]),
      sudahLama ? el('div', { class: 'help', style: 'margin-top:10px',
        text: 'Sudah lebih dari satu menit belum muncul. Tekan "Muat ulang". Kalau tetap tidak muncul, hubungi admin.' }) : null,
      el('div', { class: 'cell-sub', style: 'margin-top:10px', text: 'Status: ' + status })
    ]));
    return;
  }

  // Jika kontainer QR sudah ada di DOM, cukup perbarui src gambar dan teks status tanpa re-render seluruh node
  const existingImg = box.querySelector('#qrCodeImg');
  const existingMeta = box.querySelector('#qrMetaStatus');
  const metaText = 'Status: ' + status + (r.qr_updated_at ? ' · QR dibuat ' + fmtAgo(r.qr_updated_at) : '');

  if (existingImg && existingMeta) {
    if (existingImg.getAttribute('src') !== r.qr) {
      existingImg.setAttribute('src', r.qr);
    }
    existingMeta.textContent = metaText;
    return;
  }

  renderInto(box, el('div', { class: 'qr-center' }, [
    el('div', { class: 'qr-box' }, [
      el('img', { id: 'qrCodeImg', src: r.qr, alt: 'QR Code WhatsApp' })
    ]),
    el('div', { style: 'margin-top:14px' }, [
      el('strong', { text: 'Cara scan di HP:' }),
      el('div', { class: 'cell-sub', style: 'margin-top:4px',
        text: 'Buka WhatsApp, pilih menu ⋮ (Android) atau Pengaturan (iPhone), lalu Perangkat tertaut → Tautkan perangkat. Arahkan kamera ke QR ini.' })
    ]),
    el('div', { id: 'qrMetaStatus', class: 'cell-sub', style: 'margin-top:8px', text: metaText })
  ]));
}

function loadQr(deviceId) {
  const box = $id('qrBody');
  if (qrStop) qrStop();
  qrTerakhir = '';
  const mulai = Date.now();
  renderInto(box, loadingState('Mengambil QR...'));

  // Satu sumber untuk muat pertama dan polling: keduanya menggambar hasil yang sama.
  const ambil = function (saatPolling) {
    return Api.deviceQr(deviceId).then(function (r) {
      const sudahLama = Date.now() - mulai > 60000;
      const tanda = (r && r.qr ? r.qr : '') + '|' + (r && r.status ? r.status : '') + '|' + sudahLama;
      if (tanda === qrTerakhir) return;
      qrTerakhir = tanda;
      tampilQr(box, r, sudahLama);
    }).catch(function (err) {
      // Saat polling, error sesaat tidak menghapus QR yang sudah tampil.
      if (saatPolling) return;
      qrTerakhir = '';
      tampilQrError(box, err, function () { loadQr(deviceId); });
    });
  };

  ambil(false);
  // QR WA berganti sekitar tiap 20 detik; polling berhenti sendiri saat modal ditutup.
  qrStop = startPolling(function () {
    const m = $id('modalQr');
    if (!m || !m.classList.contains('open')) {
      if (qrStop) qrStop();
      return Promise.resolve();
    }
    return ambil(true);
  }, 3000);
  return qrStop;
}

function restartDevice(d) {
  confirmDialog({
    title: 'Restart device "' + d.name + '"?',
    body: 'Koneksi WhatsApp akan diputus lalu dibuka lagi. Device mungkin perlu scan QR lagi.',
    okText: 'Restart'
  }).then(function (yes) {
    if (!yes) return;
    Api.restartDevice(d.id).then(function (r) {
      Toast.ok(r.message || 'Perintah restart diantrikan.');
    }).catch(Toast.apiError);
  });
}

function disconnectDevice(d) {
  confirmDialog({
    title: 'Disconnect device "' + (d.name || d.device_code) + '"?',
    body: 'Sebelum diputus, pesan peringatan WhatsApp "Akun WA-Blast Anda Akan dinonaktifkan . jika ingin menggunakannya lagi upgrade ke PRO" akan dikirim ke user.',
    okText: 'Disconnect',
    danger: true
  }).then(function (yes) {
    if (!yes) return;
    Api.post('/devices/' + encodeURIComponent(d.id) + '/disconnect', {}).then(function (r) {
      Toast.ok((r && r.message) || 'Device diputuskan.');
      PageDevices.refresh();
    }).catch(Toast.apiError);
  });
}

function showDeviceMessages(d, direction) {
  const dirFilter = direction === 'in' ? 'in' : 'out';
  let offset = 0;
  const limit = 30;
  const listEl = el('div', { style: 'display:flex;flex-direction:column;gap:8px;max-height:60vh;overflow-y:auto;' });
  const pagerEl = el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-top:12px;' });

  function renderPage() {
    listEl.innerHTML = '';
    listEl.appendChild(el('div', { class: 'cell-sub', text: 'Memuat pesan...' }));
    Api.get('/devices/' + encodeURIComponent(d.id) + '/messages?direction=' + encodeURIComponent(dirFilter) + '&limit=' + limit + '&offset=' + offset)
      .then(function (res) {
        listEl.innerHTML = '';
        pagerEl.innerHTML = '';
        const items = (res && res.items) ? res.items : [];
        const total = (res && res.total) ? res.total : 0;
        if (!items.length) {
          listEl.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada pesan di device ini.' }));
          return;
        }
        items.forEach(function (m) {
          const dir = m.direction === 'in' ? 'Masuk' : 'Keluar';
          const peer = m.sender_phone || (m.chat_jid || '').replace(/@.*/, '') || '-';
          const who = m.sender_name ? (m.sender_name + ' (' + peer + ')') : peer;
          listEl.appendChild(el('div', {
            style: 'padding:10px 12px;border:1px solid var(--border);border-radius:8px;background:var(--bg-2);'
          }, [
            el('div', {
              style: 'display:flex;justify-content:space-between;gap:8px;font-size:12px;color:var(--text-3);margin-bottom:4px;'
            }, [
              el('span', { text: dir + ' · ' + who + (m.source ? ' · ' + m.source : '') }),
              el('span', { text: (m.created_at || '') + (m.status ? ' · ' + m.status : '') })
            ]),
            el('div', {
              style: 'font-size:13px;white-space:pre-wrap;word-break:break-word;',
              text: m.body || m.message || m.text || m.message_text || '(kosong / media)'
            })
          ]));
        });
        pagerEl.appendChild(el('span', { class: 'cell-sub', text: (offset + 1) + '-' + Math.min(offset + items.length, total) + ' dari ' + fmtNum(total) }));
        const btns = el('div', { style: 'display:flex;gap:6px;' });
        if (offset > 0) {
          btns.appendChild(el('button', {
            class: 'btn btn-sm', type: 'button', text: 'Sebelumnya',
            onclick: function () { offset = Math.max(0, offset - limit); renderPage(); }
          }));
        }
        if (offset + items.length < total) {
          btns.appendChild(el('button', {
            class: 'btn btn-sm', type: 'button', text: 'Berikutnya',
            onclick: function () { offset += limit; renderPage(); }
          }));
        }
        pagerEl.appendChild(btns);
      })
      .catch(Toast.apiError);
  }

  confirmDialog({
    title: (dirFilter === 'in' ? 'Pesan Masuk: ' : 'Pesan Keluar: ') + (d.name || d.device_code || d.id),
    wide: true,
    body: el('div', {}, [listEl, pagerEl]),
    okText: 'Tutup'
  });
  renderPage();
}

function deleteDevice(d) {
  confirmDialog({
    title: 'Hapus device "' + d.name + '"?',
    body: el('div', {}, [
      el('p', { text: 'Device ini akan keluar dari WhatsApp, dan datanya di server ikut dihapus.' }),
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

function showDeviceMessages(d, direction) {
  const dirFilter = direction === 'in' ? 'in' : 'out';
  let offset = 0;
  const limit = 30;
  const listEl = el('div', { style: 'display:flex;flex-direction:column;gap:8px;max-height:60vh;overflow-y:auto;' });
  const pagerEl = el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-top:12px;' });

  function renderPage() {
    listEl.innerHTML = '';
    listEl.appendChild(el('div', { class: 'cell-sub', text: 'Memuat pesan...' }));
    Api.get('/devices/' + encodeURIComponent(d.id) + '/messages?direction=' + encodeURIComponent(dirFilter) + '&limit=' + limit + '&offset=' + offset)
      .then(function (res) {
        listEl.innerHTML = '';
        pagerEl.innerHTML = '';
        const items = (res && res.items) ? res.items : [];
        const total = (res && res.total) ? res.total : 0;
        if (!items.length) {
          listEl.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada pesan di device ini.' }));
          return;
        }
        items.forEach(function (m) {
          const dir = m.direction === 'in' ? 'Masuk' : 'Keluar';
          const peer = m.sender_phone || (m.chat_jid || '').replace(/@.*/, '') || '-';
          const who = m.sender_name ? (m.sender_name + ' (' + peer + ')') : peer;
          listEl.appendChild(el('div', {
            style: 'padding:10px 12px;border:1px solid var(--border);border-radius:8px;background:var(--bg-2);'
          }, [
            el('div', {
              style: 'display:flex;justify-content:space-between;gap:8px;font-size:12px;color:var(--text-3);margin-bottom:4px;'
            }, [
              el('span', { text: dir + ' · ' + who + (m.source ? ' · ' + m.source : '') }),
              el('span', { text: (m.created_at || '') + (m.status ? ' · ' + m.status : '') })
            ]),
            el('div', {
              style: 'font-size:13px;white-space:pre-wrap;word-break:break-word;',
              text: m.body || m.message || m.text || m.message_text || '(kosong / media)'
            })
          ]));
        });
        pagerEl.appendChild(el('span', { class: 'cell-sub', text: (offset + 1) + '-' + Math.min(offset + items.length, total) + ' dari ' + fmtNum(total) }));
        const btns = el('div', { style: 'display:flex;gap:6px;' });
        if (offset > 0) {
          btns.appendChild(el('button', {
            class: 'btn btn-sm', type: 'button', text: 'Sebelumnya',
            onclick: function () { offset = Math.max(0, offset - limit); renderPage(); }
          }));
        }
        if (offset + items.length < total) {
          btns.appendChild(el('button', {
            class: 'btn btn-sm', type: 'button', text: 'Berikutnya',
            onclick: function () { offset += limit; renderPage(); }
          }));
        }
        pagerEl.appendChild(btns);
      })
      .catch(Toast.apiError);
  }

  confirmDialog({
    title: (dirFilter === 'in' ? 'Pesan Masuk: ' : 'Pesan Keluar: ') + (d.name || d.device_code || d.id),
    wide: true,
    body: el('div', {}, [listEl, pagerEl]),
    okText: 'Tutup'
  });
  renderPage();
}
