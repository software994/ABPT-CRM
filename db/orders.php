<?php
require_once __DIR__ . '/tables.php';

/**
 * Builds a parameterized SQL condition matching all_invoices.caseno to the customer's orders in all_orders.
 * Used in: db/invoices.php, db/invoice_details.php
 */
function orders_caseno_subquery($orgId, $custName)
{
    $cols = table_columns(TBL_ORDERS);
    if (!isset($cols['caseno'])) {
        return ['sql' => '0=1', 'params' => []];
    }
    $parts = [];
    $params = [];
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
        return ['sql' => '0=1', 'params' => []];
    }
    $c = '`' . $cols['caseno'] . '`';
    return [
        'sql' => "(ai.caseno != '' AND ai.caseno IN (SELECT $c FROM " . TBL_ORDERS . ' WHERE (' . implode(' OR ', $parts) . ") AND $c != ''))",
        'params' => $params,
    ];
}

/**
 * Fetches ongoing (open/incomplete) orders from all_orders using dynamic column detection and fills missing PO numbers from invoices.
 * Used in: api/customer/dashboard.php, api/customer/orders.php, api/customer/analytics.php
 */
function orders_list_ongoing($orgId, $custName, $custUser, array $invoices = [])
{
    $cols = table_columns(TBL_ORDERS);
    $has = function ($c) use ($cols) {
        return isset($cols[strtolower($c)]);
    };
    $pick = function (array $names, $fallback = "''") use ($cols) {
        foreach ($names as $n) {
            $ln = strtolower($n);
            if (isset($cols[$ln])) {
                return 'ao.`' . $cols[$ln] . '`';
            }
        }
        return $fallback;
    };

    $where = [];
    $params = [];
    if ($has('customer_name')) {
        $where[] = 'LOWER(TRIM(ao.`' . $cols['customer_name'] . '`)) = LOWER(TRIM(?))';
        $params[] = $custName;
    }
    if ($has('org_id')) {
        $where[] = 'ao.`' . $cols['org_id'] . '` = ?';
        $params[] = (int)$orgId;
    }
    if ($has('acct_id')) {
        $where[] = 'ao.`' . $cols['acct_id'] . '` = ?';
        $params[] = (int)$orgId;
    }
    if ($has('customer_code')) {
        $where[] = 'LOWER(TRIM(ao.`' . $cols['customer_code'] . '`)) = LOWER(TRIM(?))';
        $params[] = $custUser;
    }
    if (!$has('customer_name') && $has('caseno')) {
        $where[] = 'ao.`' . $cols['caseno'] . '` IN (SELECT caseno FROM ' . TBL_INVOICES . " WHERE LOWER(TRIM(customer_name)) = LOWER(TRIM(?)) AND caseno != '')";
        $params[] = $custName;
    }
    $whereSql = $where ? ('(' . implode(' OR ', $where) . ')') : '1=1';

    $poExprs = [];
    foreach (['customer_po_no', 'po_no', 'cust_po_no', 'po_number', 'customer_po'] as $c) {
        if ($has($c)) {
            $poExprs[] = 'NULLIF(TRIM(ao.`' . $cols[$c] . '`), \'\')';
        }
    }
    $poSql = $poExprs ? ('COALESCE(' . implode(', ', $poExprs) . ", '')") : "''";

    $dateExprs = [];
    foreach (['expected_date', 'approx_delivery_date', 'ack_delivery_date', 'expected_delivery_date', 'delivery_date'] as $c) {
        if ($has($c)) {
            $q = 'ao.`' . $cols[$c] . '`';
            $dateExprs[] = "NULLIF(NULLIF(NULLIF(TRIM($q), ''), '0000-00-00'), '-')";
        }
    }
    $dateSql = $dateExprs ? ('COALESCE(' . implode(', ', $dateExprs) . ", '')") : "''";

    $orderBy = [];
    if ($has('order_date')) {
        $orderBy[] = 'ao.`' . $cols['order_date'] . '` DESC';
    }
    if ($has('order_id')) {
        $orderBy[] = 'ao.`' . $cols['order_id'] . '` DESC';
    } elseif ($has('id')) {
        $orderBy[] = 'ao.`' . $cols['id'] . '` DESC';
    }

    $rows = query_all(
        'SELECT ' . $pick(['order_no', 'so_no']) . ' AS order_no,
                ' . $pick(['order_date', 'so_date']) . ' AS order_date,
                ' . $pick(['caseno']) . " AS caseno,
                $poSql AS po_no,
                " . $pick(['item_name', 'order_no', 'so_no']) . ' AS item_name,
                ' . $pick(['item_desc']) . ' AS item_desc,
                ' . $pick(['qty_ordered', 'order_qty'], '0') . ' AS order_qty,
                ' . $pick(['qty_invoiced', 'delivery_qty'], '0') . " AS delivery_qty,
                $dateSql AS expected_date,
                " . $pick(['order_status', 'so_status'], "'Open'") . ' AS order_status,
                ' . $pick(['updated_at', 'order_date', 'so_date']) . ' AS updated_at
         FROM ' . TBL_ORDERS . " ao
         WHERE $whereSql " . ($orderBy ? ('ORDER BY ' . implode(', ', $orderBy)) : ''),
        $params
    );

    $invPoByCase = [];
    $invPoBySo = [];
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

    $ongoing = [];
    foreach ($rows as $r) {
        $st = strtolower(str_replace('_', ' ', trim(isset($r['order_status']) ? (string)$r['order_status'] : 'Open')));
        if (in_array($st, ['void', 'cancelled', 'canceled', 'draft', 'delivered', 'closed', 'invoiced', 'fulfilled', 'completed'], true)) {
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
 * Used in: api/customer/dashboard.php
 */
function orders_distinct_case_count(array $ongoingOrders)
{
    $seen = [];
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
 * Fallback item-wise count and total qty computed from ongoing orders when invoice_details is empty.
 * Used in: api/customer/analytics.php
 */
function orders_item_fallback_counts(array $ongoingOrders)
{
    $map = [];
    foreach ($ongoingOrders as $o) {
        $k = trim(!empty($o['item_name']) ? $o['item_name'] : (!empty($o['order_no']) ? $o['order_no'] : 'General Order'));
        if (!isset($map[$k])) {
            $map[$k] = ['label' => $k, 'orders_count' => 0, 'order_qty' => 0.0];
        }
        $map[$k]['orders_count']++;
        $map[$k]['order_qty'] += isset($o['order_qty']) ? (float)$o['order_qty'] : 0.0;
    }
    $list = array_values($map);
    usort($list, function ($a, $b) {
        if ($a['order_qty'] != $b['order_qty']) {
            return $a['order_qty'] < $b['order_qty'] ? 1 : -1;
        }
        if ($a['orders_count'] != $b['orders_count']) {
            return $a['orders_count'] < $b['orders_count'] ? 1 : -1;
        }
        return 0;
    });
    return $list;
}
