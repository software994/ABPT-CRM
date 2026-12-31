<?php
/*
 * chk_login.php — Handles Login and Forgot Password Requests
 * Matches new3/chk_login.php role.
 */

require_once __DIR__ . '/include/session.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonErr('Method not allowed', 405);
    }

    $body = readJsonBody();
    $action = isset($body['action']) ? (string)$body['action'] : 'login';

    if ($action === 'login') {
        $user = trim(isset($body['email']) ? (string)$body['email'] : '');
        $password = isset($body['password']) ? (string)$body['password'] : '';
        if ($user === '' || $password === '') {
            jsonErr('Username / Email and password are required.');
        }
        $portalType = strtolower(trim(isset($body['portal_type']) ? (string)$body['portal_type'] : ''));
        if ($portalType === 'vendor') {
            jsonErr('Invalid credentials.', 401);
        }

        $row = dbOne('*', tbl_users, 'LOWER(user_name) = LOWER(?)', '', array($user));
        if (!$row) {
            jsonErr('Invalid username/email or password.', 401);
        }
        $oid = !empty($row['org_id']) ? (int)$row['org_id'] : 1;
        if (!verifyPassword($password, $row['user_pwd'])) {
            addLog($oid, (int)$row['user_id'], $row['user_name'], 'Auth', 'Failed Login Attempt', 'User', $row['user_name'], 'Invalid password');
            jsonErr('Invalid username/email or password.', 401);
        }
        if (!in_array(strtolower(trim((string)$row['user_status'])), array('active', '1', 'yes', 'enabled'), true)) {
            jsonErr('Customer portal access is disabled.', 403);
        }

        $token = abptRandomHex(24);
        $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
        $ua = substr((string)(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Browser'), 0, 200);
        dbInsert(tbl_sessions, array(
            'org_id'        => $oid,
            'customer_id'   => (int)$row['user_id'],
            'session_token' => $token,
            'ip_address'    => $ip,
            'user_agent'    => $ua,
            'is_active'     => 1,
        ));
        setSessionCookie($token);
        addLog($oid, (int)$row['user_id'], $row['user_name'], 'Auth', 'Customer Login', 'Session', $row['user_name'], 'Signed into ABPTOne Connect');
        $profile = buildCustomerProfile($row);
        jsonOk(array('customer' => $profile, 'user_type' => $profile['user_type']));
    }

    if ($action === 'forgot_password') {
        $ident = trim(isset($body['email']) ? (string)$body['email'] : '');
        if ($ident === '') {
            jsonErr('Please enter your Username or Email.');
        }
        try {
            $row = dbOne('*', tbl_users, 'LOWER(user_name) = LOWER(?)', '', array($ident));
            if ($row) {
                $note = trim(isset($body['note']) ? (string)$body['note'] : '');
                addLog(!empty($row['org_id']) ? (int)$row['org_id'] : 1, (int)$row['user_id'], $row['user_name'], 'Security', 'Password Reset Requested', 'User', $row['user_name'], $note !== '' ? $note : 'Requested from login page');
            }
        } catch (Exception $ignored) {
        }
        jsonOk(array('message' => 'Your password reset request has been logged. Please contact your System Administrator if you need immediate credentials assistance.'));
    }

    jsonErr('Unknown auth action');
} catch (Exception $e) {
    $info = formatDbError($e);
    jsonOut(array('ok' => false, 'error' => $info['message'], 'db_code' => $info['code'], 'db_hint' => $info['hint']), 500);
}
