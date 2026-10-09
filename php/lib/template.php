<?php
declare(strict_types=1);

/**
 * Template Pesan: potongan teks yang disimpan lalu dipakai ulang.
 *
 * Kenapa lib terpisah dari Schedule/Validate:
 *   - Template bukan jadwal. Template tidak punya waktu, tidak punya device.
 *   - Aturan placeholder-nya sendiri (deteksi, render, batas) murni, jadi
 *     bisa diuji tanpa DB maupun HTTP.
 *
 * Placeholder yang tidak diisi dibuang, bukan dibiarkan jadi "{nama}" di
 * pesan yang terkirim. Itu keputusan yang disengaja: pesan berisi "Halo
 * {nama}" sampai ke pelanggan terlihat seperti bot yang tidak jadi jalan.
 * Lebih baik kosong daripada salah.
 */
final class Template
{
    /** Panjang teks maksimum, sama dengan batas pesan di tempat kirim. */
    public const MAX_TEXT_LEN = 4096;

    /** Panjang nama template. */
    public const MAX_NAME_LEN = 64;

    /**
     * Placeholder yang dikenali.
     *
     * Daftar ini hanya saran: template boleh memakai placeholder lain, tapi
     * yang tidak dikenal akan dilaporkan supaya user tahu salah, bukan
     * diam-diam terkirim apa adanya.
     *
     * @var array<int,string>
     */
    public const PLACEHOLDERS = [
        'nama', 'nomor', 'tanggal', 'jam', 'promo', 'harga',
        'diskon', 'kode', 'produk', 'link',
    ];

    private function __construct()
    {
    }

    /**
     * Daftar placeholder yang ada di dalam teks.
     *
     * @return array{found:array<int,string>,unknown:array<int,string>,count:array<string,int>}
     */
    public static function placeholders(string $text): array
    {
        $found   = [];
        $unknown = [];
        $count   = [];

        // Satu pola untuk dua bentuk penutup: {nama} dan {nama:Grup} supaya
        // satu daftar nama bisa punya beberapa nilai ("nama" -> nama depan,
        // "nama:keluarga" -> nama belakang).
        if (preg_match_all('/\{\s*([A-Za-z0-9_]+)\s*(?::\s*[A-Za-z0-9_]+\s*)?\}/', $text, $m)) {
            foreach ($m[1] as $name) {
                $key = strtolower($name);
                $count[$key] = ($count[$key] ?? 0) + 1;
                if (in_array($key, self::PLACEHOLDERS, true)) {
                    if (!in_array($key, $found, true)) {
                        $found[] = $key;
                    }
                } elseif (!in_array($key, $unknown, true)) {
                    $unknown[] = $key;
                }
            }
        }

        return ['found' => $found, 'unknown' => $unknown, 'count' => $count];
    }

    /**
     * Isi placeholder dengan nilai.
     *
     * Placeholder tanpa nilai (atau yang tidak dikenal) dibuang, bukan
     * diganti string kosong yang menyisakan spasi ganda. Nilai yang diberikan
     * dipertahankan apa adanya: WhatsApp bukan browser, jadi tidak ada HTML
     * yang perlu di-escape.
     *
     * @param array<string,mixed> $values
     */
    public static function render(string $text, array $values = []): string
    {
        $out = preg_replace_callback(
            '/\{\s*([A-Za-z0-9_]+)\s*(?::\s*[A-Za-z0-9_]+\s*)?\}/',
            static function (array $m) use ($values): string {
                $key = strtolower($m[1]);
                if (!array_key_exists($key, $values)) {
                    return '';
                }
                $v = $values[$key];
                if ($v === null || is_array($v) || is_object($v)) {
                    return '';
                }
                return (string) $v;
            },
            $text
        );

        if ($out === null) {
            return $text;   // regex gagal - lebih baik teks asli daripada kosong
        }

        // Rapikan spasi yang tersisa dari placeholder yang dibuang, tapi
        // JANGAN menyentuh baris baru: format pesan sering disengaja.
        return (string) preg_replace('/[ \t]{2,}/', ' ', $out);
    }

    /**
     * Periksa teks template.
     *
     * @return array{text:string,error:string,placeholders:array,unknown:array}
     */
    public static function validateText($text): array
    {
        $raw = is_string($text) ? $text : (is_scalar($text) ? (string) $text : '');

        // Spasi/tab/linux baru yangbertumpuk dibersihkan supaya template
        // "Halo     " tidak lolos sebagai teks bermakna.
        $clean = preg_replace('/[ \t]{3,}/', ' ', $raw);
        $clean = preg_replace('/(\r\n|\r|\n){3,}/', "\n\n", (string) $clean);
        $clean = trim((string) $clean);

        $ph = self::placeholders($clean);

        if ($clean === '') {
            return [
                'text' => '', 'error' => 'Isi template tidak boleh kosong.',
                'placeholders' => [], 'unknown' => [],
            ];
        }

        if (mb_strlen($clean) > self::MAX_TEXT_LEN) {
            return [
                'text' => $clean,
                'error' => 'Template maksimal ' . self::MAX_TEXT_LEN . ' karakter, '
                          . 'sekarang ' . mb_strlen($clean) . '.',
                'placeholders' => $ph['found'], 'unknown' => $ph['unknown'],
            ];
        }

        return [
            'text' => $clean, 'error' => '', 'placeholders' => $ph['found'],
            'unknown' => $ph['unknown'],
        ];
    }

    /**
     * Periksa nama template.
     *
     * @return array{name:string,error:string}
     */
    public static function validateName($name): array
    {
        $raw = is_string($name) ? $name : (is_scalar($name) ? (string) $name : '');
        $clean = trim(preg_replace('/\s+/', ' ', $raw) ?? '');

        if ($clean === '') {
            return ['name' => '', 'error' => 'Nama template tidak boleh kosong.'];
        }

        if (mb_strlen($clean) > self::MAX_NAME_LEN) {
            return [
                'name' => mb_substr($clean, 0, self::MAX_NAME_LEN),
                'error' => 'Nama template maksimal ' . self::MAX_NAME_LEN . ' karakter.',
            ];
        }

        return ['name' => $clean, 'error' => ''];
    }

    /**
     * Pratinjau: persis apa yang akan terkirim.
     *
     * Kalau pratinjau berbeda dari hasil akhir, user akan kaget saat pesan
     * benar-benar terkirim - jadi pratinjau memakai fungsi render() yang
     * sama, bukan logika terpisah.
     *
     * @param array<string,mixed> $values
     * @return array{rendered:string,placeholders:array,unknown:array}
     */
    public static function preview(string $text, array $values = []): array
    {
        $ph = self::placeholders($text);

        return [
            'rendered'     => self::render($text, $values),
            'placeholders' => $ph['found'],
            'unknown'      => $ph['unknown'],
        ];
    }
}