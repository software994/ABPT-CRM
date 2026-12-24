import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { queryOne, execRun, logAudit } from '@/lib/db';

export async function POST(req) {
  try {
    const { user, customer } = await getAuthContext();
    if (!user && !customer) return jsonErr('Unauthorized', 401);

    const body = await req.json();

    if (customer) {
      const fields = [];
      const vals = [];
      for (const k of ['theme_key', 'custom_primary', 'custom_accent', 'custom_sidebar', 'header_layout', 'font_scale']) {
        if (body[k] !== undefined) {
          fields.push(`${k} = ?`);
          vals.push(String(body[k]));
        }
      }
      if (!fields.length) return jsonErr('No preference fields supplied.');
      vals.push(customer.id);
      await execRun(`UPDATE customer_users SET ${fields.join(', ')} WHERE id = ?`, vals);
      const updatedCust = await queryOne(
        `SELECT cu.*, a.acct_code, a.acct_name, a.gstin, a.city, a.credit_limit
         FROM customer_users cu JOIN accounts a ON a.id = cu.account_id WHERE cu.id = ?`,
        [customer.id]
      );
      return jsonOk({ customer: updatedCust });
    }

    const fields = [];
    const vals = [];
    const allowed = [
      'theme_key', 'custom_primary', 'custom_accent', 'custom_sidebar',
      'header_layout', 'font_scale', 'leads_view_pref', 'dismissed_welcome',
    ];
    for (const k of allowed) {
      if (body[k] !== undefined) {
        fields.push(`${k} = ?`);
        vals.push(k === 'dismissed_welcome' ? (body[k] ? 1 : 0) : String(body[k]));
      }
    }
    if (!fields.length) return jsonErr('No preference fields supplied.');

    vals.push(user.id);
    await execRun(`UPDATE staff SET ${fields.join(', ')} WHERE id = ?`, vals);
    await logAudit(user.org_id, user.id, user.full_name, 'Settings', 'Updated Personal UI Preferences', 'Staff', user.emp_code, Object.keys(body).join(', '));

    const updatedUser = await queryOne('SELECT s.*, r.role_key, r.role_name FROM staff s JOIN roles r ON r.id = s.role_id WHERE s.id = ?', [user.id]);
    return jsonOk({ user: updatedUser });
  } catch (err) {
    return jsonErr(err.message || 'Failed to update preferences', 500);
  }
}
