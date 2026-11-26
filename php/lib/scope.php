<?php
declare(strict_types=1);

// Dipisah dari auth.php: repository memakainya, dan tidak semua pemanggil repository memuat auth.php.

/**
 * Batas data per user untuk repository daftar dan statistik.
 *
 * Superadmin dan pemanggil internal (viewer null) tidak dibatasi. Admin melihat
 * miliknya dan yang tanpa pemilik. Operator hanya miliknya. Hasilnya berupa
 * [fragmen SQL, parameter] untuk ditambahkan ke WHERE, atau null kalau tidak perlu filter.
 */
final class Scope
{
    /** Pemilik langsung lewat kolom created_by pada tabel itu. */
    public static function owned(?array $viewer, string $col): ?array
    {
        if ($viewer === null || ($viewer['role'] ?? '') === 'superadmin') {
            return null;
        }
        $id = (int) ($viewer['id'] ?? 0);
        if (($viewer['role'] ?? '') === 'admin') {
            // Admin = pemilik bisnis: miliknya + operator yang dibuatnya (karyawan tersinkron).
            // Data tanpa pemilik tidak ikut: hanya superadmin yang melihatnya.
            return ["({$col} = ? OR {$col} IN (SELECT u.id FROM users u WHERE u.owner_id = ? AND u.role = 'operator'))", [$id, $id]];
        }
        // Operator melihat data owner-nya juga (pesan, device) untuk dibaca. Menulis tetap
        // hanya untuk miliknya sendiri: itu diatur di Auth::bolehAksesPemilik, bukan di sini.
        $owner = (int) ($viewer['owner_id'] ?? 0);
        if ($owner > 0) {
            return ["({$col} = ? OR {$col} = ? OR {$col} IN (SELECT u.id FROM users u WHERE u.owner_id = ? AND u.role = 'operator'))", [$id, $owner, $owner]];
        }
        return ["{$col} = ?", [$id]];
    }

    /** Pemilik lewat device: kolom $deviceIdCol mengarah ke devices.created_by. */
    public static function viaDevice(?array $viewer, string $deviceIdCol): ?array
    {
        $pemilik = self::owned($viewer, 'dv.created_by');
        if ($pemilik === null) {
            return null;
        }
        return ["{$deviceIdCol} IN (SELECT dv.id FROM devices dv WHERE {$pemilik[0]})", $pemilik[1]];
    }

    /**
     * Tambahkan 'dibuat_oleh' (nama lengkap, atau username) ke tiap baris berdasarkan
     * kolom id pemiliknya. Satu kueri untuk semua baris. Kosong kalau tidak ada pemilik.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function tambahPembuat(array $rows, string $kolom): array
    {
        $ids = [];
        foreach ($rows as $r) {
            $id = (int) ($r[$kolom] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }
        $nama = [];
        if ($ids !== []) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach (Db::fetchAll("SELECT id, username, full_name FROM users WHERE id IN ({$ph})", array_keys($ids)) as $u) {
                $lengkap = trim((string) ($u['full_name'] ?? ''));
                $nama[(int) $u['id']] = $lengkap !== '' ? $lengkap : (string) $u['username'];
            }
        }
        foreach ($rows as $i => $r) {
            $id = (int) ($r[$kolom] ?? 0);
            $rows[$i]['dibuat_oleh'] = $nama[$id] ?? null;
        }
        return $rows;
    }

}
