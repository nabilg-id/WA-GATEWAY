"use strict";
(() => {
  // Bridge sinkronisasi otomatis antara Web App (wablast.mikro.co.id) dan Ekstensi Chrome
  window.addEventListener("message", (ev) => {
    if (ev.origin !== "https://wablast.mikro.co.id" || !ev.data) return;
    if (ev.data.type === "WABLAST_EXT_AUTH" && ev.data.token) {
      try {
        chrome.runtime.sendMessage({
          type: "WABLAST_EXT_AUTH",
          token: ev.data.token,
          user: ev.data.user || {}
        });
      } catch (e) {}
    } else if (ev.data.type === "WABLAST_EXT_LOGOUT") {
      try {
        chrome.runtime.sendMessage({ type: "WABLAST_EXT_LOGOUT" });
      } catch (e) {}
    }
  });
})();
