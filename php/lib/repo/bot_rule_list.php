<?php
declare(strict_types=1);

// Repository BotRuleList. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


/**
 * Daftar rule bot dari SEMUA device, termasuk device yang sudah dihapus.
 *
 * Setiap rule menyebut asalnya: nama device dan statusnya (online, offline,
 * atau dihapus). Rule dari device terhapus tidak disembunyikan, supaya operator
 * tahu dari mana rule itu berasal.
 */
final class BotRuleList
{
    /** online = connected; dihapus = punya deleted_at; selain itu offline. */
    public static function state(?string $deletedAt, ?string $status): string
    {
        if ($deletedAt !== null) {
            return 'deleted';
        }
        return $status === 'connected' ? 'online' : 'offline';
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function all(?array $viewer = null): array
    {
        $ai = Db::fetchAll(
            'SELECT r.id, r.device_id, r.instruction AS text, r.is_active, r.created_at, r.updated_at,
                    d.name AS device_name, d.device_code, d.status AS device_status, d.deleted_at, d.created_by AS device_owner
             FROM ai_rules r
             LEFT JOIN devices d ON d.id = r.device_id
             ORDER BY r.id DESC'
        );
        $manual = Db::fetchAll(
            'SELECT r.id, r.device_id, r.keyword, r.reply_text, r.is_active, r.created_at, r.updated_at,
                    d.name AS device_name, d.device_code, d.status AS device_status, d.deleted_at, d.created_by AS device_owner
             FROM auto_replies r
             LEFT JOIN devices d ON d.id = r.device_id
             ORDER BY r.id DESC'
        );

        $out = [];
        // Batas data: rule dari device yang tidak boleh dilihat viewer dibuang di sini.
        $boleh = static function (array $r) use ($viewer): bool {
            return $viewer === null || Auth::canAccessDevice($viewer, ['created_by' => $r['device_owner'] ?? null]);
        };
        foreach ($ai as $r) {
            if ($boleh($r)) {
                $out[] = self::row('ai', $r, (string) $r['text']);
            }
        }
        foreach ($manual as $r) {
            if ($boleh($r)) {
                $out[] = self::row('manual', $r, '"' . $r['keyword'] . '" → ' . (string) $r['reply_text']);
            }
        }
        return $out;
    }

    /**
     * Satu halaman LIST RULE hasil cari. Total = jumlah yang cocok dengan $q,
     * bukan jumlah semua rule, supaya paging tidak menjanjikan halaman kosong.
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public static function page(int $limit, int $offset, string $q = '', ?array $viewer = null): array
    {
        return self::paginate(self::all($viewer), $limit, $offset, $q);
    }

    /**
     * @param array<int,array<string,mixed>> $all
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public static function paginate(array $all, int $limit, int $offset, string $q): array
    {
        $cocok = self::filter($all, $q);
        return [
            'items' => array_slice($cocok, max(0, $offset), max(1, $limit)),
            'total' => count($cocok),
        ];
    }

    /**
     * Saring rule. Cocok di teks (isi AI, keyword, balasan), huruf besar/kecil
     * diabaikan. Kata "ai" atau "manual" saja menyaring kategori. Sama dengan
     * aturan di bot.js (filterRuleRows), supaya hasil di browser dan server
     * tidak beda.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function filter(array $rows, string $q): array
    {
        $term = strtolower(trim($q));
        if ($term === '') {
            return array_values($rows);
        }
        if ($term === 'ai' || $term === 'manual') {
            return array_values(array_filter($rows, static function ($r) use ($term) {
                return $r['kind'] === $term;
            }));
        }
        return array_values(array_filter($rows, static function ($r) use ($term) {
            return stripos((string) $r['text'], $term) !== false;
        }));
    }

    /** @param array<string,mixed> $r */
    private static function row(string $kind, array $r, string $text): array
    {
        // Device yang sudah hilang sama sekali dari tabel tetap ditampilkan.
        $missing = $r['device_code'] === null;
        return [
            'kind'         => $kind,
            'id'           => (int) $r['id'],
            'device_id'    => (int) $r['device_id'],
            'device_name'  => $missing ? 'Device tidak ditemukan' : (string) $r['device_name'],
            'device_code'  => $missing ? null : (string) $r['device_code'],
            'device_state' => $missing ? 'deleted' : self::state($r['deleted_at'], $r['device_status']),
            'is_active'    => (int) $r['is_active'] === 1,
            'text'         => $text,
            // Detail rule: kapan dibuat/diubah, dan untuk rule manual keyword + balasan terpisah.
            'created_at'   => (string) ($r['created_at'] ?? ''),
            'updated_at'   => (string) ($r['updated_at'] ?? ''),
            'keyword'      => array_key_exists('keyword', $r) ? (string) $r['keyword'] : null,
            'reply_text'   => array_key_exists('reply_text', $r) ? (string) $r['reply_text'] : null,
        ];
    }
}
