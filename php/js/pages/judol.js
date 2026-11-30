/* Halaman Fitur Blokir > Pembasmi Judol (khusus Super Admin). */

const PageJudol = {
  title: 'Pembasmi Judol',
  subtitle: 'Pantau, blokir otomatis, dan pindai konten judi online (total limit kumulatif)',
  rawUsers: [],
  rawLogs: [],
  limitVal: 3,
  userQuery: '',
  userStatus: '',
  logQuery: '',
  logSource: '',
  render: function () {
    return {
      node: el('div', {}, [
        el('div', { id: 'judolStats', style: 'margin-bottom:14px;' }),
        el('div', { class: 'card', style: 'margin-bottom:14px;' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'Pengaturan Total Limit & Judol Scanner' }),
            el('div', { class: 'card-tools' }, [
              el('input', {
                type: 'number',
                id: 'judolLimitInput',
                min: '1',
                max: '100',
                style: 'width:80px;',
                'aria-label': 'Total limit pelanggaran'
              }),
              el('button', {
                class: 'btn btn-sm btn-primary',
                type: 'button',
                onclick: function () {
                  const v = parseInt($id('judolLimitInput').value, 10) || 3;
                  Api.post('/judol/limit', { limit: v }).then(function (r) {
                    Toast.ok((r && r.message) || 'Limit diperbarui.');
                    PageJudol.load();
                  }).catch(Toast.apiError);
                }
              }, 'Simpan Limit'),
              el('button', {
                class: 'btn btn-sm',
                type: 'button',
                onclick: runJudolScanner
              }, [icon('search', 14), 'Jalankan Judol Scanner']),
              el('button', {
                class: 'btn btn-sm',
                type: 'button',
                onclick: PageJudol.load
              }, [icon('refresh', 14), 'Refresh'])
            ])
          ]),
          el('div', { id: 'judolScanResult' })
        ]),
        el('div', { class: 'card', style: 'margin-bottom:14px;' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'User Terdeteksi & Terblokir' }),
            el('div', { class: 'card-tools' }, [
              el('input', {
                type: 'search',
                placeholder: 'Cari username / nama...',
                style: 'width:185px;',
                oninput: function (e) { PageJudol.userQuery = e.target.value; PageJudol.paintTables(); }
              }),
              el('select', {
                'aria-label': 'Filter status user judol',
                onchange: function (e) { PageJudol.userStatus = e.target.value; PageJudol.paintTables(); }
              }, [
                el('option', { value: '', text: 'Semua Status' }),
                el('option', { value: 'blocked', text: 'Terblokir' }),
                el('option', { value: 'monitored', text: 'Dalam Pantauan' })
              ])
            ])
          ]),
          el('div', { id: 'judolUsersList' })
        ]),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('h3', { text: 'Log Detail Pelanggaran Judol' }),
            el('div', { class: 'card-tools' }, [
              el('input', {
                type: 'search',
                placeholder: 'Cari user / pemicu / teks...',
                style: 'width:200px;',
                oninput: function (e) { PageJudol.logQuery = e.target.value; PageJudol.paintTables(); }
              }),
              el('select', {
                'aria-label': 'Filter sumber pelanggaran',
                onchange: function (e) { PageJudol.logSource = e.target.value; PageJudol.paintTables(); }
              }, [
                el('option', { value: '', text: 'Semua Sumber' }),
                el('option', { value: 'send', text: 'WA Sender' }),
                el('option', { value: 'blast', text: 'Blast' }),
                el('option', { value: 'schedule', text: 'Schedule' }),
                el('option', { value: 'template', text: 'Template' }),
                el('option', { value: 'bot', text: 'Bot Auto Reply' })
              ])
            ])
          ]),
          el('div', { id: 'judolLogsList' })
        ])
      ]),
      mount: function () { PageJudol.load(); return function () {}; }
    };
  },
  load: function () {
    Api.get('/judol/dashboard').then(function (res) {
      const s = (res && res.stats) ? res.stats : {};
      const limit = s.total_limit || 3;
      if ($id('judolLimitInput')) $id('judolLimitInput').value = limit;

      renderInto($id('judolStats'), el('div', { style: 'display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;' }, [
        statCard('User Terblokir', s.blocked_users || 0, 'diblokir superadmin', 'shield', 'danger'),
        statCard('Dalam Pantauan', s.monitored_users || 0, 'pelanggaran > 0', 'eye', 'warn'),
        statCard('Konten Digagalkan', s.total_violations || 0, 'total percobaan judol', 'lock', 'accent')
      ]));

      PageJudol.rawUsers = (res && res.users) ? res.users : [];
      PageJudol.rawLogs = (res && res.logs) ? res.logs : [];
      PageJudol.limitVal = limit;
      PageJudol.paintTables();
    }).catch(function (err) {
      renderInto($id('judolUsersList'), errorState(err, PageJudol.load));
    });
  },
  paintTables: function () {
    const limit = PageJudol.limitVal || 3;
    const uq = String(PageJudol.userQuery || '').trim().toLowerCase();
    const us = String(PageJudol.userStatus || '');
    const users = (PageJudol.rawUsers || []).filter(function (u) {
      const blocked = Number(u.is_blocked_judol) === 1 || u.status === 'disabled';
      if (us === 'blocked' && !blocked) return false;
      if (us === 'monitored' && blocked) return false;
      if (uq) {
        const hit = String(u.username || '').toLowerCase().indexOf(uq) !== -1
          || String(u.full_name || '').toLowerCase().indexOf(uq) !== -1
          || String(u.blocked_reason || '').toLowerCase().indexOf(uq) !== -1;
        if (!hit) return false;
      }
      return true;
    });

    if (!users.length) {
      renderInto($id('judolUsersList'), emptyState('Belum ada user terdeteksi judol yang cocok.', 'shield'));
    } else {
      renderInto($id('judolUsersList'), el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
        el('thead', {}, el('tr', {}, [
          el('th', { text: 'User' }),
          el('th', { text: 'Pelanggaran' }),
          el('th', { text: 'Status' }),
          el('th', { text: 'Alasan / Waktu' }),
          el('th', { text: 'Aksi' })
        ])),
        el('tbody', {}, users.map(function (u) {
          const blocked = Number(u.is_blocked_judol) === 1 || u.status === 'disabled';
          return el('tr', {}, [
            el('td', { 'data-label': 'User' }, [
              el('div', { class: 'mono', text: u.username || ('#' + u.id) }),
              el('div', { class: 'cell-sub', text: u.full_name || '-' })
            ]),
            el('td', { 'data-label': 'Pelanggaran', text: (u.judol_violation_count || 0) + ' / ' + limit + (blocked ? ' - TERBLOKIR' : '') }),
            el('td', { 'data-label': 'Status' }, userStatusBadge(blocked ? 'disabled' : 'active')),
            el('td', { 'data-label': 'Alasan' }, [
              el('div', { class: 'cell-sub', text: u.blocked_reason || '-' }),
              el('div', { class: 'cell-sub', text: u.blocked_at ? fmtDateTime(u.blocked_at) : '' })
            ]),
            el('td', { class: 'actions', 'data-label': 'Aksi' }, [
              !blocked ? el('button', {
                class: 'btn btn-sm btn-danger', type: 'button',
                onclick: function () { judolAction(u.id, 'block'); }
              }, 'Blokir Paksa') : null,
              blocked ? el('button', {
                class: 'btn btn-sm btn-primary', type: 'button',
                onclick: function () { judolAction(u.id, 'unblock'); }
              }, 'Buka Blokir') : null,
              el('button', {
                class: 'btn btn-sm', type: 'button', style: 'margin-left:6px;',
                onclick: function () { judolAction(u.id, 'reset'); }
              }, 'Reset')
            ].filter(Boolean))
          ]);
        }))
      ])));
    }

    const lq = String(PageJudol.logQuery || '').trim().toLowerCase();
    const ls = String(PageJudol.logSource || '').trim().toLowerCase();
    const logs = (PageJudol.rawLogs || []).filter(function (l) {
      if (ls && String(l.source || '').toLowerCase().indexOf(ls) === -1) return false;
      if (lq) {
        const hit = String(l.username || '').toLowerCase().indexOf(lq) !== -1
          || String(l.matched_pattern || '').toLowerCase().indexOf(lq) !== -1
          || String(l.snippet || '').toLowerCase().indexOf(lq) !== -1;
        if (!hit) return false;
      }
      return true;
    });

    if (!logs.length) {
      renderInto($id('judolLogsList'), emptyState('Belum ada log pelanggaran judol yang cocok.', 'check'));
    } else {
      renderInto($id('judolLogsList'), el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
        el('thead', {}, el('tr', {}, [
          el('th', { text: 'Waktu' }),
          el('th', { text: 'User' }),
          el('th', { text: 'Sumber' }),
          el('th', { text: 'Pemicu' }),
          el('th', { text: 'Potongan Teks' })
        ])),
        el('tbody', {}, logs.map(function (l) {
          return el('tr', {}, [
            el('td', { 'data-label': 'Waktu', text: l.created_at ? fmtDateTime(l.created_at) : '-' }),
            el('td', { 'data-label': 'User', text: l.username || ('#' + l.user_id) }),
            el('td', { 'data-label': 'Sumber', text: l.source || '-' }),
            el('td', { 'data-label': 'Pemicu', class: 'mono', text: l.matched_pattern || '-' }),
            el('td', { 'data-label': 'Potongan Teks', text: l.snippet || '-' })
          ]);
        }))
      ])));
    }
  }
};

function judolAction(uid, action) {
  Api.post('/judol/users/' + encodeURIComponent(uid) + '/' + action, {})
    .then(function (r) {
      Toast.ok((r && r.message) || 'Berhasil.');
      PageJudol.load();
    })
    .catch(Toast.apiError);
}

function runJudolScanner() {
  const box = $id('judolScanResult');
  renderInto(box, el('div', { class: 'cell-sub', text: 'Memindai pesan & template...' }));
  Api.post('/judol/scan', { limit: 300 }).then(function (res) {
    const items = (res && res.findings) ? res.findings : [];
    if (!items.length) {
      renderInto(box, el('div', { class: 'cell-sub', style: 'color:var(--accent);', text: 'Hasil Scan: Bersih, tidak ditemukan konten judol.' }));
      return;
    }
    renderInto(box, el('div', {}, [
      el('div', { style: 'font-weight:600;color:var(--danger);margin-bottom:8px;', text: 'Ditemukan ' + items.length + ' konten mencurigakan:' }),
      el('div', { style: 'display:flex;flex-direction:column;gap:6px;max-height:240px;overflow-y:auto;' }, items.map(function (f) {
        return el('div', { style: 'padding:8px;border:1px solid var(--border);border-radius:8px;display:flex;justify-content:space-between;gap:8px;align-items:center;' }, [
          el('div', { style: 'font-size:12.5px;' }, [
            el('strong', { text: (f.username || ('#' + f.user_id)) + ' (' + f.source + ' · ' + f.pattern + '): ' }),
            el('span', { text: f.snippet })
          ]),
          f.user_id ? el('button', {
            class: 'btn btn-sm btn-danger', type: 'button',
            onclick: function () { judolAction(f.user_id, 'block'); }
          }, 'Blokir') : null
        ].filter(Boolean));
      }))
    ]));
  }).catch(Toast.apiError);
}

if (typeof Router !== 'undefined' && Router.register) {
  Router.register('/judol', PageJudol);
}
