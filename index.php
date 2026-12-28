<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$reqUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$relPath = (APP_BASE !== '' && str_starts_with($reqUri, APP_BASE)) ? substr($reqUri, strlen(APP_BASE)) : $reqUri;
$relPath = '/' . ltrim($relPath, '/');
if ($relPath !== '/' && str_ends_with($relPath, '/')) {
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
if (str_starts_with($relPath, '/api/')) {
    json_out(['ok' => false, 'error' => 'API endpoint not found'], 404);
}

// Root redirect
if ($relPath === '/' || $relPath === '/dashboard') {
    require_once __DIR__ . '/includes/auth.php';
    try {
        if (!empty(get_auth_context()['customer'])) {
            header('Location: ' . app_url('/customer'));
            exit;
        }
    } catch (Throwable $ignored) {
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
    $tab = strtolower(trim((string)($_GET['tab'] ?? 'overview')));
    require __DIR__ . '/pages/customer/' . ($custPages[$tab] ?? 'dashboard.php');
    exit;
}
if (str_starts_with($relPath, '/customer/')) {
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
  <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>?v=20261228o" />
</head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;">
  <div class="card card-body" style="max-width:420px;text-align:center;">
    <h2 style="margin:0 0 8px;color:var(--ev-blue-700);">Page Not Found</h2>
    <p class="text-muted mb-12">The requested route <code><?= e($relPath) ?></code> does not exist.</p>
    <a href="<?= e(app_url('/login')) ?>" class="jblue-button">Return to ABPTOne Connect</a>
  </div>
</body>
</html>
