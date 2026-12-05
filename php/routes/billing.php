<?php
declare(strict_types=1);

// Rute Billing & Payment Gateway Paywuz.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

/**
 * 1. Webhook Callback dari Paywuz (Publik, tanpa session)
 * Header: X-Paywuz-Signature, X-Paywuz-Event
 */
$R->post('/api/v1/billing/webhook', function (array $p): void {
    $rawBody = (string) file_get_contents('php://input');
    $sigHeader = $_SERVER['HTTP_X_PAYWUZ_SIGNATURE'] ?? null;
    $event = (string) ($_SERVER['HTTP_X_PAYWUZ_EVENT'] ?? '');

    // Verifikasi tanda tangan HMAC-SHA256
    if (!Paywuz::verifyWebhookSignature($rawBody, $sigHeader)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Invalid webhook signature']);
        return;
    }

    $json = json_decode($rawBody, true);
    if (!is_array($json)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
        return;
    }

    $data = $json['data'] ?? $json;
    $orderId = (string) ($data['orderId'] ?? $data['order_id'] ?? '');
    $status = strtoupper((string) ($data['status'] ?? ''));

    if ($orderId === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing orderId']);
        return;
    }

    // Ambil invoice terkait
    $inv = Db::fetchOne('SELECT * FROM invoices WHERE order_id = ?', [$orderId]);
    if (!$inv) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Invoice not found']);
        return;
    }

    // Jika invoice sudah paid, tidak perlu diproses ulang
    if ($inv['status'] === 'paid') {
        ApiResponse::ok(['received' => true, 'already_paid' => true]);
        return;
    }

    $isPaid = ($status === 'PAID' || $status === 'SETTLED' || $status === 'SETTLEMENT' || $status === 'SUCCESS' || $event === 'transaction.paid');
    $isFailed = ($status === 'FAILED' || $status === 'EXPIRED' || $status === 'CANCELLED');

    if ($isPaid) {
        Db::transaction(function (PDO $pdo) use ($inv, $rawBody, $orderId, $status) {
            Db::query(
                'UPDATE invoices SET status = "paid", paid_at = NOW(), raw_response = ? WHERE id = ?',
                [$rawBody, $inv['id']]
            );

            // Perpanjang masa aktif user
            $userId = (int) $inv['user_id'];
            $plan = (string) $inv['plan'];
            $days = ($plan === 'yearly') ? 365 : 30;
            $tier = ($plan === 'lifetime') ? 'lifetime' : 'pro';

            $maxDev = ($plan === 'yearly' || $tier === 'lifetime') ? 5 : (($tier === 'pro') ? 3 : 1);
            $maxUsr = ($plan === 'yearly' || $tier === 'lifetime') ? 30 : (($tier === 'pro') ? 10 : 1);

            if ($tier === 'lifetime') {
                Db::query(
                    'UPDATE users 
                     SET subscription_tier = ?,
                         subscription_until = NULL,
                         subscription_max_devices = GREATEST(subscription_max_devices, ?),
                         subscription_max_users = GREATEST(subscription_max_users, ?)
                     WHERE id = ?',
                    [$tier, $maxDev, $maxUsr, $userId]
                );
            } else {
                Db::query(
                    'UPDATE users 
                     SET subscription_tier = ?,
                         subscription_until = DATE_ADD(COALESCE(GREATEST(subscription_until, NOW()), NOW()), INTERVAL ? DAY),
                         subscription_max_devices = GREATEST(subscription_max_devices, ?),
                         subscription_max_users = GREATEST(subscription_max_users, ?)
                     WHERE id = ?',
                    [$tier, $days, $maxDev, $maxUsr, $userId]
                );
            }

            Audit::log('billing.invoice_paid', 'invoices', (string) $inv['id'], ['order_id' => $orderId, 'plan' => $plan]);
        });
        notifyUpgradeWhatsapp((int) $inv['user_id'], $orderId, (string) $inv['plan'], (int) ($inv['amount'] ?? 0));
    } elseif ($isFailed) {
        $newStatus = ($status === 'EXPIRED') ? 'expired' : 'failed';
        Db::query('UPDATE invoices SET status = ?, raw_response = ? WHERE id = ?', [$newStatus, $rawBody, $inv['id']]);
    }

    ApiResponse::ok(['received' => true]);
});

/**
 * 2. Cek Konfigurasi & Metode Pembayaran yang Didukung (User Dashboard & Landing)
 */
$R->get('/api/v1/billing/config', function (array $p): void {
    $user = Auth::user(); // Publik / opsional login agar tidak melempar 401
    $configured = Paywuz::isConfigured();
    $defaultMethod = (string) Settings::get('PAYWUZ_DEFAULT_METHOD', 'BCAVA');
    $qrisStatus = (string) Settings::get('PAYWUZ_QRIS_STATUS', 'normal');
    $qrisEnabled = (string) Settings::get('PAYWUZ_QRIS_ENABLED', '1') !== '0';
    $monthlyPrice = Settings::getInt('PLAN_PRICE_MONTHLY', 49999);
    $yearlyPrice = Settings::getInt('PLAN_PRICE_YEARLY', 499999);
    $monthlyOriginal = Settings::getInt('PLAN_PRICE_MONTHLY_ORIGINAL', 0);
    $yearlyOriginal = Settings::getInt('PLAN_PRICE_YEARLY_ORIGINAL', 0);

    ApiResponse::ok([
        'configured'     => $configured,
        'default_method' => $defaultMethod,
        'qris_status'    => $qrisStatus,
        'qris_enabled'   => $qrisEnabled,
        'plans' => [
            'monthly' => [
                'id'              => 'monthly',
                'name'            => 'Paket Bulanan',
                'amount'          => $monthlyPrice,
                'original_amount' => $monthlyOriginal > $monthlyPrice ? $monthlyOriginal : 0,
                'period'          => '1 Bulan',
                'features'        => ['3 Device WhatsApp', '10 Operator CS', '10.000 Pesan / Bulan', 'Auto Reply & AI Unlimited (API Key Sendiri)']
            ],
            'yearly' => [
                'id'              => 'yearly',
                'name'            => 'Paket Tahunan (Hemat)',
                'amount'          => $yearlyPrice,
                'original_amount' => $yearlyOriginal > $yearlyPrice ? $yearlyOriginal : 0,
                'period'          => '1 Tahun (12 Bulan)',
                'features'        => ['5 Device WhatsApp', '30 Operator CS', '25.000 Pesan / Bulan', 'Auto Reply & AI Unlimited (API Key Sendiri)']
            ]
        ]
    ]);
});

/**
 * 3. Buat Invoice Pembayaran Baru
 */
$R->post('/api/v1/billing/create', function (array $p): void {
    $user = Auth::require();
    $userId = (int) $user['id'];

    if (!Paywuz::isConfigured()) {
        ApiResponse::fail('Payment Gateway Paywuz belum dikonfigurasi. Hubungi Superadmin.', 400);
    }

    $body = Validate::body();
    $plan = (string) ($body['plan'] ?? 'monthly');
    $method = strtoupper(trim((string) ($body['payment_method'] ?? 'QRIS')));

    // Hitung nominal berdasarkan paket dari Settings dinamis
    $monthlyPrice = Settings::getInt('PLAN_PRICE_MONTHLY', 49999);
    $yearlyPrice = Settings::getInt('PLAN_PRICE_YEARLY', 499999);
    $amount = ($plan === 'yearly') ? $yearlyPrice : $monthlyPrice;

    // Validasi & terapkan kupon promo jika diisi (support multi-kupon + kuota)
    $couponInput = strtoupper(trim((string) ($body['coupon_code'] ?? $body['voucher'] ?? '')));
    $couponLockHeld = false;
    $matchedCouponIdx = null;
    $coupons = [];
    if ($couponInput !== '') {
        // Serialisasi reservasi kuota agar dua checkout bersamaan tidak
        // menggunakan slot terakhir kupon yang sama.
        $couponLockHeld = (int) Db::fetchValue(
            'SELECT GET_LOCK(?, 5)',
            ['wagw_promo_coupon_quota']
        ) === 1;
        if (!$couponLockHeld) {
            ApiResponse::fail('Kuota promo sedang diproses. Coba lagi sebentar.', 503);
        }

        $couponsRaw = (string) Settings::get('PROMO_COUPONS', '[]');
        $coupons = json_decode($couponsRaw, true);
        if (!is_array($coupons)) {
            $coupons = [];
        }

        foreach ($coupons as $idx => $c) {
            if (!is_array($c)) continue;
            $cCode = strtoupper(trim((string) ($c['code'] ?? '')));
            if ($cCode !== '' && hash_equals($cCode, $couponInput)) {
                $matchedCouponIdx = $idx;
                break;
            }
        }

        if ($matchedCouponIdx !== null) {
            $c = $coupons[$matchedCouponIdx];
            $pct = max(0, min(100, (int) ($c['percent'] ?? 0)));
            $maxUses = max(0, (int) ($c['max_uses'] ?? 0));
            $usedCount = max(0, (int) ($c['used_count'] ?? 0));
            if ($pct <= 0) {
                ApiResponse::validation(['fields' => ['coupon_code' => 'Kode kupon tidak valid.']]);
            }
            if ($maxUses > 0 && $usedCount >= $maxUses) {
                ApiResponse::validation(['fields' => ['coupon_code' => 'Kuota kupon sudah habis / expired.']]);
            }
            $amount = max(1000, (int) round($amount * (100 - $pct) / 100));
        } else {
            // Fallback ke single-coupon lama jika ada
            $activeCoupon = strtoupper(trim((string) Settings::get('PROMO_COUPON_CODE', '')));
            $couponPct = max(0, min(100, Settings::getInt('PROMO_COUPON_PERCENT', 0)));
            if ($activeCoupon === '' || $couponPct <= 0 || !hash_equals($activeCoupon, $couponInput)) {
                ApiResponse::validation(['fields' => ['coupon_code' => 'Kode kupon tidak valid atau sudah kedaluwarsa.']]);
            }
            $amount = max(1000, (int) round($amount * (100 - $couponPct) / 100));
        }
    }

    // Generate Order ID Unik (Contoh: WAGW-202611-1234ABCD)
    $orderId = 'WAGW-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

    // Siapkan data customer dari user akun untuk Paywuz API v2
    $custName = trim((string) ($user['name'] ?? $user['username'] ?? 'Pelanggan WA-Blast'));
    $custEmail = trim((string) ($user['email'] ?? ''));
    if ($custEmail === '' || !filter_var($custEmail, FILTER_VALIDATE_EMAIL)) {
        $custEmail = ($user['username'] ?? 'user') . '@wa-blast.com';
    }
    
    // Cari nomor telepon dari profile user atau fallback nomor device WhatsApp miliknya
    $custPhone = trim((string) ($user['phone'] ?? $user['phone_number'] ?? ''));
    if ($custPhone === '') {
        $devPhone = Db::fetchValue('SELECT phone_number FROM devices WHERE created_by = ? AND phone_number IS NOT NULL AND phone_number != "" LIMIT 1', [$userId]);
        if (!empty($devPhone)) {
            $custPhone = (string) $devPhone;
        }
    }
    if ($custPhone === '') {
        $custPhone = '081234567890';
    }

    $customer = [
        'name'  => $custName,
        'email' => $custEmail,
        'phone' => $custPhone,
    ];

    // Request ke Paywuz API v2
    $pwRes = Paywuz::createTransaction($orderId, $amount, $method, 60, null, $customer);

    if (!$pwRes['ok']) {
        if ($couponLockHeld) {
            Db::fetchValue('SELECT RELEASE_LOCK(?)', ['wagw_promo_coupon_quota']);
        }
        ApiResponse::fail('Gagal membuat transaksi Paywuz: ' . ($pwRes['error'] ?: 'Unknown error'), 502);
    }

    $data = $pwRes['data'];
    $paywuzTxId = (string) ($data['id'] ?? $data['transactionId'] ?? '');
    
    // Ekstraksi data pembayaran dari respons Paywuz v2 (data.payment) atau v1 fallback
    $paymentObj = is_array($data['payment'] ?? null) ? $data['payment'] : [];
    $qrString = (string) ($paymentObj['qrString'] ?? $paymentObj['qr_string'] ?? $data['qrString'] ?? $data['qr_string'] ?? '');
    $vaNumber = (string) ($paymentObj['vaNumber'] ?? $paymentObj['va_number'] ?? $paymentObj['retailCode'] ?? $data['vaNumber'] ?? $data['va_number'] ?? '');
    $checkoutUrl = (string) ($paymentObj['url'] ?? $data['checkoutUrl'] ?? $data['redirectUrl'] ?? $data['paymentUrl'] ?? '');

    // Simpan ke tabel invoices
    $invoiceId = Db::insert('invoices', [
        'user_id'        => $userId,
        'order_id'       => $orderId,
        'plan'           => $plan,
        'amount'         => $amount,
        'payment_method' => $method,
        'paywuz_tx_id'   => $paywuzTxId ?: null,
        'qr_string'      => $qrString ?: null,
        'va_number'      => $vaNumber ?: null,
        'checkout_url'   => $checkoutUrl ?: null,
        'status'         => 'pending',
        'raw_response'   => json_encode($data),
    ]);

    if ($matchedCouponIdx !== null) {
        $usedCount = max(0, (int) ($coupons[$matchedCouponIdx]['used_count'] ?? 0));
        $coupons[$matchedCouponIdx]['used_count'] = $usedCount + 1;
        Settings::set('PROMO_COUPONS', json_encode(array_values($coupons)));
    }
    if ($couponLockHeld) {
        Db::fetchValue('SELECT RELEASE_LOCK(?)', ['wagw_promo_coupon_quota']);
    }

    // Ambil fee dan total pembayaran riil dari Paywuz v2
    $feeData = $data['fee'] ?? [];
    $feeAmount = (int) ($feeData['amount'] ?? $feeData['totalIdr'] ?? $feeData['total_idr'] ?? $feeData['baseIdr'] ?? 0);
    $totalPayment = (int) ($data['totalPayment'] ?? $data['total_payment'] ?? ($amount + $feeAmount));

    Audit::log('billing.invoice_created', 'invoices', (string) $invoiceId, ['order_id' => $orderId, 'amount' => $amount, 'total_payment' => $totalPayment]);

    ApiResponse::ok([
        'order_id'       => $orderId,
        'plan'           => $plan,
        'amount'         => $amount,
        'fee'            => $feeAmount,
        'total_payment'  => $totalPayment,
        'payment_method' => $method,
        'qr_string'      => $qrString,
        'va_number'      => $vaNumber,
        'checkout_url'   => $checkoutUrl,
        'expires_in'     => 3600
    ]);
});

/**
 * 4. Cek Status Invoice (Dipakai frontend polling saat modal pembayaran terbuka)
 */
$R->get('/api/v1/billing/status/{orderId}', function (array $p): void {
    $user = Auth::require();
    $orderId = (string) ($p['orderId'] ?? '');

    $inv = Db::fetchOne('SELECT * FROM invoices WHERE order_id = ?', [$orderId]);
    if (!$inv) {
        ApiResponse::fail('Invoice tidak ditemukan', 404);
    }

    // Hanya pemilik invoice atau superadmin yang boleh cek status
    $isOwner = (int) $inv['user_id'] === (int) $user['id'];
    $isSuper = ($user['role'] ?? '') === 'superadmin';

    Db::query(
        "UPDATE invoices SET status = 'expired' WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
    );
    if (!$isOwner && !$isSuper) {
        ApiResponse::forbidden('Bukan invoice milik akun Anda');
    }

    // Jika di database status masih pending, coba sinkronkan langsung ke Paywuz (berguna saat test di localhost tanpa webhook)
    if ($inv['status'] === 'pending' && !empty($inv['order_id'])) {
        $pwCheck = Paywuz::getTransaction($inv['order_id']);
        if ($pwCheck['ok'] && !empty($pwCheck['data']['status'])) {
            $pwStat = strtoupper((string) $pwCheck['data']['status']);
            if ($pwStat === 'PAID' || $pwStat === 'SETTLED' || $pwStat === 'SETTLEMENT' || $pwStat === 'SUCCESS') {
                Db::transaction(function (PDO $pdo) use ($inv, $pwCheck) {
                    Db::query(
                        'UPDATE invoices SET status = "paid", paid_at = NOW(), raw_response = ? WHERE id = ?',
                        [json_encode($pwCheck['data']), $inv['id']]
                    );
                    $days = ($inv['plan'] === 'yearly') ? 365 : 30;
                    $tier = ($inv['plan'] === 'lifetime') ? 'lifetime' : 'pro';
                    $maxDev = ($inv['plan'] === 'yearly' || $tier === 'lifetime') ? 5 : (($tier === 'pro') ? 3 : 1);
                    $maxUsr = ($inv['plan'] === 'yearly' || $tier === 'lifetime') ? 30 : (($tier === 'pro') ? 10 : 1);
                    if ($tier === 'lifetime') {
                        Db::query(
                            'UPDATE users SET subscription_tier = ?, subscription_until = NULL, subscription_max_devices = GREATEST(subscription_max_devices, ?), subscription_max_users = GREATEST(subscription_max_users, ?) WHERE id = ?',
                            [$tier, $maxDev, $maxUsr, (int) $inv['user_id']]
                        );
                    } else {
                        Db::query(
                            'UPDATE users SET subscription_tier = ?, subscription_until = DATE_ADD(COALESCE(GREATEST(subscription_until, NOW()), NOW()), INTERVAL ? DAY), subscription_max_devices = GREATEST(subscription_max_devices, ?), subscription_max_users = GREATEST(subscription_max_users, ?) WHERE id = ?',
                            [$tier, $days, $maxDev, $maxUsr, (int) $inv['user_id']]
                        );
                    }
                    Audit::log('billing.invoice_paid', 'invoices', (string) $inv['id'], ['order_id' => $inv['order_id'], 'source' => 'polling_sync']);
                });
                $inv['status'] = 'paid';
                $inv['paid_at'] = date('Y-m-d H:i:s');
                notifyUpgradeWhatsapp((int) $inv['user_id'], (string) $inv['order_id'], (string) $inv['plan'], (int) ($inv['amount'] ?? 0));
            }
        }
    }

    // Ambil data user terkini jika status paid
    $userCurrent = null;
    if ($inv['status'] === 'paid') {
        $userCurrent = Db::fetchOne(
            'SELECT id, username, subscription_tier, subscription_until, subscription_max_devices, subscription_max_users FROM users WHERE id = ?',
            [(int) $inv['user_id']]
        );
    }

    ApiResponse::ok([
        'order_id'       => $inv['order_id'],
        'plan'           => $inv['plan'] ?? 'monthly',
        'payment_method' => $inv['payment_method'] ?? 'QRIS',
        'status'         => $inv['status'],
        'paid_at'        => $inv['paid_at'],
        'amount'         => (int) $inv['amount'],
        'total_payment'  => (int) $inv['amount'],
        'qr_string'      => $inv['qr_string'] ?? null,
        'va_number'      => $inv['va_number'] ?? null,
        'checkout_url'   => $inv['checkout_url'] ?? null,
        'user'           => $userCurrent
    ]);
});

/**
 * 5. Riwayat Invoice Akun
 */
$R->get('/api/v1/billing/history', function (array $p): void {
    $user = Auth::require();
    $userId = (int) $user['id'];
    $isSuper = ($user['role'] ?? '') === 'superadmin';

    Db::query(
        "UPDATE invoices SET status = 'expired' WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
    );

    if ($isSuper) {
        $rows = Db::fetchAll(
            'SELECT i.*, u.username, u.full_name 
             FROM invoices i 
             LEFT JOIN users u ON u.id = i.user_id 
             ORDER BY i.id DESC LIMIT 100'
        );
    } else {
        $rows = Db::fetchAll(
            'SELECT * FROM invoices WHERE user_id = ? ORDER BY id DESC LIMIT 50',
            [$userId]
        );
    }

    ApiResponse::ok($rows);
});

/**
 * 6. Batalkan Transaksi Invoice (Ganti Metode Lain / Dibatalkan User)
 */
$R->post('/api/v1/billing/cancel/{orderId}', function (array $p): void {
    $user = Auth::require();
    $orderId = trim((string) ($p['orderId'] ?? ''));

    if ($orderId === '') {
        ApiResponse::fail('Parameter order_id wajib diisi', 400);
    }

    $inv = Db::fetchOne('SELECT * FROM invoices WHERE order_id = ?', [$orderId]);
    if (!$inv) {
        ApiResponse::fail('Invoice tidak ditemukan', 404);
    }

    // Hanya pemilik invoice atau superadmin yang boleh membatalkan
    if ((int) $inv['user_id'] !== (int) $user['id'] && ($user['role'] ?? '') !== 'superadmin') {
        ApiResponse::forbidden('Bukan invoice milik akun Anda');
    }

    // Hanya status pending yang boleh dibatalkan lalu dihapus dari DB
    if ($inv['status'] === 'pending') {
        if (Paywuz::isConfigured()) {
            try {
                Paywuz::cancelTransaction($orderId);
            } catch (\Throwable $e) {
            }
        }

        Db::query('DELETE FROM invoices WHERE id = ?', [$inv['id']]);
        Audit::log('billing.invoice_cancelled', 'invoices', (string) $inv['id'], [
            'order_id' => $orderId,
            'deleted'  => true,
            'source'   => 'user_cancelled'
        ]);
    } else {
        ApiResponse::fail('Hanya tagihan berstatus PENDING yang dapat dibatalkan.', 400);
    }

    ApiResponse::ok(['cancelled' => true, 'order_id' => $orderId]);
});

// Kirim notifikasi WhatsApp otomatis saat ada user berhasil upgrade ke PRO
function notifyUpgradeWhatsapp(int $userId, string $orderId, string $plan, int $amount): void
{
    try {
        $target = preg_replace('/\D+/', '', (string) Settings::get('UPGRADE_NOTIFY_WA', '628382986585910'));
        if ($target === '') {
            $target = '628382986585910';
        }
        if (strpos($target, '0') === 0) {
            $target = '62' . substr($target, 1);
        }

        $u = Db::fetchOne('SELECT username, full_name, phone, business_name FROM users WHERE id = ? LIMIT 1', [$userId]);
        $uname = $u ? trim((string) ($u['full_name'] ?: $u['username'])) : ('User #' . $userId);
        $uHandle = $u && !empty($u['username']) ? '@' . $u['username'] : '-';
        $uPhone = $u && !empty($u['phone']) ? (string) $u['phone'] : '-';
        $planLabel = ($plan === 'yearly')
            ? 'Paket PRO (Tahunan)'
            : (($plan === 'lifetime') ? 'Paket PRO (Lifetime)' : 'Paket PRO (Bulanan)');

        $msg = "🔔 *NOTIFIKASI PEMBAYARAN LUNAS (UPGRADE PRO)*\n\n"
             . "Pelanggan telah berhasil menyelesaikan pembayaran *{$planLabel}*!\n\n"
             . "📄 *Rincian Transaksi:*\n"
             . "• No. Referensi : {$orderId}\n"
             . "• Nama User : {$uname} ({$uHandle})\n"
             . "• No. WhatsApp : {$uPhone}\n"
             . "• Jenis Paket : {$planLabel}\n"
             . "• Total Diterima : Rp " . number_format($amount, 0, ',', '.') . "\n"
             . "• Waktu Berhasil : " . date('d M Y H:i:s') . " WIB\n"
             . "• Status Sistem : *LUNAS & PAKET PRO AKTIF OTOMATIS* ✅";

        $senderCode = 'device_1785571975808';
        $sentViaApi = false;
        if (function_exists('curl_init')) {
            $apiUrl = 'http://202.155.91.221:3000/send-message?tujuan=' . urlencode($target)
                . '&pesan=' . urlencode($msg)
                . '&device_id=' . urlencode($senderCode);
            $ch = curl_init($apiUrl);
            if ($ch !== false) {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
                curl_exec($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($httpCode >= 200 && $httpCode < 300) {
                    $sentViaApi = true;
                }
            }
        }

        if (!$sentViaApi) {
            Repo::queue()->enqueue([
                'device_code'  => $senderCode,
                'target_jid'   => $target . '@s.whatsapp.net',
                'target_phone' => $target,
                'text'         => $msg,
                'message_type' => 'text',
                'source'       => 'manual',
                'priority'     => 10,
                'created_by'   => $userId,
            ]);
        }
    } catch (\Throwable $e) {
    }
}

// Daftar seluruh transaksi invoice (Khusus Superadmin)
$R->get('/api/v1/billing/transactions', function (array $p): void {
    Auth::requireSuperAdmin();
    try {
        $q = Validate::query();
        $limit = max(1, min(100, (int) ($q['limit'] ?? 20)));
        $offset = max(0, (int) ($q['offset'] ?? 0));
        $status = trim((string) ($q['status'] ?? ''));

        $where = '1=1';
        $params = [];
        if ($status !== '' && in_array($status, ['pending', 'paid', 'failed', 'expired'], true)) {
            $where .= ' AND i.status = ?';
            $params[] = $status;
        }

        $total = (int) Db::fetchValue("SELECT COUNT(*) FROM invoices i WHERE {$where}", $params);
        $items = Db::fetchAll(
            "SELECT i.*, u.username
               FROM invoices i
               LEFT JOIN users u ON u.id = i.user_id
              WHERE {$where}
              ORDER BY i.id DESC
              " . Db::limit($limit, $offset),
            $params
        );

        ApiResponse::ok([
            'items'  => $items,
            'total'  => $total,
            'limit'  => $limit,
            'offset' => $offset,
        ]);
    } catch (\Throwable $e) {
        ApiResponse::fail('Gagal memuat transaksi: ' . $e->getMessage(), 500);
    }
});


