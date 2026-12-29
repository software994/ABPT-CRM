<?php
require_once __DIR__ . '/tables.php';

/**
 * Inserts an audit log entry into all_logs with client IP and description.
 * Used in: api/auth.php, api/preferences.php, api/customer/invoices.php
 */
function logs_add($orgId, $userId, $actorName, $module, $action, $entityType = '', $entityId = '', $details = '')
{
    $ip = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
    $desc = trim($entityType . ' ' . $entityId);
    if ($details !== '') {
        $desc = $desc !== '' ? ($desc . ' — ' . $details) : $details;
    }
    exec_run(
        'INSERT INTO ' . TBL_LOGS . ' (user_id, org_id, module, action, `desc`, ip_address, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId === null ? null : (int)$userId, (int)$orgId, $module, $action, $desc, $ip, $actorName]
    );
}

/**
 * Lists recent audit log events for a specific customer org/user (default limit 60).
 * Used in: api/customer/profile.php
 */
function logs_list_by_customer($orgId, $userId, $userName, $limit = 60)
{
    return query_all(
        'SELECT id, user_id, org_id, module, action, `desc`, ip_address, created_at, created_by
         FROM ' . TBL_LOGS . '
         WHERE org_id = ? AND (user_id = ? OR LOWER(created_by) = LOWER(?))
         ORDER BY id DESC LIMIT ?',
        [(int)$orgId, (int)$userId, $userName, max(1, (int)$limit)]
    );
}
