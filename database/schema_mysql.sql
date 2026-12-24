-- ============================================================================
-- ABPT CRM & Customer Portal — Complete MySQL / MariaDB Schema
-- Target Database: rahulrsk_abptone (cPanel phpMyAdmin)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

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

-- Seed 7 Standard CRM Roles
INSERT IGNORE INTO roles (role_key, role_name, description) VALUES
('SuperAdmin', 'Super Admin', 'Initial workspace creator with full governance, role & company control'),
('Admin', 'Admin', 'Workspace administrator for staff, RBAC, CRM rules & module configuration'),
('Director', 'Director', 'Executive analytics, pipeline revenue forecasting & approvals'),
('SalesManager', 'Sales Manager', 'Sales team oversight, lead routing, follow-up SLA & quote review'),
('SalesPerson', 'Sales Person', 'Assigned accounts, contacts, leads pipeline & daily follow-ups'),
('QuotationMaker', 'Quotation Maker', 'RFQ handling, quotation creation, revisions & item pricing'),
('ItemMasterManager', 'Item Master Manager', 'Item master catalog, custom columns, locations, Excel import & barcodes');

SET FOREIGN_KEY_CHECKS = 1;
