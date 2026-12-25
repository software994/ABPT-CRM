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

function build_customer_profile(array $auRow): ?array
{
    $userId = (int)$auRow['user_id'];
    $orgId = (int)$auRow['org_id'];
    $userName = (string)$auRow['user_name'];

    $contact = query_one(
        'SELECT c.full_name, c.phone, c.account_id, a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit
         FROM contacts c
         JOIN accounts a ON a.id = c.account_id
         WHERE c.org_id = ? AND LOWER(c.email) = LOWER(?)
         LIMIT 1',
        [$orgId, $userName]
    );

    if (!$contact) {
        $acct = query_one('SELECT id AS account_id, acct_code, acct_name, gstin, city, credit_limit, phone FROM accounts WHERE org_id = ? ORDER BY id ASC LIMIT 1', [$orgId]);
        $contact = [
            'full_name' => $userName,
            'phone' => $acct['phone'] ?? '',
            'account_id' => $acct['account_id'] ?? 0,
            'acct_code' => $acct['acct_code'] ?? 'CUST',
            'acct_name' => $acct['acct_name'] ?? $userName,
            'gstin' => $acct['gstin'] ?? '',
            'city' => $acct['city'] ?? '',
            'credit_limit' => $acct['credit_limit'] ?? 0,
        ];
    }

    $prefs = read_ui_prefs_cookie();
    return [
        'id' => $userId,
        'user_id' => $userId,
        'org_id' => $orgId,
        'account_id' => (int)($contact['account_id'] ?? 0),
        'full_name' => (string)($contact['full_name'] ?: $userName),
        'user_name' => $userName,
        'email' => $userName,
        'phone' => (string)($contact['phone'] ?? ''),
        'role' => (string)$auRow['role'],
        'user_status' => (string)$auRow['user_status'],
        'acct_code' => (string)($contact['acct_code'] ?? 'CUST'),
        'acct_name' => (string)($contact['acct_name'] ?? $userName),
        'gstin' => (string)($contact['gstin'] ?? ''),
        'city' => (string)($contact['city'] ?? ''),
        'credit_limit' => $contact['credit_limit'] ?? 0,
        'theme_key' => $prefs['theme_key'] ?? 'cobalt',
        'custom_primary' => $prefs['custom_primary'] ?? '#044c9d',
        'custom_accent' => $prefs['custom_accent'] ?? '#0ca1f6',
        'custom_sidebar' => $prefs['custom_sidebar'] ?? '#02264e',
        'header_layout' => $prefs['header_layout'] ?? 'horizontal',
        'font_scale' => $prefs['font_scale'] ?? 'small',
    ];
}

function get_auth_context(): array
{
    $token = (string)($_COOKIE[SESSION_COOKIE] ?? '');
    if ($token === '') {
        return ['user' => null, 'customer' => null, 'org' => null, 'perms' => [], 'token' => ''];
    }

    $user = query_one(
        "SELECT s.id, s.org_id, s.emp_code, s.full_name, s.email, s.phone, s.role_id, s.branch,
                s.is_active, s.onboarding_done, s.tutorial_done, s.theme_key, s.custom_primary,
                s.custom_accent, s.custom_sidebar, s.header_layout, s.font_scale, s.leads_view_pref,
                s.dismissed_welcome, r.role_key, r.role_name
         FROM staff_sessions ss
         JOIN staff s ON s.id = ss.staff_id
         JOIN roles r ON r.id = s.role_id
         WHERE ss.session_token = ? AND ss.is_active = 1 AND s.is_active = 1
         LIMIT 1",
        [$token]
    );

    if ($user) {
        exec_run('UPDATE staff_sessions SET last_seen_at = NOW() WHERE session_token = ?', [$token]);
        $org = query_one('SELECT * FROM organizations WHERE id = ?', [$user['org_id']]);
        $perms = query_all('SELECT * FROM role_permissions WHERE role_id = ?', [$user['role_id']]);
        return ['user' => $user, 'customer' => null, 'org' => $org, 'perms' => $perms, 'token' => $token];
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
        $org = query_one('SELECT * FROM organizations WHERE id = ?', [$auRow['org_id']]);
        return ['user' => null, 'customer' => $customer, 'org' => $org, 'perms' => [], 'token' => $token];
    }

    return ['user' => null, 'customer' => null, 'org' => null, 'perms' => [], 'token' => ''];
}

function create_session_token(int $orgId, int $staffId): string
{
    $token = bin2hex(random_bytes(24));
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Browser'), 0, 200);
    exec_run(
        'INSERT INTO staff_sessions (org_id, session_token, staff_id, ip_address, user_agent, is_active) VALUES (?, ?, ?, ?, ?, 1)',
        [$orgId, $token, $staffId, $ip, $ua]
    );
    return $token;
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
