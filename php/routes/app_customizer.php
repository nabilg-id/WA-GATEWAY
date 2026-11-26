<?php
declare(strict_types=1);

/**
 * Rute App Customizer (Banner & Icon Kustom Mobile App).
 * Dipanggil dari api.php lewat require; memakai $R dari sana.
 */

// Helper function untuk membaca konfigurasi customizer
function getAppCustomizerConfig(): array {
    $rows = Db::query('SELECT config_key, config_value FROM app_customizer');
    $map = [];
    foreach ($rows as $r) {
        $map[$r['config_key']] = $r['config_value'];
    }

    $bannerUrl = !empty($map['home_banner']) ? (string)$map['home_banner'] : null;
    $menus = [];
    if (!empty($map['home_menus'])) {
        $decoded = json_decode((string)$map['home_menus'], true);
        if (is_array($decoded)) {
            $menus = $decoded;
        }
    }

    return [
        'banner_url' => $bannerUrl,
        'menus'      => $menus,
        'update'     => [
            'enabled'        => ($map['app_update_enabled'] ?? '0') === '1',
            'latest_version' => (string)($map['app_latest_version'] ?? '1.0.0'),
            'min_version'    => (string)($map['app_min_version'] ?? '1.0.0'),
            'update_url'     => (string)($map['app_update_url'] ?? ''),
            'title'          => (string)($map['app_update_title'] ?? 'Pembaruan Aplikasi Tersedia'),
            'title_id'       => (string)($map['app_update_title_id'] ?? ($map['app_update_title'] ?? 'Pembaruan Aplikasi Tersedia')),
            'title_en'       => (string)($map['app_update_title_en'] ?? ''),
            'notes'          => (string)($map['app_update_notes'] ?? ''),
            'notes_id'       => (string)($map['app_update_notes_id'] ?? ($map['app_update_notes'] ?? '')),
            'notes_en'       => (string)($map['app_update_notes_en'] ?? ''),
        ],
        'announcement' => [
            'enabled'      => ($map['popup_enabled'] ?? '0') === '1',
            'id'           => (string)($map['popup_id'] ?? 'ann_init'),
            'image_url'    => !empty($map['popup_image']) ? (string)$map['popup_image'] : null,
            'title'        => (string)($map['popup_title'] ?? ''),
            'title_id'     => (string)($map['popup_title_id'] ?? ($map['popup_title'] ?? '')),
            'title_en'     => (string)($map['popup_title_en'] ?? ''),
            'message'      => (string)($map['popup_message'] ?? ''),
            'message_id'   => (string)($map['popup_message_id'] ?? ($map['popup_message'] ?? '')),
            'message_en'   => (string)($map['popup_message_en'] ?? ''),
            'btn_text'     => (string)($map['popup_btn_text'] ?? 'Lihat Info'),
            'btn_text_id'  => (string)($map['popup_btn_text_id'] ?? ($map['popup_btn_text'] ?? 'Lihat Info')),
            'btn_text_en'  => (string)($map['popup_btn_text_en'] ?? ''),
            'btn_url'      => (string)($map['popup_btn_url'] ?? ''),
        ],
        'maintenance' => [
            'enabled'     => ($map['maintenance_enabled'] ?? '0') === '1',
            'title'       => (string)($map['maintenance_title'] ?? ''),
            'title_id'    => (string)($map['maintenance_title_id'] ?? ($map['maintenance_title'] ?? '')),
            'title_en'    => (string)($map['maintenance_title_en'] ?? ''),
            'message'     => (string)($map['maintenance_message'] ?? ''),
            'message_id'  => (string)($map['maintenance_message_id'] ?? ($map['maintenance_message'] ?? '')),
            'message_en'  => (string)($map['maintenance_message_en'] ?? ''),
            'until'       => (string)($map['maintenance_until'] ?? ''),
            'contact_url' => (string)($map['maintenance_contact_url'] ?? ''),
            'changelog'   => (string)($map['maintenance_changelog'] ?? ''),
        ],
        'onboarding_custom' => [
            'register_banner' => [
                'enabled'  => ($map['reg_banner_enabled'] ?? '0') === '1',
                'title_id' => (string)($map['reg_banner_title_id'] ?? ''),
                'title_en' => (string)($map['reg_banner_title_en'] ?? ''),
                'desc_id'  => (string)($map['reg_banner_desc_id'] ?? ''),
                'desc_en'  => (string)($map['reg_banner_desc_en'] ?? ''),
            ],
            'onboarding' => [
                'title_id' => (string)($map['onboarding_title_id'] ?? ''),
                'title_en' => (string)($map['onboarding_title_en'] ?? ''),
                'desc_id'  => (string)($map['onboarding_desc_id'] ?? ''),
                'desc_en'  => (string)($map['onboarding_desc_en'] ?? ''),
            ],
        ],
    ];
}

// Helper function untuk menyimpan konfigurasi customizer
function setAppCustomizerConfig(string $key, ?string $value, int $userId): void {
    Db::query(
        'INSERT INTO app_customizer (config_key, config_value, updated_by, updated_at)
         VALUES (:key, :val, :uid, NOW())
         ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_by = VALUES(updated_by), updated_at = NOW()',
        [':key' => $key, ':val' => $value, ':uid' => $userId]
    );
}

// 1. GET /api/v1/app/customizer - Publik / Mobile App & Admin
$R->get('/api/v1/app/customizer', function (array $p): void {
    $data = getAppCustomizerConfig();
    ApiResponse::ok($data);
});

// 2. POST /api/v1/app/customizer/banner - Superadmin Only (Upload Banner)
$R->post('/api/v1/app/customizer/banner', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah tampilan mobile app.');
    }
    Auth::requireCsrf();

    if (empty($_FILES['banner']) || !is_uploaded_file($_FILES['banner']['tmp_name'])) {
        ApiResponse::badRequest('File banner tidak ditemukan.');
    }

    $file = $_FILES['banner'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        ApiResponse::badRequest('Gagal mengunggah file banner.');
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        ApiResponse::badRequest('Ukuran banner maksimal 5MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowed[$mime])) {
        ApiResponse::badRequest('Format gambar harus JPG, PNG, atau WEBP.');
    }

    $ext = $allowed[$mime];
    $uploadDir = __DIR__ . '/../uploads/banners';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $filename = 'banner_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        ApiResponse::fail('Gagal menyimpan file banner.', 500);
    }

    $publicUrl = 'uploads/banners/' . $filename;

    setAppCustomizerConfig('home_banner', $publicUrl, (int)$user['id']);
    Audit::log('app_customizer.banner_updated', 'app_customizer', 'home_banner', ['banner_url' => $publicUrl]);

    ApiResponse::ok([
        'message'    => 'Banner berhasil diperbarui.',
        'banner_url' => $publicUrl,
    ]);
});

// 3. DELETE /api/v1/app/customizer/banner - Superadmin Only (Hapus Banner / Reset ke Default)
$R->delete('/api/v1/app/customizer/banner', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah tampilan mobile app.');
    }
    Auth::requireCsrf();

    setAppCustomizerConfig('home_banner', null, (int)$user['id']);
    Audit::log('app_customizer.banner_reset', 'app_customizer', 'home_banner', []);

    ApiResponse::ok([
        'message' => 'Banner berhasil dikembalikan ke tampilan default.',
    ]);
});

// 4. POST /api/v1/app/customizer/menu - Superadmin Only (Update / Upload Icon Menu)
$R->post('/api/v1/app/customizer/menu', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah tampilan mobile app.');
    }
    Auth::requireCsrf();

    $route = trim((string)($_POST['route'] ?? ''));
    if ($route === '') {
        ApiResponse::badRequest('Route menu wajib diisi.');
    }

    $title = isset($_POST['title']) ? trim((string)$_POST['title']) : null;
    $color = isset($_POST['color']) ? trim((string)$_POST['color']) : null;

    $publicIconUrl = null;

    if (!empty($_FILES['icon']) && is_uploaded_file($_FILES['icon']['tmp_name'])) {
        $file = $_FILES['icon'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            ApiResponse::badRequest('Gagal mengunggah icon.');
        }

        if ($file['size'] > 2 * 1024 * 1024) {
            ApiResponse::badRequest('Ukuran icon maksimal 2MB.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowed = [
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
        ];

        if (!isset($allowed[$mime])) {
            ApiResponse::badRequest('Format icon harus PNG, WEBP, atau JPG (disarankan PNG transparan).');
        }

        $ext = $allowed[$mime];
        $uploadDir = __DIR__ . '/../uploads/icons';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $cleanRoute = preg_replace('/[^a-zA-Z0-9_-]/', '', str_replace('/', '_', $route));
        $filename = 'icon_' . $cleanRoute . '_' . time() . '.' . $ext;
        $targetPath = $uploadDir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            ApiResponse::fail('Gagal menyimpan file icon.', 500);
        }

        $publicIconUrl = 'uploads/icons/' . $filename;
    }

    $config = getAppCustomizerConfig();
    $menus = $config['menus'];

    $found = false;
    foreach ($menus as &$m) {
        if (($m['route'] ?? '') === $route) {
            if ($title !== null && $title !== '') $m['title'] = $title;
            if ($color !== null && $color !== '') $m['color'] = $color;
            if ($publicIconUrl !== null) $m['icon_url'] = $publicIconUrl;
            $found = true;
            break;
        }
    }
    unset($m);

    if (!$found) {
        $newMenu = ['route' => $route];
        if ($title !== null && $title !== '') $newMenu['title'] = $title;
        if ($color !== null && $color !== '') $newMenu['color'] = $color;
        if ($publicIconUrl !== null) $newMenu['icon_url'] = $publicIconUrl;
        $menus[] = $newMenu;
    }

    $jsonMenus = json_encode($menus, JSON_UNESCAPED_SLASHES);

    setAppCustomizerConfig('home_menus', $jsonMenus, (int)$user['id']);
    Audit::log('app_customizer.menu_updated', 'app_customizer', $route, ['menus' => $menus]);

    ApiResponse::ok([
        'message' => 'Konfigurasi menu berhasil diperbarui.',
        'menus'   => $menus,
    ]);
});

// 5. POST /api/v1/app/customizer/menu/reset - Superadmin Only (Reset Icon Menu ke Default)
$R->post('/api/v1/app/customizer/menu/reset', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah tampilan mobile app.');
    }
    Auth::requireCsrf();

    $body = Validate::body();
    $route = trim((string)($body['route'] ?? ''));

    $config = getAppCustomizerConfig();
    $menus = $config['menus'];

    if ($route !== '') {
        $filtered = [];
        foreach ($menus as $m) {
            if (($m['route'] ?? '') !== $route) {
                $filtered[] = $m;
            }
        }
        $menus = $filtered;
    } else {
        $menus = [];
    }

    $jsonMenus = json_encode($menus, JSON_UNESCAPED_SLASHES);

    setAppCustomizerConfig('home_menus', $jsonMenus, (int)$user['id']);
    Audit::log('app_customizer.menu_reset', 'app_customizer', $route ?: 'all', []);

    ApiResponse::ok([
        'message' => 'Icon menu berhasil dikembalikan ke default.',
        'menus'   => $menus,
    ]);
});

// 6. POST /api/v1/app/customizer/version - Superadmin Only (Simpan Pengaturan Force/Soft Update)
$R->post('/api/v1/app/customizer/version', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah pengaturan update mobile app.');
    }
    Auth::requireCsrf();

    $body = Validate::body();
    $enabled = !empty($body['enabled']) ? '1' : '0';
    $latestVersion = trim((string)($body['latest_version'] ?? '1.0.0'));
    $minVersion = trim((string)($body['min_version'] ?? '1.0.0'));
    $updateUrl = trim((string)($body['update_url'] ?? ''));

    $titleId = trim((string)($body['title_id'] ?? ($body['title'] ?? 'Pembaruan Aplikasi Tersedia')));
    $titleEn = trim((string)($body['title_en'] ?? ''));
    $title   = $titleId !== '' ? $titleId : 'Pembaruan Aplikasi Tersedia';

    $notesId = trim((string)($body['notes_id'] ?? ($body['notes'] ?? '')));
    $notesEn = trim((string)($body['notes_en'] ?? ''));
    $notes   = $notesId;

    $uid = (int)$user['id'];
    setAppCustomizerConfig('app_update_enabled', $enabled, $uid);
    setAppCustomizerConfig('app_latest_version', $latestVersion, $uid);
    setAppCustomizerConfig('app_min_version', $minVersion, $uid);
    setAppCustomizerConfig('app_update_url', $updateUrl, $uid);
    setAppCustomizerConfig('app_update_title', $title, $uid);
    setAppCustomizerConfig('app_update_title_id', $titleId, $uid);
    setAppCustomizerConfig('app_update_title_en', $titleEn, $uid);
    setAppCustomizerConfig('app_update_notes', $notes, $uid);
    setAppCustomizerConfig('app_update_notes_id', $notesId, $uid);
    setAppCustomizerConfig('app_update_notes_en', $notesEn, $uid);

    Audit::log('app_customizer.version_updated', 'app_customizer', 'version', [
        'enabled'        => $enabled,
        'latest_version' => $latestVersion,
        'min_version'    => $minVersion,
        'update_url'     => $updateUrl,
    ]);

    $config = getAppCustomizerConfig();
    ApiResponse::ok([
        'message' => 'Pengaturan update aplikasi berhasil disimpan.',
        'update'  => $config['update'],
    ]);
});

// 7. POST /api/v1/app/customizer/announcement - Superadmin Only (Simpan Pengaturan Pop-up & Upload Gambar)
$R->post('/api/v1/app/customizer/announcement', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah pop-up pengumuman mobile app.');
    }
    Auth::requireCsrf();

    $enabled = !empty($_POST['enabled']) ? '1' : '0';
    $titleId = trim((string)($_POST['title_id'] ?? ($_POST['title'] ?? '')));
    $titleEn = trim((string)($_POST['title_en'] ?? ''));
    $title   = $titleId;

    $messageId = trim((string)($_POST['message_id'] ?? ($_POST['message'] ?? '')));
    $messageEn = trim((string)($_POST['message_en'] ?? ''));
    $message   = $messageId;

    $btnTextId = trim((string)($_POST['btn_text_id'] ?? ($_POST['btn_text'] ?? 'Lihat Info')));
    $btnTextEn = trim((string)($_POST['btn_text_en'] ?? ''));
    $btnText   = $btnTextId !== '' ? $btnTextId : 'Lihat Info';

    $btnUrl = trim((string)($_POST['btn_url'] ?? ''));

    $uid = (int)$user['id'];
    setAppCustomizerConfig('popup_enabled', $enabled, $uid);
    setAppCustomizerConfig('popup_title', $title, $uid);
    setAppCustomizerConfig('popup_title_id', $titleId, $uid);
    setAppCustomizerConfig('popup_title_en', $titleEn, $uid);
    setAppCustomizerConfig('popup_message', $message, $uid);
    setAppCustomizerConfig('popup_message_id', $messageId, $uid);
    setAppCustomizerConfig('popup_message_en', $messageEn, $uid);
    setAppCustomizerConfig('popup_btn_text', $btnText, $uid);
    setAppCustomizerConfig('popup_btn_text_id', $btnTextId, $uid);
    setAppCustomizerConfig('popup_btn_text_en', $btnTextEn, $uid);
    setAppCustomizerConfig('popup_btn_url', $btnUrl, $uid);

    // Update announcement_id dengan timestamp agar mobile app mendeteksi konten baru
    $newAnnId = 'ann_' . time() . '_' . substr(bin2hex(random_bytes(4)), 0, 6);
    setAppCustomizerConfig('popup_id', $newAnnId, $uid);

    // Proses upload gambar poster jika disertakan
    if (!empty($_FILES['image']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
        $file = $_FILES['image'];
        if ($file['error'] === UPLOAD_ERR_OK && $file['size'] <= 5 * 1024 * 1024) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            if (isset($allowed[$mime])) {
                $ext = $allowed[$mime];
                $uploadDir = __DIR__ . '/../uploads/popups';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0755, true);
                }
                $filename = 'popup_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $targetPath = $uploadDir . '/' . $filename;
                if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                    $publicUrl = 'uploads/popups/' . $filename;
                    setAppCustomizerConfig('popup_image', $publicUrl, $uid);
                }
            }
        }
    }

    Audit::log('app_customizer.announcement_updated', 'app_customizer', 'announcement', [
        'enabled' => $enabled,
        'title'   => $title,
        'id'      => $newAnnId,
    ]);

    $config = getAppCustomizerConfig();
    ApiResponse::ok([
        'message'      => 'Pengumuman pop-up mobile app berhasil disimpan.',
        'announcement' => $config['announcement'],
    ]);
});

// 8. DELETE /api/v1/app/customizer/announcement/image - Superadmin Only (Hapus Gambar Pop-up)
$R->delete('/api/v1/app/customizer/announcement/image', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah pop-up mobile app.');
    }
    Auth::requireCsrf();

    $uid = (int)$user['id'];
    setAppCustomizerConfig('popup_image', null, $uid);
    setAppCustomizerConfig('popup_id', 'ann_' . time(), $uid);

    Audit::log('app_customizer.announcement_image_deleted', 'app_customizer', 'announcement_image', []);

    $config = getAppCustomizerConfig();
    ApiResponse::ok([
        'message'      => 'Gambar pop-up berhasil dihapus.',
        'announcement' => $config['announcement'],
    ]);
});

// 9. POST /api/v1/app/customizer/maintenance - Superadmin Only (Simpan Mode Maintenance)
$R->post('/api/v1/app/customizer/maintenance', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah mode maintenance mobile app.');
    }
    Auth::requireCsrf();

    $body = Validate::body();
    $enabled = !empty($body['enabled']) ? '1' : '0';
    $titleId = trim((string)($body['title_id'] ?? ($body['title'] ?? '')));
    $titleEn = trim((string)($body['title_en'] ?? ''));
    $title = $titleId !== '' ? $titleId : 'Server Sedang Dalam Pemeliharaan';

    $messageId = trim((string)($body['message_id'] ?? ($body['message'] ?? '')));
    $messageEn = trim((string)($body['message_en'] ?? ''));
    $message = $messageId !== '' ? $messageId : '';

    $until = trim((string)($body['until'] ?? ''));
    $contactUrl = trim((string)($body['contact_url'] ?? ''));
    $changelog = trim((string)($body['changelog'] ?? ''));

    // Cek apakah sebelumnya maintenance aktif lalu sekarang dimatikan (transisi 1 -> 0)
    $prevConfig = getAppCustomizerConfig();
    $wasEnabled = !empty($prevConfig['maintenance']['enabled']);

    $uid = (int)$user['id'];
    setAppCustomizerConfig('maintenance_enabled', $enabled, $uid);
    setAppCustomizerConfig('maintenance_title', $title, $uid);
    setAppCustomizerConfig('maintenance_title_id', $titleId, $uid);
    setAppCustomizerConfig('maintenance_title_en', $titleEn, $uid);
    setAppCustomizerConfig('maintenance_message', $message, $uid);
    setAppCustomizerConfig('maintenance_message_id', $messageId, $uid);
    setAppCustomizerConfig('maintenance_message_en', $messageEn, $uid);
    setAppCustomizerConfig('maintenance_until', $until, $uid);
    setAppCustomizerConfig('maintenance_contact_url', $contactUrl, $uid);
    setAppCustomizerConfig('maintenance_changelog', $changelog, $uid);

    // Opsi Otomatis: Jika maintenance dimatikan DAN ada catatan changelog yang diisi,
    // langsung otomatis aktifkan In-App Announcement Popup di HP user
    if ($wasEnabled && $enabled === '0' && $changelog !== '') {
        $popupId = 'mnt_resolved_' . time();
        setAppCustomizerConfig('popup_enabled', '1', $uid);
        setAppCustomizerConfig('popup_id', $popupId, $uid);
        setAppCustomizerConfig('popup_title', 'Pemeliharaan Selesai! 🎉', $uid);
        setAppCustomizerConfig('popup_title_id', 'Pemeliharaan Selesai! 🎉', $uid);
        setAppCustomizerConfig('popup_title_en', 'Maintenance Completed! 🎉', $uid);
        setAppCustomizerConfig('popup_message', "Server telah kembali normal. Berikut pembaruan terbaru:\n\n" . $changelog, $uid);
        setAppCustomizerConfig('popup_message_id', "Server telah kembali normal. Berikut pembaruan terbaru:\n\n" . $changelog, $uid);
        setAppCustomizerConfig('popup_message_en', "Server is back to normal. Here are the latest updates:\n\n" . $changelog, $uid);
        setAppCustomizerConfig('popup_btn_text', 'Siap, Mengerti!', $uid);
        setAppCustomizerConfig('popup_btn_text_id', 'Siap, Mengerti!', $uid);
        setAppCustomizerConfig('popup_btn_text_en', 'Got It!', $uid);
        setAppCustomizerConfig('popup_btn_url', '', $uid);

        Audit::log('app_customizer.maintenance_changelog_broadcast', 'app_customizer', 'popup', [
            'changelog' => $changelog,
            'popup_id'  => $popupId,
        ]);
    }

    MaintenanceGuard::clearCache();

    Audit::log('app_customizer.maintenance_updated', 'app_customizer', 'maintenance', [
        'enabled' => $enabled,
        'title'   => $title,
        'until'   => $until,
    ]);

    $config = getAppCustomizerConfig();
    ApiResponse::ok([
        'message'     => 'Pengaturan mode maintenance mobile app berhasil disimpan.',
        'maintenance' => $config['maintenance'],
    ]);
});

// 10. POST /api/v1/app/customizer/onboarding - Superadmin Only (Simpan Kustomisasi Register & Onboarding)
$R->post('/api/v1/app/customizer/onboarding', function (array $p): void {
    $user = Auth::require();
    if (($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Hanya superadmin yang berhak mengubah kustomisasi onboarding & pendaftaran.');
    }
    Auth::requireCsrf();

    $body = Validate::body();
    $regEnabled = !empty($body['reg_banner_enabled']) ? '1' : '0';
    $regTitleId = trim((string)($body['reg_banner_title_id'] ?? ''));
    $regTitleEn = trim((string)($body['reg_banner_title_en'] ?? ''));
    $regDescId  = trim((string)($body['reg_banner_desc_id'] ?? ''));
    $regDescEn  = trim((string)($body['reg_banner_desc_en'] ?? ''));

    $onbTitleId = trim((string)($body['onboarding_title_id'] ?? ''));
    $onbTitleEn = trim((string)($body['onboarding_title_en'] ?? ''));
    $onbDescId  = trim((string)($body['onboarding_desc_id'] ?? ''));
    $onbDescEn  = trim((string)($body['onboarding_desc_en'] ?? ''));

    $uid = (int)$user['id'];
    setAppCustomizerConfig('reg_banner_enabled', $regEnabled, $uid);
    setAppCustomizerConfig('reg_banner_title_id', $regTitleId, $uid);
    setAppCustomizerConfig('reg_banner_title_en', $regTitleEn, $uid);
    setAppCustomizerConfig('reg_banner_desc_id', $regDescId, $uid);
    setAppCustomizerConfig('reg_banner_desc_en', $regDescEn, $uid);

    setAppCustomizerConfig('onboarding_title_id', $onbTitleId, $uid);
    setAppCustomizerConfig('onboarding_title_en', $onbTitleEn, $uid);
    setAppCustomizerConfig('onboarding_desc_id', $onbDescId, $uid);
    setAppCustomizerConfig('onboarding_desc_en', $onbDescEn, $uid);

    Audit::log('app_customizer.onboarding_updated', 'app_customizer', 'onboarding', [
        'reg_enabled' => $regEnabled,
    ]);

    $config = getAppCustomizerConfig();
    ApiResponse::ok([
        'message'           => 'Pengaturan pendaftaran & onboarding berhasil disimpan.',
        'onboarding_custom' => $config['onboarding_custom'],
    ]);
});



