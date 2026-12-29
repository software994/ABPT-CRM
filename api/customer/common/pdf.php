<?php
declare(strict_types=1);

// Backend-only PDF base paths (never exposed to frontend)
const INVOICE_PDF_BASE_PATH = 'https://www.abptone.com/new3/pdf_files/trading_invoice/';
const SO_PDF_BASE_PATH = 'https://www.abptone.com/new3/pdf_files/trading_so/';

/**
 * Builds ordered candidate remote PDF URLs (primary: trading_invoice/, fallback: trading_so/).
 * Used in: api/customer/common/pdf.php (pdf_find_available, pdf_stream_for_invoice)
 */
function pdf_candidates(array $inv): array
{
    $urls = [];
    $pairs = [
        [INVOICE_PDF_BASE_PATH, trim((string)($inv['invoice_no'] ?? ''))],
        [SO_PDF_BASE_PATH, trim((string)($inv['so_no'] ?? ''))],
    ];
    foreach ($pairs as [$base, $no]) {
        if ($no === '') {
            continue;
        }
        $base = rtrim($base, '/') . '/';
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
 * Used in: api/customer/common/pdf.php (pdf_find_available, pdf_stream_for_invoice)
 */
function fetch_pdf(string $url, bool $withBody = false): array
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

        if ($code === 200 && ($withBody ? (is_string($body) && str_starts_with($body, '%PDF')) : (str_contains($ct, 'pdf') || $ct === 'application/octet-stream'))) {
            return ['ok' => true, 'body' => $withBody ? $body : ''];
        }
        if (!$withBody && in_array($code, [0, 403, 405], true)) {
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
            $rc = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (in_array($rc, [200, 206], true) && is_string($chunk) && str_starts_with($chunk, '%PDF')) {
                return ['ok' => true, 'body' => ''];
            }
        }
        return ['ok' => false, 'body' => ''];
    }
    $data = @file_get_contents($url, false, stream_context_create(['http' => ['method' => $withBody ? 'GET' : 'HEAD', 'timeout' => $withBody ? 10 : 4]]));
    if ($withBody) {
        return (is_string($data) && str_starts_with($data, '%PDF')) ? ['ok' => true, 'body' => $data] : ['ok' => false, 'body' => ''];
    }
    $hdr = isset($http_response_header) && is_array($http_response_header) ? implode("\n", $http_response_header) : '';
    return ['ok' => (bool)(preg_match('/^HTTP\/\S+\s+200\b/im', $hdr) && stripos($hdr, 'pdf') !== false), 'body' => ''];
}

/**
 * Returns true if any candidate remote PDF exists for the given invoice row.
 * Used in: api/customer/invoices.php (POST invoice_detail)
 */
function pdf_find_available(array $inv): bool
{
    foreach (pdf_candidates($inv) as $url) {
        if (fetch_pdf($url, false)['ok']) {
            return true;
        }
    }
    return false;
}

/**
 * Fetches and streams the invoice PDF inline with PDF headers (or sends 404 "Invoice Not Found").
 * Used in: api/customer/invoices.php (GET ?pdf=1&invoice_no=...)
 */
function pdf_stream_for_invoice(array $inv): void
{
    $invNo = trim((string)($inv['invoice_no'] ?? 'invoice'));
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
