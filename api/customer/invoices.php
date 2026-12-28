<?php
declare(strict_types=1);

require_once __DIR__ . '/common/helpers.php';
require_once __DIR__ . '/common/pdf.php';

try {
    $c = require_customer_api();

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['pdf'])) {
        $invNo = trim((string)($_GET['invoice_no'] ?? ''));
        $inv = $invNo !== '' ? invoices_find_for_customer($invNo, $c['oid'], $c['name']) : null;
        if (!$inv) {
            http_response_code(404);
            exit('Invoice not found.');
        }
        foreach (pdf_candidates($inv) as $url) {
            $res = fetch_pdf($url, true);
            if ($res['ok']) {
                $fn = preg_replace('/[^A-Za-z0-9_.\-]/', '_', basename((string)parse_url($url, PHP_URL_PATH)) ?: ($invNo . '.pdf'));
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="' . $fn . '"');
                header('Cache-Control: private, max-age=300');
                echo $res['body'];
                exit;
            }
        }
        http_response_code(404);
        exit('Invoice Not Found');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        json_ok(['invoices' => invoices_list_for_customer($c['oid'], $c['name'], $c['user'])]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = read_json_body();
        if (($body['action'] ?? '') !== 'invoice_detail') {
            json_err('Unknown invoice action');
        }
        $invNo = trim((string)($body['invoice_no'] ?? $body['id'] ?? ''));
        $inv = $invNo !== '' ? invoices_find_for_customer($invNo, $c['oid'], $c['name']) : null;
        if (!$inv) {
            json_err('Invoice not found.', 404);
        }
        $cands = pdf_candidates($inv);
        $pdfUrl = $cands[0] ?? '';
        $found = false;
        foreach ($cands as $cand) {
            if (fetch_pdf($cand, false)['ok']) {
                $pdfUrl = $cand;
                $found = true;
                break;
            }
        }
        logs_add($c['oid'], $c['uid'], $c['user'], 'Invoices', 'Viewed Invoice PDF', 'Invoice', $invNo, 'Opened Invoice PDF view');
        json_ok([
            'invoice' => $inv,
            'pdf_url' => $pdfUrl,
            'pdf_available' => $found,
            'pdf_proxy_url' => $found ? app_url('/api/customer/invoices?pdf=1&invoice_no=' . rawurlencode($invNo)) : '',
        ]);
    }

    json_err('Method not allowed', 405);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
