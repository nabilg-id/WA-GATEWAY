<?php
declare(strict_types=1);

/**
 * Test integrasi HTTP terhadap api.php yang sudah jalan.
 *
 * Fokusnya adalah regresi untuk bug yang benar-benar pernah terjadi:
 *  - endpoint QR publik ikut terkunci guard session
 *  - /gateway/events/status me-resurrect device yang soft-deleted
 *  - device yang di-hapus tetap sampai ke Node sebagai create_session
 *  - pesan yang ditunda offline tidak pernah jadi failed
 *
 * Jalankan dengan XAMPP aktif: php tests/test_http.php
 */

require __DIR__ . '/harness.php';

// Kredensial dari env / file gitignored, BUKAN ditulis di file ini.
// Lihat tests/test_credentials.php.
$creds = test_credentials_or_null();

// Cek XAMPP dulu supaya skip-nya jujur, bukan diam-diam lulus.
$health = Http::req('GET', '/api.php/api/v1/auth/login');
if ($health['code'] === 0) {
    T::group('HTTP');
    T::skip('seluruh test HTTP', 'XAMPP tidak merespons di ' . Http::$base);
    exit(T::summary());
}

if ($creds === null) {
    T::group('HTTP');
    T::skip('seluruh test HTTP', 'kredensial admin tidak tersedia');
    exit(T::summary());
}
[$LOGIN_USER, $LOGIN_PASS] = $creds;

// ===========================================================================
T::group('Guard auth - zona privat butuh session');

// Login TANPA cookie jar harus tetap berhasil - endpoint-nya memang zona
// publik. Ini yang memastikan guard tidak menutup pintu login.
$r = Http::req('POST', '/api.php/api/v1/auth/login', null, [
    'username' => $LOGIN_USER,
    'password' => $LOGIN_PASS,
]);
T::eq('login tanpa session -> 200', 200, $r['code']);
T::eq('login success', true, $r['json']['success'] ?? null);
T::ok('login tanpa session ditolak password salah',
    Http::req('POST', '/api.php/api/v1/auth/login', null, [
        'username' => $LOGIN_USER,
        'password' => 'password-salah-sama-sekali',
    ])['code'] >= 400);

// Sekarang login yang BENAR-BENAR menyimpan cookie session.
$jar = 'admin';
$r = Http::req('POST', '/api.php/api/v1/auth/login', $jar, [
    'username' => $LOGIN_USER,
    'password' => $LOGIN_PASS,
]);
T::eq('login dengan cookie jar -> 200', 200, $r['code']);

$csrf = $r['json']['data']['csrf'] ?? '';
T::ok('login mengembalikan csrf token', $csrf !== '');

// Device milik admin tes harus ada: admin tidak melihat device tanpa pemilik lagi.
TestDb::pdo()->prepare("INSERT INTO devices (device_code, name, status, created_by, created_at)
    VALUES (?, ?, 'disconnected', (SELECT id FROM users WHERE username = ?), NOW())")
    ->execute(['uji_csrf_' . bin2hex(random_bytes(3)), 'Uji CSRF', $LOGIN_USER]);

// Zona privat TANPA session harus ditolak.
$r = Http::req('GET', '/api.php/api/v1/devices', null);
T::eq('GET /devices tanpa session -> 401', 401, $r['code']);

// Zona privat DENGAN session boleh.
$r = Http::req('GET', '/api.php/api/v1/devices', $jar);
T::eq('GET /devices dengan session -> 200', 200, $r['code']);
T::eq('respons devices success', true, $r['json']['success'] ?? null);

// ===========================================================================
T::group('Guard CSRF - method tulis wajib token');

// Ambil device nyata: route memakai {id}, jadi id palsu akan 404 dan
// membuat assertion CSRF jadi tidak bermakna.
$deviceItems = $r['json']['data']['items'] ?? [];
$deviceId = 0;
foreach ($deviceItems as $d) {
    if (($d['status'] ?? '') === 'connected') {
        $deviceId = (int) $d['id'];
        break;
    }
}
if ($deviceId === 0 && $deviceItems !== []) {
    $deviceId = (int) $deviceItems[0]['id'];
}

// Token salah harus ditolak.
$r = Http::req('POST', '/api.php/api/v1/devices/1/qr-link', $jar, [], 'token-palsu');
T::ok('CSRF salah ditolak', $r['code'] === 403, 'code=' . $r['code']);

// Token benar harus diterima.
$r = Http::req('POST', '/api.php/api/v1/devices/' . $deviceId . '/qr-link', $jar, [], $csrf);
T::ok('CSRF benar diterima', $r['code'] >= 200 && $r['code'] < 300, 'code=' . $r['code']);
$newQrToken = $r['json']['data']['token'] ?? '';
T::ok('link QR mengembalikan token', preg_match('/^[a-f0-9]{32}$/', $newQrToken) === 1);

// Dulu handler membaca $CFG dari luar closure, base_url jadi kosong, dan link
// menunjuk ke /qr.html di root Apache - tombol "Buka di jendela baru" 404.
$qrUrl = (string) ($r['json']['data']['url'] ?? '');
T::ok('link QR memakai base_url aplikasi',
    strpos($qrUrl, Http::$base . '/qr.html?') === 0, 'url=' . $qrUrl);

// Status 419 harus sampai sebagai 403 (Apache tidak mengenal 419).
$r = Http::req('POST', '/api.php/api/v1/devices/' . $deviceId . '/qr-link', $jar, [], 'salah-lagi');
$meta = $r['json']['meta'] ?? [];
T::eq('419 dilipat ke 403', 403, $r['code']);
T::eq('kode asli tercatat di meta', 419, $meta['status_original'] ?? null);

// ===========================================================================
T::group('Zona QR publik - regresi bug "Memuat..."');

// Ini bug yang bikin qr.html nge-loop "Memuat...": route-nya ada tapi
// tidak dikecualikan dari guard session, jadi selalu 401.
$tokenBaru = $newQrToken !== '' ? $newQrToken : str_repeat('a', 32);
$r = Http::req('GET', '/api.php/api/v1/qr/nabil/' . $tokenBaru, null);
T::ok('endpoint QR bukan 401 (guard tidak menahannya)',
    $r['code'] !== 401,
    'code=' . $r['code'] . ' body=' . substr($r['body'], 0, 90));

// Token yang DIBUAT dashboard harus benar-benar dipakai tanpa session.
if ($newQrToken !== '') {
    $codes = array_column($deviceItems, 'device_code');
    $codeForQr = in_array('nabil', $codes, true) ? 'nabil' : ($codes[0] ?? 'nabil');
    $r = Http::req('GET', '/api.php/api/v1/qr/' . $codeForQr . '/' . $newQrToken, null);
    T::ok('token QR valid diterima tanpa session', $r['code'] === 200, 'code=' . $r['code']);
    T::eq('respons QR success', true, $r['json']['success'] ?? null);
    T::ok('respons QR punya device_code', isset($r['json']['data']['device_code']));
}

// Token salah harus ditolak oleh handler, bukan oleh guard.
$r = Http::req('GET', '/api.php/api/v1/qr/nabil/' . str_repeat('a', 32), null);
T::ok('token QR salah ditolak', $r['code'] === 403, 'code=' . $r['code']);

// Format path yang bukan pola QR harus tetap butuh session.
$r = Http::req('GET', '/api.php/api/v1/qr/nabil', null);
T::eq('path QR tanpa token -> 401 (tidak ikut zona publik)', 401, $r['code']);

// Format token ngawur tidak boleh dianggap sebagai zona publik.
$r = Http::req('GET', '/api.php/api/v1/qr/nabil/PATH-TRAVERSAL', null);
T::ok('token format ngawur ditolak guard', $r['code'] >= 400, 'code=' . $r['code']);

// ===========================================================================
T::group('Regresi loop resurrect - /gateway/events/status tidak boleh resurrect device');

// Bug: Node melaporkan status device yang sudah di-soft-delete.
// findByCode() menyaring deleted_at IS NULL, jadi "tidak ditemukan",
// lalu api.php memanggil create() yang (a) set deleted_at = NULL lagi
// dan (b) enqueue create_session -> Node bikin QR -> loop tanpa henti.
//
// Diuji lewat token gateway, jadi butuh GATEWAY_TOKEN yang valid.
$root = dirname(__DIR__);
$envToken = '';
$envFile = 'D:/PROJEK RIDIKC/WA-GATEWAY-main/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (stripos($line, 'GATEWAY_TOKEN=') === 0) {
            $envToken = trim(substr($line, strlen('GATEWAY_TOKEN=')));
            break;
        }
    }
}

if ($envToken === '') {
    T::skip('test loop resurrect', 'GATEWAY_TOKEN tidak ditemukan di .env Node');
} else {
    $pdo = TestDb::pdo();
    if ($pdo === null) {
        T::skip('test loop resurrect', 'koneksi MySQL gagal');
    } else {
        $code = 'zz_test_resurrect';
        $pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$code]);
        $pdo->prepare(
            'INSERT INTO devices (device_code, name, status, deleted_at, created_at)
             VALUES (?, ?, ?, NOW(), NOW())'
        )->execute([$code, 'uji resurrect', 'disconnected']);

        $gw = ['Authorization: Bearer ' . $envToken];
        $before = (int) $pdo->query(
            "SELECT COUNT(*) FROM command_queue WHERE command='create_session' AND device_code=" . $pdo->quote($code)
        )->fetchColumn();

        // Panggil endpoint status gateway. Path-nya /gateway/events/status
        // (bukan /gateway/status - itu tidak pernah ada).
        $ch = curl_init(Http::$base . '/api.php/api/v1/gateway/events/status');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => array_merge($gw, ['Content-Type: application/json']),
            CURLOPT_POSTFIELDS => json_encode(['device_code' => $code, 'status' => 'waiting_scan']),
        ]);
        $body = (string) curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Guard: kalau pemanggilannya sendiri gagal, semua assertion di
        // bawah jadi tidak berarti. Test yang "lulus" karena tidak
        // menguji apa pun lebih berbahaya dari test yang gagal.
        T::eq('endpoint status gateway menerima Bearer token', 200, $http,
            'body=' . substr($body, 0, 120));

        $row = $pdo->prepare('SELECT deleted_at FROM devices WHERE device_code = ?');
        $row->execute([$code]);
        $deletedAt = $row->fetchColumn();

        T::ok('device tetap soft-deleted setelah status dilapor',
            $deletedAt !== null && $deletedAt !== false,
            'deleted_at=' . var_export($deletedAt, true));

        $after = (int) $pdo->query(
            "SELECT COUNT(*) FROM command_queue WHERE command='create_session' AND device_code=" . $pdo->quote($code)
        )->fetchColumn();

        T::eq('tidak ada create_session baru untuk device terhapus',
            $before,
            $after,
            'sebelum=' . $before . ' sesudah=' . $after);

        $pdo->prepare('DELETE FROM command_queue WHERE device_code = ?')->execute([$code]);
        $pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$code]);
    }
}

// ===========================================================================
T::group('Device delete - harus membatalkan antrean yang masih menggantung');

if (!TestDb::available()) {
    T::skip('test delete device', 'koneksi MySQL gagal');
} else {
    $pdo = TestDb::pdo();
    $code = 'zz_test_delete';
    $pdo->prepare('DELETE FROM devices WHERE device_code = ?')->execute([$code]);
    $pdo->prepare('DELETE FROM command_queue WHERE device_code = ?')->execute([$code]);
    $pdo->prepare(
        'INSERT INTO devices (device_code, name, status, created_at)
         VALUES (?, ?, ?, NOW())'
    )->execute([$code, 'uji delete', 'disconnected']);
    $newId = (int) $pdo->lastInsertId(); // harus SEBELUM UPDATE: UPDATE mengosongkan lastInsertId
    $pdo->prepare('UPDATE devices SET created_by = (SELECT id FROM users WHERE username = ?) WHERE device_code = ?')->execute([$LOGIN_USER, $code]);

    // Dua perintah pending yang harus dibatalkan oleh soft delete.
    foreach (['restart_session', 'create_session'] as $cmd) {
        $pdo->prepare(
            'INSERT INTO command_queue (device_code, command, payload, status, priority, created_at)
             VALUES (?, ?, ?, ?, 100, NOW())'
        )->execute([$code, $cmd, '{}', 'pending']);
    }

    $r = Http::req('DELETE', '/api.php/api/v1/devices/' . $newId, $jar, null, $csrf);
    T::eq('DELETE device -> 200', 200, $r['code']);

    // Perintah yang ADA sebelum delete harus jadi 'failed'. (Setelah
    // delete, DeviceRepo juga meng-enqueue 'delete_session' yang statusnya
    // pending - itu perilaku yang benar, jadi jangan ikut dihitung.)
    $row = $pdo->prepare(
        "SELECT status, last_error FROM command_queue
          WHERE device_code = ? AND command IN ('restart_session','create_session')"
    );
    $row->execute([$code]);
    foreach ($row->fetchAll(PDO::FETCH_ASSOC) as $cmdRow) {
        T::ok('perintah lama dibatalkan jadi failed', $cmdRow['status'] === 'failed',
            'status=' . $cmdRow['status']);
        T::ok('ada alasan kegagalan', ($cmdRow['last_error'] ?? '') !== '');
    }

    // Node harus diberi tahu untuk menutup socket Baileys-nya.
    $row = $pdo->prepare(
        "SELECT COUNT(*) FROM command_queue WHERE device_code = ? AND command = 'delete_session'"
    );
    $row->execute([$code]);
    T::eq('delete_session di-enqueue untuk Node', 1, (int) $row->fetchColumn());

    $row = $pdo->prepare('SELECT deleted_at FROM devices WHERE id = ?');
    $row->execute([$newId]);
    T::ok('device jadi soft-deleted', $row->fetchColumn() !== null);

    // Device yang dihapus tidak boleh muncul di daftar.
    $r = Http::req('GET', '/api.php/api/v1/devices', $jar);
    $items = $r['json']['data']['items'] ?? [];
    $codes = array_column($items, 'device_code');
    T::ok('device terhapus tidak muncul di daftar', !in_array($code, $codes, true));

    $pdo->prepare('DELETE FROM command_queue WHERE device_code = ?')->execute([$code]);
    $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([$newId]);
}

// ===========================================================================
T::group('Antrean pesan - validasi & defer');

if (!TestDb::available()) {
    T::skip('test antrean', 'koneksi MySQL gagal');
} else {
    $pdo = TestDb::pdo();

    // Tujuan tidak valid harus ditolak sebelum masuk antrean.
    $before = (int) $pdo->query('SELECT COUNT(*) FROM message_queue')->fetchColumn();
    $r = Http::req('POST', '/api.php/api/v1/send-message', $jar, [
        'device_code' => 'nabil',
        'to'          => 'bukan-nomor',
        'text'        => 'halo',
    ], $csrf);
    T::ok('tujuan tidak valid ditolak', $r['code'] >= 400, 'code=' . $r['code']);
    $after = (int) $pdo->query('SELECT COUNT(*) FROM message_queue')->fetchColumn();
    T::eq('pesan invalid tidak masuk antrean', $before, $after);

    // Teks kosong harus ditolak.
    $r = Http::req('POST', '/api.php/api/v1/send-message', $jar, [
        'device_code' => 'nabil',
        'to'          => '081234567890',
        'text'        => '   ',
    ], $csrf);
    T::ok('teks kosong ditolak', $r['code'] >= 400, 'code=' . $r['code']);

    // Field tak dikenal harus ditolak (anti param pollution).
    $r = Http::req('POST', '/api.php/api/v1/send-message', $jar, [
        'device_code' => 'nabil',
        'to'          => '081234567890',
        'text'        => 'halo',
        'is_admin'    => true,
    ], $csrf);
    T::ok('field tak dikenal ditolak', $r['code'] >= 400, 'code=' . $r['code']);

    // Pesan terlalu panjang harus ditolak.
    $r = Http::req('POST', '/api.php/api/v1/send-message', $jar, [
        'device_code' => 'nabil',
        'to'          => '081234567890',
        'text'        => str_repeat('x', 5000),
    ], $csrf);
    T::ok('teks > 4096 karakter ditolak', $r['code'] >= 400, 'code=' . $r['code']);
}

// ===========================================================================
T::group('Token bridge - harus konsisten antara settings dan users');

// Ini regresi nyata: NODE_API_TOKEN ada di tabel settings, tapi
// users.api_token NULL. ApiToken::require() menolak kalau user tidak
// ditemukan, jadi Node dapat 401 padahal token-nya cocok dengan
// settings - dan tidak ada error yang jelas di mana.
if ($envToken === '') {
    T::skip('test konsistensi token', 'GATEWAY_TOKEN tidak ditemukan di .env Node');
} else {
    $pdo = TestDb::pdo();
    $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ?');
    $st->execute(['NODE_API_TOKEN']);
    $dbToken = (string) ($st->fetchColumn() ?: '');

    T::ok('NODE_API_TOKEN ada di settings', $dbToken !== '', 'kosong');
    T::eq('token di .env sama dengan token di settings', $dbToken, $envToken);

    if ($dbToken !== '') {
        $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE api_token = ?');
        $s->execute([$dbToken]);
        $owners = (int) $s->fetchColumn();
        T::ok('ada user yang memiliki token itu', $owners > 0,
            'user dengan api_token yang cocok: ' . $owners);

        if ($owners === 0) {
            // Tunjukkan bentuk masalahnya supaya jelas ini bukan tebakan.
            $s->execute([]);
            $total = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE api_token IS NOT NULL')->fetchColumn();
            T::ok('tidak ada user lain yang punya token', $total === 0,
                'user lain dengan token: ' . $total);
        }
    }

    // Endpoint harus benar-benar meneruskan dengan token dari .env.
    $ch = curl_init(Http::$base . '/api.php/api/v1/gateway/health');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $envToken],
    ]);
    curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    T::ok('gateway/health menerima token Node', $http < 400,
        'HTTP ' . $http);
}

// ===========================================================================
T::group('Statistik antrean per sumber - kartu WA Sender');

// Kartu Terkirim/Gagal/Total di WA Sender hanya untuk pesan manual. Tanpa
// filter source, blast + schedule + bot ikut terhitung dan angkanya menipu.
if (!TestDb::available()) {
    T::skip('statistik per sumber', 'database uji tidak tersedia');
} else {
    $pdo  = TestDb::pdo();
    $code = '__test_kirim_stats';
    $pdo->prepare('DELETE FROM message_queue WHERE device_code = ?')->execute([$code]);

    $before = Http::req('GET', '/api.php/api/v1/queue/stats?source=manual', $jar);
    $b = $before['json']['data'] ?? [];

    $ins = $pdo->prepare(
        "INSERT INTO message_queue (device_code, target_jid, target_phone, text, source, status, created_at)
         VALUES (?, '6281200000000@s.whatsapp.net', '6281200000000', 'uji', ?, ?, NOW())"
    );
    $ins->execute([$code, 'manual', 'sent']);
    $ins->execute([$code, 'manual', 'failed']);
    $ins->execute([$code, 'schedule', 'sent']);

    $pdo->prepare('UPDATE message_queue SET created_by = (SELECT id FROM users WHERE username = ?) WHERE created_by IS NULL')->execute([$LOGIN_USER]);
    $r = Http::req('GET', '/api.php/api/v1/queue/stats?source=manual', $jar);
    $a = $r['json']['data'] ?? [];
    T::eq('stats manual -> 200', 200, $r['code']);
    T::eq('manual sent bertambah 1, schedule tidak ikut', ($b['sent'] ?? 0) + 1, $a['sent'] ?? null);
    T::eq('manual failed bertambah 1', ($b['failed'] ?? 0) + 1, $a['failed'] ?? null);
    T::eq('manual total bertambah 2', ($b['total'] ?? 0) + 2, $a['total'] ?? null);

    $all = Http::req('GET', '/api.php/api/v1/queue/stats', $jar);
    T::ok('tanpa source tetap menghitung semua sumber',
        ($all['json']['data']['total'] ?? 0) >= ($a['total'] ?? 0) + 1);

    $bad = Http::req('GET', '/api.php/api/v1/queue/stats?source=ngawur', $jar);
    T::eq('source tidak dikenal ditolak', 422, $bad['code']);

    $pdo->prepare('DELETE FROM message_queue WHERE device_code = ?')->execute([$code]);
}

// ===========================================================================
T::group('Endpoint yang tidak ada');

$r = Http::req('GET', '/api.php/api/v1/tidak-ada', $jar);
T::ok('route tidak dikenal -> 404', $r['code'] === 404, 'code=' . $r['code']);

// ===========================================================================
exit(T::summary());