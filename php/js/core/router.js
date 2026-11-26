/* =============================================================================
   WA-Gateway - router hash-based

   Format: #/devices, #/blast, #/jadwal
   Halaman didaftarkan lewat Router.register(path, {title, sub, render, mount, unmount})
   ========================================================================== */

/**
 * Kontrak halaman.
 *
 * Router memanggil page.render() lalu memakai NILAI YANG DIKEMBALIKAN:
 *
 *   {
 *     node : HTMLElement        // isi outlet
 *     ctx  : object             // bebas, diteruskan ke mount
 *     mount(ctx, node) : function|undefined
 *                             // dipanggil SETELAH node masuk DOM.
 *                             // return fungsi stop() untuk cancel polling.
 *   }
 *
 * PENTING: mount ditulis di dalam objek yang di-return, BUKAN di objek
 * halaman. Data yang butuh DOM (mis. $id('...')) hanya boleh dimuat di
 * mount(), karena saat render() dipanggil node belum ada di dokumen.
 */
const Router = {
  routes: {},
  current: null,
  outlet: null,
  cleanup: null,

  init(outletId) {
    Router.outlet = $id(outletId);
    window.addEventListener('hashchange', function () { Router.resolve(); });
    Router.resolve();
  },

  // Tujuan hash kosong / tidak dikenal. Dulu '/', milik Dashboard yang sudah dihapus.
  home: '/home',

  register(path, page) {
    Router.routes[path] = page;
  },

  go(path) {
    if ('#' + path === window.location.hash) {
      Router.resolve();
    } else {
      window.location.hash = path;
    }
  },

  /** Path dari hash sekarang, default ke '/' */
  currentPath() {
    // Query di hash (#/devices?tab=scan) bukan bagian dari nama menu.
    const h = window.location.hash.replace(/^#/, '').split('?')[0];
    return h === '' ? '/' : h;
  },

  /** Nilai ?kunci=... dari hash. Kosong kalau tidak ada. */
  query(key) {
    const g = window.location.hash.split('?')[1] || '';
    const p = new URLSearchParams(g);
    return p.get(key) || '';
  },

  async resolve() {
    const requested = Router.currentPath();
    const curUser = (typeof WagwStore !== 'undefined' && WagwStore.user) ? WagwStore.user : null;

    // Role-based route guards
    if (requested === '/users' && curUser && curUser.role !== 'admin' && curUser.role !== 'superadmin') {
      window.location.hash = Router.home;
      return;
    }
    if (requested === '/servers' && curUser && curUser.role !== 'superadmin') {
      window.location.hash = Router.home;
      return;
    }
    if (requested === '/app-customizer' && curUser && curUser.role !== 'superadmin') {
      window.location.hash = Router.home;
      return;
    }

    const page = Router.routes[requested] || Router.routes[Router.home];

    // Path yang benar-benar dirender (untuk highlight menu). Kalau user
    // ketik route ngawur, highlight harus tetap di Devices, bukan kosong.
    const activePath = Router.routes[requested] ? requested : Router.home;

    if (!page) {
      clear(Router.outlet);
      Router.outlet.appendChild(errorState(new Error('Halaman tidak ditemukan: ' + requested)));
      return;
    }

    // Bersihkan halaman sebelumnya (polling timer, listener, dll)
    if (typeof Router.cleanup === 'function') {
      try { Router.cleanup(); } catch (e) { /* abaikan */ }
    }
    Router.cleanup = null;
    Router.current = activePath;

    // Highlight menu
    $all('.nav-item').forEach(function (a) {
      a.classList.toggle('active', a.getAttribute('href') === '#' + activePath);
    });

    // Judul
    const title = $id('pageTitle');
    const sub = $id('pageSub');
    if (title) title.textContent = page.title || '';
    if (sub) sub.textContent = page.sub || '';

    document.title = (page.title ? page.title + ' - ' : '') + 'WA Blast';

    renderInto(Router.outlet, loadingState('Memuat ' + (page.title || activePath) + '...'));

    try {
      const result = await page.render();
      if (Router.current !== activePath) return; // navigasi sudah berubah
      renderInto(Router.outlet, result.node);

      // mount() ada pada objek yang DIKEMBALIKAN render(), bukan pada
      // objek halaman itu sendiri.
      if (result && typeof result.mount === 'function') {
        Router.cleanup = result.mount(result.ctx || {}, result.node);
      }
      // Kartu pemberitahuan menu ini. Devices bisa dimintai tab tertentu lewat
      // hash (#/devices?tab=scan) - lihat pbKe() di js/core/pemberitahuan.js.
      if (typeof window.tampilkanPemberitahuan === 'function') {
        window.tampilkanPemberitahuan(activePath, {
          tab: Router.query('tab'),
          aksi: Router.query('aksi')
        });
      }
    } catch (err) {
      if (Router.current !== activePath) return;
      if (err && err.needLogin) return; // shell sudah mengunci layar
      renderInto(Router.outlet, errorState(err, function () { Router.resolve(); }));
    }
  }
};

/* --------------------------------------------------------------- polling */

/**
 * Polling dengan interval yang di-serialize: tidak menumpuk request kalau
 * request sebelumnya belum selesai.
 *
 * @param {Function} fn fungsi async
 * @param {number} ms
 * @returns {Function} fungsi stop() untuk dihentikan
 */
function startPolling(fn, ms) {
  let stopped = false;
  let timer = null;
  let running = false;

  async function tick() {
    if (stopped || running) return;
    running = true;
    try {
      await fn();
    } catch (e) {
      // diamkan: polling tidak boleh spam toast
    } finally {
      running = false;
      if (!stopped) timer = setTimeout(tick, ms);
    }
  }

  // Jalankan sekali setelah delay kecil supaya render pertama selesai dulu
  timer = setTimeout(tick, ms);

  return function stop() {
    stopped = true;
    if (timer) clearTimeout(timer);
  };
}