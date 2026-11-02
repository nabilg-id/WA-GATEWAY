/* =============================================================================
   Halaman: Devices
   ========================================================================== */

/** Daftar device + pencarian + rentang tanggal dibuat dari form. */
function devicesQuery() {
  const q = { limit: PageDevices.paging.limit, offset: PageDevices.paging.offset };
  const s = $id('devSearch');
  const text = s ? String(s.value || '').trim() : '';
  if (text) q.search = text;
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

    const node = el('div', {}, [
      el('div', { id: 'deviceStats' }, deviceStatsGrid(allRows)),
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Riwayat Device' }),
          el('div', { class: 'card-tools' }, [
            searchToggle({
              id: 'devSearch', placeholder: 'Cari nama, device code, atau nomor...', label: 'Cari device',
              onSearch: function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }
            }),
            filterDatePicker('devFrom', 'Dari', 'Dibuat dari tanggal', function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }),
            filterDatePicker('devTo', 'Sampai', 'Dibuat sampai tanggal', function () { PageDevices.paging.offset = 0; PageDevices.refresh(); }),
            el('button', {
              class: 'btn btn-primary btn-sm', type: 'button', onclick: openAddDevice
            }, [icon('plus', 14), 'Buat Device']),
            el('button', {
              class: 'btn btn-sm', type: 'button',
              onclick: function () { PageDevices.refresh(); }
            }, [icon('refresh', 14), 'Refresh'])
          ])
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

        function paint(page, allItems) {
          const t = $id('deviceTable');
          const s = $id('deviceStats');
          const u = $id('deviceUpdated');
          const pg = $id('devicePager');
          if (t) {
            clear(t);
            t.appendChild(deviceTableOrEmpty(page.items));
          }
          if (s) {
            clear(s);
            s.appendChild(deviceStatsGrid(allItems));
          }
          if (pg) renderInto(pg, devicePager(page.total || 0));
          if (u) u.textContent = 'Diperbarui ' + clockNow();
        }

        function schedule(ms) {
          if (!stopped) timer = setTimeout(tick, ms);
        }

        function tick() {
          if (stopped) return;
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

        tick();
        return function () {
          stopped = true;
          clearTimeout(timer);
        };
      }
    };
  },

  refresh: function () { Router.resolve(); }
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
  return { online: online, offline: list.length - online, total: list.length };
}

function deviceStatsGrid(rows) {
  const c = deviceCounts(rows);
  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Online Devices', c.online, 'siap kirim pesan', 'device', 'accent'),
    statCard('Offline Devices', c.offline, 'perlu scan QR / restart', 'device',
             c.offline > 0 ? 'warn' : ''),
    statCard('Total Devices', c.total, '', 'device', '')
  ]);
}

function deviceTableOrEmpty(rows) {
  return rows.length
    ? deviceTable(rows)
    : emptyState('Belum ada device',
        'Klik "Buat Device" untuk membuat device pertama, lalu scan QR-nya.',
        'device');
}

/* --------------------------------------------------------------- table -- */

function deviceTable(rows) {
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
  return el('tr', {}, [
    // ID tetap terlihat: ini devices.id (angka, bisa diubah lewat "Ubah ID"),
    // bukan device_code (nama folder session) - keduanya sering tertukar.
    el('td', { 'data-label': 'Device' }, [
      el('button', { class: 'link-btn cell-strong', type: 'button', title: 'Lihat detail',
        text: d.name || d.device_code, onclick: function () { showDeviceDetail(d); } }),
      el('div', { class: 'cell-sub mono', text: '#' + d.id + ' · ' + d.device_code })
    ]),
    el('td', { class: 'nowrap', 'data-label': 'Nomor' }, d.pretty_phone
      ? el('span', { class: 'mono', text: d.pretty_phone })
      : el('span', { class: 'badge badge-muted', text: 'belum diisi' })),
    el('td', { 'data-label': 'Status' }, [
      statusBadge(d.status),
      el('div', { class: 'cell-sub',
        text: d.last_seen_at ? 'aktif ' + fmtAgo(d.last_seen_at) : 'belum pernah aktif' }),
      // Dipotong di tabel; klik untuk membaca utuh di detail.
      d.gateway_status_note
        ? el('button', { class: 'link-btn cell-sub', type: 'button', title: 'Lihat catatan lengkap',
            text: truncate(d.gateway_status_note, 40), onclick: function () { showDeviceDetail(d); } })
        : null
    ]),
    el('td', { class: 'nowrap', 'data-label': 'Aktivitas' },
      el('div', { class: 'cell-sub',
        text: fmtNum(d.active_replies || 0) + ' rule · ' + fmtNum(d.message_count || 0) + ' pesan' })),
    el('td', { class: 'actions', 'data-label': 'Aksi' },
      el('div', { class: 'device-actions' }, [
        // Belum terhubung = langkah berikutnya pasti scan QR, jadi tombolnya
        // ditonjolkan; kalau sudah terhubung QR hanya tombol biasa.
        deviceActionBtn('QR', 'qr', d, showQr, d.status !== 'connected'),
        deviceActionBtn('Detail', 'search', d, showDeviceDetail),
        deviceActionBtn('Edit', 'edit', d, openEditDevice),
        deviceActionBtn('Ubah ID', 'hash', d, changeDeviceId),
        deviceActionBtn('Restart', 'refresh', d, restartDevice),
        deviceActionBtn('Hapus', 'trash', d, deleteDevice)
      ]))
  ]);
}

function deviceActionBtn(label, iconName, d, handler, primary) {
  const btn = el('button', {
    class: 'btn btn-sm' + (iconName === 'trash' ? ' btn-danger' : '') + (primary ? ' btn-primary' : ''),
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
  code.value = '';
  name.value = '';
  $id('mAdPhone').value = '';
  // Dikosongkan: device baru boleh membiarkan AUTO_INCREMENT yang memberi
  // nomor. Diisi hanya saat ingin menyalin id dari program lama.
  $id('mAdId').value = '';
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

  /* ---- tambah device ---- */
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
        Modal.close('modalAddDevice');
        Toast.ok('Device "' + d.name + '" dibuat. Menunggu Node.js memproses.');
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

    // Pemilik menentukan kunci Gemini yang dipakai bot device ini, jadi
    // selalu dikirim - termasuk saat dikosongkan. Kalau hanya dikirim saat
    // berubah, operator tidak pernah bisa sengaja mematikan AI dengan
    // melepas pemilik.
    patch.created_by = $id('mEdOwner').value || null;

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
  loadQr(d.id);
  Modal.open('modalQr');

  // Buat link QR tanpa session supaya bisa dibuka di HP / window lain.
  Api.deviceQrLink(d.id).then(function (r) {
    const box = $id('qrShareBox');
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
    Toast.apiError(err);
  });
}

function loadQr(deviceId) {
  const box = $id('qrBody');
  renderInto(box, loadingState('Mengambil QR dari Node.js...'));

  const tick = function () {
    Api.deviceQr(deviceId).then(function (r) {
      if (!r || !r.qr) {
        renderInto(box, el('div', { class: 'qr-center' }, [
          el('div', { class: 'alert alert-warn' }, [
            el('strong', { text: 'QR belum tersedia. ' }),
            'Node.js akan mengirim QR saat device sedang diinisialisasi. ' +
            'Kalau menunggu lama, cek apakah Node.js di VPS sedang jalan.'
          ]),
          el('div', { class: 'cell-sub', style: 'margin-top:10px', text: 'Status: ' + (r && r.status ? r.status : '-') })
        ]));
        return;
      }

      renderInto(box, el('div', { class: 'qr-center' }, [
        el('div', { class: 'qr-box' }, [
          el('img', { src: r.qr, alt: 'QR Code WhatsApp' })
        ]),
        el('div', { style: 'margin-top:14px' }, [
          el('strong', { text: 'WhatsApp → Settings → Linked Devices' }),
          el('div', { class: 'cell-sub', style: 'margin-top:4px', text: 'Pilih "Link a Device" lalu scan QR ini.' })
        ]),
        el('div', { class: 'cell-sub', style: 'margin-top:8px',
          text: 'Status: ' + (r.status || '-') + (r.qr_updated_at ? ' · QR dibuat ' + fmtAgo(r.qr_updated_at) : '') })
      ]));
    }).catch(function (err) {
      renderInto(box, errorState(err, function () { loadQr(deviceId); }));
    });
  };

  tick();
  // QR WA expire cepat (~20 detik), jadi poll While modal terbuka
  return startPolling(function () {
    const m = $id('modalQr');
    if (!m.classList.contains('open')) throw new Error('closed');
    return Api.deviceQr(deviceId);
  }, 5000);
}

function restartDevice(d) {
  confirmDialog({
    title: 'Restart device "' + d.name + '"?',
    body: 'Node.js akan menutup sesi dan membuka ulang koneksi WhatsApp. Device mungkin perlu scan QR lagi.',
    okText: 'Restart'
  }).then(function (yes) {
    if (!yes) return;
    Api.restartDevice(d.id).then(function (r) {
      Toast.ok(r.message || 'Perintah restart diantrikan.');
    }).catch(Toast.apiError);
  });
}

function deleteDevice(d) {
  confirmDialog({
    title: 'Hapus device "' + d.name + '"?',
    body: el('div', {}, [
      el('p', { text: 'Node akan logout dari WhatsApp dan menghapus folder session di VPS.' }),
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
