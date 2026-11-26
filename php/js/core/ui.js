/* =============================================================================
   WA-Gateway - UI primitives: toast, modal, status badge, empty state
   ========================================================================== */

/* ------------------------------------------------------------------ toast */

const Toast = {
  wrap: null,

  init() {
    if (!Toast.wrap) {
      Toast.wrap = el('div', { class: 'toast-wrap' });
      document.body.appendChild(Toast.wrap);
    }
  },

  show(message, kind, ms) {
    Toast.init();
    const type = kind || 'ok';
    const ico = type === 'error' ? 'alert' : (type === 'warn' ? 'alert' : 'check');

    const node = el('div', { class: 'toast ' + type, role: 'status' }, [
      icon(ico, 17),
      el('span', { text: message })
    ]);

    Toast.wrap.appendChild(node);
    // paksa reflow supaya transisi masuk berjalan
    void node.offsetWidth;
    node.classList.add('show');

    const life = ms || (type === 'error' ? 6500 : 3400);
    setTimeout(function () {
      node.classList.remove('show');
      setTimeout(function () {
        if (node.parentNode) node.parentNode.removeChild(node);
      }, 220);
    }, life);
  },

  ok(m)      { Toast.show(m, 'ok'); },
  success(m) { Toast.show(m, 'ok'); },
  error(m)   { Toast.show(m, 'error'); },
  danger(m)  { Toast.show(m, 'error'); },
  warn(m)  { Toast.show(m, 'warn'); },

  /**
   * Tampilkan error ApiError dengan pesan yang berguna.
   * Kalau ada error validasi per-field, tampilkan detailnya.
   */
  apiError(err) {
    if (!err) return;
    if (err instanceof ApiError) {
      if (err.status === 429) {
        const secs = err.retryAfter || 60;
        Toast.show('Terlalu banyak permintaan. Coba lagi dalam ' + secs + ' detik.', 'warn');
        return;
      }
      if (err.needLogin) {
        Toast.show('Sesi habis. Silakan login ulang.', 'warn');
        return;
      }
      if (err.fields) {
        let msg = '';
        if (Array.isArray(err.fields)) {
          msg = err.fields.join(' ');
        } else if (typeof err.fields === 'object') {
          const vals = Object.values(err.fields);
          msg = vals.map(function (v) { return Array.isArray(v) ? v.join(' ') : String(v); }).join(' ');
        }
        if (msg) {
          Toast.show(msg, 'error');
          return;
        }
      }
      Toast.show(err.message || 'Terjadi kesalahan.', 'error');
      return;
    }
    Toast.show(String(err && err.message ? err.message : err), 'error');
  }
};

/* ------------------------------------------------------------------ modal */

const Modal = {
  /** Buka modal by id. Fokus otomatis ke input pertama. */
  open(id, onOpen) {
    const m = $id(id);
    if (!m) return null;
    m.classList.add('open');
    document.body.style.overflow = 'hidden';

    setTimeout(function () {
      const f = m.querySelector('input:not([type=hidden]), textarea, select');
      if (f) f.focus();
    }, 60);

    if (typeof onOpen === 'function') onOpen(m);
    return m;
  },

  close(id) {
    const m = $id(id);
    if (m) m.classList.remove('open');
    document.body.style.overflow = '';
  },

  closeAll() {
    $all('.modal-overlay.open').forEach(function (m) { m.classList.remove('open'); });
    document.body.style.overflow = '';
  }
};

/** Konfirmasi sederhana yang Promise-based. */
function confirmDialog(opts) {
  return new Promise(function (resolve) {
    const o = opts || {};
    const title = o.title || 'Konfirmasi';
    const body = o.body || '';
    const okText = o.okText || 'Ya, lanjutkan';
    const danger = o.danger !== false;

    const okBtn = el('button', {
      class: 'btn ' + (danger ? 'btn-danger' : 'btn-primary'),
      type: 'button',
      text: okText
    });

    const cancelBtn = el('button', {
      class: 'btn', type: 'button', text: o.cancelText || 'Batal'
    });

    function close(result) {
      // Hanya dialog ini yang ditutup. Menutup semua modal ikut menutup modal
      // di belakangnya (Akun, Token, List Rule) padahal user masih di sana.
      overlay.remove();
      if (!document.querySelector('.modal-overlay.open')) document.body.style.overflow = '';
      document.removeEventListener('keydown', onKey);
      resolve(result);
    }

    function onKey(e) {
      if (e.key === 'Escape') close(false);
      if (e.key === 'Enter' && e.target && e.target.tagName !== 'BUTTON') close(true);
    }

    okBtn.addEventListener('click', function () { close(true); });
    cancelBtn.addEventListener('click', function () { close(false); });

    const overlay = el('div', { class: 'modal-overlay open' }, [
      el('div', { class: 'modal narrow' }, [
        el('div', { class: 'modal-head' }, [el('h3', { text: title })]),
        el('div', { class: 'modal-body' }, [
          typeof body === 'string' ? el('p', { text: body }) : body
        ]),
        el('div', { class: 'modal-foot' }, [cancelBtn, okBtn])
      ])
    ]);

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) close(false);
    });
    document.addEventListener('keydown', onKey);
    document.body.appendChild(overlay);
    okBtn.focus();
  });
}

/* ------------------------------------------------------------ status badge */

const STATUS_META = {
  connected:      { label: 'Connected',      cls: 'badge-ok',     dot: 'dot-ok' },
  initializing:   { label: 'Initializing',   cls: 'badge-info',   dot: 'dot-warn dot-pulse' },
  waiting_scan:   { label: 'Menunggu Scan',  cls: 'badge-warn',   dot: 'dot-warn dot-pulse' },
  connecting:     { label: 'Connecting',     cls: 'badge-info',   dot: 'dot-warn dot-pulse' },
  reconnecting:   { label: 'Reconnecting',   cls: 'badge-warn',   dot: 'dot-warn dot-pulse' },
  disconnected:   { label: 'Disconnected',   cls: 'badge-danger', dot: 'dot-danger' },
  offline:        { label: 'Offline',        cls: 'badge-muted',  dot: 'dot-idle' },
  failed:         { label: 'Failed',         cls: 'badge-danger', dot: 'dot-danger' },

  // Status WA SCHEDULE (scheduled_messages). Sengaja terpisah dari status
  // antrean: "Menunggu" untuk jadwal berarti "menunggu jadwalnya tiba",
  // sedangkan untuk antrean berarti "menunggu worker mengambilnya". Kalau
  // keduanya memakai label sama, user mengira pesan sudah ditunda padahal
  // pesannya belum waktunya dikirim.
  waiting:   { label: 'Terjadwal', cls: 'badge-info',  dot: 'dot-warn' },
  queued:    { label: 'Antre',     cls: 'badge-info',  dot: 'dot-warn dot-pulse' },
  processing:{ label: 'Proses',    cls: 'badge-info',  dot: 'dot-warn dot-pulse' },
  sent:      { label: 'Terkirim',  cls: 'badge-ok',    dot: 'dot-ok' },
  delivered: { label: 'Diterima',  cls: 'badge-ok',    dot: 'dot-ok' },
  read:      { label: 'Dibaca',    cls: 'badge-ok',    dot: 'dot-ok' },
  received:  { label: 'Masuk',     cls: 'badge-muted', dot: 'dot-idle' },
  cancelled: { label: 'Batal',     cls: 'badge-muted', dot: 'dot-idle' },
  done:      { label: 'Selesai',   cls: 'badge-ok',    dot: 'dot-ok' },
  failed_q:  { label: 'Gagal',     cls: 'badge-danger',dot: 'dot-danger' },
  pending:   { label: 'Menunggu',  cls: 'badge-warn',  dot: 'dot-warn' }
};

function statusMeta(status) {
  if (status === 'failed') return STATUS_META.failed_q; // untuk antrean
  return STATUS_META[status] || { label: status || '-', cls: 'badge-muted', dot: 'dot-idle' };
}

/** Badge status device/pesan. */
function statusBadge(status) {
  const m = statusMeta(status);
  return el('span', { class: 'badge ' + m.cls }, [
    el('span', { class: 'dot ' + m.dot }),
    m.label
  ]);
}

function sourceBadge(source) {
  const map = {
    manual:    { label: 'Manual',    cls: 'badge-info' },
    api:       { label: 'API',       cls: 'badge-info' },
    broadcast: { label: 'Broadcast', cls: 'badge-info' },
    schedule:  { label: 'Jadwal',    cls: 'badge-ok' },
    bot:       { label: 'Bot',       cls: 'badge-warn' },
    ai:        { label: 'AI',        cls: 'badge-warn' },
    system:    { label: 'Sistem',    cls: 'badge-muted' }
  };
  const m = map[source] || { label: source || '-', cls: 'badge-muted' };
  return el('span', { class: 'badge ' + m.cls, text: m.label });
}

/* ------------------------------------------------------------ empty/loading */

function emptyState(title, sub, iconName, action, isFullPage) {
  const children = [
    icon(iconName || 'empty', isFullPage ? 56 : 40),
    el('div', { class: 'empty-title', text: title }),
    sub ? el('div', { class: 'empty-sub', text: sub }) : null
  ];
  if (action && action.label) {
    children.push(el('div', { style: isFullPage ? 'margin-top:8px;' : 'margin-top:16px;' }, [
      el('button', {
        class: isFullPage ? 'btn btn-primary btn-lg' : 'btn btn-primary',
        style: isFullPage ? 'padding: 10px 24px; font-size: 0.95rem; font-weight: 600;' : '',
        type: 'button',
        onclick: action.onclick
      }, action.label)
    ]));
  }
  return el('div', { class: isFullPage ? 'empty empty-page-full' : 'empty' }, children);
}

function loadingState(text) {
  return el('div', { class: 'empty' }, [
    el('div', { class: 'spinner' }),
    el('div', { class: 'empty-sub', text: text || 'Memuat data...' })
  ]);
}

function errorState(err, onRetry) {
  const msg = (err && err.message) ? err.message : 'Gagal memuat data';
  return el('div', { class: 'empty' }, [
    icon('alert', 36),
    el('div', { class: 'empty-title', text: msg }),
    el('div', { class: 'empty-sub', text: 'Periksa koneksi lalu coba lagi.' }),
    onRetry ? el('button', {
      class: 'btn btn-sm', style: 'margin-top:14px', type: 'button', onclick: onRetry
    }, [icon('refresh', 14), 'Coba lagi']) : null
  ]);
}

/**
 * Tampilkan salah satu dari loading/error/data ke container.
 *
 * `node` boleh null/undefined untuk sekadar mengosongkan container - itu
 * muncul di alur "batal edit" dan "reset". appendChild(null) melempar
 * TypeError, dan handler yang sedang jalan berhenti di baris itu, jadi
 * form tidak pernah terisi.
 *
 * Container yang null juga ditoleransi: setelah render ulang, elemen lama
 * bisa sudah tidak ada di DOM.
 */
function renderInto(container, node) {
  if (!container) { return; }
  clear(container);
  if (node) { container.appendChild(node); }
}

/* ---------------------------------------------------------------- modal: builder */

/**
 * Helper bikin modal overlay.
 * @param {object} o {id, title, body, footer, wide, narrow, onClose}
 * @returns {HTMLElement}
 */
function buildModal(o) {
  const overlay = el('div', {
    class: 'modal-overlay' + (o.wide ? ' wide' : '') + (o.narrow ? ' narrow' : ''),
    id: o.id
  });

  const closeBtn = el('button', {
    class: 'btn btn-ghost btn-icon modal-x', type: 'button', 'aria-label': 'Tutup',
    onclick: function () {
      Modal.close(o.id);
      if (o.onClose) o.onClose();
    }
  }, [icon('x', 16)]);

  overlay.appendChild(el('div', { class: 'modal' }, [
    el('div', { class: 'modal-head' }, [
      el('h3', { text: o.title || '' }),
      closeBtn
    ]),
    el('div', { class: 'modal-body' }, o.body || []),
    o.footer ? el('div', { class: 'modal-foot' }, o.footer) : null
  ]));

  overlay.addEventListener('click', function (e) {
    if (e.target === overlay) {
      Modal.close(o.id);
      if (o.onClose) o.onClose();
    }
  });

  document.body.appendChild(overlay);
  return overlay;
}

/**
 * Pasang tombol X + tutup-saat-klik-di-luar pada modal statis di app.html.
 *
 * buildModal() sudah memasang keduanya sendiri; ini untuk modal yang
 * ditulis langsung di HTML. Hanya overlay itu sendiri yang menutup - klik
 * yang berasal dari dalam .modal punya e.target lain dan diabaikan.
 */
function wireModalDismiss(overlay) {
  function close() {
    overlay.classList.remove('open');
    document.body.style.overflow = '';
  }

  const head = overlay.querySelector('.modal-head');
  if (head && !head.querySelector('.modal-x')) {
    head.appendChild(el('button', {
      class: 'btn btn-ghost btn-icon modal-x', type: 'button', 'aria-label': 'Tutup',
      onclick: close
    }, [icon('x', 16)]));
  }

  overlay.addEventListener('click', function (e) {
    if (e.target === overlay) close();
  });
}

/* ------------------------------------------------------------ ikon panah -- */
/* Dipakai pagination Antrean dan WA Schedule. */
function svgArrow(dir, size) {
  const ns = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(ns, 'svg');
  svg.setAttribute('width', size || 14);
  svg.setAttribute('height', size || 14);
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', '2');
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.innerHTML = dir === 'left'
    ? '<polyline points="15 18 9 12 15 6"/>'
    : '<polyline points="9 18 15 12 9 6"/>';
  return svg;
}

/* --------------------------------------------------------- kartu stat -- */
/* Dipakai Devices, WA Sender, dan WA Schedule; dulu tinggal di dashboard.js. */

function statCard(label, value, note, iconName, tone) {
  return el('div', { class: 'stat ' + (tone || '') }, [
    el('div', { class: 'stat-label' }, [icon(iconName || 'dashboard', 13), label]),
    el('div', { class: 'stat-value', text: fmtNum(value) }),
    note ? el('div', { class: 'stat-note', text: note }) : null
  ]);
}

function miniStat(label, value, note, tone) {
  // undefined / null / string kosong -> "0", sama seperti perilaku lama
  // fmtNum(). Tanpa cabang ini, nilai yang belum termuat akan tampil
  // sebagai teks "undefined" di dashboard.
  let text;
  if (value === undefined || value === null || value === '') {
    text = '0';
  } else if (typeof value === 'number' && isFinite(value)) {
    text = fmtNum(value);
  } else if (typeof value === 'number') {
    text = '0';                     // NaN / Infinity
  } else if (typeof value === 'string' && isFinite(Number(value))) {
    text = fmtNum(value);
  } else if (typeof value === 'string') {
    // String non-numeric ("3 detik - 7 detik") diteruskan apa adanya.
    // Diformat dengan Number() akan jadi NaN. Tapi string berisi
    // "NaN"/"undefined" tetap dihilangkan supaya tidak tampil di UI.
    text = /^\s*(nan|infinity|undefined|null)\s*$/i.test(value) ? '0' : String(value);
  } else {
    text = String(value);
  }

  return el('div', { class: 'stat ' + (tone || '') }, [
    el('div', { class: 'stat-label', text: label }),
    el('div', { class: 'stat-value', style: 'font-size:1.35rem', text: text }),
    note ? el('div', { class: 'stat-note', text: note }) : null
  ]);
}
