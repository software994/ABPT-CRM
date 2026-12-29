<?php
require_once __DIR__ . '/tables.php';
require_once __DIR__ . '/orders.php';

/**
 * Normalizes raw invoice status into Paid, Partial, Overdue, or Unpaid using balance/total.
 * Used in: db/invoices.php (invoices_list_for_customer)
 */
function invoices_normalize_status($rawStatus, $total, $balance)
{
    $s = strtolower(trim((string)$rawStatus));
    if ($balance <= 0.01 || $s === 'paid' || $s === 'closed') {
        return 'Paid';
    }
    if ($s === 'partially_paid' || $s === 'partial' || ($total > 0 && $balance > 0.01 && $balance < ($total - 0.01))) {
        return 'Partial';
    }
    if ($s === 'overdue') {
        return 'Overdue';
    }
    return 'Unpaid';
}

/**
 * Fetches all invoices for a customer (matched by customer_name or linked caseno) with normalized status and due_date.
 * Used in: api/customer/dashboard.php, api/customer/invoices.php, api/customer/orders.php, api/customer/analytics.php
 */
function invoices_list_for_customer($orgId, $custName, $custUser)
{
    $sub = orders_caseno_subquery($orgId, $custName);
    $rows = query_all(
        "SELECT ai.*,
                ai.invoice_no AS id,
                ai.customer_po_no AS po_no,
                ai.invoice_subtotal AS subtotal,
                ai.invoice_total AS grand_total,
                ai.invoice_balance AS balance_amount,
                GREATEST(0, ai.invoice_total - ai.invoice_balance) AS paid_amount,
                COALESCE(NULLIF(ai.due_date, ''), DATE_FORMAT(DATE_ADD(STR_TO_DATE(ai.invoice_date, '%Y-%m-%d'), INTERVAL 15 DAY), '%Y-%m-%d')) AS due_date
         FROM " . TBL_INVOICES . " ai
         WHERE LOWER(ai.customer_name) = LOWER(?) OR {$sub['sql']}
         ORDER BY ai.invoice_date DESC, ai.created_at DESC",
        array_merge([$custName], $sub['params'])
    );

    foreach ($rows as &$r) {
        $st = invoices_normalize_status(
            isset($r['invoice_status']) ? $r['invoice_status'] : 'Unpaid',
            isset($r['invoice_total']) ? (float)$r['invoice_total'] : 0.0,
            isset($r['invoice_balance']) ? (float)$r['invoice_balance'] : 0.0
        );
        $r['invoice_status'] = $st;
        $r['status'] = $st;
    }
    unset($r);
    return $rows;
}

/**
 * Returns the customer_name from the latest invoice (fallback when account_name is blank).
 * Used in: includes/auth.php (build_customer_profile)
 */
function invoices_latest_customer_name()
{
    $row = query_one('SELECT customer_name FROM ' . TBL_INVOICES . ' ORDER BY invoice_date DESC LIMIT 1');
    return isset($row['customer_name']) ? (string)$row['customer_name'] : '';
}

/**
 * Finds a single invoice by invoice_no scoped to the given customer.
 * Used in: api/customer/invoices.php
 */
function invoices_find_for_customer($invoiceNo, $orgId, $custName)
{
    $sub = orders_caseno_subquery($orgId, $custName);
    return query_one(
        'SELECT ai.* FROM ' . TBL_INVOICES . " ai
         WHERE ai.invoice_no = ? AND (LOWER(ai.customer_name) = LOWER(?) OR {$sub['sql']})
         LIMIT 1",
        array_merge([$invoiceNo, $custName], $sub['params'])
    );
}

/**
 * Aggregates FY-based YoY (5 FYs), Quarterly (8 FY quarters), and Monthly (12 FY months) billing totals (subtotal * exchange_rate) plus overall totals and YoY growth %.
 * Used in: api/customer/dashboard.php, api/customer/analytics.php
 */
function invoices_compute_billing_summary(array $invoices)
{
    $now = new DateTime('first day of this month');
    $currFy = ((int)$now->format('n') >= 4) ? (int)$now->format('Y') : ((int)$now->format('Y') - 1);

    $yearly = [];
    for ($y = 4; $y >= 0; $y--) {
        $s = $currFy - $y;
        $k = $s . '-' . ($s + 1);
        $yearly[$k] = ['month' => $k, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0];
    }

    $quarterly = [];
    for ($y = 1; $y >= 0; $y--) {
        $s = $currFy - $y;
        $short = 'FY' . substr((string)$s, -2) . '-' . substr((string)($s + 1), -2);
        for ($q = 1; $q <= 4; $q++) {
            $k = $short . ' Q' . $q;
            $quarterly[$k] = ['month' => $k, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0];
        }
    }

    $monthly = [];
    $fyStart = new DateTime(sprintf('%04d-04-01', $currFy));
    for ($m = 0; $m < 12; $m++) {
        $dtObj = clone $fyStart;
        $dtObj->modify("+{$m} months");
        $k = $dtObj->format('Y-m');
        $monthly[$k] = ['month' => $k, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0];
    }

    $totalBilled = 0.0;
    $totalPaid = 0.0;

    foreach ($invoices as $inv) {
        $ex = isset($inv['exchange_rate']) ? (float)$inv['exchange_rate'] : 1.0;
        if ($ex <= 0) {
            $ex = 1.0;
        }
        $subInr = round((isset($inv['invoice_subtotal']) ? (float)$inv['invoice_subtotal'] : 0.0) * $ex, 2);
        $gt = isset($inv['invoice_total']) ? (float)$inv['invoice_total'] : 0.0;
        $bal = max(0.0, isset($inv['invoice_balance']) ? (float)$inv['invoice_balance'] : 0.0);
        $pd = max(0.0, $gt - $bal);
        $totalBilled += $gt;
        $totalPaid += $pd;

        $dt = isset($inv['invoice_date']) ? (string)$inv['invoice_date'] : date('Y-m-d');
        $ym = substr($dt, 0, 7);
        $yr = (int)substr($dt, 0, 4);
        $mn = max(1, min(12, (int)substr($dt, 5, 2)));
        $fy = $mn >= 4 ? $yr : ($yr - 1);
        $fyKey = $fy . '-' . ($fy + 1);
        $qNum = $mn >= 4 ? (int)ceil(($mn - 3) / 3) : 4;
        $qKey = 'FY' . substr((string)$fy, -2) . '-' . substr((string)($fy + 1), -2) . ' Q' . $qNum;

        if (isset($monthly[$ym])) {
            $monthly[$ym]['billed'] += $subInr;
            $monthly[$ym]['grand'] += $gt;
            $monthly[$ym]['paid'] += $pd;
            $monthly[$ym]['balance'] += $bal;
            $monthly[$ym]['count']++;
        }
        if (isset($quarterly[$qKey])) {
            $quarterly[$qKey]['billed'] += $subInr;
            $quarterly[$qKey]['grand'] += $gt;
            $quarterly[$qKey]['paid'] += $pd;
            $quarterly[$qKey]['balance'] += $bal;
            $quarterly[$qKey]['count']++;
        }
        if (isset($yearly[$fyKey])) {
            $yearly[$fyKey]['billed'] += $subInr;
            $yearly[$fyKey]['grand'] += $gt;
            $yearly[$fyKey]['paid'] += $pd;
            $yearly[$fyKey]['balance'] += $bal;
            $yearly[$fyKey]['count']++;
        }
    }

    $yearlyList = array_values($yearly);
    $prevY = count($yearlyList) >= 2 ? (float)$yearlyList[count($yearlyList) - 2]['billed'] : 0.0;
    $currY = count($yearlyList) >= 2 ? (float)$yearlyList[count($yearlyList) - 1]['billed'] : 0.0;
    $yoyPct = $prevY > 0 ? round((($currY - $prevY) / $prevY) * 100, 1) : ($currY > 0 ? 100.0 : 0.0);

    return [
        'totalBilled' => $totalBilled,
        'totalPaid' => $totalPaid,
        'balanceDue' => max(0.0, $totalBilled - $totalPaid),
        'monthlyBilling' => array_values($monthly),
        'quarterlyBilling' => array_values($quarterly),
        'yearlyBilling' => $yearlyList,
        'yoyGrowthPct' => $yoyPct,
    ];
}
