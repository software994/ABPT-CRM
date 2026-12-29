<?php
declare(strict_types=1);

require_once __DIR__ . '/components/layout.php';

$ctx = require_customer_page();
render_customer_start($ctx, 'overview', 'Dashboard');
require __DIR__ . '/components/charts.php';
?>
<script>
  let dashData = null;
  let billingMode = 'yoy';

  /**
   * Switches the Dashboard Billing Analytics chart period ('yoy' | 'quarterly' | 'monthly') and re-renders.
   * Used in: pages/customer/dashboard.php (Billing Analytics period tab onclick)
   */
  function setDashPeriod(m) {
    billingMode = m;
    renderDash();
  }

  /**
   * Renders the Dashboard welcome banner, KPI tiles, Billing Analytics, Recent Invoices, Ongoing Orders, and Latest Updates.
   * Used in: pages/customer/dashboard.php (setDashPeriod, initial API load)
   */
  function renderDash() {
    if (!dashData) return;
    const k = dashData.kpis || {};
    const invoices = dashData.recentInvoices || [];
    const orders = dashData.ongoingOrders || [];
    const updates = (dashData.latestUpdates || []).slice(0, 6);

    const invRows = invoices.map((inv) => '<tr>'
      + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td>'
      + '<td><code>' + ABPT.esc(inv.invoice_no) + '</code></td>'
      + '<td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td>'
      + '<td class="text-right">' + ABPT.inr(inv.grand_total) + '</td>'
      + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.due_date)) + '</td>'
      + '<td><span class="jstatus-pill ' + ABPT.invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td>'
      + '</tr>').join('');

    const ordRows = orders.map((o) => {
      const oq = Number(o.order_qty || 0);
      const dq = Number(o.delivery_qty || 0);
      return '<tr>'
        + '<td><code>' + ABPT.esc(o.caseno || o.order_no || '-') + '</code></td>'
        + '<td><code>' + ABPT.esc(o.po_no || '-') + '</code></td>'
        + '<td>' + ABPT.esc(o.item_name || o.order_no || '-') + '</td>'
        + '<td class="text-right">' + (oq > 0 ? (ABPT.fmtQty(dq) + '/' + ABPT.fmtQty(oq)) : '-') + '</td>'
        + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(o.expected_date)) + '</td>'
        + '</tr>';
    }).join('');

    const updHtml = updates.length
      ? updates.map((u) => '<div class="abpt-update-row"><span class="abpt-update-dot"></span><div><div class="fs-11 text-muted">' + ABPT.esc(ABPT.fmtDateTime(u.time)) + '</div><div class="fs-12">' + ABPT.esc(u.message) + '</div></div></div>').join('')
      : '<div class="text-muted fs-12">No recent updates yet.</div>';

    document.getElementById('custMainBody').innerHTML =
      '<div class="card mb-12 abpt-welcome-banner">'
        + '<img src="' + ABPT.esc(ABPT.url('/assets/img/welcome-banner.jpg?v=2')) + '" alt="" class="abpt-welcome-img" />'
        + '<div class="abpt-welcome-fade"></div>'
        + '<div class="abpt-welcome-content"><div class="abpt-welcome-title">Welcome to ABPTOne Customer Portal</div><div class="abpt-welcome-sub">Track your orders, view invoices and get support &mdash; all in one place.</div></div>'
      + '</div>'
      + '<div class="grid-3 mb-12">'
        + '<div class="kpi-tile" style="background:#f3f8ff;border-left:4px solid #0ca1f6;"><div class="kpi-tile-lbl">Total Invoices</div><div class="kpi-tile-val">' + (k.invoiceCount || 0) + ' <span class="fs-12 fw-600 text-muted">(' + ABPT.inr(k.totalBilled) + ')</span></div><a class="btn-ghost fs-11" style="padding:0;margin-top:2px;display:inline-block;" href="' + ABPT.url('/customer?tab=invoices') + '">View Invoices &rarr;</a></div>'
        + '<div class="kpi-tile" style="background:#effaf5;border-left:4px solid #2ca189;"><div class="kpi-tile-lbl">Ongoing Orders</div><div class="kpi-tile-val" style="color:#0f766e;">' + (k.activeCasesCount || 0) + '</div><a class="btn-ghost fs-11" style="padding:0;margin-top:2px;display:inline-block;" href="' + ABPT.url('/customer?tab=orders') + '">Track Orders &rarr;</a></div>'
        + '<div class="kpi-tile" style="background:#fff5f6;border-left:4px solid #dd4e5a;"><div class="kpi-tile-lbl">Balance Payments</div><div class="kpi-tile-val text-red">' + ABPT.inr(k.balanceDue) + '</div><a class="btn-ghost fs-11" style="padding:0;margin-top:2px;display:inline-block;" href="' + ABPT.url('/customer?tab=invoices') + '">View Invoices &rarr;</a></div>'
      + '</div>'
      + '<div class="grid-2 mb-12" style="align-items:start;">'
        + abptBillingCardHtml(dashData.billing || {}, billingMode, 'setDashPeriod')
        + '<div class="card"><div class="card-header"><h3 class="card-title">Recent Invoices</h3><a class="btn-ghost fs-11" href="' + ABPT.url('/customer?tab=invoices') + '">View All &rarr;</a></div>'
        + '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Invoice Date</th><th>Invoice No.</th><th>Case No.</th><th class="text-right">Amount (₹)</th><th>Due Date</th><th>Status</th></tr></thead><tbody>'
        + (invRows || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:18px;">No invoices yet.</td></tr>')
        + '</tbody></table></div></div>'
      + '</div>'
      + '<div class="grid-2">'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Ongoing Orders</h3><a class="btn-ghost fs-11" href="' + ABPT.url('/customer?tab=orders') + '">View All &rarr;</a></div>'
        + '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Case No.</th><th>PO No.</th><th>Item</th><th class="text-right">Qty</th><th>Expected Date</th></tr></thead><tbody>'
        + (ordRows || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:18px;">No ongoing orders yet.</td></tr>')
        + '</tbody></table></div></div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Latest Updates</h3></div><div class="card-body" style="padding:6px 14px;">' + updHtml + '</div></div>'
      + '</div>';
  }

  ABPT.api('/api/customer/dashboard', { silent: true }).then((d) => {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load dashboard');
    dashData = d;
    renderDash();
  });
</script>
<?php render_customer_end($ctx); ?>
