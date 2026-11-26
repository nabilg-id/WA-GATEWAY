<?php
// Rute cadangan dan pemulihan sesi Baileys WhatsApp
// Endpoint:
//   GET  /api/v1/sessions/backups          - daftar file backup
//   POST /api/v1/sessions/backups          - trigger command backup ke VPS
//   GET  /api/v1/sessions/backups/{id}/download - download file backup .zip
//   POST /api/v1/sessions/restore          - upload zip dan trigger command restore

$R->get('/api/v1/sessions/backups', function (array $p): void {
    $user = Auth::require();
    $q = Validate::query();
    $deviceCode = Validate::str($q, 'device_code', '');

    $where = ['1=1'];
    $params = [];
    // Batas data: backup milik user lain tidak ikut tampil.
    $batas = Scope::owned($user, 'created_by');
    if ($batas !== null) {
        $where[] = $batas[0];
        $params = array_merge($params, $batas[1]);
    }
    if ($deviceCode !== '') {
        $where[] = 'device_code = ?';
        $params[] = $deviceCode;
    }

    $w = implode(' AND ', $where);
    $rows = Db::fetchAll(
        "SELECT id, device_code, filename, file_count, created_at, created_by
         FROM session_backups
         WHERE {$w}
         ORDER BY id DESC LIMIT 50",
        $params
    );

    ApiResponse::ok($rows);
});

$R->post('/api/v1/sessions/backups', function (array $p): void {
    Auth::requireAdmin();
    $user = Auth::require();
    $body = Validate::body();
    $deviceCode = Validate::str($body, 'device_code', '');

    if ($deviceCode === '') {
        ApiResponse::validation(['fields' => ['device_code' => 'Pilih device yang ingin dicadangkan.']]);
    }

    $device = Repo::devices()->findByCode($deviceCode);
    if ($device === null || !Auth::canAccessDevice($user, $device)) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $cmdId = Repo::commands()->enqueue($deviceCode, 'backup_session', [
        'requested_by' => 'dashboard_settings',
        'priority'     => 10,
    ]);

    Audit::log('session.backup_requested', 'devices', (string) $device['id'], [
        'device_code' => $deviceCode,
        'command_id'  => $cmdId,
    ]);

    ApiResponse::ok([
        'message'    => 'Permintaan backup telah dikirim ke VPS. Mohon tunggu beberapa detik hingga node memproses.',
        'command_id' => $cmdId,
        'device_code'=> $deviceCode,
    ], null, 202);
});

$R->get('/api/v1/sessions/backups/{id}/download', function (array $p): void {
    Auth::requireSuperAdmin();
    $user = Auth::require();
    $id = (int) $p['id'];

    $backup = Db::fetchOne('SELECT * FROM session_backups WHERE id = ? LIMIT 1', [$id]);
    if ($backup === null || !Auth::canAccessDevice($user, ['created_by' => $backup['created_by']])) {
        ApiResponse::notFound('Berkas backup tidak ditemukan.');
    }

    $bundleGzipBase64 = (string) $backup['bundle_data'];
    $compressed = base64_decode($bundleGzipBase64);
    if ($compressed === false) {
        ApiResponse::fail('Gagal mendekode data cadangan.', 500);
    }

    $jsonStr = gzdecode($compressed);
    if ($jsonStr === false) {
        ApiResponse::fail('Gagal mendekompresi arsip cadangan.', 500);
    }

    $files = json_decode($jsonStr, true);
    if (!is_array($files)) {
        ApiResponse::fail('Struktur data cadangan rusak.', 500);
    }

    // Buat file ZIP sementara di memory / sys_temp_dir
    $tmpFile = tempnam(sys_get_temp_dir(), 'wabackup_');
    if ($tmpFile === false) {
        ApiResponse::fail('Gagal mengalokasikan file temporary di server.', 500);
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tmpFile);
        ApiResponse::fail('Gagal membuat arsip ZIP.', 500);
    }

    foreach ($files as $name => $b64) {
        $content = base64_decode((string) $b64);
        $zip->addFromString((string) $name, $content !== false ? $content : '');
    }
    $zip->close();

    $downloadName = !empty($backup['filename']) ? $backup['filename'] : ($backup['device_code'] . '_backup.zip');

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($tmpFile));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    readfile($tmpFile);
    @unlink($tmpFile);
    exit;
});

$R->post('/api/v1/sessions/restore', function (array $p): void {
    Auth::requireAdmin();
    $user = Auth::require();
    $body = Validate::body();
    $deviceCode = Validate::str($body, 'device_code', '');
    $zipBase64   = Validate::str($body, 'zip_base64', '');

    if ($deviceCode === '') {
        ApiResponse::validation(['fields' => ['device_code' => 'Device tujuan restore wajib dipilih.']]);
    }
    // Restore menimpa sesi WhatsApp device tujuan: device itu harus milik user ini.
    $tujuan = Db::fetchOne('SELECT * FROM devices WHERE device_code = ? AND deleted_at IS NULL LIMIT 1', [$deviceCode]);
    if ($tujuan === null || !Auth::canAccessDevice($user, $tujuan)) {
        ApiResponse::validation(['fields' => ['device_code' => 'Device tujuan tidak dikenal.']]);
    }
    if ($zipBase64 === '') {
        ApiResponse::validation(['fields' => ['zip_file' => 'File ZIP sesi WhatsApp wajib diunggah.']]);
    }

    $device = Repo::devices()->findByCode($deviceCode);
    if ($device === null) {
        ApiResponse::notFound('Device tidak ditemukan.');
    }

    $zipBinary = base64_decode($zipBase64);
    if ($zipBinary === false || strlen($zipBinary) < 10) {
        ApiResponse::validation(['fields' => ['zip_file' => 'Format file ZIP tidak valid.']]);
    }

    $tmpFile = tempnam(sys_get_temp_dir(), 'warestore_');
    if ($tmpFile === false || file_put_contents($tmpFile, $zipBinary) === false) {
        ApiResponse::fail('Gagal memproses file upload di server.', 500);
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpFile) !== true) {
        @unlink($tmpFile);
        ApiResponse::validation(['fields' => ['zip_file' => 'Berkas bukan arsip ZIP yang valid.']]);
    }

    $filesObj = [];
    $hasCreds = false;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat === false) continue;
        $name = basename($stat['name']);
        if ($name === '' || $name === '.' || $name === '..') continue;

        if ($name === 'creds.json') {
            $hasCreds = true;
        }

        $content = $zip->getFromIndex($i);
        if ($content !== false) {
            $filesObj[$name] = base64_encode($content);
        }
    }
    $zip->close();
    @unlink($tmpFile);

    if (empty($filesObj)) {
        ApiResponse::validation(['fields' => ['zip_file' => 'Arsip ZIP kosong.']]);
    }
    if (!$hasCreds) {
        ApiResponse::validation(['fields' => ['zip_file' => 'File ZIP tidak valid: tidak ditemukan berkas creds.json (file inti autentikasi Baileys).']]);
    }

    // Buat gzip base64 bundle
    $json = json_encode($filesObj);
    $gz = gzencode($json, 9);
    if ($gz === false) {
        ApiResponse::fail('Gagal mengompresi payload restore.', 500);
    }

    $bundleGzipBase64 = base64_encode($gz);

    // Enqueue command restore_session
    $cmdId = Repo::commands()->enqueue($deviceCode, 'restore_session', [
        'requested_by' => 'dashboard_settings',
        'bundle'       => $bundleGzipBase64,
        'priority'     => 5,
    ]);

    Audit::log('session.restore_requested', 'devices', (string) $device['id'], [
        'device_code' => $deviceCode,
        'command_id'  => $cmdId,
        'file_count'  => count($filesObj),
    ]);

    ApiResponse::ok([
        'message'     => 'Berkas sesi berhasil diverifikasi. Perintah restore (' . count($filesObj) . ' file) telah diantrikan ke VPS.',
        'command_id'  => $cmdId,
        'device_code' => $deviceCode,
        'file_count'  => count($filesObj),
    ], null, 202);
});

// GET /api/v1/sessions/commands/{id} - Status real-time command backup/restore
$R->get('/api/v1/sessions/commands/{id}', function (array $p): void {
    Auth::require();
    $id = (int) $p['id'];
    $cmd = Db::fetchOne('SELECT id, device_code, command, status, attempts, last_error, created_at, claimed_at, processed_at FROM command_queue WHERE id = ? LIMIT 1', [$id]);
    if ($cmd === null) {
        ApiResponse::notFound('Command tidak ditemukan.');
    }
    ApiResponse::ok($cmd);
});
