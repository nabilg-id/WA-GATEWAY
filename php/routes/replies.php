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
    $limit  = Validate::limit($q, 50, 200);
    $offset = max(0, Validate::int($q, 'offset', 0));
    // Cari di server: rule di halaman lain juga harus ikut tercari.
    $cari = mb_substr(trim(Validate::str($q, 'q', '')), 0, 100);
    $res = BotRuleList::page($limit, $offset, $cari, Auth::require());
    ApiResponse::ok(['items' => $res['items'], 'total' => $res['total'], 'limit' => $limit, 'offset' => $offset]);
});

// Sinkronisasi 3 arah Auto Reply Bot (Extension <-> Web <-> Mobile) per akun
function replies_ensure_user_ext_device(array $user): int
{
    $uid = (int) $user['id'];
    $ownedDev = Db::fetchOne('SELECT id FROM devices WHERE created_by = ? ORDER BY id ASC LIMIT 1', [$uid]);
    if ($ownedDev !== null) {
        return (int) $ownedDev['id'];
    }
    $extCode = 'CHROME_EXT_' . $uid;
    $existing = Db::fetchOne('SELECT id FROM devices WHERE device_code = ? LIMIT 1', [$extCode]);
    if ($existing !== null) {
        return (int) $existing['id'];
    }
    $now = date('Y-m-d H:i:s');
    return (int) Db::insert('devices', [
        'device_code' => $extCode,
        'name'        => 'WhatsApp Web (Ekstensi)',
        'status'      => 'connected',
        'created_by'  => $uid,
        'created_at'  => $now,
        'updated_at'  => $now,
    ]);
}

function replies_shape_for_ext(array $r): array
{
    return [
        'id'           => (int) $r['id'],
        'title'        => (string) $r['keyword'],
        'questions'    => (string) $r['keyword'],
        'answers'      => (string) $r['reply_text'],
        'match_type'   => (string) ($r['match_type'] ?? 'contains'),
        'in_group'     => false,
        'lang'         => 'id',
        'time'         => ((string) ($r['time_start'] ?? '00:00')) . '-' . ((string) ($r['time_end'] ?? '23:59')),
        'count'        => 0,
        'is_active'    => (int) ($r['is_active'] ?? 1),
        'date_created' => (string) ($r['created_at'] ?? date('Y-m-d H:i:s')),
        'date_updated' => (string) ($r['updated_at'] ?? ($r['created_at'] ?? date('Y-m-d H:i:s'))),
    ];
}

$R->get('/api/v1/bot/ext-replies', function (array $p): void {
    $user = Auth::require();
    $batas = Scope::viaDevice($user, 'ar.device_id');
    $sql = 'SELECT ar.* FROM auto_replies ar' . ($batas !== null ? ' WHERE ' . $batas[0] : '') . ' ORDER BY ar.id DESC LIMIT 200';
    $rows = Db::fetchAll($sql, $batas !== null ? $batas[1] : []);
    ApiResponse::ok(array_map('replies_shape_for_ext', $rows));
});

$R->post('/api/v1/bot/ext-replies', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();
    $kw = mb_substr(trim((string) ($body['questions'] ?? ($body['title'] ?? ($body['keyword'] ?? '')))), 0, 191);
    $ans = trim((string) ($body['answers'] ?? ($body['reply_text'] ?? '')));
    if ($kw === '' || $ans === '') {
        ApiResponse::validation(['fields' => ['keyword' => 'Keyword dan isi balasan wajib diisi.']]);
    }
    $devId = replies_ensure_user_ext_device($user);
    $reply = Repo::replies()->create([
        'device_id'  => $devId,
        'keyword'    => $kw,
        'reply_text' => $ans,
        'match_type' => in_array($body['match_type'] ?? '', ['exact', 'contains'], true) ? $body['match_type'] : 'contains',
        'is_active'  => 1,
        'time_start' => '00:00',
        'time_end'   => '23:59',
        'priority'   => 100,
    ]);
    ApiResponse::ok(replies_shape_for_ext($reply), null, 201);
});

$R->put('/api/v1/bot/ext-replies/{id}', function (array $p): void {
    $user = Auth::require();
    $id = (int) $p['id'];
    $reply = Repo::replies()->findById($id);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }
    $dev = Repo::devices()->findById((int) $reply['device_id']);
    if ($dev === null || !Auth::canAccessDevice($user, $dev)) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }
    $body = Validate::body();
    $patch = [];
    $kw = trim((string) ($body['questions'] ?? ($body['title'] ?? ($body['keyword'] ?? ''))));
    if ($kw !== '') {
        $patch['keyword'] = mb_substr($kw, 0, 191);
    }
    if (isset($body['answers']) || isset($body['reply_text'])) {
        $patch['reply_text'] = (string) ($body['answers'] ?? $body['reply_text']);
    }
    $updated = !empty($patch) ? Repo::replies()->update($id, $patch) : $reply;
    ApiResponse::ok(replies_shape_for_ext($updated ?: $reply));
});

$R->delete('/api/v1/bot/ext-replies/{id}', function (array $p): void {
    $user = Auth::require();
    $id = (int) $p['id'];
    $reply = Repo::replies()->findById($id);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }
    $dev = Repo::devices()->findById((int) $reply['device_id']);
    if ($dev === null || !Auth::canAccessDevice($user, $dev)) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }
    Repo::replies()->delete($id);
    ApiResponse::ok(['deleted' => true]);
});

// Hapus permanen satu balasan Bot dari riwayat. Hanya balasan bot/AI yang bisa
// dihapus (lihat MessageRepo::deleteBotReply). Method POST karena frontend
// hanya memakai GET/POST/PUT untuk aksi ini.
$R->post('/api/v1/bot/history/{id}/delete', function (array $p): void {
    $user = Auth::require();
    $id = (int) $p['id'];
    // Balasan milik device yang tidak boleh dilihat user ini dijawab 404.
    $pesan = Db::fetchOne('SELECT device_id FROM messages WHERE id = ? LIMIT 1', [$id]);
    if ($pesan !== null) {
        $dev = Repo::devices()->findById((int) $pesan['device_id']);
        if ($dev === null || !Auth::canAccessDevice($user, $dev)) {
            ApiResponse::notFound('Balasan bot tidak ditemukan.');
        }
    }
    $deleted = Repo::messages()->deleteBotReply($id);
    if ($deleted === 0) {
        ApiResponse::notFound('Balasan bot tidak ditemukan.');
    }
    Audit::log('bot.reply_deleted', 'messages', (string) $id, ['deleted' => $deleted]);
    ApiResponse::ok(['deleted' => $deleted]);
});

$R->get('/api/v1/devices/{id}/replies', function (array $p): void {
    $device = Repo::devices()->findById($p['id']);
    devices_guard_baca($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }
    ApiResponse::ok(Repo::replies()->listForDevice((int) $device['id']));
});

$R->post('/api/v1/devices/{id}/replies', function (array $p): void {
    Auth::requireAdmin();
    require_pro_for_bot();
    $user   = Auth::require();
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $body   = Validate::body();
    require_once __DIR__ . '/../lib/content_guard.php';
    ContentGuard::enforceOrBlock($user, (string) ($body['keyword'] ?? '') . ' ' . (string) ($body['reply_text'] ?? ''), 'auto-reply');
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
    Auth::requireAdmin();
    $body   = Validate::body();
    require_once __DIR__ . '/../lib/content_guard.php';
    ContentGuard::enforceOrBlock($user, (string) ($body['keyword'] ?? '') . ' ' . (string) ($body['reply_text'] ?? ''), 'auto-reply');
    $errors = Validate::rejectUnknown(
        $body,
        ['keyword', 'reply_text', 'match_type', 'is_active', 'time_start', 'time_end', 'priority']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $reply = Repo::replies()->findById($p['id']);
    replies_guard($reply);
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
    Auth::requireAdmin();
    $reply = Repo::replies()->findById($p['id']);
    replies_guard($reply);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    $newState = ((int) $reply['is_active']) === 1 ? 0 : 1;
    $updated  = Repo::replies()->update((int) $reply['id'], ['is_active' => $newState]);
    Audit::log('reply.toggled', 'auto_replies', (string) $reply['id'], ['is_active' => $newState]);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/replies/{id}', function (array $p): void {
    Auth::requireAdmin();
    $reply = Repo::replies()->findById($p['id']);
    replies_guard($reply);
    if ($reply === null) {
        ApiResponse::notFound('Rule tidak ditemukan.');
    }

    Repo::replies()->delete((int) $reply['id']);
    Audit::log('reply.deleted', 'auto_replies', (string) $reply['id'], ['keyword' => $reply['keyword']]);

    ApiResponse::ok(['message' => 'Rule dihapus.']);
});

// ===================== FLOW BOT (VIRA STYLE) ===============================
// Pasang template paket Menu Flow interaktif ke device yang dipilih.
// Seluruh menu bertingkat disimpan sebagai rules auto_replies cerdas sehingga
// Node.js Baileys engine mengeksekusinya secara 100% native tanpa modifikasi server.
$R->post('/api/v1/devices/{id}/flow-bot/install', function (array $p): void {
    Auth::requireAdmin();
    require_pro_for_bot();
    Auth::require();
    $device = Repo::devices()->findById($p['id']);
    devices_guard($device);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $body = Validate::body();
    $botName = trim((string) ($body['bot_name'] ?? 'VIRA'));
    if ($botName === '') {
        $botName = 'VIRA';
    }
    $orgName = trim((string) ($body['org_name'] ?? 'Layanan Mandiri'));
    if ($orgName === '') {
        $orgName = 'Layanan Mandiri';
    }

    $deviceId = (int) $device['id'];

    // Template Rule Menu Flow Bertingkat bergaya VIRA BCA / Veronika / PLN 123
    $templates = [
        [
            'keyword' => 'menu',
            'match_type' => 'contains',
            'priority' => 10,
            'reply' => "Halo! Aku *{$botName}*, Asisten Virtual {$orgName}.\nSiap membantu segala kebutuhan informasi dan pertanyaanmu.\n\n" .
                       "Temukan informasi cepat melalui menu pilihan di bawah ini:\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "☰ *MENU AWAL*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "1️⃣ *Promo* (Ketik: *1* atau *Promo*)\n" .
                       "2️⃣ *Informasi* (Ketik: *2* atau *Informasi*)\n" .
                       "3️⃣ *Pengajuan Layanan* (Ketik: *3* atau *Pengajuan*)\n" .
                       "4️⃣ *FAQ & Pertanyaan* (Ketik: *4* atau *FAQ*)\n" .
                       "5️⃣ *Bantuan Customer Service* (Ketik: *5* atau *CS*)\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "💡 _Silakan balas dengan angka atau kata kunci di atas._\n" .
                       "Ketik *0* atau *Menu* kapan saja untuk kembali ke Menu Utama."
        ],
        [
            'keyword' => 'hai',
            'match_type' => 'exact',
            'priority' => 10,
            'reply' => "Halo! Selamat datang di WhatsApp Official {$orgName}.\nAku *{$botName}*, asisten virtual yang siap melayani 24/7.\n\nKetik *Menu* untuk menampilkan daftar layanan yang tersedia."
        ],
        [
            'keyword' => 'halo',
            'match_type' => 'exact',
            'priority' => 10,
            'reply' => "Halo! Selamat datang di WhatsApp Official {$orgName}.\nAku *{$botName}*, asisten virtual yang siap melayani 24/7.\n\nKetik *Menu* untuk menampilkan daftar layanan yang tersedia."
        ],
        [
            'keyword' => '1',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "🎁 *PROMO & PENAWARAN SPESIAL*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Nikmati berbagai keuntungan dan promo terbaik bulan ini:\n\n" .
                       "• *Diskon 70% Paket Langganan*: Upgrade sekarang mulai Rp 49.999/bln!\n" .
                       "• *Cashback Ekstra*: Hingga Rp 100.000 untuk transaksi pertama.\n" .
                       "• *Voucher Eksklusif*: Kode kupon *HEMATSEKARANG* di kasir.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => 'promo',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "🎁 *PROMO & PENAWARAN SPESIAL*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Nikmati berbagai keuntungan dan promo terbaik bulan ini:\n\n" .
                       "• *Diskon 70% Paket Langganan*: Upgrade sekarang mulai Rp 49.999/bln!\n" .
                       "• *Cashback Ekstra*: Hingga Rp 100.000 untuk transaksi pertama.\n" .
                       "• *Voucher Eksklusif*: Kode kupon *HEMATSEKARANG* di kasir.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '2',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "ℹ️ *INFORMASI PRODUK & LAYANAN*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pusat informasi lengkap {$orgName}:\n\n" .
                       "• *Jam Operasional*: Senin - Jumat (08.00 - 17.00 WIB)\n" .
                       "• *Status Sistem*: Semua server & gateway normal operasional.\n" .
                       "• *Fitur Unggulan*: WhatsApp Blast, Auto Reply Bot, Integrasi AI Gemini.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => 'informasi',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "ℹ️ *INFORMASI PRODUK & LAYANAN*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pusat informasi lengkap {$orgName}:\n\n" .
                       "• *Jam Operasional*: Senin - Jumat (08.00 - 17.00 WIB)\n" .
                       "• *Status Sistem*: Semua server & gateway normal operasional.\n" .
                       "• *Fitur Unggulan*: WhatsApp Blast, Auto Reply Bot, Integrasi AI Gemini.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '3',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "📝 *PENGAJUAN LAYANAN*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pilih kategori pengajuan yang diinginkan:\n\n" .
                       "• *3A* - Pengajuan Akun Pro / Berlangganan\n" .
                       "• *3B* - Pengajuan Integrasi API / Custom System\n" .
                       "• *3C* - Pengajuan Kerjasama / Partnership\n\n" .
                       "💡 _Ketik *3A*, *3B*, atau *3C* untuk memilih opsi._\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => 'pengajuan',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "📝 *PENGAJUAN LAYANAN*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pilih kategori pengajuan yang diinginkan:\n\n" .
                       "• *3A* - Pengajuan Akun Pro / Berlangganan\n" .
                       "• *3B* - Pengajuan Integrasi API / Custom System\n" .
                       "• *3C* - Pengajuan Kerjasama / Partnership\n\n" .
                       "💡 _Ketik *3A*, *3B*, atau *3C* untuk memilih opsi._\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '3a',
            'match_type' => 'exact',
            'priority' => 25,
            'reply' => "🌟 *PENGAJUAN AKUN PRO*\n" .
                       "Terima kasih atas minat Anda! Silakan kirimkan nama bisnis dan email Anda, atau hubungi customer service kami untuk proses aktivasi cepat.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '3b',
            'match_type' => 'exact',
            'priority' => 25,
            'reply' => "💻 *PENGAJUAN INTEGRASI API*\n" .
                       "Tim teknis kami menyediakan dokumentasi API lengkap dan webhook. Silakan tinggalkan kontak IT Anda atau hubungi admin kami.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '3c',
            'match_type' => 'exact',
            'priority' => 25,
            'reply' => "🤝 *PENGAJUAN KERJASAMA*\n" .
                       "Kami terbuka untuk berbagai peluang sinergi kemitraan bisnis. Silakan kirimkan proposal atau profil usaha Anda.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '4',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "❓ *FREQUENTLY ASKED QUESTIONS (FAQ)*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pertanyaan yang sering diajukan:\n\n" .
                       "Q: *Apakah nomor WA aman dari banned?*\n" .
                       "A: Sistem dilengkapi anti-ban human typing delay dan kuota pengiriman adaptif.\n\n" .
                       "Q: *Bisakah memakai nomor WhatsApp pribadi?*\n" .
                       "A: Bisa, semua nomor WA aktif reguler maupun bisnis didukung.\n\n" .
                       "Q: *Apakah AI bisa menjawab selain tombol menu?*\n" .
                       "A: Ya! Jika pesan tidak cocok dengan menu, AI Gemini akan otomatis menjawab.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => 'faq',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "❓ *FREQUENTLY ASKED QUESTIONS (FAQ)*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pertanyaan yang sering diajukan:\n\n" .
                       "Q: *Apakah nomor WA aman dari banned?*\n" .
                       "A: Sistem dilengkapi anti-ban human typing delay dan kuota pengiriman adaptif.\n\n" .
                       "Q: *Bisakah memakai nomor WhatsApp pribadi?*\n" .
                       "A: Bisa, semua nomor WA aktif reguler maupun bisnis didukung.\n\n" .
                       "Q: *Apakah AI bisa menjawab selain tombol menu?*\n" .
                       "A: Ya! Jika pesan tidak cocok dengan menu, AI Gemini akan otomatis menjawab.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '5',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "👩‍💼 *BANTUAN CUSTOMER SERVICE*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pesan Anda telah kami catat. Tim Customer Support kami akan segera membalas chat ini secara personal.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => 'cs',
            'match_type' => 'exact',
            'priority' => 20,
            'reply' => "👩‍💼 *BANTUAN CUSTOMER SERVICE*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Pesan Anda telah kami catat. Tim Customer Support kami akan segera membalas chat ini secara personal.\n\n" .
                       "Ketik *0* untuk kembali ke Menu Awal."
        ],
        [
            'keyword' => '0',
            'match_type' => 'exact',
            'priority' => 15,
            'reply' => "☰ *MENU AWAL*\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "1️⃣ *Promo* (Ketik: *1* atau *Promo*)\n" .
                       "2️⃣ *Informasi* (Ketik: *2* atau *Informasi*)\n" .
                       "3️⃣ *Pengajuan Layanan* (Ketik: *3* atau *Pengajuan*)\n" .
                       "4️⃣ *FAQ & Pertanyaan* (Ketik: *4* atau *FAQ*)\n" .
                       "5️⃣ *Bantuan CS* (Ketik: *5* atau *CS*)\n" .
                       "━━━━━━━━━━━━━━━━━━━━\n" .
                       "Ketik angka atau kata di atas untuk memilih."
        ]
    ];

    $createdCount = 0;
    foreach ($templates as $tpl) {
        // Cek jika keyword untuk device ini sudah ada, hindari duplikasi ganda
        $exists = Db::fetchOne(
            'SELECT id FROM auto_replies WHERE device_id = ? AND LOWER(keyword) = LOWER(?) LIMIT 1',
            [$deviceId, $tpl['keyword']]
        );
        if ($exists !== null) {
            // Update reply yang sudah ada
            Repo::replies()->update((int) $exists['id'], [
                'reply_text' => $tpl['reply'],
                'match_type' => $tpl['match_type'],
                'priority'   => $tpl['priority'],
                'is_active'  => 1
            ]);
        } else {
            Repo::replies()->create([
                'device_id'  => $deviceId,
                'keyword'    => $tpl['keyword'],
                'reply_text' => $tpl['reply'],
                'match_type' => $tpl['match_type'],
                'is_active'  => 1,
                'time_start' => '00:00:00',
                'time_end'   => '23:59:00',
                'priority'   => $tpl['priority']
            ]);
            $createdCount++;
        }
    }

    Audit::log('flow_bot.installed', 'auto_replies', (string) $deviceId, [
        'device_code' => $device['device_code'],
        'bot_name'    => $botName,
        'count'       => count($templates)
    ]);

    ApiResponse::ok([
        'message' => "Menu Flow Bot bergaya VIRA berhasil dipasang untuk device {$device['name']}.",
        'total_rules' => count($templates),
        'created' => $createdCount
    ]);
});

/**
 * Rule balasan mengikuti pemilik device-nya. Rule yang tidak boleh dilihat dijawab 404.
 */
function replies_guard(?array $reply): void
{
    if ($reply === null) {
        return;
    }
    $device = Repo::devices()->findById((int) $reply['device_id']);
    if ($device === null) {
        ApiResponse::notFound('Balasan tidak ditemukan.');
    }
    devices_guard($device);
}

/**
 * Pemeriksaan akses rule Bot (Paket Free dapat membuat rule bot dengan limit harian balasan 10 pesan/hari).
 */
function require_pro_for_bot(): void
{
    // Akun Free diizinkan membuat dan mengelola rule bot. Limit 10 balasan bot/hari diterapkan saat gateway membalas pesan.
    Auth::require();
}
