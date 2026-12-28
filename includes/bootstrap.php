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

function abpt_gauge_loader_html(string $label = 'Loading...', int $size = 108): string
{
    static $seq = 0;
    $seq++;
    $d = 'abptDialBgSsr_' . $seq;
    $r = 'abptRingGradSsr_' . $seq;
    $g = 'abptGlowSsr_' . $seq;
    $lblHtml = $label !== '' ? '<div class="abpt-loader-label">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div>' : '';
    return '<div class="abpt-inline-loader">'
        . '<svg class="abpt-gauge-loader" style="width:' . $size . 'px;height:' . $size . 'px;" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="status" aria-label="Loading">'
        . '<defs>'
        . '<radialGradient id="' . $d . '" cx="50%" cy="45%" r="55%"><stop offset="0%" stop-color="#0C3D7A"/><stop offset="100%" stop-color="#062B5B"/></radialGradient>'
        . '<linearGradient id="' . $r . '" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#38BDF8"/><stop offset="55%" stop-color="#10B981"/><stop offset="100%" stop-color="#FF6B2B"/></linearGradient>'
        . '<filter id="' . $g . '" x="-25%" y="-25%" width="150%" height="150%"><feGaussianBlur stdDeviation="2.2" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter>'
        . '</defs>'
        . '<circle cx="60" cy="60" r="50" fill="url(#' . $d . ')" stroke="#1E4B85" stroke-width="3"/>'
        . '<circle cx="60" cy="60" r="44" stroke="#38BDF8" stroke-opacity="0.22" stroke-width="1.5"/>'
        . '<g class="abpt-outer-spinner" filter="url(#' . $g . ')"><circle cx="60" cy="60" r="53" stroke="url(#' . $r . ')" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="95 240"/></g>'
        . '<g stroke="#BAE6FD" stroke-linecap="round" opacity="0.85">'
        . '<line x1="25" y1="78" x2="30" y2="75" stroke-width="2"/><line x1="20" y1="60" x2="26" y2="60" stroke-width="2"/>'
        . '<line x1="25" y1="42" x2="30" y2="45" stroke-width="2"/><line x1="39" y1="26" x2="42" y2="31" stroke-width="2"/>'
        . '<line x1="60" y1="20" x2="60" y2="26" stroke-width="2.2" stroke="#38BDF8"/>'
        . '<line x1="81" y1="26" x2="78" y2="31" stroke-width="2"/><line x1="95" y1="42" x2="90" y2="45" stroke-width="2"/>'
        . '<line x1="100" y1="60" x2="94" y2="60" stroke-width="2" stroke="#FF6B2B"/><line x1="95" y1="78" x2="90" y2="75" stroke-width="2" stroke="#FF6B2B"/>'
        . '</g>'
        . '<path d="M 30 78 A 35 35 0 0 1 60 25" stroke="#10B981" stroke-width="2.5" stroke-linecap="round" opacity="0.7"/>'
        . '<path d="M 60 25 A 35 35 0 0 1 90 78" stroke="#FF6B2B" stroke-width="2.5" stroke-linecap="round" opacity="0.8"/>'
        . '<g class="abpt-gauge-needle" filter="url(#' . $g . ')"><polygon points="57.5,62 60,26 62.5,62" fill="#FF6B2B"/><circle cx="60" cy="60" r="4" fill="#FF6B2B"/></g>'
        . '<circle cx="60" cy="60" r="5.5" fill="#E0F2FE" stroke="#062B5B" stroke-width="1.5" class="abpt-core-pulse"/>'
        . '</svg>' . $lblHtml . '</div>';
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
