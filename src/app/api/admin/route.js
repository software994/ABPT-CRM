import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { queryAll, queryOne, execRun, hashPassword, logAudit, notifyOrg } from '@/lib/db';

export async function GET(req) {
  const { user, org } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const sp = new URL(req.url).searchParams;
  const resource = sp.get('resource') || 'team';

  if (resource === 'notifications') {
    const notifications = await queryAll(
      `SELECT * FROM notifications WHERE org_id = ? AND (target_staff_id = 0 OR target_staff_id = ?)
       ORDER BY id DESC LIMIT 30`,
      [oid, user.id]
    );
    const unread = notifications.filter((n) => !n.is_read).length;
    return jsonOk({ notifications, unread });
  }

  if (resource === 'audit') {
    const mod = String(sp.get('module') || '').trim();
    const page = Math.max(1, Number(sp.get('page') || 1));
    const limit = 40;
    const offset = (page - 1) * limit;
    const where = ['org_id = ?'];
    const args = [oid];
    if (mod) { where.push('module = ?'); args.push(mod); }
    const total = (await queryOne(`SELECT COUNT(*) AS c FROM audit_logs WHERE ${where.join(' AND ')}`, args))?.c || 0;
    const logs = await queryAll(`SELECT * FROM audit_logs WHERE ${where.join(' AND ')} ORDER BY id DESC LIMIT ${limit} OFFSET ${offset}`, args);
    return jsonOk({ logs, total, page, limit });
  }

  if (resource === 'settings') {
    const settings = await queryAll('SELECT * FROM module_settings WHERE org_id = ? ORDER BY module_key, id', [oid]);
    return jsonOk({ org, settings });
  }

  const staff = await queryAll(
    `SELECT s.id, s.emp_code, s.full_name, s.email, s.phone, s.branch, s.is_active, s.onboarding_done, r.role_key, r.role_name
     FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.org_id = ? ORDER BY s.id ASC`,
    [oid]
  );

  const roles = await queryAll('SELECT * FROM roles ORDER BY id ASC');
  for (const r of roles) {
    r.permissions = await queryAll('SELECT * FROM role_permissions WHERE role_id = ? ORDER BY module_key', [r.id]);
  }

  const sessions = await queryAll(
    `SELECT ss.*, s.full_name, s.emp_code, r.role_name
     FROM staff_sessions ss
     JOIN staff s ON s.id = ss.staff_id
     JOIN roles r ON r.id = s.role_id
     WHERE ss.org_id = ? ORDER BY ss.id DESC LIMIT 40`,
    [oid]
  );

  return jsonOk({ org, staff, roles, sessions });
}

export async function POST(req) {
  try {
    const { user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    const oid = user.org_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'staff_save') {
      const fullName = String(body.full_name || '').trim();
      const email = String(body.email || '').trim();
      if (!fullName || !email) return jsonErr('Full name and email are required.');
      const dup = await queryOne('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)', [email]);
      if (dup) return jsonErr('Email is already registered.');

      const roleId = Number(body.role_id || 5);
      const empCode = `EMP-${Math.floor(100 + Math.random() * 899)}`;
      await execRun(
        `INSERT INTO staff (org_id, emp_code, full_name, email, phone, password_hash, role_id, onboarding_done, tutorial_done)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)`,
        [oid, empCode, fullName, email, String(body.phone || ''), hashPassword(body.password || 'Demo@123'), roleId]
      );

      await logAudit(oid, user.id, user.full_name, 'Admin', 'Added Staff Member', 'Staff', empCode, email);
      return jsonOk({ emp_code: empCode });
    }

    if (action === 'permission_toggle') {
      const permId = Number(body.perm_id);
      const field = String(body.field || '');
      const allowed = ['can_view', 'can_create', 'can_edit', 'can_approve', 'can_delete'];
      if (!allowed.includes(field)) return jsonErr('Invalid permission field.');
      await execRun(`UPDATE role_permissions SET ${field} = IF(${field} = 1, 0, 1) WHERE id = ?`, [permId]);
      await logAudit(oid, user.id, user.full_name, 'RBAC', `Toggled ${field}`, 'RolePermission', permId);
      return jsonOk();
    }

    if (action === 'session_revoke') {
      await execRun('UPDATE staff_sessions SET is_active = 0 WHERE id = ? AND org_id = ?', [Number(body.session_id), oid]);
      await logAudit(oid, user.id, user.full_name, 'Security', 'Revoked Session', 'Session', body.session_id);
      return jsonOk();
    }

    if (action === 'settings_save') {
      if (body.org) {
        await execRun(
          'UPDATE organizations SET company_name = ?, gstin = ?, financial_year = ?, currency = ?, warehouse_name = ? WHERE id = ?',
          [body.org.company_name, body.org.gstin || '', body.org.financial_year || '2026-2027', body.org.currency || 'INR', body.org.warehouse_name || 'Main Warehouse', oid]
        );
      }
      if (Array.isArray(body.settings)) {
        for (const s of body.settings) {
          await execRun('UPDATE module_settings SET setting_value = ? WHERE id = ? AND org_id = ?', [String(s.value ?? ''), Number(s.id), oid]);
        }
      }
      await logAudit(oid, user.id, user.full_name, 'Settings', 'Saved Module Settings', 'Organization', oid);
      return jsonOk({ org: await queryOne('SELECT * FROM organizations WHERE id = ?', [oid]) });
    }

    if (action === 'notifications_read') {
      const id = Number(body.id || 0);
      if (id > 0) await execRun('UPDATE notifications SET is_read = 1 WHERE id = ? AND org_id = ?', [id, oid]);
      else await execRun('UPDATE notifications SET is_read = 1 WHERE org_id = ? AND (target_staff_id = 0 OR target_staff_id = ?)', [oid, user.id]);
      return jsonOk();
    }

    if (action === 'notifications_broadcast') {
      const msg = String(body.message || '').trim();
      if (!msg) return jsonErr('Message is required.');
      await notifyOrg(oid, user.full_name, `Message from ${user.full_name}`, msg, 'Team', '/dashboard');
      await logAudit(oid, user.id, user.full_name, 'Connectivity', 'Broadcasted Team Notice', 'Notification', oid, msg);
      return jsonOk();
    }

    return jsonErr('Unknown admin action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
