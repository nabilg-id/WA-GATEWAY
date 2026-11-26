/* =============================================================================
   WA-Gateway - state bersama antar halaman

   Dipisah dari app.js supaya halaman tidak bergantung pada urutan
   <script> di app.html. Halaman cukup memuat file ini.
   ========================================================================== */

const WagwStore = {
  user: null,
  devices: [],
  devicesLoadedAt: 0
};

function setBadge(id, n) {
  const b = $id(id);
  if (!b) return;
  if (n > 0) {
    b.textContent = fmtNum(n);
    b.style.display = '';
  } else {
    b.style.display = 'none';
  }
}

/**
 * Muat daftar device (dipakai untuk badge sidebar, dropdown pengirim,
 * dan filter di halaman Riwayat).
 *
 * @param {boolean} force true = abaikan cache
 * @returns {Promise<Array>}
 */
function loadDevices(force) {
  if (!force && (Date.now() - WagwStore.devicesLoadedAt) < 5000 && WagwStore.devices.length) {
    return Promise.resolve(WagwStore.devices);
  }

  return Api.devices({ limit: 100 }).then(function (d) {
    WagwStore.devices = (d && d.items) || [];
    WagwStore.devicesLoadedAt = Date.now();
    setBadge('deviceBadge', WagwStore.devices.length);
    return WagwStore.devices;
  }).catch(function () {
    return WagwStore.devices;
  });
}

/** Device yang statusnya connected saja (yang bisa kirim pesan). */
function connectedDevices() {
  return WagwStore.devices.filter(function (d) { return d.status === 'connected'; });
}

/**
 * Akses head-actions di header.
 * Halaman bisa dipanggil tanpa shell (mis. saat smoke test), jadi
 * selalu cek null sebelum menulis.
 */
function headActions() {
  return $id('headActions');
}

function setHeadActions(nodes) {
  const box = headActions();
  if (!box) return;
  clear(box);
  (Array.isArray(nodes) ? nodes : nodes ? [nodes] : []).forEach(function (n) {
    if (n) box.appendChild(n);
  });
}