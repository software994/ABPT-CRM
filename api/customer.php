<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    $ctx = get_auth_context();
    $customer = $ctx['customer'];
    $org = $ctx['org'];
    if (!$customer) {
        json_err('Customer portal authentication required.', 401);
    }

    $oid = (int)$customer['org_id'];
    $acctId = (int)$customer['account_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $ongoingCases = query_all(
            'SELECT l.id, l.caseno, l.title, l.customer_po_no AS po_no, l.item_name, l.item_desc, l.order_qty, l.delivery_qty, l.expected_date,
                    l.stage, l.priority, l.expected_value, l.probability, l.next_followup_date, l.notes, l.updated_at,
                    sp.full_name AS assigned_sales_name, sp.email AS sales_email, sp.phone AS sales_phone
             FROM leads l
             LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
             WHERE l.org_id = ? AND l.account_id = ?
             ORDER BY l.id DESC',
            [$oid, $acctId]
        );

        $invoices = query_all('SELECT *, (grand_total - paid_amount) AS balance_amount FROM invoices WHERE org_id = ? AND account_id = ? ORDER BY id DESC', [$oid, $acctId]);
        $payments = query_all('SELECT p.*, i.invoice_no FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE p.org_id = ? AND p.account_id = ? ORDER BY p.id DESC', [$oid, $acctId]);
        $tickets = query_all('SELECT t.*, (SELECT COUNT(*) FROM ticket_replies tr WHERE tr.ticket_id = t.id) AS reply_count FROM support_tickets t WHERE t.org_id = ? AND t.account_id = ? ORDER BY t.id DESC', [$oid, $acctId]);

        $totalBilled = 0.0;
        $totalPaid = 0.0;
        $invStatusCounts = ['Paid' => 0, 'Partial' => 0, 'Unpaid' => 0];
        $invStatusAmounts = ['Paid' => 0.0, 'Partial' => 0.0, 'Unpaid' => 0.0];
        $monthlyMap = [];
        foreach ($invoices as $i) {
            $gt = (float)($i['grand_total'] ?? 0);
            $pd = (float)($i['paid_amount'] ?? 0);
            $totalBilled += $gt;
            $totalPaid += $pd;
            $st = (string)($i['status'] ?? 'Unpaid');
            if (!isset($invStatusCounts[$st])) {
                $invStatusCounts[$st] = 0;
                $invStatusAmounts[$st] = 0.0;
            }
            $invStatusCounts[$st]++;
            $invStatusAmounts[$st] += $gt;
            $ym = substr((string)($i['invoice_date'] ?? date('Y-m-d')), 0, 7);
            if (!isset($monthlyMap[$ym])) {
                $monthlyMap[$ym] = ['month' => $ym, 'billed' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
            }
            $monthlyMap[$ym]['billed'] += $gt;
            $monthlyMap[$ym]['paid'] += $pd;
            $monthlyMap[$ym]['balance'] += max(0.0, $gt - $pd);
        }
        ksort($monthlyMap);

        $totalOrderQty = 0.0;
        $totalDeliveredQty = 0.0;
        $stageMap = [];
        $itemOrderMap = [];
        $recipientOrderMap = [];

        foreach ($ongoingCases as $c) {
            $oq = (float)($c['order_qty'] ?? 0);
            $dq = (float)($c['delivery_qty'] ?? 0);
            $ev = (float)($c['expected_value'] ?? 0);
            $totalOrderQty += $oq;
            $totalDeliveredQty += $dq;

            $cs = (string)($c['stage'] ?? 'New');
            if (!isset($stageMap[$cs])) {
                $stageMap[$cs] = ['stage' => $cs, 'count' => 0, 'value' => 0.0];
            }
            $stageMap[$cs]['count']++;
            $stageMap[$cs]['value'] += $ev;

            $itemKey = trim((string)($c['item_name'] ?: $c['title'] ?: 'General Order'));
            if (!isset($itemOrderMap[$itemKey])) {
                $itemOrderMap[$itemKey] = ['label' => $itemKey, 'orders_count' => 0, 'order_qty' => 0.0, 'delivery_qty' => 0.0, 'order_value' => 0.0, 'pos' => []];
            }
            $itemOrderMap[$itemKey]['orders_count']++;
            $itemOrderMap[$itemKey]['order_qty'] += $oq;
            $itemOrderMap[$itemKey]['delivery_qty'] += $dq;
            $itemOrderMap[$itemKey]['order_value'] += $ev;
            if (!empty($c['po_no'])) {
                $itemOrderMap[$itemKey]['pos'][] = $c['po_no'];
            }

            $recKey = trim((string)($c['assigned_sales_name'] ?: 'ABPTOne Direct Desk'));
            if (!isset($recipientOrderMap[$recKey])) {
                $recipientOrderMap[$recKey] = ['label' => $recKey, 'orders_count' => 0, 'order_qty' => 0.0, 'delivery_qty' => 0.0, 'order_value' => 0.0, 'pos' => []];
            }
            $recipientOrderMap[$recKey]['orders_count']++;
            $recipientOrderMap[$recKey]['order_qty'] += $oq;
            $recipientOrderMap[$recKey]['delivery_qty'] += $dq;
            $recipientOrderMap[$recKey]['order_value'] += $ev;
            if (!empty($c['po_no'])) {
                $recipientOrderMap[$recKey]['pos'][] = $c['po_no'];
            }
        }

        // Also aggregate billed items / makes from invoice_details + items
        $billedBrands = query_all(
            "SELECT COALESCE(NULLIF(it.make, ''), 'ABPTOne Supply') AS label,
                    COUNT(DISTINCT inv.id) AS orders_count,
                    COALESCE(SUM(id.qty), 0) AS order_qty,
                    COALESCE(SUM(id.line_total), 0) AS order_value
             FROM invoice_details id
             JOIN invoices inv ON inv.id = id.invoice_id
             LEFT JOIN items it ON it.org_id = inv.org_id AND it.item_code = id.item_code
             WHERE inv.org_id = ? AND inv.account_id = ?
             GROUP BY label
             ORDER BY order_value DESC",
            [$oid, $acctId]
        );

        $itemOrderList = array_values($itemOrderMap);
        usort($itemOrderList, fn($a, $b) => $b['order_value'] <=> $a['order_value']);
        $recipientOrderList = array_values($recipientOrderMap);
        usort($recipientOrderList, fn($a, $b) => $b['order_value'] <=> $a['order_value']);

        $tktStats = ['Open' => 0, 'In Progress' => 0, 'Resolved' => 0];
        foreach ($tickets as $t) {
            $ts = (string)($t['status'] ?? 'Open');
            if ($ts === 'Open') {
                $tktStats['Open']++;
            } elseif ($ts === 'In Progress') {
                $tktStats['In Progress']++;
            } else {
                $tktStats['Resolved']++;
            }
        }

        $balanceDue = max(0.0, $totalBilled - $totalPaid);
        $collectionPct = $totalBilled > 0 ? (int)round(($totalPaid / $totalBilled) * 100) : 100;
        $fulfillmentPct = $totalOrderQty > 0 ? (int)round(($totalDeliveredQty / $totalOrderQty) * 100) : 0;
        $activeCasesCount = count(array_filter($ongoingCases, fn($c) => !in_array($c['stage'], ['Won', 'Lost'], true)));
        $completedCasesCount = count(array_filter($ongoingCases, fn($c) => $c['stage'] === 'Won'));
        $openTicketsCount = count(array_filter($tickets, fn($t) => !in_array($t['status'], ['Resolved', 'Closed'], true)));

        // Build Latest Updates timeline from real customer records
        $latestUpdates = [];
        foreach (array_slice($ongoingCases, 0, 4) as $c) {
            $latestUpdates[] = [
                'time' => substr((string)($c['updated_at'] ?: date('Y-m-d H:i')), 0, 16),
                'message' => 'Your Case ' . $c['caseno'] . ' (' . ($c['item_name'] ?: $c['title']) . ') is now at ' . $c['stage'] . ' stage.',
            ];
        }
        foreach (array_slice($invoices, 0, 3) as $inv) {
            $msg = $inv['status'] === 'Paid'
                ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
                : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['grand_total']) . ') is ' . $inv['status'] . ' (Due: ' . ($inv['due_date'] ?: '-') . ').';
            $latestUpdates[] = [
                'time' => substr((string)($inv['created_at'] ?: $inv['invoice_date']), 0, 16),
                'message' => $msg,
            ];
        }
        foreach (array_slice($payments, 0, 2) as $p) {
            $latestUpdates[] = [
                'time' => substr((string)($p['created_at'] ?: $p['payment_date']), 0, 16),
                'message' => 'Payment ' . $p['payment_no'] . ' (' . inr_fmt($p['amount']) . ') received via ' . $p['payment_mode'] . '.',
            ];
        }
        foreach (array_slice($tickets, 0, 3) as $t) {
            $latestUpdates[] = [
                'time' => substr((string)($t['updated_at'] ?: $t['created_at']), 0, 16),
                'message' => 'Support Ticket ' . $t['ticket_no'] . ' is ' . $t['status'] . '.',
            ];
        }
        usort($latestUpdates, fn($a, $b) => strcmp($b['time'], $a['time']));
        $latestUpdates = array_slice($latestUpdates, 0, 6);

        json_ok([
            'customer' => $customer,
            'org' => $org,
            'kpis' => [
                'totalBilled' => $totalBilled,
                'totalPaid' => $totalPaid,
                'balanceDue' => $balanceDue,
                'collectionPct' => $collectionPct,
                'totalOrderQty' => $totalOrderQty,
                'totalDeliveredQty' => $totalDeliveredQty,
                'fulfillmentPct' => $fulfillmentPct,
                'activeCasesCount' => $activeCasesCount,
                'completedCasesCount' => $completedCasesCount,
                'openTicketsCount' => $openTicketsCount,
                'totalCasesValue' => array_sum(array_map(fn($c) => (float)($c['expected_value'] ?? 0), $ongoingCases)),
            ],
            'analytics' => [
                'monthlyBilling' => array_values($monthlyMap),
                'stageBreakdown' => array_values($stageMap),
                'invoiceStatus' => $invStatusCounts,
                'invoiceStatusAmounts' => $invStatusAmounts,
                'ticketStatus' => $tktStats,
                'orderByItem' => $itemOrderList,
                'orderByRecipient' => $recipientOrderList,
                'orderByBrand' => $billedBrands,
            ],
            'latestUpdates' => $latestUpdates,
            'ongoingCases' => $ongoingCases,
            'invoices' => $invoices,
            'payments' => $payments,
            'tickets' => $tickets,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'invoice_detail') {
        $id = (int)($body['id'] ?? 0);
        $invoice = query_one('SELECT * FROM invoices WHERE id = ? AND org_id = ? AND account_id = ?', [$id, $oid, $acctId]);
        if (!$invoice) {
            json_err('Invoice not found.', 404);
        }
        $details = query_all('SELECT * FROM invoice_details WHERE invoice_id = ? ORDER BY id ASC', [$id]);
        $payments = query_all('SELECT * FROM payments WHERE invoice_id = ? ORDER BY id DESC', [$id]);
        json_ok(['invoice' => $invoice, 'details' => $details, 'payments' => $payments]);
    }

    if ($action === 'pay_balance') {
        $invoiceId = (int)($body['invoice_id'] ?? 0);
        $amount = (float)($body['amount'] ?? 0);
        $mode = trim((string)($body['payment_mode'] ?? 'UPI'));
        $ref = trim((string)($body['reference_no'] ?? ('REF-' . substr((string)time(), -6))));

        $inv = query_one('SELECT * FROM invoices WHERE id = ? AND org_id = ? AND account_id = ?', [$invoiceId, $oid, $acctId]);
        if (!$inv) {
            json_err('Invoice not found.');
        }

        $balance = max(0.0, round((float)$inv['grand_total'] - (float)$inv['paid_amount'], 2));
        if ($balance <= 0) {
            json_err('This invoice is already fully paid.');
        }
        if ($amount <= 0 || $amount > $balance) {
            json_err("Enter an amount between 1 and ₹$balance.");
        }

        $newPaid = round((float)$inv['paid_amount'] + $amount, 2);
        $newStatus = $newPaid >= (float)$inv['grand_total'] ? 'Paid' : 'Partial';
        $payNo = 'PAY-' . date('y') . '-' . random_int(1000, 8999);

        with_transaction(function (PDO $pdo) use ($oid, $acctId, $invoiceId, $payNo, $amount, $mode, $ref, $customer, $body, $newPaid, $newStatus) {
            tx_exec_run(
                $pdo,
                "INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completed', ?)",
                [$oid, $acctId, $invoiceId, $payNo, date('Y-m-d'), $amount, $mode, $ref, $customer['full_name'], (string)($body['notes'] ?? 'Customer portal balance payment')]
            );
            tx_exec_run($pdo, 'UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ?', [$newPaid, $newStatus, $invoiceId]);
        });

        log_audit($oid, null, $customer['full_name'], 'Invoices', "Customer Paid ₹$amount", 'Invoice', $inv['invoice_no'], "$payNo via $mode ($ref)");
        $amtStr = inr_fmt($amount);
        notify_org($oid, $customer['acct_name'], "Payment Received: $payNo", "{$customer['acct_name']} paid $amtStr towards {$inv['invoice_no']}.", 'Payments', '/invoices');
        json_ok(['payment_no' => $payNo, 'status' => $newStatus, 'paid_amount' => $newPaid]);
    }

    if ($action === 'ticket_create') {
        $subject = trim((string)($body['subject'] ?? ''));
        $desc = trim((string)($body['description'] ?? ''));
        if ($subject === '') {
            json_err('Ticket subject is required.');
        }
        $tktNo = 'TKT-' . date('y') . '-' . random_int(1000, 8999);
        $prio = (string)($body['priority'] ?? 'Medium');
        $sla = $prio === 'Urgent' ? '4 hrs' : ($prio === 'High' ? '24 hrs' : '48 hrs');

        $res = exec_run(
            "INSERT INTO support_tickets (org_id, account_id, customer_id, ticket_no, subject, category, caseno, invoice_no, customer_name, priority, status, sla_due, description)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?, ?)",
            [$oid, $acctId, $customer['id'], $tktNo, $subject, $body['category'] ?? 'Technical Support', (string)($body['caseno'] ?? ''), (string)($body['invoice_no'] ?? ''), $customer['acct_name'], $prio, $sla, $desc]
        );
        $tktId = $res['insertId'];
        if ($desc !== '') {
            exec_run('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)', [$oid, $tktId, 'customer', $customer['full_name'], $desc]);
        }
        log_audit($oid, null, $customer['full_name'], 'Support', 'Raised Ticket', 'Ticket', $tktNo, $subject);
        notify_org($oid, $customer['acct_name'], "New Ticket $tktNo", "{$customer['acct_name']}: $subject", 'Support', '/invoices?tab=tickets');
        json_ok(['id' => $tktId, 'ticket_no' => $tktNo]);
    }

    if ($action === 'ticket_detail') {
        $id = (int)($body['id'] ?? 0);
        $ticket = query_one('SELECT * FROM support_tickets WHERE id = ? AND org_id = ? AND account_id = ?', [$id, $oid, $acctId]);
        if (!$ticket) {
            json_err('Ticket not found.', 404);
        }
        $replies = query_all('SELECT * FROM ticket_replies WHERE ticket_id = ? ORDER BY id ASC', [$id]);
        json_ok(['ticket' => $ticket, 'replies' => $replies]);
    }

    if ($action === 'ticket_reply') {
        $ticketId = (int)($body['ticket_id'] ?? 0);
        $msg = trim((string)($body['message'] ?? ''));
        if (!$ticketId || $msg === '') {
            json_err('Message is required.');
        }
        $ticket = query_one('SELECT * FROM support_tickets WHERE id = ? AND org_id = ? AND account_id = ?', [$ticketId, $oid, $acctId]);
        if (!$ticket) {
            json_err('Ticket not found.');
        }
        exec_run('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)', [$oid, $ticketId, 'customer', $customer['full_name'], $msg]);
        exec_run('UPDATE support_tickets SET updated_at = NOW() WHERE id = ?', [$ticketId]);
        notify_org($oid, $customer['acct_name'], "Reply on {$ticket['ticket_no']}", $msg, 'Support', '/invoices?tab=tickets');
        json_ok();
    }

    json_err('Unknown customer action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
