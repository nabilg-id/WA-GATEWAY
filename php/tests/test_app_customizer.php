<?php
declare(strict_types=1);

/**
 * Test App Customizer (Banner & Menu Kustom Mobile App).
 * Memvalidasi:
 * 1. Skema tabel app_customizer
 * 2. Helper getAppCustomizerConfig & setAppCustomizerConfig
 * 3. Boundary & struktur data JSON menus
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';
if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/audit.php';
require $root . '/lib/auth.php';
require $root . '/lib/repository.php';
require $root . '/lib/router.php';

T::group('App Customizer - Skema & Helper DB');

$pdo = TestDb::pdo();

if ($pdo === null) {
    T::skip('seluruh test App Customizer', 'koneksi database uji tidak tersedia');
    exit(T::summary());
}

Db::connect($CFG['db']);

// Pastikan tabel app_customizer ada di test database
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `app_customizer` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `config_key` VARCHAR(64) NOT NULL UNIQUE,
      `config_value` MEDIUMTEXT NULL,
      `updated_by` INT NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
);

// Bersihkan data sebelum uji
$pdo->exec("DELETE FROM app_customizer WHERE config_key IN ('home_banner', 'home_menus')");

$R = Router::make();
require_once $root . '/routes/app_customizer.php';

// Test 1: Konfigurasi default (kosong)
$cfg1 = getAppCustomizerConfig();
T::ok('default banner null', $cfg1['banner_url'] === null);
T::ok('default menus array kosong', is_array($cfg1['menus']) && empty($cfg1['menus']));

// Test 2: Simpan banner via helper
setAppCustomizerConfig('home_banner', 'uploads/banners/test_banner.jpg', 1);
$cfg2 = getAppCustomizerConfig();
T::ok('banner url tersimpan', $cfg2['banner_url'] === 'uploads/banners/test_banner.jpg');

// Test 3: Simpan menus via helper
$sampleMenus = [
    ['route' => '/devices', 'title' => 'Perangkat WA', 'icon_url' => 'uploads/icons/icon_devices.png'],
    ['route' => '/kirim', 'title' => 'Kirim WA', 'icon_url' => 'uploads/icons/icon_kirim.png'],
];
setAppCustomizerConfig('home_menus', json_encode($sampleMenus), 1);
$cfg3 = getAppCustomizerConfig();
T::ok('menus tersimpan 2 item', count($cfg3['menus']) === 2);
T::ok('item route /devices valid', $cfg3['menus'][0]['route'] === '/devices');
T::ok('item title /devices terubah', $cfg3['menus'][0]['title'] === 'Perangkat WA');

// Test 4: Reset banner (set null)
setAppCustomizerConfig('home_banner', null, 1);
$cfg4 = getAppCustomizerConfig();
T::ok('banner url kembali null setelah direset', $cfg4['banner_url'] === null);

// Test 5: Simpan dan baca pengaturan Force/Soft Update
setAppCustomizerConfig('app_update_enabled', '1', 1);
setAppCustomizerConfig('app_latest_version', '1.2.0', 1);
setAppCustomizerConfig('app_min_version', '1.1.0', 1);
setAppCustomizerConfig('app_update_url', 'https://play.google.com/store/apps/details?id=id.co.mikro.wablast', 1);
setAppCustomizerConfig('app_update_title', 'Update Wajib!', 1);
setAppCustomizerConfig('app_update_title_id', 'Update Wajib!', 1);
setAppCustomizerConfig('app_update_title_en', 'Mandatory Update!', 1);
setAppCustomizerConfig('app_update_notes', 'Peningkatan performa gateway', 1);
setAppCustomizerConfig('app_update_notes_id', 'Peningkatan performa gateway', 1);
setAppCustomizerConfig('app_update_notes_en', 'Gateway performance improvement', 1);

$cfg5 = getAppCustomizerConfig();
T::ok('update config enabled is true', $cfg5['update']['enabled'] === true);
T::ok('update latest_version 1.2.0', $cfg5['update']['latest_version'] === '1.2.0');
T::ok('update min_version 1.1.0', $cfg5['update']['min_version'] === '1.1.0');
T::ok('update url valid', $cfg5['update']['update_url'] === 'https://play.google.com/store/apps/details?id=id.co.mikro.wablast');
T::ok('update title valid', $cfg5['update']['title'] === 'Update Wajib!');
T::ok('update title_en valid', $cfg5['update']['title_en'] === 'Mandatory Update!');
T::ok('update notes_en valid', $cfg5['update']['notes_en'] === 'Gateway performance improvement');

// Test 6: Simpan dan baca pengaturan In-App Announcement (Pop-up)
setAppCustomizerConfig('popup_enabled', '1', 1);
setAppCustomizerConfig('popup_id', 'ann_test_999', 1);
setAppCustomizerConfig('popup_image', 'uploads/popups/promo.jpg', 1);
setAppCustomizerConfig('popup_title', 'Promo Spesial Diskon 50%', 1);
setAppCustomizerConfig('popup_title_id', 'Promo Spesial Diskon 50%', 1);
setAppCustomizerConfig('popup_title_en', 'Special Promo 50% Off', 1);
setAppCustomizerConfig('popup_message', 'Upgrade paket sekarang dan dapatkan bonus perangkat!', 1);
setAppCustomizerConfig('popup_message_id', 'Upgrade paket sekarang dan dapatkan bonus perangkat!', 1);
setAppCustomizerConfig('popup_message_en', 'Upgrade your plan now and get bonus devices!', 1);
setAppCustomizerConfig('popup_btn_text', 'Klaim Sekarang', 1);
setAppCustomizerConfig('popup_btn_text_id', 'Klaim Sekarang', 1);
setAppCustomizerConfig('popup_btn_text_en', 'Claim Now', 1);
setAppCustomizerConfig('popup_btn_url', 'https://wa.me/62812000000', 1);

$cfg6 = getAppCustomizerConfig();
T::ok('popup config enabled is true', $cfg6['announcement']['enabled'] === true);
T::ok('popup id valid', $cfg6['announcement']['id'] === 'ann_test_999');
T::ok('popup image url valid', $cfg6['announcement']['image_url'] === 'uploads/popups/promo.jpg');
T::ok('popup title valid', $cfg6['announcement']['title'] === 'Promo Spesial Diskon 50%');
T::ok('popup title_en valid', $cfg6['announcement']['title_en'] === 'Special Promo 50% Off');
T::ok('popup message_en valid', $cfg6['announcement']['message_en'] === 'Upgrade your plan now and get bonus devices!');
T::ok('popup btn_text_en valid', $cfg6['announcement']['btn_text_en'] === 'Claim Now');
T::ok('popup btn text valid', $cfg6['announcement']['btn_text'] === 'Klaim Sekarang');

// Test 7: Simpan dan baca pengaturan Maintenance Mode
setAppCustomizerConfig('maintenance_enabled', '1', 1);
setAppCustomizerConfig('maintenance_title', 'Perbaikan Server Darurat', 1);
setAppCustomizerConfig('maintenance_title_id', 'Perbaikan Server Darurat', 1);
setAppCustomizerConfig('maintenance_title_en', 'Emergency Server Maintenance', 1);
setAppCustomizerConfig('maintenance_message', 'Migrasi engine gateway WA', 1);
setAppCustomizerConfig('maintenance_message_id', 'Migrasi engine gateway WA', 1);
setAppCustomizerConfig('maintenance_message_en', 'WA gateway engine migration', 1);
setAppCustomizerConfig('maintenance_until', '15:00 WIB', 1);
setAppCustomizerConfig('maintenance_contact_url', 'https://wa.me/62812999999', 1);

$cfg7 = getAppCustomizerConfig();
T::ok('maintenance config enabled is true', $cfg7['maintenance']['enabled'] === true);
T::ok('maintenance title valid', $cfg7['maintenance']['title'] === 'Perbaikan Server Darurat');
T::ok('maintenance title_id valid', $cfg7['maintenance']['title_id'] === 'Perbaikan Server Darurat');
T::ok('maintenance title_en valid', $cfg7['maintenance']['title_en'] === 'Emergency Server Maintenance');
T::ok('maintenance message_id valid', $cfg7['maintenance']['message_id'] === 'Migrasi engine gateway WA');
T::ok('maintenance message_en valid', $cfg7['maintenance']['message_en'] === 'WA gateway engine migration');
T::ok('maintenance until valid', $cfg7['maintenance']['until'] === '15:00 WIB');
T::ok('maintenance contact_url valid', $cfg7['maintenance']['contact_url'] === 'https://wa.me/62812999999');

// Test 8: Simpan dan baca kustomisasi Register & Onboarding bilingual
setAppCustomizerConfig('reg_banner_enabled', '1', 1);
setAppCustomizerConfig('reg_banner_title_id', 'Daftar & Nikmati Free Permanen', 1);
setAppCustomizerConfig('reg_banner_title_en', 'Sign Up & Enjoy Free Tier', 1);
setAppCustomizerConfig('reg_banner_desc_id', '1 WhatsApp device dan 10 blast per hari.', 1);
setAppCustomizerConfig('reg_banner_desc_en', '1 WhatsApp device and 10 blasts per day.', 1);
setAppCustomizerConfig('onboarding_title_id', 'Selamat Datang Mitra Baru! 🎉', 1);
setAppCustomizerConfig('onboarding_title_en', 'Welcome New Partner! 🎉', 1);

$cfg8 = getAppCustomizerConfig();
T::ok('reg_banner enabled is true', $cfg8['onboarding_custom']['register_banner']['enabled'] === true);
T::ok('reg_banner title_id valid', $cfg8['onboarding_custom']['register_banner']['title_id'] === 'Daftar & Nikmati Free Permanen');
T::ok('reg_banner title_en valid', $cfg8['onboarding_custom']['register_banner']['title_en'] === 'Sign Up & Enjoy Free Tier');
T::ok('onboarding title_id valid', $cfg8['onboarding_custom']['onboarding']['title_id'] === 'Selamat Datang Mitra Baru! 🎉');
T::ok('onboarding title_en valid', $cfg8['onboarding_custom']['onboarding']['title_en'] === 'Welcome New Partner! 🎉');

// Cleanup
$pdo->exec("DELETE FROM app_customizer WHERE config_key IN ('home_banner', 'home_menus', 'app_update_enabled', 'app_latest_version', 'app_min_version', 'app_update_url', 'app_update_title', 'app_update_notes', 'popup_enabled', 'popup_id', 'popup_image', 'popup_title', 'popup_message', 'popup_btn_text', 'popup_btn_url', 'maintenance_enabled', 'maintenance_title', 'maintenance_title_id', 'maintenance_title_en', 'maintenance_message', 'maintenance_message_id', 'maintenance_message_en', 'maintenance_until', 'maintenance_contact_url', 'maintenance_changelog', 'reg_banner_enabled', 'reg_banner_title_id', 'reg_banner_title_en', 'reg_banner_desc_id', 'reg_banner_desc_en', 'onboarding_title_id', 'onboarding_title_en', 'onboarding_desc_id', 'onboarding_desc_en')");

exit(T::summary());
