<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
$user = $ctx['user'];
$org = $ctx['org'];
$role = (string)($user['role_key'] ?? 'SuperAdmin');

render_shell_start($ctx, '/dashboard', 'Dashboard');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title"><?= e($user['role_name']) ?> Dashboard</h1>
    <span class="page-count-pill"><?= e($org['company_name'] ?? '') ?></span>
  </div>
  <div class="flex gap-8 flex-wrap">
    <?php if (in_array($role, ['SuperAdmin', 'Admin', 'Director', 'SalesManager', 'SalesPerson'], true)): ?>
      <a href="<?= e(app_url('/leads?action=new')) ?>" class="jblue-button"><?= icon_svg('plus', 13) ?> New Lead</a>
    <?php endif; ?>
    <?php if (in_array($role, ['SuperAdmin', 'Admin', 'QuotationMaker', 'SalesManager'], true)): ?>
      <a href="<?= e(app_url('/quotes?action=new')) ?>" class="jblue-outline-button"><?= icon_svg('file', 13) ?> New Quote</a>
    <?php endif; ?>
    <?php if (in_array($role, ['SuperAdmin', 'Admin', 'ItemMasterManager'], true)): ?>
      <a href="<?= e(app_url('/items?tab=setup')) ?>" class="jblue-outline-button"><?= icon_svg('package', 13) ?> Import Items</a>
    <?php endif; ?>
  </div>
</div>

<div class="page-body">
  <?php if (empty($user['dismissed_welcome'])): ?>
    <div id="abptWelcomeCard" class="card mb-12 flex-between" style="padding:8px 14px;background:#f8fbff;border-left:3px solid var(--ev-sky-500);">
      <div class="fs-12">
        Signed in as <strong><?= e($user['full_name']) ?></strong> (<?= e($user['role_name']) ?>). Customize your color palette, small font, or vertical sidebar in
        <a href="<?= e(app_url('/settings?section=appearance')) ?>" class="fw-700">Appearance Settings</a>.
      </div>
      <button type="button" class="btn-ghost" title="Close welcome notice" aria-label="Close" onclick="dismissWelcome()">
        <?= icon_svg('x', 15) ?>
      </button>
    </div>
  <?php endif; ?>

  <div id="dashContainer">
    <div class="card card-body text-muted">Loading role metrics...</div>
  </div>
</div>

<script>
  const ROLE = <?= json_encode($role) ?>;
  const ORG_CODE = <?= json_encode($org['org_code'] ?? '') ?>;
  const LOC_FORMAT = <?= json_encode($org['location_format'] ?? '') ?>;

  async function dismissWelcome() {
    const el = document.getElementById('abptWelcomeCard');
    if (el) el.style.display = 'none';
    await ABPT.updatePreferences({ dismissed_welcome: 1 });
    ABPT.toast('Welcome notice hidden.');
  }

  async function loadDashboard() {
    const d = await ABPT.api('/api/dashboard');
    if (!d.ok) return;
    const k = d.kpis || {};
    const r = d.role || ROLE;
    const el = document.getElementById('dashContainer');

    if (r === 'SuperAdmin' || r === 'Admin') {
      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Total CRM Leads</div><div class="kpi-tile-val">' + k.totalLeads + '</div><div class="fs-11 text-muted">Pipeline: ' + ABPT.inr(k.pipelineValue) + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Quotations</div><div class="kpi-tile-val">' + k.quotesCount + '</div><div class="fs-11 text-muted">Value: ' + ABPT.inr(k.quotesValue) + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Active Staff &amp; Sessions</div><div class="kpi-tile-val">' + k.staffCount + ' / ' + k.activeSessions + '</div><div class="fs-11 text-muted">Company Code: ' + ABPT.esc(ORG_CODE) + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Item Master SKUs</div><div class="kpi-tile-val">' + k.totalItems + '</div><div class="fs-11 text-red">' + k.lowStockCount + ' Low Stock</div></div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Team Pipeline Contribution</h3><a href="' + ABPT.url('/team') + '" class="fs-11 fw-700">Manage Staff &rsaquo;</a></div>' +
            '<table class="crm-table"><thead><tr><th>Staff Member</th><th>Role</th><th>Leads</th><th class="text-right">Pipeline</th></tr></thead><tbody>' +
            (d.teamLeaderboard || []).map((t) => '<tr><td class="fw-600">' + ABPT.esc(t.full_name) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(t.role_name) + '</span></td><td>' + t.leads_count + '</td><td class="text-right fw-700">' + ABPT.inr(t.pipeline_val) + '</td></tr>').join('') +
            '</tbody></table>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Recent Governance &amp; Audit Activity</h3><a href="' + ABPT.url('/audit-logs') + '" class="fs-11 fw-700">All Logs &rsaquo;</a></div>' +
            '<table class="crm-table"><thead><tr><th>Actor</th><th>Module</th><th>Action</th><th class="text-right">Time</th></tr></thead><tbody>' +
            (d.recentLogs || []).map((l) => '<tr><td class="fw-600">' + ABPT.esc(l.staff_name) + '</td><td><span class="jstatus-pill pill-navy">' + ABPT.esc(l.module) + '</span></td><td>' + ABPT.esc(l.action) + '</td><td class="text-right fs-11 text-muted">' + ABPT.esc(String(l.created_at || '').slice(11, 16)) + '</td></tr>').join('') +
            '</tbody></table>' +
          '</div>' +
        '</div>';
    } else if (r === 'Director') {
      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Active Pipeline</div><div class="kpi-tile-val">' + ABPT.inr(k.pipelineValue) + '</div><div class="fs-11 text-muted">' + k.totalLeads + ' Total Leads</div></div>' +
          '<div class="kpi-tile" style="border-left-color:var(--ev-teal-paid)"><div class="kpi-tile-lbl">Closed Won Revenue</div><div class="kpi-tile-val text-green">' + ABPT.inr(k.wonValue) + '</div><div class="fs-11 text-muted">Converted deals</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Quoted Business</div><div class="kpi-tile-val">' + ABPT.inr(k.quotesValue) + '</div><div class="fs-11 text-muted">' + k.pendingQuotes + ' Pending Review</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Accounts &amp; Contacts</div><div class="kpi-tile-val">' + k.acctCount + ' / ' + k.contactCount + '</div><div class="fs-11 text-muted">Active customer base</div></div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Funnel Stage Breakdown</h3><a href="' + ABPT.url('/leads?view=kanban') + '" class="fs-11 fw-700">Open Pipeline &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Stage</th><th>Leads</th><th class="text-right">Expected Value</th></tr></thead><tbody>' +
          ((d.stageCounts || []).length ? d.stageCounts.map((s) => '<tr><td class="fw-600">' + ABPT.esc(s.stage) + '</td><td>' + s.cnt + '</td><td class="text-right fw-700">' + ABPT.inr(s.total_val) + '</td></tr>').join('') : '<tr><td colspan="3" class="text-muted" style="text-align:center;padding:20px;">No leads yet.</td></tr>') +
          '</tbody></table></div>' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Salesperson Performance</h3></div><table class="crm-table"><thead><tr><th>Salesperson</th><th>Leads</th><th>Won</th><th class="text-right">Value</th></tr></thead><tbody>' +
          (d.teamLeaderboard || []).map((t) => '<tr><td class="fw-600">' + ABPT.esc(t.full_name) + '</td><td>' + t.leads_count + '</td><td>' + (t.won_count || 0) + '</td><td class="text-right fw-700">' + ABPT.inr(t.pipeline_val) + '</td></tr>').join('') +
          '</tbody></table></div>' +
        '</div>';
    } else if (r === 'SalesManager') {
      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Team Leads</div><div class="kpi-tile-val">' + k.totalLeads + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Team Pipeline</div><div class="kpi-tile-val">' + ABPT.inr(k.pipelineValue) + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Scheduled Follow-Ups</div><div class="kpi-tile-val">' + (d.dueFollowups || []).length + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Quotes Awaiting Review</div><div class="kpi-tile-val">' + k.pendingQuotes + '</div></div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Team Workload &amp; Conversion</h3><a href="' + ABPT.url('/leads') + '" class="fs-11 fw-700">Inspect Leads &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Owner</th><th>Leads</th><th>Won</th><th class="text-right">Pipeline</th></tr></thead><tbody>' +
          (d.teamLeaderboard || []).map((t) => '<tr><td class="fw-600">' + ABPT.esc(t.full_name) + '</td><td>' + t.leads_count + '</td><td>' + (t.won_count || 0) + '</td><td class="text-right fw-700">' + ABPT.inr(t.pipeline_val) + '</td></tr>').join('') +
          '</tbody></table></div>' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Follow-Up SLA Watchlist</h3><a href="' + ABPT.url('/followups') + '" class="fs-11 fw-700">Open Queue &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Lead</th><th>Owner</th><th>Due Date</th><th class="text-right">Stage</th></tr></thead><tbody>' +
          ((d.dueFollowups || []).length ? d.dueFollowups.map((f) => '<tr><td class="fw-600">' + ABPT.esc(f.title) + '</td><td>' + ABPT.esc(f.assigned_sales_name || '-') + '</td><td>' + ABPT.esc(f.next_followup_date) + '</td><td class="text-right"><span class="jstatus-pill pill-amber">' + ABPT.esc(f.stage) + '</span></td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">No pending follow-ups.</td></tr>') +
          '</tbody></table></div>' +
        '</div>';
    } else if (r === 'SalesPerson') {
      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">My Active Leads</div><div class="kpi-tile-val">' + (d.myLeads || []).length + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">My Due Follow-Ups</div><div class="kpi-tile-val">' + (d.dueFollowups || []).length + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Assigned Accounts</div><div class="kpi-tile-val">' + k.acctCount + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Active Quotations</div><div class="kpi-tile-val">' + k.quotesCount + '</div></div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card"><div class="card-header"><h3 class="card-title">My Daily Follow-Up Queue</h3><a href="' + ABPT.url('/followups') + '" class="fs-11 fw-700">All Follow-Ups &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Lead / Account</th><th>Contact</th><th>Follow-Up</th><th class="text-right">Value</th></tr></thead><tbody>' +
          ((d.dueFollowups || []).length ? d.dueFollowups.map((f) => '<tr><td><a href="' + ABPT.url('/leads?q=' + encodeURIComponent(f.caseno)) + '" class="record-link">' + ABPT.esc(f.title) + '</a><div class="fs-11 text-muted">' + ABPT.esc(f.acct_name || '') + '</div></td><td>' + ABPT.esc(f.contact_name || '-') + '</td><td><span class="jstatus-pill pill-amber">' + ABPT.esc(f.next_followup_date) + '</span></td><td class="text-right fw-700">' + ABPT.inr(f.expected_value) + '</td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">No scheduled calls today.</td></tr>') +
          '</tbody></table></div>' +
          '<div class="card"><div class="card-header"><h3 class="card-title">My Latest Leads</h3><a href="' + ABPT.url('/leads?view=accordion') + '" class="fs-11 fw-700">Chevron View &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Case</th><th>Lead Name</th><th>Quality</th><th class="text-right">Stage</th></tr></thead><tbody>' +
          ((d.myLeads || []).length ? d.myLeads.map((l) => '<tr><td><code>' + ABPT.esc(l.caseno) + '</code></td><td class="fw-600">' + ABPT.esc(l.title) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(l.lead_quality) + '</span></td><td class="text-right"><span class="jstatus-pill pill-navy">' + ABPT.esc(l.stage) + '</span></td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">No leads assigned yet.</td></tr>') +
          '</tbody></table></div>' +
        '</div>';
    } else if (r === 'QuotationMaker') {
      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">RFQs Waiting Quote</div><div class="kpi-tile-val">' + (d.rfqLeads || []).length + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Total Quotes</div><div class="kpi-tile-val">' + k.quotesCount + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Pending Review</div><div class="kpi-tile-val">' + k.pendingQuotes + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Approved Quotes</div><div class="kpi-tile-val text-green">' + k.approvedQuotes + '</div></div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card"><div class="card-header"><h3 class="card-title">RFQ &amp; Revision Leads Queue</h3><a href="' + ABPT.url('/leads?stage=RFQ') + '" class="fs-11 fw-700">View RFQs &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Case</th><th>Lead / Account</th><th>Stage</th><th class="text-right">Action</th></tr></thead><tbody>' +
          ((d.rfqLeads || []).length ? d.rfqLeads.map((rfq) => '<tr><td><code>' + ABPT.esc(rfq.caseno) + '</code></td><td><div class="fw-600">' + ABPT.esc(rfq.title) + '</div><div class="fs-11 text-muted">' + ABPT.esc(rfq.acct_name || '-') + '</div></td><td><span class="jstatus-pill pill-amber">' + ABPT.esc(rfq.stage) + '</span></td><td class="text-right"><a href="' + ABPT.url('/quotes?action=new&lead_id=' + rfq.id) + '" class="jblue-button btn-sm">Make Quote &rarr;</a></td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">No pending RFQs.</td></tr>') +
          '</tbody></table></div>' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Recent Quotations</h3><a href="' + ABPT.url('/quotes') + '" class="fs-11 fw-700">All Quotes &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Quote #</th><th>Customer</th><th>Status</th><th class="text-right">Total</th></tr></thead><tbody>' +
          ((d.recentQuotes || []).length ? d.recentQuotes.map((q) => '<tr><td><code>' + ABPT.esc(q.quote_no) + '</code></td><td class="fw-600">' + ABPT.esc(q.customer_name) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(q.status) + '</span></td><td class="text-right fw-700">' + ABPT.inr(q.grand_total) + '</td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">No quotes created yet.</td></tr>') +
          '</tbody></table></div>' +
        '</div>';
    } else {
      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Total Item SKUs</div><div class="kpi-tile-val">' + k.totalItems + '</div></div>' +
          '<div class="kpi-tile" style="border-left-color:var(--ev-danger)"><div class="kpi-tile-lbl">Low Stock / Reorder</div><div class="kpi-tile-val text-red">' + k.lowStockCount + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Catalog Valuation</div><div class="kpi-tile-val">' + ABPT.inr(k.inventoryValue) + '</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Location Format</div><div class="kpi-tile-val" style="font-size:13px">' + ABPT.esc(LOC_FORMAT) + '</div></div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Low Stock / Reorder Watchlist</h3><a href="' + ABPT.url('/items?stock=low') + '" class="fs-11 fw-700">Open Catalog &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Code</th><th>Item Name</th><th>Bin Location</th><th class="text-right">Free Qty</th></tr></thead><tbody>' +
          ((d.lowStockItems || []).length ? d.lowStockItems.map((it) => '<tr><td><code>' + ABPT.esc(it.item_code) + '</code></td><td class="fw-600">' + ABPT.esc(it.name) + '</td><td><span class="jstatus-pill pill-navy">' + ABPT.esc(it.warehouse_bin) + '</span></td><td class="text-right"><span class="jstatus-pill pill-danger">' + (Number(it.stock_qty) - Number(it.allocated_qty)) + '</span></td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">All items healthy!</td></tr>') +
          '</tbody></table></div>' +
          '<div class="card"><div class="card-header"><h3 class="card-title">Recent Put-Away / Pick Log</h3><a href="' + ABPT.url('/items?tab=movements') + '" class="fs-11 fw-700">Full Log &rsaquo;</a></div><table class="crm-table"><thead><tr><th>Item</th><th>Type</th><th>Qty</th><th class="text-right">Bin</th></tr></thead><tbody>' +
          ((d.recentMovements || []).length ? d.recentMovements.map((m) => '<tr><td class="fw-600">' + ABPT.esc(m.item_code) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(m.movement_type) + '</span></td><td class="' + (Number(m.qty_change) >= 0 ? 'text-green' : 'text-red') + ' fw-700">' + (Number(m.qty_change) >= 0 ? '+' + m.qty_change : m.qty_change) + '</td><td class="text-right"><code>' + ABPT.esc(m.location_code) + '</code></td></tr>').join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:20px;">No movements yet.</td></tr>') +
          '</tbody></table></div>' +
        '</div>';
    }
  }

  window.ABPT_PAGE_REFRESH = loadDashboard;
  loadDashboard();
</script>
<?php
render_shell_end($ctx);
