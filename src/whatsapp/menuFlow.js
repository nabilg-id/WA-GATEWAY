/**
 * Multi-level Interactive Menu Flow Bot untuk WhatsApp.
 *
 * Mengelola state/tahapan menu percakapan per pengguna (chatJid).
 * Memungkinkan user menavigasi menu bertingkat:
 *   - Ketik 'menu' atau 'halo' -> Menampilkan Menu Utama (Level 1)
 *   - Ketik '1' -> Masuk ke Submenu (Level 2)
 *   - Ketik '0' atau 'kembali' -> Kembali ke Menu Sebelumnya
 *   - Ketik 'batal' atau 'keluar' -> Mengakhiri percakapan bot
 *
 * Dilengkapi dengan TTL (Time-To-Live) agar state otomatis reset
 * jika pengguna tidak membalas dalam kurun waktu tertentu (default: 15 menit).
 */

'use strict';

const STATE_TTL_MS = 15 * 60 * 1000; // 15 menit

/**
 * Struktur pohon menu bot interaktif.
 * Dapat dengan mudah disesuaikan atau dikembangkan.
 */
const MENU_TREE = {
  main: {
    title: '🤖 *SELAMAT DATANG*',
    prompt:
      'Layanan IoT dan pembuatan Website.\n\n' +
      'Silakan pilih:\n' +
      '1️⃣ Layanan IoT\n' +
      '2️⃣ Layanan Website\n' +
      '3️⃣ Cara Pesan\n' +
      '4️⃣ Tanya Harga\n\n' +
      '_Ketik *0* atau *menu* kapan saja untuk kembali ke menu ini._',
    options: {
      '1': {
        nextState: 'iot',
        reply:
          '📡 *LAYANAN IoT*\n\n' +
          '1️⃣ Smart Home\n' +
          '2️⃣ Sensor & Monitoring\n' +
          '3️⃣ Otomasi & Integrasi\n' +
          '4️⃣ Konsultasi kebutuhan\n\n' +
          '_Ketik *0* untuk kembali ke menu utama._',
      },
      '2': {
        nextState: 'web',
        reply:
          '💻 *LAYANAN WEBSITE*\n\n' +
          '1️⃣ Website & Landing Page\n' +
          '2️⃣ Toko Online\n' +
          '3️⃣ Perbaikan & Perawatan\n' +
          '4️⃣ Konsultasi kebutuhan\n\n' +
          '_Ketik *0* untuk kembali ke menu utama._',
      },
      '3': {
        nextState: null,
        reply:
          '📝 *CARA PESAN*\n\n' +
          '1. Ceritakan kebutuhan Anda lewat chat ini.\n' +
          '2. Kami tanyakan detailnya supaya bisa multinational.' +
          '\n3.>Diberikan estimasi dan jadwal pengerjaan.\n' +
          '4. Kalau cocok, kami mulai.\n\n' +
          '_Ketik *menu* untuk kembali._',
      },
      '4': {
        nextState: null,
        reply:
          '💰 *TENTANG HARGA*\n\n' +
          'Harga menyesuaikan kebutuhan dan lingkup pekerjaan, jadi ' +
          'belum bisa kami sebut begitu saja.\n\n' +
          'Ceritakan dulu kebutuhan Anda lewat chat ini, atau hubungi ' +
          'admin kami untuk konsultasi langsung. Nanti kami kabari ' +
          'estimasinya.\n\n' +
          '_Ketik *menu* untuk kembali._',
      },
    },
  },

  iot: {
    options: {
      '1': {
        nextState: null,
        reply:
          '🏠 *SMART HOME*\n' +
          '• Kontrol lampu, kipas, dan tirai dari HP\n' +
          '• Kunci pintu pintar dan CCTV\n' +
          '• Otomasi menyala/mati sesuai jadwal\n\n' +
          '_Ketik *0* untuk kembali._',
      },
      '2': {
        nextState: null,
        reply:
          '🌡️ *SENSOR & MONITORING*\n' +
          '• Sensor suhu, kelembapan, gas, dan air\n' +
          '• Notifikasi ke HP saat kondisi berubah\n' +
          '• Rekam data harian untuk laporan\n\n' +
          '_Ketik *0* untuk kembali._',
      },
      '3': {
        nextState: null,
        reply:
          '🤖 *OTOMASI & INTEGRASI*\n' +
          '• Sistemkoordinasi antar perangkat\n' +
          '• Integrasi dengan sensor dan sistem yang sudah ada\n' +
          '• Kontrol lewat aplikasi atau perintah suara\n\n' +
          '_Ketik *0* untuk kembali._',
      },
      '4': {
        nextState: null,
        reply:
          '💬 *KONSULTASI*\n' +
          'Ceritakan saja kondisi Anda sekarang - rumah, kantor, atau ' +
          'pabrik - dan apa yang ingin dimonitor.\n\n' +
          'Nanti kamiisteri balik apa yang paling masuk akal dan ' +
          'berapa perkiraannya.\n\n' +
          '_Ketik *0* untuk kembali._',
      },
    },
  },

  web: {
    options: {
      '1': {
        nextState: null,
        reply:
          '🌐 *WEBSITE & LANDING PAGE*\n' +
          '• Company profile, portofolio, atau katalog\n' +
          '• Tampilan menyesuaikan HP\n' +
          '• Fast loading dan mudah diurus sendiri\n\n' +
          '_Ketik *0* untuk kembali._',
      },
      '2': {
        nextState: null,
        reply:
          '🛒 *TOKO ONLINE*\n' +
          '• Katalog produk dengan foto dan deskripsi\n' +
          '• Sistem pesanan dan stok\n' +
          '• Pembayaran dan ongkos kirim\n\n' +
          '_Ketik *0* untuk kembali._',
      },
      '3': {
        nextState: null,
        reply:
          '🛠️ *PERBAIKAN & PERAWATAN*\n' +
          '• Website lambat atau error\n' +
          '• Tampilan sudah tidak relevan\n' +
          '• Perpindahan ke hosting atau domain baru\n\n' +
          '_Ketik *0* untuk kembali._',
      },
      '4': {
        nextState: null,
        reply:
          '💬 *KONSULTASI*\n' +
          'Ceritakan jenis usaha Anda dan tujuan websitenya - ' +
          'menarik pelanggan, memberi informasi, atau menerima pesanan ' +
          'secara online.\n\n' +
          '_Ketik *0* untuk kembali._',
      },
    },
  },
};

/**
 * session states in-memory:
 * chatJid -> { state: string, lastActive: number }
 */
const userSessions = new Map();

/**
 * Cek apakah session masih aktif berdasarkan TTL.
 */
function getActiveSession(chatJid) {
  const sess = userSessions.get(chatJid);
  if (!sess) return null;
  if (Date.now() - sess.lastActive > STATE_TTL_MS) {
    userSessions.delete(chatJid);
    return null;
  }
  return sess;
}

/**
 * Simpan atau perbarui session state.
 */
function setSessionState(chatJid, state) {
  if (!state) {
    userSessions.delete(chatJid);
  } else {
    userSessions.set(chatJid, { state, lastActive: Date.now() });
  }
}

/**
 * Handle flow menu bot.
 *
 * @param {string} chatJid Nomor/JID pengirim
 * @param {string} rawText Teks yang diketik user
 * @returns {{ handled: boolean, reply: string|null }}
 */
function handleMenuFlow(chatJid, rawText) {
  const text = String(rawText || '').trim().toLowerCase();
  if (!text) return { handled: false, reply: null };

  const currentSession = getActiveSession(chatJid);

  // 1. Perintah untuk membatalkan / keluar dari flow
  if (text === 'keluar' || text === 'batal' || text === 'stop') {
    if (currentSession) {
      setSessionState(chatJid, null);
      return {
        handled: true,
        reply: 'Sesi menu bot telah diakhiri. Ketik *menu* jika membutuhkan bantuan kembali.',
      };
    }
    return { handled: false, reply: null };
  }

  // 2. Perintah untuk kembali ke Menu Utama
  if (text === 'menu' || text === 'halo' || text === '0' || text === 'kembali') {
    setSessionState(chatJid, 'main');
    return {
      handled: true,
      reply: `${MENU_TREE.main.title}\n\n${MENU_TREE.main.prompt}`,
    };
  }

  // 3. Jika pengguna sedang berada di dalam tahapan menu (active session)
  if (currentSession) {
    const currentState = currentSession.state || 'main';
    const menuNode = MENU_TREE[currentState];

    if (menuNode && menuNode.options && menuNode.options[text]) {
      const choice = menuNode.options[text];
      setSessionState(chatJid, choice.nextState || 'main');
      return {
        handled: true,
        reply: choice.reply,
      };
    }

    // Input tidak dikenali pada tahapan menu saat ini
    return {
      handled: true,
      reply:
        'Pilihan tidak valid. Silakan pilih nomor yang tersedia atau ketik *0* untuk kembali ke menu utama.',
    };
  }

  return { handled: false, reply: null };
}

/**
 * Reset memory session (dipakai untuk testing).
 */
function resetSessionsForTest() {
  userSessions.clear();
}

module.exports = {
  STATE_TTL_MS,
  MENU_TREE,
  handleMenuFlow,
  getActiveSession,
  setSessionState,
  resetSessionsForTest,
};
