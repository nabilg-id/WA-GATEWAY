'use strict';

const PageTracker = {
  title: 'Pelacakan User',
  subtitle: 'Pantau asal akses user berdasarkan alamat IP, lokasi geografis, ISP, dan detail perangkat/HP',
  _bound: false,
  _loading: false,

  render() {
    const wrap = el('div', {});
    wrap.innerHTML = `
      <div class="card" style="margin-bottom:16px;">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
          <div style="flex:1;min-width:200px;">
            <label class="form-label" for="tracker-filter-q">Cari User / Kota / Negara / ISP / Model</label>
            <input id="tracker-filter-q" class="form-input" type="text" placeholder="Contoh: Jakarta, Telkomsel, iPhone, budi..." />
          </div>
          <div style="width:170px;">
            <label class="form-label" for="tracker-filter-ip">Alamat IP</label>
            <input id="tracker-filter-ip" class="form-input" type="text" placeholder="Contoh: 103.x.x.x" />
          </div>
          <div style="width:160px;">
            <label class="form-label" for="tracker-filter-device">Tipe Perangkat</label>
            <select id="tracker-filter-device" class="form-input">
              <option value="">Semua</option>
              <option value="Mobile">Mobile</option>
              <option value="Tablet">Tablet</option>
              <option value="Desktop">Desktop</option>
              <option value="Bot">Bot</option>
            </select>
          </div>
          <div style="display:flex;gap:8px;">
            <button id="tracker-search-btn" class="btn btn-primary" type="button">Filter</button>
            <button id="tracker-reset-btn" class="btn btn-secondary" type="button">Reset</button>
            <button id="tracker-refresh-btn" class="btn btn-secondary" type="button">Muat Ulang</button>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-body" style="overflow-x:auto;">
          <table class="table" style="width:100%;border-collapse:collapse;">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>User</th>
                <th>Aksi</th>
                <th>Alamat IP</th>
                <th>Lokasi</th>
                <th>ISP</th>
                <th>Perangkat / OS / Browser</th>
              </tr>
            </thead>
            <tbody id="tracker-tbody">
              <tr><td colspan="7" style="text-align:center;padding:20px;">Memuat data pelacakan...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    `;
    return {
      node: wrap,
      mount: function () {
        PageTracker.mount();
        return function () {};
      }
    };
  },

  mount() {
    if (!this._bound) {
      this._bound = true;
      document.addEventListener('click', (e) => {
        if (e.target && e.target.id === 'tracker-search-btn') {
          this.load();
        } else if (e.target && e.target.id === 'tracker-refresh-btn') {
          this.load();
        } else if (e.target && e.target.id === 'tracker-reset-btn') {
          const q = document.getElementById('tracker-filter-q');
          const ip = document.getElementById('tracker-filter-ip');
          const dev = document.getElementById('tracker-filter-device');
          if (q) q.value = '';
          if (ip) ip.value = '';
          if (dev) dev.value = '';
          this.load();
        }
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target && (e.target.id === 'tracker-filter-q' || e.target.id === 'tracker-filter-ip')) {
          this.load();
        }
      });
    }
    this.load();
  },

  async load() {
    if (this._loading) return;
    const tbody = document.getElementById('tracker-tbody');
    if (!tbody) return;

    this._loading = true;
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:20px;">Memuat data...</td></tr>';

    const q = (document.getElementById('tracker-filter-q')?.value || '').trim();
    const ip = (document.getElementById('tracker-filter-ip')?.value || '').trim();
    const deviceType = (document.getElementById('tracker-filter-device')?.value || '').trim();

    const params = new URLSearchParams();
    if (q) params.set('q', q);
    if (ip) params.set('ip', ip);
    if (deviceType) params.set('device_type', deviceType);
    params.set('limit', '150');

    try {
      const res = await Api.get('/tracker/logs?' + params.toString());
      const items = res?.data?.items || res?.items || [];
      if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:24px;color:var(--text-muted);">Belum ada data pelacakan yang cocok.</td></tr>';
        return;
      }

      tbody.innerHTML = items.map((row) => {
        const userLabel = row.username
          ? `<strong>${this._esc(row.username)}</strong>${row.full_name ? `<div style="font-size:12px;color:var(--text-muted);">${this._esc(row.full_name)}</div>` : ''}`
          : `<span style="color:var(--text-muted);">User #${this._esc(row.user_id)}</span>`;

        const locParts = [row.city, row.region, row.country].filter((v) => v && v !== 'Unknown');
        const locText = locParts.length ? locParts.join(', ') : (row.country || 'Unknown');
        const hasCoords = row.latitude !== null && row.latitude !== '' && row.longitude !== null && row.longitude !== '';
        const mapLink = hasCoords
          ? `<div style="margin-top:2px;"><a href="https://maps.google.com/?q=${encodeURIComponent(row.latitude + ',' + row.longitude)}" target="_blank" rel="noopener noreferrer" style="font-size:12px;">Buka Peta</a></div>`
          : '';

        const devLine = [row.device_type, row.device_model].filter((v) => v && v !== 'Unknown').join(' - ') || 'Unknown';
        const osBrowser = [row.os_name, row.browser_name].filter((v) => v && v !== 'Unknown').join(' / ') || '-';

        return `
          <tr>
            <td style="white-space:nowrap;font-size:12px;">${this._esc(row.created_at || '-')}</td>
            <td>${userLabel}</td>
            <td><span class="badge">${this._esc(row.action || '-')}</span></td>
            <td><code>${this._esc(row.ip_address || '-')}</code></td>
            <td>${this._esc(locText)}${mapLink}</td>
            <td style="font-size:12px;">${this._esc(row.isp || 'Unknown')}</td>
            <td>
              <div>${this._esc(devLine)}</div>
              <div style="font-size:12px;color:var(--text-muted);">${this._esc(osBrowser)}</div>
            </td>
          </tr>
        `;
      }).join('');
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:20px;color:#ef4444;">Gagal memuat data: ${this._esc(err?.message || 'Error')}</td></tr>`;
    } finally {
      this._loading = false;
    }
  },

  _esc(val) {
    return String(val ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }
};

if (typeof Router !== 'undefined' && Router.register) {
  Router.register('/tracker', PageTracker);
}
