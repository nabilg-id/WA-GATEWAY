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
          PageHome.loadSuperadmin();
        }
        PageHome.load();
        return startPolling(PageHome.load, 10000);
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
      ['Total', n(dev.total)], ['Online', n(dev.online)], ['Offline', n(dev.offline)], ['Dihapus', n(dev.deleted)]
    ] },
    { title: 'WA Sender', route: '#/kirim', attention: !!sen.attention, rows: [
      ['Terkirim hari ini', n(sen.sent_today)], ['Antre', n(sen.queued)], ['Gagal hari ini', n(sen.failed_today)]
    ] },
    { title: 'Blast & Schedule', route: '#/blast', attention: !!bl.attention, rows: [
      ['Berjalan', n(bl.running)], ['Pesan terjadwal', n(bl.pending)],
      ['Berikutnya', bl.next_at ? fmtDateTime(bl.next_at) : '-'], ['Terkirim', n(bl.sent)], ['Gagal', n(bl.failed)]
    ] },
    { title: 'Antrean', route: '#/antrean', attention: !!an.attention, rows: [
      ['Menunggu', n(an.pending)], ['Gagal', n(an.failed)], ['Terkirim hari ini', n(an.sent_today)]
    ] },
    { title: 'Bot Auto Reply', route: '#/bot', attention: !!bot.attention, rows: [
      ['Rule aktif', n(bot.rules_active)], ['Balasan hari ini', n(bot.replies_today)]
    ] },
    { title: 'Contact Management', route: '#/contacts', attention: !!con.attention, rows: [
      ['Kontak', n(con.total)], ['Diblokir', n(con.blacklisted)]
    ] },
    { title: 'Template Pesan', route: '#/template', attention: !!tpl.attention, rows: [
      ['Total', n(tpl.total)], ['Aktif', n(tpl.active)]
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

PageHome.loadSuperadmin = function () {
  const pane = $id('homeSuperadminPane');
  if (!pane) return;
  renderInto(pane, loadingState('Memuat Dashboard Superadmin...'));
  Promise.all([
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
    PageHome.saPage = 1;
    PageHome.renderSuperadmin();
  }).catch(function (err) {
    renderInto(pane, errorState(err, PageHome.loadSuperadmin));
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
    return t === 'monthly' || t === 'yearly' || t === 'lifetime';
  }).length;
  const freeUsers = totalUsers - proUsers;

  const q = (PageHome.saQuery || '').trim().toLowerCase();
  const filtered = q ? all.filter(function (u) {
    return String(u.username || '').toLowerCase().indexOf(q) !== -1
      || String(u.full_name || '').toLowerCase().indexOf(q) !== -1
      || String(u.subscription_tier || '').toLowerCase().indexOf(q) !== -1;
  }) : all;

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
            onclick: function () { PageHome.openSuperadminModal(s.title, s.page()); }
          }, s.label);
        }))
      ])
    ]),
    el('div', { style: 'display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:14px;' }, [
      el('div', { class: 'card', style: 'padding:14px;' }, [el('div', { class: 'sub', text: 'Total User' }), el('strong', { style: 'font-size:20px;', text: String(totalUsers) })]),
      el('div', { class: 'card', style: 'padding:14px;' }, [el('div', { class: 'sub', text: 'Daftar Hari Ini' }), el('strong', { style: 'font-size:20px;color:#16a34a;', text: String((PageHome.saOverview && PageHome.saOverview.users_today) || 0) })]),
      el('div', { class: 'card', style: 'padding:14px;' }, [el('div', { class: 'sub', text: 'Pesan Hari Ini' }), el('strong', { style: 'font-size:20px;color:#2563eb;', text: String((PageHome.saOverview && PageHome.saOverview.messages_today) || 0) })]),
      el('div', { class: 'card', style: 'padding:14px;' }, [el('div', { class: 'sub', text: 'Device Terhubung' }), el('strong', { style: 'font-size:20px;color:#059669;', text: String((PageHome.saOverview && PageHome.saOverview.devices_connected) || 0) })]),
      el('div', { class: 'card', style: 'padding:14px;' }, [el('div', { class: 'sub', text: 'Paket Pro / Lifetime' }), el('strong', { style: 'font-size:20px;', text: String(proUsers) })]),
      el('div', { class: 'card', style: 'padding:14px;' }, [el('div', { class: 'sub', text: 'Paket Free' }), el('strong', { style: 'font-size:20px;', text: String(freeUsers) })])
    ]),
    (function () {
      const days = (PageHome.saOverview && Array.isArray(PageHome.saOverview.chart_7d)) ? PageHome.saOverview.chart_7d : [];
      if (!days.length) return null;
      const maxU = Math.max(1, Math.max.apply(null, days.map(function (d) { return d.users || 0; })));
      const maxM = Math.max(1, Math.max.apply(null, days.map(function (d) { return d.messages || 0; })));
      return el('div', { class: 'card', style: 'margin-bottom:14px;padding:14px 18px;' }, [
        el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px;' }, [
          el('strong', { text: 'Grafik 7 Hari Terakhir (User Daftar & Pesan Terkirim)' }),
          el('div', { style: 'display:flex;gap:12px;font-size:12px;' }, [
            el('span', { style: 'color:#16a34a;font-weight:600;', text: '■ User Daftar' }),
            el('span', { style: 'color:#2563eb;font-weight:600;', text: '■ Pesan Terkirim' })
          ])
        ]),
        el('div', { style: 'overflow-x:auto;-webkit-overflow-scrolling:touch;' },
          el('div', { style: 'display:grid;grid-template-columns:repeat(7,minmax(44px,1fr));gap:8px;align-items:end;height:120px;padding-top:10px;min-width:340px;' }, days.map(function (d) {
          const hU = Math.max(4, Math.round(((d.users || 0) / maxU) * 76));
          const hM = Math.max(4, Math.round(((d.messages || 0) / maxM) * 76));
          return el('div', { style: 'display:flex;flex-direction:column;align-items:center;gap:4px;' }, [
            el('div', { style: 'display:flex;align-items:flex-end;gap:4px;height:80px;' }, [
              el('div', { title: 'User: ' + (d.users || 0), style: 'width:12px;background:#16a34a;border-radius:3px 3px 0 0;height:' + hU + 'px;' }),
              el('div', { title: 'Pesan: ' + (d.messages || 0), style: 'width:12px;background:#2563eb;border-radius:3px 3px 0 0;height:' + hM + 'px;' })
            ]),
            el('div', { style: 'font-size:11px;color:var(--text-muted);', text: d.label }),
            el('div', { style: 'font-size:10px;color:var(--text-muted);', text: (d.users || 0) + 'u / ' + (d.messages || 0) + 'p' })
          ]);
        }))
        )
      ]);
    })(),
    el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Daftar User Terdaftar (Terbaru)' }),
        el('div', { class: 'card-tools' }, [
          el('input', {
            type: 'text',
            placeholder: 'Cari username / nama / paket...',
            value: PageHome.saQuery || '',
            style: 'flex:1;min-width:150px;max-width:240px;',
            oninput: function (e) {
              PageHome.saQuery = e.target.value;
              PageHome.saPage = 1;
              PageHome.renderSuperadmin();
            }
          }),
          el('button', {
            type: 'button',
            class: 'btn btn-sm btn-secondary',
            onclick: PageHome.loadSuperadmin
          }, 'Muat Ulang')
        ])
      ]),
      el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
        el('thead', {}, el('tr', {}, [
          el('th', { text: 'User' }),
          el('th', { text: 'Role' }),
          el('th', { text: 'Paket' }),
          el('th', { text: 'Status' }),
          el('th', { text: 'Terdaftar' })
        ])),
        el('tbody', {}, pageItems.length ? pageItems.map(function (u) {
          return el('tr', {}, [
            el('td', { 'data-label': 'User' }, [
              el('div', {}, el('span', { class: 'mono', text: u.username || '-' })),
              u.full_name ? el('div', { class: 'cell-sub', text: u.full_name }) : null
            ]),
            el('td', { 'data-label': 'Role', text: u.role || '-' }),
            el('td', { 'data-label': 'Paket', text: u.subscription_tier || 'free' }),
            el('td', { 'data-label': 'Status', text: u.status === 'disabled' ? 'Diblokir' : 'Aktif' }),
            el('td', { 'data-label': 'Terdaftar', text: u.created_at || '-' })
          ]);
        }) : [el('tr', {}, el('td', { colspan: '5', style: 'text-align:center;padding:18px;' }, 'Tidak ada user yang cocok.'))])
      ])),
      el('div', { style: 'display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-top:1px solid var(--border,#e5e7eb);flex-wrap:wrap;gap:8px;' }, [
        el('span', { class: 'sub', text: 'Halaman ' + PageHome.saPage + ' dari ' + totalPages + ' (' + filtered.length + ' user)' }),
        el('div', { style: 'display:flex;gap:6px;' }, [
          el('button', {
            type: 'button',
            class: 'btn btn-sm btn-secondary',
            disabled: PageHome.saPage <= 1,
            onclick: function () { PageHome.saPage--; PageHome.renderSuperadmin(); }
          }, 'Sebelumnya'),
          el('button', {
            type: 'button',
            class: 'btn btn-sm btn-secondary',
            disabled: PageHome.saPage >= totalPages,
            onclick: function () { PageHome.saPage++; PageHome.renderSuperadmin(); }
          }, 'Berikutnya')
        ])
      ])
    ])
  ]));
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
