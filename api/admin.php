<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    $ctx = get_auth_context();
    $user = $ctx['user'];
    $org = $ctx['org'];
    if (!$user) {
        json_err('Unauthorized', 401);
    }

    $oid = (int)$user['org_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $resource = (string)($_GET['resource'] ?? 'team');

        if ($resource === 'notifications') {
            $notifications = query_all('SELECT * FROM notifications WHERE org_id = ? AND (target_staff_id = 0 OR target_staff_id = ?) ORDER BY id DESC LIMIT 30', [$oid, $user['id']]);
            $unread = count(array_filter($notifications, fn($n) => !(int)$n['is_read']));
            json_ok(['notifications' => $notifications, 'unread' => $unread]);
        }

        if ($resource === 'audit') {
            $mod = trim((string)($_GET['module'] ?? ''));
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = 40;
            $offset = ($page - 1) * $limit;
            $where = ['org_id = ?'];
            $args = [$oid];
            if ($mod !== '') {
                $where[] = 'module = ?';
                $args[] = $mod;
            }
            $wSql = implode(' AND ', $where);
            $total = (int)(query_one("SELECT COUNT(*) AS c FROM all_logs WHERE $wSql", $args)['c'] ?? 0);
            $logs = query_all("SELECT id, user_id, org_id, module, action, `desc` AS details, '' AS entity_type, '' AS entity_id, ip_address, created_at, created_by AS staff_name FROM all_logs WHERE $wSql ORDER BY id DESC LIMIT $limit OFFSET $offset", $args);
            json_ok(['logs' => $logs, 'total' => $total, 'page' => $page, 'limit' => $limit]);
        }

        if ($resource === 'settings') {
            $settings = query_all('SELECT * FROM module_settings WHERE org_id = ? ORDER BY module_key, id', [$oid]);
            json_ok(['org' => $org, 'settings' => $settings]);
        }

        $staff = query_all(
            'SELECT s.id, s.emp_code, s.full_name, s.email, s.phone, s.branch, s.is_active, s.onboarding_done, r.role_key, r.role_name
             FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.org_id = ? ORDER BY s.id ASC',
            [$oid]
        );
        $roles = query_all('SELECT * FROM roles ORDER BY id ASC');
        foreach ($roles as &$r) {
            $r['permissions'] = query_all('SELECT * FROM role_permissions WHERE role_id = ? ORDER BY module_key', [$r['id']]);
        }
        unset($r);

        $sessions = query_all(
            'SELECT ss.*, s.full_name, s.emp_code, r.role_name FROM staff_sessions ss JOIN staff s ON s.id = ss.staff_id JOIN roles r ON r.id = s.role_id WHERE ss.org_id = ? ORDER BY ss.id DESC LIMIT 40',
            [$oid]
        );
        json_ok(['org' => $org, 'staff' => $staff, 'roles' => $roles, 'sessions' => $sessions]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'staff_save') {
        $fullName = trim((string)($body['full_name'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        if ($fullName === '' || $email === '') {
            json_err('Full name and email are required.');
        }
        $dup = query_one('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)', [$email]);
        if ($dup) {
            json_err('Email is already registered.');
        }
        $roleId = (int)($body['role_id'] ?? 5);
        $empCode = 'EMP-' . random_int(100, 899);
        exec_run(
            'INSERT INTO staff (org_id, emp_code, full_name, email, phone, password_hash, role_id, onboarding_done, tutorial_done) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)',
            [$oid, $empCode, $fullName, $email, (string)($body['phone'] ?? ''), hash_password_abpt((string)($body['password'] ?: 'Demo@123')), $roleId]
        );
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Admin', 'Added Staff Member', 'Staff', $empCode, $email);
        json_ok(['emp_code' => $empCode]);
    }

    if ($action === 'permission_toggle') {
        $permId = (int)($body['perm_id'] ?? 0);
        $field = (string)($body['field'] ?? '');
        $allowed = ['can_view', 'can_create', 'can_edit', 'can_approve', 'can_delete'];
        if (!in_array($field, $allowed, true)) {
            json_err('Invalid permission field.');
        }
        exec_run("UPDATE role_permissions SET $field = IF($field = 1, 0, 1) WHERE id = ?", [$permId]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'RBAC', "Toggled $field", 'RolePermission', (string)$permId);
        json_ok();
    }

    if ($action === 'session_revoke') {
        $sid = (int)($body['session_id'] ?? 0);
        exec_run('UPDATE staff_sessions SET is_active = 0 WHERE id = ? AND org_id = ?', [$sid, $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Security', 'Revoked Session', 'Session', (string)$sid);
        json_ok();
    }

    if ($action === 'settings_save') {
        if (is_array($body['org'] ?? null)) {
            $o = $body['org'];
            exec_run(
                'UPDATE organizations SET company_name = ?, gstin = ?, financial_year = ?, currency = ?, warehouse_name = ? WHERE id = ?',
                [$o['company_name'] ?? 'Company', $o['gstin'] ?? '', $o['financial_year'] ?? '2026-2027', $o['currency'] ?? 'INR', $o['warehouse_name'] ?? 'Main Warehouse', $oid]
            );
        }
        if (is_array($body['settings'] ?? null)) {
            foreach ($body['settings'] as $s) {
                exec_run('UPDATE module_settings SET setting_value = ? WHERE id = ? AND org_id = ?', [(string)($s['value'] ?? ''), (int)$s['id'], $oid]);
            }
        }
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Settings', 'Saved Module Settings', 'Organization', (string)$oid);
        json_ok(['org' => query_one('SELECT * FROM organizations WHERE id = ?', [$oid])]);
    }

    if ($action === 'notifications_read') {
        $id = (int)($body['id'] ?? 0);
        if ($id > 0) {
            exec_run('UPDATE notifications SET is_read = 1 WHERE id = ? AND org_id = ?', [$id, $oid]);
        } else {
            exec_run('UPDATE notifications SET is_read = 1 WHERE org_id = ? AND (target_staff_id = 0 OR target_staff_id = ?)', [$oid, $user['id']]);
        }
        json_ok();
    }

    if ($action === 'notifications_broadcast') {
        $msg = trim((string)($body['message'] ?? ''));
        if ($msg === '') {
            json_err('Message is required.');
        }
        notify_org($oid, $user['full_name'], 'Message from ' . $user['full_name'], $msg, 'Team', '/dashboard');
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Connectivity', 'Broadcasted Team Notice', 'Notification', (string)$oid, $msg);
        json_ok();
    }

    json_err('Unknown admin action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
