/* =============================================================================
   Halaman: WA Contact Saver
   ========================================================================== */

const PageKontak = {
  title: 'WA Contact Saver',
  sub: 'Kontak otomatis dari siapa pun yang chat ke device',

  filters: { search: '', blacklisted: '', no_phone: '', limit: 50, offset: 0 },
  total: 0,

  async render() {
    const stats = await Api.summary();
    const c = stats.contacts || {};

    setHeadActions(null);

    const node = el('div', {}, [
      el('div', { class: 'grid grid-4', style: 'margin-bottom:18px' }, [
        statCard('Total Kontak', c.total || 0, 'auto-captured', 'contact', 'accent'),
        statCard('Blacklist', c.blacklisted || 0, 'tidak masuk broadcast', 'contact',
                 (c.blacklisted || 0) > 0 ? 'danger' : ''),
        statCard('Tanpa Nomor', c.no_phone || 0, 'JID @lid tidak punya nomor HP', 'contact', 'warn'),
        statCard('Total Pesan', (stats.messages || {}).total || 0, '', 'history')
      ]),

      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Daftar Kontak' }),
            el('div', { class: 'sub', text: 'Nama diambil dari WA. Kalau kosong, nomor 0xx dipakai sebagai pengganti.' })
          ]),
          el('div', { class: 'spacer' }),
          el('button', {
            class: 'btn btn-sm', type: 'button',
            onclick: function () { PageKontak.load(); }
          }, [icon('refresh', 14), 'Refresh'])
        ]),
        buildFilterBar(),
        el('div', { id: 'kontakTable' }, loadingState('Memuat kontak...'))
      ])
    ]);

    // PENTING: jangan panggil load() di sini. Router belum memasukkan
    // node ke DOM, jadi $id('kontakTable') masih null dan request-nya
    // akan dilewati. Initial load dilakukan di mount().

    return {
      node: node,
      mount: function () {
        PageKontak.load();

        // Refresh ringan supaya kontak baru dari chat masuk muncul
        return startPolling(function () {
          if (document.hidden) throw new Error('skip');
          return PageKontak.load(true);
        }, 15000);
      }
    };
  },

  load: function (silent) {
    const f = PageKontak.filters;
    const box = $id('kontakTable');
    if (!box) return Promise.resolve();
    if (!silent) renderInto(box, loadingState('Memuat kontak...'));

    return Api.contacts(f).then(function (r) {
      const items = (r && r.items) || [];
      PageKontak.total = (r && r.total) || 0;

      if (!items.length) {
        renderInto(box, emptyState(
          f.search ? 'Kontak tidak ditemukan' : 'Belum ada kontak',
          f.search ? 'Coba kata kunci lain.'
                   : 'Kontak akan tersimpan otomatis saat ada pesan masuk dari nomor yang belum dikenal.',
          'contact'
        ));
        return;
      }

      renderInto(box, el('div', {}, [contactTable(items), contactPagination(r)]));
    }).catch(function (err) {
      if (!silent) {
        renderInto(box, errorState(err, function () { PageKontak.load(); }));
      }
    });
  }
};

/* ------------------------------------------------------------- filter --- */

function buildFilterBar() {
  const f = PageKontak.filters;

  const search = el('input', {
    type: 'search', id: 'kSearch', value: f.search,
    placeholder: 'Cari nama atau nomor...'
  });

  search.addEventListener('input', debounce(function () {
    f.search = search.value.trim();
    f.offset = 0;
    PageKontak.load();
  }, 420));

  const bl = el('select', {
    onchange: function () { f.blacklisted = this.value; f.offset = 0; PageKontak.load(); }
  }, [
    el('option', { value: '', text: 'Semua kontak' }),
    el('option', { value: '0', text: 'Yang boleh dikirim' }),
    el('option', { value: '1', text: 'Blacklist saja' })
  ]);
  bl.value = f.blacklisted;

  const np = el('select', {
    onchange: function () { f.no_phone = this.value; f.offset = 0; PageKontak.load(); }
  }, [
    el('option', { value: '', text: 'Semua' }),
    el('option', { value: '1', text: 'Yang tanpa nomor saja' })
  ]);
  np.value = f.no_phone;

  return el('div', { class: 'toolbar' }, [
    el('div', { class: 'grow' }, [el('label', { text: 'Cari' }), search]),
    el('div', { style: 'min-width:170px' }, [el('label', { text: 'Status' }), bl]),
    el('div', { style: 'min-width:180px' }, [el('label', { text: 'Nomor' }), np]),
    el('button', {
      class: 'btn', type: 'button',
      onclick: function () {
        PageKontak.filters = { search: '', blacklisted: '', no_phone: '', limit: 50, offset: 0 };
        Router.resolve();
      }
    }, [icon('refresh', 13), 'Reset'])
  ]);
}

/* --------------------------------------------------------------- table -- */

function contactTable(items) {
  return el('div', { class: 'table-wrap' }, [
    el('table', {}, [
      el('thead', {}, [
        el('tr', {}, [
          el('th', { text: 'Nama' }),
          el('th', { text: 'Nomor / JID' }),
          el('th', { class: 'nowrap', text: 'Pesan' }),
          el('th', { class: 'nowrap', text: 'Terakhir Chat' }),
          el('th', { class: 'nowrap', text: 'Status' }),
          el('th', { class: 'actions', text: 'Aksi' })
        ])
      ]),
      el('tbody', {}, items.map(function (c) {
        return el('tr', {}, [
          el('td', {}, [
            el('div', { class: 'cell-strong', text: c.display_name || '(tanpa nama)' }),
            c.name_is_fallback
              ? el('div', { class: 'cell-sub', text: 'Nama diambil dari nomor (WA tidak kirim nama)' })
              : (c.is_group ? el('div', { class: 'cell-sub', text: 'Grup' }) : null)
          ]),
          el('td', {}, [
            c.pretty_phone
              ? el('div', { class: 'mono', text: c.pretty_phone })
              : el('div', { class: 'cell-sub mono', text: truncate(c.jid, 26) }),
            c.is_lid
              ? el('div', {}, [el('span', {
                  class: 'badge badge-muted',
                  title: 'Identitas LID: WhatsApp memakai kode internal, bukan nomor HP',
                  text: 'LID' })])
              : null
          ]),
          el('td', { class: 'nowrap', text: fmtNum(c.message_count || 0) }),
          el('td', { class: 'nowrap' }, [
            el('div', { class: 'cell-sub', text: c.last_message_at ? fmtAgo(c.last_message_at) : '-' })
          ]),
          el('td', { class: 'nowrap' }, [
            c.is_blacklisted
              ? el('span', { class: 'badge badge-danger', text: 'blacklist' })
              : el('span', { class: 'badge badge-ok', text: 'aktif' })
          ]),
          el('td', { class: 'actions' }, [
            el('button', {
              class: 'btn btn-sm', type: 'button', title: 'Ubah nama manual',
              onclick: function () { editContact(c); }
            }, [icon('edit', 13), 'Edit']),
            el('button', {
              class: 'btn btn-sm' + (c.is_blacklisted ? '' : ' btn-danger'), type: 'button',
              title: c.is_blacklisted ? 'Hapus dari blacklist' : 'Masukkan blacklist',
              onclick: function () { toggleBlacklist(c); }
            }, [c.is_blacklisted ? 'Aktifkan' : 'Blacklist'])
          ])
        ]);
      }))
    ])
  ]);
}

function contactPagination(r) {
  const f = PageKontak.filters;
  const pages = Math.max(1, Math.ceil((r.total || 0) / f.limit));
  const page = Math.floor(f.offset / f.limit) + 1;

  return el('div', { class: 'pagination' }, [
    el('button', {
      class: 'btn btn-sm', type: 'button', disabled: f.offset === 0,
      onclick: function () {
        f.offset = Math.max(0, f.offset - f.limit);
        PageKontak.load();
      }
    }, [svgArrow('left', 13), 'Sebelumnya']),
    el('span', { text: 'Halaman ' + page + ' dari ' + pages + ' · total ' + fmtNum(r.total || 0) }),
    el('button', {
      class: 'btn btn-sm', type: 'button', disabled: f.offset + f.limit >= (r.total || 0),
      onclick: function () {
        f.offset = f.offset + f.limit;
        PageKontak.load();
      }
    }, [svgArrow('right', 13), 'Berikutnya'])
  ]);
}

/* ---------------------------------------------------------------- aksi --- */

function editContact(c) {
  const nameInput = el('input', {
    type: 'text', value: c.display_name || '', maxlength: 191
  });
  const phoneInput = el('input', {
    type: 'text', value: c.phone_number || '', placeholder: '0812-3456-7890'
  });

  const body = el('div', {}, [
    el('div', { class: 'alert alert-info' },
      ['JID: ', el('span', { class: 'mono', text: c.jid })]),
    el('div', { class: 'form-row' }, [el('label', { text: 'Nama' }), nameInput]),
    el('div', { class: 'form-row' }, [
      el('label', { text: 'Nomor HP' }), phoneInput,
      el('div', { class: 'help', text: 'Untuk kontak LID, isi manual kalau kamu tahu nomor aslinya.' })
    ])
  ]);

  const okBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Simpan' });

  buildModal({
    id: 'editContactModal',
    narrow: true,
    title: 'Edit Kontak',
    body: body,
    footer: [okBtn],
    onClose: function () { $id('editContactModal') &&
      $id('editContactModal').parentNode.removeChild($id('editContactModal')); }
  });

  okBtn.addEventListener('click', function () {
    okBtn.disabled = true;
    Api.updateContact(c.id, {
      display_name: nameInput.value.trim(),
      phone_number: phoneInput.value.trim()
    }).then(function () {
      Toast.ok('Kontak diperbarui.');
      Modal.close('editContactModal');
      PageKontak.load();
    }).catch(function (err) {
      okBtn.disabled = false;
      Toast.apiError(err);
    });
  });

  Modal.open('editContactModal');
}

function toggleBlacklist(c) {
  const next = Number(c.is_blacklisted) ? 0 : 1;

  confirmDialog({
    title: next ? 'Masukkan ke blacklist?' : 'Hapus dari blacklist?',
    body: next
      ? 'Nomor ini tidak bisa dikirimi pesan dari WA Sender sampai dikeluarkan dari blacklist.'
      : 'Nomor ini akan bisa dikirimi pesan lagi dari WA Sender.',
    okText: next ? 'Blacklist' : 'Aktifkan',
    danger: !!next
  }).then(function (yes) {
    if (!yes) return;
    Api.updateContact(c.id, { is_blacklisted: !!next }).then(function () {
      Toast.ok(next ? 'Kontak diblacklist.' : 'Kontak diaktifkan.');
      PageKontak.load();
    }).catch(Toast.apiError);
  });
}