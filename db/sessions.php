<?php
require_once __DIR__ . '/tables.php';

/**
 * Finds the active customer user record linked to a valid session token.
 * Used in: includes/auth.php (get_auth_context)
 */
function sessions_find_active_user($token)
{
    return query_one(
        'SELECT u.* FROM ' . TBL_SESSIONS . ' cs
         JOIN ' . TBL_USERS . " u ON u.user_id = cs.customer_id
         WHERE cs.session_token = ? AND cs.is_active = 1
           AND LOWER(u.user_status) IN ('active', '1', 'yes', 'enabled')
         LIMIT 1",
        [$token]
    );
}

/**
 * Creates a new active session token in customer_sessions and returns the token string.
 * Used in: api/auth.php (login)
 */
function sessions_create($orgId, $userId)
{
    $token = abpt_random_hex(24);
    $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
    $ua = substr((string)(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Browser'), 0, 200);
    exec_run(
        'INSERT INTO ' . TBL_SESSIONS . ' (org_id, customer_id, session_token, ip_address, user_agent, is_active) VALUES (?, ?, ?, ?, ?, 1)',
        [(int)$orgId, (int)$userId, $token, $ip, $ua]
    );
    return $token;
}

/**
 * Updates last_seen_at to NOW() for an active session token.
 * Used in: includes/auth.php (get_auth_context)
 */
function sessions_touch($token)
{
    exec_run('UPDATE ' . TBL_SESSIONS . ' SET last_seen_at = NOW() WHERE session_token = ?', [$token]);
}

/**
 * Marks a session inactive by its token (logout).
 * Used in: api/auth.php (logout)
 */
function sessions_end_by_token($token)
{
    exec_run('UPDATE ' . TBL_SESSIONS . ' SET is_active = 0 WHERE session_token = ?', [$token]);
}

/**
 * Returns the most recent login sessions for a customer (default limit 30).
 * Used in: api/customer/profile.php
 */
function sessions_list_by_customer($userId, $limit = 30)
{
    return query_all(
        'SELECT id, org_id, customer_id, ip_address, user_agent, is_active, login_at, last_seen_at
         FROM ' . TBL_SESSIONS . ' WHERE customer_id = ? ORDER BY id DESC LIMIT ?',
        [(int)$userId, max(1, (int)$limit)]
    );
}
