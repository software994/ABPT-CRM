import { NextResponse } from 'next/server';
import { queryOne, queryAll, execRun, hashPassword, verifyPassword, seedDefaultSettings, logAudit, notifyOrg, formatDbError } from '@/lib/db';
import {
  getAuthContext,
  createSessionToken,
  createCustomerSessionToken,
  withSessionCookie,
  clearSessionCookie,
  jsonOk,
  jsonErr,
} from '@/lib/auth';

export const dynamic = 'force-dynamic';

export async function GET() {
  try {
    const { user, customer, org, perms } = await getAuthContext();
    const roles = await queryAll('SELECT id, role_key, role_name, description FROM roles ORDER BY id');
    const sc = await queryOne('SELECT COUNT(*) AS c FROM staff');
    return jsonOk({ user, customer, org, perms: perms || [], roles, has_accounts: (sc?.c || 0) > 0, db_connected: true });
  } catch (err) {
    const info = formatDbError(err);
    return NextResponse.json(
      { ok: false, error: info.message, db_code: info.code, db_hint: info.hint, db_connected: false },
      { status: 500 }
    );
  }
}

export async function POST(req) {
  try {
    const body = await req.json();
    const action = body.action || '';

    if (action === 'login') {
      const email = String(body.email || '').trim();
      const password = String(body.password || '');
      if (!email || !password) return jsonErr('Email and password are required.');

      const row = await queryOne('SELECT * FROM staff WHERE LOWER(email) = LOWER(?) LIMIT 1', [email]);
      if (row) {
        if (!verifyPassword(password, row.password_hash)) return jsonErr('Invalid email or password.', 401);
        if (!row.is_active) return jsonErr('This staff account is deactivated.', 403);

        const token = await createSessionToken(row.org_id, row.id, req);
        await logAudit(row.org_id, row.id, row.full_name, 'Auth', 'Login', 'Staff', row.emp_code, 'Signed in');
        await notifyOrg(row.org_id, row.full_name, 'Team Member Online', `${row.full_name} signed in.`, 'Connectivity', '/team');

        const user = await queryOne('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [row.id]);
        const org = await queryOne('SELECT * FROM organizations WHERE id = ?', [row.org_id]);
        return withSessionCookie(jsonOk({ user, customer: null, org, user_type: 'staff' }), token);
      }

      const cust = await queryOne('SELECT * FROM customer_users WHERE LOWER(email) = LOWER(?) LIMIT 1', [email]);
      if (cust) {
        if (!verifyPassword(password, cust.password_hash)) return jsonErr('Invalid email or password.', 401);
        if (!cust.is_active) return jsonErr('Customer portal access is disabled.', 403);

        const token = await createCustomerSessionToken(cust.org_id, cust.id, req);
        await logAudit(cust.org_id, null, cust.full_name, 'CustomerPortal', 'Customer Login', 'Customer', cust.email);

        const fullCust = await queryOne(
          `SELECT cu.*, a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit
           FROM customer_users cu JOIN accounts a ON a.id = cu.account_id WHERE cu.id = ?`,
          [cust.id]
        );
        const org = await queryOne('SELECT * FROM organizations WHERE id = ?', [cust.org_id]);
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

      const dupStaff = await queryOne('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)', [email]);
      const dupCust = await queryOne('SELECT id FROM customer_users WHERE LOWER(email) = LOWER(?)', [email]);
      if (dupStaff || dupCust) return jsonErr('An account with this email already exists.');

      let orgId = 0;
      let assignedRoleKey = body.role_key || 'SalesPerson';
      let empCode = '';

      if (mode === 'new') {
        const companyName = String(body.company_name || '').trim();
        if (!companyName) return jsonErr('Company Name is required.');
        const staffTotalRow = await queryOne('SELECT COUNT(*) AS c FROM staff');
        const defaultOrg = await queryOne("SELECT id FROM organizations WHERE org_code = 'ORG-1001' LIMIT 1");

        if ((staffTotalRow?.c || 0) === 0 && defaultOrg) {
          orgId = defaultOrg.id;
          await execRun('UPDATE organizations SET company_name = ? WHERE id = ?', [companyName, orgId]);
        } else {
          const orgCode = `ORG-${Math.floor(1000 + Math.random() * 9000)}`;
          const res = await execRun(
            'INSERT INTO organizations (org_code, company_name, location_segments_json) VALUES (?, ?, ?)',
            [orgCode, companyName, '["Zone","Aisle","Rack","Bin"]']
          );
          orgId = res.insertId;
          await seedDefaultSettings(orgId);
        }
        assignedRoleKey = 'SuperAdmin';
        empCode = `SA-${Math.floor(100 + Math.random() * 900)}`;
      } else {
        const code = String(body.org_code || '').trim().toUpperCase();
        const foundOrg = await queryOne('SELECT id FROM organizations WHERE UPPER(org_code) = ?', [code]);
        if (!foundOrg) return jsonErr('Company code not found.');
        orgId = foundOrg.id;
        empCode = `EMP-${Math.floor(100 + Math.random() * 900)}`;
        if (assignedRoleKey === 'SuperAdmin') assignedRoleKey = 'Admin';
      }

      const role =
        (await queryOne('SELECT id FROM roles WHERE role_key = ?', [assignedRoleKey])) ||
        (await queryOne("SELECT id FROM roles WHERE role_key = 'SuperAdmin'"));

      const staffRes = await execRun(
        `INSERT INTO staff (org_id, emp_code, full_name, email, phone, password_hash, role_id, onboarding_done, tutorial_done)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)`,
        [orgId, empCode, fullName, email, phone, hashPassword(password), role.id, mode === 'join' ? 1 : 0]
      );

      const staffId = staffRes.insertId;
      const token = await createSessionToken(orgId, staffId, req);
      await logAudit(orgId, staffId, fullName, 'Auth', 'Signup', 'Staff', empCode, `Registered as ${assignedRoleKey}`);
      await notifyOrg(orgId, fullName, 'New Team Member', `${fullName} joined the CRM workspace.`, 'Team', '/team');

      const user = await queryOne('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [staffId]);
      const org = await queryOne('SELECT * FROM organizations WHERE id = ?', [orgId]);
      return withSessionCookie(jsonOk({ user, customer: null, org }), token);
    }

    if (action === 'logout') {
      const ctx = await getAuthContext();
      if (ctx.token) {
        await execRun('UPDATE staff_sessions SET is_active = 0 WHERE session_token = ?', [ctx.token]);
        await execRun('UPDATE customer_sessions SET is_active = 0 WHERE session_token = ?', [ctx.token]);
      }
      if (ctx.user) {
        await logAudit(ctx.user.org_id, ctx.user.id, ctx.user.full_name, 'Auth', 'Logout', 'Staff', ctx.user.emp_code, 'Signed out');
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

      await execRun(
        `UPDATE organizations
         SET company_name = ?, gstin = ?, financial_year = ?, currency = ?, warehouse_name = ?,
             location_format = ?, location_separator = ?, location_segments_json = ?
         WHERE id = ?`,
        [
          String(body.company_name || 'Company').trim(),
          String(body.gstin || '').trim(),
          String(body.financial_year || '2026-2027').trim(),
          String(body.currency || 'INR').trim(),
          String(body.warehouse_name || 'Main Warehouse').trim(),
          fmt, sep, JSON.stringify(segs), orgId,
        ]
      );

      if (Array.isArray(body.custom_columns)) {
        for (let idx = 0; idx < body.custom_columns.length; idx++) {
          const col = body.custom_columns[idx];
          const label = String(col.col_label || '').trim();
          const key = label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
          if (label && key) {
            await execRun(
              'INSERT IGNORE INTO item_custom_columns (org_id, col_key, col_label, col_type, sort_order) VALUES (?, ?, ?, ?, ?)',
              [orgId, key, label, col.col_type || 'text', idx + 1]
            );
          }
        }
      }

      await execRun('UPDATE staff SET onboarding_done = 1 WHERE id = ?', [user.id]);
      await logAudit(orgId, user.id, user.full_name, 'Onboarding', 'Completed Setup', 'Organization', orgId, `Location format: ${fmt}`);

      const updatedUser = await queryOne('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [user.id]);
      const updatedOrg = await queryOne('SELECT * FROM organizations WHERE id = ?', [orgId]);
      return jsonOk({ user: updatedUser, org: updatedOrg });
    }

    if (action === 'finish_tutorial') {
      await execRun('UPDATE staff SET tutorial_done = 1 WHERE id = ?', [user.id]);
      await logAudit(user.org_id, user.id, user.full_name, 'Tutorial', body.skipped ? 'Skipped Tour' : 'Completed Tour', 'Staff', user.emp_code);
      return jsonOk();
    }

    return jsonErr('Unknown auth action');
  } catch (err) {
    const info = formatDbError(err);
    return NextResponse.json({ ok: false, error: `${info.message} (${info.code})`, db_hint: info.hint }, { status: 500 });
  }
}
