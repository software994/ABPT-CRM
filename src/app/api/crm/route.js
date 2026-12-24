import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { logAudit, notifyOrg } from '@/lib/db';

const PROB_MAP = {
  New: 20,
  RFQ: 45,
  Budgetory: 60,
  'Quote Revision': 75,
  Negotiation: 85,
  Won: 100,
  Lost: 0,
};

export async function GET(req) {
  const { db, user } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const sp = new URL(req.url).searchParams;
  const resource = sp.get('resource') || 'leads';
  const q = String(sp.get('q') || '').trim();
  const stage = String(sp.get('stage') || '').trim();
  const quality = String(sp.get('quality') || '').trim();
  const owner = String(sp.get('owner') || '').trim();
  const page = Math.max(1, Number(sp.get('page') || 1));
  const limit = Math.min(200, Math.max(10, Number(sp.get('limit') || 25)));
  const offset = (page - 1) * limit;

  if (resource === 'meta') {
    const accounts = db.prepare('SELECT id, acct_code, acct_name FROM accounts WHERE org_id = ? ORDER BY acct_name ASC LIMIT 500').all(oid);
    const contacts = db.prepare(`
      SELECT c.id, c.full_name, c.account_id, c.assigned_sales_id, sp.full_name AS assigned_sales_name
      FROM contacts c LEFT JOIN staff sp ON sp.id = c.assigned_sales_id
      WHERE c.org_id = ? ORDER BY c.full_name ASC LIMIT 500
    `).all(oid);
    const salesStaff = db.prepare(`
      SELECT s.id, s.full_name, r.role_key, r.role_name
      FROM staff s JOIN roles r ON r.id = s.role_id
      WHERE s.org_id = ? AND s.is_active = 1 ORDER BY s.full_name ASC
    `).all(oid);
    return jsonOk({ accounts, contacts, salesStaff });
  }

  if (resource === 'accounts') {
    const where = ['a.org_id = ?'];
    const args = [oid];
    if (q) {
      where.push('(a.acct_name LIKE ? OR a.acct_code LIKE ? OR a.city LIKE ? OR a.gstin LIKE ?)');
      const lk = `%${q}%`;
      args.push(lk, lk, lk, lk);
    }
    const wSql = where.join(' AND ');
    const total = db.prepare(`SELECT COUNT(*) AS c FROM accounts a WHERE ${wSql}`).get(...args).c;
    const rows = db.prepare(`
      SELECT a.*, s.full_name AS owner_name,
             (SELECT COUNT(*) FROM leads l WHERE l.account_id = a.id) AS leads_count
      FROM accounts a LEFT JOIN staff s ON s.id = a.owner_id
      WHERE ${wSql} ORDER BY a.id DESC LIMIT ? OFFSET ?
    `).all(...args, limit, offset);
    return jsonOk({ accounts: rows, total, page, limit });
  }

  if (resource === 'contacts') {
    const where = ['c.org_id = ?'];
    const args = [oid];
    const acctId = sp.get('account_id');
    const salesId = sp.get('sales_id');
    if (acctId) { where.push('c.account_id = ?'); args.push(Number(acctId)); }
    if (salesId) { where.push('c.assigned_sales_id = ?'); args.push(Number(salesId)); }
    if (q) {
      where.push('(c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR a.acct_name LIKE ?)');
      const lk = `%${q}%`;
      args.push(lk, lk, lk, lk);
    }
    const wSql = where.join(' AND ');
    const total = db.prepare(`SELECT COUNT(*) AS c FROM contacts c LEFT JOIN accounts a ON a.id = c.account_id WHERE ${wSql}`).get(...args).c;
    const rows = db.prepare(`
      SELECT c.*, a.acct_name, s.full_name AS assigned_sales_name
      FROM contacts c
      LEFT JOIN accounts a ON a.id = c.account_id
      LEFT JOIN staff s ON s.id = c.assigned_sales_id
      WHERE ${wSql} ORDER BY c.id DESC LIMIT ? OFFSET ?
    `).all(...args, limit, offset);
    return jsonOk({ contacts: rows, total, page, limit });
  }

  if (resource === 'followups') {
    const tab = sp.get('tab') || 'today';
    const today = new Date().toISOString().slice(0, 10);
    const where = ['l.org_id = ?', "l.stage NOT IN ('Won','Lost')"];
    const args = [oid];
    if (user.role_key === 'SalesPerson') {
      where.push('l.assigned_sales_id = ?');
      args.push(user.id);
    }
    if (tab === 'today') {
      where.push('l.next_followup_date = ?');
      args.push(today);
    } else if (tab === 'overdue') {
      where.push("l.next_followup_date != '' AND l.next_followup_date < ?");
      args.push(today);
    } else if (tab === 'upcoming') {
      where.push('l.next_followup_date > ?');
      args.push(today);
    }
    const rows = db.prepare(`
      SELECT l.*, a.acct_name, c.full_name AS contact_name, c.phone AS contact_phone, sp.full_name AS assigned_sales_name
      FROM leads l
      LEFT JOIN accounts a ON a.id = l.account_id
      LEFT JOIN contacts c ON c.id = l.contact_id
      LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
      WHERE ${where.join(' AND ')}
      ORDER BY CASE WHEN l.next_followup_date = '' THEN 1 ELSE 0 END, l.next_followup_date ASC, l.id DESC
      LIMIT 100
    `).all(...args);

    const activities = db.prepare(`
      SELECT la.*, l.title AS lead_title
      FROM lead_activities la LEFT JOIN leads l ON l.id = la.lead_id
      WHERE la.org_id = ? ORDER BY la.id DESC LIMIT 60
    `).all(oid);

    return jsonOk({ followups: rows, activities, today });
  }

  // Default resource === 'leads': fast paginated + indexed query for 1k-2k leads/mo
  const where = ['l.org_id = ?'];
  const args = [oid];
  if (user.role_key === 'SalesPerson' && sp.get('scope') !== 'all') {
    where.push('l.assigned_sales_id = ?');
    args.push(user.id);
  }
  if (stage && stage !== 'All') {
    where.push('l.stage = ?');
    args.push(stage);
  }
  if (quality && quality !== 'All') {
    where.push('l.lead_quality = ?');
    args.push(quality);
  }
  if (owner) {
    where.push('l.assigned_sales_id = ?');
    args.push(Number(owner));
  }
  if (q) {
    where.push('(l.title LIKE ? OR l.caseno LIKE ? OR a.acct_name LIKE ? OR c.full_name LIKE ?)');
    const lk = `%${q}%`;
    args.push(lk, lk, lk, lk);
  }

  const wSql = where.join(' AND ');
  const total = db.prepare(`
    SELECT COUNT(*) AS c FROM leads l
    LEFT JOIN accounts a ON a.id = l.account_id
    LEFT JOIN contacts c ON c.id = l.contact_id
    WHERE ${wSql}
  `).get(...args).c;

  const leads = db.prepare(`
    SELECT l.*, a.acct_name, c.full_name AS contact_name, c.phone AS contact_phone,
           sp.full_name AS assigned_sales_name
    FROM leads l
    LEFT JOIN accounts a ON a.id = l.account_id
    LEFT JOIN contacts c ON c.id = l.contact_id
    LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
    WHERE ${wSql}
    ORDER BY l.id DESC
    LIMIT ? OFFSET ?
  `).all(...args, limit, offset);

  const stageCounts = db.prepare(`
    SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(expected_value), 0) AS total_val
    FROM leads WHERE org_id = ?
    GROUP BY stage
  `).all(oid);

  return jsonOk({ leads, total, page, limit, stageCounts });
}

export async function POST(req) {
  try {
    const { db, user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    const oid = user.org_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'account_save') {
      const name = String(body.acct_name || '').trim();
      if (!name) return jsonErr('Account name is required.');
      const code = `ACC-${Math.floor(100 + Math.random() * 899)}`;
      const info = db.prepare(`
        INSERT INTO accounts (org_id, acct_code, acct_name, industry, gstin, city, phone, credit_limit, owner_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
      `).run(
        oid, code, name,
        String(body.industry || '').trim(),
        String(body.gstin || '').trim(),
        String(body.city || '').trim(),
        String(body.phone || '').trim(),
        Number(body.credit_limit || 500000),
        user.id
      );
      logAudit(db, oid, user.id, user.full_name, 'CRM', 'Created Account', 'Account', code, name);
      return jsonOk({ id: Number(info.lastInsertRowid), acct_code: code });
    }

    if (action === 'contact_save') {
      const name = String(body.full_name || '').trim();
      if (!name) return jsonErr('Contact name is required.');
      const accountId = body.account_id ? Number(body.account_id) : null;
      const assignedSalesId = body.assigned_sales_id ? Number(body.assigned_sales_id) : user.id;

      const info = db.prepare(`
        INSERT INTO contacts (org_id, account_id, assigned_sales_id, full_name, designation, email, phone)
        VALUES (?, ?, ?, ?, ?, ?, ?)
      `).run(oid, accountId, assignedSalesId, name, String(body.designation || '').trim(), String(body.email || '').trim(), String(body.phone || '').trim());

      const sp = db.prepare('SELECT full_name FROM staff WHERE id = ?').get(assignedSalesId);
      logAudit(db, oid, user.id, user.full_name, 'CRM', 'Created Contact', 'Contact', name, `Assigned to ${sp?.full_name || 'Staff'}`);
      if (assignedSalesId !== user.id) {
        notifyOrg(db, oid, user.full_name, 'Contact Assigned', `${name} assigned to ${sp?.full_name || 'you'}.`, 'CRM', '/contacts', assignedSalesId);
      }
      return jsonOk({ id: Number(info.lastInsertRowid) });
    }

    if (action === 'lead_save') {
      const title = String(body.title || '').trim();
      if (!title) return jsonErr('Lead title is required.');
      const accountId = body.account_id ? Number(body.account_id) : null;
      const contactId = body.contact_id ? Number(body.contact_id) : null;
      let assignedSalesId = body.assigned_sales_id ? Number(body.assigned_sales_id) : 0;

      // Account -> Contact -> Salesperson cascade routing
      if (!assignedSalesId && contactId) {
        const c = db.prepare('SELECT assigned_sales_id FROM contacts WHERE id = ? AND org_id = ?').get(contactId, oid);
        if (c?.assigned_sales_id) assignedSalesId = c.assigned_sales_id;
      }
      if (!assignedSalesId) assignedSalesId = user.id;

      const stage = body.stage || 'New';
      const prob = PROB_MAP[stage] ?? 20;
      const caseno = `CASE-${Math.floor(1000 + Math.random() * 8999)}`;

      const info = db.prepare(`
        INSERT INTO leads (org_id, caseno, title, customer_po_no, item_name, item_desc, order_qty, delivery_qty, expected_date, account_id, contact_id, assigned_sales_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, priority, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      `).run(
        oid, caseno, title,
        String(body.customer_po_no || ''),
        String(body.item_name || title),
        String(body.item_desc || ''),
        Number(body.order_qty || 0),
        Number(body.delivery_qty || 0),
        String(body.expected_date || ''),
        accountId, contactId, assignedSalesId,
        body.lead_quality || 'Raw',
        body.lead_source || 'Direct',
        stage,
        Number(body.expected_value || 0),
        prob,
        String(body.next_followup_date || ''),
        body.priority || 'Medium',
        String(body.notes || '')
      );

      logAudit(db, oid, user.id, user.full_name, 'CRM', 'Created Lead', 'Lead', caseno, `${title} [${body.lead_quality || 'Raw'}]`);
      notifyOrg(db, oid, user.id === assignedSalesId ? user.full_name : user.full_name, `New Lead ${caseno}`, `${title} (${body.lead_quality || 'Raw'})`, 'CRM', `/leads?q=${caseno}`, assignedSalesId);

      return jsonOk({ id: Number(info.lastInsertRowid), caseno });
    }

    if (action === 'lead_stage') {
      const id = Number(body.id);
      const stage = String(body.stage || '');
      if (!id || !PROB_MAP.hasOwnProperty(stage)) return jsonErr('Invalid lead ID or stage.');
      db.prepare("UPDATE leads SET stage = ?, probability = ?, updated_at = datetime('now') WHERE id = ? AND org_id = ?").run(stage, PROB_MAP[stage], id, oid);
      logAudit(db, oid, user.id, user.full_name, 'CRM', `Stage -> ${stage}`, 'Lead', id);
      return jsonOk();
    }

    if (action === 'lead_bulk_update') {
      const ids = Array.isArray(body.ids) ? body.ids.map(Number).filter(Boolean) : [];
      if (!ids.length) return jsonErr('Select at least 1 lead.');
      const tx = db.prepare(
        body.stage
          ? "UPDATE leads SET stage = ?, probability = ?, updated_at = datetime('now') WHERE id = ? AND org_id = ?"
          : "UPDATE leads SET assigned_sales_id = ?, updated_at = datetime('now') WHERE id = ? AND org_id = ?"
      );
      db.exec('BEGIN');
      try {
        for (const id of ids) {
          if (body.stage) tx.run(body.stage, PROB_MAP[body.stage] ?? 20, id, oid);
          else if (body.assigned_sales_id) tx.run(Number(body.assigned_sales_id), id, oid);
        }
        db.exec('COMMIT');
      } catch (e) {
        db.exec('ROLLBACK');
        throw e;
      }
      logAudit(db, oid, user.id, user.full_name, 'CRM', 'Bulk Updated Leads', 'Lead', `${ids.length} rows`, body.stage || `Owner ${body.assigned_sales_id}`);
      return jsonOk({ updated: ids.length });
    }

    if (action === 'lead_bulk_import') {
      const rows = Array.isArray(body.rows) ? body.rows : [];
      if (!rows.length) return jsonErr('No lead rows supplied.');
      const ins = db.prepare(`
        INSERT INTO leads (org_id, caseno, title, assigned_sales_id, lead_quality, lead_source, stage, expected_value, probability, next_followup_date, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      `);
      let created = 0;
      db.exec('BEGIN');
      try {
        for (const r of rows) {
          const title = String(r.title || '').trim();
          if (!title) continue;
          const stage = PROB_MAP.hasOwnProperty(r.stage) ? r.stage : 'New';
          const caseno = r.caseno || `CASE-${Math.floor(10000 + Math.random() * 89999)}`;
          ins.run(oid, caseno, title, user.id, r.lead_quality || 'Raw', r.lead_source || 'CSV Import', stage, Number(r.expected_value || 0), PROB_MAP[stage], String(r.next_followup_date || ''), String(r.notes || ''));
          created++;
        }
        db.exec('COMMIT');
      } catch (e) {
        db.exec('ROLLBACK');
        throw e;
      }
      logAudit(db, oid, user.id, user.full_name, 'CRM', 'Bulk Imported Leads', 'Lead', `${created} rows`);
      return jsonOk({ created });
    }

    if (action === 'lead_activity_add') {
      const leadId = Number(body.lead_id);
      const summary = String(body.summary || '').trim();
      if (!leadId || !summary) return jsonErr('Lead and activity summary are required.');
      const lead = db.prepare('SELECT caseno FROM leads WHERE id = ? AND org_id = ?').get(leadId, oid);
      if (!lead) return jsonErr('Lead not found.');

      db.prepare(`
        INSERT INTO lead_activities (org_id, lead_id, caseno, activity_type, summary, notes, next_followup_date, staff_id, staff_name)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
      `).run(oid, leadId, lead.caseno, body.activity_type || 'Call', summary, String(body.notes || ''), String(body.next_followup_date || ''), user.id, user.full_name);

      if (body.next_followup_date) {
        db.prepare("UPDATE leads SET next_followup_date = ?, updated_at = datetime('now') WHERE id = ? AND org_id = ?").run(String(body.next_followup_date), leadId, oid);
      }
      logAudit(db, oid, user.id, user.full_name, 'CRM', `Logged ${body.activity_type || 'Call'}`, 'Lead', lead.caseno, summary);
      return jsonOk();
    }

    if (action === 'lead_detail') {
      const id = Number(body.id);
      const lead = db.prepare(`
        SELECT l.*, a.acct_name, a.city, a.gstin, c.full_name AS contact_name, c.email AS contact_email, c.phone AS contact_phone,
               sp.full_name AS assigned_sales_name
        FROM leads l
        LEFT JOIN accounts a ON a.id = l.account_id
        LEFT JOIN contacts c ON c.id = l.contact_id
        LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
        WHERE l.id = ? AND l.org_id = ?
      `).get(id, oid);
      if (!lead) return jsonErr('Lead not found.', 404);
      const activities = db.prepare('SELECT * FROM lead_activities WHERE lead_id = ? AND org_id = ? ORDER BY id DESC').all(id, oid);
      return jsonOk({ lead, activities });
    }

    return jsonErr('Unknown CRM action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
