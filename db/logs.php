<?php
declare(strict_types=1);

require_once __DIR__ . '/tables.php';

function logs_add(int $orgId, ?int $userId, string $actorName, string $module, string $action, string $entityType = '', string $entityId = '', string $details = ''): void
{
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $desc = trim($entityType . ' ' . $entityId);
    if ($details !== '') {
        $desc = $desc !== '' ? ($desc . ' — ' . $details) : $details;
    }
    exec_run(
        'INSERT INTO ' . TBL_LOGS . ' (user_id, org_id, module, action, `desc`, ip_address, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId, $orgId, $module, $action, $desc, $ip, $actorName]
    );
}

function logs_list_by_customer(int $orgId, int $userId, string $userName, int $limit = 60): array
{
    return query_all(
        'SELECT id, user_id, org_id, module, action, `desc`, ip_address, created_at, created_by
         FROM ' . TBL_LOGS . '
         WHERE org_id = ? AND (user_id = ? OR LOWER(created_by) = LOWER(?))
         ORDER BY id DESC LIMIT ?',
        [$orgId, $userId, $userName, max(1, $limit)]
    );
}
