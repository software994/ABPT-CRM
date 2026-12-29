<?php
require_once __DIR__ . '/common/helpers.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $c = require_customer_api();
    $invoices = invoices_list_for_customer($c['oid'], $c['name'], $c['user']);
    $ongoing = orders_list_ongoing($c['oid'], $c['name'], $c['user'], $invoices);
    $billing = invoices_compute_billing_summary($invoices);

    $validTime = function ($ts, $fallback) {
        $t = trim((string)$ts);
        if ($t === '' || strpos($t, '0000-00-00') === 0) {
            $fb = trim((string)$fallback);
            return ($fb !== '' && strpos($fb, '0000-00-00') !== 0) ? substr($fb, 0, 16) : date('Y-m-d H:i');
        }
        return substr($t, 0, 16);
    };

    $updates = [];
    foreach (array_slice($ongoing, 0, 6) as $o) {
        $updates[] = [
            'time' => $validTime(isset($o['updated_at']) ? $o['updated_at'] : '', isset($o['order_date']) ? $o['order_date'] : ''),
            'message' => 'Your Case ' . $o['caseno'] . ' (' . $o['item_name'] . ') is now at ' . $o['stage'] . ' stage.',
        ];
    }
    foreach (array_slice($invoices, 0, 6) as $inv) {
        $msg = $inv['status'] === 'Paid'
            ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
            : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['invoice_total']) . ') is ' . $inv['status'] . ' (Due: ' . fmt_date_abpt(isset($inv['due_date']) ? (string)$inv['due_date'] : '') . ').';
        $updates[] = [
            'time' => $validTime(isset($inv['created_at']) ? $inv['created_at'] : '', isset($inv['invoice_date']) ? $inv['invoice_date'] : ''),
            'message' => $msg,
        ];
    }
    usort($updates, function ($a, $b) {
        return strcmp($b['time'], $a['time']);
    });

    json_ok([
        'kpis' => [
            'invoiceCount' => count($invoices),
            'totalBilled' => $billing['totalBilled'],
            'balanceDue' => $billing['balanceDue'],
            'activeCasesCount' => orders_distinct_case_count($ongoing),
        ],
        'billing' => $billing,
        'recentInvoices' => array_slice($invoices, 0, 5),
        'ongoingOrders' => $ongoing,
        'latestUpdates' => array_slice($updates, 0, 6),
    ]);
} catch (Exception $e) {
    json_err($e->getMessage(), 500);
}
