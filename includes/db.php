<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function resolve_db_config(): array
{
    $rawUrl = app_env('DATABASE_URL', app_env('MYSQL_URL', ''));
    if ($rawUrl !== '') {
        $p = parse_url($rawUrl);
        if (is_array($p) && !empty($p['host'])) {
            $ssl = false;
            if (!empty($p['query'])) {
                parse_str($p['query'], $q);
                $sslVal = $q['ssl-mode'] ?? $q['ssl'] ?? '';
                $ssl = in_array(strtolower((string)$sslVal), ['true', '1', 'required'], true);
            }
            return [
                'host' => (string)$p['host'],
                'port' => (int)($p['port'] ?? 3306),
                'database' => isset($p['path']) ? ltrim((string)$p['path'], '/') : 'rahulrsk_abptone',
                'user' => urldecode((string)($p['user'] ?? '')),
                'password' => urldecode((string)($p['pass'] ?? '')),
                'sslEnabled' => $ssl || in_array(strtolower(app_env('DB_SSL')), ['true', '1'], true),
                'source' => 'DATABASE_URL',
            ];
        }
    }

    return [
        'host' => app_env('DB_HOST', app_env('MYSQL_HOST', 'localhost')),
        'port' => (int)app_env('DB_PORT', app_env('MYSQL_PORT', '3306')),
        'database' => app_env('DB_NAME', app_env('MYSQL_DATABASE', 'rahulrsk_abptone')),
        'user' => app_env('DB_USER', app_env('MYSQL_USER', '')),
        'password' => app_env('DB_PASS', app_env('DB_PASSWORD', app_env('MYSQL_PASSWORD', ''))),
        'sslEnabled' => in_array(strtolower(app_env('DB_SSL', 'false')), ['true', '1'], true),
        'source' => app_env('DB_HOST') !== '' ? 'DB_ENV' : 'DEFAULT',
    ];
}

function get_db_config_summary(): array
{
    $cfg = resolve_db_config();
    return [
        'host' => $cfg['host'],
        'port' => $cfg['port'],
        'database' => $cfg['database'],
        'userConfigured' => $cfg['user'] !== '',
        'passwordConfigured' => $cfg['password'] !== '',
        'sslEnabled' => $cfg['sslEnabled'],
        'source' => $cfg['source'],
        'configured' => ($cfg['host'] !== '' && $cfg['database'] !== '' && $cfg['user'] !== ''),
    ];
}

function format_db_error(Throwable $e): array
{
    $msg = $e->getMessage();
    $code = (string)$e->getCode();
    $hint = 'Verify DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS in .env or includes/config.local.php.';

    if (stripos($msg, 'timed out') !== false || stripos($msg, '2002') !== false) {
        $hint = 'Unable to reach MySQL host/port. On cPanel hosting, set DB_HOST=localhost in .env.';
    } elseif (stripos($msg, '1045') !== false || stripos($msg, 'Access denied') !== false) {
        $hint = 'Invalid MySQL username/password or user lacks ALL PRIVILEGES on the database in cPanel -> MySQL Databases.';
    } elseif (stripos($msg, '1049') !== false || stripos($msg, 'Unknown database') !== false) {
        $hint = 'Database does not exist. Verify DB_NAME matches the exact cPanel database name (e.g. rahulrsk_abptone).';
    }

    return ['code' => $code ?: 'DB_ERROR', 'message' => $msg, 'hint' => $hint];
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = resolve_db_config();
    if ($cfg['user'] === '') {
        throw new RuntimeException('MySQL credentials are not configured (missing DB_USER in .env).');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $cfg['host'],
        $cfg['port'],
        $cfg['database']
    );

    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::ATTR_TIMEOUT => 10,
        PDO::MYSQL_ATTR_FOUND_ROWS => true,
    ];

    $pdo = new PDO($dsn, $cfg['user'], $cfg['password'], $opts);
    return $pdo;
}

function ensure_db(): PDO
{
    static $ready = false;
    $pdo = get_pdo();
    if ($ready) {
        return $pdo;
    }

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name IN ('organizations', 'roles', 'staff', 'all_users', 'all_invoices', 'all_orders', 'support_tickets', 'all_logs')"
    );
    $cnt = (int)($stmt->fetch()['cnt'] ?? 0);
    if ($cnt < 8) {
        init_schema($pdo);
        migrate_legacy_users_and_invoices($pdo);
    }

    seed_roles_if_empty($pdo);
    seed_customer_portal_if_empty($pdo);
    $ready = true;
    return $pdo;
}

function query_all(string $sql, array $params = []): array
{
    $pdo = ensure_db();
    $stmt = $pdo->prepare($sql);
    $stmt->execute(normalize_params($params));
    return $stmt->fetchAll();
}

function query_one(string $sql, array $params = []): ?array
{
    $rows = query_all($sql, $params);
    return $rows[0] ?? null;
}

function exec_run(string $sql, array $params = []): array
{
    $pdo = ensure_db();
    $stmt = $pdo->prepare($sql);
    $stmt->execute(normalize_params($params));
    return [
        'insertId' => (int)$pdo->lastInsertId(),
        'affectedRows' => (int)$stmt->rowCount(),
    ];
}

function normalize_params(array $params): array
{
    $out = [];
    foreach (array_values($params) as $v) {
        $out[] = is_bool($v) ? ($v ? 1 : 0) : $v;
    }
    return $out;
}

function with_transaction(callable $fn)
{
    $pdo = ensure_db();
    $pdo->beginTransaction();
    try {
        $res = $fn($pdo);
        $pdo->commit();
        return $res;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function tx_query_all(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute(normalize_params($params));
    return $stmt->fetchAll();
}

function tx_query_one(PDO $pdo, string $sql, array $params = []): ?array
{
    $rows = tx_query_all($pdo, $sql, $params);
    return $rows[0] ?? null;
}

function tx_exec_run(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute(normalize_params($params));
    return [
        'insertId' => (int)$pdo->lastInsertId(),
        'affectedRows' => (int)$stmt->rowCount(),
    ];
}

function hash_password_abpt(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT);
}

function verify_password_abpt(string $password, ?string $stored): bool
{
    if (!$stored) {
        return false;
    }
    if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$2a$') || str_starts_with($stored, '$argon2')) {
        return password_verify($password, $stored);
    }
    return hash_equals($stored, $password);
}

function init_schema(PDO $pdo): void
{
    $ddl = [
        "CREATE TABLE IF NOT EXISTS organizations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_code VARCHAR(32) NOT NULL UNIQUE,
            company_name VARCHAR(255) NOT NULL,
            gstin VARCHAR(64) DEFAULT '',
            financial_year VARCHAR(32) DEFAULT '2026-2027',
            currency VARCHAR(16) DEFAULT 'INR',
            warehouse_name VARCHAR(150) DEFAULT 'Main Warehouse',
            location_format VARCHAR(150) DEFAULT 'Zone-Aisle-Rack-Bin',
            location_separator VARCHAR(8) DEFAULT '-',
            location_segments_json TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS roles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role_key VARCHAR(64) NOT NULL UNIQUE,
            role_name VARCHAR(120) NOT NULL,
            description VARCHAR(255) DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS role_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role_id INT NOT NULL,
            module_key VARCHAR(64) NOT NULL,
            can_view TINYINT(1) DEFAULT 1,
            can_create TINYINT(1) DEFAULT 0,
            can_edit TINYINT(1) DEFAULT 0,
            can_approve TINYINT(1) DEFAULT 0,
            can_delete TINYINT(1) DEFAULT 0,
            UNIQUE KEY uq_role_mod (role_id, module_key),
            CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            emp_code VARCHAR(32) NOT NULL,
            full_name VARCHAR(150) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            phone VARCHAR(40) DEFAULT '',
            password_hash VARCHAR(255) NOT NULL,
            role_id INT NOT NULL,
            branch VARCHAR(100) DEFAULT 'Head Office',
            is_active TINYINT(1) DEFAULT 1,
            onboarding_done TINYINT(1) DEFAULT 0,
            tutorial_done TINYINT(1) DEFAULT 0,
            theme_key VARCHAR(32) DEFAULT 'cobalt',
            custom_primary VARCHAR(16) DEFAULT '#044c9d',
            custom_accent VARCHAR(16) DEFAULT '#0ca1f6',
            custom_sidebar VARCHAR(16) DEFAULT '#02264e',
            header_layout VARCHAR(24) DEFAULT 'horizontal',
            font_scale VARCHAR(24) DEFAULT 'small',
            leads_view_pref VARCHAR(24) DEFAULT 'accordion',
            dismissed_welcome TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_staff_org FOREIGN KEY (org_id) REFERENCES organizations(id) ON DELETE CASCADE,
            CONSTRAINT fk_staff_role FOREIGN KEY (role_id) REFERENCES roles(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            session_token VARCHAR(96) NOT NULL UNIQUE,
            staff_id INT NOT NULL,
            ip_address VARCHAR(64) DEFAULT '127.0.0.1',
            user_agent VARCHAR(255) DEFAULT '',
            is_active TINYINT(1) DEFAULT 1,
            login_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_ss_org (org_id, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            acct_code VARCHAR(32) NOT NULL,
            acct_name VARCHAR(255) NOT NULL,
            industry VARCHAR(120) DEFAULT '',
            gstin VARCHAR(64) DEFAULT '',
            city VARCHAR(100) DEFAULT '',
            phone VARCHAR(40) DEFAULT '',
            credit_limit DECIMAL(14,2) DEFAULT 0.00,
            health_score INT DEFAULT 85,
            owner_id INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_accounts_org (org_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS contacts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            account_id INT DEFAULT NULL,
            assigned_sales_id INT DEFAULT NULL,
            full_name VARCHAR(150) NOT NULL,
            designation VARCHAR(120) DEFAULT '',
            email VARCHAR(190) DEFAULT '',
            phone VARCHAR(40) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_contacts_org_acct (org_id, account_id, assigned_sales_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS leads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            caseno VARCHAR(40) NOT NULL,
            title VARCHAR(255) NOT NULL,
            customer_po_no VARCHAR(80) DEFAULT '',
            item_name VARCHAR(255) DEFAULT '',
            item_desc TEXT,
            order_qty DECIMAL(12,2) DEFAULT 0.00,
            delivery_qty DECIMAL(12,2) DEFAULT 0.00,
            expected_date VARCHAR(20) DEFAULT '',
            account_id INT DEFAULT NULL,
            contact_id INT DEFAULT NULL,
            assigned_sales_id INT DEFAULT NULL,
            lead_quality VARCHAR(32) DEFAULT 'Raw',
            lead_source VARCHAR(64) DEFAULT 'Direct',
            stage VARCHAR(64) DEFAULT 'New',
            expected_value DECIMAL(14,2) DEFAULT 0.00,
            probability INT DEFAULT 20,
            next_followup_date VARCHAR(20) DEFAULT '',
            priority VARCHAR(32) DEFAULT 'Medium',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_leads_org_stage (org_id, stage, id),
            KEY idx_leads_org_sales (org_id, assigned_sales_id, stage),
            KEY idx_leads_org_followup (org_id, next_followup_date),
            KEY idx_leads_org_quality (org_id, lead_quality)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS lead_activities (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            lead_id INT NOT NULL,
            caseno VARCHAR(40) DEFAULT '',
            activity_type VARCHAR(40) NOT NULL,
            summary VARCHAR(255) NOT NULL,
            notes TEXT,
            next_followup_date VARCHAR(20) DEFAULT '',
            staff_id INT DEFAULT NULL,
            staff_name VARCHAR(150) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_la_lead (org_id, lead_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS quotes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            quote_no VARCHAR(40) NOT NULL,
            revision_no INT DEFAULT 1,
            quote_date VARCHAR(20) NOT NULL,
            lead_id INT DEFAULT NULL,
            caseno VARCHAR(40) DEFAULT '',
            customer_name VARCHAR(255) NOT NULL,
            sales_person VARCHAR(150) DEFAULT '',
            created_by INT DEFAULT NULL,
            status VARCHAR(48) DEFAULT 'Draft',
            validity_days INT DEFAULT 15,
            subtotal DECIMAL(14,2) DEFAULT 0.00,
            tax_total DECIMAL(14,2) DEFAULT 0.00,
            grand_total DECIMAL(14,2) DEFAULT 0.00,
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_quotes_org_status (org_id, status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS quote_details (
            id INT AUTO_INCREMENT PRIMARY KEY,
            quote_id INT NOT NULL,
            item_id INT DEFAULT NULL,
            item_code VARCHAR(80) NOT NULL,
            item_name VARCHAR(255) NOT NULL,
            make VARCHAR(100) DEFAULT '',
            hsn_code VARCHAR(32) DEFAULT '',
            qty DECIMAL(12,2) NOT NULL,
            unit_price DECIMAL(14,2) NOT NULL,
            gst_rate DECIMAL(6,2) DEFAULT 18.00,
            line_total DECIMAL(14,2) NOT NULL,
            CONSTRAINT fk_qd_quote FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS item_custom_columns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            col_key VARCHAR(64) NOT NULL,
            col_label VARCHAR(120) NOT NULL,
            col_type VARCHAR(24) DEFAULT 'text',
            sort_order INT DEFAULT 0,
            UNIQUE KEY uq_icc_org_key (org_id, col_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            item_code VARCHAR(80) NOT NULL,
            barcode VARCHAR(80) DEFAULT '',
            name VARCHAR(255) NOT NULL,
            description TEXT,
            make VARCHAR(100) DEFAULT '',
            category VARCHAR(100) DEFAULT '',
            hsn_code VARCHAR(32) DEFAULT '',
            unit VARCHAR(24) DEFAULT 'PCS',
            stock_qty DECIMAL(12,2) DEFAULT 0.00,
            allocated_qty DECIMAL(12,2) DEFAULT 0.00,
            reorder_level DECIMAL(12,2) DEFAULT 5.00,
            unit_cost DECIMAL(14,2) DEFAULT 0.00,
            selling_price DECIMAL(14,2) DEFAULT 0.00,
            gst_rate DECIMAL(6,2) DEFAULT 18.00,
            location_zone VARCHAR(64) DEFAULT 'General',
            warehouse_bin VARCHAR(100) DEFAULT '',
            custom_data_json TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_item_org_code (org_id, item_code),
            KEY idx_items_org_code (org_id, item_code, make)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS stock_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            item_id INT NOT NULL,
            item_code VARCHAR(80) NOT NULL,
            item_name VARCHAR(255) NOT NULL,
            movement_type VARCHAR(64) NOT NULL,
            qty_change DECIMAL(12,2) NOT NULL,
            balance_after DECIMAL(12,2) NOT NULL,
            location_code VARCHAR(100) DEFAULT '',
            guidance_note VARCHAR(255) DEFAULT '',
            reference_no VARCHAR(64) DEFAULT '',
            staff_name VARCHAR(150) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            target_staff_id INT DEFAULT 0,
            sender_name VARCHAR(150) DEFAULT 'System',
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            category VARCHAR(64) DEFAULT 'General',
            route VARCHAR(120) DEFAULT '/dashboard',
            is_read TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_notif_org (org_id, target_staff_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS module_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            module_key VARCHAR(64) NOT NULL,
            setting_key VARCHAR(80) NOT NULL,
            setting_label VARCHAR(180) NOT NULL,
            setting_value VARCHAR(255) DEFAULT '',
            setting_type VARCHAR(24) DEFAULT 'text',
            UNIQUE KEY uq_ms_org_key (org_id, module_key, setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS all_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            org_id INT NOT NULL,
            module VARCHAR(64) NOT NULL,
            action VARCHAR(120) NOT NULL,
            `desc` TEXT,
            ip_address VARCHAR(64) DEFAULT '127.0.0.1',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_logs_org (org_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS all_users (
            user_id INT AUTO_INCREMENT PRIMARY KEY,
            user_name VARCHAR(190) NOT NULL UNIQUE,
            user_pwd VARCHAR(255) NOT NULL,
            role VARCHAR(64) NOT NULL DEFAULT 'customer',
            org_id INT NOT NULL,
            user_status VARCHAR(32) NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_users_org (org_id, role, user_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS customer_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            customer_id INT NOT NULL,
            session_token VARCHAR(96) NOT NULL UNIQUE,
            ip_address VARCHAR(64) DEFAULT '127.0.0.1',
            user_agent VARCHAR(255) DEFAULT '',
            is_active TINYINT(1) DEFAULT 1,
            login_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS all_invoices (
            invoice_no VARCHAR(64) NOT NULL PRIMARY KEY,
            invoice_date VARCHAR(20) NOT NULL,
            invoice_status VARCHAR(32) DEFAULT 'Unpaid',
            customer_name VARCHAR(255) NOT NULL,
            exchange_rate DECIMAL(12,4) DEFAULT 1.0000,
            so_no VARCHAR(80) DEFAULT '',
            invoice_subtotal DECIMAL(14,2) DEFAULT 0.00,
            invoice_total DECIMAL(14,2) DEFAULT 0.00,
            invoice_balance DECIMAL(14,2) DEFAULT 0.00,
            sales_person VARCHAR(150) DEFAULT '',
            customer_po_no VARCHAR(80) DEFAULT '',
            caseno VARCHAR(40) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_inv_cust (customer_name, invoice_date),
            KEY idx_all_inv_case (caseno)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS invoice_details (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_no VARCHAR(64) NOT NULL,
            item_code VARCHAR(80) NOT NULL,
            item_name VARCHAR(255) NOT NULL,
            hsn_code VARCHAR(32) DEFAULT '',
            qty DECIMAL(12,2) NOT NULL,
            unit_price DECIMAL(14,2) NOT NULL,
            gst_rate DECIMAL(6,2) DEFAULT 18.00,
            line_total DECIMAL(14,2) NOT NULL,
            KEY idx_id_invno (invoice_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            account_id INT DEFAULT NULL,
            invoice_no VARCHAR(64) NOT NULL,
            payment_no VARCHAR(40) NOT NULL,
            payment_date VARCHAR(20) NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            payment_mode VARCHAR(40) DEFAULT 'UPI',
            reference_no VARCHAR(80) DEFAULT '',
            paid_by_name VARCHAR(150) DEFAULT '',
            status VARCHAR(32) DEFAULT 'Completed',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_payments_org_inv (org_id, invoice_no, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS all_orders (
            order_id INT AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(64) NOT NULL,
            org_id INT NOT NULL,
            order_date VARCHAR(20) NOT NULL,
            item_name VARCHAR(255) NOT NULL,
            item_desc TEXT,
            qty_ordered DECIMAL(12,2) DEFAULT 0.00,
            qty_invoiced DECIMAL(12,2) DEFAULT 0.00,
            item_rate DECIMAL(14,2) DEFAULT 0.00,
            item_total DECIMAL(14,2) DEFAULT 0.00,
            exchange_rate DECIMAL(12,4) DEFAULT 1.0000,
            order_subtotal DECIMAL(14,2) DEFAULT 0.00,
            order_total DECIMAL(14,2) DEFAULT 0.00,
            sales_person VARCHAR(150) DEFAULT '',
            customer_po_date VARCHAR(20) DEFAULT '',
            customer_po_no VARCHAR(80) DEFAULT '',
            caseno VARCHAR(40) DEFAULT '',
            invoiced_amt DECIMAL(14,2) DEFAULT 0.00,
            balance_amt DECIMAL(14,2) DEFAULT 0.00,
            approx_delivery_date VARCHAR(20) DEFAULT '',
            order_status VARCHAR(64) DEFAULT 'PO Recd / SO Confirmation',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_orders_org (org_id, caseno, order_date),
            KEY idx_all_orders_po (customer_po_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS support_tickets (
            ticket_id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(40) NOT NULL,
            org_id INT NOT NULL,
            user_id INT DEFAULT NULL,
            subject VARCHAR(255) NOT NULL,
            ticket_desc TEXT,
            priority VARCHAR(24) DEFAULT 'Medium',
            ticket_status VARCHAR(32) DEFAULT 'Open',
            assigned_to INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(150) DEFAULT 'system',
            KEY idx_tickets_org_user (org_id, user_id, ticket_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS ticket_replies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL,
            ticket_id INT NOT NULL,
            sender_type VARCHAR(24) NOT NULL,
            sender_name VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($ddl as $sql) {
        $pdo->exec($sql);
    }
}

function seed_roles_if_empty(PDO $pdo): void
{
    $cnt = (int)($pdo->query('SELECT COUNT(*) AS c FROM roles')->fetch()['c'] ?? 0);
    if ($cnt >= 7) {
        return;
    }

    $roles = [
        ['SuperAdmin', 'Super Admin', 'Initial workspace creator with full governance, role & company control'],
        ['Admin', 'Admin', 'Workspace administrator for staff, RBAC, CRM rules & module configuration'],
        ['Director', 'Director', 'Executive analytics, pipeline revenue forecasting & approvals'],
        ['SalesManager', 'Sales Manager', 'Sales team oversight, lead routing, follow-up SLA & quote review'],
        ['SalesPerson', 'Sales Person', 'Assigned accounts, contacts, leads pipeline & daily follow-ups'],
        ['QuotationMaker', 'Quotation Maker', 'RFQ handling, quotation creation, revisions & item pricing'],
        ['ItemMasterManager', 'Item Master Manager', 'Item master catalog, custom columns, locations, Excel import & barcodes'],
    ];
    $modules = ['leads', 'accounts', 'contacts', 'followups', 'quotes', 'items', 'team', 'settings', 'audit'];

    $insRole = $pdo->prepare('INSERT IGNORE INTO roles (role_key, role_name, description) VALUES (?, ?, ?)');
    $selRole = $pdo->prepare('SELECT id FROM roles WHERE role_key = ? LIMIT 1');
    $insPerm = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, module_key, can_view, can_create, can_edit, can_approve, can_delete) VALUES (?, ?, ?, ?, ?, ?, ?)');

    foreach ($roles as [$key, $name, $desc]) {
        $insRole->execute([$key, $name, $desc]);
        $selRole->execute([$key]);
        $roleId = (int)($selRole->fetch()['id'] ?? 0);
        if (!$roleId) {
            continue;
        }
        foreach ($modules as $mod) {
            $v = 1; $c = 0; $e = 0; $a = 0; $d = 0;
            if ($key === 'SuperAdmin' || $key === 'Admin') {
                $c = 1; $e = 1; $a = 1; $d = $key === 'SuperAdmin' ? 1 : 0;
            } elseif ($key === 'Director') {
                $c = in_array($mod, ['leads', 'quotes'], true) ? 1 : 0;
                $e = in_array($mod, ['leads', 'quotes'], true) ? 1 : 0;
                $a = 1;
            } elseif ($key === 'SalesManager') {
                $c = in_array($mod, ['leads', 'accounts', 'contacts', 'followups', 'quotes'], true) ? 1 : 0;
                $e = in_array($mod, ['leads', 'accounts', 'contacts', 'followups', 'quotes'], true) ? 1 : 0;
                $a = in_array($mod, ['leads', 'quotes'], true) ? 1 : 0;
                $v = $mod === 'settings' ? 0 : 1;
            } elseif ($key === 'SalesPerson') {
                $c = in_array($mod, ['leads', 'accounts', 'contacts', 'followups'], true) ? 1 : 0;
                $e = in_array($mod, ['leads', 'contacts', 'followups'], true) ? 1 : 0;
                $v = in_array($mod, ['leads', 'accounts', 'contacts', 'followups', 'quotes', 'items'], true) ? 1 : 0;
            } elseif ($key === 'QuotationMaker') {
                $c = $mod === 'quotes' ? 1 : 0;
                $e = in_array($mod, ['quotes', 'leads'], true) ? 1 : 0;
                $v = in_array($mod, ['leads', 'accounts', 'contacts', 'quotes', 'items'], true) ? 1 : 0;
            } elseif ($key === 'ItemMasterManager') {
                $c = $mod === 'items' ? 1 : 0;
                $e = $mod === 'items' ? 1 : 0;
                $v = in_array($mod, ['items', 'quotes', 'audit'], true) ? 1 : 0;
            }
            $insPerm->execute([$roleId, $mod, $v, $c, $e, $a, $d]);
        }
    }
}

function migrate_legacy_users_and_invoices(PDO $pdo): void
{
    $hasOldUsers = (int)($pdo->query("SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'customer_users'")->fetch()['c'] ?? 0);
    if ($hasOldUsers > 0) {
        $auCount = (int)($pdo->query('SELECT COUNT(*) AS c FROM all_users')->fetch()['c'] ?? 0);
        if ($auCount === 0) {
            $oldUsers = $pdo->query('SELECT * FROM customer_users ORDER BY id ASC')->fetchAll();
            $insUser = $pdo->prepare("INSERT IGNORE INTO all_users (user_name, user_pwd, role, org_id, user_status, created_by, updated_by) VALUES (?, ?, 'customer', ?, ?, 'migration', 'migration')");
            $chkContact = $pdo->prepare('SELECT id FROM contacts WHERE org_id = ? AND LOWER(email) = LOWER(?) LIMIT 1');
            $insContact = $pdo->prepare('INSERT INTO contacts (org_id, account_id, full_name, designation, email, phone) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($oldUsers as $ou) {
                $st = !empty($ou['is_active']) ? 'active' : 'inactive';
                $insUser->execute([$ou['email'], $ou['password_hash'], $ou['org_id'], $st]);
                $chkContact->execute([$ou['org_id'], $ou['email']]);
                if (!$chkContact->fetch()) {
                    $insContact->execute([$ou['org_id'], $ou['account_id'], $ou['full_name'], 'Customer Portal Contact', $ou['email'], $ou['phone'] ?? '']);
                }
            }
        }
    }

    $hasOldInv = (int)($pdo->query("SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'invoices'")->fetch()['c'] ?? 0);
    if ($hasOldInv > 0) {
        $aiCount = (int)($pdo->query('SELECT COUNT(*) AS c FROM all_invoices')->fetch()['c'] ?? 0);
        if ($aiCount === 0) {
            $oldInvs = $pdo->query('SELECT * FROM invoices ORDER BY id ASC')->fetchAll();
            $insInv = $pdo->prepare(
                "INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by)
                 VALUES (?, ?, ?, ?, 1.0000, ?, ?, ?, ?, 'ABPTOne Sales', ?, ?, 'migration', 'migration')"
            );
            foreach ($oldInvs as $oi) {
                $bal = max(0.0, round((float)$oi['grand_total'] - (float)$oi['paid_amount'], 2));
                $insInv->execute([
                    $oi['invoice_no'], $oi['invoice_date'], $oi['status'], $oi['customer_name'],
                    $oi['quote_no'] ?? '', $oi['subtotal'], $oi['grand_total'], $bal,
                    $oi['po_no'] ?? '', $oi['caseno'] ?? '',
                ]);
            }
        }

        // Ensure invoice_details and payments have invoice_no populated
        $idHasInvNo = (int)($pdo->query("SELECT COUNT(*) AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'invoice_details' AND column_name = 'invoice_no'")->fetch()['c'] ?? 0);
        if ($idHasInvNo === 0) {
            try {
                $pdo->exec("ALTER TABLE invoice_details ADD COLUMN invoice_no VARCHAR(64) DEFAULT '' AFTER id");
                $pdo->exec("UPDATE invoice_details d JOIN invoices i ON i.id = d.invoice_id SET d.invoice_no = i.invoice_no WHERE d.invoice_no = ''");
            } catch (Throwable $e) {
                // Ignore if already migrated
            }
        }

        $payHasInvNo = (int)($pdo->query("SELECT COUNT(*) AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'invoice_no'")->fetch()['c'] ?? 0);
        if ($payHasInvNo === 0) {
            try {
                $pdo->exec("ALTER TABLE payments ADD COLUMN invoice_no VARCHAR(64) DEFAULT '' AFTER account_id");
                $pdo->exec("UPDATE payments p JOIN invoices i ON i.id = p.invoice_id SET p.invoice_no = i.invoice_no WHERE p.invoice_no = ''");
            } catch (Throwable $e) {
                // Ignore if already migrated
            }
        }
    }

    // Migrate legacy audit_logs -> all_logs if present and all_logs empty
    $hasOldLogs = (int)($pdo->query("SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'audit_logs'")->fetch()['c'] ?? 0);
    if ($hasOldLogs > 0) {
        $nlCount = (int)($pdo->query('SELECT COUNT(*) AS c FROM all_logs')->fetch()['c'] ?? 0);
        if ($nlCount === 0) {
            try {
                $pdo->exec("INSERT INTO all_logs (user_id, org_id, module, action, `desc`, ip_address, created_at, created_by)
                            SELECT staff_id, org_id, module, action, TRIM(CONCAT(entity_type, ' ', entity_id, IF(details != '', CONCAT(' — ', details), ''))), ip_address, created_at, staff_name FROM audit_logs");
            } catch (Throwable $e) {
            }
        }
    }

    // Migrate legacy customer leads -> all_orders if all_orders empty
    $aoCount = (int)($pdo->query('SELECT COUNT(*) AS c FROM all_orders')->fetch()['c'] ?? 0);
    if ($aoCount === 0) {
        $custLeads = $pdo->query("SELECT l.*, sp.full_name AS sales_name FROM leads l LEFT JOIN staff sp ON sp.id = l.assigned_sales_id WHERE l.order_qty > 0 OR l.customer_po_no != '' ORDER BY l.id ASC")->fetchAll();
        if (!empty($custLeads)) {
            $insOrd = $pdo->prepare(
                "INSERT INTO all_orders (order_no, org_id, order_date, item_name, item_desc, qty_ordered, qty_invoiced, item_rate, item_total, exchange_rate, order_subtotal, order_total, sales_person, customer_po_date, customer_po_no, caseno, invoiced_amt, balance_amt, approx_delivery_date, order_status, created_by, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1.0000, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'migration', 'migration')"
            );
            foreach ($custLeads as $idx => $cl) {
                $oq = max(1.0, (float)($cl['order_qty'] ?? 1));
                $dq = (float)($cl['delivery_qty'] ?? 0);
                $val = (float)($cl['expected_value'] ?? 0);
                $rate = round($val / $oq, 2);
                $invAmt = round(($dq / $oq) * $val, 2);
                $balAmt = max(0.0, round($val - $invAmt, 2));
                $stageMap = ['Won' => 'Delivered', 'Negotiation' => ($dq > 0 ? 'Dispatched' : 'Ready for Dispatch'), 'Quote Revision' => 'In Manufacturing', 'Budgetory' => 'In Manufacturing'];
                $oStatus = $stageMap[$cl['stage'] ?? ''] ?? 'PO Recd / SO Confirmation';
                $ordDate = substr((string)($cl['created_at'] ?? date('Y-m-d')), 0, 10);
                $insOrd->execute([
                    'SO-26-' . (5100 + $idx), (int)$cl['org_id'], $ordDate,
                    (string)($cl['item_name'] ?: $cl['title']), (string)($cl['item_desc'] ?: $cl['notes'] ?: ''),
                    $oq, $dq, $rate, $val, $val, round($val * 1.18, 2),
                    (string)($cl['sales_name'] ?? 'Aarav Mehta'), $ordDate,
                    (string)($cl['customer_po_no'] ?? ''), (string)($cl['caseno'] ?? ''),
                    $invAmt, $balAmt, (string)($cl['expected_date'] ?? ''), $oStatus,
                ]);
            }
        }
    }
}

function seed_customer_portal_if_empty(PDO $pdo): void
{
    $cnt = (int)($pdo->query("SELECT COUNT(*) AS c FROM all_users WHERE LOWER(role) = 'customer'")->fetch()['c'] ?? 0);
    if ($cnt > 0) {
        return;
    }

    $pdo->exec("INSERT IGNORE INTO organizations (org_code, company_name, location_segments_json) VALUES ('ORG-1001', 'A B Process Tech', '[\"Zone\",\"Aisle\",\"Rack\",\"Bin\"]')");
    $oid = (int)($pdo->query("SELECT id FROM organizations WHERE org_code = 'ORG-1001' LIMIT 1")->fetch()['id'] ?? 0);
    if (!$oid) {
        return;
    }
    seed_default_settings($oid, $pdo);

    $acctRow = $pdo->query("SELECT id FROM accounts WHERE org_id = $oid AND acct_code = 'ACC-101' LIMIT 1")->fetch();
    if ($acctRow) {
        $acctId = (int)$acctRow['id'];
    } else {
        $pdo->prepare("INSERT INTO accounts (org_id, acct_code, acct_name, industry, gstin, city, phone, credit_limit, health_score) VALUES (?, 'ACC-101', 'Apex Process Industries', 'Pharmaceuticals & Chemical', '24AABCA4521K1Z8', 'Ahmedabad', '+91 98250 11223', 1500000, 92)")->execute([$oid]);
        $acctId = (int)$pdo->lastInsertId();
    }

    $pdo->prepare("INSERT IGNORE INTO contacts (org_id, account_id, full_name, designation, email, phone) VALUES (?, ?, 'Rohan Desai', 'Purchase Head', 'customer@abpt.in', '+91 98250 11223')")->execute([$oid, $acctId]);

    $pdo->prepare("INSERT IGNORE INTO all_users (user_name, user_pwd, role, org_id, user_status, created_by, updated_by) VALUES ('customer@abpt.in', ?, 'customer', ?, 'active', 'system', 'system')")
        ->execute([hash_password_abpt('Customer@123'), $oid]);
    $cuId = (int)($pdo->query("SELECT user_id FROM all_users WHERE user_name = 'customer@abpt.in' LIMIT 1")->fetch()['user_id'] ?? 0);
    if (!$cuId) {
        return;
    }

    $cases = [
        ['CASE-2601', 'Cleanroom High-Purity Valve Package', 'PO/APEX/26-881', 'SS316L Diaphragm Valve 1/2"', '316L Electropolished Pneumatic Diaphragm Valve', 20, 12, '2027-01-05', 'Hot', 'Negotiation', 245000, 85, '2026-12-28', 'High', '12 units dispatched; 8 remaining in assembly'],
        ['CASE-2602', 'Mass Flow Meter Skid Assembly', 'PO/APEX/26-904', 'Coriolis Mass Flow Meter DN25', 'High Accuracy SS316L Mass Flow Meter with HART', 4, 0, '2027-01-14', 'SQL', 'RFQ', 180000, 50, '2026-12-30', 'Medium', 'Technical datasheet shared with plant team'],
        ['CASE-2603', 'Sanitary Pressure Transmitter Lot', 'PO/APEX/26-919', 'Digital Pressure Transmitter 0-10 Bar', 'Tri-Clamp Sanitary 4-20mA Transmitter', 12, 6, '2027-01-02', 'SQL', 'Quote Revision', 96000, 75, '2026-12-29', 'Medium', 'Lot 1 delivered; Lot 2 under calibration'],
    ];
    $leadStmt = $pdo->prepare(
        "INSERT INTO leads (org_id, caseno, title, customer_po_no, item_name, item_desc, order_qty, delivery_qty, expected_date, account_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, priority, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Direct', ?, ?, ?, ?, ?, ?)"
    );
    foreach ($cases as $c) {
        $leadStmt->execute([$oid, $c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $acctId, $c[8], $c[9], $c[10], $c[11], $c[12], $c[13], $c[14]]);
    }

    $pdo->prepare("INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by) VALUES ('INV-26-101', '2026-11-18', 'Paid', 'Apex Process Industries', 1.0000, 'SO-26-4102', 100000, 118000, 0, 'Aarav Mehta', 'PO/APEX/26-740', 'CASE-2589', 'system', 'system')")->execute();
    $pdo->prepare("INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES ('INV-26-101', 'VLV-SS-12', 'SS316L Diaphragm Valve 1/2\"', '84818030', 10, 10000, 18, 100000)")->execute();

    $pdo->prepare("INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by) VALUES ('INV-26-102', '2026-12-05', 'Partial', 'Apex Process Industries', 1.0000, 'SO-26-5210', 160000, 188800, 94400, 'Aarav Mehta', 'PO/APEX/26-881', 'CASE-2601', 'system', 'system')")->execute();
    $pdo->prepare("INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES ('INV-26-102', 'REG-PR-04', 'Sanitary Back Pressure Regulator', '84811000', 4, 40000, 18, 160000)")->execute();

    $pdo->prepare("INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by) VALUES ('INV-26-103', '2026-12-16', 'Unpaid', 'Apex Process Industries', 1.0000, 'SO-26-5488', 150000, 177000, 177000, 'Aarav Mehta', 'PO/APEX/26-919', 'CASE-2603', 'system', 'system')")->execute();
    $pdo->prepare("INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES ('INV-26-103', 'PTX-316-08', 'Digital Pressure Transmitter 0-10 Bar', '90262000', 10, 15000, 18, 150000)")->execute();

    $pdo->prepare("INSERT INTO payments (org_id, account_id, invoice_no, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes) VALUES (?, ?, 'INV-26-101', 'PAY-26-901', '2026-11-25', 118000, 'NEFT / RTGS', 'HDFCN263291044', 'Rohan Desai', 'Completed', 'Full settlement for INV-26-101')")->execute([$oid, $acctId]);
    $pdo->prepare("INSERT INTO payments (org_id, account_id, invoice_no, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes) VALUES (?, ?, 'INV-26-102', 'PAY-26-902', '2026-12-08', 94400, 'UPI', 'UPI63428910221', 'Rohan Desai', 'Completed', '50% advance against INV-26-102')")->execute([$oid, $acctId]);

    $ordersSeed = [
        ['SO-26-5210', '2026-12-01', 'SS316L Diaphragm Valve 1/2"', '316L Electropolished Pneumatic Diaphragm Valve', 20, 12, 12250, 245000, 'Aarav Mehta', '2026-11-28', 'PO/APEX/26-881', 'CASE-2601', 147000, 98000, '2027-01-05', 'Dispatched'],
        ['SO-26-5312', '2026-12-08', 'Coriolis Mass Flow Meter DN25', 'High Accuracy SS316L Mass Flow Meter with HART', 4, 0, 45000, 180000, 'Aarav Mehta', '2026-12-06', 'PO/APEX/26-904', 'CASE-2602', 0, 180000, '2027-01-14', 'PO Recd / SO Confirmation'],
        ['SO-26-5488', '2026-12-12', 'Digital Pressure Transmitter 0-10 Bar', 'Tri-Clamp Sanitary 4-20mA Transmitter', 12, 6, 8000, 96000, 'Aarav Mehta', '2026-12-10', 'PO/APEX/26-919', 'CASE-2603', 48000, 48000, '2027-01-02', 'In Manufacturing'],
    ];
    $ordStmt = $pdo->prepare(
        "INSERT INTO all_orders (order_no, org_id, order_date, item_name, item_desc, qty_ordered, qty_invoiced, item_rate, item_total, exchange_rate, order_subtotal, order_total, sales_person, customer_po_date, customer_po_no, caseno, invoiced_amt, balance_amt, approx_delivery_date, order_status, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1.0000, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'system', 'system')"
    );
    foreach ($ordersSeed as $o) {
        $ordStmt->execute([$o[0], $oid, $o[1], $o[2], $o[3], $o[4], $o[5], $o[6], $o[7], $o[7], round($o[7] * 1.18, 2), $o[8], $o[9], $o[10], $o[11], $o[12], $o[13], $o[14], $o[15]]);
    }

    $pdo->prepare("INSERT INTO support_tickets (ticket_no, org_id, user_id, subject, ticket_desc, priority, ticket_status, assigned_to, created_by, updated_by) VALUES ('TKT-26-401', ?, ?, 'Need Calibration Certificate for Batch #44', 'Please share traceable calibration test certificate for our QA audit.', 'High', 'Open', NULL, 'customer@abpt.in', 'customer@abpt.in')")->execute([$oid, $cuId]);
    $t1 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, 'customer', 'Rohan Desai', 'Uploaded PO ref; kindly send the certificate PDF before dispatch.')")->execute([$oid, $t1]);
    $pdo->prepare("INSERT INTO support_tickets (ticket_no, org_id, user_id, subject, ticket_desc, priority, ticket_status, assigned_to, created_by, updated_by) VALUES ('TKT-26-402', ?, ?, 'Schedule Commissioning Engineer Visit', 'Requesting engineer visit next Tuesday for skid loop check.', 'Medium', 'In Progress', NULL, 'customer@abpt.in', 'system')")->execute([$oid, $cuId]);
}

function seed_default_settings(int $orgId, ?PDO $pdoArg = null): void
{
    $pdo = $pdoArg ?? ensure_db();
    $defaults = [
        ['crm', 'lead_prefix', 'Lead Case Prefix', 'CASE', 'text'],
        ['crm', 'auto_assign_from_contact', 'Auto-Assign Lead from Contact Owner', '1', 'toggle'],
        ['crm', 'default_followup_days', 'Default Next Follow-Up (Days)', '2', 'number'],
        ['quotes', 'quote_prefix', 'Quotation Number Prefix', 'QT', 'text'],
        ['quotes', 'default_validity_days', 'Default Quote Validity (Days)', '15', 'number'],
        ['quotes', 'require_manager_approval', 'Require Manager/Director Approval Above Threshold', '1', 'toggle'],
        ['items', 'barcode_prefix', 'Auto Barcode Prefix', '8904', 'text'],
        ['items', 'default_gst_rate', 'Default GST %', '18', 'number'],
        ['security', 'audit_all_events', 'Log Every CRM & Item Action to Audit Trail', '1', 'toggle'],
    ];
    $stmt = $pdo->prepare('INSERT IGNORE INTO module_settings (org_id, module_key, setting_key, setting_label, setting_value, setting_type) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($defaults as $row) {
        $stmt->execute(array_merge([$orgId], $row));
    }
}

function log_audit(int $orgId, ?int $staffId, string $staffName, string $module, string $action, string $entityType = '', string $entityId = '', string $details = '', ?string $ip = null): void
{
    $clientIp = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $descParts = trim($entityType . ' ' . $entityId);
    if ($details !== '') {
        $descParts = $descParts !== '' ? ($descParts . ' — ' . $details) : $details;
    }
    exec_run(
        'INSERT INTO all_logs (user_id, org_id, module, action, `desc`, ip_address, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$staffId, $orgId, $module, $action, $descParts, $clientIp, $staffName]
    );
}

function notify_org(int $orgId, string $senderName, string $title, string $message, string $category = 'General', string $route = '/dashboard', int $targetStaffId = 0): void
{
    exec_run(
        'INSERT INTO notifications (org_id, target_staff_id, sender_name, title, message, category, route) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$orgId, $targetStaffId, $senderName, $title, $message, $category, $route]
    );
}
