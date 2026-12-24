import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { hashPassword, logAudit, notifyOrg } from '@/lib/db';

export async function GET(req) {
  const { db, user } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const invoices = db.prepare('SELECT * FROM invoices WHERE org_id = ? ORDER BY id DESC LIMIT 100').all(oid);
  const payments = db.prepare(`
    SELECT p.*, i.invoice_no, i.customer_name
    FROM payments p JOIN invoices i ON i.id = p.invoice_id
    WHERE p.org_id = ? ORDER BY p.id DESC LIMIT 100
  `).all(oid);
  const tickets = db.prepare(`
    SELECT t.*, (SELECT COUNT(*) FROM ticket_replies tr WHERE tr.ticket_id = t.id) AS reply_count
    FROM support_tickets t WHERE t.org_id = ? ORDER BY t.id DESC LIMIT 100
  `).all(oid);
  const customerLogins = db.prepare(`
    SELECT cu.id, cu.full_name, cu.email, cu.phone, cu.is_active, cu.created_at, a.acct_name, a.acct_code
    FROM customer_users cu JOIN accounts a ON a.id = cu.account_id
    WHERE cu.org_id = ? ORDER BY cu.id DESC
  `).all(oid);
  const accounts = db.prepare('SELECT id, acct_code, acct_name FROM accounts WHERE org_id = ? ORDER BY acct_name ASC').all(oid);

  return jsonOk({ invoices, payments, tickets, customerLogins, accounts });
}

export async function POST(req) {
  try {
    const { db, user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    const oid = user.org_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'invoice_detail') {
      const id = Number(body.id);
      const invoice = db.prepare('SELECT * FROM invoices WHERE id = ? AND org_id = ?').get(id, oid);
      if (!invoice) return jsonErr('Invoice not found.', 404);
      const details = db.prepare('SELECT * FROM invoice_details WHERE invoice_id = ? ORDER BY id ASC').all(id);
      const payments = db.prepare('SELECT * FROM payments WHERE invoice_id = ? ORDER BY id DESC').all(id);
      return jsonOk({ invoice, details, payments });
    }

    if (action === 'invoice_save') {
      const accountId = body.account_id ? Number(body.account_id) : null;
      const acct = accountId ? db.prepare('SELECT acct_name FROM accounts WHERE id = ? AND org_id = ?').get(accountId, oid) : null;
      const customerName = String(acct?.acct_name || body.customer_name || '').trim();
      const lines = Array.isArray(body.items) ? body.items : [];
      if (!customerName || !lines.length) return jsonErr('Customer and line items are required.');

      let sub = 0;
      let tax = 0;
      for (const ln of lines) {
        const lt = Number(ln.qty || 0) * Number(ln.unit_price || 0);
        sub += lt;
        tax += lt * (Number(ln.gst_rate ?? 18) / 100);
      }
      const grand = Math.round((sub + tax) * 100) / 100;
      const invNo = `INV-${new Date().getFullYear().toString().slice(-2)}-${Math.floor(100 + Math.random() * 899)}`;

      db.exec('BEGIN');
      let invId = 0;
      try {
        const info = db.prepare(`
          INSERT INTO invoices (org_id, account_id, po_no, invoice_no, invoice_date, due_date, caseno, quote_no, customer_name, subtotal, tax_total, grand_total, paid_amount, status, notes)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'Unpaid', ?)
        `).run(
          oid, accountId, String(body.po_no || ''), invNo, new Date().toISOString().slice(0, 10),
          body.due_date || new Date(Date.now() + 15 * 86400000).toISOString().slice(0, 10),
          String(body.caseno || ''), String(body.quote_no || ''), customerName,
          Math.round(sub * 100) / 100, Math.round(tax * 100) / 100, grand, String(body.notes || '')
        );
        invId = Number(info.lastInsertRowid);
        const det = db.prepare('INSERT INTO invoice_details (invoice_id, item_code, item_name, hsn_code, qty, unit_price, gst_rate, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        for (const ln of lines) {
          const lt = Number(ln.qty || 0) * Number(ln.unit_price || 0);
          det.run(invId, String(ln.item_code || 'ITEM'), String(ln.item_name || 'Item'), String(ln.hsn_code || ''), Number(ln.qty || 1), Number(ln.unit_price || 0), Number(ln.gst_rate ?? 18), Math.round(lt * 100) / 100);
        }
        db.exec('COMMIT');
      } catch (e) {
        db.exec('ROLLBACK');
        throw e;
      }

      logAudit(db, oid, user.id, user.full_name, 'Invoices', 'Created Invoice', 'Invoice', invNo, `${customerName} (₹${grand})`);
      return jsonOk({ id: invId, invoice_no: invNo });
    }

    if (action === 'record_payment') {
      const invoiceId = Number(body.invoice_id);
      const inv = db.prepare('SELECT * FROM invoices WHERE id = ? AND org_id = ?').get(invoiceId, oid);
      if (!inv) return jsonErr('Invoice not found.');
      const balance = Math.max(0, Math.round((inv.grand_total - inv.paid_amount) * 100) / 100);
      const amount = Number(body.amount || balance);
      if (amount <= 0 || amount > balance) return jsonErr(`Amount must be between 1 and ₹${balance}`);

      const newPaid = Math.round((inv.paid_amount + amount) * 100) / 100;
      const newStatus = newPaid >= inv.grand_total ? 'Paid' : 'Partial';
      const payNo = `PAY-${new Date().getFullYear().toString().slice(-2)}-${Math.floor(1000 + Math.random() * 8999)}`;

      db.prepare(`
        INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completed', ?)
      `).run(oid, inv.account_id, invoiceId, payNo, new Date().toISOString().slice(0, 10), amount, body.payment_mode || 'NEFT / RTGS', String(body.reference_no || payNo), user.full_name, String(body.notes || 'Recorded by staff'));
      db.prepare('UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ?').run(newPaid, newStatus, invoiceId);
      logAudit(db, oid, user.id, user.full_name, 'Invoices', `Recorded Payment ₹${amount}`, 'Invoice', inv.invoice_no, payNo);
      return jsonOk({ payment_no: payNo, status: newStatus });
    }

    if (action === 'ticket_status') {
      const id = Number(body.id);
      const status = String(body.status || 'Resolved');
      db.prepare("UPDATE support_tickets SET status = ?, updated_at = datetime('now') WHERE id = ? AND org_id = ?").run(status, id, oid);
      logAudit(db, oid, user.id, user.full_name, 'Support', `Ticket -> ${status}`, 'Ticket', id);
      return jsonOk();
    }

    if (action === 'ticket_detail') {
      const id = Number(body.id);
      const ticket = db.prepare('SELECT * FROM support_tickets WHERE id = ? AND org_id = ?').get(id, oid);
      if (!ticket) return jsonErr('Ticket not found.', 404);
      const replies = db.prepare('SELECT * FROM ticket_replies WHERE ticket_id = ? ORDER BY id ASC').all(id);
      return jsonOk({ ticket, replies });
    }

    if (action === 'ticket_reply') {
      const ticketId = Number(body.ticket_id);
      const msg = String(body.message || '').trim();
      if (!ticketId || !msg) return jsonErr('Message required.');
      db.prepare('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)')
        .run(oid, ticketId, 'staff', user.full_name, msg);
      db.prepare("UPDATE support_tickets SET status = CASE WHEN status = 'Open' THEN 'In Progress' ELSE status END, updated_at = datetime('now') WHERE id = ? AND org_id = ?").run(ticketId, oid);
      logAudit(db, oid, user.id, user.full_name, 'Support', 'Replied to Ticket', 'Ticket', ticketId);
      return jsonOk();
    }

    if (action === 'customer_login_create') {
      const accountId = Number(body.account_id);
      const fullName = String(body.full_name || '').trim();
      const email = String(body.email || '').trim();
      const password = String(body.password || '');
      if (!accountId || !fullName || !email || password.length < 6) {
        return jsonErr('Account, full name, email, and password (min 6 chars) are required.');
      }
      const dupS = db.prepare('SELECT id FROM staff WHERE LOWER(email) = LOWER(?)').get(email);
      const dupC = db.prepare('SELECT id FROM customer_users WHERE LOWER(email) = LOWER(?)').get(email);
      if (dupS || dupC) return jsonErr('Email is already registered.');

      db.prepare(`
        INSERT INTO customer_users (org_id, account_id, full_name, email, phone, password_hash)
        VALUES (?, ?, ?, ?, ?, ?)
      `).run(oid, accountId, fullName, email, String(body.phone || ''), hashPassword(password));
      logAudit(db, oid, user.id, user.full_name, 'CustomerPortal', 'Created Customer Login', 'Customer', email);
      notifyOrg(db, oid, user.full_name, 'Customer Portal Access Created', `Portal login issued for ${email}`, 'CustomerPortal', '/invoices?tab=portals');
      return jsonOk({ email });
    }

    return jsonErr('Unknown invoice/support action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
