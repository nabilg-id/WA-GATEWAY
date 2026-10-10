/* =============================================================================
   Halaman: Dashboard
   ========================================================================== */

const PageDashboard = {
  title: 'Dashboard',
  sub: 'Ringkasan device, pesan, dan antrean',

  async render() {
    const s = await Api.summary();
    const q = s.queue || {};
    const d = s.devices || {};
    const m = s.messages || {};
    const c = s.contacts || {};

    /* ---- kartu statistik ---- */
    const stats = el('div', { class: 'grid grid-4', style: 'margin-bottom:18px' }, [
      statCard('Devices', d.total, (d.connected || 0) + ' terhubung', 'device',
               d.total > 0 && (d.connected || 0) === 0 ? 'warn' : 'accent'),
      statCard('Pesan Masuk', m.in, (m.today || 0) + ' hari ini', 'history', ''),
      statCard('Pesan Keluar', m.out, (m.failed || 0) + ' gagal', 'send',
               (m.failed || 0) > 0 ? 'danger' : 'info'),
      statCard('Antrean', (q.pending || 0), (q.processing || 0) + ' sedang proses', 'queue',
               (q.pending || 0) > 0 ? 'info' : '')
    ]);

    /* ---- status device ---- */
    const deviceCard = el('div', { class: 'card' }, [
      cardHead('Status Device', 'Status real-time dari Node.js', [
        el('a', { class: 'btn btn-sm', href: '#/devices' }, [icon('device', 14), 'Kelola'])
      ]),
      buildDeviceStatusList(d)
    ]);

    /* ---- kartu info lain ---- */
    // Angka di sini tetap benar: setiap pesan masuk dari nomor baru disimpan
    // otomatis, dan Riwayat memakai nama itu untuk menampilkan percakapan.
    // Yang dihapus hanya halamannya, bukan pengumpulannya - jadi tidak ada
    // tombol "Buka" di sini, tidak ada tujuan untuk menuju.
    const contactsCard = el('div', { class: 'card' }, [
      cardHead('Kontak', 'Nomor yang pernah chat ke device'),
      el('div', { class: 'grid grid-3' }, [
        miniStat('Total kontak', c.total || 0),
        miniStat('Blacklist', c.blacklisted || 0, (c.blacklisted || 0) > 0 ? 'danger' : ''),
        miniStat('Tanpa nomor', c.no_phone || 0, 'JID @lid tidak punya nomor HP')
      ])
    ]);

    const repliesCard = el('div', { class: 'card' }, [
      cardHead('Balasan Otomatis', 'Rule bot keyword per device', [
        el('a', { class: 'btn btn-sm', href: '#/devices' }, [icon('bot', 14), 'Atur Rule'])
      ]),
      el('div', { class: 'grid grid-3' }, [
        miniStat('Total rule', (s.replies || {}).total || 0),
        miniStat('Aktif', (s.replies || {}).active || 0, 'Siap membalas otomatis'),
        miniStat('Nonaktif', ((s.replies || {}).total || 0) - ((s.replies || {}).active || 0))
      ])
    ]);

    /* ----azan ctions ---- */
    const actions = el('div', { class: 'card' }, [
      cardHead('Aksi Cepat', ''),
      el('div', { class: 'chips' }, [
        el('a', { class: 'btn btn-primary', href: '#/kirim' }, [icon('send', 15), 'Kirim Pesan']),
        el('a', { class: 'btn', href: '#/devices' }, [icon('qr', 15), 'Pair Device Baru']),
        el('a', { class: 'btn', href: '#/riwayat' }, [icon('history', 15), 'Lihat Riwayat']),
        el('a', { class: 'btn', href: '#/antrean' }, [icon('queue', 15), 'Cek Antrean']),
        el('a', { class: 'btn', href: '#/pengaturan' }, [icon('key', 15), 'Token Bridge'])
      ])
    ]);

    const node = el('div', {}, [stats, deviceCard, el('div', { class: 'grid grid-2' }, [contactsCard, repliesCard]), actions]);

    return {
      node: node,
      ctx: s,
      mount: function () {
        // Refresh ringkas supaya status device tidak basi
        return startPolling(function () {
          return Api.summary().then(function (fresh) {
            const list = $id('dashDeviceList');
            if (list) {
              clear(list).appendChild(buildDeviceStatusList(fresh.devices || {}));
            }
          });
        }, 10000);
      }
    };
  }
};

/* ------------------------------------------------------------ komponen -- */

function statCard(label, value, note, iconName, tone) {
  return el('div', { class: 'stat ' + (tone || '') }, [
    el('div', { class: 'stat-label' }, [icon(iconName || 'dashboard', 13), label]),
    el('div', { class: 'stat-value', text: fmtNum(value) }),
    note ? el('div', { class: 'stat-note', text: note }) : null
  ]);
}

function miniStat(label, value, note, tone) {
  // undefined / null / string kosong -> "0", sama seperti perilaku lama
  // fmtNum(). Tanpa cabang ini, nilai yang belum termuat akan tampil
  // sebagai teks "undefined" di dashboard.
  let text;
  if (value === undefined || value === null || value === '') {
    text = '0';
  } else if (typeof value === 'number' && isFinite(value)) {
    text = fmtNum(value);
  } else if (typeof value === 'number') {
    text = '0';                     // NaN / Infinity
  } else if (typeof value === 'string' && isFinite(Number(value))) {
    text = fmtNum(value);
  } else if (typeof value === 'string') {
    // String non-numeric ("3 detik - 7 detik") diteruskan apa adanya.
    // Diformat dengan Number() akan jadi NaN. Tapi string berisi
    // "NaN"/"undefined" tetap dihilangkan supaya tidak tampil di UI.
    text = /^\s*(nan|infinity|undefined|null)\s*$/i.test(value) ? '0' : String(value);
  } else {
    text = String(value);
  }

  return el('div', { class: 'stat ' + (tone || '') }, [
    el('div', { class: 'stat-label', text: label }),
    el('div', { class: 'stat-value', style: 'font-size:1.35rem', text: text }),
    note ? el('div', { class: 'stat-note', text: note }) : null
  ]);
}

function cardHead(title, sub, actions) {
  return el('div', { class: 'card-head' }, [
    el('div', {}, [
      el('h3', { text: title }),
      sub ? el('div', { class: 'sub', text: sub }) : null
    ]),
    actions ? el('div', { class: 'spacer' }) : null,
    actions ? el('div', { class: 'chips' }, actions) : null
  ]);
}

function buildDeviceStatusList(d) {
  const byStatus = d.by_status || {};
  const keys = Object.keys(byStatus);

  if (!keys.length) {
    return emptyState(
      'Belum ada device',
      'Tambahkan device lalu scan QR untuk menautkan nomor WhatsApp.',
      'device'
    );
  }

  return el('div', { id: 'dashDeviceList' }, [
    el('div', { class: 'table-wrap' }, [
      el('table', {}, [
        el('thead', {}, [
          el('tr', {}, [
            el('th', { text: 'Status' }),
            el('th', { text: 'Jumlah' })
          ])
        ]),
        el('tbody', {}, keys.map(function (k) {
          return el('tr', {}, [
            el('td', {}, [statusBadge(k)]),
            el('td', { class: 'cell-strong', text: fmtNum(byStatus[k]) })
          ]);
        }))
      ])
    ])
  ]);
}