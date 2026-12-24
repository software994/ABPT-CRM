import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { queryAll, queryOne } from '@/lib/db';

export async function GET() {
  const { user } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const role = user.role_key;
  const today = new Date().toISOString().slice(0, 10);

  const stageCounts = await queryAll(
    `SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(expected_value), 0) AS total_val
     FROM leads WHERE org_id = ? GROUP BY stage`,
    [oid]
  );

  const qualityCounts = await queryAll(
    `SELECT lead_quality, COUNT(*) AS cnt FROM leads WHERE org_id = ? GROUP BY lead_quality`,
    [oid]
  );

  const quoteStats = await queryOne(
    `SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total_val,
            SUM(CASE WHEN status IN ('Draft','Quote Review','Quote Revision') THEN 1 ELSE 0 END) AS pending_cnt,
            SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved_cnt
     FROM quotes WHERE org_id = ?`,
    [oid]
  );

  const itemStats = await queryOne(
    `SELECT COUNT(*) AS total_items,
            SUM(CASE WHEN (stock_qty - allocated_qty) <= reorder_level THEN 1 ELSE 0 END) AS low_stock_count,
            COALESCE(SUM(stock_qty * selling_price), 0) AS inventory_value
     FROM items WHERE org_id = ?`,
    [oid]
  );

  const acctCount = (await queryOne('SELECT COUNT(*) AS c FROM accounts WHERE org_id = ?', [oid]))?.c || 0;
  const contactCount = (await queryOne('SELECT COUNT(*) AS c FROM contacts WHERE org_id = ?', [oid]))?.c || 0;
  const activeSessions = (await queryOne('SELECT COUNT(*) AS c FROM staff_sessions WHERE org_id = ? AND is_active = 1', [oid]))?.c || 0;
  const staffCount = (await queryOne('SELECT COUNT(*) AS c FROM staff WHERE org_id = ? AND is_active = 1', [oid]))?.c || 0;

  const totalLeads = stageCounts.reduce((s, r) => s + Number(r.cnt), 0);
  const pipelineValue = stageCounts.filter((r) => r.stage !== 'Lost').reduce((s, r) => s + Number(r.total_val), 0);
  const wonValue = Number(stageCounts.find((r) => r.stage === 'Won')?.total_val || 0);

  const myLeads = await queryAll(
    `SELECT l.*, a.acct_name, c.full_name AS contact_name
     FROM leads l
     LEFT JOIN accounts a ON a.id = l.account_id
     LEFT JOIN contacts c ON c.id = l.contact_id
     WHERE l.org_id = ? AND (l.assigned_sales_id = ? OR ? IN ('SuperAdmin','Admin','Director','SalesManager'))
     ORDER BY l.id DESC LIMIT 8`,
    [oid, user.id, role]
  );

  const dueFollowups = await queryAll(
    `SELECT l.id, l.caseno, l.title, l.stage, l.next_followup_date, l.expected_value,
            a.acct_name, c.full_name AS contact_name, sp.full_name AS assigned_sales_name
     FROM leads l
     LEFT JOIN accounts a ON a.id = l.account_id
     LEFT JOIN contacts c ON c.id = l.contact_id
     LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
     WHERE l.org_id = ? AND l.next_followup_date != '' AND l.stage NOT IN ('Won','Lost')
       AND (? IN ('SuperAdmin','Admin','Director','SalesManager') OR l.assigned_sales_id = ?)
     ORDER BY l.next_followup_date ASC LIMIT 10`,
    [oid, role, user.id]
  );

  const teamLeaderboard = await queryAll(
    `SELECT s.id, s.full_name, r.role_name,
            COUNT(l.id) AS leads_count,
            COALESCE(SUM(l.expected_value), 0) AS pipeline_val,
            SUM(CASE WHEN l.stage = 'Won' THEN 1 ELSE 0 END) AS won_count
     FROM staff s
     JOIN roles r ON r.id = s.role_id
     LEFT JOIN leads l ON l.assigned_sales_id = s.id AND l.org_id = s.org_id
     WHERE s.org_id = ? AND s.is_active = 1
     GROUP BY s.id, s.full_name, r.role_name
     ORDER BY pipeline_val DESC LIMIT 8`,
    [oid]
  );

  const rfqLeads = await queryAll(
    `SELECT l.id, l.caseno, l.title, l.stage, l.expected_value, a.acct_name, sp.full_name AS assigned_sales_name
     FROM leads l
     LEFT JOIN accounts a ON a.id = l.account_id
     LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
     WHERE l.org_id = ? AND l.stage IN ('RFQ','Budgetory','Quote Revision')
     ORDER BY l.id DESC LIMIT 10`,
    [oid]
  );

  const recentQuotes = await queryAll('SELECT * FROM quotes WHERE org_id = ? ORDER BY id DESC LIMIT 8', [oid]);
  const lowStockItems = await queryAll(
    'SELECT * FROM items WHERE org_id = ? AND (stock_qty - allocated_qty) <= reorder_level ORDER BY (stock_qty - allocated_qty) ASC LIMIT 8',
    [oid]
  );
  const recentMovements = await queryAll('SELECT * FROM stock_movements WHERE org_id = ? ORDER BY id DESC LIMIT 8', [oid]);
  const recentLogs = await queryAll('SELECT * FROM audit_logs WHERE org_id = ? ORDER BY id DESC LIMIT 8', [oid]);

  return jsonOk({
    role,
    today,
    kpis: {
      totalLeads,
      pipelineValue,
      wonValue,
      acctCount,
      contactCount,
      quotesCount: quoteStats?.cnt || 0,
      quotesValue: Number(quoteStats?.total_val || 0),
      pendingQuotes: Number(quoteStats?.pending_cnt || 0),
      approvedQuotes: Number(quoteStats?.approved_cnt || 0),
      totalItems: itemStats?.total_items || 0,
      lowStockCount: Number(itemStats?.low_stock_count || 0),
      inventoryValue: Number(itemStats?.inventory_value || 0),
      activeSessions,
      staffCount,
    },
    stageCounts,
    qualityCounts,
    myLeads,
    dueFollowups,
    teamLeaderboard,
    rfqLeads,
    recentQuotes,
    lowStockItems,
    recentMovements,
    recentLogs,
  });
}
