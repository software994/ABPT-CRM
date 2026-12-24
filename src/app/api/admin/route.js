import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { hashPassword, logAudit, notifyOrg } from '@/lib/db';

export async function GET(req) {
  const { db, user, org } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const sp = new URL(req.url).searchParams;
  const resource = sp.get('resource') || 'team';

  if (resource === 'notifications') {
    const notifications = db.prepare(`
      SELECT * FROM notifications WHERE org_id = ? AND (target_staff_id = 0 OR target_staff_id = ?)
      ORDER BY id DESC LIMIT 30
    `).all(oid, user.id);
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
    const total = db.prepare(`SELECT COUNT(*) AS c FROM audit_logs WHERE ${where.join(' AND ')}`).get(...args).c;
    const logs = db.prepare(`SELECT * FROM audit_logs WHERE ${where.join(' AND ')} ORDER BY id DESC LIMIT ? OFFSET ?`).all(...args, limit, offset);
    return jsonOk({ logs, total, page, limit });
  }

  if (resource === 'settings') {
    const settings = db.prepare('SELECT * FROM module_settings WHERE org_id = ? ORDER BY module_key, id').all(oid);
    return jsonOk({ org, settings });
  }

  // Default resource === 'team'
  const staff = db.prepare(`
    SELECT s.id, s.emp_code, s.full_name, s.email, s.phone, s.branch, s.is_active, s.onboarding_done, r.role_key, r.role_name
    FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.org_id = ? ORDER BY s.id ASC
  `).all(oid);

  const roles = db.prepare('SELECT * FROM roles ORDER BY id ASC').all();
  for (const r of roles) {
    r.permissions = db.prepare('SELECT * FROM role_permissions WHERE role_id = ? ORDER BY module_key').all(r.id);
  }

  const sessions = db.prepare(`
    SELECT ss.*, s.full_name, s.emp_code, r.role_name
    FROM staff_sessions ss
    JOIN staff s ON s.id = ss.staff_id
    JOIN roles r ON r.id = s.role_id
    WHERE ss.org_id = ? ORDER BY ss.id DESC LIMIT 40
  `).all(oid);

  return jsonOk({ org, staff, roles, sessions });
}

export async function POST(req) {
  try {
    const { db, user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    const oid = user.org_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'staff_save') {
      const fullName = String(body.full_name || '').trim();
      const email = String(body.email || '').trim();
      if (!fullName || !email) return jsonErr('Full name and email are required.');
      const dup = db.prepare('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)').get(email);
      if (dup) return jsonErr('Email is already registered.');

      const roleId = Number(body.role_id || 5);
      const empCode = `EMP-${Math.floor(100 + Math.random() * 899)}`;
      db.prepare(`
        INSERT INTO staff (org_id, emp_code, full_name, email, phone, password_hash, role_id, onboarding_done, tutorial_done)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)
      `).run(oid, empCode, fullName, email, String(body.phone || ''), hashPassword(body.password || 'Demo@123'), roleId);

      logAudit(db, oid, user.id, user.full_name, 'Admin', 'Added Staff Member', 'Staff', empCode, email);
      return jsonOk({ emp_code: empCode });
    }

    if (action === 'permission_toggle') {
      const permId = Number(body.perm_id);
      const field = String(body.field || '');
      const allowed = ['can_view', 'can_create', 'can_edit', 'can_approve', 'can_delete'];
      if (!allowed.includes(field)) return jsonErr('Invalid permission field.');
      db.prepare(`UPDATE role_permissions SET ${field} = CASE WHEN ${field} = 1 THEN 0 ELSE 1 END WHERE id = ?`).run(permId);
      logAudit(db, oid, user.id, user.full_name, 'RBAC', `Toggled ${field}`, 'RolePermission', permId);
      return jsonOk();
    }

    if (action === 'session_revoke') {
      db.prepare('UPDATE staff_sessions SET is_active = 0 WHERE id = ? AND org_id = ?').run(Number(body.session_id), oid);
      logAudit(db, oid, user.id, user.full_name, 'Security', 'Revoked Session', 'Session', body.session_id);
      return jsonOk();
    }

    if (action === 'settings_save') {
      if (body.org) {
        db.prepare('UPDATE organizations SET company_name = ?, gstin = ?, financial_year = ?, currency = ?, warehouse_name = ? WHERE id = ?')
          .run(body.org.company_name, body.org.gstin || '', body.org.financial_year || '2026-2027', body.org.currency || 'INR', body.org.warehouse_name || 'Main Warehouse', oid);
      }
      if (Array.isArray(body.settings)) {
        const up = db.prepare('UPDATE module_settings SET setting_value = ? WHERE id = ? AND org_id = ?');
        for (const s of body.settings) {
          up.run(String(s.value ?? ''), Number(s.id), oid);
        }
      }
      logAudit(db, oid, user.id, user.full_name, 'Settings', 'Saved Module Settings', 'Organization', oid);
      return jsonOk({ org: db.prepare('SELECT * FROM organizations WHERE id = ?').get(oid) });
    }

    if (action === 'notifications_read') {
      const id = Number(body.id || 0);
      if (id > 0) db.prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND org_id = ?').run(id, oid);
      else db.prepare('UPDATE notifications SET is_read = 1 WHERE org_id = ? AND (target_staff_id = 0 OR target_staff_id = ?)').run(oid, user.id);
      return jsonOk();
    }

    if (action === 'notifications_broadcast') {
      const msg = String(body.message || '').trim();
      if (!msg) return jsonErr('Message is required.');
      notifyOrg(db, oid, user.full_name, `Message from ${user.full_name}`, msg, 'Team', '/dashboard');
      logAudit(db, oid, user.id, user.full_name, 'Connectivity', 'Broadcasted Team Notice', 'Notification', oid, msg);
      return jsonOk();
    }

    return jsonErr('Unknown admin action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
