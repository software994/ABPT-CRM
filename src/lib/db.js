import crypto from 'crypto';
import mysql from 'mysql2/promise';

const globalForDb = globalThis;

function resolveBridgeConfig() {
  const url = String(process.env.DB_BRIDGE_URL || '').trim();
  const key = String(process.env.DB_BRIDGE_KEY || '').trim();
  return {
    enabled: Boolean(url),
    url,
    key,
  };
}

function resolveDbConfig() {
  const rawUrl = process.env.DATABASE_URL || process.env.MYSQL_URL || '';
  if (rawUrl) {
    try {
      const parsed = new URL(rawUrl);
      const sslParam = parsed.searchParams.get('ssl-mode') || parsed.searchParams.get('ssl') || '';
      const useSsl =
        process.env.DB_SSL === 'true' ||
        process.env.DB_SSL === '1' ||
        ['true', '1', 'required', 'REQUIRED'].includes(sslParam);

      return {
        host: parsed.hostname || 'localhost',
        port: Number(parsed.port || 3306),
        database: parsed.pathname ? parsed.pathname.replace(/^\//, '') : 'rahulrsk_abptone',
        user: decodeURIComponent(parsed.username || ''),
        password: decodeURIComponent(parsed.password || ''),
        sslEnabled: useSsl,
        source: 'DATABASE_URL',
      };
    } catch {
      // Fall back to discrete env vars if URL is malformed
    }
  }

  const host = process.env.DB_HOST || process.env.MYSQL_HOST || 'localhost';
  const port = Number(process.env.DB_PORT || process.env.MYSQL_PORT || 3306);
  const database = process.env.DB_NAME || process.env.MYSQL_DATABASE || 'rahulrsk_abptone';
  const user = process.env.DB_USER || process.env.MYSQL_USER || '';
  const password = process.env.DB_PASS || process.env.DB_PASSWORD || process.env.MYSQL_PASSWORD || '';
  const sslEnabled = process.env.DB_SSL === 'true' || process.env.DB_SSL === '1';

  return {
    host,
    port,
    database,
    user,
    password,
    sslEnabled,
    source: process.env.DB_HOST ? 'DB_ENV' : process.env.MYSQL_HOST ? 'MYSQL_ENV' : 'DEFAULT',
  };
}

export function getDbConfigSummary() {
  const bridge = resolveBridgeConfig();
  if (bridge.enabled) {
    let bridgeHost = bridge.url;
    try {
      bridgeHost = new URL(bridge.url).host;
    } catch {}
    return {
      mode: 'https_bridge',
      host: bridgeHost,
      port: 443,
      database: process.env.DB_NAME || 'rahulrsk_abptone',
      userConfigured: Boolean(bridge.key),
      passwordConfigured: Boolean(bridge.key),
      sslEnabled: bridge.url.startsWith('https://'),
      source: 'DB_BRIDGE_URL',
      configured: Boolean(bridge.url && bridge.key),
    };
  }

  const cfg = resolveDbConfig();
  return {
    mode: 'direct_mysql',
    host: cfg.host,
    port: cfg.port,
    database: cfg.database,
    userConfigured: Boolean(cfg.user),
    passwordConfigured: Boolean(cfg.password),
    sslEnabled: cfg.sslEnabled,
    source: cfg.source,
    configured: Boolean(cfg.host && cfg.database && cfg.user),
  };
}

export function formatDbError(err) {
  const code = err?.code || 'DB_ERROR';
  const message = err?.message || 'Database connection failed';
  let hint = 'Verify DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS in Vercel Project Environment Variables.';

  if (code === 'BRIDGE_AUTH_ERROR') {
    hint = 'DB_BRIDGE_KEY in Vercel does not match BRIDGE_SECRET inside cpanel-bridge/abpt-db-bridge.php.';
  } else if (code === 'BRIDGE_HTTP_ERROR') {
    hint = 'Ensure abpt-db-bridge.php is uploaded to cPanel public_html and DB_BRIDGE_URL is correct.';
  } else if (code === 'ETIMEDOUT' || code === 'ECONNREFUSED' || code === 'EHOSTUNREACH') {
    hint = 'MySQL port 3306 is unreachable from Vercel. Either open port 3306 in server firewall OR set DB_BRIDGE_URL + DB_BRIDGE_KEY using cpanel-bridge/abpt-db-bridge.php.';
  } else if (code === 'ENOTFOUND') {
    hint = 'DB_HOST hostname could not be resolved. Use the server IP or valid MySQL hostname.';
  } else if (code === 'ER_ACCESS_DENIED_ERROR') {
    hint = 'Invalid MySQL username/password or missing remote host permission (% in cPanel Remote MySQL) / ALL PRIVILEGES on the database.';
  } else if (code === 'ER_BAD_DB_ERROR') {
    hint = 'Database does not exist. Verify DB_NAME matches the exact prefixed cPanel database name (e.g. rahulrsk_abptone).';
  } else if (code === 'ER_CON_COUNT_ERROR' || code === 'ER_TOO_MANY_USER_CONNECTIONS') {
    hint = 'MySQL connection limit reached. Lower DB_POOL_LIMIT (default 3 on Vercel).';
  }

  return { code, message, hint };
}

async function callBridge(action, payload = {}) {
  const bridge = resolveBridgeConfig();
  if (!bridge.url || !bridge.key) {
    const err = new Error('DB_BRIDGE_URL or DB_BRIDGE_KEY is missing.');
    err.code = 'BRIDGE_HTTP_ERROR';
    throw err;
  }

  const encoded = Buffer.from(JSON.stringify({ action, ...payload }), 'utf8').toString('base64');
  let res;
  try {
    res = await fetch(bridge.url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Bridge-Key': bridge.key,
        Authorization: `Bearer ${bridge.key}`,
      },
      body: JSON.stringify({ b64: encoded }),
      cache: 'no-store',
      signal: AbortSignal.timeout(15000),
    });
  } catch (fetchErr) {
    const err = new Error(fetchErr?.message || 'Bridge network failure');
    err.code = fetchErr?.name === 'TimeoutError' ? 'ETIMEDOUT' : 'BRIDGE_HTTP_ERROR';
    throw err;
  }

  const data = await res.json().catch(() => ({ ok: false, error: `Invalid bridge JSON (HTTP ${res.status})` }));
  if (!res.ok || !data.ok) {
    const err = new Error(data.error || `Bridge HTTP ${res.status}`);
    err.code = res.status === 401 ? 'BRIDGE_AUTH_ERROR' : data.code || 'BRIDGE_HTTP_ERROR';
    throw err;
  }
  return data;
}

function createBridgeAdapter() {
  return {
    isBridge: true,
    async execute(sql, params = []) {
      const data = await callBridge('exec', { sql, params });
      if (/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i.test(sql)) {
        return [data.rows || []];
      }
      return [{ insertId: Number(data.insertId || 0), affectedRows: Number(data.affectedRows || 0) }];
    },
    async query(sql) {
      const trimmed = String(sql || '').trim();
      if (/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i.test(trimmed) && !trimmed.includes(';\n')) {
        const data = await callBridge('exec', { sql: trimmed, params: [] });
        return [data.rows || []];
      }
      await callBridge('batch', { sql: trimmed });
      return [[]];
    },
  };
}

function getPool() {
  const bridge = resolveBridgeConfig();
  if (bridge.enabled) {
    if (!globalForDb.__abptBridgeAdapter) {
      globalForDb.__abptBridgeAdapter = createBridgeAdapter();
    }
    return globalForDb.__abptBridgeAdapter;
  }
  if (!globalForDb.__abptMysqlPool) {
    const cfg = resolveDbConfig();
    if (!cfg.user) {
      const err = new Error('MySQL credentials are not configured (missing DB_USER / DATABASE_URL).');
      err.code = 'MISSING_DB_CONFIG';
      throw err;
    }

    const poolConfig = {
      host: cfg.host,
      port: cfg.port,
      database: cfg.database,
      user: cfg.user,
      password: cfg.password,
      waitForConnections: true,
      connectionLimit: Number(process.env.DB_POOL_LIMIT || (process.env.VERCEL ? 3 : 10)),
      maxIdle: 2,
      idleTimeout: 10000,
      connectTimeout: Number(process.env.DB_CONNECT_TIMEOUT || 15000),
      enableKeepAlive: true,
      keepAliveInitialDelay: 0,
      dateStrings: true,
      multipleStatements: true,
    };

    if (cfg.sslEnabled) {
      poolConfig.ssl = {
        rejectUnauthorized: process.env.DB_SSL_REJECT_UNAUTHORIZED === 'true',
      };
    }

    globalForDb.__abptMysqlPool = mysql.createPool(poolConfig);
  }
  return globalForDb.__abptMysqlPool;
}

export async function ensureDb() {
  const pool = getPool();
  if (!globalForDb.__abptMysqlReady) {
    globalForDb.__abptMysqlReady = (async () => {
      const [tblRows] = await pool.execute(
        `SELECT COUNT(*) AS cnt FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name IN ('organizations', 'roles', 'staff', 'leads', 'invoices', 'support_tickets')`
      );
      if (Number(tblRows[0]?.cnt || 0) < 6) {
        await initSchema(pool);
      }
      await seedRolesIfEmpty(pool);
      await seedCustomerPortalIfEmpty(pool);
      return pool;
    })().catch((err) => {
      globalForDb.__abptMysqlReady = null;
      throw err;
    });
  }
  return globalForDb.__abptMysqlReady;
}

export async function queryAll(sql, params = []) {
  const pool = await ensureDb();
  const [rows] = await pool.execute(sql, params);
  return rows;
}

export async function queryOne(sql, params = []) {
  const rows = await queryAll(sql, params);
  return rows[0] || null;
}

export async function execRun(sql, params = []) {
  const pool = await ensureDb();
  const [res] = await pool.execute(sql, params);
  return { insertId: Number(res.insertId || 0), affectedRows: Number(res.affectedRows || 0) };
}

export async function withTransaction(fn) {
  const pool = await ensureDb();
  if (pool.isBridge) {
    const tx = {
      async queryAll(sql, params = []) {
        const [rows] = await pool.execute(sql, params);
        return rows;
      },
      async queryOne(sql, params = []) {
        const [rows] = await pool.execute(sql, params);
        return rows[0] || null;
      },
      async execRun(sql, params = []) {
        const [res] = await pool.execute(sql, params);
        return { insertId: Number(res.insertId || 0), affectedRows: Number(res.affectedRows || 0) };
      },
    };
    return fn(tx);
  }
  const conn = await pool.getConnection();
  await conn.beginTransaction();
  const tx = {
    async queryAll(sql, params = []) {
      const [rows] = await conn.execute(sql, params);
      return rows;
    },
    async queryOne(sql, params = []) {
      const [rows] = await conn.execute(sql, params);
      return rows[0] || null;
    },
    async execRun(sql, params = []) {
      const [res] = await conn.execute(sql, params);
      return { insertId: Number(res.insertId || 0), affectedRows: Number(res.affectedRows || 0) };
    },
  };
  try {
    const out = await fn(tx);
    await conn.commit();
    return out;
  } catch (err) {
    await conn.rollback();
    throw err;
  } finally {
    conn.release();
  }
}

async function initSchema(pool) {
  await pool.query(`
    CREATE TABLE IF NOT EXISTS organizations (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS roles (
      id INT AUTO_INCREMENT PRIMARY KEY,
      role_key VARCHAR(64) NOT NULL UNIQUE,
      role_name VARCHAR(120) NOT NULL,
      description VARCHAR(255) DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS role_permissions (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS staff (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS staff_sessions (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS accounts (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS contacts (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS leads (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS lead_activities (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS quotes (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS quote_details (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS item_custom_columns (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      col_key VARCHAR(64) NOT NULL,
      col_label VARCHAR(120) NOT NULL,
      col_type VARCHAR(24) DEFAULT 'text',
      sort_order INT DEFAULT 0,
      UNIQUE KEY uq_icc_org_key (org_id, col_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS items (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS stock_movements (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS notifications (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS module_settings (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      module_key VARCHAR(64) NOT NULL,
      setting_key VARCHAR(80) NOT NULL,
      setting_label VARCHAR(180) NOT NULL,
      setting_value VARCHAR(255) DEFAULT '',
      setting_type VARCHAR(24) DEFAULT 'text',
      UNIQUE KEY uq_ms_org_key (org_id, module_key, setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS audit_logs (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      staff_id INT DEFAULT NULL,
      staff_name VARCHAR(150) DEFAULT 'System',
      module VARCHAR(64) NOT NULL,
      action VARCHAR(120) NOT NULL,
      entity_type VARCHAR(64) DEFAULT '',
      entity_id VARCHAR(80) DEFAULT '',
      details TEXT,
      ip_address VARCHAR(64) DEFAULT '127.0.0.1',
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      KEY idx_audit_org (org_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS customer_users (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      account_id INT NOT NULL,
      full_name VARCHAR(150) NOT NULL,
      email VARCHAR(190) NOT NULL UNIQUE,
      phone VARCHAR(40) DEFAULT '',
      password_hash VARCHAR(255) NOT NULL,
      is_active TINYINT(1) DEFAULT 1,
      theme_key VARCHAR(32) DEFAULT 'cobalt',
      custom_primary VARCHAR(16) DEFAULT '#044c9d',
      custom_accent VARCHAR(16) DEFAULT '#0ca1f6',
      custom_sidebar VARCHAR(16) DEFAULT '#02264e',
      header_layout VARCHAR(24) DEFAULT 'horizontal',
      font_scale VARCHAR(24) DEFAULT 'small',
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      CONSTRAINT fk_cu_org FOREIGN KEY (org_id) REFERENCES organizations(id) ON DELETE CASCADE,
      CONSTRAINT fk_cu_acct FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS customer_sessions (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      customer_id INT NOT NULL,
      session_token VARCHAR(96) NOT NULL UNIQUE,
      ip_address VARCHAR(64) DEFAULT '127.0.0.1',
      user_agent VARCHAR(255) DEFAULT '',
      is_active TINYINT(1) DEFAULT 1,
      login_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS invoices (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      account_id INT DEFAULT NULL,
      po_no VARCHAR(80) DEFAULT '',
      invoice_no VARCHAR(40) NOT NULL,
      invoice_date VARCHAR(20) NOT NULL,
      due_date VARCHAR(20) DEFAULT '',
      caseno VARCHAR(40) DEFAULT '',
      quote_no VARCHAR(40) DEFAULT '',
      customer_name VARCHAR(255) NOT NULL,
      subtotal DECIMAL(14,2) DEFAULT 0.00,
      tax_total DECIMAL(14,2) DEFAULT 0.00,
      grand_total DECIMAL(14,2) DEFAULT 0.00,
      paid_amount DECIMAL(14,2) DEFAULT 0.00,
      status VARCHAR(32) DEFAULT 'Unpaid',
      notes TEXT,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      KEY idx_invoices_org_acct (org_id, account_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS invoice_details (
      id INT AUTO_INCREMENT PRIMARY KEY,
      invoice_id INT NOT NULL,
      item_code VARCHAR(80) NOT NULL,
      item_name VARCHAR(255) NOT NULL,
      hsn_code VARCHAR(32) DEFAULT '',
      qty DECIMAL(12,2) NOT NULL,
      unit_price DECIMAL(14,2) NOT NULL,
      gst_rate DECIMAL(6,2) DEFAULT 18.00,
      line_total DECIMAL(14,2) NOT NULL,
      CONSTRAINT fk_id_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS payments (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      account_id INT DEFAULT NULL,
      invoice_id INT NOT NULL,
      payment_no VARCHAR(40) NOT NULL,
      payment_date VARCHAR(20) NOT NULL,
      amount DECIMAL(14,2) NOT NULL,
      payment_mode VARCHAR(40) DEFAULT 'UPI',
      reference_no VARCHAR(80) DEFAULT '',
      paid_by_name VARCHAR(150) DEFAULT '',
      status VARCHAR(32) DEFAULT 'Completed',
      notes TEXT,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      KEY idx_payments_org_inv (org_id, invoice_id, id),
      CONSTRAINT fk_pay_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS support_tickets (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      account_id INT DEFAULT NULL,
      customer_id INT DEFAULT NULL,
      ticket_no VARCHAR(40) NOT NULL,
      subject VARCHAR(255) NOT NULL,
      category VARCHAR(80) DEFAULT 'Technical Support',
      caseno VARCHAR(40) DEFAULT '',
      invoice_no VARCHAR(40) DEFAULT '',
      customer_name VARCHAR(255) NOT NULL,
      priority VARCHAR(24) DEFAULT 'Medium',
      status VARCHAR(32) DEFAULT 'Open',
      sla_due VARCHAR(32) DEFAULT '',
      description TEXT,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      KEY idx_tickets_org_acct (org_id, account_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS ticket_replies (
      id INT AUTO_INCREMENT PRIMARY KEY,
      org_id INT NOT NULL,
      ticket_id INT NOT NULL,
      sender_type VARCHAR(24) NOT NULL,
      sender_name VARCHAR(150) NOT NULL,
      message TEXT NOT NULL,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      CONSTRAINT fk_tr_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
  `);
}

async function seedRolesIfEmpty(pool) {
  const [cntRows] = await pool.execute('SELECT COUNT(*) AS c FROM roles');
  if (Number(cntRows[0]?.c || 0) >= 7) return;

  const roles = [
    ['SuperAdmin', 'Super Admin', 'Initial workspace creator with full governance, role & company control'],
    ['Admin', 'Admin', 'Workspace administrator for staff, RBAC, CRM rules & module configuration'],
    ['Director', 'Director', 'Executive analytics, pipeline revenue forecasting & approvals'],
    ['SalesManager', 'Sales Manager', 'Sales team oversight, lead routing, follow-up SLA & quote review'],
    ['SalesPerson', 'Sales Person', 'Assigned accounts, contacts, leads pipeline & daily follow-ups'],
    ['QuotationMaker', 'Quotation Maker', 'RFQ handling, quotation creation, revisions & item pricing'],
    ['ItemMasterManager', 'Item Master Manager', 'Item master catalog, custom columns, locations, Excel import & barcodes'],
  ];

  const modules = ['leads', 'accounts', 'contacts', 'followups', 'quotes', 'items', 'team', 'settings', 'audit'];

  for (const [key, name, desc] of roles) {
    await pool.execute('INSERT IGNORE INTO roles (role_key, role_name, description) VALUES (?, ?, ?)', [key, name, desc]);
    const [rLookup] = await pool.execute('SELECT id FROM roles WHERE role_key = ? LIMIT 1', [key]);
    const roleId = rLookup[0]?.id;
    if (!roleId) continue;

    for (const mod of modules) {
      let v = 1, c = 0, e = 0, a = 0, d = 0;
      if (key === 'SuperAdmin' || key === 'Admin') {
        c = 1; e = 1; a = 1; d = key === 'SuperAdmin' ? 1 : 0;
      } else if (key === 'Director') {
        c = ['leads', 'quotes'].includes(mod) ? 1 : 0;
        e = ['leads', 'quotes'].includes(mod) ? 1 : 0;
        a = 1;
      } else if (key === 'SalesManager') {
        c = ['leads', 'accounts', 'contacts', 'followups', 'quotes'].includes(mod) ? 1 : 0;
        e = ['leads', 'accounts', 'contacts', 'followups', 'quotes'].includes(mod) ? 1 : 0;
        a = ['leads', 'quotes'].includes(mod) ? 1 : 0;
        v = mod === 'settings' ? 0 : 1;
      } else if (key === 'SalesPerson') {
        c = ['leads', 'accounts', 'contacts', 'followups'].includes(mod) ? 1 : 0;
        e = ['leads', 'contacts', 'followups'].includes(mod) ? 1 : 0;
        v = ['leads', 'accounts', 'contacts', 'followups', 'quotes', 'items'].includes(mod) ? 1 : 0;
      } else if (key === 'QuotationMaker') {
        c = ['quotes'].includes(mod) ? 1 : 0;
        e = ['quotes', 'leads'].includes(mod) ? 1 : 0;
        v = ['leads', 'accounts', 'contacts', 'quotes', 'items'].includes(mod) ? 1 : 0;
      } else if (key === 'ItemMasterManager') {
        c = ['items'].includes(mod) ? 1 : 0;
        e = ['items'].includes(mod) ? 1 : 0;
        v = ['items', 'quotes', 'audit'].includes(mod) ? 1 : 0;
      }
      await pool.execute(
        'INSERT IGNORE INTO role_permissions (role_id, module_key, can_view, can_create, can_edit, can_approve, can_delete) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [roleId, mod, v, c, e, a, d]
      );
    }
  }
}

async function seedCustomerPortalIfEmpty(pool) {
  const [cntRows] = await pool.execute('SELECT COUNT(*) AS c FROM customer_users');
  if (Number(cntRows[0]?.c || 0) > 0) return;

  await pool.execute(
    "INSERT IGNORE INTO organizations (org_code, company_name, location_segments_json) VALUES ('ORG-1001', 'A B Process Tech', '[\"Zone\",\"Aisle\",\"Rack\",\"Bin\"]')"
  );
  const [orgRows] = await pool.execute("SELECT id FROM organizations WHERE org_code = 'ORG-1001' LIMIT 1");
  const oid = orgRows[0]?.id;
  if (!oid) return;
  await seedDefaultSettings(oid, pool);

  const [acctRes] = await pool.execute(
    "INSERT INTO accounts (org_id, acct_code, acct_name, industry, gstin, city, phone, credit_limit, health_score) VALUES (?, 'ACC-101', 'Apex Process Industries', 'Pharmaceuticals & Chemical', '24AABCA4521K1Z8', 'Ahmedabad', '+91 98250 11223', 1500000, 92)",
    [oid]
  );
  const acctId = acctRes.insertId;

  await pool.execute(
    "INSERT IGNORE INTO customer_users (org_id, account_id, full_name, email, phone, password_hash) VALUES (?, ?, 'Rohan Desai', 'customer@abpt.in', '+91 98250 11223', ?)",
    [oid, acctId, hashPassword('Customer@123')]
  );
  const [cuLookup] = await pool.execute("SELECT id FROM customer_users WHERE email = 'customer@abpt.in' LIMIT 1");
  const cuId = cuLookup[0]?.id;
  if (!cuId) return;

  const cases = [
    ['CASE-2601', 'Cleanroom High-Purity Valve Package', 'PO/APEX/26-881', 'SS316L Diaphragm Valve 1/2"', '316L Electropolished Pneumatic Diaphragm Valve', 20, 12, '2027-01-05', 'Hot', 'Negotiation', 245000, 85, '2026-12-28', 'High', '12 units dispatched; 8 remaining in assembly'],
    ['CASE-2602', 'Mass Flow Meter Skid Assembly', 'PO/APEX/26-904', 'Coriolis Mass Flow Meter DN25', 'High Accuracy SS316L Mass Flow Meter with HART', 4, 0, '2027-01-14', 'SQL', 'RFQ', 180000, 50, '2026-12-30', 'Medium', 'Technical datasheet shared with plant team'],
    ['CASE-2603', 'Sanitary Pressure Transmitter Lot', 'PO/APEX/26-919', 'Digital Pressure Transmitter 0-10 Bar', 'Tri-Clamp Sanitary 4-20mA Transmitter', 12, 6, '2027-01-02', 'SQL', 'Quote Revision', 96000, 75, '2026-12-29', 'Medium', 'Lot 1 delivered; Lot 2 under calibration'],
  ];
  for (const c of cases) {
    await pool.execute(
      `INSERT INTO leads (org_id, caseno, title, customer_po_no, item_name, item_desc, order_qty, delivery_qty, expected_date, account_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, priority, notes)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Direct', ?, ?, ?, ?, ?, ?)`,
      [oid, c[0], c[1], c[2], c[3], c[4], c[5], c[6], c[7], acctId, c[8], c[9], c[10], c[11], c[12], c[13], c[14]]
    );
  }

  const [inv1] = await pool.execute(
    "INSERT INTO invoices (org_id, account_id, po_no, invoice_no, invoice_date, due_date, caseno, quote_no, customer_name, subtotal, tax_total, grand_total, paid_amount, status, notes) VALUES (?, ?, 'PO/APEX/26-740', 'INV-26-101', '2026-11-18', '2026-12-03', 'CASE-2589', 'QT-26-4102', 'Apex Process Industries', 100000, 18000, 118000, 118000, 'Paid', 'Settled via NEFT')",
    [oid, acctId]
  );
  await pool.execute(
    "INSERT INTO invoice_details (invoice_id, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES (?, 'VLV-SS-12', 'SS316L Diaphragm Valve 1/2\"', '84818030', 10, 10000, 18, 100000)",
    [inv1.insertId]
  );

  const [inv2] = await pool.execute(
    "INSERT INTO invoices (org_id, account_id, po_no, invoice_no, invoice_date, due_date, caseno, quote_no, customer_name, subtotal, tax_total, grand_total, paid_amount, status, notes) VALUES (?, ?, 'PO/APEX/26-881', 'INV-26-102', '2026-12-05', '2026-12-20', 'CASE-2601', 'QT-26-5210', 'Apex Process Industries', 160000, 28800, 188800, 94400, 'Partial', '50% advance received; balance due')",
    [oid, acctId]
  );
  await pool.execute(
    "INSERT INTO invoice_details (invoice_id, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES (?, 'REG-PR-04', 'Sanitary Back Pressure Regulator', '84811000', 4, 40000, 18, 160000)",
    [inv2.insertId]
  );

  const [inv3] = await pool.execute(
    "INSERT INTO invoices (org_id, account_id, po_no, invoice_no, invoice_date, due_date, caseno, quote_no, customer_name, subtotal, tax_total, grand_total, paid_amount, status, notes) VALUES (?, ?, 'PO/APEX/26-919', 'INV-26-103', '2026-12-16', '2026-12-31', 'CASE-2603', 'QT-26-5488', 'Apex Process Industries', 150000, 27000, 177000, 0, 'Unpaid', 'Net 15 days payment terms')",
    [oid, acctId]
  );
  await pool.execute(
    "INSERT INTO invoice_details (invoice_id, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES (?, 'PTX-316-08', 'Digital Pressure Transmitter 0-10 Bar', '90262000', 10, 15000, 18, 150000)",
    [inv3.insertId]
  );

  await pool.execute(
    "INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes) VALUES (?, ?, ?, 'PAY-26-901', '2026-11-25', 118000, 'NEFT / RTGS', 'HDFCN263291044', 'Rohan Desai', 'Completed', 'Full settlement for INV-26-101')",
    [oid, acctId, inv1.insertId]
  );
  await pool.execute(
    "INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes) VALUES (?, ?, ?, 'PAY-26-902', '2026-12-08', 94400, 'UPI', 'UPI63428910221', 'Rohan Desai', 'Completed', '50% advance against INV-26-102')",
    [oid, acctId, inv2.insertId]
  );

  const [t1] = await pool.execute(
    "INSERT INTO support_tickets (org_id, account_id, customer_id, ticket_no, subject, category, caseno, invoice_no, customer_name, priority, status, sla_due, description) VALUES (?, ?, ?, 'TKT-26-401', 'Need Calibration Certificate for Batch #44', 'Documentation', 'CASE-2601', 'INV-26-102', 'Apex Process Industries', 'High', 'Open', '24 hrs', 'Please share traceable calibration test certificate for our QA audit.')",
    [oid, acctId, cuId]
  );
  await pool.execute(
    "INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, 'customer', 'Rohan Desai', 'Uploaded PO ref; kindly send the calibration certificate PDF before dispatch.')",
    [oid, t1.insertId]
  );
  await pool.execute(
    "INSERT INTO support_tickets (org_id, account_id, customer_id, ticket_no, subject, category, caseno, invoice_no, customer_name, priority, status, sla_due, description) VALUES (?, ?, ?, 'TKT-26-402', 'Schedule Commissioning Engineer Visit', 'Service & Field', 'CASE-2602', '', 'Apex Process Industries', 'Medium', 'In Progress', '48 hrs', 'Requesting engineer visit next Tuesday for skid loop check.')",
    [oid, acctId, cuId]
  );
}

export function hashPassword(password) {
  const salt = crypto.randomBytes(16).toString('hex');
  const derived = crypto.scryptSync(password, salt, 64).toString('hex');
  return `${salt}:${derived}`;
}

export function verifyPassword(password, storedHash) {
  const [salt, key] = String(storedHash || '').split(':');
  if (!salt || !key) return false;
  const derived = crypto.scryptSync(password, salt, 64);
  return crypto.timingSafeEqual(Buffer.from(key, 'hex'), derived);
}

export async function seedDefaultSettings(orgId, poolArg = null) {
  const pool = poolArg || (await ensureDb());
  const defaults = [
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
  for (const row of defaults) {
    await pool.execute(
      'INSERT IGNORE INTO module_settings (org_id, module_key, setting_key, setting_label, setting_value, setting_type) VALUES (?, ?, ?, ?, ?, ?)',
      [orgId, ...row]
    );
  }
}

export async function logAudit(orgId, staffId, staffName, module, action, entityType = '', entityId = '', details = '', ip = '127.0.0.1') {
  await execRun(
    'INSERT INTO audit_logs (org_id, staff_id, staff_name, module, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
    [orgId, staffId, staffName, module, action, entityType, String(entityId), details, ip]
  );
}

export async function notifyOrg(orgId, senderName, title, message, category = 'General', route = '/dashboard', targetStaffId = 0) {
  await execRun(
    'INSERT INTO notifications (org_id, target_staff_id, sender_name, title, message, category, route) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [orgId, targetStaffId, senderName, title, message, category, route]
  );
}
