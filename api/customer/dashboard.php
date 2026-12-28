<?php
declare(strict_types=1);

require_once __DIR__ . '/common/helpers.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $c = require_customer_api();
    $invoices = invoices_list_for_customer($c['oid'], $c['name'], $c['user']);
    $ongoing = orders_list_ongoing($c['oid'], $c['name'], $c['user'], $invoices);
    $billing = invoices_compute_billing_summary($invoices);

    $validTime = static function (?string $ts, ?string $fallback): string {
        $t = trim((string)$ts);
        if ($t === '' || str_starts_with($t, '0000-00-00')) {
            $fb = trim((string)$fallback);
            return ($fb !== '' && !str_starts_with($fb, '0000-00-00')) ? substr($fb, 0, 16) : date('Y-m-d H:i');
        }
        return substr($t, 0, 16);
    };

    $updates = [];
    foreach (array_slice($ongoing, 0, 6) as $o) {
        $updates[] = [
            'time' => $validTime($o['updated_at'] ?? '', $o['order_date'] ?? ''),
            'message' => 'Your Case ' . $o['caseno'] . ' (' . $o['item_name'] . ') is now at ' . $o['stage'] . ' stage.',
        ];
    }
    foreach (array_slice($invoices, 0, 6) as $inv) {
        $msg = $inv['status'] === 'Paid'
            ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
            : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['invoice_total']) . ') is ' . $inv['status'] . ' (Due: ' . fmt_date_abpt((string)($inv['due_date'] ?? '')) . ').';
        $updates[] = [
            'time' => $validTime($inv['created_at'] ?? '', $inv['invoice_date'] ?? ''),
            'message' => $msg,
        ];
    }
    usort($updates, static fn($a, $b) => strcmp($b['time'], $a['time']));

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
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
