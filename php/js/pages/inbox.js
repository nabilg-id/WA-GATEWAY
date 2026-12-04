'use strict';

function esc(s) {
  return String(s == null ? '' : s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

const PageInbox = {
  title: 'Inbox Chat',
  subtitle: 'Pantau dan balas percakapan WhatsApp secara langsung',
  _pollTimer: null,
  _searchTimer: null,
  _activeChat: null,
  _chats: [],
  _devices: [],
  _campaigns: [],
  _sending: false,

  render() {
    const user = typeof WagwStore !== 'undefined' ? WagwStore.user : null;
    if (!user || (user.role !== 'superadmin' && window._inboxEnabledForUsers !== true)) {
      const denied = el('div', { class: 'card' });
      denied.innerHTML =
        '<div class="card-body" style="text-align:center;padding:32px;">' +
        '<h3>Akses Ditolak</h3>' +
        '<p class="muted" style="margin-top:6px;">Halaman Inbox Chat hanya tersedia untuk Superadmin.</p>' +
        '</div>';
      return { node: denied, mount: function () {} };
    }

    const wrap = el('div', { class: 'inbox-page' });
    wrap.innerHTML =
      '<div class="card inbox-topbar" style="border-radius:14px;border:1px solid var(--border,#e2e8f0);box-shadow:0 4px 20px rgba(15,23,42,0.04);">' +
        '<div class="card-body inbox-topbar-row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;padding:14px 18px;align-items:end;">' +
          '<div class="inbox-filter-group" style="min-width:0;">' +
            '<label class="form-label" for="inbox-device-btn" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted,#64748b);margin-bottom:6px;">Device</label>' +
            '<button id="inbox-device-btn" class="form-input" type="button" style="width:100%;min-width:0;overflow:hidden;text-align:left;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:8px;border-radius:10px;padding:9px 12px;background:var(--bg-2,#f8fafc);border:1px solid var(--border,#cbd5e1);font-weight:500;transition:all .15s ease;">' +
              '<span id="inbox-device-btn-text" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Semua Device</span><span style="flex-shrink:0;opacity:0.6;font-size:11px;">▼</span>' +
            '</button>' +
            '<input type="hidden" id="inbox-device" value="" />' +
          '</div>' +
          '<div class="inbox-filter-group" style="min-width:0;">' +
            '<label class="form-label" for="inbox-campaign-btn" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted,#64748b);margin-bottom:6px;">Campaign / Broadcast</label>' +
            '<button id="inbox-campaign-btn" class="form-input" type="button" style="width:100%;min-width:0;overflow:hidden;text-align:left;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:8px;border-radius:10px;padding:9px 12px;background:var(--bg-2,#f8fafc);border:1px solid var(--border,#cbd5e1);font-weight:500;transition:all .15s ease;">' +
              '<span id="inbox-campaign-btn-text" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Semua Campaign</span><span style="flex-shrink:0;opacity:0.6;font-size:11px;">▼</span>' +
            '</button>' +
            '<input type="hidden" id="inbox-campaign" value="" />' +
          '</div>' +
          '<div class="inbox-filter-group inbox-search-group" style="min-width:0;">' +
            '<label class="form-label" for="inbox-search" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted,#64748b);margin-bottom:6px;">Cari Kontak / Nomor / Pesan</label>' +
            '<input id="inbox-search" class="form-input" type="search" placeholder="Ketik nama, nomor HP, atau isi pesan..." style="width:100%;min-width:0;box-sizing:border-box;border-radius:10px;padding:9px 12px;background:var(--bg-2,#f8fafc);border:1px solid var(--border,#cbd5e1);" />' +
          '</div>' +
        '</div>' +
      '</div>' +
      '<div class="inbox-shell" id="inbox-shell">' +
        '<aside class="inbox-list card" aria-label="Daftar Chat">' +
          '<div class="inbox-list-head">' +
            '<span>Percakapan</span>' +
            '<button id="inbox-refresh-btn" class="btn btn-sm btn-secondary" type="button">Muat Ulang</button>' +
          '</div>' +
          '<div class="inbox-list-body" id="inbox-chat-list">' +
            '<div class="inbox-empty">Memuat daftar chat...</div>' +
          '</div>' +
        '</aside>' +
        '<section class="inbox-room card" aria-label="Ruang Chat">' +
          '<div class="inbox-room-head" id="inbox-room-head">' +
            '<button id="inbox-back-btn" class="btn btn-sm btn-secondary inbox-back-btn" type="button">← Kembali</button>' +
            '<div class="inbox-room-peer">' +
              '<div class="inbox-room-name" id="inbox-room-name">Pilih percakapan</div>' +
              '<div class="inbox-room-sub" id="inbox-room-sub">Klik chat di sebelah kiri untuk mulai membalas</div>' +
            '</div>' +
          '</div>' +
          '<div class="inbox-messages" id="inbox-messages">' +
            '<div class="inbox-empty">Belum ada percakapan dipilih.</div>' +
          '</div>' +
          '<form class="inbox-composer" id="inbox-composer">' +
            '<textarea id="inbox-reply-input" class="form-input inbox-reply-input" rows="1" placeholder="Tulis balasan... (Enter untuk kirim, Shift+Enter baris baru)" disabled></textarea>' +
            '<button id="inbox-send-btn" class="btn btn-primary" type="submit" disabled>Kirim</button>' +
          '</form>' +
          '<div id="inbox-send-status" class="cell-sub" style="padding:0 14px 8px;display:none;font-size:11.5px;"></div>' +
        '</section>' +
      '</div>';

    const self = this;
    return {
      node: wrap,
      mount: function () {
        self._bind(wrap);
        self._loadFilters();
        self._loadChats();
        self._startPolling();
        return function () { self.unmount(); };
      }
    };
  },

  unmount() {
    if (this._pollTimer) {
      clearInterval(this._pollTimer);
      this._pollTimer = null;
    }
    if (this._searchTimer) {
      clearTimeout(this._searchTimer);
      this._searchTimer = null;
    }
  },

  _bind(wrap) {
    const self = this;
    const deviceSel = wrap.querySelector('#inbox-device');
    const campaignSel = wrap.querySelector('#inbox-campaign');
    const searchInput = wrap.querySelector('#inbox-search');
    const refreshBtn = wrap.querySelector('#inbox-refresh-btn');
    const backBtn = wrap.querySelector('#inbox-back-btn');
    const composer = wrap.querySelector('#inbox-composer');
    const replyInput = wrap.querySelector('#inbox-reply-input');

    if (deviceSel) {
      deviceSel.addEventListener('change', function () {
        self._loadChats();
      });
    }
    const devBtn = wrap.querySelector('#inbox-device-btn');
    if (devBtn) {
      devBtn.addEventListener('click', function () {
        self._openDeviceModal();
      });
    }
    const campBtn = wrap.querySelector('#inbox-campaign-btn');
    if (campBtn) {
      campBtn.addEventListener('click', function () {
        self._openCampaignModal();
      });
    }
    if (campaignSel) {
      campaignSel.addEventListener('change', function () {
        self._loadChats();
      });
    }
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        clearTimeout(self._searchTimer);
        self._searchTimer = setTimeout(function () {
          self._loadChats();
        }, 300);
      });
    }
    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        self._loadChats();
        if (self._activeChat) self._loadMessages(self._activeChat, true);
      });
    }
    if (backBtn) {
      backBtn.addEventListener('click', function () {
        const shell = $id('inbox-shell');
        if (shell) shell.classList.remove('is-room-open');
      });
    }
    if (replyInput) {
      replyInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
          e.preventDefault();
          self._sendReply();
        }
      });
    }
    if (composer) {
      composer.addEventListener('submit', function (e) {
        e.preventDefault();
        self._sendReply();
      });
    }
  },

  _startPolling() {
    const self = this;
    if (this._pollTimer) clearInterval(this._pollTimer);
    this._pollTimer = setInterval(function () {
      self._loadChats();
      if (self._activeChat) {
        self._loadMessages(self._activeChat, false);
      }
    }, 2500);
  },

  _deviceLabel(d) {
    const id = d.id || d.device_id || '';
    const name = d.name || ('Device #' + id);
    const phone = d.phone_number ? ' · ' + d.phone_number : '';
    const owner = d.owner_username ? ' · @' + d.owner_username : '';
    return name + phone + owner;
  },

  async _loadCampaigns(deviceId) {
    const campSel = $id('inbox-campaign');
    const campTxt = $id('inbox-campaign-btn-text');
    if (campSel) campSel.value = '';
    if (campTxt) campTxt.textContent = 'Semua Campaign';
    const qs = deviceId ? ('?device_id=' + encodeURIComponent(deviceId)) : '';
    const campRes = await Api.get('/inbox/campaigns' + qs).catch(function () { return null; });
    if (campRes) {
      const list = Array.isArray(campRes.items) ? campRes.items : (Array.isArray(campRes.campaigns) ? campRes.campaigns : (Array.isArray(campRes.data) ? campRes.data : []));
      this._campaigns = list;
      if (deviceId) {
        if (list.length === 0) {
          if (campTxt) campTxt.textContent = 'Belum membuat campaign';
        } else if (list.length === 1) {
          const c = list[0];
          const cid = String(c.id || c.campaign_id || '');
          if (campSel) campSel.value = cid;
          if (campTxt) campTxt.textContent = c.name || c.title || ('Campaign #' + cid);
        } else {
          if (campTxt) campTxt.textContent = 'Semua Campaign (' + list.length + ')';
        }
      }
    }
  },

  _openDeviceModal() {
    const self = this;
    const existing = $id('inboxDevicePickerModal');
    if (existing) existing.remove();

    const onEsc = function (e) {
      if (e.key === 'Escape') close();
    };
    const close = function () {
      document.removeEventListener('keydown', onEsc);
      const m = $id('inboxDevicePickerModal');
      if (m) m.remove();
    };
    document.addEventListener('keydown', onEsc);

    const modal = el('div', {
      id: 'inboxDevicePickerModal',
      style: 'position:fixed;inset:0;z-index:10050;background:rgba(15,23,42,0.55);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:16px;'
    });
    modal.addEventListener('click', function (e) {
      if (e.target && e.target.id === 'inboxDevicePickerModal') close();
    });

    const box = el('div', {
      style: 'background:var(--bg-card,#fff);color:var(--text,#111827);border-radius:14px;width:100%;max-width:560px;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 24px 60px rgba(0,0,0,0.3);overflow:hidden;'
    });
    box.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid var(--border,#e5e7eb);">' +
        '<strong style="font-size:15px;">Pilih Device</strong>' +
        '<button type="button" id="inboxDevModalClose" class="btn btn-sm btn-secondary">✕ Tutup</button>' +
      '</div>' +
      '<div style="padding:12px 16px;border-bottom:1px solid var(--border,#e5e7eb);display:flex;gap:8px;">' +
        '<input type="search" id="inboxDevModalSearch" class="form-input" placeholder="Cari nama device, nomor HP, atau @username..." style="flex:1;" />' +
        '<button type="button" id="inboxDevModalAll" class="btn btn-sm btn-secondary">Semua Device</button>' +
      '</div>' +
      '<div id="inboxDevModalList" style="padding:10px 16px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;"></div>';

    modal.appendChild(box);
    document.body.appendChild(modal);

    const searchEl = box.querySelector('#inboxDevModalSearch');
    const listEl = box.querySelector('#inboxDevModalList');
    const closeBtn = box.querySelector('#inboxDevModalClose');
    const allBtn = box.querySelector('#inboxDevModalAll');
    if (closeBtn) closeBtn.addEventListener('click', close);

    const selectDevice = async function (dev) {
      const devSel = $id('inbox-device');
      const btnTxt = $id('inbox-device-btn-text');
      const newId = dev ? String(dev.id) : '';
      if (devSel) devSel.value = newId;
      if (btnTxt) btnTxt.textContent = dev ? self._deviceLabel(dev) : 'Semua Device';
      close();
      await self._loadCampaigns(newId);
      self._loadChats();
    };

    if (allBtn) {
      allBtn.addEventListener('click', function () { selectDevice(null); });
    }

    const renderList = function (q) {
      const kw = String(q || '').trim().toLowerCase();
      const filtered = self._devices.filter(function (d) {
        if (!kw) return true;
        return self._deviceLabel(d).toLowerCase().indexOf(kw) !== -1;
      });
      if (!filtered.length) {
        listEl.innerHTML = '<div class="cell-sub" style="padding:16px;text-align:center;">Device tidak ditemukan.</div>';
        return;
      }
      listEl.innerHTML = '';
      filtered.forEach(function (d) {
        const isConn = d.status === 'connected';
        const row = el('button', {
          type: 'button',
          class: 'btn',
          style: 'display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;text-align:left;width:100%;border:1px solid var(--border,#e5e7eb);background:var(--bg-2,#f9fafb);border-radius:10px;'
        }, [
          el('div', { style: 'min-width:0;' }, [
            el('div', { style: 'font-weight:700;font-size:13px;', text: d.name || ('Device #' + d.id) }),
            el('div', { class: 'cell-sub mono', text: (d.phone_number || 'Belum tertaut') + (d.owner_username ? ' · @' + d.owner_username : '') })
          ]),
          el('span', {
            class: 'badge ' + (isConn ? 'badge-ok' : 'badge-muted'),
            text: isConn ? 'Connected' : (d.status || 'offline')
          })
        ]);
        row.addEventListener('click', function () { selectDevice(d); });
        listEl.appendChild(row);
      });
    };

    renderList('');
    if (searchEl) {
      searchEl.focus();
      searchEl.addEventListener('input', function () { renderList(searchEl.value); });
    }
  },

  _openCampaignModal() {
    const self = this;
    const existing = $id('inboxCampaignPickerModal');
    if (existing) existing.remove();

    const onEsc = function (e) {
      if (e.key === 'Escape') close();
    };
    const close = function () {
      document.removeEventListener('keydown', onEsc);
      const m = $id('inboxCampaignPickerModal');
      if (m) m.remove();
    };
    document.addEventListener('keydown', onEsc);

    const modal = el('div', {
      id: 'inboxCampaignPickerModal',
      style: 'position:fixed;inset:0;z-index:10050;background:rgba(15,23,42,0.55);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:16px;'
    });
    modal.addEventListener('click', function (e) {
      if (e.target && e.target.id === 'inboxCampaignPickerModal') close();
    });

    const box = el('div', {
      style: 'background:var(--bg-card,#fff);color:var(--text,#111827);border-radius:14px;width:100%;max-width:560px;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 24px 60px rgba(0,0,0,0.3);overflow:hidden;'
    });
    box.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid var(--border,#e5e7eb);">' +
        '<strong style="font-size:15px;">Pilih Campaign</strong>' +
        '<button type="button" id="inboxCampModalClose" class="btn btn-sm btn-secondary">✕ Tutup</button>' +
      '</div>' +
      '<div style="padding:12px 16px;border-bottom:1px solid var(--border,#e5e7eb);display:flex;gap:8px;">' +
        '<input type="search" id="inboxCampModalSearch" class="form-input" placeholder="Cari nama campaign, device, atau @username..." style="flex:1;" />' +
        '<button type="button" id="inboxCampModalAll" class="btn btn-sm btn-secondary">Semua Campaign</button>' +
      '</div>' +
      '<div id="inboxCampModalList" style="padding:10px 16px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;"></div>';

    modal.appendChild(box);
    document.body.appendChild(modal);

    const searchEl = box.querySelector('#inboxCampModalSearch');
    const listEl = box.querySelector('#inboxCampModalList');
    const closeBtn = box.querySelector('#inboxCampModalClose');
    const allBtn = box.querySelector('#inboxCampModalAll');
    if (closeBtn) closeBtn.addEventListener('click', close);

    const selectCampaign = function (c) {
      const campSel = $id('inbox-campaign');
      const btnTxt = $id('inbox-campaign-btn-text');
      const newId = c ? String(c.id || c.campaign_id || '') : '';
      const label = c ? (c.name || c.title || ('Campaign #' + newId)) : 'Semua Campaign';
      if (campSel) campSel.value = newId;
      if (btnTxt) btnTxt.textContent = label;

      // Sinkronkan device otomatis saat memilih campaign milik device tertentu
      if (c && (c.device_id || c.device_code)) {
        const devSel = $id('inbox-device');
        const devTxt = $id('inbox-device-btn-text');
        const matchedDev = self._devices.find(function (d) {
          return (c.device_id && String(d.id) === String(c.device_id)) ||
                 (c.device_code && d.device_code === c.device_code);
        });
        if (matchedDev) {
          if (devSel) devSel.value = String(matchedDev.id);
          if (devTxt) devTxt.textContent = self._deviceLabel(matchedDev);
        } else if (c.device_id) {
          if (devSel) devSel.value = String(c.device_id);
          if (devTxt) devTxt.textContent = c.device_name || ('Device #' + c.device_id);
        }
      }

      close();
      self._loadChats();
    };

    if (allBtn) {
      allBtn.addEventListener('click', function () { selectCampaign(null); });
    }

    const list = Array.isArray(self._campaigns) ? self._campaigns : [];
    const renderList = function (q) {
      const kw = String(q || '').trim().toLowerCase();
      const filtered = list.filter(function (c) {
        if (!kw) return true;
        const txt = [c.name, c.title, c.device_name, c.owner_username, c.id].filter(Boolean).join(' ').toLowerCase();
        return txt.indexOf(kw) !== -1;
      });
      if (!filtered.length) {
        listEl.innerHTML = '<div class="cell-sub" style="padding:16px;text-align:center;">Campaign tidak ditemukan.</div>';
        return;
      }
      listEl.innerHTML = '';
      filtered.forEach(function (c) {
        const id = c.id || c.campaign_id || '';
        const title = c.name || c.title || ('Campaign #' + id);
        const matchedDev = self._devices.find(function (d) {
          return (c.device_id && String(d.id) === String(c.device_id)) ||
                 (c.device_code && d.device_code === c.device_code);
        });
        const devName = matchedDev ? (matchedDev.name || ('Device #' + matchedDev.id)) : (c.device_name || c.device_code || '');
        const ownerName = matchedDev && matchedDev.owner_username ? matchedDev.owner_username : (c.owner_username || '');
        const sub = [devName ? ('Device: ' + devName) : '', ownerName ? ('@' + ownerName) : ''].filter(Boolean).join(' · ');
        const row = el('button', {
          type: 'button',
          class: 'btn',
          style: 'display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;text-align:left;width:100%;border:1px solid var(--border,#e5e7eb);background:var(--bg-2,#f9fafb);border-radius:10px;'
        }, [
          el('div', { style: 'min-width:0;' }, [
            el('div', { style: 'font-weight:700;font-size:13px;', text: title }),
            sub ? el('div', { class: 'cell-sub mono', text: sub }) : el('span')
          ]),
          el('span', { class: 'badge badge-muted', text: '#' + id })
        ]);
        row.addEventListener('click', function () { selectCampaign(c); });
        listEl.appendChild(row);
      });
    };

    renderList('');
    if (searchEl) {
      searchEl.focus();
      searchEl.addEventListener('input', function () { renderList(searchEl.value); });
    }
  },

  async _loadFilters() {
    try {
      const presetId = window._inboxPresetDeviceId || '';
      const devRes = await Api.get('/inbox/devices').catch(function () { return null; });
      const devSel = $id('inbox-device');
      const btnTxt = $id('inbox-device-btn-text');
      if (devRes) {
        const list = Array.isArray(devRes.items) ? devRes.items : (Array.isArray(devRes.devices) ? devRes.devices : (Array.isArray(devRes.data) ? devRes.data : []));
        this._devices = list;
        if (presetId && devSel) {
          devSel.value = presetId;
          window._inboxPresetDeviceId = '';
          const matched = list.find(function (d) { return String(d.id) === String(presetId); });
          if (matched && btnTxt) btnTxt.textContent = this._deviceLabel(matched);
        }
      }
      await this._loadCampaigns(devSel ? devSel.value : '');
      if (presetId) {
        this._loadChats();
      }
    } catch (e) {
      // Abaikan error filter awal agar daftar chat tetap bisa dimuat
    }
  },

  async _loadChats() {
    const listEl = $id('inbox-chat-list');
    if (!listEl) return;

    const params = new URLSearchParams();
    const deviceId = ($id('inbox-device') && $id('inbox-device').value) || '';
    const campaignId = ($id('inbox-campaign') && $id('inbox-campaign').value) || '';
    const q = ($id('inbox-search') && $id('inbox-search').value.trim()) || '';
    if (deviceId) params.set('device_id', deviceId);
    if (campaignId) params.set('campaign_id', campaignId);
    if (q) params.set('search', q);

    try {
      const qs = params.toString();
      const res = await Api.get('/inbox/chats' + (qs ? '?' + qs : ''));
      const chats = Array.isArray(res && res.items) ? res.items : (Array.isArray(res && res.chats) ? res.chats : (Array.isArray(res && res.data) ? res.data : []));
      this._chats = chats;
      this._renderChatList(chats);
    } catch (err) {
      listEl.innerHTML = '<div class="inbox-empty">Gagal memuat chat: ' + esc(err && err.message ? err.message : 'Unknown error') + '</div>';
    }
  },

  _renderChatList(chats) {
    const listEl = $id('inbox-chat-list');
    if (!listEl) return;
    const self = this;

    if (!chats.length) {
      listEl.innerHTML = '<div class="inbox-empty">Tidak ada percakapan ditemukan.</div>';
      return;
    }

    listEl.innerHTML = chats.map(function (c, idx) {
      const chatJid = c.chat_jid || c.remote_jid || '';
      const phone = c.sender_phone || c.phone || c.contact_phone || (chatJid ? chatJid.replace(/@.*/, '') : '');
      const name = c.chat_name || c.sender_name || c.contact_name || c.name || phone || 'Tanpa Nama';
      const devLabel = (c.device_name || c.device_code || 'Device #' + (c.device_id || '?')) + (c.owner_username ? ' (@' + c.owner_username + ')' : '');
      const preview = c.last_text || c.last_message || c.message || '';
      const time = self._formatTime(c.last_at || c.last_time || c.updated_at || c.created_at || '');
      const isActive = self._activeChat &&
        String(self._activeChat.chat_jid || self._activeChat.phone || '') === String(chatJid || phone) &&
        String(self._activeChat.device_id || '') === String(c.device_id || '');
      return (
        '<button type="button" class="inbox-chat-item' + (isActive ? ' is-active' : '') + '" data-chat-idx="' + idx + '">' +
          '<div class="inbox-chat-top">' +
            '<span class="inbox-chat-name">' + esc(name) + '</span>' +
            '<span class="inbox-chat-time">' + esc(time) + '</span>' +
          '</div>' +
          '<div class="inbox-chat-sub">' + esc(phone) + ' · ' + esc(devLabel) + '</div>' +
          '<div class="inbox-chat-preview">' + esc(preview) + '</div>' +
        '</button>'
      );
    }).join('');

    listEl.querySelectorAll('.inbox-chat-item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const idx = parseInt(btn.getAttribute('data-chat-idx'), 10);
        const chat = self._chats[idx];
        if (chat) self._openChat(chat);
      });
    });
  },

  _openChat(chat) {
    this._activeChat = chat;
    const shell = $id('inbox-shell');
    if (shell) shell.classList.add('is-room-open');

    const nameEl = $id('inbox-room-name');
    const subEl = $id('inbox-room-sub');
    const replyInput = $id('inbox-reply-input');
    const sendBtn = $id('inbox-send-btn');

    const chatJid = chat.chat_jid || chat.remote_jid || '';
    const phone = chat.sender_phone || chat.phone || chat.contact_phone || (chatJid ? chatJid.replace(/@.*/, '') : '');
    const name = chat.chat_name || chat.sender_name || chat.contact_name || chat.name || phone || 'Tanpa Nama';
    const devLabel = (chat.device_name || chat.device_code || 'Device #' + (chat.device_id || '?')) + (chat.owner_username ? ' (@' + chat.owner_username + ')' : '');
    if (nameEl) nameEl.textContent = name;
    if (subEl) subEl.textContent = (phone || '-') + ' · via ' + devLabel;
    if (replyInput) {
      replyInput.disabled = false;
      replyInput.focus();
    }
    if (sendBtn) sendBtn.disabled = false;

    this._renderChatList(this._chats);
    this._loadMessages(chat, true);
  },

  async _loadMessages(chat, scrollToBottom) {
    const box = $id('inbox-messages');
    if (!box || !chat) return;

    const params = new URLSearchParams();
    const chatJid = chat.chat_jid || chat.remote_jid || (chat.sender_phone ? chat.sender_phone + '@s.whatsapp.net' : '') || (chat.phone ? chat.phone + '@s.whatsapp.net' : '');
    if (chat.device_id) params.set('device_id', chat.device_id);
    if (chatJid) params.set('chat_jid', chatJid);

    try {
      const res = await Api.get('/inbox/messages?' + params.toString());
      const msgs = Array.isArray(res && res.items) ? res.items : (Array.isArray(res && res.messages) ? res.messages : (Array.isArray(res && res.data) ? res.data : []));
      const wasAtBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 60;

      if (!msgs.length) {
        box.innerHTML = '<div class="inbox-empty">Belum ada pesan di percakapan ini.</div>';
        return;
      }

      const self = this;
      box.innerHTML = msgs.map(function (m) {
        const dir = (m.direction || m.type || '').toLowerCase() === 'out' || m.from_me ? 'out' : 'in';
        const text = m.message || m.body || m.text || '';
        const time = self._formatTime(m.created_at || m.timestamp || '');
        return (
          '<div class="inbox-msg-row inbox-msg-' + dir + '">' +
            '<div class="inbox-bubble inbox-bubble-' + dir + '">' +
              '<div class="inbox-bubble-text">' + esc(text).replace(/\n/g, '<br>') + '</div>' +
              '<div class="inbox-bubble-time">' + esc(time) + '</div>' +
            '</div>' +
          '</div>'
        );
      }).join('');

      if (scrollToBottom || wasAtBottom) {
        box.scrollTop = box.scrollHeight;
      }
    } catch (err) {
      if (scrollToBottom) {
        box.innerHTML = '<div class="inbox-empty">Gagal memuat pesan: ' + esc(err && err.message ? err.message : 'Unknown error') + '</div>';
      }
    }
  },

  async _sendReply() {
    if (this._sending || !this._activeChat) return;
    const input = $id('inbox-reply-input');
    const btn = $id('inbox-send-btn');
    if (!input) return;

    const text = input.value.trim();
    if (!text) return;

    const chat = this._activeChat;
    const chatJid = chat.chat_jid || chat.remote_jid || (chat.sender_phone ? chat.sender_phone + '@s.whatsapp.net' : '') || (chat.phone ? chat.phone + '@s.whatsapp.net' : '');
    this._sending = true;
    if (btn) btn.disabled = true;

    const statusEl = $id('inbox-send-status');
    if (statusEl) {
      statusEl.textContent = 'Mengirim pesan ke antrean VPS (±3-5 detik)...';
      statusEl.style.display = 'block';
    }
    try {
      await Api.post('/inbox/send', {
        device_id: chat.device_id || '',
        chat_jid: chatJid,
        text: text
      });
      input.value = '';
      if (statusEl) {
        statusEl.textContent = 'Masuk antrean! Menunggu dikirim oleh VPS (±3-5 detik)...';
      }
      const self = this;
      setTimeout(function () {
        if (statusEl) statusEl.style.display = 'none';
        if (self._activeChat) {
          self._loadMessages(self._activeChat, true);
          self._loadChats();
        }
      }, 3500);
      await this._loadMessages(this._activeChat, true);
      this._loadChats();
    } catch (err) {
      if (statusEl) statusEl.style.display = 'none';
      if (typeof Toast !== 'undefined') {
        Toast.error('Gagal mengirim pesan: ' + (err && err.message ? err.message : 'Unknown error'));
      }
    } finally {
      this._sending = false;
      if (btn) btn.disabled = false;
      input.focus();
    }
  },

  _formatTime(val) {
    if (!val) return '';
    const d = new Date(val);
    if (isNaN(d.getTime())) return String(val);
    return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
  }
};
