<?php
// Rute replies. Balas otomatis: rule keyword per device.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== AUTO REPLIES =======================================

// Daftar rule bot dari semua device, termasuk device yang sudah dihapus. Tiap
// rule menyebut asal device dan statusnya (online, offline, dihapus). Endpoint
// baru yang menambah route; tidak mengubah route replies yang sudah ada.
$R->get('/api/v1/bot/rules', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    $limit  = max(1, min(200, Validate::int($q, 'limit', 50)));
    $offset = max(0, Validate::int($q, 'offset', 0));
    // Cari di server: rule di halaman lain juga harus ikut tercari.
    $cari = mb_substr(trim(Validate::str($q, 'q', '')), 0, 100);
    $res = BotRuleList::page($limit, $offset, $cari);
    ApiResponse::ok(['items' => $res['items'], 'total' => $res['total'], 'limit' => $limit, 'offset' => $offset]);
});

// Hapus permanen satu balasan Bot dari riwayat. Hanya balasan bot/AI yang bisa
// dihapus (lihat MessageRepo::deleteBotReply). Method POST karena frontend
// hanya memakai GET/POST/PUT untuk aksi ini.
$R->post('/api/v1/bot/history/{id}/delete', function (array $p): void {
    Auth::require();
    $id = (int) $p['id'];
    $deleted = Repo::messages()->deleteBotReply($id);
    if ($deleted === 0) {
        ApiResponse::notFound('Balasan bot tidak ditemukan.');
    }
    Audit::log('bot.reply_deleted', 'messages', (string) $id, ['deleted' => $deleted]);
    ApiResponse::ok(['deleted' => $deleted]);
});

$R->get('/api/v1/devices/{id}/replies', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok(Repo::replies()->listForDevice((int) $device['id']));
});

$R->post('/api/v1/devices/{id}/replies', function (array $p): void {
    $user   = Auth::require();
    $device = Repo::devices()->findById($p['id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['keyword', 'reply_text', 'match_type', 'is_active', 'time_start', 'time_end', 'priority'],
        ['keyword', 'reply_text']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $matchType = Validate::str($body, 'match_type', 'exact');
    if (!in_array($matchType, ['exact', 'contains'], true)) {
        ApiResponse::validation(['fields' => ['match_type' => 'Harus exact atau contains.']]);
    }

    $timeStart = Validate::normalizeTime(Validate::str($body, 'time_start', '00:00'));
    $timeEnd   = Validate::normalizeTime(Validate::str($body, 'time_end', '23:59'));
    if ($timeStart === null || $timeEnd === null) {
        ApiResponse::validation(['fields' => ['Format waktu harus HH:MM.']]);
    }

    $reply = Repo::replies()->create([
        'device_id'  => (int) $device['id'],
        'keyword'    => mb_substr(trim((string) $body['keyword']), 0, 191),
        'reply_text' => (string) $body['reply_text'],
        'match_type' => $matchType,
        'is_active'  => Validate::bool($body, 'is_active', true) ? 1 : 0,
        'time_start' => $timeStart,
        'time_end'   => $timeEnd,
        'priority'   => Validate::int($body, 'priority', 100),
    ]);

    Audit::log('reply.created', 'auto_replies', (string) $reply['id'], [
        'device_code' => $device['device_code'],
        'keyword'     => $reply['keyword'],
    ]);

    ApiResponse::ok($reply, null, 201);
});

$R->put('/api/v1/replies/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['keyword', 'reply_text', 'match_type', 'is_active', 'time_start', 'time_end', 'priority']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $reply = Repo::replies()->findById($p['id']);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $patch = [];
    foreach (['keyword', 'reply_text'] as $f) {
        if (isset($body[$f])) {
            $v = trim((string) $body[$f]);
            if ($f === 'keyword' && $v === '') {
                ApiResponse::validation(['fields' => ['keyword' => 'Keyword tidak boleh kosong.']]);
            }
            $patch[$f] = $f === 'keyword' ? mb_substr($v, 0, 191) : (string) $body[$f];
        }
    }
    if (isset($body['match_type'])) {
        $mt = (string) $body['match_type'];
        if (!in_array($mt, ['exact', 'contains'], true)) {
            ApiResponse::validation(['fields' => ['match_type' => 'Harus exact atau contains.']]);
        }
        $patch['match_type'] = $mt;
    }
    if (array_key_exists('is_active', $body)) {
        $patch['is_active'] = Validate::bool($body, 'is_active') ? 1 : 0;
    }
    foreach (['time_start', 'time_end'] as $f) {
        if (isset($body[$f])) {
            $t = Validate::normalizeTime((string) $body[$f]);
            if ($t === null) {
                ApiResponse::validation(['fields' => [$f => 'Format waktu harus HH:MM.']]);
            }
            $patch[$f] = $t;
        }
    }
    if (isset($body['priority'])) {
        $patch['priority'] = Validate::int($body, 'priority', 100);
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::replies()->update((int) $reply['id'], $patch);
    Audit::log('reply.updated', 'auto_replies', (string) $reply['id'], $patch);

    ApiResponse::ok($updated);
});

$R->put('/api/v1/replies/{id}/toggle', function (array $p): void {
    $reply = Repo::replies()->findById($p['id']);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $newState = ((int) $reply['is_active']) === 1 ? 0 : 1;
    $updated  = Repo::replies()->update((int) $reply['id'], ['is_active' => $newState]);
    Audit::log('reply.toggled', 'auto_replies', (string) $reply['id'], ['is_active' => $newState]);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/replies/{id}', function (array $p): void {
    $reply = Repo::replies()->findById($p['id']);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    Repo::replies()->delete((int) $reply['id']);
    Audit::log('reply.deleted', 'auto_replies', (string) $reply['id'], ['keyword' => $reply['keyword']]);

    ApiResponse::ok(['message' => 'Rule dihapus.']);
});
