<?php
declare(strict_types=1);

require_once __DIR__ . '/common/helpers.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $c = require_customer_api();
    $invoices = invoices_list_for_customer($c['oid'], $c['name'], $c['user']);
    $billing = invoices_compute_billing_summary($invoices);

    $items = [];
    $fromInvoices = false;
    try {
        $items = invoice_details_item_counts($c['oid'], $c['name']);
        $fromInvoices = count($items) > 0;
    } catch (Throwable $ignored) {
    }
    if (!$fromInvoices) {
        $ongoing = orders_list_ongoing($c['oid'], $c['name'], $c['user'], $invoices);
        $items = orders_item_fallback_counts($ongoing);
    }

    json_ok([
        'billing' => $billing,
        'items' => $items,
        'fromInvoices' => $fromInvoices,
    ]);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
