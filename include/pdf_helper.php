<?php
/*
 * include/pdf_helper.php — Backend-Only Invoice / SO PDF Fetch & Proxy Streaming
 * Remote PDF base URLs stay strictly on the server and are never sent to the frontend.
 */

define('INVOICE_PDF_BASE_PATH', 'https://www.abptone.com/new3/pdf_files/trading_invoice/');
define('SO_PDF_BASE_PATH', 'https://www.abptone.com/new3/pdf_files/trading_so/');

/**
 * Builds ordered candidate remote PDF URLs (primary: trading_invoice/, fallback: trading_so/).
 * Used in: include/pdf_helper.php (pdf_find_available, pdf_stream_for_invoice)
 */
function pdf_candidates(array $inv)
{
    $urls = array();
    $pairs = array(
        array(INVOICE_PDF_BASE_PATH, trim(isset($inv['invoice_no']) ? (string)$inv['invoice_no'] : '')),
        array(SO_PDF_BASE_PATH, trim(isset($inv['so_no']) ? (string)$inv['so_no'] : '')),
    );
    foreach ($pairs as $pair) {
        $base = rtrim($pair[0], '/') . '/';
        $no = $pair[1];
        if ($no === '') {
            continue;
        }
        $clean = preg_replace('/[^A-Za-z0-9_\-]/', '_', $no);
        if ($clean !== '') {
            $urls[] = $base . rawurlencode($clean . '.pdf');
        }
        if ($no !== $clean) {
            $urls[] = $base . rawurlencode($no . '.pdf');
            $noSlash = str_replace('/', '', $no);
            if ($noSlash !== '' && $noSlash !== $clean) {
                $urls[] = $base . rawurlencode($noSlash . '.pdf');
            }
        }
    }
    return array_values(array_unique($urls));
}

/**
 * Checks (HEAD / byte-range) or downloads (GET) a remote PDF via cURL (or file_get_contents fallback).
 * Used in: include/pdf_helper.php (pdf_find_available, pdf_stream_for_invoice)
 */
function fetch_pdf($url, $withBody = false)
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $withBody ? 10 : 4,
            CURLOPT_NOBODY => !$withBody,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'ABPTOne-Connect/1.0',
        ));
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ct = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);

        if ($code === 200) {
            if ($withBody) {
                if (is_string($body) && strpos($body, '%PDF') === 0) {
                    return array('ok' => true, 'body' => $body);
                }
            } elseif (strpos($ct, 'pdf') !== false || $ct === 'application/octet-stream') {
                return array('ok' => true, 'body' => '');
            }
        }
        if (!$withBody && in_array($code, array(0, 403, 405), true)) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_RANGE => '0-7',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'ABPTOne-Connect/1.0',
            ));
            $chunk = curl_exec($ch);
            $rc = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (in_array($rc, array(200, 206), true) && is_string($chunk) && strpos($chunk, '%PDF') === 0) {
                return array('ok' => true, 'body' => '');
            }
        }
        return array('ok' => false, 'body' => '');
    }
    $data = @file_get_contents($url, false, stream_context_create(array('http' => array('method' => $withBody ? 'GET' : 'HEAD', 'timeout' => $withBody ? 10 : 4))));
    if ($withBody) {
        return (is_string($data) && strpos($data, '%PDF') === 0) ? array('ok' => true, 'body' => $data) : array('ok' => false, 'body' => '');
    }
    $hdr = isset($http_response_header) && is_array($http_response_header) ? implode("\n", $http_response_header) : '';
    return array('ok' => (bool)(preg_match('/^HTTP\/\S+\s+200\b/im', $hdr) && stripos($hdr, 'pdf') !== false), 'body' => '');
}

/**
 * Returns true if any candidate remote PDF exists for the given invoice row.
 * Used in: index_user.php (ajax=invoice_detail)
 */
function pdf_find_available(array $inv)
{
    foreach (pdf_candidates($inv) as $url) {
        $res = fetch_pdf($url, false);
        if (!empty($res['ok'])) {
            return true;
        }
    }
    return false;
}

/**
 * Fetches and streams the invoice PDF inline with PDF headers (or sends 404 "Invoice Not Found").
 * Used in: index_user.php (ajax=invoice_pdf)
 */
function pdf_stream_for_invoice(array $inv)
{
    $invNo = trim(isset($inv['invoice_no']) ? (string)$inv['invoice_no'] : 'invoice');
    foreach (pdf_candidates($inv) as $url) {
        $res = fetch_pdf($url, true);
        if (!empty($res['ok'])) {
            $parsed = parse_url($url, PHP_URL_PATH);
            $baseName = $parsed ? basename((string)$parsed) : ($invNo . '.pdf');
            $fn = preg_replace('/[^A-Za-z0-9_.\-]/', '_', $baseName);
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
