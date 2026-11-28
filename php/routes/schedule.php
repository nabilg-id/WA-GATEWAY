<?php
// Rute schedule. WA Schedule: import, jadwal, batal, dispatch.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== WA SCHEDULE =======================================
//
// Jadwal = pesan yang dijadwalkan untuk dikirim nanti: "0852..., pesan apa,
// kapan", dengan pengaturan jarak waktu antar pesan supaya tidak terdeteksi
// bot (lihat Schedule::normalizeGap dan ScheduleRepo::claimDue).
//
// Import file (XLS -> CSV) dan validasinya berada di lib/schedule.php;
// endpoint ini hanya thinner: baca body, panggil parser, simpan.
//
// Route literal (/stats, /import, /preview) WAJIB didaftarkan SEBELUM route
// placeholder (/{id}). Router mencocokkan dari atas, jadi kalau /{id} lebih
// dulu, "GET /schedules/stats" akan dianggap id = "stats".

$R->get('/api/v1/schedules/stats', function (array $p): void {
    ApiResponse::ok(Repo::schedules()->stats(Auth::require()));
});

$R->get('/api/v1/schedules', function (array $p): void {
    ApiResponse::ok(Repo::schedules()->list(sched_filters(Validate::query()), Auth::require()));
});

// Template jadwal untuk diunduh.
//
// File-nya dibuat di server, bukan di browser. Alasannya: .xlsx tidak bisa
// ditulis tanpa library di sisi browser, sementara template sebelumnya
// dibangun sebagai string CSV di sheet.js. Sekarang jalur itu dihapus, jadi
// satu-satunya cara membuat file Excel yang valid adalah dari server.
//
// Query `with_date`:
//   ?with_date=1 (default) -> kolom tanggal + jam, waktu berbeda per pengirim
//   ?with_date=0          -> hanya nomor + pesan, satu tanggal dari form
//
// Tanpa session ditolak: template memuat contoh nomor, dan ini endpoint
// yang dipakai dashboard.
$R->get('/api/v1/schedules/template.xlsx', function (array $p): void {
    Auth::require();

    $query    = Validate::query();
    $withDate = (string) ($query['with_date'] ?? '1') !== '0';

    $nama = 'template-wa-schedule' . ($withDate ? '' : '-tanpa-tanggal') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nama . '"');
    echo Xlsx::write(['Jadwal' => Schedule::templateRows($withDate)]);
    exit;
});

$R->post('/api/v1/schedules/preview', function (array $p): void {
    Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'device_id', 'rows', 'csv', 'file_base64',
         'delay_min_sec', 'delay_max_sec',
         'default_time', 'message', 'start_at',
         // Template diselesaikan server, bukan dikirim dari browser.
         'template_id', 'preview']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = sched_require_device($body);
    ['parsed' => $parsed, 'checked' => $checked] = sched_plan($body);

    $gap = sched_gap($body);

    ApiResponse::ok([
        // Sengaja TIDAK menulis apa pun: preview dipakai user untuk
        // memeriksa file sebelum menekan "Simpan".
        'valid'       => count($checked['items']),
        'rejected'    => $checked['rejected'],
        'duplicates'  => $parsed['duplicates'],
        'overflow'    => $parsed['overflow'],
        'total_rows'  => $parsed['total_rows'],
        'mapped'      => $parsed['mapped'],
        'header'      => $parsed['header'],
        'gap'         => ['min' => $gap['min'], 'max' => $gap['max']],
        'spread_from' => $parsed['spread_from'] ?? null,
        'items'       => array_map(static function (array $i): array {
            return [
                'row'          => $i['row'] ?? null,
                'phone'        => $i['data']['target_phone'] ?? null,
                'text'         => $i['data']['text'] ?? null,
                'scheduled_at' => $i['data']['scheduled_at'] ?? null,
            ];
        }, $checked['items']),
    ]);
});

$R->post('/api/v1/schedules/import', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'device_id', 'rows', 'csv', 'file_base64',
         'delay_min_sec', 'delay_max_sec',
         'default_time', 'message', 'start_at',
         // Template diselesaikan server, bukan dikirim dari browser.
         'template_id', 'preview']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = sched_require_device($body);
    ['parsed' => $parsed, 'checked' => $checked] = sched_plan($body);
    if ($checked['items'] === []) {
        ApiResponse::validation([
            'fields' => ['file' => 'Tidak ada baris yang bisa dijadwalkan. '
                . 'Perbaiki baris yang ditandai lalu import ulang.'],
        ]);
    }

    // Pembatasan Paket Free: Kuota pengiriman harian schedule/broadcast maksimal 10 pesan/hari (nomor tidak dibatasi)
    if (!Auth::hasProAccess($user)) {
        $count = count($checked['items']);
        $todaySent = (int) Db::fetchValue(
            "SELECT COUNT(*) FROM message_queue WHERE created_by = ? AND source IN ('broadcast', 'schedule') AND DATE(created_at) = CURDATE()",
            [(int) $user['id']]
        );
        if ($todaySent + $count > 10) {
            $sisa = max(0, 10 - $todaySent);
            ApiResponse::fail("Batas kuota harian pesan terjadwal Paket Free adalah 10 pesan/hari ({$sisa} pesan tersisa hari ini). Upgrade ke Paket Pro atau Lifetime untuk jadwal tanpa batas.", 403);
        }
    }

    $gap  = sched_gap($body);
    $code = sched_batch_code();

    $ids = Repo::schedules()->createBulk($checked['items'], [
        'device_code'   => $device['device_code'],
        'batch_code'    => $code,
        'created_by'    => (int) $user['id'],
        'delay_min_sec' => $gap['min'],
        'delay_max_sec' => $gap['max'],
    ]);

    Audit::log('schedule.imported', 'scheduled_messages', $code, [
        'device_code' => $device['device_code'],
        'created'     => count($ids),
        'rejected'    => count($checked['rejected']),
        'gap'         => $gap,
    ]);

    $out = count($ids) . ' pesan dijadwalkan. Jarak antar pesan '
         . $gap['min'] . '-' . $gap['max'] . ' detik.';

    // Jumlah baris yang TIDAK jadi jadwal wajib disebut. "3 pesan
    // dijadwalkan" dari file 5 baris tanpa penjelasan membuat user
    // mengira 3 itu benar dan 2 hilang entah ke mana.
    $lost = count($checked['rejected']) + (int) ($parsed['duplicates'] ?? 0)
          + (int) ($parsed['overflow'] ?? 0);
    if ($lost > 0) {
        $reasons = [];
        foreach ($checked['rejected'] as $bad) {
            foreach ((array) ($bad['errors'] ?? []) as $why) {
                $reasons[] = $why;
            }
        }
        $out .= ' ' . $lost . ' baris tidak dijadwalkan';
        if ($reasons !== []) {
            $uniq = array_values(array_unique($reasons));
            $out .= ': ' . implode('; ', array_slice($uniq, 0, 3));
        }
        $out .= '. Lihat daftar baris yang ditandai.';
    }

    ApiResponse::ok([
        'created'     => count($ids),
        'batch_code'  => $code,
        'rejected'    => $checked['rejected'],
        'duplicates'  => $parsed['duplicates'],
        'overflow'    => $parsed['overflow'],
        'total_rows'  => $parsed['total_rows'],
        'gap'         => ['min' => $gap['min'], 'max' => $gap['max']],
        'spread_from' => $parsed['spread_from'] ?? null,
        'skipped'     => $lost,
        'message'     => $out,
    ], null, 201);
});

$R->post('/api/v1/schedules/batch/{code}/cancel', function (array $p): void {
    $user = Auth::require();
    $code = preg_replace('/[^a-z0-9_-]/i', '', (string) $p['code']);
    if ($code === '') {
        ApiResponse::validation(['fields' => ['batch_code' => 'Kode batch tidak valid.']]);
    }

    $n = Repo::schedules()->cancelBatch($code, 'Dibatalkan dari dashboard', $user);
    Audit::log('schedule.batch_cancelled', 'scheduled_messages', $code, ['cancelled' => $n]);

    ApiResponse::ok([
        'batch_code' => $code,
        'cancelled'  => $n,
        'message'    => $n > 0
            ? $n . ' pesan dibatalkan.'
            : 'Tidak ada pesan pending di batch ini (sisanya sudah dikirim atau dibatalkan).',
    ]);
});

$R->post('/api/v1/schedules', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['device_code', 'device_id', 'to', 'text', 'scheduled_at',
         'delay_min_sec', 'delay_max_sec', 'default_time'],
        ['to', 'text', 'scheduled_at']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $device = sched_require_device($body);

    $jid = Validate::toJid((string) $body['to']);
    require_once __DIR__ . '/../lib/content_guard.php';
    ContentGuard::enforceOrBlock($user, (string) ($body['text'] ?? ''), 'schedule');
    $totalQuota = RateLimit::checkTotalQuota($user);
    if (!$totalQuota['allowed']) {
        ApiResponse::forbidden($totalQuota['reason']);
    }
    if ($jid === null) {
        ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
    }
    if (Repo::contacts()->isBlacklisted($jid, (int) Auth::require()['id'])) {
        ApiResponse::forbidden('Nomor ini ada di blacklist kontak.');
    }

    $text = trim((string) $body['text']);
    if ($text === '') {
        ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
    }
    if (mb_strlen($text) > Schedule::MAX_TEXT_LEN) {
        ApiResponse::validation([
            'fields' => ['text' => 'Pesan maksimal ' . Schedule::MAX_TEXT_LEN . ' karakter.'],
        ]);
    }

    // Waktu boleh ditulis bebas ("besok 09:00", "09/10/2026 14:30", dst).
    $defaultTime = Validate::str($body, 'default_time', '09:00');
    $when = Schedule::parseWhen((string) $body['scheduled_at'], '', null, $defaultTime);
    if ($when === null) {
        ApiResponse::validation([
            'fields' => ['scheduled_at' => 'Waktu kirim tidak valid. '
                . 'Contoh: 09/10/2026 14:30 atau "besok 09:00".'],
        ]);
    }

    $gap = sched_gap($body);
    $phone = Validate::normalizePhone($jid);
    if ($phone === null) {
        ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
    }

    $ids = Repo::schedules()->createBulk([[
        'row'  => 1,
        'ok'   => true,
        'data' => [
            'target_phone' => $phone,
            'target_jid'   => $jid,
            'text'         => $text,
            'scheduled_at' => $when,
        ],
    ]], [
        'device_code'   => $device['device_code'],
        'batch_code'    => '',
        'created_by'    => (int) $user['id'],
        'delay_min_sec' => $gap['min'],
        'delay_max_sec' => $gap['max'],
    ]);

    $row = Repo::schedules()->findById((int) ($ids[0] ?? 0));

    Audit::log('schedule.created', 'scheduled_messages', (string) ($ids[0] ?? ''), [
        'device_code' => $device['device_code'],
        'target_jid'  => $jid,
        'scheduled_at'=> $when,
    ]);

    ApiResponse::ok($row, null, 201);
});

$R->put('/api/v1/schedules/{id}', function (array $p): void {
    $user   = Auth::require();
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['to', 'text', 'scheduled_at', 'delay_min_sec', 'delay_max_sec', 'default_time']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $row = Repo::schedules()->findById((int) $p['id']);
    if ($row === null || !Auth::bolehUbahBaris($user, $row)) {
        ApiResponse::notFound('Jadwal tidak ditemukan.');
    }

    // Yang sudah masuk antrean kirim tidak boleh diubah diam-diam: worker
    // bisa saja sudah mengambilnya, jadi user akan mengira perubahannya
    // berlaku padahal pesan yang terkirim pesan yang lama.
    if ((string) $row['status'] !== ScheduleRepo::OPEN_STATUS) {
        ApiResponse::validation([
            'fields' => ['status' => 'Pesan sudah ' . $row['status']
                . '. Tidak bisa diubah lagi - batalkan saja lalu buat baru.'],
        ]);
    }

    $patch = [];

    if (array_key_exists('to', $body)) {
        $jid = Validate::toJid((string) $body['to']);
    require_once __DIR__ . '/../lib/content_guard.php';
    ContentGuard::enforceOrBlock($user, (string) ($body['text'] ?? ''), 'schedule');
    $totalQuota = RateLimit::checkTotalQuota($user);
    if (!$totalQuota['allowed']) {
        ApiResponse::forbidden($totalQuota['reason']);
    }
        if ($jid === null) {
            ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
        }
        if (Repo::contacts()->isBlacklisted($jid, (int) Auth::require()['id'])) {
            ApiResponse::forbidden('Nomor ini ada di blacklist kontak.');
        }
        $phone = Validate::normalizePhone($jid);
        if ($phone === null) {
            ApiResponse::validation(['fields' => ['to' => 'Nomor tujuan tidak valid.']]);
        }
        $patch['target_phone'] = $phone;
        $patch['target_jid']   = $jid;
    }

    if (array_key_exists('text', $body)) {
        $text = trim((string) $body['text']);
        if ($text === '') {
            ApiResponse::validation(['fields' => ['text' => 'Pesan tidak boleh kosong.']]);
        }
        if (mb_strlen($text) > Schedule::MAX_TEXT_LEN) {
            ApiResponse::validation([
                'fields' => ['text' => 'Pesan maksimal ' . Schedule::MAX_TEXT_LEN . ' karakter.'],
            ]);
        }
        $patch['text'] = $text;
    }

    if (array_key_exists('scheduled_at', $body)) {
        $defaultTime = Validate::str($body, 'default_time', '09:00');
        $when = Schedule::parseWhen((string) $body['scheduled_at'], '', null, $defaultTime);
        if ($when === null) {
            ApiResponse::validation([
                'fields' => ['scheduled_at' => 'Waktu kirim tidak valid. '
                    . 'Contoh: 09/10/2026 14:30 atau "besok 09:00".'],
            ]);
        }
        $patch['scheduled_at'] = $when;
    }

    if (array_key_exists('delay_min_sec', $body) || array_key_exists('delay_max_sec', $body)) {
        $gap = Schedule::gapForUpdate($body, $row);
        $patch['delay_min_sec'] = $gap['min'];
        $patch['delay_max_sec'] = $gap['max'];
    }

    if ($patch === []) {
        ApiResponse::validation(['fields' => ['body' => 'Tidak ada field yang diubah.']]);
    }

    $updated = Repo::schedules()->updatePending((int) $row['id'], $patch);
    if ($updated === null) {
        ApiResponse::validation([
            'fields' => ['status' => 'Pesan sudah tidak bisa diubah.'],
        ]);
    }

    Audit::log('schedule.updated', 'scheduled_messages', (string) $row['id'], $patch);

    ApiResponse::ok($updated);
});

$R->post('/api/v1/schedules/{id}/cancel', function (array $p): void {
    $user = Auth::require();
    $row = Repo::schedules()->findById((int) $p['id']);
    if ($row === null || !Auth::bolehUbahBaris($user, $row)) {
        ApiResponse::notFound('Jadwal tidak ditemukan.');
    }

    $n = Repo::schedules()->cancel((int) $row['id'], 'Dibatalkan dari dashboard');
    if ($n === 0) {
        ApiResponse::validation([
            'fields' => ['status' => 'Pesan sudah ' . $row['status']
                . '. Tidak bisa dibatalkan lagi.'],
        ]);
    }

    Audit::log('schedule.cancelled', 'scheduled_messages', (string) $row['id'], []);

    ApiResponse::ok([
        'id'      => (int) $row['id'],
        'status'  => 'cancelled',
        'message' => 'Jadwal dibatalkan.',
    ]);
});

$R->delete('/api/v1/schedules/{id}', function (array $p): void {
    $user = Auth::require();
    $row = Repo::schedules()->findById((int) $p['id']);
    if ($row === null || !Auth::bolehHapusBaris($user, $row)) {
        ApiResponse::notFound('Jadwal tidak ditemukan.');
    }

    Db::query('DELETE FROM scheduled_messages WHERE id = ?', [(int) $row['id']]);
    Audit::log('schedule.deleted', 'scheduled_messages', (string) $row['id'], []);

    ApiResponse::ok(['message' => 'Jadwal dihapus.']);
});

// ---------------------------------------------------------------------------
// TEMPLATE PESAN
// ---------------------------------------------------------------------------
// Potongan teks yang disimpan lalu dipakai ulang di WA Sender dan WA Schedule.
//
// Semua endpoint zona SESSION: template adalah milik operator, bukan data
// yang dibaca Node.js. Kalau Node boleh DELETE template, satu token bridge
// yang bocor bisa menghapus semua template user.

$R->get('/api/v1/templates', function (array $p): void {
    Auth::require();

    $q = Validate::query();
    Validate::requireDateRange($q);
    $data = Repo::templates()->list([
        'q'         => Validate::str($q, 'q', ''),
        'is_active' => Validate::str($q, 'is_active', ''),
        'from'      => Validate::str($q, 'from', ''),
        'to'        => Validate::str($q, 'to', ''),
        'limit'     => isset($q['limit']) ? Validate::int($q, 'limit', 50) : null,
        'offset'    => Validate::int($q, 'offset', 0),
    ], Auth::require());

    ApiResponse::ok([
        'items' => $data['items'],
        'total' => $data['total'],
    ]);
});

// Daftar ringkas untuk dropdown di halaman kirim. Tanpa `body` supaya tidak
// mengirim seluruh isi template ke browser hanya untuk menampilkan namanya.
$R->get('/api/v1/templates/picker', function (array $p): void {
    Auth::require();

    // Tanpa filter is_active: tombol aktif/nonaktif sudah dihapus dari menu
    // Template Pesan, jadi template yang terlanjur nonaktif tidak bisa
    // diaktifkan lagi - kalau disaring, template itu hilang selamanya.
    $batas = Scope::owned(Auth::require(), 'created_by');
    $sqlPicker = 'SELECT id, name FROM message_templates' . ($batas !== null ? ' WHERE ' . $batas[0] : '') . ' ORDER BY usage_count DESC, name ASC';
    $rows = Db::query($sqlPicker, $batas !== null ? $batas[1] : [])->fetchAll(PDO::FETCH_ASSOC);

    ApiResponse::ok(['items' => array_map(static function (array $r): array {
        return ['id' => (int) $r['id'], 'name' => (string) $r['name']];
    }, $rows)]);
});

$R->get('/api/v1/templates/{id}', function (array $p): void {
    $user = Auth::require();

    $row = Repo::templates()->findById((int) $p['id']);
    if ($row !== null && !Auth::bolehLihatBaris($user, $row)) {
        $row = null;
    }
    if ($row === null) {
        ApiResponse::notFound('Template tidak ditemukan.');
    }

    ApiResponse::ok($row);
});

// Pratinjau: apa yang akan terkirim kalau placeholder diisi.
// Endpoint terpisah supaya halaman bisa menampilkan hasil render tanpa
// menyimpan apa pun - Pratinjau harus tidak mengubah state.
$R->post('/api/v1/templates/preview', function (array $p): void {
    Auth::require();

    $body = Validate::body();
    $errors = Validate::rejectUnknown($body, ['body', 'values'], ['body']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $text = Validate::str($body, 'body', '');
    $check = Template::validateText($text);
    if ($check['error'] !== '') {
        ApiResponse::validation(['fields' => ['body' => $check['error']]]);
    }

    $values = isset($body['values']) && is_array($body['values']) ? $body['values'] : [];

    ApiResponse::ok(Template::preview($check['text'], $values));
});

$R->post('/api/v1/templates', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['name', 'body', 'is_active'], ['name', 'body']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $name = Template::validateName($body['name'] ?? '');
    if ($name['error'] !== '') {
        ApiResponse::validation(['fields' => ['name' => $name['error']]]);
    }

    $text = Template::validateText($body['body'] ?? '');
    if ($text['error'] !== '') {
        ApiResponse::validation(['fields' => ['body' => $text['error']]]);
    }

    // Nama ganda ditolak per akun user (bukan lintas akun).
    if (Repo::templates()->findByName($name['name'], 0, (int) $user['id']) !== null) {
        ApiResponse::validation([
            'fields' => ['name' => 'Sudah ada template dengan nama "' . $name['name'] . '".'],
        ]);
    }

    $row = Repo::templates()->create([
        'name'       => $name['name'],
        'body'       => $text['text'],
        'is_active'  => !isset($body['is_active']) || Validate::bool($body, 'is_active', true),
        'created_by' => (int) $user['id'],
    ]);

    Audit::log('template.created', 'message_templates', (string) $row['id'], [
        'name'         => $row['name'],
        'placeholders' => $row['placeholders'],
    ]);

    // Placeholder tak dikenal dikembalikan di header supaya frontend bisa
    // memberi tahu tanpa gagalkan penyimpanan - template masih berguna,
    // hanya ada satu placeholder yang salah ketik.
    if ($row['unknown'] !== []) {
        header('X-Wagw-Template-Warning: unknown-placeholder: '
            . implode(',', $row['unknown']));
    }

    ApiResponse::ok($row, null, 201);
});

$R->put('/api/v1/templates/{id}', function (array $p): void {
    Auth::require();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['name', 'body', 'is_active']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $id  = (int) $p['id'];
    $row = Repo::templates()->findById($id);
    if ($row !== null && !Auth::bolehUbahBaris(Auth::require(), $row)) {
        $row = null;
    }
    if ($row === null) {
        ApiResponse::notFound('Template tidak ditemukan.');
    }

    $patch = [];

    if (array_key_exists('name', $body)) {
        $name = Template::validateName($body['name']);
        if ($name['error'] !== '') {
            ApiResponse::validation(['fields' => ['name' => $name['error']]]);
        }
        $tplOwnerId = (int) ($row['created_by'] ?? Auth::require()['id']);
        if (Repo::templates()->findByName($name['name'], $id, $tplOwnerId) !== null) {
            ApiResponse::validation([
                'fields' => ['name' => 'Sudah ada template dengan nama "' . $name['name'] . '".'],
            ]);
        }
        $patch['name'] = $name['name'];
    }

    if (array_key_exists('body', $body)) {
        $text = Template::validateText($body['body']);
        if ($text['error'] !== '') {
            ApiResponse::validation(['fields' => ['body' => $text['error']]]);
        }
        $patch['body'] = $text['text'];
    }

    if (array_key_exists('is_active', $body)) {
        $patch['is_active'] = Validate::bool($body, 'is_active', true);
    }

    if ($patch === []) {
        ApiResponse::validation(['fields' => ['body' => 'Tidak ada field yang diubah.']]);
    }

    $updated = Repo::templates()->update($id, $patch);
    Audit::log('template.updated', 'message_templates', (string) $id, $patch);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/templates/{id}', function (array $p): void {
    Auth::require();

    $id  = (int) $p['id'];
    $row = Repo::templates()->findById($id);
    if ($row !== null && !Auth::bolehHapusBaris(Auth::require(), $row)) {
        $row = null;
    }
    if ($row === null) {
        ApiResponse::notFound('Template tidak ditemukan.');
    }

    Repo::templates()->delete($id);
    Audit::log('template.deleted', 'message_templates', (string) $id, [
        'name' => $row['name'],
    ]);

    ApiResponse::ok(['message' => 'Template "' . $row['name'] . '" dihapus.']);
});

// ---------------------------------------------------------------------------
// Helper WA SCHEDULE
// ---------------------------------------------------------------------------

/**
 * Filter daftar dari query string /schedules.
 *
 * @param array<string,mixed> $q
 */
function sched_filters(array $q): array
{
    $out = [
        'limit'  => Validate::limit($q, 50, 200),
        'offset' => max(0, Validate::int($q, 'offset', 0)),
    ];

    foreach (['device_code', 'status', 'batch_code', 'q'] as $f) {
        $v = Validate::str($q, $f, '');
        if ($v !== '') {
            $out[$f] = $v;
        }
    }

    foreach (['date_from', 'date_to'] as $f) {
        $v = Validate::str($q, $f, '');
        if ($v === '') {
            continue;
        }
        if (!Validate::isDate($v)) {
            ApiResponse::validation(['fields' => [$f => 'Format tanggal harus YYYY-MM-DD.']]);
        }
        $out[$f] = $v;
    }

    if (isset($out['status'])
        && !in_array($out['status'], ['pending', 'queued', 'sent', 'failed', 'cancelled'], true)) {
        ApiResponse::validation(['fields' => ['status' => 'Status tidak dikenal.']]);
    }

    return $out;
}

/**
 * Device tujuan jadwal (device_code atau device_id).
 *
 * @param array<string,mixed> $body
 * @return array<string,mixed>
 */
function sched_require_device(array $body, ?array $user = null): array
{
    $device = null;

    if (!empty($body['device_code'])) {
        $device = Repo::devices()->findByCode((string) $body['device_code']);
    } elseif (!empty($body['device_id'])) {
        $device = Repo::devices()->findById($body['device_id']);
    }

    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $currentUser = $user ?? Auth::require();
    if (!Auth::bolehLihatPemilik($currentUser, $device['created_by'] ?? null)) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    return $device;
}

/**
 * Parse body import (rows JSON atau csv mentah) menjadi daftar item.
 *
 * @param array<string,mixed> $body
 * @return array<string,mixed> hasil Schedule::itemsFromCsv/itemsFromRows
 */
function sched_parse(array $body): array
{
    $hasRows  = isset($body['rows']) && is_array($body['rows']);
    $hasCsv   = isset($body['csv']) && is_string($body['csv']) && trim($body['csv']) !== '';
    $hasFile  = isset($body['file_base64']) && is_string($body['file_base64'])
        && trim($body['file_base64']) !== '';

    // Dua-duanya sekaligus = ambigu. Lebih baik menolak supaya user
    // tidak diam-diam mengimport file yang salah.
    //
    // Dipakai operator: `file_base64` = file .xlsx yang dikirim browser apa
    // adanya. `csv` = isi file teks, atau teks yang ditempel. `rows` = sudah
    // di-parse di browser.
    if ($hasRows && $hasCsv) {
        ApiResponse::validation([
            'fields' => ['file' => 'Kirim file sebagai csv ATAU rows, jangan keduanya.'],
        ]);
    }
    if ($hasFile && ($hasRows || $hasCsv)) {
        ApiResponse::validation([
            'fields' => ['file' => 'Kirim file .xlsx ATAU csv ATAU rows, '
                . 'jangan lebih dari satu.'],
        ]);
    }

    if (!$hasRows && !$hasCsv && !$hasFile) {
        ApiResponse::validation([
            'fields' => ['file' => 'Tidak ada data. Unggah file .xlsx, atau '
                . 'kirim csv, atau kirim baris (rows).'],
        ]);
    }

    $defaults = [];
    $dt = Validate::str($body, 'default_time', '');
    if ($dt !== '') {
        $defaults['default_time'] = $dt;
    }

    // --- template pesan -------------------------------------------------
    // Template diselesaikan DI SERVER, bukan dikirim dari browser.
    //
    // Endpoint /templates/picker sengaja hanya mengembalikan id + nama,
    // supaya daftar template tidak ikut meng-download seluruh isi pesan ke
    // browser. Kalau dropdown ini mengambil body-nya dari sisi client,
    // keputusan itu jadi tidak ada artinya.
    $tplIdRaw = Validate::int($body, 'template_id', 0);
    if ($tplIdRaw > 0) {
        $tpl = Repo::templates()->findById($tplIdRaw);
        if ($tpl === null) {
            ApiResponse::validation([
                'fields' => ['template_id' => 'Template pesan tidak ditemukan.'],
            ]);
        }

        // Placeholder butuh nilai PER PENERIMA. Broadcast ke banyak nomor
        // tidak punya data seperti itu, jadi mengisinya dengan kosong
        // menghasilkan kalimat rusak ("Promo:  Special"), dan mengirimnya
        // mentah("{promo}") lebih buruk lagi - pelanggan membaca kurung
        // kurawal. Menolak lebih jujur daripada menebak.
        $adaPlaceholder = Template::placeholders((string) $tpl['body']);
        if (!empty($adaPlaceholder['found'])) {
            ApiResponse::validation([
                'fields' => ['template_id' => 'Template "'
                    . $tpl['name'] . '" punya placeholder: {'
                    . implode('}, {', $adaPlaceholder['found'])
                    . '}. Placeholder butuh data per penerima, dan jadwal '
                    . 'mengirim ke banyak nomor sekaligus. Buat template '
                    . 'tanpa placeholder untuk dikirim lewat WA Schedule.'],
            ]);
        }

        $defaults['message'] = (string) $tpl['body'];
    }

    $msg = Validate::str($body, 'message', '');
    if ($msg !== '') {
        $defaults['message'] = $msg;
    }

    // Tanggal mulai satu kali untuk seluruh file. Kalau ada, kolom
    // tanggal/jam di file jadi OPSIONAL dan jawabannya dihitung dari
    // titik ini memakai jarak antar pesan yang dipilih operator.
    $startRaw = Validate::str($body, 'start_at', '');
    if ($startRaw !== '') {
        $base = Schedule::normalizeBaseTime($startRaw);
        if ($base === null) {
            ApiResponse::validation([
                'fields' => ['start_at' => 'Tanggal mulai tidak valid. '
                    . 'Contoh: 09/10/2026 14:30 atau "besok 09:00".'],
            ]);
        }
        $defaults['start_at'] = $base;
    }

    // Mode strict: base64 yang rusak mengembalikan false, bukan byte acak.
    // Tanpa mode strict, input rusak bisa kebetulan lolos dan Xlsx::read()
    // melaporkan file .xlsx rusak - pesan yang menyalahkan file, padahal
    // file-nya tidak pernah sampai ke sini dalam keadaan utuh.
    $binary = $hasFile
        ? (string) base64_decode((string) $body['file_base64'], true)
        : '';

    $parsed = $hasFile
        ? Schedule::itemsFromXlsx($binary, $defaults)
        : ($hasCsv
            ? Schedule::itemsFromCsv((string) $body['csv'], $defaults)
            : Schedule::itemsFromRows((array) $body['rows'], $defaults));

    return sched_cap($parsed);
}

/**
 * Sebarkan jadwal dari satu tanggal mulai, kalau file tidak punya waktu sendiri.
 *
 * Dua sumber waktu, dan keduanya harus dipercaya dari sumbernya:
 *   - file punya kolom tanggal/jam  -> waktu itu yang dipakai, apa adanya
 *   - file tidak punya, ada start_at -> dihitung dari start_at + gap
 *
 * Kalau gap tidak dipakai di kasus kedua, `delay_min_sec`/`delay_max_sec`
 * hanya jadi angka yang tampil di UI tapi tidak pernah berefek.
 *
 * @param array<string,mixed> $body
 * @param array<string,mixed> $parsed
 * @return array<string,mixed>
 */
function sched_spread(array $body, array $parsed): array
{
    if (!empty($parsed['has_dates'])) {
        return $parsed;
    }

    $base = (string) ($parsed['items'][0]['data']['scheduled_at'] ?? '');
    if ($base === '') {
        // Tidak ada start_at dan tidak ada tanggal -> sudah ditolak di
        // sched_parse(). Kalau sampai sini, jangan menebak.
        return $parsed;
    }

    $gap = sched_gap($body);
    $parsed['items'] = Schedule::applyGap(
        $parsed['items'],
        $base,
        $gap['min'],
        $gap['max']
    );
    $parsed['spread_from'] = $base;

    return $parsed;
}

/**
 * Potong hasil import sesuai batas dari settings.
 *
 * Batas ikut dibaca dari settings (SCHEDULE_MAX_BATCH) supaya operator bisa
 * menurunkan batasnya tanpa menyentuh kode -IMPORT 10.000 baris di VPS
 * kecil akan menyimpan 10.000 baris dan menyendanya semua.
 *
 * @param array<string,mixed> $parsed
 * @return array<string,mixed>
 */
function sched_cap(array $parsed): array
{
    $max = max(1, Settings::getInt('SCHEDULE_MAX_BATCH', Schedule::MAX_BATCH));

    $extra = count($parsed['items']) - $max;
    if ($extra > 0) {
        $parsed['items']    = array_slice($parsed['items'], 0, $max);
        $parsed['overflow'] = $parsed['overflow'] + $extra;
    }

    return $parsed;
}

/**
 * Buang baris yang nomornya ada di blacklist.
 *
 * Dilakukan di server, bukan hanya di preview: nomor bisa saja masuk
 * blacklist SETELAH user melihat preview, dan import tetap harus aman.
 *
 * Baris yang sudah ditolak parser (nomor salah, waktu salah) TIDAK hilang -
 * keduanya dikembalikan bersama supaya user tahu SEMUA baris yang salah,
 * bukan cuma yang lolos ke tahap blacklist.
 *
 * @param array<int,array>     $items     item dari parser
 * @param array<int,array>     $rejected  baris yang sudah ditolak parser
 * @return array{items:array,rejected:array}
 */
function sched_drop_blacklisted(array $items, array $rejected = []): array
{
    $out  = ['items' => [], 'rejected' => array_values($rejected)];
    $seen = [];

    foreach ($items as $item) {
        $jid = (string) ($item['data']['target_jid'] ?? '');

        // Nomor yang sudah dipakai baris sebelumnya dibuang - sah, jangan
        // kirim dua pesan ke orang yang sama dalam satu import.
        //
        // TAPI jangan dibuang diam-diam. Daftar broadcast nyata sering punya
        // nomor dobel; kalau baris hilang tanpa laporan, user mengira semua
        // baris dijadwalkan padahal satu tidak, dan tidak akan pernah
        // mengetahuinya. Dilaporkan sebagai rejected supaya nomornya bisa
        // diperbaiki di Excel.
        if (isset($seen[$jid])) {
            $out['rejected'][] = [
                'row'    => (int) ($item['row'] ?? 0),
                'errors' => ['nomor sama sudah dipakai di baris sebelumnya - '
                             . 'hanya satu pesan per nomor per import'],
            ];
            continue;
        }
        $seen[$jid] = true;

        if ($jid !== '' && Repo::contacts()->isBlacklisted($jid, (int) Auth::require()['id'])) {
            $out['rejected'][] = [
                'row'    => (int) ($item['row'] ?? 0),
                'errors' => ['nomor ada di blacklist kontak'],
            ];
            continue;
        }

        $out['items'][] = $item;
    }

    // Urutkan berdasarkan nomor baris supaya urutannya sama dengan file.
    usort($out['rejected'], static function (array $a, array $b): int {
        return ((int) $a['row']) <=> ((int) $b['row']);
    });

    return $out;
}

/**
 * Jarak antar pesan (detik) dari body, default dari settings.
 *
 * @param array<string,mixed> $body
 * @return array{min:int,max:int}
 */
function sched_gap(array $body): array
{
    return Schedule::resolveGap(
        $body,
        Settings::getInt('SCHEDULE_GAP_MIN_SEC', Schedule::GAP_MIN_DEFAULT),
        Settings::getInt('SCHEDULE_GAP_MAX_SEC', Schedule::GAP_MAX_DEFAULT)
    );
}

/**
 * Urutan preview dan import: parse, spread, tolak kalau file rusak, lalu
 * buang nomor yang ada di blacklist. Dipusatkan di sini supaya dua jalur
 * itu tidak bisa berbeda diam-diam.
 *
 * @return array{parsed: array, checked: array}
 */
function sched_plan(array $body): array
{
    $parsed = sched_spread($body, sched_parse($body));
    if ($parsed['error'] !== '') {
        ApiResponse::validation(['fields' => ['file' => $parsed['error']]]);
    }
    $checked = sched_drop_blacklisted($parsed['items'], $parsed['rejected']);
    return ['parsed' => $parsed, 'checked' => $checked];
}

/**
 * Kode batch untuk satu kali import.
 *
 * Dipakai user untuk membatalkan seluruh isi satu file dengan satu klik,
 * dan muncul di log audit.
 */
function sched_batch_code(): string
{
    return 'b' . date('ymd') . bin2hex(random_bytes(4));
}
