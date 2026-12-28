<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

function build_invoice_pdf_candidates(array $invoice): array
{
    $invBase = rtrim(INVOICE_PDF_BASE_PATH, '/') . '/';
    $soBase = rtrim(SO_PDF_BASE_PATH, '/') . '/';
    $invNo = trim((string)($invoice['invoice_no'] ?? ''));
    $soNo = trim((string)($invoice['so_no'] ?? ''));
    $urls = [];

    // 1. Primary: Invoice PDF path (https://www.abptone.com/new3/pdf_files/trading_invoice/)
    if ($invNo !== '') {
        $cleanInv = preg_replace('/[^A-Za-z0-9_\-]/', '_', $invNo);
        if ($cleanInv !== '') {
            $urls[] = $invBase . rawurlencode($cleanInv . '.pdf');
        }
        if ($invNo !== $cleanInv) {
            $urls[] = $invBase . rawurlencode($invNo . '.pdf');
            $noSlash = str_replace('/', '', $invNo);
            if ($noSlash !== '' && $noSlash !== $cleanInv) {
                $urls[] = $invBase . rawurlencode($noSlash . '.pdf');
            }
        }
    }

    // 2. Fallback: Sales Order PDF path (https://www.abptone.com/new3/pdf_files/trading_so/)
    if ($soNo !== '') {
        $cleanSo = preg_replace('/[^A-Za-z0-9_\-]/', '_', $soNo);
        if ($cleanSo !== '') {
            $urls[] = $soBase . rawurlencode($cleanSo . '.pdf');
        }
        if ($soNo !== $cleanSo) {
            $urls[] = $soBase . rawurlencode($soNo . '.pdf');
        }
    }

    return array_values(array_unique($urls));
}

function fetch_remote_pdf_info(string $url, bool $withBody = false): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $withBody ? 10 : 4,
            CURLOPT_NOBODY => !$withBody,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'ABPTOne-Connect/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ct = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);

        if ($code === 200) {
            if ($withBody) {
                if (is_string($body) && str_starts_with($body, '%PDF')) {
                    return ['ok' => true, 'body' => $body];
                }
            } elseif (str_contains($ct, 'pdf') || $ct === 'application/octet-stream') {
                return ['ok' => true, 'body' => ''];
            }
        }
        // Fallback if server disallows HEAD
        if (!$withBody && ($code === 405 || $code === 403 || $code === 0)) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_RANGE => '0-7',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'ABPTOne-Connect/1.0',
            ]);
            $chunk = curl_exec($ch);
            $rCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (($rCode === 200 || $rCode === 206) && is_string($chunk) && str_starts_with($chunk, '%PDF')) {
                return ['ok' => true, 'body' => ''];
            }
        }
        return ['ok' => false, 'body' => ''];
    }

    $ctx = stream_context_create([
        'http' => ['method' => $withBody ? 'GET' : 'HEAD', 'timeout' => $withBody ? 10 : 4],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    if ($withBody) {
        return (is_string($data) && str_starts_with($data, '%PDF')) ? ['ok' => true, 'body' => $data] : ['ok' => false, 'body' => ''];
    }
    $headers = isset($http_response_header) && is_array($http_response_header) ? implode("\n", $http_response_header) : '';
    $ok = preg_match('/^HTTP\/\S+\s+200\b/im', $headers) && stripos($headers, 'pdf') !== false;
    return ['ok' => (bool)$ok, 'body' => ''];
}

try {
    $ctx = get_auth_context();
    $customer = $ctx['customer'];
    $org = $ctx['org'];
    if (!$customer) {
        json_err('Customer portal authentication required.', 401);
    }

    $oid = (int)$customer['org_id'];
    $uid = (int)$customer['user_id'];
    $custName = (string)($customer['acct_name'] ?: $customer['user_name']);
    $custUser = (string)$customer['user_name'];

    $buildOrdersMeta = static function () use ($oid, $custName, $custUser): array {
        $pdo = ensure_db();
        $colsRaw = $pdo->query("SHOW COLUMNS FROM all_orders")->fetchAll();
        $colMap = [];
        foreach ($colsRaw as $cr) {
            $colMap[strtolower((string)$cr['Field'])] = (string)$cr['Field'];
        }
        $pick = static function (array $candidates, string $fallbackSql = "''") use ($colMap): string {
            foreach ($candidates as $c) {
                if (isset($colMap[strtolower($c)])) {
                    return 'ao.`' . $colMap[strtolower($c)] . '`';
                }
            }
            return $fallbackSql;
        };
        $has = static fn(string $c): bool => isset($colMap[strtolower($c)]);

        $whereParts = [];
        $whereParams = [];
        if ($has('customer_name')) {
            $whereParts[] = 'LOWER(TRIM(ao.`' . $colMap['customer_name'] . '`)) = LOWER(TRIM(?))';
            $whereParams[] = $custName;
        }
        if ($has('org_id')) {
            $whereParts[] = 'ao.`' . $colMap['org_id'] . '` = ?';
            $whereParams[] = $oid;
        }
        if ($has('acct_id')) {
            $whereParts[] = 'ao.`' . $colMap['acct_id'] . '` = ?';
            $whereParams[] = $oid;
        }
        if ($has('customer_code')) {
            $whereParts[] = 'LOWER(TRIM(ao.`' . $colMap['customer_code'] . '`)) = LOWER(TRIM(?))';
            $whereParams[] = $custUser;
        }
        if (!$has('customer_name') && $has('caseno')) {
            $whereParts[] = "ao.`" . $colMap['caseno'] . "` IN (SELECT caseno FROM all_invoices WHERE LOWER(TRIM(customer_name)) = LOWER(TRIM(?)) AND caseno != '')";
            $whereParams[] = $custName;
        }
        $whereSql = $whereParts ? ('(' . implode(' OR ', $whereParts) . ')') : '1=1';

        $subParts = [];
        $subParams = [];
        if ($has('customer_name')) {
            $subParts[] = 'LOWER(TRIM(`' . $colMap['customer_name'] . '`)) = LOWER(TRIM(?))';
            $subParams[] = $custName;
        }
        if ($has('org_id')) {
            $subParts[] = '`' . $colMap['org_id'] . '` = ?';
            $subParams[] = $oid;
        }
        if ($has('acct_id')) {
            $subParts[] = '`' . $colMap['acct_id'] . '` = ?';
            $subParams[] = $oid;
        }
        $casenoCol = $has('caseno') ? ('`' . $colMap['caseno'] . '`') : '';
        $casenoSubSql = ($casenoCol !== '' && $subParts)
            ? ("(ai.caseno != '' AND ai.caseno IN (SELECT $casenoCol FROM all_orders WHERE (" . implode(' OR ', $subParts) . ") AND $casenoCol != ''))")
            : '0=1';

        $poExprs = [];
        foreach (['customer_po_no', 'po_no', 'cust_po_no', 'po_number', 'customer_po', 'cf_purchase_order_no', 'reference_number', 'ref_no'] as $poCol) {
            if ($has($poCol)) {
                $poExprs[] = 'NULLIF(TRIM(ao.`' . $colMap[$poCol] . '`), \'\')';
            }
        }
        $poNoExpr = $poExprs ? ('COALESCE(' . implode(', ', $poExprs) . ', \'\')') : "''";

        $dateExprs = [];
        foreach (['approx_delivery_date', 'ack_delivery_date', 'scheduled_shipping_date', 'expected_delivery_date', 'delivery_date', 'expected_date', 'cf_item_delivery_date', 'due_date'] as $dtCol) {
            if ($has($dtCol)) {
                $q = 'ao.`' . $colMap[$dtCol] . '`';
                $dateExprs[] = "NULLIF(NULLIF(NULLIF(TRIM($q), ''), '0000-00-00'), '-')";
            }
        }
        $expDateExpr = $dateExprs ? ('COALESCE(' . implode(', ', $dateExprs) . ', \'\')') : "''";

        $orderByParts = [];
        $dateCol = $pick(['order_date', 'so_date'], '');
        if ($dateCol !== '') {
            $orderByParts[] = "$dateCol DESC";
        }
        $idCol = $pick(['order_id', 'id'], '');
        if ($idCol !== '') {
            $orderByParts[] = "$idCol DESC";
        }
        $orderBySql = $orderByParts ? ('ORDER BY ' . implode(', ', $orderByParts)) : '';

        $selectSql = implode(",\n                    ", [
            $pick(['order_id', 'id'], '0') . ' AS id',
            $pick(['order_no', 'so_no'], "''") . ' AS order_no',
            $pick(['order_date', 'so_date'], "''") . ' AS order_date',
            $pick(['caseno'], "''") . ' AS caseno',
            $pick(['item_name', 'order_no', 'so_no'], "''") . ' AS title',
            $poNoExpr . ' AS po_no',
            $pick(['customer_po_date'], "''") . ' AS customer_po_date',
            $pick(['item_name', 'order_no', 'so_no'], "''") . ' AS item_name',
            $pick(['item_desc'], "''") . ' AS item_desc',
            $pick(['qty_ordered', 'order_qty'], '0') . ' AS order_qty',
            $pick(['qty_invoiced', 'delivery_qty'], '0') . ' AS delivery_qty',
            $pick(['item_rate', 'item_price'], '0') . ' AS item_rate',
            $pick(['item_total', 'order_subtotal', 'so_subtotal'], '0') . ' AS item_total',
            $pick(['order_subtotal', 'so_subtotal'], '0') . ' AS order_subtotal',
            $pick(['order_total', 'so_total', 'item_total'], '0') . ' AS expected_value',
            $pick(['exchange_rate'], '1') . ' AS exchange_rate',
            $pick(['invoiced_amt'], '0') . ' AS invoiced_amt',
            $pick(['balance_amt'], '0') . ' AS balance_amt',
            $expDateExpr . ' AS expected_date',
            $pick(['order_status', 'so_status'], "'Open'") . ' AS order_status',
            $pick(['order_status', 'so_status'], "'Open'") . ' AS stage',
            $pick(['order_status', 'so_status'], "'Open'") . ' AS milestone_stage',
            $pick(['sales_person'], "''") . ' AS assigned_sales_name',
            $pick(['updated_at', 'order_date', 'so_date'], "''") . ' AS updated_at',
        ]);

        return [
            'selectSql' => $selectSql,
            'whereSql' => $whereSql,
            'whereParams' => $whereParams,
            'orderBySql' => $orderBySql,
            'casenoSubSql' => $casenoSubSql,
            'casenoSubParams' => $casenoSubSql === '0=1' ? [] : $subParams,
            'columns' => array_values($colMap),
        ];
    };

    $ordersMeta = $buildOrdersMeta();

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['pdf'])) {
        $invNo = trim((string)($_GET['invoice_no'] ?? ''));
        if ($invNo === '') {
            http_response_code(400);
            exit('Missing invoice number.');
        }
        $invoice = query_one(
            "SELECT ai.*
             FROM all_invoices ai
             WHERE ai.invoice_no = ?
               AND (LOWER(ai.customer_name) = LOWER(?) OR " . $ordersMeta['casenoSubSql'] . ")",
            array_merge([$invNo, $custName], $ordersMeta['casenoSubParams'])
        );
        if (!$invoice) {
            http_response_code(404);
            exit('Invoice not found.');
        }
        foreach (build_invoice_pdf_candidates($invoice) as $candUrl) {
            $res = fetch_remote_pdf_info($candUrl, true);
            if ($res['ok']) {
                $dlName = basename((string)parse_url($candUrl, PHP_URL_PATH)) ?: ($invNo . '.pdf');
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_.\-]/', '_', $dlName) . '"');
                header('Cache-Control: private, max-age=300');
                echo $res['body'];
                exit;
            }
        }
        http_response_code(404);
        exit('PDF not found at configured INVOICE_PDF_BASE_PATH or SO_PDF_BASE_PATH.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (is_mis_db_configured()) {
            $shouldSync = !empty($_GET['sync']);
            if (!$shouldSync) {
                $placeholderChk = query_one(
                    "SELECT COUNT(*) AS cnt FROM all_invoices WHERE LOWER(customer_name) = LOWER(?) AND created_by != 'mis_sync'",
                    [$custName]
                );
                $shouldSync = ((int)($placeholderChk['cnt'] ?? 0) > 0);
            }
            if ($shouldSync) {
                try {
                    sync_customer_from_mis(ensure_db(), $oid);
                } catch (Throwable $ignored) {
                    // Keep portal available even if remote MIS DB is temporarily unreachable
                }
            }
            $detChk = query_one("SELECT COUNT(*) AS total_cnt, SUM(CASE WHEN invoice_no LIKE 'INV-%' THEN 1 ELSE 0 END) AS dummy_cnt FROM invoice_details");
            $needDetailsSync = !empty($_GET['sync_items'])
                || ((int)($detChk['dummy_cnt'] ?? 0) > 0)
                || ((int)($detChk['total_cnt'] ?? 0) === 0);
            if ($needDetailsSync) {
                try {
                    sync_invoice_details_from_mis(ensure_db(), $oid);
                } catch (Throwable $ignored) {
                    // Keep portal available even if remote MIS DB is temporarily unreachable
                }
            }
        }

        $allOrders = query_all(
            "SELECT " . $ordersMeta['selectSql'] . "
             FROM all_orders ao
             WHERE " . $ordersMeta['whereSql'] . "
             " . $ordersMeta['orderBySql'],
            $ordersMeta['whereParams']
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
                    COALESCE(NULLIF(ai.due_date, ''), DATE_FORMAT(DATE_ADD(STR_TO_DATE(ai.invoice_date, '%Y-%m-%d'), INTERVAL 15 DAY), '%Y-%m-%d')) AS due_date
             FROM all_invoices ai
             WHERE LOWER(ai.customer_name) = LOWER(?)
                OR " . $ordersMeta['casenoSubSql'] . "
             ORDER BY ai.invoice_date DESC, ai.created_at DESC",
            array_merge([$custName], $ordersMeta['casenoSubParams'])
        );

        $sessions = query_all(
            "SELECT id, org_id, customer_id, ip_address, user_agent, is_active, login_at, last_seen_at
             FROM customer_sessions
             WHERE customer_id = ?
             ORDER BY id DESC LIMIT 30",
            [$uid]
        );

        $auditLogs = query_all(
            "SELECT id, user_id, org_id, module, action, `desc`, ip_address, created_at, created_by
             FROM all_logs
             WHERE org_id = ? AND (user_id = ? OR LOWER(created_by) = LOWER(?))
             ORDER BY id DESC LIMIT 60",
            [$oid, $uid, $custUser]
        );

        $totalBilled = 0.0;
        $totalSubtotalInr = 0.0;
        $totalPaid = 0.0;
        $overdueCount = 0;
        $overdueAmount = 0.0;
        $highestInvVal = 0.0;
        $highestInvNo = '-';
        $invStatusCounts = ['Paid' => 0, 'Unpaid' => 0, 'Overdue' => 0, 'Partially Paid' => 0];
        $invStatusAmounts = ['Paid' => 0.0, 'Unpaid' => 0.0, 'Overdue' => 0.0, 'Partially Paid' => 0.0];
        $agingBuckets = [
            'not_due' => ['label' => 'Not Due Yet', 'count' => 0, 'amount' => 0.0],
            '1_30' => ['label' => '1-30 Days Overdue', 'count' => 0, 'amount' => 0.0],
            '31_60' => ['label' => '31-60 Days Overdue', 'count' => 0, 'amount' => 0.0],
            '61_90' => ['label' => '61-90 Days Overdue', 'count' => 0, 'amount' => 0.0],
            '90_plus' => ['label' => '90+ Days Overdue', 'count' => 0, 'amount' => 0.0],
        ];
        $salesPersonInvMap = [];
        $poInvMap = [];
        $caseInvMap = [];
        $todayYmd = date('Y-m-d');
        $todayTs = strtotime($todayYmd);
        $nowDt = new DateTimeImmutable('first day of this month');
        $currYr = (int)$nowDt->format('Y');
        $currMon = (int)$nowDt->format('n');
        $currFyStart = $currMon >= 4 ? $currYr : ($currYr - 1);

        // YoY: last 5 financial years (oldest -> current FY)
        $yearlyMap = [];
        for ($yOff = 4; $yOff >= 0; $yOff--) {
            $fyS = $currFyStart - $yOff;
            $fyKey = $fyS . '-' . ($fyS + 1);
            $yearlyMap[$fyKey] = ['label' => $fyKey, 'month' => $fyKey, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0];
        }

        // Quarterly: last 2 Financial Years (Q1 Apr-Jun, Q2 Jul-Sep, Q3 Oct-Dec, Q4 Jan-Mar = 8 quarters)
        $quarterlyMap = [];
        for ($fyOff = 1; $fyOff >= 0; $fyOff--) {
            $qFyS = $currFyStart - $fyOff;
            $fyShort = 'FY' . substr((string)$qFyS, -2) . '-' . substr((string)($qFyS + 1), -2);
            for ($qNum = 1; $qNum <= 4; $qNum++) {
                $qKey = $fyShort . ' Q' . $qNum;
                $quarterlyMap[$qKey] = ['label' => $qKey, 'month' => $qKey, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0];
            }
        }

        // Monthly: all 12 months of current Financial Year (Apr -> Mar)
        $monthlyMap = [];
        $fyStartDt = new DateTimeImmutable(sprintf('%04d-04-01', $currFyStart));
        for ($mOff = 0; $mOff < 12; $mOff++) {
            $ym = $fyStartDt->modify("+{$mOff} months")->format('Y-m');
            $monthlyMap[$ym] = ['label' => $ym, 'month' => $ym, 'billed' => 0.0, 'grand' => 0.0, 'paid' => 0.0, 'balance' => 0.0, 'count' => 0];
        }

        $invPoByCase = [];
        $invPoBySo = [];
        foreach ($invoices as &$i) {
            $iPo = trim((string)($i['customer_po_no'] ?? $i['po_no'] ?? ''));
            $iCase = trim((string)($i['caseno'] ?? ''));
            $iSo = trim((string)($i['so_no'] ?? ''));
            if ($iPo !== '' && $iCase !== '' && !isset($invPoByCase[$iCase])) {
                $invPoByCase[$iCase] = $iPo;
            }
            if ($iPo !== '' && $iSo !== '' && !isset($invPoBySo[$iSo])) {
                $invPoBySo[$iSo] = $iPo;
            }
            $exRate = (float)($i['exchange_rate'] ?? 1.0);
            if ($exRate <= 0) {
                $exRate = 1.0;
            }
            $subInr = round((float)($i['invoice_subtotal'] ?? 0) * $exRate, 2);
            $gt = (float)($i['invoice_total'] ?? 0);
            $bal = (float)($i['invoice_balance'] ?? 0);
            $pd = max(0.0, $gt - $bal);
            $totalSubtotalInr += $subInr;
            $totalBilled += $gt;
            $totalPaid += $pd;
            if ($gt > $highestInvVal) {
                $highestInvVal = $gt;
                $highestInvNo = (string)($i['invoice_no'] ?? '-');
            }
            $st = normalize_mis_invoice_status((string)($i['invoice_status'] ?? 'Unpaid'), $gt, $bal);
            $i['invoice_status'] = $st;
            $i['status'] = $st;
            if (!isset($invStatusCounts[$st])) {
                $invStatusCounts[$st] = 0;
                $invStatusAmounts[$st] = 0.0;
            }
            $invStatusCounts[$st]++;
            $invStatusAmounts[$st] += $gt;

            $dueStr = trim((string)($i['due_date'] ?? ''));
            $dueTs = ($dueStr !== '' && !str_starts_with($dueStr, '0000-00-00')) ? strtotime(substr($dueStr, 0, 10)) : false;
            $daysLate = ($bal > 0.01 && $dueTs !== false && $todayTs !== false && $dueTs < $todayTs)
                ? (int)floor(($todayTs - $dueTs) / 86400)
                : 0;
            $i['days_overdue'] = $daysLate;
            if ($st === 'Overdue' || $daysLate > 0) {
                if ($bal > 0.01) {
                    $overdueCount++;
                    $overdueAmount += $bal;
                }
            }
            if ($bal > 0.01) {
                if ($daysLate <= 0) {
                    $bKey = 'not_due';
                } elseif ($daysLate <= 30) {
                    $bKey = '1_30';
                } elseif ($daysLate <= 60) {
                    $bKey = '31_60';
                } elseif ($daysLate <= 90) {
                    $bKey = '61_90';
                } else {
                    $bKey = '90_plus';
                }
                $agingBuckets[$bKey]['count']++;
                $agingBuckets[$bKey]['amount'] += $bal;
            }

            $spClean = trim((string)preg_replace('/\s*\+?\d[\d\s\-]{7,}/', '', (string)preg_replace('/\s*\([^)]*\d+[^)]*\)/', '', (string)($i['sales_person'] ?? ''))));
            if ($spClean === '') {
                $spClean = 'Direct / Unassigned';
            }
            if (!isset($salesPersonInvMap[$spClean])) {
                $salesPersonInvMap[$spClean] = ['label' => $spClean, 'count' => 0, 'subtotal' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
            }
            $salesPersonInvMap[$spClean]['count']++;
            $salesPersonInvMap[$spClean]['subtotal'] += $subInr;
            $salesPersonInvMap[$spClean]['total'] += $gt;
            $salesPersonInvMap[$spClean]['paid'] += $pd;
            $salesPersonInvMap[$spClean]['balance'] += max(0.0, $bal);

            $poKey = $iPo !== '' ? $iPo : 'Without PO';
            if (!isset($poInvMap[$poKey])) {
                $poInvMap[$poKey] = ['label' => $poKey, 'count' => 0, 'subtotal' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
            }
            $poInvMap[$poKey]['count']++;
            $poInvMap[$poKey]['subtotal'] += $subInr;
            $poInvMap[$poKey]['total'] += $gt;
            $poInvMap[$poKey]['paid'] += $pd;
            $poInvMap[$poKey]['balance'] += max(0.0, $bal);

            $caseKey = $iCase !== '' ? $iCase : 'General Case';
            if (!isset($caseInvMap[$caseKey])) {
                $caseInvMap[$caseKey] = ['label' => $caseKey, 'count' => 0, 'subtotal' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
            }
            $caseInvMap[$caseKey]['count']++;
            $caseInvMap[$caseKey]['subtotal'] += $subInr;
            $caseInvMap[$caseKey]['total'] += $gt;
            $caseInvMap[$caseKey]['paid'] += $pd;
            $caseInvMap[$caseKey]['balance'] += max(0.0, $bal);

            $invDate = (string)($i['invoice_date'] ?? date('Y-m-d'));
            $ym = substr($invDate, 0, 7);
            $yrNum = (int)substr($invDate, 0, 4);
            $monNum = max(1, min(12, (int)substr($invDate, 5, 2)));
            $fyStart = $monNum >= 4 ? $yrNum : ($yrNum - 1);
            $fyKey = $fyStart . '-' . ($fyStart + 1);
            $fyQNum = $monNum >= 4 ? (int)ceil(($monNum - 3) / 3) : 4;
            $qKey = 'FY' . substr((string)$fyStart, -2) . '-' . substr((string)($fyStart + 1), -2) . ' Q' . $fyQNum;

            if (isset($monthlyMap[$ym])) {
                $monthlyMap[$ym]['billed'] += $subInr;
                $monthlyMap[$ym]['grand'] += $gt;
                $monthlyMap[$ym]['paid'] += $pd;
                $monthlyMap[$ym]['balance'] += max(0.0, $bal);
                $monthlyMap[$ym]['count']++;
            }
            if (isset($quarterlyMap[$qKey])) {
                $quarterlyMap[$qKey]['billed'] += $subInr;
                $quarterlyMap[$qKey]['grand'] += $gt;
                $quarterlyMap[$qKey]['paid'] += $pd;
                $quarterlyMap[$qKey]['balance'] += max(0.0, $bal);
                $quarterlyMap[$qKey]['count']++;
            }
            if (isset($yearlyMap[$fyKey])) {
                $yearlyMap[$fyKey]['billed'] += $subInr;
                $yearlyMap[$fyKey]['grand'] += $gt;
                $yearlyMap[$fyKey]['paid'] += $pd;
                $yearlyMap[$fyKey]['balance'] += max(0.0, $bal);
                $yearlyMap[$fyKey]['count']++;
            }
        }
        unset($i);
        $salesPersonInvoices = array_values($salesPersonInvMap);
        usort($salesPersonInvoices, fn($a, $b) => $b['total'] <=> $a['total']);
        $poInvoices = array_values($poInvMap);
        usort($poInvoices, fn($a, $b) => $b['total'] <=> $a['total']);
        $caseInvoices = array_values($caseInvMap);
        usort($caseInvoices, fn($a, $b) => $b['total'] <=> $a['total']);
        $invCount = count($invoices);
        $invKpis = [
            'totalCount' => $invCount,
            'totalSubtotalInr' => round($totalSubtotalInr, 2),
            'totalGrandTotal' => round($totalBilled, 2),
            'totalGstAmount' => round(max(0.0, $totalBilled - $totalSubtotalInr), 2),
            'avgInvoiceValue' => $invCount > 0 ? round($totalBilled / $invCount, 2) : 0.0,
            'highestInvoiceValue' => round($highestInvVal, 2),
            'highestInvoiceNo' => $highestInvNo,
            'overdueCount' => $overdueCount,
            'overdueAmount' => round($overdueAmount, 2),
        ];
        $yearlyList = array_values($yearlyMap);
        $yoyGrowthPct = 0.0;
        if (count($yearlyList) >= 2) {
            $prevY = (float)$yearlyList[count($yearlyList) - 2]['billed'];
            $currY = (float)$yearlyList[count($yearlyList) - 1]['billed'];
            $yoyGrowthPct = $prevY > 0 ? round((($currY - $prevY) / $prevY) * 100, 1) : ($currY > 0 ? 100.0 : 0.0);
        }

        $totalOrderQty = 0.0;
        $totalDeliveredQty = 0.0;
        $stageMap = [];
        $itemOrderMap = [];
        $recipientOrderMap = [];
        $ongoingCases = [];
        $completedCasesCount = 0;

        foreach ($allOrders as $c) {
            $rawMs = trim((string)($c['order_status'] ?? $c['stage'] ?? 'Open'));
            $stLow = strtolower(str_replace('_', ' ', $rawMs));
            if (in_array($stLow, ['void', 'cancelled', 'canceled', 'draft'], true)) {
                continue;
            }

            if (trim((string)($c['po_no'] ?? '')) === '') {
                $cSo = trim((string)($c['order_no'] ?? ''));
                $cCase = trim((string)($c['caseno'] ?? ''));
                if ($cSo !== '' && isset($invPoBySo[$cSo])) {
                    $c['po_no'] = $invPoBySo[$cSo];
                } elseif ($cCase !== '' && isset($invPoByCase[$cCase])) {
                    $c['po_no'] = $invPoByCase[$cCase];
                }
            }

            $oq = (float)($c['order_qty'] ?? 0);
            $dq = (float)($c['delivery_qty'] ?? 0);
            $exOrd = (float)($c['exchange_rate'] ?? 1.0);
            if ($exOrd <= 0) {
                $exOrd = 1.0;
            }
            $ev = round((float)($c['expected_value'] ?? 0) * $exOrd, 2);
            $c['expected_value'] = $ev;
            $totalOrderQty += $oq;
            $totalDeliveredQty += $dq;

            if ($stLow === 'open') {
                $ms = 'Open';
            } elseif ($stLow === 'confirmed' || $stLow === 'order confirmed') {
                $ms = 'Confirmed';
            } elseif ($stLow === 'partially invoiced') {
                $ms = 'Partially Invoiced';
            } elseif ($stLow === 'invoiced') {
                $ms = 'Invoiced';
            } elseif ($stLow === 'closed') {
                $ms = 'Closed';
            } else {
                $ms = $rawMs !== '' ? $rawMs : 'Open';
            }

            $isCompleted = in_array($stLow, ['delivered', 'closed', 'invoiced', 'fulfilled', 'completed'], true)
                || ($oq > 0 && $dq >= $oq);
            if ($oq > 0 && $dq >= $oq && !in_array($stLow, ['closed', 'invoiced'], true)) {
                $ms = 'Delivered';
            }

            $c['stage'] = $ms;
            $c['milestone_stage'] = $ms;
            if (!isset($stageMap[$ms])) {
                $stageMap[$ms] = ['stage' => $ms, 'count' => 0, 'value' => 0.0];
            }
            $stageMap[$ms]['count']++;
            $stageMap[$ms]['value'] += $ev;

            $itemKey = trim((string)($c['item_name'] ?: $c['title'] ?: $c['order_no'] ?: 'General Order'));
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

            if ($isCompleted) {
                $completedCasesCount++;
            } else {
                $ongoingCases[] = $c;
            }
        }

        $billedItems = [];
        try {
            $idCols = query_all("SHOW COLUMNS FROM invoice_details");
            if ($idCols) {
                $idColMap = [];
                foreach ($idCols as $colRow) {
                    $f = (string)($colRow['Field'] ?? '');
                    if ($f !== '') {
                        $idColMap[strtolower($f)] = $f;
                    }
                }
                $idPick = static function (array $names) use ($idColMap): string {
                    foreach ($names as $n) {
                        $ln = strtolower($n);
                        if (isset($idColMap[$ln])) {
                            return 'id.`' . $idColMap[$ln] . '`';
                        }
                    }
                    return '';
                };
                $nameCol = $idPick(['item_name', 'item_desc', 'item_code']);
                $codeCol = $idPick(['item_code', 'item_hsn', 'hsn_code']);
                $qtyCol = $idPick(['qty', 'item_qty']);
                $totCol = $idPick(['line_total', 'item_total']);
                $invCol = $idPick(['invoice_no']);
                if ($nameCol !== '' && $invCol !== '') {
                    $labelParts = array_values(array_filter(["NULLIF(TRIM($nameCol), '')", $codeCol !== '' ? "NULLIF(TRIM($codeCol), '')" : '']));
                    $labelExpr = 'COALESCE(' . implode(', ', $labelParts) . ", 'ABPTOne Supply')";
                    $qtyExpr = $qtyCol !== '' ? "COALESCE($qtyCol, 0)" : '1';
                    $totExpr = $totCol !== '' ? "COALESCE($totCol, 0)" : '0';
                    $billedItems = query_all(
                        "SELECT $labelExpr AS label,
                                COUNT(DISTINCT ai.invoice_no) AS orders_count,
                                SUM($qtyExpr) AS order_qty,
                                SUM($totExpr) AS order_value
                         FROM invoice_details id
                         JOIN all_invoices ai ON TRIM(ai.invoice_no) = TRIM($invCol)
                         WHERE LOWER(TRIM(ai.customer_name)) = LOWER(TRIM(?))
                            OR " . $ordersMeta['casenoSubSql'] . "
                         GROUP BY label
                         ORDER BY order_qty DESC, orders_count DESC",
                        array_merge([$custName], $ordersMeta['casenoSubParams'])
                    );
                }
            }
        } catch (Throwable $ignored) {
            $billedItems = [];
        }

        $itemOrderList = array_values($itemOrderMap);
        usort($itemOrderList, static function ($a, $b) {
            $qtyCmp = ($b['order_qty'] ?? 0) <=> ($a['order_qty'] ?? 0);
            if ($qtyCmp !== 0) {
                return $qtyCmp;
            }
            return ($b['orders_count'] ?? 0) <=> ($a['orders_count'] ?? 0);
        });
        $recipientOrderList = array_values($recipientOrderMap);
        usort($recipientOrderList, fn($a, $b) => $b['order_value'] <=> $a['order_value']);

        $balanceDue = max(0.0, $totalBilled - $totalPaid);
        $collectionPct = $totalBilled > 0 ? (int)round(($totalPaid / $totalBilled) * 100) : 100;
        $fulfillmentPct = $totalOrderQty > 0 ? (int)round(($totalDeliveredQty / $totalOrderQty) * 100) : 0;
        $distinctOngoingCases = [];
        foreach ($ongoingCases as $idx => $oc) {
            $ck = trim((string)($oc['caseno'] ?? ''));
            if ($ck === '') {
                $ck = trim((string)($oc['order_no'] ?? '')) ?: ('row_' . $idx);
            }
            $distinctOngoingCases[strtolower($ck)] = true;
        }
        $activeCasesCount = count($distinctOngoingCases);

        $pickValidTime = static function (?string $ts, ?string $fallbackDate): string {
            $t = trim((string)$ts);
            if ($t === '' || str_starts_with($t, '0000-00-00')) {
                $fb = trim((string)$fallbackDate);
                return ($fb !== '' && !str_starts_with($fb, '0000-00-00')) ? substr($fb, 0, 16) : date('Y-m-d H:i');
            }
            return substr($t, 0, 16);
        };

        $latestUpdates = [];
        foreach (array_slice($ongoingCases, 0, 6) as $c) {
            $latestUpdates[] = [
                'time' => $pickValidTime($c['updated_at'] ?? '', $c['order_date'] ?? ''),
                'message' => 'Your Case ' . $c['caseno'] . ' (' . ($c['item_name'] ?: $c['title']) . ') is now at ' . ($c['milestone_stage'] ?? $c['stage']) . ' stage.',
            ];
        }
        foreach (array_slice($invoices, 0, 6) as $inv) {
            $stNorm = normalize_mis_invoice_status((string)$inv['invoice_status'], (float)$inv['invoice_total'], (float)$inv['invoice_balance']);
            $msg = $stNorm === 'Paid'
                ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
                : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['invoice_total']) . ') is ' . $stNorm . ' (Due: ' . (!empty($inv['due_date']) ? fmt_date_abpt((string)$inv['due_date']) : '-') . ').';
            $latestUpdates[] = [
                'time' => $pickValidTime($inv['created_at'] ?? '', $inv['invoice_date'] ?? ''),
                'message' => $msg,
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
                'invKpis' => $invKpis,
                'agingBuckets' => array_values($agingBuckets),
                'salesPersonInvoices' => $salesPersonInvoices,
                'poInvoices' => array_slice($poInvoices, 0, 12),
                'caseInvoices' => array_slice($caseInvoices, 0, 12),
                'orderByItem' => $itemOrderList,
                'orderByRecipient' => $recipientOrderList,
                'orderByBrand' => $billedItems,
                'invoiceItemCounts' => $billedItems,
            ],
            'latestUpdates' => $latestUpdates,
            'ongoingCases' => $ongoingCases,
            'invoices' => $invoices,
            'sessions' => $sessions,
            'auditLogs' => $auditLogs,
            'debugOrderColumns' => $ordersMeta['columns'],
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
                    COALESCE(NULLIF(ai.due_date, ''), DATE_FORMAT(DATE_ADD(STR_TO_DATE(ai.invoice_date, '%Y-%m-%d'), INTERVAL 15 DAY), '%Y-%m-%d')) AS due_date
             FROM all_invoices ai
             WHERE ai.invoice_no = ?
               AND (LOWER(ai.customer_name) = LOWER(?) OR " . $ordersMeta['casenoSubSql'] . ")",
            array_merge([$invNo, $custName], $ordersMeta['casenoSubParams'])
        );
        if (!$invoice) {
            json_err('Invoice not found.', 404);
        }
        $details = query_all('SELECT * FROM invoice_details WHERE invoice_no = ? ORDER BY id ASC', [$invNo]);
        $pdfCandidates = build_invoice_pdf_candidates($invoice);
        $resolvedPdfUrl = $pdfCandidates[0] ?? '';
        $pdfAvailable = false;
        foreach ($pdfCandidates as $candUrl) {
            $chk = fetch_remote_pdf_info($candUrl, false);
            if ($chk['ok']) {
                $resolvedPdfUrl = $candUrl;
                $pdfAvailable = true;
                break;
            }
        }
        log_audit($oid, $uid, $custUser, 'Invoices', 'Viewed Invoice PDF', 'Invoice', $invNo, 'Opened Tax Invoice PDF view');
        json_ok([
            'invoice' => $invoice,
            'details' => $details,
            'pdf_url' => $resolvedPdfUrl,
            'pdf_available' => $pdfAvailable,
            'pdf_proxy_url' => $pdfAvailable ? app_url('/api/customer?pdf=1&invoice_no=' . rawurlencode($invNo)) : '',
            'invoice_pdf_base_path' => INVOICE_PDF_BASE_PATH,
            'so_pdf_base_path' => SO_PDF_BASE_PATH,
        ]);
    }

    if ($action === 'end_session') {
        $sessId = (int)($body['session_id'] ?? 0);
        if ($sessId > 0) {
            exec_run('UPDATE customer_sessions SET is_active = 0 WHERE id = ? AND customer_id = ?', [$sessId, $uid]);
            log_audit($oid, $uid, $custUser, 'Security', 'Ended Session', 'Session', (string)$sessId, 'Revoked session from My Profile');
        }
        json_ok();
    }

    json_err('Unknown customer action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
