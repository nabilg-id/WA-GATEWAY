<?php
// Rute gateway. Bridge Node.js: event, antrean, perintah, balasan.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== GATEWAY BRIDGE (Node.js) ===========================

// Rotasi token bridge. Endpoint ini yang pasting-nya ke .env Node.js,
// jadi token yang tampil SELALU yang terbaru di tabel users.
// PENTING: path ini DI LUAR zona /api/v1/gateway/*, karena zona gateway
// diawai Bearer token Node.js - sedangkan rotasi ini aksi admin dari browser.
$R->post('/api/v1/settings/rotate-gateway-token', function (array $p): void {
    Auth::requireSuperAdmin();
    $user = Auth::require();
    $new  = ApiToken::attachTo((int) $user['id']);

    Audit::log('gateway.token_rotated', 'users', (string) $user['id'], []);

    ApiResponse::ok([
        'token'  => $new,
        'note'   => 'Salin ke .env Node.js sebagai GATEWAY_TOKEN. Token lama langsung tidak berlaku.',
    ]);
});

// Lihat token bridge yang sedang aktif. Admin saja (sama dengan rotasi), dan
// password diminta ulang: siapa pun yang memegang token bisa mengirim pesan
// lewat semua device, jadi sesi yang tertinggal tidak boleh cukup.
$R->post('/api/v1/settings/gateway-token/reveal', function (array $p): void {
    Auth::requireSuperAdmin();
    $user = Auth::require();
    Auth::requireCsrf();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['password'], ['password']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $userId = (int) $user['id'];
    $rl = RateLimit::hit(RateLimit::PROFILE_LOGIN, 'token-reveal:' . $userId);
    if (!$rl['allowed']) {
        ApiResponse::fail('Terlalu banyak percobaan. Coba lagi dalam ' . $rl['retry_after'] . ' detik.', 429);
    }
    if (!Auth::passwordMatches($userId, (string) $body['password'])) {
        Audit::log('gateway.token_reveal_failed', 'users', (string) $userId, []);
        ApiResponse::fail('Password salah.', 422);
    }

    $token = Settings::nodeApiToken();
    if ($token === '') {
        ApiResponse::fail('Token belum dibuat. Klik Rotasi Token untuk membuatnya.', 404);
    }

    // Nilai token TIDAK ikut ke audit.
    Audit::log('gateway.token_revealed', 'users', (string) $userId, []);
    ApiResponse::ok(['token' => $token]);
});

// Lihat API token akun Superadmin untuk integrasi aplikasi eksternal.
$R->post('/api/v1/settings/account-api-token/reveal', function (array $p): void {
    $user = Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['password'], ['password']);
    if ($errors) ApiResponse::validation(['fields' => $errors]);

    $userId = (int) $user['id'];
    $rl = RateLimit::hit(RateLimit::PROFILE_LOGIN, 'account-token-reveal:' . $userId);
    if (!$rl['allowed']) {
        ApiResponse::fail('Terlalu banyak percobaan. Coba lagi dalam ' . $rl['retry_after'] . ' detik.', 429);
    }
    if (!Auth::passwordMatches($userId, (string) $body['password'])) {
        Audit::log('account_api_token.reveal_failed', 'users', (string) $userId, []);
        ApiResponse::fail('Password salah.', 422);
    }

    $row = Db::fetchOne('SELECT api_token FROM users WHERE id = ? AND status = ? LIMIT 1', [$userId, 'active']);
    if ($row === null || empty($row['api_token'])) {
        $token = ApiToken::rotate($userId);
    } else {
        $token = (string) $row['api_token'];
    }
    Audit::log('account_api_token.revealed', 'users', (string) $userId, []);
    ApiResponse::ok(['token' => $token]);
});

// Laporkan hasil pengiriman satu pesan dari antrean.
//
// Dipisah dari /gateway/events/message karena yang ini hanya menyentuh
// status antrean (tidak membuat row baru di tabel messages - itu sudah
//(reportMessage yang melakukannya). Kalau pesan GAGAL, worker tetap perlu
// mengirim /gateway/events/message supaya jejaknya terlihat di Riwayat.
$R->post('/api/v1/gateway/queue/{id}/result', function (array $p): void {
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['ok', 'error'], ['ok']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $ok    = Validate::bool($body, 'ok', false);
    $error = Validate::str($body, 'error', '');

    $queueId = (int) $p['id'];
    $row = Db::fetchOne('SELECT id FROM message_queue WHERE id = ? LIMIT 1', [$queueId]);
    if ($row === null) {
        ApiResponse::notFound('Pesan antrean tidak ditemukan.');
    }

    Repo::queue()->markResult($queueId, $ok, $error);

    // Teruskan hasil itu balik ke jadwal asal, kalau pesan ini datang dari
    // WA Schedule.
    //
    // Tanpa baris ini, jadwal yang SUDAH terkirim tetap berstatus 'queued'
    // selamanya: dashboard menampilkan "Masuk antrean" padahal pesannya sudah
    // sampai, cancel() menolak baris queued sehingga user tidak bisa
    // membersihkannya, dan statistik jadwal selalu salah.
    $sched = Db::fetchOne(
        'SELECT id, status FROM scheduled_messages WHERE queue_id = ? LIMIT 1',
        [$queueId]
    );
    if ($sched !== null && $sched['status'] === 'queued') {
        Repo::schedules()->markResult((int) $sched['id'], $ok, $error);
    }

    $fresh = Db::fetchOne('SELECT status, attempts, error FROM message_queue WHERE id = ? LIMIT 1', [$queueId]);

    ApiResponse::ok([
        'id'       => $queueId,
        'status'   => $fresh['status'],
        'attempts' => (int) $fresh['attempts'],
        'error'    => $fresh['error'],
    ]);
});

// Tunda satu pesan tanpa menaikkan attempts.
//
// Dipakai worker ketika device-nya belum terhubung. Ini BUKAN kegagalan
// pengiriman - kalau attempts ikut naik, pesan akan habis percobaannya
// hanya dalam hitungan detik padahal device-nya cuma belum connect.
$R->post('/api/v1/gateway/queue/{id}/defer', function (array $p): void {
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['delay_ms', 'reason'], ['delay_ms']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $delayMs = max(1000, min(600000, Validate::int($body, 'delay_ms', 5000)));
    $reason  = Validate::str($body, 'reason', '');

    $queueId = (int) $p['id'];
    $row = Db::fetchOne(
        'SELECT id, status, created_at FROM message_queue WHERE id = ? LIMIT 1',
        [$queueId]
    );
    if ($row === null) {
        ApiResponse::notFound('Pesan antrean tidak ditemukan.');
    }

    // Jangan tunda pesan yang sudah selesai.
    if (in_array((string) $row['status'], ['sent', 'cancelled', 'failed'], true)) {
        ApiResponse::ok(['id' => $queueId, 'status' => $row['status'], 'skipped' => true]);
    }

    // BAWA TUAH: pesan yang sudah menunggu terlalu lama TIDAK boleh
    // ditunda selamanya.
    //
    // attempts sengaja tidak naik saat defer, supaya device yang belum
    // connect tidak menghabiskan budget retry. Tapi kalau tidak ada
    // pembatas waktu, satu pesan yang device-nya tidak pernah kembali
    // akan di-defer tanpa henti: statusnya tetap 'pending' berikutnya,
    // tidak pernah 'failed', dan tidak pernah muncul sebagai masalah di
    // halaman Antrean. Pesan itu hilang begitu saja.
    //
    // Jadi di sini batasnya dibuat eksplisit: sekali umurnya habis, pesan
    // gagal dengan alasan jelas supaya user bisa decide (kirim ulang,
    // ganti device, atau hapus).
    $maxAgeSec = max(300, (int) Settings::getInt('QUEUE_MAX_WAIT_OFFLINE_SEC', 21600));
    $ageSec    = time() - strtotime((string) $row['created_at']);
    if ($ageSec > $maxAgeSec) {
        $msg = 'Menunggu device online lebih dari ' . (int) round($maxAgeSec / 3600)
             . ' jam. Pesan dibatalkan - kirim ulang atau pilih device lain.';
        Db::query(
            "UPDATE message_queue
             SET status = 'failed', claimed_at = NULL, error = ? WHERE id = ?",
            [$msg, $queueId]
        );
        ApiResponse::ok([
            'id'      => $queueId,
            'status'  => 'failed',
            'expired' => true,
            'error'   => $msg,
        ]);
    }

    Db::query(
        "UPDATE message_queue
         SET status = 'pending', claimed_at = NULL, error = ?, next_attempt_at = ?
         WHERE id = ?",
        [mb_substr($reason, 0, 255), date('Y-m-d H:i:s', time() + ($delayMs / 1000)), $queueId]
    );

    ApiResponse::ok([
        'id'           => $queueId,
        'status'       => 'pending',
        'delay_ms'     => $delayMs,
        'next_attempt' => date('Y-m-d H:i:s', time() + ($delayMs / 1000)),
    ]);
});

// Daftar device untuk sinkronisasi boot Node.js.
//
// Endpoint /devices di atas dilindungi session login dashboard, jadi Node
// tidak bisa memakainya. Endpoint ini yang setara, tapi diawai Bearer token.
$R->get('/api/v1/gateway/devices', function (array $p): void {
    $res = Repo::devices()->list(['limit' => 200]);

    // Node hanya butuh identitas + status, bukan QR (ukurannya besar).
    $items = array_map(static function (array $d) {
        return [
            'id'            => (int) $d['id'],
            'device_code'   => $d['device_code'],
            'name'          => $d['name'],
            'phone_number'  => $d['phone_number'],
            'status'        => $d['status'],
            'last_seen_at'  => $d['last_seen_at'],
            'active_replies'=> (int) ($d['active_replies'] ?? 0),
        ];
    }, $res['items']);

    ApiResponse::ok($items, ['count' => count($items), 'total' => $res['total']]);
});

// Klaim pesan dari message_queue secara ATOMIK.
//
// Worker TIDAK boleh pakai GET /queue?status=pending karena itu list-only:
// kalau ada dua Node (atau satu Node dengan dua worker), keduanya bisa
// mengambil pesan yang sama lalu mengirim dua kali. Di sini klaimnya
// dilakukan lewat UPDATE bersyarat seperti command_queue.
$R->post('/api/v1/gateway/queue/claim', function (array $p): void {
    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['limit', 'device_code'], []);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $limit     = Validate::limit($body, 10, 50);
    $deviceCode = Validate::str($body, 'device_code', '');

    // Jika server sedang mode maintenance, bekukan sementara pengiriman antrean agar tidak corrupt
    if (MaintenanceGuard::isUnderMaintenance()) {
        ApiResponse::ok([], ['count' => 0, 'paused_for_maintenance' => true]);
    }

    $items = Repo::queue()->claimPending($limit, $deviceCode);
    if (empty($items)) {
        ApiResponse::ok([], ['count' => 0]);
    }

    ApiResponse::ok($items, ['count' => count($items)]);
});

// Pindahkan pesan terjadwal yang sudah waktunya tiba ke antrean kirim.
//
// Dipanggil dispatcher Node.js (src/gateway/scheduleDispatcher.js) setiap
// SCHEDULE_POLL_INTERVAL_SEC.
//
// SELURUH pekerjaan ini dalam SATU transaksi, dan itu bukan Detail kecil:
//
//   1. claimDue() menandai baris 'queued' dengan UPDATE bersyarat, jadi dua
//      dispatcher (mis. VPS lama yang belum mati + VPS baru) tidak bisa
//      mengambil baris yang sama. Kalau gagal di sini, satu pesan bisa
//      terkirim DUA KALI - untuk pesan promosi itu berarti pelanggan memblokir
//      nomor kita.
//   2. Jarak antar pesan dihitung di sini: pesan ke-2 dijadwalkan
//      now + gap, pesan ke-3 = pesan ke-2 + gap, dst. Kalau semua pesan
//      due diberi next_attempt_at = now, worker akan mengirimnya beruntun
//      dalam hitungan detik - pola paling cepat membuat nomor kena ban.
//   3. Device yang sudah dihapus tidak mungkin mengirim apa pun. Barisnya
//      ditandai failed dengan alasan, bukan dibiarkan menggantung "Menunggu"
//      selamanya di dashboard.
$R->post('/api/v1/gateway/schedules/dispatch', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['limit'], []);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $limit = Validate::limit($body, 50, 200);
    $now   = date('Y-m-d H:i:s');

    // Jika mode maintenance aktif, tahan dispatch jadwal sementara waktu
    if (MaintenanceGuard::isUnderMaintenance()) {
        ApiResponse::ok([
            'dispatched' => 0,
            'skipped'    => 0,
            'failed'     => 0,
            'paused_for_maintenance' => true,
        ]);
    }

    // Semua pengaman (blacklist + kuota anti-ban) ada di dispatchDue.
    // Satu transaksi: masuk antrean + queue_id + status jadwal berubah bersama.
    $stats = Db::transaction(static function () use ($limit, $now): array {
        return Repo::schedules()->dispatchDue($limit, $now);
    });

    // Sisa yang masih due akan diambil pada panggilan berikutnya (limit
    // per panggilan). Node memakai angka ini untuk log, jadi dashboard
    // bisa menampilkan "N masih menunggu giliran".
    $remaining = (int) Db::fetchValue(
        "SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at <= ?",
        [date('Y-m-d H:i:s')]
    );

    if ($stats['dispatched'] > 0) {
        Audit::log('schedule.dispatched', 'scheduled_messages', null, [
            'dispatched' => $stats['dispatched'],
            'skipped'    => $stats['skipped'],
            'failed'     => $stats['failed'],
            'deferred'   => $stats['deferred'],
            'remaining'  => $remaining,
        ]);
    }

    ApiResponse::ok([
        'dispatched'    => $stats['dispatched'],
        'skipped'       => $stats['skipped'],
        'failed'        => $stats['failed'],
        'deferred'      => $stats['deferred'],
        'remaining_due' => $remaining,
    ]);
});

$R->get('/api/v1/gateway/commands', function (array $p): void {
    $q      = Validate::query();
    $limit  = Validate::limit($q, 20, 50);
    $device = Validate::str($q, 'device_code', '');

    $commands = Repo::commands()->claim($limit, $device);
    if (empty($commands)) {
        ApiResponse::ok([], ['count' => 0]);
    }

    ApiResponse::ok($commands, ['count' => count($commands)]);
});

$R->post('/api/v1/gateway/commands/{id}/ack', function (array $p): void {
    $body = Validate::body();

    $ok      = Validate::bool($body, 'ok', false);
    $error   = Validate::str($body, 'error', '');
    $result  = $body['result'] ?? null;

    $cmd = Repo::commands()->ack((int) $p['id'], $ok, $error, $result);

    // Cadangan: simpan pairing code ke Settings jika Node mengirimnya lewat result ack
    if ($ok && $cmd && is_array($result) && !empty($result['code'])) {
        $devRow = Repo::devices()->findByCode((string) ($cmd['device_code'] ?? ''));
        if ($devRow !== null) {
            Settings::set('PAIRING_CODE_' . $devRow['id'], json_encode([
                'code'       => trim((string) $result['code']),
                'phone'      => (string) ($result['phone'] ?? ''),
                'created_at' => time(),
            ]));
        }
    }

    // Tangkap hasil backup_session dan simpan langsung ke arsip backup
    if ($ok && $cmd && ($cmd['command'] ?? '') === 'backup_session' && is_array($result) && !empty($result['bundleGzipBase64'])) {
        $devCode = (string) ($cmd['device_code'] ?? '');
        $fCount = (int) ($result['fileCount'] ?? 0);
        $fname = $devCode . '_backup_' . date('Ymd_His') . '.zip';
        Db::insert('session_backups', [
            'device_code' => $devCode,
            'filename'    => $fname,
            'file_count'  => $fCount,
            'bundle_data' => $result['bundleGzipBase64'],
            'created_by'  => $cmd['created_by'] ?? null,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }
    if ($cmd === null) {
        ApiResponse::notFound('Command tidak ditemukan.');
    }

    if (!$ok) {
        Audit::log('gateway.command_failed', 'command_queue', (string) $cmd['id'], [
            'command' => $cmd['command'],
            'error'   => $error,
        ]);
    }

    ApiResponse::ok([
        'id'     => (int) $cmd['id'],
        'status' => $cmd['status'],
        'attempts' => (int) $cmd['attempts'],
    ]);
});

$R->post('/api/v1/gateway/events/status', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'status', 'note', 'phone_number'],
        ['device_code', 'status']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $code = Validate::deviceCode((string) $body['device_code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format device_code tidak valid.']]);
    }

    $valid = ['initializing', 'waiting_scan', 'connecting', 'connected',
              'reconnecting', 'disconnected', 'offline', 'failed'];
    $status = (string) $body['status'];
    if (!in_array($status, $valid, true)) {
        ApiResponse::validation(['fields' => ['status' => 'Status tidak dikenal.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        // JANGAN resurrected device yang sudah di-soft-delete.
        //
// findByCode() menyaring deleted_at IS NULL, jadi device yang dihapus
        // selalu "tidak ditemukan" di sini. Kalau tetap
        // create(), DeviceRepo::create() akan set deleted_at = NULL DAN
        // enqueue create_session lagi - itu feedback loop:
        //   status report -> resurrect -> create_session -> QR -> status report
        // dan Node akan membuat QR tanpa henti untuk device yang user sudah
        // hapus.
        //
        // Status dari device yang tidak terdaftar/udah dihapus diabaikan
        // saja: laporan status tidak boleh mengubah daftar device.
        ApiResponse::ok(['ignored' => true], ['reason' => 'device tidak terdaftar']);
    }

    $patch = [
        'status'              => $status,
        'gateway_status_note' => Validate::str($body, 'note', '') ?: null,
        'last_seen_at'        => date('Y-m-d H:i:s'),
    ];

    if (!empty($body['phone_number'])) {
        $phone = Validate::normalizePhone((string) $body['phone_number']);
        if ($phone !== null) {
            $patch['phone_number'] = $phone;
        }
    }

    Repo::devices()->update((int) $device['id'], $patch);

    ApiResponse::ok(['device_id' => (int) $device['id'], 'status' => $status]);
});

$R->post('/api/v1/gateway/events/qr', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    // qr boleh null = sesi sudah connected, hapus QR lama
    $qr = isset($body['qr']) && $body['qr'] !== '' ? (string) $body['qr'] : null;
    if ($qr !== null && strlen($qr) > 500000) {
        ApiResponse::validation(['fields' => ['qr' => 'Data QR terlalu besar.']]);
    }

    Repo::devices()->update((int) $device['id'], [
        'qr_data_url'   => $qr,
        'qr_updated_at' => date('Y-m-d H:i:s'),
    ]);

    ApiResponse::ok(['device_id' => (int) $device['id'], 'qr_stored' => $qr !== null]);
});

$R->post('/api/v1/gateway/events/pairing-code', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    $pairingCode = trim((string) ($body['code'] ?? ''));
    $phone = Validate::normalizePhone((string) ($body['phone'] ?? ''));

    Settings::set('PAIRING_CODE_' . $device['id'], json_encode([
        'code'       => $pairingCode,
        'phone'      => $phone,
        'created_at' => time(),
    ]));

    ApiResponse::ok(['device_id' => (int) $device['id'], 'pairing_stored' => true]);
});

$R->post('/api/v1/gateway/events/message', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    $direction = Validate::str($body, 'direction', 'in');
    if (!in_array($direction, ['in', 'out'], true)) {
        ApiResponse::validation(['fields' => ['direction' => 'Harus in atau out.']]);
    }

    $senderJid = Validate::str($body, 'sender_jid', '');
    $chatJid   = Validate::str($body, 'chat_jid', '');
    if ($senderJid === '' || $chatJid === '') {
        ApiResponse::validation(['fields' => ['sender_jid dan chat_jid wajib diisi.']]);
    }
    if (mb_strlen($senderJid) > 128 || mb_strlen($chatJid) > 128) {
        ApiResponse::validation(['fields' => ['JID terlalu panjang.']]);
    }

    // Hanya chat personal yang disimpan dan boleh memicu bot. Grup, newsletter,
    // dan broadcast dibuang di sini, sebelum apa pun ditulis.
    if (!Validate::isPersonalJid($chatJid)) {
        ApiResponse::ok(['message_id' => null, 'ignored' => 'bukan chat personal'], null, 200);
    }

    $source = Validate::str($body, 'source', 'manual');
    if (!in_array($source, ['manual', 'api', 'broadcast', 'schedule', 'bot', 'ai', 'system'], true)) {
        $source = 'manual';
    }

    $matchedReplyId = null;
    if (!empty($body['matched_reply_id'])) {
        $matchedReplyId = (int) $body['matched_reply_id'];
    }

    // Node bisa mengirim ulang pesan masuk yang sama (retry setelah timeout).
    // Pesan itu sudah tersimpan dan sudah diproses - jangan diproses lagi,
    // supaya tidak tersimpan dua kali, tidak menambah balasan, dan tidak
    // diteruskan dua kali.
    $waIdMasuk = Validate::str($body, 'wa_message_id', '');
    if ($direction === 'in' && $waIdMasuk !== '') {
        $sudahAda = Repo::messages()->findIncomingByWaId($waIdMasuk);
        if ($sudahAda !== null) {
            ApiResponse::ok(['message_id' => $sudahAda, 'duplicate' => true]);
        }
    }

    $messageId = Repo::messages()->insertFromGateway([
        'device_id'        => (int) $device['id'],
        'direction'        => $direction,
        'sender_jid'       => $senderJid,
        'chat_jid'         => $chatJid,
        'sender_phone'     => Validate::str($body, 'sender_phone', '') ?: Validate::normalizePhone($senderJid),
        'sender_name'      => Validate::str($body, 'sender_name', '') ?: null,
        'text'             => Validate::str($body, 'text', ''),
        'message_type'     => Validate::str($body, 'message_type', 'text'),
        'is_reply'         => Validate::bool($body, 'is_reply') ? 1 : 0,
        'matched_reply_id' => $matchedReplyId,
        'source'           => $source,
        'status'           => $direction === 'in' ? 'received' : 'sent',
        'wa_message_id'    => Validate::str($body, 'wa_message_id', '') ?: null,
        'queue_id'         => !empty($body['queue_id']) ? (int) $body['queue_id'] : null,
    ]);

    if ($direction === 'in') {
        // Hanya chat langsung ke nomor device yang jadi kontak "Pesan Masuk";
        // pesan di grup tidak menyimpan pesertanya (keputusan di recordIncoming).
        Repo::contacts()->recordIncoming(
            $senderJid,
            $chatJid,
            Validate::str($body, 'sender_name', ''),
            Validate::str($body, 'sender_phone', '') ?: Validate::normalizePhone($senderJid),
            (int) $device['id']
        );

        // Cek apakah pengirim adalah penerima broadcast (WA Blast).
        // normalizePhone() bisa mengembalikan null; null !== '' itu true, jadi
        // cek null harus eksplisit - dulu ini memanggil recordReply(null).
        $cleanPhone = Validate::str($body, 'sender_phone', '') ?: Validate::normalizePhone($senderJid);
        if ($cleanPhone !== null && $cleanPhone !== '' && strpos($chatJid, '@g.us') === false) {
            $matchedRec = BlastRepo::recordReply($cleanPhone, Validate::str($body, 'text', ''));
            if ($matchedRec !== null) {
                // Balasan baru langsung diteruskan ke WA Pemilik. Gagal meneruskan
                // tidak boleh membatalkan pesan masuk yang sudah tersimpan.
                try {
                    BlastRepo::autoForwardReply((int) $matchedRec['id'], $cleanPhone);
                } catch (Throwable $e) {
                    error_log('[wagw-blast] auto-teruskan gagal: ' . $e->getMessage());
                }
            }
        }
    }

    ApiResponse::ok(['message_id' => $messageId], null, 201);
});

// Node mengirim daftar nama grup sekali saat sambungan terbuka. Tanpa ini,
// grup yang belum pernah kirim pesan baru tidak punya nama di Percakapan.
$R->post('/api/v1/gateway/events/chats', function (array $p): void {
    $body = Validate::body();

    $code = Validate::deviceCode((string) ($body['device_code'] ?? ''));
    if ($code === null) {
        ApiResponse::validation(['fields' => ['device_code' => 'Format tidak valid.']]);
    }
    if (Repo::devices()->findByCode($code) === null) {
        ApiResponse::notFound('Device tidak terdaftar di dashboard.');
    }

    // Batasi jumlah per request supaya satu panggilan tidak membebani DB.
    $chats = is_array($body['chats'] ?? null) ? array_slice($body['chats'], 0, 1000) : [];
    // Nama grup tidak disimpan: program ini hanya untuk chat personal.
    $saved = 0;

    ApiResponse::ok(['saved' => $saved]);
});

$R->get('/api/v1/gateway/replies/{code}', function (array $p): void {
    $code = Validate::deviceCode((string) $p['code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::ok([]);
    }

    // Bot Auto-Reply: jika pemilik device berada di Paket Free, batasi maksimal 10 balasan bot per hari
    $ownerId = (int) ($device['created_by'] ?? 0);
    if ($ownerId > 0) {
        $ownerUser = Db::fetchOne('SELECT id, role, subscription_tier, subscription_until FROM users WHERE id = ?', [$ownerId]);
        if ($ownerUser !== null && !Auth::hasProAccess($ownerUser)) {
            // Hitung balasan bot keluar hari ini dari device ini
            $todayBotReplies = (int) Db::fetchValue(
                "SELECT COUNT(*) FROM messages WHERE device_id = ? AND direction = 'out' AND (is_reply = 1 OR source IN ('bot', 'ai')) AND DATE(created_at) = CURDATE()",
                [(int) $device['id']]
            );
            if ($todayBotReplies >= 10) {
                // Kuota balasan harian bot Paket Free telah tercapai (10 balasan/hari)
                ApiResponse::ok([]);
            }
        }
    }

    ApiResponse::ok(Repo::replies()->activeForDevice((int) $device['id']));
});

/**
 * Konfigurasi AI + kunci Gemini milik pemilik device.
 *
 * Dipisah dari /gateway/replies/{code} supaya bentuk responsnya tidak
 * berubah: pemanggil yang sudah ada tidak boleh ikut ditulis ulang
 * setiap kali jalur AI bertambah.
 *
 * Endpoint ini MEMBAWA API key. Itu sebabnya ia harus tetap di dalam zona
 * /api/v1/gateway/* yang hanya bisa dipanggil Node dengan Bearer token -
 * kalau bocor ke dashboard, satu request sudah cukup untuk mengambil
 * seluruh kuota Gemini pemilik.
 *
 * Urutan pemeriksaan reason itu penting dan diuji persis. Cek no_owner
 * dulu: device tanpa pemilik tidak bolehWgarten memakai kunci siapa pun,
 * meskipun device itu punya rule AI yang sudah lengkap.
 */
$R->get('/api/v1/gateway/ai-bot/{code}', function (array $p): void {
    $code = Validate::deviceCode((string) $p['code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    if ($device === null) {
        ApiResponse::ok([
            'enabled' => false, 'instruction' => '', 'model' => AiBotRepo::DEFAULT_MODEL,
            'api_key' => null, 'reason' => 'disabled',
        ]);
    }

    // Sumber kebenaran: rule aktif di ai_rules. Baris ai_bots.ai_enabled TIDAK
    // dibaca, supaya sisa jalur lama tidak bisa menyalakan AI tanpa rule.
    $instruction = trim(Repo::aiRules()->activeInstruction((int) $device['id']));
    $modelRow    = Repo::aiBots()->findByDevice((int) $device['id']);

    $out = [
        'enabled'     => false,
        'instruction' => $instruction,
        'model'       => (string) ($modelRow['ai_model'] ?? AiBotRepo::DEFAULT_MODEL),
        'api_key'     => null,
        'reason'      => null,
    ];

    // Tanpa rule aktif = AI mati. Bot lalu jatuh ke rule manual (yang juga kosong
    // = tidak membalas sama sekali).
    if ($instruction === '') {
        $out['reason'] = 'disabled';
        ApiResponse::ok($out);
    }

    $ownerId = (int) ($device['created_by'] ?? 0);
    if ($ownerId === 0) {
        $out['reason'] = 'no_owner';
        ApiResponse::ok($out);
    }

    $key = Auth::geminiKeyFor($ownerId);
    if ($key === null) {
        $out['reason'] = 'no_api_key';
        ApiResponse::ok($out);
    }

    $out['enabled'] = true;
    $out['api_key'] = $key;

    ApiResponse::ok($out);
});

/**
 * Catat satu balasan AI yang benar-benar terkirim.
 *
 * Terpisah dari laporan pesan biasa karena yang dihitung di sini bukan
 * isi pesan, melainkan berapa kali AI menjawab untuk device ini.
 */
$R->post('/api/v1/gateway/ai-bot/{code}/hit', function (array $p): void {
    $code = Validate::deviceCode((string) $p['code']);
    if ($code === null) {
        ApiResponse::validation(['fields' => ['code' => 'Format tidak valid.']]);
    }

    $device = Repo::devices()->findByCode($code);
    $row    = $device === null ? null : Repo::aiBots()->findByDevice((int) $device['id']);

    if ($row === null) {
        // Tidak apa-apa: device bisa saja dinonaktifkan operator di antara
        // AI menjawab dan Node melapor. Membalas error di sini hanya
        // membuat Node mencatat kegagalan palsu.
        ApiResponse::ok(['counted' => false]);
    }

    Repo::aiBots()->markUsed((int) $row['id']);
    ApiResponse::ok(['counted' => true]);
});
