<?php
require_once dirname(__DIR__) . '/db/users.php';
require_once dirname(__DIR__) . '/db/sessions.php';
require_once dirname(__DIR__) . '/db/invoices.php';
require_once dirname(__DIR__) . '/db/logs.php';

define('SESSION_COOKIE', 'abpt_session');
define('UI_PREFS_COOKIE', 'abpt_ui_prefs');

/**
 * Reads and decodes the abpt_ui_prefs JSON cookie into an array.
 * Used in: includes/auth.php (build_customer_profile), api/preferences.php
 */
function read_ui_prefs_cookie()
{
    $raw = isset($_COOKIE[UI_PREFS_COOKIE]) ? (string)$_COOKIE[UI_PREFS_COOKIE] : '';
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Writes the abpt_ui_prefs cookie (90-day expiry) and updates $_COOKIE for the current request.
 * Used in: api/preferences.php
 */
function write_ui_prefs_cookie(array $prefs)
{
    $json = json_encode($prefs);
    $path = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(UI_PREFS_COOKIE, $json, time() + (60 * 60 * 24 * 90), $path, '', false, false);
    $_COOKIE[UI_PREFS_COOKIE] = $json;
}

/**
 * Builds the normalized customer profile array from an all_users row and UI preferences cookie.
 * Used in: includes/auth.php (get_auth_context), api/auth.php (login)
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
    return [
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
    ];
}

/**
 * Returns static seller organization metadata (A B Process Technologies / INR).
 * Used in: includes/auth.php (get_auth_context), api/auth.php (login)
 */
function get_seller_org()
{
    return [
        'id' => 1,
        'org_code' => 'ABPTOne',
        'company_name' => 'A B Process Technologies',
        'currency' => 'INR',
    ];
}

/**
 * Validates the abpt_session cookie against customer_sessions, refreshes last_seen_at, and returns customer/org/token.
 * Used in: index.php, api/auth.php, api/preferences.php, api/customer/common/helpers.php, pages/login.php, pages/customer/components/layout.php
 */
function get_auth_context()
{
    $token = isset($_COOKIE[SESSION_COOKIE]) ? (string)$_COOKIE[SESSION_COOKIE] : '';
    if ($token === '') {
        return ['customer' => null, 'org' => get_seller_org(), 'token' => ''];
    }
    $row = sessions_find_active_user($token);
    if (!$row) {
        return ['customer' => null, 'org' => get_seller_org(), 'token' => ''];
    }
    sessions_touch($token);
    return ['customer' => build_customer_profile($row), 'org' => get_seller_org(), 'token' => $token];
}

/**
 * Sets the HttpOnly abpt_session cookie (14-day expiry) after login.
 * Used in: api/auth.php (login)
 */
function set_session_cookie($token)
{
    $path = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(SESSION_COOKIE, $token, time() + (60 * 60 * 24 * 14), $path, '', false, true);
    $_COOKIE[SESSION_COOKIE] = $token;
}

/**
 * Expires and removes the abpt_session cookie on logout.
 * Used in: api/auth.php (logout)
 */
function clear_session_cookie()
{
    $path = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(SESSION_COOKIE, '', time() - 3600, $path, '', false, true);
    unset($_COOKIE[SESSION_COOKIE]);
}

/**
 * Decodes the JSON request body from php://input into an associative array.
 * Used in: api/auth.php, api/preferences.php, api/customer/invoices.php
 */
function read_json_body()
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ? $raw : '{}', true);
    return is_array($data) ? $data : [];
}

/**
 * Sends a JSON success response with ok=true merged into $data.
 * Used in: api/auth.php, api/preferences.php, api/customer/dashboard.php, api/customer/invoices.php, api/customer/orders.php, api/customer/analytics.php, api/customer/profile.php
 */
function json_ok(array $data = [], $status = 200)
{
    json_out(array_merge(['ok' => true], $data), $status);
}

/**
 * Sends a JSON error response with ok=false and the given message/status.
 * Used in: api/auth.php, api/preferences.php, api/customer/common/helpers.php, api/customer/dashboard.php, api/customer/invoices.php, api/customer/orders.php, api/customer/analytics.php, api/customer/profile.php
 */
function json_err($message, $status = 400)
{
    json_out(['ok' => false, 'error' => $message], $status);
}
