<?php
/*
 * dashboard/customer.php — Dashboard for Role: 'customer'
 * Handles both AJAX data (?ajax=dashboard) and HTML/JS view (?page=dashboard&subpage=customer).
 */

if (isset($ajax) && $ajax === 'dashboard') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $invoices = getListOfInvoicesByDate($oid, $custName);
    $ongoing  = getListOfOngoingOrdersByDate($oid, $custName, $custUser, $invoices);
    $billing  = invoices_compute_billing_summary($invoices);

    $updates = array();
    foreach (array_slice($ongoing, 0, 6) as $o) {
        $t = trim(isset($o['updated_at']) ? (string)$o['updated_at'] : '');
        if ($t === '' || strpos($t, '0000-00-00') === 0) {
            $fb = trim(isset($o['order_date']) ? (string)$o['order_date'] : '');
            $t = ($fb !== '' && strpos($fb, '0000-00-00') !== 0) ? substr($fb, 0, 16) : date('Y-m-d H:i');
        } else {
            $t = substr($t, 0, 16);
        }
        $updates[] = array(
            'time' => $t,
            'message' => 'Your Case ' . $o['caseno'] . ' (' . $o['item_name'] . ') is now at ' . $o['stage'] . ' stage.',
        );
    }
    foreach (array_slice($invoices, 0, 6) as $inv) {
        $t = trim(isset($inv['created_at']) ? (string)$inv['created_at'] : '');
        if ($t === '' || strpos($t, '0000-00-00') === 0) {
            $fb = trim(isset($inv['invoice_date']) ? (string)$inv['invoice_date'] : '');
            $t = ($fb !== '' && strpos($fb, '0000-00-00') !== 0) ? substr($fb, 0, 16) : date('Y-m-d H:i');
        } else {
            $t = substr($t, 0, 16);
        }
        $msg = $inv['status'] === 'Paid'
            ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
            : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['invoice_total']) . ') is ' . $inv['status'] . ' (Due: ' . fmt_date_abpt(isset($inv['due_date']) ? (string)$inv['due_date'] : '') . ').';
        $updates[] = array('time' => $t, 'message' => $msg);
    }
    usort($updates, 'sort_updates_desc');

    json_ok(array(
        'kpis' => array(
            'invoiceCount' => count($invoices),
            'totalBilled' => $billing['totalBilled'],
            'balanceDue' => $billing['balanceDue'],
            'activeCasesCount' => orders_distinct_case_count($ongoing),
        ),
        'billing' => $billing,
        'recentInvoices' => array_slice($invoices, 0, 5),
        'ongoingOrders' => $ongoing,
        'latestUpdates' => array_slice($updates, 0, 6),
    ));
}

/**
 * Comparator sorting dashboard update items newest-first by timestamp string.
 * Used in: dashboard/customer.php (ajax=dashboard)
 */
function sort_updates_desc($a, $b)
{
    return strcmp($b['time'], $a['time']);
}
?>
<div class="page-header">
  <h1 class="page-title">Dashboard</h1>
  <span class="fs-11 text-muted fw-600"><?php echo e($custName); ?></span>
</div>
<div id="custMainBody" class="page-body">
  <?php echo abpt_gauge_loader_html('Loading Dashboard...'); ?>
</div>
<script>
  document.title = 'ABPTOne Connect — Dashboard';
  var dashData = null;
  var billingMode = 'yoy';

  /**
   * Switches the Dashboard Billing Analytics chart period ('yoy' | 'quarterly' | 'monthly').
   * Used in: dashboard/customer.php (Billing Analytics tab buttons)
   */
  function setDashPeriod(m) {
    billingMode = m;
    renderDash();
  }

  /**
   * Renders the Dashboard content into #custMainBody.
   * Used in: dashboard/customer.php (setDashPeriod, initial AJAX load)
   */
  function renderDash() {
    if (!dashData) return;
    var k = dashData.kpis || {};
    var invoices = dashData.recentInvoices || [];
    var orders = dashData.ongoingOrders || [];
    var updates = (dashData.latestUpdates || []).slice(0, 6);

    var invRows = invoices.map(function (inv) {
      return '<tr>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td>'
        + '<td><code>' + ABPT.esc(inv.invoice_no) + '</code></td>'
        + '<td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td>'
        + '<td class="text-right">' + ABPT.inr(inv.grand_total) + '</td>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDate(inv.due_date)) + '</td>'
        + '<td><span class="jstatus-pill ' + ABPT.invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td>'
        + '</tr>';
    }).join('');

    var ordRows = orders.map(function (o) {
      var oq = Number(o.order_qty || 0);
      var dq = Number(o.delivery_qty || 0);
      return '<tr>'
        + '<td><code>' + ABPT.esc(o.caseno || o.order_no || '-') + '</code></td>'
        + '<td><code>' + ABPT.esc(o.po_no || '-') + '</code></td>'
        + '<td>' + ABPT.esc(o.item_name || o.order_no || '-') + '</td>'
        + '<td class="text-right">' + (oq > 0 ? (ABPT.fmtQty(dq) + '/' + ABPT.fmtQty(oq)) : '-') + '</td>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDate(o.expected_date)) + '</td>'
        + '</tr>';
    }).join('');

    var updHtml = updates.length
      ? updates.map(function (u) {
          return '<div class="abpt-update-row"><span class="abpt-update-dot"></span><div><div class="fs-11 text-muted">' + ABPT.esc(ABPT.fmtDateTime(u.time)) + '</div><div class="fs-12">' + ABPT.esc(u.message) + '</div></div></div>';
        }).join('')
      : '<div class="text-muted fs-12">No recent updates yet.</div>';

    document.getElementById('custMainBody').innerHTML =
      '<div class="card mb-12 abpt-welcome-banner">'
        + '<img src="' + ABPT.esc(ABPT.url('/assets/img/welcome-banner.jpg?v=2')) + '" alt="" class="abpt-welcome-img" />'
        + '<div class="abpt-welcome-fade"></div>'
        + '<div class="abpt-welcome-content"><div class="abpt-welcome-title">Welcome to ABPTOne Customer Portal</div><div class="abpt-welcome-sub">Track your orders, view invoices and get support &mdash; all in one place.</div></div>'
      + '</div>'
      + '<div class="grid-3 mb-12">'
        + '<div class="kpi-tile kpi-tile-blue"><div class="kpi-tile-lbl">Total Invoices</div><div class="kpi-tile-val">' + (k.invoiceCount || 0) + ' <span class="fs-12 fw-600 text-muted">(' + ABPT.inr(k.totalBilled) + ')</span></div><a class="btn-ghost fs-11 kpi-link" href="' + ABPT.url('/index_user.php?page=invoices&subpage=all_invoices') + '">View Invoices &rarr;</a></div>'
        + '<div class="kpi-tile kpi-tile-green"><div class="kpi-tile-lbl">Ongoing Orders</div><div class="kpi-tile-val kpi-val-green">' + (k.activeCasesCount || 0) + '</div><a class="btn-ghost fs-11 kpi-link" href="' + ABPT.url('/index_user.php?page=orders&subpage=ongoing_orders') + '">Track Orders &rarr;</a></div>'
        + '<div class="kpi-tile kpi-tile-red"><div class="kpi-tile-lbl">Balance Payments</div><div class="kpi-tile-val text-red">' + ABPT.inr(k.balanceDue) + '</div><a class="btn-ghost fs-11 kpi-link" href="' + ABPT.url('/index_user.php?page=invoices&subpage=all_invoices') + '">View Invoices &rarr;</a></div>'
      + '</div>'
      + '<div class="grid-2 mb-12 grid-start">'
        + ABPT.billingCardHtml(dashData.billing || {}, billingMode, 'setDashPeriod')
        + '<div class="card"><div class="card-header"><h3 class="card-title">Recent Invoices</h3><a class="btn-ghost fs-11" href="' + ABPT.url('/index_user.php?page=invoices&subpage=all_invoices') + '">View All &rarr;</a></div>'
        + '<div class="table-wrap table-card-wrap"><table class="crm-table"><thead><tr><th>Invoice Date</th><th>Invoice No.</th><th>Case No.</th><th class="text-right">Amount (₹)</th><th>Due Date</th><th>Status</th></tr></thead><tbody>'
        + (invRows || '<tr><td colspan="6" class="text-muted table-empty-sm">No invoices yet.</td></tr>')
        + '</tbody></table></div></div>'
      + '</div>'
      + '<div class="grid-2">'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Ongoing Orders</h3><a class="btn-ghost fs-11" href="' + ABPT.url('/index_user.php?page=orders&subpage=ongoing_orders') + '">View All &rarr;</a></div>'
        + '<div class="table-wrap table-card-wrap"><table class="crm-table"><thead><tr><th>Case No.</th><th>PO No.</th><th>Item</th><th class="text-right">Qty</th><th>Expected Date</th></tr></thead><tbody>'
        + (ordRows || '<tr><td colspan="5" class="text-muted table-empty-sm">No ongoing orders yet.</td></tr>')
        + '</tbody></table></div></div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Latest Updates</h3></div><div class="card-body card-body-tight">' + updHtml + '</div></div>'
      + '</div>';
  }

  ABPT.api('/index_user.php?ajax=dashboard', { silent: true }).then(function (d) {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load dashboard');
    dashData = d;
    renderDash();
  });
</script>
