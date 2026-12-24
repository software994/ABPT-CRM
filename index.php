<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$reqUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$relPath = $reqUri;
if (APP_BASE !== '' && str_starts_with($relPath, APP_BASE)) {
    $relPath = substr($relPath, strlen(APP_BASE));
}
$relPath = '/' . ltrim($relPath, '/');
if ($relPath !== '/' && str_ends_with($relPath, '/')) {
    $relPath = rtrim($relPath, '/');
}

// Serve static files when running under php -S CLI server
if (php_sapi_name() === 'cli-server') {
    $staticFile = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if ($relPath !== '/' && is_file($staticFile)) {
        return false;
    }
}

// API routes
if (str_starts_with($relPath, '/api/')) {
    $apiName = preg_replace('/[^a-zA-Z0-9_-]/', '', substr($relPath, 5));
    $apiFile = __DIR__ . '/api/' . $apiName . '.php';
    if ($apiName !== '' && is_file($apiFile)) {
        require $apiFile;
        exit;
    }
    json_out(['ok' => false, 'error' => 'API endpoint not found'], 404);
}

// Page routes
$pages = [
    '/' => 'home',
    '/login' => 'login',
    '/onboarding' => 'onboarding',
    '/dashboard' => 'dashboard',
    '/leads' => 'leads',
    '/accounts' => 'accounts',
    '/contacts' => 'contacts',
    '/followups' => 'followups',
    '/quotes' => 'quotes',
    '/invoices' => 'invoices',
    '/items' => 'items',
    '/team' => 'team',
    '/audit-logs' => 'audit-logs',
    '/settings' => 'settings',
    '/customer' => 'customer',
];

$target = $pages[$relPath] ?? null;

if ($target === 'home') {
    require_once __DIR__ . '/includes/auth.php';
    try {
        $ctx = get_auth_context();
        if ($ctx['customer']) {
            header('Location: ' . app_url('/customer'));
            exit;
        }
        if ($ctx['user']) {
            header('Location: ' . app_url(!empty($ctx['user']['onboarding_done']) ? '/dashboard' : '/onboarding'));
            exit;
        }
    } catch (Throwable $e) {
        // Fall through to /login where DB error status is displayed cleanly
    }
    header('Location: ' . app_url('/login'));
    exit;
}

if ($target !== null && is_file(__DIR__ . '/pages/' . $target . '.php')) {
    require __DIR__ . '/pages/' . $target . '.php';
    exit;
}

http_response_code(404);
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>404 — ABPTOne Connect</title>
  <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>" />
</head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;">
  <div class="card card-body" style="max-width:420px;text-align:center;">
    <h2 style="margin:0 0 8px;color:var(--ev-blue-700);">Page Not Found</h2>
    <p class="text-muted mb-12">The requested route <code><?= e($relPath) ?></code> does not exist.</p>
    <a href="<?= e(app_url('/login')) ?>" class="jblue-button">Return to ABPTOne Connect</a>
  </div>
</body>
</html>
