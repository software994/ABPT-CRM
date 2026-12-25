<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    $ctx = get_auth_context();
    $user = $ctx['user'];
    if (!$user) {
        json_err('Unauthorized', 401);
    }

    $oid = (int)$user['org_id'];
    $role = (string)$user['role_key'];
    $today = date('Y-m-d');

    $stageCounts = query_all('SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(expected_value), 0) AS total_val FROM leads WHERE org_id = ? GROUP BY stage', [$oid]);
    $qualityCounts = query_all('SELECT lead_quality, COUNT(*) AS cnt FROM leads WHERE org_id = ? GROUP BY lead_quality', [$oid]);

    $quoteStats = query_one(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total_val,
                SUM(CASE WHEN status IN ('Draft','Quote Review','Quote Revision') THEN 1 ELSE 0 END) AS pending_cnt,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved_cnt
         FROM quotes WHERE org_id = ?",
        [$oid]
    );

    $itemStats = query_one(
        "SELECT COUNT(*) AS total_items,
                SUM(CASE WHEN (stock_qty - allocated_qty) <= reorder_level THEN 1 ELSE 0 END) AS low_stock_count,
                COALESCE(SUM(stock_qty * selling_price), 0) AS inventory_value
         FROM items WHERE org_id = ?",
        [$oid]
    );

    $acctCount = (int)(query_one('SELECT COUNT(*) AS c FROM accounts WHERE org_id = ?', [$oid])['c'] ?? 0);
    $contactCount = (int)(query_one('SELECT COUNT(*) AS c FROM contacts WHERE org_id = ?', [$oid])['c'] ?? 0);
    $activeSessions = (int)(query_one('SELECT COUNT(*) AS c FROM staff_sessions WHERE org_id = ? AND is_active = 1', [$oid])['c'] ?? 0);
    $staffCount = (int)(query_one('SELECT COUNT(*) AS c FROM staff WHERE org_id = ? AND is_active = 1', [$oid])['c'] ?? 0);

    $totalLeads = 0;
    $pipelineValue = 0.0;
    $wonValue = 0.0;
    foreach ($stageCounts as $r) {
        $totalLeads += (int)$r['cnt'];
        if ($r['stage'] !== 'Lost') {
            $pipelineValue += (float)$r['total_val'];
        }
        if ($r['stage'] === 'Won') {
            $wonValue = (float)$r['total_val'];
        }
    }

    $myLeads = query_all(
        "SELECT l.*, a.acct_name, c.full_name AS contact_name
         FROM leads l
         LEFT JOIN accounts a ON a.id = l.account_id
         LEFT JOIN contacts c ON c.id = l.contact_id
         WHERE l.org_id = ? AND (l.assigned_sales_id = ? OR ? IN ('SuperAdmin','Admin','Director','SalesManager'))
         ORDER BY l.id DESC LIMIT 8",
        [$oid, $user['id'], $role]
    );

    $dueFollowups = query_all(
        "SELECT l.id, l.caseno, l.title, l.stage, l.next_followup_date, l.expected_value,
                a.acct_name, c.full_name AS contact_name, sp.full_name AS assigned_sales_name
         FROM leads l
         LEFT JOIN accounts a ON a.id = l.account_id
         LEFT JOIN contacts c ON c.id = l.contact_id
         LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
         WHERE l.org_id = ? AND l.next_followup_date != '' AND l.stage NOT IN ('Won','Lost')
           AND (? IN ('SuperAdmin','Admin','Director','SalesManager') OR l.assigned_sales_id = ?)
         ORDER BY l.next_followup_date ASC LIMIT 10",
        [$oid, $role, $user['id']]
    );

    $teamLeaderboard = query_all(
        "SELECT s.id, s.full_name, r.role_name,
                COUNT(l.id) AS leads_count,
                COALESCE(SUM(l.expected_value), 0) AS pipeline_val,
                SUM(CASE WHEN l.stage = 'Won' THEN 1 ELSE 0 END) AS won_count
         FROM staff s
         JOIN roles r ON r.id = s.role_id
         LEFT JOIN leads l ON l.assigned_sales_id = s.id AND l.org_id = s.org_id
         WHERE s.org_id = ? AND s.is_active = 1
         GROUP BY s.id, s.full_name, r.role_name
         ORDER BY pipeline_val DESC LIMIT 8",
        [$oid]
    );

    $rfqLeads = query_all(
        "SELECT l.id, l.caseno, l.title, l.stage, l.expected_value, a.acct_name, sp.full_name AS assigned_sales_name
         FROM leads l
         LEFT JOIN accounts a ON a.id = l.account_id
         LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
         WHERE l.org_id = ? AND l.stage IN ('RFQ','Budgetory','Quote Revision')
         ORDER BY l.id DESC LIMIT 10",
        [$oid]
    );

    $recentQuotes = query_all('SELECT * FROM quotes WHERE org_id = ? ORDER BY id DESC LIMIT 8', [$oid]);
    $lowStockItems = query_all('SELECT * FROM items WHERE org_id = ? AND (stock_qty - allocated_qty) <= reorder_level ORDER BY (stock_qty - allocated_qty) ASC LIMIT 8', [$oid]);
    $recentMovements = query_all('SELECT * FROM stock_movements WHERE org_id = ? ORDER BY id DESC LIMIT 8', [$oid]);
    $recentLogs = query_all('SELECT id, user_id, org_id, module, action, `desc` AS details, ip_address, created_at, created_by AS staff_name FROM all_logs WHERE org_id = ? ORDER BY id DESC LIMIT 8', [$oid]);

    json_ok([
        'role' => $role,
        'today' => $today,
        'kpis' => [
            'totalLeads' => $totalLeads,
            'pipelineValue' => $pipelineValue,
            'wonValue' => $wonValue,
            'acctCount' => $acctCount,
            'contactCount' => $contactCount,
            'quotesCount' => (int)($quoteStats['cnt'] ?? 0),
            'quotesValue' => (float)($quoteStats['total_val'] ?? 0),
            'pendingQuotes' => (int)($quoteStats['pending_cnt'] ?? 0),
            'approvedQuotes' => (int)($quoteStats['approved_cnt'] ?? 0),
            'totalItems' => (int)($itemStats['total_items'] ?? 0),
            'lowStockCount' => (int)($itemStats['low_stock_count'] ?? 0),
            'inventoryValue' => (float)($itemStats['inventory_value'] ?? 0),
            'activeSessions' => $activeSessions,
            'staffCount' => $staffCount,
        ],
        'stageCounts' => $stageCounts,
        'qualityCounts' => $qualityCounts,
        'myLeads' => $myLeads,
        'dueFollowups' => $dueFollowups,
        'teamLeaderboard' => $teamLeaderboard,
        'rfqLeads' => $rfqLeads,
        'recentQuotes' => $recentQuotes,
        'lowStockItems' => $lowStockItems,
        'recentMovements' => $recentMovements,
        'recentLogs' => $recentLogs,
    ]);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
