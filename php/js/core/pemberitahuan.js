/* =============================================================================
   Pemberitahuan per menu.

   Dua jenis:

   1. WAJIB - hanya Devices. Kartu ini tidak punya tombol X dan tidak menutup
      saat overlay diklik atau Escape ditekan. User harus memilih tombolnya:
      membuat device, memakai nomor yang sudah ada, atau "Nanti saja".
      Alasannya: seluruh sistem bergantung pada device.

   2. PENGINGAT - menu lain. Muncul setiap kali menu dibuka (termasuk setelah
      refresh), boleh diabaikan dengan "Mengerti". Kalau belum ada device,
      tombol utamanya mengantar ke Devices. Begitu device ada, kartu di menu
      lain berhenti bermunculan - kecuali setelah device terakhir dihapus,
      karena saat itu pengingatnya kembali relevan.

   Kenapa kartu ini tidak mengklik tombol apa pun: perilaku lama menutup kartu
   di dalam mousedown, lalu mengklik tombol "Buat Device" di halaman. Kerusakan
   itu berantai. Pertama, click() terjadi sewaktu mousedown, ketika tombol
   tujuan masih menempel ke dokumen, jadi handler halaman ikut jalan. Kedua,
   browser menganggap kliknya belum selesai: saat pointer dilepas, target
   mousedown sudah lenyap dari DOM, dan browser menjalankan klik pada elemen di
   titik yang sama - yaitu isi menu yang baru. Hasilnya modal Buat Device
   terbuka dari dua sumber lalu saling menutup. Sekarang tombol kartu hanya
   memindahkan menu lewat router.
   ========================================================================== */

const PB_KUNCI = 'wagw-pb:';

const PEMBERITAHUAN = {
  '/home': {
    judul: 'Mulai dari sini: buat device dulu',
    isi: 'Semua menu di WA-Blast bergantung pada device WhatsApp. Buat satu device, lalu tautkan nomor WhatsApp Anda lewat QR.',
    aksi: { label: 'Buat Device', ke: '/devices' }
  },
  '/devices': {
    wajib: true,
    judul: 'Buat device dulu',
    isi: 'Device adalah satu nomor WhatsApp yang ditautkan lewat QR. Tanpa device, WA Sender, Blast, Bot, dan menu lain belum bisa dipakai.',
    aksi: { label: 'Buat Device Sekarang', buka: 'buatDevice' }
  },
  '/kirim': {
    judul: 'WA Sender',
    isi: 'Kirim satu pesan langsung ke satu nomor, dari device yang sudah terhubung.',
    aksi: { label: 'Buat Pesan', buka: 'kirim' }
  },
  '/blast': {
    judul: 'Blast & Schedule',
    isi: 'Kirim pesan massal, atau jadwalkan pesan dari file Excel. Pesan terjadwal dikirim otomatis pada waktunya.',
    aksi: { label: 'Buat Blast Baru', buka: 'blast' }
  },
  '/template': {
    judul: 'Template Pesan',
    isi: 'Simpan pesan yang sering dipakai, lalu pakai ulang di Blast & Schedule tanpa mengetik lagi.',
    aksi: { label: 'Buat Template', buka: 'template' }
  },
  '/bot': {
    judul: 'Bot Auto Reply',
    isi: 'Balas otomatis pesan masuk berdasarkan kata kunci, atau dengan AI.',
    aksi: { label: 'Buat Rule Bot', buka: 'bot' }
  },
  '/contacts': {
    judul: 'Contact Management',
    isi: 'Kumpulkan dan kelola kontak penerima, termasuk daftar blokir.',
    aksi: { label: 'Tambah Kontak', buka: 'contacts' }
  },
  '/laporan': {
    judul: 'Laporan',
    isi: 'Ringkasan dan ekspor riwayat pesan untuk periode tertentu.',
    aksi: { label: 'Lihat Antrean', ke: '/antrean' }
  },
  '/antrean': {
    judul: 'Antrean Pesan',
    isi: 'Pesan yang menunggu, sedang dikirim, terkirim, atau gagal, lengkap dengan alasannya.',
    aksi: { label: 'Kirim Pesan', ke: '/kirim' }
  },
  '/jadwal': {
    judul: 'Jadwal',
    isi: 'Daftar pesan terjadwal dari import WA Schedule. Ubah dan batalkan dilakukan dari Blast & Schedule.',
    aksi: { label: 'Buat Pesan Terjadwal', ke: '/blast' }
  },
  '/pengaturan': {
    judul: 'Pengaturan',
    isi: 'Akun, anti-ban, jadwal, cadangan sesi, dan jejak aktivitas tim.'
  },
  '/users': {
    judul: 'Kelola User',
    isi: 'Tambah dan ubah akun staf. Admin membuat operator untuk tim usahanya.',
    aksi: { label: 'Tambah User', buka: 'users' }
  },
  '/servers': {
    judul: 'Pengaturan Server',
    isi: 'Daftar server dan statusnya.',
    aksi: { label: 'Tambah Server', buka: 'servers' }
  },
  '/app-customizer': {
    judul: 'Kustomisasi Aplikasi Mobile',
    isi: 'Atur versi update, banner promosi, dan tampilan aplikasi Android.',
    aksi: { label: 'Simpan Pengaturan', buka: 'app-customizer' }
  }
};

/* Tombol "Ke Devices" untuk menu yang belum punya device, supaya kartu
   pengingatnya punya jalan keluar, bukan hanya "Mengerti". */
const PB_KE_DEVICES = '/kirim,/blast,/template,/bot,/contacts,/laporan,/antrean,/jadwal,/home';

/* Menu yang hanya ajakan membuat device (seperti Home yang ajakan awalnya buat device).
   Menu lain tetap memiliki pengingat singkat beserta tombol aksi langsung ke fiturnya. */
const PB_BERHENTI_SETELAH_ADA = '/home';

/** Apakah akun ini punya minimal satu device (data sidebar, dimuat saat login). */
function pbPunyaDevice() {
  return typeof WagwStore !== 'undefined' && (WagwStore.devices || []).length > 0;
}

/**
 * Cache overview untuk mengecek apakah user sudah pernah membuat data / pesan
 * di masing-masing menu.
 */
let pbOverviewCache = null;
let pbOverviewTime = 0;

async function pbAmbilOverview() {
  if (pbOverviewCache && (Date.now() - pbOverviewTime < 10000)) {
    return pbOverviewCache;
  }
  if (typeof Api !== 'undefined' && typeof Api.homeOverview === 'function') {
    try {
      const res = await Api.homeOverview();
      if (res) {
        pbOverviewCache = res;
        pbOverviewTime = Date.now();
        return res;
      }
    } catch (e) {
      /* abaikan */
    }
  }
  return pbOverviewCache;
}

/**
 * Cek apakah menu sudah memiliki data atau pesan yang pernah dibuat.
 * Sesuai aturan: pemberitahuan HANYA muncul jika belum pernah ada data/pesan dibuat.
 * Jika sudah ada data, fungsi ini mengembalikan true (sudah ada data -> jangan tampilkan pemberitahuan).
 */
async function pbMenuSudahAdaData(path) {
  // 1. Menu devices: jika sudah punya device
  if (path === '/devices') {
    return pbPunyaDevice();
  }

  // 2. Menu home: jika sudah punya device
  if (path === '/home') {
    return pbPunyaDevice();
  }

  // 3. Menu pengaturan & laporan: fitur utilitas, tidak perlu pop-up pemberitahuan jika device sudah ada
  if (path === '/pengaturan' || path === '/laporan') {
    return pbPunyaDevice();
  }

  // Cek cepat dari tampilan DOM: jika halaman sudah selesai render dan berisi tabel/baris/kartu data (bukan .empty),
  // berarti data/pesan sudah ada di layar!
  const outlet = document.getElementById('outlet');
  if (outlet) {
    const hasEmptyState = outlet.querySelector('.empty') !== null;
    const hasTableRows = outlet.querySelectorAll('tbody tr').length > 0;
    const hasCards = outlet.querySelectorAll('.device-card, .blast-card, .rule-card, .contact-card').length > 0;
    if (!hasEmptyState && (hasTableRows || hasCards)) {
      return true;
    }
  }

  // 4. Menu users (Kelola User): cek jika sudah ada staf / user lain
  if (path === '/users') {
    try {
      if (typeof Api !== 'undefined' && typeof Api.accounts === 'function') {
        const accs = await Api.accounts();
        if (Array.isArray(accs)) {
          const curUser = typeof WagwStore !== 'undefined' ? WagwStore.user : null;
          // Ada user lain selain owner/admin login
          const staf = accs.filter(function (u) { return !curUser || u.id !== curUser.id; });
          if (staf.length > 0) return true;
        }
      }
    } catch (e) { /* abaikan */ }
  }

  // 5. Menu servers: cek jika sudah ada server terdaftar
  if (path === '/servers') {
    try {
      if (typeof Api !== 'undefined' && typeof Api.servers === 'function') {
        const srvs = await Api.servers();
        const items = (srvs && srvs.items) || srvs || [];
        if (items.length > 0) return true;
      }
    } catch (e) { /* abaikan */ }
  }

  // 6. Menu lainnya dicek lewat homeOverview
  const ov = await pbAmbilOverview();
  if (!ov) return false;

  if (path === '/kirim') {
    // WA Sender: pesan manual terkirim / queued / failed / riwayat sebelumnya
    const s = ov.sender || {};
    return ((s.total_all || 0) + (s.sent_today || 0) + (s.queued || 0) + (s.failed_today || 0)) > 0;
  }

  if (path === '/blast') {
    // Blast & Schedule: total kampanye blast atau pesan terjadwal
    const b = ov.blast || {};
    return ((b.total || 0) + (b.sent || 0) + (b.running || 0) + (b.pending || 0)) > 0;
  }

  if (path === '/template') {
    // Template pesan
    const t = ov.template || {};
    return (t.total || 0) > 0;
  }

  if (path === '/bot') {
    // Bot Auto Reply: rules active atau riwayat balasan
    const bot = ov.bot || {};
    return ((bot.total_all || 0) + (bot.rules_active || 0) + (bot.replies_today || 0)) > 0;
  }

  if (path === '/contacts') {
    // Kontak
    const c = ov.contacts || {};
    return (c.total || 0) > 0;
  }

  if (path === '/antrean') {
    // Antrean pesan
    const a = ov.antrean || {};
    return ((a.total_all || 0) + (a.sent_today || 0) + (a.pending || 0) + (a.failed || 0)) > 0;
  }

  if (path === '/jadwal') {
    // Jadwal
    const b = ov.blast || {};
    return ((b.pending || 0) + (b.total || 0)) > 0;
  }

  return false;
}

function pbBacaKunci(path) {
  try {
    return sessionStorage.getItem(PB_KUNCI + path) === '1';
  } catch (e) {
    return false;
  }
}

function pbTandai(path) {
  try {
    sessionStorage.setItem(PB_KUNCI + path, '1');
  } catch (e) {
    /* sessionStorage tidak tersedia: kartu muncul lebih sering, itu aman */
  }
}

function pbLupakan(path) {
  try {
    sessionStorage.removeItem(PB_KUNCI + path);
  } catch (e) {
    /* abaikan */
  }
}

function tutupPemberitahuan() {
  const lama = document.getElementById('pbOverlay');
  if (lama) lama.remove();
  document.body.style.overflow = '';
}

/**
 * Tombol kartu: pindah menu atau buka modal.
 *
 * Keadaan lanjutan (tab kartu Devices, buka modal Buat Device) dikirim lewat
 * query di hash (#/devices?tab=scan&aksi=buat), bukan variabel global:
 * variabel global hilang saat halaman dimuat ulang, sedangkan hash ikut
 * tersimpan dan tetap bisa dibaca setelah reload.
 */
function pbKe(aksi) {
  if (!aksi || !aksi.ke) return;
  const q = [];
  if (aksi.tab) q.push('tab=' + aksi.tab);
  if (aksi.aksi) q.push('aksi=' + aksi.aksi);
  const tujuan = aksi.ke + (q.length ? '?' + q.join('&') : '');
  if (window.location.hash !== '#' + tujuan) {
    window.location.hash = tujuan;
    return;
  }
  // Sudah di menu tujuan (kartu Devices di halaman Devices): render ulang supaya
  // kartu terbuka pada tab yang diminta.
  if (typeof Router !== 'undefined') Router.resolve();
}

function pbBukaModal(buka) {
  if (buka === 'buatDevice') {
    if (typeof openAddDevice === 'function') openAddDevice();
  } else if (buka === 'kirim') {
    if (typeof openSendMessageModal === 'function') openSendMessageModal();
  } else if (buka === 'blast') {
    if (typeof PageBlast !== 'undefined' && PageBlast.openForm) PageBlast.openForm();
  } else if (buka === 'template') {
    if (typeof openTemplateModal === 'function') openTemplateModal();
  } else if (buka === 'bot') {
    if (typeof PageBot !== 'undefined' && PageBot.openRuleModal) PageBot.openRuleModal();
  } else if (buka === 'contacts') {
    if (typeof openContactModal === 'function') openContactModal();
  } else if (buka === 'users') {
    if (typeof openUserModal === 'function') openUserModal();
  } else if (buka === 'servers') {
    if (typeof PageServers !== 'undefined' && PageServers.openModal) PageServers.openModal();
  }
}

/**
 * Jalankan aksi tombol kartu pemberitahuan:
 * - jika aksi punya 'ke': pindah menu via hash router
 * - jika aksi punya 'buka': buka modal aksi di menu saat ini
 */
function pbJalankanAksi(aksi) {
  if (!aksi) return;
  if (aksi.ke) {
    pbKe(aksi);
  } else if (aksi.buka) {
    pbBukaModal(aksi.buka);
  }
}

/**
 * Tutup kartu.
 *
 * @param {string}  path     menu pemilik kartu
 * @param {boolean} dariKartu true = lewat tombol di dalam kartu, bukan overlay/Escape
 */
function pbTutup(path, dariKartu) {
  const info = PEMBERITAHUAN[path] || {};
  if (info.wajib && !dariKartu) return;
  pbTandai(path);
  tutupPemberitahuan();
}

function pbKartu(path) {
  const info = PEMBERITAHUAN[path];
  const wajib = !!info.wajib && !pbPunyaDevice();
  const tanpaDevice = !pbPunyaDevice();

  let aksi = info.aksi;
  let judulTeks = info.judul;
  let isiTeks = info.isi;

  if (tanpaDevice && PB_KE_DEVICES.split(',').indexOf(path) !== -1) {
    aksi = { label: 'Ke Menu Devices', ke: '/devices' };
    if (path !== '/devices' && path !== '/home') {
      judulTeks = info.judul + ' (Belum Ada Device)';
      isiTeks = 'Fitur ' + info.judul + ' membutuhkan device WhatsApp yang terhubung. Silakan buat device di menu Devices terlebih dahulu agar menu ini dapat digunakan.';
    }
  }

  const tombolUtama = aksi
    ? el('button', {
        class: 'pb-aksi', type: 'button',
        onclick: function () { pbLakukan(function () { pbTutup(path, true); pbJalankanAksi(aksi); }); }
      }, aksi.label)
    : null;

  const tombolMengerti = el('button', {
    class: tombolUtama ? 'pb-nanti' : 'pb-aksi', type: 'button',
    onclick: function () { pbLakukan(function () { pbTutup(path, true); }); }
  }, wajib ? 'Nanti saja' : 'Mengerti');

  const kepala = [];
  if (wajib) {
    kepala.push(el('span', { class: 'pb-label-wajib', text: 'Wajib' }));
  } else {
    kepala.push(el('button', {
      class: 'pb-tutup', type: 'button', 'aria-label': 'Tutup', title: 'Tutup',
      onclick: function () { pbLakukan(function () { pbTutup(path, true); }); }
    }, [icon('x', 16)]));
  }

  return el('div', {
    class: 'pb-kartu' + (wajib ? ' pb-wajib' : ''),
    role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pbJudul'
  }, kepala.concat([
    el('h3', { id: 'pbJudul', class: 'pb-judul', text: judulTeks }),
    el('p', { class: 'pb-isi', text: isiTeks }),
    el('div', { class: 'pb-video' }, [
      el('span', { class: 'pb-video-label', text: 'Video panduan' }),
      el('strong', { text: 'Segera hadir' })
    ]),
    el('div', { class: 'pb-baris' }, [tombolUtama, tombolMengerti])
  ]));
}

/**
 * Kartu menu selain Devices nur relevan sebelum device pertama ada. Setelah
 * itu, menu sudah bisa dipakai dan kartunya hanya mengganggu.
 */
function pbMenuSudahBeres(path) {
  return PB_BERHENTI_SETELAH_ADA.indexOf(path) !== -1 && pbPunyaDevice();
}

/**
 * Jalankan aksi, tapi biarkan kliknya selesai dulu.
 *
 * Kalau kartu dilepas di dalam pointerdown, browser tidak menemukan elemen
 * yang ditekan saat pointer dilepas, sehingga event click untuk tombol ini
 * TIDAK pernah terjadi. Akibatnya aksi tidak jalan. Karena itu kartu ditutup
 * pada langkah berikutnya (setTimeout 0), setelah mousedown/click tombol sudah
 * lewat - dan justru itulah cara browser menyelesaikan klik sebelum halaman
 * memprosesnya.
 */
function pbLakukan(fn) {
  setTimeout(fn, 0);
}

/**
 * Tampilkan kartu untuk menu ini, kalau perlu. Dipanggil router SETELAH
 * halaman dipasang.
 *
 * NOTE: Sesuai instruksi pengguna: modal pop-up overlay pemberitahuan telah dihapus
 * dan digantikan dengan tampilan halaman kosong (empty state) ramah pengguna
 * langsung di dalam halaman utama masing-masing menu.
 *
 * @param {string} path menu yang dibuka
 * @param {object} opsi { aksi: 'buat' } lanjutan dari hash
 */
async function tampilkanPemberitahuan(path, opsi) {
  // Modal pop-up overlay pemberitahuan telah dihapus permanen sesuai permintaan user,
  // dan digantikan dengan tampilan halaman kosong (emptyState) ramah pengguna di tiap menu.
  tutupPemberitahuan();

  const info = PEMBERITAHUAN[path];
  if (!info) return;

  pbLupakan(path);
  if (info.wajib && pbPunyaDevice()) pbTandai(path);

  if (pbMenuSudahBeres(path)) return;

  const sudahAdaData = await pbMenuSudahAdaData(path);
  if (sudahAdaData) return;

  const tab = (opsi && opsi.tab) || null;
  const aksi = (opsi && opsi.aksi) || null;
  if (path === '/devices' && pbPunyaDevice() && !tab && !aksi) return;

  if (aksi) {
    const kunci = 'wagw-pb-aksi:' + window.location.hash;
    try { sessionStorage.setItem(kunci, '1'); } catch (e) { /* abaikan */ }
  }

  // Jangan pernah memunculkan modal overlay lagi ke layar
  return;
}

window.tampilkanPemberitahuan = tampilkanPemberitahuan;

document.addEventListener('keydown', function (e) {
  const ov = document.getElementById('pbOverlay');
  if (e.key !== 'Escape' || !ov) return;
  if (ov.getAttribute('data-wajib') === '1') return;   // kartu wajib: pakai tombolnya
  tutupPemberitahuan();
});
