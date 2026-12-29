<?php
require_once __DIR__ . '/db/connection.php';

$reqUriRaw = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$reqUri = parse_url($reqUriRaw, PHP_URL_PATH);
if (!$reqUri) {
    $reqUri = '/';
}
$relPath = (APP_BASE !== '' && strpos($reqUri, APP_BASE) === 0) ? substr($reqUri, strlen(APP_BASE)) : $reqUri;
$relPath = '/' . ltrim($relPath, '/');
if ($relPath !== '/' && substr($relPath, -1) === '/') {
    $relPath = rtrim($relPath, '/');
}

if (php_sapi_name() === 'cli-server' && $relPath !== '/' && is_file(__DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $relPath))) {
    return false;
}

// API routes
$apiRoutes = [
    '/api/auth' => '/api/auth.php',
    '/api/preferences' => '/api/preferences.php',
    '/api/customer/dashboard' => '/api/customer/dashboard.php',
    '/api/customer/invoices' => '/api/customer/invoices.php',
    '/api/customer/orders' => '/api/customer/orders.php',
    '/api/customer/analytics' => '/api/customer/analytics.php',
    '/api/customer/profile' => '/api/customer/profile.php',
];
if (isset($apiRoutes[$relPath])) {
    require __DIR__ . $apiRoutes[$relPath];
    exit;
}
if (strpos($relPath, '/api/') === 0) {
    json_out(['ok' => false, 'error' => 'API endpoint not found'], 404);
}

// Root redirect
if ($relPath === '/' || $relPath === '/dashboard') {
    require_once __DIR__ . '/includes/auth.php';
    try {
        $ctx = get_auth_context();
        if (!empty($ctx['customer'])) {
            header('Location: ' . app_url('/customer'));
            exit;
        }
    } catch (Exception $ignored) {
    }
    header('Location: ' . app_url('/login'));
    exit;
}

// Login page
if ($relPath === '/login') {
    require __DIR__ . '/pages/login.php';
    exit;
}

// Customer portal pages (supports /customer?tab=... and /customer/<page>)
$custPages = [
    'overview' => 'dashboard.php',
    'dashboard' => 'dashboard.php',
    'invoices' => 'invoices.php',
    'orders' => 'orders.php',
    'cases' => 'orders.php',
    'analytics' => 'analytics.php',
    'profile' => 'profile.php',
];
if ($relPath === '/customer') {
    $tab = strtolower(trim(isset($_GET['tab']) ? (string)$_GET['tab'] : 'overview'));
    $targetPage = isset($custPages[$tab]) ? $custPages[$tab] : 'dashboard.php';
    require __DIR__ . '/pages/customer/' . $targetPage;
    exit;
}
if (strpos($relPath, '/customer/') === 0) {
    $sub = strtolower(trim(substr($relPath, 10)));
    if (isset($custPages[$sub])) {
        require __DIR__ . '/pages/customer/' . $custPages[$sub];
        exit;
    }
}

http_response_code(404);
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>404 — ABPTOne Connect</title>
  <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>?v=20261228p" />
</head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;">
  <div class="card card-body" style="max-width:420px;text-align:center;">
    <h2 style="margin:0 0 8px;color:var(--ev-blue-700);">Page Not Found</h2>
    <p class="text-muted mb-12">The requested route <code><?= e($relPath) ?></code> does not exist.</p>
    <a href="<?= e(app_url('/login')) ?>" class="jblue-button">Return to ABPTOne Connect</a>
  </div>
</body>
</html>
