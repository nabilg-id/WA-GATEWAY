// WA Blast Pro - Extension Action Popup Controller (Manifest V3 CSP Compliant)
(() => {
  // Theme initialization
  try {
    const savedTheme = localStorage.getItem("wablast_theme") || "light";
    if (savedTheme === "dark") {
      document.documentElement.setAttribute("data-theme", "dark");
    }
    chrome.storage.local.get("wablast_theme", res => {
      if (res && res.wablast_theme === "dark") {
        document.documentElement.setAttribute("data-theme", "dark");
      }
    });
  } catch(e) {}

  const WA_URL = "https://web.whatsapp.com/";

  async function getWhatsAppTab() {
    try {
      // 1. Try querying specifically for WhatsApp Web tabs
      const waTabs = await chrome.tabs.query({ url: "*://web.whatsapp.com/*" });
      if (waTabs && waTabs.length > 0) {
        return waTabs.find(t => t.active) || waTabs[0];
      }
      // 2. Fallback query all tabs
      const allTabs = await chrome.tabs.query({});
      return allTabs.find(t => t.url && t.url.includes("web.whatsapp.com") && t.active) ||
             allTabs.find(t => t.url && t.url.includes("web.whatsapp.com")) || null;
    } catch(e) {
      return null;
    }
  }

  let popupLang = (localStorage.getItem("wablast_ext_lang") || localStorage.getItem("wablast_lang") || "id").toLowerCase().startsWith("en") ? "en" : "id";
  function applyPopupLang(lang) {
    popupLang = lang === "en" ? "en" : "id";
    const ecoTitle = document.querySelector(".wablast-ecosystem-title");
    if (ecoTitle) ecoTitle.textContent = popupLang === "en" ? "TOOLS & ECOSYSTEM" : "TOOLS & EKOSISTEM";
    const waSaverSpan = document.querySelector('.wablast-item-external[data-external*="wacontact"] span:not(.wablast-ext-badge)');
    if (waSaverSpan) waSaverSpan.textContent = popupLang === "en" ? "WA Saver (Contact Scraper)" : "WA Saver (Scrap Kontak)";
    const closeBtn = document.getElementById("wablast-close-btn");
    if (closeBtn) closeBtn.title = popupLang === "en" ? "Close" : "Tutup";
    const toggleBtn = document.getElementById("wablast-toggle-btn");
    if (toggleBtn && (toggleBtn.textContent.includes("/") || toggleBtn.textContent.includes("Panel"))) {
      toggleBtn.textContent = popupLang === "en" ? "Open / Close Panel" : "Tutup / Buka Panel";
    }
  }
  applyPopupLang(popupLang);
  try {
    chrome.storage.local.get("wablast_ext_lang", res => {
      if (res && res.wablast_ext_lang) applyPopupLang(res.wablast_ext_lang);
    });
  } catch (e) {}

  async function initPopupState() {
    try {
      const tab = await getWhatsAppTab();
      if (tab && tab.id) {
        chrome.tabs.sendMessage(tab.id, { event: "GET_DRAWER_STATUS" }, res => {
          if (chrome.runtime.lastError || !res) return;
          if (res.open && res.route) {
            document.querySelectorAll(".wablast-item[data-route]").forEach(el => {
              const r = el.getAttribute("data-route");
              if (r && (res.route === r || res.route.startsWith(r))) {
                el.classList.add("active");
              } else {
                el.classList.remove("active");
              }
            });
            const toggleBtn = document.getElementById("wablast-toggle-btn");
            if (toggleBtn) toggleBtn.textContent = popupLang === "en" ? "Close Drawer Panel" : "Tutup Panel Drawer";
          } else {
            document.querySelectorAll(".wablast-item[data-route]").forEach(el => el.classList.remove("active"));
            const toggleBtn = document.getElementById("wablast-toggle-btn");
            if (toggleBtn) toggleBtn.textContent = popupLang === "en" ? "Open Drawer Panel" : "Buka Panel Drawer";
          }
        });
      }
    } catch(e) {}
  }

  async function navigateToRoute(route) {
    try {
      const tab = await getWhatsAppTab();

      // Dispatch 1: Chrome Storage Command (100% immune to tab/popup race conditions)
      await chrome.storage.local.set({
        wablast_drawer_command: {
          visible: true,
          to: route,
          timestamp: Date.now()
        }
      });

      if (tab && tab.id) {
        // Dispatch 2: Direct messaging
        chrome.tabs.sendMessage(tab.id, {
          event: "SHOW_DRAWER",
          payload: { visible: true, to: route }
        }, () => {
          if (chrome.runtime.lastError) {
            // If content script was not ready, try scripting injection fallback
            try {
              chrome.scripting.executeScript({
                target: { tabId: tab.id },
                files: ["content-script.js"]
              }, () => {
                setTimeout(() => {
                  chrome.tabs.sendMessage(tab.id, {
                    event: "SHOW_DRAWER",
                    payload: { visible: true, to: route }
                  });
                }, 200);
              });
            } catch(e) {}
          }
        });

        // Switch to the WhatsApp tab
        await chrome.tabs.update(tab.id, { active: true });
        if (tab.windowId) {
          await chrome.windows.update(tab.windowId, { focused: true });
        }
      } else {
        // No WhatsApp Web open -> save pending route & open web.whatsapp.com
        await chrome.storage.local.set({ wablast_pending_route: route });
        await chrome.tabs.create({ url: WA_URL });
      }
    } catch(err) {
      await chrome.tabs.create({ url: WA_URL });
    }
    setTimeout(() => window.close(), 150);
  }

  async function togglePanel() {
    try {
      const tab = await getWhatsAppTab();

      // Dispatch 1: Storage command
      await chrome.storage.local.set({
        wablast_drawer_command: {
          toggle: true,
          timestamp: Date.now()
        }
      });

      if (tab && tab.id) {
        // Dispatch 2: Direct message
        chrome.tabs.sendMessage(tab.id, {
          event: "SHOW_DRAWER",
          payload: {}
        }, () => {
          if (chrome.runtime.lastError) {
            try {
              chrome.scripting.executeScript({
                target: { tabId: tab.id },
                files: ["content-script.js"]
              });
            } catch(e) {}
          }
        });

        // Switch to the WhatsApp tab
        await chrome.tabs.update(tab.id, { active: true });
        if (tab.windowId) {
          await chrome.windows.update(tab.windowId, { focused: true });
        }
      } else {
        await chrome.tabs.create({ url: WA_URL });
      }
    } catch(err) {
      await chrome.tabs.create({ url: WA_URL });
    }
    setTimeout(() => window.close(), 150);
  }

  function setupEventListeners() {
    document.querySelectorAll(".wablast-item").forEach(item => {
      item.addEventListener("click", (e) => {
        e.preventDefault();
        const external = item.getAttribute("data-external");
        if (external) {
          chrome.tabs.create({ url: external });
          setTimeout(() => window.close(), 100);
          return;
        }
        const route = item.getAttribute("data-route");
        if (route) {
          navigateToRoute(route);
        }
      });
    });

    const toggleBtn = document.getElementById("wablast-toggle-btn");
    if (toggleBtn) {
      toggleBtn.addEventListener("click", (e) => {
        e.preventDefault();
        togglePanel();
      });
    }

    const closeBtn = document.getElementById("wablast-close-btn");
    if (closeBtn) {
      closeBtn.addEventListener("click", (e) => {
        e.preventDefault();
        window.close();
      });
    }

    initPopupState();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", setupEventListeners);
  } else {
    setupEventListeners();
  }
})();
