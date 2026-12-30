<?php
/*
 * chk_login.php — Handles Login, Forgot Password, and Help Chat Requests
 * Matches new3/chk_login.php role.
 */

require_once __DIR__ . '/include/session.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = isset($body['action']) ? (string)$body['action'] : 'login';

    if ($action === 'login') {
        $user = trim(isset($body['email']) ? (string)$body['email'] : '');
        $password = isset($body['password']) ? (string)$body['password'] : '';
        if ($user === '' || $password === '') {
            json_err('Username / Email and password are required.');
        }
        $portalType = strtolower(trim(isset($body['portal_type']) ? (string)$body['portal_type'] : ''));
        if ($portalType === 'vendor') {
            json_err('Invalid credentials.', 401);
        }

        $row = db_one('*', tbl_users, 'LOWER(user_name) = LOWER(?)', '', array($user));
        if (!$row) {
            json_err('Invalid username/email or password.', 401);
        }
        $oid = !empty($row['org_id']) ? (int)$row['org_id'] : 1;
        if (!verify_password_abpt($password, $row['user_pwd'])) {
            logs_add($oid, (int)$row['user_id'], $row['user_name'], 'Auth', 'Failed Login Attempt', 'User', $row['user_name'], 'Invalid password');
            json_err('Invalid username/email or password.', 401);
        }
        if (!in_array(strtolower(trim((string)$row['user_status'])), array('active', '1', 'yes', 'enabled'), true)) {
            json_err('Customer portal access is disabled.', 403);
        }

        $token = abpt_random_hex(24);
        $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
        $ua = substr((string)(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Browser'), 0, 200);
        db_insert(tbl_sessions, array(
            'org_id'        => $oid,
            'customer_id'   => (int)$row['user_id'],
            'session_token' => $token,
            'ip_address'    => $ip,
            'user_agent'    => $ua,
            'is_active'     => 1,
        ));
        set_session_cookie($token);
        logs_add($oid, (int)$row['user_id'], $row['user_name'], 'Auth', 'Customer Login', 'Session', $row['user_name'], 'Signed into ABPTOne Connect');
        $profile = build_customer_profile($row);
        json_ok(array('customer' => $profile, 'user_type' => $profile['user_type']));
    }

    if ($action === 'forgot_password') {
        $ident = trim(isset($body['email']) ? (string)$body['email'] : '');
        if ($ident === '') {
            json_err('Please enter your Username or Email.');
        }
        try {
            $row = db_one('*', tbl_users, 'LOWER(user_name) = LOWER(?)', '', array($ident));
            if ($row) {
                $note = trim(isset($body['note']) ? (string)$body['note'] : '');
                logs_add(!empty($row['org_id']) ? (int)$row['org_id'] : 1, (int)$row['user_id'], $row['user_name'], 'Security', 'Password Reset Requested', 'User', $row['user_name'], $note !== '' ? $note : 'Requested from login page');
            }
        } catch (Exception $ignored) {
        }
        json_ok(array('message' => 'Your password reset request has been logged. Please contact your System Administrator if you need immediate credentials assistance.'));
    }

    json_err('Unknown auth action');
} catch (Exception $e) {
    $info = format_db_error($e);
    json_out(array('ok' => false, 'error' => $info['message'], 'db_code' => $info['code'], 'db_hint' => $info['hint']), 500);
}
