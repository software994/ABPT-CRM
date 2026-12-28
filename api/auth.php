<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $ctx = get_auth_context();
        json_ok([
            'customer' => $ctx['customer'],
            'org' => $ctx['org'],
            'db_connected' => true,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'login') {
        $email = trim((string)($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $portalType = strtolower(trim((string)($body['portal_type'] ?? '')));
        if ($email === '' || $password === '') {
            json_err('Username / Email and password are required.');
        }

        if ($portalType === 'vendor') {
            json_err('Invalid credentials.', 401);
        }

        $cust = query_one("SELECT * FROM all_users WHERE LOWER(user_name) = LOWER(?) LIMIT 1", [$email]);
        if ($cust) {
            if (!verify_password_abpt($password, $cust['user_pwd'])) {
                log_audit((int)($cust['org_id'] ?: 1), (int)$cust['user_id'], $cust['user_name'], 'Auth', 'Failed Login Attempt', 'User', $cust['user_name'], 'Invalid password');
                json_err('Invalid username/email or password.', 401);
            }
            if (!in_array(strtolower(trim((string)$cust['user_status'])), ['active', '1', 'yes', 'enabled'], true)) {
                json_err('Customer portal access is disabled.', 403);
            }

            $oid = (int)($cust['org_id'] ?: 1);
            $token = create_customer_session_token($oid, (int)$cust['user_id']);
            $fullCust = build_customer_profile($cust);
            log_audit($oid, (int)$cust['user_id'], $cust['user_name'], 'Auth', 'Customer Login', 'Session', $cust['user_name'], 'Signed into ABPTOne Connect');

            set_session_cookie($token);
            json_ok(['customer' => $fullCust, 'org' => get_seller_org(), 'user_type' => 'customer']);
        }

        json_err('Invalid username/email or password.', 401);
    }

    if ($action === 'logout') {
        $ctx = get_auth_context();
        if (!empty($ctx['token'])) {
            exec_run('UPDATE customer_sessions SET is_active = 0 WHERE session_token = ?', [$ctx['token']]);
        }
        if (!empty($ctx['customer'])) {
            $c = $ctx['customer'];
            log_audit((int)$c['org_id'], (int)$c['user_id'], $c['user_name'], 'Auth', 'Customer Logout', 'Session', $c['user_name'], 'Signed out of portal');
        }
        clear_session_cookie();
        json_ok();
    }

    if ($action === 'forgot_password') {
        $ident = trim((string)($body['email'] ?? $body['username'] ?? ''));
        $note = trim((string)($body['note'] ?? ''));
        if ($ident === '') {
            json_err('Please enter your Username or Email.');
        }

        try {
            $rowC = query_one('SELECT user_id, org_id, user_name FROM all_users WHERE LOWER(user_name) = LOWER(?) LIMIT 1', [$ident]);
            if ($rowC) {
                log_audit((int)($rowC['org_id'] ?: 1), (int)$rowC['user_id'], $rowC['user_name'], 'Security', 'Password Reset Requested', 'User', $rowC['user_name'], $note ?: 'Requested from login page');
            }
        } catch (Throwable $ignored) {
            // Do not leak user existence on public endpoint
        }

        json_ok([
            'message' => 'Your password reset request has been logged. Please contact your System Administrator if you need immediate credentials assistance.',
        ]);
    }

    if ($action === 'help_chat') {
        $msg = trim((string)($body['message'] ?? ''));
        $contact = trim((string)($body['contact'] ?? 'Portal Visitor'));
        if ($msg === '') {
            json_err('Please enter a message.');
        }

        try {
            $ctx = get_auth_context();
            $uid = !empty($ctx['customer']['user_id']) ? (int)$ctx['customer']['user_id'] : null;
            $oid = !empty($ctx['customer']['org_id']) ? (int)$ctx['customer']['org_id'] : 1;
            $actor = !empty($ctx['customer']['user_name']) ? $ctx['customer']['user_name'] : $contact;
            log_audit($oid, $uid, $actor, 'Help', 'Help Chat Query', 'Support', $actor, $msg);
        } catch (Throwable $ignored) {
        }

        $lc = strtolower($msg);
        if (str_contains($lc, 'password') || str_contains($lc, 'forgot') || str_contains($lc, 'reset')) {
            $reply = 'Use the "Forgot password?" link above Sign In to log a reset request, or contact your System Administrator to issue a new password.';
        } elseif (str_contains($lc, 'vendor')) {
            $reply = 'Vendor partner accounts must be activated by your ABPTOne System Administrator. Switch to the Vendor tab once your credentials are active.';
        } elseif (str_contains($lc, 'invoice') || str_contains($lc, 'case') || str_contains($lc, 'order') || str_contains($lc, 'track')) {
            $reply = 'Open Invoices or Ongoing Orders from the header navigation to search orders, check delivered/ordered qty, and download formatted Tax Invoice PDFs.';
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
