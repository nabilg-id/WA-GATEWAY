<?php
// Rute inbox: Unified Superadmin Inbox.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

$R->get('/api/v1/inbox/devices', function (array $p): void {
    Auth::requireSuperAdmin();

    $rows = Db::fetchAll(
        "SELECT d.id, d.device_code, d.name, d.phone_number, d.status,
                u.username AS owner_username
         FROM devices d
         LEFT JOIN users u ON u.id = d.created_by
         WHERE d.deleted_at IS NULL
         ORDER BY (d.status = 'connected') DESC, d.id DESC"
    );

    ApiResponse::ok(['items' => $rows]);
});

$R->get('/api/v1/inbox/campaigns', function (array $p): void {
    Auth::requireSuperAdmin();
    $q = Validate::query();

    $where  = ['1=1'];
    $params = [];

    if (!empty($q['device_id'])) {
        $dev = Repo::devices()->findById((int) $q['device_id']);
        if ($dev === null) {
            ApiResponse::ok(['items' => []]);
        }
        $where[]  = 'device_code = ?';
        $params[] = $dev['device_code'];
    } elseif (!empty($q['device_code'])) {
        $where[]  = 'device_code = ?';
        $params[] = (string) $q['device_code'];
    }

    $rows = Db::fetchAll(
        'SELECT id, name, device_code, status, created_at
         FROM broadcast_campaigns
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY id DESC
         LIMIT 100',
        $params
    );

    ApiResponse::ok(['items' => $rows]);
});

$R->get('/api/v1/inbox/chats', function (array $p): void {
    Auth::requireSuperAdmin();
    $q = Validate::query();

    $deviceId = (int) ($q['device_id'] ?? 0);

    $where  = [
        "m.chat_jid NOT LIKE '%@g.us'",
        "m.chat_jid NOT LIKE '%@newsletter'",
        "m.chat_jid NOT LIKE '%@broadcast'",
    ];
    $params = [];
    if ($deviceId > 0) {
        $where[]  = 'm.device_id = ?';
        $params[] = $deviceId;
    }

    if (!empty($q['campaign_id'])) {
        $campaignId = (int) $q['campaign_id'];
        $where[]    = "EXISTS (
            SELECT 1 FROM broadcast_recipients r
            WHERE r.campaign_id = ?
              AND (m.chat_jid = CONCAT(r.phone, '@s.whatsapp.net') OR m.sender_phone = r.phone)
        )";
        $params[]   = $campaignId;
    }

    if (!empty($q['search'])) {
        $where[] = '(m.text LIKE ? OR m.chat_jid LIKE ? OR m.sender_name LIKE ? OR m.sender_phone LIKE ?)';
        $like    = '%' . (string) $q['search'] . '%';
        array_push($params, $like, $like, $like, $like);
    }

    $w = implode(' AND ', $where);

    $rows = Db::fetchAll(
        "SELECT lm.chat_jid, c.total, c.last_at,
                lm.text AS last_text, lm.direction AS last_direction,
                lm.sender_name, lm.sender_phone, lm.device_id,
                d.name AS device_name, d.device_code, u.username AS owner_username,
                COALESCE(ct.display_name, (
                    SELECT x.sender_name FROM messages x
                    WHERE x.chat_jid = lm.chat_jid AND x.device_id = lm.device_id
                      AND x.direction = 'in' AND x.sender_name IS NOT NULL AND x.sender_name <> ''
                    ORDER BY x.id DESC LIMIT 1
                )) AS chat_name
         FROM (
             SELECT m.chat_jid, COUNT(*) AS total,
                    MAX(m.created_at) AS last_at, MAX(m.id) AS last_id
             FROM messages m
             WHERE {$w}
             GROUP BY m.chat_jid
             ORDER BY last_at DESC
             LIMIT 100
         ) c
         JOIN messages lm ON lm.id = c.last_id
         LEFT JOIN devices d ON d.id = lm.device_id
         LEFT JOIN users u ON u.id = d.created_by
         LEFT JOIN contacts ct ON ct.jid = lm.chat_jid AND ct.owner_id = COALESCE(d.created_by, 0)
         ORDER BY c.last_at DESC",
        $params
    );

    foreach ($rows as $i => $r) {
        $rows[$i]['total'] = (int) $r['total'];
        $rows[$i]['pretty_phone'] = strpos((string) $r['chat_jid'], '@s.whatsapp.net') !== false
            ? Validate::prettyPhone((string) $r['chat_jid'])
            : null;
    }

    ApiResponse::ok(['items' => $rows]);
});

$R->get('/api/v1/inbox/messages', function (array $p): void {
    Auth::requireSuperAdmin();
    $q = Validate::query();

    $deviceId = (int) ($q['device_id'] ?? 0);
    $chatJid  = trim((string) ($q['chat_jid'] ?? ''));

    if ($deviceId <= 0 || $chatJid === '') {
        ApiResponse::validation(['fields' => ['device_id' => 'device_id dan chat_jid wajib diisi.']]);
    }

    $rows = Db::fetchAll(
        'SELECT * FROM (
             SELECT id, device_id, chat_jid, direction, sender_name, sender_phone,
                    text, message_type, status, created_at
             FROM messages
             WHERE device_id = ? AND chat_jid = ?
             ORDER BY id DESC
             LIMIT 100
         ) sub
         ORDER BY id ASC',
        [$deviceId, $chatJid]
    );

    ApiResponse::ok(['items' => $rows]);
});

$R->post('/api/v1/inbox/send', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    Auth::requireCsrf();

    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['device_id', 'chat_jid', 'text'], ['device_id', 'chat_jid', 'text']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = Repo::devices()->findById((int) $body['device_id']);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $jid = Validate::toJid((string) $body['chat_jid']);
    if ($jid === null) {
        ApiResponse::validation(['fields' => ['chat_jid' => 'chat_jid tidak valid.']]);
    }

    $text = trim((string) $body['text']);
    if ($text === '') {
        ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
    }
    if (mb_strlen($text) > 4096) {
        ApiResponse::validation(['fields' => ['text' => 'Pesan maksimal 4096 karakter.']]);
    }

    $totalQuota = RateLimit::checkTotalQuota($user);
    if (!$totalQuota['allowed']) {
        ApiResponse::fail((string) ($totalQuota['reason'] ?? 'Kuota paket Demo/Free habis.'), 403, ['upgrade_required' => true]);
    }

    $quota = RateLimit::checkSendQuota((string) $device['device_code']);
    if (!$quota['allowed']) {
        ApiResponse::tooManyRequests((string) ($quota['reason'] ?? 'Kuota paket Demo/Free habis.'), (int) ($quota['retry_after'] ?? 60));
    }

    $targetPhone = Validate::normalizePhone($jid) ?: preg_replace('/@.*/', '', $jid);
    $sentViaApi = false;
    if (function_exists('curl_init')) {
        $apiUrl = 'http://202.155.91.221:3000/send-message?tujuan=' . urlencode((string) $targetPhone)
            . '&pesan=' . urlencode($text)
            . '&device_id=' . urlencode((string) $device['device_code']);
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
            }
        }
    }

    $queueId = null;
    if (!$sentViaApi) {
        $queueId = Repo::queue()->enqueue([
            'device_code'  => $device['device_code'],
            'target_jid'   => $jid,
            'target_phone' => $targetPhone,
            'text'         => $text,
            'source'       => 'manual',
            'priority'     => 10,
            'created_by'   => (int) $user['id'],
        ]);
    }

    Audit::log('inbox.send', 'message_queue', (string) ($queueId ?? 0), [
        'device_code' => $device['device_code'],
        'target_jid'  => $jid,
        'direct_api'  => $sentViaApi,
    ]);

    ApiResponse::ok([
        'queue_id' => $queueId,
        'status'   => $sentViaApi ? 'sent' : 'queued',
        'device'   => $device['device_code'],
        'to'       => $jid,
    ], null, 201);
});
