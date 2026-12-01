<?php
declare(strict_types=1);

define('APP_SECURE', true);

/**
 * Halaman Checkout & Pembayaran Mandiri Kustom (Paywuz Gateway)
 * File: checkout.php
 */

$BASE = __DIR__;
$CFG = require $BASE . '/config.php';

if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require_once $BASE . '/lib/db.php';
require_once $BASE . '/lib/settings.php';
require_once $BASE . '/lib/auth.php';
require_once $BASE . '/lib/paywuz.php';
require_once $BASE . '/lib/bank_svgs.php';

// Inisialisasi koneksi database
Db::connect($CFG['db'] ?? []);

// Pastikan session aktif
Auth::startSession($CFG['app'] ?? []);
$user = Auth::user();

// Jika belum login, redirect ke login (index.html) dengan info plan
$plan = strtolower(trim((string) ($_GET['plan'] ?? 'monthly')));
if ($plan !== 'yearly') {
    $plan = 'monthly';
}

if (!$user) {
    header('Location: ./?plan=' . urlencode($plan) . '&notice=login_required');
    exit;
}

$monthlyPrice = Settings::getInt('PLAN_PRICE_MONTHLY', 49999);
$yearlyPrice = Settings::getInt('PLAN_PRICE_YEARLY', 499999);

$planName = ($plan === 'yearly') ? 'Paket Tahunan WA-Blast Pro' : 'Paket Bulanan WA-Blast Pro';
$planPrice = ($plan === 'yearly') ? $yearlyPrice : $monthlyPrice;
$planPeriod = ($plan === 'yearly') ? '12 Bulan (1 Tahun)' : '1 Bulan (30 Hari)';
$planSavings = ($plan === 'yearly') ? 'Hemat Ekstra Tahunan' : 'Fleksibel Tiap Bulan';

// Ambil metode pembayaran aktif beserta fee dari Paywuz v2
$paywuzMethodsRes = Paywuz::getPaymentMethods($planPrice);
$paywuzMethodsMap = [];
if ($paywuzMethodsRes['ok'] && !empty($paywuzMethodsRes['data']) && is_array($paywuzMethodsRes['data'])) {
    foreach ($paywuzMethodsRes['data'] as $pm) {
        if (!empty($pm['code'])) {
            $paywuzMethodsMap[$pm['code']] = $pm;
        }
    }
}

// Helper hitung fee Paywuz berdasarkan nominal
$calculateFee = function (string $code, int $amount) use ($paywuzMethodsMap): int {
    if (isset($paywuzMethodsMap[$code])) {
        $f = $paywuzMethodsMap[$code]['fee'] ?? [];
        // Di Paywuz v2, field amount sudah terhitung langsung jika amount dikirimkan di query
        if (isset($f['amount']) && is_numeric($f['amount'])) {
            return (int) $f['amount'];
        }
        $flat = (int) ($f['flat'] ?? $f['flatIdr'] ?? $f['flat_idr'] ?? 0);
        $percent = (float) ($f['percent'] ?? 0);
        if ($percent > 0) {
            return (int) round($flat + ($amount * ($percent / 100)));
        }
        $bps = (int) ($f['percentBps'] ?? $f['percent_bps'] ?? 0);
        if ($bps > 0) {
            return (int) round($flat + (($amount * $bps) / 10000));
        }
        return $flat;
    }
    // Fallback fee standar jika API Paywuz offline/tidak terjangkau
    if ($code === 'QRIS') {
        return (int) round(290 + ($amount * 0.007));
    }
    if ($code === 'BCAVA') {
        return 4900;
    }
    if (in_array($code, ['ALFAMART', 'INDOMARET'], true)) {
        return 3000;
    }
    if (substr($code, -2) === 'VA') {
        return 3400;
    }
    return 0;
};

// Helper logo dan inisial fallback bank
function getMethodBadgeInfo($code) {
    $inlineLogo = function_exists('getBankSvgInline') ? getBankSvgInline($code) : '';
    switch ($code) {
        case 'QRIS': return ['cls' => 'qris', 'text' => 'QRIS', 'logo' => $inlineLogo ?: 'img/banks/qris.svg'];
        case 'BCAVA': return ['cls' => 'bca', 'text' => 'BCA', 'logo' => $inlineLogo ?: 'img/banks/bca.svg'];
        case 'BNIVA': return ['cls' => 'bni', 'text' => 'BNI', 'logo' => $inlineLogo ?: 'img/banks/bni.svg'];
        case 'BRIVA': return ['cls' => 'bri', 'text' => 'BRI', 'logo' => $inlineLogo ?: 'img/banks/bri.svg'];
        case 'BSIVA': return ['cls' => 'bsi', 'text' => 'BSI', 'logo' => $inlineLogo ?: 'img/banks/bsi.svg'];
        case 'MANDIRIVA': return ['cls' => 'mandiri', 'text' => 'MDR', 'logo' => $inlineLogo ?: 'img/banks/mandiri.svg'];
        case 'CIMBVA': return ['cls' => 'cimb', 'text' => 'CIMB', 'logo' => $inlineLogo ?: 'img/banks/cimb.svg'];
        case 'DANAMONVA': return ['cls' => 'danamon', 'text' => 'DNM', 'logo' => $inlineLogo ?: 'img/banks/danamon.svg'];
        case 'MAYBANKVA': return ['cls' => 'maybank', 'text' => 'MYB', 'logo' => $inlineLogo ?: 'img/banks/maybank.svg'];
        case 'OCBCVA': return ['cls' => 'ocbc', 'text' => 'OCBC', 'logo' => $inlineLogo ?: 'img/banks/ocbc.svg'];
        case 'PERMATAVA': return ['cls' => 'permata', 'text' => 'PRM', 'logo' => $inlineLogo ?: 'img/banks/permata.svg'];
        case 'ALFAMART': return ['cls' => 'alfa', 'text' => 'ALFA', 'logo' => $inlineLogo ?: 'img/banks/alfamart.svg'];
        case 'INDOMARET': return ['cls' => 'indo', 'text' => 'INDO', 'logo' => $inlineLogo ?: 'img/banks/indomaret.svg'];
        default: return ['cls' => '', 'text' => 'PAY', 'logo' => null];
    }
}

// Konfigurasi status & aktivasi QRIS dari Settings (Default: Aktif Normal)
$qrisEnabled = (string) Settings::get('PAYWUZ_QRIS_ENABLED', '1') !== '0';
$qrisStatus = (string) Settings::get('PAYWUZ_QRIS_STATUS', 'normal');
$qrisBadge = ($qrisStatus === 'maintenance') ? 'Gangguan' : 'Rekomendasi';

// Daftar metode pembayaran yang didukung (Murni Custom On-Page tanpa redirect keluar)
// QRIS diletakkan di bagian paling atas sesuai preferensi pengguna
$availableMethods = [];

// 1. Masukkan QRIS di bagian TERATAS jika diaktifkan
if ($qrisEnabled) {
    $availableMethods[] = [
        'category_id' => 'qris',
        'category' => 'QRIS Instan (Semua E-Wallet & Mobile Banking)',
        'items' => [
            [
                'code' => 'QRIS',
                'name' => 'QRIS (Semua E-Wallet & M-Banking)',
                'desc' => 'GoPay, OVO, DANA, ShopeePay, BCA, Mandiri, BRI, BNI & Semua M-Banking',
                'badge' => $qrisBadge,
                'fee' => $calculateFee('QRIS', $planPrice),
                'fee_label' => 'Rp ' . number_format($calculateFee('QRIS', $planPrice), 0, ',', '.'),
                'icon' => 'qr_code_2'
            ]
        ]
    ];
}

// 2. Metode Virtual Account Bank
$availableMethods[] = [
    'category_id' => 'va',
    'category' => 'Virtual Account Bank',
    'items' => [
        [
            'code' => 'BCAVA',
            'name' => 'BCA Virtual Account',
            'desc' => 'BCA Mobile, myBCA, KlikBCA & ATM BCA',
            'badge' => null,
            'fee' => $calculateFee('BCAVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('BCAVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'BRIVA',
            'name' => 'BRI Virtual Account (BRIVA)',
            'desc' => 'BRImo, Internet Banking & ATM BRI',
            'badge' => null,
            'fee' => $calculateFee('BRIVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('BRIVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'BNIVA',
            'name' => 'BNI Virtual Account',
            'desc' => 'BNI Mobile Banking, BNI Direct & ATM BNI',
            'badge' => null,
            'fee' => $calculateFee('BNIVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('BNIVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'MANDIRIVA',
            'name' => 'Mandiri Virtual Account',
            'desc' => 'Livin by Mandiri & ATM Mandiri',
            'badge' => null,
            'fee' => $calculateFee('MANDIRIVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('MANDIRIVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'BSIVA',
            'name' => 'BSI Virtual Account',
            'desc' => 'BSI Mobile, Net Banking & ATM BSI',
            'badge' => null,
            'fee' => $calculateFee('BSIVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('BSIVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'DANAMONVA',
            'name' => 'Danamon Virtual Account',
            'desc' => 'D-Bank PRO & ATM Danamon',
            'badge' => null,
            'fee' => $calculateFee('DANAMONVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('DANAMONVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'CIMBVA',
            'name' => 'CIMB Niaga Virtual Account',
            'desc' => 'OCTO Mobile, OCTO Clicks & ATM CIMB',
            'badge' => null,
            'fee' => $calculateFee('CIMBVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('CIMBVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'MAYBANKVA',
            'name' => 'Maybank Virtual Account',
            'desc' => 'M2U ID App, M2U Web & ATM Maybank',
            'badge' => null,
            'fee' => $calculateFee('MAYBANKVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('MAYBANKVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'OCBCVA',
            'name' => 'OCBC Virtual Account',
            'desc' => 'OCBC Mobile, Internet Banking & ATM OCBC',
            'badge' => null,
            'fee' => $calculateFee('OCBCVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('OCBCVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ],
        [
            'code' => 'PERMATAVA',
            'name' => 'Permata Virtual Account',
            'desc' => 'PermataME, Internet Banking & ATM Alto',
            'badge' => null,
            'fee' => $calculateFee('PERMATAVA', $planPrice),
            'fee_label' => 'Rp ' . number_format($calculateFee('PERMATAVA', $planPrice), 0, ',', '.'),
            'icon' => 'account_balance'
        ]
    ]
];

$configured = Paywuz::isConfigured();
$defaultMethod = (string) Settings::get('PAYWUZ_DEFAULT_METHOD', 'QRIS');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pembayaran Langganan - WA-Blast Pro</title>
  <link rel="icon" type="image/png" href="img/favicon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg: #f8fafc;
      --surface: #ffffff;
      --card-border: #e2e8f0;
      --text: #0f172a;
      --text-muted: #64748b;
      --primary: #10b981;
      --primary-hover: #059669;
      --primary-subtle: rgba(16, 185, 129, 0.08);
      --primary-border: rgba(16, 185, 129, 0.35);
      --brand: #2563eb;
      --accent: #f59e0b;
      --danger: #ef4444;
      --radius: 14px;
      --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
      --shadow: 0 4px 16px -2px rgba(15, 23, 42, 0.08);
      --shadow-lg: 0 10px 25px -3px rgba(15, 23, 42, 0.1);
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body {
      width: 100%;
      max-width: 100%;
      overflow-x: hidden;
      -webkit-text-size-adjust: 100%;
    }
    body {
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
      padding: 32px 16px;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
    }

    .container {
      width: 100%;
      max-width: 1160px;
      margin: 0 auto;
    }

    /* Header Nav */
    .header-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 24px;
      gap: 12px;
      width: 100%;
    }
    .back-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      text-decoration: none;
      color: var(--text-muted);
      font-size: 13.5px;
      font-weight: 600;
      padding: 8px 14px;
      border-radius: 8px;
      background: var(--surface);
      border: 1px solid var(--card-border);
      transition: all 0.2s;
      flex-shrink: 0;
    }
    .back-btn:hover {
      color: var(--text);
      border-color: #cbd5e1;
      background: #f1f5f9;
    }
    .brand-title {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 16px;
      font-weight: 700;
      color: var(--text);
      text-align: right;
    }

    /* Layout Checkout */
    .checkout-grid {
      display: grid;
      grid-template-columns: 1fr 400px;
      gap: 28px;
      align-items: start;
      width: 100%;
    }

    @media (max-width: 960px) {
      .checkout-grid {
        grid-template-columns: 100% !important;
        gap: 20px;
      }
    }

    /* Cards */
    .card {
      background: var(--surface);
      border-radius: var(--radius);
      border: 1px solid var(--card-border);
      box-shadow: var(--shadow-sm);
      padding: 24px;
      margin-bottom: 20px;
      width: 100%;
      box-sizing: border-box;
    }
    .card-title {
      font-size: 17px;
      font-weight: 800;
      margin-bottom: 6px;
      color: var(--text);
      letter-spacing: -0.3px;
    }
    .card-subtitle {
      font-size: 13px;
      color: var(--text-muted);
      margin-bottom: 18px;
    }

    /* Pilihan Metode Pembayaran */
    .category-tabs {
      display: flex;
      gap: 8px;
      margin-bottom: 20px;
      overflow-x: auto;
      padding-bottom: 6px;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: none;
      width: 100%;
    }
    .category-tabs::-webkit-scrollbar {
      display: none;
    }
    .cat-tab {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 14px;
      border-radius: 20px;
      background: #f1f5f9;
      border: 1px solid var(--card-border);
      font-size: 13px;
      font-weight: 600;
      color: var(--text-muted);
      cursor: pointer;
      white-space: nowrap;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
      user-select: none;
      flex-shrink: 0;
    }
    .cat-tab:hover {
      background: #e2e8f0;
      color: var(--text);
    }
    .cat-tab.active {
      background: var(--primary);
      color: #ffffff;
      border-color: var(--primary);
      box-shadow: 0 2px 8px rgba(16, 185, 129, 0.25);
    }
    .cat-tab .badge-count {
      font-size: 11px;
      padding: 1px 6px;
      border-radius: 10px;
      background: rgba(0, 0, 0, 0.08);
    }
    .cat-tab.active .badge-count {
      background: rgba(255, 255, 255, 0.25);
      color: #ffffff;
    }

    .method-group-section {
      width: 100%;
    }

    .method-group-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin: 18px 0 12px 0;
    }
    .method-group-title {
      font-size: 11.5px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #94a3b8;
    }

    .method-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
      margin-bottom: 16px;
      width: 100%;
    }

    @media (max-width: 768px) {
      .method-grid {
        grid-template-columns: minmax(0, 1fr) !important;
      }
    }

    .method-card {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 14px 16px;
      border-radius: 14px;
      border: 1.5px solid var(--card-border);
      background: var(--surface);
      cursor: pointer;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
      user-select: none;
      position: relative;
      width: 100%;
      box-sizing: border-box;
      min-width: 0;
    }
    .method-card.full-width {
      grid-column: 1 / -1;
    }
    .method-card:hover {
      border-color: #94a3b8;
      background: #f8fafc;
      transform: translateY(-1px);
      box-shadow: var(--shadow-sm);
    }
    .method-card.selected {
      border-color: var(--primary);
      background: #f0fdf4;
      box-shadow: 0 0 0 1.5px var(--primary), 0 2px 8px rgba(16, 185, 129, 0.12);
    }
    .method-card.disabled,
    .method-card.disabled:hover {
      opacity: 0.6;
      cursor: not-allowed !important;
      background: #f8fafc !important;
      border-color: #e2e8f0 !important;
      transform: none !important;
      box-shadow: none !important;
    }
    .method-card.disabled .radio-circle {
      border-color: #cbd5e1 !important;
      background: #f1f5f9 !important;
    }
    .method-card.disabled .radio-circle::after {
      display: none !important;
    }

    .bank-logo-badge {
      width: 60px;
      height: 38px;
      border-radius: 8px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 4px 6px;
      flex-shrink: 0;
      box-shadow: 0 1px 3px rgba(0,0,0,0.04);
      overflow: hidden;
    }
    .bank-logo-badge img {
      max-width: 100%;
      max-height: 100%;
      width: auto;
      height: auto;
      object-fit: contain;
      display: block;
    }
    .bank-logo-badge.qris {
      background: #ffffff;
      border-color: #fecaca;
    }
    .bank-logo-fallback {
      font-weight: 800;
      font-size: 11px;
      letter-spacing: -0.2px;
    }
    .bank-logo-badge.bca .bank-logo-fallback { color: #005696; }
    .bank-logo-badge.bni .bank-logo-fallback { color: #f15a24; }
    .bank-logo-badge.bri .bank-logo-fallback { color: #00529c; }
    .bank-logo-badge.bsi .bank-logo-fallback { color: #00a39d; }
    .bank-logo-badge.mandiri .bank-logo-fallback { color: #002d62; }
    .bank-logo-badge.cimb .bank-logo-fallback { color: #ed1c24; }
    .bank-logo-badge.danamon .bank-logo-fallback { color: #ff6600; }
    .bank-logo-badge.maybank .bank-logo-fallback { color: #ffb81c; }
    .bank-logo-badge.ocbc .bank-logo-fallback { color: #e52329; }
    .bank-logo-badge.permata .bank-logo-fallback { color: #009900; }
    .bank-logo-badge.alfa .bank-logo-fallback { color: #ed1c24; }
    .bank-logo-badge.indo .bank-logo-fallback { color: #005ba4; }

    .radio-circle {
      width: 20px;
      height: 20px;
      border-radius: 50%;
      border: 2px solid #cbd5e1;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      transition: all 0.2s;
    }
    .method-card.selected .radio-circle {
      border-color: var(--primary);
    }
    .radio-circle::after {
      content: '';
      width: 9px;
      height: 9px;
      border-radius: 50%;
      background: var(--primary);
      transform: scale(0);
      transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .method-card.selected .radio-circle::after {
      transform: scale(1);
    }

    .method-info {
      flex: 1 1 auto;
      min-width: 0;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }
    .method-name {
      font-size: 13.5px;
      font-weight: 700;
      color: var(--text);
      line-height: 1.35;
      word-break: break-word;
    }
    .method-desc {
      font-size: 11.5px;
      color: var(--text-muted);
      line-height: 1.4;
      word-break: break-word;
    }
    .method-badge-row {
      display: flex;
      align-items: center;
      margin-top: 3px;
    }
    .method-badge {
      font-size: 10px;
      font-weight: 700;
      padding: 2px 8px;
      border-radius: 6px;
      background: #e0f2fe;
      color: #0369a1;
      line-height: 1.3;
      white-space: nowrap;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }
    .badge-recommend {
      background: #dcfce7;
      color: #15803d;
    }
    .badge-warning {
      background: #fee2e2;
      color: #dc2626;
      border: 1px solid #fca5a5;
    }

    /* Mobile Responsive Super Halus & Premium (iOS & Android) */
    @media (max-width: 600px) {
      body {
        padding: 12px 10px !important;
      }
      .container {
        padding: 0 !important;
      }
      .header-bar {
        margin-bottom: 14px !important;
        flex-direction: row !important;
        justify-content: space-between !important;
      }
      .back-btn {
        padding: 6px 10px !important;
        font-size: 12px !important;
        gap: 6px !important;
      }
      .brand-title {
        font-size: 12.5px !important;
        gap: 6px !important;
      }
      .brand-title img {
        width: 20px !important;
        height: 20px !important;
      }
      .card {
        padding: 14px 12px !important;
        border-radius: 12px !important;
        margin-bottom: 12px !important;
      }
      .card-title {
        font-size: 15px !important;
      }
      .card-subtitle {
        font-size: 12px !important;
        margin-bottom: 12px !important;
      }
      .category-tabs {
        margin-bottom: 12px !important;
        gap: 6px !important;
      }
      .cat-tab {
        padding: 6px 11px !important;
        font-size: 12px !important;
      }
      .method-group-header {
        margin: 12px 0 8px 0 !important;
      }
      .method-group-title {
        font-size: 10.5px !important;
      }
      .method-grid {
        gap: 8px !important;
        margin-bottom: 12px !important;
      }
      .method-card {
        padding: 10px 10px !important;
        gap: 10px !important;
        border-radius: 10px !important;
      }
      .bank-logo-badge {
        width: 48px !important;
        height: 30px !important;
        padding: 2px 4px !important;
        border-radius: 6px !important;
      }
      .radio-circle {
        width: 18px !important;
        height: 18px !important;
      }
      .radio-circle::after {
        width: 8px !important;
        height: 8px !important;
      }
      .method-name {
        font-size: 12.5px !important;
      }
      .method-desc {
        font-size: 11px !important;
      }
      .summary-card {
        position: static !important;
        padding: 16px 14px !important;
        border-radius: 14px !important;
      }
      .plan-title {
        font-size: 18px !important;
      }
      .price-breakdown-box {
        padding: 12px 14px !important;
      }
      .total-price-box {
        padding: 12px 14px !important;
      }
      .price-val {
        font-size: 20px !important;
      }
      .btn-pay {
        padding: 13px 16px !important;
        font-size: 15px !important;
      }
    }
    /* Rincian Pesanan (Kanan) - High-End Fintech / SaaS Style */
    .summary-card {
      position: sticky;
      top: 24px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.05), 0 1px 3px rgba(0, 0, 0, 0.02);
      padding: 26px;
      transition: all 0.2s ease;
      width: 100%;
      box-sizing: border-box;
    }
    .summary-card:hover {
      box-shadow: 0 10px 28px -4px rgba(15, 23, 42, 0.08);
    }
    .plan-tag {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      padding: 5px 12px;
      border-radius: 20px;
      background: #ecfdf5;
      color: #059669;
      border: 1px solid #a7f3d0;
      margin-bottom: 12px;
    }
    .plan-header {
      margin-bottom: 18px;
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
    }
    .plan-title {
      font-size: 21px;
      font-weight: 800;
      color: var(--text);
      letter-spacing: -0.4px;
      line-height: 1.3;
      margin-bottom: 6px;
    }
    .plan-desc {
      font-size: 13px;
      color: var(--text-muted);
      line-height: 1.5;
    }

    /* Rincian Harga */
    .price-breakdown-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px 18px;
      margin-bottom: 16px;
    }
    .price-breakdown-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 6px 0;
      font-size: 13.5px;
      color: var(--text-muted);
      gap: 12px;
    }
    .price-breakdown-row.duration-row {
      padding-bottom: 10px;
      margin-bottom: 6px;
      border-bottom: 1px dashed #e2e8f0;
    }
    .price-breakdown-label {
      flex: 1 1 auto;
      font-weight: 500;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .price-breakdown-val {
      font-weight: 700;
      color: var(--text);
      font-size: 13.5px;
      white-space: nowrap;
      text-align: right;
      flex-shrink: 0;
    }

    /* Total Tagihan Box Premium */
    .total-price-box {
      background: linear-gradient(145deg, #f0fdf4 0%, #ecfdf5 100%);
      border: 1.5px solid #86efac;
      border-radius: 14px;
      padding: 16px 18px;
      margin-bottom: 20px;
      box-shadow: 0 4px 14px rgba(16, 185, 129, 0.08);
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .total-price-header {
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 12px;
      width: 100%;
    }
    .price-label {
      font-size: 15px;
      color: #166534;
      font-weight: 800;
      letter-spacing: -0.3px;
      white-space: nowrap;
    }
    .price-val {
      font-size: 24px;
      font-weight: 800;
      color: #15803d;
      white-space: nowrap;
      text-align: right;
      letter-spacing: -0.5px;
      font-feature-settings: "tnum";
    }
    .total-label-sub {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11.5px;
      color: #15803d;
      font-weight: 600;
      background: rgba(16, 185, 129, 0.12);
      padding: 4px 10px;
      border-radius: 6px;
      width: fit-content;
    }

    /* Fitur Paket */
    .features-card-wrap {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px 18px;
      margin-bottom: 20px;
    }
    .features-card-title {
      font-size: 11.5px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.7px;
      color: #64748b;
      margin-bottom: 12px;
    }
    .features-list {
      list-style: none;
      display: flex;
      flex-direction: column;
      gap: 11px;
      font-size: 13px;
      color: #334155;
    }
    .features-list li {
      display: flex;
      align-items: center;
      gap: 10px;
      line-height: 1.4;
    }
    .features-icon-badge {
      width: 20px;
      height: 20px;
      border-radius: 50%;
      background: #dcfce7;
      color: #15803d;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .features-icon-badge svg {
      width: 12px;
      height: 12px;
    }

    /* Tombol Bayar */
    .btn-pay {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      width: 100%;
      padding: 16px 24px;
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      color: #ffffff;
      font-size: 16px;
      font-weight: 700;
      border-radius: 12px;
      border: none;
      cursor: pointer;
      box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
      letter-spacing: -0.2px;
    }
    .btn-pay:hover {
      background: linear-gradient(135deg, #059669 0%, #047857 100%);
      box-shadow: 0 6px 22px rgba(16, 185, 129, 0.45);
      transform: translateY(-1.5px);
    }
    .btn-pay:active {
      transform: translateY(0);
    }
    .btn-pay:disabled {
      opacity: 0.6;
      cursor: not-allowed;
      transform: none;
      box-shadow: none;
    }
    .security-badge {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      font-size: 12px;
      font-weight: 500;
      color: var(--text-muted);
      text-align: center;
      margin-top: 14px;
    }

    /* Screen Pembayaran Aktif (Setelah Post Create) */
    #paymentDisplayArea {
      display: none;
      text-align: center;
      padding: 10px 0;
    }
    .qr-container {
      background: #ffffff;
      padding: 20px;
      border-radius: 16px;
      display: inline-block;
      box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
      border: 1px solid #e2e8f0;
      margin-bottom: 16px;
    }
    .qr-container img {
      width: 230px;
      height: 230px;
      display: block;
    }
    .va-box {
      background: #f1f5f9;
      border: 1px solid var(--card-border);
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 18px;
    }
    .va-num {
      font-family: 'JetBrains Mono', monospace;
      font-size: 22px;
      font-weight: 800;
      letter-spacing: 2px;
      color: var(--text);
      margin: 8px 0;
    }
    .copy-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 8px 14px;
      border-radius: 8px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: var(--text);
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
    }
    .copy-btn:hover {
      background: #f8fafc;
      border-color: #94a3b8;
    }
    .btn-cancel-order {
      color: #dc2626;
      border-color: #fecaca;
      background: #fef2f2;
    }
    .btn-cancel-order:hover {
      background: #fee2e2;
      border-color: #fca5a5;
      color: #b91c1c;
    }

    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 6px 14px;
      border-radius: 30px;
      background: #ecfdf5;
      color: #065f46;
      font-size: 12.5px;
      font-weight: 600;
      margin-bottom: 14px;
    }
    .status-pulse {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: #10b981;
      animation: pulse 1.5s infinite;
    }
    @keyframes pulse {
      0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
      70% { transform: scale(1); box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
      100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }

    /* Screen Pembayaran Berhasil */
    #successArea {
      display: none;
      text-align: center;
      padding: 24px 12px;
    }
    .redirect-timer-bar {
      margin-top: 14px;
      margin-bottom: 18px;
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      border-radius: 12px;
      padding: 12px 16px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }
    .redirect-timer-text {
      font-size: 13.5px;
      font-weight: 600;
      color: #065f46;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .redirect-countdown {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 28px;
      height: 28px;
      background: #10b981;
      color: #ffffff;
      border-radius: 50%;
      font-weight: 800;
      font-size: 14px;
      box-shadow: 0 2px 6px rgba(16, 185, 129, 0.35);
      animation: pulse 1s infinite;
    }
    .redirect-progress-track {
      width: 100%;
      height: 4px;
      background: #e2e8f0;
      border-radius: 4px;
      overflow: hidden;
      margin-top: 8px;
    }
    .redirect-progress-fill {
      height: 100%;
      background: #10b981;
      width: 100%;
      transition: width 1s linear;
    }
      padding: 24px 12px;
    }
    .success-icon {
      width: 72px;
      height: 72px;
      border-radius: 50%;
      background: #ecfdf5;
      color: #10b981;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 18px;
      box-shadow: 0 0 0 8px rgba(16, 185, 129, 0.1);
    }
    .success-icon svg {
      width: 40px;
      height: 40px;
    }

    .instructions-card {
      margin-top: 20px;
      text-align: left;
      font-size: 13px;
      color: var(--text-muted);
      background: #f8fafc;
      padding: 16px;
      border-radius: 10px;
      border: 1px solid var(--card-border);
    }
    .instructions-card ol {
      margin-left: 20px;
      margin-top: 8px;
    }
    .instructions-card li {
      margin-bottom: 4px;
    }
  </style>
</head>
<body>

<div class="container">

  <!-- Header -->
  <div class="header-bar">
    <a href="./" class="back-btn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
      Kembali ke Dashboard
    </a>
    <div class="brand-title">
      <img src="img/logo-icon.png" alt="Logo" style="width:26px;height:26px;object-fit:contain;border-radius:6px;">
      <span>WA-Blast Official Gateway</span>
    </div>
  </div>

  <?php if (!$configured): ?>
  <div class="card" style="background:#fef2f2;border-color:#fecaca;color:#991b1b;padding:20px;text-align:center;">
    <strong>Perhatian:</strong> Sistem Payment Gateway belum dikonfigurasi API Key-nya oleh Super Admin. Harap hubungi administrator Anda.
  </div>
  <?php endif; ?>

  <div class="checkout-grid">

    <!-- Kolom Kiri: Form Pemilihan Bank / QRIS & Tampilan Bayar -->
    <div>

      <!-- STEP 1: Pilih Metode Pembayaran -->
      <div class="card" id="stepMethodSelect">
        <h2 class="card-title">Pilih Metode Pembayaran</h2>

        <!-- Kategori Tabs Filter -->
        <div class="category-tabs" id="categoryTabs">
          <button type="button" class="cat-tab active" data-filter="all">
            <span>Semua</span>
            <span class="badge-count">11</span>
          </button>
          <button type="button" class="cat-tab" data-filter="va">
            <span>Virtual Account</span>
            <span class="badge-count">10</span>
          </button>
          <button type="button" class="cat-tab" data-filter="qris">
            <span>QRIS / E-Wallet</span>
            <span class="badge-count">1</span>
          </button>
        </div>

        <?php foreach ($availableMethods as $group): ?>
          <div class="method-group-section" data-cat="<?= htmlspecialchars($group['category_id']) ?>">
            <div class="method-group-header">
              <span class="method-group-title"><?= htmlspecialchars($group['category']) ?></span>
            </div>
            <div class="method-grid">
              <?php foreach ($group['items'] as $m): ?>
                <?php 
                  $isSelected = ($m['code'] === 'QRIS' || (!$qrisEnabled && $m['code'] === 'BCAVA')); 
                  $isQris = ($m['code'] === 'QRIS');
                  $isDisabled = ($isQris && $qrisStatus === 'maintenance');
                  $badgeInfo = getMethodBadgeInfo($m['code']);
                ?>
                <div class="method-card <?= $isSelected ? 'selected' : '' ?> <?= $isQris ? 'full-width' : '' ?> <?= $isDisabled ? 'disabled' : '' ?>" 
                     data-code="<?= htmlspecialchars($m['code']) ?>" 
                     data-cat="<?= htmlspecialchars($group['category_id']) ?>"
                     data-fee="<?= (int) ($m['fee'] ?? 0) ?>" 
                     data-name="<?= htmlspecialchars($m['name']) ?>"
                     <?= $isDisabled ? 'data-disabled="1" title="Metode QRIS sedang mengalami gangguan / pemeliharaan sistem"' : '' ?>>
                  <div class="radio-circle"></div>
                  <div class="bank-logo-badge <?= $badgeInfo['cls'] ?>">
                    <?php if (!empty($badgeInfo['logo'])): ?>
                      <img src="<?= htmlspecialchars($badgeInfo['logo']) ?>" alt="<?= htmlspecialchars($m['name']) ?>" loading="lazy" onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
                      <span class="bank-logo-fallback" style="display:none;"><?= htmlspecialchars($badgeInfo['text']) ?></span>
                    <?php else: ?>
                      <span class="bank-logo-fallback"><?= htmlspecialchars($badgeInfo['text']) ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="method-info">
                    <div class="method-name"><?= htmlspecialchars($m['name']) ?></div>
                    <div class="method-desc"><?= htmlspecialchars($m['desc']) ?></div>
                    <?php if (!empty($m['badge'])): ?>
                      <div class="method-badge-row">
                        <span class="method-badge <?= ($m['badge'] === 'Rekomendasi') ? 'badge-recommend' : (($m['badge'] === 'Gangguan' || $m['badge'] === 'Gangguan / Lambat') ? 'badge-warning' : '') ?>">
                          <?= htmlspecialchars($m['badge']) ?>
                        </span>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- STEP 2: Tampilan Bayar Instan (QR Code / No VA) -->
      <div class="card" id="paymentDisplayArea">
        <div class="status-badge">
          <span class="status-pulse"></span>
          <span id="txtWaitingStatus">Menunggu Pembayaran...</span>
        </div>

        <h2 class="card-title" id="displayMethodTitle">Pindai Kode QRIS</h2>
        <p class="card-subtitle" id="displayMethodDesc">Buka aplikasi e-wallet atau perbankan Anda dan pindai kode di bawah ini.</p>

        <!-- Area QR Code -->
        <div id="qrisContainer" style="display:none;">
          <div class="qr-container">
            <img id="qrImage" src="" alt="QRIS Code">
          </div>
          <div style="font-size:12.5px;color:var(--text-muted);margin-bottom:12px;">
            Mendukung: BCA, Mandiri, BRI, BNI, CIMB, GoPay, OVO, DANA, ShopeePay, LinkAja & Semua QRIS
          </div>
        </div>

        <!-- Area Virtual Account & Kode Pembayaran Gerai Retail -->
        <div id="vaContainer" style="display:none;">
          <div class="va-box">
            <div style="font-size:12.5px;color:var(--text-muted);" id="labelCodeTitle">Nomor Rekening Virtual Account:</div>
            <div class="va-num" id="displayVaNumber">-</div>
            <button type="button" class="copy-btn" id="btnCopyVaNum">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
              <span id="btnCopyCodeText">Salin Nomor VA</span>
            </button>
          </div>
        </div>

        <!-- Rincian Jumlah Transfer Aktual -->
        <div style="background:#f1f5f9;border:1px solid var(--card-border);border-radius:12px;padding:14px 18px;margin-bottom:18px;text-align:left;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;font-size:13px;color:var(--text-muted);">
            <span>Tagihan Pokok:</span>
            <span style="font-weight:600;color:var(--text);" id="dispBaseAmount">Rp <?= number_format($planPrice, 0, ',', '.') ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-size:13px;color:var(--text-muted);">
            <span>Biaya Layanan Gateway:</span>
            <span style="font-weight:600;color:#b45309;" id="dispFeeAmount">-</span>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;padding-top:8px;border-top:1px dashed #cbd5e1;font-size:15px;font-weight:800;color:var(--text);">
            <span>Total yang Harus Ditransfer:</span>
            <span style="color:#10b981;font-size:18px;" id="dispTotalPayment">-</span>
          </div>
        </div>

        <!-- Panduan Transfer Otomatis -->
        <div class="instructions-card">
          <strong>Panduan Pembayaran:</strong>
          <ol id="instructionsList">
            <li>Lakukan pembayaran sebelum batas waktu berakhir (60 menit).</li>
            <li>Pastikan nominal transfer sesuai persis dengan total tagihan.</li>
            <li>Setelah transfer berhasil, sistem akan mendeteksi status secara otomatis dalam hitungan detik.</li>
          </ol>
        </div>

        <div style="margin-top:20px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
          <button type="button" class="copy-btn" id="btnManualCheckStatus">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
            <span>Cek Status Pembayaran</span>
          </button>
          <button type="button" class="copy-btn btn-cancel-order" id="btnChangeMethod">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            <span>Batalkan / Ganti Metode</span>
          </button>
        </div>
      </div>

      <!-- STEP 3: Sukses Terverifikasi & Onboarding Fitur PRO -->
      <div class="card" id="successArea">
        <div style="text-align:center;margin-bottom:20px;">
          <div class="success-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
          </div>
          <h2 style="font-size:22px;font-weight:800;color:var(--text);margin-bottom:6px;">Paket PRO Anda Aktif</h2>
          <p style="font-size:14px;color:var(--text-muted);margin:0;">
            Pembayaran berhasil diverifikasi. Akun Anda kini memiliki akses penuh fitur premium.
          </p>
        </div>

        <!-- Timer Redirect Otomatis ke Dashboard (Gaya Xendit / Midtrans) -->
        <div class="redirect-timer-bar">
          <div class="redirect-timer-text">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Mengalihkan otomatis ke Dashboard dalam...</span>
          </div>
          <div class="redirect-countdown" id="redirectCounter">5</div>
        </div>
        <div class="redirect-progress-track" style="margin-bottom:18px;">
          <div class="redirect-progress-fill" id="redirectProgress"></div>
        </div>

        <div style="background:#f8fafc;border:1px solid var(--card-border);border-radius:12px;padding:16px;margin-bottom:20px;text-align:left;">
          <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:var(--brand);margin-bottom:12px;">
            Fitur &amp; Kuota yang Terbuka
          </div>
          <div style="display:flex;flex-direction:column;gap:12px;font-size:13.5px;color:var(--text);">
            <div style="display:flex;align-items:flex-start;gap:10px;">
              <span style="color:#10b981;font-weight:bold;font-size:16px;">✔</span>
              <div>
                <strong>Kuota <?= $plan === 'yearly' ? '5' : '3' ?> Device WhatsApp</strong>
                <div style="font-size:12px;color:var(--text-muted);">Tautkan hingga <?= $plan === 'yearly' ? '5' : '3' ?> nomor WhatsApp aktif secara bersamaan.</div>
              </div>
            </div>
            <div style="display:flex;align-items:flex-start;gap:10px;">
              <span style="color:#10b981;font-weight:bold;font-size:16px;">✔</span>
              <div>
                <strong><?= $plan === 'yearly' ? '30' : '10' ?> Staf / Operator CS</strong>
                <div style="font-size:12px;color:var(--text-muted);">Ajak hingga 10 tim CS Anda untuk membalas pesan dan mengelola kampanye.</div>
              </div>
            </div>
            <div style="display:flex;align-items:flex-start;gap:10px;">
              <span style="color:#10b981;font-weight:bold;font-size:16px;">✔</span>
              <div>
                <strong>Bot Auto Reply &amp; AI Cerdas</strong>
                <div style="font-size:12px;color:var(--text-muted);">Respons otomatis 24/7 dengan kata kunci atau kecerdasan AI.</div>
              </div>
            </div>
            <div style="display:flex;align-items:flex-start;gap:10px;">
              <span style="color:#10b981;font-weight:bold;font-size:16px;">✔</span>
              <div>
                <strong>Broadcast &amp; Penjadwalan Pesan Massal</strong>
                <div style="font-size:12px;color:var(--text-muted);">Kirim pesan massal ke ribuan kontak tanpa batasan harian.</div>
              </div>
            </div>
          </div>
        </div>

        <div style="text-align:left;font-size:12.5px;font-weight:600;color:var(--text-muted);margin-bottom:10px;">
          Mulai jelajahi menu baru Anda:
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:20px;">
          <a href="./#/devices" class="back-btn" style="justify-content:center;padding:12px 8px;text-decoration:none;">
            Menu Devices
          </a>
          <a href="./#/bot" class="back-btn" style="justify-content:center;padding:12px 8px;text-decoration:none;">
            Menu Bot Auto Reply
          </a>
          <a href="./#/blast" class="back-btn" style="justify-content:center;padding:12px 8px;text-decoration:none;">
            Buat Pesan Massal
          </a>
          <a href="./#/contacts" class="back-btn" style="justify-content:center;padding:12px 8px;text-decoration:none;">
            Kelola Kontak
          </a>
        </div>

        <a href="./" class="btn-pay" id="btnGoDashboard" style="text-decoration:none;">
          Buka Dashboard Sekarang (5s)
        </a>
      </div>

    </div>

    <!-- Kolom Kanan: Rincian Pesanan (Summary Premium) -->
    <div>
      <div class="summary-card">
        <div class="plan-header">
          <span class="plan-tag">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
            <?= htmlspecialchars($planSavings) ?>
          </span>
          <h3 class="plan-title"><?= htmlspecialchars($planName) ?></h3>
        </div>

        <!-- Breakdown Rincian Harga & Biaya Layanan -->
        <div class="price-breakdown-box">
          <div class="price-breakdown-row duration-row">
            <span class="price-breakdown-label">Masa Aktif Paket</span>
            <span class="price-breakdown-val" style="color:#0f172a;"><?= htmlspecialchars($planPeriod) ?></span>
          </div>
          <div class="price-breakdown-row" style="margin-top:4px;">
            <span class="price-breakdown-label">Harga Paket</span>
            <span class="price-breakdown-val">Rp <?= number_format($planPrice, 0, ',', '.') ?></span>
          </div>
          <div class="price-breakdown-row">
            <span class="price-breakdown-label" id="labelFeeSummary">Biaya Layanan (QRIS)</span>
            <span class="price-breakdown-val" id="valFeeSummary" style="color:#b45309;">
              + Rp <?= number_format($calculateFee('QRIS', $planPrice), 0, ',', '.') ?>
            </span>
          </div>
        </div>

        <!-- Input Kupon Promo -->
        <div style="margin:12px 0;">
          <label for="couponCodeInput" style="display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:6px;">Kode Kupon / Voucher (Opsional)</label>
          <input type="text" id="couponCodeInput" placeholder="Masukkan kode promo jika ada" style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;text-transform:uppercase;box-sizing:border-box;">
        </div>

        <!-- Total Tagihan Box Premium -->
        <div class="total-price-box">
          <div class="total-price-header">
            <span class="price-label">Total Tagihan</span>
            <span class="price-val" id="valTotalSummary">
              Rp <?= number_format($planPrice + $calculateFee('QRIS', $planPrice), 0, ',', '.') ?>
            </span>
          </div>
          <div class="total-label-sub">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Termasuk seluruh biaya admin</span>
          </div>
        </div>

        <!-- Fitur Paket List -->
        <div class="features-card-wrap">
          <div class="features-card-title">Fitur Termasuk Dalam Paket</div>
          <ul class="features-list">
            <li>
              <span class="features-icon-badge">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
              </span>
              <span><strong><?= $plan === 'yearly' ? '5 Device WhatsApp' : '3 Device WhatsApp' ?></strong> Aktif Bersamaan</span>
            </li>
            <li>
              <span class="features-icon-badge">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
              </span>
              <span><strong><?= $plan === 'yearly' ? '30 Staf Operator CS' : '10 Staf Operator CS' ?></strong> Terintegrasi</span>
            </li>
            <li>
              <span class="features-icon-badge">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
              </span>
              <span>Bot Auto Reply &amp; AI Cerdas Tanpa Batas</span>
            </li>
            <li>
              <span class="features-icon-badge">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
              </span>
              <span>Kirim Pesan Massal &amp; Blast Terjadwal</span>
            </li>
          </ul>
        </div>

        <!-- Tombol Bayar -->
        <button type="button" class="btn-pay" id="btnSubmitOrder" <?= !$configured ? 'disabled' : '' ?>>
          <span>Bayar Sekarang</span>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
        </button>

        <!-- Garansi Keamanan -->
        <div class="security-badge">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
          <span>Pembayaran aman diproses resmi &amp; instan otomatis 24/7.</span>
        </div>
      </div>
    </div>

  </div>

</div>

<script>
(function() {
  const plan = <?= json_encode($plan) ?>;
  const planPrice = <?= json_encode($planPrice) ?>;
  const csrfToken = <?= json_encode(Auth::csrfToken()) ?>;
  let selectedMethod = <?= json_encode($qrisEnabled ? 'QRIS' : 'BCAVA') ?>;
  let activeOrderId = null;
  let pollInterval = null;

  const labelFeeSummary = document.getElementById('labelFeeSummary');
  const valFeeSummary = document.getElementById('valFeeSummary');
  const valTotalSummary = document.getElementById('valTotalSummary');
  const dispBaseAmount = document.getElementById('dispBaseAmount');
  const dispFeeAmount = document.getElementById('dispFeeAmount');
  const dispTotalPayment = document.getElementById('dispTotalPayment');
  const labelCodeTitle = document.getElementById('labelCodeTitle');
  const btnCopyCodeText = document.getElementById('btnCopyCodeText');
  const instructionsList = document.getElementById('instructionsList');

  function formatIdr(num) {
    return 'Rp ' + Number(num).toLocaleString('id-ID');
  }

  // 1. Pemilihan Kartu Metode Pembayaran
  const methodCards = document.querySelectorAll('.method-card');
  methodCards.forEach(function(card) {
    card.addEventListener('click', function() {
      if (card.classList.contains('disabled') || card.getAttribute('data-disabled') === '1') {
        return; // Jangan bisa dipilih saat sedang gangguan / disabled
      }
      methodCards.forEach(c => c.classList.remove('selected'));
      card.classList.add('selected');
      selectedMethod = card.getAttribute('data-code');
      const methodName = card.getAttribute('data-name') || selectedMethod;
      const feeVal = parseInt(card.getAttribute('data-fee') || '0', 10);

      // Sinkronkan rincian biaya di kartu ringkasan samping secara rapi
      let shortName = methodName;
      if (shortName.length > 18) {
        shortName = shortName.replace(' Virtual Account', ' VA').replace(' (BRIVA)', '').replace(' (Semua E-Wallet & M-Banking)', '');
      }
      labelFeeSummary.textContent = 'Biaya Layanan (' + shortName + ')';
      valFeeSummary.textContent = '+ ' + formatIdr(feeVal);
      valTotalSummary.textContent = formatIdr(planPrice + feeVal);
    });
  });

  // Filter Kategori Tabs
  const catTabs = document.querySelectorAll('.cat-tab');
  const methodGroups = document.querySelectorAll('.method-group-section');
  catTabs.forEach(function(tab) {
    tab.addEventListener('click', function() {
      catTabs.forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      const filter = tab.getAttribute('data-filter');

      methodGroups.forEach(function(grp) {
        const cat = grp.getAttribute('data-cat');
        if (filter === 'all' || filter === cat) {
          grp.style.display = 'block';
        } else {
          grp.style.display = 'none';
        }
      });
    });
  });

  const btnSubmit = document.getElementById('btnSubmitOrder');
  const stepMethodSelect = document.getElementById('stepMethodSelect');
  const paymentDisplayArea = document.getElementById('paymentDisplayArea');
  const successArea = document.getElementById('successArea');

  const qrisContainer = document.getElementById('qrisContainer');
  const vaContainer = document.getElementById('vaContainer');
  const extCheckoutBox = document.getElementById('extCheckoutBox');
  const qrImage = document.getElementById('qrImage');
  const displayVaNumber = document.getElementById('displayVaNumber');
  const displayMethodTitle = document.getElementById('displayMethodTitle');
  const displayMethodDesc = document.getElementById('displayMethodDesc');
  const txtWaitingStatus = document.getElementById('txtWaitingStatus');
  const btnChangeMethod = document.getElementById('btnChangeMethod');
  const btnManualCheckStatus = document.getElementById('btnManualCheckStatus');
  const btnCopyVaNum = document.getElementById('btnCopyVaNum');
  const btnExternalPaywuz = document.getElementById('btnExternalPaywuz');

  // 2. Kirim POST ke Backend untuk Inisiasi Pembayaran
  btnSubmit.addEventListener('click', async function() {
    btnSubmit.disabled = true;
    btnSubmit.innerHTML = '<span class="status-pulse" style="width:14px;height:14px;background:#fff;margin-right:8px;"></span><span>Memproses...</span>';

    try {
      const resp = await fetch('api.php/api/v1/billing/create', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({
          plan: plan,
          payment_method: selectedMethod,
          coupon_code: (document.getElementById('couponCodeInput')?.value || '').trim().toUpperCase(),
          _csrf: csrfToken
        })
      });

      const res = await resp.json();
      if (!res.success) {
        alert(res.error || 'Gagal membuat transaksi pembayaran.');
        btnSubmit.disabled = false;
        btnSubmit.innerHTML = '<span>Bayar Sekarang</span>';
        return;
      }

      const inv = res.data;
      activeOrderId = inv.order_id;

      // Sembunyikan form pilihan, tampilkan form pembayaran
      stepMethodSelect.style.display = 'none';
      btnSubmit.style.display = 'none';
      paymentDisplayArea.style.display = 'block';

      renderPaymentResult(inv, selectedMethod);
      startStatusPolling(activeOrderId);

    } catch (err) {
      alert('Terjadi kesalahan jaringan: ' + err.message);
      btnSubmit.disabled = false;
      btnSubmit.innerHTML = '<span>Bayar Sekarang</span>';
    }
  });

  function renderPaymentResult(inv, method) {
    qrisContainer.style.display = 'none';
    vaContainer.style.display = 'none';

    // Update rincian jumlah transfer riil dari respons Gateway
    if (dispBaseAmount) dispBaseAmount.textContent = formatIdr(inv.amount || planPrice);
    if (dispFeeAmount) {
      const feeVal = (inv.fee !== undefined) ? inv.fee : 0;
      dispFeeAmount.textContent = '+ ' + formatIdr(feeVal);
    }
    if (dispTotalPayment) {
      const totVal = inv.total_payment || (inv.amount ? (inv.amount + (inv.fee || 0)) : planPrice);
      dispTotalPayment.textContent = formatIdr(totVal);
    }

    const isRetail = (method === 'ALFAMART' || method === 'INDOMARET');

    if (method === 'QRIS' && inv.qr_string) {
      displayMethodTitle.textContent = 'Pindai Kode QRIS';
      displayMethodDesc.textContent = 'Buka aplikasi e-wallet atau mobile banking Anda dan scan QR di bawah ini:';
      qrisContainer.style.display = 'block';
      qrImage.src = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' + encodeURIComponent(inv.qr_string);

      if (instructionsList) {
        instructionsList.innerHTML = '<li>Buka aplikasi e-wallet (GoPay, OVO, DANA, ShopeePay) atau Mobile Banking BCA, Mandiri, BRI, BNI.</li>' +
          '<li>Pilih menu <strong>Scan / Bayar QR</strong> dan arahkan kamera ke kode QRIS di atas.</li>' +
          '<li>Periksa nominal dan nama penerima, lalu konfirmasi pembayaran.</li>' +
          '<li>Sistem mendeteksi transaksi secara instan dalam 3-5 detik.</li>';
      }
    } else if (isRetail) {
      const retailName = (method === 'ALFAMART') ? 'Alfamart / Alfamidi / Dan+Dan' : 'Indomaret / Ceriamart';
      displayMethodTitle.textContent = 'Bayar di Kasir ' + (method === 'ALFAMART' ? 'Alfamart' : 'Indomaret');
      displayMethodDesc.textContent = 'Tunjukkan Kode Pembayaran berikut kepada kasir saat melakukan pembayaran:';
      vaContainer.style.display = 'block';
      if (labelCodeTitle) labelCodeTitle.textContent = 'Kode Pembayaran Kasir (' + retailName + '):';
      if (btnCopyCodeText) btnCopyCodeText.textContent = 'Salin Kode Bayar';
      displayVaNumber.textContent = inv.va_number || inv.payment_number || '-';

      if (instructionsList) {
        instructionsList.innerHTML = '<li>Kunjungi gerai <strong>' + retailName + '</strong> terdekat.</li>' +
          '<li>Sampaikan ke kasir ingin melakukan <strong>Pembayaran Tagihan Online</strong>.</li>' +
          '<li>Tunjukkan <strong>Kode Pembayaran</strong> di atas dan bayar sesuai total tagihan.</li>' +
          '<li>Simpan struk pembayaran Anda, status akun Pro akan aktif secara otomatis.</li>';
      }
    } else if (inv.va_number) {
      displayMethodTitle.textContent = 'Transfer ke Nomor Virtual Account';
      displayMethodDesc.textContent = 'Salin nomor rekening virtual account berikut ke aplikasi mobile banking Anda:';
      vaContainer.style.display = 'block';
      if (labelCodeTitle) labelCodeTitle.textContent = 'Nomor Rekening Virtual Account:';
      if (btnCopyCodeText) btnCopyCodeText.textContent = 'Salin Nomor VA';
      displayVaNumber.textContent = inv.va_number;

      if (instructionsList) {
        instructionsList.innerHTML = '<li>Buka aplikasi Mobile Banking / ATM pilihan Anda.</li>' +
          '<li>Pilih menu <strong>Transfer / Bayar</strong> &rarr; <strong>Virtual Account</strong>.</li>' +
          '<li>Masukkan nomor VA di atas dan pastikan nominal transfer sesuai total tagihan.</li>' +
          '<li>Status langganan langsung aktif seketika setelah transfer selesai.</li>';
      }
    }
  }

  // 3. Salin Nomor VA / Kode Bayar
  btnCopyVaNum.addEventListener('click', function() {
    const codeVal = displayVaNumber.textContent;
    if (codeVal && codeVal !== '-') {
      navigator.clipboard.writeText(codeVal).then(function() {
        alert('Kode / Nomor Pembayaran disalin ke clipboard!');
      });
    }
  });

  // 4. Tombol Ganti Metode (Batalkan transaksi aktif di Paywuz & Lokal)
  btnChangeMethod.addEventListener('click', async function() {
    if (pollInterval) {
      clearInterval(pollInterval);
      pollInterval = null;
    }

    const prevOrderId = activeOrderId;
    activeOrderId = null;

    // Reset UI ke pemilihan metode
    paymentDisplayArea.style.display = 'none';
    stepMethodSelect.style.display = 'block';
    btnSubmit.style.display = 'flex';
    btnSubmit.disabled = false;
    btnSubmit.innerHTML = '<span>Bayar Sekarang</span>';

    // Batalkan order lama di background agar di Paywuz & DB lokal berstatus cancelled
    if (prevOrderId) {
      try {
        await fetch('api.php/api/v1/billing/cancel/' + encodeURIComponent(prevOrderId), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({ _csrf: csrfToken })
        });
      } catch (e) {
        console.warn('Gagal membatalkan transaksi sebelumnya:', e);
      }
    }
  });

  // 5. Polling Cek Status Pembayaran
  function startStatusPolling(orderId) {
    if (pollInterval) clearInterval(pollInterval);
    pollInterval = setInterval(function() {
      checkStatus(orderId, false);
    }, 3000);
  }

  async function checkStatus(orderId, isManual) {
    try {
      const resp = await fetch('api.php/api/v1/billing/status/' + encodeURIComponent(orderId));
      const res = await resp.json();
      if (res && res.success && res.data && res.data.status === 'paid') {
        if (pollInterval) clearInterval(pollInterval);
        paymentDisplayArea.style.display = 'none';
        successArea.style.display = 'block';

        // Mulai Countdown Timer Redirect otomatis ke dashboard (seperti Xendit)
        let timeLeft = 5;
        const totalTime = 5;
        const redirectCounter = document.getElementById('redirectCounter');
        const redirectProgress = document.getElementById('redirectProgress');
        const btnGoDashboard = document.getElementById('btnGoDashboard');

        const timerInterval = setInterval(function() {
          timeLeft--;
          if (redirectCounter) redirectCounter.textContent = timeLeft;
          if (btnGoDashboard) btnGoDashboard.innerHTML = 'Buka Dashboard Sekarang (' + timeLeft + 's) ➔';
          if (redirectProgress) {
            const pct = Math.max(0, (timeLeft / totalTime) * 100);
            redirectProgress.style.width = pct + '%';
          }

          if (timeLeft <= 0) {
            clearInterval(timerInterval);
            window.location.href = './';
          }
        }, 1000);
      } else if (isManual) {
        alert('Status saat ini: Belum ada pembayaran terverifikasi.');
      }
    } catch (e) {
      if (isManual) alert('Gagal memeriksa status pembayaran.');
    }
  }

  btnManualCheckStatus.addEventListener('click', function() {
    if (activeOrderId) {
      checkStatus(activeOrderId, true);
    }
  });

})();
</script>

</body>
</html>

