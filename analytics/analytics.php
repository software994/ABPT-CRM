<?php
/*
 * analytics/analytics.php — Analytics Module Page
 * Loaded by index_user.php?page=analytics&subpage=analytics
 * 2-column layout: Col 1 (Billing Analytics + FY Summary) | Col 2 (Most Ordered Items from invoice_details).
 */
?>
<script>
  var analyticsData = null;
  var analyticsPeriod = 'yoy';

  /**
   * Switches the Analytics Billing chart period ('yoy' | 'quarterly' | 'monthly').
   * Used in: analytics/analytics.php (Billing Analytics tab buttons)
   */
  function setAnalyticsPeriod(m) {
    analyticsPeriod = m;
    renderAnalytics();
  }

  /**
   * Renders the 2-column Analytics view into #custMainBody.
   * Used in: analytics/analytics.php (setAnalyticsPeriod, initial AJAX load)
   */
  function renderAnalytics() {
    if (!analyticsData) return;
    var billing = analyticsData.billing || {};
    var yearly = billing.yearlyBilling || [];
    var items = analyticsData.items || [];
    var colLbl = analyticsData.fromInvoices ? 'Invoices' : 'Orders';

    var fyRows = yearly.map(function (y) {
      return '<tr>'
        + '<td>' + ABPT.esc(y.month) + '</td>'
        + '<td class="text-right">' + (y.count || 0) + '</td>'
        + '<td class="text-right">' + ABPT.inr(y.billed) + '</td>'
        + '<td class="text-right">' + ABPT.inr(y.grand || y.billed) + '</td>'
        + '<td class="text-right text-green">' + ABPT.inr(y.paid) + '</td>'
        + '<td class="text-right ' + (Number(y.balance) > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(y.balance) + '</td></tr>';
    }).join('');

    var itemRows = items.map(function (r) {
      return '<tr>'
        + '<td>' + ABPT.esc(r.label) + '</td>'
        + '<td class="text-right">' + (r.orders_count || 0) + '</td>'
        + '<td class="text-right">' + ABPT.fmtQty(r.order_qty) + '</td></tr>';
    }).join('');

    document.getElementById('custMainBody').innerHTML =
      '<div class="grid-2 grid-start">'
        + '<div class="ev-stack-col">'
          + ABPT.billingCardHtml(billing, analyticsPeriod, 'setAnalyticsPeriod')
          + '<div class="card"><div class="card-header"><h3 class="card-title">FY Billing Summary (YoY Comparison)</h3><span class="jstatus-pill pill-info">' + yearly.length + ' Financial Years</span></div>'
          + '<div class="table-wrap table-card-wrap"><table class="crm-table"><thead><tr><th>Financial Year</th><th class="text-right">Invoices</th><th class="text-right">Excl. GST</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead><tbody>'
          + fyRows + '</tbody></table></div></div>'
        + '</div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Most Ordered Items (Item Wise Count)</h3><span class="jstatus-pill pill-navy">' + items.length + ' Items</span></div>'
        + '<div class="table-wrap table-card-wrap table-scroll-lg"><table class="crm-table"><thead><tr><th>Item Name</th><th class="text-right">' + colLbl + '</th><th class="text-right">Total Qty</th></tr></thead><tbody>'
        + (itemRows || '<tr><td colspan="3" class="text-muted table-empty-sm">No item records yet.</td></tr>')
        + '</tbody></table></div></div>'
      + '</div>';
  }

  ABPT.api('/index_user.php?ajax=analytics', { silent: true }).then(function (d) {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load analytics');
    analyticsData = d;
    renderAnalytics();
  });
</script>
