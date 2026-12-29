<?php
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
    if (!isset($body['header_layout'])) {
        json_err('No preference fields supplied.');
    }

    $layout = $body['header_layout'] === 'vertical' ? 'vertical' : 'horizontal';
    $prefs = read_ui_prefs_cookie();
    $prefs['header_layout'] = $layout;
    write_ui_prefs_cookie($prefs);

    $customer['header_layout'] = $layout;
    logs_add((int)$customer['org_id'], (int)$customer['user_id'], $customer['user_name'], 'Preferences', 'Switched Layout', 'UI', $layout);
    json_ok(['customer' => $customer]);
} catch (Exception $e) {
    json_err($e->getMessage(), 500);
}
