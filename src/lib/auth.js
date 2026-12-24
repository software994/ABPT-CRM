import crypto from 'node:crypto';
import { cookies } from 'next/headers';
import { NextResponse } from 'next/server';
import { getDb } from './db';

export const SESSION_COOKIE = 'abpt_session';

export async function getAuthContext() {
  const db = getDb();
  const cookieStore = await cookies();
  const token = cookieStore.get(SESSION_COOKIE)?.value || '';
  if (!token) return { db, user: null, customer: null, org: null };

  // 1. Check Staff Session
  const user = db.prepare(`
    SELECT s.id, s.org_id, s.emp_code, s.full_name, s.email, s.phone, s.role_id, s.branch,
           s.is_active, s.onboarding_done, s.tutorial_done, s.theme_key, s.custom_primary,
           s.custom_accent, s.custom_sidebar, s.header_layout, s.font_scale, s.leads_view_pref,
           s.dismissed_welcome, r.role_key, r.role_name
    FROM staff_sessions ss
    JOIN staff s ON s.id = ss.staff_id
    JOIN roles r ON r.id = s.role_id
    WHERE ss.session_token = ? AND ss.is_active = 1 AND s.is_active = 1
    LIMIT 1
  `).get(token);

  if (user) {
    db.prepare("UPDATE staff_sessions SET last_seen_at = datetime('now') WHERE session_token = ?").run(token);
    const org = db.prepare('SELECT * FROM organizations WHERE id = ?').get(user.org_id);
    const perms = db.prepare('SELECT * FROM role_permissions WHERE role_id = ?').all(user.role_id);
    return { db, user, customer: null, org, perms, token };
  }

  // 2. Check Customer Portal Session
  const customer = db.prepare(`
    SELECT cu.id, cu.org_id, cu.account_id, cu.full_name, cu.email, cu.phone, cu.is_active,
           cu.theme_key, cu.custom_primary, cu.custom_accent, cu.custom_sidebar, cu.header_layout, cu.font_scale,
           a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit
    FROM customer_sessions cs
    JOIN customer_users cu ON cu.id = cs.customer_id
    JOIN accounts a ON a.id = cu.account_id
    WHERE cs.session_token = ? AND cs.is_active = 1 AND cu.is_active = 1
    LIMIT 1
  `).get(token);

  if (customer) {
    db.prepare("UPDATE customer_sessions SET last_seen_at = datetime('now') WHERE session_token = ?").run(token);
    const org = db.prepare('SELECT * FROM organizations WHERE id = ?').get(customer.org_id);
    return { db, user: null, customer, org, perms: [], token };
  }

  return { db, user: null, customer: null, org: null };
}

export function createSessionToken(db, orgId, staffId, req) {
  const token = crypto.randomBytes(24).toString('hex');
  const ip = req?.headers?.get('x-forwarded-for') || '127.0.0.1';
  const ua = (req?.headers?.get('user-agent') || 'Browser').slice(0, 200);
  db.prepare(
    'INSERT INTO staff_sessions (org_id, session_token, staff_id, ip_address, user_agent, is_active) VALUES (?, ?, ?, ?, ?, 1)'
  ).run(orgId, token, staffId, ip, ua);
  return token;
}

export function createCustomerSessionToken(db, orgId, customerId, req) {
  const token = crypto.randomBytes(24).toString('hex');
  const ip = req?.headers?.get('x-forwarded-for') || '127.0.0.1';
  const ua = (req?.headers?.get('user-agent') || 'Browser').slice(0, 200);
  db.prepare(
    'INSERT INTO customer_sessions (org_id, customer_id, session_token, ip_address, user_agent, is_active) VALUES (?, ?, ?, ?, ?, 1)'
  ).run(orgId, customerId, token, ip, ua);
  return token;
}

export function withSessionCookie(res, token) {
  res.cookies.set(SESSION_COOKIE, token, {
    httpOnly: true,
    sameSite: 'lax',
    path: '/',
    maxAge: 60 * 60 * 24 * 14,
  });
  return res;
}

export function clearSessionCookie(res) {
  res.cookies.set(SESSION_COOKIE, '', { httpOnly: true, path: '/', maxAge: 0 });
  return res;
}

export function jsonOk(data = {}, status = 200) {
  return NextResponse.json({ ok: true, ...data }, { status });
}

export function jsonErr(message, status = 400) {
  return NextResponse.json({ ok: false, error: message }, { status });
}
