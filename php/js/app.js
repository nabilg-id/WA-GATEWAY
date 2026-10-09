/* =============================================================================
   WA-Gateway - bootstrap shell
   State bersama ada di js/core/state.js
   ========================================================================== */

(function () {
  'use strict';

  var logoutHandler = null;

  /* --------------------------------------------------------------- auth -- */

  function lockScreen(message) {
    document.body.innerHTML =
      '<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;' +
      'font-family:Inter,Segoe UI,sans-serif;color:#fff;background:#0b0914;text-align:center">' +
      '<div><h2 style="margin-bottom:8px">Sesi berakhir</h2>' +
      '<p style="color:#a099b0;margin-bottom:18px">' + (message || 'Silakan login ulang.') + '</p>' +
      '<a href="index.html" style="color:#25D366">Kembali ke login</a></div></div>';
  }

  /* ------------------------------------------------------------ sidebar -- */

  function initSidebar() {
    const sidebar = $id('sidebar');
    const backdrop = $id('sidebarBackdrop');
    const toggle = $id('menuToggle');
    if (!sidebar || !toggle) return;

    function close() {
      sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
    }

    toggle.addEventListener('click', function () {
      const open = sidebar.classList.toggle('open');
      if (backdrop) backdrop.classList.toggle('open', open);
    });

    if (backdrop) backdrop.addEventListener('click', close);
    $all('.nav-item').forEach(function (a) {
      a.addEventListener('click', function () {
        if (window.innerWidth <= 900) close();
      });
    });

    window.addEventListener('hashchange', close);
  }

  function renderUser(u) {
    WagwStore.user = u;
    const name = $id('userName');
    const role = $id('userRole');
    const av = $id('userAvatar');
    if (name) name.textContent = u.full_name || u.username;
    if (role) role.textContent = u.role || '';
    if (av) av.textContent = initials(u.full_name || u.username);
  }

  /* --------------------------------------------------------------- init -- */

  document.addEventListener('DOMContentLoaded', function () {
    Toast.init();
    initSidebar();

    $all('[data-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        Modal.close(btn.getAttribute('data-close'));
      });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') Modal.closeAll();
    });

    const logoutBtn = $id('btnLogout');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', function () {
        confirmDialog({
          title: 'Keluar dari dashboard',
          body: 'Sesi akan diakhiri di browser ini.',
          okText: 'Ya, keluar'
        }).then(function (yes) {
          if (!yes) return;
          Api.logout().then(function () {
            window.location.replace('index.html');
          });
        });
      });
    }

    // Cek sesi dulu sebelum mount router
    Api.me().then(function (me) {
      renderUser(me);
      Api.setCsrf(me.csrf);

      Api.setUnauthorizedHandler(logoutHandler);

      Router.register('/', PageDashboard);
      Router.register('/devices', PageDevices);
      Router.register('/riwayat', PageRiwayat);
      Router.register('/kirim', PageKirim);
      Router.register('/kontak', PageKontak);
      Router.register('/jadwal', PageJadwal);
      Router.register('/template', PageTemplate);
      Router.register('/bot', PageBot);
      Router.register('/antrean', PageAntrean);
      Router.register('/pengaturan', PagePengaturan);

      Router.init('outlet');

      // Badge jumlah device + antrean di sidebar
      loadDevices(true);
      startPolling(function () {
        if (document.hidden) throw new Error('skip');
        return Api.queueStats().then(function (q) {
          setBadge('queueBadge', (q.pending || 0) + (q.processing || 0));
        });
      }, 12000);
    }).catch(function (err) {
      if (err && err.needLogin) {
        window.location.replace('index.html');
        return;
      }
      lockScreen('Tidak bisa menghubungi server api.php.');
    });
  });

  logoutHandler = function () {
    Api.logout().then(function () {
      window.location.replace('index.html');
    });
  };
})();