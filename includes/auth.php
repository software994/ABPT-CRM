<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const SESSION_COOKIE = 'abpt_session';
const UI_PREFS_COOKIE = 'abpt_ui_prefs';

function read_ui_prefs_cookie(): array
{
    $raw = (string)($_COOKIE[UI_PREFS_COOKIE] ?? '');
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function write_ui_prefs_cookie(array $prefs): void
{
    $cookiePath = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(UI_PREFS_COOKIE, json_encode($prefs), [
        'expires' => time() + (60 * 60 * 24 * 90),
        'path' => $cookiePath,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[UI_PREFS_COOKIE] = json_encode($prefs);
}

function resolve_customer_company_name(array $auRow): string
{
    $userName = (string)$auRow['user_name'];
    $accountName = trim((string)($auRow['account_name'] ?? ''));
    if ($accountName !== '') {
        return $accountName;
    }
    $createdBy = trim((string)($auRow['created_by'] ?? ''));

    // If created_by holds a company name (anything other than system/admin/migration) and matches invoices, prefer it
    if ($createdBy !== '' && !in_array(strtolower($createdBy), ['system', 'admin', 'migration', 'seed'], true)) {
        $chk = query_one('SELECT customer_name FROM all_invoices WHERE LOWER(customer_name) = LOWER(?) LIMIT 1', [$createdBy]);
        if ($chk && !empty($chk['customer_name'])) {
            return (string)$chk['customer_name'];
        }
    }

    // Check direct email/username match in invoices
    $directInv = query_one('SELECT customer_name FROM all_invoices WHERE LOWER(customer_name) = LOWER(?) OR LOWER(created_by) = LOWER(?) LIMIT 1', [$userName, $userName]);
    if ($directInv && !empty($directInv['customer_name'])) {
        return (string)$directInv['customer_name'];
    }

    // Single-customer live portal fallback: primary customer in all_invoices
    $anyInv = query_one('SELECT customer_name FROM all_invoices ORDER BY invoice_date DESC LIMIT 1');
    if ($anyInv && !empty($anyInv['customer_name'])) {
        return (string)$anyInv['customer_name'];
    }

    return ($createdBy !== '' && !in_array(strtolower($createdBy), ['system', 'admin', 'migration'], true))
        ? $createdBy
        : $userName;
}

function build_customer_profile(array $auRow): array
{
    $userId = (int)$auRow['user_id'];
    $orgId = (int)($auRow['org_id'] ?: 1);
    $userName = (string)$auRow['user_name'];
    $acctName = resolve_customer_company_name($auRow);
    $prefs = read_ui_prefs_cookie();

    $acctCode = str_contains($userName, '@')
        ? ('ORG-' . str_pad((string)$orgId, 3, '0', STR_PAD_LEFT))
        : $userName;

    return [
        'id' => $userId,
        'user_id' => $userId,
        'org_id' => $orgId,
        'account_id' => $orgId,
        'full_name' => $acctName,
        'user_name' => $userName,
        'account_name' => $acctName,
        'email' => $userName,
        'phone' => '',
        'role' => (string)$auRow['role'],
        'user_status' => (string)$auRow['user_status'],
        'acct_code' => $acctCode,
        'acct_name' => $acctName,
        'gstin' => '',
        'city' => '',
        'created_at' => (string)($auRow['created_at'] ?? ''),
        'theme_key' => $prefs['theme_key'] ?? 'cobalt',
        'custom_primary' => $prefs['custom_primary'] ?? '#044c9d',
        'custom_accent' => $prefs['custom_accent'] ?? '#0ca1f6',
        'custom_sidebar' => $prefs['custom_sidebar'] ?? '#062B5B',
        'header_layout' => $prefs['header_layout'] ?? 'horizontal',
        'font_scale' => $prefs['font_scale'] ?? 'small',
    ];
}

function get_seller_org(): array
{
    return [
        'id' => 1,
        'org_code' => 'ABPTOne',
        'company_name' => 'A B Process Technologies',
        'gstin' => '',
        'financial_year' => '2026-2027',
        'currency' => 'INR',
    ];
}

function get_auth_context(): array
{
    $token = (string)($_COOKIE[SESSION_COOKIE] ?? '');
    if ($token === '') {
        return ['user' => null, 'customer' => null, 'org' => get_seller_org(), 'perms' => [], 'token' => ''];
    }

    $auRow = query_one(
        "SELECT u.*
         FROM customer_sessions cs
         JOIN all_users u ON u.user_id = cs.customer_id
         WHERE cs.session_token = ? AND cs.is_active = 1
           AND LOWER(u.user_status) IN ('active', '1', 'yes', 'enabled')
         LIMIT 1",
        [$token]
    );

    if ($auRow) {
        exec_run('UPDATE customer_sessions SET last_seen_at = NOW() WHERE session_token = ?', [$token]);
        $customer = build_customer_profile($auRow);
        return ['user' => null, 'customer' => $customer, 'org' => get_seller_org(), 'perms' => [], 'token' => $token];
    }

    return ['user' => null, 'customer' => null, 'org' => get_seller_org(), 'perms' => [], 'token' => ''];
}

function create_customer_session_token(int $orgId, int $userId): string
{
    $token = bin2hex(random_bytes(24));
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Browser'), 0, 200);
    exec_run(
        'INSERT INTO customer_sessions (org_id, customer_id, session_token, ip_address, user_agent, is_active) VALUES (?, ?, ?, ?, ?, 1)',
        [$orgId, $userId, $token, $ip, $ua]
    );
    return $token;
}

function set_session_cookie(string $token): void
{
    $cookiePath = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(SESSION_COOKIE, $token, [
        'expires' => time() + (60 * 60 * 24 * 14),
        'path' => $cookiePath,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[SESSION_COOKIE] = $token;
}

function clear_session_cookie(): void
{
    $cookiePath = APP_BASE !== '' ? APP_BASE . '/' : '/';
    setcookie(SESSION_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => $cookiePath,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[SESSION_COOKIE]);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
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
