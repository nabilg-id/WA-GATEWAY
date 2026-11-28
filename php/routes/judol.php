<?php
declare(strict_types=1);
// Rute Fitur Blokir > Pembasmi Judol (khusus Super Admin).

require_once __DIR__ . '/../lib/content_guard.php';

$R->get('/api/v1/judol/dashboard', function (array $p): void {
    Auth::requireSuperAdmin();
    $limit = ContentGuard::getTotalLimit();

    $blockedUsers = 0;
    $monitoredUsers = 0;
    $totalViolations = 0;
    $users = [];
    $logs = [];

    try {
        $blockedUsers = (int) Db::fetchValue('SELECT COUNT(*) FROM users WHERE is_blocked_judol = 1');
        $monitoredUsers = (int) Db::fetchValue('SELECT COUNT(*) FROM users WHERE judol_violation_count > 0 AND is_blocked_judol = 0');
        $totalViolations = (int) Db::fetchValue('SELECT COUNT(*) FROM judol_violations');
        $users = Db::fetchAll(
            'SELECT id, username, full_name, status, judol_violation_count, is_blocked_judol, blocked_at, blocked_reason
               FROM users
              WHERE judol_violation_count > 0 OR is_blocked_judol = 1
              ORDER BY is_blocked_judol DESC, judol_violation_count DESC, id DESC
              LIMIT 100'
        );
        $logs = Db::fetchAll(
            'SELECT v.id, v.user_id, u.username, v.source, v.matched_pattern, v.snippet, v.created_at
               FROM judol_violations v
               LEFT JOIN users u ON u.id = v.user_id
              ORDER BY v.id DESC
              LIMIT 50'
        );
    } catch (\Throwable $e) {
    }

    ApiResponse::ok([
        'stats' => [
            'blocked_users'    => $blockedUsers,
            'monitored_users'  => $monitoredUsers,
            'total_violations' => $totalViolations,
            'total_limit'      => $limit,
        ],
        'users' => $users,
        'logs'  => $logs,
    ]);
});

$R->post('/api/v1/judol/limit', function (array $p): void {
    Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $body = Validate::body();
    $limit = max(1, min(100, (int) ($body['limit'] ?? 3)));
    ContentGuard::setTotalLimit($limit);
    Audit::log('judol.limit_updated', 'settings', null, ['limit' => $limit]);
    ApiResponse::ok(['limit' => $limit, 'message' => 'Total limit pelanggaran judol diperbarui.']);
});

$R->post('/api/v1/judol/users/{id}/block', function (array $p): void {
    $cur = Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $uid = (int) $p['id'];
    if ($uid === (int) $cur['id']) {
        ApiResponse::fail('Tidak dapat memblokir akun sendiri.', 400);
    }
    ContentGuard::blockUserJudol($uid, 'Diblokir manual oleh Super Admin (Pembasmi Judol)');
    Audit::log('judol.user_blocked', 'users', (string) $uid, []);
    ApiResponse::ok(['message' => 'User diblokir.']);
});

$R->post('/api/v1/judol/users/{id}/unblock', function (array $p): void {
    Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $uid = (int) $p['id'];
    ContentGuard::unblockUserJudol($uid);
    Audit::log('judol.user_unblocked', 'users', (string) $uid, []);
    ApiResponse::ok(['message' => 'Blokir user dibuka.']);
});

$R->post('/api/v1/judol/users/{id}/reset', function (array $p): void {
    Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $uid = (int) $p['id'];
    ContentGuard::resetViolations($uid);
    Audit::log('judol.user_reset', 'users', (string) $uid, []);
    ApiResponse::ok(['message' => 'Pelanggaran user direset.']);
});

$R->post('/api/v1/judol/scan', function (array $p): void {
    Auth::requireSuperAdmin();
    Auth::requireCsrf();
    $body = Validate::body();
    $limit = max(50, min(1000, (int) ($body['limit'] ?? 300)));
    $findings = [];

    try {
        $msgs = Db::fetchAll(
            "SELECT m.id, d.created_by AS user_id, u.username, m.message_text, m.created_at
               FROM messages m
               INNER JOIN devices d ON d.id = m.device_id
               LEFT JOIN users u ON u.id = d.created_by
              WHERE m.direction = 'out' AND m.message_text IS NOT NULL AND m.message_text != ''
              ORDER BY m.id DESC
              LIMIT " . $limit
        );
        foreach ($msgs as $m) {
            $hit = ContentGuard::checkJudol((string) $m['message_text']);
            if ($hit !== null) {
                $findings[] = [
                    'source'   => 'messages',
                    'ref_id'   => (int) $m['id'],
                    'user_id'  => (int) ($m['user_id'] ?? 0),
                    'username' => (string) ($m['username'] ?? '-'),
                    'pattern'  => $hit,
                    'snippet'  => mb_substr((string) $m['message_text'], 0, 120, 'UTF-8'),
                ];
            }
        }
    } catch (\Throwable $e) {
    }

    try {
        $tpls = Db::fetchAll('SELECT t.id, t.created_by AS user_id, u.username, t.name, t.body FROM message_templates t LEFT JOIN users u ON u.id = t.created_by LIMIT ' . $limit);
        foreach ($tpls as $t) {
            $txt = trim(((string) ($t['name'] ?? '')) . ' ' . ((string) ($t['body'] ?? '')));
            $hit = ContentGuard::checkJudol($txt);
            if ($hit !== null) {
                $findings[] = [
                    'source'   => 'templates',
                    'ref_id'   => (int) $t['id'],
                    'user_id'  => (int) ($t['user_id'] ?? 0),
                    'username' => (string) ($t['username'] ?? '-'),
                    'pattern'  => $hit,
                    'snippet'  => mb_substr($txt, 0, 120, 'UTF-8'),
                ];
            }
        }
    } catch (\Throwable $e) {
    }

    ApiResponse::ok([
        'scanned_limit' => $limit,
        'found'         => count($findings),
        'findings'      => array_slice($findings, 0, 100),
    ]);
});
