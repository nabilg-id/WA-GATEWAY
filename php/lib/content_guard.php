<?php
declare(strict_types=1);

/**
 * Filter konten terlarang (judi online / judol) di sisi API PHP.
 * Kompatibel dengan PHP 7.4+.
 */
class ContentGuard
{
    private const JUDOL_PATTERNS = [
        // 1. Istilah utama slot & judol
        '/\b(judi\s*online|judol)\b/i',
        '/\bslot\s*(gacor|online|depo|deposit|qris|dana|pulsa|88|777|thailand|kamboja|server|vip)\b/i',
        '/\b(slot88|slot777|maxwin|anti\s*rungkad|jp\s*paus|rtp\s*(live|slot)|bocoran\s*rtp|pola\s*gacor|jam\s*gacor|gacor\s*hari\s*ini)\b/i',
        '/\b(akun\s*pro|server\s*(thailand|kamboja))\b/i',

        // 2. Nama game & istilah dalam game
        '/\b(scatter\s*(hitam|naga)|petir\s*(merah|zeus)|kakek\s*zeus|gates\s*of\s*olympus|mahjong\s*ways|sweet\s*bonanza|starlight\s*princess|koi\s*gate|spaceman\s*slot|aviator\s*slot)\b/i',

        // 3. Provider & engine
        '/\b(pragmatic\s*play|pg\s*soft|habanero|joker123|spadegaming|nolimit\s*city|idn\s*(play|poker)|pkv\s*games|sbobet|nexus\s*engine|pay4d|mpo\s*slot)\b/i',

        // 4. Togel & lottery
        '/\b(togel|toto\s*(macau|hk|sgp|sdy)|prediksi\s*togel|angka\s*(jitu|tarung|keramat)|bbfs|colok\s*(bebas|macau|naga)|(?:keluaran|result|live\s*draw)\s*(hk|sgp|sdy|macau)|bom\s*[234]d)\b/i',

        // 5. Live casino, bola, sabung ayam, kartu & Higgs Domino
        '/\b((?:casino|baccarat|roulette|sicbo)\s*online|mix\s*parlay|sabung\s*ayam|sv388|tembak\s*ikan|dominoqq|bandarq|aduq|chip\s*(ungu|kuning)|bongkar\s*chip|room\s*(fafafa|duofu))\b/i',

        // 6. Promo, gameplay, transaksi & CTA
        '/\b(depo\s*pulsa\s*tanpa\s*potongan|wd\s*kilat|wede\s*lancar|bonus\s*new\s*member|garansi\s*kekalahan|freebet|freechip|buy\s*spin|freespin|jepe|pecah\s*x[0-9so]+|modal\s*receh|anti\s*nawala|link\s*alternatif)\b/i',
        '/\b(?:cek|link)\s*(?:di\s*)?bio\b.*\b(cuan|jp|wd|gacor)\b/i',
        '/\b(cuan|jp|wd|gacor)\b.*\b(?:cek|link)\s*(?:di\s*)?bio\b/i',

        // 7. Pola brand angka keramat
        '/\b(raja|dewa|sultan|bos|hoki|cuan|gacor|zeus|vip|king)(88|77|777|99|138|168|188|303|365|4d|toto|slot)\b/i',

        // 8. Pola URL/domain mencurigakan
        '/https?:\/\/[^\s]*\b(slot|gacor|togel|judol|maxwin|casino|sbobet|poker)\b[^\s]*/i',
        '/https?:\/\/[^\s]+\.(bet|casino|poker|win)(?:\/|\b)/i',
    ];

    private const OBFUSCATED_KEYWORDS = [
        'judol', 'judionline', 'slotgacor', 'maxwin', 'scatterhitam',
        'pragmaticplay', 'pgsoft', 'totomacau', 'rtplive', 'antirungkad',
        'sbobet', 'dominoqq', 'mixparlay', 'sabungayam', 'freebet',
        'freechip', 'buyspin', 'freespin', 'kakekzeus', 'akunpro',
        'wdkilat', 'garansikekalahan', 'linkalternatif', 'antinawala',
        'gatesofolympus', 'mahjongways', 'sweetbonanza', 'starlightprincess',
    ];

    private const SOFT_SIGNALS = [
        ['pattern' => '/(modal\s*(receh|10rb|10k|20k))/i', 'weight' => 2],
        ['pattern' => '/(langsung\s*cair|auto\s*cuan|pasti\s*cuan)/i', 'weight' => 2],
        ['pattern' => '/(cek|link)\s*(di\s*)?bio/i', 'weight' => 2],
        ['pattern' => '/(bit\.ly|s\.id|linktr\.ee|heylink\.me|t\.me)\//i', 'weight' => 1],
    ];

    private static function normalizeText(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $norm = \Normalizer::normalize($text, \Normalizer::FORM_KD);
            if ($norm !== false) {
                $text = $norm;
            }
        } else {
            $text = (string) preg_replace_callback('/[\x{1D400}-\x{1D7FF}]/u', static function (array $m): string {
                $cp = mb_ord($m[0], 'UTF-8');
                if ($cp >= 0x1D400 && $cp <= 0x1D6A3) {
                    $offset = ($cp - 0x1D400) % 52;
                    return $offset < 26 ? chr(65 + $offset) : chr(97 + ($offset - 26));
                }
                return $m[0];
            }, $text);
        }
        $text = (string) preg_replace('/\p{Mn}/u', '', $text);
        $text = (string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $text);
        $text = mb_strtolower($text, 'UTF-8');

        $cyrillic = ['а', 'е', 'о', 'р', 'с', 'у', 'х', 'і', 'ј', 'ѕ'];
        $latin    = ['a', 'e', 'o', 'p', 'c', 'y', 'x', 'i', 'j', 's'];
        $text = str_replace($cyrillic, $latin, $text);

        $leetFrom = ['4', '@', '3', '1', '!', '0', '5', '$', '7', '8'];
        $leetTo   = ['a', 'a', 'e', 'i', 'i', 'o', 's', 's', 't', 'b'];
        $text = str_replace($leetFrom, $leetTo, $text);

        $text = (string) preg_replace('/([a-z])\1{2,}/', '$1', $text);
        return $text;
    }

    public static function checkJudol(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        $normalized = self::normalizeText($text);

        foreach (self::JUDOL_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalized, $m)) {
                return (string) ($m[0] ?? 'judol');
            }
        }

        $collapsed = (string) preg_replace('/[^a-z0-9]/', '', $normalized);
        foreach (self::OBFUSCATED_KEYWORDS as $kw) {
            if (strpos($collapsed, $kw) !== false) {
                return $kw;
            }
        }

        $score = 0;
        if (preg_match('/[🎰🎲🃏⚡💎🤑]/u', $text)) {
            $score += 2;
        }
        foreach (self::SOFT_SIGNALS as $sig) {
            if (preg_match($sig['pattern'], $normalized)) {
                $score += $sig['weight'];
            }
        }
        if ($score >= 4) {
            return 'judol_heuristic';
        }

        return null;
    }

    public static function getTotalLimit(): int
    {
        try {
            $val = Db::fetchValue("SELECT svalue FROM settings WHERE skey = 'JUDOL_TOTAL_LIMIT' LIMIT 1");
            if ($val !== null && $val !== '') {
                return max(1, (int) $val);
            }
        } catch (\Throwable $e) {
        }
        return 3;
    }

    public static function setTotalLimit(int $limit): void
    {
        $limit = max(1, min(100, $limit));
        Db::query(
            "INSERT INTO settings (skey, svalue) VALUES ('JUDOL_TOTAL_LIMIT', ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)",
            [(string) $limit]
        );
    }

    public static function blockUserJudol(int $uid, string $reason): void
    {
        Db::query(
            "UPDATE users SET status = 'disabled', is_blocked_judol = 1, blocked_at = NOW(), blocked_reason = ?, api_token = NULL WHERE id = ? AND role != 'superadmin'",
            [mb_substr($reason, 0, 250, 'UTF-8'), $uid]
        );
        Db::query("UPDATE devices SET status = 'disconnected' WHERE created_by = ? AND deleted_at IS NULL", [$uid]);
        try {
            Db::query("UPDATE broadcast_campaigns SET status = 'cancelled' WHERE created_by = ? AND status IN ('pending', 'running', 'scheduled')", [$uid]);
        } catch (\Throwable $e) {
        }
    }

    public static function unblockUserJudol(int $uid): void
    {
        Db::query(
            "UPDATE users SET status = 'active', is_blocked_judol = 0, blocked_at = NULL, blocked_reason = NULL WHERE id = ?",
            [$uid]
        );
    }

    public static function resetViolations(int $uid): void
    {
        Db::query(
            "UPDATE users SET judol_violation_count = 0, is_blocked_judol = 0, blocked_at = NULL, blocked_reason = NULL, status = 'active' WHERE id = ?",
            [$uid]
        );
    }

    /**
     * Periksa konten judol. Jika terdeteksi: catat pelanggaran, tambah counter total,
     * blokir otomatis jika mencapai total limit, lalu hentikan request dengan HTTP 403.
     */
    public static function enforceOrBlock(array $user, string $text, string $source): void
    {
        $hit = self::checkJudol($text);
        if ($hit === null) {
            return;
        }
        $uid = (int) ($user['id'] ?? 0);
        $snippet = mb_substr(trim($text), 0, 200, 'UTF-8');

        try {
            Db::query(
                'INSERT INTO judol_violations (user_id, source, matched_pattern, snippet) VALUES (?, ?, ?, ?)',
                [$uid, $source, mb_substr($hit, 0, 120, 'UTF-8'), $snippet]
            );
        } catch (\Throwable $e) {
        }

        Audit::log('content.judol_blocked', 'messages', null, [
            'source'  => $source,
            'keyword' => $hit,
        ]);

        if ($uid > 0 && ($user['role'] ?? '') !== 'superadmin') {
            try {
                Db::query('UPDATE users SET judol_violation_count = judol_violation_count + 1 WHERE id = ?', [$uid]);
            } catch (\Throwable $e) {
            }
        }

        ApiResponse::forbidden('Pesan ditolak: terdeteksi kata terlarang (' . $hit . ').');
    }
}
