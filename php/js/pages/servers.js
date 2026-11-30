/* =============================================================================
   Halaman Pengaturan Server (Multi-VPS Failover & Server Management)
   Khusus role Super Admin
   ========================================================================== */

function escapeServerHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

const PageServers = {
  title: 'Pengaturan Server',
  sub: 'Manajemen VPS Node.js WhatsApp & Saklar Failover',
  servers: [],
  filterQuery: '',
  filterStatus: '',
  editingId: null,

  render: function () {
    setHeadActions(null);

    const container = el('div', {}, [
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('div', { style: 'display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;' }, [
          el('div', {}, [
            el('h3', { style: 'margin:0 0 0.25rem 0;', text: 'Manajemen Server VPS' }),
            el('p', {
              style: 'margin:0; font-size:0.875rem; color:var(--text-muted, #64748b);',
              text: 'Kelola server VPS engine WhatsApp, monitor port, dan lakukan failover jika server utama sedang perbaikan/maintenance.'
            })
          ]),
          el('button', {
            class: 'btn btn-primary',
            id: 'btnTambahServer',
            type: 'button',
            onclick: function () { PageServers.openModal(); }
          }, [icon('plus', 16), ' Tambah Server'])
        ])
      ]),

      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('h3', { text: 'Daftar Server VPS' }),
          el('div', { class: 'card-tools' }, [
            el('input', {
              type: 'search',
              placeholder: 'Cari nama / IP / catatan...',
              style: 'width:200px;',
              oninput: function (e) { PageServers.filterQuery = e.target.value; PageServers.renderTable(); }
            }),
            el('select', {
              'aria-label': 'Filter status server',
              onchange: function (e) { PageServers.filterStatus = e.target.value; PageServers.renderTable(); }
            }, [
              el('option', { value: '', text: 'Semua Status' }),
              el('option', { value: 'active', text: 'Active' }),
              el('option', { value: 'standby', text: 'Standby' }),
              el('option', { value: 'maintenance', text: 'Maintenance' }),
              el('option', { value: 'offline', text: 'Offline' })
            ]),
            el('button', {
              class: 'btn btn-sm',
              type: 'button',
              onclick: function () { PageServers.loadData(); }
            }, [icon('refresh', 14), ' Refresh'])
          ])
        ]),
        el('div', { class: 'table-wrap' }, [
          el('table', { class: 'table table-stack', style: 'width:100%; border-collapse:collapse;' }, [
            el('thead', {}, [
              el('tr', {}, [
                el('th', { style: 'text-align:left; padding:10px 14px;', text: 'Nama Server' }),
                el('th', { style: 'text-align:left; padding:10px 14px;', text: 'Alamat (Host / IP)' }),
                el('th', { style: 'text-align:left; padding:10px 14px;', text: 'Port' }),
                el('th', { style: 'text-align:center; padding:10px 14px;', text: 'Status' }),
                el('th', { style: 'text-align:center; padding:10px 14px;', text: 'Peran' }),
                el('th', { style: 'text-align:left; padding:10px 14px;', text: 'Catatan' }),
                el('th', { style: 'text-align:right; padding:10px 14px;', text: 'Aksi' })
              ])
            ]),
            el('tbody', { id: 'serverListBody' }, [
              el('tr', {}, [
                el('td', { colspan: '7', style: 'text-align:center; padding:2rem; color:var(--text-muted, #64748b);', text: 'Memuat data server...' })
              ])
            ])
          ])
        ])
      ])
    ]);

    return {
      node: container,
      mount: function () {
        PageServers.loadData();
        return function () {};
      }
    };
  },

  loadData: function () {
    Api.servers().then(function (res) {
      PageServers.servers = res || [];
      PageServers.renderTable();
    }).catch(function (err) {
      Toast.apiError(err, 'Gagal memuat daftar server.');
    });
  },

  renderTable: function () {
    const tbody = document.getElementById('serverListBody');
    if (!tbody) return;

    const sq = String(PageServers.filterQuery || '').trim().toLowerCase();
    const ss = String(PageServers.filterStatus || '').trim().toLowerCase();
    const list = (PageServers.servers || []).filter(function (s) {
      const st = String(s.status || 'standby').toLowerCase();
      if (ss && st !== ss) return false;
      if (sq) {
        const hit = String(s.name || '').toLowerCase().indexOf(sq) !== -1
          || String(s.host || '').toLowerCase().indexOf(sq) !== -1
          || String(s.notes || '').toLowerCase().indexOf(sq) !== -1;
        if (!hit) return false;
      }
      return true;
    });

    if (list.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="7" style="text-align:center; padding:2rem; color:var(--text-muted, #64748b);">
            Tidak ada server VPS yang cocok.
          </td>
        </tr>`;
      return;
    }

    tbody.innerHTML = list.map(function (s) {
      const isAct = Number(s.is_active) === 1;

      // Status badge warna
      let badgeStyle = 'background:#64748b; color:#fff;';
      let statusLabel = 'Standby';
      if (s.status === 'active') {
        badgeStyle = 'background:#10b981; color:#fff;';
        statusLabel = 'Active';
      } else if (s.status === 'maintenance') {
        badgeStyle = 'background:#f59e0b; color:#fff;';
        statusLabel = 'Maintenance / Perbaikan';
      } else if (s.status === 'offline') {
        badgeStyle = 'background:#ef4444; color:#fff;';
        statusLabel = 'Offline';
      }

      // Peran aktif badge
      const activeBadge = isAct
        ? `<span class="badge" style="background:#0284c7; color:#fff; font-weight:600; padding:3px 8px; border-radius:4px;">SERVER UTAMA SAAT INI</span>`
        : `<span style="color:var(--text-muted, #94a3b8); font-size:0.8rem;">Cadangan</span>`;

      // Tombol aksi
      const activateBtn = !isAct
        ? `<button class="btn btn-sm btn-primary" onclick="PageServers.switchActive(${s.id})" title="Alihkan seluruh traffic ke server ini">
             Aktifkan
           </button>`
        : '';

      const deleteBtn = !isAct
        ? `<button class="btn btn-sm btn-ghost" onclick="PageServers.deleteServer(${s.id})" style="color:#ef4444;" title="Hapus server">
             Hapus
           </button>`
        : '';

      return `
        <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
          <td style="padding:12px 14px; font-weight:600;">
            ${escapeServerHtml(s.name)}
          </td>
          <td style="padding:12px 14px;">
            <code>${escapeServerHtml(s.host)}</code>
          </td>
          <td style="padding:12px 14px;">
            <code>${s.port}</code>
          </td>
          <td style="padding:12px 14px; text-align:center;">
            <span class="badge" style="${badgeStyle} padding:3px 8px; border-radius:4px; font-size:0.75rem;">
              ${statusLabel}
            </span>
          </td>
          <td style="padding:12px 14px; text-align:center;">
            ${activeBadge}
          </td>
          <td style="padding:12px 14px; font-size:0.875rem; color:var(--text-muted, #64748b);">
            ${escapeServerHtml(s.notes || '-')}
          </td>
          <td style="padding:12px 14px; text-align:right;">
            <div style="display:inline-flex; gap:6px; align-items:center;">
              <button class="btn btn-sm btn-ghost" onclick="PageServers.pingServer('${escapeServerHtml(s.host)}', ${s.port}, this)" title="Cek koneksi port (Ping)">
                Ping / Cek Port
              </button>
              <button class="btn btn-sm" onclick="PageServers.openModal(${s.id})" title="Edit konfigurasi">
                Edit
              </button>
              ${activateBtn}
              ${deleteBtn}
            </div>
          </td>
        </tr>
      `;
    }).join('');
  },

  openModal: function (id) {
    PageServers.editingId = id || null;
    const title = document.getElementById('srvModalTitle');
    const inName = document.getElementById('srvName');
    const inHost = document.getElementById('srvHost');
    const inPort = document.getElementById('srvPort');
    const inStatus = document.getElementById('srvStatus');
    const inNotes = document.getElementById('srvNotes');
    const resSpan = document.getElementById('srvTestResult');

    if (resSpan) resSpan.textContent = '';

    if (id) {
      const s = PageServers.servers.find(item => item.id === id);
      if (!s) return;
      if (title) title.textContent = 'Edit Server VPS';
      if (inName) inName.value = s.name || '';
      if (inHost) inHost.value = s.host || '';
      if (inPort) inPort.value = s.port || 3000;
      if (inStatus) inStatus.value = s.status || 'standby';
      if (inNotes) inNotes.value = s.notes || '';
    } else {
      if (title) title.textContent = 'Tambah Server VPS';
      if (inName) inName.value = '';
      if (inHost) inHost.value = '';
      if (inPort) inPort.value = 3000;
      if (inStatus) inStatus.value = 'standby';
      if (inNotes) inNotes.value = '';
    }

    Modal.open('modalServer');
  },

  saveServer: function () {
    const inName = document.getElementById('srvName');
    const inHost = document.getElementById('srvHost');
    const inPort = document.getElementById('srvPort');
    const inStatus = document.getElementById('srvStatus');
    const inNotes = document.getElementById('srvNotes');

    const name = inName ? inName.value.trim() : '';
    const host = inHost ? inHost.value.trim() : '';
    const port = inPort ? (parseInt(inPort.value, 10) || 3000) : 3000;
    const status = (inStatus && inStatus.value) ? inStatus.value : 'standby';
    const notes = inNotes ? inNotes.value.trim() : '';

    if (!name) {
      Toast.warn('Nama server wajib diisi.');
      return;
    }
    if (!host) {
      Toast.warn('Alamat host / IP server wajib diisi.');
      return;
    }

    const payload = { name: name, host: host, port: port, status: status, notes: notes };

    if (PageServers.editingId) {
      Api.updateServer(PageServers.editingId, payload).then(function () {
        Toast.ok('Server berhasil diperbarui.');
        Modal.close('modalServer');
        PageServers.loadData();
      }).catch(function (err) {
        Toast.apiError(err, 'Gagal memperbarui server.');
      });
    } else {
      Api.createServer(payload).then(function () {
        Toast.ok('Server baru berhasil ditambahkan.');
        Modal.close('modalServer');
        PageServers.loadData();
      }).catch(function (err) {
        Toast.apiError(err, 'Gagal menambahkan server.');
      });
    }
  },

  switchActive: function (id) {
    const target = PageServers.servers.find(s => s.id === id);
    const targetName = target ? target.name : ('ID ' + id);

    confirmDialog({
      title: 'Alihkan Server Aktif?',
      body: 'Apakah Anda yakin ingin mengalihkan server aktif ke <strong>' + escapeServerHtml(targetName) + '</strong>? Seluruh traffic WhatsApp gateway akan diarahkan ke server ini.',
      okText: 'Ya, Alihkan Server'
    }).then(function (yes) {
      if (!yes) return;
      Api.activateServer(id).then(function (res) {
        Toast.ok(res.message || 'Server aktif berhasil dialihkan.');
        PageServers.loadData();
      }).catch(function (err) {
        Toast.apiError(err, 'Gagal mengalihkan server.');
      });
    });
  },

  deleteServer: function (id) {
    const target = PageServers.servers.find(s => s.id === id);
    const targetName = target ? target.name : ('ID ' + id);

    confirmDialog({
      title: 'Hapus Server?',
      body: 'Hapus konfigurasi server <strong>' + escapeServerHtml(targetName) + '</strong>? Tindakan ini tidak dapat dibatalkan.',
      okText: 'Hapus'
    }).then(function (yes) {
      if (!yes) return;
      Api.deleteServer(id).then(function () {
        Toast.ok('Server berhasil dihapus.');
        PageServers.loadData();
      }).catch(function (err) {
        Toast.apiError(err, 'Gagal menghapus server.');
      });
    });
  },

  pingServer: function (host, port, btn) {
    const oriText = btn ? btn.textContent : '';
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Mengecek...';
    }

    Toast.warn('Mengecek port ' + host + ':' + port + '...');
    Api.testServerConnection(host, port).then(function (res) {
      if (res && res.reachable) {
        Toast.ok('✓ Terhubung ke ' + host + ':' + port + ' (' + res.latency_ms + ' ms)');
      } else {
        Toast.error('✗ Gagal ke ' + host + ':' + port + ': ' + ((res && res.error) || 'Port tertutup / Timeout'));
      }
    }).catch(function (err) {
      Toast.apiError(err, 'Gagal melakukan tes koneksi.');
    }).finally(function () {
      if (btn) {
        btn.disabled = false;
        btn.textContent = oriText;
      }
    });
  },

  testConnectionModal: function () {
    const btn = document.getElementById('btnTestConnModal');
    const host = document.getElementById('srvHost') ? document.getElementById('srvHost').value.trim() : '';
    const port = document.getElementById('srvPort') ? (parseInt(document.getElementById('srvPort').value, 10) || 3000) : 3000;
    const resSpan = document.getElementById('srvTestResult');

    if (!host) {
      Toast.warn('Isi Host / IP terlebih dahulu.');
      return;
    }

    if (btn) {
      btn.disabled = true;
    }
    if (resSpan) {
      resSpan.textContent = 'Mengecek...';
      resSpan.style.color = 'var(--text-muted, #64748b)';
    }

    Api.testServerConnection(host, port).then(function (res) {
      if (!resSpan) return;
      if (res && res.reachable) {
        resSpan.textContent = '✓ Terhubung (' + res.latency_ms + ' ms)';
        resSpan.style.color = '#10b981';
        Toast.ok('Koneksi berhasil ke ' + host + ':' + port);
      } else {
        resSpan.textContent = '✗ Gagal (' + ((res && res.error) || 'Timeout') + ')';
        resSpan.style.color = '#ef4444';
        Toast.error('Gagal terhubung ke ' + host + ':' + port);
      }
    }).catch(function (err) {
      if (resSpan) {
        resSpan.textContent = '✗ Error request';
        resSpan.style.color = '#ef4444';
      }
      Toast.apiError(err, 'Gagal tes koneksi.');
    }).finally(function () {
      if (btn) {
        btn.disabled = false;
      }
    });
  }
};
