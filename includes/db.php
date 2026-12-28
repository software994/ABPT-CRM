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
        'password' => app_env('DB_PASS', app_env('MYSQL_PASSWORD', '')),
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
           AND table_name IN ('all_users', 'all_invoices', 'invoice_details', 'all_orders', 'customer_sessions', 'all_logs')"
    );
    $cnt = (int)($stmt->fetch()['cnt'] ?? 0);
    if ($cnt < 6) {
        init_schema($pdo);
    }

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
    if (strlen($stored) === 64 && ctype_xdigit($stored)) {
        return hash_equals(strtolower($stored), hash('sha256', $password));
    }
    return hash_equals($stored, $password);
}

function init_schema(PDO $pdo): void
{
    $ddl = [
        "CREATE TABLE IF NOT EXISTS all_users (
            user_id INT AUTO_INCREMENT PRIMARY KEY,
            user_name VARCHAR(190) NOT NULL UNIQUE,
            user_pwd VARCHAR(255) NOT NULL,
            role VARCHAR(64) NOT NULL DEFAULT 'customer',
            org_id INT NOT NULL DEFAULT 1,
            user_status VARCHAR(32) NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_users_org (org_id, role, user_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS customer_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            org_id INT NOT NULL DEFAULT 1,
            customer_id INT NOT NULL,
            session_token VARCHAR(96) NOT NULL UNIQUE,
            ip_address VARCHAR(64) DEFAULT '127.0.0.1',
            user_agent VARCHAR(255) DEFAULT '',
            is_active TINYINT(1) DEFAULT 1,
            login_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_cs_cust (customer_id, is_active, id)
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

        "CREATE TABLE IF NOT EXISTS all_orders (
            order_id INT AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(64) NOT NULL,
            org_id INT NOT NULL DEFAULT 1,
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

        "CREATE TABLE IF NOT EXISTS all_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            org_id INT NOT NULL DEFAULT 1,
            module VARCHAR(64) NOT NULL,
            action VARCHAR(120) NOT NULL,
            `desc` TEXT,
            ip_address VARCHAR(64) DEFAULT '127.0.0.1',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_logs_user (org_id, user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($ddl as $sql) {
        $pdo->exec($sql);
    }
}

function seed_customer_portal_if_empty(PDO $pdo): void
{
    $cnt = (int)($pdo->query("SELECT COUNT(*) AS c FROM all_users WHERE LOWER(role) IN ('customer','client')")->fetch()['c'] ?? 0);
    if ($cnt > 0) {
        return;
    }

    $oid = 1;
    $pdo->prepare("INSERT IGNORE INTO all_users (user_name, user_pwd, role, org_id, user_status, created_by, updated_by) VALUES ('customer@abpt.in', ?, 'customer', ?, 'active', 'Apex Process Industries', 'system')")
        ->execute([hash_password_abpt('Customer@123'), $oid]);
    $cuId = (int)($pdo->query("SELECT user_id FROM all_users WHERE user_name = 'customer@abpt.in' LIMIT 1")->fetch()['user_id'] ?? 0);
    if (!$cuId) {
        return;
    }

    $pdo->prepare("INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by) VALUES ('INV-26-101', '2026-11-18', 'Paid', 'Apex Process Industries', 1.0000, 'SO-26-4102', 100000, 118000, 0, 'Aarav Mehta', 'PO/APEX/26-740', 'CASE-2589', 'system', 'system')")->execute();
    $pdo->prepare("INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES ('INV-26-101', 'VLV-SS-12', 'SS316L Diaphragm Valve 1/2\"', '84818030', 10, 10000, 18, 100000)")->execute();

    $pdo->prepare("INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by) VALUES ('INV-26-102', '2026-12-05', 'Partial', 'Apex Process Industries', 1.0000, 'SO-26-5210', 160000, 188800, 94400, 'Aarav Mehta', 'PO/APEX/26-881', 'CASE-2601', 'system', 'system')")->execute();
    $pdo->prepare("INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES ('INV-26-102', 'REG-PR-04', 'Sanitary Back Pressure Regulator', '84811000', 4, 40000, 18, 160000)")->execute();

    $pdo->prepare("INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by) VALUES ('INV-26-103', '2026-12-16', 'Unpaid', 'Apex Process Industries', 1.0000, 'SO-26-5488', 150000, 177000, 177000, 'Aarav Mehta', 'PO/APEX/26-919', 'CASE-2603', 'system', 'system')")->execute();
    $pdo->prepare("INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES ('INV-26-103', 'PTX-316-08', 'Digital Pressure Transmitter 0-10 Bar', '90262000', 10, 15000, 18, 150000)")->execute();

    $ordersSeed = [
        ['SO-26-5210', '2026-12-01', 'SS316L Diaphragm Valve 1/2"', '316L Electropolished Pneumatic Diaphragm Valve', 20, 12, 12250, 245000, 'Aarav Mehta', '2026-11-28', 'PO/APEX/26-881', 'CASE-2601', 147000, 98000, '2027-01-05', 'Dispatched'],
        ['SO-26-5312', '2026-12-08', 'Coriolis Mass Flow Meter DN25', 'High Accuracy SS316L Mass Flow Meter with HART', 4, 0, 45000, 180000, 'Aarav Mehta', '2026-12-06', 'PO/APEX/26-904', 'CASE-2602', 0, 180000, '2027-01-14', 'PO Recd / SO Confirmation'],
        ['SO-26-5488', '2026-12-12', 'Digital Pressure Transmitter 0-10 Bar', 'Tri-Clamp Sanitary 4-20mA Transmitter', 12, 6, 8000, 96000, 'Aarav Mehta', '2026-12-10', 'PO/APEX/26-919', 'CASE-2603', 48000, 48000, '2027-01-02', 'In Manufacturing'],
    ];
    $ordStmt = $pdo->prepare(
        "INSERT INTO all_orders (order_no, org_id, order_date, item_name, item_desc, qty_ordered, qty_invoiced, item_rate, item_total, exchange_rate, order_subtotal, order_total, sales_person, customer_po_date, customer_po_no, caseno, invoiced_amt, balance_amt, approx_delivery_date, order_status, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1.0000, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'customer@abpt.in', 'system')"
    );
    foreach ($ordersSeed as $o) {
        $ordStmt->execute([$o[0], $oid, $o[1], $o[2], $o[3], $o[4], $o[5], $o[6], $o[7], $o[7], round($o[7] * 1.18, 2), $o[8], $o[9], $o[10], $o[11], $o[12], $o[13], $o[14], $o[15]]);
    }
}

function log_audit(int $orgId, ?int $userId, string $actorName, string $module, string $action, string $entityType = '', string $entityId = '', string $details = '', ?string $ip = null): void
{
    $clientIp = $ip ?? ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $descParts = trim($entityType . ' ' . $entityId);
    if ($details !== '') {
        $descParts = $descParts !== '' ? ($descParts . ' — ' . $details) : $details;
    }
    exec_run(
        'INSERT INTO all_logs (user_id, org_id, module, action, `desc`, ip_address, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId, $orgId, $module, $action, $descParts, $clientIp, $actorName]
    );
}
