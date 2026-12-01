/* =============================================================================
   WA-Gateway - helper DOM + format
   ========================================================================== */

/** Ambil elemen by id (shorthand). */
function $id(id) {
  return document.getElementById(id);
}

/** Ambil semua elemen sebagai array. */
function $all(sel, root) {
  return Array.prototype.slice.call((root || document).querySelectorAll(sel));
}

/**
 * Buat elemen dengan atribut & anak.
 * el('div', {class:'x', onclick:fn}, [child, 'teks'])
 */
function el(tag, attrs, children) {
  const node = document.createElement(tag);

  if (attrs) {
    Object.keys(attrs).forEach(function (k) {
      const v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === 'class') node.className = v;
      else if (k === 'html') node.innerHTML = v;
      else if (k === 'text') node.textContent = v;
      else if (k.slice(0, 2) === 'on' && typeof v === 'function') {
        node.addEventListener(k.slice(2).toLowerCase(), v);
      } else if (v === true) node.setAttribute(k, '');
      else node.setAttribute(k, v);
    });
  }

  (Array.isArray(children) ? children : children ? [children] : []).forEach(function (c) {
    if (c === null || c === undefined || c === false) return;
    node.appendChild(typeof c === 'object' ? c : document.createTextNode(String(c)));
  });

  return node;
}

/* ------------------------------------------------ filter daftar bersama -- */

/**
 * Pencarian berbentuk ikon. Klik ikon, kolom muncul. Kolom kembali menjadi
 * ikon saat kosong dan kehilangan fokus. Kalau ada nilai awal, langsung
 * terbuka. Esc mengosongkan dan menutup.
 *
 * @param {{id:string, placeholder:string, label:string, value?:string, onSearch:function}} o
 * @returns {HTMLElement}
 */
function searchToggle(o) {
  let timer = null;
  const input = el('input', {
    type: 'search', id: o.id, placeholder: o.placeholder || 'Cari...',
    'aria-label': o.label, value: o.value || ''
  });
  const wrap = el('div', { class: 'search-toggle' + (o.value ? ' open' : '') }, [
    el('button', {
      class: 'btn btn-sm btn-icon', type: 'button', title: o.label, 'aria-label': o.label,
      onclick: function () {
        if (!wrap.classList.contains('open')) {
          wrap.classList.add('open');
          input.focus();
        } else {
          o.onSearch();
        }
      }
    }, [icon('search', 14)]),
    input
  ]);
  input.addEventListener('input', function () {
    clearTimeout(timer);
    timer = setTimeout(function () { o.onSearch(); }, 350);
  });
  input.addEventListener('blur', function () {
    if (!input.value) wrap.classList.remove('open');
  });
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      clearTimeout(timer);
      o.onSearch();
    } else if (e.key === 'Escape') {
      input.value = '';
      input.blur();
      wrap.classList.remove('open');
      o.onSearch();
    }
  });
  return wrap;
}

/**
 * Picker tanggal untuk filter: ikon kalender, label (Dari / Sampai), lalu
 * input. Saat belum diisi, teks mm/dd/yyyy disembunyikan lewat kelas
 * has-value di wrapper, jadi yang tampil cuma ikon dan labelnya.
 */
function filterDatePicker(id, hint, label, onChange, value) {
  const input = el('input', {
    type: 'date', id: id, autocomplete: 'off', 'aria-label': label, value: value || ''
  });
  const wrap = el('div', { class: 'date-filter' + (value ? ' has-value' : '') }, [
    el('span', { class: 'picker-icon', 'aria-hidden': 'true' }, [icon('calendar', 14)]),
    el('span', { class: 'date-filter-label', text: hint }),
    input
  ]);
  const sync = function () { wrap.classList.toggle('has-value', !!input.value); };
  input.addEventListener('input', sync);
  input.addEventListener('change', function (e) {
    sync();
    if (typeof onChange === 'function') onChange(e);
  });
  return wrap;
}

/**
 * Komponen Filter Gabungan (Desktop: Input Dari & Sampai, Mobile: Tombol Ikon Filter yang membuka Modal BottomSheet)
 * Persis seperti UX aplikasi mobile Flutter.
 *
 * @param {string} fromId
 * @param {string} toId
 * @param {function} onChange
 * @param {string} [title]
 * @returns {HTMLElement}
 */
function dateFilterGroup(fromId, toId, onChange, title) {
  const fPicker = filterDatePicker(fromId, 'Dari', 'Dibuat dari tanggal', onChange);
  const tPicker = filterDatePicker(toId, 'Sampai', 'Dibuat sampai tanggal', onChange);

  const mobBtn = el('button', {
    class: 'btn btn-sm btn-icon-mobile date-filter-mobile-trigger',
    type: 'button',
    title: 'Filter Rentang Tanggal',
    'aria-label': 'Filter Rentang Tanggal',
    onclick: function () {
      openDateFilterModal(fromId, toId, onChange, title || 'Filter Tanggal');
    }
  }, [
    icon('filter', 14),
    el('span', { class: 'btn-text', text: 'Filter' })
  ]);

  const group = el('div', { class: 'date-filter-group' }, [
    fPicker,
    tPicker,
    mobBtn
  ]);

  // Sync indikator status filter aktif di tombol mobile
  const checkActive = function () {
    const fVal = ($id(fromId) && $id(fromId).value) || '';
    const tVal = ($id(toId) && $id(toId).value) || '';
    mobBtn.classList.toggle('btn-primary', !!(fVal || tVal));
  };
  const fInput = fPicker.querySelector('input');
  const tInput = tPicker.querySelector('input');
  if (fInput) fInput.addEventListener('change', checkActive);
  if (tInput) tInput.addEventListener('change', checkActive);

  return group;
}

/** Buka modal filter tanggal untuk mobile */
function openDateFilterModal(fromId, toId, onChange, title) {
  const fInput = $id(fromId);
  const tInput = $id(toId);
  const mFrom = $id('mdfFrom');
  const mTo = $id('mdfTo');
  const mTitle = $id('mdfTitle');

  if (mTitle) mTitle.textContent = title || 'Filter Tanggal';
  if (mFrom && fInput) mFrom.value = fInput.value;
  if (mTo && tInput) mTo.value = tInput.value;

  const btnApply = $id('mdfApplyBtn');
  const btnReset = $id('mdfResetBtn');

  if (btnApply) {
    btnApply.onclick = function () {
      if (fInput && mFrom) {
        fInput.value = mFrom.value;
        fInput.dispatchEvent(new Event('input'));
        fInput.dispatchEvent(new Event('change'));
      }
      if (tInput && mTo) {
        tInput.value = mTo.value;
        tInput.dispatchEvent(new Event('input'));
        tInput.dispatchEvent(new Event('change'));
      }
      Modal.close('modalDateFilter');
      if (typeof onChange === 'function') onChange();
    };
  }

  if (btnReset) {
    btnReset.onclick = function () {
      if (mFrom) mFrom.value = '';
      if (mTo) mTo.value = '';
      if (fInput) {
        fInput.value = '';
        fInput.dispatchEvent(new Event('input'));
        fInput.dispatchEvent(new Event('change'));
      }
      if (tInput) {
        tInput.value = '';
        tInput.dispatchEvent(new Event('input'));
        tInput.dispatchEvent(new Event('change'));
      }
      Modal.close('modalDateFilter');
      if (typeof onChange === 'function') onChange();
    };
  }

  Modal.open('modalDateFilter');
}

/**
 * Baca rentang tanggal dari dua picker. Kosong berarti tidak difilter.
 * Dibaca setiap kali daftar dimuat, jadi polling ikut memakai filter yang sama.
 *
 * @returns {{from?:string, to?:string}}
 */
function readDateFilter(fromId, toId) {
  const out = {};
  const f = $id(fromId);
  const t = $id(toId);
  if (f && f.value) out.from = f.value;
  if (t && t.value) out.to = t.value;
  return out;
}

/**
 * Pager daftar: "1-20 dari 1.234", tombol Sebelumnya dan Berikutnya, dan jumlah per
 * halaman. Halaman tidak menyimpan state sendiri: pemanggil menyimpan limit dan
 * offset, lalu memuat ulang saat onChange dipanggil dengan nilai baru.
 *
 * @param {{total:number, limit:number, offset:number, onChange:function({limit:number, offset:number})}} o
 */
function pagerBar(o) {
  const total = Number(o.total) || 0;
  const limit = Number(o.limit) || 20;
  const offset = Number(o.offset) || 0;
  const from = total === 0 ? 0 : offset + 1;
  const to = Math.min(offset + limit, total);
  const hasPrev = offset > 0;
  const hasNext = offset + limit < total;

  const sizeSel = el('select', {
    'aria-label': 'Jumlah per halaman',
    onchange: function () { o.onChange({ limit: Number(this.value), offset: 0 }); }
  }, [10, 20, 50, 100].map(function (n) {
    return el('option', { value: String(n), text: n + ' / halaman', selected: n === limit });
  }));

  const totalPages = Math.max(1, Math.ceil(total / limit));
  const currentPage = Math.min(totalPages, Math.floor(offset / limit) + 1);

  const pageNums = [];
  if (totalPages <= 7) {
    for (let i = 1; i <= totalPages; i++) pageNums.push(i);
  } else {
    pageNums.push(1);
    if (currentPage > 3) pageNums.push('...');
    const start = Math.max(2, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);
    for (let i = start; i <= end; i++) pageNums.push(i);
    if (currentPage < totalPages - 2) pageNums.push('...');
    pageNums.push(totalPages);
  }

  const pageButtons = pageNums.map(function (p) {
    if (p === '...') {
      return el('span', { class: 'cell-sub', style: 'padding:0 4px', text: '...' });
    }
    const isActive = p === currentPage;
    return el('button', {
      class: isActive ? 'btn btn-sm btn-primary' : 'btn btn-sm',
      type: 'button',
      disabled: isActive,
      onclick: function () { o.onChange({ limit: limit, offset: (p - 1) * limit }); }
    }, String(p));
  });

  return el('div', { class: 'pager' }, [
    el('span', { class: 'cell-sub', text: total
      ? fmtNum(from) + '-' + fmtNum(to) + ' dari ' + fmtNum(total)
      : 'Tidak ada data' }),
    el('div', { class: 'pager-ctl' }, [
      sizeSel,
      el('button', { class: 'btn btn-sm', type: 'button', disabled: !hasPrev,
        onclick: function () { o.onChange({ limit: limit, offset: Math.max(0, offset - limit) }); } },
        'Sebelumnya')
    ].concat(pageButtons).concat([
      el('button', { class: 'btn btn-sm', type: 'button', disabled: !hasNext,
        onclick: function () { o.onChange({ limit: limit, offset: offset + limit }); } },
        'Berikutnya')
    ]))
  ]);
}

/** Hapus semua anak sebuah node. */
function clear(node) {
  while (node && node.firstChild) node.removeChild(node.firstChild);
  return node;
}

/* ---------------------------------------------------------------- format --- */

/** 1234567 -> "1.234.567" */
function fmtNum(n) {
  const v = Number(n || 0);
  return v.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/** 3000 -> "3 detik", 700 -> "0,7 detik" */
function fmtSec(ms) {
  const v = Number(ms);
  if (!isFinite(v) || v <= 0) return '-';
  const s = Math.round(v / 10) / 100;
  return String(s).replace('.', ',') + ' detik';
}

/** "2026-10-07 14:30:00" -> "07 Okt 2026, 14:30" */
function fmtDateTime(s) {
  if (!s) return '-';
  const d = parseDate(s);
  if (!d) return String(s);

  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
                  'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const pad = function (x) { return String(x).padStart(2, '0'); };

  return pad(d.getDate()) + ' ' + months[d.getMonth()] + ' ' + d.getFullYear()
    + ', ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
}

/** "2026-10-07 14:30:00" -> "07/10 14:30" (ringkas) */
function fmtShort(s) {
  if (!s) return '-';
  const d = parseDate(s);
  if (!d) return String(s);
  const pad = function (x) { return String(x).padStart(2, '0'); };
  return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
}

/** "2026-10-07" -> "07/10/2026" */
function fmtDate(s) {
  if (!s) return '-';
  const parts = String(s).slice(0, 10).split('-');
  if (parts.length !== 3) return String(s);
  return parts[2] + '/' + parts[1] + '/' + parts[0];
}

/** "2026-10-07 14:30:00" -> "4 menit lalu" */
function fmtAgo(s) {
  const d = parseDate(s);
  if (!d) return '-';

  const secs = Math.floor((Date.now() - d.getTime()) / 1000);
  if (secs < 0)    return 'sebentar lagi';
  if (secs < 60)   return secs + ' detik lalu';
  if (secs < 3600) return Math.floor(secs / 60) + ' menit lalu';
  if (secs < 86400) return Math.floor(secs / 3600) + ' jam lalu';
  if (secs < 604800) return Math.floor(secs / 86400) + ' hari lalu';
  return fmtDate(s.slice(0, 10));
}

/**
 * Parse "YYYY-MM-DD HH:MM:SS" tanpa konversi timezone.
 * Sengaja TIDAK pakai new Date(string) karena itu di-parse sebagai UTC,
 * hasilnya geser beberapa jam.
 */
function parseDate(s) {
  if (!s) return null;
  if (s instanceof Date) return s;

  const m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})[ T]?(\d{2})?:?(\d{2})?:?(\d{2})?/);
  if (!m) return null;

  return new Date(
    parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10),
    parseInt(m[4] || '0', 10), parseInt(m[5] || '0', 10), parseInt(m[6] || '0', 10)
  );
}

/** Ambil "HH:MM:SS" -> "HH:MM" */
function fmtTime(s) {
  if (!s) return '-';
  return String(s).slice(0, 5);
}

/** Potong teks panjang + ellipsis */
function truncate(s, n) {
  const v = String(s == null ? '' : s);
  return v.length > n ? v.slice(0, n - 1) + '…' : v;
}

/** Inisial untuk avatar */
function initials(name) {
  const parts = String(name || '?').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2);
  return parts[0][0] + parts[1][0];
}

/* ------------------------------------------------------------------ icons --- */

const ICONS = {
  dashboard: '<path d="M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z"/>',
  device:    '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
  history:   '<path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l4 2"/>',
  send:      '<path d="M22 2L11 13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
  contact:   '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
  bot:       '<rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="1"/><path d="M12 8v3"/><path d="M8 16h.01M16 16h.01"/>',
  schedule:  '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
  settings:  '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
  queue:     '<path d="M3 6h18M3 12h18M3 18h12"/>',
  logout:    '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
  menu:      '<path d="M3 12h18M3 6h18M3 18h18"/>',
  plus:      '<path d="M12 5v14M5 12h14"/>',
  refresh:   '<path d="M23 4v6h-6"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>',
  trash:     '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
  edit:      '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z"/>',
  search:    '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
  download:  '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
  copy:      '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
  check:     '<polyline points="20 6 9 17 4 12"/>',
  alert:     '<circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/>',
  empty:     '<path d="M21 8v13H3V8"/><path d="M1 3h22v5H1z"/><path d="M10 12h4"/>',
  qr:        '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM19 19h2v2h-2z"/>',
  key:       '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3"/>',
  hash:      '<line x1="4" y1="9" x2="4" y2="15"/><line x1="8" y1="7" x2="8" y2="17"/><line x1="12" y1="11" x2="12" y2="13"/><line x1="16" y1="7" x2="16" y2="17"/><line x1="20" y1="9" x2="20" y2="15"/>',
  x:         '<path d="M18 6L6 18M6 6l12 12"/>',
  // Kalender dan jam dipakai sebagai label yang selalu terlihat di samping
  // input type=date / type=time. Tanpa keduanya, penanda bawaan browser
  // hanya muncul saat hover atau fokus - jadi banyak operator tidak tahu
  // field-nya bisa diklik untuk membuka kalender.
  calendar:  '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
  clock:     '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
  filter:    '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
};

/** Buat <svg> dari nama icon di ICONS. */
function icon(name, size) {
  const ns = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(ns, 'svg');
  svg.setAttribute('width', size || 16);
  svg.setAttribute('height', size || 16);
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', '2');
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.innerHTML = ICONS[name] || '';
  return svg;
}

/* ----------------------------------------------------------------- misc --- */

function debounce(fn, wait) {
  let t = null;
  return function () {
    const args = arguments, ctx = this;
    clearTimeout(t);
    t = setTimeout(function () { fn.apply(ctx, args); }, wait || 300);
  };
}

/** Salin ke clipboard dengan fallback untuk non-HTTPS (localhost). */
function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text);
  }
  // Fallback: textarea + execCommand, dipakai di http://localhost
  const ta = el('textarea', { style: 'position:fixed;opacity:0' });
  ta.value = text;
  document.body.appendChild(ta);
  ta.select();
  let ok = false;
  try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
  document.body.removeChild(ta);
  return ok ? Promise.resolve() : Promise.reject(new Error('gagal'));
}

/** Bangun query string dari object, buang key kosong. */
function qs(obj) {
  const parts = [];
  Object.keys(obj || {}).forEach(function (k) {
    const v = obj[k];
    if (v === null || v === undefined || v === '') return;
    parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
  });
  return parts.length ? '?' + parts.join('&') : '';
}

/** Ambil nilai input/select dengan aman. */
function val(idOrNode) {
  const node = typeof idOrNode === 'string' ? $id(idOrNode) : idOrNode;
  return node ? String(node.value || '').trim() : '';
}