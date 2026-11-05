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
  title: 'Kelola User',
  sub: 'Tambah dan ubah user dashboard. Hanya admin yang bisa membuka halaman ini.',
  editingId: 0,

  async render() {
    setHeadActions(null);
    wireUserModal();
    const list = await Api.accounts();

    return {
      node: el('div', {}, [
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'Daftar User' }),
            el('div', { class: 'card-tools' }, [
              el('button', { class: 'btn btn-sm', type: 'button', onclick: PageUsers.load }, [icon('refresh', 14), 'Refresh']),
              el('button', {
                class: 'btn btn-primary btn-sm', type: 'button', onclick: function () { openUserModal(); }
              }, [icon('plus', 14), 'Tambah User'])
            ])
          ]),
          el('div', { id: 'userList' }, userTable(list))
        ])
      ]),
      mount: function () { return function () {}; }
    };
  },

  load: function () {
    const box = $id('userList');
    if (!box) return;
    Api.accounts().then(function (list) {
      renderInto(box, userTable(list));
    }).catch(function (err) {
      renderInto(box, errorState(err, PageUsers.load));
    });
  }
};

function userRoleBadge(role) {
  let cls = 'badge-muted';
  let lbl = 'Operator';
  if (role === 'superadmin') {
    cls = 'badge-ok';
    lbl = 'Super Admin';
  } else if (role === 'admin') {
    cls = 'badge-info';
    lbl = 'Admin';
  }
  return el('span', { class: 'badge ' + cls, text: lbl });
}

function userStatusBadge(status) {
  return el('span', { class: 'badge ' + (status === 'active' ? 'badge-ok' : 'badge-muted'), text: status === 'active' ? 'Aktif' : 'Nonaktif' });
}

function userTable(list) {
  const items = Array.isArray(list) ? list : [];
  if (!items.length) {
    return emptyState('Belum ada user', 'Klik "Tambah User" untuk membuat yang pertama.', 'contact');
  }
  return el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
    el('thead', {}, el('tr', {}, [
      el('th', { text: 'Username' }),
      el('th', { text: 'Nama' }),
      el('th', { text: 'Role' }),
      el('th', { text: 'Status' }),
      el('th', { text: 'Dibuat' }),
      el('th', { class: 'actions', text: 'Aksi' })
    ])),
    el('tbody', {}, items.map(function (u) {
      const diriSendiri = !!(WagwStore.user && WagwStore.user.id === u.id);
      return el('tr', {}, [
        el('td', { 'data-label': 'Username' }, [
          el('span', { class: 'mono', text: u.username }),
          diriSendiri ? el('span', { class: 'cell-sub', text: ' (kamu)' }) : null
        ]),
        el('td', { 'data-label': 'Nama', text: u.full_name || '-' }),
        el('td', { 'data-label': 'Role' }, userRoleBadge(u.role)),
        el('td', { 'data-label': 'Status' }, userStatusBadge(u.status)),
        el('td', { 'data-label': 'Dibuat', text: u.created_at ? fmtDateTime(u.created_at) : '-' }),
        el('td', { class: 'actions', 'data-label': 'Aksi' }, [
          el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { openUserModal(u); } }, 'Edit')
        ])
      ]);
    }))
  ]));
}

/** Wiring modal sekali: tombol simpan + kunci role/status untuk diri sendiri. */
function wireUserModal() {
  const save = $id('uSave');
  if (save) save.onclick = saveUserAccount;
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
  PageUsers.editingId = u ? u.id : 0;
  const diriSendiri = !!(u && WagwStore.user && WagwStore.user.id === u.id);

  $id('uUsername').value = u ? u.username : '';
  $id('uUsername').disabled = !!u;
  $id('uFullName').value = (u && u.full_name) || '';
  $id('uRole').value = u ? u.role : 'operator';
  $id('uRole').disabled = diriSendiri;
  $id('uStatus').value = u ? u.status : 'active';
  $id('uStatus').disabled = diriSendiri;
  $id('uStatusRow').hidden = !u;
  $id('uPassword').value = '';
  $id('uPassword').placeholder = u ? 'Kosongkan = tidak diubah' : 'Minimal 8 karakter';
  $id('uModalTitle').textContent = u ? 'Edit User' : 'Tambah User';
  $id('uSelfNote').hidden = !diriSendiri;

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
    req = Api.updateAccount(editing, body);
  } else {
    const username = val('uUsername').trim();
    if (!username) { Toast.warn('Isi username dulu.'); $id('uUsername').focus(); return; }
    if (!password) { Toast.warn('Isi password dulu.'); $id('uPassword').focus(); return; }
    req = Api.createAccount({ username: username, password: password, full_name: fullName, role: role });
  }

  btn.disabled = true;
  req.then(function () {
    Toast.ok(editing ? 'User diperbarui.' : 'User dibuat.');
    PageUsers.editingId = 0;
    Modal.close('modalUserAccount');
    PageUsers.load();
  }).catch(Toast.apiError).then(function () {
    btn.disabled = false;
  });
}
