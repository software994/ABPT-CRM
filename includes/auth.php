<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db/users.php';
require_once dirname(__DIR__) . '/db/sessions.php';
require_once dirname(__DIR__) . '/db/invoices.php';
require_once dirname(__DIR__) . '/db/logs.php';

const SESSION_COOKIE = 'abpt_session';
const UI_PREFS_COOKIE = 'abpt_ui_prefs';

function read_ui_prefs_cookie(): array
{
    $decoded = json_decode((string)($_COOKIE[UI_PREFS_COOKIE] ?? ''), true);
    return is_array($decoded) ? $decoded : [];
}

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

function build_customer_profile(array $row): array
{
    $userId = (int)$row['user_id'];
    $orgId = (int)($row['org_id'] ?: 1);
    $userName = (string)$row['user_name'];
    $acctName = trim((string)($row['account_name'] ?? ''));

    if ($acctName === '') {
        $latestInv = query_one('SELECT customer_name FROM ' . TBL_INVOICES . ' ORDER BY invoice_date DESC LIMIT 1');
        $acctName = (string)($latestInv['customer_name'] ?? $userName);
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

function get_seller_org(): array
{
    return [
        'id' => 1,
        'org_code' => 'ABPTOne',
        'company_name' => 'A B Process Technologies',
        'currency' => 'INR',
    ];
}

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

function read_json_body(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '{}', true);
    return is_array($data) ? $data : [];
}

function json_ok(array $data = [], int $status = 200): void
{
    json_out(array_merge(['ok' => true], $data), $status);
}

function json_err(string $message, int $status = 400): void
{
    json_out(['ok' => false, 'error' => $message], $status);
}
