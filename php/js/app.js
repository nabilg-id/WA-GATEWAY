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

    const isRingkas = function () { return window.innerWidth <= 900; };

    function close() {
      sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
    }

    toggle.addEventListener('click', function () {
      // Backdrop HANYA untuk layar kecil. Di desktop sidebar selalu
      // terlihat, jadi tidak ada yang perlu dibuka - dan overlay gelap di
      // sana hanya membuat layar jadi hitam tanpa memberi manfaat apa pun.
      if (!isRingkas()) return;

      const open = sidebar.classList.toggle('open');
      if (backdrop) backdrop.classList.toggle('open', open);
    });

    if (backdrop) backdrop.addEventListener('click', close);
    $all('.nav-item').forEach(function (a) {
      a.addEventListener('click', function () {
        if (isRingkas()) close();
      });
    });

    window.addEventListener('hashchange', function () { if (isRingkas()) close(); });

    // Jendela yang diperbesar dari ukuran HP ke desktop akan meninggalkan
    // .overlay-backdrop.open kalau tidak ditutup di sini. Rules
    // .sidebar.open memang tidak berlaku di desktop, jadi tidak ada yang
    // terlihat bergerak - tapi overlay gelap tetap menutup layar, dan satu
    // satu-satunya jalan keluar adalah resize lagi.
    let ringkasLalu = isRingkas();
    window.addEventListener('resize', function () {
      const sekarang = isRingkas();
      if (ringkasLalu && !sekarang) close();
      ringkasLalu = sekarang;
    });
  }

  /**
   * Menu profil di bawah sidebar (Riwayat, Template, Antrean, Pengaturan).
   *
   * Terbuka sendiri kalau halaman aktif ada di dalamnya: kalau tidak, menu
   * yang sedang disorot Router tersembunyi dan operator tidak tahu sedang
   * di halaman mana.
   */
  function initUserMenu() {
    const toggle = $id('userMenuToggle');
    const menu = $id('userMenu');
    if (!toggle || !menu) return;

    function setOpen(open) {
      menu.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function syncWithRoute() {
      const path = window.location.hash.replace(/^#/, '').split('?')[0];
      if (path && menu.querySelector('.nav-item[data-nav="' + path + '"]')) setOpen(true);
    }

    toggle.addEventListener('click', function () { setOpen(menu.hidden); });
    window.addEventListener('hashchange', syncWithRoute);
    syncWithRoute();
  }

  function renderUser(u) {
    WagwStore.user = u;
    const name = $id('userName');
    const role = $id('userRole');
    const av = $id('userAvatar');
    if (name) name.textContent = u.full_name || u.username;
    if (role) role.textContent = u.role || '';
    if (av) {
      if (u.avatar_url) {
        av.innerHTML = '<img src="' + u.avatar_url + '" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">';
      } else {
        av.textContent = initials(u.full_name || u.username);
      }
    }
    window.renderUser = renderUser;
    // Kelola User cuma relevan untuk admin - operator tidak bisa memanggil
    // endpointnya sama sekali (Auth::requireAdmin di server), jadi
    // menyembunyikan menunya mencegah kebingungan, bukan sekadar kosmetik.
    $all('.admin-only').forEach(function (el) { el.hidden = u.role !== 'admin'; });
    if (u.role === 'superadmin') {
      $all('.admin-only').forEach(function (el) { el.hidden = false; });
    }
    $all('.superadmin-only').forEach(function (el) { el.hidden = u.role !== 'superadmin'; });
  }

  /* --------------------------------------------------------------- init -- */

  document.addEventListener('DOMContentLoaded', function () {
    Toast.init();
    initSidebar();
    initUserMenu();

    $all('[data-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        Modal.close(btn.getAttribute('data-close'));
      });
    });

    // Menyapu semua .modal-overlay, bukan per id: modal baru yang ditambah
    // ke app.html ikut dapat tombol X tanpa perlu mendaftarkannya di sini.
    $all('.modal-overlay').forEach(wireModalDismiss);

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

      Router.register('/home', PageHome);
      Router.register('/devices', PageDevices);
Router.register('/kirim', PageKirim);
Router.register('/blast', PageBlast);
      Router.register('/template', PageTemplate);
      Router.register('/bot', PageBot);
      Router.register('/contacts', PageContacts);
      Router.register('/laporan', PageLaporan);
      Router.register('/antrean', PageAntrean);
      Router.register('/pengaturan', PagePengaturan);
      Router.register('/users', PageUsers);
      Router.register('/servers', PageServers);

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