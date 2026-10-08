/* =============================================================================
   Sheet - parser import WA SCHEDULE (murni, tanpa DOM).

   File XLS tidak bisa dibaca langsung di browser tanpa library, jadi user
   diminta menyimpan file sebagai CSV / menyalin ke TSV. Modul ini yang
   mengubah isi file itu menjadi baris + kolom, lalu memetakan kolomnya ke
   field yang dikenali.

   ATURAN PENTING: HEADER_ALIASES di sini harus SAMA PERSIS dengan
   Schedule::HEADER_ALIASES di php/lib/schedule.php. Preview memakai modul
   ini, penyimpanan memakai yang PHP - kalau keduanya berbeda, user melihat
   baris "valid" lalu ditolak saat menekan Simpan. Test
   tests/unit/sheet.test.js membandingkan keduanya secara otomatis.
   ========================================================================== */

/** Batas baris per sekali import (cerminan Schedule::MAX_BATCH). */
const SHEET_MAX_BATCH = 500;

/** Batas panjang pesan (cerminan Schedule::MAX_TEXT_LEN). */
const SHEET_MAX_TEXT_LEN = 4096;

/** Alias nama kolom yang dikenali - harus identik dengan sisi PHP. */
const HEADER_ALIASES = {
  phone: [
    'nomor', 'no', 'no hp', 'nohp', 'no. hp', 'nomor hp', 'nomor whatsapp',
    'no whatsapp', 'nomor tujuan', 'tujuan', 'target', 'telepon', 'telp',
    'phone', 'phone number', 'wa', 'whatsapp', 'msisdn', 'contact',
    'to', 'recipient'
  ],
  message: [
    'pesan', 'isi pesan', 'isi', 'text', 'message', 'konten', 'content',
    'body', 'chat'
  ],
  date: [
    'tanggal', 'tgl', 'tgll', 'date', 'hari', 'day',
    'scheduled at', 'send at', 'tgl kirim'
  ],
  time: ['jam', 'time', 'waktu', 'pukul', 'hour'],
  when: ['kapan', 'when', 'datetime', 'tanggal jam', 'jadwal', 'kirim pada']
};

const Sheet = {
  MAX_BATCH: SHEET_MAX_BATCH,
  MAX_TEXT_LEN: SHEET_MAX_TEXT_LEN,
  HEADER_ALIASES: HEADER_ALIASES,

  /**
   * Tebak pemisah kolom dari baris pertama yang tidak kosong.
   *
   * Urutan prioritas saat seri: ';' , ',' , TAB. Koma menang saat seri
   * dengan tab karena pesan WhatsApp sering memuat tab, sedangkan file
   * yang sengaja dipisah tab hampir tidak pernah memakai koma di header.
   *
   * @param {string} raw
   * @returns {string} ';' | ',' | '\t'
   */
  detectDelimiter: function (raw) {
    const text = String(raw || '');
    let first = '';

    text.split(/\r\n|\n|\r/).some(function (line) {
      if (line.trim() !== '') { first = line; return true; }
      return false;
    });

    let best = ',';
    let bestHits = 0;

    [';', ',', '\t'].forEach(function (cand) {
      let hits = 0;
      for (let i = 0; i < first.length; i++) {
        if (first[i] === cand) hits++;
      }
      if (hits > bestHits) { best = cand; bestHits = hits; }
    });

    return best;
  },

  /**
   * Baca isi file delimited jadi array of array of string.
   *
   * Scanner sendiri, bukan split(',') per baris: pesan WhatsApp sering
   * memuat koma DAN baris baru di dalam quoted field, dan keduanya akan
   * salah baca kalau dipisah naïf. Scanner ini juga membuang BOM (Excel
   * Windows menulisnya di awal file), yang kalau dibiarkan membuat header
   * pertama tidak dikenali.
   *
   * @param {string} raw
   * @param {string} [delimiter]Kosong = autodetect
   * @returns {Array<Array<string>>}
   */
  parse: function (raw, delimiter) {
    let text = String(raw || '');
    if (text.charCodeAt(0) === 0xFEFF) text = text.slice(1);

    if (text.trim() === '') return [];

    const sep = delimiter || Sheet.detectDelimiter(text);

    const rows = [];
    let row = [];
    let field = '';
    let inQuote = false;
    let hasField = false;

    for (let i = 0; i < text.length; i++) {
      const ch = text[i];

      if (inQuote) {
        if (ch === '"') {
          // "" di dalam quote = satu karakter "
          if (text[i + 1] === '"') { field += '"'; i++; continue; }
          inQuote = false;
          continue;
        }
        field += ch;
        continue;
      }

      if (ch === '"' && field === '') { inQuote = true; hasField = true; continue; }

      if (sep !== '' && ch === sep) {
        row.push(field); field = ''; hasField = true; continue;
      }

      if (ch === '\r' || ch === '\n') {
        if (ch === '\r' && text[i + 1] === '\n') i++;
        row.push(field); field = ''; hasField = false;
        if (!Sheet.isBlankRow(row)) rows.push(row);
        row = [];
        continue;
      }

      field += ch;
      if (ch.trim() !== '') hasField = true;
    }

    if (field !== '' || hasField || row.length) {
      row.push(field);
      if (!Sheet.isBlankRow(row)) rows.push(row);
    }

    return Sheet.padRows(rows);
  },

  /**
   * Baris yang semua kolomnya kosong (sisa baris di file Excel) bukan data.
   *
   * @param {Array<string>} row
   * @returns {boolean}
   */
  isBlankRow: function (row) {
    return !row.some(function (cell) { return String(cell).trim() !== ''; });
  },

  /**
   * Samakan jumlah kolom semua baris dengan baris terpanjang.
   *
   * File Excel yang diedit manual sering punya baris pendek; padding
   * membuat akses kolom aman tanpa cek batas di setiap sel.
   *
   * @param {Array<Array<string>>} rows
   * @returns {Array<Array<string>>}
   */
  padRows: function (rows) {
    let width = 0;
    rows.forEach(function (r) { if (r.length > width) width = r.length; });
    return rows.map(function (r) {
      const copy = r.slice();
      while (copy.length < width) copy.push('');
      return copy;
    });
  },

  /**
   * Normalisasi nama kolom: lowercase, spasi dirapatkan, karakter dekoratif
   * dibuang ("No. HP *", "  NAMA  ", "scheduled_at").
   *
   * @param {string} raw
   * @returns {string}
   */
  normalizeHeader: function (raw) {
    let s = String(raw === null || raw === undefined ? '' : raw).toLowerCase().trim();
    s = s.replace(/_/g, ' ');
    s = s.replace(/\s+/g, ' ');
    s = s.replace(/^[*.:\-_\s]+|[*.:\-_\s]+$/g, '');
    s = s.replace(/\s*[.\-:]\s*/g, ' ');
    s = s.replace(/\s+/g, ' ');
    return s.trim();
  },

  /**
   * Petakan indeks kolom untuk field yang dikenali.
   *
   * "kapan" dipetakan ke date: isinya sudah tanggal + jam dalam satu sel.
   *
   * @param {Array<string>} header
   * @returns {{phone:?number, message:?number, date:?number, time:?number}}
   */
  mapHeader: function (header) {
    const map = { phone: null, message: null, date: null, time: null };

    (header || []).forEach(function (cell, idx) {
      const key = Sheet.normalizeHeader(cell);
      if (key === '') return;

      Object.keys(HEADER_ALIASES).forEach(function (field) {
        const target = field === 'when' ? 'date' : field;
        if (map[target] !== null) return;              // kolom pertama menang
        if (HEADER_ALIASES[field].indexOf(key) !== -1) {
          map[target] = idx;
        }
      });
    });

    return map;
  },

  /**
   * Template CSV siap unduh, supaya user tahu format yang diharapkan
   * tanpa perlu menebak nama kolom.
   *
   * Header sengaja punya kolom tanggal/jam (opsional) plus satu contoh
   * TANPA kolom tanggal. Dua-duanya harus bisa diimpor ulang: kalau hanya
   * yang bertanggal yang jalan, user yang mengikuti template lalu mengosongkan
   * tanggal akan gagal tanpa tahu kenapa.
   *
   * @returns {string}
   */
  template: function () {
    return 'nomor,pesan,tanggal,jam\r\n'
      + '081234567890,Halo kak,09/10/2026,14:30\r\n'
      + '081234567891,"Promo,-special",besok 08:00,\r\n'
      + '081234567892,Terima kasih sudah belanja,lusa 19:30,\r\n';
  },

  /**
   * Template paling sederhana: tanpa kolom tanggal sama sekali.
   *
   * Ini alur yang paling sering dipakai broadcast - pilih SATU tanggal di
   * form, lalu semua baris dikirim berjarak otomatis. Kolom tanggal/jam di
   * file cuma perlu kalau memang mau waktu berbeda per pengirim.
   *
   * @returns {string}
   */
  templateSimple: function () {
    return 'nomor,pesan\r\n'
      + '081234567890,Halo kak promo hari ini\r\n'
      + '081234567891,"Promo,-special, 50%"\r\n'
      + '081234567892,Terima kasih sudah belanja\r\n';
  },

  /**
   * File CSV/TSV -> baris siap dikirim ke server.
   *
   * File TIDAK dikirim apa adanya: kolom yang tidak dikenali dibuang, dan
   * nilainya dinormalisasi (scientific notation Excel -> digit penuh). Jadi
   * yang terkirim jauh lebih kecil daripada file aslinya kalau aslinya
   * punya 20 kolom	            data.
   *
   * @param {string} raw
   * @returns {{rows:Array<object>, header:Array<string>, mapped:object, error:string}}
   */
  toRows: function (raw) {
    const all = Sheet.parse(raw);

    if (!all.length) {
      return { rows: [], header: [], mapped: Sheet.mapHeader([]),
        error: 'File kosong. Tidak ada baris untuk dibaca.' };
    }

    const header = all[0];
    const mapped = Sheet.mapHeader(header);

    // Kolom tanggal TIDAK wajib di browser. Kalau operator sudah memilih
    // satu tanggal mulai di form, waktu tiap baris dihitung server dari
    // titik itu memakai jarak antar pesan. Menuntut kolom tanggal di
    // semua baris hanya memaksa mengisi kolom yang isinya sama N kali.
    const missing = [];
    if (mapped.phone === null) missing.push('nomor');
    if (mapped.message === null) missing.push('pesan');

    if (missing.length) {
      return {
        rows: [], header: header, mapped: mapped,
        error: 'Kolom wajib tidak ditemukan di file: ' + missing.join(', ')
          + '. Contoh header yang bisa dibaca: nomor,pesan,tanggal,jam'
      };
    }

    // Hanya kolom yang TERPETAKAN yang ikut, dan dikirim dengan kunci
    // kanonik (to/text/scheduled_at/time) - bukan nama kolom asli file.
    //
    // Dua alasan sekaligus:
    //  1. Ukuran payload: file Excel 20 kolom tidak perlu terkirim utuh.
    //  2. Server memetakan ulang berdasarkan kunci kanonik, jadi file
    //     dengan header "No HP" / "Nomor Tujuan" / "to" berakhir di kolom
    //     yang sama.
    const rows = [];
    for (let i = 1; i < all.length; i++) {
      const line = all[i];
      if (Sheet.isBlankRow(line)) continue;

      const cell = function (col) {
        return col === null ? '' : String(line[col] === undefined ? '' : line[col]);
      };

      rows.push({
        to: mapped.phone === null ? '' : (Sheet.normalizePhoneCell(line[mapped.phone]) || ''),
        text: cell(mapped.message),
        scheduled_at: cell(mapped.date),
        time: cell(mapped.time)
      });
    }

    if (!rows.length) {
      return { rows: [], header: header, mapped: mapped,
        error: 'File hanya berisi header, tidak ada baris data.' };
    }

    return { rows: rows, header: header, mapped: mapped, error: '' };
  },

  /**
   * Nomor dari file Excel -> nomor Indonesia, atau null kalau tidak valid.
   *
   * Dua artefak Excel yang wajib ditangani karena user mengIMPORT dari
   * Excel, bukan mengetik manual:
   *   8.12346E+10   - kolom angka sempit tampil scientific notation
   *   081234567890.0 - kolom angka menyimpan float
   *
   * Catatan jujur: scientific notation MEMBUANG digit (8.12346E+10 hanya
   * menyimpan 81234600000). Digit yang hilang tidak bisa dikembalikan -
   * itu Excel yang memotong, bukan parser ini.
   *
   * @param {string|number} raw
   * @returns {?string} format 62xx atau null
   */
  normalizePhoneCell: function (raw) {
    let v = String(raw === null || raw === undefined ? '' : raw).trim();
    if (v === '') return null;

    // 8.12346E+10 / 1,23E+11 -> angka penuh
    if (/^[+-]?\d+[.,]?\d*\s*[eE]\s*[+-]?\d+$/.test(v)) {
      const asFloat = parseFloat(v.replace(/[,\s]/g, ''));
      if (isFinite(asFloat) && asFloat > 0) {
        v = asFloat.toFixed(0);
      }
    }

    // Buang sufiks float ".0"
    v = v.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');

    // Buang semua karakter non-digit
    const digits = v.replace(/\D+/g, '');
    if (!digits) return null;

    // Buang SATU nol di depan (leading 0 lokal): 0812... -> 812...
    const local = digits.charAt(0) === '0' ? digits.slice(1) : digits;

    // national = nomor tanpa prefiks 62. Perhatikan: prefiks 62 baru
    // ditambahkan SEKALI di akhir. Kalau langsung menambah '62' di sini
    // lalu menambahkannya lagi saat return, hasilnya '626281234567890' -
    // nomor yang tidak bisa dikirim ke siapa pun.
    let national;
    if (local.indexOf('62') === 0) national = local.slice(2);
    else if (local.indexOf('8') === 0) national = local;
    else return null;

    if (!/^[1-9][0-9]{7,13}$/.test(national)) return null;

    return '62' + national;
  },

  /**
   * Format nomor Indonesia untuk tampilan: 628123456789 -> 0812-3456-789.
   *
   * @param {string} phone
   * @returns {string}
   */
  prettyPhone: function (phone) {
    const v = String(phone || '');
    if (!/^62\d{8,13}$/.test(v)) return v || '-';

    // Buang prefiks 62, kembalikan nol depan, lalu kelompokkan 4-4-sisa.
    const local = '0' + v.slice(2);
    return local.replace(/(\d{4})(\d{4})(\d+)/, '$1-$2-$3');
  }
};
