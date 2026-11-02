/* =============================================================================
   Halaman: Home (ringkasan tiap menu)

   Satu kartu per menu: angka utama, badge Normal / Perlu dicek, dan tombol Buka
   yang menaut ke halaman menu itu. Data dari /home/overview, dimuat ulang
   otomatis setiap 10 detik.
   ========================================================================== */

const PageHome = {
  title: 'Home',
  sub: 'Ringkasan tiap menu. Diperbarui otomatis.',

  render: function () {
    setHeadActions(null);

    return {
      node: el('div', { id: 'homeGrid' }, loadingState('Memuat ringkasan...')),
      mount: function () {
        PageHome.load();
        return startPolling(PageHome.load, 10000);
      }
    };
  },

  load: function () {
    return Api.homeOverview().then(function (r) {
      const box = $id('homeGrid');
      if (box) renderInto(box, homeGrid(r || {}));
    }).catch(function (err) {
      const box = $id('homeGrid');
      if (box) renderInto(box, errorState(err, PageHome.load));
    });
  }
};

/** Susunan kartu dari data ringkasan. Bagian yang belum termuat tampil 0. */
function homeGrid(d) {
  const sec = function (k) { return d[k] || {}; };
  const n = function (v) { return fmtNum(v || 0); };
  const dev = sec('devices');
  const sen = sec('sender');
  const bl = sec('blast');
  const jd = sec('jadwal');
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
      ['Berjalan', n(bl.running)], ['Pesan terjadwal', n(bl.pending)], ['Terkirim', n(bl.sent)], ['Gagal', n(bl.failed)]
    ] },
    { title: 'Jadwal', route: '#/jadwal', attention: !!jd.attention, rows: [
      ['Menunggu', n(jd.pending)], ['Berikutnya', jd.next_at ? fmtDateTime(jd.next_at) : '-']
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
