/* =============================================================================
   Halaman: Kelola User (khusus admin)

   Tambah dan ubah user LANGSUNG dari dashboard - bukan lewat form daftar
   publik. Form daftar publik (index.html) tetap memakai aturan lama: akun
   pertama jadi admin, sisanya operator, role tidak pernah datang dari
   request itu. Di halaman ini role BOLEH dipilih langsung karena pemanggil
   sudah lolos sebagai admin.

   Server menolak menurunkan atau menonaktifkan admin aktif terakhir (lihat
   Auth::updateByAdmin). Role/status untuk akun yang sedang login sendiri
   dikunci di modal supaya operator tidak mencoba mengunci dirinya sendiri
   dan mendapat pesan error yang membingungkan.
   ========================================================================== */

const PageUsers = {
  title: 'Kelola CS',
  sub: 'Tambah dan kelola akun staf Customer Service (CS) untuk tim bisnis Anda.',
  editingId: 0,

  async render() {
    setHeadActions(null);
    wireUserModal();
    const curUser = WagwStore.user;
    const isSuper = !!(curUser && curUser.role === 'superadmin');

    PageUsers.title = isSuper ? 'Kelola User' : 'Kelola CS';
    PageUsers.sub = isSuper
      ? 'Tambah dan kelola akun user serta paket langganan global sistem.'
      : 'Tambah dan kelola akun staf Customer Service (CS) untuk tim bisnis Anda.';

    // Update judul header jika sedang aktif di halaman ini
    const pt = $id('pageTitle');
    const ps = $id('pageSub');
    if (pt) pt.textContent = PageUsers.title;
    if (ps) ps.textContent = PageUsers.sub;

    // Khusus admin/pemilik bisnis: wajib buat device dulu sebelum bisa menambah staf
    const hasAnyDevice = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
    if (!isSuper && !hasAnyDevice) {
      return {
        node: el('div', {}, [
          emptyState(
            'Belum Ada Device',
            'Silakan tambah dan hubungkan device WhatsApp terlebih dahulu di menu Devices sebelum menambah akun staf karyawan.',
            'device',
            {
              label: 'Ke Menu Devices',
              onclick: function () { window.location.hash = '/devices'; }
            },
            true
          )
        ]),
        mount: function () { return function () {}; }
      };
    }

    let list = await Api.accounts();
    if (!isSuper && Array.isArray(list)) {
      list = list.filter(function (u) { return !curUser || u.id !== curUser.id; });
    }
    PageUsers.semua = list;

    let freeLimit = 10;
    if (isSuper) {
      try {
        const fl = await Api.get('/settings/free-limit');
        if (fl && typeof fl.limit === 'number') freeLimit = fl.limit;
      } catch (_) {}
    }

    return {
      node: el('div', {}, [
        isSuper ? el('div', { id: 'userStats', style: 'margin-bottom:14px;' }, userStatsCards(list)) : null,
        isSuper ? el('div', { class: 'card', style: 'margin-bottom:14px;' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'Limit Pesan Paket Free (Global)' }),
            el('div', { class: 'card-tools' }, [
              el('input', {
                type: 'number',
                id: 'freeMsgLimitInput',
                min: '1',
                max: '100000',
                value: String(freeLimit),
                style: 'width:95px;',
                'aria-label': 'Limit total pesan paket Free'
              }),
              el('button', {
                class: 'btn btn-sm btn-primary',
                type: 'button',
                onclick: function () {
                  const v = parseInt($id('freeMsgLimitInput').value, 10) || 10;
                  Api.post('/settings/free-limit', { limit: v }).then(function (r) {
                    Toast.ok((r && r.message) || 'Limit pesan Free diperbarui.');
                  }).catch(Toast.apiError);
                }
              }, 'Simpan Limit')
            ])
          ])
        ]) : null,
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: isSuper ? 'Daftar User' : 'Daftar Staf Karyawan' }),
            el('div', { class: 'card-tools' }, [
              el('input', {
                type: 'search',
                id: 'userSearchInput',
                placeholder: isSuper ? 'Cari username / nama...' : 'Cari staf...',
                value: PageUsers.filterQuery || '',
                style: 'width:185px;',
                oninput: function (e) { PageUsers.filterQuery = e.target.value; renderInto($id('userList'), userTable(PageUsers.semua || [])); }
              }),
              isSuper ? el('select', {
                'aria-label': 'Filter paket user',
                value: PageUsers.filterTier || '',
                onchange: function (e) { PageUsers.filterTier = e.target.value; renderInto($id('userList'), userTable(PageUsers.semua || [])); }
              }, [
                el('option', { value: '', text: 'Semua Paket' }),
                el('option', { value: 'free', text: 'Free / Demo' }),
                el('option', { value: 'pro', text: 'Pro (Bulanan/Tahunan)' }),
                el('option', { value: 'lifetime', text: 'Lifetime' })
              ]) : null,
              isSuper ? el('select', {
                'aria-label': 'Filter status user',
                onchange: function (e) { PageUsers.filterStatus = e.target.value; renderInto($id('userList'), userTable(PageUsers.semua || [])); }
              }, [
                el('option', { value: '', text: 'Semua Status' }),
                el('option', { value: 'active', text: 'Aktif' }),
                el('option', { value: 'disabled', text: 'Diblokir' })
              ]) : null,
              isSuper ? el('select', {
                'aria-label': 'Filter platform user',
                onchange: function (e) { PageUsers.filterPlatform = e.target.value; renderInto($id('userList'), userTable(PageUsers.semua || [])); }
              }, [
                el('option', { value: '', text: 'Semua Platform' }),
                el('option', { value: 'website', text: 'Website' }),
                el('option', { value: 'android', text: 'Android' }),
                el('option', { value: 'chrome', text: 'Chrome Ext' })
              ]) : null,
              el('button', { class: 'btn btn-sm', type: 'button', onclick: PageUsers.load }, [icon('refresh', 14), 'Refresh']),
              el('button', {
                class: 'btn btn-primary btn-sm', type: 'button', onclick: function () { openUserModal(); }
              }, [icon('plus', 14), isSuper ? 'Tambah User' : 'Tambah Staf'])
            ])
          ]),
          el('div', { id: 'userList' }, userTable(list))
        ])
      ]),
      mount: function () {
        if (!isSuper) return function () {};
        const timer = setInterval(function () {
          if (!$id('userList')) return;
          if (document.querySelector('.modal-overlay.open')) return;
          PageUsers.load();
        }, 15000);
        return function () { clearInterval(timer); };
      }
    };
  },

  load: function () {
    const box = $id('userList');
    if (!box) return;
    const curUser = WagwStore.user;
    const isSuper = !!(curUser && curUser.role === 'superadmin');
    Api.accounts().then(function (list) {
      PageUsers.semua = list;
      let items = list;
      if (!isSuper && Array.isArray(items)) {
        items = items.filter(function (u) { return !curUser || u.id !== curUser.id; });
      }
      if (isSuper && $id('userStats')) {
        renderInto($id('userStats'), userStatsCards(items));
      }
      renderInto(box, userTable(items));
    }).catch(function (err) {
      renderInto(box, errorState(err, PageUsers.load));
    });
  }
};

function userTierBadge(tier) {
  let cls = 'badge-muted';
  let lbl = 'Free';
  if (tier === 'pro') {
    cls = 'badge-ok';
    lbl = 'Pro';
  } else if (tier === 'lifetime') {
    cls = 'badge-info';
    lbl = 'Paket Lifetime';
  }
  return el('span', { class: 'badge ' + cls, text: lbl });
}

function userRoleBadge(role) {
  let cls = 'badge-muted';
  let lbl = 'Member / Staf';
  if (role === 'superadmin') {
    cls = 'badge-ok';
    lbl = 'Super Admin';
  } else if (role === 'admin') {
    cls = 'badge-info';
    lbl = 'Admin (Owner Bisnis)';
  }
  return el('span', { class: 'badge ' + cls, text: lbl });
}

function userStatusBadge(status) {
  return el('span', { class: 'badge ' + (status === 'active' ? 'badge-ok' : 'badge-muted'), text: status === 'active' ? 'Aktif' : 'Nonaktif' });
}

function userTable(list) {
  let items = Array.isArray(list) ? list.slice() : [];
  if (PageUsers.filterQuery) {
    const fq = String(PageUsers.filterQuery).trim().toLowerCase();
    if (fq) {
      items = items.filter(function (u) {
        return String(u.username || '').toLowerCase().indexOf(fq) !== -1
          || String(u.full_name || '').toLowerCase().indexOf(fq) !== -1
          || String(u.phone || '').toLowerCase().indexOf(fq) !== -1;
      });
    }
  }
  if (PageUsers.filterTier) {
    items = items.filter(function (u) {
      const t = String(u.subscription_tier || 'free').toLowerCase();
      if (PageUsers.filterTier === 'free') return t !== 'monthly' && t !== 'yearly' && t !== 'lifetime';
      if (PageUsers.filterTier === 'pro') return t === 'monthly' || t === 'yearly';
      if (PageUsers.filterTier === 'lifetime') return t === 'lifetime';
      return true;
    });
  }
  if (PageUsers.filterStatus) {
    items = items.filter(function (u) { return u.status === PageUsers.filterStatus; });
  }
  if (PageUsers.filterPlatform) {
    items = items.filter(function (u) {
      const p = (u.registered_from || u.last_platform || '').toLowerCase();
      if (PageUsers.filterPlatform === 'android') return p.indexOf('android') !== -1;
      if (PageUsers.filterPlatform === 'chrome') return p.indexOf('chrome') !== -1;
      return p !== '' && p.indexOf('android') === -1 && p.indexOf('chrome') === -1;
    });
  }
  items.sort(function (a, b) {
    const ta = a.created_at ? new Date(String(a.created_at).replace(/-/g, '/')).getTime() : 0;
    const tb = b.created_at ? new Date(String(b.created_at).replace(/-/g, '/')).getTime() : 0;
    if (tb !== ta) return tb - ta;
    return (Number(b.id) || 0) - (Number(a.id) || 0);
  });
  if (!items.length) {
    return emptyState(
      'Belum ada staf',
      'Tambah dan kelola akun staf. Admin membuat operator untuk tim usahanya.',
      'contact',
      { label: 'Tambah Staf', onclick: function () { openUserModal(); } }
    );
  }
  return el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
    el('thead', {}, el('tr', {}, [
      el('th', { text: 'User' }),
      el('th', { class: 'hanya-superadmin', text: 'Role' }),
      el('th', { class: 'hanya-superadmin', text: 'Paket' }),
      el('th', { class: 'hanya-superadmin', text: 'Expired' }),
      el('th', { class: 'hanya-superadmin', text: 'Kuota' }),
      el('th', { text: 'Status' }),
      el('th', { text: 'Dibuat' }),
      el('th', { class: 'actions', text: 'Aksi' })
    ])),
    el('tbody', {}, items.map(function (u) {
      const diriSendiri = !!(WagwStore.user && WagwStore.user.id === u.id);
      let expiredText = '-';
      if (u.role === 'superadmin' || u.subscription_tier === 'lifetime') {
        expiredText = 'Selamanya';
      } else if (u.subscription_until) {
        expiredText = fmtDateTime(u.subscription_until);
      }
      return el('tr', {}, [
        el('td', { 'data-label': 'User' }, [
          el('div', {}, [
            el('span', { class: 'mono', text: u.username }),
            diriSendiri ? el('span', { class: 'cell-sub', text: ' (kamu)' }) : null
          ]),
          u.full_name ? el('div', { class: 'cell-sub', text: u.full_name }) : null
        ]),
        el('td', { class: 'hanya-superadmin', 'data-label': 'Role' }, userRoleBadge(u.role)),
        el('td', { class: 'hanya-superadmin', 'data-label': 'Paket' }, userTierBadge(u.subscription_tier)),
        el('td', { class: 'hanya-superadmin', 'data-label': 'Expired' }, [
          el('span', {
            style: (u.subscription_until && new Date(u.subscription_until.replace(/-/g, '/')).getTime() < Date.now()) ? 'color:#ef4444;font-weight:600;' : '',
            text: expiredText
          })
        ]),
        el('td', { class: 'hanya-superadmin', 'data-label': 'Kuota', text: u.role === 'superadmin' ? 'Unlimited' : (u.role === 'admin' ? ((u.subscription_max_devices || 1) + ' WA / ' + (u.subscription_max_users || 1) + ' Staf') : '-') }),
        el('td', { 'data-label': 'Status' }, userStatusBadge(u.status)),
        el('td', { 'data-label': 'Dibuat' }, [
          el('div', { text: u.created_at ? fmtDateTime(u.created_at) : '-' }),
          u.registered_from
            ? el('div', { class: 'cell-sub', style: 'font-size:11px;color:var(--text-3);', text: 'Daftar: ' + u.registered_from })
            : null,
          u.last_active_at
            ? el('div', { class: 'cell-sub', style: 'font-size:11px;color:var(--accent);', text: 'Aktif: ' + (u.last_platform || 'Website') })
            : null
        ]),
        el('td', { class: 'actions', 'data-label': 'Aksi' }, [
          el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { openUserModal(u); } }, 'Edit'),
          (WagwStore.user && WagwStore.user.role === 'superadmin')
            ? el('button', {
                class: 'btn btn-sm',
                type: 'button',
                style: 'margin-left: 6px;',
                onclick: function () { showUserActivity(u); }
              }, 'Histori')
            : null,
          (!diriSendiri && u.role !== 'superadmin' && WagwStore.user && WagwStore.user.role === 'superadmin')
            ? el('button', {
                class: u.status === 'disabled' ? 'btn btn-sm btn-primary' : 'btn btn-sm',
                type: 'button',
                style: 'margin-left: 6px;',
                onclick: function () { toggleBlockUser(u); }
              }, u.status === 'disabled' ? 'Buka' : 'Blokir')
            : null,
          !diriSendiri ? el('button', {
            class: 'btn btn-sm btn-danger',
            type: 'button',
            style: 'margin-left: 6px;',
            onclick: function () { deleteUserDirect(u); }
          }, (WagwStore.user && WagwStore.user.role === 'superadmin') ? 'Hapus' : 'Hapus CS') : null
        ].filter(Boolean))
      ]);
    }))
  ]));
}

/** Hapus user atau staf CS langsung dari tabel dengan konfirmasi. */
function deleteUserDirect(u) {
  if (!u || !u.id) return;
  const isSuper = !!(WagwStore.user && WagwStore.user.role === 'superadmin');
  const msg = isSuper
    ? ('Hapus permanen user ' + u.username + ' beserta SELURUH datanya (riwayat pesan, device, kontak, label, kampanye blast, template, auto-reply, jadwal)? Tindakan ini tidak bisa dibatalkan.')
    : ('Hapus staf CS ' + (u.full_name || u.username) + '? Tindakan ini tidak bisa dibatalkan.');
  if (!confirm(msg)) return;
  Api.deleteAccount(u.id).then(function () {
    Toast.ok((isSuper ? 'User beserta seluruh datanya' : 'Staf CS') + ' berhasil dihapus.');
    PageUsers.load();
  }).catch(Toast.apiError);
}

/** Wiring modal sekali: tombol simpan + kunci role/status untuk diri sendiri. */
function wireUserModal() {
  const save = $id('uSave');
  if (save) save.onclick = saveUserAccount;
  const hapus = $id('uDelete');
  if (hapus) hapus.onclick = deleteUserAccount;
  const pindah = $id('uPindah');
  if (pindah) pindah.onclick = pindahDataUser;
}

/** Pindahkan semua data admin ini ke admin tujuan (superadmin). Server menolak kalau ada kontak bentrok. */
function pindahDataUser() {
  const dari = PageUsers.editingId;
  const ke = $id('uPindahKe').value;
  if (!dari || !ke) return;
  const tujuan = $id('uPindahKe').options[$id('uPindahKe').selectedIndex].textContent;
  if (!confirm('Pindahkan SEMUA data (device, operator, jadwal, blast, template, kontak) ke ' + tujuan + '? Tindakan ini dicatat di audit.')) return;
  const btn = $id('uPindah');
  btn.disabled = true;
  Api.pindahPemilik(dari, ke).then(function (r) {
    const d = (r && (r.dipindah || (r.data && r.data.dipindah))) || {};
    const total = Object.keys(d).reduce(function (s, k) { return s + (Number(d[k]) || 0); }, 0);
    Toast.ok('Data dipindah: ' + total + ' baris.');
    PageUsers.load();
  }).catch(Toast.apiError).then(function () {
    btn.disabled = false;
  });
}

function userStatsCards(list) {
  const items = Array.isArray(list) ? list : [];
  let web = 0, android = 0, ext = 0;
  items.forEach(function (u) {
    const p = (u.registered_from || u.last_platform || '').toLowerCase();
    if (p.indexOf('android') !== -1) android++;
    else if (p.indexOf('chrome') !== -1) ext++;
    else if (p) web++;
  });
  return el('div', { class: 'grid grid-4' }, [
    statCard('Total User', items.length, 'semua akun terdaftar', 'users', 'accent'),
    statCard('Website', web, 'daftar/aktif via web', 'globe', ''),
    statCard('Android', android, 'daftar/aktif via HP', 'device', 'accent'),
    statCard('Chrome Ext', ext, 'daftar/aktif via ekstensi', 'layers', '')
  ]);
}

function toggleBlockUser(u) {
  const isBlocked = u.status === 'disabled';
  confirmDialog({
    title: (isBlocked ? 'Buka blokir ' : 'Blokir ') + (u.username || u.full_name) + '?',
    body: isBlocked
      ? 'User akan diaktifkan kembali dan bisa login.'
      : 'User akan disuspend dan token API-nya dicabut.',
    okText: isBlocked ? 'Buka Blokir' : 'Blokir'
  }).then(function (yes) {
    if (!yes) return;
    Api.post('/accounts/' + encodeURIComponent(u.id) + '/' + (isBlocked ? 'unblock' : 'block'), {})
      .then(function (r) {
        Toast.ok((r && r.message) || 'Status user diperbarui.');
        PageUsers.load();
      })
      .catch(Toast.apiError);
  });
}

function showUserActivity(u) {
  const listEl = el('div', { style: 'display:flex;flex-direction:column;gap:8px;max-height:60vh;overflow-y:auto;' }, [
    el('div', { class: 'cell-sub', text: 'Memuat riwayat aktivitas...' })
  ]);
  confirmDialog({
    title: 'Histori Aktivitas: ' + (u.username || u.full_name),
    wide: true,
    body: listEl,
    okText: 'Tutup'
  });
  Api.get('/accounts/' + encodeURIComponent(u.id) + '/activity')
    .then(function (res) {
      listEl.innerHTML = '';
      const items = (res && res.items) ? res.items : [];
      if (!items.length) {
        listEl.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada riwayat aktivitas.' }));
        return;
      }
      items.forEach(function (a) {
        const ua = a.user_agent || '';
        const plat = ua.indexOf('Dart/') !== -1 ? 'Android' : (ua.indexOf('chrome-extension') !== -1 ? 'Chrome Ext' : 'Website');
        listEl.appendChild(el('div', {
          style: 'padding:8px 10px;border:1px solid var(--border);border-radius:8px;background:var(--bg-2);font-size:12.5px;'
        }, [
          el('div', { style: 'display:flex;justify-content:space-between;gap:8px;font-weight:600;' }, [
            el('span', { text: a.action || '-' }),
            el('span', { class: 'cell-sub', text: a.created_at || '' })
          ]),
          el('div', { class: 'cell-sub', style: 'margin-top:2px;', text: plat + (a.ip_address ? ' · ' + a.ip_address : '') })
        ]));
      });
    })
    .catch(Toast.apiError);
}

/** Hapus user / staf CS dari dalam modal. */
function deleteUserAccount() {
  const id = PageUsers.editingId;
  if (!id) return;
  const isSuper = !!(WagwStore.user && WagwStore.user.role === 'superadmin');
  const msg = isSuper
    ? 'Hapus permanen user ini beserta SELURUH datanya (riwayat pesan, device, kontak, label, kampanye blast, template, auto-reply, jadwal)? Tindakan ini tidak bisa dibatalkan.'
    : 'Hapus staf CS ini? Tindakan ini tidak bisa dibatalkan.';
  if (!confirm(msg)) return;
  const btn = $id('uDelete');
  btn.disabled = true;
  Api.deleteAccount(id).then(function () {
    Toast.ok((isSuper ? 'User beserta seluruh datanya' : 'Staf CS') + ' berhasil dihapus.');
    PageUsers.editingId = 0;
    Modal.close('modalUserAccount');
    PageUsers.load();
  }).catch(Toast.apiError).then(function () {
    btn.disabled = false;
  });
}

function userStatsCards(list) {
  const items = Array.isArray(list) ? list : [];
  let web = 0, android = 0, ext = 0;
  items.forEach(function (u) {
    const p = (u.registered_from || u.last_platform || '').toLowerCase();
    if (p.indexOf('android') !== -1) android++;
    else if (p.indexOf('chrome') !== -1) ext++;
    else if (p) web++;
  });
  return el('div', { class: 'grid grid-4' }, [
    statCard('Total User', items.length, 'semua akun terdaftar', 'users', 'accent'),
    statCard('Website', web, 'daftar/aktif via web', 'globe', ''),
    statCard('Android', android, 'daftar/aktif via HP', 'device', 'accent'),
    statCard('Chrome Ext', ext, 'daftar/aktif via ekstensi', 'layers', '')
  ]);
}

function toggleBlockUser(u) {
  const isBlocked = u.status === 'disabled';
  confirmDialog({
    title: (isBlocked ? 'Buka blokir ' : 'Blokir ') + (u.username || u.full_name) + '?',
    body: isBlocked
      ? 'User akan diaktifkan kembali dan bisa login.'
      : 'User akan disuspend dan token API-nya dicabut.',
    okText: isBlocked ? 'Buka Blokir' : 'Blokir'
  }).then(function (yes) {
    if (!yes) return;
    Api.post('/accounts/' + encodeURIComponent(u.id) + '/' + (isBlocked ? 'unblock' : 'block'), {})
      .then(function (r) {
        Toast.ok((r && r.message) || 'Status user diperbarui.');
        PageUsers.load();
      })
      .catch(Toast.apiError);
  });
}

function showUserActivity(u) {
  const listEl = el('div', { style: 'display:flex;flex-direction:column;gap:8px;max-height:60vh;overflow-y:auto;' }, [
    el('div', { class: 'cell-sub', text: 'Memuat riwayat aktivitas...' })
  ]);
  confirmDialog({
    title: 'Histori Aktivitas: ' + (u.username || u.full_name),
    wide: true,
    body: listEl,
    okText: 'Tutup'
  });
  Api.get('/accounts/' + encodeURIComponent(u.id) + '/activity')
    .then(function (res) {
      listEl.innerHTML = '';
      const items = (res && res.items) ? res.items : [];
      if (!items.length) {
        listEl.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada riwayat aktivitas.' }));
        return;
      }
      items.forEach(function (a) {
        const ua = a.user_agent || '';
        const plat = ua.indexOf('Dart/') !== -1 ? 'Android' : (ua.indexOf('chrome-extension') !== -1 ? 'Chrome Ext' : 'Website');
        listEl.appendChild(el('div', {
          style: 'padding:8px 10px;border:1px solid var(--border);border-radius:8px;background:var(--bg-2);font-size:12.5px;'
        }, [
          el('div', { style: 'display:flex;justify-content:space-between;gap:8px;font-weight:600;' }, [
            el('span', { text: a.action || '-' }),
            el('span', { class: 'cell-sub', text: a.created_at || '' })
          ]),
          el('div', { class: 'cell-sub', style: 'margin-top:2px;', text: plat + (a.ip_address ? ' · ' + a.ip_address : '') })
        ]));
      });
    })
    .catch(Toast.apiError);
}

/**
 * Buka modal Tambah/Edit User. Tanpa argumen = mode Tambah.
 *
 * Username dikunci saat edit (identitas login, tidak boleh diubah di sini).
 * Role dan status dikunci kalau yang diedit adalah akun yang sedang login -
 * mencegah operator mengunci dirinya sendiri dari modal, bukan hanya dari
 * pesan error server.
 */
function openUserModal(u) {
  const isSuper = !!(WagwStore.user && WagwStore.user.role === 'superadmin');
  const hasAnyDevice = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
  if (!u && !isSuper && !hasAnyDevice) {
    Toast.warn('Silakan buat device terlebih dahulu di menu Devices sebelum menambah user staf.');
    window.location.hash = '/devices';
    return;
  }

  PageUsers.editingId = u ? u.id : 0;
  const diriSendiri = !!(u && WagwStore.user && WagwStore.user.id === u.id);

  $id('uUsername').value = u ? u.username : '';
  $id('uUsername').disabled = !!u;
  $id('uFullName').value = (u && u.full_name) || '';
  // Admin hanya boleh memberi role operator (karyawan); pilihan lain dikunci.
  // Superadmin tetap bisa memilih semua. Server juga menolak perubahan ini.
  const bisaSemuaRole = !!(WagwStore.user && WagwStore.user.role === 'superadmin');
  Array.from($id('uRole').options).forEach(function (o) {
    o.disabled = !bisaSemuaRole && o.value !== 'operator';
  });
  $id('uRole').value = u ? u.role : 'operator';
  $id('uRole').disabled = diriSendiri;
  $id('uStatus').value = u ? u.status : 'active';
  $id('uStatus').disabled = diriSendiri;
  $id('uStatusRow').hidden = !u;
  // Paket langganan hanya bisa diatur Super Admin. Admin melihatnya, tidak mengubahnya.
  const bisaPaket = !!(WagwStore.user && WagwStore.user.role === 'superadmin');
  const selTier = $id('uSubTier');
  const inpUntil = $id('uSubUntil');
  const inpMaxDev = $id('uSubMaxDev');
  const inpMaxUsers = $id('uSubMaxUsers');

  selTier.value = (u && u.subscription_tier) || 'pro';
  selTier.disabled = diriSendiri || !bisaPaket;

  // Helper untuk format Date lokal ke input datetime-local (YYYY-MM-DDTHH:MM)
  const pad = function (n) { return String(n).padStart(2, '0'); };
  const toLocalIso = function (dt) {
    return dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate()) + 'T' + pad(dt.getHours()) + ':' + pad(dt.getMinutes());
  };

  // Format tanggal ke input datetime-local
  let untilVal = '';
  if (u && u.subscription_until) {
    const dt = new Date(u.subscription_until.replace(/-/g, '/'));
    if (!isNaN(dt.getTime())) {
      untilVal = toLocalIso(dt);
    }
  }
  if (inpUntil) {
    inpUntil.value = untilVal;
  }

  // Tombol shortcut preset +1 Bulan dan +1 Tahun
  const btn1M = $id('btnPlus1Month');
  const btn1Y = $id('btnPlus1Year');
  if (btn1M) {
    btn1M.onclick = function () {
      const d = new Date();
      d.setMonth(d.getMonth() + 1);
      if (inpUntil) inpUntil.value = toLocalIso(d);
    };
  }
  if (btn1Y) {
    btn1Y.onclick = function () {
      const d = new Date();
      d.setFullYear(d.getFullYear() + 1);
      if (inpUntil) inpUntil.value = toLocalIso(d);
    };
  }

  inpMaxDev.value = (u && u.subscription_max_devices) || 5;
  inpMaxDev.disabled = diriSendiri || !bisaPaket;
  inpMaxUsers.value = (u && u.subscription_max_users) || 10;
  inpMaxUsers.disabled = diriSendiri || !bisaPaket;

  function syncTierFields() {
    const tierVal = selTier.value;
    if (tierVal === 'lifetime') {
      if (inpUntil) {
        inpUntil.value = '';
        inpUntil.disabled = true;
      }
      if (btn1M) btn1M.disabled = true;
      if (btn1Y) btn1Y.disabled = true;
      if (parseInt(inpMaxDev.value, 10) <= 1) inpMaxDev.value = 5;
      if (parseInt(inpMaxUsers.value, 10) <= 1) inpMaxUsers.value = 10;
    } else if (tierVal === 'demo') {
      // Paket Free (Selamanya)
      if (inpUntil) {
        inpUntil.value = '';
        inpUntil.disabled = true;
      }
      if (btn1M) btn1M.disabled = true;
      if (btn1Y) btn1Y.disabled = true;
      inpMaxDev.value = 1;
      inpMaxUsers.value = 1;
    } else if (tierVal === 'pro') {
      if (inpUntil) {
        inpUntil.disabled = diriSendiri || !bisaPaket;
        // Jika sebelumnya kosong atau sudah lewat (expired), auto-isi 1 bulan realtime dari sekarang
        if (!inpUntil.value || (new Date(inpUntil.value).getTime() < Date.now())) {
          const auto1Bulan = new Date();
          auto1Bulan.setMonth(auto1Bulan.getMonth() + 1);
          inpUntil.value = toLocalIso(auto1Bulan);
        }
      }
      if (btn1M) btn1M.disabled = diriSendiri || !bisaPaket;
      if (btn1Y) btn1Y.disabled = diriSendiri || !bisaPaket;
      if (parseInt(inpMaxDev.value, 10) <= 1) inpMaxDev.value = 5;
      if (parseInt(inpMaxUsers.value, 10) <= 1) inpMaxUsers.value = 10;
    }
  }
  selTier.onchange = syncTierFields;
  syncTierFields();
  $id('uPassword').value = '';
  $id('uPassword').placeholder = u ? 'Kosongkan = tidak diubah' : 'Minimal 8 karakter';
  $id('uModalTitle').textContent = u ? (bisaSemuaRole ? 'Edit User' : 'Edit Staf') : (bisaSemuaRole ? 'Tambah User' : 'Tambah Staf');
  $id('uSelfNote').hidden = !diriSendiri;
  // Tombol hapus untuk akun lain yang sedang diedit (bukan tambah, bukan diri sendiri).
  const btnDelete = $id('uDelete');
  if (btnDelete) {
    btnDelete.style.display = (u && !diriSendiri) ? '' : 'none';
    btnDelete.textContent = isSuper ? 'Hapus User' : 'Hapus CS';
  }
  // Pindah data: hanya untuk admin lain yang diedit. Tujuannya admin aktif lainnya.
  const pilihPindah = $id('uPindahKe');
  const adaPindah = u && u.role === 'admin' && !diriSendiri && bisaPaket;
  pilihPindah.innerHTML = '';
  if (adaPindah) {
    (PageUsers.semua || []).filter(function (x) {
      return x.role === 'admin' && x.status === 'active' && x.id !== u.id;
    }).forEach(function (x) {
      const opt = document.createElement('option');
      opt.value = String(x.id);
      opt.textContent = (x.full_name || x.username) + ' (' + x.username + ')';
      pilihPindah.appendChild(opt);
    });
  }
  const adaTujuan = adaPindah && pilihPindah.options.length > 0;
  pilihPindah.style.display = adaTujuan ? '' : 'none';
  $id('uPindah').style.display = adaTujuan ? '' : 'none';

  Modal.open('modalUserAccount');
}

function saveUserAccount() {
  const editing = PageUsers.editingId;
  const btn = $id('uSave');
  const fullName = val('uFullName').trim();
  const role = val('uRole');
  const status = val('uStatus');
  const password = val('uPassword');

  let req;
  if (editing) {
    const body = { full_name: fullName };
    if (!$id('uRole').disabled) body.role = role;
    if (!$id('uStatus').disabled) body.status = status;
    if (password) body.new_password = password;
    if (!$id('uSubTier').disabled) {
      body.subscription_tier = val('uSubTier');
      if (body.subscription_tier === 'lifetime') {
        body.subscription_until = null;
      } else {
        const untilInp = val('uSubUntil');
        if (untilInp) {
          body.subscription_until = untilInp.replace('T', ' ') + ':00';
        } else {
          body.subscription_until = null;
        }
      }
      body.subscription_max_devices = parseInt(val('uSubMaxDev'), 10) || 5;
      body.subscription_max_users = parseInt(val('uSubMaxUsers'), 10) || 10;
    }
    req = Api.updateAccount(editing, body);
  } else {
    const username = val('uUsername').trim();
    if (!username) { Toast.warn('Isi username dulu.'); $id('uUsername').focus(); return; }
    if (!password) { Toast.warn('Isi password dulu.'); $id('uPassword').focus(); return; }
    const paketBaru = {};
    // Admin yang didelegasikan superadmin dibuat sekaligus dengan paketnya.
    if (role === 'admin' && !$id('uSubTier').disabled) {
      paketBaru.subscription_tier = val('uSubTier');
      if (paketBaru.subscription_tier === 'lifetime') {
        paketBaru.subscription_until = null;
      } else {
        const untilInp = val('uSubUntil');
        if (untilInp) {
          paketBaru.subscription_until = untilInp.replace('T', ' ') + ':00';
        }
      }
      paketBaru.subscription_max_devices = parseInt(val('uSubMaxDev'), 10) || 5;
      paketBaru.subscription_max_users = parseInt(val('uSubMaxUsers'), 10) || 10;
    }
    req = Api.createAccount(Object.assign({ username: username, password: password, full_name: fullName, role: role }, paketBaru));
  }

  btn.disabled = true;
  req.then(function () {
    Toast.ok(editing ? 'User diperbarui.' : 'User dibuat.');
    // Jika akun yang diedit adalah diri sendiri, perbarui info header & banner
    if (editing && WagwStore.user && WagwStore.user.id === editing) {
      Api.me().then(function (me) {
        if (window.renderUser) window.renderUser(me);
      }).catch(function () {});
    }
    PageUsers.editingId = 0;
    Modal.close('modalUserAccount');
    PageUsers.load();
  }).catch(Toast.apiError).then(function () {
    btn.disabled = false;
  });
}

function userStatsCards(list) {
  const items = Array.isArray(list) ? list : [];
  let web = 0, android = 0, ext = 0;
  items.forEach(function (u) {
    const p = (u.registered_from || u.last_platform || '').toLowerCase();
    if (p.indexOf('android') !== -1) android++;
    else if (p.indexOf('chrome') !== -1) ext++;
    else if (p) web++;
  });
  return el('div', { class: 'grid grid-4' }, [
    statCard('Total User', items.length, 'semua akun terdaftar', 'users', 'accent'),
    statCard('Website', web, 'daftar/aktif via web', 'globe', ''),
    statCard('Android', android, 'daftar/aktif via HP', 'device', 'accent'),
    statCard('Chrome Ext', ext, 'daftar/aktif via ekstensi', 'layers', '')
  ]);
}

function toggleBlockUser(u) {
  const isBlocked = u.status === 'disabled';
  confirmDialog({
    title: (isBlocked ? 'Buka blokir ' : 'Blokir ') + (u.username || u.full_name) + '?',
    body: isBlocked
      ? 'User akan diaktifkan kembali dan bisa login.'
      : 'User akan disuspend dan token API-nya dicabut.',
    okText: isBlocked ? 'Buka Blokir' : 'Blokir'
  }).then(function (yes) {
    if (!yes) return;
    Api.post('/accounts/' + encodeURIComponent(u.id) + '/' + (isBlocked ? 'unblock' : 'block'), {})
      .then(function (r) {
        Toast.ok((r && r.message) || 'Status user diperbarui.');
        PageUsers.load();
      })
      .catch(Toast.apiError);
  });
}

function showUserActivity(u) {
  const listEl = el('div', { style: 'display:flex;flex-direction:column;gap:8px;max-height:60vh;overflow-y:auto;' }, [
    el('div', { class: 'cell-sub', text: 'Memuat riwayat aktivitas...' })
  ]);
  confirmDialog({
    title: 'Histori Aktivitas: ' + (u.username || u.full_name),
    wide: true,
    body: listEl,
    okText: 'Tutup'
  });
  Api.get('/accounts/' + encodeURIComponent(u.id) + '/activity')
    .then(function (res) {
      listEl.innerHTML = '';
      const items = (res && res.items) ? res.items : [];
      if (!items.length) {
        listEl.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada riwayat aktivitas.' }));
        return;
      }
      items.forEach(function (a) {
        const ua = a.user_agent || '';
        const plat = ua.indexOf('Dart/') !== -1 ? 'Android' : (ua.indexOf('chrome-extension') !== -1 ? 'Chrome Ext' : 'Website');
        listEl.appendChild(el('div', {
          style: 'padding:8px 10px;border:1px solid var(--border);border-radius:8px;background:var(--bg-2);font-size:12.5px;'
        }, [
          el('div', { style: 'display:flex;justify-content:space-between;gap:8px;font-weight:600;' }, [
            el('span', { text: a.action || '-' }),
            el('span', { class: 'cell-sub', text: a.created_at || '' })
          ]),
          el('div', { class: 'cell-sub', style: 'margin-top:2px;', text: plat + (a.ip_address ? ' · ' + a.ip_address : '') })
        ]));
      });
    })
    .catch(Toast.apiError);
}
