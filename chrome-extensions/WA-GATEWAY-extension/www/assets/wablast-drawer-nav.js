/**
 * WA Blast - Luxury Floating Window Controller & Anti-Ban Operational Suite
 * Enterprise Clean Architecture (Zero AI-Slop, Vector-Only Icons, Full Height Sizing)
 */
(() => {
  const ICONS = {
    blast: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>`,
    audience: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>`,
    template: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>`,
    filter: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>`,
    bot: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/><line x1="8" y1="16" x2="8.01" y2="16"/><line x1="16" y1="16" x2="16.01" y2="16"/></svg>`,
    reports: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>`,
    status: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>`,
    settings: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>`,
    sun: `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>`,
    moon: `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>`,
    shuffle: `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>`
  };

  const navItems = [
    { label: "Blast", hash: "#/side/blast", route: "/side/blast", icon: ICONS.blast },
    { label: "Campaign", hash: "#/side/campaign", route: "/side/campaign", icon: ICONS.reports },
    { label: "Contact Label", hash: "#/side/list", route: "/side/list", icon: ICONS.audience },
    { label: "Template", hash: "#/side/template", route: "/side/template", icon: ICONS.template },
    { label: "Auto Reply Bot", hash: "#/side/chatbot-autoreply", route: "/side/chatbot-autoreply", icon: ICONS.bot },
    { label: "Settings", hash: "#/side", route: "/side", icon: ICONS.settings }
  ];

  const API_BASE = "https://wablast.mikro.co.id/app/api.php";
  const DASHBOARD_URL = "https://wablast.mikro.co.id/app/index.html";

  function syncExtLangStorage(lang) {
    try {
      localStorage.setItem("wablast_ext_lang", lang);
      localStorage.setItem("wablast_lang", lang);
      if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
        chrome.storage.local.set({ wablast_ext_lang: lang });
      }
    } catch (e) {}
  }

  function getExtLang() {
    try {
      const mainRaw = localStorage.getItem("main");
      if (mainRaw) {
        const mainObj = JSON.parse(mainRaw);
        const loc = String(mainObj.locale || "").toLowerCase();
        const cty = String(mainObj.country || "").toUpperCase();
        if (loc.startsWith("en") || cty === "US") {
          syncExtLangStorage("en");
          return "en";
        }
        if (loc.startsWith("id") || cty === "ID") {
          syncExtLangStorage("id");
          return "id";
        }
      }
      const lbl = document.querySelector(".wa-lang-label, .q-page .q-select .q-field__native");
      if (lbl) {
        const txt = (lbl.textContent || "").toLowerCase();
        if (txt.includes("english") || txt.includes("(en)")) {
          syncExtLangStorage("en");
          return "en";
        }
        if (txt.includes("indonesia") || txt.includes("(id)")) {
          syncExtLangStorage("id");
          return "id";
        }
      }
      const saved = (localStorage.getItem("wablast_ext_lang") || localStorage.getItem("wablast_lang") || localStorage.getItem("lang") || localStorage.getItem("locale") || localStorage.getItem("wagw_lang") || "").toLowerCase();
      if (saved.startsWith("en")) return "en";
    } catch (e) {}
    return "id";
  }

  function refreshAllExtLangUI() {
    const isEn = getExtLang() === "en";
    const footerDesc = document.querySelector("#wablast-drawer-footer .wablast-footer-desc");
    if (footerDesc) {
      footerDesc.textContent = isEn
        ? "Available on Web Dashboard & Google Play Store."
        : "Tersedia versi Web Dashboard & Google Play Store.";
    }
    const footerLinks = document.querySelectorAll("#wablast-drawer-footer .wablast-footer-link-btn");
    if (footerLinks[0]) footerLinks[0].title = isEn ? "Open WA Blast Web Cloud Dashboard" : "Buka WA Blast Web Cloud Dashboard";
    if (footerLinks[1]) footerLinks[1].title = isEn ? "Download on Google Play Store" : "Download di Google Play Store";

    const closeBtn = document.getElementById("wablast-drawer-close-btn");
    if (closeBtn) closeBtn.title = isEn ? "Close Panel (Esc)" : "Tutup Jendela (Esc)";
    applyTheme(getTheme());

    const hub = document.getElementById("wablast-settings-hub");
    if (hub && typeof renderSettingsHubContent === "function") {
      renderSettingsHubContent(hub);
    }

    const oldBar = document.getElementById("wablast-spintax-bar");
    if (oldBar) oldBar.remove();
    document.querySelectorAll("textarea[data-wablast-wired]").forEach(ta => {
      delete ta.dataset.wablastWired;
    });
    if (typeof injectSpintaxToolbar === "function") {
      injectSpintaxToolbar();
    }
  }

  let _lastExtLang = getExtLang();
  syncExtLangStorage(_lastExtLang);
  setInterval(() => {
    const cur = getExtLang();
    if (cur !== _lastExtLang) {
      _lastExtLang = cur;
      refreshAllExtLangUI();
    }
  }, 400);
  const LANDING_URL = "https://wablast.mikro.co.id/";
  const CHECKOUT_URL = "https://wablast.mikro.co.id/app/checkout.php";
  const STORAGE_ACCOUNT_KEY = "wablast_license_account";

  function getLicenseAccount() {
    try {
      const raw = localStorage.getItem(STORAGE_ACCOUNT_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function normalizeLicenseAccount(raw) {
    if (!raw || !raw.token) return raw;
    const u = raw.user || raw;
    const subTier = raw.subscription_tier || u.subscription_tier || raw.tier || "demo";
    const isPro = typeof raw.is_pro === "boolean"
      ? raw.is_pro
      : (typeof u.is_pro === "boolean"
        ? u.is_pro
        : (subTier === "pro" || subTier === "lifetime" || u.role === "superadmin"));
    return {
      token: raw.token,
      is_pro: isPro,
      subscription_tier: subTier,
      subscription_until: raw.subscription_until ?? u.subscription_until ?? raw.expiry ?? null,
      user: {
        id: u.id || null,
        username: u.username || u.email || raw.username || "User",
        full_name: u.full_name || raw.full_name || u.username || "WA Blast User",
        phone: u.phone || raw.phone || "",
        role: u.role || raw.role || "admin"
      },
      last_verified: raw.last_verified || Date.now()
    };
  }

  function openExtAuthBridge({ action = "google", onConnected } = {}) {
    const extId = (typeof chrome !== "undefined" && chrome.runtime && chrome.runtime.id) ? chrome.runtime.id : "";
    const authUrl = `https://wablast.mikro.co.id/app/ext_auth.php?action=${encodeURIComponent(action)}&ext_id=${encodeURIComponent(extId)}&lang=${encodeURIComponent(getExtLang())}&v=${Date.now()}`;
    let popup = null;
    try {
      popup = window.open(authUrl, "wablast_ext_auth", "width=520,height=700,scrollbars=yes,resizable=yes");
    } catch (e) { }

    if (!popup) {
      if (typeof chrome !== "undefined" && chrome.tabs && chrome.tabs.create) {
        chrome.tabs.create({ url: authUrl });
      } else {
        window.open(authUrl, "_blank");
      }
    }

    let finished = false;
    const finishWith = (rawAcc) => {
      if (finished) return;
      finished = true;
      clearInterval(pollInterval);
      window.removeEventListener("message", onMsg);
      const acc = normalizeLicenseAccount(rawAcc);
      setLicenseAccount(acc);
      if (typeof onConnected === "function") onConnected(acc);
    };

    const onMsg = (ev) => {
      if (ev.origin !== "https://wablast.mikro.co.id" || !ev.data || ev.data.type !== "WABLAST_EXT_AUTH" || !ev.data.token) return;
      finishWith({ token: ev.data.token, user: ev.data.user || {} });
    };
    window.addEventListener("message", onMsg);

    let pollCount = 0;
    const pollInterval = setInterval(() => {
      pollCount++;
      if (pollCount > 120 || finished) {
        clearInterval(pollInterval);
        window.removeEventListener("message", onMsg);
        return;
      }
      const cur = getLicenseAccount();
      if (cur && cur.token) {
        finishWith(cur);
        return;
      }
      if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
        chrome.storage.local.get(STORAGE_ACCOUNT_KEY, (items) => {
          if (items && items[STORAGE_ACCOUNT_KEY] && items[STORAGE_ACCOUNT_KEY].token) {
            finishWith(items[STORAGE_ACCOUNT_KEY]);
          }
        });
      }
    }, 1000);
  }

  const ACTIVE_OWNER_KEY = "wablast_active_owner_id";
  const EXT_STORAGE_DATA_KEYS = [
    "campaigns",
    "collections",
    "wablast_templates_vault",
    "autoreplies",
    "greetings",
    "menus",
    "chatbot",
    "contacts",
    "orders",
    "products",
    "reminders"
  ];

  function getAccountOwnerKey(acc) {
    if (!acc) return "";
    const uid = acc.user?.id || acc.id || "";
    if (uid) return String(uid);
    return acc.token ? ("tok:" + String(acc.token).slice(0, 16)) : "";
  }

  function purgeAccountWorkspace() {
    return new Promise((resolve) => {
      try {
        const keepExact = new Set([
          STORAGE_ACCOUNT_KEY,
          ACTIVE_OWNER_KEY,
          "wablast_ext_lang",
          "wablast_lang",
          "wablast_theme",
          "wablast_fab_pos"
        ]);
        const keysToRemove = [];
        for (let i = 0; i < localStorage.length; i++) {
          const k = localStorage.key(i);
          if (!k) continue;
          if (keepExact.has(k) || k.startsWith("wablast_free_daily_usage_")) continue;
          if (k === "main") {
            try {
              const m = JSON.parse(localStorage.getItem("main") || "{}");
              localStorage.setItem("main", JSON.stringify({ locale: m.locale || "id-ID", country: m.country || "ID" }));
            } catch (e) {}
            continue;
          }
          keysToRemove.push(k);
        }
        keysToRemove.forEach((k) => localStorage.removeItem(k));
        if (typeof indexedDB !== "undefined") {
          ["localforage", "wablast", "wa-blast"].forEach((dbName) => {
            try { indexedDB.deleteDatabase(dbName); } catch (e) {}
          });
        }
      } catch (e) {}

      if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
        try {
          chrome.storage.local.remove(EXT_STORAGE_DATA_KEYS, () => resolve());
          return;
        } catch (e) {}
      }
      resolve();
    });
  }

  let _switchingOwner = false;
  async function ensureAccountIsolation(normalized) {
    const newOwner = getAccountOwnerKey(normalized);
    if (!newOwner || _switchingOwner) return;
    const prevOwner = localStorage.getItem(ACTIVE_OWNER_KEY) || "";
    if (prevOwner !== newOwner) {
      _switchingOwner = true;
      await purgeAccountWorkspace();
      localStorage.setItem(ACTIVE_OWNER_KEY, newOwner);
      localStorage.setItem(STORAGE_ACCOUNT_KEY, JSON.stringify(normalized));
      window.location.reload();
    }
  }

  function setLicenseAccount(accountData) {
    try {
      const normalized = normalizeLicenseAccount(accountData);
      const newOwner = getAccountOwnerKey(normalized);
      const prevOwner = localStorage.getItem(ACTIVE_OWNER_KEY) || "";
      localStorage.setItem(STORAGE_ACCOUNT_KEY, JSON.stringify(normalized));
      if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
        chrome.storage.local.set({ [STORAGE_ACCOUNT_KEY]: normalized });
      }
      syncExtensionSubscriptionStore(normalized);
      updateTopbarLicenseBadge();
      if (newOwner && prevOwner !== newOwner) {
        ensureAccountIsolation(normalized);
      }
    } catch (e) {
      console.error("[WABLAST] Failed to save account state:", e);
    }
  }

  function clearLicenseAccount(syncWebLogout = false) {
    try {
      localStorage.removeItem(STORAGE_ACCOUNT_KEY);
      localStorage.removeItem(ACTIVE_OWNER_KEY);
      if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
        chrome.storage.local.remove(STORAGE_ACCOUNT_KEY);
      }
      syncExtensionSubscriptionStore(null);
      updateTopbarLicenseBadge();
      if (syncWebLogout) {
        const logoutUrl = `https://wablast.mikro.co.id/app/ext_auth.php?action=logout&v=${Date.now()}`;
        try {
          fetch(logoutUrl, { method: "GET", mode: "no-cors", credentials: "include" }).catch(() => {});
        } catch (e) {}
      }
      purgeAccountWorkspace().then(() => {
        enforceAuthGate();
        setTimeout(() => { window.location.reload(); }, 120);
      });
    } catch (e) {
      console.error("[WABLAST] Failed to clear account state:", e);
    }
  }

  // Sinkronisasi otomatis dari background.js & web auth bridge
  if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.onChanged) {
    chrome.storage.onChanged.addListener((changes, areaName) => {
      if (areaName === "local" && changes[STORAGE_ACCOUNT_KEY]) {
        const newVal = changes[STORAGE_ACCOUNT_KEY].newValue;
        if (newVal && newVal.token) {
          try {
            const normalized = normalizeLicenseAccount(newVal);
            localStorage.setItem(STORAGE_ACCOUNT_KEY, JSON.stringify(normalized));
            syncExtensionSubscriptionStore(normalized);
            updateTopbarLicenseBadge();
            const gate = document.getElementById("wablast-full-auth-gate");
            if (gate) gate.remove();
            ensureAccountIsolation(normalized);
          } catch (e) { }
        } else if (!newVal) {
          try {
            localStorage.removeItem(STORAGE_ACCOUNT_KEY);
            localStorage.removeItem(ACTIVE_OWNER_KEY);
            syncExtensionSubscriptionStore(null);
            updateTopbarLicenseBadge();
            purgeAccountWorkspace().then(() => {
              enforceAuthGate();
              window.location.reload();
            });
          } catch (e) { }
        }
      }
    });
  }

  if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
    chrome.storage.local.get(STORAGE_ACCOUNT_KEY, (items) => {
      if (items && items[STORAGE_ACCOUNT_KEY] && items[STORAGE_ACCOUNT_KEY].token) {
        try {
          const normalized = normalizeLicenseAccount(items[STORAGE_ACCOUNT_KEY]);
          localStorage.setItem(STORAGE_ACCOUNT_KEY, JSON.stringify(normalized));
          syncExtensionSubscriptionStore(normalized);
          updateTopbarLicenseBadge();
          const gate = document.getElementById("wablast-full-auth-gate");
          if (gate) gate.remove();
          ensureAccountIsolation(normalized);
        } catch (e) { }
      }
    });
  }
  const _bootAcc = getLicenseAccount();
  if (_bootAcc && _bootAcc.token) {
    ensureAccountIsolation(_bootAcc);
  }

  function syncExtensionSubscriptionStore(data) {
    try {
      const rawSub = localStorage.getItem("subscription");
      const subObj = rawSub ? JSON.parse(rawSub) : {};

      if (data && data.is_pro) {
        const isLifetime = data.subscription_tier === "lifetime";
        subObj.package = isLifetime ? "lifetime" : "pro";
        subObj.status = "paid";
        subObj.duration = isLifetime ? "lifetime" : "yearly";
        subObj.phone = data.user?.phone || subObj.phone || "";
        subObj.name = data.user?.full_name || data.user?.username || subObj.name || "";
        subObj.payment_code = "WEB-" + (data.token ? data.token.slice(0, 10).toUpperCase() : "PRO");
        subObj.expired_date = data.subscription_until || "Lifetime Access";
        subObj.price = 0;
        subObj.discount = 0;
        subObj.currency = "idr";
        localStorage.setItem("subscription", JSON.stringify(subObj));
      } else if (subObj.payment_code && subObj.payment_code.startsWith("WEB-")) {
        subObj.status = "unpaid";
        subObj.package = "premium";
        localStorage.setItem("subscription", JSON.stringify(subObj));
      }
    } catch (err) {
      console.warn("[WABLAST] syncExtensionSubscriptionStore error:", err);
    }
  }

  async function callLicenseApi(payload) {
    const isEn = getExtLang() === "en";
    const url = `${API_BASE}/api/v1/auth/license-verify`;
    let res, data;
    try {
      res = await fetch(url, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          "Accept": "application/json"
        },
        body: JSON.stringify(payload)
      });
      data = await res.json();
    } catch (fetchErr) {
      throw new Error(isEn ? "Connection lost. Please try again or sign in via browser window." : "Koneksi terputus. Silakan coba lagi atau masuk lewat jendela browser.");
    }

    if (!res.ok || !data.success) {
      let msg = data.error?.message || data.error || data.message || (isEn ? "Failed to verify account. Please sign in again." : "Gagal memeriksa akun. Silakan masuk ulang.");
      if (typeof msg === "string" && (msg.includes("Imunify360") || msg.includes("bot-protection"))) {
        msg = isEn ? "Please click 'Sign in with Google' or 'Sign in with Username / Password' to continue." : "Silakan klik 'Login dengan Google' atau 'Masuk dengan Username / Password' untuk melanjutkan.";
      } else if (res.status === 401 && typeof msg === "string" && msg.includes("Anda harus login")) {
        msg = isEn ? "Your session has expired. Please sign in again." : "Sesi Anda telah berakhir. Silakan masuk kembali.";
      }
      throw new Error(msg);
    }
    return data.data;
  }

  // --- UNIFIED CLOUD API & NOTIFICATION HELPERS ---
  async function callCloudApi(endpoint, method = "GET", payload = null) {
    const isEn = getExtLang() === "en";
    const acc = getLicenseAccount();
    if (!acc || !acc.token) {
      showToast(isEn ? "Connect your website account in Settings first." : "Hubungkan akun website terlebih dahulu di Pengaturan.", "error");
      throw new Error(isEn ? "Website account not connected." : "Akun website belum terhubung.");
    }
    const cleanEndpoint = endpoint.startsWith("/") ? endpoint : "/" + endpoint;
    const sep = cleanEndpoint.includes("?") ? "&" : "?";
    const url = `${API_BASE}${cleanEndpoint}${sep}token=${encodeURIComponent(acc.token)}`;
    const opts = {
      method,
      headers: {
        "Accept": "application/json",
        "Authorization": `Bearer ${acc.token}`,
        "X-Extension-Key": acc.token
      }
    };
    if (payload && (method === "POST" || method === "PUT" || method === "PATCH")) {
      opts.headers["Content-Type"] = "application/json";
      opts.body = JSON.stringify(payload);
    }
    const res = await fetch(url, opts);
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.success === false) {
      const msg = data.error?.message || data.error || data.message || (isEn ? `Server request failed (${res.status})` : `Gagal menghubungi server (${res.status})`);
      throw new Error(msg);
    }
    return data.data !== undefined ? data.data : data;
  }
  window.__wablastCloudApi = callCloudApi;

  function showToast(message, type = "success") {
    let container = document.getElementById("wablast-toast-container");
    if (!container) {
      container = document.createElement("div");
      container.id = "wablast-toast-container";
      container.className = "wablast-toast-container";
      document.body.appendChild(container);
    }
    const toast = document.createElement("div");
    toast.className = `wablast-toast ${type}`;
    let icon = "✓";
    if (type === "error") icon = "✕";
    if (type === "info") icon = "ℹ";
    toast.innerHTML = `<span>${icon}</span><span>${message}</span>`;
    container.appendChild(toast);

    requestAnimationFrame(() => {
      toast.classList.add("show");
    });

    setTimeout(() => {
      toast.classList.remove("show");
      setTimeout(() => toast.remove(), 300);
    }, 3200);
  }

  function showModal({ title, contentHtml, onRender }) {
    const overlay = document.createElement("div");
    overlay.className = "wablast-modal-overlay";
    overlay.innerHTML = `
      <div class="wablast-modal-container">
        <div class="wablast-modal-header">
          <div class="wablast-modal-title">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>
            <span>${title}</span>
          </div>
          <button class="wablast-modal-close" title="${getExtLang() === "en" ? "Close" : "Tutup"}">✕</button>
        </div>
        <div class="wablast-modal-body">
          ${contentHtml}
        </div>
      </details>
    `;

    document.body.appendChild(overlay);

    const closeModal = () => {
      overlay.style.opacity = "0";
      setTimeout(() => overlay.remove(), 150);
    };

    overlay.querySelector(".wablast-modal-close").addEventListener("click", closeModal);
    overlay.addEventListener("click", (e) => {
      if (e.target === overlay) closeModal();
    });

    if (typeof onRender === "function") {
      onRender(overlay.querySelector(".wablast-modal-body"), closeModal);
    }

    return { close: closeModal };
  }

  async function openTemplatePickerModal(onSelect) {
    const isEn = getExtLang() === "en";
    showToast(isEn ? "Fetching templates from Cloud Website..." : "Mengambil template dari Cloud Website...", "info");
    try {
      const templates = await callCloudApi("/api/v1/templates");
      const list = Array.isArray(templates) ? templates : (templates?.items || []);
      if (!list.length) {
        showToast(isEn ? "No templates in Cloud yet. Create one on the Web Dashboard first!" : "Belum ada template di Cloud. Buat di Web Dashboard dulu!", "info");
        return;
      }

      showModal({
        title: isEn ? "Select Cloud Message Template" : "Pilih Template Pesan Cloud Website",
        contentHtml: `
          <input type="text" id="wablast-template-filter" class="wablast-modal-search" placeholder="${isEn ? "Search template title or content..." : "Cari judul atau isi template..."}" />
          <div id="wablast-template-cards-list" style="display:flex;flex-direction:column;gap:8px;max-height:360px;overflow-y:auto;margin-top:4px;"></div>
        `,
        onRender: (body, close) => {
          const listContainer = body.querySelector("#wablast-template-cards-list");
          const searchInput = body.querySelector("#wablast-template-filter");

          const renderCards = (filter = "") => {
            const f = filter.toLowerCase();
            const filtered = list.filter(t =>
              (t.title || t.name || "").toLowerCase().includes(f) ||
              (t.content || t.message || t.text || "").toLowerCase().includes(f)
            );

            if (!filtered.length) {
              listContainer.innerHTML = `<div style="text-align:center;padding:20px;font-size:12px;color:var(--wablast-text-sub);">${isEn ? "No matching templates found." : "Tidak ada template yang cocok."}</div>`;
              return;
            }

            const esc = (str) => String(str ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
            listContainer.innerHTML = filtered.map((t, idx) => {
              const title = esc(t.title || t.name || `Template #${idx + 1}`);
              const text = esc(t.content || t.message || t.text || "");
              const tag = esc(t.category || t.tag || "Web Cloud");
              return `
                <div class="wablast-template-card" data-idx="${idx}">
                  <div class="wablast-template-title-row">
                    <span class="wablast-template-name">${title}</span>
                    <span class="wablast-template-tag">${tag}</span>
                  </div>
                  <div class="wablast-template-text">${text}</div>
                </div>
              `;
            }).join("");

            listContainer.querySelectorAll(".wablast-template-card").forEach(card => {
              card.addEventListener("click", () => {
                const idx = parseInt(card.getAttribute("data-idx"), 10);
                const selected = filtered[idx];
                if (selected && typeof onSelect === "function") {
                  onSelect(selected);
                }
                close();
              });
            });
          };

          renderCards();
          searchInput.addEventListener("input", (e) => renderCards(e.target.value));
          setTimeout(() => searchInput.focus(), 100);
        }
      });
    } catch (err) {
      showToast(err.message || (isEn ? "Failed to load templates." : "Gagal memuat template."), "error");
    }
  }

  async function openContactPullAction() {
    const isEn = getExtLang() === "en";
    showToast(isEn ? "Fetching contacts from Cloud Website..." : "Mengambil kontak dari Cloud Website...", "info");
    try {
      const contacts = await callCloudApi("/api/v1/contacts/all");
      const list = Array.isArray(contacts) ? contacts : (contacts?.items || []);
      if (!list.length) {
        showToast(isEn ? "Cloud contact database is empty." : "Database kontak di Cloud masih kosong.", "info");
        return;
      }

      const textareas = document.querySelectorAll("textarea");
      const phoneTextarea = textareas.length > 1 ? textareas[0] : null;
      if (!phoneTextarea) {
        showToast(isEn ? "Broadcast phone field not found." : "Form nomor broadcast tidak ditemukan.", "error");
        return;
      }

      let skippedBlacklist = 0;
      const lines = list.filter(c => {
        if (c.is_blacklisted == 1 || c.is_blacklisted === true) {
          skippedBlacklist++;
          return false;
        }
        return true;
      }).map(c => {
        const phone = (c.phone || c.phone_number || "").replace(/[^0-9]/g, "");
        const name = (c.name || c.full_name || "").replace(/[\r\n,]/g, " ").trim();
        return name ? `${phone},${name}` : phone;
      }).filter(Boolean);

      phoneTextarea.value = lines.join("\n");
      phoneTextarea.dispatchEvent(new Event("input", { bubbles: true }));
      phoneTextarea.dispatchEvent(new Event("change", { bubbles: true }));

      const skipNote = skippedBlacklist > 0 ? (isEn ? ` (${skippedBlacklist} blacklisted skipped)` : ` (${skippedBlacklist} nomor blacklist dilewati)`) : "";
      showToast(isEn ? `Loaded ${lines.length} contacts!${skipNote}` : `Berhasil memuat ${lines.length} kontak!${skipNote}`, "success");
    } catch (err) {
      showToast(err.message || (isEn ? "Failed to fetch contacts." : "Gagal mengambil kontak."), "error");
    }
  }

  async function backupContactsToCloud() {
    const isEn = getExtLang() === "en";
    const textareas = document.querySelectorAll("textarea");
    const phoneTextarea = textareas.length > 1 ? textareas[0] : null;
    let numbers = [];

    if (phoneTextarea && phoneTextarea.value.trim()) {
      const lines = phoneTextarea.value.trim().split("\n");
      for (const line of lines) {
        const trimmed = line.trim();
        if (!trimmed || trimmed.toLowerCase().startsWith("phone")) continue;
        const parts = trimmed.replace(/[\t;]/g, ",").split(",");
        const p = parts[0].replace(/[^0-9]/g, "");
        if (p.length >= 8) {
          numbers.push({
            phone: p,
            name: parts.length > 1 ? parts.slice(1).join(" ").trim() : ""
          });
        }
      }
    }

    if (!numbers.length) {
      showToast(isEn ? "Broadcast number box is empty. Enter numbers to back up to Cloud." : "Kotak nomor broadcast kosong. Isi nomor untuk dibackup ke Cloud.", "error");
      return;
    }

    showToast(isEn ? `Uploading ${numbers.length} contacts to Cloud Website...` : `Mengunggah ${numbers.length} kontak ke Cloud Website...`, "info");
    try {
      const res = await callCloudApi("/api/v1/contacts/bulk", "POST", { contacts: numbers });
      const inserted = res?.imported || res?.count || numbers.length;
      showToast(isEn ? `Saved ${inserted} contacts to Cloud database!` : `Berhasil menyimpan ${inserted} kontak ke database Cloud!`, "success");
    } catch (err) {
      showToast(err.message || (isEn ? "Failed to back up contacts." : "Gagal backup kontak."), "error");
    }
  }

  async function recordBlastCampaignToCloud(overrideData = null) {
    const isEn = getExtLang() === "en";
    const acc = getLicenseAccount();
    if (!acc || !acc.token) return;

    let campaignName = overrideData?.name;
    let msgText = overrideData?.message;
    let recipients = overrideData?.recipients;

    if (!overrideData) {
      const textareas = document.querySelectorAll("textarea");
      const phoneTextarea = textareas.length > 1 ? textareas[0] : null;
      const msgTextarea = textareas.length > 1 ? textareas[textareas.length - 1] : textareas[0];

      msgText = msgTextarea ? msgTextarea.value.trim() : "";
      const rawPhones = phoneTextarea ? phoneTextarea.value.trim() : "";

      if (!rawPhones || !msgText) {
        showToast(isEn ? "Enter recipient numbers and broadcast message first." : "Isi nomor penerima dan pesan broadcast terlebih dahulu.", "error");
        return;
      }

      recipients = [];
      const lines = rawPhones.split("\n");
      for (const line of lines) {
        const trimmed = line.trim();
        if (!trimmed || trimmed.toLowerCase().startsWith("phone")) continue;
        const parts = trimmed.replace(/[\t;]/g, ",").split(",");
        const p = parts[0].replace(/[^0-9]/g, "");
        if (p.length >= 8) {
          recipients.push({
            phone: p,
            name: parts.length > 1 ? parts.slice(1).join(" ").trim() : "",
            status: "sent"
          });
        }
      }

      const now = new Date();
      const locTag = isEn ? "en-US" : "id-ID";
      const timeStr = now.toLocaleDateString(locTag, { day: "2-digit", month: "short" }) + " " + now.toLocaleTimeString(locTag, { hour: "2-digit", minute: "2-digit" });
      campaignName = `Blast Ext (${timeStr})`;
    }

    if (!recipients || !recipients.length) return;

    try {
      const payload = {
        name: campaignName,
        message: msgText,
        total_contacts: recipients.length,
        sent_count: recipients.length,
        failed_count: 0,
        recipients: recipients
      };

      await callCloudApi("/api/v1/blast/extension-report", "POST", payload);
      showToast(isEn ? `Broadcast logged to Web Dashboard & Mobile! (${recipients.length} contacts)` : `Broadcast dicatat ke Web Dashboard & Mobile! (${recipients.length} kontak)`, "success");
    } catch (err) {
      console.warn("[WABLAST] Failed to log broadcast to cloud:", err);
    }
  }

  function updateTopbarLicenseBadge() {
    const badge = document.getElementById("wablast-topbar-tier-badge");
    if (!badge) return;
    const acc = getLicenseAccount();
    if (acc && acc.is_pro) {
      if (acc.subscription_tier === "lifetime") {
        badge.textContent = "PRO LIFETIME";
        badge.className = "wablast-badge-pro wablast-badge-pro-gold";
      } else {
        badge.textContent = "PRO ACTIVE";
        badge.className = "wablast-badge-pro wablast-badge-pro-active";
      }
    } else {
      badge.textContent = "FREE EDITION";
      badge.className = "wablast-badge-pro";
    }
  }

  async function silentCheckLicense() {
    const acc = getLicenseAccount();
    if (!acc || !acc.token) return;
    const now = Date.now();
    if (acc.last_verified && now - acc.last_verified < 30 * 60 * 1000) {
      return;
    }
    try {
      const res = await callLicenseApi({ token: acc.token });
      res.last_verified = now;
      setLicenseAccount(res);
    } catch (e) {
      if (e.message && e.message.toLowerCase().includes("tidak valid")) {
        clearLicenseAccount();
      }
    }
  }

  function parseSpintax(text) {
    const spintaxRegex = /\{([^{}]+)\}/;
    let match;
    let result = text;
    while ((match = spintaxRegex.exec(result)) !== null) {
      const choices = match[1].split("|");
      const randomChoice = choices[Math.floor(Math.random() * choices.length)];
      result = result.replace(match[0], randomChoice);
    }
    return result;
  }

  function getTheme() {
    return localStorage.getItem("wablast_theme") || "light";
  }

  function applyTheme(theme) {
    document.documentElement.setAttribute("data-theme", theme);
    document.body.classList.toggle("wablast-dark", theme === "dark");

    const toggleBtn = document.getElementById("wablast-theme-toggle");
    if (toggleBtn) {
      const isDark = theme === "dark";
      const isEn = getExtLang() === "en";
      toggleBtn.innerHTML = `
        <span class="wablast-theme-icon">${isDark ? ICONS.sun : ICONS.moon}</span>
        <span class="wablast-theme-label">${isDark ? "Light" : "Dark"}</span>
      `;
      toggleBtn.title = isDark
        ? (isEn ? "Switch to Light Mode" : "Beralih ke Light Mode")
        : (isEn ? "Switch to Dark Mode" : "Beralih ke Dark Mode");
    }

    try {
      window.parent.postMessage({ event: "WABLAST_SET_THEME", theme }, "*");
    } catch (e) { }
  }

  function toggleTheme() {
    const current = getTheme();
    const next = current === "dark" ? "light" : "dark";
    localStorage.setItem("wablast_theme", next);
    applyTheme(next);
  }

  // Intercept and redirect any attempts to access legacy clone tips or local scraping
  function guardLegacyRoutes() {
    const currentHash = window.location.hash || "";
    if (currentHash.includes("blast-tips")) {
      window.location.hash = "#/side/blast";
    }
    if (currentHash.includes("upgrade")) {
      window.location.hash = "#/side";
    }
    if (currentHash.includes("side/integration") || currentHash.includes("integration")) {
      window.location.hash = "#/side";
    }
    if (currentHash.includes("side/contact")) {
      window.open("https://wacontact.mikro.co.id/", "_blank");
      window.location.hash = "#/side/blast";
    }
    if (currentHash.includes("popup")) {
      window.location.replace("popup.html");
    }
  }

  function injectDrawerFooter() {
    if (document.getElementById("wablast-drawer-footer")) return;
    const footer = document.createElement("div");
    footer.id = "wablast-drawer-footer";
    footer.className = "wablast-drawer-footer";
    const isEn = getExtLang() === "en";
    footer.innerHTML = `
      <div class="wablast-footer-card">
        <div class="wablast-footer-info">
          <div class="wablast-footer-title">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:#00a884;flex-shrink:0;"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
            <span>WA Blast Multi-Platform</span>
          </div>
          <p class="wablast-footer-desc">${isEn ? "Available on Web Dashboard & Google Play Store." : "Tersedia versi Web Dashboard & Google Play Store."}</p>
        </div>
        <div class="wablast-footer-actions">
          <a href="https://wablast.mikro.co.id/app/index.html" target="_blank" class="wablast-footer-link-btn" title="${isEn ? "Open WA Blast Web Cloud Dashboard" : "Buka WA Blast Web Cloud Dashboard"}">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1 4-10z"/></svg>
            <span>Web App</span>
          </a>
          <a href="https://play.google.com/store/apps/details?id=id.co.mikro.wablast&hl=en_US" target="_blank" class="wablast-footer-link-btn" title="${isEn ? "Download on Google Play Store" : "Download di Google Play Store"}">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="5 3 19 12 5 21 5 3"/><line x1="19" y1="12" x2="5" y2="12"/></svg>
            <span>Play Store</span>
          </a>
        </div>
      </details>
    `;
    document.body.appendChild(footer);
  }

  function injectDrawerNav() {
    guardLegacyRoutes();

    const currentHash = window.location.hash || "#/side";
    if (!currentHash.includes("/side")) return;

    injectDrawerFooter();

    // Purge any lingering hero banner or tips elements
    const legacyHero = document.getElementById("wablast-hero-banner");
    if (legacyHero) legacyHero.remove();

    let topbar = document.getElementById("wablast-drawer-topbar");
    if (!topbar) {
      topbar = document.createElement("div");
      topbar.id = "wablast-drawer-topbar";

      const logoUrl = chrome?.runtime?.getURL ? chrome.runtime.getURL("icons/icon-48x48.png") : "icons/icon-48x48.png";

      let pillsHtml = "";
      navItems.forEach(item => {
        pillsHtml += `<button class="wablast-nav-pill"${item.externalUrl ? ` data-external="${item.externalUrl}"` : ""} data-hash="${item.hash}"><span class="wablast-nav-icon">${item.icon}</span><span>${item.label}</span></button>`;
      });

      topbar.innerHTML = `
        <div class="wablast-brand-row">
          <div class="wablast-brand-left">
            <div class="wablast-logo-wrapper">
              <img src="${logoUrl}" class="wablast-brand-logo" alt="WA Blast" />
              <span class="wablast-logo-pulse"></span>
            </div>
            <div class="wablast-brand-meta">
              <div class="wablast-brand-title-wrap" style="padding-right:34px;">
                <span class="wablast-brand-title">WA Blast</span>
                <span class="wablast-badge-pro" id="wablast-topbar-tier-badge">FREE EDITION</span>
              </div>
              <span class="wablast-brand-sub">Enterprise Broadcast Suite</span>
            </div>
          </div>
          <div class="wablast-telemetry-chip">
            <span class="wablast-telemetry-dot"></span>
            <span>ENGINE ACTIVE • SAFE DELAY 5-10s</span>
          </div>
          <div class="wablast-top-actions">
            <button id="wablast-lang-toggle" class="wablast-theme-toggle" title="${getExtLang() === "en" ? "Switch Language (ID / EN)" : "Ganti Bahasa (ID / EN)"}">
              <span class="wablast-theme-label" style="font-weight:800;font-size:11px;">${getExtLang().toUpperCase()}</span>
            </button>
            <button id="wablast-theme-toggle" class="wablast-theme-toggle" title="${getExtLang() === "en" ? "Switch Theme Mode" : "Ganti Mode Tema"}">
              <span class="wablast-theme-icon">${ICONS.moon}</span>
              <span class="wablast-theme-label">Dark</span>
            </button>
            <button id="wablast-drawer-close-btn" class="wablast-close-btn" style="position:absolute;top:10px;right:10px;z-index:5;" title="${getExtLang() === "en" ? "Close Panel (Esc)" : "Tutup Jendela (Esc)"}">✕</button>
          </div>
        </div>
        <div class="wablast-nav-scroll" id="wablast-nav-scroll">
          ${pillsHtml}
        </div>
      `;

      document.body.prepend(topbar);

      const closeBtn = document.getElementById("wablast-drawer-close-btn");
      closeBtn.addEventListener("click", () => {
        try {
          window.parent.postMessage({ event: "WABLAST_CLOSE_DRAWER" }, "*");
        } catch (e) { }
      });

      const themeBtn = document.getElementById("wablast-theme-toggle");
      themeBtn.addEventListener("click", toggleTheme);

      const langBtn = document.getElementById("wablast-lang-toggle");
      if (langBtn) {
        langBtn.addEventListener("click", () => {
          const next = getExtLang() === "en" ? "id" : "en";
          syncExtLangStorage(next);
          try {
            const mainObj = JSON.parse(localStorage.getItem("main") || "{}");
            mainObj.locale = next === "en" ? "en-US" : "id-ID";
            mainObj.country = next === "en" ? "US" : "ID";
            localStorage.setItem("main", JSON.stringify(mainObj));
          } catch (e) {}
          const lbl = langBtn.querySelector(".wablast-theme-label");
          if (lbl) lbl.textContent = next.toUpperCase();
          _lastExtLang = next;
          refreshAllExtLangUI();
        });
      }

      const pills = topbar.querySelectorAll(".wablast-nav-pill");
      pills.forEach(pill => {
        pill.addEventListener("click", () => {
          const ext = pill.getAttribute("data-external");
          if (ext) {
            window.open(ext, "_blank");
            return;
          }
          const h = pill.getAttribute("data-hash");
          if (h) {
            window.location.hash = h;
            updateActivePill();
            injectSpintaxToolbar();
          }
        });
      });

      const scrollContainer = document.getElementById("wablast-nav-scroll");
      if (scrollContainer) {
        scrollContainer.addEventListener("wheel", (e) => {
          if (e.deltaY !== 0) {
            e.preventDefault();
            scrollContainer.scrollLeft += e.deltaY;
          }
        });
      }
    }

    applyTheme(getTheme());
    updateActivePill();
    updateTopbarLicenseBadge();
    silentCheckLicense();
    injectSpintaxToolbar();
  }

  function updateActivePill() {
    guardLegacyRoutes();
    const currentHash = window.location.hash || "#/side/blast";
    const pills = document.querySelectorAll(".wablast-nav-pill");
    pills.forEach(p => {
      const h = p.getAttribute("data-hash");
      // Pengaturan and Status & Profil map to #/side
      if (h === "#/side" && (currentHash === "#/side" || currentHash === "#/side/")) {
        p.classList.add("active");
        p.scrollIntoView({ behavior: "smooth", inline: "nearest", block: "nearest" });
      } else if (h !== "#/side" && currentHash.startsWith(h)) {
        p.classList.add("active");
        p.scrollIntoView({ behavior: "smooth", inline: "nearest", block: "nearest" });
      } else {
        p.classList.remove("active");
      }
    });

    injectSettingsHub();
    injectProfileReturnBar();
  }

  function renderSettingsHubContent(hub) {
    const acc = getLicenseAccount();
    const isEn = getExtLang() === "en";

    const accountCardHtml = acc ? `
      <!-- Account Card Logged-in -->
      <div class="wablast-account-card">
        <div class="wablast-account-header">
          <div class="wablast-account-title-row">
            <div class="wablast-account-badge-chip ${acc.is_pro ? (acc.subscription_tier === 'lifetime' ? 'gold' : 'green') : 'gray'}">
              <span class="wablast-pulse-dot ${acc.is_pro ? (acc.subscription_tier === 'lifetime' ? 'gold' : 'green') : 'gray'}"></span>
              <span>${acc.is_pro ? (acc.subscription_tier === 'lifetime' ? 'PRO LIFETIME' : 'PRO ACTIVE') : 'DEMO / FREE'}</span>
            </div>
            <span class="wablast-account-sync-tag">Universal License</span>
          </div>
          <span class="wablast-account-sub">${isEn ? "Connected to Web Dashboard & Mobile" : "Terhubung ke Website PHP & Mobile"}</span>
        </div>
        
        <div class="wablast-account-profile">
          <div class="wablast-account-avatar">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          </div>
          <div class="wablast-account-info">
            <div class="wablast-account-name">${acc.user?.full_name || acc.user?.username || (isEn ? 'WA Blast User' : 'Pengguna WA Blast')}</div>
            <div class="wablast-account-detail">
              <span>@${acc.user?.username || ''}</span>
              ${acc.user?.phone ? `<span> • ${acc.user.phone}</span>` : ""}
            </div>
            <div class="wablast-account-expiry">
              ${acc.is_pro
        ? (acc.subscription_tier === 'lifetime'
          ? (isEn ? '✨ Lifetime Access (Lifetime Pro)' : '✨ Akses Seumur Hidup (Lifetime Pro)')
          : (isEn ? `Valid until: ${acc.subscription_until ? acc.subscription_until.slice(0, 10) : 'Active'}` : `Masa aktif: s/d ${acc.subscription_until ? acc.subscription_until.slice(0, 10) : 'Aktif'}`))
        : (isEn ? 'Status: Free / Demo Account' : 'Status: Akun Free / Demo')}
            </div>
          </div>
        </div>

        <div id="wablast-account-alert" class="wablast-account-alert" style="display:none;"></div>

        <div class="wablast-account-actions">
          <div class="wablast-account-action-row">
            <button id="wablast-refresh-license-btn" class="wablast-btn-secondary" title="${isEn ? "Re-check license status" : "Cek ulang status jika baru saja bayar di website"}">
              🔄 Refresh
            </button>
            <a href="${CHECKOUT_URL}" target="_blank" class="wablast-btn-upgrade" title="${isEn ? "Buy or renew Pro license" : "Beli atau perpanjang lisensi Pro"}">
              ${isEn ? "⚡ Buy PRO ↗" : "⚡ Beli PRO ↗"}
            </a>
            <button id="wablast-logout-license-btn" class="wablast-btn-danger" title="${isEn ? "Sign out" : "Keluar dari akun"}">
              ${isEn ? "Logout" : "Keluar"}
            </button>
          </div>
        </div>
      </div>
    ` : `
      <!-- Account Card Logged-out -->
      <div class="wablast-account-card">
        <div class="wablast-account-header">
          <div class="wablast-account-title-row">
            <div class="wablast-account-badge-chip blue">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <span>${isEn ? "SIGN IN" : "MASUK KE AKUN"}</span>
            </div>
            <span class="wablast-account-sync-tag">Web • WA Web • Mobile</span>
          </div>
          <div class="wablast-account-main-title">${isEn ? "Sign in to WA Blast Account" : "Masuk ke Akun WA Blast"}</div>
          <p class="wablast-account-desc">
            ${isEn ? "Use 1 account across all devices. Your PRO plan activates automatically here!" : "Gunakan 1 akun yang sama untuk semua perangkat. Paket PRO Anda otomatis aktif di sini!"}
          </p>
        </div>

        <div id="wablast-account-alert" class="wablast-account-alert" style="display:none;"></div>

        <button type="button" id="wablast-google-bridge-btn" class="wablast-btn-secondary full-width" style="margin-bottom:10px;display:flex;align-items:center;justify-content:center;gap:8px;font-weight:600;">
          <svg width="16" height="16" viewBox="0 0 24 24"><path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.3-1.5 3.8-5.5 3.8-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.4 14.6 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.9 9.1-9.3 0-.6-.1-1.1-.2-1.5H12z"/></svg>
          <span>${isEn ? "Register / Login with Google" : "Daftar / Login dengan Google"}</span>
        </button>

        <button type="button" id="wablast-web-bridge-btn" class="wablast-btn-primary full-width" style="display:flex;align-items:center;justify-content:center;gap:8px;font-weight:600;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
          <span>${isEn ? "Sign in with Username / Password" : "Masuk dengan Username / Password"}</span>
        </button>

        <div class="wablast-account-footer-links">
          <button type="button" id="wablast-hub-register-btn" class="wablast-link-highlight" style="background:none;border:none;padding:0;cursor:pointer;font:inherit;">
            ${isEn ? "Register with Google" : "Daftar Dengan Google"}
          </button>
          <a href="${DASHBOARD_URL}" target="_blank" class="wablast-link-dim">
            ${isEn ? "Open Web Dashboard ↗" : "Buka Web Dashboard ↗"}
          </a>
        </div>
      </details>
    `;

    hub.innerHTML = `
      ${accountCardHtml}

      ${(acc && !acc.is_pro) ? `
      <div class="wablast-hub-card" style="border-color:rgba(245,158,11,0.35);background:rgba(245,158,11,0.06);">
        <div class="wablast-hub-header" style="border-bottom-color:rgba(245,158,11,0.2);">
          <div class="wablast-hub-title-row">
            <div class="wablast-hub-badge" style="background:rgba(245,158,11,0.15);color:#d97706;">${isEn ? "FREE / DEMO PLAN" : "PAKET FREE / DEMO"}</div>
            <span class="wablast-hub-tag-mini">${isEn ? "Limited Quota" : "Kuota Terbatas"}</span>
          </div>
          <span class="wablast-hub-subtitle">${isEn ? "You are on the Free plan. Daily blast & cloud sync limits apply. Upgrade to PRO via Web Checkout to unlock unlimited features." : "Anda menggunakan paket Free. Berlaku batas kuota blast harian & fitur terbatas. Upgrade ke PRO via Web Checkout untuk membuka semua fitur."}</span>
        </div>
        <a href="${CHECKOUT_URL}" target="_blank" class="wablast-btn-upgrade" style="text-align:center;display:block;text-decoration:none;padding:8px 12px;border-radius:8px;font-weight:700;">
          ${isEn ? "⚡ Upgrade to PRO via Checkout ↗" : "⚡ Upgrade ke PRO via Checkout ↗"}
        </a>
      </div>
      ` : ""}

      ${(acc && acc.is_pro) ? `
      <!-- Satu Sistem Ekosistem (Cloud Sync) Bento Card -->
      <div class="wablast-hub-card wablast-sync-card">
        <div class="wablast-hub-header">
          <div class="wablast-hub-title-row">
            <div class="wablast-hub-badge cloud">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>
              <span>${isEn ? "UNIFIED ECOSYSTEM" : "SATU SISTEM EKOSISTEM"}</span>
            </div>
            <span class="wablast-hub-tag-mini green">Real-Time Sync</span>
          </div>
          <span class="wablast-hub-subtitle">${isEn ? "Sync Contacts, Templates, & Broadcast History across Web & Mobile" : "Sinkronisasi Kontak, Template, & Riwayat Broadcast ke Website & Mobile"}</span>
        </div>
        <div class="wablast-sync-grid">
          <div class="wablast-sync-action-box">
            <div class="wablast-sync-box-info">
              <div class="wablast-sync-box-title">${getExtLang() === "en" ? "📥 Pull Cloud Contacts" : "📥 Tarik Kontak Cloud"}</div>
              <div class="wablast-sync-box-desc">${getExtLang() === "en" ? "Fetch saved contacts from the website database to use directly for extension broadcasts." : "Ambil kontak tersimpan dari database website untuk langsung dipakai broadcast di ekstensi."}</div>
            </div>
            <button id="wablast-hub-pull-contacts-btn" class="wablast-sync-btn">${getExtLang() === "en" ? "Pull Contacts" : "Tarik Kontak"}</button>
          </div>
          <div class="wablast-sync-action-box">
            <div class="wablast-sync-box-info">
              <div class="wablast-sync-box-title">${getExtLang() === "en" ? "📤 Backup Contacts to Cloud" : "📤 Backup Kontak ke Cloud"}</div>
              <div class="wablast-sync-box-desc">${getExtLang() === "en" ? "Upload saved or scraped contacts from the extension directly to the website database." : "Upload kontak tersimpan / hasil scraping ekstensi langsung ke database kontak website."}</div>
            </div>
            <button id="wablast-hub-push-contacts-btn" class="wablast-sync-btn secondary">${getExtLang() === "en" ? "Backup to Cloud" : "Backup ke Cloud"}</button>
          </div>
          <div class="wablast-sync-action-box">
            <div class="wablast-sync-box-info">
              <div class="wablast-sync-box-title">${getExtLang() === "en" ? "📝 Web Message Templates" : "📝 Template Pesan Web"}</div>
              <div class="wablast-sync-box-desc">${getExtLang() === "en" ? "Access and use broadcast message templates created on the website." : "Akses dan gunakan koleksi template pesan broadcast yang dibuat di website."}</div>
            </div>
            <button id="wablast-hub-pick-template-btn" class="wablast-sync-btn secondary">${getExtLang() === "en" ? "Choose Template" : "Pilih Template"}</button>
          </div>
          <div class="wablast-sync-action-box">
            <div class="wablast-sync-box-info">
              <div class="wablast-sync-box-title">${getExtLang() === "en" ? "📊 Reports & Analytics" : "📊 Laporan & Analytics"}</div>
              <div class="wablast-sync-box-desc">${getExtLang() === "en" ? "All extension broadcasts are automatically logged and viewable on the web & mobile dashboard." : "Semua broadcast ekstensi otomatis tercatat dan dapat dilihat di dashboard website & mobile."}</div>
            </div>
            <a href="https://wablast.mikro.co.id/app/app.html#/laporan" target="_blank" class="wablast-sync-btn outline">${getExtLang() === "en" ? "Open Web Reports ↗" : "Buka Web Reports ↗"}</a>
          </div>
        </div>
      </div>
      ` : ""}

      <!-- 1. Featured Card: Fitur Lebih Lengkap & Advanced (Web Cloud Dashboard) -->
      <a href="${DASHBOARD_URL}" target="_blank" class="wablast-advanced-card" id="wablast-advanced-web-btn" title="${getExtLang() === "en" ? "Open WA Blast Web Cloud Dashboard" : "Buka WA Blast Web Cloud Dashboard"}">
        <div class="wablast-advanced-badge-row">
          <div class="wablast-advanced-badge">
            <span class="wablast-pulse-dot"></span>
            <span>${getExtLang() === "en" ? "FULL & ADVANCED FEATURES" : "FITUR LENGKAP & ADVANCED"}</span>
          </div>
          <span class="wablast-advanced-chip">Web Cloud</span>
        </div>
        <div class="wablast-advanced-body">
          <div class="wablast-advanced-title">
            <span>WA Blast Web Dashboard</span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
          </div>
          <p class="wablast-advanced-desc">
            ${getExtLang() === "en" ? "Want to blast thousands of contacts without keeping your laptop on 24/7? Use our cloud server: multi-device, webhook API, and auto-schedule!" : "Mau blast ribuan kontak tanpa buka laptop 24 jam? Gunakan cloud server kami: multi-device, webhook API, dan schedule otomatis!"}
          </p>
        </div>
        <div class="wablast-advanced-footer">
          <span class="wablast-advanced-url">https://wablast.mikro.co.id/app/index.html</span>
          <span class="wablast-advanced-cta-btn">${getExtLang() === "en" ? "Open Dashboard ↗" : "Buka Dashboard ↗"}</span>
        </div>
      </a>

      <!-- 2. Other Apps & Tools Hub Card -->
      <div class="wablast-hub-card">
        <div class="wablast-hub-header">
          <div class="wablast-hub-title-row">
            <div class="wablast-hub-badge">OTHER APPS & TOOLS</div>
            <span class="wablast-hub-tag-mini">${getExtLang() === "en" ? "Ecosystem" : "Ekosistem"}</span>
          </div>
          <span class="wablast-hub-subtitle">${getExtLang() === "en" ? "Ecosystem Tools & Supporting Extensions" : "Tools Ekosistem & Ekstensi Pendukung"}</span>
        </div>
        <div class="wablast-hub-grid">
          <!-- WA Saver (Scrap Kontak) -->
          <a href="https://wacontact.mikro.co.id/" target="_blank" class="wablast-hub-item" id="wablast-open-wasaver-btn" title="${getExtLang() === "en" ? "Open WA Saver Contact Scraper" : "Buka WA Saver Contact Scraper"}">
            <div class="wablast-hub-item-left">
              <div class="wablast-hub-icon-box scraper">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                  <path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
              </div>
              <div class="wablast-hub-item-info">
                <div class="wablast-hub-item-title-row">
                  <span class="wablast-hub-item-name">${getExtLang() === "en" ? "WA Saver (Contact Scraper)" : "WA Saver (Scrap Kontak)"}</span>
                  <span class="wablast-hub-tag-ext">Other App</span>
                </div>
                <div class="wablast-hub-item-desc">${getExtLang() === "en" ? "Scrape WA group & chat numbers to Excel/CSV" : "Scrap nomor grup & chat WA ke Excel/CSV"}</div>
              </div>
            </div>
            <button class="wablast-hub-btn primary">${getExtLang() === "en" ? "Open Tool ↗" : "Buka Tool ↗"}</button>
          </a>
        </div>
      </div>

      <div class="wablast-settings-section-divider">
        <span>${getExtLang() === "en" ? "WHATSAPP CONNECTION STATUS & PROFILE" : "STATUS KONEKSI & PROFIL WHATSAPP"}</span>
      </div>
    `;

    attachAccountEventListeners(hub);
  }

  function attachAccountEventListeners(hub) {
    const alertBox = hub.querySelector("#wablast-account-alert");
    const showAlert = (msg, isSuccess = false) => {
      if (!alertBox) return;
      alertBox.textContent = msg;
      alertBox.className = "wablast-account-alert " + (isSuccess ? "success" : "error");
      alertBox.style.display = "block";
    };

    const googleBridgeBtn = hub.querySelector("#wablast-google-bridge-btn");
    if (googleBridgeBtn) {
      googleBridgeBtn.addEventListener("click", () => {
        openExtAuthBridge({
          action: "google",
          onConnected: () => {
            renderSettingsHubContent(hub);
            showToast(getExtLang() === "en" ? "Connected via Google!" : "Berhasil terhubung via Google!", "success");
          }
        });
      });
    }

    const webBridgeBtn = hub.querySelector("#wablast-web-bridge-btn");
    if (webBridgeBtn) {
      webBridgeBtn.addEventListener("click", () => {
        openExtAuthBridge({
          action: "login",
          onConnected: () => {
            renderSettingsHubContent(hub);
            showToast(getExtLang() === "en" ? "Connected with website account!" : "Berhasil terhubung dengan akun website!", "success");
          }
        });
      });
    }

    const hubRegisterBtn = hub.querySelector("#wablast-hub-register-btn");
    if (hubRegisterBtn) {
      hubRegisterBtn.addEventListener("click", () => {
        openExtAuthBridge({
          action: "register",
          onConnected: () => {
            renderSettingsHubContent(hub);
            showToast(getExtLang() === "en" ? "Registration successful & account connected!" : "Pendaftaran berhasil & akun terhubung!", "success");
          }
        });
      });
    }

    const tokenForm = hub.querySelector("#wablast-token-login-form");
    if (tokenForm) {
      tokenForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const isEn = getExtLang() === "en";
        const tokenInput = hub.querySelector("#wablast-login-token");
        const tokenBtn = hub.querySelector("#wablast-token-submit-btn");
        const tokenVal = tokenInput ? tokenInput.value.trim() : "";
        if (!tokenVal) {
          showAlert(isEn ? "Paste your API Token from your website profile first." : "Tempelkan Token API dari profil website terlebih dahulu.");
          return;
        }
        if (tokenBtn) {
          tokenBtn.disabled = true;
          tokenBtn.textContent = "...";
        }
        try {
          const res = await callLicenseApi({ token: tokenVal });
          res.last_verified = Date.now();
          setLicenseAccount(res);
          renderSettingsHubContent(hub);
          showToast(isEn ? "API Token connected!" : "Token API berhasil dihubungkan!", "success");
        } catch (err) {
          showAlert(err.message || (isEn ? "Invalid API Token." : "Token API tidak valid."));
          if (tokenBtn) {
            tokenBtn.disabled = false;
            tokenBtn.textContent = isEn ? "Use Token" : "Pakai Token";
          }
        }
      });
    }

    const refreshBtn = hub.querySelector("#wablast-refresh-license-btn");
    if (refreshBtn) {
      refreshBtn.addEventListener("click", async () => {
        const isEn = getExtLang() === "en";
        const acc = getLicenseAccount();
        if (!acc || !acc.token) return;
        refreshBtn.disabled = true;
        refreshBtn.textContent = isEn ? "Checking..." : "Memeriksa...";
        try {
          const res = await callLicenseApi({ token: acc.token });
          res.last_verified = Date.now();
          setLicenseAccount(res);
          renderSettingsHubContent(hub);
        } catch (err) {
          showAlert(err.message || (isEn ? "Failed to refresh status." : "Gagal memperbarui status."));
          refreshBtn.disabled = false;
          refreshBtn.textContent = "🔄 Refresh";
        }
      });
    }

    const logoutBtn = hub.querySelector("#wablast-logout-license-btn");
    if (logoutBtn) {
      logoutBtn.addEventListener("click", () => {
        clearLicenseAccount(true);
        renderSettingsHubContent(hub);
      });
    }

    // Ecosystem Action Buttons
    const pullContactsBtn = hub.querySelector("#wablast-hub-pull-contacts-btn");
    if (pullContactsBtn) {
      pullContactsBtn.addEventListener("click", () => {
        window.location.hash = "#/side/blast";
        setTimeout(() => {
          openContactPullAction();
        }, 350);
      });
    }

    const pushContactsBtn = hub.querySelector("#wablast-hub-push-contacts-btn");
    if (pushContactsBtn) {
      pushContactsBtn.addEventListener("click", async () => {
        const isEn = getExtLang() === "en";
        pushContactsBtn.disabled = true;
        pushContactsBtn.textContent = isEn ? "Uploading..." : "Mengunggah...";
        await backupContactsToCloud();
        pushContactsBtn.disabled = false;
        pushContactsBtn.textContent = isEn ? "Backup to Cloud" : "Backup ke Cloud";
      });
    }

    const pickTemplateBtn = hub.querySelector("#wablast-hub-pick-template-btn");
    if (pickTemplateBtn) {
      pickTemplateBtn.addEventListener("click", () => {
        openTemplatePickerModal((selected) => {
          window.location.hash = "#/side/blast";
          setTimeout(() => {
            const textareas = document.querySelectorAll("textarea");
            const msgTextarea = textareas.length > 1 ? textareas[textareas.length - 1] : textareas[0];
            if (msgTextarea) {
              const isEn = getExtLang() === "en";
              msgTextarea.value = selected.content || selected.message || selected.text || "";
              msgTextarea.dispatchEvent(new Event("input", { bubbles: true }));
              msgTextarea.dispatchEvent(new Event("change", { bubbles: true }));
              showToast(isEn ? `Template "${selected.title || selected.name}" applied!` : `Template "${selected.title || selected.name}" diterapkan!`, "success");
            }
          }, 300);
        });
      });
    }
  }

  // Inject Other Apps & Tools Hub on Pengaturan (#/side) Page
  function injectSettingsHub() {
    const currentHash = window.location.hash || "";
    const isSettings = currentHash === "#/side" || currentHash === "#/side/";
    let hub = document.getElementById("wablast-settings-hub");

    if (!isSettings) {
      if (hub) hub.style.display = "none";
      return;
    }

    if (hub) {
      hub.style.display = "block";
      renderSettingsHubContent(hub);
      return;
    }

    hub = document.createElement("div");
    hub.id = "wablast-settings-hub";
    hub.className = "wablast-settings-hub";
    renderSettingsHubContent(hub);

    const topbar = document.getElementById("wablast-drawer-topbar");
    if (topbar && topbar.nextSibling) {
      document.body.insertBefore(hub, topbar.nextSibling);
    } else {
      document.body.prepend(hub);
    }
  }

  // Breadcrumb return bar is no longer needed since #/side is the settings page
  function injectProfileReturnBar() {
    const returnBar = document.getElementById("wablast-profile-return-bar");
    if (returnBar) returnBar.style.display = "none";
  }

  // Inject Spintax Assistant on Blast Page (Compact & Non-Intrusive)
  function injectSpintaxToolbar() {
    const currentHash = window.location.hash || "";
    const isBlast = currentHash.includes("/side/blast");
    let bar = document.getElementById("wablast-spintax-bar");

    if (!isBlast) {
      if (bar) bar.style.display = "none";
      return;
    }

    function isSampleOrPreviewText(val) {
      if (!val) return false;
      const v = val.trim();
      return (
        v === "{nama}" ||
        v === "{name}" ||
        v.startsWith("Halo {nama}") ||
        v.startsWith("Hello {name}") ||
        v.startsWith("{Halo|Hai|Selamat Pagi} {nama}") ||
        v.startsWith("{Hello|Hi|Good Morning} {name}") ||
        v.startsWith("Hello Mr [name]") ||
        v.includes("terima kasih telah menghubungi kami! Ada yang bisa kami bantu") ||
        v.includes("info penawaran khusus Anda siap di") ||
        v.includes("your special offer is ready at")
      );
    }

    function setupTextareas() {
      const isEn = getExtLang() === "en";
      const textareas = document.querySelectorAll("textarea");
      if (!textareas || !textareas.length) return;

      // In BlastSidebar, textarea[0] is phone numbers, textarea[1] is message
      const msgTextarea = textareas.length > 1 ? textareas[textareas.length - 1] : textareas[0];
      if (msgTextarea) {
        msgTextarea.placeholder = isEn
          ? "Hello {name}, write your broadcast message here... ({name} is automatically replaced with the contact's name)"
          : "Halo {nama}, tulis pesan broadcast di sini... ({nama} otomatis diganti nama dari daftar nomor)";

        if (!msgTextarea.dataset.wablastWired) {
          msgTextarea.dataset.wablastWired = "true";

          if (isSampleOrPreviewText(msgTextarea.value)) {
            msgTextarea.value = "";
            msgTextarea.dispatchEvent(new Event("input", { bubbles: true }));
            msgTextarea.dispatchEvent(new Event("change", { bubbles: true }));
          }

          const clearIfSample = () => {
            if (isSampleOrPreviewText(msgTextarea.value)) {
              msgTextarea.value = "";
              msgTextarea.dispatchEvent(new Event("input", { bubbles: true }));
              msgTextarea.dispatchEvent(new Event("change", { bubbles: true }));
            }
          };

          msgTextarea.addEventListener("click", clearIfSample);
          msgTextarea.addEventListener("focus", clearIfSample);
        }
      }

      // Handle phone numbers textarea (clear "phone,name" header if present on click)
      if (textareas.length > 1) {
        const phoneTextarea = textareas[0];
        if (phoneTextarea) {
          phoneTextarea.placeholder = isEn
            ? "628123456789,Contact Name\n628987654321,Contact Name\n(Format: phone,contact name)"
            : "628123456789,Nama Kontak\n628987654321,Nama Kontak\n(Format: nomor,nama kontak)";

          if (!phoneTextarea.dataset.wablastWired) {
            phoneTextarea.dataset.wablastWired = "true";

            const clearIfDefaultPhone = () => {
              const val = phoneTextarea.value.trim();
              if (val === "phone,name" || val === "phone\tname" || val === "phone") {
                phoneTextarea.value = "";
                phoneTextarea.dispatchEvent(new Event("input", { bubbles: true }));
                phoneTextarea.dispatchEvent(new Event("change", { bubbles: true }));
              }
            };

            if (phoneTextarea.value.trim() === "phone,name" || phoneTextarea.value.trim() === "phone\tname") {
              phoneTextarea.value = "";
              phoneTextarea.dispatchEvent(new Event("input", { bubbles: true }));
              phoneTextarea.dispatchEvent(new Event("change", { bubbles: true }));
            }

            phoneTextarea.addEventListener("click", clearIfDefaultPhone);
            phoneTextarea.addEventListener("focus", clearIfDefaultPhone);
          }
        }
      }
    }

    if (bar && bar.dataset.lang !== getExtLang()) {
      bar.remove();
      bar = null;
    }

    if (bar) {
      bar.style.display = "block";
      setupTextareas();
      setTimeout(setupTextareas, 200);
      return;
    }

    bar = document.createElement("div");
    bar.id = "wablast-spintax-bar";
    bar.className = "wablast-spintax-bar";
    bar.dataset.lang = getExtLang();
    bar.innerHTML = `
      <details class="wablast-spintax-card" style="padding:6px 10px;">
        <summary style="cursor:pointer;list-style:none;display:flex;align-items:center;justify-content:space-between;font-size:12px;font-weight:700;color:#475569;user-select:none;">
          <span>${getExtLang() === "en" ? "⚡ Quick Variables & Actions" : "⚡ Variabel Cepat & Aksi"}</span>
          <span style="font-size:11px;opacity:0.75;">▾</span>
        </summary>
        <div class="wablast-spintax-header-row" style="margin-top:8px;">
          <div class="wablast-header-actions">
            <button id="wablast-cloud-contacts-btn" class="wablast-cloud-action-btn" title="${getExtLang() === "en" ? "Pull saved contacts from Cloud Website database" : "Tarik kontak tersimpan dari database Cloud Website"}">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
              <span>${getExtLang() === "en" ? "📥 Cloud Contacts" : "📥 Kontak Cloud"}</span>
            </button>
            <button id="wablast-cloud-templates-btn" class="wablast-cloud-action-btn" title="${getExtLang() === "en" ? "Pick broadcast message template from Cloud Website" : "Pilih template pesan broadcast dari Cloud Website"}">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
              <span>${getExtLang() === "en" ? "📝 Cloud Templates" : "📝 Template Cloud"}</span>
            </button>
            <button id="wablast-cloud-report-btn" class="wablast-cloud-action-btn report" title="${getExtLang() === "en" ? "Save broadcast results to Web Dashboard & Mobile App" : "Simpan hasil broadcast ini ke Web Dashboard & Mobile App"}">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>
              <span>${getExtLang() === "en" ? "📊 Log to Cloud" : "📊 Catat ke Cloud"}</span>
            </button>
            <button id="wablast-save-tpl-btn" class="wablast-clear-action-btn" title="${getExtLang() === "en" ? "Save this message to Web Templates" : "Simpan pesan ini ke Template Web"}">
              💾 <span>${getExtLang() === "en" ? "Save Template" : "Simpan Template"}</span>
            </button>
            <button id="wablast-clear-btn" class="wablast-clear-action-btn" title="${getExtLang() === "en" ? "Clear message box" : "Kosongkan kotak pesan"}">
              ✕ <span>${getExtLang() === "en" ? "Clear" : "Kosongkan"}</span>
            </button>
            <button id="wablast-sim-btn" class="wablast-sim-action-btn">
              ${ICONS.shuffle}<span>${getExtLang() === "en" ? "Simulate" : "Simulasikan"}</span>
            </button>
          </div>
        </div>
        <div class="wablast-chips-list">
          <button class="wablast-spin-btn" data-tag="${getExtLang() === "en" ? "{Hello|Hi|Good Morning}" : "{Halo|Hai|Selamat Pagi}"}">${getExtLang() === "en" ? "+ {Hello|Hi|Morning}" : "+ {Halo|Hai|Pagi}"}</button>
          <button class="wablast-spin-btn" data-tag="${getExtLang() === "en" ? "{name}" : "{nama}"}">${getExtLang() === "en" ? "+ {name}" : "+ {nama}"}</button>
          <button class="wablast-spin-btn" data-tag="${getExtLang() === "en" ? "{phone}" : "{nomor}"}">${getExtLang() === "en" ? "+ {phone}" : "+ {nomor}"}</button>
          <button class="wablast-spin-btn" data-tag="${getExtLang() === "en" ? "{time}" : "{waktu}"}">${getExtLang() === "en" ? "+ {time}" : "+ {waktu}"}</button>
          <button class="wablast-spin-btn" data-tag="${getExtLang() === "en" ? "{unique_code}" : "{kode_unik}"}">${getExtLang() === "en" ? "+ {unique_code}" : "+ {kode_unik}"}</button>
          <button class="wablast-spin-btn" data-tag="${getExtLang() === "en" ? "{Thank you very much|Best regards|Wishing you well}" : "{Terima kasih banyak|Salam hormat|Semoga sehat selalu}"}">${getExtLang() === "en" ? "+ {Random Closing}" : "+ {Penutup Acak}"}</button>
        </div>

        <div id="wablast-sim-results" class="wablast-sim-results" style="display:none;">
          <div class="wablast-sim-header">
            <span class="wablast-sim-label">${getExtLang() === "en" ? "Random Simulation Results (3 Different Messages):" : "Hasil Simulasi Acak (3 Pesan Berbeda):"}</span>
            <button id="wablast-sim-close" class="wablast-sim-close-btn">✕</button>
          </div>
          <div class="wablast-sim-bubbles" id="wablast-sim-bubbles"></div>
        </div>
      </details>
    `;

    const topbar = document.getElementById("wablast-drawer-topbar");
    if (topbar && topbar.nextSibling) {
      document.body.insertBefore(bar, topbar.nextSibling);
    } else {
      document.body.prepend(bar);
    }

    function getMessageTextarea() {
      const textareas = document.querySelectorAll("textarea");
      // In BlastSidebar, textarea[0] is phone numbers, textarea[1] is message. Target message!
      return textareas.length > 1 ? textareas[textareas.length - 1] : textareas[0];
    }

    bar.querySelectorAll(".wablast-spin-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        const tag = btn.getAttribute("data-tag");
        const textarea = getMessageTextarea();
        if (textarea) {
          textarea.focus();
          if (isSampleOrPreviewText(textarea.value)) {
            textarea.value = tag + " ";
          } else {
            const start = textarea.selectionStart || textarea.value.length;
            const end = textarea.selectionEnd || textarea.value.length;
            const val = textarea.value;
            const prefix = start > 0 && !val[start - 1].match(/\s/) ? " " : "";
            textarea.value = val.substring(0, start) + prefix + tag + " " + val.substring(end);
          }
          textarea.dispatchEvent(new Event("input", { bubbles: true }));
          textarea.dispatchEvent(new Event("change", { bubbles: true }));
        }
      });
    });

    const saveTplBtn = document.getElementById("wablast-save-tpl-btn");
    if (saveTplBtn) {
      saveTplBtn.addEventListener("click", async () => {
        const isEn = getExtLang() === "en";
        const textarea = getMessageTextarea();
        const bodyText = textarea ? textarea.value.trim() : "";
        if (!bodyText || isSampleOrPreviewText(bodyText)) {
          showToast(isEn ? "Write a message first before saving as a Template." : "Tulis isi pesan dulu sebelum menyimpan ke Template.", "error");
          return;
        }
        const tplName = window.prompt(isEn ? "New Template Name:" : "Nama Template baru:");
        if (!tplName || !tplName.trim()) return;
        saveTplBtn.disabled = true;
        try {
          await callCloudApi("/api/v1/templates", "POST", {
            name: tplName.trim(),
            body: bodyText
          });
          window.dispatchEvent(new CustomEvent("wablast-templates-updated"));
          showToast(isEn ? "Template saved & synced across Web, Mobile & Extension!" : "Template berhasil disimpan & tersinkron ke Web, Mobile & Ekstensi!", "success");
        } catch (err) {
          showToast(err.message || (isEn ? "Failed to save template." : "Gagal menyimpan template."), "error");
        } finally {
          saveTplBtn.disabled = false;
        }
      });
    }

    const clearBtn = document.getElementById("wablast-clear-btn");
    if (clearBtn) {
      clearBtn.addEventListener("click", () => {
        const textarea = getMessageTextarea();
        if (textarea) {
          textarea.value = "";
          textarea.dispatchEvent(new Event("input", { bubbles: true }));
          textarea.dispatchEvent(new Event("change", { bubbles: true }));
          textarea.focus();
        }
      });
    }

    const simBtn = document.getElementById("wablast-sim-btn");
    const simBox = document.getElementById("wablast-sim-results");
    const bubblesContainer = document.getElementById("wablast-sim-bubbles");
    const closeSim = document.getElementById("wablast-sim-close");

    if (closeSim) {
      closeSim.addEventListener("click", () => { simBox.style.display = "none"; });
    }

    simBtn.addEventListener("click", () => {
      const isEn = getExtLang() === "en";
      const textarea = getMessageTextarea();
      let templateText = textarea ? textarea.value.trim() : "";
      if (!templateText) {
        templateText = isEn
          ? "{Hello|Hi|Good Morning} {name}, your special offer is ready at {time}. Ref: #{unique_code}. {Thank you very much|Best regards}!"
          : "{Halo|Hai|Selamat Pagi} {nama}, info penawaran khusus Anda siap di {waktu}. Ref: #{kode_unik}. {Terima kasih banyak|Salam hormat}!";
      }

      // Ambil kontak dari textarea jika user sudah mengisi format nomor,nama
      const textareas = document.querySelectorAll("textarea");
      const phoneTextarea = textareas.length > 1 ? textareas[0] : null;
      const customContacts = [];
      if (phoneTextarea && phoneTextarea.value.trim()) {
        const lines = phoneTextarea.value.trim().split("\n");
        for (const l of lines) {
          const trimmed = l.trim();
          if (!trimmed || trimmed.startsWith("phone") || trimmed === "phone,name") continue;
          const parts = trimmed.replace(/[\t;]/g, ",").split(",");
          if (parts.length > 1 && parts[1].trim()) {
            customContacts.push({ phone: parts[0].trim(), name: parts[1].trim() });
          } else if (parts[0].trim()) {
            customContacts.push({ phone: parts[0].trim(), name: "" });
          }
        }
      }

      const defaultContacts = isEn ? [
        { phone: "628123456789", name: "John Doe" },
        { phone: "628987654321", name: "Sarah Jenkins" },
        { phone: "628567890123", name: "Michael Chen" }
      ] : [
        { phone: "628123456789", name: "Budi Santoso" },
        { phone: "628987654321", name: "Siti Rahma" },
        { phone: "628567890123", name: "Ahmad Fauzi" }
      ];
      const contactsToSimulate = customContacts.length ? customContacts.slice(0, 3) : defaultContacts;
      while (contactsToSimulate.length < 3) {
        contactsToSimulate.push(defaultContacts[contactsToSimulate.length % defaultContacts.length]);
      }

      const samples = contactsToSimulate.map((c, i) => {
        let parsed = parseSpintax(templateText);
        const cName = c.name || "";
        parsed = parsed.replace(/\{nama\}/gi, cName).replace(/\[nama\]/gi, cName).replace(/\{name\}/gi, cName).replace(/\[name\]/gi, cName);
        parsed = parsed.replace(/\{nomor\}/gi, c.phone).replace(/\[nomor\]/gi, c.phone).replace(/\{phone\}/gi, c.phone).replace(/\[phone\]/gi, c.phone);
        parsed = parsed.replace(/\{(?:waktu|time)\}/gi, isEn ? ((9 + i * 2) + ":00 AM") : ("Pukul " + (9 + i * 2) + ":00 WIB"));
        parsed = parsed.replace(/\{(?:kode_unik|unique_code)\}/gi, "WB-" + Math.floor(1000 + Math.random() * 9000));
        if (!cName) {
          parsed = parsed.replace(/\s{2,}/g, " ").replace(/\s+,/g, ",");
        }
        return { text: parsed, name: cName, phone: c.phone };
      });

      bubblesContainer.innerHTML = samples.map((item, i) => `
        <div class="wablast-sim-bubble">
          <span class="wablast-sim-bubble-idx">${isEn ? "Recipient" : "Penerima"} #${i + 1} (${item.phone}${item.name ? " - " + item.name : ""}):</span>
          <p class="wablast-sim-bubble-text">${item.text}</p>
        </div>
      `).join("");

      simBox.style.display = "block";
    });

    // Cloud Integration Action Buttons
    const cloudContactsBtn = document.getElementById("wablast-cloud-contacts-btn");
    if (cloudContactsBtn && !cloudContactsBtn.dataset.wired) {
      cloudContactsBtn.dataset.wired = "true";
      cloudContactsBtn.addEventListener("click", () => openContactPullAction());
    }

    const cloudTemplatesBtn = document.getElementById("wablast-cloud-templates-btn");
    if (cloudTemplatesBtn && !cloudTemplatesBtn.dataset.wired) {
      cloudTemplatesBtn.dataset.wired = "true";
      cloudTemplatesBtn.addEventListener("click", () => {
        openTemplatePickerModal((selected) => {
          const textarea = getMessageTextarea();
          if (textarea) {
            const isEn = getExtLang() === "en";
            textarea.value = selected.content || selected.message || selected.text || "";
            textarea.dispatchEvent(new Event("input", { bubbles: true }));
            textarea.dispatchEvent(new Event("change", { bubbles: true }));
            showToast(isEn ? `Template "${selected.title || selected.name}" applied!` : `Template "${selected.title || selected.name}" diterapkan!`, "success");
          }
        });
      });
    }

    const cloudReportBtn = document.getElementById("wablast-cloud-report-btn");
    if (cloudReportBtn && !cloudReportBtn.dataset.wired) {
      cloudReportBtn.dataset.wired = "true";
      cloudReportBtn.addEventListener("click", () => recordBlastCampaignToCloud());
    }

    const FREE_DAILY_BLAST_LIMIT = 10;
    const getDailyFreeUsage = (userId) => {
      const d = new Date();
      const today = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
      const key = `wablast_free_daily_usage_${userId || "guest"}`;
      try {
        const raw = JSON.parse(localStorage.getItem(key) || "{}");
        if (raw.date === today && typeof raw.count === "number") return { key, today, count: raw.count };
      } catch (e) {}
      return { key, today, count: 0 };
    };

    const hookStartBlast = () => {
      const startBlastBtn = document.querySelector(".q-page > .column > .q-btn.bg-primary") ||
        Array.from(document.querySelectorAll("button.q-btn")).find(b => {
          const txt = (b.textContent || "").toLowerCase();
          return txt.includes("mulai") || txt.includes("start blast") || txt.includes("startlater");
        });
      if (startBlastBtn && !startBlastBtn.dataset.wablastHooked) {
        startBlastBtn.dataset.wablastHooked = "true";
        startBlastBtn.addEventListener("click", (e) => {
          const acc = getLicenseAccount();
          if (!acc || !acc.is_pro) {
            const usage = getDailyFreeUsage(acc && (acc.user?.id || acc.id));
            if (usage.count >= FREE_DAILY_BLAST_LIMIT) {
              e.preventDefault();
              e.stopPropagation();
              e.stopImmediatePropagation();
              const isEn = getExtLang() === "en";
              const msg = isEn
                ? `Daily Free blast limit reached (${FREE_DAILY_BLAST_LIMIT}/${FREE_DAILY_BLAST_LIMIT}). Upgrade to PRO via Web Checkout to continue?`
                : `Kuota blast harian paket Free sudah habis (${FREE_DAILY_BLAST_LIMIT}/${FREE_DAILY_BLAST_LIMIT}). Upgrade ke PRO via Web Checkout sekarang?`;
              if (window.confirm(msg)) {
                window.open("https://wablast.mikro.co.id/app/index.html#checkout", "_blank", "noopener");
              }
              return;
            }
            try {
              localStorage.setItem(usage.key, JSON.stringify({ date: usage.today, count: usage.count + 1 }));
            } catch (err) {}
          }
          setTimeout(() => {
            recordBlastCampaignToCloud();
          }, 1200);
        }, true);
      }
    };
    hookStartBlast();
    setTimeout(hookStartBlast, 500);

    setupTextareas();
    setTimeout(setupTextareas, 150);
    setTimeout(setupTextareas, 400);
  }

  const GATE_I18N = {
    id: {
      title: "WA Blast Enterprise",
      subtitle: "Masuk dengan akun Google atau akun WA Blast Anda untuk mulai menggunakan semua fitur.",
      googleBtn: "Login dengan Google",
      webLoginBtn: "Masuk dengan Username / Password",
      securityBadge: "Terhubung Otomatis",
      securityText: "Kontak, template pesan, dan laporan kirim Anda otomatis tersimpan dan terhubung di semua perangkat.",
      registerLink: "Daftar Dengan Google",
      loggingIn: "Menghubungkan...",
      loginSuccess: "Berhasil masuk!",
      loginFailed: "Gagal masuk. Silakan coba lagi.",
      closeTitle: "Tutup Panel"
    },
    en: {
      title: "WA Blast Enterprise",
      subtitle: "Sign in with your Google or WA Blast account to start using all features.",
      googleBtn: "Sign in with Google",
      webLoginBtn: "Sign in with Username / Password",
      securityBadge: "Auto-Synced Across Devices",
      securityText: "Your contacts, message templates, and delivery reports are automatically saved and synced across all devices.",
      registerLink: "Don't have an account? Register Here",
      loggingIn: "Connecting...",
      loginSuccess: "Successfully signed in!",
      loginFailed: "Sign in failed. Please try again.",
      closeTitle: "Close Panel"
    }
  };

  function getGateLang() {
    return getExtLang();
  }

  function renderFullAuthGate() {
    let gate = document.getElementById("wablast-full-auth-gate");
    if (gate) return;

    let lang = getGateLang();
    const t = () => GATE_I18N[lang] || GATE_I18N.id;

    gate = document.createElement("div");
    gate.id = "wablast-full-auth-gate";
    gate.style.cssText = "position:fixed;inset:0;z-index:99999;background:var(--wablast-bg, #f8fafc);display:flex;align-items:center;justify-content:center;padding:18px;overflow-y:auto;";

    const renderGateInner = () => {
      const s = t();
      gate.innerHTML = `
      <div style="width:100%;max-width:390px;background:var(--wablast-card, #ffffff);border:1px solid var(--wablast-border, #e2e8f0);border-radius:18px;padding:26px 22px;box-shadow:0 14px 34px rgba(0,0,0,0.07);text-align:center;">
        <img src="../icons/icon-128x128.png" alt="WA Blast" style="width:48px;height:48px;margin:0 auto 12px;display:block;border-radius:12px;box-shadow:0 4px 12px rgba(22,163,74,0.18);" />
        <h2 style="margin:0 0 4px;font-size:18px;font-weight:700;color:var(--wablast-text, #0f172a);">${s.title}</h2>
        <p style="margin:0 0 18px;font-size:12.5px;color:var(--wablast-text-sub, #64748b);line-height:1.45;">
          ${s.subtitle}
        </p>

        <div id="wablast-gate-alert" class="wablast-account-alert" style="display:none;margin-bottom:12px;text-align:left;line-height:1.45;"></div>

        <button type="button" id="wablast-gate-google-btn" style="width:100%;padding:11px 16px;border-radius:11px;border:1px solid #dadce0;background:#ffffff;color:#3c4043;font-size:13.5px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:10px;box-shadow:0 1px 3px rgba(0,0,0,0.08);margin-bottom:10px;">
          <svg width="18" height="18" viewBox="0 0 48 48">
            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
          </svg>
          <span>${s.googleBtn}</span>
        </button>

        <button type="button" id="wablast-gate-web-btn" class="wablast-btn-primary" style="width:100%;padding:11px 16px;border-radius:11px;font-size:13.5px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:12px;">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
          <span>${s.webLoginBtn}</span>
        </button>

        <div style="margin:14px 0 12px;padding:12px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;text-align:left;">
          <div style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#166534;margin-bottom:3px;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>${s.securityBadge}</span>
          </div>
          <p style="margin:0;font-size:11.5px;color:#15803d;line-height:1.45;">${s.securityText}</p>
        </div>

        <div style="margin-top:14px;">
          <button type="button" id="wablast-gate-register-btn" style="background:none;border:none;padding:0;font-size:12px;color:#16a34a;font-weight:600;cursor:pointer;">
            ${s.registerLink}
          </button>
        </div>

        <div style="margin-top:14px;display:inline-flex;border:1px solid var(--wablast-border, #cbd5e1);border-radius:999px;overflow:hidden;background:var(--wablast-bg, #f8fafc);">
          <button type="button" data-lang="id" style="padding:4px 14px;font-size:11px;font-weight:700;border:none;cursor:pointer;background:${lang === "id" ? "#16a34a" : "transparent"};color:${lang === "id" ? "#ffffff" : "#64748b"};">ID</button>
          <button type="button" data-lang="en" style="padding:4px 14px;font-size:11px;font-weight:700;border:none;cursor:pointer;background:${lang === "en" ? "#16a34a" : "transparent"};color:${lang === "en" ? "#ffffff" : "#64748b"};">EN</button>
        </div>
      </div>

      <button type="button" id="wablast-gate-close-btn" title="${s.closeTitle}" style="position:fixed;right:18px;bottom:18px;width:40px;height:40px;border-radius:50%;border:1px solid var(--wablast-border, #cbd5e1);background:var(--wablast-card, #ffffff);color:var(--wablast-text, #334155);font-size:16px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,0.12);">✕</button>
    `;

      gate.querySelectorAll("button[data-lang]").forEach((btn) => {
        btn.addEventListener("click", () => {
          lang = btn.getAttribute("data-lang") === "en" ? "en" : "id";
          syncExtLangStorage(lang);
          try {
            const mainObj = JSON.parse(localStorage.getItem("main") || "{}");
            mainObj.locale = lang === "en" ? "en-US" : "id-ID";
            mainObj.country = lang === "en" ? "US" : "ID";
            localStorage.setItem("main", JSON.stringify(mainObj));
          } catch (e) {}
          renderGateInner();
        });
      });

      const showGateAlert = (msg) => {
        const el = gate.querySelector("#wablast-gate-alert");
        if (el) { el.textContent = msg; el.style.display = "block"; }
      };

      gate.querySelector("#wablast-gate-close-btn").addEventListener("click", () => {
        try {
          window.parent.postMessage({ event: "WABLAST_CLOSE_DRAWER" }, "*");
        } catch (err) { }
      });

      const triggerGateBridge = (action) => {
        openExtAuthBridge({
          action,
          onConnected: () => {
            gate.remove();
            showToast(t().loginSuccess, "success");
          }
        });
      };

      const googleBtn = gate.querySelector("#wablast-gate-google-btn");
      if (googleBtn) googleBtn.addEventListener("click", () => triggerGateBridge("google"));

      const webBtn = gate.querySelector("#wablast-gate-web-btn");
      if (webBtn) webBtn.addEventListener("click", () => triggerGateBridge("login"));

      const regBtn = gate.querySelector("#wablast-gate-register-btn");
      if (regBtn) regBtn.addEventListener("click", () => triggerGateBridge("register"));
    };

    renderGateInner();
    document.body.appendChild(gate);
  }

  function enforceAuthGate() {
    if (!document.body) return false;
    const acc = getLicenseAccount();
    if (!acc || !acc.token) {
      renderFullAuthGate();
      return false;
    }
    const existing = document.getElementById("wablast-full-auth-gate");
    if (existing) existing.remove();
    return true;
  }

  window.addEventListener("hashchange", () => {
    enforceAuthGate();
    updateActivePill();
    injectSpintaxToolbar();
  });

  window.addEventListener("message", (e) => {
    if (e.data && e.data.event === "WABLAST_NAVIGATE" && e.data.route) {
      if (!enforceAuthGate()) return;
      let r = e.data.route.startsWith("#") ? e.data.route : "#" + (e.data.route.startsWith("/") ? e.data.route : "/" + e.data.route);
      if (window.location.hash !== r) {
        window.location.hash = r;
      }
      updateActivePill();
      injectSpintaxToolbar();
    }
  });

  window.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      try {
        window.parent.postMessage({ event: "WABLAST_CLOSE_DRAWER" }, "*");
      } catch (err) { }
    }
  });

  function checkDialogPresence() {
    const hasDialog = !!document.querySelector(".q-dialog:not([style*='display: none'])");
    document.body.classList.toggle("wablast-has-dialog", hasDialog);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
      injectDrawerNav();
      enforceAuthGate();
      checkDialogPresence();
    });
  } else {
    injectDrawerNav();
    enforceAuthGate();
    checkDialogPresence();
  }

  try {
    const dialogObserver = new MutationObserver(checkDialogPresence);
    dialogObserver.observe(document.body, { childList: true, subtree: true });
  } catch (err) { }

  setInterval(() => {
    checkDialogPresence();
    enforceAuthGate();
    if (!document.getElementById("wablast-drawer-topbar")) {
      injectDrawerNav();
    }
  }, 500);
})();
