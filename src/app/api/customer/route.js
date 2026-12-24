import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { queryAll, queryOne, execRun, withTransaction, logAudit, notifyOrg } from '@/lib/db';

export async function GET() {
  const { customer, org } = await getAuthContext();
  if (!customer) return jsonErr('Customer portal authentication required.', 401);

  const oid = customer.org_id;
  const acctId = customer.account_id;

  const ongoingCases = await queryAll(
    `SELECT l.id, l.caseno, l.title, l.customer_po_no AS po_no, l.item_name, l.item_desc, l.order_qty, l.delivery_qty, l.expected_date,
            l.stage, l.priority, l.expected_value, l.probability, l.next_followup_date, l.notes, l.updated_at,
            sp.full_name AS assigned_sales_name, sp.email AS sales_email, sp.phone AS sales_phone
     FROM leads l
     LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
     WHERE l.org_id = ? AND l.account_id = ?
     ORDER BY l.id DESC`,
    [oid, acctId]
  );

  const invoices = await queryAll(
    'SELECT *, (grand_total - paid_amount) AS balance_amount FROM invoices WHERE org_id = ? AND account_id = ? ORDER BY id DESC',
    [oid, acctId]
  );

  const payments = await queryAll(
    `SELECT p.*, i.invoice_no
     FROM payments p
     JOIN invoices i ON i.id = p.invoice_id
     WHERE p.org_id = ? AND p.account_id = ?
     ORDER BY p.id DESC`,
    [oid, acctId]
  );

  const tickets = await queryAll(
    `SELECT t.*, (SELECT COUNT(*) FROM ticket_replies tr WHERE tr.ticket_id = t.id) AS reply_count
     FROM support_tickets t
     WHERE t.org_id = ? AND t.account_id = ?
     ORDER BY t.id DESC`,
    [oid, acctId]
  );

  const totalBilled = invoices.reduce((s, i) => s + Number(i.grand_total || 0), 0);
  const totalPaid = invoices.reduce((s, i) => s + Number(i.paid_amount || 0), 0);
  const balanceDue = Math.max(0, totalBilled - totalPaid);
  const activeCasesCount = ongoingCases.filter((c) => !['Won', 'Lost'].includes(c.stage)).length;
  const openTicketsCount = tickets.filter((t) => !['Resolved', 'Closed'].includes(t.status)).length;

  return jsonOk({
    customer,
    org,
    kpis: { totalBilled, totalPaid, balanceDue, activeCasesCount, openTicketsCount },
    ongoingCases,
    invoices,
    payments,
    tickets,
  });
}

export async function POST(req) {
  try {
    const { customer } = await getAuthContext();
    if (!customer) return jsonErr('Customer portal authentication required.', 401);

    const oid = customer.org_id;
    const acctId = customer.account_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'invoice_detail') {
      const id = Number(body.id);
      const invoice = await queryOne('SELECT * FROM invoices WHERE id = ? AND org_id = ? AND account_id = ?', [id, oid, acctId]);
      if (!invoice) return jsonErr('Invoice not found.', 404);
      const details = await queryAll('SELECT * FROM invoice_details WHERE invoice_id = ? ORDER BY id ASC', [id]);
      const payments = await queryAll('SELECT * FROM payments WHERE invoice_id = ? ORDER BY id DESC', [id]);
      return jsonOk({ invoice, details, payments });
    }

    if (action === 'pay_balance') {
      const invoiceId = Number(body.invoice_id);
      const amount = Number(body.amount || 0);
      const mode = String(body.payment_mode || 'UPI').trim();
      const ref = String(body.reference_no || `REF-${Date.now().toString().slice(-6)}`).trim();

      const inv = await queryOne('SELECT * FROM invoices WHERE id = ? AND org_id = ? AND account_id = ?', [invoiceId, oid, acctId]);
      if (!inv) return jsonErr('Invoice not found.');

      const balance = Math.max(0, Math.round((Number(inv.grand_total) - Number(inv.paid_amount)) * 100) / 100);
      if (balance <= 0) return jsonErr('This invoice is already fully paid.');
      if (amount <= 0 || amount > balance) return jsonErr(`Enter an amount between 1 and ₹${balance}.`);

      const newPaid = Math.round((Number(inv.paid_amount) + amount) * 100) / 100;
      const newStatus = newPaid >= Number(inv.grand_total) ? 'Paid' : 'Partial';
      const payNo = `PAY-${new Date().getFullYear().toString().slice(-2)}-${Math.floor(1000 + Math.random() * 8999)}`;

      await withTransaction(async (tx) => {
        await tx.execRun(
          `INSERT INTO payments (org_id, account_id, invoice_id, payment_no, payment_date, amount, payment_mode, reference_no, paid_by_name, status, notes)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completed', ?)`,
          [oid, acctId, invoiceId, payNo, new Date().toISOString().slice(0, 10), amount, mode, ref, customer.full_name, String(body.notes || 'Customer portal balance payment')]
        );
        await tx.execRun('UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ?', [newPaid, newStatus, invoiceId]);
      });

      await logAudit(oid, null, customer.full_name, 'Invoices', `Customer Paid ₹${amount}`, 'Invoice', inv.invoice_no, `${payNo} via ${mode} (${ref})`);
      await notifyOrg(oid, customer.acct_name, `Payment Received: ${payNo}`, `${customer.acct_name} paid ₹${amount.toLocaleString('en-IN')} towards ${inv.invoice_no}.`, 'Payments', '/invoices');

      return jsonOk({ payment_no: payNo, status: newStatus, paid_amount: newPaid });
    }

    if (action === 'ticket_create') {
      const subject = String(body.subject || '').trim();
      const desc = String(body.description || '').trim();
      if (!subject) return jsonErr('Ticket subject is required.');
      const tktNo = `TKT-${new Date().getFullYear().toString().slice(-2)}-${Math.floor(1000 + Math.random() * 8999)}`;
      const prio = body.priority || 'Medium';
      const sla = prio === 'Urgent' ? '4 hrs' : prio === 'High' ? '24 hrs' : '48 hrs';

      const res = await execRun(
        `INSERT INTO support_tickets (org_id, account_id, customer_id, ticket_no, subject, category, caseno, invoice_no, customer_name, priority, status, sla_due, description)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?, ?)`,
        [oid, acctId, customer.id, tktNo, subject, body.category || 'Technical Support', String(body.caseno || ''), String(body.invoice_no || ''), customer.acct_name, prio, sla, desc]
      );
      const tktId = res.insertId;
      if (desc) {
        await execRun('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)', [oid, tktId, 'customer', customer.full_name, desc]);
      }

      await logAudit(oid, null, customer.full_name, 'Support', 'Raised Ticket', 'Ticket', tktNo, subject);
      await notifyOrg(oid, customer.acct_name, `New Ticket ${tktNo}`, `${customer.acct_name}: ${subject}`, 'Support', '/invoices?tab=tickets');
      return jsonOk({ id: tktId, ticket_no: tktNo });
    }

    if (action === 'ticket_detail') {
      const id = Number(body.id);
      const ticket = await queryOne('SELECT * FROM support_tickets WHERE id = ? AND org_id = ? AND account_id = ?', [id, oid, acctId]);
      if (!ticket) return jsonErr('Ticket not found.', 404);
      const replies = await queryAll('SELECT * FROM ticket_replies WHERE ticket_id = ? ORDER BY id ASC', [id]);
      return jsonOk({ ticket, replies });
    }

    if (action === 'ticket_reply') {
      const ticketId = Number(body.ticket_id);
      const msg = String(body.message || '').trim();
      if (!ticketId || !msg) return jsonErr('Message is required.');
      const ticket = await queryOne('SELECT * FROM support_tickets WHERE id = ? AND org_id = ? AND account_id = ?', [ticketId, oid, acctId]);
      if (!ticket) return jsonErr('Ticket not found.');

      await execRun('INSERT INTO ticket_replies (org_id, ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?, ?)', [oid, ticketId, 'customer', customer.full_name, msg]);
      await execRun('UPDATE support_tickets SET updated_at = NOW() WHERE id = ?', [ticketId]);
      await notifyOrg(oid, customer.acct_name, `Reply on ${ticket.ticket_no}`, msg, 'Support', '/invoices?tab=tickets');
      return jsonOk();
    }

    return jsonErr('Unknown customer action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
