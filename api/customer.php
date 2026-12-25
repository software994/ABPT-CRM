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
    $custName = (string)($customer['acct_name'] ?: $customer['user_name']);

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

        $invoices = query_all(
            "SELECT ai.*,
                    ai.invoice_no AS id,
                    ai.customer_po_no AS po_no,
                    ai.invoice_status AS status,
                    ai.invoice_subtotal AS subtotal,
                    ai.invoice_total AS grand_total,
                    ai.invoice_balance AS balance_amount,
                    GREATEST(0, ai.invoice_total - ai.invoice_balance) AS paid_amount,
                    DATE_FORMAT(DATE_ADD(STR_TO_DATE(ai.invoice_date, '%Y-%m-%d'), INTERVAL 15 DAY), '%Y-%m-%d') AS due_date
             FROM all_invoices ai
             WHERE LOWER(ai.customer_name) = LOWER(?)
                OR (ai.caseno != '' AND ai.caseno IN (SELECT caseno FROM leads WHERE org_id = ? AND account_id = ?))
             ORDER BY ai.invoice_date DESC, ai.created_at DESC",
            [$custName, $oid, $acctId]
        );

        $payments = query_all(
            'SELECT p.* FROM payments p WHERE p.org_id = ? AND p.account_id = ? ORDER BY p.id DESC',
            [$oid, $acctId]
        );
        $tickets = query_all(
            'SELECT t.*, (SELECT COUNT(*) FROM ticket_replies tr WHERE tr.ticket_id = t.id) AS reply_count
             FROM support_tickets t
             WHERE t.org_id = ? AND t.account_id = ?
             ORDER BY t.id DESC',
            [$oid, $acctId]
        );

        $totalBilled = 0.0;
        $totalPaid = 0.0;
        $invStatusCounts = ['Paid' => 0, 'Partial' => 0, 'Unpaid' => 0];
        $invStatusAmounts = ['Paid' => 0.0, 'Partial' => 0.0, 'Unpaid' => 0.0];
        $monthlyMap = [];
        $quarterlyMap = [];
        $yearlyMap = [];
        foreach ($invoices as $i) {
            $gt = (float)($i['invoice_total'] ?? 0);
            $bal = (float)($i['invoice_balance'] ?? 0);
            $pd = max(0.0, $gt - $bal);
            $totalBilled += $gt;
            $totalPaid += $pd;
            $st = (string)($i['invoice_status'] ?? 'Unpaid');
            if (!isset($invStatusCounts[$st])) {
                $invStatusCounts[$st] = 0;
                $invStatusAmounts[$st] = 0.0;
            }
            $invStatusCounts[$st]++;
            $invStatusAmounts[$st] += $gt;
            $invDate = (string)($i['invoice_date'] ?? date('Y-m-d'));
            $ym = substr($invDate, 0, 7);
            $yr = substr($invDate, 0, 4);
            $monNum = max(1, min(12, (int)substr($invDate, 5, 2)));
            $qKey = $yr . ' Q' . (int)ceil($monNum / 3);

            foreach ([['monthly', $ym], ['quarterly', $qKey], ['yearly', $yr]] as [$pBucket, $pKey]) {
                $targetMap = $pBucket === 'monthly' ? 'monthlyMap' : ($pBucket === 'quarterly' ? 'quarterlyMap' : 'yearlyMap');
                if (!isset($$targetMap[$pKey])) {
                    $$targetMap[$pKey] = ['label' => $pKey, 'month' => $pKey, 'billed' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
                }
                $$targetMap[$pKey]['billed'] += $gt;
                $$targetMap[$pKey]['paid'] += $pd;
                $$targetMap[$pKey]['balance'] += max(0.0, $bal);
            }
        }
        ksort($monthlyMap);
        ksort($quarterlyMap);
        ksort($yearlyMap);
        $yearlyList = array_values($yearlyMap);
        $yoyGrowthPct = 0.0;
        if (count($yearlyList) >= 2) {
            $prevY = (float)$yearlyList[count($yearlyList) - 2]['billed'];
            $currY = (float)$yearlyList[count($yearlyList) - 1]['billed'];
            $yoyGrowthPct = $prevY > 0 ? round((($currY - $prevY) / $prevY) * 100, 1) : 100.0;
        } elseif (count($monthlyMap) >= 2) {
            $mList = array_values($monthlyMap);
            $prevM = (float)$mList[count($mList) - 2]['billed'];
            $currM = (float)$mList[count($mList) - 1]['billed'];
            $yoyGrowthPct = $prevM > 0 ? round((($currM - $prevM) / $prevM) * 100, 1) : 100.0;
        }

        $totalOrderQty = 0.0;
        $totalDeliveredQty = 0.0;
        $stageMap = [];
        $itemOrderMap = [];
        $recipientOrderMap = [];

        foreach ($ongoingCases as &$c) {
            $oq = (float)($c['order_qty'] ?? 0);
            $dq = (float)($c['delivery_qty'] ?? 0);
            $ev = (float)($c['expected_value'] ?? 0);
            $totalOrderQty += $oq;
            $totalDeliveredQty += $dq;

            $cs = (string)($c['stage'] ?? 'New');
            $ms = $cs;
            if ($dq > 0 && $oq > 0 && $dq >= $oq) {
                $ms = 'Delivered';
            } elseif (in_array($cs, ['PO Recd / SO Confirmation', 'In Manufacturing', 'Ready for Dispatch', 'Dispatched', 'In Transit', 'Delivered'], true)) {
                $ms = $cs;
            } elseif ($cs === 'Won') {
                $ms = 'Delivered';
            } elseif ($cs === 'Negotiation') {
                $ms = ($dq > 0 && $dq < $oq) ? 'Dispatched' : 'Ready for Dispatch';
            } elseif (in_array($cs, ['Quote Revision', 'Budgetory'], true)) {
                $ms = 'In Manufacturing';
            } else {
                $ms = 'PO Recd / SO Confirmation';
            }
            $c['milestone_stage'] = $ms;
            if (!isset($stageMap[$ms])) {
                $stageMap[$ms] = ['stage' => $ms, 'count' => 0, 'value' => 0.0];
            }
            $stageMap[$ms]['count']++;
            $stageMap[$ms]['value'] += $ev;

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
        }
        unset($c);

        // Billed items / brands joined via all_invoices.invoice_no
        $billedBrands = query_all(
            "SELECT COALESCE(NULLIF(it.make, ''), 'ABPTOne Supply') AS label,
                    COUNT(DISTINCT inv.invoice_no) AS orders_count,
                    COALESCE(SUM(id.qty), 0) AS order_qty,
                    COALESCE(SUM(id.line_total), 0) AS order_value
             FROM invoice_details id
             JOIN all_invoices inv ON inv.invoice_no = id.invoice_no
             LEFT JOIN items it ON it.org_id = ? AND it.item_code = id.item_code
             WHERE LOWER(inv.customer_name) = LOWER(?)
             GROUP BY label
             ORDER BY order_value DESC",
            [$oid, $custName]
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
        $activeCasesCount = count(array_filter($ongoingCases, fn($c) => ($c['milestone_stage'] ?? '') !== 'Delivered' && !in_array($c['stage'], ['Won', 'Lost'], true)));
        $completedCasesCount = count(array_filter($ongoingCases, fn($c) => ($c['milestone_stage'] ?? '') === 'Delivered' || $c['stage'] === 'Won'));
        $openTicketsCount = count(array_filter($tickets, fn($t) => !in_array($t['status'], ['Resolved', 'Closed'], true)));

        $latestUpdates = [];
        foreach (array_slice($ongoingCases, 0, 4) as $c) {
            $latestUpdates[] = [
                'time' => substr((string)($c['updated_at'] ?: date('Y-m-d H:i')), 0, 16),
                'message' => 'Your Case ' . $c['caseno'] . ' (' . ($c['item_name'] ?: $c['title']) . ') is now at ' . ($c['milestone_stage'] ?? $c['stage']) . ' stage.',
            ];
        }
        foreach (array_slice($invoices, 0, 3) as $inv) {
            $msg = $inv['invoice_status'] === 'Paid'
                ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
                : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['invoice_total']) . ') is ' . $inv['invoice_status'] . ' (Due: ' . ($inv['due_date'] ?: '-') . ').';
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
                'quarterlyBilling' => array_values($quarterlyMap),
                'yearlyBilling' => $yearlyList,
                'yoyGrowthPct' => $yoyGrowthPct,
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
        $invNo = trim((string)($body['invoice_no'] ?? $body['id'] ?? ''));
        $invoice = query_one(
            "SELECT ai.*, ai.customer_po_no AS po_no, ai.invoice_status AS status,
                    ai.invoice_subtotal AS subtotal, ai.invoice_total AS grand_total,
                    ai.invoice_balance AS balance_amount, GREATEST(0, ai.invoice_total - ai.invoice_balance) AS paid_amount,
                    DATE_FORMAT(DATE_ADD(STR_TO_DATE(ai.invoice_date, '%Y-%m-%d'), INTERVAL 15 DAY), '%Y-%m-%d') AS due_date
             FROM all_invoices ai
             WHERE ai.invoice_no = ? AND LOWER(ai.customer_name) = LOWER(?)",
            [$invNo, $custName]
        );
        if (!$invoice) {
            json_err('Invoice not found.', 404);
        }
        $details = query_all('SELECT * FROM invoice_details WHERE invoice_no = ? ORDER BY id ASC', [$invNo]);
        $payments = query_all('SELECT * FROM payments WHERE invoice_no = ? ORDER BY id DESC', [$invNo]);
        json_ok(['invoice' => $invoice, 'details' => $details, 'payments' => $payments]);
    }

    if ($action === 'pay_balance') {
        $invNo = trim((string)($body['invoice_no'] ?? $body['invoice_id'] ?? ''));
        $amount = (float)($body['amount'] ?? 0);
        $mode = trim((string)($body['payment_mode'] ?? 'UPI'));
        $ref = trim((string)($body['reference_no'] ?? ('REF-' . substr((string)time(), -6))));

        $inv = query_one('SELECT * FROM all_invoices WHERE invoice_no = ? AND LOWER(customer_name) = LOWER(?)', [$invNo, $custName]);
        if (!$inv) {
            json_err('Invoice not found.');
        }

        $balance = max(0.0, round((float)$inv['invoice_balance'], 2));
        if ($balance <= 0) {
            json_err('This invoice is already fully paid.');
        }
        if ($amount <= 0 || $amount > $balance) {
            json_err("Enter an amount between 1 and ₹$balance.");
        }

        $newBalance = max(0.0, round($balance - $amount, 2));
        $newStatus = $newBalance <= 0.01 ? 'Paid' : 'Partial';
        $payNo = 'PAY-' . date('y') . '-' . random_int(1000, 8999);

        with_transaction(function (PDO $pdo) use ($oid, $acctId, $invNo, $payNo, $amount, $mode, $ref, $customer, $body, $newBalance, $newStatus) {
            tx_exec_run(
                $pdo,
                "INSERT INTO payments (org_id, account_id, invoice_no, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completed', ?)",
                [$oid, $acctId, $invNo, $payNo, date('Y-m-d'), $amount, $mode, $ref, $customer['full_name'], (string)($body['notes'] ?? 'Customer portal balance payment')]
            );
            tx_exec_run(
                $pdo,
                'UPDATE all_invoices SET invoice_balance = ?, invoice_status = ?, updated_by = ?, updated_at = NOW() WHERE invoice_no = ?',
                [$newBalance, $newStatus, $customer['user_name'], $invNo]
            );
        });

        log_audit($oid, null, $customer['full_name'], 'Invoices', "Customer Paid ₹$amount", 'Invoice', $invNo, "$payNo via $mode ($ref)");
        $amtStr = inr_fmt($amount);
        notify_org($oid, $custName, "Payment Received: $payNo", "$custName paid $amtStr towards $invNo.", 'Payments', '/invoices');
        json_ok(['payment_no' => $payNo, 'status' => $newStatus, 'invoice_balance' => $newBalance]);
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
            [$oid, $acctId, $customer['id'], $tktNo, $subject, $body['category'] ?? 'Technical Support', (string)($body['caseno'] ?? ''), (string)($body['invoice_no'] ?? ''), $custName, $prio, $sla, $desc]
        );
        $tktId = $res['insertId'];
        if ($desc !== '') {
            exec_run('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)', [$oid, $tktId, 'customer', $customer['full_name'], $desc]);
        }
        log_audit($oid, null, $customer['full_name'], 'Support', 'Raised Ticket', 'Ticket', $tktNo, $subject);
        notify_org($oid, $custName, "New Ticket $tktNo", "$custName: $subject", 'Support', '/invoices?tab=tickets');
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
        notify_org($oid, $custName, "Reply on {$ticket['ticket_no']}", $msg, 'Support', '/invoices?tab=tickets');
        json_ok();
    }

    json_err('Unknown customer action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
