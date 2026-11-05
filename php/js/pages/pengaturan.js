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
    el('div', { class: 'help', style: 'margin-top:6px' },
      ['Kunci ini hanya dipakai device milikmu, jadi kuota AI dibayar dari kunci ini. '
        + 'Device milik orang lain memakai kunci miliknya. Tanpa kunci, AI tidak '
        + 'menjawab dan balasan memakai rule manual.'])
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

function buildAccountCard(me) {
  const avatarImg = me.avatar_url
    ? el('img', { src: me.avatar_url, style: 'width:100%;height:100%;object-fit:cover;' })
    : el('span', { text: initials(me.full_name || me.username) });

  const avatarBox = el('div', {
    style: 'width:64px;height:64px;border-radius:50%;background:var(--accent,#22C55E);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:1.5rem;overflow:hidden;box-shadow:0 2px 6px rgba(0,0,0,0.15);flex-shrink:0;'
  }, [avatarImg]);

  const profileHeader = el('div', { style: 'display:flex;align-items:center;gap:16px;margin-bottom:16px;padding-bottom:14px;border-bottom:1px solid var(--border);' }, [
    avatarBox,
    el('div', { style: 'flex:1;' }, [
      el('div', { style: 'font-size:1.1rem;font-weight:700;', text: me.full_name || me.username }),
      el('div', { style: 'font-size:0.85rem;color:var(--text-muted,#64748b);', text: '@' + me.username + ' · Role: ' + me.role }),
      el('button', {
        class: 'btn btn-sm btn-ghost',
        type: 'button',
        style: 'margin-top:6px;padding:2px 8px;font-size:0.75rem;',
        onclick: function () {
          openEditProfileModal(me);
        }
      }, [icon('edit', 12), ' Edit Profil & Foto'])
    ])
  ]);

  return settingModal('akun', 'Akun & Profil',
    'Login sebagai ' + me.username + ' · Profil, password, dan kunci Gemini', [
    profileHeader,
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Username' }),
      el('span', { class: 'v', text: me.username })
    ]),
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Nama lengkap' }),
      el('span', { class: 'v', id: 'profDisplayName', text: me.full_name || '-' })
    ]),
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Peran' }),
      el('span', { class: 'v', text: me.role })
    ]),
    el('div', { class: 'kv' }, [
      el('span', { class: 'k', text: 'Login terakhir' }),
      el('span', { class: 'v', text: me.last_login ? fmtDateTime(me.last_login) : '-' })
    ]),
    geminiKeyBlock(me)
  ], [
    el('button', {
      class: 'btn btn-primary btn-sm', type: 'button',
      onclick: function () {
        openEditProfileModal(me);
      }
    }, [icon('edit', 13), ' Edit Profil']),
    el('button', {
      class: 'btn btn-sm', type: 'button',
      onclick: function () {
        $id('mPwOld').value = '';
        $id('mPwNew').value = '';
        $id('mPwConf').value = '';
        $id('mPwSubmit').disabled = false;
        Modal.open('modalPassword');
      }
    }, [icon('key', 13), 'Ganti Password'])
  ]);
}

function openEditProfileModal(me) {
  const inUser = $id('mProfUsername');
  const inName = $id('mProfFullName');
  const prevBox = $id('profileAvatarPreview');
  const fileInput = $id('profileAvatarFile');

  if (inUser) inUser.value = me.username;
  if (inName) inName.value = me.full_name || '';
  if (fileInput) fileInput.value = '';

  if (prevBox) {
    if (me.avatar_url) {
      prevBox.innerHTML = '<img src="' + me.avatar_url + '" style="width:100%;height:100%;object-fit:cover;">';
    } else {
      prevBox.textContent = initials(me.full_name || me.username);
    }
  }

  Modal.open('modalProfile');
}

let cropCtx = {
  img: null,
  canvas: null,
  ctx: null,
  scale: 1,
  minScale: 1,
  x: 0,
  y: 0,
  isDragging: false,
  lastMouseX: 0,
  lastMouseY: 0,
  pendingBlob: null
};

function renderCropCanvas() {
  if (!cropCtx.canvas || !cropCtx.ctx || !cropCtx.img) return;
  const c = cropCtx.canvas;
  const ctx = cropCtx.ctx;
  ctx.clearRect(0, 0, c.width, c.height);

  ctx.save();
  ctx.translate(cropCtx.x, cropCtx.y);
  ctx.scale(cropCtx.scale, cropCtx.scale);
  ctx.drawImage(cropCtx.img, 0, 0);
  ctx.restore();
}

function initCropSession(file) {
  const reader = new FileReader();
  reader.onload = function (e) {
    const img = new Image();
    img.onload = function () {
      cropCtx.img = img;
      const c = $id('cropCanvas');
      if (!c) return;
      cropCtx.canvas = c;
      cropCtx.ctx = c.getContext('2d');

      const circleD = 190;
      const scaleW = circleD / img.width;
      const scaleH = circleD / img.height;
      const initScale = Math.max(scaleW, scaleH);

      cropCtx.minScale = initScale;
      cropCtx.scale = initScale;

      const zoomRange = $id('cropZoomRange');
      const zoomLabel = $id('cropZoomLabel');
      if (zoomRange) {
        zoomRange.min = initScale;
        zoomRange.max = initScale * 3.5;
        zoomRange.step = initScale * 0.05;
        zoomRange.value = initScale;
      }
      if (zoomLabel) zoomLabel.textContent = '100%';

      // Centered at viewport (120, 120)
      cropCtx.x = 120 - (img.width * initScale) / 2;
      cropCtx.y = 120 - (img.height * initScale) / 2;

      renderCropCanvas();
      Modal.open('modalAvatarCrop');
    };
    img.src = e.target.result;
  };
  reader.readAsDataURL(file);
}

function wireProfileModal() {
  const fileInput = $id('profileAvatarFile');
  const prevBox = $id('profileAvatarPreview');
  const submitBtn = $id('mProfSubmit');
  const cropContainer = $id('cropCanvasContainer');
  const zoomRange = $id('cropZoomRange');
  const zoomLabel = $id('cropZoomLabel');
  const btnApply = $id('btnApplyCrop');
  const btnCancel = $id('btnCancelCrop');

  // 1. Pilih foto baru -> langsung buka popup crop
  if (fileInput) {
    fileInput.onchange = function () {
      const file = fileInput.files && fileInput.files[0];
      if (!file) return;
      if (file.size > 8 * 1024 * 1024) {
        Toast.warn('Ukuran foto profil maksimal 8MB.');
        fileInput.value = '';
        return;
      }
      initCropSession(file);
      fileInput.value = '';
    };
  }

  // 2. Drag & Pan di dalam canvas crop
  if (cropContainer) {
    function getCoords(e) {
      if (e.touches && e.touches.length > 0) {
        return { x: e.touches[0].clientX, y: e.touches[0].clientY };
      }
      return { x: e.clientX, y: e.clientY };
    }

    function onDown(e) {
      if (!cropCtx.img) return;
      cropCtx.isDragging = true;
      cropContainer.style.cursor = 'grabbing';
      const pos = getCoords(e);
      cropCtx.lastMouseX = pos.x;
      cropCtx.lastMouseY = pos.y;
    }

    function onMove(e) {
      if (!cropCtx.isDragging) return;
      const pos = getCoords(e);
      const dx = pos.x - cropCtx.lastMouseX;
      const dy = pos.y - cropCtx.lastMouseY;
      cropCtx.lastMouseX = pos.x;
      cropCtx.lastMouseY = pos.y;
      cropCtx.x += dx;
      cropCtx.y += dy;
      renderCropCanvas();
    }

    function onUp() {
      cropCtx.isDragging = false;
      if (cropContainer) cropContainer.style.cursor = 'grab';
    }

    cropContainer.addEventListener('mousedown', onDown);
    window.addEventListener('mousemove', onMove);
    window.addEventListener('mouseup', onUp);

    cropContainer.addEventListener('touchstart', onDown, { passive: true });
    window.addEventListener('touchmove', onMove, { passive: true });
    window.addEventListener('touchend', onUp);
  }

  // 3. Zoom Slider
  if (zoomRange) {
    zoomRange.oninput = function () {
      const oldScale = cropCtx.scale;
      const newScale = parseFloat(zoomRange.value);

      // Zoom towards center of circle (120, 120)
      cropCtx.x = 120 - (120 - cropCtx.x) * (newScale / oldScale);
      cropCtx.y = 120 - (120 - cropCtx.y) * (newScale / oldScale);
      cropCtx.scale = newScale;

      if (zoomLabel) {
        const pct = Math.round((newScale / cropCtx.minScale) * 100);
        zoomLabel.textContent = pct + '%';
      }
      renderCropCanvas();
    };
  }

  // 4. Batal Crop
  if (btnCancel) {
    btnCancel.onclick = function () {
      Modal.close('modalAvatarCrop');
    };
  }

  // 5. Terapkan Crop (Render lingkaran ke HD Image)
  if (btnApply) {
    btnApply.onclick = function () {
      if (!cropCtx.img) return;

      const outputSize = 400; // 400x400 HD Square
      const outCanvas = document.createElement('canvas');
      outCanvas.width = outputSize;
      outCanvas.height = outputSize;
      const outCtx = outCanvas.getContext('2d');

      const circleR = 95;
      const circleCX = 120;
      const circleCY = 120;

      // Area bounding box lingkaran di viewport:
      const sx = circleCX - circleR; // 25
      const sy = circleCY - circleR; // 25
      const sWidth = circleR * 2;     // 190
      const sHeight = circleR * 2;    // 190

      // Potong persis apa yang tampil di canvas viewport
      outCtx.drawImage(
        cropCtx.canvas,
        sx, sy, sWidth, sHeight,  // Source rectangle dari canvas
        0, 0, outputSize, outputSize // Destination ke output HD
      );

      outCanvas.toBlob(function (blob) {
        cropCtx.pendingBlob = blob;
        const previewUrl = URL.createObjectURL(blob);
        if (prevBox) {
          prevBox.innerHTML = '<img src="' + previewUrl + '" style="width:100%;height:100%;object-fit:cover;">';
        }
        Modal.close('modalAvatarCrop');
        Toast.ok('Foto disesuaikan. Klik "Simpan Perubahan" untuk menyimpan.');
      }, 'image/jpeg', 0.94);
    };
  }

  // 6. Simpan Profil (Kirim Nama & Blob Ter-crop ke Server)
  if (submitBtn) {
    submitBtn.onclick = function () {
      const inName = $id('mProfFullName');
      const fullName = inName ? inName.value.trim() : '';
      if (!fullName) {
        Toast.warn('Nama lengkap tidak boleh kosong.');
        return;
      }

      submitBtn.disabled = true;
      submitBtn.textContent = 'Menyimpan...';

      let uploadPromise = Promise.resolve(null);
      if (cropCtx.pendingBlob) {
        const file = new File([cropCtx.pendingBlob], 'avatar.jpg', { type: 'image/jpeg' });
        uploadPromise = Api.uploadAvatar(file).catch(function (err) {
          Toast.apiError(err, 'Gagal mengunggah foto profil.');
          throw err;
        });
      }

      uploadPromise.then(function (resUpload) {
        const newAvatarUrl = resUpload ? resUpload.avatar_url : undefined;
        return Api.updateProfile(fullName, newAvatarUrl);
      }).then(function (res) {
        Toast.ok('Profil berhasil diperbarui!');
        Modal.close('modalProfile');
        cropCtx.pendingBlob = null;

        const updatedUser = (res && res.user) ? res.user : null;

        // 1. Update instan secara real-time ke UI shell tanpa menunggu refresh
        if (updatedUser) {
          if (window.renderUser) window.renderUser(updatedUser);
        }

        // 2. Update instan elemen di halaman Pengaturan saat ini
        const dispName = ('profDisplayName');
        if (dispName && updatedUser) dispName.textContent = updatedUser.full_name || updatedUser.username;

        // 3. Muat ulang halaman pengaturan agar data sync penuh
        Api.me().then(function (me) {
          if (window.renderUser) window.renderUser(me);
          Router.refresh();
        });
      }).catch(function (err) {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Simpan Perubahan';
        Toast.apiError(err);
      });
    };
  }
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
          wireProfileModal();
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

    /* ---------- anti-ban ---------- */
    const antiBanFields = [
      { key: 'MESSAGE_DELAY_MIN', label: 'Delay minimum (ms)', help: 'Jeda paling pendek antar pesan.' },
      { key: 'MESSAGE_DELAY_MAX', label: 'Delay maksimum (ms)', help: 'Jeda paling panjang. Dipakai acak antar pesan.' },
      { key: 'MAX_MESSAGES_PER_MINUTE', label: 'Maks pesan / menit', help: 'Per device.' },
      { key: 'MAX_MESSAGES_PER_HOUR', label: 'Maks pesan / jam', help: 'Per device.' },
      { key: 'MAX_PER_RECIPIENT_HOUR', label: 'Maks pesan / nomor / jam', help: 'Anti spam satu penerima.' },
      { key: 'MAX_RETRY_ATTEMPTS', label: 'Percobaan ulang', help: 'Berapa kali pesan dicoba lagi kalau gagal.' }
    ];

    const antiBanCard = settingModal('antiban', 'Batas Anti-Ban',
      'Jeda dan batas kirim, berlaku untuk semua device', [
      el('div', { class: 'alert alert-info' },
        ['Nilai bawaan: delay 3-7 detik, 20 pesan/menit, ' +
         '500 pesan/jam, 10 pesan/nomor/jam, retry 3x. Jangan menaikkan di atasnya ' +
         'kalau tidak siap menghadapi risiko nomor kena ban.']),
      el('div', { class: 'form-grid' }, antiBanFields.map(function (f) {
        return el('div', { class: 'form-row' }, [
          el('label', { text: f.label, for: 'set_' + f.key }),
          el('input', {
            type: 'number', id: 'set_' + f.key, min: '0',
            value: settings[f.key] || '0'
          }),
          el('div', { class: 'help', text: f.help })
        ]);
      }))
    ], [
      el('button', {
        class: 'btn btn-primary', type: 'button', id: 'btnSaveAntiBan'
      }, [icon('check', 13), 'Simpan'])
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

    const opsCard = settingModal('ops', 'Operasional',
      'Rate limit, retensi, dan status offline', [
      el('div', { class: 'form-row', style: 'margin-bottom:12px' }, [
        el('label', { text: 'Pendaftaran akun baru', for: 'set_ALLOW_REGISTER' }),
        el('select', { id: 'set_ALLOW_REGISTER' }, [
          el('option', { value: '1', selected: settings.ALLOW_REGISTER !== '0' ? 'selected' : null },
            'Terbuka (siapa pun bisa membuat akun dari login)'),
          el('option', { value: '0', selected: settings.ALLOW_REGISTER === '0' ? 'selected' : null },
            'Ditutup (hanya admin yang bisa membuat akun di Kelola User)')
        ]),
        el('div', { class: 'help', text: 'Bawaan terbuka. Jika ditutup, form pendaftaran di halaman login dinonaktifkan di server.' })
      ]),
      el('div', { class: 'form-grid' }, opsFields.map(function (f) {
        return el('div', { class: 'form-row' }, [
          el('label', { text: f.label, for: 'set_' + f.key }),
          el('input', { type: 'number', id: 'set_' + f.key, min: '0', value: settings[f.key] || '0' }),
          el('div', { class: 'help', text: f.help })
        ]);
      }))
    ], [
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
    const auditCard = settingModal('audit', 'Aksi Terakhir',
      'Jejak audit aksi yang mengubah data', [
      el('div', { id: 'auditTable' }, loadingState('Memuat audit log...'))
    ], []);

    // Modal ditaruh di node halaman, bukan document.body: router mengganti
    // node ini tiap navigasi, jadi modal ikut hilang dan tidak menumpuk
    // dengan id kembar (set_*, btnSave*) setiap kali Pengaturan dibuka.
    const sections = [
      accountCard, ownerCard, tokenCard, antiBanCard, humanTypingCard, scheduleCard,
      sessionBackupCard, opsCard, auditCard,
    ];
    const node = el('div', {}, [
      el('div', { class: 'grid setting-grid' }, sections.map(function (s) { return s.tile; }))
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
        loadSessionBackups();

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
  const need = ['btnSaveAntiBan', 'btnSaveSchedule', 'btnSaveOps',
                'btnSaveHumanTyping']
    .map(function (id) { return $id(id); });
  wirePasswordChange();
          wireProfileModal();
  if (need.some(function (n) { return !n; })) {
    console.warn('[pengaturan] markup kontrol tidak ditemukan, handler dilewati');
    return;
  }

  $id('btnSaveAntiBan').addEventListener('click', function () {
    const keys = ['MESSAGE_DELAY_MIN', 'MESSAGE_DELAY_MAX', 'MAX_MESSAGES_PER_MINUTE',
                  'MAX_MESSAGES_PER_HOUR', 'MAX_PER_RECIPIENT_HOUR', 'MAX_RETRY_ATTEMPTS'];
    saveSettings(keys, this);
  });

  $id('btnSaveSchedule').addEventListener('click', function () {
    const keys = ['SCHEDULE_GAP_MIN_SEC', 'SCHEDULE_GAP_MAX_SEC',
                  'SCHEDULE_POLL_INTERVAL_SEC', 'SCHEDULE_MAX_BATCH'];
    // min 1, bukan 0: jarak 0 berarti semua pesan keluar tanpa jeda, dan
    // 0 di sini akan lolos ke pengaturan tanpa pernah di-use sampai form
    // import membaca setting ini sebagai jeda 0.
    saveSettings(keys, this, 1);
  });

  // Preset baru mengisi field; belum disimpan. Operator masih menekan
  // Simpan seperti biasa - kalau preset ikut menyimpan, satu klik tidak
  // sengaja bisa menimpa pengaturan yang sudah benar.
  const preset = $id('schedPreset');
  if (preset) {
    $all('#schedPreset .chip-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        applySchedulePreset(Number(this.getAttribute('data-sec')));
      });
    });
  }

  $id('btnSaveOps').addEventListener('click', function () {
    const keys = ['ALLOW_REGISTER', 'ADMIN_RATE_LIMIT', 'GATEWAY_RATE_LIMIT', 'RETENTION_DAYS',
                  'OFFLINE_AFTER_SEC', 'CLAIM_TIMEOUT_SEC'];
    saveSettings(keys, this, 0);
  });

  $id('btnSaveHumanTyping').addEventListener('click', function () {
    const keys = ['HUMAN_TYPING', 'HUMAN_REACTION_MIN_MS', 'HUMAN_REACTION_MAX_MS',
                  'HUMAN_TYPING_MIN_MS', 'HUMAN_TYPING_MAX_MS',
                  'HUMAN_TYPING_CHAR_MS_MIN', 'HUMAN_TYPING_CHAR_MS_MAX'];
    // min 0, bukan 1: HUMAN_TYPING yang di-nol-kan itu switch MATI, dan
    // operator harus bisa mematikan lewat form ini - itu gunanya.
    saveSettings(keys, this, 0);
  });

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

function loadAudit() {
  const box = $id('auditTable');
  if (!box) return;

  Api.auditLogs({ limit: 15 }).then(function (r) {
    const items = r || [];
    if (!items.length) {
      renderInto(box, emptyState('Belum ada aktivitas', 'Jejak audit akan muncul di sini.', 'history'));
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
                class: "btn btn-sm btn-ghost",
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
