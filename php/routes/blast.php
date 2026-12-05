<?php
declare(strict_types=1);

// Rute WA Blast & Live Feedback.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

BlastMigration::ensureTables();

/** Autentikasi integrasi eksternal dengan api_token akun, bukan token bridge Node. */
function blast_require_superadmin_api_token(): array
{
    $token = Auth::extractBearerToken();
    if ($token === null) {
        ApiResponse::unauthorized('Kirim API token akun pada Authorization: Bearer <token>.');
    }
    $user = Db::fetchOne(
        'SELECT id, username, full_name, phone, role, owner_id, subscription_tier,
                subscription_until, status
         FROM users WHERE api_token = ? AND status = ? LIMIT 1',
        [$token, 'active']
    );
    if ($user === null) {
        ApiResponse::unauthorized('API token akun tidak valid.');
    }
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Endpoint ini hanya untuk Super Admin.');
    }
    return $user;
}

// JSON import endpoint for approved integrations. Uses the Superadmin API token.
$R->post('/api/v1/blast/import-json', function (array $p): void {
    blast_require_superadmin_api_token();
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['recipients', 'contacts', 'save_contacts']);
    if ($errors) ApiResponse::validation(['fields' => $errors]);
    $rows = $body['recipients'] ?? $body['contacts'] ?? null;
    if (!is_array($rows) || count($rows) > 5000) {
        ApiResponse::validation(['fields' => ['recipients' => 'Kirim array recipients/contacts maksimal 5000 kontak.']]);
    }
    $items = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $rawPhone = trim((string) ($row['phone'] ?? $row['phone_number'] ?? $row['nomor'] ?? ''));
        $phone = Validate::normalizePhone($rawPhone) ?? '';
        if ($phone === '') continue;
        $items[] = ['phone' => $phone, 'name' => trim((string) ($row['name'] ?? $row['nama'] ?? $row['display_name'] ?? ''))];
    }
    if (Validate::bool($body, 'save_contacts', true) && $items !== []) {
        Repo::contacts()->saveFromBlast($items);
    }
    ApiResponse::ok([
        'recipients' => $items,
        'count' => count($items),
        'saved_to_contacts' => Validate::bool($body, 'save_contacts', true),
    ]);
});

// Import JSON langsung ke kontak milik Superadmin (untuk WA Contact Saver).
$R->post('/api/v1/blast/import-json/preview', function (array $p): void {
    blast_require_superadmin_api_token();
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['recipients', 'contacts']);
    if ($errors) ApiResponse::validation(['fields' => $errors]);
    $rows = $body['recipients'] ?? $body['contacts'] ?? null;
    if (!is_array($rows) || count($rows) > 5000) {
        ApiResponse::validation(['fields' => ['recipients' => 'Kirim array recipients/contacts maksimal 5000 kontak.']]);
    }
    $items = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $phone = Validate::normalizePhone((string) ($row['phone'] ?? $row['phone_number'] ?? $row['nomor'] ?? ''));
        if ($phone !== null) {
            $items[] = ['phone' => $phone, 'name' => trim((string) ($row['name'] ?? $row['nama'] ?? $row['display_name'] ?? ''))];
        }
    }
    ApiResponse::ok(['recipients' => $items, 'count' => count($items), 'preview' => true]);
});

$R->post('/api/v1/blast/import-json/contacts', function (array $p): void {
    blast_require_superadmin_api_token();
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['recipients', 'contacts']);
    if ($errors) ApiResponse::validation(['fields' => $errors]);
    $rows = $body['recipients'] ?? $body['contacts'] ?? null;
    if (!is_array($rows) || $rows === [] || count($rows) > 5000) {
        ApiResponse::validation(['fields' => ['recipients' => 'Kirim 1 sampai 5000 kontak dalam recipients/contacts.']]);
    }
    $items = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $phone = Validate::normalizePhone((string) ($row['phone'] ?? $row['phone_number'] ?? $row['nomor'] ?? ''));
        if ($phone !== null) {
            $items[] = ['phone' => $phone, 'name' => trim((string) ($row['name'] ?? $row['nama'] ?? $row['display_name'] ?? ''))];
        }
    }
    if ($items === []) {
        ApiResponse::validation(['fields' => ['recipients' => 'Tidak ada nomor valid untuk diimpor.']]);
    }
    Repo::contacts()->saveFromBlast($items);
    ApiResponse::ok(['imported' => count($items), 'contacts' => $items], null, 201);
});

// ---------------------------------------------------------------------------
// GET /api/v1/blast/campaigns - Daftar kampanye blast
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/campaigns', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    $limit  = Validate::limit($q, 20, 100);
    $offset = max(0, Validate::int($q, 'offset', 0));

    try {
        $filter = BlastRepo::cleanCampaignFilters($q);
    } catch (InvalidArgumentException $e) {
        [$field, $msg] = explode(': ', $e->getMessage(), 2) + [null, null];
        ApiResponse::validation(['fields' => [$field => $msg]]);
    }

    $res = BlastRepo::listCampaigns($limit, $offset, $filter, Auth::require());
    ApiResponse::ok($res);
});

// ---------------------------------------------------------------------------
// POST /api/v1/blast/campaigns - Buat kampanye blast baru
// ---------------------------------------------------------------------------
$R->post('/api/v1/blast/campaigns', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $name            = Validate::str($body, 'name', 'Broadcast ' . date('d M Y H:i'));
    $deviceCode      = Validate::str($body, 'device_code', '');
    $message         = Validate::str($body, 'message', '');
    require_once __DIR__ . '/../lib/content_guard.php';
    ContentGuard::enforceOrBlock($user, $name . ' ' . $message, 'blast-campaign');
    $totalQuota = RateLimit::checkTotalQuota($user);
    if (!$totalQuota['allowed']) {
        ApiResponse::forbidden($totalQuota['reason']);
    }
    // Batas atas = SMALLINT UNSIGNED di scheduled_messages.delay_*_sec.
    $delayMinSec     = min(65535, max(5, Validate::int($body, 'delay_min_sec', 60)));
    $delayMaxSec     = min(65535, max($delayMinSec, Validate::int($body, 'delay_max_sec', 120)));
    $startAt         = Validate::str($body, 'start_at', '');
    $recurrenceType  = Validate::str($body, 'recurrence_type', 'once');
    $recurrenceDays  = Validate::str($body, 'recurrence_days', '');
    $recipients      = is_array($body['recipients'] ?? null) ? $body['recipients'] : [];

    if (!in_array($recurrenceType, ['once', 'daily', 'weekly', 'monthly'], true)) {
        $recurrenceType = 'once';
    }

    if ($deviceCode === '') {
        ApiResponse::validation(['fields' => ['device_code' => 'Device pengirim wajib dipilih.']]);
    }
    $senderDevice = Repo::devices()->findByCode($deviceCode);
    if ($senderDevice === null || !Auth::bolehLihatPemilik($user, $senderDevice['created_by'] ?? null)) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    if ($message === '') {
        ApiResponse::validation(['fields' => ['message' => 'Pesan broadcast wajib diisi.']]);
    }
    if ($startAt !== '' && strtotime($startAt) === false) {
        ApiResponse::validation(['fields' => ['start_at' => 'Format tanggal mulai tidak valid.']]);
    }

    $filtered = BlastRepo::filterRecipients($recipients, (int) Auth::require()['id']);
    if (empty($filtered['items'])) {
        ApiResponse::validation(['fields' => ['recipients' =>
            'Tidak ada nomor tujuan yang sah (kosong, tidak valid, atau semuanya di blacklist).']]);
    }

    // Pembatasan Paket Free: Kuota pengiriman harian broadcast/schedule maksimal 10 pesan/hari.
    // Jika melebihi sisa kuota, pesan dalam kuota tetap dikirim, sisanya ditandai tertunda (pending_upgrade).
    $isPro = Auth::hasProAccess($user);
    $queuedCount = count($filtered['items']);
    $pendingUpgradeCount = 0;
    $remainingQuota = $queuedCount;

    if (!$isPro) {
        $todaySent = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM message_queue WHERE created_by = ? AND source IN ('broadcast', 'schedule') AND DATE(created_at) = CURDATE()",
            [(int) $user['id']]
        );
        $remainingQuota = max(0, 10 - $todaySent);
        if ($queuedCount > $remainingQuota) {
            $pendingUpgradeCount = $queuedCount - $remainingQuota;
            $queuedCount = $remainingQuota;
        }
    }

    $campaign = CampaignDispatch::createCampaign([
        'name'            => $name,
        'device_code'     => $deviceCode,
        'message'         => $message,
        'delay_min_sec'   => $delayMinSec,
        'delay_max_sec'   => $delayMaxSec,
        'start_at'        => $startAt,
        'recurrence_type' => $recurrenceType,
        'recurrence_days' => $recurrenceDays,
        'created_by'      => (int) $user['id'],
    ], $recipients);

    if ($pendingUpgradeCount > 0) {
        $batchLike = 'blast\\_' . (int) $campaign['id'] . '\\_%';
        Db::execute(
            "UPDATE scheduled_messages
             SET status = 'cancelled', error = 'Tertunda: kuota Free habis. Upgrade ke PRO untuk mengirim.'
             WHERE batch_code LIKE ? AND import_row > ?",
            [$batchLike, $remainingQuota]
        );
    }

    $campaign['queued_count'] = $queuedCount;
    $campaign['pending_upgrade_count'] = $pendingUpgradeCount;
    if ($pendingUpgradeCount > 0) {
        $campaign['message'] = 'Sebagian pesan tertunda (pending) karena batas paket Free. Jika ingin pesannya terkirim silahkan upgrade ke PRO.';
    }

    Audit::log('blast.campaign_created', 'broadcast_campaigns', (string) $campaign['id'], [
        'name'                  => $name,
        'device_code'           => $deviceCode,
        'total_contacts'        => $campaign['total_contacts'],
        'queued_count'          => $queuedCount,
        'pending_upgrade_count' => $pendingUpgradeCount,
        'skipped'               => $campaign['skipped'],
    ]);

    ApiResponse::ok($campaign, null, 201);
});

// ---------------------------------------------------------------------------
// POST /api/v1/extension/heartbeat - Segarkan status Online device Ekstensi Chrome & ambil kuota
// ---------------------------------------------------------------------------
$R->post('/api/v1/extension/heartbeat', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();
    $phone = Validate::str($body, 'phone', '');
    $devId = Repo::devices()->touchExtensionDevice((int) $user['id'], $phone !== '' ? $phone : ($user['phone'] ?? null));
    $quota = RateLimit::getQuotaStats($user);

    ApiResponse::ok([
        'device_id' => $devId,
        'status'    => 'connected',
        'quota'     => $quota,
    ]);
});

// ---------------------------------------------------------------------------
// POST /api/v1/extension/precheck-send - Validasi kuota dinamis & filter judol sebelum Ekstensi mengirim pesan
// ---------------------------------------------------------------------------
$R->post('/api/v1/extension/precheck-send', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $count = max(1, Validate::int($body, 'count', 1));
    $text  = Validate::str($body, 'text', '');
    $phone = Validate::str($body, 'phone', '');

    Repo::devices()->touchExtensionDevice((int) $user['id'], $phone !== '' ? $phone : ($user['phone'] ?? null));

    if ($text !== '' && class_exists('ContentGuard')) {
        ContentGuard::assertSafe($text, $user, 'chrome_extension');
    }

    $check = RateLimit::checkTotalQuota($user, null, $count);
    if (!$check['allowed']) {
        ApiResponse::fail($check['reason'], 403, [
            'upgrade_required' => true,
            'quota'            => $check['stats'] ?? RateLimit::getQuotaStats($user),
            'checkout_url'     => 'https://wablast.mikro.co.id/app/checkout.php',
        ]);
    }

    ApiResponse::ok([
        'allowed' => true,
        'quota'   => $check['stats'] ?? RateLimit::getQuotaStats($user),
    ]);
});

// ---------------------------------------------------------------------------
// POST /api/v1/blast/extension-report - Catat hasil blast dari Ekstensi Chrome
// ---------------------------------------------------------------------------
$R->post('/api/v1/blast/extension-report', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    if (!Auth::hasProAccess($user)) {
        $beforeQuota = RateLimit::getQuotaStats($user);
        if ((int) ($beforeQuota['remaining'] ?? 1) <= 0) {
            ApiToken::rotate((int) $user['id']);
            $lim = (int) ($beforeQuota['limit'] ?? 10);
            ApiResponse::fail(
                'Kuota paket Free (' . $lim . ' pesan) sudah habis - token lisensi tidak valid lagi. Silakan Upgrade ke Paket Pro.',
                403,
                [
                    'upgrade_required' => true,
                    'quota'            => $beforeQuota,
                    'checkout_url'     => 'https://wablast.mikro.co.id/app/checkout.php',
                ]
            );
        }
    }

    $name          = Validate::str($body, 'name', 'Blast Ekstensi ' . date('d M Y H:i'));
    $message       = Validate::str($body, 'message', '');
    $totalContacts = max(1, Validate::int($body, 'total_contacts', 0));
    $sentCount     = max(0, Validate::int($body, 'sent_count', 0));
    $failedCount   = max(0, Validate::int($body, 'failed_count', 0));
    $recipients    = is_array($body['recipients'] ?? null) ? $body['recipients'] : [];
    $senderPhone   = Validate::str($body, 'sender_phone', '');
    $now           = date('Y-m-d H:i:s');

    if ($message !== '' && class_exists('ContentGuard')) {
        ContentGuard::assertSafe($message, $user, 'chrome_extension');
    }

    // 0. Pastikan device virtual Ekstensi Chrome terdaftar & aktif (last_seen_at = NOW())
    $extDevId = Repo::devices()->touchExtensionDevice(
        (int) $user['id'],
        $senderPhone !== '' ? $senderPhone : ($user['phone'] ?? null)
    );

    // 1 & 2. Simpan kampanye, penerima, log messages (untuk kuota & grafik), dan auto-upsert kontak
    $campaignId = Db::transaction(static function () use ($name, $message, $totalContacts, $sentCount, $failedCount, $recipients, $now, $user, $extDevId): int {
        $cid = (int) Db::insert('broadcast_campaigns', [
            'name'            => $name,
            'device_code'     => 'CHROME_EXT',
            'message'         => $message,
            'status'          => 'completed',
            'total_contacts'  => $totalContacts,
            'sent_count'      => $sentCount,
            'failed_count'    => $failedCount,
            'created_by'      => (int) $user['id'],
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        $loggedMessages = 0;
        foreach ($recipients as $r) {
            if (!is_array($r)) continue;
            $rawPhone = (string) ($r['phone_number'] ?? ($r['phone'] ?? ''));
            $phone    = (string) Validate::normalizePhone($rawPhone);
            if ($phone === '') continue;

            $rName   = mb_substr(trim((string) ($r['recipient_name'] ?? ($r['name'] ?? ''))), 0, 128);
            $status  = in_array($r['status'] ?? '', ['sent', 'failed'], true) ? $r['status'] : 'sent';
            $sentAt  = !empty($r['sent_at']) ? date('Y-m-d H:i:s', strtotime((string) $r['sent_at']) ?: time()) : $now;

            Db::insert('broadcast_recipients', [
                'campaign_id' => $cid,
                'phone'       => $phone,
                'name'        => $rName !== '' ? $rName : null,
                'status'      => $status,
                'sent_at'     => $sentAt,
                'created_at'  => $now,
            ]);

            $jid = $phone . '@s.whatsapp.net';
            if ($status === 'sent' && $extDevId > 0) {
                Db::insert('messages', [
                    'device_id'    => $extDevId,
                    'direction'    => 'out',
                    'sender_jid'   => 'chrome_ext@s.whatsapp.net',
                    'chat_jid'     => $jid,
                    'sender_phone' => $phone,
                    'sender_name'  => $rName !== '' ? $rName : null,
                    'text'         => $message !== '' ? $message : '[Blast Chrome Extension]',
                    'message_type' => 'text',
                    'source'       => 'broadcast',
                    'status'       => 'sent',
                    'created_at'   => $sentAt,
                ]);
                $loggedMessages++;
            }

            Repo::contacts()->importUpsert($phone, $jid, $rName, '', $now, (int) $user['id']);
        }

        // Fallback jika recipients array kosong tapi sentCount > 0 (agar kuota tetap tercatat jujur)
        if ($loggedMessages === 0 && $sentCount > 0 && $extDevId > 0) {
            $cap = min($sentCount, 500);
            for ($k = 0; $k < $cap; $k++) {
                Db::insert('messages', [
                    'device_id'    => $extDevId,
                    'direction'    => 'out',
                    'sender_jid'   => 'chrome_ext@s.whatsapp.net',
                    'chat_jid'     => 'ext_recipient@s.whatsapp.net',
                    'text'         => $message !== '' ? $message : '[Blast Chrome Extension]',
                    'message_type' => 'text',
                    'source'       => 'broadcast',
                    'status'       => 'sent',
                    'created_at'   => $now,
                ]);
            }
        }

        return $cid;
    });

    Audit::log('blast.extension_synced', 'broadcast_campaigns', (string) $campaignId, [
        'name'           => $name,
        'total_contacts' => $totalContacts,
        'sent_count'     => $sentCount,
        'failed_count'   => $failedCount,
    ]);

    $afterQuota = RateLimit::getQuotaStats($user);
    $quotaLocked = false;
    if (!Auth::hasProAccess($user) && (int) ($afterQuota['remaining'] ?? 1) <= 0) {
        ApiToken::rotate((int) $user['id']);
        $quotaLocked = true;
    }

    ApiResponse::ok([
        'campaign_id'    => $campaignId,
        'name'           => $name,
        'total_contacts' => $totalContacts,
        'sent_count'     => $sentCount,
        'failed_count'   => $failedCount,
        'quota'          => $afterQuota,
        'quota_locked'   => $quotaLocked,
    ], null, 201);
});

// ---------------------------------------------------------------------------
// GET /api/v1/blast/stats - Terkirim / gagal / total pesan blast
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
// POST /api/v1/blast/campaigns/{id}/cancel - Hentikan blast yang belum selesai
// ---------------------------------------------------------------------------
$R->post('/api/v1/blast/campaigns/{id}/cancel', function (array $p): void {
    $user = Auth::require();
    $id   = (int) $p['id'];

    $campaign = Db::fetchOne('SELECT id, name, created_by FROM broadcast_campaigns WHERE id = ? LIMIT 1', [$id]);
    if ($campaign === null || !Auth::bolehUbahBaris($user, $campaign)) {
        ApiResponse::notFound('Blast tidak ditemukan.');
    }

    $res = CampaignDispatch::cancelCampaign($id);
    Audit::log('blast.campaign_cancelled', 'broadcast_campaigns', (string) $id, [
        'name'      => $campaign['name'],
        'cancelled' => $res['cancelled'],
        'by'        => $user['username'] ?? null,
    ]);

    ApiResponse::ok([
        'cancelled' => $res['cancelled'],
        'message'   => $res['cancelled'] > 0
            ? $res['cancelled'] . ' pesan yang belum terkirim dibatalkan.'
            : 'Tidak ada pesan yang bisa dibatalkan - semuanya sudah terkirim atau sudah dihentikan.',
    ]);
});

// ---------------------------------------------------------------------------
// GET /api/v1/blast/ext-campaigns & DELETE /api/v1/blast/campaigns/{id}
// Sinkronisasi dua arah kampanye antara Ekstensi Chrome, Web, dan Mobile.
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/ext-campaigns', function (array $p): void {
    $user = Auth::require();
    $res = BlastRepo::listCampaigns(50, 0, [], $user);
    $items = $res['items'] ?? [];
    if (!empty($items)) {
        $cids = array_values(array_filter(array_map(static fn($r) => (int) ($r['id'] ?? 0), $items)));
        $recMap = [];
        if (!empty($cids)) {
            $ph = implode(',', array_fill(0, count($cids), '?'));
            $recs = Db::fetchAll(
                "SELECT campaign_id, phone, name, status FROM broadcast_recipients WHERE campaign_id IN ({$ph}) ORDER BY id ASC",
                $cids
            );
            foreach ($recs as $rc) {
                $cid = (int) $rc['campaign_id'];
                $recMap[$cid][] = [
                    'phone'  => (string) $rc['phone'],
                    'name'   => (string) ($rc['name'] ?? ''),
                    'status' => (string) ($rc['status'] ?? 'sent'),
                ];
            }
        }
        foreach ($items as &$it) {
            $cid = (int) ($it['id'] ?? 0);
            $it['recipients'] = $recMap[$cid] ?? [];
        }
        unset($it);
    }
    ApiResponse::ok(['items' => $items, 'total' => $res['total'] ?? count($items)]);
});

$R->delete('/api/v1/blast/campaigns/{id}', function (array $p): void {
    $user = Auth::require();
    $id   = (int) $p['id'];

    $campaign = Db::fetchOne('SELECT id, name, created_by FROM broadcast_campaigns WHERE id = ? LIMIT 1', [$id]);
    if ($campaign === null || !Auth::bolehHapusBaris($user, $campaign)) {
        ApiResponse::notFound('Kampanye tidak ditemukan.');
    }

    try {
        CampaignDispatch::cancelCampaign($id);
    } catch (Throwable $e) {}
    Db::query('DELETE FROM broadcast_recipients WHERE campaign_id = ?', [$id]);
    Db::query('DELETE FROM broadcast_campaigns WHERE id = ?', [$id]);
    Audit::log('blast.campaign_deleted', 'broadcast_campaigns', (string) $id, ['name' => $campaign['name']]);
    ApiResponse::ok(['deleted' => true]);
});

/**
 * Nomor WA pemilik untuk teruskan balasan: daftar di OWNER_PHONES (dipisah
 * koma), yang dipilih di OWNER_PHONE. Dipakai dari halaman Blast & Schedule
 * oleh operator, jadi tidak lewat pengaturan (yang hanya admin).
 */
function blast_owner_keys(int $userId): array
{
    return ['OWNER_PHONES_U' . $userId, 'OWNER_PHONE_U' . $userId];
}

function blast_owner_payload(int $userId = 0): array
{
    [$kList, $kSel] = $userId > 0 ? blast_owner_keys($userId) : ['OWNER_PHONES', 'OWNER_PHONE'];
    $list = [];
    foreach (explode(',', (string) Settings::get($kList, '')) as $raw) {
        $n = Validate::normalizePhone($raw);
        if ($n !== null && $n !== '' && !in_array($n, $list, true)) {
            $list[] = $n;
        }
    }
    $selected = Validate::normalizePhone((string) Settings::get($kSel, ''));
    if ($selected !== null && $selected !== '' && !in_array($selected, $list, true)) {
        $list[] = $selected;
    }
    return ['items' => $list, 'selected' => $selected ?? ''];
}

$R->get('/api/v1/blast/owners', function (array $p): void {
    $u = Auth::require();
    ApiResponse::ok(blast_owner_payload((int) $u['id']));
});

$R->post('/api/v1/blast/owners', function (array $p): void {
    $u = Auth::require();
    $uid = (int) $u['id'];
    [$kList, $kSel] = blast_owner_keys($uid);
    $body = Validate::body();
    $n = Validate::normalizePhone(Validate::str($body, 'phone', ''));
    if ($n === null || $n === '') {
        ApiResponse::validation(['fields' => ['phone' => 'Nomor tidak valid (minimal 9 angka).']]);
    }

    $payload = blast_owner_payload($uid);
    if (!in_array($n, $payload['items'], true)) {
        $payload['items'][] = $n;
    }
    Settings::set($kList, implode(',', $payload['items']));
    Settings::set($kSel, $n);
    Settings::set('FORWARD_FEEDBACK_ENABLED', '1');
    Audit::log('blast.owner_added', 'settings', null, ['phone' => $n]);

    ApiResponse::ok(blast_owner_payload());
});

$R->put('/api/v1/blast/owners/selected', function (array $p): void {
    Auth::require();
    $body = Validate::body();
    $n = Validate::normalizePhone(Validate::str($body, 'phone', ''));
    $payload = blast_owner_payload();
    if ($n === null || !in_array($n, $payload['items'], true)) {
        ApiResponse::validation(['fields' => ['phone' => 'Pilih nomor yang sudah ada di daftar.']]);
    }

    Settings::set('OWNER_PHONE', $n);
    Settings::set('FORWARD_FEEDBACK_ENABLED', '1');
    Audit::log('blast.owner_selected', 'settings', null, ['phone' => $n]);

    ApiResponse::ok(blast_owner_payload());
});

$R->get('/api/v1/blast/stats', function (array $p): void {
    Auth::require();
    ApiResponse::ok(BlastRepo::stats(Auth::require()));
});

// ---------------------------------------------------------------------------
// POST /api/v1/blast/{id}/release-pending - Kirim ulang pesan yang tertunda setelah upgrade PRO
// ---------------------------------------------------------------------------
$releasePendingHandler = function (array $p): void {
    $user = Auth::require();
    $cid = (int) $p['id'];
    $campaign = Db::fetchOne('SELECT id, created_by FROM broadcast_campaigns WHERE id = ?', [$cid]);
    if ($campaign === null || !Auth::bolehLihatPemilik($user, $campaign['created_by'] ?? null)) {
        ApiResponse::notFound('Kampanye tidak ditemukan.');
    }

    if (!Auth::hasProAccess($user)) {
        ApiResponse::fail('Akun Anda masih dalam paket Free. Upgrade ke PRO untuk mengirim pesan yang tertunda.', 403);
    }

    $body = Validate::body();
    $scheduledAt = Validate::str($body, 'scheduled_at', '');
    if ($scheduledAt !== '' && strtotime($scheduledAt) === false) {
        ApiResponse::validation(['fields' => ['scheduled_at' => 'Format tanggal jadwal tidak valid.']]);
    }

    $batchLike = 'blast\\_' . $cid . '\\_%';
    $pendingNote = 'Tertunda: kuota Free habis. Upgrade ke PRO untuk mengirim.';

    if ($scheduledAt !== '') {
        $schedStr = date('Y-m-d H:i:s', strtotime($scheduledAt));
        $releasedCount = Db::execute(
            "UPDATE scheduled_messages
             SET status = 'pending', error = NULL, scheduled_at = ?
             WHERE batch_code LIKE ? AND status = 'cancelled' AND error = ?",
            [$schedStr, $batchLike, $pendingNote]
        );
    } else {
        $releasedCount = Db::execute(
            "UPDATE scheduled_messages
             SET status = 'pending', error = NULL
             WHERE batch_code LIKE ? AND status = 'cancelled' AND error = ?",
            [$batchLike, $pendingNote]
        );
    }

    Audit::log('blast.pending_released', 'broadcast_campaigns', (string) $cid, [
        'released_count' => $releasedCount,
    ]);

    ApiResponse::ok([
        'campaign_id'    => $cid,
        'released_count' => $releasedCount,
    ]);
};

$R->post('/api/v1/blast/{id}/release-pending', $releasePendingHandler);
$R->post('/api/v1/blast/campaigns/{id}/release-pending', $releasePendingHandler);

// ---------------------------------------------------------------------------
// GET /api/v1/blast/campaigns/{id}/recipients - Daftar kontak dalam kampanye
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/campaigns/{id}/recipients', function (array $p): void {
    $user = Auth::require();
    $cid = (int) $p['id'];
    $q = Validate::query();
    $status = Validate::str($q, 'status', '');
    $limit  = Validate::limit($q, 50, 200);
    $offset = max(0, Validate::int($q, 'offset', 0));

    $res = BlastRepo::listRecipients($cid, $status, $limit, $offset, $user);

    if (!empty($res['items'])) {
        $campaignCreatedAt = Db::fetchValue('SELECT created_at FROM broadcast_campaigns WHERE id = ?', [$cid]);
        if ($campaignCreatedAt !== null) {
            $phones = [];
            $jids = [];
            foreach ($res['items'] as $item) {
                $ph = (string) ($item['phone'] ?? '');
                if ($ph !== '') {
                    $phones[] = $ph;
                    $jids[] = $ph . '@s.whatsapp.net';
                }
            }
            $replyMap = [];
            if (!empty($phones)) {
                $phPlaceholders = implode(',', array_fill(0, count($phones), '?'));
                $jidPlaceholders = implode(',', array_fill(0, count($jids), '?'));
                $msgs = Db::fetchAll(
                    "SELECT sender_phone, chat_jid, text, created_at
                     FROM messages
                     WHERE direction = 'in'
                       AND created_at >= ?
                       AND (sender_phone IN ({$phPlaceholders}) OR chat_jid IN ({$jidPlaceholders}))
                     ORDER BY created_at DESC",
                    array_merge([$campaignCreatedAt], $phones, $jids)
                );
                foreach ($msgs as $m) {
                    $sp = (string) ($m['sender_phone'] ?? '');
                    $cj = (string) ($m['chat_jid'] ?? '');
                    $cjPhone = str_contains($cj, '@') ? explode('@', $cj)[0] : $cj;
                    if ($sp !== '' && !isset($replyMap[$sp])) {
                        $replyMap[$sp] = $m;
                    }
                    if ($cjPhone !== '' && !isset($replyMap[$cjPhone])) {
                        $replyMap[$cjPhone] = $m;
                    }
                }
            }
            foreach ($res['items'] as &$item) {
                $ph = (string) ($item['phone'] ?? '');
                $m = $replyMap[$ph] ?? null;
                $item['replied'] = ($m !== null) || !empty($item['has_replied']);
                $item['reply_text'] = $m['text'] ?? ($item['reply_text'] ?? null);
                $item['reply_at'] = $m['created_at'] ?? ($item['first_reply_at'] ?? null);
            }
            unset($item);
        }
    }

    ApiResponse::ok($res);
});

// ---------------------------------------------------------------------------
// GET /api/v1/blast/feedbacks - Daftar SEMUA feedback / balasan kontak
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/feedbacks', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    $limit  = Validate::limit($q, 50, 200);
    $offset = max(0, Validate::int($q, 'offset', 0));

    $res = BlastRepo::listAllFeedbacks($limit, $offset, Auth::require());
    ApiResponse::ok($res);
});

// ---------------------------------------------------------------------------
// POST /api/v1/blast/feedbacks/{id}/forward - Meneruskan feedback ke nomor pemilik
// ---------------------------------------------------------------------------
$R->post('/api/v1/blast/feedbacks/{id}/forward', function (array $p): void {
    $user  = Auth::require();
    $recId = (int) $p['id'];
    $body  = Validate::body();

    $penerima = Db::fetchOne(
        'SELECT r.id, c.created_by FROM broadcast_recipients r JOIN broadcast_campaigns c ON c.id = r.campaign_id WHERE r.id = ?',
        [$recId]
    );
    if ($penerima === null || !Auth::bolehAksesBaris($user, $penerima)) {
        ApiResponse::notFound('Data penerima broadcast tidak ditemukan.');
    }

    $ownerPhone = Validate::normalizePhone(Validate::str($body, 'owner_phone', (string) Settings::get('OWNER_PHONE', '')));
    if ($ownerPhone === null || $ownerPhone === '') {
        ApiResponse::validation(['fields' => ['owner_phone' => 'Nomor WA Pemilik belum ditentukan.']]);
    }

    $queueId = BlastRepo::forwardFeedback($recId, $ownerPhone);

    ApiResponse::ok([
        'success'      => true,
        'queue_id'     => $queueId,
        'forwarded_to' => $ownerPhone,
    ]);
});
