<?php
/*
 * include/tables.php — Table Name Constants & Schema Guard (matches new3/include/tables.php)
 * Change a table name here once and every query across the portal uses it.
 */

define('tbl_users',           'all_users');
define('tbl_sessions',        'customer_sessions');
define('tbl_invoices',        'all_invoices');
define('tbl_invoice_details', 'invoice_details');
define('tbl_orders',          'all_orders');
define('tbl_logs',            'all_logs');

/**
 * Ensures required portal tables and columns exist once per request and returns the PDO instance.
 * Used in: db.php (query_all, exec_run, table_columns)
 */
function ensure_db()
{
    static $ready = false;
    $pdo = get_pdo();
    if ($ready) {
        return $pdo;
    }

    $row = $pdo->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name IN ('all_users', 'all_invoices', 'invoice_details', 'all_orders', 'customer_sessions', 'all_logs')"
    )->fetch();
    $cnt = isset($row['cnt']) ? (int)$row['cnt'] : 0;
    if ($cnt < 6) {
        init_schema($pdo);
    }

    ensure_column($pdo, tbl_users, 'account_name', "VARCHAR(255) NOT NULL DEFAULT '' AFTER user_name");
    ensure_column($pdo, tbl_invoices, 'due_date', "VARCHAR(20) DEFAULT '' AFTER invoice_date");
    ensure_column($pdo, tbl_invoices, 'transporter_name', "VARCHAR(200) DEFAULT '' AFTER caseno");
    ensure_column($pdo, tbl_invoices, 'tracking_no', "VARCHAR(120) DEFAULT '' AFTER transporter_name");
    ensure_column($pdo, tbl_invoice_details, 'item_desc', 'TEXT AFTER item_name');

    $ready = true;
    return $pdo;
}

/**
 * Adds a column to $table if it does not already exist in the current database.
 * Used in: include/tables.php (ensure_db)
 */
function ensure_column(PDO $pdo, $table, $column, $definition)
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS cnt FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?"
    );
    $stmt->execute(array($table, $column));
    $row = $stmt->fetch();
    if ((isset($row['cnt']) ? (int)$row['cnt'] : 0) === 0) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

/**
 * Creates all core portal tables if missing (all_users, customer_sessions, all_invoices, invoice_details, all_orders, all_logs).
 * Used in: include/tables.php (ensure_db)
 */
function init_schema(PDO $pdo)
{
    $ddl = array(
        "CREATE TABLE IF NOT EXISTS " . tbl_users . " (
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

        "CREATE TABLE IF NOT EXISTS " . tbl_sessions . " (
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

        "CREATE TABLE IF NOT EXISTS " . tbl_invoices . " (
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

        "CREATE TABLE IF NOT EXISTS " . tbl_invoice_details . " (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_no VARCHAR(64) NOT NULL,
            item_name VARCHAR(255) NOT NULL,
            item_desc TEXT,
            qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            line_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            KEY idx_id_invno (invoice_no),
            KEY idx_id_item (item_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS " . tbl_orders . " (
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
            expected_date VARCHAR(20) DEFAULT '',
            order_status VARCHAR(64) DEFAULT 'Open',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(150) DEFAULT 'system',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(150) DEFAULT 'system',
            KEY idx_all_orders_org (org_id, caseno, order_date),
            KEY idx_all_orders_po (customer_po_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS " . tbl_logs . " (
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
    );
    foreach ($ddl as $sql) {
        $pdo->exec($sql);
    }
}
