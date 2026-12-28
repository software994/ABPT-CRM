<?php
declare(strict_types=1);

require_once __DIR__ . '/common/helpers.php';

try {
    $c = require_customer_api();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        json_ok([
            'customer' => $c['customer'],
            'sessions' => sessions_list_by_customer($c['uid']),
            'auditLogs' => logs_list_by_customer($c['oid'], $c['uid'], $c['user']),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = read_json_body();
        if (($body['action'] ?? '') === 'end_session') {
            $sid = (int)($body['session_id'] ?? 0);
            if ($sid > 0) {
                sessions_end_by_id($sid, $c['uid']);
                logs_add($c['oid'], $c['uid'], $c['user'], 'Security', 'Ended Session', 'Session', (string)$sid, 'Revoked session from My Profile');
            }
            json_ok();
        }
        json_err('Unknown profile action');
    }

    json_err('Method not allowed', 405);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
