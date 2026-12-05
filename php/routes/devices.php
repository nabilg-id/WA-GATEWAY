<?php
// Rute devices. Device: daftar, tambah, ubah, hapus, restart.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== DEVICES ============================================

$R->get('/api/v1/devices', function (array $p): void {
    $user = Auth::require();
    $q = Validate::query();
    Validate::requireDateRange($q);
    $hasil = Repo::devices()->list($q, $user);
    if ($user['role'] === 'operator') {
        // Operator hanya melihat status device; detail lain (nomor, kode sesi) tidak dikirim.
        $hasil['items'] = array_map([DeviceRepo::class, 'ringkasanUntukOperator'], $hasil['items']);
    }
    ApiResponse::ok($hasil);
});

$R->post('/api/v1/devices', function (array $p): void {
    Auth::requireAdmin();
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'name', 'phone_number', 'device_id'],
        ['device_code', 'name']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $code = Validate::deviceCode((string) $body['device_code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Hanya huruf, angka, _ dan - (maks 64).']]);
    }

    // Device ID opsional. Dikirim saat pindah dari program lama supaya id
    // yang dulu ikut terbawa; dikosongkan, MySQL yang memberi nomor.
    $wantedId = null;
    if (isset($body['device_id']) && (string) $body['device_id'] !== '') {
        $wantedId = DeviceId::normalize($body['device_id']);
        if ($wantedId === null) {
            ApiResponse::validation(['fields' => [
                'device_id' => 'Device ID harus bilangan bulat positif.',
            ]]);
        }
        // Device yang soft-deleted tetap punya baris dan tetap occupy
        // nomor, jadi cek tanpa filter deleted_at.
        $occupied = Db::fetchOne('SELECT id FROM devices WHERE id = ? LIMIT 1', [$wantedId]);
        if ($occupied !== null) {
            ApiResponse::fail(
                DeviceId::conflictMessage($wantedId, (int) $occupied['id']),
                409
            );
        }
    }

    // Batasan kuota perangkat berdasarkan paket langganan
    if ($user['role'] !== 'superadmin') {
        $maxDev = (int) ($user['subscription_max_devices'] ?? 1);
        $curDev = (int) Db::fetchValue('SELECT COUNT(*) FROM devices WHERE created_by = ? AND deleted_at IS NULL', [(int) $user['id']]);
        if ($curDev >= $maxDev) {
            $tier = $user['subscription_tier'] ?? 'demo';
            if ($tier === 'demo') {
                ApiResponse::fail('Akun Demo dibatasi maksimal 1 perangkat WhatsApp. Silakan upgrade ke Paket Pro untuk menambah perangkat.', 403);
            } else {
                ApiResponse::fail('Batas kuota perangkat Anda telah tercapai (' . $maxDev . ' perangkat). Hubungi admin untuk upgrade.', 403);
            }
        }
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
        'device_id'    => $wantedId,
    ]);

    Audit::log('device.created', 'devices', (string) $device['id'], ['device_code' => $code]);

    ApiResponse::ok($device, null, 201);
});

$R->get('/api/v1/devices/{id}', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok($device);
});

$R->put('/api/v1/devices/{id}', function (array $p): void {
    Auth::requireAdmin();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['name', 'phone_number', 'notes', 'device_code', 'created_by']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $patch = [];
    // Kode perangkat dipakai Node (nama folder sesi), antrean, dan jadwal.
    // Penggantian harus lewat transaksi supaya tidak ada antrean yang
    // tertinggal di kode lama.
    $oldCode = null;
    if (isset($body['device_code'])) {
        $newCode = Validate::deviceCode(trim((string) $body['device_code']));
        if ($newCode === null) {
            ApiResponse::validation(['fields' => ['device_code' => 'Hanya huruf, angka, _ dan - (maks 64).']]);
        }
        if ($newCode !== $device['device_code']) {
            if (Repo::devices()->findByCode($newCode) !== null) {
                // "Device code", bukan "Device ID": kolom devices.id
                // sekarang juga punya UI sendiri, dan salah menyebutnya
                // bikin operator mengira yang bentrok itu kolom angka.
                ApiResponse::fail(
                    'Device code "' . $newCode . '" sudah dipakai device lain.',
                    409
                );
            }
            $patch['device_code'] = $newCode;
            $oldCode = (string) $device['device_code'];
        }
    }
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

    // Pemilik device menentukan kunci Gemini yang dipakai bot-nya, jadi
    // device yang dibuat sebelum fitur ini tetap bisa dapat AI: cukup diisi
    // pemiliknya. Kolom ini bukan kolom baru - ini created_by yang sudah ada,
    // sekarang jadi sumber relasi device -> pemilik -> kunci.
    //
    // sengaja dikembalikan ke null. Device tanpa pemilik berarti AI-nya mati,
// dan itu kondisi yang harus bisa sengaja dibuat.
    if (array_key_exists('created_by', $body)) {
        $ownerId = $body['created_by'];

        $user = Auth::require();
        $pemilikBaru = ($ownerId === null || $ownerId === '') ? null : (int) $ownerId;
        // Admin hanya boleh menetapkan dirinya atau operatornya. Mengosongkan pemilik
        // atau memindahkannya ke tenant lain hanya boleh Super Admin.
        if ($user['role'] !== 'superadmin' && ($pemilikBaru === null || !Auth::bolehAksesPemilik($user, $pemilikBaru))) {
            ApiResponse::validation(['fields' => [
                'created_by' => 'Pemilik harus Anda atau operator Anda. Hanya Super Admin yang bisa mengosongkan atau memindahkan pemilik.',
            ]]);
        }

        if ($ownerId === null || $ownerId === '') {
            $patch['created_by'] = null;
        } else {
            $ownerId = (int) $ownerId;
            $ada = Db::fetchValue(
                "SELECT COUNT(*) FROM users WHERE id = ? AND status = 'active'",
                [$ownerId]
            );
            // Disimpan apa adanya berarti device diam-diam tidak bisa punya
            // AI, dan tidak ada yang akan menyadarinya.
            if ((int) $ada !== 1) {
                ApiResponse::validation(['fields' => [
                    'created_by' => 'Pemilik tidak dikenal atau sudah nonaktif.',
                ]]);
            }
            $patch['created_by'] = $ownerId;
        }
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Db::transaction(function () use ($device, $patch, $oldCode) {
        $row = Repo::devices()->update((int) $device['id'], $patch);
        if ($oldCode !== null) {
            Repo::devices()->renameCodeCascade($oldCode, $patch['device_code']);
        }
        return $row;
    });

    Audit::log('device.updated', 'devices', (string) $device['id'], $patch);
    if ($oldCode !== null) {
        Audit::log('device.code_changed', 'devices', (string) $device['id'], [
            'from' => $oldCode,
            'to'   => $patch['device_code'],
        ]);
    }

    // Node menyimpan sesi WhatsApp di sessions/<kode>. Kode baru belum punya
    // folder itu: pindahkan folder lama ke nama baru, atau scan QR ulang.
    ApiResponse::ok(array_merge($updated, ['code_changed' => $oldCode !== null]));
});

// ===========================================================================
// Konfigurasi AI per device
//
// Terpisah dari endpoint replies karena ini jalur jawaban yang berbeda:
// rule manual dicocokkan dengan keyword, AI_rules dipakai utuh sebagai
// system prompt. Satu device punya keduanya; yang menentukan mana yang
// dipakai ada di Node, bukan di sini.
// ===========================================================================

// ===========================================================================
// Rule AI per device
//
// Banyak rule, satu instruksi: AiRuleRepo menggabungkan rule aktif ke
// ai_bots (untuk model dan hit_count). Gateway membaca instruksi dari
// ai_rules langsung, jadi baris ai_bots tidak pernah bisa mengaktifkan AI.
// ===========================================================================

/** Batas gabungan, sama dengan batas instruksi AI lama. */
function aiRuleTooLong(int $deviceId, string $extra): bool
{
    $current = Repo::aiRules()->activeLength($deviceId);
    $sep     = $current > 0 ? mb_strlen(AiRuleRepo::SEPARATOR) : 0;
    return $current + $sep + mb_strlen($extra) > 4000;
}

$R->get('/api/v1/devices/{id}/ai-rules', function (array $p): void {
    $user   = Auth::require();
    $device = Repo::devices()->findById($p['id']);
    devices_guard_baca($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    // Status kunci PEMILIK device, karena kunci itu yang dipakai gateway -
    // bukan kunci user yang sedang membuka halaman. Hanya boolean.
    $ownerId = (int) ($device['created_by'] ?? 0);
    ApiResponse::ok([
        'items'         => Repo::aiRules()->listForDevice((int) $device['id']),
        'has_owner'     => $ownerId > 0,
        'owner_is_me'   => $ownerId > 0 && $ownerId === (int) $user['id'],
        'owner_has_key' => $ownerId > 0 && Auth::hasGeminiKey($ownerId),
    ]);
});

$R->post('/api/v1/devices/{id}/ai-rules', function (array $p): void {
    Auth::requireAdmin();
    Auth::require();
    Auth::requireCsrf();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['instruction'], ['instruction']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $instruction = trim((string) $body['instruction']);
    if ($instruction === '') {
        ApiResponse::validation(['fields' => ['instruction' => 'Rule tidak boleh kosong.']]);
    }
    if (aiRuleTooLong((int) $device['id'], $instruction)) {
        ApiResponse::validation(['fields' => [
            'instruction' => 'Total rule AI aktif maksimal 4000 karakter. Nonaktifkan atau hapus rule lain dulu.',
        ]]);
    }

    $rule = Repo::aiRules()->create((int) $device['id'], $instruction);
    Audit::log('ai_rule.created', 'ai_rules', (string) $rule['id'], ['device_code' => $device['device_code']]);
    ApiResponse::ok($rule, null, 201);
});

$R->put('/api/v1/ai-rules/{id}', function (array $p): void {
    Auth::requireAdmin();
    Auth::require();
    Auth::requireCsrf();
    $rule = Repo::aiRules()->findById($p['id']);
    ai_rule_guard($rule);
    if ($rule === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['instruction']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $instruction = trim((string) ($body['instruction'] ?? ''));
    if ($instruction === '') {
        ApiResponse::validation(['fields' => ['instruction' => 'Instruksi rule wajib diisi.']]);
    }
    if (mb_strlen($instruction) > 4000) {
        ApiResponse::validation(['fields' => ['instruction' => 'Maksimal 4000 karakter.']]);
    }

    $updated = Repo::aiRules()->update((int) $rule['id'], $instruction);
    Audit::log('ai_rule.updated', 'ai_rules', (string) $rule['id'], ['instruction' => $instruction]);
    ApiResponse::ok($updated);
});

$R->put('/api/v1/ai-rules/{id}/toggle', function (array $p): void {
    Auth::requireAdmin();
    Auth::require();
    Auth::requireCsrf();
    $rule = Repo::aiRules()->findById($p['id']);
    ai_rule_guard($rule);
    if ($rule === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $activate = (int) $rule['is_active'] !== 1;
    if ($activate && aiRuleTooLong((int) $rule['device_id'], (string) $rule['instruction'])) {
        ApiResponse::validation(['fields' => [
            'instruction' => 'Total rule AI aktif maksimal 4000 karakter. Nonaktifkan rule lain dulu.',
        ]]);
    }

    $updated = Repo::aiRules()->setActive((int) $rule['id'], $activate);
    Audit::log('ai_rule.toggled', 'ai_rules', (string) $rule['id'], ['is_active' => $activate ? 1 : 0]);
    ApiResponse::ok($updated);
});

$R->delete('/api/v1/ai-rules/{id}', function (array $p): void {
    Auth::requireAdmin();
    Auth::require();
    Auth::requireCsrf();
    $rule = Repo::aiRules()->findById($p['id']);
    ai_rule_guard($rule);
    if ($rule === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    Repo::aiRules()->delete((int) $rule['id']);
    Audit::log('ai_rule.deleted', 'ai_rules', (string) $rule['id'], []);
    ApiResponse::ok(['message' => 'Rule dihapus.']);
});

// Pindahkan device ke devices.id yang lain.
//
// Endpoint terpisah dari PUT /devices/{id} karena yang dipindah bukan kolom
// biasa: `id` itu primary key yang dirujuk messages dan auto_replies lewat
// foreign key. Menaruhnya di dalam patch biasa akan membuat update biasa
// ikut menabrak primary key tanpa operator realizes.
$R->put('/api/v1/devices/{id}/device-id', function (array $p): void {
    Auth::requireAdmin();
    $user = Auth::require();
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['device_id']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }
    if (!array_key_exists('device_id', $body)) {
        ApiResponse::validation(['fields' => [
            'device_id' => 'Device ID wajib diisi.',
        ]]);
    }

    $newId = DeviceId::normalize($body['device_id']);
    if ($newId === null) {
        ApiResponse::validation(['fields' => [
            'device_id' => 'Device ID harus bilangan bulat positif.',
        ]]);
    }

    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    $oldId = (int) $device['id'];

    // Pesan "tidak ada yang berubah" dikembalikan sebagai 422, bukan 409:
    // ini kesalahan input, bukan konflik dengan device lain.
    if ($newId === $oldId) {
        ApiResponse::validation(['fields' => [
            'device_id' => DeviceId::sameMessage($oldId),
        ]]);
    }

    // Id yang sudah dipakai device lain dilempar ConflictException dari
    // repo dan jadi HTTP 409 oleh api.php - pesan menyebut nomor yang
    // bentrok supaya operator tidak perlu menebak.
    $updated = Db::transaction(static function () use ($oldId, $newId) {
        return Repo::devices()->updateId($oldId, $newId);
    });

    Audit::log('device.id_changed', 'devices', (string) $newId, [
        'from' => $oldId,
        'to'   => $newId,
        'by'   => $user['username'],
    ]);

    // device_code sengaja tidak ikut berubah: itu identitas lain, yaitu
    // nama folder session di VPS.
    ApiResponse::ok($updated);
});

$R->delete('/api/v1/devices/{id}', function (array $p): void {
    Auth::requireAdmin();
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    Repo::devices()->delete((int) $device['id']);
    Audit::log('device.deleted', 'devices', (string) $device['id'], [
        'device_code' => $device['device_code'],
    ]);

    ApiResponse::ok(['message' => 'Device dihapus.']);
});

$R->get('/api/v1/devices/{id}/messages', function (array $p): void {
    Auth::requireSuperAdmin();
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    $limit  = max(1, min(100, (int) ($_GET['limit'] ?? 30)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $dir    = (($_GET['direction'] ?? 'out') === 'in') ? 'in' : 'out';
    $total  = (int) Db::fetchValue("SELECT COUNT(*) FROM messages WHERE device_id = ? AND direction = ?", [(int) $device['id'], $dir]);
    if ($dir === 'out') {
        try {
            $fb = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM messages WHERE device_id = ? AND direction = 'out' AND text LIKE '%FEEDBACK BROADCAST MASUK%'",
                [(int) $device['id']]
            );
            $total = max(0, $total - $fb);
        } catch (\Throwable $e) {
        }
    }
    $rows   = Db::fetchAll(
        "SELECT *
           FROM messages
          WHERE device_id = ? AND direction = ?
          ORDER BY id DESC
          " . Db::limit($limit, $offset),
        [(int) $device['id'], $dir]
    );
    if ($dir === 'out') {
        $rows = array_values(array_filter($rows, static function (array $m): bool {
            $txt = (string) ($m['body'] ?? $m['message'] ?? $m['text'] ?? $m['message_text'] ?? '');
            return strpos($txt, 'FEEDBACK BROADCAST MASUK') === false;
        }));
    }
    ApiResponse::ok([
        'items'  => $rows,
        'total'  => $total,
        'limit'  => $limit,
        'offset' => $offset,
    ]);
});

// Buat token singkat untuk halaman QR tanpa login.
//
// Dashboard memanggil ini untuk mendapat link yang bisa dibuka di HP:
//     qr.html?code=<device_code>&token=<token>
// Token disimpan di settings supaya bisa dicabut dengan rotasi.
$R->post('/api/v1/devices/{id}/qr-link', function (array $p): void {
    $user = Auth::requireAdmin();
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    // Satu token per user, dirotasi tiap kali link dibuat supaya link lama
    // tidak bisa dipakai selamanya.
    $token = bin2hex(random_bytes(16));
    Settings::set('QR_SHARE_TOKEN', $token);

    // Dibaca di dalam handler: closure tidak melihat $CFG milik api.php
    // (pola yang sama dengan routes/cron.php).
    $cfg = require dirname(__DIR__) . '/config.php';
    $url = rtrim((string) ($cfg['app']['base_url'] ?? ''), '/');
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
    Auth::requireAdmin();
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $cmdId = Repo::commands()->enqueue($device['device_code'], 'restart_session', ['requested_by' => 'dashboard']);
    Audit::log('device.restart', 'devices', (string) $device['id'], []);

    ApiResponse::ok([
        'message'    => 'Perintah restart berhasil dijadwalkan.',
        'command_id' => $cmdId,
        'note'       => 'Sistem gateway akan memuat ulang koneksi perangkat dalam beberapa detik.',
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
    Auth::requireAdmin();
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    if (empty($device['qr_data_url'])) {
        $st = (string) ($device['status'] ?? 'disconnected');
        $staleConnecting = ($st === 'connecting' && !empty($device['updated_at']) && strtotime((string) $device['updated_at']) < (time() - 45));
        // Jika device belum ada QR, jangan timpa command create_session/refresh_qr/restart yang masih pending/processing atau baru berjalan (<45 detik)
        if ($st === 'disconnected' || $st === 'offline' || $st === 'initializing' || $staleConnecting) {
            $existing = Db::fetchValue(
                "SELECT COUNT(*) FROM command_queue
                 WHERE device_code = ?
                   AND command IN ('restart_session', 'create_session', 'refresh_qr')
                   AND (status IN ('pending', 'processing') OR created_at >= DATE_SUB(NOW(), INTERVAL 45 SECOND))",
                [$device['device_code']]
            );
            if ((int) $existing === 0) {
                Repo::commands()->enqueue($device['device_code'], 'restart_session', ['requested_by' => 'qr_poll']);
            }
        }

        ApiResponse::ok([
            'device_id'    => (int) $device['id'],
            'qr'           => null,
            'status'       => $device['status'],
            'note'         => $device['gateway_status_note'] ?? null,
            'last_seen_at' => $device['last_seen_at'] ?? null,
            'message'      => !empty($device['gateway_status_note'])
                ? (string) $device['gateway_status_note']
                : 'QR Code sedang disiapkan oleh sistem. Silakan tunggu beberapa detik.',
        ]);
    }

    ApiResponse::ok([
        'device_id'    => (int) $device['id'],
        'device_code'  => $device['device_code'],
        'qr'           => $device['qr_data_url'],
        'status'       => $device['status'],
        'note'         => $device['gateway_status_note'] ?? null,
        'last_seen_at' => $device['last_seen_at'] ?? null,
        'qr_updated_at'=> $device['qr_updated_at'],
    ]);
});

// Request pairing code via backend command queue
$R->post('/api/v1/devices/{id}/pairing-code', function (array $p): void {
    $user = Auth::require();
    if ($user['role'] === 'operator') {
        ApiResponse::forbidden('Hanya admin yang dapat meminta pairing code.');
    }

    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    devices_guard($device);

    $body = Validate::body();
    $rawPhone = trim((string) ($body['phone_number'] ?? $body['phone'] ?? ''));
    if ($rawPhone === '') {
        ApiResponse::validation(['fields' => ['phone_number' => 'Nomor WhatsApp wajib diisi.']]);
    }

    $phone = Validate::normalizePhone($rawPhone);
    if ($phone === null) {
        // Fallback jika bukan format normal 62: bersihkan digit non-angka
        $phone = preg_replace('/\D+/', '', $rawPhone);
        if (strlen($phone) < 9) {
            ApiResponse::validation(['fields' => ['phone_number' => 'Nomor WhatsApp tidak valid (minimal 9 digit).']]);
        }
    }

    // Reset pairing code lama agar polling tidak membaca kode usang
    $skey = 'PAIRING_CODE_' . $device['id'];
    Settings::set($skey, '');

    // Masukkan command refresh_qr dengan action pairing_code ke command_queue
    // Catatan: Pakai 'refresh_qr' agar kompatibel dengan ENUM MySQL tanpa perlu ALTER TABLE di cPanel
    $cmdId = Repo::commands()->enqueue($device['device_code'], 'refresh_qr', [
        'action'       => 'pairing_code',
        'phone'        => $phone,
        'requested_by' => 'dashboard',
    ]);

    ApiResponse::ok([
        'device_id'    => (int) $device['id'],
        'command_id'   => $cmdId,
        'phone_number' => $phone,
        'code'         => null,
        'message'      => 'Permintaan kode dikirim ke gateway, silakan tunggu beberapa detik.',
    ]);
});

$R->post('/api/v1/devices/{id}/disconnect', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    Auth::requireCsrf();

    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    // Cari nomor tujuan: phone_number device, atau fallback ke phone owner di tabel users
    $rawPhone = trim((string) ($device['phone_number'] ?? ''));
    if ($rawPhone === '' && !empty($device['created_by'])) {
        $ownerPhone = Db::fetchValue(
            'SELECT phone FROM users WHERE id = ? LIMIT 1',
            [(int) $device['created_by']]
        );
        $rawPhone = trim((string) ($ownerPhone ?? ''));
    }

    $targetPhone = $rawPhone !== '' ? Validate::normalizePhone($rawPhone) : null;
    $warningQueued = false;

    if ($targetPhone !== null) {
        $targetJid = $targetPhone . '@s.whatsapp.net';
        if (Validate::isSendableJid($targetJid)) {
            $senderCode = 'device_1785571975808';
            $warnText = 'Akun WA-Blast Anda Akan dinonaktifkan . jika ingin menggunakannya lagi upgrade ke PRO';
            $sentViaApi = false;
            if (function_exists('curl_init')) {
                $apiUrl = 'http://202.155.91.221:3000/send-message?tujuan=' . urlencode($targetPhone)
                    . '&pesan=' . urlencode($warnText)
                    . '&device_id=' . urlencode((string) $senderCode);
                $ch = curl_init($apiUrl);
                if ($ch !== false) {
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
                    curl_exec($ch);
                    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($httpCode >= 200 && $httpCode < 300) {
                        $sentViaApi = true;
                        $warningQueued = true;
                    }
                }
            }
            if (!$sentViaApi) {
                Repo::queue()->enqueue([
                    'device_code'  => (string) $senderCode,
                    'target_jid'   => $targetJid,
                    'target_phone' => $targetPhone,
                    'text'         => $warnText,
                    'message_type' => 'text',
                    'source'       => 'manual',
                    'priority'     => 10,
                    'created_by'   => (int) $user['id'],
                ]);
                $warningQueued = true;
            }
        }
    }

    $cmdId = Repo::commands()->enqueue((string) $device['device_code'], 'delete_session', [
        'requested_by' => 'superadmin',
    ]);

    Repo::devices()->update((int) $device['id'], [
        'status'              => 'disconnected',
        'gateway_status_note' => 'Dinonaktifkan oleh Superadmin',
    ]);

    Audit::log('device.superadmin_disconnect', 'devices', (string) $device['id'], [
        'device_code'    => $device['device_code'],
        'warning_queued' => $warningQueued,
        'command_id'     => $cmdId,
    ]);

    ApiResponse::ok([
        'device_id'      => (int) $device['id'],
        'device_code'    => (string) $device['device_code'],
        'command_id'     => $cmdId,
        'warning_queued' => $warningQueued,
        'status'         => 'disconnected',
    ]);
});

$R->post('/api/v1/devices/{id}/send-promo', function (array $p): void {
    $actor = Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $device = Repo::devices()->findById((int) ($p['id'] ?? 0));
    if (!$device) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $b = Validate::jsonBody();
    $template = trim((string) ($b['template'] ?? 'custom'));
    if (!in_array($template, ['promo', 'inactive', 'custom'], true)) {
        ApiResponse::validation(['fields' => ['template' => 'Template pesan tidak dikenal.']]);
    }
    $message = trim((string) ($b['message'] ?? ''));
    if ($message === '' || mb_strlen($message) > 2000) {
        ApiResponse::validation(['fields' => ['message' => 'Pesan promo wajib diisi (maks 2000 karakter).']]);
    }

    if ($template === 'inactive') {
        if (($device['status'] ?? '') !== 'connected') {
            ApiResponse::fail('Template peringatan 7 hari hanya dapat dipakai untuk device yang sedang terhubung.', 422);
        }
        $lastOutAt = Db::fetchValue(
            "SELECT MAX(created_at) FROM messages WHERE device_id = ? AND direction = 'out'",
            [(int) $device['id']]
        );
        if (!DeviceRepo::hasNoOutboundForDays(
            $lastOutAt !== null ? (string) $lastOutAt : null,
            (string) ($device['created_at'] ?? ''),
            7
        )) {
            ApiResponse::fail('Device ini belum memenuhi syarat: belum genap 7 hari tanpa pesan keluar.', 422);
        }
    }

    $targetPhone = Validate::normalizePhone((string) ($device['phone_number'] ?? ''));
    if (!$targetPhone && !empty($device['created_by'])) {
        $owner = Repo::users()->findById((int) $device['created_by']);
        $targetPhone = Validate::normalizePhone((string) ($owner['phone'] ?? ''));
    }
    if (!$targetPhone) {
        ApiResponse::fail('Nomor WhatsApp tujuan tidak ditemukan pada device maupun pemiliknya.', 422);
    }

    $senderCode = trim((string) Settings::get('PROMO_SENDER_DEVICE_CODE', 'device_1785571975808'));
    if ($senderCode === '') {
        ApiResponse::fail('Device pengirim promo belum dikonfigurasi.', 503);
    }
    $senderDev = Repo::devices()->findByCode($senderCode);
    if (!$senderDev || ($senderDev['status'] ?? '') !== 'connected' || (int) $senderDev['id'] === (int) $device['id']) {
        ApiResponse::fail('Device pengirim promo tidak tersedia/terhubung atau sama dengan device tujuan.', 503);
    }

    $queueId = Repo::queue()->enqueue([
        'device_code'  => $senderCode,
        'target_jid'   => $targetPhone . '@s.whatsapp.net',
        'target_phone' => $targetPhone,
        'text'         => $message,
        'source'       => 'manual',
        'priority'     => 10,
        'created_by'   => (int) $actor['id'],
    ]);

    Audit::log('device.promo_queued', 'devices', (string) $device['id'], [
        'device_code'  => $device['device_code'],
        'target_phone' => $targetPhone,
        'queue_id'     => $queueId,
        'template'     => $template,
    ]);

    ApiResponse::ok([
        'sent'         => false,
        'status'       => 'queued',
        'queue_id'     => $queueId,
        'target_phone' => $targetPhone,
        'message'      => 'Pesan promo masuk antrean untuk ' . $targetPhone . '. Status terkirim akan diperbarui setelah gateway memprosesnya.',
    ], null, 202);
});

$R->get('/api/v1/devices/{id}/pairing-code', function (array $p): void {
    $user = Auth::require();
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    devices_guard($device);

    $skey = 'PAIRING_CODE_' . $device['id'];
    $stored = (string) Settings::get($skey, '');
    $code = null;
    $phone = null;
    if ($stored !== '') {
        $parsed = json_decode($stored, true);
        if (is_array($parsed) && !empty($parsed['code']) && (time() - ($parsed['created_at'] ?? 0)) < 180) {
            $code = $parsed['code'];
            $phone = $parsed['phone'] ?? null;
        }
    }

    $cmdError = null;
    if ($code === null) {
        try {
            $lastCmd = Db::fetchOne(
                "SELECT status, error_message, result, updated_at FROM command_queue
                 WHERE device_code = ? AND command IN ('refresh_qr', 'request_pairing_code')
                 ORDER BY id DESC LIMIT 1",
                [$device['device_code']]
            );
            if ($lastCmd) {
                if (($lastCmd['status'] ?? '') === 'failed' && !empty($lastCmd['error_message'])) {
                    $cmdError = (string) $lastCmd['error_message'];
                } elseif (!empty($lastCmd['result'])) {
                    $resData = is_string($lastCmd['result']) ? json_decode($lastCmd['result'], true) : $lastCmd['result'];
                    $fresh = empty($lastCmd['updated_at']) || strtotime((string) $lastCmd['updated_at']) > (time() - 180);
                    if ($fresh && is_array($resData) && !empty($resData['code'])) {
                        $code = (string) $resData['code'];
                        $phone = $resData['phone'] ?? $phone;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }

    ApiResponse::ok([
        'device_id' => (int) $device['id'],
        'name'      => $device['name'] ?? null,
        'code'      => $code,
        'phone'     => $phone,
        'status'    => $device['status'],
        'note'      => $device['gateway_status_note'] ?? null,
        'error'     => $cmdError,
    ]);
});

/**
 * Batasi satu device ke pemiliknya. Akses yang tidak boleh dijawab 404, sama
 * dengan device yang tidak ada, supaya keberadaan device orang lain tidak bocor.
 * device null dibiarkan: route sudah menjawab 404 sendiri.
 */
function devices_guard(?array $device): void
{
    if ($device === null) {
        return;
    }
    $user = Auth::require();
    if (!Auth::canAccessDevice($user, $device)) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
}

/**
 * Versi baca dari devices_guard: operator boleh membaca device pemiliknya (misalnya
 * balasan bot) lewat aturan lihat, tapi tetap tidak boleh mengubahnya.
 */
function devices_guard_baca(?array $device): void
{
    if ($device === null) {
        return;
    }
    $user = Auth::require();
    $pemilik = $device['created_by'] ?? null;
    if (!Auth::bolehLihatPemilik($user, $pemilik === null ? null : (int) $pemilik)) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
}

/** Aturan AI hanya bisa diubah pemilik device-nya: rule milik device tenant lain dijawab 404. */
function ai_rule_guard(?array $rule): void
{
    if ($rule === null) {
        return;
    }
    $device = Repo::devices()->findById((int) $rule['device_id']);
    $user   = Auth::require();
    if ($device === null || !Auth::canAccessDevice($user, $device)) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }
}
