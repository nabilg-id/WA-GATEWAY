<?php
// Rute settings. Pengaturan dan audit log.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== SETTINGS & AUDIT ===================================

$R->get('/api/v1/settings', function (array $p): void {
    Auth::requireAdmin();
    $all = Settings::all();

    // Jangan pernah kirim NODE_API_TOKEN lewat endpoint ini
    unset($all['NODE_API_TOKEN']);

    ApiResponse::ok($all);
});

$R->put('/api/v1/settings', function (array $p): void {
    Auth::requireAdmin();
    $body = Validate::body();

    $allowed = Settings::writableKeys();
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
    Auth::requireAdmin();
    $q = Validate::query();

    $limit  = max(1, min(200, Validate::int($q, 'limit', 50)));
    $offset = max(0, Validate::int($q, 'offset', 0));

    $filters = [];
    foreach (['action', 'entity', 'user_id', 'date_from', 'date_to'] as $f) {
        if (!empty($q[$f])) {
            $filters[$f] = $q[$f];
        }
    }

    $res = Audit::paginate($limit, $offset, $filters);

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
    ApiResponse::ok(HomeRepo::overview());
});

// Volume chat untuk grafik Home. range: day | month | year (default day).
$R->get('/api/v1/home/chat-volume', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    ApiResponse::ok(HomeRepo::chatVolumeBySource(Validate::str($q, 'range', 'day')));
});

$R->get('/api/v1/dashboard/summary', function (array $p): void {
    ApiResponse::ok(Repo::dashboardSummary());
});

$R->get('/api/v1/commands', function (array $p): void {
    Auth::requireAdmin();
    $q     = Validate::query();
    $limit = max(1, min(200, Validate::int($q, 'limit', 50)));

    $res = Repo::commands()->list($limit, Validate::int($q, 'status', 0) !== 0 ? Validate::str($q, 'status', '') : null);

    ApiResponse::ok($res['items'], ['total' => $res['total']]);
});
