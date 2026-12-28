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

    // Ensure account_name column exists on all_users for existing live DBs
    $colStmt = $pdo->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'all_users'
           AND column_name = 'account_name'"
    );
    if ((int)($colStmt->fetch()['cnt'] ?? 0) === 0) {
        $pdo->exec("ALTER TABLE all_users ADD COLUMN account_name VARCHAR(255) NOT NULL DEFAULT '' AFTER user_name");
    }

    $dueColStmt = $pdo->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'all_invoices'
           AND column_name = 'due_date'"
    );
    if ((int)($dueColStmt->fetch()['cnt'] ?? 0) === 0) {
        $pdo->exec("ALTER TABLE all_invoices ADD COLUMN due_date VARCHAR(20) DEFAULT '' AFTER invoice_date");
    }

    $descColStmt = $pdo->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'invoice_details'
           AND column_name = 'item_desc'"
    );
    if ((int)($descColStmt->fetch()['cnt'] ?? 0) === 0) {
        $pdo->exec("ALTER TABLE invoice_details ADD COLUMN item_desc TEXT AFTER item_name");
    }

    foreach (['transporter_name' => "VARCHAR(200) DEFAULT '' AFTER caseno", 'tracking_no' => "VARCHAR(120) DEFAULT '' AFTER transporter_name"] as $invCol => $invColDef) {
        $invColStmt = $pdo->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = 'all_invoices'
               AND column_name = " . $pdo->quote($invCol)
        );
        if ((int)($invColStmt->fetch()['cnt'] ?? 0) === 0) {
            $pdo->exec("ALTER TABLE all_invoices ADD COLUMN `$invCol` $invColDef");
        }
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
            account_name VARCHAR(255) NOT NULL DEFAULT '',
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
            due_date VARCHAR(20) DEFAULT '',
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
            transporter_name VARCHAR(200) DEFAULT '',
            tracking_no VARCHAR(120) DEFAULT '',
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
            item_code VARCHAR(80) DEFAULT '',
            item_name VARCHAR(255) NOT NULL,
            item_desc TEXT,
            hsn_code VARCHAR(32) DEFAULT '',
            qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            gst_rate DECIMAL(6,2) DEFAULT 18.00,
            line_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            KEY idx_id_invno (invoice_no),
            KEY idx_id_item (item_name)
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

    $oid = 347; // all_accts.acct_id = 347
    $acctCode = 'C10331';
    $acctName = 'Flowserve India Controls Pvt. Ltd_Whitefield';

    $pdo->prepare("INSERT IGNORE INTO all_users (user_name, account_name, user_pwd, role, org_id, user_status, created_by, updated_by) VALUES (?, ?, ?, 'customer', ?, 'active', 'Harsh', 'Ajith')")
        ->execute([$acctCode, $acctName, hash_password_abpt('flow123'), $oid]);
    $cuId = (int)($pdo->query("SELECT user_id FROM all_users WHERE user_name = 'C10331' LIMIT 1")->fetch()['user_id'] ?? 0);
    if (!$cuId) {
        return;
    }

    $invoicesSeed = [
        // FY 2025-2026 Closed POs from abptone_new_mis.all_leads (acct_id = 347)
        ['INV-25-247569', '2025-07-02', 'Paid', 'SO-247569', 88000.00, 103840.00, 0.00, 'Sandesh', '1365391', '247569', 'FTK-316-VLV', 'Purchase Order Received No 1365391', '84818030', 10, 8800.00],
        ['INV-25-247648', '2025-07-15', 'Paid', 'SO-247648', 58785.00, 69366.30, 0.00, 'Sandesh', '1366681', '247648', 'FTK-FIT-01', 'Purchase Order No received 1366681', '73072900', 15, 3919.00],
        ['INV-25-247746', '2025-07-29', 'Paid', 'SO-247746', 124000.00, 146320.00, 0.00, 'Sandesh', '1368107', '247746', 'FTK-TUB-10', 'Purchase Order Received 1368107', '73044100', 20, 6200.00],
        ['INV-25-247857', '2025-08-18', 'Paid', 'SO-247857', 250000.00, 295000.00, 0.00, 'Sandesh', '1369811', '247857', 'FTK-MNF-25', 'Purchase Order received 1369811', '84818030', 25, 10000.00],
        ['INV-25-247915', '2025-08-29', 'Paid', 'SO-247915', 500000.00, 590000.00, 0.00, 'Sandesh', '1370350', '247915', 'FTK-ASSY-50', 'PO Recd 1370350', '84818030', 50, 10000.00],
        ['INV-25-248201', '2025-11-01', 'Paid', 'SO-248201', 261896.00, 309037.28, 0.00, 'Sandesh', '1374992', '248201', 'FTK-TUB-22', 'Purchase Order 1374992', '73044100', 32, 8184.25],
        ['INV-25-248412', '2025-12-10', 'Paid', 'SO-248412', 100000.00, 118000.00, 0.00, 'Sandesh', '1377451', '248412', 'FTK-FIT-12', 'Purchase Order Recd 1377451', '73072900', 20, 5000.00],
        ['INV-26-248891', '2026-03-28', 'Paid', 'SO-248891', 225000.00, 265500.00, 0.00, 'Basveshwar', 'RFQ-248891', '248891', 'FTK-TUB-38', 'FITOK Make Tube', '73044100', 45, 5000.00],
        // FY 2026-2027 Orders from abptone_new_mis.all_leads (acct_id = 347)
        ['INV-26-249152', '2026-05-12', 'Paid', 'SO-249152', 150000.00, 177000.00, 0.00, 'Ajith', 'PO-249152', '249152', 'FTK-TUB-3812', '3/8 & 1/2 Tubing', '73044100', 30, 5000.00],
        ['INV-26-249353', '2026-06-18', 'Paid', 'SO-249353', 7000.00, 8260.00, 0.00, 'Ajith', '1390996', '249353', 'FTK-FIT-06', 'Flowserve Bangalore PO# 1390996', '73072900', 10, 700.00],
        ['INV-26-249486', '2026-07-04', 'Paid', 'SO-249486', 7000.00, 8260.00, 0.00, 'Ajith', '1392071', '249486', 'FTK-FIT-08', 'Flowserve PO # 1392071', '73072900', 10, 700.00],
        ['INV-26-249660', '2026-08-05', 'Partial', 'SO-249660', 100000.00, 118000.00, 59000.00, 'Ajith', '1394709', '249660', 'FTK-VLV-394', 'Flowserve PO. No. 1394709', '84818030', 20, 5000.00],
        ['INV-26-249750', '2026-08-18', 'Unpaid', 'SO-249750', 125000.00, 147500.00, 147500.00, 'Ajith', '1396251', '249750', 'FTK-PKG-625', 'Flowserve PO #1396251', '84818030', 10, 12500.00],
    ];

    $invStmt = $pdo->prepare(
        "INSERT IGNORE INTO all_invoices (invoice_no, invoice_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, created_by, updated_by)
         VALUES (?, ?, ?, ?, 1.0000, ?, ?, ?, ?, ?, ?, ?, ?, 'system')"
    );
    $detStmt = $pdo->prepare(
        "INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total)
         VALUES (?, ?, ?, ?, ?, ?, 18.00, ?)"
    );
    foreach ($invoicesSeed as $iv) {
        $invStmt->execute([$iv[0], $iv[1], $iv[2], $acctName, $iv[3], $iv[4], $iv[5], $iv[6], $iv[7], $iv[8], $iv[9], $acctCode]);
        $detStmt->execute([$iv[0], $iv[10], $iv[11], $iv[12], $iv[13], $iv[14], $iv[4]]);
    }

    $ordersSeed = [
        ['SO-249816', '2026-08-24', 'FITOK Tubing', 'FITOK tubing (Enquiry / Execution Lot)', 20, 0, 5000.00, 100000.00, 'Ajith', '2026-08-24', 'PO-249816', '249816', 0.00, 100000.00, '2026-09-25', 'PO Recd / SO Confirmation'],
        ['SO-249750', '2026-08-12', 'Flowserve PO #1396251', 'Flowserve PO #1396251 — FOR ORDER PROCESS', 25, 10, 10000.00, 250000.00, 'Ajith', '2026-08-12', '1396251', '249750', 100000.00, 150000.00, '2026-09-15', 'In Manufacturing'],
        ['SO-249660', '2026-07-30', 'Flowserve PO. No. 1394709', 'Flowserve PO. No. 1394709 — Tube Fittings & Valves', 40, 20, 5000.00, 200000.00, 'Ajith', '2026-07-30', '1394709', '249660', 100000.00, 100000.00, '2026-09-05', 'Dispatched'],
        ['SO-249600', '2026-07-20', '12mm FITOK Tubing', '12mm FITOK Tubing (Indiamart / Standard Lot)', 100, 0, 500.00, 50000.00, 'Ajith', '2026-07-20', 'PO-249600', '249600', 0.00, 50000.00, '2026-09-10', 'PO Recd / SO Confirmation'],
        ['SO-249531', '2026-07-04', 'FITOK Tubing - Germany & China COO', 'FITOK Tubing - germany & china COO', 40, 10, 5000.00, 200000.00, 'Ajith', '2026-07-04', 'PO-249531', '249531', 50000.00, 150000.00, '2026-09-20', 'InProcess'],
        ['SO-249486', '2026-06-29', 'Flowserve PO # 1392071', 'Flowserve PO # 1392071', 10, 10, 700.00, 7000.00, 'Ajith', '2026-06-29', '1392071', '249486', 7000.00, 0.00, '2026-07-04', 'Delivered'],
        ['SO-249353', '2026-06-11', 'Flowserve Bangalore PO# 1390996', 'Flowserve Bangalore PO# 1390996', 10, 10, 700.00, 7000.00, 'Ajith', '2026-06-11', '1390996', '249353', 7000.00, 0.00, '2026-06-18', 'Delivered'],
    ];
    $ordCols = array_map(
        static fn($r) => strtolower((string)$r['Field']),
        $pdo->query("SHOW COLUMNS FROM all_orders")->fetchAll()
    );
    if (in_array('org_id', $ordCols, true) && in_array('order_no', $ordCols, true)) {
        $ordStmt = $pdo->prepare(
            "INSERT INTO all_orders (order_no, org_id, order_date, item_name, item_desc, qty_ordered, qty_invoiced, item_rate, item_total, exchange_rate, order_subtotal, order_total, sales_person, customer_po_date, customer_po_no, caseno, invoiced_amt, balance_amt, approx_delivery_date, order_status, created_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1.0000, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'system')"
        );
        foreach ($ordersSeed as $o) {
            $ordStmt->execute([$o[0], $oid, $o[1], $o[2], $o[3], $o[4], $o[5], $o[6], $o[7], $o[7], round($o[7] * 1.18, 2), $o[8], $o[9], $o[10], $o[11], $o[12], $o[13], $o[14], $o[15], $acctCode]);
        }
    }
}

function resolve_mis_db_config(): array
{
    return [
        'host' => app_env('MIS_DB_HOST', 'localhost'),
        'port' => (int)app_env('MIS_DB_PORT', '3306'),
        'database' => app_env('MIS_DB_NAME', ''),
        'user' => app_env('MIS_DB_USER', ''),
        'password' => app_env('MIS_DB_PASS', ''),
    ];
}

function is_mis_db_configured(): bool
{
    $c = resolve_mis_db_config();
    return $c['database'] !== '' && $c['user'] !== '';
}

function get_mis_pdo(): PDO
{
    $c = resolve_mis_db_config();
    if ($c['database'] === '' || $c['user'] === '') {
        throw new RuntimeException('MIS DB credentials are not configured (MIS_DB_NAME / MIS_DB_USER).');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['database']);
    return new PDO($dsn, $c['user'], $c['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 6,
    ]);
}

function normalize_mis_invoice_status(string $rawStatus, float $total, float $balance): string
{
    $s = strtolower(trim($rawStatus));
    if ($balance <= 0.01 || $s === 'paid' || $s === 'closed') {
        return 'Paid';
    }
    if ($s === 'partially_paid' || $s === 'partial' || ($total > 0 && $balance > 0.01 && $balance < ($total - 0.01))) {
        return 'Partial';
    }
    if ($s === 'overdue') {
        return 'Overdue';
    }
    return 'Unpaid';
}

function sync_customer_from_mis(PDO $localPdo, int $acctId = 347): array
{
    if (!is_mis_db_configured()) {
        return ['synced' => false, 'reason' => 'MIS DB not configured in .env'];
    }

    $misPdo = get_mis_pdo();
    $acctStmt = $misPdo->prepare("SELECT acct_id, acct_name, acct_code, created_by, sales_person FROM all_accts WHERE acct_id = ? LIMIT 1");
    $acctStmt->execute([$acctId]);
    $acct = $acctStmt->fetch();
    if (!$acct) {
        return ['synced' => false, 'reason' => 'Account ID ' . $acctId . ' not found in MIS all_accts'];
    }

    $acctName = trim((string)$acct['acct_name']);
    $acctCode = trim((string)($acct['acct_code'] ?: ('CUST-' . $acctId)));
    $createdBy = trim((string)($acct['created_by'] ?: 'system'));
    $salesPerson = trim((string)($acct['sales_person'] ?: 'system'));

    // Ensure user exists / has account_name synced
    $uChk = $localPdo->prepare("SELECT user_id FROM all_users WHERE org_id = ? OR LOWER(user_name) = LOWER(?) LIMIT 1");
    $uChk->execute([$acctId, $acctCode]);
    if ($uRow = $uChk->fetch()) {
        $localPdo->prepare("UPDATE all_users SET user_name = ?, account_name = ?, org_id = ?, updated_by = 'mis_sync' WHERE user_id = ?")
            ->execute([$acctCode, $acctName, $acctId, (int)$uRow['user_id']]);
    }

    // Fetch real invoices from trading_invoices
    $invRowsStmt = $misPdo->prepare(
        "SELECT invoice_date, invoice_no, invoice_status, customer_name, exchange_rate,
                so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person,
                customer_po_no, caseno, payment_due_date,
                item_name, item_desc, item_hsn, item_qty, item_price, item_tax_percent, item_total
         FROM trading_invoices
         WHERE LOWER(COALESCE(invoice_status, '')) NOT IN ('void', 'draft', 'cancelled')
           AND (
               LOWER(customer_name) = LOWER(?)
               OR caseno IN (SELECT CAST(lead_no AS CHAR) FROM all_leads WHERE acct_id = ?)
           )
         ORDER BY invoice_date DESC, invoice_no DESC"
    );
    $invRowsStmt->execute([$acctName, $acctId]);
    $rawRows = $invRowsStmt->fetchAll();

    $grouped = [];
    foreach ($rawRows as $r) {
        $invNo = trim((string)($r['invoice_no'] ?? ''));
        if ($invNo === '') {
            continue;
        }
        $ex = (float)($r['exchange_rate'] ?: 1.0);
        if ($ex <= 0) {
            $ex = 1.0;
        }
        if (!isset($grouped[$invNo])) {
            $sub = round((float)($r['invoice_subtotal'] ?? 0) * $ex, 2);
            $tot = round((float)($r['invoice_total'] ?? 0) * $ex, 2);
            $bal = round((float)($r['invoice_balance'] ?? 0) * $ex, 2);
            $grouped[$invNo] = [
                'invoice_no' => $invNo,
                'invoice_date' => trim((string)($r['invoice_date'] ?? '')),
                'due_date' => trim((string)($r['payment_due_date'] ?? '')),
                'invoice_status' => normalize_mis_invoice_status((string)($r['invoice_status'] ?? ''), $tot, $bal),
                'customer_name' => $acctName,
                'exchange_rate' => $ex,
                'so_no' => trim((string)($r['so_no'] ?? '')),
                'invoice_subtotal' => $sub,
                'invoice_total' => $tot,
                'invoice_balance' => $bal,
                'sales_person' => trim((string)($r['sales_person'] ?: $salesPerson)),
                'customer_po_no' => trim((string)($r['customer_po_no'] ?? '')),
                'caseno' => trim((string)($r['caseno'] ?? '')),
                'lines' => [],
            ];
        }
        $itemName = trim((string)($r['item_name'] ?? ''));
        $lineQty = (float)($r['item_qty'] ?? 0);
        $linePrice = round((float)($r['item_price'] ?? 0) * $ex, 2);
        $lineTotal = round((float)($r['item_total'] ?? 0) * $ex, 2);
        if ($itemName !== '' || $lineTotal > 0) {
            $grouped[$invNo]['lines'][] = [
                'item_code' => trim((string)($r['item_hsn'] ?: 'TRD-ITEM')),
                'item_name' => $itemName ?: trim((string)($r['item_desc'] ?: 'Trading Supply')),
                'hsn_code' => trim((string)($r['item_hsn'] ?? '')),
                'qty' => $lineQty > 0 ? $lineQty : 1,
                'unit_price' => $linePrice,
                'gst_rate' => (float)($r['item_tax_percent'] ?: 18.0),
                'line_total' => $lineTotal,
            ];
        }
    }

    $shipMap = [];
    if ($grouped) {
        $invList = array_keys($grouped);
        $ph = implode(',', array_fill(0, count($invList), '?'));
        $shipStmt = $misPdo->prepare(
            "SELECT TRIM(invoice_no) AS invoice_no,
                    COALESCE(NULLIF(MAX(TRIM(transporter_name)), ''), NULLIF(MAX(TRIM(carrier_name)), ''), '') AS transporter_name,
                    COALESCE(NULLIF(MAX(TRIM(tracking_no)), ''), '') AS tracking_no
             FROM trading_shipments
             WHERE TRIM(invoice_no) IN ($ph)
             GROUP BY TRIM(invoice_no)"
        );
        $shipStmt->execute($invList);
        foreach ($shipStmt->fetchAll() as $sr) {
            $shipMap[(string)$sr['invoice_no']] = $sr;
        }
        $dispStmt = $misPdo->prepare(
            "SELECT TRIM(invoice_no) AS invoice_no,
                    COALESCE(NULLIF(MAX(TRIM(transporter_name)), ''), '') AS transporter_name,
                    COALESCE(NULLIF(MAX(TRIM(tracking_no)), ''), '') AS tracking_no
             FROM trading_dispatch_pdf_sync
             WHERE TRIM(invoice_no) IN ($ph)
             GROUP BY TRIM(invoice_no)"
        );
        $dispStmt->execute($invList);
        foreach ($dispStmt->fetchAll() as $dr) {
            $kInv = (string)$dr['invoice_no'];
            if (!isset($shipMap[$kInv])) {
                $shipMap[$kInv] = $dr;
            } else {
                if (trim((string)$shipMap[$kInv]['transporter_name']) === '') {
                    $shipMap[$kInv]['transporter_name'] = $dr['transporter_name'];
                }
                if (trim((string)$shipMap[$kInv]['tracking_no']) === '') {
                    $shipMap[$kInv]['tracking_no'] = $dr['tracking_no'];
                }
            }
        }
    }

    if (count($grouped) > 0) {
        $localPdo->prepare(
            "DELETE FROM invoice_details WHERE invoice_no IN (SELECT invoice_no FROM all_invoices WHERE LOWER(customer_name) = LOWER(?) OR created_by = ?)"
        )->execute([$acctName, $acctCode]);
        $localPdo->prepare(
            "DELETE FROM all_invoices WHERE LOWER(customer_name) = LOWER(?) OR created_by = ?"
        )->execute([$acctName, $acctCode]);

        $insInv = $localPdo->prepare(
            "INSERT INTO all_invoices (invoice_no, invoice_date, due_date, invoice_status, customer_name, exchange_rate, so_no, invoice_subtotal, invoice_total, invoice_balance, sales_person, customer_po_no, caseno, transporter_name, tracking_no, created_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'mis_sync', 'mis_sync')"
        );
        $insDet = $localPdo->prepare(
            "INSERT INTO invoice_details (invoice_no, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($grouped as $inv) {
            $sh = $shipMap[$inv['invoice_no']] ?? ['transporter_name' => '', 'tracking_no' => ''];
            $insInv->execute([
                $inv['invoice_no'], $inv['invoice_date'], $inv['due_date'], $inv['invoice_status'],
                $inv['customer_name'], $inv['exchange_rate'], $inv['so_no'], $inv['invoice_subtotal'],
                $inv['invoice_total'], $inv['invoice_balance'], $inv['sales_person'],
                $inv['customer_po_no'], $inv['caseno'],
                trim((string)($sh['transporter_name'] ?? '')),
                trim((string)($sh['tracking_no'] ?? '')),
            ]);
            foreach ($inv['lines'] as $ln) {
                $insDet->execute([
                    $inv['invoice_no'], $ln['item_code'], $ln['item_name'], $ln['hsn_code'],
                    $ln['qty'], $ln['unit_price'], $ln['gst_rate'], $ln['line_total'],
                ]);
            }
        }
    }

    return [
        'synced' => true,
        'acct_id' => $acctId,
        'acct_code' => $acctCode,
        'account_name' => $acctName,
        'invoices_synced' => count($grouped),
    ];
}

function sync_invoice_details_from_mis(PDO $localPdo, int $acctId = 347): array
{
    if (!is_mis_db_configured()) {
        return ['synced' => false, 'reason' => 'MIS DB not configured in .env'];
    }

    $misPdo = get_mis_pdo();
    $invNos = $localPdo->query("SELECT DISTINCT invoice_no FROM all_invoices WHERE TRIM(invoice_no) != ''")->fetchAll(PDO::FETCH_COLUMN);
    $rawRows = [];

    if ($invNos) {
        $placeholders = implode(',', array_fill(0, count($invNos), '?'));
        $stmt = $misPdo->prepare(
            "SELECT invoice_no, item_name, item_desc, item_hsn, item_qty, item_price, item_tax_percent, item_total, exchange_rate
             FROM trading_invoices
             WHERE LOWER(COALESCE(invoice_status, '')) NOT IN ('void', 'draft', 'cancelled')
               AND TRIM(invoice_no) IN ($placeholders)
             ORDER BY invoice_date DESC, invoice_no DESC"
        );
        $stmt->execute(array_values(array_map('trim', $invNos)));
        $rawRows = $stmt->fetchAll();
    } else {
        $acctStmt = $misPdo->prepare("SELECT acct_name FROM all_accts WHERE acct_id = ? LIMIT 1");
        $acctStmt->execute([$acctId]);
        $acctName = trim((string)($acctStmt->fetch()['acct_name'] ?? ''));
        if ($acctName !== '') {
            $stmt = $misPdo->prepare(
                "SELECT invoice_no, item_name, item_desc, item_hsn, item_qty, item_price, item_tax_percent, item_total, exchange_rate
                 FROM trading_invoices
                 WHERE LOWER(COALESCE(invoice_status, '')) NOT IN ('void', 'draft', 'cancelled')
                   AND (LOWER(TRIM(customer_name)) = LOWER(TRIM(?)) OR caseno IN (SELECT CAST(lead_no AS CHAR) FROM all_leads WHERE acct_id = ?))
                 ORDER BY invoice_date DESC, invoice_no DESC"
            );
            $stmt->execute([$acctName, $acctId]);
            $rawRows = $stmt->fetchAll();
        }
    }

    if (!$rawRows) {
        return ['synced' => false, 'reason' => 'No matching line items found in trading_invoices'];
    }

    $localPdo->exec("TRUNCATE TABLE invoice_details");
    $insDet = $localPdo->prepare(
        "INSERT INTO invoice_details (invoice_no, item_code, item_name, item_desc, hsn_code, qty, unit_price, gst_rate, line_total)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $inserted = 0;
    foreach ($rawRows as $r) {
        $invNo = trim((string)($r['invoice_no'] ?? ''));
        if ($invNo === '') {
            continue;
        }
        $ex = (float)($r['exchange_rate'] ?: 1.0);
        if ($ex <= 0) {
            $ex = 1.0;
        }
        $itemName = trim((string)($r['item_name'] ?? ''));
        $itemDesc = trim((string)($r['item_desc'] ?? ''));
        $lineQty = (float)($r['item_qty'] ?? 0);
        $linePrice = round((float)($r['item_price'] ?? 0) * $ex, 2);
        $lineTotal = round((float)($r['item_total'] ?? 0) * $ex, 2);
        if ($itemName === '' && $itemDesc === '' && $lineTotal <= 0) {
            continue;
        }
        $insDet->execute([
            $invNo,
            trim((string)($r['item_hsn'] ?: 'TRD-ITEM')),
            $itemName !== '' ? $itemName : ($itemDesc !== '' ? $itemDesc : 'Trading Supply'),
            $itemDesc,
            trim((string)($r['item_hsn'] ?? '')),
            $lineQty > 0 ? $lineQty : 1,
            $linePrice,
            (float)($r['item_tax_percent'] ?: 18.0),
            $lineTotal,
        ]);
        $inserted++;
    }

    return ['synced' => true, 'rows_inserted' => $inserted];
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
