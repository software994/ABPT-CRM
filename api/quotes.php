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
        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $leadId = (string)($_GET['lead_id'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(100, max(10, (int)($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $where = ['org_id = ?'];
        $args = [$oid];
        if ($status !== '' && $status !== 'All') {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        if ($leadId !== '') {
            $where[] = 'lead_id = ?';
            $args[] = (int)$leadId;
        }
        if ($q !== '') {
            $where[] = '(quote_no LIKE ? OR customer_name LIKE ? OR caseno LIKE ? OR sales_person LIKE ?)';
            $lk = "%$q%";
            array_push($args, $lk, $lk, $lk, $lk);
        }

        $wSql = implode(' AND ', $where);
        $total = (int)(query_one("SELECT COUNT(*) AS c FROM quotes WHERE $wSql", $args)['c'] ?? 0);
        $quotes = query_all("SELECT * FROM quotes WHERE $wSql ORDER BY id DESC LIMIT $limit OFFSET $offset", $args);
        json_ok(['quotes' => $quotes, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'quote_detail') {
        $id = (int)($body['id'] ?? 0);
        $quote = query_one('SELECT * FROM quotes WHERE id = ? AND org_id = ?', [$id, $oid]);
        if (!$quote) {
            json_err('Quote not found.', 404);
        }
        $details = query_all('SELECT * FROM quote_details WHERE quote_id = ? ORDER BY id ASC', [$id]);
        json_ok(['quote' => $quote, 'details' => $details]);
    }

    if ($action === 'quote_save') {
        $customerName = trim((string)($body['customer_name'] ?? ''));
        $lines = is_array($body['items'] ?? null) ? $body['items'] : [];
        if ($customerName === '' || empty($lines)) {
            json_err('Customer name and at least 1 line item are required.');
        }

        $sub = 0.0;
        $tax = 0.0;
        foreach ($lines as $ln) {
            $lt = (float)($ln['qty'] ?? 0) * (float)($ln['unit_price'] ?? 0);
            $sub += $lt;
            $tax += $lt * ((float)($ln['gst_rate'] ?? 18) / 100);
        }
        $grand = round($sub + $tax, 2);
        $quoteNo = 'QT-' . date('y') . '-' . random_int(1000, 8999);

        $quoteId = with_transaction(function (PDO $pdo) use ($oid, $quoteNo, $body, $customerName, $user, $sub, $tax, $grand, $lines) {
            $res = tx_exec_run(
                $pdo,
                'INSERT INTO quotes (org_id, quote_no, quote_date, lead_id, caseno, customer_name, sales_person, created_by, status, validity_days, subtotal, tax_total, grand_total, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $oid, $quoteNo, date('Y-m-d'),
                    !empty($body['lead_id']) ? (int)$body['lead_id'] : null,
                    trim((string)($body['caseno'] ?? '')),
                    $customerName,
                    $body['sales_person'] ?? $user['full_name'],
                    $user['id'],
                    $body['status'] ?? 'Draft',
                    (int)($body['validity_days'] ?? 15),
                    round($sub, 2),
                    round($tax, 2),
                    $grand,
                    (string)($body['notes'] ?? ''),
                ]
            );
            $qid = $res['insertId'];
            foreach ($lines as $ln) {
                $lt = (float)($ln['qty'] ?? 0) * (float)($ln['unit_price'] ?? 0);
                tx_exec_run(
                    $pdo,
                    'INSERT INTO quote_details (quote_id, item_id, item_code, item_name, make, hsn_code, qty, unit_price, gst_rate, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$qid, !empty($ln['item_id']) ? (int)$ln['item_id'] : null, (string)($ln['item_code'] ?? 'CUSTOM'), (string)($ln['item_name'] ?? 'Item'), (string)($ln['make'] ?? ''), (string)($ln['hsn_code'] ?? ''), (float)($ln['qty'] ?? 1), (float)($ln['unit_price'] ?? 0), (float)($ln['gst_rate'] ?? 18), round($lt, 2)]
                );
            }
            if (!empty($body['lead_id'])) {
                tx_exec_run($pdo, "UPDATE leads SET stage = 'Quote Revision', probability = 75, updated_at = NOW() WHERE id = ? AND org_id = ?", [(int)$body['lead_id'], $oid]);
            }
            return $qid;
        });

        log_audit($oid, (int)$user['id'], $user['full_name'], 'Quotes', 'Created Quote', 'Quote', $quoteNo, "$customerName ($grand)");
        notify_org($oid, $user['full_name'], "New Quote $quoteNo", "Created for $customerName", 'Quotes', '/quotes');
        json_ok(['id' => $quoteId, 'quote_no' => $quoteNo]);
    }

    if ($action === 'quote_status') {
        $id = (int)($body['id'] ?? 0);
        $status = (string)($body['status'] ?? '');
        if (!$id || $status === '') {
            json_err('Quote ID and status are required.');
        }
        exec_run('UPDATE quotes SET status = ? WHERE id = ? AND org_id = ?', [$status, $id, $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Quotes', "Status -> $status", 'Quote', (string)$id);
        json_ok();
    }

    if ($action === 'quote_revision') {
        $id = (int)($body['id'] ?? 0);
        exec_run("UPDATE quotes SET revision_no = revision_no + 1, status = 'Quote Revision' WHERE id = ? AND org_id = ?", [$id, $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Quotes', 'Bumped Quote Revision', 'Quote', (string)$id);
        json_ok();
    }

    json_err('Unknown quote action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
