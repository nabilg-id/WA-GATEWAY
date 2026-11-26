<?php
declare(strict_types=1);

/**
 * WA SCHEDULE - logika murni untuk import sheet + jadwal pesan.
 *
 * Berkas ini TIDAK menyentuh database dan tidak butuh HTTP, jadi seluruh
 * isinya bisa diuji tanpa MySQL (lihat tests/test_schedule.php). Yang
 * butuh database ada di ScheduleRepo (lib/repository.php).
 *
 * Alur fitur:
 *   file Excel (disimpan CSV/TSV)
 *     -> parseDelimited()      : isi file jadi baris & kolom
 *     -> mapHeader()           : cari kolom nomor / pesan / tanggal / jam
 *     -> itemFromRow()         : satu baris jadi satu item jadwal
 *     -> validateBatch()       : buang duplikat, potong melebihi batas
 *     -> (ScheduleRepo)        : simpan ke scheduled_messages
 *     -> (gateway dispatch)    : saat waktunya tiba, masukkan ke
 *                                message_queue dengan jarak antar pesan
 *
 * Normalisasi nomor TIDAK diulang di sini: memakai Validate::normalizePhone()
 * supaya aturan "nomor Indonesia apa yang valid" hanya hidup di satu tempat.
 */

final class Schedule
{
    /** Batas jumlah baris per sekali import. */
    public const MAX_BATCH = 500;

    /** Batas panjang pesan (WhatsApp: 4096 karakter). */
    public const MAX_TEXT_LEN = 4096;

    /** Jarak antar pesan default (detik) kalau form tidak diisi. */
    public const GAP_MIN_DEFAULT = 30;
    public const GAP_MAX_DEFAULT = 90;

    /** Ceiling jarak antar pesan (1 jam). Tanpa ini salah ketik 999999
     *  akan menjadwalkan pesan 11 hari kemudian. */
    public const GAP_MAX_LIMIT = 3600;

    /** Jarak minimum yang boleh dipakai, Even kalau form mengnolkan. */
    public const GAP_FLOOR = 1;

    /**
     * Alias nama kolom yang dikenali.
     *
     * PENTING: daftar ini harus SAMA PERSIS dengan Sheet.HEADER_ALIASES di
     * php/js/core/sheet.js. Preview di browser memakainya, penyimpanan
     * memakainya - kalau keduanya berbeda, user melihat "valid" lalu
     * ditolak saat disimpan. Test frontend (tests/unit/sheet.test.js)
     * membandingkan kedua daftar itu secara otomatis.
     *
     * @var array<string,array<int,string>>
     */
    public const HEADER_ALIASES = [
        'phone' => [
            'nomor', 'no', 'no hp', 'nohp', 'no. hp', 'nomor hp', 'nomor whatsapp',
            'no whatsapp', 'nomor tujuan', 'tujuan', 'target', 'telepon', 'telp',
            'phone', 'phone number', 'wa', 'whatsapp', 'msisdn', 'contact',
            // Kunci kanonik yang dipakai API (frontend mengirim bentuk ini).
            'to', 'recipient',
        ],
        'message' => [
            'pesan', 'isi pesan', 'isi', 'text', 'message', 'konten', 'content',
            'body', 'chat',
        ],
        'date' => [
            'tanggal', 'tgl', 'tgll', 'date', 'hari', 'day',
            'scheduled at', 'send at', 'tgl kirim',
        ],
        'time' => [
            'jam', 'time', 'waktu', 'pukul', 'hour',
        ],
        'when' => [
            'kapan', 'when', 'datetime', 'tanggal jam', 'jadwal', 'kirim pada',
        ],
    ];

    /** Nama bulan (Indonesia + Inggris) untuk tanggal bergaya "9 Okt 2026". */
    private const MONTHS = [
        'jan' => 1, 'january' => 1,
        'feb' => 2, 'februari' => 2, 'february' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'agu' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'november' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    /** Kata kunci tanggal relatif yang dipakai orang di daftar manual. */
    private const RELATIVE_DAYS = [
        'hariini' => 0,
        'besok' => 1,
        'lusa' => 2,
    ];

    private function __construct()
    {
    }

    // =====================================================================
    // Jarak antar pesan (anti-ban)
    // =====================================================================

    /**
     * Sanitasi rentang jarak antar pesan (detik).
     *
     * Semua inputan yang salah TIDAK ditolak, tapi diganti default. Alasannya
     * jarak antar pesan adalahIMAGE pengaman - kalau form gagal dibaca dan
     * jeda jadi 0, gateway justru mengirim semua pesan tanpa jeda, persis
     * hal yang harus dicegah.
     *
     * @param mixed $min nilai dari form (bisa string, null, atau tidak valid)
     * @param mixed $max
     * @return array{min:int,max:int}
     */
    /**
     * Gap untuk PUT jadwal, yang boleh hanya membawa salah satu sisinya.
     * Sisi yang tidak dikirim memakai nilai baris yang sudah ada, supaya
     * mengubah min tidak diam-diam menimpa max dengan default.
     */
    public static function gapForUpdate(array $body, array $row): array
    {
        $min = array_key_exists('delay_min_sec', $body) ? $body['delay_min_sec'] : ($row['delay_min_sec'] ?? null);
        $max = array_key_exists('delay_max_sec', $body) ? $body['delay_max_sec'] : ($row['delay_max_sec'] ?? null);
        return self::normalizeGap($min, $max);
    }

    /**
     * Gap untuk create dan preview/import. Nilai dari form menang; yang
     * kosong atau tidak dikirim memakai setting ($setMin, $setMax).
     *
     * Fungsi murni supaya aturan ini bisa diuji tanpa DB. sched_gap() di
     * routes/schedule.php hanya membaca Settings lalu memanggil ini.
     */
    public static function resolveGap(array $body, int $setMin, int $setMax): array
    {
        $min = (isset($body['delay_min_sec']) && $body['delay_min_sec'] !== '') ? $body['delay_min_sec'] : $setMin;
        $max = (isset($body['delay_max_sec']) && $body['delay_max_sec'] !== '') ? $body['delay_max_sec'] : $setMax;
        return self::normalizeGap($min, $max);
    }

    public static function normalizeGap($min, $max): array
    {
        $lo = self::sanitizeGap($min, self::GAP_MIN_DEFAULT);
        $hi = self::sanitizeGap($max, self::GAP_MAX_DEFAULT);

        // min > max = tertukar di form. DITUKAR, bukan ditolak: user tetap
        // bermaksud menjadwalkan pesan, menolak import karena urutan tertukar
        // hanya bikin dia mengulang tanpa tahu apa yang salah.
        if ($lo > $hi) {
            $tmp = $lo;
            $lo = $hi;
            $hi = $tmp;
        }

        return ['min' => $lo, 'max' => $hi];
    }

    /**
     * Satu sisi rentang: angka valid > clamp ceiling > default.
     *
     * @param mixed $value
     */
    private static function sanitizeGap($value, int $fallback): int
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return $fallback;
        }
        if (!is_numeric($value)) {
            return $fallback;
        }

        $n = (int) $value;
        if ($n <= 0) {
            return $fallback;
        }

        return min($n, self::GAP_MAX_LIMIT);
    }

    /**
     * Jarak acak (detik) di antara min dan max, inklusif.
     *
     * Tidak pernah 0 walau min = max = 0: pesan yang keluar pada detik
     * yang sama dengan pesan sebelumnya tidak dianggap "jarak" sama sekali.
     */
    public static function pickGapSec(int $min, int $max): int
    {
        $lo = max(self::GAP_FLOOR, min($min, $max));
        $hi = max(self::GAP_FLOOR, max($min, $max));

        if ($hi > PHP_INT_MAX - $lo) {
            $hi = $lo;   // jaga agar random_int tidak overflow
        }

        return random_int($lo, $hi);
    }

    /**
     * Kapan pesan berikutnya boleh dikirim.
     *
     * Dipakai untuk menghitung next_attempt_at tiap baris message_queue,
     * jadi 100 pesan tidak keluar dalam 100 detik.
     *
     * @param string $prevAt waktu pengiriman sebelumnya ('Y-m-d H:i:s')
     */
    public static function nextSendAt(string $prevAt, int $min, int $max): string
    {
        $prev = strtotime($prevAt);
        if ($prev === false) {
            $prev = time();
        }

        return date('Y-m-d H:i:s', $prev + self::pickGapSec($min, $max));
    }

    /**
     * Waktu mulai dari form -> 'Y-m-d H:i:s', atau null kalau tidak dibaca.
     *
     * Form "tanggal mulai" sengaja menerima tulisan bebas supaya operator
     * bisa mengetik "besok 09:00" seperti di parseWhen(). Bedanya: di sini
     * tidak ada kolom jam terpisah, jadi teks harus memuat keduanya.
     *
     * @param mixed $raw
     */
    public static function normalizeBaseTime($raw): ?string
    {
        if ($raw === null || $raw === '' || is_array($raw) || is_object($raw)) {
            return null;
        }
        $v = trim((string) $raw);
        if ($v === '') {
            return null;
        }

        $ts = strtotime($v);
        if ($ts === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $ts);
    }

    /**
     * Sebarkan waktu kirim dari satu titik mulai, seauan gap yang dipilih.
     *
     * Ini yang membuat alur "satu tanggal, N pesan" benar-benar berjarak.
     * Tanpa fungsi ini, `delay_min_sec`/`delay_max_sec` hanya tersimpan di
     * database tanpa pernah dipakai - nilai yang tampil di UI tapi tidak
     * berefek, persis kelas bug yang sama seperti MESSAGE_DELAY_MIN dulu.
     *
     * Aturan:
     *   - pesan pertama tepat pada $base
     *   - pesan berikutnya = sebelumnya + gap acak dalam [min, max]
     *   - gap tidak pernah 0, jadi dua pesan tidak pernah pada detik sama
     *   - hanya baris yang valid ikut dihitung; baris yang ditolak tidak
     *    mengonsumsi satu slot jeda pun
     *
     * @param array<int,array> $items hasil itemsFromCsv()/itemsFromRows()
     * @param string            $base  'Y-m-d H:i:s'
     * @param int               $min   gap minimum (detik)
     * @param int               $max   gap maksimum (detik)
     * @param bool              $spread false = jangan sentuh waktu yang sudah ada
     * @return array<int,array> salinan baru; $items tidak diubah
     */
    public static function applyGap(
        array $items,
        string $base,
        $min,
        $max,
        bool $spread = true
    ): array {
        if ($items === []) {
            return [];
        }

        // spread=false: file sudah punya waktu sendiri per baris, itu yang
        // diperbuat user. Menimpanya dengan hitungan kita berarti mengabaikan
        // pilihan eksplisit dia.
        if (!$spread) {
            return array_map(static function (array $i) { return $i; }, $items);
        }

        $startTs = strtotime($base);
        if ($startTs === false) {
            $startTs = time();
        }

        $gap  = self::normalizeGap($min, $max);
        $prev = $startTs;

        $out = [];
        foreach ($items as $item) {
            $copy = $item;

            if (($copy['ok'] ?? false) === false) {
                // Baris cacat tidak dihitung, tapi juga tidak menghapus
                // jadwalnya sendiri.
                $out[] = $copy;
                continue;
            }

            if (!isset($copy['data']) || !is_array($copy['data'])) {
                $out[] = $copy;
                continue;
            }

            $copy['data']['scheduled_at'] = date('Y-m-d H:i:s', $prev);
            $prev = $prev + self::pickGapSec($gap['min'], $gap['max']);
            $out[] = $copy;
        }

        return $out;
    }

    // =====================================================================
    // Parsing isi file import
    // =====================================================================

    /**
     * Tebak pemisah kolom dari baris pertama yang tidak kosong.
     *
     * Excel "Save As CSV" menghasilkan koma; menyalin blok lalu paste ke
     * notepad sering jadi tab. Dua-duanya harus bisa dibaca tanpa asking
     * user.
     *
     * Pemisah checked DENGAN urutan prioritas (pertama menang saat seri):
     *   ; , tab
     * Koma menang saat seri dengan tab, karena pesan WhatsApp sering
     * memuat tab (baris baru) tapi file yang sengaja dipisah tab hampir
     * tidak pernah pakai koma di header.
     */
    public static function detectDelimiter(string $raw): string
    {
        $firstLine = '';
        foreach (preg_split('/\r\n|\n|\r/', $raw) as $line) {
            if (trim($line) !== '') {
                $firstLine = $line;
                break;
            }
        }

        $best     = ',';
        $bestHits = 0;

        foreach ([';', ',', "\t"] as $cand) {
            $hits = substr_count($firstLine, $cand);
            if ($hits > $bestHits) {
                $best = $cand;
                $bestHits = $hits;
            }
        }

        return $best;
    }

    /**
     * Baca isi file delimited jadi array of array of string.
     *
     * Scanner sendiri, bukan str_getcsv per baris, karena pesan WhatsApp
     * sering mengandung baris baru di dalam quoted field:
     *     0812,"Halo
     *     dunia"
     * str_getcsv akan memecahnya jadi dua baris dan menggeser semua kolom
     * setelahnya.
     *
     * Yang ditangani: BOM Excel, CRLF/LF/CR, quote RFC4180 dengan escape
     * "" , baris kosong, dan baris yang jumlah kolomnya tidak sama.
     *
     * @return array<int,array<int,string>>
     */
    public static function parseDelimited(string $raw, string $delimiter = ''): array
    {
        // BOM: Excel Windows menulis EF BB BF di depan file. Kalau dibiarkan,
        // header pertama jadi "\xEF\xBB\xBFnomor" dan kolom tidak ketemu.
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }

        if (trim($raw) === '') {
            return [];
        }

        if ($delimiter === '') {
            $delimiter = self::detectDelimiter($raw);
        }

        $rows   = [];
        $row    = [];
        $field  = '';
        $inQuote = false;
        $len    = strlen($raw);
        $hasField = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $raw[$i];

            if ($inQuote) {
                if ($ch === '"') {
                    // "" di dalam quote = satu karakter "
                    if ($i + 1 < $len && $raw[$i + 1] === '"') {
                        $field .= '"';
                        $i++;
                        continue;
                    }
                    $inQuote = false;
                    continue;
                }
                $field .= $ch;
                continue;
            }

            if ($ch === '"' && $field === '') {
                $inQuote  = true;
                $hasField = true;
                continue;
            }

            if ($delimiter !== '' && $ch === $delimiter) {
                $row[]    = $field;
                $field    = '';
                $hasField = true;
                continue;
            }

            if ($ch === "\r" || $ch === "\n") {
                if ($ch === "\r" && $i + 1 < $len && $raw[$i + 1] === "\n") {
                    $i++;
                }
                $row[]    = $field;
                $field    = '';
                $hasField = false;
                if (self::rowIsBlank($row)) {
                    $row = [];
                } else {
                    $rows[] = $row;
                }
                $row = [];
                continue;
            }

            $field .= $ch;
            if (trim($ch) !== '') {
                $hasField = true;
            }
        }

        // Sisa isi setelah baris terakhir (file yang tidak diakhiri newline).
        if ($field !== '' || $hasField || $row !== []) {
            $row[] = $field;
            if (!self::rowIsBlank($row)) {
                $rows[] = $row;
            }
        }

        return self::padRows($rows);
    }

    /**
     * Baris yang semua kolomnya kosong (sisa baris di file Excel) bukan data.
     *
     * @param array<int,string> $row
     */
    private static function rowIsBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }
        return true;
    }

    /**
     * Samakan jumlah kolom semua baris dengan baris terpanjang.
     *
     * File Excel yang rusak / diedit manual sering punya baris pendek.
     * Padding membuat akses kolom di itemFromRow() aman tanpa perlu cek
     * isset() di setiap sel.
     *
     * @param array<int,array<int,string>> $rows
     * @return array<int,array<int,string>>
     */
    private static function padRows(array $rows): array
    {
        $width = 0;
        foreach ($rows as $r) {
            $width = max($width, count($r));
        }

        foreach ($rows as $i => $r) {
            for ($c = count($r); $c < $width; $c++) {
                $rows[$i][$c] = '';
            }
        }

        return $rows;
    }

    // =====================================================================
    // Pemetaan kolom
    // =====================================================================

    /**
     * Petakan indeks kolom untuk field yang dikenali.
     *
     * @param array<int,mixed> $header baris pertama sheet
     * @return array{phone:?int,message:?int,date:?int,time:?int}
     */
    public static function mapHeader(array $header): array
    {
        $map = ['phone' => null, 'message' => null, 'date' => null, 'time' => null];

        foreach ($header as $idx => $cell) {
            $key = self::normalizeHeader((string) $cell);
            if ($key === '') {
                continue;
            }

            foreach (self::HEADER_ALIASES as $field => $aliases) {
                // "kapan" sudah berisi tanggal + jam dalam satu sel, jadi
                // dipetakan ke date saja. parseWhen() akan membacanya
                // sebagai satu nilai dan kolom jam tetap opsional.
                $target = $field === 'when' ? 'date' : $field;
                if ($map[$target] !== null) {
                    continue;   // kolom pertama yang cocok menang
                }
                if (in_array($key, $aliases, true)) {
                    $map[$target] = (int) $idx;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Normalisasi nama kolom: lowercase, spasi dirapatkan, karakter
     * dekoratif dibuang ("No. HP *", "  NAMA  ", "scheduled_at").
     */
    private static function normalizeHeader(string $raw): string
    {
        $s = strtolower(trim($raw));
        // underscore -> spasi: kunci kanonik API (scheduled_at) harus
        // punya alias yang sama dengan versi "scheduled at".
        $s = str_replace('_', ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        // buang karakter dekoratif di tepi: * . : - _
        $s = trim($s, "*.:-_ ");
        $s = preg_replace('/\s*([.\-:])\s*/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

        return trim($s);
    }

    // =====================================================================
    // Waktu kirim
    // =====================================================================

    /**
     * Serial tanggal Excel -> 'Y-m-d'.
     *
     * Excel tidak menyimpan tanggal sebagai teks. Kolom yang diformat sebagai
     * tanggal menyimpan ANGKA: 2026-10-10 = 46306. Kalau angka ini diteruskan
     * apa adanya ke parseWhen(), dia ditolak sebagai tanggal tidak valid.
     * Kalau suatu saat lolos tanpa sengaja, jauh lebih buruk: jadwalnya bisa
     * mendarat di tahun 1902, karena angka sekecil itu dibaca sebagai offset
     * hari yang nyaris nol.
     *
     * Basisnya 1899-12-30, bukan 12-31: Excel punya lompatan hari di 1900
     * (29 Februari fiktif) dan itu sudah jadi bagian dari format, jadi
     * memakai 12-31 akan menggeser SEMUA tanggal satu hari.
     *
     * Rentang dibatasi 1..2958465 (= 9999-12-31). Tanpa batas, angka yang
     * sebenarnya jam - misalnya 1400 yang diketik di kolom jam - akan
     * dikira tanggal dan jadi tahun 2156.
     *
     * @return string|null null kalau di luar rentang yang masuk akal
     */
    public static function excelSerialToDate(float $serial): ?string
    {
        $days = (int) floor($serial);

        if ($days < 1 || $days > 2958465) {
            return null;
        }

        $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC'));
        return $base->modify('+' . $days . ' days')->format('Y-m-d');
    }

    /**
     * Sel tanggal dari file .xlsx: kalau isinya serial Excel, ubah jadi
     * 'Y-m-d'.
     *
     * Sel dari .xlsx bisa berupa teks (kalau operator memformat kolomnya
     * sebagai Teks, atau kalau file-nya dibuat Xlsx::write) ATAU angka
     * (kalau kolomnya diformat sebagai Tanggal di Excel).
     *
     * Yang TIDAK diubah: nilai di luar rentang serial yang masuk akal.
     * Baris jam seperti `1400` dan tanggal ngawur seperti `32/13/2026` sudah
     * ditangani parseWhen() dengan pesan yang benar. Di sini cukup
     * opportunistik: kalau rentangnya cocok, konversi; kalau tidak,
     * biarkan. Konversi yang "terbakar" di sini akan mengubah `1400` jadi
     * tanggal tahun 2153 - dan kolom jam tidak seharusnya pernah jadi
     * tanggal sama sekali.
     */
    private static function excelDateCell(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || !preg_match('/^\d{1,6}$/', $raw)) {
            return $raw;
        }

        $tanggal = self::excelSerialToDate((float) $raw);
        return $tanggal ?? $raw;
    }

    /**
     * Ubah input sheet menjadi 'Y-m-d H:i:s'.
     *
     * Format yang diterima:
     *   2026-10-09 14:30     2026/10/09 14:30     2026-10-09T14:30
     *   09/10/2026 14:30     09-10-2026 14:30     9 Okt 2026 14:30
     *   besok 07:00          lusa 07:00           hari ini 07:00
     *
     * Tanggal tanpa jam memakai $defaultTime - TIDAK 00:00, karena 00:00
     * membuat semua pesan menumpuk di tengah malam (pola paling gampang
     * ketahuan sistem anti-spam WhatsApp).
     *
     * @return string|null null kalau tidak bisa dibaca
     */
    public static function parseWhen(
        string $dateValue,
        string $timeValue = '',
        ?string $now = null,
        string $defaultTime = '09:00'
    ): ?string {
        $raw = preg_replace('/\s+/u', ' ', trim($dateValue)) ?? trim($dateValue);

        if ($raw === '') {
            // Tanggal boleh kosong kalau jam ada di kolom terpisah? Tidak -
            // tanpa tanggal, "14:30" berarti hari ini, dan itu menebak
            // tanggal tanpa sepengetahuan user.
            return null;
        }

        $nowTs = $now !== null ? strtotime($now) : time();
        if ($nowTs === false) {
            $nowTs = time();
        }

        // ---- kata relatif: besok / lusa / hari ini -----------------------
        if (preg_match('/^(hari\s*ini|besok|lusa)\s*(.*)$/iu', $raw, $m)) {
            $dayKey = strtolower(preg_replace('/\s+/u', '', $m[1]) ?? $m[1]);
            if (!isset(self::RELATIVE_DAYS[$dayKey])) {
                return null;
            }
            $offset = self::RELATIVE_DAYS[$dayKey];
            $date   = date('Y-m-d', strtotime('+' . $offset . ' day', $nowTs));

            $timeSrc = trim($m[2]);
            if ($timeSrc === '') {
                $timeSrc = $timeValue !== '' ? trim($timeValue) : $defaultTime;
            }

            $time = self::normalizeTimePart($timeSrc);

            return $time === null ? null : $date . ' ' . $time;
        }

        // ---- pisahkan jam yang menempel di string tanggal ----------------
        $timeInRaw = '';
        if (preg_match('/^(.*?)\s+(\d{1,2}[:.]\d{2}(?::\d{2})?)$/u', $raw, $m)) {
            $raw      = trim($m[1]);
            $timeInRaw = $m[2];
        } elseif (preg_match('/^(.*?)T(\d{1,2}[:.]\d{2}(?::\d{2})?)$/u', $raw, $m)) {
            $raw      = trim($m[1]);
            $timeInRaw = $m[2];
        }

        $date = self::resolveDatePart($raw);
        if ($date === null) {
            return null;
        }

        if ($timeInRaw !== '') {
            $timeSrc = $timeInRaw;
        } elseif (trim($timeValue) !== '') {
            $timeSrc = trim($timeValue);
        } else {
            $timeSrc = $defaultTime;
        }

        $time = self::normalizeTimePart($timeSrc);

        return $time === null ? null : $date . ' ' . $time;
    }

    /**
     * Tanggal saja -> 'Y-m-d', atau null kalau tidak bisa dibaca.
     */
    private static function resolveDatePart(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        // YYYY-MM-DD (tahun di depan - unambiguous)
        if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$#', $raw, $m)) {
            return self::ymd((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // DD/MM/YYYY - format Indonesia. Regex saja tidak cukup:
        // '31/02/2026' lolos pola tapi tanggal itu tidak ada di kalender.
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $raw, $m)) {
            return self::ymd((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        // "9 Okt 2026" / "9 October 2026"
        if (preg_match('/^(\d{1,2})\s+([a-z]{3,9})\.?\s+(\d{4})$/iu', $raw, $m)) {
            $month = self::MONTHS[strtolower($m[2])] ?? null;
            if ($month === null) {
                return null;
            }
            return self::ymd((int) $m[3], $month, (int) $m[1]);
        }

        return null;
    }

    /** checkdate() yang mengembalikan string 'Y-m-d' atau null. */
    private static function ymd(int $y, int $m, int $d): ?string
    {
        if (!checkdate($m, $d, $y)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /**
     * Jam -> 'HH:MM:SS', atau null kalau tidak valid.
     *
     * Titik diterima sebagai pemisah ("14.30") karena locale Indonesia
     * menulis jam seperti itu.
     */
    private static function normalizeTimePart(string $raw): ?string
    {
        $s = trim(str_replace('.', ':', trim($raw)));
        if ($s === '') {
            return null;
        }

        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $s, $m)) {
            return null;
        }

        $h = (int) $m[1];
        $i = (int) $m[2];
        $sec = isset($m[3]) ? (int) $m[3] : 0;

        if ($h > 23 || $i > 59 || $sec > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $h, $i, $sec);
    }

    // =====================================================================
    // Baris sheet -> item jadwal
    // =====================================================================

    /**
     * Ubah satu baris sheet menjadi satu item jadwal.
     *
     * Semua error dikumpulkan sekaligus, bukan berhenti di error pertama:
     * kalau import 200 baris dan 3 salah, user harus tahu 3 baris itu dalam
     * satu kali veja, bukan 3 kali.
     *
     * @param array<int,mixed>        $row      baris dari parseDelimited()
     * @param array<string,?int>      $map      hasil mapHeader()
     * @param array<string,mixed>      $defaults {message, default_time}
     * @return array{ok:bool,skip:bool,errors:array<int,string>,data:?array}
     */
    public static function itemFromRow(
        array $row,
        array $map,
        array $defaults = [],
        ?string $now = null
    ): array {
        // Baris kosong total = sisa baris di file Excel. Bukan error.
        $hasAnyCell = false;
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                $hasAnyCell = true;
                break;
            }
        }
        if (!$hasAnyCell) {
            return ['ok' => false, 'skip' => true, 'errors' => [], 'data' => null];
        }

        $errors = [];

        // ---- nomor -------------------------------------------------------
        $phoneRaw = self::cell($row, $map['phone'] ?? null);
        $phone    = self::normalizePhoneCell($phoneRaw);
        if ($phone === null) {
            $errors[] = 'nomor tidak valid';
        }

        // ---- pesan -------------------------------------------------------
        $text = self::cell($row, $map['message'] ?? null);
        if ($text === '') {
            $text = trim((string) ($defaults['message'] ?? ''));
        }
        if ($text === '') {
            $errors[] = 'pesan kosong';
        } elseif (mb_strlen($text) > self::MAX_TEXT_LEN) {
            $errors[] = 'pesan maksimal ' . self::MAX_TEXT_LEN . ' karakter';
        }

        // ---- waktu kirim -------------------------------------------------
        $dateRaw  = self::excelDateCell(self::cell($row, $map['date'] ?? null));
        $timeRaw  = self::excelDateCell(self::cell($row, $map['time'] ?? null));
        $whenRaw  = self::excelDateCell(self::cell($row, $map['when'] ?? null));
        $defaultT = (string) ($defaults['default_time'] ?? '09:00');
        $startAt  = trim((string) ($defaults['start_at'] ?? ''));

        $scheduledAt = null;
        if ($dateRaw === '' && $timeRaw === '' && $whenRaw === '') {
            // Tidak ada waktu di baris ini. Boleh kalau operator sudah
            // memilih tanggal mulai satu kali untuk seluruh file - waktu
            // tiap baris dihitung nanti oleh applyGap() dari titik itu.
            if ($startAt !== '') {
                $scheduledAt = self::normalizeBaseTime($startAt);
                if ($scheduledAt === null) {
                    $errors[] = 'tanggal mulai tidak valid';
                }
            } else {
                $errors[] = 'waktu kirim tidak terisi';
            }
        } else {
            $scheduledAt = self::parseWhen(
                $dateRaw !== '' ? $dateRaw : $whenRaw,
                $timeRaw,
                $now,
                $defaultT
            );
            if ($scheduledAt === null) {
                $errors[] = 'waktu kirim tidak valid';
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'skip' => false, 'errors' => $errors, 'data' => null];
        }

        return [
            'ok'     => true,
            'skip'   => false,
            'errors' => [],
            'data'   => [
                'target_phone' => $phone,
                'target_jid'   => $phone . '@s.whatsapp.net',
                'text'         => $text,
                'scheduled_at' => $scheduledAt,
            ],
        ];
    }

    /**
     * Ambil isi satu sel dengan toleransi indeks hilang.
     *
     * @param array<int,mixed> $row
     */
    private static function cell(array $row, ?int $idx): string
    {
        if ($idx === null || !array_key_exists($idx, $row)) {
            return '';
        }
        $v = $row[$idx];
        if (is_array($v) || is_object($v) || $v === null) {
            return '';
        }
        return trim((string) $v);
    }

    /**
     * Nomor dari file Excel -> nomor Indonesia ternormalisasi.
     *
     * Dua artefak Excel yang WAJIB ditangani karena user memIMPORT dari
     * Excel, bukan mengetik manual:
     *   8.12346E+10   : kolom angka Narrow tampil scientific notation
     *   081234567890.0: kolom angka menyimpan float
     *
     * Catatan jujur: scientific notation MEMBUANG digit (8.12346E+10 hanya
     * menyimpan 81234600000). Digit yang hilang tidak bisa dikembalikan -
     * itu Excel yang memotong, bukan parser ini. Yang bisa kita lakukan
     * adalah tidak menolak import, dan memberi tahu user lewat contoh
     * template bahwa kolom nomor sebaiknya diformat sebagai Text.
     */
    public static function normalizePhoneCell(string $raw): ?string
    {
        $v = trim($raw);
        if ($v === '') {
            return null;
        }

        // 8.12346E+10 / 1,23E+11 -> angka penuh
        if (preg_match('/^\s*[+-]?\d+[.,]?\d*\s*[eE]\s*[+-]?\d+\s*$/', $v)) {
            $asFloat = (float) str_replace([',', ' '], '', $v);
            if ($asFloat > 0) {
                $v = number_format($asFloat, 0, '.', '');
            }
        }

        // Buang sufiks float ".0"
        $v = preg_replace('/(\.\d*?)0+$/', '$1', $v) ?? $v;
        $v = preg_replace('/\.$/', '', $v) ?? $v;

        return Validate::normalizePhone($v);
    }

    // =====================================================================
    // Validasi batch
    // =====================================================================

    /**
     * Bersihkan hasil itemFromRow(): buang baris kosong, pisahkan yang
     * salah, buang duplikat, dan potong yang melebihi batas.
     *
     * Duplikat di sini berarti: nomor + waktu + isi pesan sama persis. Nomor yang sama
     * dengan waktu BERBEDA tetap dibolehkan - itu memang pesan susulan.
     *
     * @param array<int,array> $items hasil itemFromRow()
     * @param int              $max  0 = pakai self::MAX_BATCH
     * @return array{
     *     items:array<int,array>,
     *     rejected:array<int,array{row:int,errors:array<int,string>}>,
     *     duplicates:int,
     *     overflow:int
     * }
     */
    public static function validateBatch(array $items, int $max = 0): array
    {
        $limit = $max > 0 ? $max : self::MAX_BATCH;

        $out       = ['items' => [], 'rejected' => [], 'duplicates' => 0, 'overflow' => 0];
        $seen      = [];

        foreach (array_values($items) as $i => $item) {
            $rowNo = isset($item['row']) ? (int) $item['row'] : $i + 1;

            // Baris kosong dilewati diam-diam.
            if (!empty($item['skip'])) {
                continue;
            }

            if (empty($item['ok']) || empty($item['data'])) {
                $out['rejected'][] = [
                    'row'    => $rowNo,
                    'errors' => array_values((array) ($item['errors'] ?? ['baris tidak valid'])),
                ];
                continue;
            }

            $d     = $item['data'];
            $key   = $d['target_phone'] . '|' . $d['scheduled_at'] . '|' . $d['text'];

            if (isset($seen[$key])) {
                $out['duplicates']++;
                continue;
            }
            $seen[$key] = true;

            if (count($out['items']) >= $limit) {
                $out['overflow']++;
                continue;
            }

            $out['items'][] = $item;
        }

        return $out;
    }

    // =====================================================================
    // Pintasan: file / JSON -> daftar item siap simpan
    // =====================================================================

    /**
     * Bentuk hasil yang sama untuk itemsFromCsv() dan itemsFromRows(),
     * supaya handler API tidak perlu tahu dari mana datanya.
     *
     * @param array<int,array<string,mixed>> $items
     * @return array{
     *     items:array<int,array>, rejected:array<int,array>,
     *     duplicates:int, overflow:int, header:array<int,string>,
     *     mapped:array<string,?int>, total_rows:int, error:string
     * }
     */
    private static function emptyResult(): array
    {
        return [
            'items'      => [],
            'rejected'   => [],
            'duplicates' => 0,
            'overflow'   => 0,
            'header'     => [],
            'mapped'     => ['phone' => null, 'message' => null, 'date' => null, 'time' => null],
            'total_rows' => 0,
            'error'      => '',
        ];
    }

    /**
     * Cek kolom wajib hasil pemetaan header.
     *
     * Pesan errornya menyebut kolom yang kurang, bukan "import gagal" -
     * user harus tahu apa yang harus ditambah di Excel-nya.
     *
     * Kolom tanggal TIDAK wajib kalau operator sudah memilih satu tanggal
     * mulai di form (`start_at`). Itu alur broadcast yang sebenarnya dipakai:
     * file cuma berisi nomor + pesan, dan sistem yang sebarkan waktunya.
     * Menuntut kolom tanggal di semua baris hanya memaksa user mengisi
     * kolom yang isinya sama N kali.
     *
     * @param array<string,?int> $mapped
     * @param bool               $requireDate false = boleh tanpa kolom tanggal
     */
    private static function missingColumns(
        array $mapped,
        bool $requireDate = true,
        bool $requireMessage = true
    ): string
    {
        $labels = [
            'phone'   => 'nomor',
            'message' => 'pesan',
        ];

        $missing = [];
        foreach ($labels as $field => $label) {
            if ($field === 'message' && !$requireMessage) {
                continue;
            }
            if ($mapped[$field] === null) {
                $missing[] = $label;
            }
        }

        if ($requireDate && $mapped['date'] === null) {
            $missing[] = 'tanggal/jam';
        }

        if ($missing === []) {
            return '';
        }

        // Kalau yang kurang kolom tanggal, sebutkan KEDUA jalan keluar.
        // Menolak import tanpa menjelaskan alternatif hanya memaksa user
        // menebak, dan alur yang sebenarnya dipakai justru yang tanpa
        // kolom tanggal.
        if ($mapped['date'] === null) {
            return 'Kolom wajib tidak ditemukan di file: ' . implode(', ', $missing)
                 . '. Tambahkan kolom tanggal/jam, atau pilih "Tanggal Mulai" di form '
                 . '(kalau begitu semua pesan dikirim dari satu waktu lalu dijaraki). '
                 . 'Contoh header yang bisa dibaca: nomor,pesan,tanggal,jam';
        }

        // Kolom pesan tidak ada tapi operator memilih template: sebutkan
        // itu sebagai jalan keluar yang sudah dipakai, supaya pesan error
        // tidak terasa seperti "!tidak bisa".
        if (!$requireMessage) {
            return 'Kolom wajib tidak ditemukan di file: ' . implode(', ', $missing)
                 . '. Contoh header yang bisa dibaca: nomor,pesan,tanggal,jam';
        }

        return 'Kolom wajib tidak ditemukan di file: ' . implode(', ', $missing)
             . '. Contoh header yang bisa dibaca: nomor,pesan,tanggal,jam';
    }

    /**
     * Apakah kolom PESAN masih wajib untuk import ini.
     *
     * Kalau operator memilih satu template pesan di form WA Schedule, setiap
     * baris yang pesannya kosong akan memakai template itu. Menuntut kolom
     * PESAN dalam keadaan itu memaksa mengisi N kali isinya sama - dan
     * membuat file yang isinya nomor saja tidak bisa dipakai sama sekali.
     *
     * Baris yang sudah punya pesan sendiri tetap memakai pesan sendiri, jadi
     * meng-longgar relaxation ini tidak bisa menimpa pesan yang diketik manual.
     *
     * @param array<string,mixed> $defaults
     */
    private static function needsMessageColumn(array $defaults): bool
    {
        return trim((string) ($defaults['message'] ?? '')) === '';
    }

    /**
     * File CSV/TSV (hasil "Save As" dari Excel) -> daftar item jadwal.
     *
     * @param array<string,mixed> $defaults {message, default_time}
     * @return array<int,mixed> lihat emptyResult()
     */
    public static function itemsFromCsv(string $csv, array $defaults = [], ?string $now = null): array
    {
        $rows = self::parseDelimited($csv);
        if ($rows === []) {
            $out            = self::emptyResult();
            $out['error']   = 'File kosong. Tidak ada baris untuk dibaca.';
            return $out;
        }

        $header = array_shift($rows);
        if ($rows === []) {
            $out          = self::emptyResult();
            $out['header'] = $header;
            $out['error'] = 'File hanya berisi header, tidak ada baris data.';
            return $out;
        }

        return self::itemsFromCells($header, $rows, $defaults, $now);
    }

    /**
     * File .xlsx asli -> daftar item jadwal.
     *
     * Bentuk kembaliannya SAMA PERSIS dengan itemsFromCsv(), karena hasilnya
     * langsung dipakai sched_cap() dan route yang sama. Kalau bentuknya beda,
     * preview akan melaporkan field yang tidak ada saat import.
     *
     * Dua hal yang sudah ditangani sebelum sampai ke sini:
     *
     * 1. Operator bisa mengetik tanggal dan nomor sebagai ANGKA di Excel.
     *    Nilainya dikonversi di itemFromRow(); lihat excelSerialToDate().
     * 2. Sel kosong di tengah tidak boleh menggeser kolom - Xlsx::read()
     *    menjaga posisi kolom dari atribut sel, bukan urutan.
     *
     * @param array<string,mixed> $defaults {message, default_time, start_at}
     * @return array<int,mixed> lihat emptyResult()
     */
    public static function itemsFromXlsx(
        string $binary,
        array $defaults = [],
        ?string $now = null
    ): array {
        if (!Xlsx::isXlsx($binary)) {
            $out          = self::emptyResult();
            $out['error'] = 'File bukan .xlsx yang valid. Unggah file Excel, '
                . 'atau pakai CSV.';
            return $out;
        }

        try {
            [, $rows] = Xlsx::read($binary);
        } catch (Throwable $e) {
            $out          = self::emptyResult();
            $out['error'] = 'File .xlsx tidak bisa dibaca. ' . $e->getMessage();
            return $out;
        }

        if ($rows === []) {
            $out          = self::emptyResult();
            $out['error'] = 'File kosong. Tidak ada baris untuk dibaca.';
            return $out;
        }

        $header = array_shift($rows);
        if ($rows === []) {
            $out          = self::emptyResult();
            $out['header'] = $header;
            $out['error'] = 'File hanya berisi header, tidak ada baris data.';
            return $out;
        }

        return self::itemsFromCells($header, $rows, $defaults, $now);
    }

    /**
     * Baris contoh untuk template jadwal.
     *
     * Dipisah dari penulisan file supaya format file bisa berubah tanpa
     * mengubah isi contoh yang harus dibaca operator.
     *
     * Dua versi karena ada dua alur yang sama-sama sah:
     *   - dengan tanggal : waktu berbeda per pengirim
     *   - tanpa tanggal  : satu tanggal untuk semua, dijaraki otomatis
     *
     * Contohnya SENGaja memuat koma dan tanda petik, karena pesan WhatsApp
     * memang begitu. Kalau escaping-nya rusak, kolom akan terbelah saat
     * diimpor dan operator akan mengira format template-nya yang salah.
     *
     * @param bool $withDate true = ada kolom tanggal + jam
     * @return array<int, array<int, string>>
     */
    public static function templateRows(bool $withDate): array
    {
        if (!$withDate) {
            return [
                ['nomor', 'pesan'],
                ['081234567890', 'Halo kak promo hari ini'],
                ['081234567891', 'Promo "spesial", 50% untuk hari ini'],
                ['081234567892', 'Terima kasih sudah belanja'],
            ];
        }

        return [
            ['nomor', 'pesan', 'tanggal', 'jam'],
            ['081234567890', 'Halo kak', 'besok', '14:30'],
            ['081234567891', 'Promo "spesial", 50%', 'besok', '08:00'],
            ['081234567892', 'Terima kasih sudah belanja', 'lusa', '19:30'],
        ];
    }

    /**
     * JSON dari browser (sudah di-parse, bukan file) -> daftar item jadwal.
     *
     * Kunci baris pertama dipakai sebagai header, jadi file yang dikirim
     * browser dan file yang diunggah user melewati jalur yang sama.
     *
     * @param array<int,mixed>    $rows
     * @param array<string,mixed> $defaults
     * @return array<int,mixed> lihat emptyResult()
     */
    public static function itemsFromRows(array $rows, array $defaults = [], ?string $now = null): array
    {
        if ($rows === []) {
            $out          = self::emptyResult();
            $out['error'] = 'Tidak ada baris untuk dijadwalkan.';
            return $out;
        }

        $clean = [];
        foreach (array_values($rows) as $row) {
            // Baris rusak (string / null / angka): bukan array, dilewati.
            if (!is_array($row)) {
                $clean[] = null;
                continue;
            }
            $clean[] = $row;
        }

        $first = null;
        foreach ($clean as $row) {
            if ($row !== null) {
                $first = $row;
                break;
            }
        }

        if ($first === null) {
            $out          = self::emptyResult();
            $out['error'] = 'Baris data tidak terbaca. Kirim ulang file.';
            return $out;
        }

        $header = array_keys($first);

        // Kolom wajib diperiksa dari baris pertama: kalau tidak ada kolom
        // nomor di baris pertama, seluruh file tidak bisa dipakai dan
        // lebih baik diselesaikan sekarang daripada menolak 400 baris.
        $mapped = self::mapHeader($header);
        $missing = self::missingColumns(
            $mapped,
            self::needsDateColumn($defaults),
            self::needsMessageColumn($defaults)
        );
        if ($missing !== '') {
            $out          = self::emptyResult();
            $out['header'] = $header;
            $out['error']  = $missing;
            return $out;
        }

        $items = [];
        foreach ($clean as $i => $row) {
            $rowNo = $i + 1;   // baris 1 = baris data pertama (header tidak dihitung)

            if ($row === null) {
                $items[] = self::rejectedRow($rowNo, ['baris tidak terbaca']);
                continue;
            }

            // Baris boleh punya kunci berbeda dari baris pertama: user
            // bisa menulis "tanggal" di satu baris dan "kapan" di baris
            // lain. Kalau dipaksa mengikuti header baris pertama, nilai
            // "kapan" akan dibuang diam-diam dan baris itu ditolak dengan
            // alasan yang tidak benar.
            $keys  = array_keys($row);
            $rowMap = ($keys === $header) ? $mapped : self::mapHeader($keys);

            $cells = [];
            foreach ($keys as $k) {
                $cells[] = $row[$k];
            }

            $item        = self::itemFromRow($cells, $rowMap, $defaults, $now);
            $item['row'] = $rowNo;
            $items[]     = $item;
        }

        return self::finish($header, $mapped, $items);
    }

    /**
     * Bentuk hasil final: validasi batch + ringkasan.
     *
     * @param array<int,string>   $header
     * @param array<string,?int> $mapped
     * @param array<int,array>    $items
     * @return array<int,mixed>
     */
    private static function finish(array $header, array $mapped, array $items): array
    {
        $out             = self::emptyResult();
        $out['header']   = array_map(static function ($c) { return (string) $c; }, $header);
        $out['mapped']   = $mapped;
        $out['total_rows'] = count($items);

        // Apakah waktu kirim berasal dari file. Kalau iya, applyGap() TIDAK
        // boleh menimpanya - user sudah menulis waktu itu sendiri.
        $out['has_dates'] = ($mapped['date'] !== null)
            || ($mapped['time'] !== null)
            || (($mapped['when'] ?? null) !== null);

        $clean = self::validateBatch($items);

        $out['items']      = $clean['items'];
        $out['rejected']   = $clean['rejected'];
        $out['duplicates'] = $clean['duplicates'];
        $out['overflow']   = $clean['overflow'];

        if ($out['items'] === [] && $out['rejected'] === []) {
            $out['error'] = 'Tidak ada baris valid untuk dijadwalkan.';
        }

        return $out;
    }

    /**
     * Baris yang ditolak, dibungkus supaya punya nomor baris.
     *
     * @param array<int,string> $errors
     * @return array{ok:bool,skip:bool,row:int,errors:array<int,string>,data:null}
     */
    private static function rejectedRow(int $rowNo, array $errors): array
    {
        return [
            'ok'     => false,
            'skip'   => false,
            'row'    => $rowNo,
            'errors' => $errors,
            'data'   => null,
        ];
    }

    /**
     * Pemrosesan yang dipakai kedua pintasan di atas.
     *
     * @param array<int,string>                 $header
     * @param array<int,array<int,mixed>|null>  $dataRows null = baris rusak
     * @param array<string,mixed>               $defaults
     * @return array<int,mixed> lihat emptyResult()
     */
    private static function itemsFromCells(array $header, array $dataRows, array $defaults, ?string $now): array
    {
        $mapped  = self::mapHeader($header);
        $missing = self::missingColumns(
            $mapped,
            self::needsDateColumn($defaults),
            self::needsMessageColumn($defaults)
        );

        if ($missing !== '') {
            $out          = self::emptyResult();
            $out['header'] = array_map(static function ($c) { return (string) $c; }, $header);
            $out['mapped'] = $mapped;
            $out['error']  = $missing;
            return $out;
        }

        $items = [];
        foreach (array_values($dataRows) as $i => $row) {
            $rowNo = $i + 1;   // baris 1 = baris data pertama (header tidak dihitung)

            if ($row === null) {
                $items[] = self::rejectedRow($rowNo, ['baris tidak terbaca']);
                continue;
            }

            $item        = self::itemFromRow($row, $mapped, $defaults, $now);
            $item['row'] = $rowNo;
            $items[]     = $item;
        }

        return self::finish($header, $mapped, $items);
    }

    /**
     * Apakah file ini harus punya kolom tanggal.
     *
     * Tidak perlu kalau operator sudah memilih tanggal mulai satu kali untuk
     * seluruh batch - itu alur broadcast yang sebenarnya dipakai.
     *
     * @param array<string,mixed> $defaults
     */
    private static function needsDateColumn(array $defaults): bool
    {
        return trim((string) ($defaults['start_at'] ?? '')) === '';
    }
}
