/* =============================================================================
   Halaman: Blast & Schedule

   Gabungan WA Blast dan WA Schedule. Satu modal untuk membuat kirim massal
   terjadwal: pilih device, nama, nomor tujuan (manual / import / kontak),
   pesan, tanggal mulai, dan jeda antar nomor.

   Nomor tujuan punya tiga sumber, dan hanya satu yang aktif pada satu waktu:
     MANUAL  - ditulis sendiri, satu nomor per baris
     IMPORT  - .xlsx/.csv, dibaca SERVER lewat /schedules/preview. File .xlsx
               itu ZIP berisi XML dan tidak ada library-nya di browser, jadi
               tidak bisa di-parse di sini.
     KONTAK  - kontak tersimpan, yang di-blacklist tidak ditawarkan.

   Yang dikirim ke server tetap satu daftar nomor; server menyaring ulang
   nomor ngawur, dobel, dan blacklist sebelum menyimpan.

   Jeda antar nomor adalah satu-satunya hal di halaman ini yang bisa membuat
   nomor pengirim diblokir WhatsApp. Preset "N menit + random detik" memberi
   jarak acak supaya polanya tidak rata; custom memberi jarak tetap.
   ========================================================================== */

const PageBlast = {
  paging: { limit: 20, offset: 0 },
  title: 'Blast & Schedule',
  sub: 'Kirim pesan ke banyak nomor dengan jeda aman',

  campaigns: [],
  mode: 'manual',
  picked: {},    // phone -> {phone, name}, hasil SIMPAN di List Kontak
  pickDraft: {},
  importRows: null,
  tplPicked: [],

  async render() {
    await loadDevices(true);
    setHeadActions(null);

    const hasAnyDevice = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;

    return {
      node: el('div', {}, [
        el('div', { id: 'blastStats' }, blastStatsGrid()),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [
            el('div', {}, [
              el('h3', { text: 'Blast & Schedule' }),
              el('div', { class: 'sub', id: 'blastCount', text: '' })
            ]),
            el('div', { class: 'card-tools' }, [
              el('button', {
                class: 'btn btn-sm', type: 'button',
                onclick: function () {
                  const d = $id('blastFilterDrawer');
                  if (d) d.style.display = d.style.display === 'none' ? '' : 'none';
                }
              }, [icon('filter', 14), 'Filter']),
              el('button', {
                class: 'btn btn-primary btn-sm',
                type: 'button',
                onclick: function () {
                  if (!hasAnyDevice) {
                    Toast.show('Buat device di menu Devices dulu untuk membuat blast terjadwal dari web.', 'warn');
                    window.location.hash = '/devices';
                    return;
                  }
                  PageBlast.openForm();
                }
              }, [icon('plus', 14), 'Buat Blast & Schedule']),
              el('button', { class: 'btn btn-sm', type: 'button', onclick: PageBlast.load },
                [icon('refresh', 14), 'Refresh'])
            ])
          ]),
          el('div', { id: 'blastFilterDrawer', class: 'dev-filter-bar', style: 'display:none;margin-bottom:12px;' }, [
            blastFilterBar()
          ]),
          el('div', { id: 'blastList' }, loadingState('Memuat...')),
          el('div', { id: 'blastPager' })
        ])
      ]),
      mount: function () {
        PageBlast.load();
        return startPolling(PageBlast.load, 15000);
      }
    };
  },

  load: function () {
    const f = readBlastFilters();
    const page = PageBlast.paging;
    return Promise.all([
      Api.blastStats(),
      Api.blastCampaigns(Object.assign({ limit: page.limit, offset: page.offset }, f))
    ]).then(function (r) {
      const stats = $id('blastStats');
      if (stats) renderInto(stats, blastStatsGrid(r[0]));

      PageBlast.campaigns = (r[1] && r[1].items) || [];
      const total = (r[1] && r[1].total) || 0;
      const cnt = $id('blastCount');
      if (cnt) cnt.textContent = blastFilterActive(f)
        ? fmtNum(total) + ' cocok dengan filter'
        : fmtNum(total) + ' blast & schedule';

      const list = $id('blastList');
      if (list) renderInto(list, blastTable(PageBlast.campaigns, blastFilterActive(f)));
      const pg = $id('blastPager');
      if (pg) renderInto(pg, blastPager(total));

      // Badge dihitung dari statistik global, bukan halaman yang sedang tampil.
      const badge = $id('scheduleBadge');
      if (badge) {
        const pending = Number(r[0] && r[0].pending) || 0;
        badge.textContent = fmtNum(pending);
        badge.style.display = pending > 0 ? '' : 'none';
      }
    }).catch(function (err) {
      const list = $id('blastList');
      if (list) renderInto(list, errorState(err, PageBlast.load));
    });
  }
};

/* --------------------------------------------------------------- kartu -- */

function blastStatsGrid(q) {
  const s = q || {};
  return el('div', { class: 'grid grid-3', style: 'margin-bottom:18px' }, [
    statCard('Pesan Terkirim', s.sent || 0, 'berhasil', 'send', 'accent'),
    statCard('Pesan Gagal', s.failed || 0, 'gagal terkirim', 'send',
             (s.failed || 0) > 0 ? 'danger' : ''),
    statCard('Total Pesan', s.total || 0,
             fmtNum(s.pending || 0) + ' menunggu jadwal', 'schedule', '')
  ]);
}

/* ------------------------------------------------------- riwayat: filter -- */

const BLAST_MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

/**
 * Pilihan tahun di filter riwayat: mulai dari 2026, naik satu-satu, sampai
 * 10 tahun setelah tahun berjalan. Tahun berjalan tidak pernah terlewat.
 */
function blastYearList(thisYear) {
  const last = Math.max(2026, thisYear) + 10;
  const out = [];
  for (let y = 2026; y <= last; y++) out.push(y);
  return out;
}

let blastSearchTimer = null;

/**
 * Bulan dan/atau tahun -> rentang tanggal dibuat (YYYY-MM-DD).
 * Bulan tanpa tahun memakai tahun berjalan. Tahun saja = satu tahun penuh.
 * Tidak mengisi apa-apa kalau keduanya kosong.
 */
function blastMonthYearRange(month, year) {
  if (!month && !year) return null;
  const y = Number(year) || new Date().getFullYear();
  if (!month) return { from: y + '-01-01', to: y + '-12-31' };
  const m = Number(month);
  const last = new Date(y, m, 0).getDate();
  const mm = String(m).padStart(2, '0');
  return { from: y + '-' + mm + '-01', to: y + '-' + mm + '-' + String(last).padStart(2, '0') };
}

/** Isi filter dari form. Dibaca setiap kali daftar dimuat, termasuk polling. */
function readBlastFilters() {
  const val = function (id) { const n = $id(id); return n ? String(n.value || '').trim() : ''; };
  return Object.assign({ q: val('blastFilterQ'), state: val('blastFilterState'), from: '', to: '' },
    readDateFilter('blastFilterFrom', 'blastFilterTo'));
}

function blastFilterActive(f) {
  return !!(f && (f.q || f.state || f.from || f.to));
}

function blastFilterBar() {
  const thisYear = new Date().getFullYear();
  const states = [['', 'Semua status'], ['berjalan', 'Berjalan'], ['terjadwal', 'Terjadwal'],
    ['selesai', 'Selesai'], ['dihentikan', 'Dihentikan']];
  return el('div', { class: 'blast-filters' }, [
    searchToggle({ id: 'blastFilterQ', placeholder: 'Cari nama blast...', label: 'Cari nama blast',
      onSearch: function () { PageBlast.reloadFiltered(); } }),
    el('select', { id: 'blastFilterState', 'aria-label': 'Filter status', onchange: function () { PageBlast.reloadFiltered(); } },
      states.map(function (s) { return el('option', { value: s[0], text: s[1] }); })),
    el('select', { id: 'blastFilterMonth', 'aria-label': 'Filter bulan dibuat', onchange: onBlastMonthYearChange },
      [el('option', { value: '', text: 'Semua bulan' })].concat(BLAST_MONTHS.map(function (m, i) {
        return el('option', { value: String(i + 1), text: m });
      }))),
    el('select', { id: 'blastFilterYear', 'aria-label': 'Filter tahun dibuat', onchange: onBlastMonthYearChange },
      [el('option', { value: '', text: 'Semua tahun' })].concat(blastYearList(thisYear)
        .map(function (y) { return el('option', { value: String(y), text: String(y) }); }))),
    dateFilterGroup(
      blastDatePicker('blastFilterFrom', 'Dari', 'Dibuat dari tanggal', onBlastRangeChange),
      blastDatePicker('blastFilterTo', 'Sampai', 'Dibuat sampai tanggal', onBlastRangeChange),
      onBlastRangeChange
    ),
    el('button', { class: 'btn btn-sm', type: 'button', id: 'blastFilterReset', onclick: resetBlastFilters }, 'Reset')
  ]);
}

/** Picker tanggal blast: sama dengan picker di halaman lain (lihat helpers.js). */
function blastDatePicker(id, hint, ariaLabel, onChange) {
  return filterDatePicker(id, hint, ariaLabel, onChange);
}

/** Filter berubah: kembali ke halaman pertama, lalu muat ulang. */
PageBlast.reloadFiltered = function () {
  PageBlast.paging.offset = 0;
  PageBlast.load();
};

/** Pager riwayat blast: pindah halaman lalu muat ulang dari server. */
function blastPager(total) {
  return pagerBar({
    total: total,
    limit: PageBlast.paging.limit,
    offset: PageBlast.paging.offset,
    onChange: function (p) {
      PageBlast.paging.limit = p.limit;
      PageBlast.paging.offset = p.offset;
      PageBlast.load();
    }
  });
}

/** Ketik cari: tunggu sebentar supaya tidak minta data tiap huruf. */
function onBlastSearchInput() {
  clearTimeout(blastSearchTimer);
  blastSearchTimer = setTimeout(function () { PageBlast.reloadFiltered(); }, 300);
}

/** Pilih bulan/tahun: isi tanggal dari/sampai supaya rentangnya terlihat. */
function onBlastMonthYearChange() {
  const range = blastMonthYearRange($id('blastFilterMonth').value, $id('blastFilterYear').value);
  $id('blastFilterFrom').value = range ? range.from : '';
  $id('blastFilterTo').value = range ? range.to : '';
  PageBlast.reloadFiltered();
}

/** Tanggal diubah manual: bulan/tahun dilepas, karena rentangnya sekarang dari tanggal itu. */
function onBlastRangeChange() {
  $id('blastFilterMonth').value = '';
  $id('blastFilterYear').value = '';
  PageBlast.reloadFiltered();
}

function resetBlastFilters() {
  ['blastFilterQ', 'blastFilterFrom', 'blastFilterTo', 'blastFilterState',
    'blastFilterMonth', 'blastFilterYear'].forEach(function (id) {
    const n = $id(id); if (n) n.value = '';
  });
  PageBlast.reloadFiltered();
}

/* -------------------------------------------------------------- daftar -- */

/** Status kampanye dihitung dari jumlah pesan, bukan kolom status. */
function campaignState(c, now) {
  if (c && c.status === 'cancelled') return { label: 'Dihentikan', cls: 'badge-danger' };
  const pending = Number(c.pending_count) || 0;
  if (pending === 0) return { label: 'Selesai', cls: 'badge-muted' };
  const start = c.start_at ? new Date(String(c.start_at).replace(' ', 'T')) : null;
  if (start && start > (now || new Date())) return { label: 'Terjadwal', cls: 'badge-info' };
  return { label: 'Berjalan', cls: 'badge-ok' };
}

function blastTable(rows, filtered) {
  if (!rows.length) {
    // Daftar kosong karena filter berbeda artinya dari "belum ada blast".
    if (filtered) {
      return emptyState('Tidak ada blast yang cocok dengan filter', 'Ubah atau reset filter di atas.', 'schedule');
    }
    const punyaDev = typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
    return emptyState(
      'Belum ada blast & schedule',
      punyaDev
        ? 'Kirim pesan massal, atau jadwalkan pesan dari file Excel. Pesan terjadwal dikirim otomatis pada waktunya.'
        : 'Fitur Blast & Schedule membutuhkan device WhatsApp yang terhubung. Silakan buat device di menu Devices terlebih dahulu.',
      'schedule',
      punyaDev
        ? { label: 'Buat Blast Baru', onclick: function () { PageBlast.openForm(); } }
        : { label: 'Ke Menu Devices', onclick: function () { window.location.hash = '/devices'; } }
    );
  }
  const now = new Date();
  return el('div', { class: 'table-wrap' }, [
    el('table', { class: 'table-stack' }, [
      el('thead', {}, el('tr', {}, [
        el('th', { text: 'Nama' }),
        el('th', { text: 'Dibuat oleh' }),
        el('th', { text: 'Mulai' }),
        el('th', { text: 'Nomor' }),
        el('th', { text: 'Terkirim' }),
        el('th', { text: 'Status' }),
        el('th', { class: 'actions', text: '' })
      ])),
      el('tbody', {}, rows.map(function (c) {
        const st = campaignState(c, now);
        return el('tr', {}, [
          el('td', { 'data-label': 'Nama' }, [
            el('div', { style: 'display:flex;align-items:center;gap:6px;flex-wrap:wrap;' }, [
              el('span', { text: c.name || '-' }),
              c.recurrence_type && c.recurrence_type !== 'once'
                ? el('span', { class: 'badge badge-info', style: 'font-size:10px;padding:1px 6px;',
                    text: c.recurrence_type === 'daily' ? 'Harian' : (c.recurrence_type === 'weekly' ? 'Perminggu' : 'Bulanan') })
                : null
            ]),
            (c.device_code || '').startsWith('CHROME_EXT')
              ? el('div', { style: 'margin-top:3px;' }, [
                  el('span', { class: 'badge badge-info', style: 'font-size:10px;padding:1px 6px;', text: 'Ekstensi Chrome' })
                ])
              : el('div', { class: 'cell-sub mono', text: c.device_code || '-' })
          ]),
          el('td', { 'data-label': 'Dibuat oleh', text: c.dibuat_oleh || '-' }),
          el('td', { class: 'nowrap', 'data-label': 'Mulai',
            text: c.start_at ? fmtShort(c.start_at) : '-' }),
          el('td', { 'data-label': 'Nomor', text: fmtNum(c.total_contacts || 0) }),
          el('td', { 'data-label': 'Terkirim' }, [
            el('span', { text: fmtNum(c.sent_count || 0) }),
            Number(c.failed_count) > 0
              ? el('div', { class: 'cell-sub', text: fmtNum(c.failed_count) + ' gagal' })
              : null
          ]),
          el('td', { 'data-label': 'Status' }, el('span', { class: 'badge ' + st.cls, text: st.label })),
          el('td', { class: 'actions', 'data-label': 'Aksi' }, [
            el('button', { class: 'btn btn-sm', type: 'button', onclick: function () {
              PageBlast.openDetail(c);
            } }, 'Detail'),
            canStop(c)
              ? el('button', { class: 'btn btn-sm btn-danger', type: 'button', onclick: function () {
                  PageBlast.stop(c);
                } }, 'Hentikan')
              : null
          ])
        ]);
      }))
    ])
  ]);
}

/* ------------------------------------------------------- hitungan form -- */

/**
 * Jeda antar nomor (detik).
 *
 * Preset: N menit + acak 0-59 detik. Custom: jeda tetap.
 * null = input tidak bisa dipakai; pemanggil yang menampilkan pesannya.
 */
function blastDelay(preset, jam, menit, detik) {
  if (preset !== 'custom') {
    const m = Number(preset);
    if (!isFinite(m) || m < 1) return null;
    return { min: m * 60, max: m * 60 + 59 };
  }
  const h = Number(jam), mi = Number(menit), s = Number(detik);
  if ([jam, menit, detik].some(function (v) { return v === undefined || String(v).trim() === ''; })
      || !isFinite(h) || !isFinite(mi) || !isFinite(s)) {
    return null;
  }
  const total = h * 3600 + mi * 60 + s;
  // Batas bawah 5 detik = batas server. Batas atas = SMALLINT UNSIGNED
  // di scheduled_messages.delay_*_sec; server memotongnya diam-diam.
  if (total < 5 || total > 65535) return null;
  return { min: total, max: total };
}

/** Satu nomor per baris, nama opsional setelah koma / titik koma. */
function parseRecipientLines(text) {
  return String(text || '').split('\n').map(function (line) {
    const parts = line.split(/[,;]/);
    return { phone: (parts[0] || '').trim(), name: (parts[1] || '').trim() };
  }).filter(function (r) { return r.phone !== ''; });
}

/** ['00', '01', ... n-1] */
function pad2Range(n) {
  const out = [];
  for (let i = 0; i < n; i++) out.push(i < 10 ? '0' + i : String(i));
  return out;
}

/** Jam + menit dari dropdown jadi "HH:MM". Jam belum dipilih = ''. */
function blastClock(hour, minute) {
  const h = String(hour || '');
  if (h === '') return '';
  return h + ':' + (String(minute || '') || '00');
}

/** Gabung tanggal + jam jadi format MySQL. null = tanggal tanpa jam. */
function blastStartAt(tanggal, jam) {
  const d = String(tanggal || '').trim();
  const t = String(jam || '').trim();
  if (d === '') return '';
  if (t === '') return null;
  return d + ' ' + (t.length === 5 ? t + ':00' : t);
}

/* ----------------------------------------------------------- buat form -- */

PageBlast.openForm = function () {
  const body = $id('blastFormBody');
  if (!body) return;

  const connected = connectedDevices();
  PageBlast.tplPicked = [];
  PageBlast.picked = {};
  const devSel = el('select', { id: 'blastDevice' }, connected.length
    ? connected.map(function (d) {
        return el('option', { value: d.device_code,
          text: d.name + ' (' + (d.pretty_phone || d.device_code) + ')' });
      })
    : [el('option', { value: '', text: 'Tidak ada device terhubung' })]);

  renderInto(body, el('div', {}, [
    el('div', { class: 'form-row' }, [
      el('label', { for: 'blastDevice', text: 'DEVICE *' }),
      devSel,
      el('div', { class: 'help', text: connected.length
        ? 'Hanya device Connected yang bisa mengirim.'
        : 'Pair device dulu di halaman Devices.' })
    ]),
    el('div', { class: 'form-row' }, [
      el('label', { for: 'blastName', text: 'Nama Blast Schedule' }),
      el('input', { type: 'text', id: 'blastName', maxlength: 191,
        placeholder: 'Contoh: Promo Oktober' })
    ]),
    el('div', { class: 'form-row' }, [
      el('label', { text: 'Nomor WA Tujuan *' }),
      el('div', { class: 'chips', style: 'margin-bottom:10px' }, [
        modeBtn('manual', 'MANUAL'),
        modeBtn('import', 'Import (csv/xlsx/json)'),
        (window.App && window.App.user && window.App.user.role === 'superadmin')
          ? modeBtn('api', 'By API (JSON)') : null,
        modeBtn('kontak', 'Kontak')
      ]),
      el('div', { id: 'blastTargetBox' })
    ]),
    el('div', { class: 'form-row' }, [
      el('div', { style: 'display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px' }, [
        el('label', { for: 'blastMessage', text: 'PESAN *', style: 'margin:0' }),
        el('button', { class: 'btn btn-sm', type: 'button', style: 'margin-left:auto',
          onclick: PageBlast.openTemplate }, 'Pilih Template')
      ]),
      el('textarea', { id: 'blastMessage', style: 'min-height:100px',
        placeholder: 'Tulis pesan... {nama} diganti nama kontak, {nomor} diganti nomornya.' }),
      el('div', { id: 'blastTplChosen' })
    ]),
    el('div', { class: 'form-grid' }, [
      el('div', { class: 'form-row' }, [
        el('label', { for: 'blastRecurrence', text: 'Tipe Jadwal / Pengulangan' }),
        el('select', { id: 'blastRecurrence', onchange: function () {
          const wBox = $id('blastWeeklyDaysBox');
          if (wBox) wBox.style.display = (this.value === 'weekly') ? 'flex' : 'none';
        } }, [
          el('option', { value: 'once', text: 'Sekali Kirim' }),
          el('option', { value: 'daily', text: 'Berulang: Harian' }),
          el('option', { value: 'weekly', text: 'Berulang: Perminggu' }),
          el('option', { value: 'monthly', text: 'Berulang: Bulanan' })
        ]),
        el('div', { class: 'help', text: 'Pilih apakah blast hanya dikirim sekali atau berulang rutin.' })
      ]),
      el('div', { class: 'form-row', id: 'blastWeeklyDaysBox', style: 'display:none;flex-direction:column;' }, [
        el('label', { text: 'Pilih Hari Pengiriman' }),
        el('div', { class: 'chips', style: 'gap:6px;' }, [
          ['1', 'Sen'], ['2', 'Sel'], ['3', 'Rab'], ['4', 'Kam'], ['5', 'Jum'], ['6', 'Sab'], ['0', 'Min']
        ].map(function (d) {
          return el('label', { class: 'btn btn-sm btn-ghost', style: 'cursor:pointer;padding:4px 8px;' }, [
            el('input', { type: 'checkbox', class: 'blastRecDay', value: d[0], style: 'margin-right:4px;' }),
            d[1]
          ]);
        }))
      ])
    ]),
    el('div', { class: 'form-grid' }, [
      el('div', { class: 'form-row' }, [
        el('label', { for: 'blastDate', text: 'Tanggal Mulai' }),
        el('input', { type: 'date', id: 'blastDate' }),
        el('div', { class: 'help', text: 'Kosongkan untuk mulai sekarang.' })
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { for: 'blastHour', text: 'Jam Mulai (24 jam)' }),
        // Bukan input type="time": tampilannya ikut locale browser dan bisa
        // jadi AM/PM. Dua dropdown ini selalu 00-23, jadi 20 = jam 8 malam.
        el('div', { style: 'display:flex;gap:8px;align-items:center' }, [
          el('select', { id: 'blastHour', 'aria-label': 'Jam', style: 'width:auto' },
            [el('option', { value: '', text: '--' })].concat(pad2Range(24).map(function (h) {
              return el('option', { value: h, text: h });
            }))),
          el('span', { text: ':' }),
          el('select', { id: 'blastMinute', 'aria-label': 'Menit', style: 'width:auto' },
            pad2Range(60).map(function (m) { return el('option', { value: m, text: m }); }))
        ])
      ])
    ]),
    el('div', { class: 'form-row' }, [
      el('label', { for: 'blastDelayPreset', text: 'Delay antar nomor *' }),
      el('select', { id: 'blastDelayPreset', onchange: function () {
        const box = $id('blastDelayCustom');
        if (box) box.style.display = this.value === 'custom' ? '' : 'none';
      } }, [
        el('option', { value: '1', text: '1 menit + random detik' }),
        el('option', { value: '2', text: '2 menit + random detik' }),
        el('option', { value: '3', text: '3 menit + random detik' }),
        el('option', { value: 'custom', text: 'Custom waktu' })
      ]),
      el('div', { id: 'blastDelayCustom', style: 'display:none;margin-top:10px' }, [
        el('div', { class: 'chips' }, [
          delayNum('blastDelayH', 'jam', 0),
          delayNum('blastDelayM', 'menit', 0),
          delayNum('blastDelayS', 'detik', 10)
        ]),
        el('div', { class: 'help', text: 'Jeda tetap sebesar ini untuk setiap nomor. Minimal 5 detik.' })
      ])
    ])
  ]));

  PageBlast.setMode('manual');
  const submit = $id('blastSubmit');
  if (submit) submit.onclick = PageBlast.submit;
  Modal.open('modalBlast');
};

function modeBtn(mode, label) {
  return el('button', { class: 'btn btn-sm', type: 'button', id: 'blastMode_' + mode,
    onclick: function () { PageBlast.setMode(mode); } }, label);
}

function delayNum(id, label, def) {
  return el('div', {}, [
    el('label', { for: id, text: label, class: 'help' }),
    el('input', { type: 'number', id: id, min: 0, value: String(def), style: 'width:80px' })
  ]);
}

PageBlast.setMode = function (mode) {
  PageBlast.mode = mode;
  PageBlast.importRows = null;
  ['manual', 'import', 'api', 'kontak'].forEach(function (m) {
    const b = $id('blastMode_' + m);
    if (b) b.className = 'btn btn-sm' + (m === mode ? ' btn-primary' : '');
  });

  const box = $id('blastTargetBox');
  if (!box) return;

  if (mode === 'manual') {
    renderInto(box, el('div', {}, [
      el('textarea', { id: 'blastNumbers', style: 'min-height:90px',
        placeholder: '0812xxxxxxx, Ana\n0813xxxxxxx, Budi' }),
      el('div', { class: 'help', text: 'Satu nomor per baris. Nama setelah koma, opsional.' })
    ]));
    return;
  }

  if (mode === 'import') {
    renderInto(box, el('div', {}, [
      el('input', { type: 'file', id: 'blastFile', accept: '.xlsx,.csv,.tsv,.txt,.json',
        onchange: PageBlast.readFile }),
      el('div', { class: 'help', text: 'Baris pertama berisi judul kolom, minimal "nomor". '
        + 'Isi pesan diambil dari kolom PESAN di bawah.' }),
      el('div', { id: 'blastImportInfo', style: 'margin-top:8px' })
    ]));
    return;
  }

  if (mode === 'api') {
    if (!(window.App && window.App.user && window.App.user.role === 'superadmin')) return;
    renderInto(box, el('div', {}, [
      el('textarea', { id: 'blastApiJson', style: 'min-height:120px',
        placeholder: '{"recipients":[{"phone":"62812...","name":"Nama"}]}' }),
      el('button', { class: 'btn btn-sm btn-primary', type: 'button',
        onclick: PageBlast.loadApiJson }, 'Muat JSON'),
      el('div', { class: 'help', text: 'Kirim JSON dari aplikasi lain ke endpoint API yang dikelola Superadmin.' })
    ]));
    return;
  }

  renderPickedContacts();
  PageBlast.openContactPicker();
};

/* ------------------------------------------------- list kontak (modal) -- */

/**
 * Baris Contact Management -> penerima blast.
 *
 * list() mengisi display_name dengan nomor kalau kontak tanpa nama
 * (name_is_fallback). Itu TIDAK boleh dikirim sebagai nama: {nama} jadi
 * "0812-..." dan saveFromBlast menyimpan nomor itu sebagai nama kontak.
 */
function contactsToRecipients(items) {
  return (Array.isArray(items) ? items : [])
    .filter(function (c) { return c && c.phone_number; })
    .map(function (c) {
      return {
        phone: String(c.phone_number),
        name: c.name_is_fallback ? '' : (c.display_name || ''),
        category: c.category || ''
      };
    });
}

/** Ringkasan kontak terpilih di dalam modal Blast. */
function renderPickedContacts() {
  const box = $id('blastTargetBox');
  if (!box || PageBlast.mode !== 'kontak') return;
  const list = Object.keys(PageBlast.picked).map(function (k) { return PageBlast.picked[k]; });
  renderInto(box, el('div', {}, [
    el('div', { style: 'display:flex;gap:8px;align-items:center;flex-wrap:wrap' }, [
      el('span', { class: 'badge ' + (list.length ? 'badge-ok' : 'badge-muted'),
        text: fmtNum(list.length) + ' kontak dipilih' }),
      el('button', { class: 'btn btn-sm', type: 'button', onclick: PageBlast.openContactPicker },
        list.length ? 'Ubah pilihan' : 'Pilih dari List Kontak')
    ]),
    list.length
      ? el('div', { class: 'cell-sub', style: 'margin-top:6px',
          text: list.slice(0, 5).map(function (r) { return r.name || r.phone; }).join(', ')
            + (list.length > 5 ? ' +' + fmtNum(list.length - 5) + ' lainnya' : '') })
      : null
  ]));
}

PageBlast.openContactPicker = function () {
  // Draft terpisah: Batal / X / klik luar membuang perubahan, hanya SIMPAN
  // yang menyalinnya ke pilihan sebenarnya.
  PageBlast.pickDraft = Object.assign({}, PageBlast.picked);
  PageBlast.allPickerContacts = [];

  const search = $id('bcSearch');
  if (search) {
    search.value = '';
    search.oninput = debounce(function () { PageBlast.renderContactList(); }, 250);
  }

  const catSel = $id('bcCategoryFilter');
  if (catSel) {
    catSel.innerHTML = '<option value="">Semua Kategori</option>';
    catSel.onchange = function () { PageBlast.renderContactList(); };
    // Ambil daftar kategori dari server
    Api.contactCategories().then(function (cats) {
      if (Array.isArray(cats)) {
        cats.forEach(function (ct) {
          const opt = document.createElement('option');
          opt.value = ct.value;
          opt.textContent = ct.label + (ct.usage_count ? ' (' + fmtNum(ct.usage_count) + ')' : '');
          catSel.appendChild(opt);
        });
      }
    }).catch(function () {});
  }

  const btnSelectAll = $id('bcBtnSelectAll');
  if (btnSelectAll) {
    btnSelectAll.onclick = function () {
      const filtered = PageBlast.getFilteredContacts();
      filtered.forEach(function (c) {
        PageBlast.pickDraft[c.phone] = c;
      });
      updatePickCount();
      PageBlast.renderContactList();
    };
  }

  const btnClearAll = $id('bcBtnClearAll');
  if (btnClearAll) {
    btnClearAll.onclick = function () {
      const filtered = PageBlast.getFilteredContacts();
      filtered.forEach(function (c) {
        delete PageBlast.pickDraft[c.phone];
      });
      updatePickCount();
      PageBlast.renderContactList();
    };
  }

  const save = $id('bcSave');
  if (save) {
    save.onclick = function () {
      PageBlast.picked = Object.assign({}, PageBlast.pickDraft);
      Modal.close('modalBlastContacts');
      renderPickedContacts();
    };
  }

  Modal.open('modalBlastContacts');
  PageBlast.loadAllContactsForPicker();
};

function updatePickCount() {
  const cnt = $id('bcCount');
  if (cnt) cnt.textContent = fmtNum(Object.keys(PageBlast.pickDraft).length) + ' kontak dipilih';
}

PageBlast.getFilteredContacts = function () {
  const q = ($id('bcSearch') ? $id('bcSearch').value : '').trim().toLowerCase();
  const cat = $id('bcCategoryFilter') ? $id('bcCategoryFilter').value : '';
  const all = PageBlast.allPickerContacts || [];

  return all.filter(function (c) {
    if (cat && c.category !== cat) return false;
    if (!q) return true;
    const phoneMatch = c.phone.toLowerCase().indexOf(q) !== -1;
    const nameMatch = (c.name || '').toLowerCase().indexOf(q) !== -1;
    return phoneMatch || nameMatch;
  });
};

PageBlast.loadAllContactsForPicker = function () {
  const box = $id('bcList');
  if (!box) return;
  renderInto(box, loadingState('Memuat seluruh kontak...'));
  updatePickCount();

  // Muat kontak personal aktif secara utuh (bebas pagination, batching otomatis hingga ribuan kontak)
  const allRows = [];
  function fetchPage(offset) {
    return Api.contacts({ personal: 1, blacklisted: 0, limit: 500, offset: offset }).then(function (r) {
      const items = (r && r.items) || [];
      const recipients = contactsToRecipients(items);
      allRows.push.apply(allRows, recipients);
      const total = Number(r && r.total) || 0;
      if (allRows.length < total && items.length >= 500) {
        return fetchPage(offset + 500);
      }
      return allRows;
    });
  }

  fetchPage(0).then(function (rows) {
    PageBlast.allPickerContacts = rows;
    const totalSpan = $id('bcHeaderTotal');
    if (totalSpan) totalSpan.textContent = 'Total: ' + fmtNum(rows.length) + ' kontak';
    PageBlast.renderContactList();
  }).catch(function (err) {
    renderInto(box, errorState(err, PageBlast.loadAllContactsForPicker));
  });
};

PageBlast.renderContactList = function () {
  const box = $id('bcList');
  if (!box) return;

  const rows = PageBlast.getFilteredContacts();
  updatePickCount();

  if (!rows.length) {
    const q = ($id('bcSearch') ? $id('bcSearch').value : '').trim();
    const cat = $id('bcCategoryFilter') ? $id('bcCategoryFilter').value : '';
    renderInto(box, emptyState(
      (q || cat) ? 'Tidak ada kontak yang cocok' : 'Belum ada kontak',
      (q || cat) ? 'Coba kata kunci atau filter kategori lain.' : 'Tambahkan kontak di menu Kontak terlebih dahulu.',
      'contact'
    ));
    return;
  }

  const allOn = rows.every(function (c) { return !!PageBlast.pickDraft[c.phone]; });

  const table = el('table', { style: 'width:100%;border-collapse:collapse;' }, [
    el('thead', { style: 'position:sticky;top:0;background:var(--bg-2);z-index:2;box-shadow:0 1px 0 var(--border);' },
      el('tr', {}, [
        el('th', { style: 'width:36px;text-align:center;padding:10px 8px;' },
          el('input', {
            type: 'checkbox',
            'aria-label': 'Pilih semua yang sedang tampil',
            checked: allOn,
            onchange: function () {
              const on = this.checked;
              rows.forEach(function (c) {
                if (on) PageBlast.pickDraft[c.phone] = c;
                else delete PageBlast.pickDraft[c.phone];
              });
              updatePickCount();
              PageBlast.renderContactList();
            }
          })
        ),
        el('th', { style: 'text-align:left;padding:10px 8px;', text: 'Nomor WhatsApp' }),
        el('th', { style: 'text-align:left;padding:10px 8px;', text: 'Nama' }),
        el('th', { style: 'text-align:left;padding:10px 8px;width:120px;', text: 'Kategori' })
      ])
    ),
    el('tbody', {}, rows.map(function (c) {
      const isChecked = !!PageBlast.pickDraft[c.phone];
      return el('tr', {
        style: 'cursor:pointer;' + (isChecked ? 'background:rgba(var(--accent-rgb),0.07);' : ''),
        onclick: function (e) {
          if (e.target && e.target.tagName === 'INPUT') return;
          if (isChecked) delete PageBlast.pickDraft[c.phone];
          else PageBlast.pickDraft[c.phone] = c;
          updatePickCount();
          PageBlast.renderContactList();
        }
      }, [
        el('td', { style: 'text-align:center;padding:8px;' },
          el('input', {
            type: 'checkbox',
            'aria-label': 'Pilih ' + (c.name || c.phone),
            checked: isChecked,
            onchange: function (e) {
              e.stopPropagation();
              if (this.checked) PageBlast.pickDraft[c.phone] = c;
              else delete PageBlast.pickDraft[c.phone];
              updatePickCount();
            }
          })
        ),
        el('td', { class: 'mono nowrap', style: 'padding:8px;', text: c.phone }),
        el('td', { style: 'padding:8px;' }, c.name ? el('span', { text: c.name }) : el('span', { class: 'cell-sub', text: 'Tanpa Nama' })),
        el('td', { style: 'padding:8px;' }, c.category
          ? el('span', { class: 'badge', style: 'font-size:11px;text-transform:capitalize;', text: c.category })
          : el('span', { class: 'cell-sub', text: '-' }))
      ]);
    }))
  ]);

  renderInto(box, table);
};

/**
 * Baca file import lewat server.
 *
 * Preview TIDAK menulis apa pun, jadi aman dipanggil tiap kali file dipilih.
 * Pesan dan tanggal dikirim sebagai pengisi supaya validasi preview lolos;
 * yang dipakai dari hasilnya hanya daftar nomornya.
 */
PageBlast.readFile = function () {
  const input = $id('blastFile');
  const info = $id('blastImportInfo');
  const file = input && input.files && input.files[0];
  if (!file || !info) return;

  const device = val('blastDevice');
  if (!device) { Toast.warn('Pilih device dulu.'); input.value = ''; return; }

  renderInto(info, loadingState('Membaca file...'));
  const reader = new FileReader();
  const isXlsx = /\.xlsx$/i.test(file.name);
  const isJson = /\.json$/i.test(file.name);

  reader.onerror = function () { renderInto(info, errorState(new Error('File gagal dibaca.'))); };
  reader.onload = function () {
    const body = {
      device_code: device,
      message: 'x',
      start_at: '2099-01-01 08:00',
      delay_min_sec: 60,
      delay_max_sec: 60
    };
    if (isJson) {
      try {
        const data = JSON.parse(String(reader.result));
        PageBlast.importRows = normalizeApiRecipients(data);
        renderInto(info, el('span', { class: 'badge badge-ok', text: fmtNum(PageBlast.importRows.length) + ' nomor terbaca' }));
      } catch (err) {
        PageBlast.importRows = null;
        renderInto(info, errorState(err));
      }
      return;
    }
    if (isXlsx) {
      body.file_base64 = String(reader.result).split(',')[1] || '';
    } else {
      let text = String(reader.result);
      // Daftar nomor polos tanpa judul kolom: parser server butuh header.
      if (!/[a-z]/i.test(text.split('\n')[0] || '')) text = 'nomor\n' + text;
      body.csv = text;
    }

    Api.previewScheduleImport(body).then(function (r) {
      PageBlast.importRows = (r.items || []).map(function (i) {
        return { phone: i.phone, name: '' };
      });
      const rejected = r.rejected || [];
      renderInto(info, el('div', {}, [
        el('span', { class: 'badge badge-ok',
          text: fmtNum(PageBlast.importRows.length) + ' nomor terbaca' }),
        rejected.length
          ? el('div', { class: 'cell-sub', text: fmtNum(rejected.length) + ' baris dilewati: '
              + rejected.slice(0, 3).map(function (x) {
                  return 'baris ' + x.row + ' (' + (x.errors || []).join(', ') + ')';
                }).join('; ') })
          : null
      ]));
    }).catch(function (err) {
      PageBlast.importRows = null;
      renderInto(info, errorState(err));
    });
  };

  if (isXlsx) reader.readAsDataURL(file); else reader.readAsText(file);
};

function normalizeApiRecipients(data) {
  const rows = Array.isArray(data) ? data : (data && (data.recipients || data.contacts));
  if (!Array.isArray(rows)) throw new Error('JSON harus berupa array kontak atau memiliki recipients/contacts.');
  if (rows.length > 5000) throw new Error('Maksimal 5.000 kontak per import JSON.');
  return rows.map(function (r) {
    return { phone: String((r && (r.phone || r.phone_number || r.nomor)) || '').trim(),
      name: String((r && (r.name || r.nama || r.display_name)) || '').trim() };
  }).filter(function (r) { return r.phone; });
}

PageBlast.loadApiJson = function () {
  if (!(window.App && window.App.user && window.App.user.role === 'superadmin')) return;
  try {
    PageBlast.importRows = normalizeApiRecipients(JSON.parse(val('blastApiJson')));
    Toast.ok(fmtNum(PageBlast.importRows.length) + ' nomor dimuat.');
  } catch (err) { Toast.apiError(err); }
};

/* ------------------------------------------------------------ template -- */

/** Kalau 2+ template dipilih, tiap nomor dapat salah satunya secara acak. */
function assignTemplates(recipients, bodies, rnd) {
  const list = Array.isArray(recipients) ? recipients : [];
  if (!Array.isArray(bodies) || bodies.length < 2) return list.slice();
  return list.map(function (r) {
    const k = Math.min(bodies.length - 1, Math.floor(rnd() * bodies.length));
    return Object.assign({}, r, { message: bodies[k] });
  });
}

/**
 * Placeholder yang TIDAK diganti blast. Blast hanya mengenal {nama}/{name}
 * dan {nomor}/{phone}; sisanya terkirim apa adanya, mis. "Diskon {promo}".
 */
function unknownPlaceholders(text) {
  const known = ['nama', 'name', 'nomor', 'phone'];
  const out = [];
  String(text || '').replace(/\{([^{}]+)\}/g, function (all, inner) {
    const k = inner.trim();
    if (known.indexOf(k) === -1 && out.indexOf(k) === -1) out.push(k);
    return all;
  });
  return out;
}

PageBlast.openTemplate = function () {
  const use = $id('blastTplUse');
  if (use) use.onclick = PageBlast.applyTemplates;
  Modal.open('modalBlastTemplate');
  PageBlast.loadTemplates();
};

PageBlast.loadTemplates = function () {
  const body = $id('blastTemplateBody');
  if (!body) return;
  renderInto(body, loadingState('Memuat template...'));

  const picked = PageBlast.tplPicked.map(function (t) { return String(t.id); });

  Api.templatePicker().then(function (r) {
    const items = (r && r.items) || [];
    renderInto(body, el('div', {}, [
      el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px' }, [
        el('input', { type: 'search', id: 'blastTplSearch', placeholder: 'Cari template...',
          'aria-label': 'Cari template', style: 'flex:1;min-width:160px',
          oninput: PageBlast.filterTemplates }),
        el('button', { class: 'btn btn-sm', type: 'button', onclick: PageBlast.newTemplate },
          [icon('plus', 14), 'Buat baru'])
      ]),
      el('div', { id: 'blastTemplateForm' }),
      items.length
        ? el('div', { class: 'table-wrap' }, el('table', {}, el('tbody', {}, items.map(function (t) {
            return el('tr', { class: 'blastTplRow', 'data-name': String(t.name).toLowerCase() }, [
              el('td', {}, [
                el('button', { class: 'btn btn-ghost btn-sm', type: 'button', title: 'Klik untuk preview',
                  style: 'padding-left:0;text-align:left',
                  onclick: function () { PageBlast.previewTemplate(t.id); } }, t.name),
                el('div', { class: 'cell-sub', id: 'blastTplPrev_' + t.id, style: 'white-space:pre-wrap' })
              ]),
              el('td', { style: 'width:40px;text-align:center' },
                el('input', { type: 'checkbox', class: 'blastTplCheck', value: String(t.id),
                  'aria-label': 'Pilih template ' + t.name,
                  checked: picked.indexOf(String(t.id)) !== -1 }))
            ]);
          }))))
        : emptyState('Belum ada template', 'Klik "Buat baru" untuk membuat template pesan.', 'send'),
      el('div', { class: 'help', style: 'margin-top:8px',
        text: 'Klik nama untuk melihat isinya. Centang lebih dari satu: tiap nomor dapat salah satu secara acak.' })
    ]));
  }).catch(function (err) {
    renderInto(body, errorState(err, PageBlast.loadTemplates));
  });
};

PageBlast.filterTemplates = function () {
  const q = val('blastTplSearch').trim().toLowerCase();
  $all('.blastTplRow').forEach(function (row) {
    row.style.display = !q || row.getAttribute('data-name').indexOf(q) !== -1 ? '' : 'none';
  });
};

PageBlast.previewTemplate = function (id) {
  const box = $id('blastTplPrev_' + id);
  if (!box) return;
  if (box.textContent) { box.textContent = ''; return; }
  box.textContent = 'Memuat...';
  Api.template(id).then(function (t) {
    box.textContent = (t && t.body) || '(kosong)';
  }).catch(function () { box.textContent = 'Gagal memuat isi template.'; });
};

/** Terapkan centang: 1 template = isi kolom PESAN, 2+ = diacak per nomor. */
PageBlast.applyTemplates = function () {
  const checked = $all('.blastTplCheck').filter(function (cb) { return cb.checked; });
  Promise.all(checked.map(function (cb) { return Api.template(cb.value); })).then(function (rows) {
    const list = rows.map(function (t) { return { id: t.id, name: t.name, body: t.body || '' }; });
    const ta = $id('blastMessage');
    if (list.length === 1) {
      PageBlast.tplPicked = [];
      if (ta) ta.value = list[0].body;
    } else {
      PageBlast.tplPicked = list;
    }
    renderTplChosen();
    Modal.close('modalBlastTemplate');
  }).catch(Toast.apiError);
};

function renderTplChosen() {
  const box = $id('blastTplChosen');
  const ta = $id('blastMessage');
  const list = PageBlast.tplPicked;
  if (ta) ta.disabled = list.length >= 2;
  if (!box) return;
  if (list.length < 2) { clear(box); return; }
  renderInto(box, el('div', { class: 'alert alert-info', style: 'margin-top:8px' }, [
    el('div', { text: fmtNum(list.length) + ' template dipilih, diacak per nomor:' }),
    el('div', { class: 'chips', style: 'margin:6px 0' }, list.map(function (t) {
      return el('span', { class: 'badge badge-info', text: t.name });
    })),
    el('button', { class: 'btn btn-sm', type: 'button', onclick: function () {
      PageBlast.tplPicked = [];
      renderTplChosen();
    } }, 'Batalkan pilihan')
  ]));
}

PageBlast.newTemplate = function () {
  const box = $id('blastTemplateForm');
  if (!box) return;
  renderInto(box, el('div', { class: 'card', style: 'padding:12px;margin-bottom:12px' }, [
    el('div', { class: 'form-row' }, [
      el('label', { for: 'blastTplName', text: 'Nama Template *' }),
      el('input', { type: 'text', id: 'blastTplName', maxlength: 191 })
    ]),
    el('div', { class: 'form-row' }, [
      el('label', { for: 'blastTplBody', text: 'Isi Pesan *' }),
      el('textarea', { id: 'blastTplBody', style: 'min-height:80px' })
    ]),
    el('div', { class: 'chips' }, [
      el('button', { class: 'btn btn-primary btn-sm', type: 'button', onclick: function () {
        const name = val('blastTplName');
        const text = $id('blastTplBody').value;
        if (!name.trim()) { Toast.warn('Isi nama template.'); return; }
        if (!text.trim()) { Toast.warn('Isi pesan template.'); return; }
        Api.createTemplate({ name: name, body: text }).then(function () {
          Toast.ok('Template dibuat.');
          PageBlast.loadTemplates();
        }).catch(Toast.apiError);
      } }, 'Simpan'),
      el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { clear(box); } }, 'Batal')
    ])
  ]));
};

/* -------------------------------------------------------------- simpan -- */

function blastRecipients() {
  if (PageBlast.mode === 'manual') {
    const ta = $id('blastNumbers');
    return parseRecipientLines(ta && ta.value);
  }
  if (PageBlast.mode === 'import') return PageBlast.importRows || [];
  if (PageBlast.mode === 'api') return PageBlast.importRows || [];
  return Object.keys(PageBlast.picked).map(function (k) { return PageBlast.picked[k]; });
}

PageBlast.submit = function () {
  const device = val('blastDevice');
  if (!device) { Toast.warn('Pilih device dulu.'); return; }

  const bodies = PageBlast.tplPicked.map(function (t) { return t.body; });
  const recipients = assignTemplates(blastRecipients(), bodies, Math.random);
  if (!recipients.length) { Toast.warn('Belum ada nomor tujuan.'); return; }
  const message = bodies.length >= 2 ? bodies[0] : $id('blastMessage').value;
  if (!message.trim()) { Toast.warn('Isi pesan dulu.'); $id('blastMessage').focus(); return; }

  const unknown = unknownPlaceholders([message].concat(bodies).join(' '));
  if (unknown.length) {
    Toast.warn('Placeholder {' + unknown.join('}, {') + '} tidak diganti oleh Blast dan akan '
      + 'terkirim apa adanya. Hanya {nama} dan {nomor} yang didukung.');
    return;
  }

  const startAt = blastStartAt(val('blastDate'), blastClock(val('blastHour'), val('blastMinute')));
  if (startAt === null) { Toast.warn('Isi jam mulai, atau kosongkan tanggalnya.'); return; }

  const delay = blastDelay(val('blastDelayPreset'),
    val('blastDelayH'), val('blastDelayM'), val('blastDelayS'));
  if (delay === null) { Toast.warn('Delay tidak valid. Minimal 5 detik, maksimal 18 jam.'); return; }

  const submit = $id('blastSubmit');
  if (submit) submit.disabled = true;

  const recType = val('blastRecurrence') || 'once';
  const recDays = $all('.blastRecDay').filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; }).join(',');

  const data = {
    device_code: device,
    message: message,
    recipients: recipients,
    start_at: startAt,
    delay_min_sec: delay.min,
    delay_max_sec: delay.max,
    recurrence_type: recType,
    recurrence_days: recDays
  };
  if (val('blastName').trim()) data.name = val('blastName').trim();

  Api.createBlastCampaign(data).then(function (r) {
    Toast.ok('"' + r.name + '" dijadwalkan untuk ' + fmtNum(r.total_contacts) + ' nomor'
      + (r.skipped ? ', ' + fmtNum(r.skipped) + ' nomor dilewati (tidak valid, dobel, atau blacklist)' : '')
      + '.');
    if (Number(r.pending_upgrade_count) > 0) {
      Toast.warn('Sebagian pesan tertunda (pending) karena limit paket Free. Upgrade ke PRO untuk mengirim sisanya.');
    }
    Modal.close('modalBlast');
    PageBlast.load();
  }).catch(Toast.apiError).then(function () {
    if (submit) submit.disabled = false;
  });
};

/* -------------------------------------------------------------- detail -- */

/** Masih ada pesan yang belum terkirim dan belum dihentikan. */
function canStop(c) {
  return !!c && c.status !== 'cancelled' && (Number(c.pending_count) || 0) > 0;
}

/**
 * Hentikan blast. Server membatalkan jadwal yang belum waktunya DAN pesan
 * yang sudah di antrean tapi belum terkirim; yang sudah terkirim tidak bisa
 * ditarik dari HP penerima.
 */
PageBlast.stop = function (c) {
  confirmDialog({
    title: 'Hentikan "' + (c.name || 'blast') + '"?',
    body: el('p', { text: fmtNum(c.pending_count || 0) + ' pesan yang belum terkirim akan dibatalkan. '
      + 'Pesan yang sudah terkirim tidak bisa ditarik kembali.' }),
    okText: 'Hentikan Blast',
    danger: true
  }).then(function (yes) {
    if (!yes) return;
    Api.cancelBlastCampaign(c.id).then(function (r) {
      Toast.ok((r && r.message) || 'Blast dihentikan.');
      Modal.close('modalBlastDetail');
      PageBlast.load();
    }).catch(Toast.apiError);
  });
};

// Modal Detail refresh sendiri tiap 5 detik selama terbuka. Polling yang
// lama dihentikan dulu supaya tidak ada dua loop untuk satu modal.
PageBlast.openDetail = function (c) {
  if (PageBlast.detailStop) PageBlast.detailStop();
  const title = $id('blastDetailTitle');
  if (title) title.textContent = c.name || 'Detail';
  Modal.open('modalBlastDetail');
  PageBlast.detailPaging = { limit: 20, offset: 0 };
  PageBlast.loadDetail(c);

  let stop = null;
  stop = startPolling(function () {
    const m = $id('modalBlastDetail');
    if (!m || !m.classList.contains('open')) {
      if (stop) stop();
      return;
    }
    return refreshDetailLive(c);
  }, 5000);
  PageBlast.detailStop = stop;
};

/**
 * Isi modal Detail. Bagian yang berubah (jumlah dan tabel nomor) ada di
 * #blastDetailLive dan di-refresh berkala. Kolom WA pemilik dan isi pesan
 * dibuat sekali di sini, supaya teks yang sedang diketik tidak hilang.
 */
PageBlast.loadDetail = function (c) {
  const body = $id('blastDetailBody');
  if (!body) return;
  renderInto(body, el('div', {}, [
    el('div', { id: 'blastDetailLive' }, loadingState('Memuat...')),
    el('div', { class: 'card', style: 'padding:12px;margin-bottom:12px' }, [
      el('div', { class: 'cell-sub', text: 'Isi pesan' }),
      el('div', { text: c.message || '-', style: 'white-space:pre-wrap' })
    ]),
    el('div', { id: 'blastOwnerSlot' })
  ]));

  renderOwnerSlot();

  refreshDetailLive(c).catch(function (err) {
    const live = $id('blastDetailLive');
    if (live) renderInto(live, errorState(err, function () { PageBlast.loadDetail(c); }));
  });
};

/**
 * Ambil data kampanye terbaru dan gambar ulang bagian live modal Detail.
 * Tidak menyentuh kolom WA pemilik atau isi pesan.
 */
function refreshDetailLive(c) {
  const pg = PageBlast.detailPaging;
  return Promise.all([
    Api.blastRecipients(c.id, { limit: pg.limit, offset: pg.offset }),
    Api.blastCampaigns({ limit: 50 }),
    Api.blastRecipients(c.id, { status: 'replied', limit: 1 })
  ]).then(function (res) {
    const fresh = ((res[1] && res[1].items) || []).filter(function (x) {
      return Number(x.id) === Number(c.id);
    })[0];
    if (fresh) Object.assign(c, fresh);

    const live = $id('blastDetailLive');
    if (!live) return;
    const items = (res[0] && res[0].items) || [];
    const total = (res[0] && res[0].total) || 0;
    // Jumlah membalas dari server: halaman aktif hanya berisi sebagian nomor.
    const replied = (res[2] && res[2].total) || 0;
    const now = new Date();
    const stamp = String(now.getHours()).padStart(2, '0') + ':'
      + String(now.getMinutes()).padStart(2, '0') + ':' + String(now.getSeconds()).padStart(2, '0');
    const pager = pagerBar({
      total: total,
      limit: pg.limit,
      offset: pg.offset,
      onChange: function (p) {
        pg.limit = p.limit;
        pg.offset = p.offset;
        refreshDetailLive(c);
      }
    });

    const u = (window.App && window.App.user) || {};
    const isPro = !!(u.has_pro_access || u.subscription_tier === 'pro' || u.role === 'superadmin');
    const hasPendingUpgrade = Number(c.pending_upgrade_count) > 0
      || items.some(function (it) { return it.send_status === 'pending_upgrade'; });

    renderInto(live, el('div', {}, [
      el('div', { class: 'chips', style: 'margin-bottom:6px;align-items:center' }, [
        el('span', { class: 'badge badge-info', text: fmtNum(c.total_contacts || 0) + ' nomor' }),
        el('span', { class: 'badge badge-ok', text: fmtNum(c.sent_count || 0) + ' terkirim' }),
        el('span', { class: 'badge badge-warn', text: fmtNum(c.failed_count || 0) + ' gagal' }),
        el('span', { class: 'badge badge-muted', text: fmtNum(c.pending_count || 0) + ' menunggu' }),
        el('span', { class: 'badge badge-info', text: fmtNum(replied) + ' membalas' }),
        (hasPendingUpgrade && isPro)
          ? el('button', {
              class: 'btn btn-sm btn-primary',
              type: 'button',
              style: 'margin-left:auto',
              onclick: function () {
                const btn = this;
                btn.disabled = true;
                const req = (typeof Api.post === 'function')
                  ? Api.post('/api/v1/blast/' + encodeURIComponent(c.id) + '/release-pending', {})
                  : fetch('/api/v1/blast/' + encodeURIComponent(c.id) + '/release-pending', {
                      method: 'POST',
                      credentials: 'same-origin',
                      headers: { 'Content-Type': 'application/json' },
                      body: '{}'
                    }).then(function (resp) {
                      if (!resp.ok) throw new Error('Gagal memproses permintaan (' + resp.status + ')');
                      return resp.json();
                    });
                req.then(function () {
                  Toast.ok('Pesan tertunda berhasil dijadwalkan ulang.');
                  refreshDetailLive(c);
                }).catch(function (err) {
                  btn.disabled = false;
                  if (Toast.apiError) Toast.apiError(err);
                });
              }
            }, 'Kirim Sekarang / Jadwalkan Ulang')
          : null,
        canStop(c)
          ? el('button', { class: 'btn btn-sm btn-danger', type: 'button', style: (hasPendingUpgrade && isPro) ? '' : 'margin-left:auto',
              onclick: function () { PageBlast.stop(c); } }, 'Hentikan')
          : null
      ]),
      el('div', { class: 'cell-sub', style: 'margin-bottom:12px',
        text: 'Diperbarui otomatis · terakhir ' + stamp }),
      items.length
        ? el('div', {}, [el('div', { class: 'table-wrap' }, el('table', { class: 'table-stack' }, [
            el('thead', {}, el('tr', {}, [
              el('th', { text: 'Nomor' }),
              el('th', { text: 'Jadwal' }),
              el('th', { text: 'Status' }),
              el('th', { text: 'Balasan' }),
              el('th', { class: 'actions', text: '' })
            ])),
            el('tbody', {}, items.map(detailRow))
          ])), el('div', { id: 'blastDetailPager' }, pager)])
        : emptyState('Belum ada nomor', 'Daftar nomor kampanye ini kosong.', 'contact')
    ]));
  });
}

/** Tanpa nomor pemilik, tombol Teruskan selalu ditolak server. */
/** Nomor WA pemilik: 0812... -> 62812..., hanya angka. '' kalau bukan nomor. */
function normalizeOwnerPhone(raw) {
  let d = String(raw || '').replace(/\D/g, '');
  if (d.indexOf('0') === 0) d = '62' + d.slice(1);
  return (d.length >= 9 && d.length <= 16) ? d : '';
}

/**
 * Nomor WA pemilik sebagai dropdown. Pilihan terakhir "+ Tambah nomor baru"
 * membuka kolom isian di tempat yang sama. Kalau belum ada nomor sama sekali,
 * kolom isian langsung terbuka.
 */
function ownerPhoneRow(current, list) {
  const nums = (list || []).filter(Boolean);
  const NEW = '__new__';
  const sel = el('select', { id: 'blastOwnerSelect', 'aria-label': 'Pilih nomor WA pemilik',
    style: 'min-width:220px', onchange: function () { onOwnerSelectChange(this.value); } },
    nums.map(function (n) {
      return el('option', { value: n, text: '+' + n, selected: n === current });
    }).concat([el('option', { value: NEW, text: '+ Tambah nomor baru...', selected: !nums.length })]));

  return el('div', { style: 'margin-bottom:12px' }, [
    el('label', { for: 'blastOwnerSelect', class: 'help', text: 'WA Pemilik (tujuan balasan yang diteruskan)' }),
    el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:4px' }, [sel]),
    el('div', { id: 'blastOwnerAddRow',
      style: 'display:' + (nums.length ? 'none' : 'flex') + ';gap:8px;flex-wrap:wrap;align-items:center;margin-top:8px' }, [
      el('input', { type: 'text', id: 'blastOwnerNew', placeholder: '0812xxxxxxx', 'aria-label': 'Nomor WA pemilik baru',
        style: 'flex:1;min-width:180px',
        onkeydown: function (e) { if (e.key === 'Enter') { e.preventDefault(); addOwnerPhone(); } } }),
      el('button', { class: 'btn btn-sm btn-primary', type: 'button', onclick: addOwnerPhone }, 'Tambah & pilih'),
      nums.length
        ? el('button', { class: 'btn btn-sm', type: 'button', onclick: function () { hideOwnerAddRow(); } }, 'Batal')
        : null
    ])
  ]);
}

function onOwnerSelectChange(value) {
  if (value === '__new__') {
    const row = $id('blastOwnerAddRow');
    if (row) row.style.display = 'flex';
    const input = $id('blastOwnerNew');
    if (input) input.focus();
    return;
  }
  hideOwnerAddRow();
  selectOwnerPhone(value);
}

function hideOwnerAddRow() {
  const row = $id('blastOwnerAddRow');
  if (row) row.style.display = 'none';
  const input = $id('blastOwnerNew');
  if (input) input.value = '';
}

/** Pilih nomor yang sudah ada di daftar sebagai tujuan teruskan. */
function selectOwnerPhone(number) {
  if (!number) return;
  Api.selectBlastOwner(number)
    .then(function () { Toast.ok('Nomor pemilik dipilih: +' + number + '.'); })
    .catch(Toast.apiError);
}

/** Tambah nomor baru ke daftar, sekaligus dipilih. */
function addOwnerPhone() {
  const input = $id('blastOwnerNew');
  const n = normalizeOwnerPhone(input ? input.value : '');
  if (!n) { Toast.warn('Isi nomor WA pemilik yang valid (min. 9 angka).'); if (input) input.focus(); return; }

  Api.addBlastOwner(n)
    .then(function () {
      Toast.ok('Nomor +' + n + ' ditambahkan dan dipilih.');
      return renderOwnerSlot();
    })
    .catch(Toast.apiError);
}

/** Gambar ulang dropdown dari daftar terbaru di server. */
function renderOwnerSlot() {
  return Api.blastOwners().then(function (r) {
    const slot = $id('blastOwnerSlot');
    if (!slot) return;
    renderInto(slot, ownerPhoneRow((r && r.selected) || '', (r && r.items) || []));
  }).catch(function (err) {
    const slot = $id('blastOwnerSlot');
    if (slot) renderInto(slot, errorState(err, renderOwnerSlot));
  });
}



function detailRow(r) {
  const replied = Number(r.has_replied) === 1 || r.replied === true || Number(r.replied) === 1;
  const replyText = r.reply_text || r.last_reply_text || '';
  const forwarded = Number(r.forwarded_to_owner) === 1;
  return el('tr', {}, [
    el('td', { class: 'nowrap', 'data-label': 'Nomor' }, [
      el('div', { class: 'mono', text: r.phone || '-' }),
      r.name ? el('div', { class: 'cell-sub', text: r.name }) : null
    ]),
    el('td', { class: 'nowrap', 'data-label': 'Jadwal', text: r.send_at ? fmtShort(r.send_at) : '-' }),
    el('td', { 'data-label': 'Status' }, [
      statusBadge(r.send_status || 'pending'),
      r.send_error ? el('div', { class: 'cell-sub', text: truncate(r.send_error, 60) }) : null
    ]),
    el('td', { 'data-label': 'Balasan' }, replied
      ? el('div', {}, [
          el('div', { text: 'Membalas: ' + truncate(replyText, 80) }),
          r.first_reply_at ? el('div', { class: 'cell-sub', text: fmtShort(r.first_reply_at) }) : null
        ])
      : el('span', { class: 'cell-sub', text: 'Belum membalas' })),
    el('td', { class: 'actions', 'data-label': 'Aksi' }, replied
      ? el('button', {
          class: 'btn btn-sm', type: 'button', disabled: forwarded,
          onclick: function () {
            const btn = this;
            Api.forwardBlastFeedback(r.id).then(function () {
              Toast.ok('Balasan diteruskan ke WA pemilik.');
              btn.disabled = true;
              btn.textContent = 'Diteruskan';
            }).catch(Toast.apiError);
          }
        }, forwarded ? 'Diteruskan' : 'Teruskan')
      : null)
  ]);
}
