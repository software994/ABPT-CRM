<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $ctx = get_auth_context();
        $roles = query_all('SELECT id, role_key, role_name, description FROM roles ORDER BY id');
        $sc = query_one('SELECT COUNT(*) AS c FROM staff');
        json_ok([
            'user' => $ctx['user'],
            'customer' => $ctx['customer'],
            'org' => $ctx['org'],
            'perms' => $ctx['perms'] ?? [],
            'roles' => $roles,
            'has_accounts' => ((int)($sc['c'] ?? 0)) > 0,
            'db_connected' => true,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'login') {
        $email = trim((string)($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $portalType = strtolower(trim((string)($body['portal_type'] ?? '')));
        if ($email === '' || $password === '') {
            json_err('Email and password are required.');
        }

        if ($portalType === 'vendor') {
            json_err('Invalid credentials.', 401);
        }

        $row = query_one('SELECT * FROM staff WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);
        if ($row) {
            if (!verify_password_abpt($password, $row['password_hash'])) {
                json_err('Invalid email or password.', 401);
            }
            if (!(int)$row['is_active']) {
                json_err('This staff account is deactivated.', 403);
            }

            $token = create_session_token((int)$row['org_id'], (int)$row['id']);
            log_audit((int)$row['org_id'], (int)$row['id'], $row['full_name'], 'Auth', 'Login', 'Staff', $row['emp_code'], 'Signed in');
            notify_org((int)$row['org_id'], $row['full_name'], 'Team Member Online', $row['full_name'] . ' signed in.', 'Connectivity', '/team');

            $user = query_one('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [$row['id']]);
            unset($user['password_hash']);
            $org = query_one('SELECT * FROM organizations WHERE id = ?', [$row['org_id']]);
            set_session_cookie($token);
            json_ok(['user' => $user, 'customer' => null, 'org' => $org, 'user_type' => 'staff']);
        }

        $cust = query_one('SELECT * FROM customer_users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);
        if ($cust) {
            if (!verify_password_abpt($password, $cust['password_hash'])) {
                json_err('Invalid email or password.', 401);
            }
            if (!(int)$cust['is_active']) {
                json_err('Customer portal access is disabled.', 403);
            }

            $token = create_customer_session_token((int)$cust['org_id'], (int)$cust['id']);
            log_audit((int)$cust['org_id'], null, $cust['full_name'], 'CustomerPortal', 'Customer Login', 'Customer', $cust['email']);

            $fullCust = query_one(
                'SELECT cu.*, a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit FROM customer_users cu JOIN accounts a ON a.id = cu.account_id WHERE cu.id = ?',
                [$cust['id']]
            );
            unset($fullCust['password_hash']);
            $org = query_one('SELECT * FROM organizations WHERE id = ?', [$cust['org_id']]);
            set_session_cookie($token);
            json_ok(['user' => null, 'customer' => $fullCust, 'org' => $org, 'user_type' => 'customer']);
        }

        json_err('Invalid email or password.', 401);
    }

    if ($action === 'signup') {
        $mode = (string)($body['org_mode'] ?? 'new');
        $fullName = trim((string)($body['full_name'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        $phone = trim((string)($body['phone'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($fullName === '' || $email === '' || strlen($password) < 6) {
            json_err('Full name, email, and password (min 6 chars) are required.');
        }

        $dupStaff = query_one('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)', [$email]);
        $dupCust = query_one('SELECT id FROM customer_users WHERE LOWER(email) = LOWER(?)', [$email]);
        if ($dupStaff || $dupCust) {
            json_err('An account with this email already exists.');
        }

        $orgId = 0;
        $assignedRoleKey = (string)($body['role_key'] ?? 'SalesPerson');
        $empCode = '';

        if ($mode === 'new') {
            $companyName = trim((string)($body['company_name'] ?? ''));
            if ($companyName === '') {
                json_err('Company Name is required.');
            }
            $staffTotalRow = query_one('SELECT COUNT(*) AS c FROM staff');
            $defaultOrg = query_one("SELECT id FROM organizations WHERE org_code = 'ORG-1001' LIMIT 1");

            if (((int)($staffTotalRow['c'] ?? 0)) === 0 && $defaultOrg) {
                $orgId = (int)$defaultOrg['id'];
                exec_run('UPDATE organizations SET company_name = ? WHERE id = ?', [$companyName, $orgId]);
            } else {
                $orgCode = 'ORG-' . random_int(1000, 9999);
                $res = exec_run(
                    'INSERT INTO organizations (org_code, company_name, location_segments_json) VALUES (?, ?, ?)',
                    [$orgCode, $companyName, '["Zone","Aisle","Rack","Bin"]']
                );
                $orgId = $res['insertId'];
                seed_default_settings($orgId);
            }
            $assignedRoleKey = 'SuperAdmin';
            $empCode = 'SA-' . random_int(100, 999);
        } else {
            $code = strtoupper(trim((string)($body['org_code'] ?? '')));
            $foundOrg = query_one('SELECT id FROM organizations WHERE UPPER(org_code) = ?', [$code]);
            if (!$foundOrg) {
                json_err('Company code not found.');
            }
            $orgId = (int)$foundOrg['id'];
            $empCode = 'EMP-' . random_int(100, 999);
            if ($assignedRoleKey === 'SuperAdmin') {
                $assignedRoleKey = 'Admin';
            }
        }

        $role = query_one('SELECT id FROM roles WHERE role_key = ?', [$assignedRoleKey])
            ?: query_one("SELECT id FROM roles WHERE role_key = 'SuperAdmin'");

        $staffRes = exec_run(
            'INSERT INTO staff (org_id, emp_code, full_name, email, phone, password_hash, role_id, onboarding_done, tutorial_done) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)',
            [$orgId, $empCode, $fullName, $email, $phone, hash_password_abpt($password), $role['id'], $mode === 'join' ? 1 : 0]
        );

        $staffId = $staffRes['insertId'];
        $token = create_session_token($orgId, $staffId);
        log_audit($orgId, $staffId, $fullName, 'Auth', 'Signup', 'Staff', $empCode, "Registered as $assignedRoleKey");
        notify_org($orgId, $fullName, 'New Team Member', "$fullName joined the CRM workspace.", 'Team', '/team');

        $user = query_one('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [$staffId]);
        unset($user['password_hash']);
        $org = query_one('SELECT * FROM organizations WHERE id = ?', [$orgId]);
        set_session_cookie($token);
        json_ok(['user' => $user, 'customer' => null, 'org' => $org]);
    }

    if ($action === 'logout') {
        $ctx = get_auth_context();
        if (!empty($ctx['token'])) {
            exec_run('UPDATE staff_sessions SET is_active = 0 WHERE session_token = ?', [$ctx['token']]);
            exec_run('UPDATE customer_sessions SET is_active = 0 WHERE session_token = ?', [$ctx['token']]);
        }
        if ($ctx['user']) {
            log_audit((int)$ctx['user']['org_id'], (int)$ctx['user']['id'], $ctx['user']['full_name'], 'Auth', 'Logout', 'Staff', $ctx['user']['emp_code'], 'Signed out');
        }
        clear_session_cookie();
        json_ok();
    }

    $ctx = get_auth_context();
    $user = $ctx['user'];
    if (!$user) {
        json_err('Unauthorized', 401);
    }

    if ($action === 'save_onboarding') {
        $orgId = (int)$user['org_id'];
        $segs = [];
        if (is_array($body['location_segments'] ?? null)) {
            foreach ($body['location_segments'] as $s) {
                $t = trim((string)$s);
                if ($t !== '') {
                    $segs[] = $t;
                }
            }
        }
        if (empty($segs)) {
            $segs = ['Zone', 'Aisle', 'Rack', 'Bin'];
        }
        $sep = ($body['location_separator'] ?? '-') === '/' ? '/' : '-';
        $fmt = implode($sep, $segs);

        exec_run(
            'UPDATE organizations SET company_name = ?, gstin = ?, financial_year = ?, currency = ?, warehouse_name = ?, location_format = ?, location_separator = ?, location_segments_json = ? WHERE id = ?',
            [
                trim((string)($body['company_name'] ?? 'Company')),
                trim((string)($body['gstin'] ?? '')),
                trim((string)($body['financial_year'] ?? '2026-2027')),
                trim((string)($body['currency'] ?? 'INR')),
                trim((string)($body['warehouse_name'] ?? 'Main Warehouse')),
                $fmt,
                $sep,
                json_encode($segs),
                $orgId,
            ]
        );

        if (is_array($body['custom_columns'] ?? null)) {
            foreach ($body['custom_columns'] as $idx => $col) {
                $label = trim((string)($col['col_label'] ?? ''));
                $key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');
                if ($label !== '' && $key !== '') {
                    exec_run(
                        'INSERT IGNORE INTO item_custom_columns (org_id, col_key, col_label, col_type, sort_order) VALUES (?, ?, ?, ?, ?)',
                        [$orgId, $key, $label, $col['col_type'] ?? 'text', $idx + 1]
                    );
                }
            }
        }

        exec_run('UPDATE staff SET onboarding_done = 1 WHERE id = ?', [$user['id']]);
        log_audit($orgId, (int)$user['id'], $user['full_name'], 'Onboarding', 'Completed Setup', 'Organization', (string)$orgId, "Location format: $fmt");

        $updatedUser = query_one('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [$user['id']]);
        unset($updatedUser['password_hash']);
        $updatedOrg = query_one('SELECT * FROM organizations WHERE id = ?', [$orgId]);
        json_ok(['user' => $updatedUser, 'org' => $updatedOrg]);
    }

    if ($action === 'finish_tutorial') {
        exec_run('UPDATE staff SET tutorial_done = 1 WHERE id = ?', [$user['id']]);
        log_audit((int)$user['org_id'], (int)$user['id'], $user['full_name'], 'Tutorial', !empty($body['skipped']) ? 'Skipped Tour' : 'Completed Tour', 'Staff', $user['emp_code']);
        json_ok();
    }

    json_err('Unknown auth action');
} catch (Throwable $e) {
    $info = format_db_error($e);
    json_out(['ok' => false, 'error' => $info['message'], 'db_code' => $info['code'], 'db_hint' => $info['hint']], 500);
}
