<?php
/*
 * include/queries.php — ALL SQL Query Functions in ONE Flat File
 * Grouped cleanly by table (matches new3/include/queries_*.php style).
 * Every function uses PDO prepared statements and works on PHP 5.4+ and PHP 8.x.
 */

require_once dirname(__DIR__) . '/db.php';

/* ==========================================================================
 * 1. USERS (tbl_users = all_users)
 * ========================================================================== */

/**
 * Finds a single user row in all_users by case-insensitive username.
 * Used in: chk_login.php (login, forgot_password)
 */
function users_find_by_username($userName)
{
    return query_one(
        'SELECT * FROM ' . tbl_users . ' WHERE LOWER(user_name) = LOWER(?) LIMIT 1',
        array($userName)
    );
}

/* ==========================================================================
 * 2. SESSIONS (tbl_sessions = customer_sessions)
 * ========================================================================== */

/**
 * Finds the active customer user record linked to a valid session token.
 * Used in: include/session.php (get_auth_context)
 */
function sessions_find_active_user($token)
{
    return query_one(
        'SELECT u.* FROM ' . tbl_sessions . ' cs
         JOIN ' . tbl_users . " u ON u.user_id = cs.customer_id
         WHERE cs.session_token = ? AND cs.is_active = 1
           AND LOWER(u.user_status) IN ('active', '1', 'yes', 'enabled')
         LIMIT 1",
        array($token)
    );
}

/**
 * Creates a new active session token in customer_sessions and returns the token string.
 * Used in: chk_login.php (login)
 */
function sessions_create($orgId, $userId)
{
    $token = abpt_random_hex(24);
    $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
    $ua = substr((string)(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Browser'), 0, 200);
    exec_run(
        'INSERT INTO ' . tbl_sessions . ' (org_id, customer_id, session_token, ip_address, user_agent, is_active) VALUES (?, ?, ?, ?, ?, 1)',
        array((int)$orgId, (int)$userId, $token, $ip, $ua)
    );
    return $token;
}

/**
 * Updates last_seen_at to NOW() for an active session token.
 * Used in: include/session.php (get_auth_context)
 */
function sessions_touch($token)
{
    exec_run('UPDATE ' . tbl_sessions . ' SET last_seen_at = NOW() WHERE session_token = ?', array($token));
}

/**
 * Marks a session inactive by its token (logout).
 * Used in: logout.php
 */
function sessions_end_by_token($token)
{
    exec_run('UPDATE ' . tbl_sessions . ' SET is_active = 0 WHERE session_token = ?', array($token));
}

/**
 * Returns the most recent login sessions for a customer (default limit 30).
 * Used in: index_user.php (ajax=profile)
 */
function sessions_list_by_customer($userId, $limit = 30)
{
    return query_all(
        'SELECT id, org_id, customer_id, ip_address, user_agent, is_active, login_at, last_seen_at
         FROM ' . tbl_sessions . ' WHERE customer_id = ? ORDER BY id DESC LIMIT ?',
        array((int)$userId, max(1, (int)$limit))
    );
}

/* ==========================================================================
 * 3. AUDIT LOGS (tbl_logs = all_logs)
 * ========================================================================== */

/**
 * Inserts an audit log entry into all_logs with client IP and description.
 * Used in: chk_login.php, logout.php, index_user.php
 */
function logs_add($orgId, $userId, $actorName, $module, $action, $entityType = '', $entityId = '', $details = '')
{
    $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
    $desc = trim($entityType . ' ' . $entityId);
    if ($details !== '') {
        $desc = $desc !== '' ? ($desc . ' — ' . $details) : $details;
    }
    exec_run(
        'INSERT INTO ' . tbl_logs . ' (user_id, org_id, module, action, `desc`, ip_address, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        array($userId === null ? null : (int)$userId, (int)$orgId, $module, $action, $desc, $ip, $actorName)
    );
}

/**
 * Lists recent audit log events for a specific customer org/user (default limit 60).
 * Used in: index_user.php (ajax=profile)
 */
function logs_list_by_customer($orgId, $userId, $userName, $limit = 60)
{
    return query_all(
        'SELECT id, user_id, org_id, module, action, `desc`, ip_address, created_at, created_by
         FROM ' . tbl_logs . '
         WHERE org_id = ? AND (user_id = ? OR LOWER(created_by) = LOWER(?))
         ORDER BY id DESC LIMIT ?',
        array((int)$orgId, (int)$userId, $userName, max(1, (int)$limit))
    );
}

/* ==========================================================================
 * 4. ORDERS (tbl_orders = all_orders)
 * ========================================================================== */

/**
 * Builds a parameterized SQL condition matching all_invoices.caseno to the customer's orders in all_orders.
 * Used in: include/queries.php (invoices_list_for_customer, invoices_find_for_customer, invoice_details_item_counts)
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
 * Helper to pick the first existing column expression from a list of candidate names.
 * Used in: include/queries.php (orders_list_ongoing, invoice_details_item_counts)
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
 * Fetches ongoing (open/incomplete) orders from all_orders using dynamic column detection and fills missing PO numbers from invoices.
 * Used in: index_user.php (ajax=dashboard, orders, analytics)
 */
function orders_list_ongoing($orgId, $custName, $custUser, array $invoices = array())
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
    $whereSql = $where ? ('(' . implode(' OR ', $where) . ')') : '1=1';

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

    $rows = query_all(
        'SELECT ' . pick_existing_col($cols, 'ao', array('order_no', 'so_no')) . ' AS order_no,
                ' . pick_existing_col($cols, 'ao', array('order_date', 'so_date')) . ' AS order_date,
                ' . pick_existing_col($cols, 'ao', array('caseno')) . " AS caseno,
                $poSql AS po_no,
                " . pick_existing_col($cols, 'ao', array('item_name', 'order_no', 'so_no')) . ' AS item_name,
                ' . pick_existing_col($cols, 'ao', array('item_desc')) . ' AS item_desc,
                ' . pick_existing_col($cols, 'ao', array('qty_ordered', 'order_qty'), '0') . ' AS order_qty,
                ' . pick_existing_col($cols, 'ao', array('qty_invoiced', 'delivery_qty'), '0') . " AS delivery_qty,
                $dateSql AS expected_date,
                " . pick_existing_col($cols, 'ao', array('order_status', 'so_status'), "'Open'") . ' AS order_status,
                ' . pick_existing_col($cols, 'ao', array('updated_at', 'order_date', 'so_date')) . ' AS updated_at
         FROM ' . tbl_orders . " ao
         WHERE $whereSql " . ($orderBy ? ('ORDER BY ' . implode(', ', $orderBy)) : ''),
        $params
    );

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
 * Used in: index_user.php (ajax=dashboard)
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
 * Fallback item-wise count and total qty computed from ongoing orders when invoice_details is empty.
 * Used in: index_user.php (ajax=analytics)
 */
function orders_item_fallback_counts(array $ongoingOrders)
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
 * Comparator sorting item analytics rows by highest quantity, then order count.
 * Used in: include/queries.php (orders_item_fallback_counts)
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

/* ==========================================================================
 * 5. INVOICES (tbl_invoices = all_invoices)
 * ========================================================================== */

/**
 * Normalizes raw invoice status into Paid, Partial, Overdue, or Unpaid using balance/total.
 * Used in: include/queries.php (invoices_list_for_customer)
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
 * Used in: dashboard/customer.php, invoices/all_invoices.php, orders/ongoing_orders.php, analytics/analytics.php
 */
function invoices_list_for_customer($orgId, $custName)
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
         FROM " . tbl_invoices . " ai
         WHERE LOWER(ai.customer_name) = LOWER(?) OR {$sub['sql']}
         ORDER BY ai.invoice_date DESC, ai.created_at DESC",
        array_merge(array($custName), $sub['params'])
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
 * Used in: include/session.php (build_customer_profile)
 */
function invoices_latest_customer_name()
{
    $row = query_one('SELECT customer_name FROM ' . tbl_invoices . ' ORDER BY invoice_date DESC LIMIT 1');
    return isset($row['customer_name']) ? (string)$row['customer_name'] : '';
}

/**
 * Finds a single invoice by invoice_no scoped to the given customer.
 * Used in: index_user.php (ajax=invoice_detail, ajax=invoice_pdf)
 */
function invoices_find_for_customer($invoiceNo, $orgId, $custName)
{
    $sub = orders_caseno_subquery($orgId, $custName);
    return query_one(
        'SELECT ai.* FROM ' . tbl_invoices . " ai
         WHERE ai.invoice_no = ? AND (LOWER(ai.customer_name) = LOWER(?) OR {$sub['sql']})
         LIMIT 1",
        array_merge(array($invoiceNo, $custName), $sub['params'])
    );
}

/**
 * Aggregates FY-based YoY (5 FYs), Quarterly (8 FY quarters), and Monthly (12 FY months) billing totals (subtotal * exchange_rate) plus overall totals and YoY growth %.
 * Used in: index_user.php (ajax=dashboard, ajax=analytics)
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

/* ==========================================================================
 * 6. INVOICE DETAILS (tbl_invoice_details = invoice_details)
 * ========================================================================== */

/**
 * Aggregates item-wise invoice count and total qty from invoice_details joined with all_invoices for a customer, sorted by highest qty.
 * Used in: index_user.php (ajax=analytics)
 */
function invoice_details_item_counts($orgId, $custName)
{
    $cols = table_columns(tbl_invoice_details);
    $nameCol = pick_existing_col($cols, 'id', array('item_name', 'item_desc'), '');
    $descCol = pick_existing_col($cols, 'id', array('item_desc'), '');
    $qtyCol = pick_existing_col($cols, 'id', array('qty', 'item_qty'), '');
    $invCol = pick_existing_col($cols, 'id', array('invoice_no'), '');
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

    return query_all(
        "SELECT $labelExpr AS label,
                COUNT(DISTINCT ai.invoice_no) AS orders_count,
                SUM($qtyExpr) AS order_qty
         FROM " . tbl_invoice_details . ' id
         JOIN ' . tbl_invoices . " ai ON TRIM(ai.invoice_no) = TRIM($invCol)
         WHERE LOWER(TRIM(ai.customer_name)) = LOWER(TRIM(?)) OR {$sub['sql']}
         GROUP BY label
         ORDER BY order_qty DESC, orders_count DESC",
        array_merge(array($custName), $sub['params'])
    );
}
