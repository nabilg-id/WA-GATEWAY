<?php
declare(strict_types=1);

// Repository HomeRepo. Dipecah dari lib/repository.php; dimuat lewat require_once di sana.


/**
 * Ringkasan untuk halaman Home: satu bagian per menu.
 *
 * Angka dihitung langsung dari tabel tiap menu, tanpa cache. "Hari ini" memakai
 * tanggal server. Setiap bagian punya penanda attention bila ada yang perlu dilihat
 * (device offline, pesan gagal, dan sebagainya).
 */
final class HomeRepo
{
    /**
     * Bucket waktu kosong untuk satu rentang, dengan kunci = format tanggal.
     *
     * @return array{fmt:string,start:string,buckets:array<string,array{key:string,label:string,in:int,out:int}>}
     */
    private static function bucketRange(string $range): array
    {
        $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $now = new DateTimeImmutable('today');
        $buckets = [];

        if ($range === 'day') {
            for ($i = 29; $i >= 0; $i--) {
                $d = $now->modify("-{$i} days");
                $buckets[$d->format('Y-m-d')] = ['key' => $d->format('Y-m-d'), 'label' => $d->format('d/m'), 'in' => 0, 'out' => 0];
            }
            return ['fmt' => '%Y-%m-%d', 'start' => $now->modify('-29 days')->format('Y-m-d 00:00:00'), 'buckets' => $buckets];
        }
        if ($range === 'month') {
            $awal = $now->modify('first day of this month');
            for ($i = 11; $i >= 0; $i--) {
                $d = $awal->modify("-{$i} months");
                $buckets[$d->format('Y-m')] = [
                    'key' => $d->format('Y-m'),
                    'label' => $bulan[(int) $d->format('n') - 1] . ' ' . $d->format('Y'),
                    'in' => 0, 'out' => 0,
                ];
            }
            return ['fmt' => '%Y-%m', 'start' => $awal->modify('-11 months')->format('Y-m-d 00:00:00'), 'buckets' => $buckets];
        }
        for ($i = 4; $i >= 0; $i--) {
            $d = $now->modify("-{$i} years");
            $buckets[$d->format('Y')] = ['key' => $d->format('Y'), 'label' => $d->format('Y'), 'in' => 0, 'out' => 0];
        }
        return ['fmt' => '%Y', 'start' => $now->modify('-4 years')->format('Y-01-01 00:00:00'), 'buckets' => $buckets];
    }

    /**
     * Seri grafik Home. 'keluar' = semua pesan keluar (satu total, tanpa dipisah
     * menu). Pesan masuk dipisah menurut menu yang menerimanya; tiap pesan masuk
     * hanya dihitung sekali.
     */
    public const CHAT_SERIES = [
        'keluar' => 'Pesan keluar',
        'masuk_bot' => 'Masuk dari Bot Auto Reply',
        'masuk_blast' => 'Masuk dari Blast & Schedule',
    ];

    /**
     * Total chat per bucket waktu. Hanya chat pribadi ke device yang masih ada di
     * menu Devices: grup, newsletter, dan broadcast dibuang. Bucket tanpa pesan
     * tetap ada dengan 0.
     *
     * Aturan pesan masuk (prioritas: Blast dulu, lalu Bot):
     *   - Blast & Schedule: ada pesan blast/schedule keluar ke chat itu sebelumnya
     *     (dalam 7 hari).
     *   - Bot Auto Reply : bukan balasan blast, dan ada balasan bot/AI keluar ke chat
     *     itu dalam 10 menit sesudahnya.
     *   - Selain itu (mis. balasan untuk WA Sender) tidak dihitung sebagai masuk.
     *
     * @return array{range:string,series:array<int,array{key:string,label:string}>,buckets:array<int,array<string,mixed>>}
     */
    public static function chatVolume(string $range, ?array $viewer = null): array
    {
        $range = in_array($range, ['day', 'month', 'year'], true) ? $range : 'day';
        $ruang = self::bucketRange($range);

        $kosong = array_fill_keys(array_keys(self::CHAT_SERIES), 0);
        $buckets = [];
        foreach ($ruang['buckets'] as $k => $bk) {
            $buckets[$k] = ['key' => $bk['key'], 'label' => $bk['label']] + $kosong;
        }

        $dasarSql = "FROM messages m INNER JOIN devices d ON d.id = m.device_id AND d.deleted_at IS NULL"
            . " WHERE m.created_at >= ? AND m.chat_jid NOT LIKE '%@g.us'"
            . " AND m.chat_jid NOT LIKE '%@newsletter' AND m.chat_jid NOT LIKE '%@broadcast'";
        $fmt = $ruang['fmt'];
        // Batas data: hanya device yang boleh dilihat viewer.
        $batas = Scope::owned($viewer, 'd.created_by');
        if ($batas !== null) {
            $dasarSql .= ' AND ' . $batas[0];
        }
        $param = [$ruang['start']];
        if ($batas !== null) {
            $param = array_merge($param, $batas[1]);
        }
        $blastSebelum = "EXISTS (SELECT 1 FROM messages o WHERE o.device_id = m.device_id AND o.chat_jid = m.chat_jid"
            . " AND o.direction = 'out' AND o.source IN ('broadcast', 'schedule')"
            . " AND o.created_at < m.created_at AND o.created_at >= m.created_at - INTERVAL 7 DAY)";
        $botSesudah = "EXISTS (SELECT 1 FROM messages o WHERE o.device_id = m.device_id AND o.chat_jid = m.chat_jid"
            . " AND o.direction = 'out' AND o.source IN ('bot', 'ai')"
            . " AND o.created_at >= m.created_at AND o.created_at <= m.created_at + INTERVAL 10 MINUTE)";

        $hitung = static function (string $kueri, array $param) use (&$buckets): void {
            foreach (Db::fetchAll($kueri, $param) as $r) {
                $k = (string) $r['k'];
                if (isset($buckets[$k])) {
                    $buckets[$k][$r['seri']] += (int) $r['c'];
                }
            }
        };

        $hitung("SELECT DATE_FORMAT(m.created_at, '{$fmt}') AS k, 'keluar' AS seri, COUNT(*) AS c"
            . " {$dasarSql} AND m.direction = 'out' GROUP BY k", $param);

        $hitung("SELECT DATE_FORMAT(m.created_at, '{$fmt}') AS k, 'masuk_blast' AS seri, COUNT(*) AS c"
            . " {$dasarSql} AND m.direction = 'in' AND {$blastSebelum} GROUP BY k", $param);

        $hitung("SELECT DATE_FORMAT(m.created_at, '{$fmt}') AS k, 'masuk_bot' AS seri, COUNT(*) AS c"
            . " {$dasarSql} AND m.direction = 'in' AND NOT {$blastSebelum} AND {$botSesudah} GROUP BY k", $param);

        $series = [];
        foreach (self::CHAT_SERIES as $key => $label) {
            $series[] = ['key' => $key, 'label' => $label];
        }
        return ['range' => $range, 'series' => $series, 'buckets' => array_values($buckets)];
    }

    /** @return array<string,array<string,mixed>> */
    /**
     * Ringkasan Home. Setiap hitungan dibatasi sesuai yang boleh dilihat viewer
     * (lihat Scope). Kontak belum dibatasi: lihat catatan di CHANGELOG.
     */
    public static function overview(?array $viewer = null): array
    {
        $today = date('Y-m-d 00:00:00');
        $batasDevice = Scope::owned($viewer, 'created_by');   // devices, message_templates, message_queue, scheduled_messages, broadcast_campaigns
        $batasPesan  = Scope::viaDevice($viewer, 'device_id'); // messages, ai_rules, auto_replies (kolom device_id)

        // Menyusun dan menjalankan COUNT: WHERE asli dulu, batas pemilik di belakangnya.
        $hitung = static function (string $tabel, string $where, array $p = [], ?array $batas = null): int {
            $w = $batas === null ? $where : "({$where}) AND {$batas[0]}";
            $param = $batas === null ? $p : array_merge($p, $batas[1]);
            return (int) Db::fetchValue("SELECT COUNT(*) FROM {$tabel} WHERE {$w}", $param);
        };

        $devTotal     = $hitung('devices', 'deleted_at IS NULL', [], $batasDevice);
        $devOnline    = $hitung('devices', "deleted_at IS NULL AND status = 'connected'", [], $batasDevice);
        $devWaiting   = $hitung('devices', "deleted_at IS NULL AND status IN ('waiting_scan', 'initializing', 'connecting', 'reconnecting')", [], $batasDevice);
        $devChromeExt = $hitung('devices', "deleted_at IS NULL AND device_code LIKE 'CHROME_EXT%'", [], $batasDevice);
        $devDeleted   = $hitung('devices', 'deleted_at IS NOT NULL', [], $batasDevice);
        $devOffline   = max(0, $devTotal - $devOnline - $devWaiting);

        $sendSent   = $hitung('message_queue', "source = 'manual' AND status = 'sent' AND created_at >= ?", [$today], $batasDevice);
        $sendQueued = $hitung('message_queue', "source = 'manual' AND status IN ('pending', 'processing')", [], $batasDevice);
        $sendFailed = $hitung('message_queue', "source = 'manual' AND status = 'failed' AND created_at >= ?", [$today], $batasDevice);
        $sendAllTime = $hitung('message_queue', "source = 'manual'", [], $batasDevice)
            + $hitung('messages', "source = 'manual'", [], $batasPesan);

        $blastRunning = $hitung('broadcast_campaigns', "status = 'running'", [], $batasDevice);
        $blastTotal   = $hitung('broadcast_campaigns', '1=1', [], $batasDevice);
        $blastPending = $hitung('scheduled_messages', "status IN ('pending', 'queued')", [], $batasDevice);
        $blastSent    = $hitung('scheduled_messages', "status = 'sent'", [], $batasDevice);
        $blastFailed  = $hitung('scheduled_messages', "status = 'failed'", [], $batasDevice);

        $blastNextSql = "SELECT MIN(scheduled_at) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at >= NOW()";
        $blastNextParam = [];
        if ($batasDevice !== null) {
            $blastNextSql .= ' AND ' . $batasDevice[0];
            $blastNextParam = $batasDevice[1];
        }
        $blastNext = Db::fetchValue($blastNextSql, $blastNextParam);

        $antreanPending = $hitung('message_queue', "status IN ('pending', 'processing')", [], $batasDevice);
        $antreanFailed  = $hitung('message_queue', "status = 'failed'", [], $batasDevice);
        $antreanSent    = $hitung('message_queue', "status = 'sent' AND created_at >= ?", [$today], $batasDevice);
        $antreanAllTime = $hitung('message_queue', '1=1', [], $batasDevice);

        $botRules   = $hitung('ai_rules', 'is_active = 1', [], $batasPesan)
            + $hitung('auto_replies', 'is_active = 1', [], $batasPesan);
        $botReplies = $hitung('messages', "direction = 'out' AND source IN ('bot', 'ai') AND created_at >= ?", [$today], $batasPesan);
        $botAllTime = $hitung('messages', "direction = 'out' AND source IN ('bot', 'ai')", [], $batasPesan);

        // Kontak: buku kontak milik pemilik yang sedang login.
        $batasKontak = Scope::owned($viewer, 'owner_id');
        $contTotal = $hitung('contacts', 'is_group = 0 AND phone_number IS NOT NULL', [], $batasKontak);
        $contBlack = $hitung('contacts', 'is_blacklisted = 1', [], $batasKontak);

        $tplTotal  = $hitung('message_templates', '1=1', [], $batasDevice);
        $tplActive = $hitung('message_templates', 'is_active = 1', [], $batasDevice);

        return [
            'devices' => [
                'total' => $devTotal, 'online' => $devOnline, 'waiting' => $devWaiting,
                'offline' => $devOffline, 'chrome_ext' => $devChromeExt, 'deleted' => $devDeleted,
                'attention' => ($devOffline + $devWaiting) > 0,
            ],
            'sender' => [
                'sent_today' => $sendSent, 'queued' => $sendQueued, 'failed_today' => $sendFailed,
                'total_all' => $sendAllTime,
                'attention' => $sendFailed > 0,
            ],
            'blast' => [
                'running' => $blastRunning, 'total' => $blastTotal, 'pending' => $blastPending,
                'next_at' => $blastNext, 'sent' => $blastSent, 'failed' => $blastFailed,
                'attention' => $blastFailed > 0,
            ],
            'antrean' => [
                'pending' => $antreanPending, 'failed' => $antreanFailed, 'sent_today' => $antreanSent,
                'total_all' => $antreanAllTime,
                'attention' => $antreanFailed > 0,
            ],
            'bot' => [
                'rules_active' => $botRules, 'replies_today' => $botReplies,
                'total_all' => $botAllTime,
                'attention' => false,
            ],
            'contacts' => [
                'total' => $contTotal, 'blacklisted' => $contBlack, 'attention' => false,
            ],
            'template' => [
                'total' => $tplTotal, 'active' => $tplActive, 'attention' => false,
            ],
        ];
    }
}
