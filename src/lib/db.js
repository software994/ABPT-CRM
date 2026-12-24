import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { DatabaseSync } from 'node:sqlite';

const DEFAULT_CPANEL_DATA = '/home/rahulrsk/abpt_data';
const DATA_DIR =
  process.env.ABPT_DATA_DIR ||
  (fs.existsSync(DEFAULT_CPANEL_DATA) ? DEFAULT_CPANEL_DATA : path.join(process.cwd(), 'data'));
const DB_PATH = path.join(DATA_DIR, 'abpt_crm.sqlite');

const globalForDb = globalThis;

export function getDb() {
  if (!fs.existsSync(DATA_DIR)) {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  }
  if (!globalForDb.__abptDb || !fs.existsSync(DB_PATH)) {
    const db = new DatabaseSync(DB_PATH);
    db.exec(`
      PRAGMA journal_mode = WAL;
      PRAGMA synchronous = NORMAL;
      PRAGMA foreign_keys = ON;
    `);
    initSchema(db);
    seedRolesIfEmpty(db);
    seedCustomerPortalIfEmpty(db);
    globalForDb.__abptDb = db;
  }
  return globalForDb.__abptDb;
}

export function resetDbConnection() {
  if (globalForDb.__abptDb) {
    try {
      globalForDb.__abptDb.close();
    } catch {}
    globalForDb.__abptDb = null;
  }
}

function initSchema(db) {
  db.exec(`
    CREATE TABLE IF NOT EXISTS organizations (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_code TEXT UNIQUE NOT NULL,
      company_name TEXT NOT NULL,
      gstin TEXT DEFAULT '',
      financial_year TEXT DEFAULT '2026-2027',
      currency TEXT DEFAULT 'INR',
      warehouse_name TEXT DEFAULT 'Main Warehouse',
      location_format TEXT DEFAULT 'Zone-Aisle-Rack-Bin',
      location_separator TEXT DEFAULT '-',
      location_segments_json TEXT DEFAULT '["Zone","Aisle","Rack","Bin"]',
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS roles (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      role_key TEXT UNIQUE NOT NULL,
      role_name TEXT NOT NULL,
      description TEXT DEFAULT ''
    );

    CREATE TABLE IF NOT EXISTS role_permissions (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      role_id INTEGER NOT NULL,
      module_key TEXT NOT NULL,
      can_view INTEGER DEFAULT 1,
      can_create INTEGER DEFAULT 0,
      can_edit INTEGER DEFAULT 0,
      can_approve INTEGER DEFAULT 0,
      can_delete INTEGER DEFAULT 0,
      UNIQUE(role_id, module_key),
      FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS staff (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      emp_code TEXT NOT NULL,
      full_name TEXT NOT NULL,
      email TEXT UNIQUE NOT NULL,
      phone TEXT DEFAULT '',
      password_hash TEXT NOT NULL,
      role_id INTEGER NOT NULL,
      branch TEXT DEFAULT 'Head Office',
      is_active INTEGER DEFAULT 1,
      onboarding_done INTEGER DEFAULT 0,
      tutorial_done INTEGER DEFAULT 0,
      theme_key TEXT DEFAULT 'cobalt',
      custom_primary TEXT DEFAULT '#044c9d',
      custom_accent TEXT DEFAULT '#0ca1f6',
      custom_sidebar TEXT DEFAULT '#02264e',
      header_layout TEXT DEFAULT 'horizontal',
      font_scale TEXT DEFAULT 'small',
      leads_view_pref TEXT DEFAULT 'accordion',
      dismissed_welcome INTEGER DEFAULT 0,
      created_at TEXT DEFAULT (datetime('now')),
      FOREIGN KEY(org_id) REFERENCES organizations(id) ON DELETE CASCADE,
      FOREIGN KEY(role_id) REFERENCES roles(id)
    );

    CREATE TABLE IF NOT EXISTS staff_sessions (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      session_token TEXT UNIQUE NOT NULL,
      staff_id INTEGER NOT NULL,
      ip_address TEXT DEFAULT '127.0.0.1',
      user_agent TEXT DEFAULT '',
      is_active INTEGER DEFAULT 1,
      login_at TEXT DEFAULT (datetime('now')),
      last_seen_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS accounts (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      acct_code TEXT NOT NULL,
      acct_name TEXT NOT NULL,
      industry TEXT DEFAULT '',
      gstin TEXT DEFAULT '',
      city TEXT DEFAULT '',
      phone TEXT DEFAULT '',
      credit_limit REAL DEFAULT 0,
      health_score INTEGER DEFAULT 85,
      owner_id INTEGER,
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS contacts (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      account_id INTEGER,
      assigned_sales_id INTEGER,
      full_name TEXT NOT NULL,
      designation TEXT DEFAULT '',
      email TEXT DEFAULT '',
      phone TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS leads (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      caseno TEXT NOT NULL,
      title TEXT NOT NULL,
      customer_po_no TEXT DEFAULT '',
      item_name TEXT DEFAULT '',
      item_desc TEXT DEFAULT '',
      order_qty REAL DEFAULT 0,
      delivery_qty REAL DEFAULT 0,
      expected_date TEXT DEFAULT '',
      account_id INTEGER,
      contact_id INTEGER,
      assigned_sales_id INTEGER,
      lead_quality TEXT DEFAULT 'Raw',
      lead_source TEXT DEFAULT 'Direct',
      stage TEXT DEFAULT 'New',
      expected_value REAL DEFAULT 0,
      probability INTEGER DEFAULT 20,
      next_followup_date TEXT DEFAULT '',
      priority TEXT DEFAULT 'Medium',
      notes TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now')),
      updated_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS lead_activities (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      lead_id INTEGER NOT NULL,
      caseno TEXT DEFAULT '',
      activity_type TEXT NOT NULL,
      summary TEXT NOT NULL,
      notes TEXT DEFAULT '',
      next_followup_date TEXT DEFAULT '',
      staff_id INTEGER,
      staff_name TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now'))
    );

    -- Master-Detail Pair: Quotes + Quote Details
    CREATE TABLE IF NOT EXISTS quotes (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      quote_no TEXT NOT NULL,
      revision_no INTEGER DEFAULT 1,
      quote_date TEXT NOT NULL,
      lead_id INTEGER,
      caseno TEXT DEFAULT '',
      customer_name TEXT NOT NULL,
      sales_person TEXT DEFAULT '',
      created_by INTEGER,
      status TEXT DEFAULT 'Draft',
      validity_days INTEGER DEFAULT 15,
      subtotal REAL DEFAULT 0,
      tax_total REAL DEFAULT 0,
      grand_total REAL DEFAULT 0,
      notes TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS quote_details (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      quote_id INTEGER NOT NULL,
      item_id INTEGER,
      item_code TEXT NOT NULL,
      item_name TEXT NOT NULL,
      make TEXT DEFAULT '',
      hsn_code TEXT DEFAULT '',
      qty REAL NOT NULL,
      unit_price REAL NOT NULL,
      gst_rate REAL DEFAULT 18,
      line_total REAL NOT NULL,
      FOREIGN KEY(quote_id) REFERENCES quotes(id) ON DELETE CASCADE
    );

    -- Item Master & Warehouse Bin Schema
    CREATE TABLE IF NOT EXISTS item_custom_columns (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      col_key TEXT NOT NULL,
      col_label TEXT NOT NULL,
      col_type TEXT DEFAULT 'text',
      sort_order INTEGER DEFAULT 0,
      UNIQUE(org_id, col_key)
    );

    CREATE TABLE IF NOT EXISTS items (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      item_code TEXT NOT NULL,
      barcode TEXT DEFAULT '',
      name TEXT NOT NULL,
      description TEXT DEFAULT '',
      make TEXT DEFAULT '',
      category TEXT DEFAULT '',
      hsn_code TEXT DEFAULT '',
      unit TEXT DEFAULT 'PCS',
      stock_qty REAL DEFAULT 0,
      allocated_qty REAL DEFAULT 0,
      reorder_level REAL DEFAULT 5,
      unit_cost REAL DEFAULT 0,
      selling_price REAL DEFAULT 0,
      gst_rate REAL DEFAULT 18,
      location_zone TEXT DEFAULT 'General',
      warehouse_bin TEXT DEFAULT '',
      custom_data_json TEXT DEFAULT '{}',
      updated_at TEXT DEFAULT (datetime('now')),
      UNIQUE(org_id, item_code)
    );

    CREATE TABLE IF NOT EXISTS stock_movements (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      item_id INTEGER NOT NULL,
      item_code TEXT NOT NULL,
      item_name TEXT NOT NULL,
      movement_type TEXT NOT NULL,
      qty_change REAL NOT NULL,
      balance_after REAL NOT NULL,
      location_code TEXT DEFAULT '',
      guidance_note TEXT DEFAULT '',
      reference_no TEXT DEFAULT '',
      staff_name TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS notifications (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      target_staff_id INTEGER DEFAULT 0,
      sender_name TEXT DEFAULT 'System',
      title TEXT NOT NULL,
      message TEXT NOT NULL,
      category TEXT DEFAULT 'General',
      route TEXT DEFAULT '/dashboard',
      is_read INTEGER DEFAULT 0,
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS module_settings (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      module_key TEXT NOT NULL,
      setting_key TEXT NOT NULL,
      setting_label TEXT NOT NULL,
      setting_value TEXT DEFAULT '',
      setting_type TEXT DEFAULT 'text',
      UNIQUE(org_id, module_key, setting_key)
    );

    CREATE TABLE IF NOT EXISTS audit_logs (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      staff_id INTEGER,
      staff_name TEXT DEFAULT 'System',
      module TEXT NOT NULL,
      action TEXT NOT NULL,
      entity_type TEXT DEFAULT '',
      entity_id TEXT DEFAULT '',
      details TEXT DEFAULT '',
      ip_address TEXT DEFAULT '127.0.0.1',
      created_at TEXT DEFAULT (datetime('now'))
    );

    -- Customer Portal Users & Sessions
    CREATE TABLE IF NOT EXISTS customer_users (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      account_id INTEGER NOT NULL,
      full_name TEXT NOT NULL,
      email TEXT UNIQUE NOT NULL,
      phone TEXT DEFAULT '',
      password_hash TEXT NOT NULL,
      is_active INTEGER DEFAULT 1,
      theme_key TEXT DEFAULT 'cobalt',
      custom_primary TEXT DEFAULT '#044c9d',
      custom_accent TEXT DEFAULT '#0ca1f6',
      custom_sidebar TEXT DEFAULT '#02264e',
      header_layout TEXT DEFAULT 'horizontal',
      font_scale TEXT DEFAULT 'small',
      created_at TEXT DEFAULT (datetime('now')),
      FOREIGN KEY(org_id) REFERENCES organizations(id) ON DELETE CASCADE,
      FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS customer_sessions (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      customer_id INTEGER NOT NULL,
      session_token TEXT UNIQUE NOT NULL,
      ip_address TEXT DEFAULT '127.0.0.1',
      user_agent TEXT DEFAULT '',
      is_active INTEGER DEFAULT 1,
      login_at TEXT DEFAULT (datetime('now')),
      last_seen_at TEXT DEFAULT (datetime('now'))
    );

    -- Master-Detail Pair: Invoices + Invoice Details & Balance Payments
    CREATE TABLE IF NOT EXISTS invoices (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      account_id INTEGER,
      po_no TEXT DEFAULT '',
      invoice_no TEXT NOT NULL,
      invoice_date TEXT NOT NULL,
      due_date TEXT DEFAULT '',
      caseno TEXT DEFAULT '',
      quote_no TEXT DEFAULT '',
      customer_name TEXT NOT NULL,
      subtotal REAL DEFAULT 0,
      tax_total REAL DEFAULT 0,
      grand_total REAL DEFAULT 0,
      paid_amount REAL DEFAULT 0,
      status TEXT DEFAULT 'Unpaid',
      notes TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS invoice_details (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      invoice_id INTEGER NOT NULL,
      item_code TEXT NOT NULL,
      item_name TEXT NOT NULL,
      hsn_code TEXT DEFAULT '',
      qty REAL NOT NULL,
      unit_price REAL NOT NULL,
      gst_rate REAL DEFAULT 18,
      line_total REAL NOT NULL,
      FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS payments (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      account_id INTEGER,
      invoice_id INTEGER NOT NULL,
      payment_no TEXT NOT NULL,
      payment_date TEXT NOT NULL,
      amount REAL NOT NULL,
      payment_mode TEXT DEFAULT 'UPI',
      reference_no TEXT DEFAULT '',
      paid_by_name TEXT DEFAULT '',
      status TEXT DEFAULT 'Completed',
      notes TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now')),
      FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
    );

    -- Support Tickets & Replies
    CREATE TABLE IF NOT EXISTS support_tickets (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      account_id INTEGER,
      customer_id INTEGER,
      ticket_no TEXT NOT NULL,
      subject TEXT NOT NULL,
      category TEXT DEFAULT 'Technical Support',
      caseno TEXT DEFAULT '',
      invoice_no TEXT DEFAULT '',
      customer_name TEXT NOT NULL,
      priority TEXT DEFAULT 'Medium',
      status TEXT DEFAULT 'Open',
      sla_due TEXT DEFAULT '',
      description TEXT DEFAULT '',
      created_at TEXT DEFAULT (datetime('now')),
      updated_at TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS ticket_replies (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      org_id INTEGER NOT NULL,
      ticket_id INTEGER NOT NULL,
      sender_type TEXT NOT NULL,
      sender_name TEXT NOT NULL,
      message TEXT NOT NULL,
      created_at TEXT DEFAULT (datetime('now')),
      FOREIGN KEY(ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE
    );

    -- High-scale indexes for 1,000-2,000+ leads/month & fast item search
    CREATE INDEX IF NOT EXISTS idx_leads_org_stage ON leads(org_id, stage, id DESC);
    CREATE INDEX IF NOT EXISTS idx_leads_org_sales ON leads(org_id, assigned_sales_id, stage);
    CREATE INDEX IF NOT EXISTS idx_leads_org_followup ON leads(org_id, next_followup_date);
    CREATE INDEX IF NOT EXISTS idx_leads_org_quality ON leads(org_id, lead_quality);
    CREATE INDEX IF NOT EXISTS idx_contacts_org_acct ON contacts(org_id, account_id, assigned_sales_id);
    CREATE INDEX IF NOT EXISTS idx_accounts_org ON accounts(org_id, id DESC);
    CREATE INDEX IF NOT EXISTS idx_quotes_org_status ON quotes(org_id, status, id DESC);
    CREATE INDEX IF NOT EXISTS idx_items_org_code ON items(org_id, item_code, make);
    CREATE INDEX IF NOT EXISTS idx_audit_org ON audit_logs(org_id, id DESC);
    CREATE INDEX IF NOT EXISTS idx_invoices_org_acct ON invoices(org_id, account_id, id DESC);
    CREATE INDEX IF NOT EXISTS idx_payments_org_inv ON payments(org_id, invoice_id, id DESC);
    CREATE INDEX IF NOT EXISTS idx_tickets_org_acct ON support_tickets(org_id, account_id, id DESC);
  `);
}

function seedRolesIfEmpty(db) {
  const count = db.prepare('SELECT COUNT(*) AS c FROM roles').get().c;
  if (count > 0) return;

  const roles = [
    ['SuperAdmin', 'Super Admin', 'Initial workspace creator with full governance, role & company control'],
    ['Admin', 'Admin', 'Workspace administrator for staff, RBAC, CRM rules & module configuration'],
    ['Director', 'Director', 'Executive analytics, pipeline revenue forecasting & approvals'],
    ['SalesManager', 'Sales Manager', 'Sales team oversight, lead routing, follow-up SLA & quote review'],
    ['SalesPerson', 'Sales Person', 'Assigned accounts, contacts, leads pipeline & daily follow-ups'],
    ['QuotationMaker', 'Quotation Maker', 'RFQ handling, quotation creation, revisions & item pricing'],
    ['ItemMasterManager', 'Item Master Manager', 'Item master catalog, custom columns, locations, Excel import & barcodes'],
  ];

  const insertRole = db.prepare('INSERT INTO roles (role_key, role_name, description) VALUES (?, ?, ?)');
  const insertPerm = db.prepare(
    'INSERT INTO role_permissions (role_id, module_key, can_view, can_create, can_edit, can_approve, can_delete) VALUES (?, ?, ?, ?, ?, ?, ?)'
  );

  const modules = ['leads', 'accounts', 'contacts', 'followups', 'quotes', 'items', 'team', 'settings', 'audit'];

  for (const [key, name, desc] of roles) {
    const info = insertRole.run(key, name, desc);
    const roleId = Number(info.lastInsertRowid);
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
      insertPerm.run(roleId, mod, v, c, e, a, d);
    }
  }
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

export function seedDefaultSettings(db, orgId) {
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
  const stmt = db.prepare(
    'INSERT OR IGNORE INTO module_settings (org_id, module_key, setting_key, setting_label, setting_value, setting_type) VALUES (?, ?, ?, ?, ?, ?)'
  );
  for (const row of defaults) {
    stmt.run(orgId, ...row);
  }
}

export function logAudit(db, orgId, staffId, staffName, module, action, entityType = '', entityId = '', details = '', ip = '127.0.0.1') {
  db.prepare(
    'INSERT INTO audit_logs (org_id, staff_id, staff_name, module, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
  ).run(orgId, staffId, staffName, module, action, entityType, String(entityId), details, ip);
}

export function notifyOrg(db, orgId, senderName, title, message, category = 'General', route = '/dashboard', targetStaffId = 0) {
  db.prepare(
    'INSERT INTO notifications (org_id, target_staff_id, sender_name, title, message, category, route) VALUES (?, ?, ?, ?, ?, ?, ?)'
  ).run(orgId, targetStaffId, senderName, title, message, category, route);
}

function seedCustomerPortalIfEmpty(db) {
  const custCount = db.prepare('SELECT COUNT(*) AS c FROM customer_users').get().c;
  if (custCount > 0) return;

  // Ensure default organization ORG-1001 exists (still 0 staff so SuperAdmin signup stays open)
  let org = db.prepare("SELECT id FROM organizations WHERE org_code = 'ORG-1001'").get();
  if (!org) {
    const info = db.prepare("INSERT INTO organizations (org_code, company_name) VALUES ('ORG-1001', 'A B Process Tech')").run();
    org = { id: Number(info.lastInsertRowid) };
    seedDefaultSettings(db, org.id);
  }
  const oid = org.id;

  // Sample Customer Account for Customer Portal
  const acctInfo = db.prepare(`
    INSERT INTO accounts (org_id, acct_code, acct_name, industry, gstin, city, phone, credit_limit, health_score)
    VALUES (?, 'ACC-101', 'Apex Process Industries', 'Pharmaceuticals & Chemical', '24AABCA4521K1Z8', 'Ahmedabad', '+91 98250 11223', 1500000, 92)
  `).run(oid);
  const acctId = Number(acctInfo.lastInsertRowid);

  // Ready Customer Portal Login: customer@abpt.in / Customer@123
  const cuInfo = db.prepare(`
    INSERT INTO customer_users (org_id, account_id, full_name, email, phone, password_hash)
    VALUES (?, ?, 'Rohan Desai', 'customer@abpt.in', '+91 98250 11223', ?)
  `).run(oid, acctId, hashPassword('Customer@123'));
  const cuId = Number(cuInfo.lastInsertRowid);

  // Ongoing Cases linked to this customer account
  const caseStmt = db.prepare(`
    INSERT INTO leads (org_id, caseno, title, customer_po_no, item_name, item_desc, order_qty, delivery_qty, expected_date, account_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, priority, notes)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Direct', ?, ?, ?, ?, ?, ?)
  `);
  caseStmt.run(oid, 'CASE-2601', 'Cleanroom High-Purity Valve Package', 'PO/APEX/26-881', 'SS316L Diaphragm Valve 1/2"', '316L Electropolished Pneumatic Diaphragm Valve', 20, 12, '2027-01-05', acctId, 'Hot', 'Negotiation', 245000, 85, '2026-12-28', 'High', '12 units dispatched; 8 remaining in assembly');
  caseStmt.run(oid, 'CASE-2602', 'Mass Flow Meter Skid Assembly', 'PO/APEX/26-904', 'Coriolis Mass Flow Meter DN25', 'High Accuracy SS316L Mass Flow Meter with HART', 4, 0, '2027-01-14', acctId, 'SQL', 'RFQ', 180000, 50, '2026-12-30', 'Medium', 'Technical datasheet shared with plant team');
  caseStmt.run(oid, 'CASE-2603', 'Sanitary Pressure Transmitter Lot', 'PO/APEX/26-919', 'Digital Pressure Transmitter 0-10 Bar', 'Tri-Clamp Sanitary 4-20mA Transmitter', 12, 6, '2027-01-02', acctId, 'SQL', 'Quote Revision', 96000, 75, '2026-12-29', 'Medium', 'Lot 1 delivered; Lot 2 under calibration');

  // Invoices (Paid, Partial with balance, Unpaid with balance)
  const invStmt = db.prepare(`
    INSERT INTO invoices (org_id, account_id, po_no, invoice_no, invoice_date, due_date, caseno, quote_no, customer_name, subtotal, tax_total, grand_total, paid_amount, status, notes)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Apex Process Industries', ?, ?, ?, ?, ?, ?)
  `);
  const detStmt = db.prepare(`
    INSERT INTO invoice_details (invoice_id, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total)
    VALUES (?, ?, ?, ?, ?, ?, 18, ?)
  `);

  const inv1 = Number(invStmt.run(oid, acctId, 'PO/APEX/26-740', 'INV-26-101', '2026-11-18', '2026-12-03', 'CASE-2589', 'QT-26-4102', 100000, 18000, 118000, 118000, 'Paid', 'Settled via NEFT').lastInsertRowid);
  detStmt.run(inv1, 'VLV-SS-12', 'SS316L Diaphragm Valve 1/2"', '84818030', 10, 10000, 100000);

  const inv2 = Number(invStmt.run(oid, acctId, 'PO/APEX/26-881', 'INV-26-102', '2026-12-05', '2026-12-20', 'CASE-2601', 'QT-26-5210', 160000, 28800, 188800, 94400, 'Partial', '50% advance received; balance due').lastInsertRowid);
  detStmt.run(inv2, 'REG-PR-04', 'Sanitary Back Pressure Regulator', '84811000', 4, 40000, 160000);

  const inv3 = Number(invStmt.run(oid, acctId, 'PO/APEX/26-919', 'INV-26-103', '2026-12-16', '2026-12-31', 'CASE-2603', 'QT-26-5488', 150000, 27000, 177000, 0, 'Unpaid', 'Net 15 days payment terms').lastInsertRowid);
  detStmt.run(inv3, 'PTX-316-08', 'Digital Pressure Transmitter 0-10 Bar', '90262000', 10, 15000, 150000);

  // Payment Receipts
  db.prepare(`
    INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
    VALUES (?, ?, ?, 'PAY-26-901', '2026-11-25', 118000, 'NEFT / RTGS', 'HDFCN263291044', 'Rohan Desai', 'Completed', 'Full settlement for INV-26-101')
  `).run(oid, acctId, inv1);
  db.prepare(`
    INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
    VALUES (?, ?, ?, 'PAY-26-902', '2026-12-08', 94400, 'UPI', 'UPI63428910221', 'Rohan Desai', 'Completed', '50% advance against INV-26-102')
  `).run(oid, acctId, inv2);

  // Support Tickets + Replies
  const tkt1 = Number(db.prepare(`
    INSERT INTO support_tickets (org_id, account_id, customer_id, ticket_no, subject, category, caseno, invoice_no, customer_name, priority, status, sla_due, description)
    VALUES (?, ?, ?, 'TKT-26-401', 'Need Calibration Certificate for Batch #44', 'Documentation', 'CASE-2601', 'INV-26-102', 'Apex Process Industries', 'High', 'Open', '24 hrs', 'Please share traceable calibration test certificate for our QA audit.')
  `).run(oid, acctId, cuId).lastInsertRowid);
  db.prepare(`
    INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message)
    VALUES (?, ?, 'customer', 'Rohan Desai', 'Uploaded PO ref; kindly send the calibration certificate PDF before dispatch.')
  `).run(oid, tkt1);

  db.prepare(`
    INSERT INTO support_tickets (org_id, account_id, customer_id, ticket_no, subject, category, caseno, invoice_no, customer_name, priority, status, sla_due, description)
    VALUES (?, ?, ?, 'TKT-26-402', 'Schedule Commissioning Engineer Visit', 'Service & Field', 'CASE-2602', '', 'Apex Process Industries', 'Medium', 'In Progress', '48 hrs', 'Requesting engineer visit next Tuesday for skid loop check.')
  `).run(oid, acctId, cuId);
}
