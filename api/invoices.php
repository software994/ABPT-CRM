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

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $invoices = query_all(
            'SELECT ai.*, ai.invoice_no AS id, ai.customer_po_no AS po_no, ai.invoice_status AS status,
                    ai.invoice_subtotal AS subtotal, ai.invoice_total AS grand_total,
                    ai.invoice_balance AS balance_amount,
                    GREATEST(0, ai.invoice_total - ai.invoice_balance) AS paid_amount
             FROM all_invoices ai
             ORDER BY ai.invoice_date DESC, ai.created_at DESC LIMIT 100'
        );
        $payments = query_all(
            'SELECT p.*, i.customer_name
             FROM payments p LEFT JOIN all_invoices i ON i.invoice_no = p.invoice_no
             WHERE p.org_id = ? ORDER BY p.id DESC LIMIT 100',
            [$oid]
        );
        $tickets = query_all(
            "SELECT t.ticket_id AS id, t.ticket_no, t.org_id, t.user_id, t.subject, t.ticket_desc AS description,
                    t.priority, t.ticket_status AS status, t.assigned_to, t.created_at, t.created_by, t.updated_at,
                    COALESCE(a.acct_name, c.full_name, t.created_by) AS customer_name,
                    '-' AS sla_due,
                    (SELECT COUNT(*) FROM ticket_replies tr WHERE tr.ticket_id = t.ticket_id) AS reply_count
             FROM support_tickets t
             LEFT JOIN all_users u ON u.user_id = t.user_id
             LEFT JOIN contacts c ON c.org_id = t.org_id AND LOWER(c.email) = LOWER(COALESCE(u.user_name, t.created_by))
             LEFT JOIN accounts a ON a.id = c.account_id
             WHERE t.org_id = ?
             ORDER BY t.ticket_id DESC LIMIT 100",
            [$oid]
        );
        $customerLogins = query_all(
            "SELECT u.user_id AS id, u.user_name AS email, u.role, u.user_status, u.created_at,
                    COALESCE(c.full_name, u.user_name) AS full_name,
                    COALESCE(c.phone, '') AS phone,
                    COALESCE(a.acct_name, '-') AS acct_name,
                    COALESCE(a.acct_code, '-') AS acct_code
             FROM all_users u
             LEFT JOIN contacts c ON c.org_id = u.org_id AND LOWER(c.email) = LOWER(u.user_name)
             LEFT JOIN accounts a ON a.id = c.account_id
             WHERE u.org_id = ? AND LOWER(u.role) = 'customer'
             ORDER BY u.user_id DESC",
            [$oid]
        );
        $accounts = query_all('SELECT id, acct_code, acct_name FROM accounts WHERE org_id = ? ORDER BY acct_name ASC', [$oid]);
        json_ok(['invoices' => $invoices, 'payments' => $payments, 'tickets' => $tickets, 'customerLogins' => $customerLogins, 'accounts' => $accounts]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'invoice_detail') {
        $invNo = trim((string)($body['invoice_no'] ?? $body['id'] ?? ''));
        $invoice = query_one(
            'SELECT ai.*, ai.customer_po_no AS po_no, ai.invoice_status AS status,
                    ai.invoice_subtotal AS subtotal, ai.invoice_total AS grand_total,
                    ai.invoice_balance AS balance_amount,
                    GREATEST(0, ai.invoice_total - ai.invoice_balance) AS paid_amount
             FROM all_invoices ai WHERE ai.invoice_no = ?',
            [$invNo]
        );
        if (!$invoice) {
            json_err('Invoice not found.', 404);
        }
        $details = query_all('SELECT * FROM invoice_details WHERE invoice_no = ? ORDER BY id ASC', [$invNo]);
        $payments = query_all('SELECT * FROM payments WHERE invoice_no = ? ORDER BY id DESC', [$invNo]);
        json_ok(['invoice' => $invoice, 'details' => $details, 'payments' => $payments]);
    }

    if ($action === 'invoice_save') {
        $accountId = !empty($body['account_id']) ? (int)$body['account_id'] : null;
        $acct = $accountId ? query_one('SELECT acct_name FROM accounts WHERE id = ? AND org_id = ?', [$accountId, $oid]) : null;
        $customerName = trim((string)($acct['acct_name'] ?? $body['customer_name'] ?? ''));
        $lines = is_array($body['items'] ?? null) ? $body['items'] : [];
        if ($customerName === '' || empty($lines)) {
            json_err('Customer and line items are required.');
        }

        $sub = 0.0;
        $tax = 0.0;
        foreach ($lines as $ln) {
            $lt = (float)($ln['qty'] ?? 0) * (float)($ln['unit_price'] ?? 0);
            $sub += $lt;
            $tax += $lt * ((float)($ln['gst_rate'] ?? 18) / 100);
        }
        $grand = round($sub + $tax, 2);
        $invNo = 'INV-' . date('y') . '-' . random_int(100, 999);

        with_transaction(function (PDO $pdo) use ($body, $invNo, $customerName, $sub, $grand, $lines, $user) {
            tx_exec_run(
                $pdo,
                "INSERT INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by)
                 VALUES (?, ?, 'Unpaid', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $invNo, date('Y-m-d'), $customerName, (float)($body['exchange_rate'] ?? 1.0),
                    (string)($body['so_no'] ?? $body['quote_no'] ?? ''), round($sub, 2), $grand, $grand,
                    $user['full_name'], (string)($body['po_no'] ?? ''), (string)($body['caseno'] ?? ''),
                    $user['email'], $user['email'],
                ]
            );
            foreach ($lines as $ln) {
                $lt = (float)($ln['qty'] ?? 0) * (float)($ln['unit_price'] ?? 0);
                tx_exec_run(
                    $pdo,
                    'INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$invNo, (string)($ln['item_code'] ?? 'ITEM'), (string)($ln['item_name'] ?? 'Item'), (string)($ln['hsn_code'] ?? ''), (float)($ln['qty'] ?? 1), (float)($ln['unit_price'] ?? 0), (float)($ln['gst_rate'] ?? 18), round($lt, 2)]
                );
            }
        });

        log_audit($oid, (int)$user['id'], $user['full_name'], 'Invoices', 'Created Invoice', 'Invoice', $invNo, "$customerName (₹$grand)");
        json_ok(['id' => $invNo, 'invoice_no' => $invNo]);
    }

    if ($action === 'record_payment') {
        $invNo = trim((string)($body['invoice_no'] ?? $body['invoice_id'] ?? ''));
        $inv = query_one('SELECT * FROM all_invoices WHERE invoice_no = ?', [$invNo]);
        if (!$inv) {
            json_err('Invoice not found.');
        }
        $balance = max(0.0, round((float)$inv['invoice_balance'], 2));
        $amount = (float)($body['amount'] ?? $balance);
        if ($amount <= 0 || $amount > $balance) {
            json_err("Amount must be between 1 and ₹$balance");
        }

        $newBalance = max(0.0, round($balance - $amount, 2));
        $newStatus = $newBalance <= 0.01 ? 'Paid' : 'Partial';
        $payNo = 'PAY-' . date('y') . '-' . random_int(1000, 8999);
        $acctRow = query_one('SELECT id FROM accounts WHERE org_id = ? AND LOWER(acct_name) = LOWER(?) LIMIT 1', [$oid, $inv['customer_name']]);

        exec_run(
            "INSERT INTO payments (org_id, account_id, invoice_no, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completed', ?)",
            [$oid, $acctRow['id'] ?? null, $invNo, $payNo, date('Y-m-d'), $amount, $body['payment_mode'] ?? 'NEFT / RTGS', (string)($body['reference_no'] ?? $payNo), $user['full_name'], (string)($body['notes'] ?? 'Recorded by staff')]
        );
        exec_run('UPDATE all_invoices SET invoice_balance = ?, invoice_status = ?, updated_by = ?, updated_at = NOW() WHERE invoice_no = ?', [$newBalance, $newStatus, $user['email'], $invNo]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Invoices', "Recorded Payment ₹$amount", 'Invoice', $invNo, $payNo);
        json_ok(['payment_no' => $payNo, 'status' => $newStatus]);
    }

    if ($action === 'ticket_status') {
        $id = (int)($body['id'] ?? $body['ticket_id'] ?? 0);
        $status = (string)($body['status'] ?? $body['ticket_status'] ?? 'Resolved');
        exec_run('UPDATE support_tickets SET ticket_status = ?, updated_by = ?, updated_at = NOW() WHERE ticket_id = ? AND org_id = ?', [$status, $user['email'], $id, $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Support', "Ticket -> $status", 'Ticket', (string)$id);
        json_ok();
    }

    if ($action === 'ticket_detail') {
        $id = (int)($body['id'] ?? $body['ticket_id'] ?? 0);
        $ticket = query_one(
            'SELECT ticket_id AS id, ticket_no, org_id, user_id, subject, ticket_desc AS description, priority, ticket_status AS status, assigned_to, created_at, created_by
             FROM support_tickets WHERE ticket_id = ? AND org_id = ?',
            [$id, $oid]
        );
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
            json_err('Message required.');
        }
        exec_run('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)', [$oid, $ticketId, 'staff', $user['full_name'], $msg]);
        exec_run("UPDATE support_tickets SET ticket_status = IF(ticket_status = 'Open', 'In Progress', ticket_status), updated_by = ?, updated_at = NOW() WHERE ticket_id = ? AND org_id = ?", [$user['email'], $ticketId, $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Support', 'Replied to Ticket', 'Ticket', (string)$ticketId);
        json_ok();
    }

    if ($action === 'customer_login_create') {
        $accountId = (int)($body['account_id'] ?? 0);
        $fullName = trim((string)($body['full_name'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if (!$accountId || $fullName === '' || $email === '' || strlen($password) < 6) {
            json_err('Account, full name, username/email, and password (min 6 chars) are required.');
        }
        $dupS = query_one('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)', [$email]);
        $dupC = query_one('SELECT user_id FROM all_users WHERE LOWER(user_name) = LOWER(?)', [$email]);
        if ($dupS || $dupC) {
            json_err('Username/Email is already registered.');
        }

        exec_run(
            "INSERT INTO all_users (user_name, user_pwd, role, org_id, user_status, created_by, updated_by)
             VALUES (?, ?, 'customer', ?, 'active', ?, ?)",
            [$email, hash_password_abpt($password), $oid, $user['email'], $user['email']]
        );
        $chkC = query_one('SELECT id FROM contacts WHERE org_id = ? AND LOWER(email) = LOWER(?)', [$oid, $email]);
        if (!$chkC) {
            exec_run(
                'INSERT INTO contacts (org_id, account_id, full_name, designation, email, phone) VALUES (?, ?, ?, ?, ?, ?)',
                [$oid, $accountId, $fullName, 'Customer Portal Contact', $email, (string)($body['phone'] ?? '')]
            );
        }
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CustomerPortal', 'Created Customer Login', 'Customer', $email);
        notify_org($oid, $user['full_name'], 'Customer Portal Access Created', "Portal login issued for $email", 'CustomerPortal', '/invoices?tab=portals');
        json_ok(['email' => $email]);
    }

    json_err('Unknown invoice/support action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
