<?php
// Rute messages. Riwayat pesan: daftar, statistik, export, hapus.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== RIWAYAT / MESSAGES =================================

$R->get('/api/v1/messages', function (array $p): void {
    $q = Validate::query();
    Validate::requireDateRange($q);
    ApiResponse::ok(Repo::messages()->list($q, Auth::require()));
});

$R->get('/api/v1/messages/stats', function (array $p): void {
    ApiResponse::ok(Repo::messages()->stats(Validate::query(), Auth::require()));
});

// Daftar percakapan untuk tampilan chat di Riwayat. Isi satu percakapan
// tetap diambil lewat /messages?chat_jid=... yang sudah ada.
$R->get('/api/v1/conversations', function (array $p): void {
    ApiResponse::ok(Repo::messages()->conversations(Validate::query(), Auth::require()));
});

$R->get('/api/v1/messages/export', function (array $p): void {
    $xlsx = Repo::messages()->exportXlsx(Validate::query(), Auth::require());
    Audit::log('messages.exported', 'messages', null, []);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="riwayat-' . date('Ymd-His') . '.xlsx"');
    echo $xlsx;
    exit;
});

// Method-nya POST, bukan DELETE, karena frontend memanggilnya lewat
// Api.post('/messages/bulk') di js/core/api.js. Selama backend daftar
// DELETE, tombol "Hapus" di halaman Riwayat selalu dibalas 405.
$R->post('/api/v1/messages/bulk', function (array $p): void {
    $user = Auth::requireAdmin();
    $body = Validate::body();

    $errors = Validate::rejectUnknown($body, ['device_id', 'date_to', 'before'], []);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $q = [];
    if (isset($body['device_id']) && $body['device_id'] !== '') {
        $devId = (int) $body['device_id'];
        if ($devId <= 0) {
            ApiResponse::validation(['fields' => ['device_id' => 'Device ID tidak valid.']]);
        }
        $device = Repo::devices()->findById($devId);
        if ($device === null || !Auth::canAccessDevice($user, $device)) {
            ApiResponse::notFound('Device tidak ditemukan.');
        }
        $q['device_id'] = $devId;
    }
    foreach (['date_to', 'before'] as $f) {
        if (isset($body[$f]) && $body[$f] !== '') {
            $val = (string) $body[$f];
            if (!Validate::isDate($val)) {
                ApiResponse::validation(['fields' => [$f => 'Format tanggal harus YYYY-MM-DD.']]);
            }
            $q[$f] = $val;
        }
    }

    // Tanpa filter, bulkDelete() akan menolak sendiri - tapi lebih baik
    // ditolak di sini dengan pesan yang jelas, sebelum menyentuh DB.
    if (empty($q)) {
        ApiResponse::validation([
            'fields' => ['filter' => 'Pilih device atau rentang tanggal lebih dulu. '
                . 'Menghapus seluruh riwayat tanpa filter ditolak.'],
        ]);
    }

    $deleted = Repo::messages()->bulkDelete($q, $user);
    Audit::log('messages.bulk_deleted', 'messages', null, [
        'filters' => $q,
        'deleted' => $deleted,
    ]);

    ApiResponse::ok(['deleted' => $deleted]);
});
