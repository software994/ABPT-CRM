<?php
declare(strict_types=1);

require_once __DIR__ . '/common/helpers.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $c = require_customer_api();
    json_ok([
        'customer' => $c['customer'],
        'sessions' => sessions_list_by_customer($c['uid']),
        'auditLogs' => logs_list_by_customer($c['oid'], $c['uid'], $c['user']),
    ]);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
