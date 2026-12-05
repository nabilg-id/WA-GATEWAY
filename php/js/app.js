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

    function setBodyOpen(open) {
      if (typeof document !== 'undefined' && document.body) {
        document.body.classList.toggle('sidebar-open', open);
      }
    }

    function close() {
      sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
      setBodyOpen(false);
    }

    toggle.addEventListener('click', function () {
      // Backdrop HANYA untuk layar kecil. Di desktop sidebar selalu
      // terlihat, jadi tidak ada yang perlu dibuka - dan overlay gelap di
      // sana hanya membuat layar jadi hitam tanpa memberi manfaat apa pun.
      if (!isRingkas()) return;

      const open = sidebar.classList.toggle('open');
      if (backdrop) backdrop.classList.toggle('open', open);
      setBodyOpen(open);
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

  /**
   * Isi wadah dengan foto profil. Kalau tidak ada atau gagal dimuat, tampilkan inisial.
   * Dipakai sidebar dan halaman Pengaturan. Lewat properti, bukan innerHTML: alamat
   * foto tidak pernah dianggap HTML.
   */
  function isiFotoProfil(wadah, url, inisial) {
    wadah.textContent = '';
    if (!url) {
      wadah.textContent = inisial;
      return;
    }
    const img = document.createElement('img');
    img.referrerPolicy = 'no-referrer';
    img.alt = '';
    img.style.cssText = 'width:100%;height:100%;border-radius:50%;object-fit:cover;';
    img.onerror = function () { wadah.textContent = inisial; };
    img.src = url;
    wadah.appendChild(img);
  }
  window.isiFotoProfil = isiFotoProfil;

  function renderUser(u) {
    WagwStore.user = u;
    const name = $id('userName');
    const role = $id('userRole');
    const av = $id('userAvatar');
    if (name) name.textContent = u.full_name || u.username;
    if (role) {
      let paketLabel = '';
      const tier = u.subscription_tier || 'demo';
      if (u.role === 'superadmin') {
        paketLabel = 'Super Admin (Lifetime)';
      } else if (tier === 'lifetime') {
        paketLabel = 'Paket Lifetime';
      } else if (tier === 'pro') {
        if (u.trial_claimed_at && u.trial_days_left !== undefined) {
          paketLabel = 'Free Trial Pro (' + u.trial_days_left + ' Hari)';
        } else {
          paketLabel = 'Paket Pro';
        }
      } else {
        paketLabel = 'Free';
      }
      role.textContent = (u.business_name ? u.business_name + ' · ' : '') + paketLabel;
    }

    // Banner masa tenggang / paket di atas header (Dikhususkan untuk info paket & tombol upgrade langganan)
    const banner = $id('demoAlertBanner');
    const bannerTitle = banner ? banner.querySelector('.demo-banner-title') : null;
    const btnUpBanner = $id('btnBannerUpgrade');
    if (banner && bannerTitle) {
      const tier = u.subscription_tier || 'demo';
      if (u.role === 'superadmin' || tier === 'lifetime') {
        banner.style.display = 'none';
      } else if (tier === 'pro') {
        // Cek sisa hari paket pro / trial
        const sisaHariPro = (typeof u.trial_days_left === 'number') ? u.trial_days_left : (function () {
          if (!u.subscription_until) return null;
          const expTime = new Date(u.subscription_until.replace(/-/g, '/')).getTime();
          if (isNaN(expTime)) return null;
          return Math.ceil((expTime - Date.now()) / (86400 * 1000));
        })();

        if (sisaHariPro !== null && sisaHariPro <= 7) {
          banner.style.display = 'flex';
          const isTrial = !!u.trial_claimed_at;
          if (sisaHariPro <= 0) {
            bannerTitle.textContent = isTrial
              ? 'Masa Demo / Free Trial 7 hari Anda telah berakhir. Akun kembali ke Paket Free.'
              : 'Masa aktif Paket Pro Anda telah berakhir. Silakan perbarui langganan Anda.';
            if (btnUpBanner) {
              btnUpBanner.innerHTML = 'Upgrade ke Paket Pro<svg class="banner-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
              btnUpBanner.onclick = function (e) { e.preventDefault(); openUpgrade(); };
            }
          } else {
            bannerTitle.textContent = isTrial
              ? 'Free Trial Pro Aktif · Sisa ' + sisaHariPro + ' Hari'
              : 'Masa aktif Paket Pro tersisa ' + sisaHariPro + ' hari lagi. Silakan perbarui langganan Anda.';
            if (btnUpBanner) {
              btnUpBanner.innerHTML = (isTrial ? 'Upgrade ke Pro' : 'Perbarui Paket Pro') + '<svg class="banner-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
              btnUpBanner.onclick = function (e) { e.preventDefault(); openUpgrade(); };
            }
          }
        } else {
          banner.style.display = 'none';
        }
      } else {
        // Paket Free: Tampilkan banner ajakan upgrade ke Paket Pro yang elegan dan profesional
        banner.style.display = 'flex';
        bannerTitle.textContent = 'Tingkatkan kapasitas bisnis Anda: Dapatkan hingga 5 Perangkat WhatsApp, 30 Staf CS, dan 25.000 pesan/bulan dengan Paket Pro.';
        if (btnUpBanner) {
          btnUpBanner.innerHTML = 'Upgrade ke Pro<svg class="banner-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
          btnUpBanner.onclick = function (e) {
            e.preventDefault();
            openUpgrade();
          };
        }
      }
    }

    // Wiring nomor WhatsApp admin pada link upgrade
    const adminPhone = '6285231140001'; // Default direct WhatsApp
    const msgMonth = encodeURIComponent('Halo Admin, saya ingin upgrade ke Paket Bulanan WA-Blast Promo 70% (Rp 49.999). Username saya: ' + (u.username || ''));
    const msgYear = encodeURIComponent('Halo Admin, saya ingin upgrade ke Paket Tahunan WA-Blast Promo 70% (Rp 499.999). Username saya: ' + (u.username || ''));
    const btnMonth = $id('btnOrderMonthly');
    const btnYear = $id('btnOrderYearly');
    if (btnMonth) btnMonth.href = 'https://wa.me/' + adminPhone + '?text=' + msgMonth;
    if (btnYear) btnYear.href = 'https://wa.me/' + adminPhone + '?text=' + msgYear;
    if (av) {
      isiFotoProfil(av, u.avatar_url, initials(u.full_name || u.username));
    }
    window.renderUser = renderUser;
    // Atribut ini dibaca CSS (html[data-role="operator"] .hanya-admin) untuk
    // menyembunyikan tombol pengaturan device yang dibuat dinamis.
    document.documentElement.setAttribute('data-role', u.role || '');
    // Kelola User cuma relevan untuk admin - operator tidak bisa memanggil
    // endpointnya sama sekali (Auth::requireAdmin di server), jadi
    // menyembunyikan menunya mencegah kebingungan, bukan sekadar kosmetik.
    // Teks menu: 'Kelola CS' untuk Admin / Owner Bisnis & Paket Free; 'Kelola User' untuk Superadmin
    const navTextUsers = $id('navTextUsers');
    if (navTextUsers) {
      navTextUsers.textContent = (u.role === 'superadmin') ? 'Kelola User' : 'Kelola CS';
    }

    $all('.admin-only').forEach(function (el) { el.hidden = u.role !== 'admin'; });
    if (u.role === 'superadmin') {
      $all('.admin-only').forEach(function (el) { el.hidden = false; });
    }
    $all('.superadmin-only').forEach(function (el) { el.hidden = u.role !== 'superadmin'; });

    // Menu khusus Pro (seperti Bot Auto Reply) di-hidden untuk paket Free
    const hasPro = !!(u.has_pro_access || u.role === 'superadmin');
    $all('.pro-only').forEach(function (el) { el.hidden = !hasPro; });

    // Info banner untuk pengguna non-PRO (free / demo / kosong)
    const isNonPro = u.role !== 'superadmin' && (!u.subscription_tier || u.subscription_tier === 'demo' || u.subscription_tier === 'free');
    const appMain = $id('appMain');
    if (appMain) {
      let freeBanner = $id('freeTierBanner');
      if (isNonPro) {
        let dismissed = false;
        try { dismissed = sessionStorage.getItem('wagw_free_banner_dismissed') === '1'; } catch (e) {}
        if (!dismissed) {
          if (!freeBanner) {
            freeBanner = el('div', {
              id: 'freeTierBanner',
              class: 'card',
              style: 'margin-bottom:14px;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;border-left:4px solid var(--accent, #2563eb);background:var(--surface-alt, rgba(37,99,235,0.06));'
            }, [
              el('span', {
                style: 'font-size:13.5px;line-height:1.45;',
                text: 'Paket Free/Demo: Maksimal 10 pesan keluar, 1 device, & 1 staf. Upgrade ke PRO untuk kuota lebih besar!'
              }),
              el('div', { style: 'display:flex;align-items:center;gap:8px;' }, [
                el('button', {
                  type: 'button',
                  class: 'btn btn-primary btn-sm',
                  text: 'Upgrade PRO',
                  onclick: function () { Modal.open('modalUpgrade'); }
                }),
                el('button', {
                  type: 'button',
                  class: 'btn btn-ghost btn-sm',
                  'aria-label': 'Tutup banner',
                  text: '×',
                  style: 'font-size:16px;line-height:1;padding:4px 8px;',
                  onclick: function () {
                    freeBanner.remove();
                    try { sessionStorage.setItem('wagw_free_banner_dismissed', '1'); } catch (e) {}
                  }
                })
              ])
            ]);
            appMain.prepend(freeBanner);
          }
        } else if (freeBanner) {
          freeBanner.remove();
        }
      } else if (freeBanner) {
        freeBanner.remove();
      }
    }

    // Notifikasi masa aktif H-3 sebelum paket PRO berakhir
    if (u.subscription_tier === 'pro' && u.subscription_until && u.role !== 'superadmin') {
      const expMs = new Date(String(u.subscription_until).replace(' ', 'T')).getTime();
      if (!isNaN(expMs)) {
        const daysLeft = Math.ceil((expMs - Date.now()) / 86400000);
        if (daysLeft >= 0 && daysLeft <= 3) {
          const msg = daysLeft === 0
            ? 'Masa aktif Paket PRO Anda berakhir hari ini! Perpanjang sekarang agar fitur tetap aktif.'
            : 'Masa aktif Paket PRO Anda tersisa ' + daysLeft + ' hari lagi. Perpanjang sebelum berakhir!';
          try {
            if (!sessionStorage.getItem('wagw_expiry_warned')) {
              sessionStorage.setItem('wagw_expiry_warned', '1');
              setTimeout(function () { Toast.warn(msg); }, 900);
            }
          } catch (e) {}
          const banner = $id('upgradeBanner');
          const bTitle = banner ? banner.querySelector('.banner-title, strong') : null;
          if (banner) banner.hidden = false;
          if (bTitle) bTitle.textContent = msg;
          if (btnUpBanner) {
            btnUpBanner.textContent = 'Perpanjang PRO';
            btnUpBanner.onclick = function (e) {
              e.preventDefault();
              Modal.open('modalUpgrade');
            };
          }
        }
      }
    }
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

    const openUpgrade = function () { Modal.open('modalUpgrade'); };
    const btnUpBanner = $id('btnBannerUpgrade');
    if (btnUpBanner) btnUpBanner.addEventListener('click', openUpgrade);

    const btnWelcomeUp = $id('btnWelcomeUpgrade');
    if (btnWelcomeUp) {
      btnWelcomeUp.addEventListener('click', function () {
        Modal.close('modalWelcomeFree');
        setTimeout(openUpgrade, 200);
      });
    }

    // Menyapu semua .modal-overlay, bukan per id: modal baru yang ditambah
    // ke app.html ikut dapat tombol X tanpa perlu mendaftarkannya di sini.
    $all('.modal-overlay').forEach(wireModalDismiss);

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') Modal.closeAll();
    });

    const logoutBtn = $id('btnLogout');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', function (e) {
        if (e) e.preventDefault();
        confirmDialog({
          title: 'Keluar dari dashboard',
          body: 'Sesi akan diakhiri di browser ini.',
          okText: 'Ya, keluar'
        }).then(function (yes) {
          if (!yes) return;
          try {
            localStorage.setItem('wagw_logout_broadcast', String(Date.now()));
            window.postMessage({ type: 'WABLAST_EXT_LOGOUT' }, '*');
            if (typeof BroadcastChannel !== 'undefined') {
              const bc = new BroadcastChannel('wagw_auth_channel');
              bc.postMessage({ type: 'LOGOUT', ts: Date.now() });
            }
          } catch (err) {}
          Api.logout().finally(function () {
            window.location.href = 'index.html';
          });
        });
      });
    }

    // Sinkronisasi logout real-time ketika user keluar dari Ekstensi Chrome atau tab lain
    window.addEventListener('storage', function (e) {
      if (e && e.key === 'wagw_logout_broadcast' && e.newValue) {
        window.location.replace('index.html');
      }
    });
    try {
      if (typeof BroadcastChannel !== 'undefined') {
        const authBc = new BroadcastChannel('wagw_auth_channel');
        authBc.onmessage = function (ev) {
          if (ev && ev.data && ev.data.type === 'LOGOUT') {
            window.location.replace('index.html');
          }
        };
      }
    } catch (e) {}
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) {
        Api.me().catch(function (err) {
          if (!err || err.needLogin || err.status === 401) {
            window.location.replace('index.html');
          }
        });
      }
    });

    // Cek sesi dulu sebelum mount router
    Api.me().then(function (me) {
      renderUser(me);
      Api.setCsrf(me.csrf);
      // Sinkronkan sesi web aktif ke Ekstensi Chrome secara otomatis (atau kunci jika kuota Free habis)
      try {
        const isProUser = !!(me && (me.has_pro_access || me.role === 'superadmin'));
        const quotaExhausted = !isProUser && me && me.quota && typeof me.quota.remaining === 'number' && me.quota.remaining <= 0;
        if (quotaExhausted) {
          window.postMessage({ type: 'WABLAST_EXT_LOGOUT' }, '*');
        } else if (me && me.api_token) {
          window.postMessage({
            type: 'WABLAST_EXT_AUTH',
            token: me.api_token,
            user: {
              id: me.id,
              username: me.username,
              full_name: me.full_name,
              phone: me.phone || '',
              role: me.role,
              subscription_tier: me.subscription_tier || 'demo',
              subscription_until: me.subscription_until || null,
              is_pro: isProUser
            }
          }, '*');
        }
      } catch (e) {}

      Api.setUnauthorizedHandler(logoutHandler);

      Router.register('/home', PageHome);
      if (typeof PageSuperadmin !== 'undefined') Router.register('/superadmin', PageSuperadmin);
      if (typeof PageInbox !== 'undefined') Router.register('/inbox', PageInbox);
      Router.register('/devices', PageDevices);
Router.register('/kirim', PageKirim);
Router.register('/blast', PageBlast);
      Router.register('/template', PageTemplate);
      Router.register('/bot', PageBot);
      Router.register('/contacts', PageContacts);
      Router.register('/laporan', PageLaporan);
      Router.register('/antrean', PageAntrean);
      Router.register('/jadwal', PageJadwal);
      Router.register('/pengaturan', PagePengaturan);
      Router.register('/users', PageUsers);
      Router.register('/servers', PageServers);
      Router.register('/app-customizer', PageAppCustomizer);
      Router.register('/api-docs', PageApiDocs);

      // Badge jumlah device + antrean di sidebar dimuat SEBELUM router diinisialisasi
      // agar WagwStore.devices terisi sebelum halaman render (terutama saat refresh di #/home)
      loadDevices(true).finally(function () {
        Router.init('outlet');

        // Onboarding: Tampilkan modal fitur terbuka untuk user yang baru mendaftar (terutama Paket Free)
        try {
          const justReg = sessionStorage.getItem('wagw_just_registered');
          if (justReg === '1') {
            sessionStorage.removeItem('wagw_just_registered');
            // Hanya tampilkan jika bukan akun demo/expired, utamanya paket free
            if (me && me.role !== 'operator') {
              Api.appCustomizer().then(function (res) {
                const onb = res && res.onboarding_custom && res.onboarding_custom.onboarding;
                if (onb) {
                  const titleEl = document.querySelector('#modalWelcomeFree .welcome-modal-title');
                  const descEl = document.querySelector('#modalWelcomeFree .welcome-modal-desc');
                  const lang = (localStorage.getItem('wagw_lang') || 'id').toLowerCase();
                  const customTitle = (lang === 'en' ? onb.title_en : onb.title_id) || onb.title_id;
                  const customDesc = (lang === 'en' ? onb.desc_en : onb.desc_id) || onb.desc_id;
                  if (customTitle && titleEl) titleEl.textContent = customTitle;
                  if (customDesc && descEl) descEl.textContent = customDesc;
                }
              }).catch(function () {}).finally(function () {
                setTimeout(function () {
                  Modal.open('modalWelcomeFree');
                }, 450);
              });
            }
          }
        } catch (e) {}
      });

      // Muat konfigurasi harga & metode pembayaran dinamis untuk modal upgrade
      Api.billingConfig().then(function (cfg) {
        if (cfg && cfg.plans) {
          const mAmount = (cfg.plans.monthly && cfg.plans.monthly.amount) || 49999;
          const yAmount = (cfg.plans.yearly && cfg.plans.yearly.amount) || 499999;
          const mOrig = (cfg.plans.monthly && cfg.plans.monthly.original_amount) || 0;
          const yOrig = (cfg.plans.yearly && cfg.plans.yearly.original_amount) || 0;
          
          const mCards = document.querySelectorAll('.pricing-card:not(.featured) .pricing-amount');
          mCards.forEach(function (el) { el.textContent = 'Rp ' + mAmount.toLocaleString('id-ID'); });

          const mOrigCards = document.querySelectorAll('.pricing-card:not(.featured) .pricing-original-price');
          mOrigCards.forEach(function (el) {
            if (mOrig > mAmount) {
              el.textContent = 'Rp ' + mOrig.toLocaleString('id-ID') + ' / bulan';
              el.style.display = '';
            } else {
              el.style.display = 'none';
            }
          });
          const mBadge = document.querySelector('.pricing-card:not(.featured) .pricing-badge-discount');
          if (mBadge) {
            if (mOrig > mAmount) {
              const pct = Math.max(1, Math.round(((mOrig - mAmount) / mOrig) * 100));
              mBadge.textContent = 'Hemat ' + pct + '%';
              mBadge.style.display = '';
            } else {
              mBadge.style.display = 'none';
            }
          }

          const yCards = document.querySelectorAll('.pricing-card.featured .pricing-amount');
          yCards.forEach(function (el) { el.textContent = 'Rp ' + yAmount.toLocaleString('id-ID'); });

          const yOrigCards = document.querySelectorAll('.pricing-card.featured .pricing-original-price');
          yOrigCards.forEach(function (el) {
            if (yOrig > yAmount) {
              el.textContent = 'Rp ' + yOrig.toLocaleString('id-ID') + ' / tahun';
              el.style.display = '';
            } else {
              el.style.display = 'none';
            }
          });
          const yBadge = document.querySelector('.pricing-card.featured .pricing-badge-discount');
          if (yBadge) {
            if (yOrig > yAmount) {
              const pct = Math.max(1, Math.round(((yOrig - yAmount) / yOrig) * 100));
              yBadge.textContent = 'Diskon ' + pct + '%';
              yBadge.style.display = '';
            } else {
              yBadge.style.display = 'none';
            }
          }

          const savingNote = document.querySelector('.pricing-saving-note');
          if (savingNote) {
            const perBulan = Math.round(yAmount / 12);
            if (perBulan < mAmount) {
              const savePct = Math.max(1, Math.round(((mAmount - perBulan) / mAmount) * 100));
              savingNote.textContent = 'Setara hanya ~Rp ' + perBulan.toLocaleString('id-ID') + ' / bulan (Hemat ' + savePct + '% vs bulanan)';
            } else {
              savingNote.textContent = 'Setara ~Rp ' + perBulan.toLocaleString('id-ID') + ' / bulan (Kapasitas 5 Device & 30 Staf)';
            }
          }

          // Sinkronisasi link WhatsApp order jika dipakai fallback
          const adminPhone = '6285231140001';
          const msgMonth = encodeURIComponent('Halo Admin, saya ingin upgrade ke Paket Bulanan WA-Blast Promo (Rp ' + mAmount.toLocaleString('id-ID') + '). Username saya: ' + (me.username || ''));
          const msgYear = encodeURIComponent('Halo Admin, saya ingin upgrade ke Paket Tahunan WA-Blast Promo (Rp ' + yAmount.toLocaleString('id-ID') + '). Username saya: ' + (me.username || ''));
          const btnMonth = $id('btnOrderMonthly');
          const btnYear = $id('btnOrderYearly');
          if (btnMonth) btnMonth.setAttribute('data-msg', msgMonth);
          if (btnYear) btnYear.setAttribute('data-msg', msgYear);
        }
      }).catch(function () {});

      if (Api && typeof Api.publicSettings === 'function') {
        Api.publicSettings().then(function (pub) {
          if (!pub) return;
          if (pub.PRO_MONTHLY_LABEL) {
            const mFeat = document.querySelector('.pricing-card:not(.featured) .pricing-features-list li:first-child strong');
            if (mFeat) mFeat.textContent = pub.PRO_MONTHLY_LABEL;
          }
          if (pub.PRO_YEARLY_LABEL) {
            const yFeat = document.querySelector('.pricing-card.featured .pricing-features-list li:first-child strong');
            if (yFeat) yFeat.textContent = pub.PRO_YEARLY_LABEL;
          }
        }).catch(function () {});
      }

      startPolling(function () {
        if (document.hidden) throw new Error('skip');
        return Api.queueStats().then(function (q) {
          setBadge('queueBadge', (q.pending || 0) + (q.processing || 0));
        });
      }, 12000);
    }).catch(function (err) {
      // Jika butuh login / 401 / unauthenticated, redirect langsung ke index.html
      if (!err || err.needLogin || (err.status === 401)) {
        window.location.replace('index.html');
        return;
      }
      // Tampilkan lock screen hanya jika server benar-benar bermasalah
      lockScreen(err.message || 'Tidak bisa menghubungi server api.php.');
    });
  });

  logoutHandler = function () {
    Api.logout().then(function () {
      window.location.replace('index.html');
    });
  };
})();
