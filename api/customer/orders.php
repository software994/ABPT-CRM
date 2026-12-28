<?php
declare(strict_types=1);

require_once __DIR__ . '/common/helpers.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $c = require_customer_api();
    $invoices = invoices_list_for_customer($c['oid'], $c['name'], $c['user']);
    json_ok(['orders' => orders_list_ongoing($c['oid'], $c['name'], $c['user'], $invoices)]);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
