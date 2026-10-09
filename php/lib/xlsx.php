<?php
declare(strict_types=1);

/**
 * Xlsx - tulis dan baca file .xlsx tanpa library tambahan.
 *
 * Kenapa file ini ada: `.xlsx` itu ZIP berisi XML. Dulu semua spreadsheet di
 * produk ini berformat CSV, karena `.xlsx` tidak bisa dibaca di browser tanpa
 * library - dan menambah dependency Node dilarang. Sekarang parsing pindah ke
 * sisi server, tempat ZipArchive dan SimpleXMLElement sudah tersedia.
 *
 * Modul ini SENGAJA tidak tahu apa itu jadwal, pesan, atau device. Yang
 * dipanggilnya hanya ZIP dan XML. Pemetaan header, validasi nomor, dan
 * penjadwalan tetap milik Schedule - itu yang membuat `HEADER_ALIASES`
 * di PHP tetap satu-satunya sumber kebenaran.
 *
 * Dua keputusan yang punya konsekuensi besar:
 *
 * 1. **Semua sel ditulis sebagai inline string** (`<is><t>`), bukan angka dan
 *    bukan shared string. Isi jadwal dan riwayat bisa berupa apa saja -
 *    termasuk koma, kutip, dan baris baru - dan Excel membaca inline string
 *    tanpa masalah. Konsekuensinya: kalau operator mengetik tanggal atau
 *    nomor sebagai angka di Excel, nilainya sampai sebagai angka. Itu yang
 *    ditangani Schedule, bukan di sini.
 *
 * 2. **Posisi kolom dibaca dari atribut `r` pada sel**, bukan dari urutan
 *    kemunculan. Sel kosong di tengah harus tetap menjadi kolom kosong.
 *    Kalau pakai urutan, satu sel kosong menggeser semua kolom setelahnya ke
 *    kiri dan nomor HP bisa masuk ke kolom pesan.
 */
final class Xlsx
{
    /** Namespace utama SpreadsheetML. */
    public const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** Karakter yang tidak boleh muncul di nama sheet Excel. */
    private const BAD_SHEET_CHARS = '/[\\\\\/\?\*\[\]:]/u';

    private function __construct()
    {
    }

    /**
     * Apakah string ini plausibly file .xlsx?
     *
     * Cek magic byte ZIP, bukan ekstensi nama file: nama bisa meyakinkan,
     * isinya tidak.
     */
    public static function isXlsx(string $binary): bool
    {
        return substr($binary, 0, 4) === "PK\x03\x04";
    }

    /**
     * Tulis array sheet menjadi binary .xlsx.
     *
     * @param array<string, array<int, array<int, mixed>>> $sheets
     *        nama sheet => baris => sel
     * @return string binary .xlsx
     */
    public static function write(array $sheets): string
    {
        if ($sheets === []) {
            $sheets = ['Sheet1' => []];
        }

        $names = array_keys($sheets);
        $first = (string) $names[0];

        $sheetXml = self::buildSheetXml($sheets[$first]);

        // ZipArchive::open() hanya menerima path, bukan resource stream.
        // Jadi tulis ke file sementara dulu, baca isinya, lalu hapus -
        // polanya sama seperti read() supaya tidak ada dua cara berbeda.
        $tmp = self::writeTemp('');

        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal menyiapkan file .xlsx.');
            }

            $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
            $zip->addFromString('_rels/.rels', self::rootRelsXml());
            $zip->addFromString('xl/workbook.xml', self::workbookXml(self::cleanSheetName($first)));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
            $zip->close();

            $out = (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }

        return $out;
    }

    /**
     * Baca binary .xlsx dan kembalikan [namaSheet, baris].
     *
     * Hanya sheet PERTAMA yang dibaca. Import jadwal dan ekspor riwayat
     * sama-sama satu sheet; mendukung banyak sheet akan jadi beban tanpa
     * pemakai.
     *
     * @return array{0: string, 1: array<int, array<int, string>>}
     * @throws RuntimeException kalau file bukan ZIP, bukan spreadsheet, atau
     *                            XML-nya rusak
     */
    public static function read(string $binary): array
    {
        if (!self::isXlsx($binary)) {
            throw new RuntimeException(
                'File bukan format .xlsx (tanda pengenal ZIP tidak ditemukan).'
            );
        }

        $tmp = self::writeTemp($binary);

        try {
            $zip = new ZipArchive();
            $opened = $zip->open($tmp);
            if ($opened !== true) {
                throw new RuntimeException(
                    'File .xlsx rusak atau terpotong (kode zip ' . $opened . ').'
                );
            }

            $name = self::firstSheetName($zip);
            $xml  = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            if ($xml === false || $xml === '') {
                throw new RuntimeException(
                    'File .xlsx tidak punya isi worksheet yang bisa dibaca.'
                );
            }

            return [$name, self::parseSheet($xml)];
        } finally {
            // File sementara wajib dihapus di sini. Kalau bocor, folder temp
            // penuh dan setiap import berikutnya gagal - gejalanya jauh dari
            // penyebabnya.
            @unlink($tmp);
        }
    }

    // ---------------------------------------------------------------- write --

    private static function buildSheetXml(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::NS . '"><sheetData>';

        $rowNum = 1;
        foreach ($rows as $row) {
            // Baris kosong harus tetap ditulis. Kalau dilewati, semua baris
            // setelahnya naik satu dan laporan "baris ke-N" jadi bohong.
            $cells = '';
            $col   = 0;
            foreach ((array) $row as $value) {
                $col++;
                $cells .= '<c r="' . self::colRef($col) . $rowNum . '"'
                    . ' t="inlineStr"><is><t xml:space="preserve">'
                    . self::esc(self::cellText($value))
                    . '</t></is></c>';
            }
            $xml .= '<row r="' . $rowNum . '">' . $cells . '</row>';
            $rowNum++;
        }

        return $xml . '</sheetData></worksheet>';
    }

    /**
     * Ubah satu nilai menjadi teks sel.
     *
     * Nilai dari database bisa null, angka, atau float. Semuanya harus jadi
     * string yang bisa ditulis; kalau sampai `null` diteruskan ke
     * htmlspecialchars, hasilnya string kosong yang berantakan.
     */
    private static function cellText($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value)) {
            // 15.0 jadi "15", bukan "15.0" - kolom id tidak perlu ".0".
            return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }
        return '';
    }

    /** Nomor kolom (1-based) jadi huruf kolom Excel: 1=A, 26=Z, 27=AA. */
    private static function colRef(int $col): string
    {
        $ref = '';
        while ($col > 0) {
            $col--;
            $ref = chr(65 + ($col % 26)) . $ref;
            $col = intdiv($col, 26);
        }
        return $ref === '' ? 'A' : $ref;
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Buang karakter terlarang Excel dari nama sheet. */
    public static function cleanSheetName(string $name): string
    {
        $name = (string) preg_replace(self::BAD_SHEET_CHARS, '-', $name);
        $name = trim($name);
        // Excel tidak menerima nama kosong, dan tidak menerima nama > 31 char.
        if ($name === '') {
            return 'Sheet1';
        }
        return mb_substr($name, 0, 31);
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"'
            . ' Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . self::NS . '"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::esc($sheetName) . '"'
            . ' sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';
    }

    // ----------------------------------------------------------------- read --

    private static function writeTemp(string $binary): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wagw_xlsx_');
        if ($tmp === false) {
            throw new RuntimeException('Tidak bisa membuat file sementara untuk .xlsx.');
        }
        if (file_put_contents($tmp, $binary) === false) {
            @unlink($tmp);
            throw new RuntimeException('Gagal menulis file sementara untuk .xlsx.');
        }
        return $tmp;
    }

    private static function firstSheetName(ZipArchive $zip): string
    {
        $xml = $zip->getFromName('xl/workbook.xml');
        if ($xml === false || $xml === '') {
            throw new RuntimeException(
                'File .xlsx tidak punya workbook - ini bukan spreadsheet Excel.'
            );
        }

        $doc = self::parseXml($xml);
        $doc->registerXPathNamespace('x', self::NS);
        $nodes = $doc->xpath('//x:sheets/x:sheet') ?: [];
        if ($nodes === []) {
            throw new RuntimeException('Workbook .xlsx tidak memuat satu pun sheet.');
        }

        return (string) ($nodes[0]['name'] ?? 'Sheet1');
    }

    private static function parseXml(string $xml): \SimpleXMLElement
    {
        // XML yang rusak harus jadi exception yang bisa dibaca, bukan warning
        // PHP yang lolos ke operator sebagai angka baris.
        $prev = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }

        if ($doc === false) {
            throw new RuntimeException('Isi file .xlsx bukan XML yang valid.');
        }
        return $doc;
    }

    private static function parseSheet(string $xml): array
    {
        // DOM, bukan SimpleXML. registerXPathNamespace() pada satu elemen
        // TIDAK diwarisi elemen anak hasil xpath(), jadi setiap baris harus
        // didaftarkan ulang - dan kalau lupa di satu tempat, xpath()
        // mengembalikan array kosong tanpa error. Itu yang terjadi di versi
        // pertama modul ini: semua baris hilang tanpa exception.
        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            $ok  = $dom->loadXML($xml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        if ($ok === false) {
            throw new RuntimeException('Isi worksheet .xlsx bukan XML yang valid.');
        }

        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('x', self::NS);

        $rows = [];
        $nodeList = $xp->query('//x:sheetData/x:row');
        if ($nodeList === false) {
            return [];
        }

        foreach ($nodeList as $rowNode) {
            $cells  = [];
            $maxCol = 0;

            $cellList = $xp->query('x:c', $rowNode);
            if ($cellList !== false) {
                foreach ($cellList as $cell) {
                    // Posisi kolom diambil dari r="B3", BUKAN dari urutan
                    // kemunculan. Sel kosong tidak punya elemen <c> sama
                    // sekali, jadi urutan akan menggeser semua kolom
                    // setelahnya ke kiri dan nomor bisa masuk ke kolom pesan.
                    $col = self::colFromRef((string) $cell->getAttribute('r'));
                    if ($col <= 0) {
                        $col = $maxCol + 1;
                    }
                    $cells[$col] = self::cellValue($xp, $cell);
                    $maxCol      = max($maxCol, $col);
                }
            }

            // Sel pertama yang ada di kolom C harus tetap menyisipkan dua
            // elemen kosong di depannya, supaya kolom A dan B tidak terlihat
            // "berisi".
            $line = [];
            for ($i = 1; $i <= $maxCol; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /** "B3" -> 2. 0 kalau referensinya tidak bisa dibaca. */
    private static function colFromRef(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $col     = 0;
        $len     = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $col = $col * 26 + (ord($letters[$i]) - 64);
        }
        return $col;
    }

    private static function cellValue(\DOMXPath $xp, \DOMElement $cell): string
    {
        // Dua bentuk yang harus ditangani:
        //   - inline string: <is><t>teks</t></is>  -> yang ditulis Xlsx::write
        //   - angka/boolean: <v>45900</v>          -> yang ditulis Excel
        //
        // Excel memecah teks panjang menjadi beberapa <r><t>...</t></r>.
        // Semuanya harus digabung, kalau tidak teksnya terpotong di tengah.
        $parts = $xp->query('x:is//x:t', $cell);
        if ($parts !== false && $parts->length > 0) {
            $text = '';
            foreach ($parts as $t) {
                $text .= $t->textContent;
            }
            return $text;
        }

        $v = $xp->query('x:v', $cell);
        if ($v !== false && $v->length > 0) {
            return (string) $v->item(0)->textContent;
        }

        return '';
    }

    /**
     * Teks satu sel.
     *
     * Dua bentuk yang harus ditangani:
     *   - inline string: <is><t>teks</t></is>  -> yang ditulis Xlsx::write
     *   - angka/boolean: <v>45900</v>          -> yang ditulis Excel
     *
     * Excel juga memecah teks panjang menjadi beberapa <r><t>...</t></r>.
     * Semuanya harus digabung, kalau tidak teksnya terpotong di tengah.
     */
}