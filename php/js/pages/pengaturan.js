/* =============================================================================
   Halaman: Pengaturan
   ========================================================================== */

/* --- kunci Gemini milik user yang sedang login ---------------------------
   Ditaruh di halaman akun, bukan di halaman WA Bot, karena kuncinya milik
   orang - bukan milik device. Kalau ada di halaman WA Bot, yang terkunci
   adalah "device ini memakai kunci siapa", dan itu yang membuat operator
   tergoda memakai kunci orang lain.

   Yang tampil ke browser HANYA boolean sudah-terisi atau belum. Nilai
   kuncinya tidak pernah dikirim ke dashboard, jadi form ini juga tidak
   pernah bisa menampilkannya - termasuk untuk operator yang baru
   mengisinya. Itu disengaja: kalau kunci bisa dibaca balik dengan satu
   request, siapa pun yang punya sesi dashboard punya akses ke kuota itu.
   ------------------------------------------------------------------------ */

/**
   Placeholder TIDAK menyebut format kunci.
   Format kunci Google sudah berubah sekali (Standard 'AIza...' -> Auth
   'AQ.Ab...'), dan bisa berubah lagi. Kalau placeholder menyebut format
   tertentu, setiap kali format berubah operator mengira kuncinya salah -
   padahal kuncinya benar saja, cuma berbeda awalan.

   Yang ditampilkan asal kuncinya, bukan bentuk kuncinya.
   -------------------------------------------------------------------- */
function geminiKeyBlock(me) {
  const sudah = !!(me && me.gemini_key_set);
  const aiUsage = (me && me.ai_usage) || { today_hits: 0, daily_limit: 1500, percent: 0, is_limit: false };

  const input = el('input', {
    type: 'password', id: 'gemKey', autocomplete: 'off',
    placeholder: sudah ? 'Sudah diisi - ketik untuk mengganti' : 'Tempel dari Google AI Studio'
  });

  // Komponen Progress Bar & Status Kuota
  const barColor = aiUsage.percent >= 90 ? '#ef4444' : (aiUsage.percent >= 70 ? '#f59e0b' : '#10b981');
  const usageBlock = sudah ? el('div', { class: 'gem-usage', style: 'margin-top:12px;padding:10px;background:var(--bg-subtle, rgba(255,255,255,0.04));border-radius:6px;border:1px solid var(--border)' }, [
    el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;font-size:12px' }, [
      el('span', { style: 'font-weight:600' }, 'Kuota Harian AI (Gemini Free)'),
      el('span', { style: 'font-weight:600;color:' + barColor }, aiUsage.today_hits + ' / ' + aiUsage.daily_limit + ' req (' + aiUsage.percent + '%)')
    ]),
    el('div', { style: 'height:8px;background:var(--border);border-radius:4px;overflow:hidden;width:100%' }, [
      el('div', { style: 'height:100%;width:' + Math.min(100, Math.max(0, aiUsage.percent)) + '%;background:' + barColor + ';transition:width .3s' })
    ]),
    aiUsage.is_limit ? el('div', { class: 'alert alert-danger', style: 'margin-top:8px;padding:6px 10px;font-size:11px' }, [
      '⚠️ Kuota AI harian telah habis (' + aiUsage.today_hits + '/' + aiUsage.daily_limit + '). Bot beralih ke rule manual sampai kuota reset besok (00:00 UTC).'
    ]) : null
  ]) : null;

  return el('div', { style: 'margin-top:14px;padding-top:14px;border-top:1px solid var(--border)' }, [
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Kunci Gemini' }),
      el('span', { class: 'v', id: 'gemKeyStatus' }, [geminiKeyBadge(sudah)])
    ]),
    usageBlock,
    el('div', { class: 'gem-row', style: 'margin-top:10px' }, [
      el('div', { class: 'grow' }, [input]),
      el('button', {
        class: 'btn btn-sm', type: 'button', id: 'gemKeyReveal',
        onclick: function () { toggleGeminiReveal(); }
      }, 'Lihat'),
      el('button', {
        class: 'btn btn-primary btn-sm', type: 'button', id: 'gemKeySave',
        onclick: function () { saveGeminiKey(this); }
      }, 'Simpan'),
      el('button', {
        class: 'btn btn-sm btn-danger', type: 'button', id: 'gemKeyClear',
        onclick: function () { clearGeminiKey(); }
      }, 'Hapus')
    ]),
    // Password diminta ulang: sesi yang tertinggal di laptop lain tidak
    // boleh cukup untuk menyalin kunci.
    el('div', { class: 'gem-row', id: 'gemRevealRow', style: 'display:none' }, [
      el('div', { class: 'grow' }, [
        el('input', { type: 'password', id: 'gemRevealPw', autocomplete: 'current-password',
          placeholder: 'Password akun untuk melihat kunci', 'aria-label': 'Password akun',
          onkeydown: function (e) { if (e.key === 'Enter') revealGeminiKey(); } })
      ]),
      el('button', { class: 'btn btn-sm btn-primary', type: 'button', id: 'gemRevealGo',
        onclick: function () { revealGeminiKey(); } }, 'Tampilkan')
    ]),
    el('div', { class: 'help', style: 'margin-top:8px;line-height:1.6' }, [
      el('span', { style: 'display:block;margin-bottom:6px;font-weight:600' }, 'Cara Mendapatkan API Key Gemini Gratis:'),
      el('ol', { style: 'padding-left:18px;margin:0 0 8px 0;color:var(--text-2);font-size:12px' }, [
        el('li', {}, [
          'Buka ',
          el('a', { href: 'https://aistudio.google.com/app/apikey', target: '_blank', rel: 'noopener noreferrer', style: 'color:var(--accent);font-weight:600;text-decoration:underline' }, 'Google AI Studio (aistudio.google.com)'),
          ' lalu login dengan akun Google Anda.'
        ]),
        el('li', {}, 'Klik tombol "Create API key" (Pilih project atau buat baru secara otomatis).'),
        el('li', {}, 'Salin (Copy) string kunci yang diberikan, lalu tempelkan (Paste) pada kotak di atas.'),
        el('li', {}, 'Klik tombol "Simpan". Bot AI Gemini Anda siap menjawab otomatis 24/7!')
      ]),
      el('div', { style: 'font-size:11.5px;color:var(--text-3)' },
        'Catatan: Kunci ini hanya dipakai oleh device milik akun Anda. Tanpa kunci, bot AI tidak akan merespons pesan dan sistem akan beralih ke rule manual.')
    ])
  ]);
}

/** Lihat: buka baris password. Sembunyikan: kosongkan kunci dari layar. */
function toggleGeminiReveal() {
  const input = $id('gemKey');
  const row = $id('gemRevealRow');
  const btn = $id('gemKeyReveal');
  if (!input || !row || !btn) return;
  if (input.type === 'text') {
    input.value = '';
    input.type = 'password';
    btn.textContent = 'Lihat';
    return;
  }
  row.style.display = row.style.display === 'none' ? '' : 'none';
  if (row.style.display === '') $id('gemRevealPw').focus();
}

function revealGeminiKey() {
  const pw = $id('gemRevealPw');
  const go = $id('gemRevealGo');
  if (!pw || !pw.value) { Toast.warn('Isi password akun dulu.'); return; }
  go.disabled = true;
  Api.revealGeminiKey(pw.value).then(function (r) {
    const input = $id('gemKey');
    input.type = 'text';
    input.value = (r && r.api_key) || '';
    pw.value = '';
    $id('gemRevealRow').style.display = 'none';
    $id('gemKeyReveal').textContent = 'Sembunyikan';
    go.disabled = false;
  }).catch(function (err) {
    go.disabled = false;
    pw.value = '';
    Toast.apiError(err);
  });
}

function geminiKeyBadge(ada) {
  return el('span', { class: 'badge ' + (ada ? 'badge-ok' : 'badge-muted') },
    [ada ? 'sudah diisi' : 'belum diisi']);
}

function setGeminiKeyStatus(ada) {
  const status = $id('gemKeyStatus');
  if (status) status.replaceChildren(geminiKeyBadge(ada));
  if (WagwStore.user) WagwStore.user.gemini_key_set = !!ada;
}

function saveGeminiKey(btn) {
  const input = $id('gemKey');
  const key = input.value.trim();

  if (!key) {
    Toast.warn('API key tidak boleh kosong.');
    input.focus();
    return;
  }

  btn.disabled = true;
  Api.saveGeminiKey(key).then(function () {
    input.value = '';
    Toast.ok('Kunci Gemini disimpan.');
    setGeminiKeyStatus(true);
    btn.disabled = false;
  }).catch(function (err) {
    btn.disabled = false;
    if (err instanceof ApiError && err.fields && err.fields.api_key) {
      Toast.error(String(err.fields.api_key));
    } else {
      Toast.apiError(err);
    }
  });
}

function clearGeminiKey() {
  confirmDialog({
    title: 'Hapus kunci Gemini?',
    body: 'Semua device milikmu akan berhenti memakai AI dan hanya memakai rule manual.',
    okText: 'Hapus'
  }).then(function (yes) {
    if (!yes) return;
    Api.clearGeminiKey().then(function () {
      $id('gemKey').value = '';
      Toast.ok('Kunci Gemini dihapus.');
      setGeminiKeyStatus(false);
    }).catch(Toast.apiError);
  });
}

/* --- WA pemilik ----------------------------------------------------------
   Daftar yang sama dengan dropdown WA Pemilik di Blast & Schedule. Keduanya
   membaca dan menulis lewat /blast/owners, jadi tidak ada salinan lokal yang
   bisa berbeda. Endpoint itu bisa dipakai operator, sedangkan /settings
   hanya admin - itu sebabnya kartu ini tidak menulis OWNER_* lewat /settings.
   ------------------------------------------------------------------------ */
function ownerCardBody() {
  return el('div', {}, [
    el('div', { id: 'pmOwnerList' }, [loadingState('Memuat daftar...')]),
    el('div', { class: 'gem-row', style: 'margin-top:12px' }, [
      el('div', { class: 'grow' }, [
        el('input', { type: 'text', id: 'pmOwnerNew', placeholder: '0812xxxxxxx',
          'aria-label': 'Nomor WA pemilik baru',
          onkeydown: function (e) { if (e.key === 'Enter') { e.preventDefault(); addPmOwner(); } } })
      ]),
      el('button', { class: 'btn btn-primary btn-sm', type: 'button', id: 'pmOwnerAdd',
        onclick: function () { addPmOwner(); } }, 'Tambah & pilih')
    ]),
    el('div', { class: 'help', style: 'margin-top:6px' },
      ['Nomor yang bertanda "dipilih" dipakai tombol Teruskan. Daftar ini sama dengan dropdown WA Pemilik di Blast & Schedule.'])
  ]);
}

function loadPmOwners() {
  if (!$id('pmOwnerList')) return Promise.resolve();
  return Api.blastOwners().then(function (r) {
    renderPmOwners(r || {});
  }).catch(function (err) {
    const box = $id('pmOwnerList');
    if (box) renderInto(box, errorState(err, loadPmOwners));
  });
}

function renderPmOwners(r) {
  const box = $id('pmOwnerList');
  if (!box) return;
  const items = r.items || [];
  if (!items.length) {
    renderInto(box, el('div', { class: 'help', text: 'Belum ada nomor pemilik. Tambah di bawah.' }));
    return;
  }
  renderInto(box, el('div', {}, items.map(function (n) {
    const dipilih = n === r.selected;
    return el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: '+' + n }),
      el('span', { class: 'v' }, [dipilih
        ? el('span', { class: 'badge badge-ok', text: 'dipilih' })
        : el('button', { class: 'btn btn-sm', type: 'button',
            onclick: function () { selectPmOwner(n); } }, 'Pilih')])
    ]);
  })));
}

function selectPmOwner(number) {
  Api.selectBlastOwner(number).then(function () {
    Toast.ok('Nomor pemilik dipilih: +' + number + '.');
    return loadPmOwners();
  }).catch(Toast.apiError);
}

function addPmOwner() {
  const input = $id('pmOwnerNew');
  const n = normalizeOwnerPhone(input ? input.value : '');
  if (!n) {
    Toast.warn('Isi nomor WA pemilik yang valid (min. 9 angka).');
    if (input) input.focus();
    return;
  }
  Api.addBlastOwner(n).then(function () {
    if (input) input.value = '';
    Toast.ok('Nomor +' + n + ' ditambahkan dan dipilih.');
    return loadPmOwners();
  }).catch(Toast.apiError);
}

/** Foto profil: pratinjau, ganti (upload), dan hapus. Dikembalikan dari versi lama. */
function avatarBlock(me) {
  const kotak = el('div', { style: 'width:72px;height:72px;border-radius:50%;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;font-weight:600;flex:0 0 auto;' });
  function gambar(url) {
    // Foto dan fallback inisial lewat isiFotoProfil (app.js), supaya tidak ada salinan kedua.
    const inisial = String(me.full_name || me.username || '?').trim().charAt(0).toUpperCase();
    window.isiFotoProfil(kotak, url, inisial);
  }
  function simpanKeSesi(url) {
    WagwStore.user = Object.assign({}, WagwStore.user || me, { avatar_url: url });
    if (window.renderUser) window.renderUser(WagwStore.user);
  }
  gambar(me.avatar_url || '');

  const input = el('input', { type: 'file', accept: 'image/*', style: 'display:none' });
  input.addEventListener('change', function () {
    const file = input.files && input.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      Toast.warn('Ukuran foto maksimal 2MB.');
      input.value = '';
      return;
    }
    Api.uploadAvatar(file).then(function (hasil) {
      gambar(hasil.avatar_url);
      simpanKeSesi(hasil.avatar_url);
      Toast.ok('Foto profil diperbarui.');
    }).catch(Toast.apiError).then(function () {
      input.value = '';
    });
  });

  const tombolGanti = el('button', { class: 'btn btn-sm', type: 'button' }, [icon('edit', 12), ' Ganti foto']);
  tombolGanti.addEventListener('click', function () { input.click(); });

  const tombolHapus = el('button', { class: 'btn btn-sm btn-danger', type: 'button' }, 'Hapus foto');
  tombolHapus.addEventListener('click', function () {
    // Avatar kosong = hapus foto. Nama lengkap dikirim ulang supaya tidak ikut terhapus.
    Api.updateProfile(me.full_name || '', '').then(function () {
      gambar('');
      simpanKeSesi(null);
      Toast.ok('Foto profil dihapus.');
    }).catch(Toast.apiError);
  });

  return el('div', { class: 'kv', style: 'align-items:center;gap:14px;margin-bottom:10px;' }, [
    kotak, input,
    el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;' }, [tombolGanti, tombolHapus])
  ]);
}

/** Ganti nama lengkap. Memakai endpoint profil yang sama; foto tidak ikut diubah. */
function namaBlock(me) {
  const isian = el('input', { type: 'text', maxlength: '128', value: me.full_name || '', placeholder: 'Nama lengkap' });
  const tombol = el('button', { class: 'btn btn-sm btn-primary', type: 'button' }, 'Simpan nama');
  tombol.addEventListener('click', function () {
    const nama = isian.value.trim();
    if (nama === '') { Toast.warn('Nama tidak boleh kosong.'); isian.focus(); return; }
    tombol.disabled = true;
    // Foto yang sekarang dikirim ulang apa adanya, supaya tidak ikut terhapus.
    Api.updateProfile(nama, (WagwStore.user && WagwStore.user.avatar_url) || '').then(function () {
      WagwStore.user = Object.assign({}, WagwStore.user || me, { full_name: nama });
      if (window.renderUser) window.renderUser(WagwStore.user);
      Toast.ok('Nama diperbarui.');
    }).catch(Toast.apiError).then(function () { tombol.disabled = false; });
  });
  return el('div', { class: 'kv', style: 'align-items:center;gap:10px;margin-bottom:12px;' }, [
    el('span', { class: 'k', text: 'Nama' }),
    el('div', { style: 'display:flex;gap:8px;flex:1;min-width:0;' }, [isian, tombol])
  ]);
}

function usahaBlock(me) {
  // Operator hanya melihat nama usaha pemiliknya; yang mengatur adalah admin.
  if (me.role === 'operator') {
    return el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Nama usaha' }),
      el('span', { class: 'v', text: me.business_name || '-' })
    ]);
  }
  const isian = el('input', { type: 'text', maxlength: '128', value: me.business_name || '', placeholder: 'Contoh: Toko Maju Jaya' });
  const tombol = el('button', { class: 'btn btn-sm btn-primary', type: 'button' }, 'Simpan usaha');
  tombol.addEventListener('click', function () {
    const nama = isian.value.trim();
    tombol.disabled = true;
    const sekarang = WagwStore.user || me;
    Api.updateProfile(sekarang.full_name || '', sekarang.avatar_url || '', nama).then(function () {
      WagwStore.user = Object.assign({}, sekarang, { business_name: nama || null });
      if (window.renderUser) window.renderUser(WagwStore.user);
      Toast.ok(nama ? 'Nama usaha disimpan.' : 'Nama usaha dihapus.');
    }).catch(Toast.apiError).then(function () { tombol.disabled = false; });
  });
  return el('div', { class: 'kv', style: 'align-items:center;gap:10px;margin-bottom:12px;' }, [
    el('span', { class: 'k', text: 'Nama usaha' }),
    el('div', { style: 'display:flex;gap:8px;flex:1;min-width:0;' }, [isian, tombol])
  ]);
}

function buildAccountCard(me) {
  return settingModal('akun', 'Akun',
    'Login sebagai ' + me.username + ' · password dan kunci Gemini', [
    avatarBlock(me),
    namaBlock(me),
    usahaBlock(me),
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Username' }),
      el('span', { class: 'v', text: me.username })
    ]),
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Nama lengkap' }),
      el('span', { class: 'v', text: me.full_name || '-' })
    ]),
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Paket Langganan' }),
      el('span', { class: 'v' }, (function () {
        const tier = me.subscription_tier || 'demo';
        if (tier === 'lifetime') return 'Paket Lifetime';
        if (tier === 'pro') {
          if (me.subscription_until) {
            return 'Paket Pro (Aktif s.d. ' + fmtDateTime(me.subscription_until) + ')';
          }
          return 'Paket Pro';
        }
        // free / demo
        return 'Free';
      })())
    ]),
    // Peran hanya ditampilkan ke superadmin; pemilik dan staf tidak perlu melihatnya.
    me.role === 'superadmin' ? el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Peran' }),
      el('span', { class: 'v', text: me.role })
    ]) : null,
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Login terakhir' }),
      el('span', { class: 'v', text: me.last_login ? fmtDateTime(me.last_login) : '-' })
    ]),
    // Menu isi kunci Gemini tersedia untuk semua pemilik akun/admin
    (me.role === 'admin' || me.role === 'superadmin') ? geminiKeyBlock(me) : null,
    el('div', { class: 'alert alert-warn', style: 'margin-top:14px;' }, [
      el('strong', { text: 'Keamanan Sesi (Semua Perangkat): ' }),
      'Berbeda dengan tombol Keluar biasa di sidebar, tombol "Keluar dari Semua Perangkat" di bawah akan memutus paksa seluruh sesi aktif di browser lain, Ekstensi Chrome, dan Aplikasi Mobile sekaligus (token akses direset).'
    ])
  ], [
    el('button', {
      class: 'btn', type: 'button',
      onclick: function () {
        ('mPwOld').value = '';
        ('mPwNew').value = '';
        ('mPwConf').value = '';
        ('mPwSubmit').disabled = false;
        Modal.open('modalPassword');
      }
    }, [icon('key', 13), 'Ganti Password']),
    el('button', {
      class: 'btn btn-danger', type: 'button',
      onclick: function () {
        confirmDialog({
          title: 'Keluar dari Semua Perangkat?',
          body: 'Semua sesi aktif di browser lain, Ekstensi Chrome, dan Aplikasi Mobile akan langsung diputus. Anda harus login ulang di semua perangkat.',
          okText: 'Ya, Putus Semua Sesi'
        }).then(function (yes) {
          if (!yes) return;
          fetch('api.php/api/v1/auth/logout-all', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-Token': (Api.csrfToken && Api.csrfToken()) || (me && me.csrf) || ''
            },
            body: '{}'
          }).finally(function () {
            try {
              window.postMessage({ type: 'WABLAST_EXT_LOGOUT' }, '*');
              localStorage.setItem('wagw_logout_broadcast', String(Date.now()));
            } catch (e) {}
            window.location.replace('index.html');
          });
        });
      }
    }, 'Keluar dari Semua Perangkat')
  ]);
}

const PagePengaturan = {
  title: 'Pengaturan',
  sub: 'Anti-ban, token bridge, keamanan, dan audit',

  async render() {
    // me dulu, SENDIRIAN: operator tidak boleh memanggil Api.settings()
    // sama sekali (Auth::requireAdmin di server) - memanggilnya lebih dulu
    // lewat Promise.all dulu membuat render() gagal total untuk operator,
    // sebelum sempat tahu dia cuma perlu bagian Akun.
    const me = await Api.me();
    setHeadActions(null);

    const accountCard = buildAccountCard(me);

    if (me.role !== 'admin' && me.role !== 'superadmin') {
      const node = el('div', {}, [
        el('div', { class: 'grid setting-grid' }, [accountCard.tile]),
        accountCard.overlay
      ]);
      return {
        node: node,
        ctx: {},
        mount: function () {
          wirePasswordChange();
          return function () {};
        }
      };
    }

    const settings = await Api.settings();

    /* ---------- WA pemilik ---------- */
    const ownerCard = settingModal('owner', 'WA Pemilik',
      'Nomor tujuan balasan yang diteruskan dari Blast', [ownerCardBody()]);

    /* ---------- token bridge ---------- */
    const tokenCard = settingModal('token', 'Token Bridge Node.js',
      'Token yang dipakai Node.js di VPS', [
      el('div', { class: 'alert alert-warn' }, [
        el('strong', { text: 'Rahasiakan token ini. ' }),
        'Siapa pun yang punya token bisa mengirim pesan lewat device kamu. ' +
        'Token disimpan di file .env Node.js dan TIDAK boleh di-commit ke git.'
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Token (GATEWAY_TOKEN)' }),
        el('div', { class: 'token-box', id: 'tokBox', text: '•••••••••••••••• (tersembunyi)' }),
        el('div', { class: 'gem-row' }, [
          el('button', { class: 'btn btn-sm', type: 'button', id: 'tokReveal',
            onclick: function () { toggleTokenReveal(); } }, 'Lihat'),
          el('button', { class: 'btn btn-sm', type: 'button', id: 'tokCopy',
            onclick: function () { copyToken(); } }, 'Salin')
        ]),
        el('div', { class: 'gem-row', id: 'tokRevealRow', style: 'display:none' }, [
          el('div', { class: 'grow' }, [
            el('input', { type: 'password', id: 'tokRevealPw', autocomplete: 'current-password',
              placeholder: 'Password akun untuk melihat token', 'aria-label': 'Password akun',
              onkeydown: function (e) { if (e.key === 'Enter') revealToken(); } })
          ]),
          el('button', { class: 'btn btn-sm btn-primary', type: 'button', id: 'tokRevealGo',
            onclick: function () { revealToken(); } }, 'Tampilkan')
        ])
      ]),
      el('div', { class: 'kv' }, [
        el('span', { class: 'k', text: 'Base URL api.php' }),
        el('span', { class: 'v', text: settings.GATEWAY_BASE_URL || '-' })
      ]),
      el('div', { class: 'kv' }, [
        el('span', { class: 'k', text: 'Interval poll Node' }),
        el('span', { class: 'v', text: (settings.POLL_INTERVAL_SEC || '3') + ' detik' })
      ]),
      el('div', { class: 'kv' }, [
        el('span', { class: 'k', text: 'Status token' }),
        el('span', { class: 'v' }, [
          el('span', { class: 'badge badge-ok' }, [el('span', { class: 'dot dot-ok' }), 'aktif'])
        ])
      ])
    ], [
      el('button', {
        class: 'btn btn-primary', type: 'button',
        onclick: function () { rotateToken(); }
      }, [icon('refresh', 13), 'Rotasi Token'])
    ]);

    const accountApiTokenCard = settingModal('accountApiToken', 'API Token Integrasi',
      'Untuk menghubungkan WA Contact Saver ke WA Gateway', [
      el('div', { class: 'alert alert-info' }, [
        el('strong', { text: 'Khusus Superadmin. ' }),
        'Token ini memberi akses sebagai akun Superadmin. Simpan hanya di aplikasi tepercaya.'
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'API Token akun' }),
        el('div', { class: 'token-box', id: 'accountApiTokenBox', text: '•••••••••••••••• (tersembunyi)' }),
        el('div', { class: 'gem-row' }, [
          el('button', { class: 'btn btn-sm', type: 'button', id: 'accountApiTokenReveal',
            onclick: toggleAccountApiTokenReveal }, 'Tampilkan / Salin'),
          el('button', { class: 'btn btn-sm', type: 'button', id: 'accountApiTokenCopy',
            onclick: copyAccountApiToken }, 'Salin Token')
        ]),
        el('div', { class: 'gem-row', id: 'accountApiTokenPasswordRow', style: 'display:none' }, [
          el('div', { class: 'grow' }, [
            el('input', { type: 'password', id: 'accountApiTokenPassword', autocomplete: 'current-password',
              placeholder: 'Password akun Superadmin', 'aria-label': 'Password akun Superadmin',
              onkeydown: function (e) { if (e.key === 'Enter') revealAccountApiToken(); } })
          ]),
          el('button', { class: 'btn btn-sm btn-primary', type: 'button', id: 'accountApiTokenConfirm',
            onclick: revealAccountApiToken }, 'Verifikasi & Tampilkan')
        ]),
        el('div', { class: 'help', text: 'Token hanya ditampilkan setelah password diverifikasi. Token Bridge Node.js berbeda.' })
      ])
    ]);

    /* ---------- anti-ban ---------- */
    // Di frontend disajikan dalam satuan DETIK agar ramah bagi pengguna awam,
    // dikonversi otomatis ke ms saat disimpan ke database/server.
    const delayMinSec = Math.max(1, Math.round((parseInt(settings.MESSAGE_DELAY_MIN || '3000', 10)) / 1000));
    const delayMaxSec = Math.max(1, Math.round((parseInt(settings.MESSAGE_DELAY_MAX || '7000', 10)) / 1000));

    const antiBanCard = settingModal('antiban', 'Batas Aman Anti-Ban',
      'Atur jeda santai agar nomor WhatsApp Anda aman dan tidak mudah diblokir', [
      el('div', { class: 'alert alert-info', style: 'margin-bottom:16px;' },
        ['🛡️ Rekomendasi Aman: Jeda acak 3 s/d 7 detik antar pesan dengan batas 20 pesan per menit. Mengirim terlalu cepat bertubi-tubi seperti robot akan memicu deteksi otomatis pemblokiran WhatsApp.']),
      el('div', { class: 'form-grid' }, [
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Jeda Minimal Antar Pesan (detik)', for: 'set_MESSAGE_DELAY_MIN_SEC' }),
          el('input', {
            type: 'number', id: 'set_MESSAGE_DELAY_MIN_SEC', min: '1', max: '60',
            value: String(delayMinSec)
          }),
          el('div', { class: 'help', text: 'Waktu tunggu paling cepat sebelum pesan berikutnya dikirim (misal: 3 detik).' })
        ]),
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Jeda Maksimal Antar Pesan (detik)', for: 'set_MESSAGE_DELAY_MAX_SEC' }),
          el('input', {
            type: 'number', id: 'set_MESSAGE_DELAY_MAX_SEC', min: '1', max: '120',
            value: String(delayMaxSec)
          }),
          el('div', { class: 'help', text: 'Waktu tunggu terlama. Sistem mengacak jeda agar terlihat seperti manusia asli mengetik (misal: 7 detik).' })
        ]),
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Maksimal Pesan Per Menit', for: 'set_MAX_MESSAGES_PER_MINUTE' }),
          el('input', {
            type: 'number', id: 'set_MAX_MESSAGES_PER_MINUTE', min: '1', max: '60',
            value: settings.MAX_MESSAGES_PER_MINUTE || '20'
          }),
          el('div', { class: 'help', text: 'Batas kecepatan aman untuk tiap nomor WhatsApp (standar: 20 pesan/menit).' })
        ]),
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Maksimal Pesan Per Jam', for: 'set_MAX_MESSAGES_PER_HOUR' }),
          el('input', {
            type: 'number', id: 'set_MAX_MESSAGES_PER_HOUR', min: '10', max: '3000',
            value: settings.MAX_MESSAGES_PER_HOUR || '500'
          }),
          el('div', { class: 'help', text: 'Batas kuota kirim per jam per nomor WhatsApp (standar: 500 pesan/jam).' })
        ])
      ])
    ], [
      el('button', {
        class: 'btn btn-primary', type: 'button', id: 'btnSaveAntiBan'
      }, [icon('check', 13), 'Simpan Pengaturan'])
    ]);

    /* ---------- ketik manusia ---------- */
    // Kartu terpisah dari Batas Anti-Ban, bukan digabung. Batas Anti-Ban
    // mengatur SEBERAPA SERING boleh mengirim; kartu ini mengatur SEBERAPA
    // LAMA menunggu sebelum membalas. Nama menunya mirip, tapi angka yang
    // mengaturnya sangat berbeda - menaikkan satu tidak menaikkan yang
    // lain, dan mencampur keduanya bikin operator salah baca.
    const humanTypingFields = [
      { key: 'HUMAN_TYPING', label: 'Aktifkan ketik manusia', help: '0 = langsung kirim seperti sebelumnya. 1 = Indikator "sedang mengetik" plus jeda sebelum kirim.' },
      { key: 'HUMAN_REACTION_MIN_MS', label: 'Jeda reaksi min (ms)', help: 'Waktu baca pesan sebelum "mengetik" dimulai.' },
      { key: 'HUMAN_REACTION_MAX_MS', label: 'Jeda reaksi maks (ms)', help: 'Dipilih acak di antara min dan maks.' },
      { key: 'HUMAN_TYPING_MIN_MS', label: 'Lama "mengetik" min (ms)', help: 'Lantai. Balasan pendek pun tetap perlu waktu.' },
      { key: 'HUMAN_TYPING_MAX_MS', label: 'Lama "mengetik" maks (ms)', help: 'Plafon. WhatsApp menghapus indikator sekitar 25 detik - jangan lebih dari itu.' },
      { key: 'HUMAN_TYPING_CHAR_MS_MIN', label: 'Kecepatan ketik min (ms/karakter)', help: 'Orang mengetik sekitar 40-70 ms per karakter.' },
      { key: 'HUMAN_TYPING_CHAR_MS_MAX', label: 'Kecepatan ketik maks (ms/karakter)', help: 'Dipilih acak per balasan.' }
    ];

    const humanTypingCard = settingModal('ketik', 'Ketik Manusia',
      'Indikator "sedang mengetik" dan jeda sebelum balas', [
      el('div', { class: 'alert alert-info' },
        ['Berlaku untuk SEMUA balasan: AI Gemini, menu flow, dan rule manual. '
         + 'Yang paling menurunkan risiko ban adalah jeda sebelum kirim - '
         + 'balasan yang tiba seketika adalah sinyal bot paling mencolok.']),
      el('div', { class: 'form-grid' }, humanTypingFields.map(function (f) {
        return el('div', { class: 'form-row' }, [
          el('label', { text: f.label, for: 'set_' + f.key }),
          el('input', {
            type: 'number', id: 'set_' + f.key, min: '0',
            value: settings[f.key] === undefined ? '' : settings[f.key]
          }),
          el('div', { class: 'help', text: f.help })
        ]);
      })),
      el('div', { class: 'help', text:
        'Perubahan berlaku paling lama 60 detik. Node.js menyimpan setting '
        + 'ini di cache supaya tidak ada request ke server untuk setiap pesan.' })
    ], [
      el('button', {
        class: 'btn btn-primary', type: 'button', id: 'btnSaveHumanTyping'
      }, [icon('check', 13), 'Simpan'])
    ]);

    /* ---------- WA SCHEDULE ---------- */
    // Di card sendiri, bukan di Operasional: jarak antar pesan untuk pesan
    // terjadwal BUKAN hal yang sama dengan jeda saat kirim. Menyamakan
    // keduanya di satu daftar bikin operator menaikkan satu angka dan
    // mengira yang lain ikut aman.
const scheduleFields = [
  { key: 'SCHEDULE_GAP_MIN_SEC', label: 'Jarak minimum terjadwal (detik)',
    help: 'Bawaan untuk pesan terjadwal yang form importnya kosong.' },
  { key: 'SCHEDULE_GAP_MAX_SEC', label: 'Jarak maksimum terjadwal (detik)',
    help: 'Batas atas 3600 detik (1 jam).' },
  { key: 'SCHEDULE_POLL_INTERVAL_SEC', label: 'Cek jadwal tiap (detik)',
    help: 'Seberapa sering Node.js menanyakan jadwal yang sudah waktunya tiba.' },
  { key: 'SCHEDULE_MAX_BATCH', label: 'Maks baris per import',
    help: 'Baris melebihi batas dibuang dan dilaporkan, bukan dipotong diam-diam.' }
];

const schedulePresetRow = el('div', { class: 'preset-row', id: 'schedPreset' }, [
  el('span', { class: 'preset-label', text: 'Preset interval' }),
  // WAJIB spread. el() hanya meratakan satu level, dan anak yang berupa
  // array akan lolos ke appendChild() sebagai objek - bukan Node - dan
  // halaman gagal total dengan "parameter 1 is not of type 'Node'".
  ...SCHEDULE_PRESET_MENIT.map(function (menit) {
    return el('button', {
      type: 'button',
      class: 'chip-btn',
      'data-sec': String(menit * 60)
    }, [el('span', { text: menit + ' menit' })]);
  })
]);

    const scheduleCard = settingModal('schedule', 'WA Schedule',
      'Jarak antar pesan untuk pesan terjadwal', [
      el('div', { class: 'form-grid' }, scheduleFields.map(function (f) {
        return el('div', { class: 'form-row' }, [
          el('label', { text: f.label, for: 'set_' + f.key }),
          el('input', { type: 'number', id: 'set_' + f.key, min: '1', value: settings[f.key] || '0' }),
          el('div', { class: 'help', text: f.help })
        ]);
      })),
      schedulePresetRow,
      el('div', { class: 'help', text:
        'Preset mengisi jarak minimum dan maksimum sekaligus, jadi jeda jadi '
        + 'tetap. Berbeda = acak, dan acak lebih sulit dideteksi WhatsApp. '
        + 'Preset 1 menit hanya untuk sedikit penerima - pola tetap sependek '
        + 'itu tidak disarankan untuk banyak nomor.' })
    ], [
      el('button', {
        class: 'btn btn-primary', type: 'button', id: 'btnSaveSchedule'
      }, [icon('check', 13), 'Simpan'])
    ]);

    /* ---------- rate limit & retensi ---------- */
    const opsFields = [
      { key: 'ADMIN_RATE_LIMIT', label: 'Rate limit dashboard (req/menit)', help: 'Untuk request dari browser.' },
      { key: 'GATEWAY_RATE_LIMIT', label: 'Rate limit gateway (req/menit)', help: 'Untuk polling Node.js.' },
      { key: 'RETENTION_DAYS', label: 'Retensi riwayat (hari)', help: '0 = simpan selamanya.' },
      { key: 'OFFLINE_AFTER_SEC', label: 'Tandai offline setelah (detik)', help: 'Kalau Node.js tidak melapor selama ini.' },
      { key: 'CLAIM_TIMEOUT_SEC', label: 'Timeout klaim command (detik)', help: 'Command yang macet dikembalikan ke antrean.' }
    ];

    const opsModalChildren = [];
    if (me.role === 'superadmin') {
      opsModalChildren.push(
        el('div', { class: 'form-row hanya-superadmin', style: 'margin-bottom:12px' }, [
          el('label', { text: 'Pendaftaran akun baru', for: 'set_ALLOW_REGISTER' }),
          el('select', { id: 'set_ALLOW_REGISTER' }, [
            el('option', { value: '1', selected: settings.ALLOW_REGISTER !== '0' ? 'selected' : null },
              'Terbuka (siapa pun bisa membuat akun dari login)'),
            el('option', { value: '0', selected: settings.ALLOW_REGISTER === '0' ? 'selected' : null },
              'Ditutup (hanya admin yang bisa membuat akun di Kelola User)')
          ]),
          el('div', { class: 'help', text: 'Bawaan terbuka. Jika ditutup, form pendaftaran di halaman login dinonaktifkan di server.' })
        ])
      );
    }
    opsModalChildren.push(
      el('div', { class: 'form-grid' }, opsFields.map(function (f) {
        return el('div', { class: 'form-row' }, [
          el('label', { text: f.label, for: 'set_' + f.key }),
          el('input', { type: 'number', id: 'set_' + f.key, min: '0', value: settings[f.key] || '0' }),
          el('div', { class: 'help', text: f.help })
        ]);
      }))
    );

    const opsCard = settingModal('ops', 'Operasional',
      'Rate limit, retensi, dan status offline', opsModalChildren, [
      el('button', {
        class: 'btn btn-primary', type: 'button', id: 'btnSaveOps'
      }, [icon('check', 13), 'Simpan'])
    ]);

    /* ---------- session backup & restore ---------- */
    const sessionBackupCard = settingModal('session_backup', 'Cadangan Sesi WhatsApp',
      'Unduh dan pulihkan folder sesi akun WhatsApp dari VPS tanpa SSH', [
      el('div', { class: 'alert alert-info', style: 'margin-bottom:16px' }, [
        el('strong', { text: 'Manajemen Sesi Baileys VPS:' }),
        ' Anda dapat mencadangkan seluruh autentikasi login sesi WhatsApp (.zip) untuk disimpan sebagai arsip darurat, atau merestore kembali sesi tanpa perlu memindai ulang QR code.'
      ]),
      el('div', { class: 'form-grid', style: 'grid-template-columns:1fr 1fr;gap:20px;align-items:start' }, [
        el('div', { class: 'card', style: 'padding:16px;background:var(--bg-subtle, rgba(255,255,255,0.03));border:1px solid var(--border);border-radius:8px' }, [
          el('h4', { style: 'margin:0 0 10px 0;font-size:14px;font-weight:600;display:flex;align-items:center;gap:6px' }, [icon('download', 14), 'Cadangkan Sesi (Backup ZIP)']),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Pilih Device Terhubung', for: 'bkpDeviceSelect' }),
            el('select', { id: 'bkpDeviceSelect' }, [
              el('option', { value: '' }, '-- Memuat daftar device... --')
            ]),
            el('div', { class: 'help', text: 'VPS akan membaca folder sesi Baileys dan mengompresinya menjadi arsip ZIP.' })
          ]),
          el('div', { style: 'margin-top:14px' }, [
            el('button', { class: 'btn btn-primary btn-sm', type: 'button', id: 'btnTriggerBackup' }, [icon('download', 13), 'Buat Cadangan Baru'])
          ]),
          el('div', { id: 'bkpProgressBox', style: 'margin-top:12px;display:none' })
        ]),
        el('div', { class: 'card', style: 'padding:16px;background:var(--bg-subtle, rgba(255,255,255,0.03));border:1px solid var(--border);border-radius:8px' }, [
          el('h4', { style: 'margin:0 0 10px 0;font-size:14px;font-weight:600;display:flex;align-items:center;gap:6px' }, [icon('refresh', 14), 'Pulihkan Sesi (Restore ZIP)']),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Device Tujuan', for: 'rstDeviceSelect' }),
            el('select', { id: 'rstDeviceSelect' }, [
              el('option', { value: '' }, '-- Memuat daftar device... --')
            ]),
            el('div', { class: 'help', text: 'Sesi akan dipulihkan ke folder device ini di VPS Node.js.' })
          ]),
          el('div', { class: 'form-row', style: 'margin-top:10px' }, [
            el('label', { text: 'Pilih Berkas ZIP Cadangan', for: 'rstZipFile' }),
            el('input', { type: 'file', id: 'rstZipFile', accept: '.zip' }),
            el('div', { class: 'help', text: 'File ZIP wajib memuat berkas autentikasi (creds.json).' })
          ]),
          el('div', { style: 'margin-top:14px' }, [
            el('button', { class: 'btn btn-danger btn-sm', type: 'button', id: 'btnTriggerRestore' }, [icon('check', 13), 'Pulihkan Sesi ke VPS'])
          ]),
          el('div', { id: 'rstProgressBox', style: 'margin-top:12px;display:none' })
        ])
      ]),
      el('div', { style: 'margin-top:20px' }, [
        el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:8px' }, [
          el('h4', { style: 'margin:0;font-size:13px;font-weight:600' }, 'Daftar Berkas Cadangan Tersedia'),
          el('button', { class: 'btn btn-ghost btn-sm', type: 'button', id: 'btnRefreshBackups' }, [icon('refresh', 12), 'Segarkan'])
        ]),
        el('div', { id: 'sessionBackupsTable' }, loadingState('Memuat riwayat cadangan...'))
      ])
    ], []);

    /* ---------- audit ---------- */
    const auditCard = settingModal('audit', me.role === 'superadmin' ? 'Aksi Terakhir' : 'Aktivitas Tim',
      me.role === 'superadmin' ? 'Jejak audit aksi yang mengubah data' : 'Aksi Anda dan operator Anda: blast, pesan, jadwal, template', [
      el('div', { class: 'form-row', style: 'margin-bottom:12px' }, [
        el('label', { text: 'Kelompok', for: 'auditGrup' }),
        el('select', { id: 'auditGrup', onchange: function () { loadAudit(); } }, [
          el('option', { value: '', text: 'Semua aktivitas' }),
          el('option', { value: 'blast', text: 'Blast' }),
          el('option', { value: 'pesan', text: 'Pesan' }),
          el('option', { value: 'jadwal', text: 'Jadwal' }),
          el('option', { value: 'template', text: 'Template' }),
          el('option', { value: 'kontak', text: 'Kontak' })
        ])
      ]),
      el('div', { id: 'auditTable' }, loadingState('Memuat audit log...'))
    ], []);

    const inboxVisEnabled = String(settings.INBOX_ENABLED_FOR_USERS || '0') === '1';
    const inboxVisCard = settingModal('inbox_visibility', 'Fitur Inbox Chat User',
      'Aktifkan atau nonaktifkan menu Inbox Chat untuk user biasa (default: hanya Superadmin).',
      [
        el('div', { style: 'display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;border:1px solid var(--border,#e5e7eb);border-radius:10px;' }, [
          el('div', {}, [
            el('div', { style: 'font-weight:700;font-size:13px;', text: 'Tampilkan Inbox Chat ke User' }),
            el('div', { id: 'inboxVisStatusText', class: 'help', text: inboxVisEnabled ? 'Status: Aktif (User biasa bisa mengakses Inbox Chat)' : 'Status: Nonaktif (Hanya Superadmin)' })
          ]),
          el('button', {
            type: 'button',
            id: 'btnToggleInboxVis',
            class: inboxVisEnabled ? 'btn btn-sm btn-danger' : 'btn btn-sm btn-primary',
            text: inboxVisEnabled ? 'Nonaktifkan untuk User' : 'Aktifkan untuk User',
            onclick: function () {
              const btn = this;
              const nextVal = btn.textContent.indexOf('Aktifkan') !== -1;
              btn.disabled = true;
              Api.post('/settings/inbox-visibility', { enabled: nextVal }).then(function (res) {
                const on = !!(res && res.enabled);
                window._inboxEnabledForUsers = on;
                btn.className = on ? 'btn btn-sm btn-danger' : 'btn btn-sm btn-primary';
                btn.textContent = on ? 'Nonaktifkan untuk User' : 'Aktifkan untuk User';
                const st = $id('inboxVisStatusText');
                if (st) st.textContent = on ? 'Status: Aktif (User biasa bisa mengakses Inbox Chat)' : 'Status: Nonaktif (Hanya Superadmin)';
                Toast.ok(on ? 'Inbox Chat diaktifkan untuk user.' : 'Inbox Chat dinonaktifkan untuk user.');
              }).catch(Toast.apiError).finally(function () { btn.disabled = false; });
            }
          })
        ])
      ], []);

    /* ---------- Paywuz Payment Gateway (Khusus Superadmin) ---------- */
    const pricingCard = settingModal('pricing', 'Tarif Paket & Kupon Promo',
      'Atur harga asli, harga coret (gimmick), dan kode kupon promo yang tersinkron ke landing page, web, dan mobile app.',
      [
        el('div', { class: 'form-grid', style: 'grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px' }, [
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Harga Paket Bulanan (Rp)', for: 'set_PLAN_PRICE_MONTHLY' }),
            el('input', {
              type: 'number', id: 'set_PLAN_PRICE_MONTHLY', min: '1000', step: '1000',
              value: settings.PLAN_PRICE_MONTHLY || '49999'
            }),
            el('div', { class: 'help', text: 'Harga paket per bulan untuk checkout & dashboard.' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Harga Paket Tahunan (Rp)', for: 'set_PLAN_PRICE_YEARLY' }),
            el('input', {
              type: 'number', id: 'set_PLAN_PRICE_YEARLY', min: '1000', step: '1000',
              value: settings.PLAN_PRICE_YEARLY || '499999'
            }),
            el('div', { class: 'help', text: 'Harga paket 12 bulan.' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Harga Awal / Coret Bulanan (Rp)', for: 'set_PLAN_PRICE_MONTHLY_ORIGINAL' }),
            el('input', {
              type: 'number', id: 'set_PLAN_PRICE_MONTHLY_ORIGINAL', min: '0', step: '1000',
              value: settings.PLAN_PRICE_MONTHLY_ORIGINAL || '0'
            }),
            el('div', { class: 'help', text: 'Opsional (gimmick coret). Isi 0 jika tidak ingin menampilkan harga coret.' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Harga Awal / Coret Tahunan (Rp)', for: 'set_PLAN_PRICE_YEARLY_ORIGINAL' }),
            el('input', {
              type: 'number', id: 'set_PLAN_PRICE_YEARLY_ORIGINAL', min: '0', step: '1000',
              value: settings.PLAN_PRICE_YEARLY_ORIGINAL || '0'
            }),
            el('div', { class: 'help', text: 'Opsional (gimmick coret). Isi 0 jika tidak ingin menampilkan harga coret.' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Limit Pesan PRO Bulanan', for: 'set_PRO_MONTHLY_MESSAGE_LIMIT' }),
            el('input', {
              type: 'number', id: 'set_PRO_MONTHLY_MESSAGE_LIMIT', min: '0',
              value: settings.PRO_MONTHLY_MESSAGE_LIMIT || '0'
            }),
            el('div', { class: 'help', text: '0 = Unlimited' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Label Fitur PRO Bulanan', for: 'set_PRO_MONTHLY_LABEL' }),
            el('input', {
              type: 'text', id: 'set_PRO_MONTHLY_LABEL', placeholder: 'Unlimited Pesan',
              value: settings.PRO_MONTHLY_LABEL || ''
            }),
            el('div', { class: 'help', text: 'Ditampilkan pada kartu Paket Bulanan di modal upgrade.' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Limit Pesan PRO Tahunan', for: 'set_PRO_YEARLY_MESSAGE_LIMIT' }),
            el('input', {
              type: 'number', id: 'set_PRO_YEARLY_MESSAGE_LIMIT', min: '0',
              value: settings.PRO_YEARLY_MESSAGE_LIMIT || '0'
            }),
            el('div', { class: 'help', text: '0 = Unlimited' })
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Label Fitur PRO Tahunan', for: 'set_PRO_YEARLY_LABEL' }),
            el('input', {
              type: 'text', id: 'set_PRO_YEARLY_LABEL', placeholder: 'Unlimited Pesan',
              value: settings.PRO_YEARLY_LABEL || ''
            }),
            el('div', { class: 'help', text: 'Ditampilkan pada kartu Paket Tahunan di modal upgrade.' })
          ])
        ]),
        el('hr', { style: 'margin:16px 0;border:0;border-top:1px solid var(--border)' }),
        el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:10px' }, [
          el('h4', { style: 'margin:0;font-size:14px;font-weight:600' }, 'Daftar Kupon / Voucher Promo'),
          el('button', { type: 'button', class: 'btn btn-sm btn-secondary', id: 'btnAddCoupon' }, '+ Tambah Kupon')
        ]),
        el('div', { class: 'help', style: 'margin-bottom:10px' }, 'Isi Kuota Maks = 1 untuk sistem rebutan (cepat-cepatan). Jika sudah dipakai 1x, user berikutnya otomatis ditolak.'),
        el('div', { id: 'couponListWrap',
          'data-coupons': settings.PROMO_COUPONS || (settings.PROMO_COUPON_CODE ? JSON.stringify([{ code: settings.PROMO_COUPON_CODE, percent: parseInt(settings.PROMO_COUPON_PERCENT || '0', 10) || 0, max_uses: 0, used_count: 0 }]) : '[]'),
          style: 'display:flex;flex-direction:column;gap:8px;margin-bottom:14px'
        }),
        el('hr', { style: 'margin:16px 0;border:0;border-top:1px solid var(--border)' }),
        el('div', { class: 'form-row', style: 'margin-bottom:12px' }, [
          el('label', { text: 'Nomor WA Notifikasi Upgrade PRO (Opsional)', for: 'set_UPGRADE_NOTIFY_WA' }),
          el('input', {
            type: 'text', id: 'set_UPGRADE_NOTIFY_WA', placeholder: 'Contoh: 6285231140001',
            value: settings.UPGRADE_NOTIFY_WA || ''
          }),
          el('div', { class: 'help', text: 'Otomatis kirim pesan WA ke nomor ini setiap ada user yang berhasil upgrade ke PRO.' })
        ]),
        el('div', { class: 'form-actions' }, [
          el('button', { type: 'button', class: 'btn btn-primary', id: 'btnSavePricing' }, 'Simpan Tarif & Kupon')
        ])
      ],
      'tag'
    );

    const paywuzCard = settingModal('paywuz', 'Payment Gateway (Paywuz)',
      'Pengaturan API Key, Webhook, dan metode pembayaran otomatis Paywuz', [
      el('div', { class: 'alert alert-info', style: 'margin-bottom:14px' }, [
        'Paywuz digunakan untuk memproses pembayaran langganan (QRIS & Virtual Account) secara instan dan otomatis. Dapatkan API Key di ',
        el('a', { href: 'https://paywuz.id/docs', target: '_blank', rel: 'noopener', style: 'color:var(--primary);text-decoration:underline' }, 'paywuz.id/docs'),
        '.'
      ]),
      el('div', { class: 'form-row', style: 'margin-bottom:12px' }, [
        el('label', { text: 'Paywuz API Key', for: 'set_PAYWUZ_API_KEY' }),
        el('input', {
          type: 'password', id: 'set_PAYWUZ_API_KEY',
          placeholder: 'pk_sand_... atau pk_live_...',
          value: settings.PAYWUZ_API_KEY || ''
        }),
        el('div', { class: 'help', text: 'API Key Proyek Paywuz Anda. Berfungsi juga sebagai Secret Key verifikasi webhook HMAC-SHA256.' })
      ]),
      el('div', { class: 'form-row', style: 'margin-bottom:12px' }, [
        el('label', { text: 'Environment Mode', for: 'set_PAYWUZ_ENV' }),
        el('select', { id: 'set_PAYWUZ_ENV' }, [
          el('option', { value: 'sandbox', selected: settings.PAYWUZ_ENV !== 'production' ? 'selected' : null }, 'Sandbox (Pengujian / Demo)'),
          el('option', { value: 'production', selected: settings.PAYWUZ_ENV === 'production' ? 'selected' : null }, 'Production (Transaksi Asli / Live)')
        ]),
        el('div', { class: 'help', text: 'Pilih Sandbox untuk uji coba transaksi simulasi, atau Production untuk menerima pembayaran riil.' })
      ]),
      el('hr', { style: 'margin:16px 0;border:0;border-top:1px solid var(--border)' }),
      el('h4', { style: 'margin:0 0 10px 0;font-size:14px;font-weight:600' }, 'Pengaturan Saluran Pembayaran (Saklar QRIS)'),
      el('div', { class: 'form-row', style: 'margin-bottom:12px' }, [
        el('label', { text: 'Status Saluran QRIS', for: 'set_PAYWUZ_QRIS_ENABLED' }),
        el('select', { id: 'set_PAYWUZ_QRIS_ENABLED' }, [
          el('option', { value: '1', selected: settings.PAYWUZ_QRIS_ENABLED !== '0' ? 'selected' : null }, 'Tampilkan di Halaman Checkout (Aktif)'),
          el('option', { value: '0', selected: settings.PAYWUZ_QRIS_ENABLED === '0' ? 'selected' : null }, 'Sembunyikan dari Halaman Checkout (Nonaktif)')
        ]),
        el('div', { class: 'help', text: 'Saklar ON/OFF menampilkan opsi QRIS pada halaman checkout.' })
      ]),
      el('div', { class: 'form-row', style: 'margin-bottom:14px' }, [
        el('label', { text: 'Kondisi Jaringan QRIS', for: 'set_PAYWUZ_QRIS_STATUS' }),
        el('select', { id: 'set_PAYWUZ_QRIS_STATUS' }, [
          el('option', { value: 'maintenance', selected: settings.PAYWUZ_QRIS_STATUS !== 'normal' ? 'selected' : null }, 'Gangguan (Badge "Gangguan" & Dinonaktifkan/Disabled)'),
          el('option', { value: 'normal', selected: settings.PAYWUZ_QRIS_STATUS === 'normal' ? 'selected' : null }, 'Lancar / Normal (Tanpa Peringatan & Bisa Dipilih)')
        ]),
        el('div', { class: 'help', text: 'Jika ON (Gangguan), kartu QRIS diberi badge merah "Gangguan" serta dikunci/disabled saat di-hover sehingga user tidak bisa memilih QRIS.' })
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'URL Webhook Paywuz (Salin ke Dashboard Paywuz)' }),
        el('div', { style: 'display:flex;gap:8px;align-items:center' }, [
          el('input', {
            type: 'text', readonly: true,
            value: window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '') + '/api/v1/billing/webhook',
            style: 'background:var(--bg-subtle);font-family:monospace;font-size:12px'
          }),
          el('button', {
            class: 'btn btn-secondary btn-sm', type: 'button',
            onclick: function () {
              const url = window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '') + '/api/v1/billing/webhook';
              navigator.clipboard.writeText(url).then(function () {
                Toast.success('URL Webhook berhasil disalin!');
              });
            }
          }, 'Salin')
        ]),
        el('div', { class: 'help', text: 'Masukkan URL ini pada Webhook Settings di Dashboard Paywuz agar status pembayaran terupdate otomatis.' })
      ])
    ], [
      el('button', {
        class: 'btn btn-primary', type: 'button', id: 'btnSavePaywuz'
      }, [icon('check', 13), 'Simpan'])
    ]);

    // Modal ditaruh di node halaman, bukan document.body: router mengganti
    // node ini tiap navigasi, jadi modal ikut hilang dan tidak menumpuk
    // dengan id kembar (set_*, btnSave*) setiap kali Pengaturan dibuka.
    // Token bridge dan audit hanya untuk superadmin; server menolak keduanya
    // untuk admin, jadi tampilannya disembunyikan juga (bukan hanya dibiarkan rusak).
    // Token bridge hanya untuk superadmin
    if (me.role !== 'superadmin') {
      tokenCard.tile.classList.add('hanya-superadmin');
      accountApiTokenCard.tile.classList.add('hanya-superadmin');
    }
    const sections = [
      accountCard, ownerCard, tokenCard, accountApiTokenCard, antiBanCard, humanTypingCard, scheduleCard,
      inboxVisCard, pricingCard, paywuzCard, sessionBackupCard, opsCard, auditCard,
    ];
    const node = el('div', {}, [
      el('div', { class: 'grid setting-grid' }, sections.filter(function (s) {
        // Khusus role admin (owner bisnis), hanya tampilkan:
        // 1. Akun & Profil Bisnis
        // 2. WA Pemilik (Penerusan)
        // 3. Batas Anti-Ban
        // 4. Aktivitas Tim (Audit Log)
        if (me.role === 'superadmin') {
          return true;
        }
        return s === accountCard || s === ownerCard || s === antiBanCard || s === auditCard;
      }).map(function (s) { return s.tile; }))
    ].concat(sections.map(function (s) { return s.overlay; })));

    // Tidak ada flag "sekali saja" di sini.
    //
    // Router memanggil render() pada SETIAP navigasi lalu mengganti isi
    // outlet dengan node yang baru, jadi semua tombol di bawah dibangun
    // ulang setiap kali halaman dibuka. Kalau wirePengaturan() dijaga
    // flag supaya hanya jalan sekali, listener-nya akan menempel ke
    // element dari kunjungan pertama - yang sudah lepas dari DOM. Gejalanya
    // klik tidak mengubah apa-apa, dan hanya muncul setelah pindah halaman
    // sekali, sehingga sulit dikaitkan ke perubahan yang baru dibuat.
    //
    // devices.js boleh pakai pola itu karena modalnya ada di app.html,
    // di luar node halaman. Yang ditambai di sini semuanya hidup di dalam
    // node halaman, jadi harus ditambai ulang tiap render.
    return {
      node: node,
      ctx: {},
      mount: function () {
        // Dipanggil router SETELAH node masuk DOM - syarat $id() bisa
        // menemukan element yang benar.
        wirePengaturan();
        loadAudit();
        loadPmOwners();
        if (me.role === 'superadmin') loadSessionBackups();

        // Jika navigasi memiliki query ?modal=akun, buka otomatis modal Akun
        if (Router.query('modal') === 'akun') {
          Modal.open('setModal_akun');
          // Fokuskan ke input Kunci Gemini agar user langsung tertuju
          setTimeout(function () {
            const gemInput = $id('gemKey');
            if (gemInput) {
              gemInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
              gemInput.focus();
            }
          }, 250);
        }

        // Auto-refresh real-time: daftar cadangan sesi diperbarui otomatis jika modal backup sedang terbuka
        return startPolling(function () {
          const modal = $id("setModal_session_backup");
          if (modal && modal.classList.contains("open")) {
            return loadSessionBackupsList(true);
          }
          return Promise.resolve();
        }, 3000);
      }
    };
  }
};

/**
 * Satu bagian Pengaturan = kotak menu di halaman + modal berisi formnya.
 *
 * Tombol X dan klik di area luar dipasang di sini, bukan lewat
 * wireModalDismiss(): fungsi itu hanya menyapu modal statis di app.html
 * saat start, sedangkan modal ini dibuat ulang setiap halaman dibuka.
 *
 * @returns {{tile: HTMLElement, overlay: HTMLElement}}
 */
function settingModal(key, title, sub, body, foot) {
  const id = 'setModal_' + key;
  const overlay = el('div', {
    class: 'modal-overlay', id: id,
    onclick: function (e) { if (e.target === this) Modal.close(id); }
  }, [
    el('div', { class: 'modal wide' }, [
      el('div', { class: 'modal-head' }, [
        el('h3', { text: title }),
        el('button', {
          class: 'btn btn-ghost btn-icon modal-x', type: 'button', 'aria-label': 'Tutup',
          onclick: function () { Modal.close(id); }
        }, [icon('x', 16)])
      ]),
      el('div', { class: 'modal-body' }, body),
      foot && foot.length ? el('div', { class: 'modal-foot' }, foot) : null
    ])
  ]);
  const tile = el('button', {
    class: 'card setting-tile', type: 'button',
    onclick: function () { Modal.open(id); }
  }, [
    el('h3', { text: title }),
    el('div', { class: 'sub', text: sub })
  ]);
  return { tile: tile, overlay: overlay };
}

/* --- preset interval ------------------------------------------------------
 * WAJIB DI LUAR render().
 *
 * applySchedulePreset() dipanggil dari wirePengaturan(), yang berada di
 * level modul. Kalau deklarasi ini diletakkan di dalam render(), browser
 * melempar "ReferenceError: applySchedulePreset is not defined" saat preset
 * diklik - dan karena listener-nya sudah terpasang, kliknya terlihat berhasil
 * tanpa mengubah apa-apa. Persis gejala yang dilaporkan operator.
 *
 * Yang di bawah disimpan dalam MENIT, bukan detik. Alasannya praktis:
 * form ini satu-satunya tempat operator mengatakan "kirim tiap 5 menit",
 * dan menulis 300 di situ tidak berarti apa pun tanpa konversi di kepala.
 *
 * Preset 1 menit tetap ada karena berguna untuk sedikit penerima - tapi pola
 * tetap sependek itu justru yang paling gampang dideteksi WhatsApp dibanding
 * jeda acak. Karena itu ada peringatan di bawah, dan karena itu preset kedua
 * naik ke 3 menit.
 * ------------------------------------------------------------------------ */
const SCHEDULE_PRESET_MENIT = [1, 3, 5, 10, 30];

/**
 * Isi kedua field jarak sekaligus dari satu nilai detik.
 *
 * Minimum dan maksimum sengaja diisi nilai yang sama supaya jeda jadi
 * tetap persis, bukan acak. Kalau hanya minimum yang terisi, batas atas
 * tetap nilai lama - hasil akhirnya rentang acak, dan operator menekan
 * preset lalu tidak melihat perubahan apa pun.
 *
 * @param {number} sec jeda dalam detik
 * @returns {boolean} false kalau fieldnya tidak ada di markup
 */
function applySchedulePreset(sec) {
  const min = $id('set_SCHEDULE_GAP_MIN_SEC');
  const max = $id('set_SCHEDULE_GAP_MAX_SEC');
  if (!min || !max) return false;
  min.value = String(sec);
  max.value = String(sec);
  return true;
}

/* ---------------------------------------------------------------- aksi --- */

function wirePengaturan() {
  wirePasswordChange();

  const btnSaveAntiBan = $id('btnSaveAntiBan');
  if (btnSaveAntiBan) {
    btnSaveAntiBan.addEventListener('click', function () {
      const btn = this;
      const minSec = parseInt(val('set_MESSAGE_DELAY_MIN_SEC') || '3', 10);
      const maxSec = parseInt(val('set_MESSAGE_DELAY_MAX_SEC') || '7', 10);
      const perMin = parseInt(val('set_MAX_MESSAGES_PER_MINUTE') || '20', 10);
      const perHour = parseInt(val('set_MAX_MESSAGES_PER_HOUR') || '500', 10);

      if (minSec <= 0 || maxSec <= 0 || minSec > maxSec) {
        Toast.warn('Jeda minimal tidak boleh lebih besar dari jeda maksimal.');
        return;
      }

      btn.disabled = true;
      Api.updateSettings({
        MESSAGE_DELAY_MIN: String(minSec * 1000),
        MESSAGE_DELAY_MAX: String(maxSec * 1000),
        MAX_MESSAGES_PER_MINUTE: String(perMin),
        MAX_MESSAGES_PER_HOUR: String(perHour)
      }).then(function () {
        btn.disabled = false;
        Toast.ok('Batas Anti-Ban berhasil disimpan.');
      }).catch(function (err) {
        btn.disabled = false;
        Toast.apiError(err);
      });
    });
  }

  const btnSaveSchedule = $id('btnSaveSchedule');
  if (btnSaveSchedule) {
    btnSaveSchedule.addEventListener('click', function () {
      const keys = ['SCHEDULE_GAP_MIN_SEC', 'SCHEDULE_GAP_MAX_SEC',
                    'SCHEDULE_POLL_INTERVAL_SEC', 'SCHEDULE_MAX_BATCH'];
      saveSettings(keys, this, 1);
    });
  }

  const preset = $id('schedPreset');
  if (preset) {
    $all('#schedPreset .chip-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        applySchedulePreset(Number(this.getAttribute('data-sec')));
      });
    });
  }

  const btnSaveOps = $id('btnSaveOps');
  if (btnSaveOps) {
    btnSaveOps.addEventListener('click', function () {
      const keys = ['ADMIN_RATE_LIMIT', 'GATEWAY_RATE_LIMIT', 'RETENTION_DAYS',
                    'OFFLINE_AFTER_SEC', 'CLAIM_TIMEOUT_SEC'];
      if (me.role === 'superadmin') {
        keys.unshift('ALLOW_REGISTER');
      }
      saveSettings(keys, this, 0);
    });
  }

  const btnSaveHumanTyping = $id('btnSaveHumanTyping');
  if (btnSaveHumanTyping) {
    btnSaveHumanTyping.addEventListener('click', function () {
      const keys = ['HUMAN_TYPING', 'HUMAN_REACTION_MIN_MS', 'HUMAN_REACTION_MAX_MS',
                    'HUMAN_TYPING_MIN_MS', 'HUMAN_TYPING_MAX_MS',
                    'HUMAN_TYPING_CHAR_MS_MIN', 'HUMAN_TYPING_CHAR_MS_MAX'];
      saveSettings(keys, this, 0);
    });
  }

  const couponListWrap = $id('couponListWrap');
  const btnAddCoupon = $id('btnAddCoupon');
  let couponRows = [];
  if (couponListWrap) {
    try {
      const parsed = JSON.parse(couponListWrap.getAttribute('data-coupons') || '[]');
      if (Array.isArray(parsed)) couponRows = parsed;
    } catch (_) {}
  }

  function renderCouponRows() {
    if (!couponListWrap) return;
    couponListWrap.innerHTML = '';
    if (!couponRows.length) {
      couponListWrap.appendChild(el('div', { class: 'cell-sub', text: 'Belum ada kupon promo. Klik "+ Tambah Kupon" untuk membuat.' }));
      return;
    }
    couponRows.forEach(function (c, idx) {
      const row = el('div', { style: 'display:grid;grid-template-columns:1.3fr 0.8fr 0.9fr auto;gap:8px;align-items:center;padding:8px;border:1px solid var(--border);border-radius:8px;' }, [
        el('input', {
          type: 'text', placeholder: 'KODE (mis: FLASH1)', value: c.code || '',
          style: 'text-transform:uppercase;',
          oninput: function () { couponRows[idx].code = this.value.toUpperCase(); }
        }),
        el('input', {
          type: 'number', min: '1', max: '100', placeholder: 'Diskon %', value: String(c.percent || ''),
          oninput: function () { couponRows[idx].percent = Math.max(0, Math.min(100, parseInt(this.value || '0', 10) || 0)); }
        }),
        el('div', {}, [
          el('input', {
            type: 'number', min: '0', placeholder: 'Kuota (0=∞)', value: String(c.max_uses != null ? c.max_uses : 1),
            oninput: function () { couponRows[idx].max_uses = Math.max(0, parseInt(this.value || '0', 10) || 0); }
          }),
          el('div', { class: 'cell-sub', style: 'font-size:11px;margin-top:2px;', text: 'Terpakai: ' + (c.used_count || 0) })
        ]),
        el('button', {
          type: 'button', class: 'btn btn-sm btn-danger',
          onclick: function () { couponRows.splice(idx, 1); renderCouponRows(); }
        }, 'Hapus')
      ]);
      couponListWrap.appendChild(row);
    });
  }
  renderCouponRows();

  if (btnAddCoupon) {
    btnAddCoupon.addEventListener('click', function () {
      couponRows.push({ code: '', percent: 10, max_uses: 1, used_count: 0 });
      renderCouponRows();
    });
  }

  const btnSavePricing = $id('btnSavePricing');
  if (btnSavePricing) {
    btnSavePricing.addEventListener('click', function () {
      const btn = this;
      const monthly = parseInt(val('set_PLAN_PRICE_MONTHLY') || '49999', 10);
      const yearly = parseInt(val('set_PLAN_PRICE_YEARLY') || '499999', 10);
      const monthlyOrig = Math.max(0, parseInt(val('set_PLAN_PRICE_MONTHLY_ORIGINAL') || '0', 10) || 0);
      const yearlyOrig = Math.max(0, parseInt(val('set_PLAN_PRICE_YEARLY_ORIGINAL') || '0', 10) || 0);
      const proMonthlyLimit = Math.max(0, parseInt(val('set_PRO_MONTHLY_MESSAGE_LIMIT') || '0', 10) || 0);
      const proYearlyLimit = Math.max(0, parseInt(val('set_PRO_YEARLY_MESSAGE_LIMIT') || '0', 10) || 0);
      const proMonthlyLabel = (val('set_PRO_MONTHLY_LABEL') || '').trim();
      const proYearlyLabel = (val('set_PRO_YEARLY_LABEL') || '').trim();

      if (isNaN(monthly) || monthly < 1000) {
        Toast.warn('Harga bulanan minimal Rp 1.000');
        return;
      }
      if (isNaN(yearly) || yearly < 1000) {
        Toast.warn('Harga tahunan minimal Rp 1.000');
        return;
      }

      const cleanCoupons = couponRows
        .map(function (c) {
          return {
            code: String(c.code || '').trim().toUpperCase(),
            percent: Math.max(0, Math.min(100, parseInt(c.percent || 0, 10) || 0)),
            max_uses: Math.max(0, parseInt(c.max_uses != null ? c.max_uses : 0, 10) || 0),
            used_count: Math.max(0, parseInt(c.used_count || 0, 10) || 0)
          };
        })
        .filter(function (c) { return c.code !== '' && c.percent > 0; });

      btn.disabled = true;
      Api.updateSettings({
        PLAN_PRICE_MONTHLY: String(monthly),
        PLAN_PRICE_YEARLY: String(yearly),
        PLAN_PRICE_MONTHLY_ORIGINAL: String(monthlyOrig),
        PLAN_PRICE_YEARLY_ORIGINAL: String(yearlyOrig),
        PRO_MONTHLY_MESSAGE_LIMIT: String(proMonthlyLimit),
        PRO_MONTHLY_LABEL: proMonthlyLabel,
        PRO_YEARLY_MESSAGE_LIMIT: String(proYearlyLimit),
        PRO_YEARLY_LABEL: proYearlyLabel,
        PROMO_COUPONS: JSON.stringify(cleanCoupons),
        UPGRADE_NOTIFY_WA: (val('set_UPGRADE_NOTIFY_WA') || '').trim()
      }).then(function () {
        btn.disabled = false;
        Toast.ok('Tarif paket & daftar kupon promo berhasil disimpan.');
      }).catch(function (err) {
        btn.disabled = false;
        Toast.apiError(err);
      });
    });
  }

  const btnSavePaywuz = $id('btnSavePaywuz');
  if (btnSavePaywuz) {
    btnSavePaywuz.addEventListener('click', function () {
      const btn = this;
      const apiKey = (val('set_PAYWUZ_API_KEY') || '').trim();
      const env = val('set_PAYWUZ_ENV') || 'sandbox';
      const patch = {
        PAYWUZ_API_KEY: apiKey,
        PAYWUZ_ENV: env,
        PAYWUZ_QRIS_ENABLED: qrisEnabled,
        PAYWUZ_QRIS_STATUS: qrisStatus
      };

      btn.disabled = true;
      Api.updateSettings(patch).then(function () {
        btn.disabled = false;
        Toast.ok('Pengaturan Paywuz & Harga Paket berhasil disimpan.');
      }).catch(function (err) {
        btn.disabled = false;
        Toast.apiError(err);
      });
    });
  }
}

/** Ganti password. Dipisah dari wirePengaturan() supaya tetap jalan di
 * tampilan terbatas operator, yang tidak punya tombol admin-only lain. */
function wirePasswordChange() {
  const btnEl = $id('mPwSubmit');
  if (!btnEl) return;
  btnEl.addEventListener('click', function () {
    const btn = this;
    const oldP = $id('mPwOld').value;
    const newP = $id('mPwNew').value;
    const conf = $id('mPwConf').value;

    if (!oldP) { Toast.warn('Password lama wajib diisi.'); return; }
    if (newP.length < 8) { Toast.warn('Password baru minimal 8 karakter.'); return; }
    if (newP !== conf) { Toast.warn('Konfirmasi password tidak cocok.'); return; }

    btn.disabled = true;
    Api.changePassword(oldP, newP).then(function () {
      Modal.close('modalPassword');
      Toast.ok('Password berhasil diubah.');
    }).catch(function (err) {
      btn.disabled = false;
      Toast.apiError(err);
    });
  });
}

/**
 * Simpan sekumpulan setting dari input dengan id 'set_<KEY>'.
 *
 * @param {Array<string>} keys
 * @param {HTMLElement} btn tombol yang diklik (dineutralkan saat request)
 * @param {number} [min] batas bawah. Default 0.WA Schedule memakai 1
 *   karena 0 berarti "tanpa jeda" - nilai yang justru paling berbahaya.
 */
function saveSettings(keys, btn, min) {
  const floor = (min === undefined || min === null) ? 0 : min;
  const patch = {};
  let bad = null;

  keys.forEach(function (k) {
    const raw = val('set_' + k);
    const n = parseInt(raw, 10);
    if (raw === '' || isNaN(n) || n < floor) {
      if (!bad) bad = k;
      return;
    }
    patch[k] = String(n);
  });

  if (bad) {
    Toast.warn('Nilai "' + bad + '" harus angka' + (floor > 0 ? ' minimal ' + floor : ' positif') + '.');
    return;
  }

  btn.disabled = true;
  Api.updateSettings(patch).then(function (saved) {
    btn.disabled = false;
    Toast.ok(fmtNum(Object.keys(saved).length) + ' pengaturan disimpan.');
  }).catch(function (err) {
    btn.disabled = false;
    Toast.apiError(err);
  });
}

function rotateToken() {
  confirmDialog({
    title: 'Rotasi token bridge?',
    body: el('div', {}, [
      el('p', { text: 'Token lama langsung tidak berlaku.' }),
      el('p', { style: 'margin-top:10px;color:var(--warn)' }, [
        'Node.js di VPS akan gagal otorisasi sampai .env diperbarui dengan token baru.'
      ])
    ]),
    okText: 'Rotasi Token'
  }).then(function (yes) {
    if (!yes) return;
    Api.rotateGatewayToken().then(function (r) {
      Toast.ok('Token baru dibuat. Salin ke .env Node.js sekarang - token lama sudah tidak berlaku.');
      showToken(r.token);
    }).catch(Toast.apiError);
  });
}

/* --- lihat / salin token bridge ---------------------------------------- */

const TOKEN_HIDDEN = '•••••••••••••••• (tersembunyi)';

function showToken(token) {
  const box = $id('tokBox');
  const btn = $id('tokReveal');
  if (box) box.textContent = token;
  if (btn) btn.textContent = 'Sembunyikan';
  const row = $id('tokRevealRow');
  if (row) row.style.display = 'none';
}

/** Lihat: buka baris password. Sembunyikan: tutup token dari layar. */
function toggleTokenReveal() {
  const box = $id('tokBox');
  const btn = $id('tokReveal');
  const row = $id('tokRevealRow');
  if (!box || !btn || !row) return;
  if (box.textContent !== TOKEN_HIDDEN) {
    box.textContent = TOKEN_HIDDEN;
    btn.textContent = 'Lihat';
    return;
  }
  row.style.display = row.style.display === 'none' ? '' : 'none';
  if (row.style.display === '') $id('tokRevealPw').focus();
}

function revealToken() {
  const pw = $id('tokRevealPw');
  const go = $id('tokRevealGo');
  if (!pw || !pw.value) { Toast.warn('Isi password akun dulu.'); return; }
  go.disabled = true;
  Api.revealGatewayToken(pw.value).then(function (r) {
    pw.value = '';
    go.disabled = false;
    showToken((r && r.token) || '');
  }).catch(function (err) {
    pw.value = '';
    go.disabled = false;
    Toast.apiError(err);
  });
}

function copyToken() {
  const box = $id('tokBox');
  const t = box ? box.textContent : '';
  if (!t || t === TOKEN_HIDDEN) { Toast.warn('Klik Lihat dulu untuk menampilkan token.'); return; }
  copyText(t).then(function () {
    Toast.ok('Token disalin.');
  }).catch(function () {
    Toast.error('Browser menolak copy otomatis. Salin manual dari kotak token.');
  });
}

const ACCOUNT_API_TOKEN_HIDDEN = '•••••••••••••••• (tersembunyi)';

function toggleAccountApiTokenReveal() {
  const box = $id('accountApiTokenBox');
  const row = $id('accountApiTokenPasswordRow');
  const pw = $id('accountApiTokenPassword');
  if (!box || !row) return;
  if (box.textContent !== ACCOUNT_API_TOKEN_HIDDEN) {
    box.textContent = ACCOUNT_API_TOKEN_HIDDEN;
    row.style.display = 'none';
    return;
  }
  row.style.display = row.style.display === 'none' ? '' : 'none';
  if (row.style.display === '') pw.focus();
}

function revealAccountApiToken() {
  const pw = $id('accountApiTokenPassword');
  const go = $id('accountApiTokenConfirm');
  if (!pw || !pw.value) { Toast.warn('Masukkan password akun Superadmin.'); return; }
  if (go) go.disabled = true;
  Api.revealAccountApiToken(pw.value).then(function (r) {
    pw.value = '';
    const box = $id('accountApiTokenBox');
    const row = $id('accountApiTokenPasswordRow');
    if (box) box.textContent = (r && r.token) || '';
    if (row) row.style.display = 'none';
  }).catch(Toast.apiError).then(function () {
    if (go) go.disabled = false;
  });
}

function copyAccountApiToken() {
  const box = $id('accountApiTokenBox');
  const token = box ? box.textContent : '';
  if (!token || token === ACCOUNT_API_TOKEN_HIDDEN) {
    Toast.warn('Tampilkan dan verifikasi API token dulu.');
    return;
  }
  copyText(token).then(function () { Toast.ok('API token integrasi disalin.'); })
    .catch(function () { Toast.error('Gagal menyalin token. Salin manual dari kotak token.'); });
}

function loadAudit() {
  const box = $id('auditTable');
  if (!box) return;

  const grupEl = $id('auditGrup');
  const params = { limit: 15 };
  if (grupEl && grupEl.value) params.grup = grupEl.value;

  Api.auditLogs(params).then(function (r) {
    const items = r || [];
    if (!items.length) {
      renderInto(box, params.grup
        ? emptyState('Tidak ada aktivitas di kelompok ini', 'Pilih "Semua aktivitas" untuk melihat yang lain.', 'history')
        : emptyState('Belum ada aktivitas', 'Jejak audit akan muncul di sini.', 'history'));
      return;
    }

    renderInto(box, el('div', { class: 'table-wrap' }, [
      el('table', { class: 'table-stack' }, [
        el('thead', {}, [
          el('tr', {}, [
            el('th', { class: 'nowrap', text: 'Waktu' }),
            el('th', { text: 'Aksi' }),
            el('th', { text: 'Oleh' }),
            el('th', { class: 'nowrap', text: 'IP' })
          ])
        ]),
        el('tbody', {}, items.map(function (a) {
          const tone = a.action.indexOf('fail') !== -1 || a.action.indexOf('reject') !== -1
            ? 'badge-danger'
            : (a.action.indexOf('deleted') !== -1 || a.action.indexOf('rotated') !== -1
                ? 'badge-warn' : 'badge-ok');

          return el('tr', {}, [
            el('td', { class: 'nowrap', 'data-label': 'Waktu' }, [
              el('div', { class: 'cell-sub', text: fmtDateTime(a.created_at) })
            ]),
            el('td', { 'data-label': 'Aksi' }, [
              el('span', { class: 'badge ' + tone, text: a.action }),
              a.entity ? el('div', { class: 'cell-sub', text: a.entity + ' #' + (a.entity_id || '-') }) : null
            ]),
            el('td', { class: 'nowrap', 'data-label': 'Oleh' }, [
              el('div', { class: 'cell-sub', text: a.username || 'sistem' })
            ]),
            el('td', { class: 'nowrap', 'data-label': 'IP' }, [
              el('div', { class: 'cell-sub mono', text: a.ip_address || '-' })
            ])
          ]);
        }))
      ])
    ]));
  }).catch(function (err) {
    renderInto(box, errorState(err, loadAudit));
  });
}
/* =============================================================================
   Cadangan & Pemulihan Sesi Baileys WhatsApp
   ========================================================================== */

function loadSessionBackups() {
  const tableBox = $id("sessionBackupsTable");
  const bkpSelect = $id("bkpDeviceSelect");
  const rstSelect = $id("rstDeviceSelect");

  // Isi dropdown device
  Api.devices().then(function (res) {
    const devices = (res && res.items) || [];
    const opts = [el("option", { value: "" }, "-- Pilih Device --")].concat(
      devices.map(function (d) {
        const label = (d.name ? d.name + " (" + d.device_code + ")" : d.device_code) + (d.status === "connected" ? " [Terhubung]" : " [" + d.status + "]");
        return el("option", { value: d.device_code }, label);
      })
    );

    if (bkpSelect) {
      bkpSelect.replaceChildren(...opts.map(function (o) { return o.cloneNode(true); }));
    }
    if (rstSelect) {
      rstSelect.replaceChildren(...opts.map(function (o) { return o.cloneNode(true); }));
    }
  }).catch(function () {});

  function renderLiveStatus(container, step, msg, isError) {
    if (!container) return;
    container.style.display = "block";
    const badgeClass = isError ? "badge-danger" : (step === "Selesai" ? "badge-ok" : "badge-warn");
    const showSpinner = !isError && step !== "Selesai";
    container.replaceChildren(
      el("div", {
        style: "padding:10px 12px;background:var(--bg-card, rgba(255,255,255,0.02));border:1px solid " +
          (isError ? "var(--danger)" : "var(--border)") + ";border-radius:6px;display:flex;align-items:center;gap:10px"
      }, [
        showSpinner ? el("div", { class: "spinner", style: "width:18px;height:18px;border-width:2px;flex-shrink:0" }) :
          icon(isError ? "alert" : "check", 16),
        el("div", { style: "flex:1;min-width:0" }, [
          el("div", { style: "display:flex;align-items:center;gap:8px;margin-bottom:2px" }, [
            el("span", { class: "badge " + badgeClass, style: "font-size:11px", text: step }),
            el("span", { style: "font-size:12px;font-weight:600;color:var(--text)", text: msg })
          ])
        ])
      ])
    );
  }

  function pollSessionCommand(cmdId, progressBox, btn, btnLabelIcon, onSuccess) {
    let attempts = 0;
    const maxPoll = 40; // ~60-80 detik
    const timer = setInterval(function () {
      attempts++;
      Api.sessionCommandStatus(cmdId).then(function (cmd) {
        if (!cmd) return;
        if (cmd.status === "pending") {
          renderLiveStatus(progressBox, "Antrean", "Menunggu Node.js mengambil perintah...");
        } else if (cmd.status === "processing") {
          renderLiveStatus(progressBox, "Memproses", "VPS sedang memproses berkas sesi...");
        } else if (cmd.status === "done") {
          clearInterval(timer);
          renderLiveStatus(progressBox, "Selesai", "Proses berhasil diselesaikan oleh VPS!");
          if (btn) {
            btn.disabled = false;
            renderInto(btn, btnLabelIcon);
          }
          if (typeof onSuccess === "function") onSuccess(cmd);
          setTimeout(function () {
            if (progressBox) progressBox.style.display = "none";
          }, 6000);
        } else if (cmd.status === "failed") {
          clearInterval(timer);
          const errMsg = cmd.last_error || "Gagal diproses di VPS.";
          renderLiveStatus(progressBox, "Gagal", errMsg, true);
          if (btn) {
            btn.disabled = false;
            renderInto(btn, btnLabelIcon);
          }
        }
      }).catch(function (err) {
        // Transient error polling diabaikan
      });

      if (attempts >= maxPoll) {
        clearInterval(timer);
        renderLiveStatus(progressBox, "Waktu Habis", "Proses berjalan di latar belakang (timeout UI).", true);
        if (btn) {
          btn.disabled = false;
          renderInto(btn, btnLabelIcon);
        }
      }
    }, 1500);
  }

  // Wire tombol trigger
  const btnBkp = $id("btnTriggerBackup");
  const bkpProgress = $id("bkpProgressBox");
  if (btnBkp && !btnBkp._wired) {
    btnBkp._wired = true;
    btnBkp.onclick = function () {
      const code = bkpSelect ? bkpSelect.value : "";
      if (!code) {
        Toast.warn("Pilih device terlebih dahulu.");
        return;
      }
      btnBkp.disabled = true;
      btnBkp.textContent = "Mengantrekan...";
      renderLiveStatus(bkpProgress, "Mengirim", "Mengirim perintah cadangan ke VPS...");

      Api.requestSessionBackup(code).then(function (r) {
        Toast.ok("Perintah cadangan telah dikirim ke VPS.");
        const cmdId = r && r.command_id;
        if (cmdId) {
          renderLiveStatus(bkpProgress, "Antrean", "Perintah #" + cmdId + " masuk antrean...");
          pollSessionCommand(cmdId, bkpProgress, btnBkp, [icon("download", 13), " Buat Cadangan Baru"], function () {
            Toast.ok("Cadangan sesi berhasil dibuat!");
            loadSessionBackupsList();
          });
        } else {
          setTimeout(loadSessionBackupsList, 3000);
          btnBkp.disabled = false;
          renderInto(btnBkp, [icon("download", 13), " Buat Cadangan Baru"]);
        }
      }).catch(function (err) {
        btnBkp.disabled = false;
        renderInto(btnBkp, [icon("download", 13), " Buat Cadangan Baru"]);
        renderLiveStatus(bkpProgress, "Gagal", (err && err.message) || "Gagal mengirim permintaan.", true);
        Toast.apiError(err);
      });
    };
  }

  const btnRst = $id("btnTriggerRestore");
  const rstProgress = $id("rstProgressBox");
  if (btnRst && !btnRst._wired) {
    btnRst._wired = true;
    btnRst.onclick = function () {
      const code = rstSelect ? rstSelect.value : "";
      const fileInput = $id("rstZipFile");
      if (!code) {
        Toast.warn("Pilih device tujuan terlebih dahulu.");
        return;
      }
      if (!fileInput || !fileInput.files || !fileInput.files[0]) {
        Toast.warn("Pilih berkas ZIP sesi cadangan.");
        return;
      }

      const file = fileInput.files[0];
      if (!file.name.toLowerCase().endsWith(".zip")) {
        Toast.warn("Berkas harus berekstensi .zip");
        return;
      }

      Modal.confirm(
        "Pulihkan Sesi WhatsApp?",
        "Sesi aktif device " + code + " di VPS akan ditimpa dengan berkas dari " + file.name + " dan sock Baileys akan direstart secara otomatis.",
        function () {
          btnRst.disabled = true;
          btnRst.textContent = "Mengunggah...";
          renderLiveStatus(rstProgress, "Mengunggah", "Membaca dan memverifikasi berkas ZIP...");

          const reader = new FileReader();
          reader.onload = function (e) {
            const b64 = (e.target.result || "").split(",")[1];
            renderLiveStatus(rstProgress, "Memvalidasi", "Mengirim data sesi ke server...");

            Api.restoreSession(code, b64).then(function (res) {
              Toast.ok("Berkas diverifikasi. VPS sedang memulihkan sesi...");
              fileInput.value = "";
              const cmdId = res && res.command_id;
              if (cmdId) {
                renderLiveStatus(rstProgress, "Antrean", "Perintah restore #" + cmdId + " masuk antrean...");
                pollSessionCommand(cmdId, rstProgress, btnRst, [icon("check", 13), " Pulihkan Sesi ke VPS"], function () {
                  Toast.ok("Sesi berhasil dipulihkan di VPS!");
                });
              } else {
                btnRst.disabled = false;
                renderInto(btnRst, [icon("check", 13), " Pulihkan Sesi ke VPS"]);
              }
            }).catch(function (err) {
              btnRst.disabled = false;
              renderInto(btnRst, [icon("check", 13), " Pulihkan Sesi ke VPS"]);
              renderLiveStatus(rstProgress, "Gagal", (err && err.message) || "Gagal memulihkan sesi.", true);
              Toast.apiError(err);
            });
          };
          reader.onerror = function () {
            btnRst.disabled = false;
            renderInto(btnRst, [icon("check", 13), " Pulihkan Sesi ke VPS"]);
            renderLiveStatus(rstProgress, "Gagal", "Gagal membaca berkas file lokal.", true);
            Toast.error("Gagal membaca berkas file lokal.");
          };
          reader.readAsDataURL(file);
        }
      );
    };
  }

  const btnRef = $id("btnRefreshBackups");
  if (btnRef && !btnRef._wired) {
    btnRef._wired = true;
    btnRef.onclick = function () {
      loadSessionBackupsList();
    };
  }

  loadSessionBackupsList();
}

let _lastSessionBackupsSig = "";

function loadSessionBackupsList(silent) {
  const box = $id("sessionBackupsTable");
  if (!box) return Promise.resolve();

  return Api.sessionBackups().then(function (rows) {
    const items = rows || [];
    // Buat signature untuk deteksi perubahan tanpa flicker
    const sig = items.map(function (x) { return x.id + ":" + x.file_count; }).join(",");
    if (sig === _lastSessionBackupsSig && box.querySelector("table")) {
      return; // Data sama persis, tidak perlu render ulang agar tidak flicker
    }
    _lastSessionBackupsSig = sig;

    if (!items.length) {
      renderInto(box, emptyState("Belum Ada Cadangan Sesi", "Klik tombol Buat Cadangan Baru di atas untuk mengambil arsip sesi dari VPS.", "download"));
      return;
    }

    renderInto(box, el("div", { class: "table-wrap" }, [
      el("table", { class: "table-stack" }, [
        el("thead", {}, [
          el("tr", {}, [
            el("th", { text: "Device Code" }),
            el("th", { text: "Nama Berkas" }),
            el("th", { text: "Jumlah Berkas" }),
            el("th", { text: "Waktu Backup" }),
            el("th", { class: "nowrap text-right", text: "Aksi" })
          ])
        ]),
        el("tbody", {}, items.map(function (b) {
          const dlUrl = "api.php/api/v1/sessions/backups/" + encodeURIComponent(b.id) + "/download";
          return el("tr", {}, [
            el("td", { "data-label": "Device" }, [
              el("strong", { text: b.device_code })
            ]),
            el("td", { "data-label": "Berkas" }, [
              el("span", { class: "mono text-sm", text: b.filename })
            ]),
            el("td", { "data-label": "File" }, [
              el("span", { class: "badge badge-ok", text: (b.file_count || 0) + " file auth" })
            ]),
            el("td", { "data-label": "Waktu" }, [
              el("div", { class: "cell-sub", text: fmtDateTime(b.created_at) })
            ]),
            el("td", { class: "nowrap text-right", "data-label": "Aksi" }, [
              el("a", {
                class: "btn btn-sm btn-ghost hanya-superadmin",
                href: dlUrl,
                download: b.filename,
                title: "Unduh file zip sesi"
              }, [icon("download", 13), " Unduh ZIP"])
            ])
          ]);
        }))
      ])
    ]));
  }).catch(function (err) {
    if (!silent) renderInto(box, errorState(err, loadSessionBackupsList));
  });
}
