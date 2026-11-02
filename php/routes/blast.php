<?php
declare(strict_types=1);

// Rute WA Blast & Live Feedback.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

BlastMigration::ensureTables();

// ---------------------------------------------------------------------------
// GET /api/v1/blast/campaigns - Daftar kampanye blast
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/campaigns', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    $limit  = max(1, min(100, Validate::int($q, 'limit', 20)));
    $offset = max(0, Validate::int($q, 'offset', 0));

    try {
        $filter = BlastRepo::cleanCampaignFilters($q);
    } catch (InvalidArgumentException $e) {
        [$field, $msg] = explode(': ', $e->getMessage(), 2) + [null, null];
        ApiResponse::validation(['fields' => [$field => $msg]]);
    }

    $res = BlastRepo::listCampaigns($limit, $offset, $filter);
    ApiResponse::ok($res);
});

// ---------------------------------------------------------------------------
// POST /api/v1/blast/campaigns - Buat kampanye blast baru
// ---------------------------------------------------------------------------
$R->post('/api/v1/blast/campaigns', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $name         = Validate::str($body, 'name', 'Broadcast ' . date('d M Y H:i'));
    $deviceCode   = Validate::str($body, 'device_code', '');
    $message      = Validate::str($body, 'message', '');
    // Batas atas = SMALLINT UNSIGNED di scheduled_messages.delay_*_sec.
    $delayMinSec  = min(65535, max(5, Validate::int($body, 'delay_min_sec', 60)));
    $delayMaxSec  = min(65535, max($delayMinSec, Validate::int($body, 'delay_max_sec', 120)));
    $startAt      = Validate::str($body, 'start_at', '');
    $recipients   = is_array($body['recipients'] ?? null) ? $body['recipients'] : [];

    if ($deviceCode === '') {
        ApiResponse::validation(['fields' => ['device_code' => 'Device pengirim wajib dipilih.']]);
    }
    if ($message === '') {
        ApiResponse::validation(['fields' => ['message' => 'Pesan broadcast wajib diisi.']]);
    }
    if ($startAt !== '' && strtotime($startAt) === false) {
        ApiResponse::validation(['fields' => ['start_at' => 'Format tanggal mulai tidak valid.']]);
    }

    $filtered = BlastRepo::filterRecipients($recipients);
    if (empty($filtered['items'])) {
        ApiResponse::validation(['fields' => ['recipients' =>
            'Tidak ada nomor tujuan yang sah (kosong, tidak valid, atau semuanya di blacklist).']]);
    }

    $campaign = BlastRepo::createCampaign([
        'name'          => $name,
        'device_code'   => $deviceCode,
        'message'       => $message,
        'delay_min_sec' => $delayMinSec,
        'delay_max_sec' => $delayMaxSec,
        'start_at'      => $startAt,
        'created_by'    => (int) $user['id'],
    ], $filtered['items']);
    $campaign['skipped'] = $filtered['skipped'];

    // Nomor tujuan ikut tersimpan di Contact Management (sumber Blast & Schedule).
    // Setelah kampanye dibuat: kalau gagal, yang hilang hanya kontaknya.
    // Device yang dipilih di modal Blast & Schedule ikut tercatat di kontak.
    $sender = Repo::devices()->findByCode($deviceCode);
    Repo::contacts()->saveFromBlast($filtered['items'], $sender ? (int) $sender['id'] : null);

    Audit::log('blast.campaign_created', 'broadcast_campaigns', (string) $campaign['id'], [
        'name'           => $name,
        'device_code'    => $deviceCode,
        'total_contacts' => $campaign['total_contacts'],
        'skipped'        => $filtered['skipped'],
    ]);

    ApiResponse::ok($campaign, null, 201);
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

    $campaign = Db::fetchOne('SELECT id, name FROM broadcast_campaigns WHERE id = ? LIMIT 1', [$id]);
    if ($campaign === null) {
        ApiResponse::notFound('Blast tidak ditemukan.');
    }

    $res = BlastRepo::cancelCampaign($id);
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

/**
 * Nomor WA pemilik untuk teruskan balasan: daftar di OWNER_PHONES (dipisah
 * koma), yang dipilih di OWNER_PHONE. Dipakai dari halaman Blast & Schedule
 * oleh operator, jadi tidak lewat pengaturan (yang hanya admin).
 */
function blast_owner_payload(): array
{
    $list = [];
    foreach (explode(',', (string) Settings::get('OWNER_PHONES', '')) as $raw) {
        $n = Validate::normalizePhone($raw);
        if ($n !== null && $n !== '' && !in_array($n, $list, true)) {
            $list[] = $n;
        }
    }
    $selected = Validate::normalizePhone((string) Settings::get('OWNER_PHONE', ''));
    if ($selected !== null && $selected !== '' && !in_array($selected, $list, true)) {
        $list[] = $selected;
    }
    return ['items' => $list, 'selected' => $selected ?? ''];
}

$R->get('/api/v1/blast/owners', function (array $p): void {
    Auth::require();
    ApiResponse::ok(blast_owner_payload());
});

$R->post('/api/v1/blast/owners', function (array $p): void {
    Auth::require();
    $body = Validate::body();
    $n = Validate::normalizePhone(Validate::str($body, 'phone', ''));
    if ($n === null || $n === '') {
        ApiResponse::validation(['fields' => ['phone' => 'Nomor tidak valid (minimal 9 angka).']]);
    }

    $payload = blast_owner_payload();
    if (!in_array($n, $payload['items'], true)) {
        $payload['items'][] = $n;
    }
    Settings::set('OWNER_PHONES', implode(',', $payload['items']));
    Settings::set('OWNER_PHONE', $n);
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
    ApiResponse::ok(BlastRepo::stats());
});

// ---------------------------------------------------------------------------
// GET /api/v1/blast/campaigns/{id}/recipients - Daftar kontak dalam kampanye
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/campaigns/{id}/recipients', function (array $p): void {
    Auth::require();
    $cid = (int) $p['id'];
    $q = Validate::query();
    $status = Validate::str($q, 'status', '');
    $limit  = max(1, min(200, Validate::int($q, 'limit', 50)));
    $offset = max(0, Validate::int($q, 'offset', 0));

    $res = BlastRepo::listRecipients($cid, $status, $limit, $offset);
    ApiResponse::ok($res);
});

// ---------------------------------------------------------------------------
// GET /api/v1/blast/feedbacks - Daftar SEMUA feedback / balasan kontak
// ---------------------------------------------------------------------------
$R->get('/api/v1/blast/feedbacks', function (array $p): void {
    Auth::require();
    $q = Validate::query();
    $limit  = max(1, min(200, Validate::int($q, 'limit', 50)));
    $offset = max(0, Validate::int($q, 'offset', 0));

    $res = BlastRepo::listAllFeedbacks($limit, $offset);
    ApiResponse::ok($res);
});

// ---------------------------------------------------------------------------
// POST /api/v1/blast/feedbacks/{id}/forward - Meneruskan feedback ke nomor pemilik
// ---------------------------------------------------------------------------
$R->post('/api/v1/blast/feedbacks/{id}/forward', function (array $p): void {
    Auth::require();
    $recId = (int) $p['id'];
    $body  = Validate::body();

    if (Db::fetchValue('SELECT id FROM broadcast_recipients WHERE id = ?', [$recId]) === null) {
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
