/* =============================================================================
   Halaman: Dashboard

   Susunan mengikuti acuan: blok "Ringkasan" dengan tiga kartu angka, lalu
   daftar "Riwayat Pesan Terbaru".

   Dua blok lama (Kontak, Balasan Otomatis, Aksi Cepat) dihapus supaya sesuai
   acuan. Datanya masih bisa dilihat di halaman masing-masing.
   ========================================================================== */

const PageDashboard = {
  title: 'Dashboard',
  sub: 'Ringkasan device dan pesan',

  async render() {
    const s = await Api.summary();
    const q = s.queue || {};
    const d = s.devices || {};
    const m = s.messages || {};

    // 12 pesan terbaru untuk daftar. API messages() sudah dipaginasi, jadi
    // batasnya ditaruh di query, bukan dipotong di browser.
    const recent = await Api.messages({ limit: 12 }).catch(function () {
      return { items: [] };
    });

    /* ---- Ringkasan ---- */
    const ringkasan = el('div', {}, [
      sectionTitle('Ringkasan'),
      el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
        ringkasanStat('Total Perangkat', d.total, 'device'),
        ringkasanStat('Perangkat Terhubung', d.connected, 'link'),
        ringkasanStat('Total Pesan Terkirim', m.out, 'send')
      ])
    ]);

    /* ---- Riwayat Pesan Terbaru ---- */
    const recentCard = el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        icon('history', 15),
        el('h3', { text: 'Riwayat Pesan Terbaru', style: 'margin-left:8px' }),
        el('div', { class: 'spacer' }),
        el('a', { class: 'btn btn-sm', href: '#/riwayat' }, ['Lihat Semua'])
      ]),
      el('div', { class: 'recent-list' }, [
        (recent.items || []).length
          ? (recent.items || []).map(recentRow)
          : emptyState(
              'Belum ada pesan',
              'Pesan masuk dan keluar akan muncul di sini.',
              'history'
            )
      ])
    ]);

    /* ---- antrean + device, tetap berguna tapi ringkas ---- */
    const ringkasBawah = el('div', { class: 'grid grid-2', style: 'margin-top:18px' }, [
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          icon('device', 15),
          el('h3', { text: 'Status Device', style: 'margin-left:8px' }),
          el('div', { class: 'spacer' }),
          el('a', { class: 'btn btn-sm', href: '#/devices' }, ['Kelola'])
        ]),
        buildDeviceStatusList(d)
      ]),
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          icon('queue', 15),
          el('h3', { text: 'Antrean', style: 'margin-left:8px' }),
          el('div', { class: 'spacer' }),
          el('a', { class: 'btn btn-sm', href: '#/antrean' }, ['Buka'])
        ]),
        el('div', { class: 'grid grid-2' }, [
          miniStat('Menunggu', q.pending || 0),
          miniStat('Gagal', q.failed || 0, '', (q.failed || 0) > 0 ? 'danger' : '')
        ])
      ])
    ]);

    return {
      node: el('div', {}, [ringkasan, recentCard, ringkasBawah]),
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

/** Judul blok, gaya seperti acuan. */
function sectionTitle(text) {
  return el('h2', { class: 'section-title', text: text });
}

/**
 * Kartu angka: ikon dalam lingkaran + label + nilai.
 *
 * Nilai non-numeric TIDAK dipaksa jadi angka. Kalau dipaksa, rentang
 * seperti "3 detik - 7 detik" jadi NaN dan kartu menampilkan "NaN".
 */
function ringkasanStat(label, value, iconName) {
  let text;
  if (value === undefined || value === null || value === '') {
    text = '0';
  } else if (typeof value === 'number' && isFinite(value)) {
    text = fmtNum(value);
  } else if (typeof value === 'string' && isFinite(Number(value))) {
    text = fmtNum(value);
  } else {
    text = String(value);
  }

  return el('div', { class: 'stat' }, [
    el('div', { class: 'stat-row' }, [
      el('div', { class: 'stat-icon' }, [icon(iconName || 'dashboard', 18)]),
      el('div', { class: 'stat-body' }, [
        el('div', { class: 'stat-label', text: label }),
        el('div', { class: 'stat-value', text: text })
      ])
    ])
  ]);
}

/**
 * Satu baris di Riwayat Pesan Terbaru.
 *
 * Avatar = huruf pertama, supaya nomor panjang tidak membuat baris lebar.
 * JID ditampilkan apa adanya karena itu yang dipakai operator untuk
 * mengenali percakapan, bukan nama kontak yang belum tentu ada.
 */
function recentRow(msg) {
  const who = msg.sender_name || msg.sender_phone || msg.sender_jid || msg.chat_jid || '?';
  const text = msg.text || '';

  return el('div', { class: 'recent-row' }, [
    el('div', { class: 'recent-avatar' }, [
      el('span', { text: initials(who) })
    ]),
    el('div', { class: 'recent-main' }, [
      el('div', { class: 'recent-jid', text: who }),
      el('div', { class: 'recent-text', text: text })
    ]),
    el('div', { class: 'recent-time', text: fmtShort(msg.created_at) })
  ]);
}

/**
 * Kartu angka gaya lama (label kecil + catatan bawah).
 *
 * Dipakai halaman lain - kontak.js masih memakainya - jadi TIDAK boleh
 * dihapus hanya karena dashboard tidak memakainya lagi. Menghapusnya akan
 * membuat halaman Kontak error saat dibuka.
 */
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