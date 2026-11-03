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

  render: function () {
    setHeadActions(null);

    return {
      node: el('div', {}, [
        el('div', { id: 'homeGrid' }, loadingState('Memuat ringkasan...')),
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
    return Promise.all([ringkasan, PageHome.loadChart()]);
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

  return el('div', { class: 'grid grid-2' }, cards.map(homeCard));
}

function homeCard(c) {
  return el('div', { class: 'card' }, [
    el('div', { class: 'card-head' }, [
      el('h3', { text: c.title }),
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
        el('div', { class: 'cell-sub', text: 'Chat pribadi per device (grup diabaikan), diperbarui otomatis' })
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

/** Satu grafik per device. Tiap device hanya memuat chat masuk dan keluar miliknya. */
function chartBody(d) {
  const daftar = Array.isArray(d.devices) ? d.devices : [];
  if (!daftar.length) {
    return emptyState('Belum ada device', 'Tambahkan device di menu Devices untuk melihat grafik.', 'bot');
  }
  return el('div', {}, [
    el('div', { class: 'grid home-chart-devices' }, daftar.map(deviceChartCard)),
    el('div', { class: 'home-chart-legend' }, [
      el('span', { class: 'home-chart-key' }, [el('i', { class: 'home-chart-dot home-chart-dot-in' }), 'Masuk']),
      el('span', { class: 'home-chart-key' }, [el('i', { class: 'home-chart-dot home-chart-dot-out' }), 'Keluar'])
    ])
  ]);
}

/** Kartu grafik untuk satu device: nama, kode, total, lalu batang masuk/keluar. */
function deviceChartCard(dev) {
  const list = Array.isArray(dev && dev.buckets) ? dev.buckets : [];
  let masuk = 0;
  let keluar = 0;
  list.forEach(function (b) {
    masuk += Number(b && b.in) || 0;
    keluar += Number(b && b.out) || 0;
  });
  const nama = (dev && (dev.name || dev.code)) || ('Device ' + ((dev && dev.id) || '-'));
  return el('div', { class: 'home-chart-device' }, [
    el('div', { class: 'home-chart-device-head' }, [
      el('div', {}, [
        el('div', { class: 'home-chart-device-name', text: String(nama) }),
        el('div', { class: 'cell-sub mono', text: String((dev && dev.code) || '') })
      ]),
      el('div', { class: 'chips' }, [
        el('span', { class: 'badge badge-ok', text: 'Masuk ' + fmtNum(masuk) }),
        el('span', { class: 'badge badge-info', text: 'Keluar ' + fmtNum(keluar) })
      ])
    ]),
    (masuk || keluar)
      ? el('div', { class: 'home-chart-scroll' }, chartSvg(list))
      : el('div', { class: 'cell-sub', text: 'Belum ada chat pada rentang ini.' })
  ]);
}

/** Skala sumbu: jumlah masuk + keluar terbesar, minimal 1 supaya tidak 0 atau NaN. */
function chartMax(buckets) {
  const list = Array.isArray(buckets) ? buckets : [];
  let m = 1;
  list.forEach(function (b) {
    const s = (Number(b && b.in) || 0) + (Number(b && b.out) || 0);
    if (s > m) m = s;
  });
  return m;
}

function svgNode(name, attrs) {
  const node = document.createElementNS('http://www.w3.org/2000/svg', name);
  Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
  return node;
}

/**
 * Batang bertumpuk (masuk di bawah, keluar di atas). viewBox membuat grafik
 * mengecil proporsional; min-width di CSS menjaga teks sumbu tetap terbaca,
 * dan pada layar sempit area ini digulir ke samping.
 */
function chartSvg(list) {
  const W = 720; const H = 240; const PL = 40; const PR = 8; const PT = 10; const PB = 26;
  const plotH = H - PT - PB;
  const plotW = W - PL - PR;
  const maks = chartMax(list);
  const n = Math.max(list.length, 1);
  const slot = plotW / n;
  const barW = Math.max(3, slot * 0.62);
  const langkah = Math.max(1, Math.ceil(n / 8));

  const svg = svgNode('svg', { viewBox: '0 0 ' + W + ' ' + H, class: 'home-chart-svg',
    role: 'img', 'aria-label': 'Grafik volume chat', preserveAspectRatio: 'xMidYMid meet' });

  for (let g = 0; g <= 4; g++) {
    const y = PT + plotH - (plotH * g / 4);
    svg.appendChild(svgNode('line', { x1: PL, x2: W - PR, y1: y, y2: y, class: 'home-chart-grid' }));
    const angka = svgNode('text', { x: PL - 6, y: y + 4, 'text-anchor': 'end', class: 'home-chart-axis' });
    angka.textContent = String(Math.round(maks * g / 4));
    svg.appendChild(angka);
  }

  list.forEach(function (b, i) {
    const inV = Number(b && b.in) || 0;
    const outV = Number(b && b.out) || 0;
    const x = PL + i * slot + (slot - barW) / 2;
    const hIn = plotH * inV / maks;
    const hOut = plotH * outV / maks;
    const grup = svgNode('g', {});
    const judul = svgNode('title', {});
    judul.textContent = String((b && b.label) || '') + ': masuk ' + fmtNum(inV) + ', keluar ' + fmtNum(outV);
    grup.appendChild(judul);
    if (hIn > 0) grup.appendChild(svgNode('rect', { x: x, y: PT + plotH - hIn, width: barW, height: hIn, rx: 2, class: 'home-chart-bar-in' }));
    if (hOut > 0) grup.appendChild(svgNode('rect', { x: x, y: PT + plotH - hIn - hOut, width: barW, height: hOut, rx: 2, class: 'home-chart-bar-out' }));
    svg.appendChild(grup);
    if (i % langkah === 0) {
      const label = svgNode('text', { x: x + barW / 2, y: H - 8, 'text-anchor': 'middle', class: 'home-chart-axis' });
      label.textContent = String((b && b.label) || '');
      svg.appendChild(label);
    }
  });
  return svg;
}
