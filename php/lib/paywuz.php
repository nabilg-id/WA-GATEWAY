<?php
declare(strict_types=1);

/**
 * Helper komunikasi ke Payment Gateway Paywuz API v2 (https://paywuz.id/docs/v2)
 *
 * Mendukung inisiasi transaksi QRIS, Virtual Account, Retail (Indomaret/Alfamart),
 * All-methods redirect, verifikasi HMAC-SHA256 webhook, dan pengecekan status transaksi.
 */
final class Paywuz
{
    private const BASE_URL = 'https://api.paywuz.id/v2';

    private function __construct()
    {
    }

    /**
     * Dapatkan API Key Paywuz dari tabel settings atau environment variable.
     */
    public static function getApiKey(): string
    {
        $val = Settings::get('PAYWUZ_API_KEY');
        if (!empty($val)) {
            return trim($val);
        }
        return (string) (getenv('PAYWUZ_API_KEY') ?: '');
    }

    /**
     * Cek apakah API Key sudah dikonfigurasi.
     */
    public static function isConfigured(): bool
    {
        return self::getApiKey() !== '';
    }

    /**
     * Ambil mode environment (sandbox / production).
     */
    public static function getEnv(): string
    {
        $val = strtolower((string) Settings::get('PAYWUZ_ENV', 'sandbox'));
        return ($val === 'production') ? 'production' : 'sandbox';
    }

    /**
     * Ambil daftar metode pembayaran yang aktif dari Paywuz (GET /v2/payment-methods?amount={amount}).
     *
     * @param int|null $amount Nominal transaksi dalam IDR (Rupiah) untuk simulasi kalkulasi fee
     * @return array [ok => bool, status => int, data => array, error => ?string]
     */
    public static function getPaymentMethods(?int $amount = null): array
    {
        $apiKey = self::getApiKey();
        if ($apiKey === '') {
            return [
                'ok' => false,
                'status' => 400,
                'data' => [],
                'error' => 'Paywuz API Key belum dikonfigurasi.'
            ];
        }

        $url = self::BASE_URL . '/payment-methods' . ($amount !== null && $amount > 0 ? ('?amount=' . $amount) : '');
        $res = self::request('GET', $url, null, $apiKey);
        $json = $res['body'];

        if ($res['status'] >= 200 && $res['status'] < 300) {
            return [
                'ok' => true,
                'status' => $res['status'],
                'data' => $json['data'] ?? $json,
                'error' => null
            ];
        }

        return [
            'ok' => false,
            'status' => $res['status'],
            'data' => [],
            'error' => $json['error']['message'] ?? $json['message'] ?? $json['error'] ?? ('Gagal mengambil metode: HTTP ' . $res['status'])
        ];
    }

    /**
     * Normalisasi nomor HP Indonesia untuk spesifikasi Paywuz v2
     * Buyer phone must be an Indonesian mobile number (08xx, 62xx or +62)
     */
    public static function formatIndonesianPhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if ($clean === '') {
            return '081234567890';
        }
        if (strpos($clean, '62') === 0) {
            return '0' . substr($clean, 2);
        }
        if (strpos($clean, '0') === 0) {
            return $clean;
        }
        return '0' . $clean;
    }

    /**
     * Inisiasi transaksi ke Paywuz API v2.
     * Otomatis melakukan routing ke endpoint v2 yang tepat:
     * - QRIS: POST /v2/transactions/qris
     * - Virtual Account (*VA): POST /v2/transactions/va
     * - Retail (ALFAMART / INDOMARET): POST /v2/transactions/retail
     * - Lainnya: POST /v2/transactions/all
     *
     * @param string $orderId ID pesanan unik
     * @param int $amount Nominal transaksi dalam IDR
     * @param string $paymentMethod Kode metode pembayaran (QRIS, BCAVA, BRIVA, BNIVA, MANDIRIVA, dll)
     * @param int $expiryMinutes Masa berlaku transaksi (menit)
     * @param string|null $redirectUrl URL pengalihan
     * @param array $customer Data customer ['name' => '...', 'email' => '...', 'phone' => '...']
     * @param array $metadata Data tambahan opsional
     * @return array [ok => bool, status => int, data => array, error => ?string]
     */
    public static function createTransaction(
        string $orderId,
        int $amount,
        string $paymentMethod = 'QRIS',
        int $expiryMinutes = 60,
        ?string $redirectUrl = null,
        array $customer = [],
        array $metadata = []
    ): array {
        $apiKey = self::getApiKey();
        if ($apiKey === '') {
            return [
                'ok' => false,
                'status' => 400,
                'data' => [],
                'error' => 'Paywuz API Key belum dikonfigurasi oleh Superadmin.'
            ];
        }

        $code = strtoupper(trim($paymentMethod));
        $custName = trim((string) ($customer['name'] ?? 'Pelanggan WA-Blast'));
        if ($custName === '') {
            $custName = 'Pelanggan WA-Blast';
        }
        $custEmail = trim((string) ($customer['email'] ?? 'billing@wa-blast.com'));
        if ($custEmail === '' || !filter_var($custEmail, FILTER_VALIDATE_EMAIL)) {
            $custEmail = 'user@wa-blast.com';
        }
        $custPhone = self::formatIndonesianPhone((string) ($customer['phone'] ?? '081234567890'));

        $customerPayload = [
            'name'  => $custName,
            'email' => $custEmail,
            'phone' => $custPhone,
        ];

        // Tentukan endpoint v2 berdasarkan jenis metode
        if ($code === 'QRIS') {
            $url = self::BASE_URL . '/transactions/qris';
            $payload = [
                'orderId'  => $orderId,
                'amount'   => $amount,
                'customer' => $customerPayload,
            ];
        } elseif (in_array($code, ['ALFAMART', 'INDOMARET'], true)) {
            $url = self::BASE_URL . '/transactions/retail';
            $payload = [
                'orderId'  => $orderId,
                'amount'   => $amount,
                'retailer' => $code,
                'customer' => [
                    'name' => $custName,
                ],
            ];
        } elseif (substr($code, -2) === 'VA') {
            $url = self::BASE_URL . '/transactions/va';
            $payload = [
                'orderId'  => $orderId,
                'amount'   => $amount,
                'bank'     => $code,
                'customer' => $customerPayload,
            ];
        } else {
            $url = self::BASE_URL . '/transactions/all';
            $payload = [
                'orderId'  => $orderId,
                'amount'   => $amount,
                'customer' => $customerPayload,
            ];
            if (!empty($redirectUrl)) {
                $payload['redirectUrl'] = $redirectUrl;
            }
        }

        if (!empty($metadata)) {
            $payload['metadata'] = $metadata;
        }

        $res = self::request('POST', $url, $payload, $apiKey);
        $json = $res['body'];

        if ($res['status'] >= 200 && $res['status'] < 300) {
            return [
                'ok'     => true,
                'status' => $res['status'],
                'data'   => $json['data'] ?? $json,
                'error'  => null
            ];
        }

        $msg = $json['error']['message'] ?? $json['message'] ?? $json['error'] ?? ('Gagal membuat transaksi: HTTP ' . $res['status']);
        return [
            'ok'     => false,
            'status' => $res['status'],
            'data'   => $json,
            'error'  => (string) $msg
        ];
    }

    /**
     * Batalkan transaksi di Paywuz v2 (POST /v2/transactions/:orderId/cancel).
     *
     * @param string $orderId ID pesanan
     * @return array [ok => bool, status => int, data => array, error => ?string]
     */
    public static function cancelTransaction(string $orderId): array
    {
        $apiKey = self::getApiKey();
        if ($apiKey === '') {
            return ['ok' => false, 'status' => 400, 'data' => [], 'error' => 'API Key belum diset'];
        }

        $url = self::BASE_URL . '/transactions/' . rawurlencode($orderId) . '/cancel';
        $res = self::request('POST', $url, [], $apiKey);
        $json = $res['body'];

        return [
            'ok'     => ($res['status'] >= 200 && $res['status'] < 300),
            'status' => $res['status'],
            'data'   => $json['data'] ?? $json,
            'error'  => $json['error']['message'] ?? $json['message'] ?? $json['error'] ?? null
        ];
    }

    /**
     * Ambil detail transaksi langsung dari Paywuz v2 (GET /v2/transactions/:orderId).
     */
    public static function getTransaction(string $orderId): array
    {
        $apiKey = self::getApiKey();
        if ($apiKey === '') {
            return ['ok' => false, 'status' => 400, 'error' => 'API Key belum diset'];
        }

        $url = self::BASE_URL . '/transactions/' . rawurlencode($orderId);
        $res = self::request('GET', $url, null, $apiKey);
        return [
            'ok'     => ($res['status'] >= 200 && $res['status'] < 300),
            'status' => $res['status'],
            'data'   => $res['body']['data'] ?? $res['body'],
            'error'  => $res['body']['error']['message'] ?? $res['body']['message'] ?? null
        ];
    }

    /**
     * Verifikasi keaslian webhook dari Paywuz menggunakan HMAC-SHA256.
     * Paywuz mengirimkan header 'X-Paywuz-Signature: sha256=<hex_hash>'.
     */
    public static function verifyWebhookSignature(string $rawBody, ?string $signatureHeader): bool
    {
        if (empty($signatureHeader)) {
            return false;
        }

        $apiKey = self::getApiKey();
        if ($apiKey === '') {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $apiKey);

        // Gunakan hash_equals untuk proteksi timing attacks
        return hash_equals($expected, trim($signatureHeader));
    }

    /**
     * HTTP Client cURL internal.
     */
    private static function request(string $method, string $url, ?array $payload, string $apiKey): array
    {
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?: []));
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return [
                'status' => 0,
                'body'   => ['error' => 'cURL Error: ' . $err]
            ];
        }

        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $json = ['raw' => (string) $raw];
        }

        return [
            'status' => $status,
            'body'   => $json
        ];
    }
}

