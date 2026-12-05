<?php
// Rute settings. Pengaturan dan audit log.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== SETTINGS & AUDIT ===================================

$R->get('/api/v1/settings', function (array $p): void {
    $user = Auth::requireAdmin();
    $all = Settings::all();

    // Jangan pernah kirim NODE_API_TOKEN lewat endpoint ini
    unset($all['NODE_API_TOKEN']);

    // Khusus superadmin yang boleh melihat konfigurasi Paywuz, tarif, status QRIS & status pendaftaran global
    $isSuper = ($user['role'] ?? '') === 'superadmin';
    if (!$isSuper) {
        unset(
            $all['PAYWUZ_API_KEY'], $all['PAYWUZ_ENV'], $all['PAYWUZ_DEFAULT_METHOD'], 
            $all['ALLOW_REGISTER'], $all['PLAN_PRICE_MONTHLY'], $all['PLAN_PRICE_YEARLY'],
            $all['PAYWUZ_QRIS_STATUS'], $all['PAYWUZ_QRIS_ENABLED']
        );
    }

    ApiResponse::ok($all);
});

// Endpoint publik untuk tarif harga paket langganan (dapat dibaca oleh landing page tanpa login)
$R->get('/api/v1/settings/public', function (array $p): void {
    $monthly         = Settings::getInt('PLAN_PRICE_MONTHLY', 49999);
    $yearly          = Settings::getInt('PLAN_PRICE_YEARLY', 499999);
    $monthlyOriginal = Settings::getInt('PLAN_PRICE_MONTHLY_ORIGINAL', 0);
    $yearlyOriginal  = Settings::getInt('PLAN_PRICE_YEARLY_ORIGINAL', 0);
    $proMonthlyLimit = max(0, Settings::getInt('PRO_MONTHLY_MESSAGE_LIMIT', 0));
    $proYearlyLimit  = max(0, Settings::getInt('PRO_YEARLY_MESSAGE_LIMIT', 0));
    $proMonthlyLabel = trim((string) Settings::get('PRO_MONTHLY_LABEL', 'Unlimited Pesan'));
    $proYearlyLabel  = trim((string) Settings::get('PRO_YEARLY_LABEL', 'Unlimited Pesan'));
    if ($proMonthlyLabel === '') {
        $proMonthlyLabel = 'Unlimited Pesan';
    }
    if ($proYearlyLabel === '') {
        $proYearlyLabel = 'Unlimited Pesan';
    }
    ApiResponse::ok([
        'PLAN_PRICE_MONTHLY'          => $monthly,
        'PLAN_PRICE_YEARLY'           => $yearly,
        'PLAN_PRICE_MONTHLY_ORIGINAL' => $monthlyOriginal,
        'PLAN_PRICE_YEARLY_ORIGINAL'  => $yearlyOriginal,
        'PRO_MONTHLY_MESSAGE_LIMIT'   => $proMonthlyLimit,
        'PRO_YEARLY_MESSAGE_LIMIT'    => $proYearlyLimit,
        'PRO_MONTHLY_LABEL'           => $proMonthlyLabel,
        'PRO_YEARLY_LABEL'            => $proYearlyLabel,
        'formatted_monthly'           => 'Rp ' . number_format($monthly, 0, ',', '.'),
        'formatted_yearly'            => 'Rp ' . number_format($yearly, 0, ',', '.'),
        'formatted_monthly_original'  => $monthlyOriginal > $monthly ? 'Rp ' . number_format($monthlyOriginal, 0, ',', '.') : '',
        'formatted_yearly_original'   => $yearlyOriginal > $yearly ? 'Rp ' . number_format($yearlyOriginal, 0, ',', '.') : '',
    ]);
});

$R->put('/api/v1/settings', function (array $p): void {
    $user = Auth::requireAdmin();
    $body = Validate::body();
    $isSuper = ($user['role'] ?? '') === 'superadmin';

    $allowed = Settings::writableKeys();
    // Non-superadmin dilarang mengubah konfigurasi Paywuz, tarif paket, dan pendaftaran akun baru
    if (!$isSuper) {
        $allowed = array_values(array_diff($allowed, [
            'PAYWUZ_API_KEY', 'PAYWUZ_ENV', 'PAYWUZ_DEFAULT_METHOD', 'ALLOW_REGISTER',
            'PLAN_PRICE_MONTHLY', 'PLAN_PRICE_YEARLY', 'PLAN_PRICE_MONTHLY_ORIGINAL', 'PLAN_PRICE_YEARLY_ORIGINAL',
            'PRO_MONTHLY_MESSAGE_LIMIT', 'PRO_YEARLY_MESSAGE_LIMIT', 'PRO_MONTHLY_LABEL', 'PRO_YEARLY_LABEL',
            'PROMO_COUPON_CODE', 'PROMO_COUPON_PERCENT', 'PROMO_COUPONS', 'UPGRADE_NOTIFY_WA',
            'PAYWUZ_QRIS_STATUS', 'PAYWUZ_QRIS_ENABLED'
        ]));
    }

    $errors  = Validate::rejectUnknown($body, $allowed);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $saved = [];
    foreach ($body as $k => $v) {
        $val = is_scalar($v) ? (string) $v : '';
        Settings::set((string) $k, $val);
        $saved[(string) $k] = $val;
    }

    Audit::log('settings.updated', 'settings', null, ['keys' => array_keys($saved)]);
    ApiResponse::ok($saved);
});

$R->get('/api/v1/audit-logs', function (array $p): void {
    $viewer = Auth::requireAdmin();
    $q = Validate::query();

    $limit  = Validate::limit($q, 50, 200);
    $offset = max(0, Validate::int($q, 'offset', 0));

    $filters = [];
    foreach (['action', 'entity', 'user_id', 'date_from', 'date_to', 'grup'] as $f) {
        if (!empty($q[$f])) {
            $filters[$f] = $q[$f];
        }
    }

    $res = Audit::paginate($limit, $offset, $filters, $viewer);

    ApiResponse::ok($res['items'], [
        'total'   => $res['total'],
        'limit'   => $limit,
        'offset'  => $offset,
        'has_more'=> ($offset + $limit) < $res['total'],
    ]);
});

// Ringkasan halaman Home: satu bagian per menu, dihitung langsung dari tabel.
$R->get('/api/v1/home/overview', function (array $p): void {
    Auth::require();
    ApiResponse::ok(HomeRepo::overview(Auth::require()));
});

// Volume chat untuk grafik Home. range: day | month | year (default day).
$R->get('/api/v1/home/chat-volume', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    ApiResponse::ok(HomeRepo::chatVolume(Validate::str($q, 'range', 'day'), Auth::require()));
});

$R->get('/api/v1/dashboard/summary', function (array $p): void {
    // Hanya superadmin: angka ini global untuk semua tenant, dan tidak dipakai halaman mana pun.
    Auth::requireSuperAdmin();
    ApiResponse::ok(Repo::dashboardSummary());
});

$R->get('/api/v1/commands', function (array $p): void {
    $user  = Auth::requireAdmin();
    $q     = Validate::query();
    $limit = Validate::limit($q, 50, 200);

    $res = Repo::commands()->list($limit, Validate::int($q, 'status', 0) !== 0 ? Validate::str($q, 'status', '') : null, $user);

    ApiResponse::ok($res['items'], ['total' => $res['total']]);
});

$R->get('/api/v1/settings/free-limit', function (array $p): void {
    Auth::requireSuperAdmin();
    ApiResponse::ok([
        'limit' => RateLimit::getFreeMessageLimit(),
    ]);
});

$R->post('/api/v1/settings/free-limit', function (array $p): void {
    Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $body = Validate::body();
    $limit = max(1, min(100000, (int) ($body['limit'] ?? 10)));
    RateLimit::setFreeMessageLimit($limit);
    Audit::log('settings.free_limit_updated', 'settings', null, ['limit' => $limit]);
    ApiResponse::ok([
        'limit'   => $limit,
        'message' => "Limit pesan paket Free diperbarui menjadi {$limit} pesan.",
    ]);
});

$R->get('/api/v1/superadmin/overview', function (array $p): void {
    Auth::requireSuperAdmin();
    try {
        Repo::devices()->markStaleOffline();
    } catch (\Throwable $e) {
    }

    $usersToday = (int) Db::fetchValue('SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()');
    $messagesToday = (int) Db::fetchValue("SELECT COUNT(*) FROM messages WHERE direction = 'out' AND DATE(created_at) = CURDATE()");
    $devicesTotal = (int) Db::fetchValue("SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL");
    $devicesConnected = (int) Db::fetchValue("SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL AND status = 'connected'");
    $devicesWaiting = (int) Db::fetchValue("SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL AND status IN ('waiting_scan', 'initializing', 'connecting', 'reconnecting')");
    $devicesOffline = max(0, $devicesTotal - $devicesConnected - $devicesWaiting);
    $devicesChromeExt = (int) Db::fetchValue("SELECT COUNT(*) FROM devices WHERE deleted_at IS NULL AND device_code LIKE 'CHROME_EXT%'");
    $queuePending = (int) Db::fetchValue("SELECT COUNT(*) FROM message_queue WHERE status IN ('pending', 'processing')");
    $queueFailedToday = (int) Db::fetchValue("SELECT COUNT(*) FROM message_queue WHERE status = 'failed' AND DATE(created_at) = CURDATE()");

    $devItems = Db::fetchAll(
        "SELECT d.id, d.name, d.device_code, d.phone_number, d.status, d.last_seen_at,
                u.username AS owner_username, u.full_name AS owner_name,
                (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id AND m.direction = 'out' AND DATE(m.created_at) = CURDATE()) AS sent_today,
                (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id AND m.direction = 'out') AS messages_sent,
                (SELECT COUNT(*) FROM messages m WHERE m.device_id = d.id AND m.direction = 'in') AS messages_received
           FROM devices d
           LEFT JOIN users u ON u.id = d.created_by
          WHERE d.deleted_at IS NULL
          ORDER BY CASE
                     WHEN d.status = 'connected' THEN 0
                     WHEN d.status IN ('waiting_scan', 'initializing', 'connecting', 'reconnecting') THEN 1
                     ELSE 2
                   END ASC,
                   sent_today DESC,
                   d.last_seen_at DESC,
                   d.id DESC
          LIMIT 100"
    );
    foreach ($devItems as $idx => $dv) {
        $devItems[$idx]['pretty_phone'] = !empty($dv['phone_number'])
            ? Validate::prettyPhone((string) $dv['phone_number'])
            : null;
    }

    $uRows = Db::fetchAll(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c
           FROM users
          WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
          GROUP BY DATE(created_at)"
    );
    $mRows = Db::fetchAll(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c
           FROM messages
          WHERE direction = 'out' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
          GROUP BY DATE(created_at)"
    );

    $uMap = [];
    foreach ($uRows as $r) {
        $uMap[(string) $r['d']] = (int) $r['c'];
    }
    $mMap = [];
    foreach ($mRows as $r) {
        $mMap[(string) $r['d']] = (int) $r['c'];
    }
    $pMap = [];
    try {
        $pRows = Db::fetchAll(
            "SELECT DATE(created_at) AS d, COUNT(*) AS c
               FROM invoices
              WHERE status = 'paid' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
              GROUP BY DATE(created_at)"
        );
        foreach ($pRows as $r) {
            $pMap[(string) $r['d']] = (int) $r['c'];
        }
    } catch (\Throwable $e) {
    }

    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $days[] = [
            'date'     => $d,
            'label'    => date('d/m', strtotime($d)),
            'users'    => $uMap[$d] ?? 0,
            'messages' => $mMap[$d] ?? 0,
            'payments' => $pMap[$d] ?? 0,
        ];
    }

    ApiResponse::ok([
        'users_today'        => $usersToday,
        'messages_today'     => $messagesToday,
        'devices_total'      => $devicesTotal,
        'devices_connected'  => $devicesConnected,
        'devices_waiting'    => $devicesWaiting,
        'devices_offline'    => $devicesOffline,
        'devices_chrome_ext' => $devicesChromeExt,
        'queue_pending'      => $queuePending,
        'queue_failed_today' => $queueFailedToday,
        'device_items'       => $devItems,
        'chart_7d'           => $days,
    ]);
});

$R->get('/api/v1/superadmin/chart', function (array $p): void {
    Auth::requireSuperAdmin();
    // Route params contain only path placeholders; query parameters come from Validate::query().
    $range = Validate::str(Validate::query(), 'range', 'day');
    if (!in_array($range, ['day', 'month', 'year', 'all'], true)) {
        $range = 'day';
    }

    $today = new DateTimeImmutable('today');
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $buckets = [];
    if ($range === 'day') {
        for ($i = 29; $i >= 0; $i--) {
            $d = $today->modify("-{$i} days");
            $buckets[$d->format('Y-m-d')] = ['label' => $d->format('d/m'), 'users' => 0, 'messages' => 0, 'payments' => 0];
        }
        $fmt = '%Y-%m-%d';
        $start = $today->modify('-29 days')->format('Y-m-d 00:00:00');
    } elseif ($range === 'month') {
        $monthStart = $today->modify('first day of this month');
        for ($i = 11; $i >= 0; $i--) {
            $d = $monthStart->modify("-{$i} months");
            $buckets[$d->format('Y-m')] = ['label' => $months[(int) $d->format('n') - 1] . ' ' . $d->format('Y'), 'users' => 0, 'messages' => 0, 'payments' => 0];
        }
        $fmt = '%Y-%m';
        $start = $monthStart->modify('-11 months')->format('Y-m-d 00:00:00');
    } else {
        if ($range === 'all') {
            $earliest = null;
            foreach (['users', 'messages', 'invoices'] as $table) {
                try {
                    $candidate = Db::fetchValue("SELECT MIN(created_at) FROM {$table}");
                    if ($candidate && (!$earliest || (string) $candidate < (string) $earliest)) {
                        $earliest = (string) $candidate;
                    }
                } catch (\Throwable $e) {
                }
            }
            $firstYear = $earliest ? (int) date('Y', strtotime((string) $earliest)) : (int) $today->format('Y');
        } else {
            $firstYear = (int) $today->format('Y') - 4;
        }
        $lastYear = (int) $today->format('Y');
        for ($year = $firstYear; $year <= $lastYear; $year++) {
            $buckets[(string) $year] = ['label' => (string) $year, 'users' => 0, 'messages' => 0, 'payments' => 0];
        }
        $fmt = '%Y';
        $start = $firstYear . '-01-01 00:00:00';
    }

    $fill = static function (string $sql, string $field) use (&$buckets, $fmt, $start): void {
        foreach (Db::fetchAll($sql, [$start]) as $row) {
            $key = (string) $row['bucket'];
            if (isset($buckets[$key])) {
                $buckets[$key][$field] = (int) $row['total'];
            }
        }
    };
    $fill("SELECT DATE_FORMAT(created_at, '{$fmt}') AS bucket, COUNT(*) AS total FROM users WHERE created_at >= ? GROUP BY bucket", 'users');
    $fill("SELECT DATE_FORMAT(created_at, '{$fmt}') AS bucket, COUNT(*) AS total FROM messages WHERE direction = 'out' AND created_at >= ? GROUP BY bucket", 'messages');
    try {
        $fill("SELECT DATE_FORMAT(created_at, '{$fmt}') AS bucket, COUNT(*) AS total FROM invoices WHERE status = 'paid' AND created_at >= ? GROUP BY bucket", 'payments');
    } catch (\Throwable $e) {
    }

    ApiResponse::ok(['range' => $range, 'buckets' => array_values($buckets)]);
});

$R->get('/api/v1/settings/inbox-visibility', function (array $p): void {
    Auth::requireAuth();
    ApiResponse::ok([
        'enabled' => Settings::get('INBOX_ENABLED_FOR_USERS', '0') === '1',
    ]);
});

$R->post('/api/v1/settings/inbox-visibility', function (array $p): void {
    Auth::requireSuperAdmin();
    $b = Validate::jsonBody();
    $enabled = !empty($b['enabled']);
    Settings::set('INBOX_ENABLED_FOR_USERS', $enabled ? '1' : '0');
    Audit::log('settings.inbox_visibility', 'settings', 'INBOX_ENABLED_FOR_USERS', ['enabled' => $enabled]);
    ApiResponse::ok(['enabled' => $enabled]);
});
