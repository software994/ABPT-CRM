<?php
declare(strict_types=1);

if (!defined('ABPT_BOOTSTRAPPED')) {
    define('ABPT_BOOTSTRAPPED', true);
    date_default_timezone_set('Asia/Kolkata');

    if (!defined('INVOICE_PDF_BASE_PATH')) {
        define('INVOICE_PDF_BASE_PATH', 'https://www.abptone.com/new3/pdf_files/trading_invoice/');
    }
    if (!defined('SO_PDF_BASE_PATH')) {
        define('SO_PDF_BASE_PATH', 'https://www.abptone.com/new3/pdf_files/trading_so/');
    }

    // Load .env from project root if present
    $envPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (is_file($envPath) && is_readable($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                $eqPos = strpos($line, '=');
                if ($eqPos === false) {
                    continue;
                }
                $k = trim(substr($line, 0, $eqPos));
                $v = trim(substr($line, $eqPos + 1));
                if ((strlen($v) >= 2) && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                    $v = substr($v, 1, -1);
                }
                if ($k !== '' && getenv($k) === false) {
                    putenv("$k=$v");
                    $_ENV[$k] = $v;
                }
            }
        }
    }

    // Optional PHP override config (ignored by git)
    $localCfg = __DIR__ . DIRECTORY_SEPARATOR . 'config.local.php';
    if (is_file($localCfg)) {
        require_once $localCfg;
    }

    // Subdirectory-safe APP_BASE (e.g. '/abpt_crm' when deployed in public_html/abpt_crm, or '' at root)
    $projRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appBase = '';
    if ($docRoot !== '' && stripos($projRoot, $docRoot) === 0) {
        $appBase = substr($projRoot, strlen($docRoot));
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (str_ends_with($scriptName, '/index.php')) {
            $appBase = substr($scriptName, 0, -strlen('/index.php'));
        }
    }
    if ($appBase === '/' || $appBase === '.' || $appBase === '\\') {
        $appBase = '';
    }
    define('APP_BASE', rtrim($appBase, '/'));
}

function app_env(string $key, string $default = ''): string
{
    if (defined($key)) {
        return (string)constant($key);
    }
    $v = $_ENV[$key] ?? getenv($key);
    if ($v === false || $v === null || $v === '') {
        return $default;
    }
    return (string)$v;
}

function app_url(string $path = '/'): string
{
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . $path;
    }
    return APP_BASE . $path;
}

function e($val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fmt_date_abpt(?string $val): string
{
    $raw = trim((string)$val);
    if ($raw === '' || $raw === '-' || str_starts_with($raw, '0000-00-00')) {
        return '-';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $idx = (int)$m[2] - 1;
        if ($idx >= 0 && $idx < 12) {
            return $m[3] . ' ' . $months[$idx] . ' ' . $m[1];
        }
    }
    return $raw;
}

function inr_fmt($num): string
{
    $n = round((float)($num ?? 0));
    $neg = $n < 0;
    $s = (string)abs((int)$n);
    if (strlen($s) > 3) {
        $last3 = substr($s, -3);
        $rest = substr($s, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $s = $rest . ',' . $last3;
    }
    return ($neg ? '-' : '') . '₹' . $s;
}
