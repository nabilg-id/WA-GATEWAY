<?php
declare(strict_types=1);

/**
 * Pelacakan asal user: IP asli, geolokasi + ISP (dengan DB cache), dan info perangkat/HP.
 * Kompatibel dengan PHP 7.4+.
 */
class DeviceTracker
{
    public static function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $cf = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cf, FILTER_VALIDATE_IP) !== false) {
                return $cf;
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
            foreach ($parts as $part) {
                $ip = trim($part);
                if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                    return $ip;
                }
            }
        }
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '127.0.0.1';
    }

    public static function isLocalIp(string $ip): bool
    {
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return true;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * @return array{country:string,region:string,city:string,isp:string,latitude:?float,longitude:?float,is_proxy:int}
     */
    public static function getIpLocation(string $ip): array
    {
        $fallback = [
            'country'   => 'Unknown',
            'region'    => 'Unknown',
            'city'      => 'Unknown',
            'isp'       => 'Unknown',
            'latitude'  => null,
            'longitude' => null,
            'is_proxy'  => 0,
        ];

        if (self::isLocalIp($ip)) {
            $fallback['country'] = 'Local';
            $fallback['region']  = 'Localhost';
            $fallback['city']    = 'Local';
            $fallback['isp']     = 'Local Network';
            return $fallback;
        }

        if (class_exists('Db')) {
            try {
                $cached = Db::fetchOne(
                    'SELECT country, region, city, isp, latitude, longitude, is_proxy, updated_at FROM ip_geo_cache WHERE ip_address = ? LIMIT 1',
                    [$ip]
                );
                if ($cached !== null && !empty($cached['updated_at'])) {
                    $age = time() - strtotime((string) $cached['updated_at']);
                    if ($age < 14 * 86400) {
                        return [
                            'country'   => (string) ($cached['country'] ?? 'Unknown'),
                            'region'    => (string) ($cached['region'] ?? 'Unknown'),
                            'city'      => (string) ($cached['city'] ?? 'Unknown'),
                            'isp'       => (string) ($cached['isp'] ?? 'Unknown'),
                            'latitude'  => $cached['latitude'] !== null ? (float) $cached['latitude'] : null,
                            'longitude' => $cached['longitude'] !== null ? (float) $cached['longitude'] : null,
                            'is_proxy'  => (int) ($cached['is_proxy'] ?? 0),
                        ];
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (!function_exists('curl_init')) {
            return $fallback;
        }

        $ch = curl_init('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,country,regionName,city,isp,lat,lon,proxy');
        if ($ch === false) {
            return $fallback;
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        $raw = curl_exec($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return $fallback;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['status'] ?? '') !== 'success') {
            return $fallback;
        }

        $geo = [
            'country'   => (string) ($data['country'] ?? 'Unknown'),
            'region'    => (string) ($data['regionName'] ?? 'Unknown'),
            'city'      => (string) ($data['city'] ?? 'Unknown'),
            'isp'       => (string) ($data['isp'] ?? 'Unknown'),
            'latitude'  => isset($data['lat']) ? (float) $data['lat'] : null,
            'longitude' => isset($data['lon']) ? (float) $data['lon'] : null,
            'is_proxy'  => !empty($data['proxy']) ? 1 : 0,
        ];

        if (class_exists('Db')) {
            try {
                Db::query(
                    'INSERT INTO ip_geo_cache (ip_address, country, region, city, isp, latitude, longitude, is_proxy, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE country=VALUES(country), region=VALUES(region), city=VALUES(city),
                       isp=VALUES(isp), latitude=VALUES(latitude), longitude=VALUES(longitude), is_proxy=VALUES(is_proxy), updated_at=NOW()',
                    [$ip, $geo['country'], $geo['region'], $geo['city'], $geo['isp'], $geo['latitude'], $geo['longitude'], $geo['is_proxy']]
                );
            } catch (\Throwable $e) {
            }
        }

        return $geo;
    }

    /**
     * @return array{device_type:string,device_model:string,os_name:string,browser_name:string}
     */
    public static function parseUserAgent(?string $ua = null, ?array $server = null): array
    {
        $srv = $server ?? $_SERVER;
        $uaStr = $ua !== null ? $ua : (string) ($srv['HTTP_USER_AGENT'] ?? '');
        $chModel = trim((string) ($srv['HTTP_SEC_CH_UA_MODEL'] ?? ''), "\"' ");
        $chPlat  = trim((string) ($srv['HTTP_SEC_CH_UA_PLATFORM'] ?? ''), "\"' ");

        // Device Type
        $type = 'Desktop';
        if (preg_match('/(bot|crawl|spider|slurp|curl|wget)/i', $uaStr)) {
            $type = 'Bot';
        } elseif (preg_match('/(ipad|tablet|playbook|silk)|(android(?!.*mobile))/i', $uaStr)) {
            $type = 'Tablet';
        } elseif (preg_match('/(iphone|ipod|android.*mobile|windows phone|blackberry|dart\/)/i', $uaStr)) {
            $type = 'Mobile';
        }

        // OS
        $os = 'Unknown';
        if (preg_match('/Android\s*([0-9.]+)?/i', $uaStr, $m)) {
            $os = 'Android' . (!empty($m[1]) ? ' ' . $m[1] : '');
        } elseif (preg_match('/(?:iPhone|iPad|iPod).*OS\s+([0-9_]+)/i', $uaStr, $m)) {
            $os = 'iOS ' . str_replace('_', '.', $m[1]);
        } elseif (stripos($uaStr, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($uaStr, 'Mac OS X') !== false || stripos($uaStr, 'Macintosh') !== false) {
            $os = 'macOS';
        } elseif (stripos($uaStr, 'Linux') !== false) {
            $os = 'Linux';
        } elseif ($chPlat !== '') {
            $os = $chPlat;
        }

        // Browser / Client
        $browser = 'Unknown';
        if (stripos($uaStr, 'Dart/') !== false) {
            $browser = 'WA-Blast Android App';
        } elseif (stripos($uaStr, 'Edg/') !== false) {
            $browser = 'Edge';
        } elseif (stripos($uaStr, 'OPR/') !== false || stripos($uaStr, 'Opera') !== false) {
            $browser = 'Opera';
        } elseif (stripos($uaStr, 'Chrome/') !== false && stripos($uaStr, 'Chromium') === false) {
            $browser = 'Chrome';
        } elseif (stripos($uaStr, 'Firefox/') !== false) {
            $browser = 'Firefox';
        } elseif (stripos($uaStr, 'Safari/') !== false && stripos($uaStr, 'Chrome') === false) {
            $browser = 'Safari';
        } elseif (stripos($uaStr, 'wv)') !== false) {
            $browser = 'WebView';
        }

        $clientPlat = strtolower(trim((string) ($_SERVER['HTTP_X_CLIENT_PLATFORM'] ?? '')));
        $originHdr  = strtolower(trim((string) ($_SERVER['HTTP_ORIGIN'] ?? '')));
        if (
            !empty($_SERVER['HTTP_X_EXTENSION_KEY'])
            || $clientPlat === 'chrome-extension'
            || $clientPlat === 'extension'
            || strpos($originHdr, 'chrome-extension://') === 0
        ) {
            $browser = 'Chrome Extension';
        }

        // Device Model
        $model = $chModel !== '' ? $chModel : 'Unknown';
        if ($model === 'Unknown') {
            if (stripos($uaStr, 'iPhone') !== false) {
                $model = 'iPhone';
            } elseif (stripos($uaStr, 'iPad') !== false) {
                $model = 'iPad';
            } elseif (preg_match('/;\s*([^;)]+)\s+Build\//i', $uaStr, $m)) {
                $model = trim($m[1]);
            } elseif (preg_match('/\b(SM-[A-Z0-9]+|Redmi[^;)]+|POCO[^;)]+|M\d{4}[A-Z0-9]+|CPH\d+|V\d{4}[A-Z]?|RMX\d+)\b/i', $uaStr, $m)) {
                $model = trim($m[1]);
            } elseif ($type === 'Desktop' && $os !== 'Unknown') {
                $model = $os . ' PC';
            }
        }

        return [
            'device_type'  => $type,
            'device_model' => mb_substr($model, 0, 120, 'UTF-8'),
            'os_name'      => mb_substr($os, 0, 80, 'UTF-8'),
            'browser_name' => mb_substr($browser, 0, 80, 'UTF-8'),
        ];
    }

    public static function record(int $userId, string $action): void
    {
        if ($userId <= 0 || !class_exists('Db')) {
            return;
        }
        try {
            $ip  = self::getClientIp();
            $geo = self::getIpLocation($ip);
            $ua  = self::parseUserAgent();
            $raw = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500, 'UTF-8');

            Db::query(
                'INSERT INTO user_access_logs
                 (user_id, action, ip_address, country, region, city, isp, latitude, longitude, device_type, device_model, os_name, browser_name, user_agent_raw)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    mb_substr($action, 0, 50, 'UTF-8'),
                    $ip,
                    $geo['country'],
                    $geo['region'],
                    $geo['city'],
                    $geo['isp'],
                    $geo['latitude'],
                    $geo['longitude'],
                    $ua['device_type'],
                    $ua['device_model'],
                    $ua['os_name'],
                    $ua['browser_name'],
                    $raw,
                ]
            );
        } catch (\Throwable $e) {
        }
    }
}
