<?php
/*
 * include/queries.php — Portal Data Helpers Built on Universal db_list() / db_insert()
 * Simple table reads/writes (users, sessions, logs) call db_list / db_one / db_insert / db_update directly.
 */

require_once dirname(__DIR__) . '/db.php';

/**
 * Inserts an audit log entry into all_logs with client IP and description.
 * Used in: chk_login.php, logout.php, index_user.php, invoices/all_invoices.php
 */
function logs_add($orgId, $userId, $actorName, $module, $action, $entityType = '', $entityId = '', $details = '')
{
    $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
    $desc = trim($entityType . ' ' . $entityId);
    if ($details !== '') {
        $desc = $desc !== '' ? ($desc . ' — ' . $details) : $details;
    }
    db_insert(tbl_logs, array(
        'user_id'    => $userId === null ? null : (int)$userId,
        'org_id'     => (int)$orgId,
        'module'     => $module,
        'action'     => $action,
        'desc'       => $desc,
        'ip_address' => $ip,
        'created_by' => $actorName,
    ));
}

/**
 * Helper to pick the first existing column expression from a list of candidate names.
 * Used in: include/queries.php (getListOfOngoingOrdersByDate, getListOfItemCountsByQty)
 */
function pick_existing_col(array $cols, $alias, array $names, $fallback = "''")
{
    foreach ($names as $n) {
        $ln = strtolower($n);
        if (isset($cols[$ln])) {
            return $alias . '.`' . $cols[$ln] . '`';
        }
    }
    return $fallback;
}

/**
 * Builds a parameterized SQL condition matching all_invoices.caseno to the customer's orders in all_orders.
 * Used in: include/queries.php (getListOfInvoicesByDate, getListOfItemCountsByQty)
 */
function orders_caseno_subquery($orgId, $custName)
{
    $cols = table_columns(tbl_orders);
    if (!isset($cols['caseno'])) {
        return array('sql' => '0=1', 'params' => array());
    }
    $parts = array();
    $params = array();
    if (isset($cols['customer_name'])) {
        $parts[] = 'LOWER(TRIM(`' . $cols['customer_name'] . '`)) = LOWER(TRIM(?))';
        $params[] = $custName;
    }
    if (isset($cols['org_id'])) {
        $parts[] = '`' . $cols['org_id'] . '` = ?';
        $params[] = (int)$orgId;
    }
    if (isset($cols['acct_id'])) {
        $parts[] = '`' . $cols['acct_id'] . '` = ?';
        $params[] = (int)$orgId;
    }
    if (!$parts) {
        return array('sql' => '0=1', 'params' => array());
    }
    $c = '`' . $cols['caseno'] . '`';
    return array(
        'sql' => "(ai.caseno != '' AND ai.caseno IN (SELECT $c FROM " . tbl_orders . ' WHERE (' . implode(' OR ', $parts) . ") AND $c != ''))",
        'params' => $params,
    );
}

/**
 * Normalizes raw invoice status into Paid, Partial, Overdue, or Unpaid using balance/total.
 * Used in: include/queries.php (getListOfInvoicesByDate)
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
 * ONE unified invoice query function used across Dashboard, Invoices, Orders, Analytics, and PDF Lookup.
 * Calls db_list() internally with optional $limit and $extraWhere filter.
 * Used in: dashboard/customer.php, invoices/all_invoices.php, orders/ongoing_orders.php, analytics/analytics.php
 */
function getListOfInvoicesByDate($orgId, $custName, $limit = '', $extraWhere = '', array $extraParams = array())
{
    $sub = orders_caseno_subquery($orgId, $custName);
    $cols = "ai.*,
             ai.invoice_no AS id,
             ai.customer_po_no AS po_no,
             ai.invoice_subtotal AS subtotal,
             ai.invoice_total AS grand_total,
             ai.invoice_balance AS balance_amount,
             GREATEST(0, ai.invoice_total - ai.invoice_balance) AS paid_amount,
             COALESCE(NULLIF(ai.due_date, ''), DATE_FORMAT(DATE_ADD(STR_TO_DATE(ai.invoice_date, '%Y-%m-%d'), INTERVAL 15 DAY), '%Y-%m-%d')) AS due_date";

    $where = "(LOWER(ai.customer_name) = LOWER(?) OR {$sub['sql']})";
    $params = array_merge(array($custName), $sub['params']);
    if (trim((string)$extraWhere) !== '') {
        $where .= ' AND (' . $extraWhere . ')';
        $params = array_merge($params, $extraParams);
    }

    $rows = db_list($cols, tbl_invoices . ' ai', $where, $limit, '', 'ai.invoice_date DESC, ai.created_at DESC', $params);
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
 * Aggregates FY-based YoY (5 FYs), Quarterly (8 FY quarters), and Monthly (12 FY months) billing totals (subtotal * exchange_rate) plus overall totals and YoY growth %.
 * Used in: dashboard/customer.php, analytics/analytics.php
 */
function invoices_compute_billing_summary(array $invoices)
{
    $now = new DateTime('first day of this month');
    $currFy = ((int)$now->format('n') >= 4) ? (int)$now->format('Y') : ((int)$now->format('Y') - 1);

    $yearly = array();
    for ($y = 4; $y >= 0; $y--) {
        $s = $currFy - $y;
        $k = $s . '-' . ($s + 1);
        $yearly[$k] = array('month' => $k, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0);
    }

    $quarterly = array();
    for ($y = 1; $y >= 0; $y--) {
        $s = $currFy - $y;
        $short = 'FY' . substr((string)$s, -2) . '-' . substr((string)($s + 1), -2);
        for ($q = 1; $q <= 4; $q++) {
            $k = $short . ' Q' . $q;
            $quarterly[$k] = array('month' => $k, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0);
        }
    }

    $monthly = array();
    $fyStart = new DateTime(sprintf('%04d-04-01', $currFy));
    for ($m = 0; $m < 12; $m++) {
        $dtObj = clone $fyStart;
        $dtObj->modify("+{$m} months");
        $k = $dtObj->format('Y-m');
        $monthly[$k] = array('month' => $k, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0);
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

    return array(
        'totalBilled' => $totalBilled,
        'totalPaid' => $totalPaid,
        'balanceDue' => max(0.0, $totalBilled - $totalPaid),
        'monthlyBilling' => array_values($monthly),
        'quarterlyBilling' => array_values($quarterly),
        'yearlyBilling' => $yearlyList,
        'yoyGrowthPct' => $yoyPct,
    );
}

/**
 * Fetches ongoing (open/incomplete) orders via db_list() ordered by order_date DESC with PO backfill.
 * Used in: dashboard/customer.php, orders/ongoing_orders.php, analytics/analytics.php
 */
function getListOfOngoingOrdersByDate($orgId, $custName, $custUser, array $invoices = array(), $limit = '')
{
    $cols = table_columns(tbl_orders);
    $where = array();
    $params = array();
    if (isset($cols['customer_name'])) {
        $where[] = 'LOWER(TRIM(ao.`' . $cols['customer_name'] . '`)) = LOWER(TRIM(?))';
        $params[] = $custName;
    }
    if (isset($cols['org_id'])) {
        $where[] = 'ao.`' . $cols['org_id'] . '` = ?';
        $params[] = (int)$orgId;
    }
    if (isset($cols['acct_id'])) {
        $where[] = 'ao.`' . $cols['acct_id'] . '` = ?';
        $params[] = (int)$orgId;
    }
    if (isset($cols['customer_code'])) {
        $where[] = 'LOWER(TRIM(ao.`' . $cols['customer_code'] . '`)) = LOWER(TRIM(?))';
        $params[] = $custUser;
    }
    if (!isset($cols['customer_name']) && isset($cols['caseno'])) {
        $where[] = 'ao.`' . $cols['caseno'] . '` IN (SELECT caseno FROM ' . tbl_invoices . " WHERE LOWER(TRIM(customer_name)) = LOWER(TRIM(?)) AND caseno != '')";
        $params[] = $custName;
    }
    $whereSql = $where ? ('(' . implode(' OR ', $where) . ')') : '';

    $poExprs = array();
    foreach (array('customer_po_no', 'po_no', 'cust_po_no', 'po_number', 'customer_po') as $c) {
        if (isset($cols[$c])) {
            $poExprs[] = 'NULLIF(TRIM(ao.`' . $cols[$c] . '`), \'\')';
        }
    }
    $poSql = $poExprs ? ('COALESCE(' . implode(', ', $poExprs) . ", '')") : "''";

    $dateExprs = array();
    foreach (array('expected_date', 'approx_delivery_date', 'ack_delivery_date', 'expected_delivery_date', 'delivery_date') as $c) {
        if (isset($cols[$c])) {
            $q = 'ao.`' . $cols[$c] . '`';
            $dateExprs[] = "NULLIF(NULLIF(NULLIF(TRIM($q), ''), '0000-00-00'), '-')";
        }
    }
    $dateSql = $dateExprs ? ('COALESCE(' . implode(', ', $dateExprs) . ", '')") : "''";

    $orderBy = array();
    if (isset($cols['order_date'])) {
        $orderBy[] = 'ao.`' . $cols['order_date'] . '` DESC';
    }
    if (isset($cols['order_id'])) {
        $orderBy[] = 'ao.`' . $cols['order_id'] . '` DESC';
    } elseif (isset($cols['id'])) {
        $orderBy[] = 'ao.`' . $cols['id'] . '` DESC';
    }

    $selectCols = pick_existing_col($cols, 'ao', array('order_no', 'so_no')) . ' AS order_no, '
        . pick_existing_col($cols, 'ao', array('order_date', 'so_date')) . ' AS order_date, '
        . pick_existing_col($cols, 'ao', array('caseno')) . " AS caseno, $poSql AS po_no, "
        . pick_existing_col($cols, 'ao', array('item_name', 'order_no', 'so_no')) . ' AS item_name, '
        . pick_existing_col($cols, 'ao', array('item_desc')) . ' AS item_desc, '
        . pick_existing_col($cols, 'ao', array('qty_ordered', 'order_qty'), '0') . ' AS order_qty, '
        . pick_existing_col($cols, 'ao', array('qty_invoiced', 'delivery_qty'), '0') . " AS delivery_qty, $dateSql AS expected_date, "
        . pick_existing_col($cols, 'ao', array('order_status', 'so_status'), "'Open'") . ' AS order_status, '
        . pick_existing_col($cols, 'ao', array('updated_at', 'order_date', 'so_date')) . ' AS updated_at';

    $rows = db_list($selectCols, tbl_orders . ' ao', $whereSql, $limit, '', implode(', ', $orderBy), $params);

    $invPoByCase = array();
    $invPoBySo = array();
    foreach ($invoices as $inv) {
        $po = trim(isset($inv['customer_po_no']) ? (string)$inv['customer_po_no'] : (isset($inv['po_no']) ? (string)$inv['po_no'] : ''));
        $cs = trim(isset($inv['caseno']) ? (string)$inv['caseno'] : '');
        $so = trim(isset($inv['so_no']) ? (string)$inv['so_no'] : '');
        if ($po !== '' && $cs !== '' && !isset($invPoByCase[$cs])) {
            $invPoByCase[$cs] = $po;
        }
        if ($po !== '' && $so !== '' && !isset($invPoBySo[$so])) {
            $invPoBySo[$so] = $po;
        }
    }

    $ongoing = array();
    foreach ($rows as $r) {
        $st = strtolower(str_replace('_', ' ', trim(isset($r['order_status']) ? (string)$r['order_status'] : 'Open')));
        if (in_array($st, array('void', 'cancelled', 'canceled', 'draft', 'delivered', 'closed', 'invoiced', 'fulfilled', 'completed'), true)) {
            continue;
        }
        $oq = isset($r['order_qty']) ? (float)$r['order_qty'] : 0.0;
        $dq = isset($r['delivery_qty']) ? (float)$r['delivery_qty'] : 0.0;
        if ($oq > 0 && $dq >= $oq) {
            continue;
        }
        if (trim(isset($r['po_no']) ? (string)$r['po_no'] : '') === '') {
            $rSo = trim(isset($r['order_no']) ? (string)$r['order_no'] : '');
            $rCs = trim(isset($r['caseno']) ? (string)$r['caseno'] : '');
            $r['po_no'] = ($rSo !== '' && isset($invPoBySo[$rSo])) ? $invPoBySo[$rSo] : (($rCs !== '' && isset($invPoByCase[$rCs])) ? $invPoByCase[$rCs] : '');
        }
        $r['stage'] = ucwords($st ? $st : 'open');
        $ongoing[] = $r;
    }
    return $ongoing;
}

/**
 * Counts distinct caseno values among ongoing orders (used for the Ongoing Orders KPI tile).
 * Used in: dashboard/customer.php
 */
function orders_distinct_case_count(array $ongoingOrders)
{
    $seen = array();
    foreach ($ongoingOrders as $idx => $o) {
        $key = trim(isset($o['caseno']) ? (string)$o['caseno'] : '');
        if ($key === '') {
            $ord = trim(isset($o['order_no']) ? (string)$o['order_no'] : '');
            $key = $ord !== '' ? $ord : ('row_' . $idx);
        }
        $seen[strtolower($key)] = true;
    }
    return count($seen);
}

/**
 * Comparator sorting item analytics rows by highest quantity, then order count.
 * Used in: include/queries.php (getListOfOrderItemsByQty)
 */
function sort_items_desc_qty($a, $b)
{
    if ($a['order_qty'] != $b['order_qty']) {
        return $a['order_qty'] < $b['order_qty'] ? 1 : -1;
    }
    if ($a['orders_count'] != $b['orders_count']) {
        return $a['orders_count'] < $b['orders_count'] ? 1 : -1;
    }
    return 0;
}

/**
 * Fallback item-wise list sorted by highest quantity when invoice_details is empty.
 * Used in: analytics/analytics.php
 */
function getListOfOrderItemsByQty(array $ongoingOrders)
{
    $map = array();
    foreach ($ongoingOrders as $o) {
        $k = trim(!empty($o['item_name']) ? $o['item_name'] : (!empty($o['order_no']) ? $o['order_no'] : 'General Order'));
        if (!isset($map[$k])) {
            $map[$k] = array('label' => $k, 'orders_count' => 0, 'order_qty' => 0.0);
        }
        $map[$k]['orders_count']++;
        $map[$k]['order_qty'] += isset($o['order_qty']) ? (float)$o['order_qty'] : 0.0;
    }
    $list = array_values($map);
    usort($list, 'sort_items_desc_qty');
    return $list;
}

/**
 * Returns item-wise invoice count and total qty via db_list() grouped by item and ordered by total qty DESC.
 * Used in: analytics/analytics.php
 */
function getListOfItemCountsByQty($orgId, $custName, $limit = '')
{
    $cols = table_columns(tbl_invoice_details);
    $nameCol = pick_existing_col($cols, 'id', array('item_name', 'item_desc'), '');
    $descCol = pick_existing_col($cols, 'id', array('item_desc'), '');
    $qtyCol  = pick_existing_col($cols, 'id', array('qty', 'item_qty'), '');
    $invCol  = pick_existing_col($cols, 'id', array('invoice_no'), '');
    if ($nameCol === '' || $invCol === '') {
        return array();
    }

    $parts = array_values(array_filter(array(
        "NULLIF(TRIM($nameCol), '')",
        ($descCol !== '' && $descCol !== $nameCol) ? "NULLIF(TRIM($descCol), '')" : '',
    )));
    $labelExpr = 'COALESCE(' . implode(', ', $parts) . ", 'ABPTOne Supply')";
    $qtyExpr = $qtyCol !== '' ? "COALESCE($qtyCol, 0)" : '1';
    $sub = orders_caseno_subquery($orgId, $custName);

    return db_list(
        "$labelExpr AS label, COUNT(DISTINCT ai.invoice_no) AS orders_count, SUM($qtyExpr) AS order_qty",
        tbl_invoice_details . ' id JOIN ' . tbl_invoices . " ai ON TRIM(ai.invoice_no) = TRIM($invCol)",
        "LOWER(TRIM(ai.customer_name)) = LOWER(TRIM(?)) OR {$sub['sql']}",
        $limit,
        'label',
        'order_qty DESC, orders_count DESC',
        array_merge(array($custName), $sub['params'])
    );
}
