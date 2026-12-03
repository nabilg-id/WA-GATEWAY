<?php
declare(strict_types=1);

define('APP_SECURE', true);

$monthlyPrice = 49999;
$yearlyPrice = 499999;
$monthlyOriginalPrice = 0;
$yearlyOriginalPrice = 0;

try {
    $BASE = is_file(__DIR__ . '/app/config.php') ? (__DIR__ . '/app') : (__DIR__ . '/php');
    $cfgFile = $BASE . '/config.php';
    if (is_file($cfgFile)) {
        $CFG = require $cfgFile;
        if (!empty($CFG['app']['timezone'])) {
            date_default_timezone_set((string) $CFG['app']['timezone']);
        }
        require_once $BASE . '/lib/db.php';
        require_once $BASE . '/lib/settings.php';
        Db::connect($CFG['db'] ?? []);
        $monthlyPrice = Settings::getInt('PLAN_PRICE_MONTHLY', 49999);
        $yearlyPrice = Settings::getInt('PLAN_PRICE_YEARLY', 499999);
        $monthlyOriginalPrice = Settings::getInt('PLAN_PRICE_MONTHLY_ORIGINAL', 0);
        $yearlyOriginalPrice = Settings::getInt('PLAN_PRICE_YEARLY_ORIGINAL', 0);
        $proMonthlyLabel = trim((string) Settings::get('PRO_MONTHLY_LABEL', 'Unlimited Pesan')) ?: 'Unlimited Pesan';
        $proYearlyLabel = trim((string) Settings::get('PRO_YEARLY_LABEL', 'Unlimited Pesan')) ?: 'Unlimited Pesan';
    }
} catch (\Throwable $e) {
    // Fallback ke harga default agar landing page tetap tampil
}

$lang = (isset($_GET['lang']) && strtolower((string) $_GET['lang']) === 'en') ? 'en' : 'id';
$nextLang = ($lang === 'id') ? 'en' : 'id';

$copy = [
    'id' => [
        'title' => 'WA Blast - Otomasi WhatsApp & Broadcast Terjadwal',
        'meta_desc' => 'WA Blast adalah platform WhatsApp Gateway, broadcast massal terjadwal, dan bot auto reply AI untuk bisnis dan tim CS.',
        'nav_features' => 'Fitur',
        'nav_platform' => 'Platform',
        'nav_pricing' => 'Harga',
        'nav_faq' => 'FAQ',
        'nav_login' => 'Masuk',
        'nav_start' => 'Mulai Sekarang',
        'hero_h1' => 'Otomasi WhatsApp untuk Bisnis dan Tim CS',
        'hero_p' => 'Kirim pesan massal terjadwal, kelola kontak pelanggan, dan aktifkan balasan otomatis 24/7 dari Web Dashboard, Chrome Extension, dan Android.',
        'cta_pro' => 'Mulai Paket PRO',
        'cta_dash' => 'Buka Web Dashboard',
        'play_small' => 'Tersedia di',
        'chrome_small' => 'Dalam Peninjauan',
        'mock_title' => 'WA Blast Control Panel',
        'mock_status' => 'Terjadwal & Sinkron',
        'mock_1_t' => 'Broadcast Campaign',
        'mock_1_d' => 'Kirim pesan personal dengan variabel nama dan jeda pengiriman.',
        'mock_2_t' => 'Bot Auto Reply & AI',
        'mock_2_d' => 'Balas pesan masuk otomatis berdasarkan kata kunci dan jadwal aktif.',
        'mock_3_t' => 'Multi-Device & Operator CS',
        'mock_3_d' => 'Kelola hingga 5 nomor WhatsApp dan 10 staf CS dalam satu akun.',
        'feat_h2' => 'Fitur Utama',
        'feat_p' => 'Semua alat yang dibutuhkan untuk komunikasi pelanggan dan kampanye WhatsApp.',
        'f1_t' => 'Broadcast & Penjadwalan',
        'f1_d' => 'Kirim pesan massal ke banyak kontak sekaligus dengan jeda pengiriman dan jadwal otomatis.',
        'f2_t' => 'Bot Auto Reply & AI',
        'f2_d' => 'Balas pertanyaan pelanggan otomatis berdasarkan kata kunci atau AI dengan jadwal aktif harian.',
        'f3_t' => 'Manajemen Kontak & Label',
        'f3_d' => 'Kelompokkan daftar kontak, impor data Excel atau CSV, dan ekspor nomor untuk follow-up.',
        'f4_t' => 'Multi-Device & Tim CS',
        'f4_d' => 'Hubungkan beberapa nomor WhatsApp dan kelola akses operator CS dalam satu akun bisnis.',
        'plat_h2' => 'Satu Akun, Tiga Platform',
        'plat_p' => 'Gunakan dari browser, ekstensi Chrome di WhatsApp Web, atau aplikasi Android.',
        'p1_t' => 'Web Dashboard',
        'p1_d' => 'Kelola device, campaign terjadwal, bot AI, dan laporan pengiriman dari browser apa saja.',
        'p1_btn' => 'Buka Dashboard',
        'p2_t' => 'Chrome Extension',
        'p2_d' => 'Kirim blast, simpan kontak, dan pakai template pesan langsung di samping WhatsApp Web.',
        'p2_btn' => 'Dalam Peninjauan',
        'p3_t' => 'Aplikasi Android',
        'p3_d' => 'Pantau device, cek pesan masuk, dan jalankan pengiriman langsung dari HP Anda.',
        'p3_btn' => 'Unduh di Play Store',
        'price_h2' => 'Paket Langganan PRO',
        'price_p' => 'Pilih paket bulanan atau tahunan untuk membuka seluruh kuota device, operator, dan bot.',
        'pm_t' => 'Paket Bulanan',
        'pm_per' => 'per 30 hari',
        'pm_btn' => 'Pilih Paket Bulanan',
        'py_t' => 'Paket Tahunan',
        'py_per' => 'per 12 bulan',
        'py_btn' => 'Pilih Paket Tahunan',
        'pl_1' => 'Hingga 5 Device WhatsApp aktif',
        'pl_2' => 'Hingga 10 Staf Operator CS',
        'pl_3' => 'Broadcast terjadwal & Auto Reply AI',
        'pl_4' => 'Sinkronisasi Chrome Extension & Android',
        'faq_h2' => 'Pertanyaan Umum',
        'faq_1_q' => 'Apakah satu akun bisa dipakai di Web, Chrome Extension, dan Android?',
        'faq_1_a' => 'Bisa. Akun yang sudah aktif otomatis tersinkronisasi antara Web Dashboard, Chrome Extension WA Blast, dan aplikasi Android di Google Play Store.',
        'faq_2_q' => 'Bagaimana cara memasang Chrome Extension WA Blast?',
        'faq_2_a' => 'Klik tombol Chrome Web Store di halaman ini, pilih Tambahkan ke Chrome, lalu buka WhatsApp Web untuk mulai menggunakan panel WA Blast.',
        'faq_3_q' => 'Metode pembayaran apa saja yang didukung?',
        'faq_3_a' => 'Pembayaran mendukung QRIS (GoPay, OVO, DANA, ShopeePay, dan seluruh m-banking) serta Virtual Account bank utama di Indonesia dengan verifikasi otomatis.',
        'privacy' => 'Kebijakan Privasi',
        'dashboard' => 'Dashboard',
    ],
    'en' => [
        'title' => 'WA Blast - WhatsApp Automation & Scheduled Broadcast',
        'meta_desc' => 'WA Blast is a WhatsApp Gateway platform for scheduled mass broadcasts, contact management, and 24/7 AI auto-replies.',
        'nav_features' => 'Features',
        'nav_platform' => 'Platforms',
        'nav_pricing' => 'Pricing',
        'nav_faq' => 'FAQ',
        'nav_login' => 'Sign In',
        'nav_start' => 'Get Started',
        'hero_h1' => 'WhatsApp Automation for Businesses and Support Teams',
        'hero_p' => 'Send scheduled mass broadcasts, manage customer contacts, and run 24/7 auto-replies across Web Dashboard, Chrome Extension, and Android.',
        'cta_pro' => 'Start PRO Plan',
        'cta_dash' => 'Open Web Dashboard',
        'play_small' => 'Get it on',
        'chrome_small' => 'Under Review',
        'mock_title' => 'WA Blast Control Panel',
        'mock_status' => 'Scheduled & Synced',
        'mock_1_t' => 'Broadcast Campaign',
        'mock_1_d' => 'Send personalized messages with name variables and safe intervals.',
        'mock_2_t' => 'Auto Reply Bot & AI',
        'mock_2_d' => 'Reply to incoming messages automatically by keyword and active schedule.',
        'mock_3_t' => 'Multi-Device & CS Team',
        'mock_3_d' => 'Manage up to 5 WhatsApp numbers and 10 support agents in one account.',
        'feat_h2' => 'Core Features',
        'feat_p' => 'Everything you need for customer communication and WhatsApp campaigns.',
        'f1_t' => 'Broadcast & Scheduling',
        'f1_d' => 'Send mass messages to multiple contacts with configurable delays and automated schedules.',
        'f2_t' => 'Auto Reply Bot & AI',
        'f2_d' => 'Answer customer inquiries automatically using keywords or AI with daily active hours.',
        'f3_t' => 'Contact & Label Management',
        'f3_d' => 'Organize contact lists, import Excel or CSV files, and export numbers for follow-ups.',
        'f4_t' => 'Multi-Device & Support Team',
        'f4_d' => 'Connect multiple WhatsApp numbers and manage support agent access in one business account.',
        'plat_h2' => 'One Account, Three Platforms',
        'plat_p' => 'Work from any browser, the Chrome Extension on WhatsApp Web, or the Android app.',
        'p1_t' => 'Web Dashboard',
        'p1_d' => 'Manage devices, scheduled campaigns, AI bots, and delivery reports from any browser.',
        'p1_btn' => 'Open Dashboard',
        'p2_t' => 'Chrome Extension',
        'p2_d' => 'Send blasts, save contacts, and use message templates right inside WhatsApp Web.',
        'p2_btn' => 'Under Review',
        'p3_t' => 'Android App',
        'p3_d' => 'Monitor devices, check incoming chats, and run broadcasts directly from your phone.',
        'p3_btn' => 'Get on Play Store',
        'price_h2' => 'PRO Subscription Plans',
        'price_p' => 'Choose a monthly or annual plan to unlock full device, agent, and bot quotas.',
        'pm_t' => 'Monthly Plan',
        'pm_per' => 'per 30 days',
        'pm_btn' => 'Choose Monthly Plan',
        'py_t' => 'Annual Plan',
        'py_per' => 'per 12 months',
        'py_btn' => 'Choose Annual Plan',
        'pl_1' => 'Up to 5 active WhatsApp Devices',
        'pl_2' => 'Up to 10 Support Agents',
        'pl_3' => 'Scheduled Broadcast & AI Auto Reply',
        'pl_4' => 'Chrome Extension & Android Sync',
        'faq_h2' => 'Frequently Asked Questions',
        'faq_1_q' => 'Can one account be used on Web, Chrome Extension, and Android?',
        'faq_1_a' => 'Yes. An active account syncs automatically across the Web Dashboard, WA Blast Chrome Extension, and the Android app on Google Play Store.',
        'faq_2_q' => 'How do I install the WA Blast Chrome Extension?',
        'faq_2_a' => 'Click the Chrome Web Store button on this page, select Add to Chrome, then open WhatsApp Web to start using the WA Blast panel.',
        'faq_3_q' => 'Which payment methods are supported?',
        'faq_3_a' => 'Payments support QRIS (GoPay, OVO, DANA, ShopeePay, and mobile banking) as well as major Indonesian Virtual Accounts with automatic verification.',
        'privacy' => 'Privacy Policy',
        'dashboard' => 'Dashboard',
    ],
];
$t = $copy[$lang];

$playStoreUrl = 'https://play.google.com/store/apps/details?id=id.co.mikro.wablast&hl=en_US';
$chromeExtUrl = 'https://chromewebstore.google.com/detail/ladjcfkfckghfmbbapahibgdpjjciahm?utm_source=item-share-cb';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title><?= htmlspecialchars($t['title']) ?></title>
  <meta name="title" content="<?= htmlspecialchars($t['title']) ?>">
  <meta name="description" content="<?= htmlspecialchars($t['meta_desc']) ?>">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="https://wablast.mikro.co.id/">

  <meta property="og:type" content="website">
  <meta property="og:url" content="https://wablast.mikro.co.id/">
  <meta property="og:title" content="<?= htmlspecialchars($t['title']) ?>">
  <meta property="og:description" content="<?= htmlspecialchars($t['meta_desc']) ?>">

  <link rel="icon" type="image/png" href="app/img/logo-icon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fira+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      color-scheme: light;
      --bg: #F1F5F9;
      --bg-2: #FFFFFF;
      --surface: rgba(255, 255, 255, 0.88);
      --surface-soft: #F8FAFC;
      --accent: #15803D;
      --accent-2: #166534;
      --accent-dim: rgba(21, 128, 61, 0.10);
      --on-accent: #FFFFFF;
      --text: #0F172A;
      --text-2: #334155;
      --text-3: #5B6779;
      --border: rgba(15, 23, 42, 0.10);
      --border-2: rgba(15, 23, 42, 0.18);
      --shadow: 0 20px 45px -18px rgba(15, 23, 42, 0.14);
    }
    :root[data-theme="dark"] {
      color-scheme: dark;
      --bg: #0B1120;
      --bg-2: #111827;
      --surface: rgba(17, 24, 39, 0.88);
      --surface-soft: #1E293B;
      --accent: #22C55E;
      --accent-2: #16A34A;
      --accent-dim: rgba(34, 197, 94, 0.14);
      --on-accent: #052E16;
      --text: #F8FAFC;
      --text-2: #CBD5E1;
      --text-3: #94A3B8;
      --border: rgba(255, 255, 255, 0.10);
      --border-2: rgba(255, 255, 255, 0.20);
      --shadow: 0 20px 45px -18px rgba(0, 0, 0, 0.55);
    }

    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
      margin: 0;
      font-family: 'Fira Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.6;
      overflow-x: hidden;
    }
    a { color: inherit; text-decoration: none; }

    .lp-wrap {
      max-width: 1140px;
      margin: 0 auto;
      padding: 0 20px;
    }

    /* Navbar */
    .lp-nav {
      position: sticky;
      top: 0;
      z-index: 40;
      background: var(--surface);
      backdrop-filter: blur(14px);
      border-bottom: 1px solid var(--border);
    }
    .lp-nav-inner {
      display: flex;
      align-items: center;
      justify-content: space-between;
      height: 68px;
      gap: 16px;
    }
    .lp-brand {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      font-weight: 700;
      font-size: 1.12rem;
      color: var(--text);
    }
    .lp-brand img {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      object-fit: contain;
    }
    .lp-links {
      display: flex;
      align-items: center;
      gap: 26px;
      font-size: 0.94rem;
      font-weight: 500;
      color: var(--text-2);
    }
    .lp-links a:hover { color: var(--accent); }
    .lp-nav-actions {
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .lp-icon-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      height: 38px;
      min-width: 38px;
      padding: 0 10px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--bg-2);
      color: var(--text-2);
      font-size: 0.82rem;
      font-weight: 700;
      cursor: pointer;
    }
    .lp-icon-btn:hover { border-color: var(--border-2); color: var(--text); }

    .lp-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 11px 20px;
      border-radius: 10px;
      font-weight: 600;
      font-size: 0.93rem;
      border: 1px solid transparent;
      cursor: pointer;
      transition: background 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
    }
    .lp-btn:hover { transform: translateY(-1px); }
    .lp-btn-primary {
      background: var(--accent);
      color: var(--on-accent);
    }
    .lp-btn-primary:hover { background: var(--accent-2); }
    .lp-btn-outline {
      background: var(--bg-2);
      color: var(--text);
      border-color: var(--border);
    }
    .lp-btn-outline:hover { border-color: var(--border-2); }

    /* Split Hero */
    .lp-hero {
      padding: 64px 0 56px;
    }
    .lp-hero-grid {
      display: grid;
      grid-template-columns: 1.15fr 0.85fr;
      gap: 40px;
      align-items: center;
    }
    .lp-hero h1 {
      margin: 0 0 16px;
      font-size: clamp(2.1rem, 4vw, 3.2rem);
      line-height: 1.12;
      font-weight: 800;
      letter-spacing: -0.025em;
    }
    .lp-hero p {
      margin: 0 0 26px;
      font-size: 1.06rem;
      color: var(--text-2);
      max-width: 540px;
    }
    .lp-hero-cta {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-bottom: 22px;
    }
    .lp-store-row {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
    }
    .lp-store-btn {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 10px 16px;
      border-radius: 12px;
      background: var(--bg-2);
      border: 1px solid var(--border);
      color: var(--text);
      font-size: 0.9rem;
      font-weight: 600;
    }
    .lp-store-btn:hover { border-color: var(--accent); }
    .lp-is-disabled {
      opacity: 0.65;
      cursor: not-allowed;
      pointer-events: none;
    }
    .lp-store-meta {
      display: flex;
      flex-direction: column;
      text-align: left;
      line-height: 1.2;
    }
    .lp-store-meta small {
      font-size: 0.72rem;
      font-weight: 500;
      color: var(--text-3);
    }

    /* Hero Mockup Panel */
    .lp-mockup {
      background: var(--bg-2);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 20px;
      box-shadow: var(--shadow);
    }
    .lp-mockup-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding-bottom: 14px;
      margin-bottom: 16px;
      border-bottom: 1px solid var(--border);
      font-size: 0.88rem;
      font-weight: 600;
    }
    .lp-mockup-status {
      color: var(--accent);
      background: var(--accent-dim);
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 600;
    }
    .lp-mockup-list {
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .lp-mockup-item {
      background: var(--surface-soft);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 14px 16px;
    }
    .lp-mockup-item strong {
      display: block;
      font-size: 0.94rem;
      margin-bottom: 4px;
    }
    .lp-mockup-item span {
      display: block;
      font-size: 0.84rem;
      color: var(--text-2);
    }

    /* Sections */
    .lp-section { padding: 56px 0; }
    .lp-section-head {
      text-align: center;
      max-width: 640px;
      margin: 0 auto 36px;
    }
    .lp-section-head h2 {
      margin: 0 0 10px;
      font-size: clamp(1.55rem, 3vw, 2.15rem);
      font-weight: 700;
      letter-spacing: -0.015em;
    }
    .lp-section-head p {
      margin: 0;
      color: var(--text-2);
    }

    .lp-grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 20px;
    }
    .lp-grid-3 {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 20px;
    }
    .lp-card {
      background: var(--bg-2);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 24px;
    }
    .lp-card-icon {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: var(--accent-dim);
      color: var(--accent);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 14px;
    }
    .lp-card h3 {
      margin: 0 0 8px;
      font-size: 1.12rem;
      font-weight: 700;
    }
    .lp-card p {
      margin: 0;
      color: var(--text-2);
      font-size: 0.95rem;
    }

    /* Pricing */
    .lp-price-card {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 20px;
    }
    .lp-price-card.featured {
      border-color: var(--accent);
      box-shadow: var(--shadow);
    }
    .lp-price-val {
      font-size: 2rem;
      font-weight: 800;
      margin: 8px 0 4px;
    }
    .lp-price-period {
      font-size: 0.88rem;
      color: var(--text-3);
    }
    .lp-list {
      list-style: none;
      padding: 0;
      margin: 16px 0 0;
      display: flex;
      flex-direction: column;
      gap: 10px;
      font-size: 0.93rem;
      color: var(--text-2);
    }
    .lp-list li {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .lp-check {
      color: var(--accent);
      font-weight: 700;
    }

    /* FAQ */
    .lp-faq-list {
      max-width: 780px;
      margin: 0 auto;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .lp-faq-item {
      background: var(--bg-2);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px 20px;
    }
    .lp-faq-item summary {
      cursor: pointer;
      font-weight: 600;
      list-style: none;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }
    .lp-faq-item summary::-webkit-details-marker { display: none; }
    .lp-faq-item p {
      margin: 12px 0 0;
      color: var(--text-2);
      font-size: 0.94rem;
    }

    /* Footer */
    .lp-footer {
      border-top: 1px solid var(--border);
      padding: 32px 0;
      margin-top: 40px;
      font-size: 0.9rem;
      color: var(--text-3);
    }
    .lp-footer-inner {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
    }
    .lp-footer-links {
      display: flex;
      flex-wrap: wrap;
      gap: 20px;
    }
    .lp-footer-links a:hover { color: var(--accent); }

    @media (max-width: 900px) {
      .lp-hero-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 820px) {
      .lp-links { display: none; }
      .lp-grid-2, .lp-grid-3 { grid-template-columns: 1fr; }
    }
    @media (max-width: 600px) {
      .lp-wrap { padding: 0 16px; }
      .lp-nav-inner { height: 60px; gap: 8px; }
      .lp-brand { gap: 8px; font-size: 1rem; white-space: nowrap; }
      .lp-brand img { width: 28px; height: 28px; }
      .lp-nav-actions { gap: 6px; }
      .lp-icon-btn { height: 34px; min-width: 34px; padding: 0 8px; font-size: 0.78rem; }
      .lp-nav-actions .lp-btn { padding: 8px 12px; font-size: 0.82rem; white-space: nowrap; }
      .lp-hero { padding: 36px 0 32px; }
      .lp-hero-grid { gap: 24px; }
      .lp-hero h1 { font-size: 1.85rem; }
      .lp-hero p { font-size: 0.98rem; }
      .lp-hero-cta { flex-direction: column; align-items: stretch; }
      .lp-hero-cta .lp-btn { width: 100%; }
      .lp-section { padding: 48px 0; }
      .lp-price-card { padding: 22px 18px; }
      .lp-footer-inner { flex-direction: column; align-items: flex-start; }
    }
    @media (max-width: 480px) {
      .lp-brand span { font-size: 0.94rem; }
      .lp-nav-actions .lp-btn-outline { display: none; }
    }
  </style>
</head>
<body>

  <header class="lp-nav">
    <div class="lp-wrap lp-nav-inner">
      <a href="?lang=<?= htmlspecialchars($lang) ?>" class="lp-brand">
        <img src="app/img/logo-icon.png" alt="WA Blast" onerror="this.onerror=null;this.src='php/img/logo-icon.png';">
        <span>WA Blast</span>
      </a>
      <nav class="lp-links">
        <a href="#fitur"><?= htmlspecialchars($t['nav_features']) ?></a>
        <a href="#platform"><?= htmlspecialchars($t['nav_platform']) ?></a>
        <a href="#harga"><?= htmlspecialchars($t['nav_pricing']) ?></a>
        <a href="#faq"><?= htmlspecialchars($t['nav_faq']) ?></a>
      </nav>
      <div class="lp-nav-actions">
        <a href="?lang=<?= htmlspecialchars($nextLang) ?>" class="lp-icon-btn" title="Switch language">
          <?= $lang === 'id' ? 'EN' : 'ID' ?>
        </a>
        <button type="button" class="lp-icon-btn" id="lpThemeToggle" aria-label="Toggle theme" title="Toggle theme">
          <svg id="lpIconMoon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
          <svg id="lpIconSun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
        </button>
        <a href="app/" class="lp-btn lp-btn-outline"><?= htmlspecialchars($t['nav_login']) ?></a>
        <a href="app/checkout.php?plan=monthly" class="lp-btn lp-btn-primary"><?= htmlspecialchars($t['nav_start']) ?></a>
      </div>
    </div>
  </header>

  <main>
    <section class="lp-hero">
      <div class="lp-wrap lp-hero-grid">
        <div>
          <h1><?= htmlspecialchars($t['hero_h1']) ?></h1>
          <p><?= htmlspecialchars($t['hero_p']) ?></p>
          <div class="lp-hero-cta">
            <a href="app/checkout.php?plan=monthly" class="lp-btn lp-btn-primary"><?= htmlspecialchars($t['cta_pro']) ?></a>
            <a href="app/" class="lp-btn lp-btn-outline"><?= htmlspecialchars($t['cta_dash']) ?></a>
          </div>
          <div class="lp-store-row">
            <a href="<?= htmlspecialchars($playStoreUrl) ?>" target="_blank" rel="noopener noreferrer" class="lp-store-btn">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.61 1.814L13.793 12 3.61 22.186a1.75 1.75 0 0 1-.61-1.34V3.154c0-.517.224-.998.61-1.34zm11.24 11.24l2.435 2.435-10.916 6.238 8.481-8.673zm3.498-1.999l2.92 1.669c.976.558.976 1.994 0 2.552l-2.92 1.669-2.707-2.707 2.707-3.183zM6.369 2.273l10.916 6.238-2.435 2.435-8.481-8.673z"/></svg>
              <span class="lp-store-meta">
                <small><?= htmlspecialchars($t['play_small']) ?></small>
                <span>Google Play Store</span>
              </span>
            </a>
            <a href="<?= htmlspecialchars($chromeExtUrl) ?>" target="_blank" rel="noopener noreferrer" class="lp-store-btn">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><line x1="21.17" y1="8" x2="12" y2="8"/><line x1="3.95" y1="6.06" x2="8.54" y2="14"/><line x1="10.88" y1="21.94" x2="15.46" y2="14"/></svg>
              <span class="lp-store-meta">
                <small><?= htmlspecialchars($t['play_small']) ?></small>
                <span>Chrome Web Store</span>
              </span>
            </a>
          </div>
        </div>

        <div class="lp-mockup" aria-label="<?= htmlspecialchars($t['mock_title']) ?>">
          <div class="lp-mockup-top">
            <span><?= htmlspecialchars($t['mock_title']) ?></span>
            <span class="lp-mockup-status"><?= htmlspecialchars($t['mock_status']) ?></span>
          </div>
          <div class="lp-mockup-list">
            <div class="lp-mockup-item">
              <strong><?= htmlspecialchars($t['mock_1_t']) ?></strong>
              <span><?= htmlspecialchars($t['mock_1_d']) ?></span>
            </div>
            <div class="lp-mockup-item">
              <strong><?= htmlspecialchars($t['mock_2_t']) ?></strong>
              <span><?= htmlspecialchars($t['mock_2_d']) ?></span>
            </div>
            <div class="lp-mockup-item">
              <strong><?= htmlspecialchars($t['mock_3_t']) ?></strong>
              <span><?= htmlspecialchars($t['mock_3_d']) ?></span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="lp-section" id="fitur">
      <div class="lp-wrap">
        <div class="lp-section-head">
          <h2><?= htmlspecialchars($t['feat_h2']) ?></h2>
          <p><?= htmlspecialchars($t['feat_p']) ?></p>
        </div>
        <div class="lp-grid-2">
          <div class="lp-card">
            <div class="lp-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
            </div>
            <h3><?= htmlspecialchars($t['f1_t']) ?></h3>
            <p><?= htmlspecialchars($t['f1_d']) ?></p>
          </div>
          <div class="lp-card">
            <div class="lp-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            </div>
            <h3><?= htmlspecialchars($t['f2_t']) ?></h3>
            <p><?= htmlspecialchars($t['f2_d']) ?></p>
          </div>
          <div class="lp-card">
            <div class="lp-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </div>
            <h3><?= htmlspecialchars($t['f3_t']) ?></h3>
            <p><?= htmlspecialchars($t['f3_d']) ?></p>
          </div>
          <div class="lp-card">
            <div class="lp-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
            </div>
            <h3><?= htmlspecialchars($t['f4_t']) ?></h3>
            <p><?= htmlspecialchars($t['f4_d']) ?></p>
          </div>
        </div>
      </div>
    </section>

    <section class="lp-section" id="platform">
      <div class="lp-wrap">
        <div class="lp-section-head">
          <h2><?= htmlspecialchars($t['plat_h2']) ?></h2>
          <p><?= htmlspecialchars($t['plat_p']) ?></p>
        </div>
        <div class="lp-grid-3">
          <div class="lp-card">
            <h3><?= htmlspecialchars($t['p1_t']) ?></h3>
            <p><?= htmlspecialchars($t['p1_d']) ?></p>
            <div style="margin-top:16px;">
              <a href="app/" class="lp-btn lp-btn-outline"><?= htmlspecialchars($t['p1_btn']) ?></a>
            </div>
          </div>
          <div class="lp-card">
            <h3><?= htmlspecialchars($t['p2_t']) ?></h3>
            <p><?= htmlspecialchars($t['p2_d']) ?></p>
            <div style="margin-top:16px;">
              <a href="<?= htmlspecialchars($chromeExtUrl) ?>" target="_blank" rel="noopener noreferrer" class="lp-btn lp-btn-outline">Pasang di Chrome</a>
            </div>
          </div>
          <div class="lp-card">
            <h3><?= htmlspecialchars($t['p3_t']) ?></h3>
            <p><?= htmlspecialchars($t['p3_d']) ?></p>
            <div style="margin-top:16px;">
              <a href="<?= htmlspecialchars($playStoreUrl) ?>" target="_blank" rel="noopener noreferrer" class="lp-btn lp-btn-outline"><?= htmlspecialchars($t['p3_btn']) ?></a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="lp-section" id="harga">
      <div class="lp-wrap">
        <div class="lp-section-head">
          <h2><?= htmlspecialchars($t['price_h2']) ?></h2>
          <p><?= htmlspecialchars($t['price_p']) ?></p>
        </div>
        <div class="lp-grid-2" style="max-width:860px;margin:0 auto;">
          <div class="lp-card lp-price-card">
            <div>
              <h3><?= htmlspecialchars($t['pm_t']) ?></h3>
              <?php if ($monthlyOriginalPrice > $monthlyPrice): ?>
                <div style="font-size:13px;color:var(--muted);text-decoration:line-through;margin-bottom:2px;">Rp <?= number_format($monthlyOriginalPrice, 0, ',', '.') ?></div>
              <?php endif; ?>
              <div class="lp-price-val">Rp <?= number_format($monthlyPrice, 0, ',', '.') ?></div>
              <div class="lp-price-period"><?= htmlspecialchars($t['pm_per']) ?></div>
              <ul class="lp-list">
                <li><span class="lp-check">&#10003;</span> Hingga 3 Device WhatsApp aktif</li>
                <li><span class="lp-check">&#10003;</span> Hingga 10 Staf Operator CS</li>
                <li><span class="lp-check">&#10003;</span> <?= htmlspecialchars($proMonthlyLabel ?? 'Unlimited Pesan') ?></li>
                <li><span class="lp-check">&#10003;</span> Auto Reply AI Unlimited (gunakan API Key sendiri)</li>
                <li><span class="lp-check">&#10003;</span> Sinkronisasi Chrome Extension &amp; Android</li>
              </ul>
            </div>
            <a href="app/checkout.php?plan=monthly" class="lp-btn lp-btn-outline"><?= htmlspecialchars($t['pm_btn']) ?></a>
          </div>
          <div class="lp-card lp-price-card featured">
            <div>
              <div style="display:inline-block;padding:4px 10px;border-radius:999px;background:var(--accent-dim);color:var(--accent);font-size:0.75rem;font-weight:700;margin-bottom:10px;">Paling Hemat &amp; Populer</div>
              <h3><?= htmlspecialchars($t['py_t']) ?></h3>
              <?php if ($yearlyOriginalPrice > $yearlyPrice): ?>
                <div style="font-size:13px;color:var(--muted);text-decoration:line-through;margin-bottom:2px;">Rp <?= number_format($yearlyOriginalPrice, 0, ',', '.') ?></div>
              <?php endif; ?>
              <div class="lp-price-val">Rp <?= number_format($yearlyPrice, 0, ',', '.') ?></div>
              <div class="lp-price-period"><?= htmlspecialchars($t['py_per']) ?></div>
              <ul class="lp-list">
                <li><span class="lp-check">&#10003;</span> Hingga 5 Device WhatsApp aktif</li>
                <li><span class="lp-check">&#10003;</span> Hingga 30 Staf Operator CS</li>
                <li><span class="lp-check">&#10003;</span> <?= htmlspecialchars($proYearlyLabel ?? 'Unlimited Pesan') ?></li>
                <li><span class="lp-check">&#10003;</span> Auto Reply AI Unlimited (gunakan API Key sendiri)</li>
                <li><span class="lp-check">&#10003;</span> Sinkronisasi Chrome Extension &amp; Android</li>
              </ul>
            </div>
            <a href="app/checkout.php?plan=yearly" class="lp-btn lp-btn-primary"><?= htmlspecialchars($t['py_btn']) ?></a>
          </div>
        </div>
      </div>
    </section>

    <section class="lp-section" id="faq">
      <div class="lp-wrap">
        <div class="lp-section-head">
          <h2><?= htmlspecialchars($t['faq_h2']) ?></h2>
        </div>
        <div class="lp-faq-list">
          <details class="lp-faq-item">
            <summary><?= htmlspecialchars($t['faq_1_q']) ?> <span>+</span></summary>
            <p><?= htmlspecialchars($t['faq_1_a']) ?></p>
          </details>
          <details class="lp-faq-item">
            <summary><?= htmlspecialchars($t['faq_2_q']) ?> <span>+</span></summary>
            <p><?= htmlspecialchars($t['faq_2_a']) ?></p>
          </details>
          <details class="lp-faq-item">
            <summary><?= htmlspecialchars($t['faq_3_q']) ?> <span>+</span></summary>
            <p><?= htmlspecialchars($t['faq_3_a']) ?></p>
          </details>
        </div>
      </div>
    </section>
  </main>

  <footer class="lp-footer">
    <div class="lp-wrap lp-footer-inner">
      <span>WA Blast &copy; <?= date('Y') ?></span>
      <div class="lp-footer-links">
        <a href="app/privacy"><?= htmlspecialchars($t['privacy']) ?></a>
        <a href="<?= htmlspecialchars($playStoreUrl) ?>" target="_blank" rel="noopener noreferrer">Google Play Store</a>
        <a href="<?= htmlspecialchars($chromeExtUrl) ?>" target="_blank" rel="noopener noreferrer">Chrome Web Store</a>
        <a href="app/"><?= htmlspecialchars($t['dashboard']) ?></a>
      </div>
    </div>
  </footer>

  <script>
    (function () {
      const root = document.documentElement;
      const btn = document.getElementById('lpThemeToggle');
      const iconMoon = document.getElementById('lpIconMoon');
      const iconSun = document.getElementById('lpIconSun');

      function applyTheme(theme) {
        if (theme === 'dark') {
          root.setAttribute('data-theme', 'dark');
          iconMoon.style.display = 'none';
          iconSun.style.display = 'block';
        } else {
          root.removeAttribute('data-theme');
          iconMoon.style.display = 'block';
          iconSun.style.display = 'none';
        }
      }

      const saved = localStorage.getItem('lp_theme') || 'light';
      applyTheme(saved);

      btn.addEventListener('click', function () {
        const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        localStorage.setItem('lp_theme', next);
        applyTheme(next);
      });
    })();
  </script>
</body>
</html>
