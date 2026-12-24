<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

const PROB_MAP = [
    'New' => 20,
    'RFQ' => 45,
    'Budgetory' => 60,
    'Quote Revision' => 75,
    'Negotiation' => 85,
    'Won' => 100,
    'Lost' => 0,
];

try {
    $ctx = get_auth_context();
    $user = $ctx['user'];
    if (!$user) {
        json_err('Unauthorized', 401);
    }

    $oid = (int)$user['org_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $resource = (string)($_GET['resource'] ?? 'leads');
        $q = trim((string)($_GET['q'] ?? ''));
        $stage = trim((string)($_GET['stage'] ?? ''));
        $quality = trim((string)($_GET['quality'] ?? ''));
        $owner = trim((string)($_GET['owner'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(200, max(10, (int)($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        if ($resource === 'meta') {
            $accounts = query_all('SELECT id, acct_code, acct_name FROM accounts WHERE org_id = ? ORDER BY acct_name ASC LIMIT 500', [$oid]);
            $contacts = query_all(
                'SELECT c.id, c.full_name, c.account_id, c.assigned_sales_id, sp.full_name AS assigned_sales_name FROM contacts c LEFT JOIN staff sp ON sp.id = c.assigned_sales_id WHERE c.org_id = ? ORDER BY c.full_name ASC LIMIT 500',
                [$oid]
            );
            $salesStaff = query_all(
                'SELECT s.id, s.full_name, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.org_id = ? AND s.is_active = 1 ORDER BY s.full_name ASC',
                [$oid]
            );
            json_ok(['accounts' => $accounts, 'contacts' => $contacts, 'salesStaff' => $salesStaff]);
        }

        if ($resource === 'accounts') {
            $where = ['a.org_id = ?'];
            $args = [$oid];
            if ($q !== '') {
                $where[] = '(a.acct_name LIKE ? OR a.acct_code LIKE ? OR a.city LIKE ? OR a.gstin LIKE ?)';
                $lk = "%$q%";
                array_push($args, $lk, $lk, $lk, $lk);
            }
            $wSql = implode(' AND ', $where);
            $total = (int)(query_one("SELECT COUNT(*) AS c FROM accounts a WHERE $wSql", $args)['c'] ?? 0);
            $rows = query_all(
                "SELECT a.*, s.full_name AS owner_name, (SELECT COUNT(*) FROM leads l WHERE l.account_id = a.id) AS leads_count FROM accounts a LEFT JOIN staff s ON s.id = a.owner_id WHERE $wSql ORDER BY a.id DESC LIMIT $limit OFFSET $offset",
                $args
            );
            json_ok(['accounts' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit]);
        }

        if ($resource === 'contacts') {
            $where = ['c.org_id = ?'];
            $args = [$oid];
            if (!empty($_GET['account_id'])) {
                $where[] = 'c.account_id = ?';
                $args[] = (int)$_GET['account_id'];
            }
            if (!empty($_GET['sales_id'])) {
                $where[] = 'c.assigned_sales_id = ?';
                $args[] = (int)$_GET['sales_id'];
            }
            if ($q !== '') {
                $where[] = '(c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR a.acct_name LIKE ?)';
                $lk = "%$q%";
                array_push($args, $lk, $lk, $lk, $lk);
            }
            $wSql = implode(' AND ', $where);
            $total = (int)(query_one("SELECT COUNT(*) AS c FROM contacts c LEFT JOIN accounts a ON a.id = c.account_id WHERE $wSql", $args)['c'] ?? 0);
            $rows = query_all(
                "SELECT c.*, a.acct_name, s.full_name AS assigned_sales_name FROM contacts c LEFT JOIN accounts a ON a.id = c.account_id LEFT JOIN staff s ON s.id = c.assigned_sales_id WHERE $wSql ORDER BY c.id DESC LIMIT $limit OFFSET $offset",
                $args
            );
            json_ok(['contacts' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit]);
        }

        if ($resource === 'followups') {
            $tab = (string)($_GET['tab'] ?? 'today');
            $today = date('Y-m-d');
            $where = ['l.org_id = ?', "l.stage NOT IN ('Won','Lost')"];
            $args = [$oid];
            if ($user['role_key'] === 'SalesPerson') {
                $where[] = 'l.assigned_sales_id = ?';
                $args[] = $user['id'];
            }
            if ($tab === 'today') {
                $where[] = 'l.next_followup_date = ?';
                $args[] = $today;
            } elseif ($tab === 'overdue') {
                $where[] = "l.next_followup_date != '' AND l.next_followup_date < ?";
                $args[] = $today;
            } elseif ($tab === 'upcoming') {
                $where[] = 'l.next_followup_date > ?';
                $args[] = $today;
            }
            $wSql = implode(' AND ', $where);
            $rows = query_all(
                "SELECT l.*, a.acct_name, c.full_name AS contact_name, c.phone AS contact_phone, sp.full_name AS assigned_sales_name
                 FROM leads l
                 LEFT JOIN accounts a ON a.id = l.account_id
                 LEFT JOIN contacts c ON c.id = l.contact_id
                 LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
                 WHERE $wSql
                 ORDER BY CASE WHEN l.next_followup_date = '' THEN 1 ELSE 0 END, l.next_followup_date ASC, l.id DESC
                 LIMIT 100",
                $args
            );
            $activities = query_all(
                'SELECT la.*, l.title AS lead_title FROM lead_activities la LEFT JOIN leads l ON l.id = la.lead_id WHERE la.org_id = ? ORDER BY la.id DESC LIMIT 60',
                [$oid]
            );
            json_ok(['followups' => $rows, 'activities' => $activities, 'today' => $today]);
        }

        // Default: leads list
        $where = ['l.org_id = ?'];
        $args = [$oid];
        if ($user['role_key'] === 'SalesPerson' && ($_GET['scope'] ?? '') !== 'all') {
            $where[] = 'l.assigned_sales_id = ?';
            $args[] = $user['id'];
        }
        if ($stage !== '' && $stage !== 'All') {
            $where[] = 'l.stage = ?';
            $args[] = $stage;
        }
        if ($quality !== '' && $quality !== 'All') {
            $where[] = 'l.lead_quality = ?';
            $args[] = $quality;
        }
        if ($owner !== '') {
            $where[] = 'l.assigned_sales_id = ?';
            $args[] = (int)$owner;
        }
        if ($q !== '') {
            $where[] = '(l.title LIKE ? OR l.caseno LIKE ? OR a.acct_name LIKE ? OR c.full_name LIKE ?)';
            $lk = "%$q%";
            array_push($args, $lk, $lk, $lk, $lk);
        }

        $wSql = implode(' AND ', $where);
        $total = (int)(query_one("SELECT COUNT(*) AS c FROM leads l LEFT JOIN accounts a ON a.id = l.account_id LEFT JOIN contacts c ON c.id = l.contact_id WHERE $wSql", $args)['c'] ?? 0);
        $leads = query_all(
            "SELECT l.*, a.acct_name, c.full_name AS contact_name, c.phone AS contact_phone, sp.full_name AS assigned_sales_name
             FROM leads l
             LEFT JOIN accounts a ON a.id = l.account_id
             LEFT JOIN contacts c ON c.id = l.contact_id
             LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
             WHERE $wSql
             ORDER BY l.id DESC
             LIMIT $limit OFFSET $offset",
            $args
        );
        $stageCounts = query_all('SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(expected_value), 0) AS total_val FROM leads WHERE org_id = ? GROUP BY stage', [$oid]);
        json_ok(['leads' => $leads, 'total' => $total, 'page' => $page, 'limit' => $limit, 'stageCounts' => $stageCounts]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'account_save') {
        $name = trim((string)($body['acct_name'] ?? ''));
        if ($name === '') {
            json_err('Account name is required.');
        }
        $code = 'ACC-' . random_int(100, 999);
        $res = exec_run(
            'INSERT INTO accounts (org_id, acct_code, acct_name, industry, gstin, city, phone, credit_limit, owner_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$oid, $code, $name, trim((string)($body['industry'] ?? '')), trim((string)($body['gstin'] ?? '')), trim((string)($body['city'] ?? '')), trim((string)($body['phone'] ?? '')), (float)($body['credit_limit'] ?? 500000), $user['id']]
        );
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', 'Created Account', 'Account', $code, $name);
        json_ok(['id' => $res['insertId'], 'acct_code' => $code]);
    }

    if ($action === 'contact_save') {
        $name = trim((string)($body['full_name'] ?? ''));
        if ($name === '') {
            json_err('Contact name is required.');
        }
        $accountId = !empty($body['account_id']) ? (int)$body['account_id'] : null;
        $assignedSalesId = !empty($body['assigned_sales_id']) ? (int)$body['assigned_sales_id'] : (int)$user['id'];

        $res = exec_run(
            'INSERT INTO contacts (org_id, account_id, assigned_sales_id, full_name, designation, email, phone) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$oid, $accountId, $assignedSalesId, $name, trim((string)($body['designation'] ?? '')), trim((string)($body['email'] ?? '')), trim((string)($body['phone'] ?? ''))]
        );
        $sp = query_one('SELECT full_name FROM staff WHERE id = ?', [$assignedSalesId]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', 'Created Contact', 'Contact', $name, 'Assigned to ' . ($sp['full_name'] ?? 'Staff'));
        if ($assignedSalesId !== (int)$user['id']) {
            notify_org($oid, $user['full_name'], 'Contact Assigned', "$name assigned to " . ($sp['full_name'] ?? 'you') . '.', 'CRM', '/contacts', $assignedSalesId);
        }
        json_ok(['id' => $res['insertId']]);
    }

    if ($action === 'lead_detail') {
        $id = (int)($body['id'] ?? 0);
        $lead = query_one('SELECT l.*, a.acct_name, c.full_name AS contact_name FROM leads l LEFT JOIN accounts a ON a.id = l.account_id LEFT JOIN contacts c ON c.id = l.contact_id WHERE l.id = ? AND l.org_id = ?', [$id, $oid]);
        if (!$lead) {
            json_err('Lead not found.', 404);
        }
        $activities = query_all('SELECT * FROM lead_activities WHERE lead_id = ? AND org_id = ? ORDER BY id DESC', [$id, $oid]);
        json_ok(['lead' => $lead, 'activities' => $activities]);
    }

    if ($action === 'lead_save') {
        $title = trim((string)($body['title'] ?? ''));
        if ($title === '') {
            json_err('Lead title is required.');
        }
        $accountId = !empty($body['account_id']) ? (int)$body['account_id'] : null;
        $contactId = !empty($body['contact_id']) ? (int)$body['contact_id'] : null;
        $assignedSalesId = !empty($body['assigned_sales_id']) ? (int)$body['assigned_sales_id'] : 0;

        if (!$assignedSalesId && $contactId) {
            $c = query_one('SELECT assigned_sales_id FROM contacts WHERE id = ? AND org_id = ?', [$contactId, $oid]);
            if (!empty($c['assigned_sales_id'])) {
                $assignedSalesId = (int)$c['assigned_sales_id'];
            }
        }
        if (!$assignedSalesId) {
            $assignedSalesId = (int)$user['id'];
        }

        $stage = (string)($body['stage'] ?? 'New');
        $prob = PROB_MAP[$stage] ?? 20;
        $caseno = 'CASE-' . random_int(1000, 9999);

        $res = exec_run(
            'INSERT INTO leads (org_id, caseno, title, customer_po_no, item_name, item_desc, order_qty, delivery_qty, expected_date, account_id, contact_id, assigned_sales_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, priority, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $oid, $caseno, $title,
                (string)($body['customer_po_no'] ?? ''),
                (string)($body['item_name'] ?? $title),
                (string)($body['item_desc'] ?? ''),
                (float)($body['order_qty'] ?? 0),
                (float)($body['delivery_qty'] ?? 0),
                (string)($body['expected_date'] ?? ''),
                $accountId, $contactId, $assignedSalesId,
                (string)($body['lead_quality'] ?? 'Raw'),
                (string)($body['lead_source'] ?? 'Direct'),
                $stage,
                (float)($body['expected_value'] ?? 0),
                $prob,
                (string)($body['next_followup_date'] ?? ''),
                (string)($body['priority'] ?? 'Medium'),
                (string)($body['notes'] ?? ''),
            ]
        );
        $qual = (string)($body['lead_quality'] ?? 'Raw');
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', 'Created Lead', 'Lead', $caseno, "$title [$qual]");
        notify_org($oid, $user['full_name'], "New Lead $caseno", "$title ($qual)", 'CRM', "/leads?q=$caseno", $assignedSalesId);
        json_ok(['id' => $res['insertId'], 'caseno' => $caseno]);
    }

    if ($action === 'lead_stage') {
        $id = (int)($body['id'] ?? 0);
        $stage = (string)($body['stage'] ?? '');
        if (!$id || !array_key_exists($stage, PROB_MAP)) {
            json_err('Invalid lead ID or stage.');
        }
        exec_run('UPDATE leads SET stage = ?, probability = ?, updated_at = NOW() WHERE id = ? AND org_id = ?', [$stage, PROB_MAP[$stage], $id, $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', "Stage -> $stage", 'Lead', (string)$id);
        json_ok();
    }

    if ($action === 'lead_bulk_update') {
        $ids = array_values(array_filter(array_map('intval', is_array($body['ids'] ?? null) ? $body['ids'] : [])));
        if (empty($ids)) {
            json_err('Select at least 1 lead.');
        }
        with_transaction(function (PDO $pdo) use ($ids, $body, $oid) {
            foreach ($ids as $id) {
                if (!empty($body['stage'])) {
                    $st = (string)$body['stage'];
                    tx_exec_run($pdo, 'UPDATE leads SET stage = ?, probability = ?, updated_at = NOW() WHERE id = ? AND org_id = ?', [$st, PROB_MAP[$st] ?? 20, $id, $oid]);
                } elseif (!empty($body['assigned_sales_id'])) {
                    tx_exec_run($pdo, 'UPDATE leads SET assigned_sales_id = ?, updated_at = NOW() WHERE id = ? AND org_id = ?', [(int)$body['assigned_sales_id'], $id, $oid]);
                }
            }
        });
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', 'Bulk Updated Leads', 'Lead', count($ids) . ' rows', (string)($body['stage'] ?? ('Owner ' . ($body['assigned_sales_id'] ?? ''))));
        json_ok(['updated' => count($ids)]);
    }

    if ($action === 'lead_bulk_import') {
        $rows = is_array($body['rows'] ?? null) ? $body['rows'] : [];
        if (empty($rows)) {
            json_err('No lead rows supplied.');
        }
        $created = with_transaction(function (PDO $pdo) use ($rows, $oid, $user) {
            $cnt = 0;
            foreach ($rows as $r) {
                $title = trim((string)($r['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $st = array_key_exists((string)($r['stage'] ?? ''), PROB_MAP) ? (string)$r['stage'] : 'New';
                $caseno = !empty($r['caseno']) ? (string)$r['caseno'] : 'CASE-' . random_int(10000, 89999);
                tx_exec_run(
                    $pdo,
                    'INSERT INTO leads (org_id, caseno, title, assigned_sales_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$oid, $caseno, $title, $user['id'], $r['lead_quality'] ?? 'Raw', $r['lead_source'] ?? 'CSV Import', $st, (float)($r['expected_value'] ?? 0), PROB_MAP[$st], (string)($r['next_followup_date'] ?? ''), (string)($r['notes'] ?? '')]
                );
                $cnt++;
            }
            return $cnt;
        });
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', 'Bulk Imported Leads', 'Lead', "$created rows");
        json_ok(['created' => $created]);
    }

    if ($action === 'lead_activity_add') {
        $leadId = (int)($body['lead_id'] ?? 0);
        $summary = trim((string)($body['summary'] ?? ''));
        if (!$leadId || $summary === '') {
            json_err('Lead ID and summary are required.');
        }
        $lead = query_one('SELECT caseno FROM leads WHERE id = ? AND org_id = ?', [$leadId, $oid]);
        if (!$lead) {
            json_err('Lead not found.', 404);
        }
        exec_run(
            'INSERT INTO lead_activities (org_id, lead_id, caseno, activity_type, summary, notes, next_followup_date, staff_id, staff_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$oid, $leadId, $lead['caseno'], $body['activity_type'] ?? 'Call', $summary, (string)($body['notes'] ?? ''), (string)($body['next_followup_date'] ?? ''), $user['id'], $user['full_name']]
        );
        if (!empty($body['next_followup_date'])) {
            exec_run('UPDATE leads SET next_followup_date = ?, updated_at = NOW() WHERE id = ? AND org_id = ?', [$body['next_followup_date'], $leadId, $oid]);
        }
        log_audit($oid, (int)$user['id'], $user['full_name'], 'CRM', 'Logged Follow-Up', 'Lead', $lead['caseno'], $summary);
        json_ok();
    }

    json_err('Unknown CRM action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
