<?php
declare(strict_types=1);

/**
 * Endpoint Pengaturan Server (Multi-VPS Failover & Server Management)
 * Khusus role `superadmin`.
 */

// GET /api/v1/servers - List semua server
$R->get('/api/v1/servers', function (array $p): void {
    Auth::requireSuperAdmin();
    $list = Repo::servers()->listAll();
    ApiResponse::ok($list);
});

// POST /api/v1/servers - Tambah server VPS baru
$R->post('/api/v1/servers', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['name', 'host', 'port', 'status', 'notes']);
    if ($errors !== []) {
        ApiResponse::badRequest('Data tidak valid.', $errors);
    }

    $name = Validate::str($body, 'name', '');
    $host = Validate::str($body, 'host', '');
    $port = isset($body['port']) ? (int) $body['port'] : 3000;
    $status = Validate::str($body, 'status', 'standby');
    $notes = Validate::str($body, 'notes', '');

    if ($name === '') {
        $errors['name'] = 'Nama server wajib diisi.';
    }
    if ($host === '') {
        $errors['host'] = 'Host atau IP server wajib diisi.';
    }
    if ($port < 1 || $port > 65535) {
        $errors['port'] = 'Port harus antara 1 dan 65535.';
    }
    if (!in_array($status, ['active', 'maintenance', 'standby', 'offline'], true)) {
        $errors['status'] = 'Status tidak valid.';
    }

    if ($errors !== []) {
        ApiResponse::badRequest('Data tidak valid.', $errors);
    }

    try {
        $server = Repo::servers()->create([
            'name'   => $name,
            'host'   => $host,
            'port'   => $port,
            'status' => $status,
            'notes'  => $notes,
        ]);
        Audit::log('server.created', 'servers', (string) $server['id'], ['name' => $name, 'host' => $host, 'port' => $port]);
        ApiResponse::ok($server);
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            ApiResponse::badRequest('Nama server sudah digunakan.', ['name' => 'Nama server sudah digunakan.']);
        }
        throw $e;
    }
});

// PUT /api/v1/servers/{id} - Update detail server
$R->put('/api/v1/servers/{id}', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    $id = (int) $p['id'];
    $server = Repo::servers()->findById($id);
    if ($server === null) {
        ApiResponse::notFound('Server tidak ditemukan.');
    }

    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['name', 'host', 'port', 'status', 'notes']);
    if ($errors !== []) {
        ApiResponse::badRequest('Data tidak valid.', $errors);
    }

    $patch = [];
    if (array_key_exists('name', $body)) {
        $name = Validate::str($body, 'name', '');
        if ($name === '') {
            $errors['name'] = 'Nama server tidak boleh kosong.';
        } else {
            $patch['name'] = $name;
        }
    }
    if (array_key_exists('host', $body)) {
        $host = Validate::str($body, 'host', '');
        if ($host === '') {
            $errors['host'] = 'Host atau IP server tidak boleh kosong.';
        } else {
            $patch['host'] = $host;
        }
    }
    if (array_key_exists('port', $body)) {
        $port = (int) $body['port'];
        if ($port < 1 || $port > 65535) {
            $errors['port'] = 'Port harus antara 1 dan 65535.';
        } else {
            $patch['port'] = $port;
        }
    }
    if (array_key_exists('status', $body)) {
        $status = (string) $body['status'];
        if (!in_array($status, ['active', 'maintenance', 'standby', 'offline'], true)) {
            $errors['status'] = 'Status tidak valid.';
        } else {
            $patch['status'] = $status;
        }
    }
    if (array_key_exists('notes', $body)) {
        $patch['notes'] = Validate::str($body, 'notes', '');
    }

    if ($errors !== []) {
        ApiResponse::badRequest('Data tidak valid.', $errors);
    }

    try {
        $updated = Repo::servers()->update($id, $patch);
        Audit::log('server.updated', 'servers', (string) $id, $patch);
        ApiResponse::ok($updated);
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            ApiResponse::badRequest('Nama server sudah digunakan.', ['name' => 'Nama server sudah digunakan.']);
        }
        throw $e;
    }
});

// POST /api/v1/servers/{id}/activate - Set / failover ke server ini
$R->post('/api/v1/servers/{id}/activate', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    $id = (int) $p['id'];
    $server = Repo::servers()->findById($id);
    if ($server === null) {
        ApiResponse::notFound('Server tidak ditemukan.');
    }

    $active = Repo::servers()->setActive($id);
    Audit::log('server.activated', 'servers', (string) $id, [
        'name' => $active['name'],
        'host' => $active['host'],
        'port' => $active['port'],
    ]);

    ApiResponse::ok([
        'message' => 'Server aktif berhasil dialihkan ke ' . $active['name'],
        'server'  => $active,
    ]);
});

// DELETE /api/v1/servers/{id} - Hapus server (kecuali yang aktif)
$R->delete('/api/v1/servers/{id}', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    $id = (int) $p['id'];
    $server = Repo::servers()->findById($id);
    if ($server === null) {
        ApiResponse::notFound('Server tidak ditemukan.');
    }

    try {
        Repo::servers()->delete($id);
        Audit::log('server.deleted', 'servers', (string) $id, ['name' => $server['name']]);
        ApiResponse::ok(['message' => 'Server berhasil dihapus.']);
    } catch (ApiException $e) {
        ApiResponse::badRequest($e->getMessage());
    }
});

// POST /api/v1/servers/test-connection - Tes koneksi socket/ping port ke VPS
$R->post('/api/v1/servers/test-connection', function (array $p): void {
    Auth::requireSuperAdmin();
    $body = Validate::body();

    $host = Validate::str($body, 'host', '');
    $port = isset($body['port']) ? (int) $body['port'] : 3000;

    if ($host === '') {
        ApiResponse::badRequest('Host / IP wajib diisi.');
    }
    if ($port < 1 || $port > 65535) {
        ApiResponse::badRequest('Port tidak valid.');
    }

    $timeout = 2.0; // detik
    $start = microtime(true);
    $errno = 0;
    $errstr = '';

    // Tes socket TCP connect
    $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
    $elapsedMs = round((microtime(true) - $start) * 1000, 2);

    if ($fp) {
        fclose($fp);
        ApiResponse::ok([
            'reachable'  => true,
            'latency_ms' => $elapsedMs,
            'message'    => "Berhasil terhubung ke {$host}:{$port} dalam {$elapsedMs} ms",
        ]);
    } else {
        ApiResponse::ok([
            'reachable'  => false,
            'latency_ms' => $elapsedMs,
            'error'      => $errstr ?: 'Koneksi ditolak atau timeout',
            'message'    => "Gagal terhubung ke {$host}:{$port}: " . ($errstr ?: 'Connection timed out'),
        ]);
    }
});
