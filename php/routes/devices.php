<?php
// Rute devices. Device: daftar, tambah, ubah, hapus, restart.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== DEVICES ============================================

$R->get('/api/v1/devices', function (array $p): void {
    $q = Validate::query();
    Validate::requireDateRange($q);
    ApiResponse::ok(Repo::devices()->list($q));
});

$R->post('/api/v1/devices', function (array $p): void {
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
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok($device);
});

$R->put('/api/v1/devices/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['name', 'phone_number', 'notes', 'device_code', 'created_by']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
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
            foreach (['command_queue', 'message_queue', 'scheduled_messages'] as $table) {
                Db::query(
                    "UPDATE {$table} SET device_code = ? WHERE device_code = ?",
                    [$patch['device_code'], $oldCode]
                );
            }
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

/**
 * Bentuk balasan saat device belum pernah punya konfigurasi AI.
 *
 * Endpoint ini TIDAK mengembalikan null: halaman WA Bot akan selalu
 * menampilkan form, dan form yang hilang saat datanya kosong jauh lebih
 * membingungkan daripada form dengan nilai default yang belum tersimpan.
 */
function aiBotShape(array $row): array
{
    return [
        'ai_enabled'     => (int) ($row['ai_enabled'] ?? 0) === 1,
        'ai_instruction' => (string) ($row['ai_instruction'] ?? ''),
        'ai_model'       => (string) ($row['ai_model'] ?? AiBotRepo::DEFAULT_MODEL),
        'hit_count'      => (int) ($row['hit_count'] ?? 0),
        'last_used_at'   => $row['last_used_at'] ?? null,
    ];
}

$R->get('/api/v1/devices/{id}/ai-bot', function (array $p): void {
    // Auth::require, bukan requireAdmin: operator biasa juga butuh
    // mengatur bot device miliknya sendiri.
    Auth::require();

    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $row = Repo::aiBots()->findByDevice((int) $device['id']);
    ApiResponse::ok(aiBotShape($row ?? []));
});

$R->put('/api/v1/devices/{id}/ai-bot', function (array $p): void {
    Auth::require();
    Auth::requireCsrf();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['ai_enabled', 'ai_instruction']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $instruction = trim((string) ($body['ai_instruction'] ?? ''));

    // Batas atasnya bukan karena kolom TEXT tidak muat, tapi karena rule
    // sebesar itu hanya menambah kuota tanpa menambah mutu.
    if (mb_strlen($instruction) > 4000) {
        ApiResponse::validation(['fields' => [
            'ai_instruction' => 'Rule maksimal 4000 karakter.',
        ]]);
    }

    $saved = Repo::aiBots()->upsert((int) $device['id'], [
        'ai_enabled'     => !empty($body['ai_enabled']),
        'ai_instruction' => $instruction,
    ]);

    Audit::log('ai_bot.updated', 'ai_bots', (string) $device['id'], [
        'ai_enabled' => !empty($body['ai_enabled']),
    ]);

    ApiResponse::ok(aiBotShape($saved));
});

// ===========================================================================
// Rule AI per device
//
// Banyak rule, satu instruksi: AiRuleRepo menggabungkan rule aktif ke
// ai_bots, jadi gateway tetap membaca dari sana tanpa perubahan.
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
    Auth::require();
    Auth::requireCsrf();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['instruction'], ['instruction']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById($p['id']);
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

$R->put('/api/v1/ai-rules/{id}/toggle', function (array $p): void {
    Auth::require();
    Auth::requireCsrf();
    $rule = Repo::aiRules()->findById($p['id']);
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
    Auth::require();
    Auth::requireCsrf();
    $rule = Repo::aiRules()->findById($p['id']);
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
