/* =============================================================================
   Halaman: WA Schedule

   "085234567890, pesan apa, kapan" - plus pengaturan jarak waktu antar
   pesan supaya tidak terdeteksi bot.

   Alur di halaman ini:
     1. pilih device
     2. pilih file .xlsx (atau .csv/.tsv) ATAU tempel teks
     3. atur jarak antar pesan
     4. Preview  -> endpoint /schedules/preview (TIDAK menulis apa pun)
     5. Simpan   -> endpoint /schedules/import

   Kenapa preview terpisah, bukan langsung simpan: import bisa menyentuh
   ratusan baris sekaligus. Kalau file-nya salah kolom atau salah waktu,
   user harus tahu SEBELUM ada yang tersimpan - membatalkan 300 pesan yang
   sudah dijadwalkan jauh lebih merepotkan daripada satu klik preview.

   Dua jalur baca. File .xlsx dibaca sebagai base64 dan dikirim apa adanya:
   .xlsx itu ZIP berisi XML, dan tidak ada library ZIP/XML di browser, jadi
   tidak bisa di-parse di sini - preview-nya dihitung server. File
   CSV/TSV dan teks yang ditempel tetap di-parse di browser supaya pratinjau
   tidak perlu bolak-balik ke server. Ada tombol unduh template supaya user
   tidak perlu menebak nama kolom.
   ========================================================================== */

/**
 * Pindah mode input.
 *
 * Sumber yang ditinggali DIKOSONGKAN, bukan disembunyikan saja. Kalau
 * tidak, memilih "Manual" setelah mengunggah file akan membuat operator
 * lupa bahwa file lama masih tersimpan - dan preview berikutnya bisa
 * membaca sumber yang salah.
 *
 * @param {'file'|'manual'} mode
 * @param {object} hal PageJadwal
 */
function setInputMode(mode, hal) {
  hal.inputMode = mode;

  const file = $id('schedFileWrap');
  const manual = $id('schedPasteWrap');
  if (file) file.style.display = mode === 'file' ? '' : 'none';
  if (manual) manual.style.display = mode === 'manual' ? '' : 'none';

  const btnFile = $id('inputModeFile');
  const btnManual = $id('inputModeManual');
  if (btnFile) btnFile.classList.toggle('is-active', mode === 'file');
  if (btnManual) btnManual.classList.toggle('is-active', mode === 'manual');

  if (mode === 'manual') {
    hal.pickedFile = null;
    const input = $id('schedFile');
    if (input) input.value = '';
    const box = $id('schedFileNote');
    if (box) renderInto(box, el('div', { class: 'help' }, 'Mode manual aktif.'));
  } else {
    const ta = $id('schedPaste');
    if (ta) ta.value = '';
  }

  // Draft hasil preview lama tidak boleh dipakai lagi: isinya dihitung
  // dari sumber input yang sekarang sudah tidak berlaku.
  hal.draft = null;
  if (typeof lockSaveButton === 'function') lockSaveButton(false);
  const prev = $id('schedPreview');
  if (prev) renderInto(prev, el('div', { class: 'help' },
    'Mode input diganti. Periksa file lagi untuk melihat pratinjau yang benar.'));
}

/** Nama bulan dalam Bahasa Indonesia, indeks 1-12. */
const BULAN_NAMA = [
  '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

/**
 * Berapa hari dalam satu bulan.
 *
 * Dipakai untuk memvalidasi tanggal sebelum dikirim. Tanpa ini,
 * strtotime('2026-02-31') tidak menolak - dia menggeser ke 3 Maret, dan
 * jadwal meleset tanpa operator diberi tahu.
 *
 * Aturan kabisat lengkap: habis dibagi 4 TAPI habis dibagi 100 harus
 * dibagi 400. 1900 dan 2100 bukan tahun kabisat; 2000 adalah.
 *
 * @param {number} tahun 2026
 * @param {number} bulan 1-12
 * @returns {number}
 */
function hariDalamBulan(tahun, bulan) {
  const hari = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
  if (bulan !== 2) return hari[bulan - 1];

  const kabisat = (tahun % 4 === 0 && tahun % 100 !== 0) || tahun % 400 === 0;
  return kabisat ? 29 : 28;
}

/** Padatkan ke dua digit: 2 -> "02", 14 -> "14". */
function duaDigit(n) {
  return String(n).padStart(2, '0');
}

/**
 * Bangun start_at "Y-m-d H:i" dari lima dropdown.
 *
 * Semua lima WAJIB terisi. Kalau hanya tanggal, strtotime('2026-10-14')
 * memakai jam SEKARANG - jadi jadwal bisa terkirim hari ini saat operator
 * mengira belum diisi berarti "nanti".
 *
 * @returns {string} '' kalau ada yang kosong atau tanggalnya tidak ada
 */
function gabungTanggalMulai() {
  const d = Number(val('schedDay'));
  const bln = Number(val('schedMonth'));
  const thn = Number(val('schedYear'));
  const jam = val('schedHour');
  const mnt = val('schedMinute');

  if (!d || !bln || !thn || jam === '' || jam === null || jam === undefined
      || mnt === '' || mnt === null || mnt === undefined) {
    return '';
  }

  if (d < 1 || d > hariDalamBulan(thn, bln)) return '';

  return thn + '-' + duaDigit(bln) + '-' + duaDigit(d)
    + ' ' + duaDigit(jam) + ':' + duaDigit(mnt);
}

/** Opsi angka 0..n, dengan pilihan kosong di depan. */
function opsiAngka(dari, sampai, pad) {
  const out = [el('option', { value: '', text: '-' })];
  for (let i = dari; i <= sampai; i++) {
    const v = String(i);
    out.push(el('option', {
      value: pad ? duaDigit(i) : v,
      text: pad ? v : v
    }));
  }
  return out;
}

/**
 * Isi dropdown dengan waktu sekarang.
 *
 * `now` hanya dipakai test. Sengaja memakai komponen getFullYear/getMonth/
 * getDate dan bukan toISOString(): toISOString() selalu UTC, jadi di zona
 * WIB hasilnya bisa tertanggal sehari dan satu jam lebih mundur dari yang
 * terlihat di layar operator.
 *
 * @param {Date} [now]
 * @returns {string} "Y-m-d H:i" yang terisi
 */
function isiTanggalMulaiSekarang(now) {
  const d = now || new Date();
  const tahun = d.getFullYear();
  const bulan = d.getMonth() + 1;

  const isi = {
    schedDay: String(d.getDate()),
    schedMonth: String(bulan),
    schedYear: String(tahun),
    schedHour: duaDigit(d.getHours()),
    schedMinute: duaDigit(d.getMinutes()),
  };

  Object.keys(isi).forEach(function (id) {
    const n = $id(id);
    if (n) n.value = isi[id];
  });

  return gabungTanggalMulai();
}

/**
 * Sesuaikan daftar hari dengan bulan dan tahun yang dipilih.
 *
 * Dipanggil setiap kali bulan/tahun berubah. Tanpa ini, operator bisa
 * memilih 31 lalu|Februari - dan yang terkirim bukan tanggal yang mereka
 * klik.
 */
function sesuaikanHariDalamBulan() {
  const selHari = $id('schedDay');
  if (!selHari) return;

  const bln = Number(val('schedMonth'));
  const thn = Number(val('schedYear')) || new Date().getFullYear();
  if (!bln) return;

  const maks = hariDalamBulan(thn, bln);
  const lama = selHari.value;

  // Keep the placeholder option, replace the rest.
  selHari.replaceChildren.apply(selHari, opsiAngka(1, maks, true));

  // Nilai lama dipertahankan kalau masih valid (memilih bulan lain tidak
  // boleh menghapus tanggal yang sudah diketik).
  if (lama && Number(lama) <= maks) selHari.value = lama;
  else if (Number(lama) > maks) selHari.value = String(maks);
}

/**
 * Opsi untuk dropdown template di form WA Schedule.
 *
 * Bentuk respons picker adalah {items: [...]}, BUKAN array langsung.
 * Api.request() hanya membongkar envelope {success, data}, jadi yang sampai
 * ke sini tetap objek - menulis (templates || []).map(...) melempar
 * "templates.map is not a function" dan seluruh halaman gagal render,
 * bukan cuma dropdownnya yang kosong.
 *
 * Function ini diuji langsung di scheduleTemplate.test.js karena itu
 * bentuk respons yang paling sering berubah diam-diam.
 *
 * @param {{items?: Array}|Array|null} payload
 * @returns {Array} daftar anak <option>
 */
function templateOptions(payload) {
  const daftar = payload && Array.isArray(payload.items)
    ? payload.items
    : (Array.isArray(payload) ? payload : []);

  return [el('option', { value: '', text: 'Pakai kolom PESAN dari file' })]
    .concat(daftar
      // Template tanpa id harus DILEWATI, bukan dibuatkan option dengan
      // value "undefined". Value itu terkirim ke server sebagai id, dan
      // operator akan mendapat penolakan yang tidak menjelaskan apa pun.
      .filter(function (t) { return t && t.id !== undefined && t.id !== null && t.id !== ''; })
      .map(function (t) {
        return el('option', { value: String(t.id), text: String(t.name || '(tanpa nama)') });
      }));
}

const PageJadwal = {
  title: 'WA Schedule',
  sub: 'Jadwalkan pesan dari file Excel, dikirim nanti dengan jeda aman',

  filters: { device_code: '', status: 'pending', limit: 50, offset: 0 },

  /** File yang sudah dibaca, siap dikirim ke server. */
  draft: null,

  /**
   * Sumber input yang sedang dipakai: 'file' atau 'manual'.
   *
   * Dulu keduanya ditumpuk dalam satu form dan operator harus memilih salah
   * satu. Masalahnya memilih file MENGHAPUS isi textarea tanpa pemberitahuan,
   * dan sebaliknya - jadi operator bisa mengira datanya masih utuh padahal
   * yang terkirim yang lain. Sekarang keduanya mode yang eksplisit.
   *
   * Di sini, BUKAN sebagai baris di atas:: PageJadwal belum ada saat
   * baris top-level dieksekusi.
   */
  inputMode: 'file',

  /**
   * File .xlsx yang dipilih, sudah jadi base64.
   *
   * Dipisah dari draft karena isinya tidak pernah sampai ke operator: yang
   * tampil di pratinjau selalu hasil hitungan server, bukan baris yang
   * dikira browser.
   *
   * WAJIB di-reset setiap kali operator memilih file baru. Kalau tidak,
   * file lama ikut terkirim saat operator mengosongkan textarea lalu mengetik
   * data baru - dan yang terkirim bukan yang terlihat di layar.
   */
  pickedFile: null,

  async render() {
    const [devices, stats, settings, templates] = await Promise.all([
      loadDevices(true),
      Api.scheduleStats().catch(function () { return {}; }),
      Api.settings().catch(function () { return {}; }),
      // Template dipakai sebagai isi SEMUA baris yang pesannya kosong, jadi
      // file yang isinya kolom nomor saja jadi bisa dipakai.
      //
      // Endpoint picker hanya mengirim id + nama, bukan isi template. Itu
      // disengaja: seluruh isi template milik semua user tidak ikut ter-
      // download ke browser hanya karena daftar ini dibuka.
      Api.templatePicker().catch(function () { return { items: [] }; })
    ]);

    const tplSel = el('select', { id: 'schedTemplate' }, templateOptions(templates));

    const sel = el('select', { id: 'schedDevice' });
    if (!devices.length) {
      sel.appendChild(el('option', { value: '', text: 'Tidak ada device' }));
    } else {
      devices.forEach(function (d) {
        sel.appendChild(el('option', {
          value: d.device_code,
          text: d.name + ' (' + (d.pretty_phone || d.device_code) + ')'
        }));
      });
    }

    const gapMin = el('input', {
      type: 'number', id: 'schedGapMin', min: '1', max: '3600',
      value: String(settings.SCHEDULE_GAP_MIN_SEC || 30)
    });
    const gapMax = el('input', {
      type: 'number', id: 'schedGapMax', min: '1', max: '3600',
      value: String(settings.SCHEDULE_GAP_MAX_SEC || 90)
    });

    const fileInput = el('input', {
      type: 'file', id: 'schedFile',
      accept: '.xlsx,.xls,.csv,.tsv,.txt,'
        + 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,'
        + 'text/csv,text/plain',
      onchange: readPickedFile
    });

    // Tanggal mulai SATU KALI untuk seluruh file. Kalau file punya kolom
    // tanggal sendiri, kolom itu yang dipakai. Kalau tidak, semua baris
    // dihitung dari titik ini memakai jarak antar pesan.
    //
    // Lima dropdown, bukan satu field teks.
    //
    // Field teksnya jadi tempat salah ketik yang paling sering: formatnya
    // beda sendiri dari yang server/file pakai, dan tidak ada yang
    // mengarahkan. Operator juga harus tahu bulan ke berapa -
    // "10" bisa berarti Oktober atau November tergantung localize.
    const tahunSekarang = new Date().getFullYear();

    const selHari = el('select', { id: 'schedDay', onchange: sesuaikanHariDalamBulan },
      opsiAngka(1, hariDalamBulan(tahunSekarang, 10)));

    const selBulan = el('select', { id: 'schedMonth', onchange: sesuaikanHariDalamBulan },
      [el('option', { value: '', text: '-' })].concat(BULAN_NAMA.slice(1)
        .map(function (nama, i) {
          return el('option', { value: String(i + 1), text: nama });
        })));

    const selTahun = el('select', { id: 'schedYear', onchange: sesuaikanHariDalamBulan },
      [el('option', { value: '', text: '-' })].concat(
        opsiAngka(tahunSekarang - 2, tahunSekarang + 5).slice(1)));

    const selJam = el('select', { id: 'schedHour' }, opsiAngka(0, 23, true));
    const selMenit = el('select', { id: 'schedMinute' }, opsiAngka(0, 59, true));

    const node = el('div', {}, [
      /* ---- ringkasan ---- */
      el('div', { class: 'grid grid-5', style: 'margin-bottom:18px', id: 'jadwalStats' },
        jadwalStatBoxes(stats)),

      /* ---- import ---- */
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Jadwalkan dari File' }),
            el('div', { class: 'sub', text: 'Jadwalkan pesan ke banyak nomor sekaligus, dikirim nanti dengan jeda aman.' })
          ]),
          el('div', { class: 'spacer' }),
          el('button', {
            class: 'btn btn-sm', type: 'button', onclick: downloadTemplate
          }, [icon('download', 13), 'Unduh Template'])
        ]),

        el('div', { class: 'form-row' }, [
          el('label', { text: 'Device *' }),
          sel,
          el('div', { class: 'help', text: 'Device yang dipakai untuk mengirim semua pesan dari file ini.' })
        ]),

        el('div', { class: 'form-grid' }, [
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Jarak Minimum (detik) *' }),
            gapMin
          ]),
          el('div', { class: 'form-row' }, [
            el('label', { text: 'Jarak Maksimum (detik) *' }),
            gapMax
          ])
        ]),
        el('div', { class: 'help', style: 'margin-top:-6px;margin-bottom:14px' },
          'Jarak antar pesan dipakai Node.js saat waktunya tiba. Jarak 0 berarti ' +
          'semua pesan keluar beruntun - itu pola paling cepat membuat nomor kena ban.'),

        el('div', { class: 'form-row' }, [
          el('label', { text: 'Tanggal Mulai' }),
          el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, [
            selHari, selBulan, selTahun, selJam, selMenit,
            el('button', {
              class: 'btn btn-sm', type: 'button', onclick: function () { isiTanggalMulaiSekarang(); }
            }, [icon('schedule', 13), 'Sekarang'])
          ]),
          el('div', { class: 'help' },
            'Isi kalau file tidak punya kolom tanggal/jam. Semua pesan dikirim '
            + 'mulai dari waktu ini, lalu berikutnya dijaraki di atas. Kalau '
            + 'file sudah punya kolom tanggal, kolom itu yang dipakai dan '
            + 'isian ini diabaikan.')
        ]),

        el('div', { class: 'form-row' }, [
          el('label', { text: 'Pesan (opsional)' }),
          tplSel,
          el('div', { class: 'help' },
            'Pilih template kalau semua nomor harus dapat pesan yang sama. '
            + 'Baris yang sudah punya pesan sendiri di file tetap memakai '
            + 'pesan itu - template hanya mengisi yang kosong. Kalau dipilih, '
            + 'file boleh cuma punya kolom nomor. Template untuk jadwal tidak '
            + 'boleh pakai placeholder seperti {nama}, karena tidak ada data '
            + 'per penerima di jadwal.')
        ]),

        el('div', { class: 'form-row' }, [
          el('label', { text: 'Sumber Data' }),
          el('div', { class: 'seg' }, [
            el('button', {
              type: 'button', class: 'seg-btn is-active', id: 'inputModeFile',
              onclick: function () { setInputMode('file', PageJadwal); }
            }, 'Upload File'),
            el('button', {
              type: 'button', class: 'seg-btn', id: 'inputModeManual',
              onclick: function () { setInputMode('manual', PageJadwal); }
            }, 'Isi Manual')
          ]),
          el('div', { class: 'help',
            text: 'Dua mode terpisah. Berpindah mode menghapus isi mode '
              + 'sebelumnya supaya tidak ada data lama yang ikut terkirim '
              + 'tanpa terlihat.' })
        ]),

        el('div', { class: 'form-row', id: 'schedFileWrap' }, [
          el('label', { text: 'File (.xlsx / .csv)' }),
          fileInput,
          el('div', { id: 'schedFileNote' }, [
            el('div', { class: 'help' },
              'Pilih file .xlsx langsung dari Excel. File CSV/TSV dan '
              + 'salin-tempel dari Excel tetap bisa dipakai.'),
            el('div', { class: 'help', style: 'margin-top:4px' },
              'Saran: format kolom nomor dan tanggal sebagai Teks di Excel '
              + '(Format Cells > Text). Kalau tidak, Excel menyimpan keduanya '
              + 'sebagai angka dan tanggal bisa terbaca sebagai angka serial.')
          ])
        ]),

        el('div', { class: 'form-row', id: 'schedPasteWrap', style: 'display:none' }, [
          el('label', { text: 'Data Manual' }),
          el('textarea', {
            id: 'schedPaste', style: 'min-height:140px',
            placeholder: '081234567890\n081298765432'
          }),
          el('div', { class: 'help' },
            'Satu nomor per baris. Kalau "Pesan (opsional)" di atas dikosongkan, '
            + 'satu baris berisi dua kolom: nomor, lalu pesan. Kalau template '
            + 'dipilih, kolom pesan boleh tidak ada dan otomatis terisi dari '
            + 'template. Baris yang dipisah tab juga terbaca, jadi menyalin '
            + 'langsung dari Excel tetap bisa.')
        ]),

        el('div', { class: 'chips' }, [
          el('button', {
            class: 'btn', type: 'button', onclick: previewImport
          }, [icon('search', 14), 'Periksa File (Preview)']),
          el('button', {
            class: 'btn btn-primary', type: 'button', onclick: saveImport, id: 'schedSaveBtn'
          }, [icon('check', 14), 'Simpan Jadwal'])
        ]),

        el('div', { id: 'schedPreview', style: 'margin-top:16px' }),
        el('div', { class: 'help', style: 'margin-top:10px' },
          'Simpan baru aktif setelah preview berhasil - ini mencegah file salah kolom ' +
          'langsung menjadwalkan ratusan pesan.')
      ]),

      /* ---- daftar ---- */
      el('div', { class: 'card' }, [
        el('div', { class: 'card-head' }, [
          el('div', {}, [
            el('h3', { text: 'Jadwal Terjadwal' }),
            el('div', { class: 'sub', text: 'Node.js memindahkan pesan ke antrean saat waktunya tiba' })
          ]),
          el('div', { class: 'spacer' }),
          el('button', {
            class: 'btn btn-sm', type: 'button', onclick: function () { PageJadwal.load(); }
          }, [icon('refresh', 14), 'Refresh'])
        ]),
        el('div', { class: 'toolbar' }, [
          el('div', { style: 'min-width:150px' }, [
            el('label', { text: 'Status' }),
            el('select', {
              onchange: function () {
                PageJadwal.filters.status = this.value;
                PageJadwal.filters.offset = 0;
                PageJadwal.load();
              }
            }, [
              el('option', { value: 'pending', text: 'Menunggu' }),
              el('option', { value: 'queued', text: 'Masuk antrean' }),
              el('option', { value: 'sent', text: 'Terkirim' }),
              el('option', { value: 'failed', text: 'Gagal' }),
              el('option', { value: 'cancelled', text: 'Dibatalkan' }),
              el('option', { value: '', text: 'Semua status' })
            ])
          ]),
          el('div', { style: 'min-width:200px' }, [
            el('label', { text: 'Device' }),
            el('select', {
              onchange: function () {
                PageJadwal.filters.device_code = this.value;
                PageJadwal.filters.offset = 0;
                PageJadwal.load();
              }
            }, [el('option', { value: '', text: 'Semua device' })]
              .concat(devices.map(function (d) {
                return el('option', { value: d.device_code, text: d.name });
              })))
          ])
        ]),
        el('div', { id: 'jadwalTable' }, loadingState('Memuat jadwal...'))
      ])
    ]);

    // Initial load di mount(), bukan render(): node belum ada di DOM.
    return {
      node: node,
      mount: function () {
        // Mode input disinkronkan dari render(), supaya wadah yang
        // disembunyikan sesuai tombol yang aktif. Dilakukan lewat mount
        // karena node baru masuk DOM di sini.
        setInputMode(PageJadwal.inputMode, PageJadwal);

        PageJadwal.load();

        return startPolling(function () {
          if (document.hidden) throw new Error('skip');
          return PageJadwal.load(true);
        }, 15000);
      }
    };
  },

  load: function (silent) {
    const box = $id('jadwalTable');
    if (!box) return Promise.resolve();
    if (!silent) renderInto(box, loadingState('Memuat jadwal...'));

    return Api.schedules(PageJadwal.filters).then(function (r) {
      const items = (r && r.items) || [];

      Api.scheduleStats().then(function (s) {
        const box2 = $id('jadwalStats');
        if (box2) {
          clear(box2);
          jadwalStatBoxes(s).forEach(function (n) { box2.appendChild(n); });
        }
      });

      if (!items.length) {
        renderInto(box, emptyState('Belum ada jadwal',
          'Import file di atas, atau jadwalkan satu pesan manual.', 'schedule'));
        return;
      }

      renderInto(box, el('div', {}, [
        el('div', { class: 'table-wrap' }, [
          el('table', {}, [
            el('thead', {}, [
              el('tr', {}, [
                el('th', { class: 'nowrap', text: 'Dikirim' }),
                el('th', { text: 'Tujuan' }),
                el('th', { text: 'Isi' }),
                el('th', { class: 'nowrap', text: 'Jarak' }),
                el('th', { class: 'nowrap', text: 'Status' }),
                el('th', { class: 'nowrap', text: '' })
              ])
            ]),
            el('tbody', {}, items.map(jadwalRow))
          ])
        ]),
        jadwalPagination(r)
      ]));
    }).catch(function (err) {
      if (!silent) {
        renderInto(box, errorState(err, function () { PageJadwal.load(); }));
      }
    });
  }
};

function jadwalStatBoxes(s) {
  return [
    miniStat('Menunggu', s.pending || 0),
    miniStat('Masuk Antrean', s.queued || 0),
    miniStat('Siap Kirim', s.due_now || 0),
    miniStat('Terkirim', s.sent || 0, '', 'accent'),
    miniStat('Gagal', s.failed || 0, '', (s.failed || 0) > 0 ? 'danger' : '')
  ];
}

function jadwalRow(item) {
  const canEdit = item.status === 'pending';

  return el('tr', {}, [
    el('td', { class: 'nowrap' }, [
      el('div', { text: fmtDateTime(item.scheduled_at) }),
      el('div', { class: 'cell-sub', text: fmtAgo(item.scheduled_at) })
    ]),
    el('td', {}, [
      el('div', { class: 'mono', text: Sheet.prettyPhone(item.target_phone) }),
      el('div', { class: 'cell-sub mono', text: item.device_code })
    ]),
    el('td', {}, [
      el('div', { style: 'white-space:pre-wrap;word-break:break-word',
        text: truncate(item.text || '(kosong)', 110) }),
      item.error ? el('div', { class: 'cell-sub', style: 'color:var(--danger)',
        text: truncate(item.error, 70) }) : null
    ]),
    el('td', { class: 'nowrap' }, [
      el('div', { class: 'cell-sub',
        text: fmtNum(item.delay_min_sec || 0) + '-' + fmtNum(item.delay_max_sec || 0) + 's' })
    ]),
    el('td', { class: 'nowrap' }, [
      // 'pending' di tabel jadwal berarti "menunggu jadwalnya tiba", bukan
      // "menunggu worker". Labelnya dibuat berbeda supaya tidak tertukar
      // dengan status antrean.
      statusBadge(item.status === 'pending' ? 'waiting' : item.status)
    ]),
    el('td', { class: 'nowrap' }, [
      canEdit ? el('button', {
        class: 'btn btn-sm', type: 'button',
        title: 'Batalkan jadwal',
        onclick: function () { cancelOne(item.id); }
      }, [icon('x', 13), 'Batal']) : el('span', { class: 'cell-sub', text: '-' })
    ])
  ]);
}

function jadwalPagination(r) {
  const f = PageJadwal.filters;
  const pages = Math.max(1, Math.ceil((r.total || 0) / f.limit));
  const page = Math.floor(f.offset / f.limit) + 1;

  return el('div', { class: 'pagination' }, [
    el('button', {
      class: 'btn btn-sm', type: 'button', disabled: f.offset === 0,
      onclick: function () { f.offset = Math.max(0, f.offset - f.limit); PageJadwal.load(); }
    }, [svgArrow('left', 13), 'Sebelumnya']),
    el('span', { text: 'Halaman ' + page + ' dari ' + pages + ' · total ' + fmtNum(r.total || 0) }),
    el('button', {
      class: 'btn btn-sm', type: 'button', disabled: f.offset + f.limit >= (r.total || 0),
      onclick: function () { f.offset = f.offset + f.limit; PageJadwal.load(); }
    }, [svgArrow('right', 13), 'Berikutnya'])
  ]);
}

/* ------------------------------------------------------------------ import */

/** Pesan error pertama dari ApiError, enak dibaca untuk user. */
function importErrorText(err) {
  if (!err) return 'Gagal memproses file.';
  if (err.fieldText) {
    const t = err.fieldText('file');
    if (t) return t;
  }
  return err.message || 'Gagal memproses file.';
}

/**
 * Baca file yang dipilih.
 *
 * Dua jalur, dan pilihannya menentukan sisanya:
 *
 *   .xlsx -> base64, dikirim apa adanya ke server. Tidak ada parsing di
 *            browser: .xlsx itu ZIP berisi XML, dan tidak ada library ZIP/XML
 *            di sisi browser. Preview-nya dihitung server.
 *   lainnya -> teks, di-parse di browser supaya preview-nya tidak perlu
 *            round-trip. Ini jalur CSV/TSV dan paste dari Excel.
 */
function readPickedFile() {
  const input = $id('schedFile');
  if (!input || !input.files || !input.files[0]) return;

  const file = input.files[0];

  if (/\.xlsx?$/i.test(file.name)) {
    readAsBase64(file);
    return;
  }

  const reader = new FileReader();

  reader.onload = function (e) {
    const text = String(e.target.result || '');
    $id('schedPaste').value = text;
    PageJadwal.pickedFile = null;
    PageJadwal.draft = null;
    renderInto($id('schedPreview'), el('div', { class: 'help' },
      'File terbaca (' + fmtNum(file.size) + ' byte). Klik "Periksa File" untuk melihat hasilnya.'));
    lockSaveButton(false);
  };

  reader.onerror = function () {
    Toast.error('Gagal membaca file.');
  };

  reader.readAsText(file);
}

/**
 * Baca file .xlsx sebagai base64.
 *
 * readAsDataURL memberi "data:<mime>;base64,<isi>" - bagian setelah koma
 * adalah base64 yang bisa langsung dikirim. Isi file tidak boleh diubah
 * sedikit pun: satu byte yang berubah membuat ZIP-nya tidak valid.
 */
function readAsBase64(file) {
  const reader = new FileReader();

  reader.onload = function (e) {
    const dataUrl = String(e.target.result || '');
    const comma = dataUrl.indexOf(',');
    const base64 = comma >= 0 ? dataUrl.slice(comma + 1) : '';

    if (!base64) {
      Toast.error('Gagal membaca file .xlsx. Coba simpan ulang filenya.');
      PageJadwal.pickedFile = null;
      return;
    }

    PageJadwal.pickedFile = { name: file.name, base64: base64, isXlsx: true };
    $id('schedPaste').value = '';
    PageJadwal.draft = null;
    lockSaveButton(false);
    renderInto($id('schedPreview'), el('div', { class: 'help' },
      'File .xlsx terbaca (' + fmtNum(file.size) + ' byte). '
      + 'Klik "Periksa File" untuk melihat hasilnya.'));
  };

  reader.onerror = function () {
    PageJadwal.pickedFile = null;
    Toast.error('Gagal membaca file .xlsx. Coba simpan ulang filenya.');
  };

  reader.readAsDataURL(file);
}

/** Aktifkan/nonaktifkan tombol Simpan sesuai ada tidaknya draft. */
function lockSaveButton(locked) {
  const btn = $id('schedSaveBtn');
  if (btn) btn.disabled = !!locked;
}

/**
 * Hitung payload import dari input user (file .xlsx, file teks, atau tempel).
 *
 * @returns {{ok:boolean, payload:?object, error:string}}
 */
function buildImportPayload() {
  const device = val('schedDevice');
  if (!device) return { ok: false, payload: null, error: 'Pilih device dulu.' };

  const startAt = gabungTanggalMulai();
  const templateId = val('schedTemplate') || '';

  // --- Jalur .xlsx -----------------------------------------------------
  if (PageJadwal.pickedFile) {
    // Browser tidak tahu apakah file ini punya kolom tanggal - parsing-nya
    // di server. Jadi operator harus selalu mengisi "Tanggal Mulai" untuk
    // jalur ini; kalau ternyata file-nya punya kolom tanggal sendiri,
    // server yang mengabaikannya.
    if (!startAt) {
      return {
        ok: false, payload: null,
        error: 'Isi "Tanggal Mulai". Kalau file .xlsx-nya sudah punya kolom '
          + 'tanggal/jam, kolom itu yang dipakai dan isian ini diabaikan.'
      };
    }

    const payload = {
      device_code: device,
      file_base64: PageJadwal.pickedFile.base64,
      delay_min_sec: val('schedGapMin') || '30',
      delay_max_sec: val('schedGapMax') || '90',
      start_at: startAt
    };

    // Hanya dikirim kalau dipilih. Mengirim 0 yang berarti "tidak ada" akan
    // membuat server ikut mencari template yang tidak ada.
    if (templateId) payload.template_id = templateId;

    return { ok: true, error: '', payload: payload };
  }

  const raw = $id('schedPaste').value.trim();
  if (!raw) {
    return { ok: false, payload: null, error: 'Pilih file atau tempel data dulu.' };
  }

  // Kalau pesan berasal dari template, kolom PESAN tidak wajib di file.
  const parsed = Sheet.toRows(raw, { requireMessage: !templateId });
  if (parsed.error) {
    return { ok: false, payload: null, error: parsed.error };
  }

  // Pakai != null, bukan !== null. mapHeader() selalu mengisi kunci dengan
  // null atau angka, tapi kalau mapped kosong atau null, undefined !== null
  // bernilai true - dan itu membuat start_at diam-diam tidak ikut terkirim.
  const hasDateCol = parsed.mapped.date != null
    || parsed.mapped.time != null
    || parsed.mapped.when != null;

  // start_at hanya relevan kalau file tidak punya waktu sendiri. Kalau
  // dikirim bareng file bertanggal, server mengabaikannya - tapi lebih baik
  // tidak dikirim sama sekali supaya tidak membingungkan saat debugging.
  if (!hasDateCol && !startAt) {
    return {
      ok: false, payload: null,
      error: 'Isi "Tanggal Mulai", atau tambahkan kolom tanggal/jam di file.'
    };
  }

  const payload = {
    device_code: device,
    rows: parsed.rows,
    delay_min_sec: val('schedGapMin') || '30',
    delay_max_sec: val('schedGapMax') || '90'
  };
  if (!hasDateCol) payload.start_at = startAt;
  if (templateId) payload.template_id = templateId;

  return { ok: true, error: '', payload: payload };
}

/** Periksa file tanpa menyimpan. */
function previewImport() {
  const built = buildImportPayload();
  if (!built.ok) {
    renderInto($id('schedPreview'), el('div', { class: 'alert alert-warn', text: built.error }));
    lockSaveButton(true);
    return;
  }

  renderInto($id('schedPreview'), loadingState('Memeriksa file...'));
  lockSaveButton(true);

  Api.previewScheduleImport(built.payload).then(function (r) {
    // Hasil preview disimpan di draft karena jalur .xlsx tidak punya `rows`:
    // browser tidak pernah menghitungnya. Tanpa ini, dialog konfirmasi
    // akan menampilkan "Simpan 0 pesan" padahal preview jelas menunjukkan 12
    // baris.
    PageJadwal.draft = Object.assign({}, built.payload, { preview: r });
    lockSaveButton(false);
    renderInto($id('schedPreview'), previewReport(r, false));
  }).catch(function (err) {
    PageJadwal.draft = null;
    lockSaveButton(true);
    renderInto($id('schedPreview'),
      el('div', { class: 'alert alert-danger', text: importErrorText(err) }));
  });
}

/** Simpan jadwal yang sudah di-preview. */
function saveImport() {
  if (!PageJadwal.draft) {
    Toast.warn('Periksa file dulu sebelum menyimpan.');
    return;
  }

  // Jumlah baris hanya ada di jalur csv/paste - browser yang menghitungnya.
  // Jalur .xlsx dihitung server, jadi angkanya diambil dari hasil preview.
  const draft = PageJadwal.draft;
  const jumlah = draft.rows
    ? draft.rows.length
    : Number((draft.preview && draft.preview.valid) || 0);

  confirmDialog({
    title: 'Simpan ' + jumlah + ' pesan terjadwal?',
    body: el('div', {}, [
      el('p', { text: 'Pesan dijadwalkan di database. Node.js mengirimnya otomatis saat waktunya tiba.' }),
      el('p', { style: 'margin-top:8px;color:var(--warn)' },
        'Pastikan device yang dipilih sudah terhubung. Kalau device offline saat waktunya tiba, ' +
        'pesan menunggu di antrean (bukan hilang).')
    ]),
    okText: 'Simpan',
    danger: false
  }).then(function (yes) {
    if (!yes) return;

    Api.importSchedules(PageJadwal.draft).then(function (r) {
      Toast.ok(fmtNum(r.created || 0) + ' pesan dijadwalkan.');

      const parts = [];
      if (r.duplicates) parts.push(fmtNum(r.duplicates) + ' duplikat dilewati');
      if (r.overflow) parts.push(fmtNum(r.overflow) + ' melebihi batas dibuang');
      if (parts.length) Toast.show(parts.join(' · '), 'warn', 6000);

      renderInto($id('schedPreview'), previewReport(r, true));

      PageJadwal.draft = null;
      PageJadwal.pickedFile = null;
      $id('schedFile').value = '';
      lockSaveButton(true);
      PageJadwal.load();
    }).catch(Toast.apiError);
  });
}

/**
 * Laporan hasil preview / import.
 *
 * Baris yang DITOLAK selalu ditampilkan lengkap dengan nomor baris - itu
 * satu-satunya cara user tahu baris mana di Excel yang harus diperbaiki.
 * Kalau hanya dilaporkan jumlahnya ("3 baris ditolak"), user tidak akan
 * pernah menemukannya di file.
 */
function previewReport(r, saved) {
  const rejected = (r && r.rejected) || [];
  const valid = saved ? (r.created || 0) : (r.valid || 0);

  const head = el('div', {}, [
    el('div', { class: 'chips', style: 'margin-bottom:12px' }, [
      el('span', { class: 'chip', text: fmtNum(valid) + ' baris valid' }),
      rejected.length ? el('span', { class: 'chip', text: fmtNum(rejected.length) + ' ditolak' }) : null,
      r && r.duplicates ? el('span', { class: 'chip', text: fmtNum(r.duplicates) + ' duplikat' }) : null,
      r && r.overflow ? el('span', { class: 'chip', text: fmtNum(r.overflow) + ' melebihi batas' }) : null,
      r && r.gap ? el('span', { class: 'chip', text: 'Jarak ' + r.gap.min + '-' + r.gap.max + ' detik' }) : null
    ])
  ]);

  if (!rejected.length) {
    head.appendChild(el('div', { class: 'alert alert-ok' },
      saved ? 'Semua baris tersimpan.' : 'Semua baris valid. Tekan "Simpan Jadwal" untuk menyimpan.'));
    return head;
  }

  head.appendChild(el('div', { class: 'alert alert-warn' }, [
    el('strong', { text: 'Baris yang ditolak: ' }),
    'Nomor baris merujuk ke file Excel (baris 1 = baris data pertama, tanpa header).'
  ]));

  head.appendChild(el('div', { class: 'table-wrap', style: 'margin-top:12px' }, [
    el('table', {}, [
      el('thead', {}, [el('tr', {}, [
        el('th', { class: 'nowrap', text: 'Baris' }),
        el('th', { text: 'Alasan' })
      ])]),
      el('tbody', {}, rejected.map(function (x) {
        return el('tr', {}, [
          el('td', { class: 'mono nowrap', text: '#' + (x.row || '?') }),
          el('td', { text: (x.errors || []).join(' ') })
        ]);
      }))
    ])
  ]));

  return head;
}

/** Batalkan satu jadwal. */
function cancelOne(id) {
  confirmDialog({
    title: 'Batalkan jadwal ini?',
    body: 'Pesan tidak akan dikirim.',
    okText: 'Batalkan',
    danger: true
  }).then(function (yes) {
    if (!yes) return;

    Api.cancelSchedule(id).then(function () {
      Toast.ok('Jadwal dibatalkan.');
      PageJadwal.load();
    }).catch(Toast.apiError);
  });
}

/**
 * Unduh template jadwal supaya user tahu format yang diharapkan.
 *
 * Dua versi karena ada dua alur yang sama-sama sah:
 *   - dengan tanggal : waktu berbeda per pengirim
 *   - tanpa tanggal  : satu tanggal untuk semua, dijaraki otomatis
 *
 * Pilih dulu lewat confirm supaya tidak perlu dua tombol yang berdempet.
 *
 * File-nya dibuat SERVER. Dulu template ini dirakit di browser sebagai
 * string CSV; sekarang formatnya .xlsx asli, dan .xlsx tidak bisa ditulis
 * tanpa library ZIP/XML di browser. Jadi Sheet.template() dihapus.
 */
function downloadTemplate() {
  const withDate = confirm(
    'Pilih format template:\n\n' +
    'OK     = pakai kolom tanggal/jam (waktu berbeda tiap pengirim)\n' +
    'Batal  = TANPA kolom tanggal (satu tanggal untuk semua, dijaraki otomatis)'
  );

  const name = withDate
    ? 'template-wa-schedule.xlsx'
    : 'template-wa-schedule-tanpa-tanggal.xlsx';

  const btn = document.querySelector('button[onclick="downloadTemplate"]');
  if (btn) btn.disabled = true;

  Api.scheduleTemplate(withDate).then(function (blob) {
    const url = URL.createObjectURL(blob);
    const a = el('a', { href: url, download: name });
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    Toast.show(
      withDate
        ? 'Template dengan tanggal diunduh. Isi kolom tanggal/jam, lalu unggah ulang file .xlsx-nya.'
        : 'Template tanpa tanggal diunduh. Isi nomor + pesan, lalu isi "Tanggal Mulai" di form.',
      'ok',
      6000
    );
  }).catch(function (err) {
    Toast.apiError(err);
  }).then(function () {
    if (btn) btn.disabled = false;
  });
}
