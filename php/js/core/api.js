/* =============================================================================
   WA-Gateway - klien api.php

   Semua request ke /api/v1/*. Menangani:
   - envelope {success, data, error, meta}
   - 401 -> lempar ApiError dengan flag needLogin
   - 403 + meta.reason=csrf_token_invalid -> refresh token lalu coba 1x
   - 429 + Retry-After -> sertakan retryAfter di error
   ========================================================================== */

const API_BASE = 'api.php/api/v1';

/** Token CSRF untuk session saat ini. */
let csrfToken = '';

/** Dipanggil saat 401 supaya shell bisa mengunci layar. */
let onUnauthorized = null;

class ApiError extends Error {
  constructor(message, status, meta, data) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.meta = meta || {};
    this.data = data || null;
    this.fields = (this.meta && this.meta.fields) ? this.meta.fields : null;
    // api.php memakai snake_case: meta.retry_after
    this.retryAfter = this.meta && this.meta.retry_after ? this.meta.retry_after : 0;
    this.needLogin = status === 401;
    this.isCsrf = !!(this.meta && this.meta.reason === 'csrf_token_invalid');
  }

  /** Pesan validasi yang enak dibaca. */
  fieldText(field) {
    const f = this.fields;
    if (!f) return '';
    if (Array.isArray(f)) return f.join(' ');
    if (typeof f === 'object' && f[field]) {
      return Array.isArray(f[field]) ? f[field].join(' ') : String(f[field]);
    }
    return '';
  }
}

const Api = {
  ApiError: ApiError,

  setCsrf(t) { csrfToken = t || ''; },
  getCsrf() { return csrfToken; },
  setUnauthorizedHandler(fn) { onUnauthorized = fn; },

  /**
   * Request inti.
   *
   * @param {string} method
   * @param {string} path path relatif dari /api/v1
   * @param {object|null} body
   * @param {object} opts { csrf:bool, raw:bool, silent401:bool, retryCsrf:bool }
   * @returns {Promise<any>} data saja (envelope sudah dibongkar)
   */
  request(method, path, body, opts) {
    const o = opts || {};
    const url = API_BASE + path;
    const headers = {};

    const init = {
      method: method,
      headers: headers,
      credentials: 'same-origin',
      cache: 'no-store'
    };

    if (body !== null && body !== undefined) {
      headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(body);
    }

    // CSRF hanya untuk request yang mengubah data dan pakai session auth
    const needsCsrf = (o.csrf !== false)
      && ['POST', 'PUT', 'DELETE', 'PATCH'].indexOf(method) !== -1
      && path.indexOf('/gateway/') !== 0;

    if (needsCsrf && csrfToken) {
      headers['X-CSRF-Token'] = csrfToken;
    }

    return fetch(url, init)
      .then(function (res) {
        return res.text().then(function (txt) {
          let json = null;
          try { json = txt ? JSON.parse(txt) : null; } catch (e) { json = null; }

          if (o.raw) {
            return { status: res.status, text: txt, headers: res.headers };
          }

          if (res.ok && json && json.success) {
            return json.data;
          }

          // Error: bentukkan ApiError dengan info berguna
          const meta = (json && json.meta) || {};
          const err = new ApiError(
            (json && json.error) || ('HTTP ' + res.status),
            res.status,
            meta,
            json && json.data
          );

          // Retry-After dari header kalau meta tidak punya
          const ra = res.headers.get('Retry-After');
          if (ra && !err.retryAfter) err.retryAfter = parseInt(ra, 10) || 0;

          // CSRF kadaluarsa: ambil token baru lalu coba sekali lagi
          if (err.isCsrf && o.retryCsrf !== false) {
            return Api.request('GET', '/auth/csrf', null, { csrf: false })
              .then(function (d) {
                csrfToken = (d && d.csrf) || '';
                if (!csrfToken) throw err;
                return Api.request(method, path, body, Object.assign({}, o, { retryCsrf: false }));
              })
              .catch(function () { throw err; });
          }

          if (err.needLogin && !o.silent401 && typeof onUnauthorized === 'function') {
            onUnauthorized();
          }

          throw err;
        });
      });
  },

  get(path, opts)  { return Api.request('GET', path, null, opts); },
  post(path, body, opts)    { return Api.request('POST', path, body || {}, opts); },
  put(path, body, opts)     { return Api.request('PUT', path, body || {}, opts); },
  del(path, body, opts)     { return Api.request('DELETE', path, body, opts); },

  /**
   * Ambil file biner (untuk .xlsx).
   *
   * Bedanya dari text(): hasil response dipakai apa adanya. Kalau biner
   * diubah jadi teks di tengah jalan, file .xlsx rusak dan Excel bilang
   * "format tidak didukung" - bukan "file kosong".
   */
  blob(path) {
    return fetch(API_BASE + path, { credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) throw new ApiError('Gagal unduh (' + res.status + ')', res.status, {});
        return res.blob();
      });
  },

  /** Template jadwal (.xlsx) dari server. */
  scheduleTemplate(withDate) {
    return Api.blob('/schedules/template.xlsx?with_date=' + (withDate ? 1 : 0));
  },

  // ---------------------------------------------------------------- auth ---

  login(username, password) {
    return Api.request('POST', '/auth/login',
      { username: username, password: password },
      { csrf: false, retryCsrf: false }
    ).then(function (d) {
      csrfToken = (d && d.csrf) || '';
      return d;
    });
  },

  googleConfig() {
    return Api.request('GET', '/auth/google/config', null,
      { csrf: false, retryCsrf: false });
  },

  googleLogin(payload) {
    return Api.request('POST', '/auth/google', payload,
      { csrf: false, retryCsrf: false }
    ).then(function (d) {
      csrfToken = (d && d.csrf) || '';
      return d;
    });
  },

  /**
   * Buat akun baru.
   *
   * Endpoint publik, jadi csrf: false - belum ada session untuk
   * dibandingkan. Server yang memutuskan apakah pendaftaran dibuka.
   */
  register(username, password, phone, fullName, gender, birthDate, acceptedTerms) {
    const body = { username: username, password: password, phone: phone };
    if (fullName) { body.full_name = fullName; }
    if (gender) { body.gender = gender; }
    if (birthDate) { body.birth_date = birthDate; }
    if (acceptedTerms) { body.accepted_terms = true; }
    return Api.request('POST', '/auth/register', body,
      { csrf: false, retryCsrf: false });
  },

  /**
   * Apakah pendaftaran sedang dibuka?
   *
   * Endpoint publik yang tidak butuh session, supaya halaman login bisa
   * menampilkan form daftar hanya kalau memang tersedia.
   */
  registerStatus() {
    return Api.get('/auth/register-status', { silent401: true })
      .catch(function () { return { open: false }; });
  },

  logout() {
    return Api.request('POST', '/auth/logout', {}).catch(function () {
      csrfToken = '';
    });
  },

  me() { return Api.get('/auth/me', { silent401: true }); },

  changePassword(oldPass, newPass) {
    return Api.post('/auth/change-password', {
      old_password: oldPass, new_password: newPass
    });
  },

  updateProfile(fullName, avatarUrl, businessName) {
    const body = { full_name: fullName, avatar_url: avatarUrl };
    // Nama usaha hanya dikirim kalau diminta, supaya simpan nama tidak menghapusnya.
    if (businessName !== undefined) body.business_name = businessName;
    return Api.post('/auth/profile', body);
  },

  uploadAvatar(file) {
    const formData = new FormData();
    formData.append('avatar', file);
    const headers = {};
    if (csrfToken) headers['X-CSRF-Token'] = csrfToken;

    return fetch(API_BASE + '/auth/avatar-upload', {
      method: 'POST',
      headers: headers,
      body: formData,
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok || !json.success) {
          throw new ApiError((json && json.error) || 'Gagal mengunggah foto profil', res.status, json && json.meta);
        }
        return json.data;
      });
    });
  },

  // ------------------------------------------------------------- devices ---

  devices(params) {
    return Api.get('/devices' + qs(params));
  },
  device(id) { return Api.get('/devices/' + encodeURIComponent(id)); },
  createDevice(code, name, phone, deviceId) {
    const b = { device_code: code, name: name };
    if (phone) b.phone_number = phone;
    // Device ID hanya dikirim kalau operator mengisinya. Kalau tidak, server
    // membiarkan AUTO_INCREMENT yang memberi nomor.
    if (deviceId) b.device_id = deviceId;
    return Api.post('/devices', b);
  },
  updateDevice(id, patch) { return Api.put('/devices/' + encodeURIComponent(id), patch); },
  updateDeviceId(id, deviceId) {
    return Api.put('/devices/' + encodeURIComponent(id) + '/device-id',
      { device_id: deviceId });
  },
  deleteDevice(id) { return Api.del('/devices/' + encodeURIComponent(id)); },
  restartDevice(id) { return Api.post('/devices/' + encodeURIComponent(id) + '/restart', {}); },
  deviceQr(id) { return Api.get('/devices/' + encodeURIComponent(id) + '/qr'); },
  requestPairingCode(id, phone) {
    return Api.post('/devices/' + encodeURIComponent(id) + '/pairing-code', { phone_number: phone });
  },
  getPairingCode(id) {
    return Api.get('/devices/' + encodeURIComponent(id) + '/pairing-code');
  },

  // Minta link QR tanpa login session, supaya bisa dibuka di HP atau
  // jendela browser lain (yang tidak punya cookie dashboard).
  deviceQrLink(id) {
    return Api.post('/devices/' + encodeURIComponent(id) + '/qr-link', {});
  },

  // ------------------------------------------------------------- replies ---

  replies(deviceId) { return Api.get('/devices/' + encodeURIComponent(deviceId) + '/replies'); },
  createReply(deviceId, data) { return Api.post('/devices/' + encodeURIComponent(deviceId) + '/replies', data); },
  updateReply(id, patch) { return Api.put('/replies/' + encodeURIComponent(id), patch); },
  toggleReply(id) { return Api.put('/replies/' + encodeURIComponent(id) + '/toggle', {}); },
  deleteReply(id) { return Api.del('/replies/' + encodeURIComponent(id)); },
  installFlowBot(deviceId, data) { return Api.post('/devices/' + encodeURIComponent(deviceId) + '/flow-bot/install', data || {}); },

  // ------------------------------------------------------------ ai-rules ---

  // Rule AI dipakai utuh sebagai instruksi Gemini, bukan keyword yang
  // dicocokkan. Server menggabungkan semua rule aktif jadi satu instruksi.
  aiRules(deviceId) { return Api.get('/devices/' + encodeURIComponent(deviceId) + '/ai-rules'); },
  // Semua rule dari semua device, termasuk device terhapus (dengan sumber dan status).
  botRules(params) { return Api.get('/bot/rules' + qs(params)); },
  // Hapus permanen satu balasan bot dari riwayat (server menolak selain balasan bot).
  deleteBotReply(id) { return Api.post('/bot/history/' + encodeURIComponent(id) + '/delete', {}); },
  createAiRule(deviceId, data) { return Api.post('/devices/' + encodeURIComponent(deviceId) + '/ai-rules', data); },
  updateAiRule(id, data) { return Api.put('/ai-rules/' + encodeURIComponent(id), data); },
  toggleAiRule(id) { return Api.put('/ai-rules/' + encodeURIComponent(id) + '/toggle', {}); },
  deleteAiRule(id) { return Api.del('/ai-rules/' + encodeURIComponent(id)); },

  // Kunci Gemini milik user yang sedang login. TIDAK ada endpoint untuk
  // membaca kunci orang lain - kunci mengikuti session.
  saveGeminiKey(apiKey) { return Api.put('/auth/gemini-key', { api_key: apiKey }); },
  clearGeminiKey() { return Api.put('/auth/gemini-key', { clear: true }); },
  revealGeminiKey(password) { return Api.post('/auth/gemini-key/reveal', { password: password }); },

  // Daftar user aktif, untuk dropdown pemilik device. Admin saja, dan
  // tidak pernah memuat api_token maupun kunci Gemini milik siapa pun.
  users() { return Api.get('/users'); },

  // ------------------------------------------------------- kelola user -----
  accounts() { return Api.get('/accounts'); },
  createAccount(data) { return Api.post('/accounts', data); },
  updateAccount(id, data) { return Api.put('/accounts/' + encodeURIComponent(id), data); },
  deleteAccount(id) { return Api.del('/accounts/' + encodeURIComponent(id)); },
  pindahPemilik(id, ke) { return Api.post('/accounts/' + encodeURIComponent(id) + '/pindah-pemilik', { ke: Number(ke) }); },

  // ------------------------------------------------------------ messages ---

  messages(params) { return Api.get('/messages' + qs(params)); },
  messageStats(params) { return Api.get('/messages/stats' + qs(params)); },

  // ------------------------------------------------------------ contacts ---

  contacts(params) { return Api.get('/contacts' + qs(params)); },
  updateContact(id, patch) { return Api.put('/contacts/' + encodeURIComponent(id), patch); },
  contactStats() { return Api.get('/contacts/stats'); },
  createContact(data) { return Api.post('/contacts', data); },
  contactCategories() { return Api.get('/contacts/categories'); },
  createContactCategory(label) { return Api.post('/contacts/categories', { label: label }); },
  deleteContact(id) { return Api.del('/contacts/' + encodeURIComponent(id)); },

  // ---------------------------------------------------------------- send ---

  sendMessage(data) { return Api.post('/send-message', data); },
  queue(params) { return Api.get('/queue' + qs(params)); },
  queueStats(params) { return Api.get('/queue/stats' + qs(params)); },

  // -------------------------------------------------------- WA SCHEDULE ---

  schedules(params) { return Api.get('/schedules' + qs(params)); },
  scheduleStats() { return Api.get('/schedules/stats'); },

  createSchedule(data) { return Api.post('/schedules', data); },

  /**
   * Periksa file import TANPA menyimpan.
   *
   * Preview adalah langkah yang dipakai user sebelum menekan Simpan. Kalau
   * endpoint ini menulis, satu klik salah sudah menjadwalkan ratusan pesan.
   */
  previewScheduleImport(data) { return Api.post('/schedules/preview', data); },

  importSchedules(data) { return Api.post('/schedules/import', data); },
  updateSchedule(id, patch) { return Api.put('/schedules/' + encodeURIComponent(id), patch); },
  cancelSchedule(id) { return Api.post('/schedules/' + encodeURIComponent(id) + '/cancel', {}); },
  cancelScheduleBatch(code) {
    return Api.post('/schedules/batch/' + encodeURIComponent(code) + '/cancel', {});
  },
  deleteSchedule(id) { return Api.del('/schedules/' + encodeURIComponent(id)); },

  // ------------------------------------------------------------ template ---

  templates(params) { return Api.get('/templates' + qs(params)); },
  /** Daftar ringkas untuk dropdown di halaman kirim - tanpa body. */
  templatePicker() { return Api.get('/templates/picker'); },
  template(id) { return Api.get('/templates/' + encodeURIComponent(id)); },
  createTemplate(data) { return Api.post('/templates', data); },
  updateTemplate(id, patch) {
    return Api.put('/templates/' + encodeURIComponent(id), patch);
  },
  deleteTemplate(id) { return Api.del('/templates/' + encodeURIComponent(id)); },
  /** Pratinjau hasil render. Tidak menulis apa pun. */
  previewTemplate(data) { return Api.post('/templates/preview', data); },

  // ------------------------------------------------------------ settings ---

  settings() { return Api.get('/settings'); },
  updateSettings(patch) { return Api.put('/settings', patch); },
  rotateGatewayToken() { return Api.post('/settings/rotate-gateway-token', {}); },
  revealGatewayToken(password) { return Api.post('/settings/gateway-token/reveal', { password: password }); },
  revealAccountApiToken(password) { return Api.post('/settings/account-api-token/reveal', { password: password }); },

  // --------------------------------------------------------------- audit ---

  auditLogs(params) { return Api.get('/audit-logs' + qs(params)); },

  // ----------------------------------------------------------- dashboard ---

  summary() { return Api.get('/dashboard/summary'); },
  // Ringkasan halaman Home: satu bagian per menu.
  homeOverview() { return Api.get('/home/overview'); },
  chatVolume(range) { return Api.get('/home/chat-volume' + qs({ range: range || 'day' })); },

  // ------------------------------------------------------------- servers ---

  servers() { return Api.get('/servers'); },
  createServer(data) { return Api.post('/servers', data); },
  updateServer(id, data) { return Api.put('/servers/' + encodeURIComponent(id), data); },
  activateServer(id) { return Api.post('/servers/' + encodeURIComponent(id) + '/activate', {}); },
  deleteServer(id) { return Api.del('/servers/' + encodeURIComponent(id)); },
  testServerConnection(host, port) {
    return Api.post('/servers/test-connection', { host: host, port: port });
  },

  // ------------------------------------------------------------- blast ---

  blastStats() { return Api.get('/blast/stats'); },
  blastOwners() { return Api.get('/blast/owners'); },
  addBlastOwner(phone) { return Api.post('/blast/owners', { phone: phone }); },
  selectBlastOwner(phone) { return Api.put('/blast/owners/selected', { phone: phone }); },
  blastCampaigns(params) { return Api.get('/blast/campaigns' + qs(params)); },
  createBlastCampaign(data) { return Api.post('/blast/campaigns', data); },
  cancelBlastCampaign(id) { return Api.post('/blast/campaigns/' + encodeURIComponent(id) + '/cancel', {}); },
  blastRecipients(campaignId, params) {
    return Api.get('/blast/campaigns/' + encodeURIComponent(campaignId) + '/recipients' + qs(params));
  },
  blastFeedbacks(params) { return Api.get('/blast/feedbacks' + qs(params)); },
  forwardBlastFeedback(recipientId, body) {
    return Api.post('/blast/feedbacks/' + encodeURIComponent(recipientId) + '/forward', body || {});
  },

  // --------------------------------------------------- sessions backup ---

  sessionBackups(params) { return Api.get('/sessions/backups' + qs(params)); },
  requestSessionBackup(deviceCode) { return Api.post('/sessions/backups', { device_code: deviceCode }); },
  restoreSession(deviceCode, zipBase64) { return Api.post('/sessions/restore', { device_code: deviceCode, zip_base64: zipBase64 }); },
  sessionCommandStatus(cmdId) { return Api.get('/sessions/commands/' + encodeURIComponent(cmdId)); },

  // --------------------------------------------------- billing / paywuz ---

  billingConfig() { return Api.get('/billing/config'); },
  createInvoice(plan, method) { return Api.post('/billing/create', { plan: plan, payment_method: method || 'QRIS' }); },
  invoiceStatus(orderId) { return Api.get('/billing/status/' + encodeURIComponent(orderId)); },
  billingHistory() { return Api.get('/billing/history'); },

  // -------------------------------------------------- app customizer ---

  appCustomizer() { return Api.get('/app/customizer'); },
  uploadAppBanner(file) {
    const formData = new FormData();
    formData.append('banner', file);
    const headers = {};
    if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
    return fetch(API_BASE + '/app/customizer/banner', {
      method: 'POST',
      headers: headers,
      body: formData,
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok || !json.success) {
          throw new ApiError((json && json.error) || 'Gagal mengunggah banner', res.status, json && json.meta);
        }
        return json.data;
      });
    });
  },
  resetAppBanner() { return Api.del('/app/customizer/banner'); },
  updateAppMenu(route, title, color, iconFile) {
    const formData = new FormData();
    formData.append('route', route);
    if (title) formData.append('title', title);
    if (color) formData.append('color', color);
    if (iconFile) formData.append('icon', iconFile);
    const headers = {};
    if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
    return fetch(API_BASE + '/app/customizer/menu', {
      method: 'POST',
      headers: headers,
      body: formData,
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok || !json.success) {
          throw new ApiError((json && json.error) || 'Gagal memperbarui menu', res.status, json && json.meta);
        }
        return json.data;
      });
    });
  },
  resetAppMenu(route) { return Api.post('/app/customizer/menu/reset', { route: route || '' }); },
  saveAppVersionSettings(data) { return Api.post('/app/customizer/version', data); },
  saveAppAnnouncement(data, imageFile) {
    const formData = new FormData();
    formData.append('enabled', data.enabled ? '1' : '0');
    if (data.title) formData.append('title', data.title);
    if (data.message) formData.append('message', data.message);
    if (data.btn_text) formData.append('btn_text', data.btn_text);
    if (data.btn_url) formData.append('btn_url', data.btn_url);
    if (imageFile) formData.append('image', imageFile);

    const headers = {};
    if (csrfToken) headers['X-CSRF-Token'] = csrfToken;

    return fetch(API_BASE + '/app/customizer/announcement', {
      method: 'POST',
      headers: headers,
      body: formData,
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok || !json.success) {
          throw new ApiError((json && json.error) || 'Gagal menyimpan pop-up pengumuman', res.status, json && json.meta);
        }
        return json.data;
      });
    });
  },
  deleteAppAnnouncementImage() { return Api.del('/app/customizer/announcement/image'); },
  saveAppMaintenance(data) { return Api.post('/app/customizer/maintenance', data); },
  saveAppOnboarding(data) { return Api.post('/app/customizer/onboarding', data); }
};
