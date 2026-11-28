<?php
// Rute send. Kirim pesan langsung dan bulk.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== KIRIM PESAN =======================================

$R->post('/api/v1/send-message', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $errors = Validate::rejectUnknown(
        $body,
        ['device_id', 'device_code', 'to', 'text', 'source'],
        ['to', 'text']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    // device_code atau device_id
    $device = null;
    if (!empty($body['device_code'])) {
        $device = Repo::devices()->findByCode((string) $body['device_code']);
    } elseif (!empty($body['device_id'])) {
        $device = Repo::devices()->findById($body['device_id']);
    }
    if ($device === null || !Auth::bolehLihatPemilik($user, $device['created_by'] ?? null)) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $jid = Validate::toJid((string) $body['to']);
    if ($jid === null) {
        ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
    }

    require_once __DIR__ . '/../lib/content_guard.php';
    ContentGuard::enforceOrBlock($user, (string) $body['text'], 'send-message');

    $text = trim((string) $body['text']);
    if ($text === '') {
        ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
    }
    if (mb_strlen($text) > 4096) {
        ApiResponse::validation(['fields' => ['text' => 'Pesan maksimal 4096 karakter.']]);
    }

    // Blacklist contact
    if (Repo::contacts()->isBlacklisted($jid, (int) Auth::require()['id'])) {
        ApiResponse::forbidden('Nomor ini ada di blacklist kontak.');
    }

    // Kuota total paket Free (bukan per hari)
    $totalQuota = RateLimit::checkTotalQuota($user);
    if (!$totalQuota['allowed']) {
        ApiResponse::forbidden($totalQuota['reason']);
    }

    // Kuota anti-ban
    $quota = RateLimit::checkSendQuota($device['device_code']);
    if (!$quota['allowed']) {
        Audit::log('send.quota_blocked', 'devices', (string) $device['id'], [
            'reason' => $quota['reason'],
        ]);
        ApiResponse::tooManyRequests($quota['reason'], $quota['retry_after']);
    }

    $rq = RateLimit::checkRecipientQuota($device['device_code'], $jid);
    if (!$rq['allowed']) {
        ApiResponse::tooManyRequests($rq['reason'], $rq['retry_after']);
    }

    $totalQuota = RateLimit::checkTotalQuota($user);
    if (!$totalQuota['allowed']) {
        ApiResponse::fail($totalQuota['reason'], 403, ['upgrade_required' => true]);
    }

    $source = Validate::str($body, 'source', 'manual');
    if (!in_array($source, ['manual', 'api', 'broadcast', 'schedule', 'bot'], true)) {
        $source = 'manual';
    }

    $queueId = Repo::queue()->enqueue([
        'device_code'  => $device['device_code'],
        'target_jid'   => $jid,
        'target_phone' => Validate::normalizePhone($jid),
        'text'         => $text,
        'source'       => $source,
        'created_by'   => (int) $user['id'],
    ]);

    Audit::log('send.queued', 'message_queue', (string) $queueId, [
        'device_code' => $device['device_code'],
        'target_jid'  => $jid,
        'source'      => $source,
    ]);

    ApiResponse::ok([
        'queue_id' => $queueId,
        'status'   => 'queued',
        'device'   => $device['device_code'],
        'to'       => $jid,
        'message'  => 'Pesan berhasil masuk antrean dan akan dikirim secara berkala.',
        'note'     => 'Antrean tersimpan aman dan akan tetap dikirim otomatis oleh sistem.',
    ], null, 202);
});

$R->get('/api/v1/queue', function (array $p): void {
    $q = Validate::query();
    Validate::requireDateRange($q);
    ApiResponse::ok(Repo::queue()->list($q, Auth::require()));
});

$R->get('/api/v1/queue/stats', function (array $p): void {
    $source = Validate::query()['source'] ?? '';
    if ($source === '') {
        ApiResponse::ok(Repo::queue()->stats(null, Auth::require()));
    }
    if (!in_array($source, ['manual', 'api', 'broadcast', 'schedule', 'bot'], true)) {
        ApiResponse::validation(['fields' => ['source' => 'Sumber tidak dikenal.']]);
    }
    ApiResponse::ok(Repo::queue()->stats((string) $source, Auth::require()));
});
