import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { queryAll, queryOne, execRun, withTransaction, logAudit, notifyOrg } from '@/lib/db';

export async function GET(req) {
  const { user } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const sp = new URL(req.url).searchParams;
  const q = String(sp.get('q') || '').trim();
  const status = String(sp.get('status') || '').trim();
  const leadId = sp.get('lead_id');
  const page = Math.max(1, Number(sp.get('page') || 1));
  const limit = Math.min(100, Math.max(10, Number(sp.get('limit') || 25)));
  const offset = (page - 1) * limit;

  const where = ['org_id = ?'];
  const args = [oid];
  if (status && status !== 'All') { where.push('status = ?'); args.push(status); }
  if (leadId) { where.push('lead_id = ?'); args.push(Number(leadId)); }
  if (q) {
    where.push('(quote_no LIKE ? OR customer_name LIKE ? OR caseno LIKE ? OR sales_person LIKE ?)');
    const lk = `%${q}%`;
    args.push(lk, lk, lk, lk);
  }

  const wSql = where.join(' AND ');
  const total = (await queryOne(`SELECT COUNT(*) AS c FROM quotes WHERE ${wSql}`, args))?.c || 0;
  const quotes = await queryAll(`SELECT * FROM quotes WHERE ${wSql} ORDER BY id DESC LIMIT ${limit} OFFSET ${offset}`, args);
  return jsonOk({ quotes, total, page, limit });
}

export async function POST(req) {
  try {
    const { user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    const oid = user.org_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'quote_detail') {
      const id = Number(body.id);
      const quote = await queryOne('SELECT * FROM quotes WHERE id = ? AND org_id = ?', [id, oid]);
      if (!quote) return jsonErr('Quote not found.', 404);
      const details = await queryAll('SELECT * FROM quote_details WHERE quote_id = ? ORDER BY id ASC', [id]);
      return jsonOk({ quote, details });
    }

    if (action === 'quote_save') {
      const customerName = String(body.customer_name || '').trim();
      const lines = Array.isArray(body.items) ? body.items : [];
      if (!customerName || !lines.length) return jsonErr('Customer name and at least 1 line item are required.');

      let sub = 0;
      let tax = 0;
      for (const ln of lines) {
        const lt = Number(ln.qty || 0) * Number(ln.unit_price || 0);
        sub += lt;
        tax += lt * (Number(ln.gst_rate ?? 18) / 100);
      }
      const grand = Math.round((sub + tax) * 100) / 100;
      const quoteNo = `QT-${new Date().getFullYear().toString().slice(-2)}-${Math.floor(1000 + Math.random() * 8999)}`;

      const quoteId = await withTransaction(async (tx) => {
        const res = await tx.execRun(
          `INSERT INTO quotes (org_id, quote_no, quote_date, lead_id, caseno, customer_name, sales_person, created_by, status, validity_days, subtotal, tax_total, grand_total, notes)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            oid, quoteNo, new Date().toISOString().slice(0, 10),
            body.lead_id ? Number(body.lead_id) : null,
            String(body.caseno || '').trim(),
            customerName,
            body.sales_person || user.full_name,
            user.id,
            body.status || 'Draft',
            Number(body.validity_days || 15),
            Math.round(sub * 100) / 100,
            Math.round(tax * 100) / 100,
            grand,
            String(body.notes || ''),
          ]
        );
        const qid = res.insertId;
        for (const ln of lines) {
          const lt = Number(ln.qty || 0) * Number(ln.unit_price || 0);
          await tx.execRun(
            `INSERT INTO quote_details (quote_id, item_id, item_code, item_name, make, hsn_code, qty, unit_price, gst_rate, line_total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
            [qid, ln.item_id ? Number(ln.item_id) : null, String(ln.item_code || 'CUSTOM'), String(ln.item_name || 'Item'), String(ln.make || ''), String(ln.hsn_code || ''), Number(ln.qty || 1), Number(ln.unit_price || 0), Number(ln.gst_rate ?? 18), Math.round(lt * 100) / 100]
          );
        }
        if (body.lead_id) {
          await tx.execRun("UPDATE leads SET stage = 'Quote Revision', probability = 75, updated_at = NOW() WHERE id = ? AND org_id = ?", [Number(body.lead_id), oid]);
        }
        return qid;
      });

      await logAudit(oid, user.id, user.full_name, 'Quotes', 'Created Quote', 'Quote', quoteNo, `${customerName} (${grand})`);
      await notifyOrg(oid, user.full_name, `New Quote ${quoteNo}`, `Created for ${customerName}`, 'Quotes', '/quotes');
      return jsonOk({ id: quoteId, quote_no: quoteNo });
    }

    if (action === 'quote_status') {
      const id = Number(body.id);
      const status = String(body.status || '');
      if (!id || !status) return jsonErr('Quote ID and status are required.');
      await execRun('UPDATE quotes SET status = ? WHERE id = ? AND org_id = ?', [status, id, oid]);
      await logAudit(oid, user.id, user.full_name, 'Quotes', `Status -> ${status}`, 'Quote', id);
      return jsonOk();
    }

    if (action === 'quote_revision') {
      const id = Number(body.id);
      await execRun("UPDATE quotes SET revision_no = revision_no + 1, status = 'Quote Revision' WHERE id = ? AND org_id = ?", [id, oid]);
      await logAudit(oid, user.id, user.full_name, 'Quotes', 'Bumped Quote Revision', 'Quote', id);
      return jsonOk();
    }

    return jsonErr('Unknown quote action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
