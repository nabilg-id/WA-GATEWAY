<?php
declare(strict_types=1);
$lang = strtolower(substr((string) ($_GET['lang'] ?? 'id'), 0, 2));
$isEn = $lang === 'en';
?>
<!doctype html>
<html lang="<?= $isEn ? 'en' : 'id' ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $isEn ? 'Terms of Use' : 'Syarat & Ketentuan Penggunaan' ?> - WA Blast</title>
  <style>
    body{font:16px/1.7 system-ui,sans-serif;max-width:860px;margin:40px auto;padding:0 20px;color:#17202a}
    h1,h2{line-height:1.25} section{margin:24px 0} .notice{padding:14px 18px;background:#fff7ed;border-left:4px solid #ea580c}
    a{color:#047857}
  </style>
</head>
<body>
  <p><a href="index.html?mode=register">&larr; <?= $isEn ? 'Back to registration' : 'Kembali ke pendaftaran' ?></a></p>
  <h1><?= $isEn ? 'Terms of Use' : 'Syarat & Ketentuan Penggunaan' ?></h1>
  <p><?= $isEn ? 'Effective date: December 5, 2026' : 'Berlaku sejak: 5 Desember 2026' ?></p>
  <section>
    <h2><?= $isEn ? 'Prohibited use' : 'Penggunaan yang dilarang' ?></h2>
    <p><?= $isEn
      ? 'You agree not to use WA Blast, its API, contact imports, scheduling, or messaging features for activities prohibited by applicable law or contrary to Islamic principles.'
      : 'Dengan menggunakan WA Blast, Anda setuju tidak memakai aplikasi, API, import kontak, penjadwalan, maupun fitur pesan untuk kegiatan yang dilarang hukum atau bertentangan dengan prinsip Islam.' ?></p>
    <div class="notice">
      <strong><?= $isEn ? 'Examples include:' : 'Contoh penggunaan yang dilarang:' ?></strong>
      <ul>
        <li><?= $isEn ? 'Promotion or facilitation of interest-based lending or transactions (riba), including conventional interest-bearing home loans (KPR).' : 'Promosi atau fasilitasi pinjaman/transaksi berbunga (riba), termasuk KPR konvensional berbunga.' ?></li>
        <li><?= $isEn ? 'Gambling, fraud, scams, impersonation, or unlawful financial schemes.' : 'Judi, penipuan, scam, penyamaran identitas, atau skema keuangan ilegal.' ?></li>
        <li><?= $isEn ? 'Harassment, threats, unlawful content, or bulk messages sent without a lawful basis or recipient consent.' : 'Pelecehan, ancaman, konten ilegal, atau pesan massal tanpa dasar yang sah maupun persetujuan penerima.' ?></li>
      </ul>
    </div>
    <p><?= $isEn
      ? 'This list is illustrative and does not cover every prohibited activity. You are responsible for ensuring that your messages and contact lists comply with applicable law, platform rules, and these terms.'
      : 'Daftar ini adalah contoh dan tidak mencakup semua aktivitas terlarang. Anda bertanggung jawab memastikan pesan dan daftar kontak mematuhi hukum yang berlaku, aturan platform, serta ketentuan ini.' ?></p>
  </section>
  <section>
    <h2><?= $isEn ? 'Enforcement' : 'Penegakan ketentuan' ?></h2>
    <p><?= $isEn
      ? 'WA Blast may review reports and restrict, suspend, or terminate access when there is a reasonable indication of prohibited use, subject to applicable law.'
      : 'WA Blast dapat meninjau laporan dan membatasi, menangguhkan, atau menghentikan akses apabila terdapat indikasi wajar penggunaan yang dilarang, dengan tetap mengikuti hukum yang berlaku.' ?></p>
  </section>
  <section>
    <h2><?= $isEn ? 'Agreement' : 'Persetujuan' ?></h2>
    <p><?= $isEn
      ? 'By checking the agreement box during registration, you confirm that you have read and agree to these terms.'
      : 'Dengan mencentang persetujuan saat mendaftar, Anda menyatakan telah membaca dan menyetujui ketentuan ini.' ?></p>
  </section>
</body>
</html>
