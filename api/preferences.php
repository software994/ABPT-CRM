<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $ctx = get_auth_context();
    $customer = $ctx['customer'];
    if (!$customer) {
        json_err('Unauthorized', 401);
    }

    $body = read_json_body();
    $prefs = read_ui_prefs_cookie();
    $changed = false;
    foreach (['theme_key', 'custom_primary', 'custom_accent', 'custom_sidebar', 'header_layout', 'font_scale'] as $k) {
        if (array_key_exists($k, $body)) {
            $prefs[$k] = (string)$body[$k];
            $customer[$k] = (string)$body[$k];
            $changed = true;
        }
    }
    if (!$changed) {
        json_err('No preference fields supplied.');
    }

    write_ui_prefs_cookie($prefs);
    if (isset($body['header_layout'])) {
        log_audit((int)$customer['org_id'], (int)$customer['user_id'], $customer['user_name'], 'Preferences', 'Switched Layout', 'UI', (string)$body['header_layout']);
    }
    json_ok(['customer' => $customer]);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
