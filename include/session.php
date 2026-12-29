<?php
/*
 * include/session.php — ONE Centralized Session & Auth Check for the Entire Portal
 * Every page and AJAX endpoint checks login from this single file.
 */

require_once __DIR__ . '/queries.php';

define('SESSION_COOKIE', 'abpt_session');
define('UI_PREFS_COOKIE', 'abpt_ui_prefs');

/**
 * Reads and decodes the abpt_ui_prefs JSON cookie into an array.
 * Used in: include/session.php (build_customer_profile), index_user.php (ajax=preferences)
 */
function read_ui_prefs_cookie()
{
    $raw = isset($_COOKIE[UI_PREFS_COOKIE]) ? (string)$_COOKIE[UI_PREFS_COOKIE] : '';
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : array();
}

/**
 * Writes the abpt_ui_prefs cookie (90-day expiry) and updates $_COOKIE for the current request.
 * Used in: index_user.php (ajax=preferences)
 */
function write_ui_prefs_cookie(array $prefs)
{
    $json = json_encode($prefs);
    $path = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(UI_PREFS_COOKIE, $json, time() + (60 * 60 * 24 * 90), $path, '', false, false);
    $_COOKIE[UI_PREFS_COOKIE] = $json;
}

/**
 * Returns static seller organization metadata (A B Process Technologies / INR).
 * Used in: include/session.php (get_auth_context), chk_login.php
 */
function get_seller_org()
{
    return array(
        'id' => 1,
        'org_code' => 'ABPTOne',
        'company_name' => 'A B Process Technologies',
        'currency' => 'INR',
    );
}

/**
 * Builds the normalized customer profile array from an all_users row and UI preferences cookie.
 * Used in: include/session.php (get_auth_context), chk_login.php
 */
function build_customer_profile(array $row)
{
    $userId = (int)$row['user_id'];
    $orgId = !empty($row['org_id']) ? (int)$row['org_id'] : 1;
    $userName = (string)$row['user_name'];
    $acctName = trim(isset($row['account_name']) ? (string)$row['account_name'] : '');

    if ($acctName === '') {
        $latest = invoices_latest_customer_name();
        $acctName = $latest !== '' ? $latest : $userName;
    }

    $prefs = read_ui_prefs_cookie();
    $layout = (isset($prefs['header_layout']) && $prefs['header_layout'] === 'vertical') ? 'vertical' : 'horizontal';
    return array(
        'user_id' => $userId,
        'org_id' => $orgId,
        'user_name' => $userName,
        'account_name' => $acctName,
        'acct_name' => $acctName,
        'acct_code' => $userName,
        'full_name' => $acctName,
        'role' => (string)$row['role'],
        'user_status' => (string)$row['user_status'],
        'gstin' => '',
        'created_at' => isset($row['created_at']) ? (string)$row['created_at'] : '',
        'header_layout' => $layout,
    );
}

/**
 * Validates the abpt_session cookie against customer_sessions, refreshes last_seen_at, and returns customer/org/token.
 * Used in: index.php, chk_login.php, logout.php, include/session.php (require_login)
 */
function get_auth_context()
{
    $token = isset($_COOKIE[SESSION_COOKIE]) ? (string)$_COOKIE[SESSION_COOKIE] : '';
    if ($token === '') {
        return array('customer' => null, 'org' => get_seller_org(), 'token' => '');
    }
    $row = sessions_find_active_user($token);
    if (!$row) {
        return array('customer' => null, 'org' => get_seller_org(), 'token' => '');
    }
    sessions_touch($token);
    return array('customer' => build_customer_profile($row), 'org' => get_seller_org(), 'token' => $token);
}

/**
 * Central login guard used by index_user.php for BOTH page renders and AJAX JSON calls.
 * When $isAjax is true, returns 401 JSON; otherwise redirects to index.php.
 * Used in: index_user.php
 */
function require_login($isAjax = false)
{
    try {
        $ctx = get_auth_context();
    } catch (Exception $e) {
        if ($isAjax) {
            json_err('Authentication error: ' . $e->getMessage(), 500);
        }
        header('Location: ' . app_url('/index.php'));
        exit;
    }
    if (empty($ctx['customer'])) {
        if ($isAjax) {
            json_err('Customer portal authentication required.', 401);
        }
        header('Location: ' . app_url('/index.php'));
        exit;
    }
    $cust = $ctx['customer'];
    return array(
        'customer' => $cust,
        'org' => $ctx['org'],
        'token' => $ctx['token'],
        'oid' => (int)$cust['org_id'],
        'uid' => (int)$cust['user_id'],
        'name' => (string)(!empty($cust['acct_name']) ? $cust['acct_name'] : $cust['user_name']),
        'user' => (string)$cust['user_name'],
    );
}

/**
 * Sets the HttpOnly abpt_session cookie (14-day expiry) after login.
 * Used in: chk_login.php
 */
function set_session_cookie($token)
{
    $path = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(SESSION_COOKIE, $token, time() + (60 * 60 * 24 * 14), $path, '', false, true);
    $_COOKIE[SESSION_COOKIE] = $token;
}

/**
 * Expires and removes the abpt_session cookie on logout.
 * Used in: logout.php
 */
function clear_session_cookie()
{
    $path = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(SESSION_COOKIE, '', time() - 3600, $path, '', false, true);
    unset($_COOKIE[SESSION_COOKIE]);
}

/**
 * Decodes the JSON request body from php://input into an associative array.
 * Used in: chk_login.php, index_user.php
 */
function read_json_body()
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ? $raw : '{}', true);
    return is_array($data) ? $data : array();
}

/**
 * Sends a JSON success response with ok=true merged into $data.
 * Used in: chk_login.php, logout.php, index_user.php
 */
function json_ok(array $data = array(), $status = 200)
{
    json_out(array_merge(array('ok' => true), $data), $status);
}

/**
 * Sends a JSON error response with ok=false and the given message/status.
 * Used in: chk_login.php, index_user.php, include/session.php (require_login)
 */
function json_err($message, $status = 400)
{
    json_out(array('ok' => false, 'error' => $message), $status);
}

/**
 * Formats a YYYY-MM-DD date string into "dd Mon yyyy" without dashes (returns "-" when empty/zero).
 * Used in: index_user.php (ajax=dashboard)
 */
function fmt_date_abpt($val)
{
    $raw = trim((string)$val);
    if ($raw === '' || $raw === '-' || strpos($raw, '0000-00-00') === 0) {
        return '-';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
        $months = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
        $idx = (int)$m[2] - 1;
        if ($idx >= 0 && $idx < 12) {
            return $m[3] . ' ' . $months[$idx] . ' ' . $m[1];
        }
    }
    return $raw;
}

/**
 * Formats a number as an Indian Rupee string with Indian comma grouping (e.g. ₹1,84,685).
 * Used in: index_user.php (ajax=dashboard)
 */
function inr_fmt($num)
{
    $n = round((float)(isset($num) ? $num : 0));
    $neg = $n < 0;
    $s = (string)abs((int)$n);
    if (strlen($s) > 3) {
        $s = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($s, 0, -3)) . ',' . substr($s, -3);
    }
    return ($neg ? '-' : '') . '₹' . $s;
}
