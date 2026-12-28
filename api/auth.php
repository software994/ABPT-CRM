<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $ctx = get_auth_context();
        json_ok(['customer' => $ctx['customer'], 'org' => $ctx['org']]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'login') {
        $user = trim((string)($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($user === '' || $password === '') {
            json_err('Username / Email and password are required.');
        }
        if (strtolower(trim((string)($body['portal_type'] ?? ''))) === 'vendor') {
            json_err('Invalid credentials.', 401);
        }

        $row = users_find_by_username($user);
        if (!$row) {
            json_err('Invalid username/email or password.', 401);
        }
        $oid = (int)($row['org_id'] ?: 1);
        if (!verify_password_abpt($password, $row['user_pwd'])) {
            logs_add($oid, (int)$row['user_id'], $row['user_name'], 'Auth', 'Failed Login Attempt', 'User', $row['user_name'], 'Invalid password');
            json_err('Invalid username/email or password.', 401);
        }
        if (!in_array(strtolower(trim((string)$row['user_status'])), ['active', '1', 'yes', 'enabled'], true)) {
            json_err('Customer portal access is disabled.', 403);
        }

        $token = sessions_create($oid, (int)$row['user_id']);
        set_session_cookie($token);
        logs_add($oid, (int)$row['user_id'], $row['user_name'], 'Auth', 'Customer Login', 'Session', $row['user_name'], 'Signed into ABPTOne Connect');
        json_ok(['customer' => build_customer_profile($row), 'org' => get_seller_org(), 'user_type' => 'customer']);
    }

    if ($action === 'logout') {
        $ctx = get_auth_context();
        if (!empty($ctx['token'])) {
            sessions_end_by_token($ctx['token']);
        }
        if (!empty($ctx['customer'])) {
            $c = $ctx['customer'];
            logs_add((int)$c['org_id'], (int)$c['user_id'], $c['user_name'], 'Auth', 'Customer Logout', 'Session', $c['user_name'], 'Signed out of portal');
        }
        clear_session_cookie();
        json_ok();
    }

    if ($action === 'forgot_password') {
        $ident = trim((string)($body['email'] ?? $body['username'] ?? ''));
        if ($ident === '') {
            json_err('Please enter your Username or Email.');
        }
        try {
            $row = users_find_by_username($ident);
            if ($row) {
                logs_add((int)($row['org_id'] ?: 1), (int)$row['user_id'], $row['user_name'], 'Security', 'Password Reset Requested', 'User', $row['user_name'], trim((string)($body['note'] ?? '')) ?: 'Requested from login page');
            }
        } catch (Throwable $ignored) {
        }
        json_ok(['message' => 'Your password reset request has been logged. Please contact your System Administrator if you need immediate credentials assistance.']);
    }

    if ($action === 'help_chat') {
        $msg = trim((string)($body['message'] ?? ''));
        if ($msg === '') {
            json_err('Please enter a message.');
        }
        try {
            $ctx = get_auth_context();
            $c = $ctx['customer'];
            $actor = $c['user_name'] ?? trim((string)($body['contact'] ?? 'Portal Visitor'));
            logs_add((int)($c['org_id'] ?? 1), isset($c['user_id']) ? (int)$c['user_id'] : null, $actor, 'Help', 'Help Chat Query', 'Support', $actor, $msg);
        } catch (Throwable $ignored) {
        }
        $lc = strtolower($msg);
        if (str_contains($lc, 'password') || str_contains($lc, 'forgot') || str_contains($lc, 'reset')) {
            $reply = 'Use the "Forgot password?" link above Sign In to log a reset request, or contact your System Administrator to issue a new password.';
        } elseif (str_contains($lc, 'vendor')) {
            $reply = 'Vendor partner accounts must be activated by your ABPTOne System Administrator. Switch to the Vendor tab once your credentials are active.';
        } elseif (str_contains($lc, 'invoice') || str_contains($lc, 'case') || str_contains($lc, 'order') || str_contains($lc, 'track')) {
            $reply = 'Open Invoices or Ongoing Orders from the header navigation to search orders, check delivered/ordered qty, and view formatted Tax Invoice PDFs.';
        } else {
            $reply = 'Thanks for reaching out! Your message has been logged. For urgent access or account queries, please contact your System Administrator.';
        }
        json_ok(['reply' => $reply]);
    }

    json_err('Unknown auth action');
} catch (Throwable $e) {
    $info = format_db_error($e);
    json_out(['ok' => false, 'error' => $info['message'], 'db_code' => $info['code'], 'db_hint' => $info['hint']], 500);
}
