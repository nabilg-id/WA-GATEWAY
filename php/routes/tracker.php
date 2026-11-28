<?php
/**
 * Superadmin User Access & Device Tracker routes.
 */

require_once __DIR__ . '/../lib/device_tracker.php';

$R->get('/api/v1/tracker/logs', function (array $p): void {
    Auth::requireSuperAdmin();

    $userId     = isset($_GET['user_id']) && $_GET['user_id'] !== '' ? (int) $_GET['user_id'] : null;
    $ip         = trim((string) ($_GET['ip'] ?? ''));
    $q          = trim((string) ($_GET['q'] ?? ''));
    $deviceType = trim((string) ($_GET['device_type'] ?? ''));
    $limit      = (int) ($_GET['limit'] ?? 100);
    if ($limit < 1) {
        $limit = 100;
    } elseif ($limit > 500) {
        $limit = 500;
    }

    $where  = [];
    $params = [];

    if ($userId !== null && $userId > 0) {
        $where[]  = 'l.user_id = ?';
        $params[] = $userId;
    }
    if ($ip !== '') {
        $where[]  = 'l.ip_address LIKE ?';
        $params[] = '%' . $ip . '%';
    }
    if ($deviceType !== '') {
        $where[]  = 'l.device_type = ?';
        $params[] = $deviceType;
    }
    if ($q !== '') {
        $where[]  = '(l.city LIKE ? OR l.region LIKE ? OR l.country LIKE ? OR l.isp LIKE ? OR l.device_model LIKE ? OR u.username LIKE ? OR u.full_name LIKE ?)';
        $like     = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $rows = Db::fetchAll(
        "SELECT l.id, l.user_id, u.username, u.full_name, l.action, l.ip_address,
                l.country, l.region, l.city, l.isp, l.latitude, l.longitude,
                l.device_type, l.device_model, l.os_name, l.browser_name,
                l.user_agent_raw, l.created_at
           FROM user_access_logs l
           LEFT JOIN users u ON u.id = l.user_id
           $sqlWhere
          ORDER BY l.id DESC
          LIMIT $limit",
        $params
    );

    ApiResponse::ok([
        'items' => $rows,
    ]);
});
