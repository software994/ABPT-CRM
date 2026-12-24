import { getDb, hashPassword, verifyPassword, seedDefaultSettings, logAudit, notifyOrg } from '@/lib/db';
import {
  getAuthContext,
  createSessionToken,
  createCustomerSessionToken,
  withSessionCookie,
  clearSessionCookie,
  jsonOk,
  jsonErr,
} from '@/lib/auth';

export async function GET() {
  const { db, user, customer, org, perms } = await getAuthContext();
  const roles = db.prepare('SELECT id, role_key, role_name, description FROM roles ORDER BY id').all();
  const staffCount = db.prepare('SELECT COUNT(*) AS c FROM staff').get().c;
  return jsonOk({ user, customer, org, perms: perms || [], roles, has_accounts: staffCount > 0 });
}

export async function POST(req) {
  try {
    const body = await req.json();
    const action = body.action || '';
    const db = getDb();

    if (action === 'login') {
      const email = String(body.email || '').trim();
      const password = String(body.password || '');
      if (!email || !password) return jsonErr('Email and password are required.');

      // 1. Try Staff Login first
      const row = db.prepare('SELECT * FROM staff WHERE LOWER(email) = LOWER(?) LIMIT 1').get(email);
      if (row) {
        if (!verifyPassword(password, row.password_hash)) return jsonErr('Invalid email or password.', 401);
        if (!row.is_active) return jsonErr('This staff account is deactivated.', 403);

        const token = createSessionToken(db, row.org_id, row.id, req);
        logAudit(db, row.org_id, row.id, row.full_name, 'Auth', 'Login', 'Staff', row.emp_code, 'Signed in');
        notifyOrg(db, row.org_id, row.full_name, 'Team Member Online', `${row.full_name} signed in.`, 'Connectivity', '/team');

        const user = db.prepare('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?').get(row.id);
        const org = db.prepare('SELECT * FROM organizations WHERE id = ?').get(row.org_id);
        return withSessionCookie(jsonOk({ user, customer: null, org, user_type: 'staff' }), token);
      }

      // 2. Try Customer Portal Login
      const cust = db.prepare('SELECT * FROM customer_users WHERE LOWER(email) = LOWER(?) LIMIT 1').get(email);
      if (cust) {
        if (!verifyPassword(password, cust.password_hash)) return jsonErr('Invalid email or password.', 401);
        if (!cust.is_active) return jsonErr('Customer portal access is disabled.', 403);

        const token = createCustomerSessionToken(db, cust.org_id, cust.id, req);
        logAudit(db, cust.org_id, 0, cust.full_name, 'CustomerPortal', 'Customer Login', 'Customer', cust.email);

        const fullCust = db.prepare(`
          SELECT cu.*, a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit
          FROM customer_users cu JOIN accounts a ON a.id = cu.account_id WHERE cu.id = ?
        `).get(cust.id);
        const org = db.prepare('SELECT * FROM organizations WHERE id = ?').get(cust.org_id);
        return withSessionCookie(jsonOk({ user: null, customer: fullCust, org, user_type: 'customer' }), token);
      }

      return jsonErr('Invalid email or password.', 401);
    }

    if (action === 'signup') {
      const mode = body.org_mode || 'new';
      const fullName = String(body.full_name || '').trim();
      const email = String(body.email || '').trim();
      const phone = String(body.phone || '').trim();
      const password = String(body.password || '');
      if (!fullName || !email || password.length < 6) {
        return jsonErr('Full name, email, and password (min 6 chars) are required.');
      }

      const dupStaff = db.prepare('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)').get(email);
      const dupCust = db.prepare('SELECT id FROM customer_users WHERE LOWER(email) = LOWER(?)').get(email);
      if (dupStaff || dupCust) return jsonErr('An account with this email already exists.');

      let orgId = 0;
      let assignedRoleKey = body.role_key || 'SalesPerson';
      let empCode = '';

      if (mode === 'new') {
        const companyName = String(body.company_name || '').trim();
        if (!companyName) return jsonErr('Company Name is required.');
        const staffTotal = db.prepare('SELECT COUNT(*) AS c FROM staff').get().c;
        const defaultOrg = db.prepare("SELECT id FROM organizations WHERE org_code = 'ORG-1001'").get();

        // Adopt seeded ORG-1001 if this is the very first staff/SuperAdmin registering
        if (staffTotal === 0 && defaultOrg) {
          orgId = defaultOrg.id;
          db.prepare('UPDATE organizations SET company_name = ? WHERE id = ?').run(companyName, orgId);
        } else {
          const orgCode = `ORG-${Math.floor(1000 + Math.random() * 9000)}`;
          const info = db.prepare('INSERT INTO organizations (org_code, company_name) VALUES (?, ?)').run(orgCode, companyName);
          orgId = Number(info.lastInsertRowid);
          seedDefaultSettings(db, orgId);
        }
        assignedRoleKey = 'SuperAdmin';
        empCode = `SA-${Math.floor(100 + Math.random() * 900)}`;
      } else {
        const code = String(body.org_code || '').trim().toUpperCase();
        const foundOrg = db.prepare('SELECT id FROM organizations WHERE UPPER(org_code) = ?').get(code);
        if (!foundOrg) return jsonErr('Company code not found.');
        orgId = foundOrg.id;
        empCode = `EMP-${Math.floor(100 + Math.random() * 900)}`;
        if (assignedRoleKey === 'SuperAdmin') assignedRoleKey = 'Admin';
      }

      const role = db.prepare('SELECT id FROM roles WHERE role_key = ?').get(assignedRoleKey)
        || db.prepare("SELECT id FROM roles WHERE role_key = 'SuperAdmin'").get();

      const staffInfo = db.prepare(`
        INSERT INTO staff (org_id, emp_code, full_name, email, phone, password_hash, role_id, onboarding_done, tutorial_done)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
      `).run(orgId, empCode, fullName, email, phone, hashPassword(password), role.id, mode === 'join' ? 1 : 0);

      const staffId = Number(staffInfo.lastInsertRowid);
      const token = createSessionToken(db, orgId, staffId, req);
      logAudit(db, orgId, staffId, fullName, 'Auth', 'Signup', 'Staff', empCode, `Registered as ${assignedRoleKey}`);
      notifyOrg(db, orgId, fullName, 'New Team Member', `${fullName} joined the CRM workspace.`, 'Team', '/team');

      const user = db.prepare('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?').get(staffId);
      const org = db.prepare('SELECT * FROM organizations WHERE id = ?').get(orgId);
      return withSessionCookie(jsonOk({ user, customer: null, org }), token);
    }

    if (action === 'logout') {
      const ctx = await getAuthContext();
      if (ctx.token) {
        db.prepare('UPDATE staff_sessions SET is_active = 0 WHERE session_token = ?').run(ctx.token);
        db.prepare('UPDATE customer_sessions SET is_active = 0 WHERE session_token = ?').run(ctx.token);
      }
      if (ctx.user) {
        logAudit(db, ctx.user.org_id, ctx.user.id, ctx.user.full_name, 'Auth', 'Logout', 'Staff', ctx.user.emp_code, 'Signed out');
      }
      return clearSessionCookie(jsonOk());
    }

    const { user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    if (action === 'save_onboarding') {
      const orgId = user.org_id;
      const segs = Array.isArray(body.location_segments) && body.location_segments.length
        ? body.location_segments.map((s) => String(s).trim()).filter(Boolean)
        : ['Zone', 'Aisle', 'Rack', 'Bin'];
      const sep = body.location_separator === '/' ? '/' : '-';
      const fmt = segs.join(sep);

      db.prepare(`
        UPDATE organizations
        SET company_name = ?, gstin = ?, financial_year = ?, currency = ?, warehouse_name = ?,
            location_format = ?, location_separator = ?, location_segments_json = ?
        WHERE id = ?
      `).run(
        String(body.company_name || 'Company').trim(),
        String(body.gstin || '').trim(),
        String(body.financial_year || '2026-2027').trim(),
        String(body.currency || 'INR').trim(),
        String(body.warehouse_name || 'Main Warehouse').trim(),
        fmt, sep, JSON.stringify(segs), orgId
      );

      if (Array.isArray(body.custom_columns)) {
        const colStmt = db.prepare('INSERT OR IGNORE INTO item_custom_columns (org_id, col_key, col_label, col_type, sort_order) VALUES (?, ?, ?, ?, ?)');
        body.custom_columns.forEach((col, idx) => {
          const label = String(col.col_label || '').trim();
          const key = label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
          if (label && key) colStmt.run(orgId, key, label, col.col_type || 'text', idx + 1);
        });
      }

      db.prepare('UPDATE staff SET onboarding_done = 1 WHERE id = ?').run(user.id);
      logAudit(db, orgId, user.id, user.full_name, 'Onboarding', 'Completed Setup', 'Organization', orgId, `Location format: ${fmt}`);

      const updatedUser = db.prepare('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?').get(user.id);
      const updatedOrg = db.prepare('SELECT * FROM organizations WHERE id = ?').get(orgId);
      return jsonOk({ user: updatedUser, org: updatedOrg });
    }

    if (action === 'finish_tutorial') {
      db.prepare('UPDATE staff SET tutorial_done = 1 WHERE id = ?').run(user.id);
      logAudit(db, user.org_id, user.id, user.full_name, 'Tutorial', body.skipped ? 'Skipped Tour' : 'Completed Tour', 'Staff', user.emp_code);
      return jsonOk();
    }

    return jsonErr('Unknown auth action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
