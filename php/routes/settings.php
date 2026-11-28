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
    $monthly = Settings::getInt('PLAN_PRICE_MONTHLY', 49999);
    $yearly  = Settings::getInt('PLAN_PRICE_YEARLY', 499999);
    ApiResponse::ok([
        'PLAN_PRICE_MONTHLY' => $monthly,
        'PLAN_PRICE_YEARLY'  => $yearly,
        'formatted_monthly'  => 'Rp ' . number_format($monthly, 0, ',', '.'),
        'formatted_yearly'   => 'Rp ' . number_format($yearly, 0, ',', '.'),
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
            'PLAN_PRICE_MONTHLY', 'PLAN_PRICE_YEARLY', 'PAYWUZ_QRIS_STATUS', 'PAYWUZ_QRIS_ENABLED'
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

    $usersToday = (int) Db::fetchValue('SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()');
    $messagesToday = (int) Db::fetchValue("SELECT COUNT(*) FROM messages WHERE direction = 'out' AND DATE(created_at) = CURDATE()");
    $devicesConnected = (int) Db::fetchValue("SELECT COUNT(*) FROM devices WHERE status = 'connected'");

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

    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $days[] = [
            'date'     => $d,
            'label'    => date('d/m', strtotime($d)),
            'users'    => $uMap[$d] ?? 0,
            'messages' => $mMap[$d] ?? 0,
        ];
    }

    ApiResponse::ok([
        'users_today'       => $usersToday,
        'messages_today'    => $messagesToday,
        'devices_connected' => $devicesConnected,
        'chart_7d'          => $days,
    ]);
});
