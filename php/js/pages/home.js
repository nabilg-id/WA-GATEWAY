/* =============================================================================
   Halaman: Home (ringkasan tiap menu)

   Satu kartu per menu: angka utama, badge Normal / Perlu dicek, dan tombol Buka
   yang menaut ke halaman menu itu. Data dari /home/overview, dimuat ulang
   otomatis setiap 10 detik.
   ========================================================================== */

const PageHome = {
  title: 'Home',
  sub: 'Ringkasan tiap menu. Diperbarui otomatis.',
  chartRange: 'day',
  activeTab: 'overview',
  saPage: 1,
  saPerPage: 10,
  saQuery: '',
  saStatusFilter: '',
  saTierFilter: '',
  saSort: 'newest',
  saDevFilter: 'all',
  saUsers: [],

  render: async function () {
    setHeadActions(null);

    // Pastikan data devices termutakhir sudah dicek
    if (typeof loadDevices === 'function') {
      try { await loadDevices(false); } catch (e) { /* abaikan */ }
    }

    // Belum ada device: ringkasan menu disembunyikan dulu, diganti ajakan membuat device.
    const adaDevice = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
    if (!adaDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum ada device',
            'Semua menu di WA-Blast bergantung pada device WhatsApp. Buat satu device, lalu tautkan nomor WhatsApp Anda lewat QR agar ringkasan dan statistik dashboard dapat aktif.',
            'device',
            {
              label: 'Buat Device',
              onclick: function () { window.location.hash = '/devices'; }
            },
            true
          )
        ])
      };
    }

    const isSuper = !!(typeof WagwStore !== 'undefined' && WagwStore.user && WagwStore.user.role === 'superadmin');

    const tabBar = isSuper ? el('div', { style: 'display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;' }, [
      el('button', {
        id: 'homeTabOverview',
        type: 'button',
        class: PageHome.activeTab === 'overview' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary',
        onclick: function () { PageHome.switchTab('overview'); }
      }, 'Ringkasan Saya'),
      el('button', {
        id: 'homeTabSuperadmin',
        type: 'button',
        class: PageHome.activeTab === 'superadmin' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary',
        onclick: function () { PageHome.switchTab('superadmin'); }
      }, 'Dashboard Superadmin')
    ]) : null;

    return {
      node: el('div', {}, [
        tabBar,
        el('div', { id: 'homeOverviewPane', style: PageHome.activeTab === 'overview' ? '' : 'display:none;' }, [
          el('div', { id: 'homeGrid' }, loadingState('Memuat ringkasan...')),
          el('div', { id: 'homeBlastPerf', style: 'margin-top:16px;' }),
          chartShell()
        ]),
        isSuper ? el('div', { id: 'homeSuperadminPane', style: PageHome.activeTab === 'superadmin' ? '' : 'display:none;' }, loadingState('Klik tab Dashboard Superadmin untuk memuat...')) : null
      ]),
      mount: function () {
        if (isSuper && PageHome.activeTab === 'superadmin') {
          PageHome.loadSuperadmin(false);
        }
        PageHome.load();
        return startPolling(function () {
          if (isSuper && PageHome.activeTab === 'superadmin') {
            return Promise.all([PageHome.load(), PageHome.loadSuperadmin(true)]);
          }
          return PageHome.load();
        }, 10000);
      }
    };
  },

  /* Ringkasan dan grafik dimuat bersamaan tiap 10 detik (auto refresh). */
  load: function () {
    const ringkasan = Api.homeOverview().then(function (r) {
      const box = $id('homeGrid');
      if (box) renderInto(box, homeGrid(r || {}));
    }).catch(function (err) {
      const box = $id('homeGrid');
      if (box) renderInto(box, errorState(err, PageHome.load));
    });
    const blastPerf = (typeof Api.blastStats === 'function')
      ? Api.blastStats().then(function (b) {
          const box = $id('homeBlastPerf');
          if (!box || !b) return;
          renderInto(box, el('div', { class: 'card', style: 'padding:14px 18px;' }, [
            el('div', { style: 'display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;' }, [
              el('div', {}, [
                el('strong', { text: 'Performa Blast (Server + Ekstensi)' }),
                el('div', { class: 'sub', text: 'Ringkasan pengiriman pesan massal akun Anda' })
              ]),
              el('div', { style: 'display:flex;gap:16px;flex-wrap:wrap;font-size:13px;' }, [
                el('span', {}, ['Terkirim: ', el('strong', { style: 'color:var(--ok,#16a34a);', text: fmtNum(b.sent || 0) })]),
                el('span', {}, ['Gagal: ', el('strong', { style: 'color:var(--danger,#ef4444);', text: fmtNum(b.failed || 0) })]),
                el('span', {}, ['Kampanye: ', el('strong', { text: fmtNum(b.campaigns || 0) })])
              ])
            ])
          ]));
        }).catch(function () {})
      : Promise.resolve();
    return Promise.all([ringkasan, blastPerf, PageHome.loadChart()]);
  },

  loadChart: function () {
    const range = PageHome.chartRange;
    return Api.chatVolume(range).then(function (r) {
      // Rentang sudah diganti sementara permintaan ini jalan: jangan timpa pilihan baru.
      if (range !== PageHome.chartRange) return;
      const body = $id('homeChartBody');
      if (body) renderInto(body, chartBody(r || {}));
    }).catch(function (err) {
      const body = $id('homeChartBody');
      if (body) renderInto(body, errorState(err, PageHome.loadChart));
    });
  },

  setChartRange: function (range) {
    PageHome.chartRange = range;
    const tabs = document.querySelectorAll('.home-chart-tab');
    for (let i = 0; i < tabs.length; i++) {
      const aktif = tabs[i].getAttribute('data-range') === range;
      tabs[i].setAttribute('aria-pressed', String(aktif));
      tabs[i].classList.toggle('btn-primary', aktif);
    }
    PageHome.loadChart();
  }
};

/** Susunan kartu dari data ringkasan. Bagian yang belum termuat tampil 0. */
function homeGrid(d) {
  const sec = function (k) { return d[k] || {}; };
  const n = function (v) { return fmtNum(v || 0); };
  const dev = sec('devices');
  const sen = sec('sender');
  const bl = sec('blast');
  const an = sec('antrean');
  const bot = sec('bot');
  const con = sec('contacts');
  const tpl = sec('template');

  const cards = [
    { title: 'Devices', route: '#/devices', attention: !!dev.attention, rows: [
      ['Total Aktif', n(dev.total)],
      ['Online (Siap Kirim)', n(dev.online)],
      ['Menunggu QR / Sync', n(dev.waiting)],
      ['Offline / Terputus', n(dev.offline)],
      ['Ekstensi Chrome', n(dev.chrome_ext)],
      ['Riwayat Dihapus', n(dev.deleted)]
    ] },
    { title: 'WA Sender', route: '#/kirim', attention: !!sen.attention, rows: [
      ['Terkirim hari ini', n(sen.sent_today)], ['Antre saat ini', n(sen.queued)],
      ['Gagal hari ini', n(sen.failed_today)], ['Total sepanjang waktu', n(sen.total_all)]
    ] },
    { title: 'Blast & Schedule', route: '#/blast', attention: !!bl.attention, rows: [
      ['Kampanye berjalan', n(bl.running)], ['Total kampanye', n(bl.total)],
      ['Pesan terjadwal', n(bl.pending)], ['Jadwal berikutnya', bl.next_at ? fmtDateTime(bl.next_at) : '-'],
      ['Terkirim', n(bl.sent)], ['Gagal', n(bl.failed)]
    ] },
    { title: 'Antrean', route: '#/antrean', attention: !!an.attention, rows: [
      ['Menunggu / Proses', n(an.pending)], ['Gagal', n(an.failed)],
      ['Terkirim hari ini', n(an.sent_today)], ['Total antrean', n(an.total_all)]
    ] },
    { title: 'Bot Auto Reply', route: '#/bot', attention: !!bot.attention, rows: [
      ['Rule aktif (Manual + AI)', n(bot.rules_active)],
      ['Balasan hari ini', n(bot.replies_today)],
      ['Total balasan otomatis', n(bot.total_all)]
    ] },
    { title: 'Contact Management', route: '#/contacts', attention: !!con.attention, rows: [
      ['Total kontak tersimpan', n(con.total)], ['Diblokir (Blacklist)', n(con.blacklisted)]
    ] },
    { title: 'Template Pesan', route: '#/template', attention: !!tpl.attention, rows: [
      ['Total template', n(tpl.total)], ['Siap dipakai (Aktif)', n(tpl.active)]
    ] }
  ];

  return el('div', { class: 'grid grid-2 home-grid' }, cards.map(homeCard));
}

function homeCard(c) {
  return el('div', { class: 'card home-card' }, [
    el('div', { class: 'card-head' }, [
      el('h3', { text: c.title, title: c.title }),
      el('div', { class: 'card-tools' }, [
        el('span', { class: 'badge ' + (c.attention ? 'badge-warn' : 'badge-ok'),
          text: c.attention ? 'Perlu dicek' : 'Normal' }),
        el('a', { class: 'btn btn-sm', href: c.route, text: 'Buka' })
      ])
    ]),
    el('div', {}, c.rows.map(function (r) {
      return el('div', { class: 'kv' }, [
        el('span', { class: 'k', text: r[0] }),
        el('span', { class: 'v', text: String(r[1]) })
      ]);
    }))
  ]);
}

/* ---------------------------------------------------------- grafik chat -- */

/** Kerangka kartu grafik. Hanya isi grafiknya yang diganti saat auto refresh. */
function chartShell() {
  return el('div', { class: 'card home-chart', style: 'margin-top:16px' }, [
    el('div', { class: 'card-head' }, [
      el('div', {}, [
        el('h3', { text: 'Volume chat' }),
        el('div', { class: 'cell-sub', text: 'Chat masuk dan keluar per menu asal (grup diabaikan), diperbarui otomatis' })
      ]),
      el('div', { class: 'card-tools' }, [
        el('div', { class: 'chips home-chart-tabs', role: 'group', 'aria-label': 'Rentang grafik' },
          [['day', 'Harian'], ['month', 'Bulanan'], ['year', 'Tahunan']].map(function (t) {
            const aktif = PageHome.chartRange === t[0];
            return el('button', {
              type: 'button',
              class: 'btn btn-sm home-chart-tab' + (aktif ? ' btn-primary' : ''),
              'data-range': t[0],
              'aria-pressed': String(aktif),
              onclick: function () { PageHome.setChartRange(t[0]); }
            }, t[1]);
          }))
      ])
    ]),
    el('div', { id: 'homeChartBody' }, loadingState('Memuat grafik...'))
  ]);
}

/**
 * Pesan keluar = satu total (batang kiri). Pesan masuk = ditumpuk per menu yang
 * menerimanya (batang kanan, Bot di bawah, Blast & Schedule di atas).
 */
function chartBody(d) {
  const seri = Array.isArray(d.series) ? d.series : [];
  const list = Array.isArray(d.buckets) ? d.buckets : [];
  const total = {};
  let semua = 0;
  seri.forEach(function (s) {
    total[s.key] = 0;
    list.forEach(function (b) { total[s.key] += Number(b && b[s.key]) || 0; });
    semua += total[s.key];
  });
  if (!seri.length || !semua) {
    return emptyState('Belum ada chat', 'Grafik terisi begitu ada pesan keluar atau balasan masuk.', 'bot');
  }
  const masukTotal = seri.filter(isMasukSeri).reduce(function (x, s) { return x + total[s.key]; }, 0);
  return el('div', {}, [
    el('div', { class: 'chips home-chart-totals' }, [
      el('span', { class: 'home-chart-total' }, [
        el('i', { class: 'home-chart-dot home-chart-dot-keluar' }),
        el('span', { text: 'Pesan keluar ' + fmtNum(total.keluar || 0) })
      ]),
      el('span', { class: 'home-chart-total' }, [
        el('i', { class: 'home-chart-dot home-chart-dot-masuk' }),
        el('span', { text: 'Pesan masuk ' + fmtNum(masukTotal) })
      ])
    ]),
    el('div', { class: 'home-chart-scroll' }, chartSvg(list, seri)),
    el('div', { class: 'home-chart-legend' }, seri.map(function (s) {
      return el('span', { class: 'home-chart-key' }, [
        el('i', { class: 'home-chart-dot home-chart-dot-' + s.key }),
        s.label
      ]);
    }))
  ]);
}

function isMasukSeri(s) { return String(s && s.key || '').indexOf('masuk_') === 0; }

/** Dua batang per bucket: keluar (kiri) dan masuk tumpuk (kanan). Skala = yang terbesar. */
function chartMax(buckets) {
  const list = Array.isArray(buckets) ? buckets : [];
  let m = 1;
  list.forEach(function (b) {
    const keluar = Number(b && b.keluar) || 0;
    const masuk = (Number(b && b.masuk_bot) || 0) + (Number(b && b.masuk_blast) || 0);
    if (keluar > m) m = keluar;
    if (masuk > m) m = masuk;
  });
  return m;
}

function svgNode(name, attrs) {
  const node = document.createElementNS('http://www.w3.org/2000/svg', name);
  Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
  return node;
}

function chartSvg(list, seri) {
  const W = 720; const H = 240; const PL = 40; const PR = 8; const PT = 10; const PB = 26;
  const plotH = H - PT - PB;
  const plotW = W - PL - PR;
  const maks = chartMax(list);
  const n = Math.max(list.length, 1);
  const slot = plotW / n;
  const barW = Math.max(2, slot * 0.36);
  const langkah = Math.max(1, Math.ceil(n / 8));
  const masukSeri = seri.filter(isMasukSeri);

  const svg = svgNode('svg', { viewBox: '0 0 ' + W + ' ' + H, class: 'home-chart-svg',
    role: 'img', 'aria-label': 'Grafik pesan keluar dan masuk per menu', preserveAspectRatio: 'xMidYMid meet' });

  for (let g = 0; g <= 4; g++) {
    const y = PT + plotH - (plotH * g / 4);
    svg.appendChild(svgNode('line', { x1: PL, x2: W - PR, y1: y, y2: y, class: 'home-chart-grid' }));
    const angka = svgNode('text', { x: PL - 6, y: y + 4, 'text-anchor': 'end', class: 'home-chart-axis' });
    angka.textContent = String(Math.round(maks * g / 4));
    svg.appendChild(angka);
  }

  list.forEach(function (b, i) {
    const xKiri = PL + i * slot + slot * 0.12;
    const xKanan = xKiri + barW + slot * 0.06;
    const grup = svgNode('g', {});
    const judul = svgNode('title', {});
    judul.textContent = String((b && b.label) || '') + ' - ' + seri.map(function (s) {
      return s.label + ' ' + fmtNum(Number(b && b[s.key]) || 0);
    }).join(', ');
    grup.appendChild(judul);

    const keluar = Number(b && b.keluar) || 0;
    if (keluar > 0) {
      const h = plotH * keluar / maks;
      grup.appendChild(svgNode('rect', { x: xKiri, y: PT + plotH - h, width: barW, height: h, rx: 2, class: 'home-chart-seg home-chart-seg-keluar' }));
    }

    let base = PT + plotH;
    masukSeri.forEach(function (s) {
      const v = Number(b && b[s.key]) || 0;
      if (v <= 0) return;
      const h = plotH * v / maks;
      base -= h;
      grup.appendChild(svgNode('rect', { x: xKanan, y: base, width: barW, height: h, rx: 2, class: 'home-chart-seg home-chart-seg-' + s.key }));
    });
    svg.appendChild(grup);

    if (i % langkah === 0) {
      const label = svgNode('text', { x: PL + i * slot + slot / 2, y: H - 8, 'text-anchor': 'middle', class: 'home-chart-axis' });
      label.textContent = String((b && b.label) || '');
      svg.appendChild(label);
    }
  });
  return svg;
}

PageHome.switchTab = function (tab) {
  PageHome.activeTab = tab;
  const ov = $id('homeOverviewPane');
  const sa = $id('homeSuperadminPane');
  const bOv = $id('homeTabOverview');
  const bSa = $id('homeTabSuperadmin');
  if (ov) ov.style.display = tab === 'overview' ? '' : 'none';
  if (sa) sa.style.display = tab === 'superadmin' ? '' : 'none';
  if (bOv) bOv.className = tab === 'overview' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary';
  if (bSa) bSa.className = tab === 'superadmin' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary';
  if (tab === 'superadmin') {
    PageHome.loadSuperadmin();
  }
};

PageHome.loadSuperadmin = function (silent) {
  const pane = $id('homeSuperadminPane');
  if (!pane) return Promise.resolve();
  if (!silent) {
    renderInto(pane, loadingState('Memuat Dashboard Superadmin...'));
  }
  return Promise.all([
    Api.accounts(),
    Api.get('/superadmin/overview').catch(function () { return null; })
  ]).then(function (results) {
    const list = results[0];
    const ov = results[1];
    const arr = Array.isArray(list) ? list.slice() : [];
    arr.sort(function (a, b) {
      const ta = a.created_at ? new Date(String(a.created_at).replace(/-/g, '/')).getTime() : 0;
      const tb = b.created_at ? new Date(String(b.created_at).replace(/-/g, '/')).getTime() : 0;
      if (tb !== ta) return tb - ta;
      return (Number(b.id) || 0) - (Number(a.id) || 0);
    });
    PageHome.saUsers = arr;
    PageHome.saOverview = ov || { users_today: 0, messages_today: 0, devices_connected: 0, chart_7d: [] };
    if (!silent) PageHome.saPage = 1;
    PageHome.renderSuperadmin();
  }).catch(function (err) {
    if (!silent) {
      renderInto(pane, errorState(err, PageHome.loadSuperadmin));
    }
  });
};

PageHome.renderSuperadmin = function () {
  const pane = $id('homeSuperadminPane');
  if (!pane) return;
  const all = PageHome.saUsers || [];
  const totalUsers = all.length;
  const activeUsers = all.filter(function (u) { return u.status !== 'disabled'; }).length;
  const proUsers = all.filter(function (u) {
    const t = String(u.subscription_tier || '').toLowerCase();
    return t === 'pro' || t === 'monthly' || t === 'yearly' || t === 'lifetime';
  }).length;
  const freeUsers = totalUsers - proUsers;
  const judolUsers = all.filter(function (u) {
    return Number(u.is_blocked_judol || 0) === 1 || Number(u.judol_violation_count || 0) > 0;
  }).length;

  const q = (PageHome.saQuery || '').trim().toLowerCase();
  const stFilter = PageHome.saStatusFilter || '';
  const tierFilter = PageHome.saTierFilter || '';
  const sortMode = PageHome.saSort || 'newest';
  const filtered = all.filter(function (u) {
    if (q) {
      const hit = String(u.username || '').toLowerCase().indexOf(q) !== -1
        || String(u.full_name || '').toLowerCase().indexOf(q) !== -1
        || String(u.phone || '').toLowerCase().indexOf(q) !== -1
        || String(u.email || '').toLowerCase().indexOf(q) !== -1
        || String(u.last_ip || '').toLowerCase().indexOf(q) !== -1
        || String(u.last_location || '').toLowerCase().indexOf(q) !== -1
        || String(u.subscription_tier || '').toLowerCase().indexOf(q) !== -1;
      if (!hit) return false;
    }
    if (stFilter === 'active' && u.status === 'disabled') return false;
    if (stFilter === 'disabled' && u.status !== 'disabled') return false;
    if (stFilter === 'judol' && Number(u.is_blocked_judol || 0) !== 1 && Number(u.judol_violation_count || 0) <= 0) return false;
    if (tierFilter) {
      const t = String(u.subscription_tier || 'free').toLowerCase();
      const isPro = (t === 'pro' || t === 'monthly' || t === 'yearly');
      if (tierFilter === 'free' && (isPro || t === 'lifetime')) return false;
      if (tierFilter === 'pro' && !isPro) return false;
      if (tierFilter === 'lifetime' && t !== 'lifetime') return false;
    }
    return true;
  });

  filtered.sort(function (a, b) {
    const ta = a.created_at ? new Date(String(a.created_at).replace(/-/g, '/')).getTime() : 0;
    const tb = b.created_at ? new Date(String(b.created_at).replace(/-/g, '/')).getTime() : 0;
    if (sortMode === 'oldest') {
      if (ta !== tb) return ta - tb;
      return (Number(a.id) || 0) - (Number(b.id) || 0);
    }
    if (sortMode === 'active') {
      const ma = Number(a.messages_sent || 0);
      const mb = Number(b.messages_sent || 0);
      if (mb !== ma) return mb - ma;
    }
    if (tb !== ta) return tb - ta;
    return (Number(b.id) || 0) - (Number(a.id) || 0);
  });

  const perPage = PageHome.saPerPage || 10;
  const totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
  if (PageHome.saPage > totalPages) PageHome.saPage = totalPages;
  if (PageHome.saPage < 1) PageHome.saPage = 1;
  const start = (PageHome.saPage - 1) * perPage;
  const pageItems = filtered.slice(start, start + perPage);

  const shortcuts = [
    { label: 'Kelola User', title: 'Kelola User & Limit Pesan', page: function () { return typeof PageUsers !== 'undefined' ? PageUsers : null; } },
    { label: 'Pelacakan User', title: 'Pelacakan User (IP, Lokasi & Perangkat)', page: function () { return typeof PageTracker !== 'undefined' ? PageTracker : null; } },
    { label: 'Pembasmi Judol', title: 'Pembasmi Judol', page: function () { return typeof PageJudol !== 'undefined' ? PageJudol : null; } },
    { label: 'Pengaturan Server', title: 'Pengaturan Server', page: function () { return typeof PageServers !== 'undefined' ? PageServers : null; } },
    { label: 'Riwayat Transaksi', title: 'Riwayat Transaksi User', custom: function () { PageHome.openTransactionsModal(); } },
    { label: 'Tampilan Mobile App', title: 'Tampilan Mobile App', page: function () { return typeof PageAppCustomizer !== 'undefined' ? PageAppCustomizer : null; } }
  ];

  renderInto(pane, el('div', {}, [
    el('div', { class: 'card', style: 'margin-bottom:14px;padding:14px 18px;' }, [
      el('div', { style: 'display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;' }, [
        el('div', {}, [
          el('strong', { text: 'Akses Cepat Menu Superadmin' }),
          el('div', { class: 'sub', text: 'Pantau dan kelola seluruh sistem dari satu tempat' })
        ]),
        el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;' }, shortcuts.map(function (s) {
          return el('button', {
            type: 'button',
            class: 'btn btn-sm btn-secondary',
            onclick: function () {
              if (typeof s.custom === 'function') {
                s.custom();
              } else {
                PageHome.openSuperadminModal(s.title, s.page());
              }
            }
          }, s.label);
        }))
      ])
    ]),
    el('div', { class: 'grid grid-4', style: 'margin-bottom:14px;' }, [
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Total User' }),
        el('strong', { style: 'font-size:20px;', text: String(totalUsers) }),
        el('div', { class: 'cell-sub', text: activeUsers + ' aktif · ' + (totalUsers - activeUsers) + ' diblokir' })
      ]),
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Daftar Hari Ini' }),
        el('strong', { style: 'font-size:20px;color:#16a34a;', text: String((PageHome.saOverview && PageHome.saOverview.users_today) || 0) }),
        el('div', { class: 'cell-sub', text: proUsers + ' Pro · ' + freeUsers + ' Free' })
      ]),
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Pesan Hari Ini' }),
        el('strong', { style: 'font-size:20px;color:#2563eb;', text: String((PageHome.saOverview && PageHome.saOverview.messages_today) || 0) }),
        el('div', { class: 'cell-sub', text: ((PageHome.saOverview && PageHome.saOverview.queue_pending) || 0) + ' antre · ' + ((PageHome.saOverview && PageHome.saOverview.queue_failed_today) || 0) + ' gagal' })
      ]),
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Status Semua Device' }),
        el('strong', { style: 'font-size:20px;color:#059669;', text: String((PageHome.saOverview && PageHome.saOverview.devices_connected) || 0) + ' / ' + String((PageHome.saOverview && PageHome.saOverview.devices_total) || 0) }),
        el('div', { class: 'cell-sub', text: ((PageHome.saOverview && PageHome.saOverview.devices_waiting) || 0) + ' QR · ' + ((PageHome.saOverview && PageHome.saOverview.devices_offline) || 0) + ' off · ' + ((PageHome.saOverview && PageHome.saOverview.devices_chrome_ext) || 0) + ' Ext' })
      ]),
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Paket Pro / Lifetime' }),
        el('strong', { style: 'font-size:20px;', text: String(proUsers) }),
        el('div', { class: 'cell-sub', text: 'Pelanggan berbayar aktif' })
      ]),
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Paket Free / Demo' }),
        el('strong', { style: 'font-size:20px;', text: String(freeUsers) }),
        el('div', { class: 'cell-sub', text: 'Kuota terbatas global' })
      ]),
      el('div', { class: 'card', style: 'padding:14px;' }, [
        el('div', { class: 'sub', text: 'Terindikasi Judol' }),
        el('strong', { style: 'font-size:20px;color:#ef4444;', text: String(judolUsers) }),
        el('div', { class: 'cell-sub', text: 'Pantauan & blokir otomatis' })
      ])
    ]),
    (function () {
      const days = (PageHome.saOverview && Array.isArray(PageHome.saOverview.chart_7d)) ? PageHome.saOverview.chart_7d : [];
      if (!days.length) return null;
      const maxU = Math.max(1, Math.max.apply(null, days.map(function (d) { return d.users || 0; })));
      const maxM = Math.max(1, Math.max.apply(null, days.map(function (d) { return d.messages || 0; })));
      const maxP = Math.max(1, Math.max.apply(null, days.map(function (d) { return d.payments || 0; })));
      const w = 560;
      const h = 120;
      const padX = 28;
      const padY = 16;
      const stepX = days.length > 1 ? (w - padX * 2) / (days.length - 1) : 0;
      const ptsU = days.map(function (d, i) {
        const x = padX + i * stepX;
        const y = h - padY - (((d.users || 0) / maxU) * (h - padY * 2));
        return x.toFixed(1) + ',' + y.toFixed(1);
      }).join(' ');
      const ptsM = days.map(function (d, i) {
        const x = padX + i * stepX;
        const y = h - padY - (((d.messages || 0) / maxM) * (h - padY * 2));
        return x.toFixed(1) + ',' + y.toFixed(1);
      }).join(' ');
      const ptsP = days.map(function (d, i) {
        const x = padX + i * stepX;
        const y = h - padY - (((d.payments || 0) / maxP) * (h - padY * 2));
        return x.toFixed(1) + ',' + y.toFixed(1);
      }).join(' ');
      const svgWrap = el('div', { style: 'overflow-x:auto;-webkit-overflow-scrolling:touch;' });
      const dotsU = days.map(function (d, i) {
        const x = (padX + i * stepX).toFixed(1);
        const y = (h - padY - (((d.users || 0) / maxU) * (h - padY * 2))).toFixed(1);
        return '<circle cx="' + x + '" cy="' + y + '" r="3.5" fill="#16a34a"><title>User ' + d.label + ': ' + (d.users || 0) + '</title></circle>';
      }).join('');
      const dotsM = days.map(function (d, i) {
        const x = (padX + i * stepX).toFixed(1);
        const y = (h - padY - (((d.messages || 0) / maxM) * (h - padY * 2))).toFixed(1);
        return '<circle cx="' + x + '" cy="' + y + '" r="3.5" fill="#2563eb"><title>Pesan ' + d.label + ': ' + (d.messages || 0) + '</title></circle>';
      }).join('');
      const dotsP = days.map(function (d, i) {
        const x = (padX + i * stepX).toFixed(1);
        const y = (h - padY - (((d.payments || 0) / maxP) * (h - padY * 2))).toFixed(1);
        return '<circle cx="' + x + '" cy="' + y + '" r="3.5" fill="#f59e0b"><title>Pembayaran ' + d.label + ': ' + (d.payments || 0) + '</title></circle>';
      }).join('');
      svgWrap.innerHTML =
        '<svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;min-width:340px;height:130px;display:block;">' +
        '<line x1="' + padX + '" y1="' + (h - padY) + '" x2="' + (w - padX) + '" y2="' + (h - padY) + '" stroke="rgba(148,163,184,0.35)" stroke-width="1"/>' +
        '<polyline fill="none" stroke="#16a34a" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="' + ptsU + '"/>' +
        '<polyline fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="' + ptsM + '"/>' +
        '<polyline fill="none" stroke="#f59e0b" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="' + ptsP + '"/>' +
        dotsU + dotsM + dotsP +
        '</svg>' +
        '<div style="display:grid;grid-template-columns:repeat(7,minmax(44px,1fr));gap:6px;text-align:center;min-width:340px;margin-top:4px;">' +
        days.map(function (d) {
          return '<div><div style="font-size:11px;color:var(--text-muted);">' + d.label + '</div><div style="font-size:10px;color:var(--text-muted);">' + (d.users || 0) + 'u / ' + (d.messages || 0) + 'p / ' + (d.payments || 0) + 'tx</div></div>';
        }).join('') +
        '</div>';
      return el('div', { class: 'card', style: 'margin-bottom:14px;padding:14px 18px;' }, [
        el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:8px;' }, [
          el('strong', { text: 'Grafik Line 7 Hari Terakhir (User, Pesan & Pembayaran)' }),
          el('div', { style: 'display:flex;gap:12px;font-size:12px;' }, [
            el('span', { style: 'color:#16a34a;font-weight:600;', text: '● User Daftar' }),
            el('span', { style: 'color:#2563eb;font-weight:600;', text: '● Pesan Terkirim' }),
            el('span', { style: 'color:#f59e0b;font-weight:600;', text: '● Pembayaran' })
          ])
        ]),
        svgWrap
      ]);
    })(),
    (function () {
      const rawDevs = (PageHome.saOverview && Array.isArray(PageHome.saOverview.device_items))
        ? PageHome.saOverview.device_items.slice()
        : [];
      if (!rawDevs.length) return null;

      const rank = function (st) {
        if (st === 'connected') return 0;
        if (st === 'waiting_scan' || st === 'initializing' || st === 'connecting' || st === 'reconnecting') return 1;
        return 2;
      };
      rawDevs.sort(function (a, b) {
        const ra = rank(String(a.status || ''));
        const rb = rank(String(b.status || ''));
        if (ra !== rb) return ra - rb;
        const sa = Number(a.sent_today || 0);
        const sb = Number(b.sent_today || 0);
        if (sb !== sa) return sb - sa;
        return (Number(b.id) || 0) - (Number(a.id) || 0);
      });

      const df = PageHome.saDevFilter || 'all';
      const shown = rawDevs.filter(function (dv) {
        const st = String(dv.status || 'offline');
        if (df === 'online') return st === 'connected';
        if (df === 'waiting') return rank(st) === 1;
        if (df === 'offline') return rank(st) === 2;
        return true;
      });

      return el('div', { class: 'card', style: 'margin-bottom:14px;' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Detail Status Perangkat WhatsApp (Prioritas Online)' }),
            el('div', { class: 'cell-sub', text: 'Perangkat aktif (Connected) diprioritaskan paling atas lengkap dengan pemilik & pengiriman hari ini' })
          ]),
          el('div', { class: 'card-tools' }, [
            el('select', {
              'aria-label': 'Filter status perangkat superadmin',
              value: df,
              onchange: function (e) {
                PageHome.saDevFilter = e.target.value;
                PageHome.renderSuperadmin();
              }
            }, [
              el('option', { value: 'all', text: 'Semua (Prioritas Online)' }),
              el('option', { value: 'online', text: 'Hanya Online (Connected)' }),
              el('option', { value: 'waiting', text: 'Menunggu Scan / Sync' }),
              el('option', { value: 'offline', text: 'Offline / Disconnected' })
            ]),
            el('button', {
              type: 'button',
              class: 'btn btn-sm btn-secondary',
              onclick: function () {
                if (typeof PageDevices !== 'undefined') {
                  PageHome.openSuperadminModal('Kelola Semua Devices', PageDevices);
                } else {
                  window.location.hash = '/devices';
                }
              }
            }, 'Kelola Devices')
          ])
        ]),
        shown.length ? el('div', { class: 'grid grid-3' }, shown.map(function (dv) {
          const isOnline = dv.status === 'connected';
          const ownerTxt = dv.owner_username ? ('@' + dv.owner_username + (dv.owner_name ? ' (' + dv.owner_name + ')' : '')) : 'Tanpa pemilik';
          return el('div', {
            style: 'border:1px solid ' + (isOnline ? 'rgba(22,163,74,0.45)' : 'var(--border)') +
                   ';background:' + (isOnline ? 'rgba(22,163,74,0.04)' : 'transparent') +
                   ';border-radius:10px;padding:12px;display:flex;flex-direction:column;gap:5px;min-width:0;'
          }, [
            el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:8px;' }, [
              el('strong', { style: 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;', text: dv.name || dv.device_code }),
              statusBadge(dv.status || 'offline')
            ]),
            el('div', { class: 'cell-sub mono', text: (dv.pretty_phone || 'Nomor belum tertaut') + ' · #' + dv.id }),
            el('div', { class: 'cell-sub', style: 'color:#0284c7;font-weight:600;', text: 'Pemilik: ' + ownerTxt }),
            el('div', { class: 'cell-sub', style: 'display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;' }, [
              el('span', { text: dv.last_seen_at ? ('Aktif ' + fmtAgo(dv.last_seen_at)) : 'Belum pernah aktif' }),
              el('strong', { style: 'color:var(--accent);', text: fmtNum(dv.sent_today || 0) + ' kirim hari ini' })
            ])
          ]);
        })) : el('div', { class: 'cell-sub', style: 'padding:12px 0;text-align:center;', text: 'Tidak ada perangkat pada filter ini.' })
      ]);
    })(),
    el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Daftar User Terbaru (Info Lengkap)' }),
        el('div', { class: 'card-tools' }, [
          el('input', {
            type: 'text',
            placeholder: 'Cari user terbaru...',
            value: PageHome.saQuery || '',
            style: 'flex:1;min-width:150px;max-width:220px;',
            oninput: function (e) {
              PageHome.saQuery = e.target.value;
              PageHome.saPage = 1;
              PageHome.renderSuperadmin();
            }
          }),
          el('select', {
            'aria-label': 'Filter status',
            value: PageHome.saStatusFilter || '',
            onchange: function (e) {
              PageHome.saStatusFilter = e.target.value;
              PageHome.saPage = 1;
              PageHome.renderSuperadmin();
            }
          }, [
            el('option', { value: '', text: 'Semua Status' }),
            el('option', { value: 'active', text: 'Aktif' }),
            el('option', { value: 'disabled', text: 'Diblokir' }),
            el('option', { value: 'judol', text: 'Terindikasi Judol' })
          ]),
          el('select', {
            'aria-label': 'Filter paket',
            value: PageHome.saTierFilter || '',
            onchange: function (e) {
              PageHome.saTierFilter = e.target.value;
              PageHome.saPage = 1;
              PageHome.renderSuperadmin();
            }
          }, [
            el('option', { value: '', text: 'Semua Paket' }),
            el('option', { value: 'free', text: 'Free / Demo' }),
            el('option', { value: 'pro', text: 'Pro (Bulanan/Tahunan)' }),
            el('option', { value: 'lifetime', text: 'Lifetime' })
          ]),
          el('select', {
            'aria-label': 'Urutkan user',
            value: PageHome.saSort || 'newest',
            onchange: function (e) {
              PageHome.saSort = e.target.value;
              PageHome.saPage = 1;
              PageHome.renderSuperadmin();
            }
          }, [
            el('option', { value: 'newest', text: 'Urut: Terbaru' }),
            el('option', { value: 'oldest', text: 'Urut: Terlama' }),
            el('option', { value: 'active', text: 'Urut: Kirim Terbanyak' })
          ]),
          el('button', {
            type: 'button',
            class: 'btn btn-sm btn-secondary',
            onclick: PageHome.loadSuperadmin
          }, 'Muat Ulang')
        ])
      ]),
      el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
        el('thead', {}, el('tr', {}, [
          el('th', { text: 'User & Kontak' }),
          el('th', { text: 'Paket & Masa Aktif' }),
          el('th', { text: 'Device, Staf & Pesan' }),
          el('th', { text: 'Asal Akses (IP, Lokasi & HP)' }),
          el('th', { text: 'Status & Indikasi Judol' }),
          el('th', { text: 'Waktu & Aksi' })
        ])),
        el('tbody', {}, pageItems.length ? pageItems.map(function (u) {
          const isJudol = Number(u.is_blocked_judol || 0) === 1 || Number(u.judol_violation_count || 0) > 0;
          const vCount = Number(u.judol_violation_count || 0);
          const maxDev = u.role === 'superadmin' ? '∞' : (u.subscription_max_devices || 1);
          const maxStaff = u.role === 'superadmin' ? '∞' : (u.subscription_max_users || 1);
          const exp = (u.role === 'superadmin' || u.subscription_tier === 'lifetime')
            ? 'Selamanya'
            : (u.subscription_until || 'Tanpa batas / Demo');
          return el('tr', {}, [
            el('td', { 'data-label': 'User & Kontak' }, [
              el('div', {}, [
                el('strong', { class: 'mono', text: u.username || '-' }),
                el('span', { class: 'cell-sub', text: ' (#' + u.id + ' · ' + (u.role || 'admin') + ')' })
              ]),
              el('div', { class: 'cell-sub', text: (u.full_name || '-') + (u.business_name ? ' · ' + u.business_name : '') }),
              el('div', { class: 'cell-sub mono', text: 'WA: ' + (u.phone || '-') + (u.email ? ' · ' + u.email : '') })
            ]),
            el('td', { 'data-label': 'Paket & Masa Aktif' }, [
              el('div', {}, el('strong', { style: 'text-transform:uppercase;', text: u.subscription_tier || 'demo' })),
              el('div', { class: 'cell-sub', text: 'Exp: ' + exp })
            ]),
            el('td', { 'data-label': 'Device, Staf & Pesan' }, [
              el('div', { class: 'cell-sub' }, [
                el('strong', { style: 'color:var(--text);', text: (u.device_online || 0) + ' on' }),
                ' / ' + (u.device_count || 0) + ' dari ' + maxDev + ' WA'
              ]),
              el('div', { class: 'cell-sub' }, [
                (u.staff_count || 0) + '/' + maxStaff + ' Staf · ',
                el('button', {
                  type: 'button',
                  class: 'link-btn',
                  style: 'font-size:inherit;padding:0;',
                  onclick: function () { PageHome.openUserMessagesModal(u); }
                }, fmtNum(u.messages_sent || 0) + ' pesan keluar')
              ])
            ]),
            el('td', { 'data-label': 'Asal Akses' }, [
              el('div', { class: 'cell-sub mono', text: (u.last_ip || '-') + (u.last_location ? ' · ' + u.last_location : '') }),
              el('div', { class: 'cell-sub', text: u.last_device || ('Daftar: ' + (u.registered_from || '-') + ' · Aktif: ' + (u.last_platform || '-')) }),
              u.last_isp ? el('div', { class: 'cell-sub', text: 'ISP: ' + u.last_isp }) : null
            ]),
            el('td', { 'data-label': 'Status & Judol' }, [
              el('span', {
                style: u.status === 'disabled' ? 'color:#ef4444;font-weight:700;' : 'color:#16a34a;font-weight:700;',
                text: u.status === 'disabled' ? 'Diblokir' : 'Aktif'
              }),
              isJudol ? el('div', {
                style: 'margin-top:3px;display:inline-block;padding:1px 7px;border-radius:6px;background:rgba(239,68,68,0.14);font-size:11px;color:#ef4444;font-weight:700;',
                text: '⚠ Terindikasi Judol (' + vCount + 'x)'
              }) : el('div', { class: 'cell-sub', style: 'color:#16a34a;', text: '✓ Bersih Judol' }),
              u.blocked_reason ? el('div', { class: 'cell-sub', style: 'color:#ef4444;', text: u.blocked_reason }) : null
            ]),
            el('td', { 'data-label': 'Waktu & Aksi' }, [
              el('div', { class: 'cell-sub', text: 'Daftar: ' + (u.created_at || '-') }),
              u.last_active_at ? el('div', { class: 'cell-sub', text: 'Aktif: ' + u.last_active_at }) : null,
              el('div', { style: 'margin-top:4px;display:flex;gap:6px;flex-wrap:wrap;' }, [
                el('button', {
                  type: 'button',
                  class: 'btn btn-sm btn-secondary',
                  onclick: function () { PageHome.openUserFullModal(u); }
                }, 'Detail Full')
              ])
            ])
          ]);
        }) : [el('tr', {}, el('td', { colspan: '6', style: 'text-align:center;padding:18px;' }, 'Tidak ada user yang cocok.'))])
      ])),
      el('div', { style: 'display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-top:1px solid var(--border,#e5e7eb);flex-wrap:wrap;gap:8px;' }, [
        el('span', { class: 'sub', text: 'Halaman ' + PageHome.saPage + ' dari ' + totalPages + ' (' + filtered.length + ' user)' }),
        el('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;align-items:center;' }, (function () {
          const btns = [
            el('button', {
              type: 'button',
              class: 'btn btn-sm btn-secondary',
              disabled: PageHome.saPage <= 1,
              onclick: function () { PageHome.saPage--; PageHome.renderSuperadmin(); }
            }, 'Sebelumnya')
          ];
          const nums = [];
          if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) nums.push(i);
          } else {
            nums.push(1);
            if (PageHome.saPage > 3) nums.push('...');
            const s = Math.max(2, PageHome.saPage - 1);
            const e = Math.min(totalPages - 1, PageHome.saPage + 1);
            for (let i = s; i <= e; i++) nums.push(i);
            if (PageHome.saPage < totalPages - 2) nums.push('...');
            nums.push(totalPages);
          }
          nums.forEach(function (p) {
            if (p === '...') {
              btns.push(el('span', { class: 'sub', style: 'padding:0 4px;', text: '...' }));
            } else {
              const active = p === PageHome.saPage;
              btns.push(el('button', {
                type: 'button',
                class: active ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary',
                disabled: active,
                onclick: function () { PageHome.saPage = p; PageHome.renderSuperadmin(); }
              }, String(p)));
            }
          });
          btns.push(el('button', {
            type: 'button',
            class: 'btn btn-sm btn-secondary',
            disabled: PageHome.saPage >= totalPages,
            onclick: function () { PageHome.saPage++; PageHome.renderSuperadmin(); }
          }, 'Berikutnya'));
          return btns;
        })())
      ])
    ])
  ]));
};

PageHome.openTransactionsModal = function () {
  let offset = 0;
  const limit = 20;
  const wrap = el('div', { style: 'min-height:200px;' });

  function load() {
    clear(wrap);
    wrap.appendChild(el('div', { class: 'cell-sub', text: 'Memuat riwayat transaksi...' }));
    Api.get('/billing/transactions?limit=' + limit + '&offset=' + offset).then(function (res) {
      clear(wrap);
      const items = (res && res.items) ? res.items : [];
      const total = (res && res.total) ? res.total : 0;
      if (!items.length) {
        wrap.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada transaksi.' }));
        return;
      }

      // Grafik line pendapatan harian (hanya transaksi paid)
      const dailyMap = {};
      items.forEach(function (t) {
        if (t.status !== 'paid') return;
        const day = String(t.paid_at || t.created_at || '').slice(0, 10);
        if (!day) return;
        dailyMap[day] = (dailyMap[day] || 0) + (Number(t.amount) || 0);
      });
      const days = Object.keys(dailyMap).sort();
      const vals = days.map(function (d) { return dailyMap[d]; });
      const totalPaid = vals.reduce(function (a, b) { return a + b; }, 0);
      const chartBox = el('div', { class: 'card', style: 'padding:12px;margin-bottom:12px;' }, [
        el('div', { style: 'display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;' }, [
          el('strong', { style: 'font-size:13px;', text: 'Grafik Pembayaran Masuk (Paid)' }),
          el('span', { class: 'badge badge-ok', text: 'Total: Rp ' + fmtNum(totalPaid) })
        ])
      ]);
      if (days.length > 0) {
        const maxVal = Math.max.apply(null, vals) || 1;
        const W = 560, H = 90, P = 14;
        const pts = days.length === 1
          ? (P + ',' + (H / 2) + ' ' + (W - P) + ',' + (H / 2))
          : days.map(function (d, i) {
              const x = P + (i / (days.length - 1)) * (W - P * 2);
              const y = H - P - (dailyMap[d] / maxVal) * (H - P * 2);
              return x.toFixed(1) + ',' + y.toFixed(1);
            }).join(' ');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        svg.setAttribute('style', 'width:100%;height:90px;display:block;');
        const poly = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
        poly.setAttribute('fill', 'none');
        poly.setAttribute('stroke', '#10b981');
        poly.setAttribute('stroke-width', '2.5');
        poly.setAttribute('points', pts);
        svg.appendChild(poly);
        chartBox.appendChild(svg);
        chartBox.appendChild(el('div', { class: 'cell-sub', style: 'display:flex;justify-content:space-between;font-size:11px;margin-top:4px;' }, [
          el('span', { text: days[0] }),
          el('span', { text: days[days.length - 1] })
        ]));
      } else {
        chartBox.appendChild(el('div', { class: 'cell-sub', style: 'padding:12px 0;text-align:center;', text: 'Belum ada transaksi berstatus PAID pada halaman ini.' }));
      }
      wrap.appendChild(chartBox);
      const rows = items.map(function (t) {
        const badgeCls = t.status === 'paid' ? 'badge badge-ok' : (t.status === 'pending' ? 'badge badge-warn' : 'badge badge-err');
        return el('tr', {}, [
          el('td', { 'data-label': 'Order ID' }, [
            el('div', { style: 'font-weight:600;word-break:break-all;', text: t.order_id || '-' }),
            el('div', { class: 'cell-sub', text: t.created_at || '-' })
          ]),
          el('td', { 'data-label': 'User' }, [
            el('div', { text: t.user_name || t.username || ('User #' + t.user_id) }),
            el('div', { class: 'cell-sub', text: '@' + (t.username || '-') })
          ]),
          el('td', { 'data-label': 'Paket', text: (t.plan || '-').toUpperCase() }),
          el('td', { 'data-label': 'Nominal', text: 'Rp ' + fmtNum(t.amount || 0) }),
          el('td', { 'data-label': 'Metode', text: t.payment_method || '-' }),
          el('td', { 'data-label': 'Status' }, el('span', { class: badgeCls, text: (t.status || '-').toUpperCase() }))
        ]);
      });
      wrap.appendChild(el('div', { class: 'table-wrap' }, el('table', { class: 'table' }, [
        el('thead', {}, el('tr', {}, [
          el('th', {}, 'Order ID'), el('th', {}, 'User'), el('th', {}, 'Paket'),
          el('th', {}, 'Nominal'), el('th', {}, 'Metode'), el('th', {}, 'Status')
        ])),
        el('tbody', {}, rows)
      ])));
      if (typeof pagerBar === 'function') {
        wrap.appendChild(pagerBar({
          total: total, limit: limit, offset: offset,
          onChange: function (p) { offset = p.offset; load(); }
        }));
      }
    }).catch(function (err) {
      clear(wrap);
      wrap.appendChild(el('div', { class: 'cell-sub', text: (err && err.message) ? err.message : 'Gagal memuat transaksi.' }));
    });
  }

  PageHome.openSuperadminModal('Riwayat Transaksi User (Super Admin)', {
    render: function () {
      return {
        node: wrap,
        mount: function () { load(); }
      };
    }
  });
};

PageHome.openUserMessagesModal = function (u) {
  if (!u || !u.id) return;
  let offset = 0;
  const limit = 25;
  const wrap = el('div', { style: 'min-height:180px;' });

  function load() {
    clear(wrap);
    wrap.appendChild(el('div', { class: 'cell-sub', text: 'Memuat pesan keluar...' }));
    Api.get('/superadmin/users/' + encodeURIComponent(u.id) + '/messages?limit=' + limit + '&offset=' + offset).then(function (res) {
      clear(wrap);
      const items = (res && res.items) ? res.items : [];
      const total = (res && res.total) ? res.total : 0;
      if (!items.length) {
        wrap.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada pesan keluar untuk user ini.' }));
        return;
      }
      const rows = items.map(function (m) {
        const txt = String(m.text || m.body || m.message || '-');
        const shortTxt = txt.length > 140 ? txt.slice(0, 140) + '...' : txt;
        const tujuan = m.sender_phone || (m.chat_jid || '').replace(/@.*/, '') || m.target || m.to_number || '-';
        return el('tr', {}, [
          el('td', { 'data-label': 'Waktu' }, [
            el('div', { text: m.created_at || '-' }),
            el('div', { class: 'cell-sub', text: m.device_name || m.device_code || '-' })
          ]),
          el('td', { 'data-label': 'Tujuan', class: 'mono', text: tujuan }),
          el('td', { 'data-label': 'Pesan', style: 'word-break:break-word;max-width:360px;', text: shortTxt }),
          el('td', { 'data-label': 'Status' }, statusBadge(m.status || 'sent'))
        ]);
      });
      wrap.appendChild(el('div', { class: 'table-wrap' }, el('table', { class: 'table' }, [
        el('thead', {}, el('tr', {}, [
          el('th', {}, 'Waktu & Device'), el('th', {}, 'Tujuan'), el('th', {}, 'Pesan'), el('th', {}, 'Status')
        ])),
        el('tbody', {}, rows)
      ])));
      if (typeof pagerBar === 'function') {
        wrap.appendChild(pagerBar({
          total: total, limit: limit, offset: offset,
          onChange: function (p) { offset = p.offset; load(); }
        }));
      }
    }).catch(function (err) {
      clear(wrap);
      wrap.appendChild(el('div', { class: 'cell-sub', text: (err && err.message) ? err.message : 'Gagal memuat pesan keluar.' }));
    });
  }

  PageHome.openSuperadminModal('Pesan Keluar - @' + (u.username || u.id), {
    render: function () {
      return {
        node: wrap,
        mount: function () { load(); }
      };
    }
  });
};

PageHome.openSuperadminModal = async function (title, pageObj) {
  if (!pageObj || typeof pageObj.render !== 'function') {
    if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Halaman belum siap.');
    return;
  }
  const existing = $id('saQuickModal');
  if (existing) existing.remove();

  let cleanup = null;
  const closeModal = function () {
    if (typeof cleanup === 'function') {
      try { cleanup(); } catch (_) {}
    }
    const m = $id('saQuickModal');
    if (m) m.remove();
  };

  const body = el('div', { style: 'padding:18px;overflow-y:auto;flex:1;' }, loadingState('Memuat ' + title + '...'));
  const modal = el('div', {
    id: 'saQuickModal',
    style: 'position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.55);display:flex;align-items:center;justify-content:center;padding:10px;',
    onclick: function (e) { if (e.target && e.target.id === 'saQuickModal') closeModal(); }
  }, [
    el('div', {
      style: 'background:var(--bg-card,#fff);color:var(--text,#111827);border-radius:14px;width:100%;max-width:1150px;max-height:92vh;display:flex;flex-direction:column;box-shadow:0 24px 60px rgba(0,0,0,0.28);overflow:hidden;'
    }, [
      el('div', {
        style: 'display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border,#e5e7eb);'
      }, [
        el('strong', { style: 'font-size:16px;', text: title }),
        el('button', {
          type: 'button',
          class: 'btn btn-sm btn-secondary',
          'aria-label': 'Tutup',
          onclick: closeModal
        }, '✕ Tutup')
      ]),
      body
    ])
  ]);
  document.body.appendChild(modal);

  try {
    const res = await pageObj.render();
    body.innerHTML = '';
    if (res && res.node) {
      body.appendChild(res.node);
      if (typeof res.mount === 'function') {
        cleanup = res.mount();
      }
    }
  } catch (err) {
    renderInto(body, errorState(err, function () { PageHome.openSuperadminModal(title, pageObj); }));
  }
};

PageHome.openUserFullModal = function (u) {
  if (!u) return;
  const existing = $id('saUserDetailModal');
  if (existing) existing.remove();
  const close = function () {
    const m = $id('saUserDetailModal');
    if (m) m.remove();
  };
  const isJudol = Number(u.is_blocked_judol || 0) === 1 || Number(u.judol_violation_count || 0) > 0;
  const rows = [
    ['ID User', '#' + (u.id || '-')],
    ['Username', u.username || '-'],
    ['Nama Lengkap', u.full_name || '-'],
    ['Nama Bisnis', u.business_name || '-'],
    ['Nomor WhatsApp', u.phone || '-'],
    ['Email', u.email || '-'],
    ['Gender / Tgl Lahir', (u.gender || '-') + ' / ' + (u.birth_date || '-')],
    ['Role & Status', (u.role || '-') + ' · ' + (u.status === 'disabled' ? 'Diblokir' : 'Aktif')],
    ['Paket & Masa Aktif', String(u.subscription_tier || 'demo').toUpperCase() + ' (Exp: ' + (u.subscription_until || 'Selamanya / Demo') + ')'],
    ['Kuota & Pemakaian', (u.device_count || 0) + '/' + (u.subscription_max_devices || 1) + ' Device (' + (u.device_online || 0) + ' online) · ' + (u.staff_count || 0) + '/' + (u.subscription_max_users || 1) + ' Staf · ' + fmtNum(u.messages_sent || 0) + ' pesan keluar'],
    ['Indikasi Judol', isJudol ? ('⚠ Terindikasi Judol (' + (u.judol_violation_count || 0) + ' pelanggaran)' + (u.blocked_reason ? ' - ' + u.blocked_reason : '')) : 'Bersih (0 pelanggaran)'],
    ['Platform Daftar / Terakhir', (u.registered_from || '-') + ' / ' + (u.last_platform || '-')],
    ['IP & Lokasi Terakhir', (u.last_ip || '-') + (u.last_location ? ' (' + u.last_location + ')' : '') + (u.last_isp ? ' · ' + u.last_isp : '')],
    ['Perangkat / HP Terakhir', u.last_device || '-'],
    ['Aksi & Waktu Aktif Terakhir', (u.last_action || '-') + ' · ' + (u.last_active_at || '-')],
    ['Terdaftar Pada', u.created_at || '-']
  ];

  const modal = el('div', {
    id: 'saUserDetailModal',
    style: 'position:fixed;inset:0;z-index:10000;background:rgba(15,23,42,0.6);display:flex;align-items:center;justify-content:center;padding:12px;',
    onclick: function (e) { if (e.target && e.target.id === 'saUserDetailModal') close(); }
  }, [
    el('div', {
      style: 'background:var(--bg-card,#fff);color:var(--text,#111827);border-radius:14px;width:100%;max-width:640px;max-height:90vh;display:flex;flex-direction:column;box-shadow:0 24px 60px rgba(0,0,0,0.3);overflow:hidden;'
    }, [
      el('div', { style: 'display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid var(--border,#e5e7eb);' }, [
        el('strong', { style: 'font-size:16px;', text: 'Informasi Lengkap User: ' + (u.username || '') }),
        el('button', { type: 'button', class: 'btn btn-sm btn-secondary', onclick: close }, '✕ Tutup')
      ]),
      el('div', { style: 'padding:16px 18px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;' }, rows.map(function (r) {
        return el('div', { class: 'kv' }, [
          el('span', { class: 'k', text: r[0] }),
          el('span', { class: 'v', text: String(r[1]) })
        ]);
      }))
    ])
  ]);
  document.body.appendChild(modal);
};
