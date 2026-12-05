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
  saChartRange: 'day',
  saChart: [],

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

    return {
      node: el('div', {}, [
        el('div', { id: 'homeOverviewPane' }, [
          el('div', { id: 'homeGrid' }, loadingState('Memuat ringkasan...')),
          el('div', { id: 'homeBlastPerf', style: 'margin-top:16px;' }),
          chartShell()
        ])
      ]),
      mount: function () {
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

/** Susunan ringkasan Home bergaya modern & responsif. */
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

  const u = (typeof WagwStore !== 'undefined' && WagwStore.user) ? WagwStore.user : {};
  const displayName = u.full_name || u.username || 'Pengguna';
  const tier = String(u.subscription_tier || 'demo').toUpperCase();
  const dateLabel = new Date().toLocaleDateString('id-ID', {
    weekday: 'long', day: '2-digit', month: 'long', year: 'numeric'
  }).toUpperCase();

  const step1Done = (Number(dev.online) || 0) > 0;
  const step2Done = (Number(con.total) || 0) > 0;
  const step3Done = (Number(sen.total_all) || 0) > 0 || (Number(bl.total) || 0) > 0;
  const doneCount = (step1Done ? 1 : 0) + (step2Done ? 1 : 0) + (step3Done ? 1 : 0);
  const pct = Math.round((doneCount / 3) * 100);

  const steps = [
    { num: 1, done: step1Done, title: 'Hubungkan perangkat WhatsApp', desc: 'Scan QR atau tautkan nomor agar gateway siap mengirim pesan.', btn: 'Kelola Devices', href: '#/devices' },
    { num: 2, done: step2Done, title: 'Simpan kontak & daftar target', desc: 'Tambahkan kontak manual atau import Excel untuk target blast.', btn: 'Kelola Kontak', href: '#/contacts' },
    { num: 3, done: step3Done, title: 'Kirim pesan atau jadwalkan blast', desc: 'Mulai kirim pesan tunggal, terjadwal, atau kampanye blast massal.', btn: 'Mulai Kirim', href: '#/kirim' }
  ];

  const kpis = [
    { label: 'Device Online', val: n(dev.online) + ' / ' + n(dev.total), sub: n(dev.waiting) + ' menunggu QR · ' + n(dev.offline) + ' offline', href: '#/devices', badge: dev.attention ? 'Perlu dicek' : 'Normal', ok: !dev.attention },
    { label: 'Terkirim Hari Ini', val: n(sen.sent_today), sub: n(sen.total_all) + ' total sepanjang waktu · ' + n(bl.running) + ' blast aktif', href: '#/kirim', badge: 'Aktif', ok: true },
    { label: 'Antrean & Gagal', val: n(an.pending), sub: n(an.failed) + ' gagal · ' + n(an.sent_today) + ' terkirim hari ini', href: '#/antrean', badge: (Number(an.failed) || 0) > 0 ? 'Ada gagal' : 'Lancar', ok: (Number(an.failed) || 0) === 0 },
    { label: 'Bot & Template Aktif', val: n(bot.rules_active) + ' / ' + n(tpl.active), sub: n(bot.replies_today) + ' balasan bot hari ini · ' + n(con.total) + ' kontak', href: '#/bot', badge: 'Siap', ok: true }
  ];

  return el('div', { class: 'home-modern-wrap' }, [
    el('div', { class: 'home-hero-row' }, [
      el('div', { class: 'home-hero-left' }, [
        el('div', { class: 'home-hero-date', text: dateLabel }),
        el('h2', { class: 'home-hero-title', text: 'Selamat datang, ' + displayName }),
        el('div', { class: 'cell-sub', text: 'Ringkasan pengiriman WhatsApp & aktivitas perangkat Anda.' })
      ]),
      el('div', { class: 'home-quota-pill' }, [
        el('div', { class: 'home-quota-kicker', text: 'Paket Aktif' }),
        el('div', { class: 'home-quota-val', text: tier === 'DEMO' || tier === 'FREE' ? 'FREE / DEMO' : 'PRO (' + tier + ')' })
      ])
    ]),
    el('div', { class: 'home-kpi-grid' }, kpis.map(function (k) {
      return el('a', { class: 'card home-kpi-card', href: k.href, style: 'text-decoration:none;color:inherit;' }, [
        el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:8px;' }, [
          el('span', { class: 'cell-sub', style: 'font-weight:600;', text: k.label }),
          el('span', { class: 'badge ' + (k.ok ? 'badge-ok' : 'badge-warn'), text: k.badge })
        ]),
        el('div', { class: 'home-kpi-val', text: k.val }),
        el('div', { class: 'cell-sub', text: k.sub })
      ]);
    }))
  ]);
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

  const keluarPts = [];
  const masukSeriesPts = {};
  masukSeri.forEach(function (s) { masukSeriesPts[s.key] = []; });

  list.forEach(function (b, i) {
    const cx = n === 1 ? (PL + plotW / 2) : (PL + (i / (n - 1)) * plotW);
    const keluar = Number(b && b.keluar) || 0;
    const ky = PT + plotH - (plotH * keluar / maks);
    keluarPts.push(cx.toFixed(1) + ',' + ky.toFixed(1));

    masukSeri.forEach(function (s) {
      const v = Number(b && b[s.key]) || 0;
      const sy = PT + plotH - (plotH * v / maks);
      masukSeriesPts[s.key].push(cx.toFixed(1) + ',' + sy.toFixed(1));
    });

    if (i % langkah === 0) {
      const label = svgNode('text', { x: cx, y: H - 8, 'text-anchor': 'middle', class: 'home-chart-axis' });
      label.textContent = String((b && b.label) || '');
      svg.appendChild(label);
    }
  });

  const areaPts = [PL + ',' + (PT + plotH)].concat(keluarPts).concat([(n === 1 ? (PL + plotW / 2) : (PL + plotW)) + ',' + (PT + plotH)]);
  svg.appendChild(svgNode('polygon', {
    fill: 'rgba(22, 163, 74, 0.10)',
    points: areaPts.join(' ')
  }));

  svg.appendChild(svgNode('polyline', {
    fill: 'none', stroke: '#16a34a', 'stroke-width': '2.6', 'stroke-linejoin': 'round', 'stroke-linecap': 'round',
    points: keluarPts.join(' ')
  }));

  const lineColors = { bot: '#3b82f6', blast: '#f59e0b' };
  masukSeri.forEach(function (s) {
    svg.appendChild(svgNode('polyline', {
      fill: 'none', stroke: lineColors[s.key] || '#0ea5e9', 'stroke-width': '2.2', 'stroke-linejoin': 'round', 'stroke-linecap': 'round',
      points: masukSeriesPts[s.key].join(' ')
    }));
  });

  list.forEach(function (b, i) {
    const cx = n === 1 ? (PL + plotW / 2) : (PL + (i / (n - 1)) * plotW);
    const keluar = Number(b && b.keluar) || 0;
    const ky = PT + plotH - (plotH * keluar / maks);
    const totalBucket = seri.reduce(function (acc, s) { return acc + (Number(b && b[s.key]) || 0); }, 0);
    const labelStr = String((b && b.label) || '');

    const hit = svgNode('rect', {
      x: (cx - Math.max(10, slot / 2)).toFixed(1),
      y: PT,
      width: Math.max(20, slot).toFixed(1),
      height: plotH,
      fill: 'transparent',
      style: 'cursor:pointer;'
    });

    const showTip = function (ev) {
      let tip = $id('homeChartFloatTip');
      if (!tip) {
        tip = el('div', {
          id: 'homeChartFloatTip',
          style: 'position:fixed;z-index:9999;pointer-events:none;background:rgba(15,23,42,0.95);color:#f8fafc;padding:10px 12px;border-radius:10px;font-size:12px;box-shadow:0 10px 25px rgba(0,0,0,0.28);border:1px solid rgba(255,255,255,0.12);min-width:170px;max-width:90vw;'
        });
        document.body.appendChild(tip);
      }
      clear(tip);
      tip.appendChild(el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:6px;padding-bottom:5px;border-bottom:1px solid rgba(255,255,255,0.12);' }, [
        el('strong', { style: 'font-size:12px;', text: labelStr }),
        el('span', { style: 'font-size:11px;font-weight:700;color:#4ade80;', text: fmtNum(totalBucket) + ' total' })
      ]));
      seri.forEach(function (s) {
        const col = s.key === 'keluar' ? '#16a34a' : (lineColors[s.key] || '#0ea5e9');
        tip.appendChild(el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:3px;' }, [
          el('span', { style: 'display:inline-flex;align-items:center;gap:6px;color:#cbd5e1;' }, [
            el('span', { style: 'width:8px;height:8px;border-radius:999px;display:inline-block;background:' + col + ';' }),
            s.label
          ]),
          el('strong', { text: fmtNum(Number(b && b[s.key]) || 0) })
        ]));
      });
      tip.style.display = 'block';
      const pt = (ev.touches && ev.touches[0]) ? ev.touches[0] : ev;
      const clientX = pt.clientX || 0;
      const clientY = pt.clientY || 0;
      tip.style.left = Math.max(8, Math.min(window.innerWidth - 210, clientX + 12)) + 'px';
      tip.style.top = Math.max(8, clientY - 95) + 'px';
    };
    const hideTip = function () {
      const tip = $id('homeChartFloatTip');
      if (tip) tip.style.display = 'none';
    };
    hit.addEventListener('mouseenter', showTip);
    hit.addEventListener('mousemove', showTip);
    hit.addEventListener('click', showTip);
    hit.addEventListener('mouseleave', hideTip);
    svg.appendChild(hit);

    svg.appendChild(svgNode('circle', {
      cx: cx.toFixed(1), cy: ky.toFixed(1), r: '4.5',
      fill: '#16a34a', stroke: '#ffffff', 'stroke-width': '1.8', style: 'pointer-events:none;'
    }));

    masukSeri.forEach(function (s) {
      const v = Number(b && b[s.key]) || 0;
      const sy = PT + plotH - (plotH * v / maks);
      svg.appendChild(svgNode('circle', {
        cx: cx.toFixed(1), cy: sy.toFixed(1), r: '4',
        fill: lineColors[s.key] || '#0ea5e9', stroke: '#ffffff', 'stroke-width': '1.6', style: 'pointer-events:none;'
      }));
    });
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
  const chartRange = PageHome.saChartRange;
  if (!silent) {
    renderInto(pane, loadingState('Memuat Dashboard Superadmin...'));
  }
  return Promise.all([
    Api.accounts(),
    Api.get('/superadmin/overview').catch(function () { return null; }),
    Api.get('/superadmin/chart?range=' + encodeURIComponent(chartRange)).catch(function () { return null; })
  ]).then(function (results) {
    const list = results[0];
    const ov = results[1];
    const chart = results[2];
    const arr = Array.isArray(list) ? list.slice() : [];
    arr.sort(function (a, b) {
      const ta = a.created_at ? new Date(String(a.created_at).replace(/-/g, '/')).getTime() : 0;
      const tb = b.created_at ? new Date(String(b.created_at).replace(/-/g, '/')).getTime() : 0;
      if (tb !== ta) return tb - ta;
      return (Number(b.id) || 0) - (Number(a.id) || 0);
    });
    PageHome.saUsers = arr;
    PageHome.saOverview = ov || { users_today: 0, messages_today: 0, devices_connected: 0, chart_7d: [] };
    if (chartRange === PageHome.saChartRange) {
      PageHome.saChart = chart && Array.isArray(chart.buckets) ? chart.buckets : [];
    }
    if (!silent) PageHome.saPage = 1;
    PageHome.renderSuperadmin();
  }).catch(function (err) {
    if (!silent) {
      renderInto(pane, errorState(err, PageHome.loadSuperadmin));
    }
  });
};

PageHome.setSuperadminChartRange = function (range) {
  if (!['day', 'month', 'year', 'all'].includes(range) || range === PageHome.saChartRange) return;
  PageHome.saChartRange = range;
  PageHome.loadSuperadmin(true);
};

function superadminChartCard() {
  const days = Array.isArray(PageHome.saChart) ? PageHome.saChart : [];
  const rangeLabels = { day: 'Harian', month: 'Bulanan', year: 'Tahunan', all: 'Semua' };
  const totals = days.reduce(function (sum, d) {
    sum.users += Number(d.users) || 0;
    sum.messages += Number(d.messages) || 0;
    sum.payments += Number(d.payments) || 0;
    return sum;
  }, { users: 0, messages: 0, payments: 0 });
  const ranges = [['day', 'Harian'], ['month', 'Bulanan'], ['year', 'Tahunan'], ['all', 'Semua']];
  const controls = el('div', { class: 'chips', role: 'group', 'aria-label': 'Rentang grafik Superadmin' }, ranges.map(function (item) {
    const active = PageHome.saChartRange === item[0];
    return el('button', {
      type: 'button',
      class: 'btn btn-sm' + (active ? ' btn-primary' : ' btn-secondary'),
      'aria-pressed': String(active),
      onclick: function () { PageHome.setSuperadminChartRange(item[0]); }
    }, item[1]);
  }));
  const svgWrap = el('div', { style: 'overflow-x:auto;-webkit-overflow-scrolling:touch;' });
  if (days.length) {
    const W = 1000, H = 280, PL = 52, PR = 18, PT = 16, PB = 34;
    const plotH = H - PT - PB;
    const plotW = W - PL - PR;
    const maxU = Math.max(1, ...days.map(function (d) { return Number(d.users) || 0; }));
    const maxM = Math.max(1, ...days.map(function (d) { return Number(d.messages) || 0; }));
    const maxP = Math.max(1, ...days.map(function (d) { return Number(d.payments) || 0; }));
    const series = [
      { key: 'users', label: 'User daftar', color: '#16a34a', max: maxU },
      { key: 'messages', label: 'Pesan terkirim', color: '#2563eb', max: maxM },
      { key: 'payments', label: 'Pembayaran', color: '#f59e0b', max: maxP }
    ];
    const xAt = function (i) { return days.length < 2 ? PL + plotW / 2 : PL + i * plotW / (days.length - 1); };
    const yAt = function (d, s) { return PT + plotH - (plotH * (Number(d[s.key]) || 0) / s.max); };
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    svg.setAttribute('class', 'home-chart-svg');
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', 'Grafik user, pesan terkirim, dan pembayaran ' + (rangeLabels[PageHome.saChartRange] || ''));
    svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
    svg.style.cssText = 'width:100%;min-width:720px;height:260px;display:block;';
    for (let g = 0; g <= 4; g++) {
      const y = PT + plotH - plotH * g / 4;
      const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
      line.setAttribute('x1', PL); line.setAttribute('x2', W - PR);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'home-chart-grid');
      svg.appendChild(line);
    }
    series.forEach(function (s) {
      const points = days.map(function (d, i) { return xAt(i).toFixed(1) + ',' + yAt(d, s).toFixed(1); }).join(' ');
      const line = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
      line.setAttribute('fill', 'none'); line.setAttribute('stroke', s.color);
      line.setAttribute('stroke-width', '3'); line.setAttribute('stroke-linejoin', 'round');
      line.setAttribute('stroke-linecap', 'round'); line.setAttribute('points', points);
      svg.appendChild(line);
      days.forEach(function (d, i) {
        const dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        dot.setAttribute('cx', xAt(i)); dot.setAttribute('cy', yAt(d, s)); dot.setAttribute('r', '5');
        dot.setAttribute('fill', s.color); dot.setAttribute('stroke', '#fff'); dot.setAttribute('stroke-width', '2');
        svg.appendChild(dot);
      });
    });
    const labelStep = Math.max(1, Math.ceil(days.length / 10));
    days.forEach(function (d, i) {
      const x = xAt(i);
      if (i % labelStep === 0 || i === days.length - 1) {
        const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        label.setAttribute('x', x); label.setAttribute('y', H - 8);
        label.setAttribute('text-anchor', 'middle'); label.setAttribute('class', 'home-chart-axis');
        label.textContent = String(d.label || ''); svg.appendChild(label);
      }
      const hit = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
      const slot = days.length > 1 ? plotW / (days.length - 1) : plotW;
      hit.setAttribute('x', Math.max(PL, x - slot / 2));
      hit.setAttribute('y', PT); hit.setAttribute('width', Math.min(slot, W - PR - Math.max(PL, x - slot / 2)));
      hit.setAttribute('height', plotH); hit.setAttribute('fill', 'transparent'); hit.style.cursor = 'pointer';
      const showTip = function (ev) {
        let tip = $id('superadminChartFloatTip');
        if (!tip) {
          tip = el('div', { id: 'superadminChartFloatTip', style: 'position:fixed;z-index:9999;pointer-events:none;background:rgba(15,23,42,0.96);color:#f8fafc;padding:10px 12px;border-radius:10px;font-size:12px;box-shadow:0 10px 25px rgba(0,0,0,0.28);border:1px solid rgba(255,255,255,0.12);min-width:180px;max-width:90vw;' });
          document.body.appendChild(tip);
        }
        clear(tip);
        const bucketTotal = series.reduce(function (sum, s) { return sum + (Number(d[s.key]) || 0); }, 0);
        tip.appendChild(el('div', { style: 'display:flex;justify-content:space-between;gap:12px;margin-bottom:6px;padding-bottom:5px;border-bottom:1px solid rgba(255,255,255,0.12);' }, [
          el('strong', { text: String(d.label || '') }),
          el('strong', { style: 'color:#4ade80;', text: fmtNum(bucketTotal) + ' total' })
        ]));
        series.forEach(function (s) {
          tip.appendChild(el('div', { style: 'display:flex;justify-content:space-between;gap:12px;margin-top:3px;' }, [
            el('span', { style: 'color:' + s.color, text: s.label }),
            el('strong', { text: fmtNum(Number(d[s.key]) || 0) })
          ]));
        });
        const point = ev.touches && ev.touches[0] ? ev.touches[0] : ev;
        tip.style.display = 'block';
        tip.style.left = Math.max(8, Math.min(window.innerWidth - 210, (point.clientX || 0) + 12)) + 'px';
        tip.style.top = Math.max(8, (point.clientY || 0) - 90) + 'px';
      };
      const hideTip = function () { const tip = $id('superadminChartFloatTip'); if (tip) tip.style.display = 'none'; };
      hit.addEventListener('mouseenter', showTip); hit.addEventListener('mousemove', showTip);
      hit.addEventListener('click', showTip); hit.addEventListener('mouseleave', hideTip);
      svg.appendChild(hit);
    });
    svgWrap.appendChild(svg);
  } else {
    svgWrap.appendChild(el('div', { class: 'cell-sub', style: 'padding:24px 0;text-align:center;', text: 'Belum ada data untuk rentang ini.' }));
  }

  return el('div', { class: 'card', style: 'margin-bottom:14px;padding:16px 18px;overflow:hidden;' }, [
    el('div', { style: 'display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;' }, [
      el('div', {}, [
        el('strong', { text: 'Grafik Line User, Pesan & Pembayaran' }),
        el('div', { class: 'cell-sub', text: 'Arahkan kursor ke grafik untuk melihat rincian tiap periode. Skala garis disesuaikan per metrik.' })
      ]),
      controls
    ]),
    el('div', { class: 'chips home-chart-totals' }, [
      el('span', { class: 'home-chart-total', text: 'User: ' + fmtNum(totals.users) }),
      el('span', { class: 'home-chart-total', text: 'Pesan: ' + fmtNum(totals.messages) }),
      el('span', { class: 'home-chart-total', text: 'Pembayaran: ' + fmtNum(totals.payments) })
    ]),
    svgWrap,
    el('div', { class: 'home-chart-legend' }, [
      el('span', { class: 'home-chart-key' }, [el('i', { class: 'home-chart-dot', style: 'background:#16a34a;' }), 'User daftar']),
      el('span', { class: 'home-chart-key' }, [el('i', { class: 'home-chart-dot', style: 'background:#2563eb;' }), 'Pesan terkirim']),
      el('span', { class: 'home-chart-key' }, [el('i', { class: 'home-chart-dot', style: 'background:#f59e0b;' }), 'Pembayaran'])
    ])
  ]);
}

PageHome.renderSuperadmin = function () {
  const pane = $id('homeSuperadminPane');
  if (!pane) return;
  const all = PageHome.saUsers || [];
  const totalUsers = all.length;
  const activeUsers = all.filter(function (u) { return u.status !== 'disabled'; }).length;
  const proUsers = all.filter(function (u) {
    if (String(u.role || '').toLowerCase() === 'superadmin') return false;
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
    superadminChartCard(),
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
          const isStale = isOnline && (dv.is_stale_connected || Number(dv.connected_days || 0) >= 7);
          const ownerTxt = dv.owner_username ? ('@' + dv.owner_username + (dv.owner_name ? ' (' + dv.owner_name + ')' : '')) : 'Tanpa pemilik';
          return el('div', {
            style: 'border:1px solid ' + (isOnline ? 'rgba(22,163,74,0.45)' : 'var(--border)') +
                   ';background:' + (isOnline ? 'rgba(22,163,74,0.04)' : 'transparent') +
                   ';border-radius:10px;padding:12px;display:flex;flex-direction:column;gap:5px;min-width:0;'
          }, [
            el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:8px;' }, [
              el('strong', { style: 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;', text: dv.name || dv.device_code }),
              el('div', { style: 'display:flex;align-items:center;gap:4px;flex-shrink:0;' }, [
                isStale ? el('span', {
                  style: 'padding:1px 6px;border-radius:6px;background:rgba(245,158,11,0.16);color:#b45309;font-size:10px;font-weight:700;',
                  text: '⚠ ' + (Number(dv.connected_days || 0) > 0 ? Number(dv.connected_days) + 'h' : '>7h')
                }) : null,
                statusBadge(dv.status || 'offline')
              ])
            ]),
            el('div', { class: 'cell-sub mono', text: (dv.pretty_phone || 'Nomor belum tertaut') + ' · #' + dv.id }),
            el('div', { class: 'cell-sub', style: 'color:#0284c7;font-weight:600;', text: 'Pemilik: ' + ownerTxt }),
            el('div', { class: 'cell-sub', style: 'display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;' }, [
              el('span', { text: dv.last_seen_at ? ('Aktif ' + fmtAgo(dv.last_seen_at)) : 'Belum pernah aktif' }),
              el('span', {
                style: 'font-size:inherit;color:var(--accent);font-weight:700;',
                text: fmtNum(dv.sent_today || 0) + ' keluar hari ini'
              })
            ]),
            el('div', { style: 'margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;align-items:center;' }, [
              el('span', {
                role: 'button',
                tabindex: '0',
                style: 'font-size:11px;font-weight:600;color:var(--primary,#16a34a);cursor:pointer;',
                text: (Number(dv.messages_sent || 0) + ' keluar'),
                onmouseenter: function () { this.style.textDecoration = 'underline'; },
                onmouseleave: function () { this.style.textDecoration = 'none'; },
                onclick: function () { PageHome.openDeviceMessagesModal(dv, 'out'); }
              }),
              el('span', { style: 'font-size:11px;color:var(--text-muted,#94a3b8);', text: '·' }),
              el('span', {
                role: 'button',
                tabindex: '0',
                style: 'font-size:11px;font-weight:600;color:var(--primary,#16a34a);cursor:pointer;',
                text: (Number(dv.messages_received || 0) + ' masuk'),
                onmouseenter: function () { this.style.textDecoration = 'underline'; },
                onmouseleave: function () { this.style.textDecoration = 'none'; },
                onclick: function () { PageHome.openDeviceMessagesModal(dv, 'in'); }
              }),
              el('button', {
                type: 'button',
                class: 'btn btn-sm',
                style: 'padding:2px 8px;font-size:11px;',
                text: 'Inbox',
                onclick: function () {
                  window._inboxPresetDeviceId = String(dv.id || '');
                  if (typeof PageInbox !== 'undefined') {
                    PageHome.openSuperadminModal('Inbox Chat - ' + (dv.name || dv.device_code || ('#' + dv.id)), PageInbox);
                  } else {
                    Router.go('/inbox');
                  }
                }
              }),
              el('button', {
                type: 'button',
                class: 'btn btn-sm',
                style: 'padding:2px 8px;font-size:11px;',
                text: 'Detail Full',
                onclick: function () { PageHome.openDeviceFullModal(dv); }
              }),
              isOnline ? el('button', {
                type: 'button',
                class: 'btn btn-sm btn-primary',
                style: 'padding:2px 8px;font-size:11px;',
                text: 'Kirim Promo',
                onclick: function () { PageHome.openDevicePromoModal(dv); }
              }) : null,
              isOnline ? el('button', {
                type: 'button',
                class: 'btn btn-sm btn-danger',
                style: 'padding:2px 8px;font-size:11px;',
                text: 'Disconnect',
                onclick: function () {
                  confirmDialog({
                    title: 'Disconnect device "' + (dv.name || dv.device_code) + '"?',
                    body: 'Sebelum diputus, pesan peringatan WhatsApp "Akun WA-Blast Anda Akan dinonaktifkan . jika ingin menggunakannya lagi upgrade ke PRO" akan dikirim ke user.',
                    okText: 'Disconnect',
                    danger: true
                  }).then(function (yes) {
                    if (!yes) return;
                    Api.post('/devices/' + encodeURIComponent(dv.id) + '/disconnect', {}).then(function (r) {
                      Toast.ok((r && r.message) || 'Device diputuskan.');
                      PageHome.loadSuperadmin();
                    }).catch(Toast.apiError);
                  });
                }
              }) : null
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

PageHome.renderGlobalMessagesCard = function () {
  const limit = 20;
  let direction = PageHome.saMsgDirection || 'all';
  let search = PageHome.saMsgSearch || '';
  let offset = PageHome.saMsgOffset || 0;

  const filterBar = el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;' });
  const listWrap = el('div', { style: 'margin-top:12px;' });

  function renderFilterButtons() {
    clear(filterBar);
    [
      { key: 'all', label: 'Semua' },
      { key: 'out', label: 'Keluar' },
      { key: 'in', label: 'Masuk' }
    ].forEach(function (opt) {
      const active = direction === opt.key;
      filterBar.appendChild(el('button', {
        type: 'button',
        class: active ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary',
        onclick: function () {
          if (direction === opt.key) return;
          direction = opt.key;
          offset = 0;
          PageHome.saMsgDirection = direction;
          PageHome.saMsgOffset = offset;
          renderFilterButtons();
          loadMessages();
        }
      }, opt.label));
    });
  }

  const searchInput = el('input', {
    type: 'search',
    class: 'input',
    placeholder: 'Cari nomor, pesan, device, atau @username...',
    value: search,
    style: 'min-width:240px;flex:1;',
    onkeydown: function (e) {
      if (e.key === 'Enter') {
        search = String(searchInput.value || '').trim();
        offset = 0;
        PageHome.saMsgSearch = search;
        PageHome.saMsgOffset = offset;
        loadMessages();
      }
    }
  });

  function loadMessages() {
    clear(listWrap);
    listWrap.appendChild(el('div', { class: 'cell-sub', text: 'Memuat monitor pesan global...' }));
    const url = '/superadmin/messages?direction=' + encodeURIComponent(direction)
      + '&search=' + encodeURIComponent(search)
      + '&limit=' + limit + '&offset=' + offset;
    Api.get(url).then(function (res) {
      clear(listWrap);
      const items = (res && res.items) ? res.items : [];
      const total = (res && res.total) ? res.total : 0;
      if (!items.length) {
        listWrap.appendChild(el('div', { class: 'cell-sub', text: 'Tidak ada pesan yang cocok.' }));
        return;
      }
      const rows = items.map(function (m) {
        const txt = String(m.text || m.body || m.message || '-');
        const shortTxt = txt.length > 140 ? txt.slice(0, 140) + '...' : txt;
        const peer = m.sender_phone || (m.chat_jid || '').replace(/@.*/, '') || m.target || m.to_number || m.from_number || '-';
        const owner = m.username ? ('@' + m.username) : (m.user_id ? ('#' + m.user_id) : '-');
        const isIncoming = String(m.direction || '').toLowerCase() === 'in';
        return el('tr', {}, [
          el('td', { 'data-label': 'Waktu & Device' }, [
            el('div', { text: m.created_at || '-' }),
            el('div', { class: 'cell-sub', text: m.device_name || m.device_code || '-' })
          ]),
          el('td', { 'data-label': 'Pemilik', class: 'mono', text: owner }),
          el('td', { 'data-label': 'Arah' }, el('span', {
            class: isIncoming ? 'badge badge-info' : 'badge badge-primary',
            text: isIncoming ? 'Masuk' : 'Keluar'
          })),
          el('td', { 'data-label': 'Tujuan/Pengirim', class: 'mono', text: peer }),
          el('td', { 'data-label': 'Pesan', style: 'word-break:break-word;max-width:340px;', text: shortTxt }),
          el('td', { 'data-label': 'Status' }, statusBadge(m.status || (isIncoming ? 'received' : 'sent')))
        ]);
      });
      listWrap.appendChild(el('div', { class: 'table-wrap' }, el('table', { class: 'table' }, [
        el('thead', {}, el('tr', {}, [
          el('th', {}, 'Waktu & Device'),
          el('th', {}, 'Pemilik'),
          el('th', {}, 'Arah'),
          el('th', {}, 'Tujuan/Pengirim'),
          el('th', {}, 'Pesan'),
          el('th', {}, 'Status')
        ])),
        el('tbody', {}, rows)
      ])));
      if (typeof pagerBar === 'function') {
        listWrap.appendChild(pagerBar({
          total: total,
          limit: limit,
          offset: offset,
          onChange: function (p) {
            offset = p.offset;
            PageHome.saMsgOffset = offset;
            loadMessages();
          }
        }));
      }
    }).catch(function (err) {
      clear(listWrap);
      listWrap.appendChild(el('div', { class: 'cell-sub', text: (err && err.message) ? err.message : 'Gagal memuat monitor pesan.' }));
    });
  }

  renderFilterButtons();
  loadMessages();

  return el('div', { class: 'card', style: 'margin-top:16px;' }, [
    el('div', { class: 'card-header', style: 'display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;' }, [
      el('div', {}, [
        el('strong', { text: 'Monitor Pesan Global (Masuk & Keluar)' }),
        el('div', { class: 'cell-sub', text: 'Pantau seluruh trafik pesan masuk dan keluar lintas device & user.' })
      ]),
      el('button', {
        type: 'button',
        class: 'btn btn-sm btn-secondary',
        onclick: function () {
          search = String(searchInput.value || '').trim();
          PageHome.saMsgSearch = search;
          loadMessages();
        }
      }, 'Refresh')
    ]),
    el('div', { style: 'padding:14px 16px;' }, [
      el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;' }, [
        filterBar,
        el('div', { style: 'display:flex;gap:8px;flex:1;min-width:260px;max-width:460px;' }, [
          searchInput,
          el('button', {
            type: 'button',
            class: 'btn btn-sm btn-primary',
            onclick: function () {
              search = String(searchInput.value || '').trim();
              offset = 0;
              PageHome.saMsgSearch = search;
              PageHome.saMsgOffset = offset;
              loadMessages();
            }
          }, 'Cari')
        ])
      ]),
      listWrap
    ])
  ]);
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
  let direction = 'all';
  const limit = 25;
  const wrap = el('div', { style: 'min-height:180px;' });
  const filterBar = el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;' });
  const listWrap = el('div', {});
  wrap.appendChild(filterBar);
  wrap.appendChild(listWrap);

  function renderFilters() {
    clear(filterBar);
    [
      { key: 'all', label: 'Semua' },
      { key: 'out', label: 'Keluar' },
      { key: 'in', label: 'Masuk' }
    ].forEach(function (opt) {
      const active = direction === opt.key;
      filterBar.appendChild(el('button', {
        type: 'button',
        class: active ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary',
        onclick: function () {
          if (direction === opt.key) return;
          direction = opt.key;
          offset = 0;
          renderFilters();
          load();
        }
      }, opt.label));
    });
  }

  function load() {
    clear(listWrap);
    listWrap.appendChild(el('div', { class: 'cell-sub', text: 'Memuat pesan...' }));
    const url = '/superadmin/users/' + encodeURIComponent(u.id)
      + '/messages?direction=' + encodeURIComponent(direction)
      + '&limit=' + limit + '&offset=' + offset;
    Api.get(url).then(function (res) {
      clear(listWrap);
      const items = (res && res.items) ? res.items : [];
      const total = (res && res.total) ? res.total : 0;
      if (!items.length) {
        listWrap.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada pesan untuk user ini.' }));
        return;
      }
      const rows = items.map(function (m) {
        const txt = String(m.text || m.body || m.message || '-');
        const shortTxt = txt.length > 140 ? txt.slice(0, 140) + '...' : txt;
        const tujuan = m.sender_phone || (m.chat_jid || '').replace(/@.*/, '') || m.target || m.to_number || '-';
        const isIncoming = String(m.direction || '').toLowerCase() === 'in';
        return el('tr', {}, [
          el('td', { 'data-label': 'Waktu' }, [
            el('div', { text: m.created_at || '-' }),
            el('div', { class: 'cell-sub', text: m.device_name || m.device_code || '-' })
          ]),
          el('td', { 'data-label': 'Arah' }, el('span', {
            class: isIncoming ? 'badge badge-info' : 'badge badge-primary',
            text: isIncoming ? 'Masuk' : 'Keluar'
          })),
          el('td', { 'data-label': 'Tujuan', class: 'mono', text: tujuan }),
          el('td', { 'data-label': 'Pesan', style: 'word-break:break-word;max-width:360px;', text: shortTxt }),
          el('td', { 'data-label': 'Status' }, statusBadge(m.status || (isIncoming ? 'received' : 'sent')))
        ]);
      });
      listWrap.appendChild(el('div', { class: 'table-wrap' }, el('table', { class: 'table' }, [
        el('thead', {}, el('tr', {}, [
          el('th', {}, 'Waktu & Device'), el('th', {}, 'Arah'), el('th', {}, 'Tujuan'), el('th', {}, 'Pesan'), el('th', {}, 'Status')
        ])),
        el('tbody', {}, rows)
      ])));
      if (typeof pagerBar === 'function') {
        listWrap.appendChild(pagerBar({
          total: total, limit: limit, offset: offset,
          onChange: function (p) { offset = p.offset; load(); }
        }));
      }
    }).catch(function (err) {
      clear(listWrap);
      listWrap.appendChild(el('div', { class: 'cell-sub', text: (err && err.message) ? err.message : 'Gagal memuat pesan.' }));
    });
  }

  PageHome.openSuperadminModal('Riwayat Pesan - @' + (u.username || u.id), {
    render: function () {
      return {
        node: wrap,
        mount: function () {
          renderFilters();
          load();
        }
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
  const onEsc = function (e) {
    if (e.key === 'Escape') closeModal();
  };
  const closeModal = function () {
    document.removeEventListener('keydown', onEsc);
    if (typeof cleanup === 'function') {
      try { cleanup(); } catch (_) {}
    }
    const m = $id('saQuickModal');
    if (m) m.remove();
  };
  document.addEventListener('keydown', onEsc);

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
  const onEsc = function (e) {
    if (e.key === 'Escape') close();
  };
  const close = function () {
    document.removeEventListener('keydown', onEsc);
    const m = $id('saUserDetailModal');
    if (m) m.remove();
  };
  document.addEventListener('keydown', onEsc);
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


PageHome.openDeviceMessagesModal = function (dv, initialDir) {
  if (!dv || !dv.id) return;
  let offset = 0;
  const dirFilter = initialDir === 'in' ? 'in' : 'out';
  const limit = 20;
  const listEl = el('div', { style: 'max-height:58vh;overflow-y:auto;display:flex;flex-direction:column;gap:8px;' });
  const pagerEl = el('div', { style: 'margin-top:10px;display:flex;justify-content:space-between;align-items:center;gap:8px;' });

  function load() {
    clear(listEl);
    clear(pagerEl);
    listEl.appendChild(el('div', { class: 'cell-sub', text: 'Memuat pesan...' }));

    Api.get('/devices/' + encodeURIComponent(dv.id) + '/messages?direction=' + encodeURIComponent(dirFilter) + '&limit=' + limit + '&offset=' + offset).then(function (res) {
      clear(listEl);
      clear(pagerEl);
      const items = (res && res.items) ? res.items : [];
      const total = (res && res.total) ? res.total : 0;
      if (!items.length) {
        listEl.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada pesan di device ini.' }));
        return;
      }
      items.forEach(function (m) {
        const peer = m.sender_phone || (m.chat_jid || '').replace(/@.*/, '') || '-';
        const txt = String(m.body || m.message || m.text || m.message_text || '(kosong / media)');
        const dirLabel = dirFilter === 'in' ? 'Masuk' : 'Keluar';
        listEl.appendChild(el('div', {
          style: 'border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:10px 12px;background:var(--bg-card,#fff);'
        }, [
          el('div', { style: 'display:flex;justify-content:space-between;gap:8px;font-size:11px;color:var(--text-muted,#6b7280);margin-bottom:4px;' }, [
            el('span', { class: 'mono', text: dirLabel + ' · ' + peer + ' · ' + (m.source || 'manual') }),
            el('span', { text: (m.created_at || '-') + ' · ' + (m.status || (dirFilter === 'in' ? 'received' : 'sent')) })
          ]),
          el('div', { style: 'font-size:12.5px;white-space:pre-wrap;word-break:break-word;', text: txt })
        ]));
      });
      pagerEl.appendChild(el('span', { class: 'cell-sub', text: (offset + 1) + '-' + Math.min(offset + items.length, total) + ' dari ' + total }));
      if (offset + limit < total || offset > 0) {
        const btns = el('div', { style: 'display:flex;gap:6px;' });
        if (offset > 0) {
          btns.appendChild(el('button', {
            type: 'button', class: 'btn btn-sm', text: 'Sebelumnya',
            onclick: function () { offset = Math.max(0, offset - limit); load(); }
          }));
        }
        if (offset + limit < total) {
          btns.appendChild(el('button', {
            type: 'button', class: 'btn btn-sm', text: 'Berikutnya',
            onclick: function () { offset += limit; load(); }
          }));
        }
        pagerEl.appendChild(btns);
      }
    }).catch(function (err) {
      clear(listEl);
      listEl.appendChild(el('div', { class: 'cell-sub', text: (err && err.message) ? err.message : 'Gagal memuat pesan.' }));
    });
  }

  confirmDialog({
    title: (dirFilter === 'in' ? 'Pesan Masuk: ' : 'Pesan Keluar: ') + (dv.name || dv.device_code || ('#' + dv.id)),
    wide: true,
    body: el('div', {}, [listEl, pagerEl]),
    okText: 'Tutup'
  });
  load();
};

PageHome.openDeviceFullModal = function (dv) {
  if (!dv) return;
  const rows = [
    ['ID Device', '#' + (dv.id || '-')],
    ['Nama Device', dv.name || '-'],
    ['Device Code', dv.device_code || '-'],
    ['Nomor WhatsApp', dv.pretty_phone || dv.phone_number || 'Belum tertaut'],
    ['Status', dv.status || '-'],
    ['Pemilik', '@' + (dv.owner_username || 'sistem') + (dv.owner_name ? ' (' + dv.owner_name + ')' : '')],
    ['Terkirim Hari Ini', fmtNum(dv.sent_today || 0) + ' pesan'],
    ['Terakhir Aktif', dv.last_seen_at ? fmtDateTime(dv.last_seen_at) : '-'],
    ['Catatan Gateway', dv.gateway_status_note || '-']
  ];
  const wrap = el('div', { style: 'display:flex;flex-direction:column;gap:8px;' }, rows.map(function (r) {
    return el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: r[0] }),
      el('span', { class: 'v', text: String(r[1]) })
    ]);
  }));
  PageHome.openSuperadminModal('Detail Full Device - ' + (dv.name || dv.device_code || ('#' + dv.id)), {
    render: function () {
      return { node: wrap, mount: function () {} };
    }
  });
};

const PageSuperadmin = {
  render: async function () {
    const isSuper = !!(typeof WagwStore !== 'undefined' && WagwStore.user && WagwStore.user.role === 'superadmin');
    if (!isSuper) {
      return {
        node: el('div', { class: 'card', style: 'padding:20px;' }, 'Akses ditolak: khusus Superadmin.'),
        mount: function () {}
      };
    }
    return {
      node: el('div', {}, [
        el('div', { id: 'homeSuperadminPane' }, loadingState('Memuat Dashboard Superadmin...'))
      ]),
      mount: function () {
        PageHome.loadSuperadmin(false);
        return startPolling(function () {
          return PageHome.loadSuperadmin(true);
        }, 10000);
      }
    };
  }
};

PageHome.openDevicePromoModal = function (dv) {
  if (!dv || !dv.id) return;
  const tplSelect = el('select', { class: 'form-input', style: 'width:100%;margin-bottom:10px;' }, [
    el('option', { value: 'promo', text: 'Template: Promo Diskon Upgrade PRO' }),
    el('option', { value: 'inactive', text: 'Template: Peringatan 7 Hari Tidak Aktif' }),
    el('option', { value: 'custom', text: 'Custom (Tulis Pesan Sendiri)' })
  ]);
  const couponSelect = el('select', { class: 'form-input', style: 'width:100%;margin-bottom:10px;' }, [
    el('option', { value: '', text: '-- Tanpa Kode Kupon Paywuz --' })
  ]);
  const msgArea = el('textarea', {
    class: 'form-input',
    rows: '6',
    style: 'width:100%;resize:vertical;margin-bottom:10px;',
    placeholder: 'Tulis pesan promo atau peringatan...'
  });
  const discCheck = el('input', { type: 'checkbox', id: 'promoDisconnectCheck' });

  function applyTemplate() {
    const devName = dv.name || dv.device_code || ('#' + dv.id);
    const code = couponSelect.value;
    const voucherLine = code ? ('\n\nGunakan kode voucher Paywuz: *' + code + '* saat checkout untuk mendapatkan potongan spesial!') : '';
    if (tplSelect.value === 'promo') {
      msgArea.value = 'Halo! Kami melihat perangkat WA-Blast Anda (*' + devName + '*) belum mengirim pesan dalam beberapa hari terakhir.\n\nYuk upgrade ke *Paket PRO* sekarang untuk kuota lebih besar dan fitur lengkap!' + voucherLine;
    } else if (tplSelect.value === 'inactive') {
      msgArea.value = 'Halo! Perangkat WA-Blast Anda (*' + devName + '*) terdeteksi terhubung namun tidak ada aktivitas pengiriman selama 7 hari terakhir.\n\nUntuk menjaga stabilitas server, perangkat yang tidak aktif akan diputus sementara. Silakan aktifkan kembali atau upgrade ke *PRO*.' + voucherLine;
    }
  }

  tplSelect.addEventListener('change', applyTemplate);
  couponSelect.addEventListener('change', applyTemplate);
  applyTemplate();

  Api.get('/settings').then(function (res) {
    const raw = res && res.PROMO_COUPONS ? res.PROMO_COUPONS : '[]';
    let list = [];
    try { list = typeof raw === 'string' ? JSON.parse(raw) : (Array.isArray(raw) ? raw : []); } catch (_) {}
    list.forEach(function (c) {
      if (!c || !c.code || c.active === false) return;
      const disc = c.discount_percent ? (c.discount_percent + '%') : ('Rp ' + fmtNum(c.discount_amount || 0));
      couponSelect.appendChild(el('option', { value: String(c.code), text: String(c.code) + ' (Diskon ' + disc + ')' }));
    });
  }).catch(function () {});

  confirmDialog({
    title: 'Kirim Promo / Pesan: ' + (dv.name || dv.device_code || ('#' + dv.id)),
    wide: true,
    body: el('div', {}, [
      el('label', { class: 'form-label', text: 'Pilih Template Pesan' }),
      tplSelect,
      el('label', { class: 'form-label', text: 'Sisipkan Kode Kupon Paywuz (Opsional)' }),
      couponSelect,
      el('label', { class: 'form-label', text: 'Isi Pesan WhatsApp' }),
      msgArea,
      el('label', { style: 'display:flex;align-items:center;gap:8px;font-size:12px;cursor:pointer;' }, [
        discCheck,
        el('span', { text: 'Sekaligus Disconnect device setelah pesan dikirim' })
      ])
    ]),
    okText: 'Kirim Sekarang'
  }).then(function (yes) {
    if (!yes) return;
    const text = String(msgArea.value || '').trim();
    if (!text) {
      Toast.error('Pesan tidak boleh kosong.');
      return;
    }
    Api.post('/devices/' + encodeURIComponent(dv.id) + '/send-promo', {
      message: text,
      disconnect: !!discCheck.checked
    }).then(function (r) {
      Toast.ok((r && r.message) || 'Pesan promo berhasil dikirim.');
      PageHome.loadSuperadmin();
    }).catch(Toast.apiError);
  });
};
