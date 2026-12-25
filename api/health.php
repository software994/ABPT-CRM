<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';

$started = microtime(true);
$cfg = get_db_config_summary();

try {
    $pdo = ensure_db();
    $ver = $pdo->query('SELECT VERSION() AS mysql_version, DATABASE() AS active_db')->fetch();
    $tbl = $pdo->query('SELECT COUNT(*) AS tables_count FROM information_schema.tables WHERE table_schema = DATABASE()')->fetch();
    $st = $pdo->query('SELECT COUNT(*) AS staff_count FROM staff')->fetch();
    $cu = $pdo->query("SELECT COUNT(*) AS customer_count FROM all_users WHERE LOWER(role) = 'customer'")->fetch();
    $inv = $pdo->query('SELECT COUNT(*) AS invoices_count FROM all_invoices')->fetch();
    $ord = $pdo->query('SELECT COUNT(*) AS orders_count FROM all_orders')->fetch();
    $tkt = $pdo->query('SELECT COUNT(*) AS tickets_count FROM support_tickets')->fetch();
    $log = $pdo->query('SELECT COUNT(*) AS logs_count FROM all_logs')->fetch();

    json_out([
        'ok' => true,
        'connected' => true,
        'runtime' => 'php',
        'php_version' => PHP_VERSION,
        'app_base' => APP_BASE,
        'latency_ms' => (int)round((microtime(true) - $started) * 1000),
        'config' => [
            'host' => $cfg['host'],
            'port' => $cfg['port'],
            'database' => $ver['active_db'] ?? $cfg['database'],
            'source' => $cfg['source'],
        ],
        'mysql_version' => $ver['mysql_version'] ?? '',
        'tables_count' => (int)($tbl['tables_count'] ?? 0),
        'staff_count' => (int)($st['staff_count'] ?? 0),
        'customer_count' => (int)($cu['customer_count'] ?? 0),
        'invoices_count' => (int)($inv['invoices_count'] ?? 0),
        'orders_count' => (int)($ord['orders_count'] ?? 0),
        'tickets_count' => (int)($tkt['tickets_count'] ?? 0),
        'logs_count' => (int)($log['logs_count'] ?? 0),
    ]);
} catch (Throwable $e) {
    $info = format_db_error($e);
    json_out([
        'ok' => false,
        'connected' => false,
        'runtime' => 'php',
        'php_version' => PHP_VERSION,
        'app_base' => APP_BASE,
        'latency_ms' => (int)round((microtime(true) - $started) * 1000),
        'config' => $cfg,
        'error_code' => $info['code'],
        'error' => $info['message'],
        'hint' => $info['hint'],
    ], 500);
}
