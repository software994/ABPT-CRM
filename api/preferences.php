<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $ctx = get_auth_context();
    $user = $ctx['user'];
    $customer = $ctx['customer'];
    if (!$user && !$customer) {
        json_err('Unauthorized', 401);
    }

    $body = read_json_body();

    if ($customer) {
        $fields = [];
        $vals = [];
        foreach (['theme_key', 'custom_primary', 'custom_accent', 'custom_sidebar', 'header_layout', 'font_scale'] as $k) {
            if (array_key_exists($k, $body)) {
                $fields[] = "$k = ?";
                $vals[] = (string)$body[$k];
            }
        }
        if (empty($fields)) {
            json_err('No preference fields supplied.');
        }
        $vals[] = $customer['id'];
        exec_run('UPDATE customer_users SET ' . implode(', ', $fields) . ' WHERE id = ?', $vals);
        $updatedCust = query_one(
            'SELECT cu.*, a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit FROM customer_users cu JOIN accounts a ON a.id = cu.account_id WHERE cu.id = ?',
            [$customer['id']]
        );
        unset($updatedCust['password_hash']);
        json_ok(['customer' => $updatedCust]);
    }

    $fields = [];
    $vals = [];
    foreach (['theme_key', 'custom_primary', 'custom_accent', 'custom_sidebar', 'header_layout', 'font_scale', 'leads_view_pref'] as $k) {
        if (array_key_exists($k, $body)) {
            $fields[] = "$k = ?";
            $vals[] = (string)$body[$k];
        }
    }
    if (array_key_exists('dismissed_welcome', $body)) {
        $fields[] = 'dismissed_welcome = ?';
        $vals[] = !empty($body['dismissed_welcome']) ? 1 : 0;
    }

    if (empty($fields)) {
        json_err('No preference fields supplied.');
    }
    $vals[] = $user['id'];
    exec_run('UPDATE staff SET ' . implode(', ', $fields) . ' WHERE id = ?', $vals);
    log_audit((int)$user['org_id'], (int)$user['id'], $user['full_name'], 'Preferences', 'Updated UI Preferences', 'Staff', $user['emp_code']);

    $updatedUser = query_one('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [$user['id']]);
    unset($updatedUser['password_hash']);
    json_ok(['user' => $updatedUser]);
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
