<?php
declare(strict_types=1);

define('APP_SECURE', true);

/**
 * WA Blast Enterprise - Dedicated Extension Auth Bridge
 * Menghubungkan Ekstensi Chrome ke WA Blast Cloud dengan Google GIS & Native Auth.
 * Aman dari Imunify360 WAF, bebas popup blocker, & multi-channel sync (runtime message, postMessage, hash redirect).
 */

header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/audit.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/apitoken.php';
require_once __DIR__ . '/lib/ratelimit.php';
require_once __DIR__ . '/lib/google_auth.php';

$CFG = require __DIR__ . '/config.php';
try {
    Db::connect($CFG['db']);
    Auth::startSession($CFG['app']);
} catch (Throwable $e) {
    // Abaikan jika gagal koneksi saat halaman statis dimuat
}

$extId = htmlspecialchars($_GET['ext_id'] ?? '', ENT_QUOTES, 'UTF-8');
$action = htmlspecialchars($_GET['action'] ?? 'google', ENT_QUOTES, 'UTF-8');
$lang = (($_GET['lang'] ?? 'id') === 'en') ? 'en' : 'id';
$isEn = ($lang === 'en');

if ($action === 'logout') {
    Auth::logout();
    $isLoggedIn = false;
    $authPayload = null;
}

$googleCfg = GoogleAuth::getConfig();
$googleClientId = $googleCfg['client_id'];

$user = $action === 'logout' ? null : Auth::user();
$isLoggedIn = false;
$isQuotaExhausted = false;
$quotaStats = null;
$authPayload = null;

if ($user !== null) {
    $userId = (int) $user['id'];
    $hasPro = Auth::hasProAccess($user);
    $quotaStats = RateLimit::getQuotaStats($user);
    $isQuotaExhausted = (!$hasPro && (int) ($quotaStats['remaining'] ?? 1) <= 0);

    try {
        $extDevCode = 'CHROME_EXT_' . $userId;
        $nowStr = date('Y-m-d H:i:s');
        $exDev = Db::fetchOne('SELECT id FROM devices WHERE device_code = ? LIMIT 1', [$extDevCode]);
        if ($exDev === null) {
            Db::insert('devices', [
                'device_code'         => $extDevCode,
                'name'                => 'WhatsApp Web (Chrome Ext)',
                'phone_number'        => !empty($user['phone']) ? (string) $user['phone'] : null,
                'status'              => 'connected',
                'gateway_status_note' => 'Terhubung melalui Ekstensi Chrome',
                'last_seen_at'        => $nowStr,
                'created_by'          => $userId,
                'created_at'          => $nowStr,
                'updated_at'          => $nowStr,
            ]);
        } else {
            Db::update('devices', (int) $exDev['id'], [
                'status'              => 'connected',
                'gateway_status_note' => 'Terhubung melalui Ekstensi Chrome',
                'last_seen_at'        => $nowStr,
                'deleted_at'          => null,
                'updated_at'          => $nowStr,
            ]);
        }
    } catch (Throwable $e) {
    }

    $isLoggedIn = true;
    if ($isQuotaExhausted) {
        ApiToken::rotate($userId);
        $authPayload = null;
    } else {
        $tokenRow = Db::fetchOne('SELECT api_token FROM users WHERE id = ? LIMIT 1', [$userId]);
        $apiToken = !empty($tokenRow['api_token']) ? (string) $tokenRow['api_token'] : ApiToken::rotate($userId);
        $authPayload = [
            'token' => $apiToken,
            'quota' => $quotaStats,
            'user'  => [
                'id'                 => $userId,
                'username'           => (string) $user['username'],
                'full_name'          => (string) ($user['full_name'] ?? $user['username']),
                'phone'              => (string) ($user['phone'] ?? ''),
                'role'               => (string) $user['role'],
                'subscription_tier'  => (string) ($user['subscription_tier'] ?? 'demo'),
                'subscription_until' => $user['subscription_until'] ?? null,
                'is_pro'             => $hasPro,
            ],
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isEn ? 'Connect to Extension - WA Blast' : 'Hubungkan ke Ekstensi - WA Blast' ?></title>
  <link rel="icon" type="image/png" href="img/favicon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
  <script src="https://accounts.google.com/gsi/client?hl=<?= $lang ?>" async defer></script>
  <script src="js/country_codes.js"></script>
  <style>
    :root {
      --primary: #16a34a;
      --primary-hover: #15803d;
      --bg: #f8fafc;
      --card-bg: #ffffff;
      --text: #0f172a;
      --text-sub: #64748b;
      --border: #e2e8f0;
      --success-bg: #f0fdf4;
      --success-border: #bbf7d0;
      --error-bg: #fef2f2;
      --error-border: #fecaca;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      padding: 20px;
    }
    .auth-card {
      width: 100%;
      max-width: 440px;
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 32px 28px;
      box-shadow: 0 20px 45px -10px rgba(0, 0, 0, 0.08);
      text-align: center;
      position: relative;
    }
    .logo-badge {
      width: 58px;
      height: 58px;
      border-radius: 16px;
      background: #16a34a;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 16px;
      box-shadow: 0 8px 20px rgba(22, 163, 74, 0.28);
    }
    .logo-badge svg { width: 32px; height: 32px; fill: none; stroke: #ffffff; stroke-width: 2.2; }
    h1 { font-size: 21px; font-weight: 800; letter-spacing: -0.3px; margin-bottom: 6px; }
    p.subtitle { font-size: 13.5px; color: var(--text-sub); line-height: 1.5; margin-bottom: 22px; }
    .alert {
      padding: 12px 14px;
      border-radius: 12px;
      font-size: 13px;
      text-align: left;
      margin-bottom: 18px;
      display: none;
      line-height: 1.45;
    }
    .alert.error { background: var(--error-bg); border: 1px solid var(--error-border); color: #ef4444; }
    .alert.success { background: var(--success-bg); border: 1px solid var(--success-border); color: #16a34a; }
    .google-container {
      display: flex;
      justify-content: center;
      margin-bottom: 18px;
      min-height: 44px;
    }
    .divider {
      display: flex;
      align-items: center;
      gap: 12px;
      margin: 20px 0;
      color: var(--text-sub);
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .divider::before, .divider::after {
      content: "";
      flex: 1;
      height: 1px;
      background: var(--border);
    }
    .form-group { text-align: left; margin-bottom: 14px; }
    .form-group label { display: block; font-size: 12.5px; font-weight: 600; margin-bottom: 5px; color: var(--text); }
    .form-input {
      width: 100%;
      padding: 11px 14px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--bg);
      color: var(--text);
      font-size: 13.5px;
      outline: none;
      transition: all 0.2s;
    }
    .form-input:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.15);
    }
    .btn-submit {
      width: 100%;
      padding: 12px 18px;
      border-radius: 11px;
      border: none;
      background: var(--primary);
      color: #ffffff;
      font-size: 14px;
      font-weight: 700;
      cursor: pointer;
      transition: background 0.2s;
      box-shadow: 0 4px 14px rgba(22, 163, 74, 0.25);
    }
    .btn-submit:hover { background: var(--primary-hover); }
    .btn-submit:disabled { opacity: 0.65; cursor: not-allowed; }
    .token-card {
      background: var(--bg);
      border: 1px dashed var(--border);
      border-radius: 12px;
      padding: 14px;
      margin: 18px 0;
      text-align: left;
    }
    .token-label { font-size: 11px; font-weight: 700; color: var(--text-sub); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; }
    .token-value {
      font-family: 'JetBrains Mono', monospace;
      font-size: 12.5px;
      font-weight: 600;
      color: var(--text);
      word-break: break-all;
      background: var(--card-bg);
      padding: 8px 10px;
      border-radius: 8px;
      border: 1px solid var(--border);
      user-select: all;
    }
    .btn-secondary {
      width: 100%;
      padding: 11px 16px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--card-bg);
      color: var(--text);
      font-size: 13.5px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      margin-top: 10px;
      text-decoration: none;
    }
    .btn-secondary:hover { background: var(--bg); }
    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 14px;
      border-radius: 999px;
      background: var(--success-bg);
      border: 1px solid var(--success-border);
      color: #16a34a;
      font-size: 12.5px;
      font-weight: 700;
      margin-bottom: 14px;
    }
    .country-picker-row { display: flex; gap: 8px; align-items: center; }
    .country-select-btn {
      display: inline-flex; align-items: center; gap: 6px; padding: 0 10px; height: 42px;
      border-radius: 10px; border: 1px solid var(--border); background: var(--bg); color: var(--text);
      font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; transition: all .15s ease;
      user-select: none; flex-shrink: 0;
    }
    .country-select-btn:hover { border-color: var(--primary); background: rgba(22,163,74,0.06); }
    .country-flag-badge { width: 20px; height: 15px; border-radius: 2px; object-fit: cover; box-shadow: 0 0 1px rgba(0,0,0,0.3); vertical-align: middle; }
    .country-dial-text { font-weight: 600; font-size: 13.5px; color: var(--text); font-variant-numeric: tabular-nums; }
    .country-dropdown-arrow { opacity: 0.6; transition: transform .18s; }
    .country-select-btn[aria-expanded="true"] .country-dropdown-arrow { transform: rotate(180deg); }
    .modal-overlay {
      position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(4px);
      display: none; align-items: center; justify-content: center; z-index: 9999; padding: 16px;
    }
    .modal-overlay.open { display: flex; }
    .country-modal-card {
      max-width: 440px; width: 100%; height: 540px; max-height: 85vh; display: flex; flex-direction: column;
      overflow: hidden; padding: 0; background: #ffffff; border: 1px solid var(--border); border-radius: 18px;
      box-shadow: 0 24px 48px -12px rgba(0,0,0,0.22); text-align: left;
    }
    .country-modal-header { padding: 14px 18px 12px 18px; border-bottom: 1px solid var(--border); flex-shrink: 0; }
    .country-header-title-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
    .country-modal-title { margin: 0; font-size: 16px; font-weight: 700; color: var(--text); }
    .country-modal-close-btn {
      background: none; border: 0; cursor: pointer; color: var(--text-sub); padding: 4px; border-radius: 6px;
      display: flex; align-items: center; justify-content: center;
    }
    .country-modal-close-btn:hover { color: var(--text); background: rgba(0,0,0,0.06); }
    .country-search-bar { position: relative; display: flex; align-items: center; width: 100%; }
    .country-search-bar input {
      width: 100%; height: 38px; padding: 0 32px 0 34px; border-radius: 10px; border: 1px solid var(--border);
      background: var(--bg); color: var(--text); font: inherit; font-size: 13.5px; outline: none;
    }
    .country-search-bar input:focus { border-color: var(--primary); box-shadow: 0 0 0 2px rgba(22,163,74,0.15); }
    .country-search-icon { position: absolute; left: 10px; color: #94a3b8; pointer-events: none; }
    .country-search-clear {
      position: absolute; right: 8px; background: none; border: 0; color: #94a3b8; cursor: pointer;
      padding: 4px; border-radius: 4px; display: flex; align-items: center; justify-content: center;
    }
    .country-items-scroll { padding: 8px 10px; overflow-y: auto; overscroll-behavior: contain; flex: 1; display: flex; flex-direction: column; gap: 2px; }
    .country-row-item {
      display: flex; align-items: center; gap: 12px; padding: 8px 12px; border-radius: 8px; cursor: pointer;
      user-select: none; border: 1px solid transparent;
    }
    .country-row-item:hover { background: rgba(148, 163, 184, 0.12); }
    .country-row-item.selected { background: rgba(22, 163, 74, 0.10); border-color: rgba(22, 163, 74, 0.3); }
    .country-row-flag { width: 24px; height: 17px; border-radius: 2px; object-fit: cover; box-shadow: 0 0 1px rgba(0,0,0,0.3); flex-shrink: 0; }
    .country-row-name { flex: 1; font-size: 14px; font-weight: 500; color: var(--text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .country-row-item.selected .country-row-name { font-weight: 700; color: var(--primary); }
    .country-row-dial {
      padding: 3px 8px; border-radius: 6px; font-size: 13px; font-weight: 600;
      background: rgba(148,163,184,0.15); color: var(--text-sub); font-variant-numeric: tabular-nums; flex-shrink: 0;
    }
    .country-row-item.selected .country-row-dial { background: rgba(22, 163, 74, 0.2); color: var(--primary); }
    .country-empty-view { padding: 40px 20px; text-align: center; color: #94a3b8; }
  </style>
</head>
<body>
  <div class="auth-card">
    <img src="img/favicon.png" alt="WA Blast" style="width:58px;height:58px;border-radius:16px;display:block;margin:0 auto 16px;box-shadow:0 8px 20px rgba(22,163,74,0.28);object-fit:cover;" />
    <h1>WA Blast Enterprise</h1>
    <p class="subtitle" id="page-subtitle"><?= $action === 'register'
      ? ($isEn ? 'Create a new WA Blast account to start using all features' : 'Buat akun WA Blast baru untuk mulai menggunakan semua fitur')
      : ($isEn ? 'Sign in with your WA Blast account to start using all features' : 'Masuk dengan akun WA Blast Anda untuk mulai menggunakan semua fitur') ?></p>

    <div id="alert-box" class="alert"></div>

    <?php if ($action === 'logout'): ?>
      <div id="logged-out-box" style="padding:12px 0;">
        <div class="status-badge">✓ <?= $isEn ? 'Signed Out' : 'Berhasil Keluar' ?></div>
        <p style="font-size:14px;color:var(--text-sub);margin-bottom:16px;"><?= $isEn ? 'Your Website Dashboard &amp; Extension session has been disconnected.' : 'Sesi Website Dashboard &amp; Ekstensi Anda telah diputus.' ?></p>
        <button type="button" onclick="window.close()" class="btn-submit"><?= $isEn ? 'Close Window' : 'Tutup Jendela' ?></button>
      </div>
      <script>
        try {
          localStorage.removeItem('wablast_license_token');
          sessionStorage.removeItem('wablast_license_token');
          localStorage.setItem('wagw_logout_broadcast', String(Date.now()));
          if (typeof BroadcastChannel !== 'undefined') {
            const bc = new BroadcastChannel('wagw_auth_channel');
            bc.postMessage({ type: 'LOGOUT', ts: Date.now() });
          }
        } catch (e) {}
        setTimeout(() => { try { window.close(); } catch (e) {} }, 600);
      </script>
    <?php elseif ($isLoggedIn && $isQuotaExhausted): ?>
      <!-- Tampilan Kunci Server Saat Kuota Paket Free Habis -->
      <div id="quota-locked-box">
        <div class="status-badge" style="background:var(--error-bg);border-color:var(--error-border);color:#dc2626;">
          ⚠ <?= $isEn ? 'Free Quota Reached' : 'Kuota Paket Free Habis' ?> (<?= (int) ($quotaStats['used'] ?? 0) ?>/<?= (int) ($quotaStats['limit'] ?? 10) ?>)
        </div>
        <p style="font-size:14px;margin-bottom:18px;color:var(--text-sub);line-height:1.55;">
          <?= $isEn
            ? ('Hi <strong style="color:var(--text);">' . htmlspecialchars($user['full_name'] ?: $user['username']) . '</strong>, your Free plan quota (' . (int) ($quotaStats['limit'] ?? 10) . ' messages) has been used up. Upgrade to <strong>WA Blast Pro</strong> to unlock Chrome Extension, Web Dashboard &amp; Android App access.')
            : ('Halo <strong style="color:var(--text);">' . htmlspecialchars($user['full_name'] ?: $user['username']) . '</strong>, kuota gratis akun Anda (' . (int) ($quotaStats['limit'] ?? 10) . ' pesan) sudah terpakai habis. Upgrade ke <strong>Paket Pro</strong> untuk membuka kembali akses Ekstensi Chrome, Web Dashboard &amp; Aplikasi Android.') ?>
        </p>

        <a href="checkout.php" target="_blank" class="btn-submit" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;">
          ⚡ <?= $isEn ? 'Upgrade to Pro Now' : 'Upgrade ke Paket Pro Sekarang' ?>
        </a>
        <button type="button" onclick="window.location.reload()" class="btn-secondary">
          🔄 <?= $isEn ? 'Already Upgraded? Re-check Status' : 'Sudah Bayar? Cek Ulang &amp; Buka Ekstensi' ?>
        </button>
        <a href="ext_auth.php?action=logout&amp;ext_id=<?= urlencode($extId) ?>&amp;lang=<?= $lang ?>" class="btn-secondary" style="color:var(--text-sub);">
          <?= $isEn ? 'Switch Account' : 'Ganti Akun Lain' ?>
        </a>
      </div>
    <?php elseif ($isLoggedIn): ?>
      <!-- Tampilan Jika User Sudah Login di Website -->
      <div id="logged-in-box">
        <div class="status-badge">✓ <?= $isEn ? 'Account Connected' : 'Akun Terhubung' ?></div>
        <p style="font-size:14px;margin-bottom:18px;color:var(--text-sub);"><?= $isEn ? 'Welcome,' : 'Selamat datang,' ?> <strong style="color:var(--text);"><?= htmlspecialchars($user['full_name'] ?: $user['username']) ?></strong>. <?= $isEn ? 'You are ready to use WA Blast.' : 'Anda siap menggunakan WA Blast.' ?></p>

        <a href="https://web.whatsapp.com/#wablast_token=<?= urlencode($authPayload['token']) ?>" id="btn-open-wa" class="btn-submit" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;">
          <?= $isEn ? 'Back to WhatsApp Web' : 'Kembali ke WhatsApp Web' ?>
        </a>
      </div>
    <?php else: ?>
      <!-- Tampilan Jika User Belum Login -->
      <div id="login-box">
        <?php if (!empty($googleClientId)): ?>
          <div class="google-container" id="google-btn-container"></div>
          <div class="divider" id="auth-divider"><?= $action === 'register' ? ($isEn ? 'or sign up with account' : 'atau daftar dengan akun') : ($isEn ? 'or sign in with account' : 'atau masuk dengan akun') ?></div>
        <?php endif; ?>

        <form id="native-login-form" style="<?= $action === 'register' ? 'display:none;' : '' ?>">
          <div class="form-group">
            <label for="input-username"><?= $isEn ? 'Username or WhatsApp No.' : 'Username atau No. WhatsApp' ?></label>
            <input type="text" id="input-username" class="form-input" placeholder="<?= $isEn ? 'e.g. admin or 628123456789' : 'mis. admin atau 628123456789' ?>" required autocomplete="username" />
          </div>
          <div class="form-group">
            <label for="input-password"><?= $isEn ? 'Account Password' : 'Password Akun' ?></label>
            <input type="password" id="input-password" class="form-input" placeholder="<?= $isEn ? 'Enter password' : 'Masukkan password' ?>" required autocomplete="current-password" />
          </div>
          <button type="submit" id="btn-native-submit" class="btn-submit">
            <?= $isEn ? 'Sign In &amp; Connect' : 'Masuk &amp; Hubungkan' ?>
          </button>
        </form>

        <form id="native-register-form" style="<?= $action === 'register' ? '' : 'display:none;' ?>">
          <input type="hidden" id="reg-google-cred" value="" />
          <div class="form-group">
            <label for="reg-username">Username</label>
            <input type="text" id="reg-username" class="form-input" placeholder="mis. budi_shop" required autocomplete="username" />
          </div>
          <div class="form-group">
            <label for="reg-phone"><?= $isEn ? 'WhatsApp Number (Required)' : 'No. WhatsApp (Wajib)' ?></label>
            <div class="country-picker-row">
              <button type="button" id="regCountryBtn" class="country-select-btn" aria-haspopup="dialog" aria-expanded="false" title="<?= $isEn ? 'Select country code' : 'Pilih kode negara' ?>">
                <img id="regCountryFlag" class="country-flag-badge" src="https://flagcdn.com/w40/id.png" alt="ID" width="22" height="15" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-block';">
                <span id="regCountryFlagFallback" class="country-flag-fallback" style="display:none;font-size:18px;line-height:1;">🇮🇩</span>
                <span id="regCountryDialText" class="country-dial-text">+62</span>
                <svg class="country-dropdown-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
              </button>
              <input type="hidden" id="regCountryCode" value="62" data-iso="ID">
              <input type="text" id="reg-phone" class="form-input" placeholder="<?= $isEn ? 'e.g. 8123456789' : 'mis. 81234567890' ?>" required autocomplete="tel-national" style="flex:1;" />
            </div>
          </div>
          <div class="form-group">
            <label for="reg-fullname"><?= $isEn ? 'Full Name' : 'Nama Lengkap' ?></label>
            <input type="text" id="reg-fullname" class="form-input" placeholder="<?= $isEn ? 'Your Name / Business' : 'Nama Anda / Usaha' ?>" autocomplete="name" />
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="form-group">
              <label for="reg-gender"><?= $isEn ? 'Gender (Optional)' : 'Jenis Kelamin (Opsional)' ?></label>
              <select id="reg-gender" class="form-input">
                <option value=""><?= $isEn ? 'Select...' : 'Pilih...' ?></option>
                <option value="L"><?= $isEn ? 'Male' : 'Laki-laki' ?></option>
                <option value="P"><?= $isEn ? 'Female' : 'Perempuan' ?></option>
              </select>
            </div>
            <div class="form-group">
              <label for="reg-birthdate"><?= $isEn ? 'Birth Date (Optional)' : 'Tanggal Lahir (Opsional)' ?></label>
              <input type="date" id="reg-birthdate" class="form-input" />
            </div>
          </div>
          <div class="form-group" id="reg-password-group">
            <label for="reg-password">Password</label>
            <input type="password" id="reg-password" class="form-input" placeholder="<?= $isEn ? 'Minimum 8 characters' : 'Minimal 8 karakter' ?>" minlength="8" required autocomplete="new-password" />
          </div>
          <button type="submit" id="btn-register-submit" class="btn-submit">
            <?= $isEn ? 'Sign Up &amp; Sign In' : 'Daftar &amp; Masuk' ?>
          </button>
        </form>

        <div style="margin-top:16px;">
          <button type="button" id="btn-toggle-auth-mode" style="background:none;border:none;font-size:12.5px;color:var(--primary);font-weight:600;cursor:pointer;">
            <?= $action === 'register' ? ($isEn ? 'Already have an account? Sign in here' : 'Sudah punya akun? Masuk di sini') : ($isEn ? 'Sign Up with Google' : 'Daftar Dengan Google') ?>
          </button>
        </div>
      </div>

      <div id="success-box" style="display:none;">
        <div class="status-badge">✓ <?= $isEn ? 'Signed In' : 'Berhasil Masuk' ?></div>
        <p style="font-size:14px;margin-bottom:18px;color:var(--text-sub);" id="success-user-text"></p>
        <a href="https://web.whatsapp.com/" id="btn-success-open-wa" class="btn-submit" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;">
          <?= $isEn ? 'Open WhatsApp Web' : 'Buka WhatsApp Web' ?>
        </a>
      </div>

      <div id="dynamic-quota-lock-box" style="display:none;">
        <div class="status-badge" id="dyn-quota-badge" style="background:var(--error-bg);border-color:var(--error-border);color:#dc2626;">
          ⚠ <?= $isEn ? 'Free Quota Reached' : 'Kuota Paket Free Habis' ?>
        </div>
        <p style="font-size:14px;margin-bottom:18px;color:var(--text-sub);line-height:1.55;" id="dyn-quota-desc"></p>
        <a href="checkout.php" target="_blank" class="btn-submit" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;">
          ⚡ <?= $isEn ? 'Upgrade to Pro Now' : 'Upgrade ke Paket Pro Sekarang' ?>
        </a>
        <button type="button" onclick="window.location.reload()" class="btn-secondary">
          🔄 <?= $isEn ? 'Already Upgraded? Re-check Status' : 'Sudah Bayar? Cek Ulang &amp; Buka Ekstensi' ?>
        </button>
      </div>
    <?php endif; ?>
  </div>

  <!-- Modal Country Picker (100% Parity with index.html) -->
  <div id="countryModal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="countryModalTitle">
    <div class="country-modal-card">
      <div class="country-modal-header">
        <div class="country-header-title-row">
          <h3 id="countryModalTitle" class="country-modal-title"><?= $isEn ? 'Select Country / Dial Code' : 'Pilih Negara / Kode Panggil' ?></h3>
          <button type="button" id="countryModalClose" class="country-modal-close-btn" aria-label="<?= $isEn ? 'Close modal' : 'Tutup modal' ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
          </button>
        </div>
        <div class="country-search-bar">
          <svg class="country-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
          <input type="text" id="countrySearchInput" placeholder="<?= $isEn ? 'Search country or code (e.g. Sweden, 46)...' : 'Cari negara atau kode (misal: Sweden, 46)...' ?>" autocomplete="off" spellcheck="false">
          <button type="button" id="countrySearchClear" class="country-search-clear" style="display:none;" aria-label="<?= $isEn ? 'Clear search' : 'Hapus pencarian' ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
          </button>
        </div>
      </div>
      <div class="country-items-scroll" id="countryItemsList"></div>
      <div id="countryEmptyView" class="country-empty-view" style="display:none;">
        <div style="font-weight:600;font-size:14px;"><?= $isEn ? 'No matching country or code' : 'Tidak ada negara atau kode yang cocok' ?></div>
        <div style="font-size:12px;opacity:0.7;margin-top:2px;"><?= $isEn ? 'Try another country name or dial code.' : 'Coba gunakan kata kunci nama negara atau angka kode dial.' ?></div>
      </div>
    </div>
  </div>

  <script>
    const CONFIG = {
      isLoggedIn: <?= $isLoggedIn ? 'true' : 'false' ?>,
      isQuotaExhausted: <?= $isQuotaExhausted ? 'true' : 'false' ?>,
      quotaStats: <?= json_encode($quotaStats) ?>,
      authPayload: <?= json_encode($authPayload) ?>,
      googleClientId: <?= json_encode($googleClientId) ?>,
      extId: <?= json_encode($extId) ?>,
      action: <?= json_encode($action) ?>,
      isEn: <?= $isEn ? 'true' : 'false' ?>
    };

    function dispatchLogoutLockToExtension() {
      const urlParams = new URLSearchParams(window.location.search);
      const targetExtId = CONFIG.extId || urlParams.get('ext_id');
      try {
        localStorage.removeItem('wablast_license_token');
        sessionStorage.removeItem('wablast_license_token');
        window.postMessage({ type: 'WABLAST_EXT_LOGOUT' }, '*');
      } catch (e) {}
      if (window.chrome && chrome.runtime && targetExtId) {
        try {
          chrome.runtime.sendMessage(targetExtId, { type: 'WABLAST_EXT_LOGOUT' }, function () {});
        } catch (e) {}
      }
    }

    const alertBox = document.getElementById('alert-box');
    function showAlert(msg, isSuccess = false) {
      if (!alertBox) return;
      alertBox.textContent = msg;
      alertBox.className = 'alert ' + (isSuccess ? 'success' : 'error');
      alertBox.style.display = 'block';
    }

    function dispatchToExtension(token, user) {
      // 1. Kirim via chrome.runtime.sendMessage langsung ke Extension ID (jika ada)
      const urlParams = new URLSearchParams(window.location.search);
      const targetExtId = CONFIG.extId || urlParams.get('ext_id');
      let runtimeSynced = false;

      if (window.chrome && chrome.runtime && targetExtId) {
        try {
          chrome.runtime.sendMessage(targetExtId, {
            type: 'WABLAST_EXT_AUTH',
            token: token,
            user: user
          }, function (response) {
            if (!chrome.runtime.lastError && response && response.success) {
              runtimeSynced = true;
            }
          });
        } catch (err) {
          console.warn('[WABLAST] chrome.runtime send error:', err);
        }
      }

      // 2. Kirim via window.opener postMessage (hanya ke origin tepercaya, bukan '*')
      if (window.opener && !window.opener.closed) {
        try {
          const allowedOrigin = (targetExtId && /^[a-p]{32}$/.test(targetExtId))
            ? ('chrome-extension://' + targetExtId)
            : window.location.origin;
          window.opener.postMessage({
            type: 'WABLAST_EXT_AUTH',
            token: token,
            user: user
          }, allowedOrigin);
        } catch (err) {
          console.warn('[WABLAST] window.opener postMessage error:', err);
        }
      }

      // 3. Simpan di localStorage & sessionStorage domain ini
      try {
        localStorage.setItem('wablast_license_token', token);
        sessionStorage.setItem('wablast_license_token', token);
      } catch (e) {}

      // 4. Update link kembali ke WA Web dengan hash token
      const targetWaUrl = 'https://web.whatsapp.com/#wablast_token=' + encodeURIComponent(token);
      const waLink = document.getElementById('btn-open-wa') || document.getElementById('btn-success-open-wa');
      if (waLink) {
        waLink.href = targetWaUrl;
      }

      // 5. Otomatis tutup popup, atau redirect ke WhatsApp Web hanya jika sinkronisasi runtime tidak aktif
      setTimeout(() => {
        let closed = false;
        if (window.opener && !window.opener.closed) {
          try {
            window.close();
            closed = true;
          } catch (e) {}
        }
        setTimeout(() => {
          if (!closed && !runtimeSynced) {
            window.location.replace(targetWaUrl);
          } else if (!closed && runtimeSynced) {
            showAlert(CONFIG.isEn ? 'Connected to extension! You can close this tab and return to WhatsApp Web.' : 'Berhasil terhubung ke ekstensi! Anda dapat menutup tab ini dan kembali ke WhatsApp Web.', true);
          }
        }, 350);
      }, 1200);
    }

    // Jika sudah login saat halaman dibuka:
    if (CONFIG.isLoggedIn && CONFIG.isQuotaExhausted) {
      dispatchLogoutLockToExtension();
    } else if (CONFIG.isLoggedIn && CONFIG.authPayload) {
      dispatchToExtension(CONFIG.authPayload.token, CONFIG.authPayload.user);

      const copyBtn = document.getElementById('btn-copy-token');
      if (copyBtn) {
        copyBtn.addEventListener('click', () => {
          navigator.clipboard.writeText(CONFIG.authPayload.token).then(() => {
            copyBtn.textContent = '✅ Token Berhasil Disalin!';
            setTimeout(() => { copyBtn.textContent = '📋 Salin Token Lisensi'; }, 2500);
          });
        });
      }
    }

    // Inisialisasi Google Identity Services (GIS)
    let gisInitialized = false;
    function renderGoogleBtn(isRegisterMode) {
      const container = document.getElementById('google-btn-container');
      if (!container || !window.google || !window.google.accounts || !window.google.accounts.id) return;
      container.innerHTML = '';
      window.google.accounts.id.renderButton(container, {
        theme: 'outline',
        size: 'large',
        width: 320,
        text: isRegisterMode ? 'signup_with' : 'signin_with',
        locale: CONFIG.isEn ? 'en' : 'id',
        shape: 'rectangular',
        logo_alignment: 'left'
      });
    }

    function setupGIS() {
      if (!CONFIG.googleClientId) return;
      if (window.google && window.google.accounts && window.google.accounts.id) {
        try {
          if (!gisInitialized) {
            window.google.accounts.id.initialize({
              client_id: CONFIG.googleClientId,
              callback: handleGoogleCredential,
              auto_select: false,
              cancel_on_tap_outside: true
            });
            gisInitialized = true;
          }
          renderGoogleBtn(CONFIG.action === 'register');
        } catch (e) {
          console.warn('[WABLAST] GIS Init error:', e);
        }
      } else {
        setTimeout(setupGIS, 150);
      }
    }

    async function handleGoogleCredential(response) {
      if (!response || !response.credential) {
        showAlert(CONFIG.isEn ? 'Failed to receive Google account. Please try again.' : 'Gagal menerima akun Google. Silakan coba lagi.');
        return;
      }
      showAlert(CONFIG.isEn ? 'Checking your Google account...' : 'Memeriksa akun Google Anda...', true);
      try {
        const res = await fetch('api.php/api/v1/auth/google', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Client-Platform': 'chrome-extension' },
          body: JSON.stringify({ credential: response.credential, action: 'login' })
        });
        const json = await res.json();
        if (!res.ok || !json.success) {
          const meta = json.meta || {};
          if (res.status === 404 || meta.unregistered) {
            const p = meta.google_profile || {};
            if (nativeForm) nativeForm.style.display = 'none';
            if (regForm) regForm.style.display = 'block';
            if (toggleModeBtn) toggleModeBtn.textContent = CONFIG.isEn ? 'Already have an account? Sign in here' : 'Sudah punya akun? Masuk di sini';
            const credEl = document.getElementById('reg-google-cred');
            if (credEl) credEl.value = response.credential;
            const uEl = document.getElementById('reg-username');
            if (uEl && p.suggested_username) uEl.value = p.suggested_username;
            const fEl = document.getElementById('reg-fullname');
            if (fEl && p.name) fEl.value = p.name;
            const pwGroup = document.getElementById('reg-password-group');
            const pwEl = document.getElementById('reg-password');
            if (pwGroup) pwGroup.style.display = 'none';
            if (pwEl) pwEl.required = false;
            const regBtn = document.getElementById('btn-register-submit');
            if (regBtn) regBtn.textContent = CONFIG.isEn ? 'Complete Registration' : 'Selesaikan Pendaftaran';
            showAlert(CONFIG.isEn
              ? ('Google account (' + (p.email || '') + ') is not registered yet. Enter your WhatsApp number to sign up.')
              : ('Akun Google (' + (p.email || '') + ') belum terdaftar. Lengkapi No. WhatsApp untuk mendaftar.'));
            const phoneEl = document.getElementById('reg-phone');
            if (phoneEl) setTimeout(() => phoneEl.focus(), 150);
            return;
          }
          throw new Error(json.error?.message || json.error || json.message || (CONFIG.isEn ? 'Failed to sign in with Google.' : 'Gagal masuk dengan Google.'));
        }
        onLoginSuccess(json.data);
      } catch (err) {
        showAlert(err.message || (CONFIG.isEn ? 'Failed to sign in with Google.' : 'Gagal masuk dengan Google.'));
      }
    }

    // Form Login Native
    const nativeForm = document.getElementById('native-login-form');
    if (nativeForm) {
      nativeForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const username = document.getElementById('input-username').value.trim();
        const password = document.getElementById('input-password').value;
        const btn = document.getElementById('btn-native-submit');
        if (!username || !password) return;

        btn.disabled = true;
        btn.textContent = CONFIG.isEn ? 'Verifying...' : 'Memverifikasi...';
        try {
          const res = await fetch('api.php/api/v1/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Client-Platform': 'chrome-extension' },
            body: JSON.stringify({ username, password })
          });
          const json = await res.json();
          if (!res.ok || !json.success) {
            throw new Error(json.error?.message || json.error || json.message || (CONFIG.isEn ? 'Invalid username or password.' : 'Username atau password salah.'));
          }
          onLoginSuccess(json.data);
        } catch (err) {
          showAlert(err.message || (CONFIG.isEn ? 'Sign in failed.' : 'Login gagal.'));
          btn.disabled = false;
          btn.textContent = CONFIG.isEn ? 'Sign In & Connect' : 'Masuk & Hubungkan';
        }
      });
    }

    // Toggle Masuk <-> Daftar di dalam ext_auth.php
    const regForm = document.getElementById('native-register-form');
    const toggleModeBtn = document.getElementById('btn-toggle-auth-mode');
    if (toggleModeBtn && nativeForm && regForm) {
      toggleModeBtn.addEventListener('click', () => {
        const isReg = regForm.style.display !== 'none';
        const nextIsReg = !isReg;
        regForm.style.display = nextIsReg ? 'block' : 'none';
        nativeForm.style.display = nextIsReg ? 'none' : 'block';
        toggleModeBtn.textContent = nextIsReg
          ? (CONFIG.isEn ? 'Already have an account? Sign in here' : 'Sudah punya akun? Masuk di sini')
          : (CONFIG.isEn ? 'Sign Up with Google' : 'Daftar Dengan Google');
        const divider = document.getElementById('auth-divider');
        if (divider) {
          divider.textContent = nextIsReg
            ? (CONFIG.isEn ? 'or sign up with account' : 'atau daftar dengan akun')
            : (CONFIG.isEn ? 'or sign in with account' : 'atau masuk dengan akun');
        }
        const sub = document.getElementById('page-subtitle');
        if (sub) {
          sub.textContent = nextIsReg
            ? (CONFIG.isEn ? 'Create a new WA Blast account to start using all features' : 'Buat akun WA Blast baru untuk mulai menggunakan semua fitur')
            : (CONFIG.isEn ? 'Sign in with your WA Blast account to start using all features' : 'Masuk dengan akun WA Blast Anda untuk mulai menggunakan semua fitur');
        }
        renderGoogleBtn(nextIsReg);
      });
    }

    if (regForm) {
      regForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const googleCred = (document.getElementById('reg-google-cred')?.value || '').trim();
        const username = document.getElementById('reg-username').value.trim();
        const cc = (document.getElementById('regCountryCode')?.value || '62').replace(/\D+/g, '');
        let rawPhone = document.getElementById('reg-phone').value.trim().replace(/\D+/g, '');
        if (rawPhone.startsWith('0')) rawPhone = rawPhone.slice(1);
        const phone = (rawPhone && !rawPhone.startsWith(cc)) ? (cc + rawPhone) : rawPhone;
        const full_name = document.getElementById('reg-fullname').value.trim();
        const gender = document.getElementById('reg-gender')?.value || '';
        const birth_date = document.getElementById('reg-birthdate')?.value || '';
        const password = document.getElementById('reg-password').value;
        const btn = document.getElementById('btn-register-submit');
        if (!username || !phone || (!googleCred && !password)) return;

        btn.disabled = true;
        btn.textContent = CONFIG.isEn ? 'Registering...' : 'Mendaftarkan...';
        try {
          if (googleCred) {
            const gRes = await fetch('api.php/api/v1/auth/google', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Client-Platform': 'chrome-extension' },
              body: JSON.stringify({
                credential: googleCred,
                action: 'register',
                username,
                full_name,
                phone,
                gender,
                birth_date
              })
            });
            const gJson = await gRes.json();
            if (!gRes.ok || !gJson.success) {
              throw new Error(gJson.error?.message || gJson.error || gJson.message || (CONFIG.isEn ? 'Registration failed.' : 'Gagal mendaftar.'));
            }
            onLoginSuccess(gJson.data);
            return;
          }

          const res = await fetch('api.php/api/v1/auth/register', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Client-Platform': 'chrome-extension' },
            body: JSON.stringify({ username, phone, full_name, gender, birth_date, password })
          });
          const json = await res.json();
          if (!res.ok || !json.success) {
            throw new Error(json.error?.message || json.error || json.message || (CONFIG.isEn ? 'Registration failed.' : 'Gagal mendaftar.'));
          }
          const loginRes = await fetch('api.php/api/v1/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Client-Platform': 'chrome-extension' },
            body: JSON.stringify({ username, password })
          });
          const loginJson = await loginRes.json();
          if (!loginRes.ok || !loginJson.success) {
            throw new Error(loginJson.error?.message || (CONFIG.isEn ? 'Account created, please sign in.' : 'Akun dibuat, silakan masuk.'));
          }
          onLoginSuccess(loginJson.data);
        } catch (err) {
          showAlert(err.message || (CONFIG.isEn ? 'Registration failed.' : 'Pendaftaran gagal.'));
          btn.disabled = false;
          btn.textContent = googleCred
            ? (CONFIG.isEn ? 'Complete Registration' : 'Selesaikan Pendaftaran')
            : (CONFIG.isEn ? 'Sign Up & Sign In' : 'Daftar & Masuk');
        }
      });
    }

    function onLoginSuccess(data) {
      const token = data.api_token || data.token;
      const user = data.user || {};
      const quota = data.quota || null;
      const isPro = !!(user.is_pro || user.role === 'superadmin' || user.subscription_tier === 'pro' || user.subscription_tier === 'lifetime');

      if (!isPro && quota && typeof quota.remaining === 'number' && quota.remaining <= 0) {
        dispatchLogoutLockToExtension();
        const loginBox = document.getElementById('login-box');
        const lockBox = document.getElementById('dynamic-quota-lock-box');
        const badgeEl = document.getElementById('dyn-quota-badge');
        const descEl = document.getElementById('dyn-quota-desc');
        if (loginBox) loginBox.style.display = 'none';
        if (badgeEl) {
          badgeEl.textContent = (CONFIG.isEn ? '⚠ Free Quota Reached ' : '⚠ Kuota Paket Free Habis ') + '(' + (quota.used || 0) + '/' + (quota.limit || 10) + ')';
        }
        if (descEl) {
          const uName = user.full_name || user.username || (CONFIG.isEn ? 'User' : 'Pengguna');
          descEl.textContent = CONFIG.isEn
            ? ('Hi ' + uName + ', your Free plan quota (' + (quota.limit || 10) + ' messages) has been used up. Upgrade to WA Blast Pro to unlock Chrome Extension access.')
            : ('Halo ' + uName + ', kuota gratis akun Anda (' + (quota.limit || 10) + ' pesan) sudah terpakai habis. Upgrade ke Paket Pro untuk membuka kembali akses Ekstensi Chrome.');
        }
        if (lockBox) lockBox.style.display = 'block';
        showAlert(CONFIG.isEn ? 'Free plan message quota exhausted. Please upgrade to Pro.' : 'Kuota pesan paket Free sudah habis. Silakan Upgrade ke Paket Pro.');
        return;
      }

      if (!token) {
        showAlert(CONFIG.isEn ? 'Failed to connect account. Please try again.' : 'Gagal menghubungkan akun. Silakan coba lagi.');
        return;
      }

      const loginBox = document.getElementById('login-box');
      const successBox = document.getElementById('success-box');
      if (loginBox) loginBox.style.display = 'none';
      if (successBox) {
        successBox.style.display = 'block';
        document.getElementById('success-user-text').textContent = (CONFIG.isEn ? 'Welcome, ' : 'Selamat datang, ') + (user.full_name || user.username || (CONFIG.isEn ? 'User' : 'Pengguna')) + '.';
      }

      showAlert(CONFIG.isEn ? 'Signed in! Connecting to WhatsApp Web...' : 'Berhasil masuk! Menghubungkan ke WhatsApp Web...', true);
      dispatchToExtension(token, user);
    }

    if (!CONFIG.isLoggedIn && CONFIG.action !== 'logout') {
      setupGIS();
      if (CONFIG.action === 'login') {
        const uInput = document.getElementById('input-username');
        if (uInput) setTimeout(() => uInput.focus(), 250);
      } else if (CONFIG.action === 'register') {
        const rInput = document.getElementById('reg-username');
        if (rInput) setTimeout(() => rInput.focus(), 250);
      }
    }

    // Country Picker Modal (Parity with index.html & js/country_codes.js)
    (function initCountryPicker() {
      const regCountryBtn = document.getElementById('regCountryBtn');
      const regCountryFlag = document.getElementById('regCountryFlag');
      const regCountryFlagFallback = document.getElementById('regCountryFlagFallback');
      const regCountryDialText = document.getElementById('regCountryDialText');
      const regCountryCode = document.getElementById('regCountryCode');
      const countryModal = document.getElementById('countryModal');
      const countryModalClose = document.getElementById('countryModalClose');
      const countrySearchInput = document.getElementById('countrySearchInput');
      const countrySearchClear = document.getElementById('countrySearchClear');
      const countryItemsList = document.getElementById('countryItemsList');
      const countryEmptyView = document.getElementById('countryEmptyView');
      const regPhone = document.getElementById('reg-phone');
      const allCountries = window.COUNTRY_CODES || [];
      let currentSelectedCountry = allCountries.find((c) => c.code === 'ID') || { name: 'Indonesia', code: 'ID', dial: '62', flag: '🇮🇩' };

      function updateCountryTrigger(c) {
        if (!c) return;
        currentSelectedCountry = c;
        if (regCountryCode) { regCountryCode.value = c.dial; regCountryCode.dataset.iso = c.code; }
        if (regCountryFlag) { regCountryFlag.src = 'https://flagcdn.com/w40/' + c.code.toLowerCase() + '.png'; regCountryFlag.alt = c.code; regCountryFlag.style.display = 'inline-block'; }
        if (regCountryFlagFallback) { regCountryFlagFallback.textContent = c.flag; regCountryFlagFallback.style.display = 'none'; }
        if (regCountryDialText) regCountryDialText.textContent = '+' + c.dial;
      }

      function renderCountryList(filterText) {
        if (!countryItemsList) return;
        const q = (filterText || '').toLowerCase().trim();
        const qDial = q.replace(/^\+/, '');
        let matchedCount = 0;
        const fragment = document.createDocumentFragment();
        for (let i = 0; i < allCountries.length; i++) {
          const c = allCountries[i];
          const match = !q || c.name.toLowerCase().includes(q) || c.code.toLowerCase().includes(q) || c.dial.includes(qDial);
          if (!match) continue;
          matchedCount++;
          const isSelected = c.code === currentSelectedCountry.code;
          const item = document.createElement('div');
          item.className = 'country-row-item' + (isSelected ? ' selected' : '');
          item.innerHTML = `<img class="country-row-flag" src="https://flagcdn.com/w40/${c.code.toLowerCase()}.png" loading="lazy" alt="${c.code}" width="24" height="17" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-block';"><span style="display:none;">${c.flag}</span><span class="country-row-name"></span><span class="country-row-dial">+${c.dial}</span>`;
          item.querySelector('.country-row-name').textContent = c.name;
          item.addEventListener('click', () => {
            updateCountryTrigger(c);
            closeCountryModal();
            if (regPhone) regPhone.focus();
          });
          fragment.appendChild(item);
        }
        countryItemsList.innerHTML = '';
        countryItemsList.appendChild(fragment);
        if (countryEmptyView) countryEmptyView.style.display = matchedCount === 0 ? 'block' : 'none';
        if (countrySearchClear) countrySearchClear.style.display = q.length > 0 ? 'flex' : 'none';
      }

      function openCountryModal() {
        if (!countryModal) return;
        countryModal.classList.add('open');
        if (regCountryBtn) regCountryBtn.setAttribute('aria-expanded', 'true');
        if (countrySearchInput) countrySearchInput.value = '';
        renderCountryList('');
        setTimeout(() => {
          if (countrySearchInput) countrySearchInput.focus();
          const sel = countryItemsList?.querySelector('.country-row-item.selected');
          if (sel) sel.scrollIntoView({ block: 'nearest' });
        }, 60);
      }

      function closeCountryModal() {
        if (!countryModal) return;
        countryModal.classList.remove('open');
        if (regCountryBtn) regCountryBtn.setAttribute('aria-expanded', 'false');
      }

      if (regCountryBtn) regCountryBtn.addEventListener('click', (e) => { e.preventDefault(); openCountryModal(); });
      if (countryModalClose) countryModalClose.addEventListener('click', closeCountryModal);
      if (countryModal) countryModal.addEventListener('click', (e) => { if (e.target === countryModal) closeCountryModal(); });
      if (countrySearchInput) countrySearchInput.addEventListener('input', (e) => renderCountryList(e.target.value));
      if (countrySearchClear) countrySearchClear.addEventListener('click', () => { if (countrySearchInput) { countrySearchInput.value = ''; countrySearchInput.focus(); } renderCountryList(''); });
    })();
  </script>
</body>
</html>
