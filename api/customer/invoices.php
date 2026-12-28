<?php
declare(strict_types=1);

require_once __DIR__ . '/_common.php';

function pdf_candidates(array $inv): array
{
    $urls = [];
    foreach ([[INVOICE_PDF_BASE_PATH, trim((string)($inv['invoice_no'] ?? ''))], [SO_PDF_BASE_PATH, trim((string)($inv['so_no'] ?? ''))]] as [$base, $no]) {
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
