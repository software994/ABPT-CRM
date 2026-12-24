import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';

export async function GET() {
  const { db, user } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const role = user.role_key;
  const today = new Date().toISOString().slice(0, 10);

  // Common CRM Aggregates (fast indexed queries)
  const stageCounts = db.prepare(`
    SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(expected_value), 0) AS total_val
    FROM leads WHERE org_id = ?
    GROUP BY stage
  `).all(oid);

  const qualityCounts = db.prepare(`
    SELECT lead_quality, COUNT(*) AS cnt
    FROM leads WHERE org_id = ?
    GROUP BY lead_quality
  `).all(oid);

  const quoteStats = db.prepare(`
    SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total), 0) AS total_val,
           SUM(CASE WHEN status IN ('Draft','Quote Review','Quote Revision') THEN 1 ELSE 0 END) AS pending_cnt,
           SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved_cnt
    FROM quotes WHERE org_id = ?
  `).get(oid);

  const itemStats = db.prepare(`
    SELECT COUNT(*) AS total_items,
           SUM(CASE WHEN (stock_qty - allocated_qty) <= reorder_level THEN 1 ELSE 0 END) AS low_stock_count,
           COALESCE(SUM(stock_qty * selling_price), 0) AS inventory_value
    FROM items WHERE org_id = ?
  `).get(oid);

  const acctCount = db.prepare('SELECT COUNT(*) AS c FROM accounts WHERE org_id = ?').get(oid).c;
  const contactCount = db.prepare('SELECT COUNT(*) AS c FROM contacts WHERE org_id = ?').get(oid).c;
  const activeSessions = db.prepare('SELECT COUNT(*) AS c FROM staff_sessions WHERE org_id = ? AND is_active = 1').get(oid).c;
  const staffCount = db.prepare('SELECT COUNT(*) AS c FROM staff WHERE org_id = ? AND is_active = 1').get(oid).c;

  const totalLeads = stageCounts.reduce((s, r) => s + r.cnt, 0);
  const pipelineValue = stageCounts.filter((r) => r.stage !== 'Lost').reduce((s, r) => s + r.total_val, 0);
  const wonValue = stageCounts.find((r) => r.stage === 'Won')?.total_val || 0;

  // Role-tailored datasets
  const myLeads = db.prepare(`
    SELECT l.*, a.acct_name, c.full_name AS contact_name
    FROM leads l
    LEFT JOIN accounts a ON a.id = l.account_id
    LEFT JOIN contacts c ON c.id = l.contact_id
    WHERE l.org_id = ? AND (l.assigned_sales_id = ? OR ? IN ('SuperAdmin','Admin','Director','SalesManager'))
    ORDER BY l.id DESC LIMIT 8
  `).all(oid, user.id, role);

  const dueFollowups = db.prepare(`
    SELECT l.id, l.caseno, l.title, l.stage, l.next_followup_date, l.expected_value,
           a.acct_name, c.full_name AS contact_name, sp.full_name AS assigned_sales_name
    FROM leads l
    LEFT JOIN accounts a ON a.id = l.account_id
    LEFT JOIN contacts c ON c.id = l.contact_id
    LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
    WHERE l.org_id = ? AND l.next_followup_date != '' AND l.stage NOT IN ('Won','Lost')
      AND (? IN ('SuperAdmin','Admin','Director','SalesManager') OR l.assigned_sales_id = ?)
    ORDER BY l.next_followup_date ASC LIMIT 10
  `).all(oid, role, user.id);

  const teamLeaderboard = db.prepare(`
    SELECT s.id, s.full_name, r.role_name,
           COUNT(l.id) AS leads_count,
           COALESCE(SUM(l.expected_value), 0) AS pipeline_val,
           SUM(CASE WHEN l.stage = 'Won' THEN 1 ELSE 0 END) AS won_count
    FROM staff s
    JOIN roles r ON r.id = s.role_id
    LEFT JOIN leads l ON l.assigned_sales_id = s.id AND l.org_id = s.org_id
    WHERE s.org_id = ? AND s.is_active = 1
    GROUP BY s.id
    ORDER BY pipeline_val DESC LIMIT 8
  `).all(oid);

  const rfqLeads = db.prepare(`
    SELECT l.id, l.caseno, l.title, l.stage, l.expected_value, a.acct_name, sp.full_name AS assigned_sales_name
    FROM leads l
    LEFT JOIN accounts a ON a.id = l.account_id
    LEFT JOIN staff sp ON sp.id = l.assigned_sales_id
    WHERE l.org_id = ? AND l.stage IN ('RFQ','Budgetory','Quote Revision')
    ORDER BY l.id DESC LIMIT 10
  `).all(oid);

  const recentQuotes = db.prepare(`
    SELECT * FROM quotes WHERE org_id = ? ORDER BY id DESC LIMIT 8
  `).all(oid);

  const lowStockItems = db.prepare(`
    SELECT * FROM items WHERE org_id = ? AND (stock_qty - allocated_qty) <= reorder_level ORDER BY (stock_qty - allocated_qty) ASC LIMIT 8
  `).all(oid);

  const recentMovements = db.prepare(`
    SELECT * FROM stock_movements WHERE org_id = ? ORDER BY id DESC LIMIT 8
  `).all(oid);

  const recentLogs = db.prepare(`
    SELECT * FROM audit_logs WHERE org_id = ? ORDER BY id DESC LIMIT 8
  `).all(oid);

  return jsonOk({
    role,
    today,
    kpis: {
      totalLeads,
      pipelineValue,
      wonValue,
      acctCount,
      contactCount,
      quotesCount: quoteStats.cnt || 0,
      quotesValue: quoteStats.total_val || 0,
      pendingQuotes: quoteStats.pending_cnt || 0,
      approvedQuotes: quoteStats.approved_cnt || 0,
      totalItems: itemStats.total_items || 0,
      lowStockCount: itemStats.low_stock_count || 0,
      inventoryValue: itemStats.inventory_value || 0,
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
