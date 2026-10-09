<?php
// Rute devices. Device: daftar, tambah, ubah, hapus, restart.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== DEVICES ============================================

$R->get('/api/v1/devices', function (array $p): void {
    ApiResponse::ok(Repo::devices()->list(Validate::query()));
});

$R->post('/api/v1/devices', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'name', 'phone_number'],
        ['device_code', 'name']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $code = Validate::deviceCode((string) $body['device_code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Hanya huruf, angka, _ dan - (maks 64).']]);
    }

    $phone = null;
    if (!empty($body['phone_number'])) {
        $phone = Validate::normalizePhone((string) $body['phone_number']);
        if ($phone === null) {
            ApiResponse::validation(['fields' => ['phone_number' => 'Nomor tidak valid.']]);
        }
    }

    $device = Repo::devices()->create([
        'device_code'  => $code,
        'name'         => mb_substr(trim((string) $body['name']), 0, 128),
        'phone_number' => $phone,
        'created_by'   => (int) $user['id'],
    ]);

    Audit::log('device.created', 'devices', (string) $device['id'], ['device_code' => $code]);

    ApiResponse::ok($device, null, 201);
});

$R->get('/api/v1/devices/{id}', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok($device);
});

$R->put('/api/v1/devices/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['name', 'phone_number', 'notes']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $patch = [];
    if (isset($body['name'])) {
        $name = trim((string) $body['name']);
        if ($name === '') {
            ApiResponse::validation(['fields' => ['name' => 'Nama tidak boleh kosong.']]);
        }
        $patch['name'] = mb_substr($name, 0, 128);
    }
    if (array_key_exists('phone_number', $body)) {
        $patch['phone_number'] = empty($body['phone_number'])
            ? null
            : Validate::normalizePhone((string) $body['phone_number']);
    }
    if (isset($body['notes'])) {
        $patch['notes'] = mb_substr((string) $body['notes'], 0, 2000);
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::devices()->update((int) $device['id'], $patch);
    Audit::log('device.updated', 'devices', (string) $device['id'], $patch);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/devices/{id}', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    Repo::devices()->delete((int) $device['id']);
    Audit::log('device.deleted', 'devices', (string) $device['id'], [
        'device_code' => $device['device_code'],
    ]);

    ApiResponse::ok(['message' => 'Device dihapus.']);
});

// Buat token singkat untuk halaman QR tanpa login.
//
// Dashboard memanggil ini untuk mendapat link yang bisa dibuka di HP:
//     qr.html?code=<device_code>&token=<token>
// Token disimpan di settings supaya bisa dicabut dengan rotasi.
$R->post('/api/v1/devices/{id}/qr-link', function (array $p): void {
    $user = Auth::requireAdmin();
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    // Satu token per user, dirotasi tiap kali link dibuat supaya link lama
    // tidak bisa dipakai selamanya.
    $token = bin2hex(random_bytes(16));
    Settings::set('QR_SHARE_TOKEN', $token);

    $cfgApp = $CFG['app'];
    $url = rtrim((string) ($cfgApp['base_url'] ?? ''), '/');
    $url = preg_replace('#/api\.php/api/v1$#', '', $url);

    Audit::log('qr.link_created', 'devices', (string) $device['id'], [
        'by'    => $user['username'],
        'code'  => $device['device_code'],
    ]);

    ApiResponse::ok([
        'token' => $token,
        'url'   => $url . '/qr.html?code=' . urlencode($device['device_code'])
                    . '&token=' . $token,
        'note'  => 'Link ini hanya berlaku selama token tidak dirotasi. Jangan bagikan.',
    ], null, 201);
});

$R->post('/api/v1/devices/{id}/restart', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $cmdId = Repo::commands()->enqueue($device['device_code'], 'restart_session', ['requested_by' => 'dashboard']);
    Audit::log('device.restart', 'devices', (string) $device['id'], []);

    ApiResponse::ok([
        'message'    => 'Perintah restart diantrikan.',
        'command_id' => $cmdId,
        'note'       => 'Node.js mengambil perintah ini saat poll berikutnya.',
    ], null, 202);
});

// QR pairing - bisa diakses tanpa session dashboard.
//
// Halaman qr.html dibuka terpisah (misal di HP atau jendela lain) dan tidak
// punya cookie session. Endpoint ini diamakan token pendek yang dibuat
// dashboard, bukan session auth. Tanpa token, request tetap ditolak.
$R->get('/api/v1/qr/{code}/{token}', function (array $p): void {
    $code  = Validate::deviceCode((string) $p['code']);
    $token = (string) $p['token'];

    if ($code === null || !preg_match('/^[a-f0-9]{16,64}$/', $token)) {
        ApiResponse::forbidden('Token QR tidak valid.');
    }

    // Token harus cocok dengan qr_share_token yang dibuat dashboard saat
    // meminta link QR. Tanpa ini, siapa pun bisa melihat QR device.
    $expected = (string) Settings::get('QR_SHARE_TOKEN', '');
    if ($expected === '' || !hash_equals($expected, $token)) {
        Audit::log('qr.token_invalid', 'devices', $code, ['ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
        ApiResponse::forbidden('Token QR tidak valid.');
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    ApiResponse::ok([
        'device_id'     => (int) $device['id'],
        'device_code'   => $device['device_code'],
        'qr'            => $device['qr_data_url'],
        'status'        => $device['status'],
        'qr_updated_at' => $device['qr_updated_at'],
    ]);
});

$R->get('/api/v1/devices/{id}/qr', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    if (empty($device['qr_data_url'])) {
        ApiResponse::ok([
            'device_id' => (int) $device['id'],
            'qr'        => null,
            'status'    => $device['status'],
            'message'   => 'QR belum tersedia. Node.js akan mengirimnya saat device initializing.',
        ]);
    }

    ApiResponse::ok([
        'device_id'    => (int) $device['id'],
        'device_code'  => $device['device_code'],
        'qr'           => $device['qr_data_url'],
        'status'       => $device['status'],
        'qr_updated_at'=> $device['qr_updated_at'],
    ]);
});
