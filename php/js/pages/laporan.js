/* =============================================================================
   Halaman: Laporan (Export & Print Preview)
   Desain konsisten dengan design-system WA-Gateway (Fira Sans/Code, Dark Tech + Green).
   ========================================================================== */

(function () {
  'use strict';

  var MODULES = [
    { id: 'contacts', name: 'Data Kontak', icon: 'users', desc: 'Daftar nomor, nama pelanggan, prospek & kategori' },
    { id: 'messages', name: 'Riwayat Pesan', icon: 'message-square', desc: 'Riwayat pesan masuk & keluar seluruh device' },
    { id: 'schedules', name: 'Jadwal & Antrean', icon: 'clock', desc: 'Pesan terjadwal dan antrean pengiriman' },
    { id: 'blast', name: 'Broadcast Blast', icon: 'zap', desc: 'Laporan pengiriman pesan massal / broadcast' },
    { id: 'devices', name: 'Data Device', icon: 'smartphone', desc: 'Daftar nomor WhatsApp & server VPS terhubung' },
    { id: 'replies', name: 'Bot Auto Reply', icon: 'bot', desc: 'Aturan kata kunci dan respon otomatis chatbot' }
  ];

  var FILTER_OPTIONS = {
    contacts: [
      { id: 'all', name: 'Semua Field' },
      { id: 'name', name: 'Nama Kontak' },
      { id: 'phone', name: 'Nomor WhatsApp' },
      { id: 'category', name: 'Kategori' }
    ],
    messages: [
      { id: 'all', name: 'Semua Field' },
      { id: 'phone', name: 'Nomor Tujuan / Pengirim' },
      { id: 'message', name: 'Isi Pesan' },
      { id: 'status', name: 'Status (sent, pending, failed)' }
    ],
    schedules: [
      { id: 'all', name: 'Semua Field' },
      { id: 'phone', name: 'Nomor Tujuan' },
      { id: 'status', name: 'Status (pending, sent, failed)' }
    ],
    blast: [
      { id: 'all', name: 'Semua Field' },
      { id: 'name', name: 'Nama Kampanye' },
      { id: 'status', name: 'Status' }
    ],
    devices: [
      { id: 'all', name: 'Semua Field' },
      { id: 'name', name: 'Nama Device' },
      { id: 'phone', name: 'Nomor WhatsApp' },
      { id: 'status', name: 'Status Device' }
    ],
    replies: [
      { id: 'all', name: 'Semua Field' },
      { id: 'keyword', name: 'Kata Kunci (Keyword)' }
    ]
  };

  var state = {
    activeModule: 'contacts',
    previewData: null
  };

  window.PageLaporan = {
    title: 'Laporan Data',
    sub: 'Cetak dokumen laporan, pratinjau print, serta unduh spreadsheet Excel & CSV',

    async render() {
      setHeadActions(null);

      // Pastikan modul aktif valid untuk paket user (jika sebelumnya di 'replies' tapi user paket free)
      var validModules = getActiveModules();
      if (!validModules.some(function (m) { return m.id === state.activeModule; })) {
        state.activeModule = validModules[0].id;
      }

      return {
        node: el('div', { class: 'laporan-page' }, [
          // Selector Modul Tabs
          renderModuleTabs(),

          // Container Tampilan Modul
          el('div', { id: 'laporanContent', class: 'laporan-content-container' }, [
            renderModuleView(state.activeModule)
          ])
        ])
      };
    },

    mount() {},

    unmount() {
      state.previewData = null;
    }
  };

  function setModule(modId) {
    state.activeModule = modId;
    var tabs = $all('.laporan-tab-item');
    tabs.forEach(function (t) {
      if (t.getAttribute('data-mod') === modId) {
        t.classList.add('active');
      } else {
        t.classList.remove('active');
      }
    });

    var container = $id('laporanContent');
    if (container) {
      renderInto(container, renderModuleView(modId));
    }
  }

  function getActiveModules() {
    // Semua paket (Free, Pro, Lifetime) memiliki akses melihat laporan Bot Auto Reply
    return MODULES;
  }

  function renderModuleTabs() {
    var modules = getActiveModules();
    return el('div', { class: 'laporan-tabs-wrapper' }, [
      el('div', { class: 'laporan-tabs-nav' }, modules.map(function (m) {
        var isActive = m.id === state.activeModule;
        return el('button', {
          type: 'button',
          class: 'laporan-tab-item' + (isActive ? ' active' : ''),
          'data-mod': m.id,
          onclick: function () { setModule(m.id); }
        }, [
          iconSvg(m.icon, 15),
          el('span', { class: 'tab-name' }, m.name)
        ]);
      }))
    ]);
  }

  function renderModuleView(moduleId) {
    var modules = getActiveModules();
    var mod = modules.find(function (m) { return m.id === moduleId; }) || modules[0];
    if (!mod) {
      mod = MODULES[0];
      state.activeModule = mod.id;
    }
    var filters = FILTER_OPTIONS[mod.id] || [{ id: 'all', name: 'Semua Field' }];

    return el('div', { class: 'laporan-module-view animate-fadeIn' }, [
      // Banner Header Info
      el('div', { class: 'laporan-header-box' }, [
        el('div', { class: 'laporan-title-group' }, [
          el('h3', { class: 'laporan-main-title', text: mod.name }),
          el('p', { class: 'laporan-sub-title', text: 'Konfigurasi pencetakan dan ekspor data ' + mod.name + ' (' + mod.desc + ')' })
        ])
      ]),

      // GRID DUA KARTU SEJAJAR PADA DESKTOP, RESPONSIF PADA MOBILE
      el('div', { class: 'laporan-grid-cards' }, [
        
        // KARTU 1: CETAK KESELURUHAN
        el('div', { class: 'card laporan-card' }, [
          el('div', { class: 'card-head' }, [
            el('div', { class: 'card-head-title' }, [
              iconSvg('printer', 16),
              el('h4', { class: 'laporan-card-title', text: 'CETAK KESELURUHAN' })
            ]),
            el('span', { class: 'badge', text: 'Semua Baris' })
          ]),
          el('div', { class: 'card-body' }, [
            el('p', { class: 'laporan-card-desc', text: 'Mencetak dokumen resmi atau mengunduh seluruh data ' + mod.name + ' yang tersimpan di sistem tanpa batasan filter.' }),
            
            el('div', { class: 'laporan-btn-group' }, [
              el('button', {
                class: 'btn btn-primary',
                type: 'button',
                onclick: function () { triggerAction(moduleId, 'preview', false); }
              }, [
                iconSvg('eye', 15),
                'Print Preview'
              ]),
              el('button', {
                class: 'btn btn-outline',
                type: 'button',
                onclick: function () { triggerAction(moduleId, 'print', false); }
              }, [
                iconSvg('printer', 15),
                'Print Langsung'
              ]),
              el('button', {
                class: 'btn btn-excel',
                type: 'button',
                onclick: function () { triggerAction(moduleId, 'xlsx', false); }
              }, [
                iconSvg('file-spreadsheet', 15),
                'Export Excel (.xlsx)'
              ]),
              el('button', {
                class: 'btn btn-csv',
                type: 'button',
                onclick: function () { triggerAction(moduleId, 'csv', false); }
              }, [
                iconSvg('file-text', 15),
                'Export CSV (.csv)'
              ])
            ])
          ])
        ]),

        // KARTU 2: CETAK DENGAN FILTER
        el('div', { class: 'card laporan-card' }, [
          el('div', { class: 'card-head' }, [
            el('div', { class: 'card-head-title' }, [
              iconSvg('filter', 16),
              el('h4', { class: 'laporan-card-title', text: 'CETAK DENGAN FILTER' })
            ]),
            el('span', { class: 'badge badge-accent', text: 'Kustom' })
          ]),
          el('div', { class: 'card-body' }, [
            el('p', { class: 'laporan-card-desc', text: 'Tentukan kriteria penyaringan data berdasarkan kolom, kata kunci pencarian, atau rentang waktu tertentu.' }),
            
            el('div', { class: 'laporan-filter-form' }, [
              el('div', { class: 'form-grid-2' }, [
                el('div', { class: 'form-row' }, [
                  el('label', { for: 'lpFilterBy', text: 'Berdasarkan :' }),
                  el('select', { id: 'lpFilterBy' }, filters.map(function (f) {
                    return el('option', { value: f.id, text: f.name });
                  }))
                ]),
                el('div', { class: 'form-row' }, [
                  el('label', { for: 'lpFilterQuery', text: 'Pencarian :' }),
                  el('input', {
                    type: 'text',
                    id: 'lpFilterQuery',
                    placeholder: 'Ketik kata kunci...',
                    autocomplete: 'off'
                  })
                ])
              ]),

              el('div', { class: 'form-grid-2' }, [
                el('div', { class: 'form-row' }, [
                  el('label', { for: 'lpDateFrom', text: 'Dari Tanggal :' }),
                  el('input', { type: 'date', id: 'lpDateFrom' })
                ]),
                el('div', { class: 'form-row' }, [
                  el('label', { for: 'lpDateTo', text: 'Sampai Tanggal :' }),
                  el('input', { type: 'date', id: 'lpDateTo' })
                ])
              ]),

              el('div', { class: 'laporan-btn-group' }, [
                el('button', {
                  class: 'btn btn-primary',
                  type: 'button',
                  onclick: function () { triggerAction(moduleId, 'preview', true); }
                }, [
                  iconSvg('eye', 15),
                  'Print Preview'
                ]),
                el('button', {
                  class: 'btn btn-outline',
                  type: 'button',
                  onclick: function () { triggerAction(moduleId, 'print', true); }
                }, [
                  iconSvg('printer', 15),
                  'Print Langsung'
                ]),
                el('button', {
                  class: 'btn btn-excel',
                  type: 'button',
                  onclick: function () { triggerAction(moduleId, 'xlsx', true); }
                }, [
                  iconSvg('file-spreadsheet', 15),
                  'Export Excel (.xlsx)'
                ]),
                el('button', {
                  class: 'btn btn-csv',
                  type: 'button',
                  onclick: function () { triggerAction(moduleId, 'csv', true); }
                }, [
                  iconSvg('file-text', 15),
                  'Export CSV (.csv)'
                ])
              ])
            ])
          ])
        ])

      ])
    ]);
  }

  function triggerAction(moduleId, action, isFiltered) {
    var query = { type: moduleId };
    if (isFiltered) {
      var fBy = val('lpFilterBy');
      var q = val('lpFilterQuery');
      var dFrom = val('lpDateFrom');
      var dTo = val('lpDateTo');
      if (fBy && fBy !== 'all') query.filter_by = fBy;
      if (q) query.q = q;
      if (dFrom) query.date_from = dFrom;
      if (dTo) query.date_to = dTo;
    }

    if (action === 'xlsx' || action === 'csv') {
      query.format = action;
      var qStr = Object.keys(query).map(function (k) {
        return encodeURIComponent(k) + '=' + encodeURIComponent(query[k]);
      }).join('&');
      window.open('api.php/api/v1/reports/export?' + qStr, '_blank');
      return;
    }

    Toast.ok('Mengambil data laporan...');
    Api.get('/reports/data' + qs(query)).then(function (res) {
      state.previewData = res;
      if (action === 'preview') {
        openPreviewModal(res);
      } else if (action === 'print') {
        openPreviewModal(res, true);
      }
    }).catch(function (err) {
      Toast.error('Gagal mengambil data laporan: ' + (err.message || 'Error'));
    });
  }

  function openPreviewModal(reportData, autoPrint) {
    var modal = $id('modalReportPreview');
    if (!modal) {
      createPreviewModalDom();
      modal = $id('modalReportPreview');
    }

    var titleEl = $id('rpModalReportTitle');
    var dateEl = $id('rpModalReportDate');
    var countEl = $id('rpModalReportCount');
    var printArea = $id('rpModalPrintContent');

    if (titleEl) titleEl.textContent = reportData.title || 'LAPORAN DATA';
    if (dateEl) dateEl.textContent = 'Dicetak pada: ' + (new Date()).toLocaleString('id-ID');
    if (countEl) countEl.textContent = (reportData.rows ? reportData.rows.length : 0) + ' Baris Data';

    if (printArea) {
      var theadHtml = '<tr>' + (reportData.headers || []).map(function (h) {
        return '<th>' + escapeHtml(h) + '</th>';
      }).join('') + '</tr>';

      var rows = reportData.rows || [];
      var tbodyHtml = '';
      if (rows.length === 0) {
        tbodyHtml = '<tr><td colspan="' + (reportData.headers ? reportData.headers.length : 1) + '" style="text-align:center;padding:32px;color:#888;">Tidak ada data yang sesuai dengan kriteria.</td></tr>';
      } else {
        tbodyHtml = rows.map(function (row, idx) {
          return '<tr>' + row.map(function (cell, cIdx) {
            var alignClass = (cIdx === 0) ? 'text-center' : '';
            return '<td class="' + alignClass + '">' + escapeHtml(cell !== null && cell !== undefined ? String(cell) : '-') + '</td>';
          }).join('') + '</tr>';
        }).join('');
      }

      printArea.innerHTML =
        '<div class="print-document-sheet">' +
          '<div class="print-header-kemenag">' +
            '<div class="print-logo-box"><div class="print-brand-badge">WA</div></div>' +
            '<div class="print-header-text">' +
              '<h2 class="print-org-name">WA-BLAST ENTERPRISE SYSTEM</h2>' +
              '<h1 class="print-doc-title">' + escapeHtml(reportData.title || 'LAPORAN DATA') + '</h1>' +
              '<p class="print-doc-meta">Tanggal: ' + (new Date()).toLocaleDateString('id-ID', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) + ' | Jam: ' + (new Date()).toLocaleTimeString('id-ID') + ' WIB</p>' +
            '</div>' +
            '<div class="print-logo-box right"><span class="print-qr-mock">SYSTEM VERIFIED</span></div>' +
          '</div>' +
          '<div class="print-divider"></div>' +
          '<div class="table-responsive-print">' +
            '<table class="print-table">' +
              '<thead>' + theadHtml + '</thead>' +
              '<tbody>' + tbodyHtml + '</tbody>' +
            '</table>' +
          '</div>' +
          '<div class="print-footer-sheet">' +
            '<div class="print-footer-left">' +
              '<span>Dicetak otomatis secara sah oleh Sistem WA-Blast</span>' +
            '</div>' +
            '<div class="print-footer-right">' +
              '<span>Total: ' + (reportData.rows ? reportData.rows.length : 0) + ' data</span>' +
            '</div>' +
          '</div>' +
        '</div>';
    }

    Modal.open('modalReportPreview');

    if (autoPrint) {
      setTimeout(function () {
        window.print();
      }, 350);
    }
  }

  function createPreviewModalDom() {
    var div = document.createElement('div');
    div.className = 'modal-overlay';
    div.id = 'modalReportPreview';
    div.innerHTML =
      '<div class="modal modal-xl modal-print-preview">' +
        '<div class="modal-head">' +
          '<div>' +
            '<h3 id="rpModalReportTitle">Pratinjau Dokumen Cetak</h3>' +
            '<div class="text-muted small" id="rpModalReportDate"></div>' +
          '</div>' +
          '<div class="modal-head-tools">' +
            '<span class="badge badge-accent" id="rpModalReportCount">0 Baris Data</span>' +
          '</div>' +
        '</div>' +
        '<div class="modal-body modal-preview-scroll" id="rpModalPrintContent">' +
        '</div>' +
        '<div class="modal-foot modal-foot-preview">' +
          '<button class="btn btn-secondary" type="button" data-close="modalReportPreview">Tutup Pratinjau</button>' +
          '<button class="btn btn-primary" type="button" onclick="window.print()">' +
            iconSvg('printer', 15).outerHTML +
            'Cetak Sekarang (Print)' +
          '</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(div);
    wireModalDismiss(div);
  }

  function iconSvg(name, size) {
    size = size || 16;
    if (name === 'eye') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'btn-icon-svg' }, [
        el('path', { d: 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z' }),
        el('circle', { cx: '12', cy: '12', r: '3' })
      ]);
    }
    if (name === 'printer') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'btn-icon-svg' }, [
        el('polyline', { points: '6 9 6 2 18 2 18 9' }),
        el('path', { d: 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2' }),
        el('rect', { x: '6', y: '14', width: '12', height: '8' })
      ]);
    }
    if (name === 'file-spreadsheet') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'btn-icon-svg' }, [
        el('path', { d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' }),
        el('polyline', { points: '14 2 14 8 20 8' }),
        el('line', { x1: '8', y1: '13', x2: '16', y2: '13' }),
        el('line', { x1: '8', y1: '17', x2: '16', y2: '17' }),
        el('polyline', { points: '10 9 9 9 8 9' })
      ]);
    }
    if (name === 'file-text') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'btn-icon-svg' }, [
        el('path', { d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' }),
        el('polyline', { points: '14 2 14 8 20 8' }),
        el('line', { x1: '16', y1: '13', x2: '8', y2: '13' }),
        el('line', { x1: '16', y1: '17', x2: '8', y2: '17' })
      ]);
    }
    if (name === 'filter') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'btn-icon-svg' }, [
        el('polygon', { points: '22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3' })
      ]);
    }
    if (name === 'users') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'tab-icon-svg' }, [
        el('path', { d: 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2' }),
        el('circle', { cx: '9', cy: '7', r: '4' }),
        el('path', { d: 'M23 21v-2a4 4 0 0 0-3-3.87' }),
        el('path', { d: 'M16 3.13a4 4 0 0 1 0 7.75' })
      ]);
    }
    if (name === 'message-square') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'tab-icon-svg' }, [
        el('path', { d: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z' })
      ]);
    }
    if (name === 'clock') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'tab-icon-svg' }, [
        el('circle', { cx: '12', cy: '12', r: '10' }),
        el('polyline', { points: '12 6 12 12 16 14' })
      ]);
    }
    if (name === 'zap') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'tab-icon-svg' }, [
        el('polygon', { points: '13 2 3 14 12 14 11 22 21 10 12 10 13 2' })
      ]);
    }
    if (name === 'smartphone') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'tab-icon-svg' }, [
        el('rect', { x: '5', y: '2', width: '14', height: '20', rx: '2', ry: '2' }),
        el('line', { x1: '12', y1: '18', x2: '12.01', y2: '18' })
      ]);
    }
    if (name === 'bot') {
      return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'tab-icon-svg' }, [
        el('rect', { x: '3', y: '11', width: '18', height: '10', rx: '2' }),
        el('circle', { cx: '12', cy: '5', r: '2' }),
        el('path', { d: 'M12 7v4M8 16h.01M16 16h.01' })
      ]);
    }
    return el('span');
  }

  function escapeHtml(str) {
    if (!str) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

})();
