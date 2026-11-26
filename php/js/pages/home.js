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
        el('div', { id: 'homeGrid' }, loadingState('Memuat ringkasan...')),
        el('div', { id: 'homeBlastPerf', style: 'margin-top:16px;' }),
        chartShell()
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
