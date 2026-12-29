<?php
declare(strict_types=1);

require_once __DIR__ . '/components/layout.php';

$ctx = require_customer_page();
render_customer_start($ctx, 'analytics', 'Analytics');
require __DIR__ . '/components/charts.php';
?>
<script>
  let analyticsData = null;
  let analyticsPeriod = 'yoy';

  /**
   * Switches the Analytics Billing chart period ('yoy' | 'quarterly' | 'monthly') and re-renders.
   * Used in: pages/customer/analytics.php (Billing Analytics period tab onclick)
   */
  function setAnalyticsPeriod(m) {
    analyticsPeriod = m;
    renderAnalytics();
  }

  /**
   * Renders the 2-column Analytics view: Col 1 (Billing Analytics + FY Summary) and Col 2 (Most Ordered Items).
   * Used in: pages/customer/analytics.php (setAnalyticsPeriod, initial API load)
   */
  function renderAnalytics() {
    if (!analyticsData) return;
    const billing = analyticsData.billing || {};
    const yearly = billing.yearlyBilling || [];
    const items = analyticsData.items || [];
    const colLbl = analyticsData.fromInvoices ? 'Invoices' : 'Orders';

    const fyRows = yearly.map((y) => '<tr>'
      + '<td>' + ABPT.esc(y.month) + '</td>'
      + '<td class="text-right">' + (y.count || 0) + '</td>'
      + '<td class="text-right">' + ABPT.inr(y.billed) + '</td>'
      + '<td class="text-right">' + ABPT.inr(y.grand || y.billed) + '</td>'
      + '<td class="text-right text-green">' + ABPT.inr(y.paid) + '</td>'
      + '<td class="text-right ' + (Number(y.balance) > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(y.balance) + '</td></tr>').join('');

    const itemRows = items.map((r) => '<tr>'
      + '<td>' + ABPT.esc(r.label) + '</td>'
      + '<td class="text-right">' + (r.orders_count || 0) + '</td>'
      + '<td class="text-right">' + ABPT.fmtQty(r.order_qty) + '</td></tr>').join('');

    document.getElementById('custMainBody').innerHTML =
      '<div class="grid-2" style="align-items:start;">'
        + '<div class="ev-stack-col">'
          + abptBillingCardHtml(billing, analyticsPeriod, 'setAnalyticsPeriod')
          + '<div class="card"><div class="card-header"><h3 class="card-title">FY Billing Summary (YoY Comparison)</h3><span class="jstatus-pill pill-info">' + yearly.length + ' Financial Years</span></div>'
          + '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Financial Year</th><th class="text-right">Invoices</th><th class="text-right">Excl. GST</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead><tbody>'
          + fyRows + '</tbody></table></div></div>'
        + '</div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Most Ordered Items (Item Wise Count)</h3><span class="jstatus-pill pill-navy">' + items.length + ' Items</span></div>'
        + '<div class="table-wrap" style="box-shadow:none;max-height:460px;overflow-y:auto;"><table class="crm-table"><thead><tr><th>Item Name</th><th class="text-right">' + colLbl + '</th><th class="text-right">Total Qty</th></tr></thead><tbody>'
        + (itemRows || '<tr><td colspan="3" class="text-muted" style="text-align:center;padding:18px;">No item records yet.</td></tr>')
        + '</tbody></table></div></div>'
      + '</div>';
  }

  ABPT.api('/api/customer/analytics', { silent: true }).then((d) => {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load analytics');
    analyticsData = d;
    renderAnalytics();
  });
</script>
<?php render_customer_end($ctx); ?>
