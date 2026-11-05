/* =============================================================================
   Halaman Pengaturan Server (Multi-VPS Failover & Server Management)
   Khusus role Super Admin
   ========================================================================== */

const PageServers = {
  servers: [],
  editingId: null,

  mount(root) {
    root.innerHTML = `
      <div class="card" style="margin-bottom: 1.5rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
          <div>
            <h3 style="margin:0 0 0.25rem 0;">Manajemen Server VPS</h3>
            <p style="margin:0; font-size:0.875rem; color:var(--text-muted, #64748b);">
              Kelola server VPS engine WhatsApp, monitor status, dan lakukan failover jika server utama perbaikan/maintenance.
            </p>
          </div>
          <button class="btn btn-primary" id="btnTambahServer" type="button">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
            Tambah Server
          </button>
        </div>
      </div>

      <div class="card">
        <div class="table-wrap">
          <table class="table" style="width:100%; border-collapse:collapse;">
            <thead>
              <tr>
                <th style="text-align:left; padding:10px 14px;">Nama Server</th>
                <th style="text-align:left; padding:10px 14px;">Alamat (Host / IP)</th>
                <th style="text-align:left; padding:10px 14px;">Port</th>
                <th style="text-align:center; padding:10px 14px;">Status Operasional</th>
                <th style="text-align:center; padding:10px 14px;">Peran Aktif</th>
                <th style="text-align:left; padding:10px 14px;">Keterangan / Catatan</th>
                <th style="text-align:right; padding:10px 14px;">Aksi</th>
              </tr>
            </thead>
            <tbody id="serverListBody">
              <tr>
                <td colspan="7" style="text-align:center; padding:2rem; color:var(--text-muted, #64748b);">Memuat data server...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Modal Tambah / Edit Server -->
      <div class="modal-overlay" id="modalServer">
        <div class="modal">
          <div class="modal-head">
            <h3 id="srvModalTitle">Tambah Server VPS</h3>
          </div>
          <div class="modal-body">
            <div class="form-row">
              <label for="srvName">Nama Server *</label>
              <input type="text" id="srvName" placeholder="contoh: R1 - Server Utama" maxlength="64" autocomplete="off">
            </div>
            <div class="form-row">
              <label for="srvHost">Alamat Host / IP VPS *</label>
              <input type="text" id="srvHost" placeholder="contoh: 103.xxx.xxx.xxx atau domain" maxlength="128" autocomplete="off">
            </div>
            <div class="form-row">
              <label for="srvPort">Port Engine *</label>
              <input type="number" id="srvPort" value="3000" min="1" max="65535">
            </div>
            <div class="form-row">
              <label for="srvStatus">Status Operasional</label>
              <select id="srvStatus">
                <option value="active">Active (Aktif Melayani)</option>
                <option value="maintenance">Maintenance (Sedang Perbaikan)</option>
                <option value="standby">Standby (Cadangan Siap Pakai)</option>
                <option value="offline">Offline (Mati / Nonaktif)</option>
              </select>
            </div>
            <div class="form-row">
              <label for="srvNotes">Catatan / Alasan Perbaikan</label>
              <textarea id="srvNotes" rows="2" placeholder="Catatan opsional (misal: R1 servernya rusak / sedang maintenance)..."></textarea>
            </div>
            <div style="margin-top:0.75rem;">
              <button class="btn btn-sm btn-ghost" id="btnTestConnInModal" type="button">
                Tes Koneksi Socket Port
              </button>
              <span id="srvTestResult" style="margin-left:10px; font-size:0.825rem; font-weight:500;"></span>
            </div>
          </div>
          <div class="modal-foot">
            <button class="btn" type="button" data-close="modalServer">Batal</button>
            <button class="btn btn-primary" type="button" id="btnSaveServer">SIMPAN</button>
          </div>
        </div>
      </div>
    `;

    setPageTitle('Pengaturan Server');
    setPageSub('Manajemen VPS Node.js WhatsApp & Saklar Failover');

    document.getElementById('btnTambahServer').addEventListener('click', () => this.openModal());
    document.getElementById('btnSaveServer').addEventListener('click', () => this.saveServer());
    document.getElementById('btnTestConnInModal').addEventListener('click', () => this.testConnectionModal());

    document.querySelectorAll('#modalServer [data-close]').forEach(btn => {
      btn.addEventListener('click', () => Modal.close('modalServer'));
    });

    this.loadData();
  },

  unmount() {
    this.servers = [];
    this.editingId = null;
  },

  loadData() {
    Api.servers().then(res => {
      this.servers = res || [];
      this.renderTable();
    }).catch(err => {
      Toast.apiError(err, 'Gagal memuat daftar server.');
    });
  },

  renderTable() {
    const tbody = document.getElementById('serverListBody');
    if (!tbody) return;

    if (this.servers.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="7" style="text-align:center; padding:2rem; color:var(--text-muted, #64748b);">
            Belum ada server VPS yang didaftarkan.
          </td>
        </tr>`;
      return;
    }

    tbody.innerHTML = this.servers.map(s => {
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
        : `<button class="btn btn-sm" disabled style="opacity:0.6; cursor:default;">Sedang Aktif</button>`;

      const deleteBtn = !isAct
        ? `<button class="btn btn-sm btn-ghost" onclick="PageServers.deleteServer(${s.id})" style="color:#ef4444;" title="Hapus Server">
             Hapus
           </button>`
        : '';

      return `
        <tr style="border-bottom:1px solid var(--border-color, #e2e8f0); ${isAct ? 'background:rgba(2,132,199,0.04);' : ''}">
          <td style="padding:12px 14px; font-weight:600;">
            ${escapeHtml(s.name)}
          </td>
          <td style="padding:12px 14px; font-family:monospace; font-size:0.9rem;">
            ${escapeHtml(s.host)}
          </td>
          <td style="padding:12px 14px; font-family:monospace; font-size:0.9rem;">
            ${s.port}
          </td>
          <td style="padding:12px 14px; text-align:center;">
            <span class="badge" style="${badgeStyle} padding:3px 8px; border-radius:4px; font-size:0.75rem; font-weight:600;">
              ${statusLabel}
            </span>
          </td>
          <td style="padding:12px 14px; text-align:center;">
            ${activeBadge}
          </td>
          <td style="padding:12px 14px; font-size:0.85rem; color:var(--text-muted, #64748b); max-width:200px;">
            ${s.notes ? escapeHtml(s.notes) : '-'}
          </td>
          <td style="padding:12px 14px; text-align:right; white-space:nowrap;">
            <button class="btn btn-sm btn-ghost" onclick="PageServers.pingServer('${escapeHtml(s.host)}', ${s.port})" title="Tes Port">
              Cek Port
            </button>
            <button class="btn btn-sm btn-ghost" onclick="PageServers.openModal(${s.id})" title="Edit">
              Edit
            </button>
            ${activateBtn}
            ${deleteBtn}
          </td>
        </tr>
      `;
    }).join('');
  },

  openModal(id = null) {
    this.editingId = id;
    const title = document.getElementById('srvModalTitle');
    const inName = document.getElementById('srvName');
    const inHost = document.getElementById('srvHost');
    const inPort = document.getElementById('srvPort');
    const inStatus = document.getElementById('srvStatus');
    const inNotes = document.getElementById('srvNotes');
    const resSpan = document.getElementById('srvTestResult');

    if (resSpan) resSpan.textContent = '';

    if (id) {
      const s = this.servers.find(item => item.id === id);
      if (!s) return;
      title.textContent = 'Edit Server VPS';
      inName.value = s.name || '';
      inHost.value = s.host || '';
      inPort.value = s.port || 3000;
      inStatus.value = s.status || 'standby';
      inNotes.value = s.notes || '';
    } else {
      title.textContent = 'Tambah Server VPS';
      inName.value = '';
      inHost.value = '';
      inPort.value = 3000;
      inStatus.value = 'standby';
      inNotes.value = '';
    }

    Modal.open('modalServer');
  },

  saveServer() {
    const name = document.getElementById('srvName').value.trim();
    const host = document.getElementById('srvHost').value.trim();
    const port = parseInt(document.getElementById('srvPort').value, 10) || 3000;
    const status = document.getElementById('srvStatus').value;
    const notes = document.getElementById('srvNotes').value.trim();

    if (!name) {
      Toast.error('Nama server wajib diisi.');
      return;
    }
    if (!host) {
      Toast.error('Alamat host / IP server wajib diisi.');
      return;
    }

    const payload = { name, host, port, status, notes };

    if (this.editingId) {
      Api.updateServer(this.editingId, payload).then(() => {
        Toast.success('Server berhasil diperbarui.');
        Modal.close('modalServer');
        this.loadData();
      }).catch(err => {
        Toast.apiError(err, 'Gagal memperbarui server.');
      });
    } else {
      Api.createServer(payload).then(() => {
        Toast.success('Server baru berhasil ditambahkan.');
        Modal.close('modalServer');
        this.loadData();
      }).catch(err => {
        Toast.apiError(err, 'Gagal menambahkan server.');
      });
    }
  },

  switchActive(id) {
    const target = this.servers.find(s => s.id === id);
    const targetName = target ? target.name : `ID ${id}`;

    confirmDialog({
      title: 'Alihkan Server Aktif?',
      body: `Apakah Anda yakin ingin mengalihkan server aktif ke <strong>${escapeHtml(targetName)}</strong>? Seluruh traffic WhatsApp gateway akan diarahkan ke server ini.`,
      okText: 'Ya, Alihkan Server'
    }).then(yes => {
      if (!yes) return;
      Api.activateServer(id).then(res => {
        Toast.success(res.message || 'Server aktif berhasil dialihkan.');
        this.loadData();
      }).catch(err => {
        Toast.apiError(err, 'Gagal mengalihkan server.');
      });
    });
  },

  deleteServer(id) {
    const target = this.servers.find(s => s.id === id);
    const targetName = target ? target.name : `ID ${id}`;

    confirmDialog({
      title: 'Hapus Server?',
      body: `Hapus konfigurasi server <strong>${escapeHtml(targetName)}</strong>? Tindakan ini tidak dapat dibatalkan.`,
      okText: 'Hapus'
    }).then(yes => {
      if (!yes) return;
      Api.deleteServer(id).then(() => {
        Toast.success('Server berhasil dihapus.');
        this.loadData();
      }).catch(err => {
        Toast.apiError(err, 'Gagal menghapus server.');
      });
    });
  },

  pingServer(host, port) {
    Toast.info(`Mengecek koneksi ke ${host}:${port}...`);
    Api.testServerConnection(host, port).then(res => {
      if (res.reachable) {
        Toast.success(`[Online] ${res.message}`);
      } else {
        Toast.error(`[Offline] ${res.message}`);
      }
    }).catch(err => {
      Toast.apiError(err, 'Gagal melakukan tes koneksi.');
    });
  },

  testConnectionModal() {
    const host = document.getElementById('srvHost').value.trim();
    const port = parseInt(document.getElementById('srvPort').value, 10) || 3000;
    const resSpan = document.getElementById('srvTestResult');

    if (!host) {
      Toast.error('Isi Host / IP terlebih dahulu.');
      return;
    }

    if (resSpan) {
      resSpan.textContent = 'Mengecek...';
      resSpan.style.color = 'var(--text-muted, #64748b)';
    }

    Api.testServerConnection(host, port).then(res => {
      if (!resSpan) return;
      if (res.reachable) {
        resSpan.textContent = `✓ Terhubung (${res.latency_ms} ms)`;
        resSpan.style.color = '#10b981';
      } else {
        resSpan.textContent = `✗ Gagal (${res.error || 'Timeout'})`;
        resSpan.style.color = '#ef4444';
      }
    }).catch(err => {
      if (resSpan) {
        resSpan.textContent = '✗ Error request';
        resSpan.style.color = '#ef4444';
      }
    });
  }
};
