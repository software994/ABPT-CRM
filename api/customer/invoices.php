<?php
require_once __DIR__ . '/common/helpers.php';
require_once __DIR__ . '/common/pdf.php';

try {
    $c = require_customer_api();

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['pdf'])) {
        $invNo = trim(isset($_GET['invoice_no']) ? (string)$_GET['invoice_no'] : '');
        $inv = $invNo !== '' ? invoices_find_for_customer($invNo, $c['oid'], $c['name']) : null;
        if (!$inv) {
            http_response_code(404);
            exit('Invoice Not Found');
        }
        pdf_stream_for_invoice($inv);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        json_ok(['invoices' => invoices_list_for_customer($c['oid'], $c['name'], $c['user'])]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = read_json_body();
        if (!isset($body['action']) || $body['action'] !== 'invoice_detail') {
            json_err('Unknown invoice action');
        }
        $invNo = trim(isset($body['invoice_no']) ? (string)$body['invoice_no'] : (isset($body['id']) ? (string)$body['id'] : ''));
        $inv = $invNo !== '' ? invoices_find_for_customer($invNo, $c['oid'], $c['name']) : null;
        if (!$inv) {
            json_err('Invoice not found.', 404);
        }
        $found = pdf_find_available($inv);
        logs_add($c['oid'], $c['uid'], $c['user'], 'Invoices', 'Viewed Invoice PDF', 'Invoice', $invNo, 'Opened Invoice PDF view');
        json_ok([
            'pdf_available' => $found,
            'pdf_proxy_url' => $found ? app_url('/api/customer/invoices?pdf=1&invoice_no=' . rawurlencode($invNo)) : '',
        ]);
    }

    json_err('Method not allowed', 405);
} catch (Exception $e) {
    json_err($e->getMessage(), 500);
}
