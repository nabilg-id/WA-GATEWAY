<?php
declare(strict_types=1);

/**
 * Device ID yang bisa dipindah antar program.
 *
 * Kenapa file ini ada:
 *
 * `devices.id` tadinya murni AUTO_INCREMENT - nomor urut yang tidak pernah
 * bisa dipilih. Owner yang pindah ke program baru akan mendapat id berbeda,
 * padahal ia ingin identitas device yang sama ikut terbawa (buat session
 * WhatsApp, riwayat, dan aturan balasan tetap menempel).
 *
 * Dua id yang SERING tertukar di produk ini:
 *   - `devices.id`     -> kolom INT, identitas di database
 *   - `devices.device_code` -> string, nama folder session di VPS
 *
 * Keduanya boleh dipindah, tapi cara kerjanya berbeda: `device_code` cuma
 * string yang dirujuk WHERE; `id` adalah primary key yang dirujuk tabel lain
 * lewat foreign key. Karena itu `id` tidak boleh diubah tanpa mengubah
 * aturan FK dulu (lihat migration ON UPDATE CASCADE).
 *
 * Yang TIDAK boleh berubah: `device_code`. Mengubah `id` tidak boleh ikut
 * mengubah nama folder session - itu identitas lain yang punya alur
 * tersendiri (lihat routes/devices.php).
 */
final class DeviceId
{
    /** Batas `devices.id` = INT UNSIGNED. */
    public const MAX = 4294967295;

    private function __construct()
    {
    }

    /**
     * Input bebas (string dari form, int dari JSON) -> int|null.
     *
     * Sengaja ketat: "3.5", "1e3", "1 2" semuanya ditolak. Id yang
     * lolos bebas akan tersimpan sebagai nomor yang tidak seperti yang
     * diminta, dan itu sulit dilacak belakangan.
     */
    public static function normalize($raw): ?int
    {
        if ($raw === null || is_array($raw) || is_object($raw) || is_bool($raw)) {
            return null;
        }

        if (is_int($raw)) {
            $n = $raw;
        } else {
            $s = trim((string) $raw);
            // Cuma boleh digit saja - menolak "3.5", "1e3", "-1", "1 2".
            if ($s === '' || !preg_match('/^\d+$/', $s)) {
                return null;
            }
            $n = (int) $s;
        }

        if ($n < 1 || $n > self::MAX) {
            return null;
        }

        return $n;
    }

    /**
     * Pesan bentrok: id yang diminta sudah dipakai device lain.
     *
     * Disebutkan kedua nomor supaya operator tahu harus pilih yang mana -
     * pesan "device id sudah dipakai" tanpa angka hanya membuat dia
     * menebak.
     */
    public static function conflictMessage(int $wanted, int $takenBy): string
    {
        // Kalau nomor yang diminta memang sama dengan yang sudah ada,
        // menyebut dua kali hanya menambah noise. Bentuk ini muncul dari
        // create dengan device_id eksplisit, di mana tidak ada "id lama".
        if ($wanted === $takenBy) {
            return 'Device ID ' . $wanted
                . ' sudah dipakai. Pilih ID lain, atau hapus device lama lebih dulu.';
        }

        return 'Device ID ' . $wanted . ' sudah dipakai device lain (id ' . $takenBy
            . '). Pilih ID lain, atau hapus device lama lebih dulu.';
    }

    /** Pesan ketika id yang diminta sama dengan id sekarang. */
    public static function sameMessage(int $id): string
    {
        return 'Device ID sudah ' . $id . '. Tidak ada yang berubah.';
    }
}