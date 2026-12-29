<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db/users.php';
require_once dirname(__DIR__) . '/db/sessions.php';
require_once dirname(__DIR__) . '/db/invoices.php';
require_once dirname(__DIR__) . '/db/logs.php';

const SESSION_COOKIE = 'abpt_session';
const UI_PREFS_COOKIE = 'abpt_ui_prefs';

/**
 * Reads and decodes the abpt_ui_prefs JSON cookie into an array.
 * Used in: includes/auth.php (build_customer_profile), api/preferences.php
 */
function read_ui_prefs_cookie(): array
{
    $decoded = json_decode((string)($_COOKIE[UI_PREFS_COOKIE] ?? ''), true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Writes the abpt_ui_prefs cookie (90-day expiry) and updates $_COOKIE for the current request.
 * Used in: api/preferences.php
 */
function write_ui_prefs_cookie(array $prefs): void
{
    $json = json_encode($prefs);
    setcookie(UI_PREFS_COOKIE, $json, [
        'expires' => time() + (60 * 60 * 24 * 90),
        'path' => APP_BASE !== '' ? APP_BASE . '/' : '/',
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[UI_PREFS_COOKIE] = $json;
}

/**
 * Builds the normalized customer profile array from an all_users row and UI preferences cookie.
 * Used in: includes/auth.php (get_auth_context), api/auth.php (login)
 */
function build_customer_profile(array $row): array
{
    $userId = (int)$row['user_id'];
    $orgId = (int)($row['org_id'] ?: 1);
    $userName = (string)$row['user_name'];
    $acctName = trim((string)($row['account_name'] ?? ''));

    if ($acctName === '') {
        $acctName = invoices_latest_customer_name() ?: $userName;
    }

    $prefs = read_ui_prefs_cookie();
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
        'created_at' => (string)($row['created_at'] ?? ''),
        'header_layout' => ($prefs['header_layout'] ?? 'horizontal') === 'vertical' ? 'vertical' : 'horizontal',
    ];
}

/**
 * Returns static seller organization metadata (A B Process Technologies / INR).
 * Used in: includes/auth.php (get_auth_context), api/auth.php (login)
 */
function get_seller_org(): array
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
function get_auth_context(): array
{
    $token = (string)($_COOKIE[SESSION_COOKIE] ?? '');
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
function set_session_cookie(string $token): void
{
    setcookie(SESSION_COOKIE, $token, [
        'expires' => time() + (60 * 60 * 24 * 14),
        'path' => APP_BASE !== '' ? APP_BASE . '/' : '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[SESSION_COOKIE] = $token;
}

/**
 * Expires and removes the abpt_session cookie on logout.
 * Used in: api/auth.php (logout)
 */
function clear_session_cookie(): void
{
    setcookie(SESSION_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => APP_BASE !== '' ? APP_BASE . '/' : '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[SESSION_COOKIE]);
}

/**
 * Decodes the JSON request body from php://input into an associative array.
 * Used in: api/auth.php, api/preferences.php, api/customer/invoices.php
 */
function read_json_body(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '{}', true);
    return is_array($data) ? $data : [];
}

/**
 * Sends a JSON success response with ok=true merged into $data.
 * Used in: api/auth.php, api/preferences.php, api/customer/dashboard.php, api/customer/invoices.php, api/customer/orders.php, api/customer/analytics.php, api/customer/profile.php
 */
function json_ok(array $data = [], int $status = 200): void
{
    json_out(array_merge(['ok' => true], $data), $status);
}

/**
 * Sends a JSON error response with ok=false and the given message/status.
 * Used in: api/auth.php, api/preferences.php, api/customer/common/helpers.php, api/customer/dashboard.php, api/customer/invoices.php, api/customer/orders.php, api/customer/analytics.php, api/customer/profile.php
 */
function json_err(string $message, int $status = 400): void
{
    json_out(['ok' => false, 'error' => $message], $status);
}
