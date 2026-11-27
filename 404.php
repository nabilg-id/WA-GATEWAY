<?php
declare(strict_types=1);

http_response_code(404);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>404 - Halaman Tidak Ditemukan | WA Blast</title>
  <link rel="icon" type="image/png" href="/app/img/logo-icon.png">
  <style>
    :root {
      --bg: #F1F5F9;
      --bg-2: #FFFFFF;
      --accent: #15803D;
      --accent-2: #166534;
      --text: #0F172A;
      --text-2: #475569;
      --border: rgba(15, 23, 42, 0.10);
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      font-family: 'Fira Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      background: var(--bg);
      color: var(--text);
    }
    .box {
      max-width: 460px;
      width: 100%;
      background: var(--bg-2);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 36px 28px;
      text-align: center;
    }
    .code {
      font-size: 3.5rem;
      font-weight: 800;
      line-height: 1;
      color: var(--accent);
      margin: 0 0 12px;
    }
    h1 {
      margin: 0 0 10px;
      font-size: 1.35rem;
      font-weight: 700;
    }
    p {
      margin: 0 0 24px;
      color: var(--text-2);
      font-size: 0.95rem;
      line-height: 1.5;
    }
    .btn {
      display: inline-block;
      padding: 11px 22px;
      border-radius: 10px;
      background: var(--accent);
      color: #FFFFFF;
      font-weight: 600;
      font-size: 0.92rem;
      text-decoration: none;
    }
    .btn:hover { background: var(--accent-2); }
  </style>
</head>
<body>
  <div class="box">
    <div class="code">404</div>
    <h1>Halaman Tidak Ditemukan</h1>
    <p>URL yang Anda akses tidak tersedia atau sudah dipindahkan.</p>
    <a href="/" class="btn">Kembali ke Beranda</a>
  </div>
</body>
</html>
