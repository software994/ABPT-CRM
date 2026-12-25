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
        json_ok(['customer' => $customer]);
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
