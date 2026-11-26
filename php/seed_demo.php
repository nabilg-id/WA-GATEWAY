<?php
declare(strict_types=1);

/**
 * WA-Blast - One-Click Play Store Demo Data Seeder
 * 
 * Kegunaan: Mengisi database hosting dengan akun dan data dummy realistis
 * untuk keperluan screenshot di Google Play Store & Pengujian Aplikasi.
 * 
 * Akses: https://wablast.mikro.co.id/seed_demo.php
 */

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    die('File config.php tidak ditemukan. Pastikan file ini berada di folder yang sama dengan config.php.');
}

$CFG = require $configFile;
require_once __DIR__ . '/lib/db.php';

$message = '';
$status = 'idle';
$error = '';

// Handle action jika dipanggil
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'seed') {
        try {
            $pdo = Db::connect($CFG['db']);
            $sqlFile = __DIR__ . '/install/seed_playstore_demo.sql';
            
            if (!file_exists($sqlFile)) {
                throw new Exception('File sql ' . $sqlFile . ' tidak ditemukan.');
            }

            $sqlContent = file_get_contents($sqlFile);
            
            // Eksekusi SQL
            $pdo->exec($sqlContent);
            
            $status = 'success';
            $message = 'Akun dan seluruh data dummy Play Store berhasil ditambahkan ke database!';
        } catch (Throwable $e) {
            $status = 'error';
            $error = $e->getMessage();
        }
    } elseif ($_GET['action'] === 'delete_installer') {
        // Hapus file ini untuk keamanan
        @unlink(__FILE__);
        die('<h3>File installer ini telah berhasil dihapus dari server demi keamanan.</h3><p><a href="index.php">Kembali ke Dashboard</a></p>');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Data Dummy Play Store - WA-Blast</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #15803d;
            --primary-hover: #166534;
            --primary-light: #dcfce7;
            --primary-text: #166534;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-600: #475569;
            --slate-700: #334155;
            --slate-800: #1e293b;
            --slate-900: #0f172a;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        body {
            background-color: var(--slate-50);
            color: var(--slate-800);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 20px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.03);
            max-width: 640px;
            width: 100%;
            padding: 36px;
        }
        .header {
            text-align: center;
            margin-bottom: 28px;
        }
        .header .badge {
            display: inline-block;
            background: var(--primary-light);
            color: var(--primary-text);
            font-size: 12px;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: 999px;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .header h1 {
            font-size: 26px;
            font-weight: 800;
            color: var(--slate-900);
            margin-bottom: 8px;
        }
        .header p {
            color: var(--slate-600);
            font-size: 14px;
            line-height: 1.5;
        }
        .alert {
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 24px;
            font-size: 14px;
            line-height: 1.5;
        }
        .alert-success {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
        }
        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
        }
        .info-box {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 24px;
        }
        .info-title {
            font-weight: 700;
            font-size: 14px;
            color: var(--slate-900);
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px dashed var(--slate-200);
            font-size: 14px;
        }
        .info-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }
        .info-label {
            color: var(--slate-600);
        }
        .info-val {
            font-weight: 700;
            color: var(--slate-900);
            font-family: monospace;
            background: #e2e8f0;
            padding: 2px 8px;
            border-radius: 6px;
        }
        .feature-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 28px;
        }
        .feature-item {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 13px;
            color: var(--slate-700);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .feature-item span {
            color: var(--primary);
            font-weight: 800;
        }
        .btn-group {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 14px 20px;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            border: none;
        }
        .btn-primary {
            background: var(--primary);
            color: #ffffff;
        }
        .btn-primary:hover {
            background: var(--primary-hover);
        }
        .btn-secondary {
            background: var(--slate-100);
            color: var(--slate-700);
        }
        .btn-secondary:hover {
            background: var(--slate-200);
        }
        .btn-danger {
            background: #fee2e2;
            color: #991b1b;
            font-size: 13px;
            padding: 10px;
        }
        .btn-danger:hover {
            background: #fecaca;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <span class="badge">Google Play Store Ready</span>
            <h1>Dummy Data Setup</h1>
            <p>Menyiapkan akun khusus dan data dummy lengkap (Device, Blast, Kontak, Template, & Chat) untuk keperluan screenshot Play Store aplikasi WA-Blast.</p>
        </div>

        <?php if ($status === 'success'): ?>
            <div class="alert alert-success">
                <strong>Berhasil!</strong> <?= htmlspecialchars($message) ?>
            </div>
        <?php elseif ($status === 'error'): ?>
            <div class="alert alert-error">
                <strong>Terjadi Kesalahan:</strong> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <div class="info-title">Detail Akun Demo Play Store</div>
            <div class="info-row">
                <span class="info-label">Username</span>
                <span class="info-val">demostore</span>
            </div>
            <div class="info-row">
                <span class="info-label">Password</span>
                <span class="info-val">Demo12345!</span>
            </div>
            <div class="info-row">
                <span class="info-label">Nama Bisnis</span>
                <span class="info-val" style="font-family: inherit;">Berkah Digital Store</span>
            </div>
            <div class="info-row">
                <span class="info-label">Tier Layanan</span>
                <span class="info-val" style="background: #dcfce7; color: #166534;">Lifetime (Semua Fitur Aktif)</span>
            </div>
        </div>

        <div class="feature-grid">
            <div class="feature-item"><span>✓</span> 2 Device Online (Connected)</div>
            <div class="feature-item"><span>✓</span> 15 Kontak Pelanggan & Reseller</div>
            <div class="feature-item"><span>✓</span> 6 Template Pesan Bisnis</div>
            <div class="feature-item"><span>✓</span> 3 Kampanye Broadcast Selesai</div>
            <div class="feature-item"><span>✓</span> Riwayat Chat WhatsApp Nyata</div>
            <div class="feature-item"><span>✓</span> Rule Auto-Reply Bot CS 24 Jam</div>
        </div>

        <div class="btn-group">
            <?php if ($status !== 'success'): ?>
                <a href="?action=seed" class="btn btn-primary">Terapkan Data Dummy Sekarang</a>
            <?php else: ?>
                <a href="index.php" class="btn btn-primary">Buka Dashboard Web</a>
                <a href="?action=delete_installer" class="btn btn-danger" onclick="return confirm('Hapus file setup ini dari server sekarang?')">Hapus File Setup Ini (Keamanan)</a>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
