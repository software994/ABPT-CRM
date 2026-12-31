<?php
/*
 * orders/ongoing_orders.php — Ongoing Orders Module Page
 * Handles both AJAX (?ajax=orders) and HTML/JS view (?page=orders&subpage=ongoing_orders).
 */

if (isset($ajax) && $ajax === 'orders') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    $invoices = getListOfInvoicesByDate($oid, $custName);
    json_ok(array('orders' => getListOfOngoingOrdersByDate($oid, $custName, $custUser, $invoices)));
}
?>
<div class="page-header">
  <h1 class="page-title">Ongoing Orders</h1>
  <span class="fs-11 text-muted fw-600"><?php echo e($custName); ?></span>
</div>
<div id="custMainBody" class="page-body">
  <?php echo abpt_gauge_loader_html('Loading Ongoing Orders...'); ?>
</div>
<script>
  document.title = 'ABPTOne Connect — Ongoing Orders';
  var allOrders = [];
  var ordQuery = '';

  /**
   * Filters and renders the Ongoing Orders table.
   * Used in: orders/ongoing_orders.php (search input, Reset button, initial AJAX load)
   */
  function renderOrders() {
    var q = ordQuery.trim().toLowerCase();
    var list = allOrders.filter(function (o) {
      if (!q) return true;
      var oq = Number(o.order_qty || 0);
      var dq = Number(o.delivery_qty || 0);
      var hay = [
        o.caseno, o.po_no, o.item_name, o.item_desc,
        ABPT.fmtQty(dq) + '/' + ABPT.fmtQty(oq),
        o.expected_date, ABPT.fmtDate(o.expected_date)
      ].join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    });

    var rows = list.map(function (o) {
      var oq = Number(o.order_qty || 0);
      var dq = Number(o.delivery_qty || 0);
      return '<tr>'
        + '<td><code>' + ABPT.esc(o.caseno || o.order_no || '-') + '</code></td>'
        + '<td><code>' + ABPT.esc(o.po_no || '-') + '</code></td>'
        + '<td>' + ABPT.esc(o.item_name || o.order_no || '-') + '</td>'
        + '<td class="text-muted">' + ABPT.esc(o.item_desc || '-') + '</td>'
        + '<td class="text-right">' + (oq > 0 ? (ABPT.fmtQty(dq) + '/' + ABPT.fmtQty(oq)) : '-') + '</td>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDate(o.expected_date)) + '</td></tr>';
    }).join('');

    var tbody = document.getElementById('ordTableBody');
    if (tbody) {
      tbody.innerHTML = rows || '<tr><td colspan="6" class="text-muted table-empty">No orders match your search.</td></tr>';
      document.getElementById('ordCountPill').textContent = 'Showing ' + list.length + ' of ' + allOrders.length + ' Orders';
      return;
    }

    document.getElementById('custMainBody').innerHTML =
      '<div class="card mb-12"><div class="toolbar toolbar-clean">'
        + '<div class="flex-center">'
          + '<div class="search-box ev-filter-search-box"><input id="ordSearch" class="ev-filter-search-input" placeholder="Search anything (Case #, PO #, Item, Qty, Date)..." /></div>'
          + '<button type="button" class="btn-ghost fs-11" onclick="ordQuery=\'\';document.getElementById(\'ordSearch\').value=\'\';renderOrders();">Reset</button>'
        + '</div>'
        + '<span id="ordCountPill" class="page-count-pill">Showing ' + list.length + ' of ' + allOrders.length + ' Orders</span>'
      + '</div></div>'
      + '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th><th class="text-right">Qty</th><th>Expected Date</th></tr></thead><tbody id="ordTableBody">'
      + (rows || '<tr><td colspan="6" class="text-muted table-empty">No orders match your search.</td></tr>')
      + '</tbody></table></div>';

    document.getElementById('ordSearch').addEventListener('input', function () {
      ordQuery = this.value;
      renderOrders();
    });
  }

  ABPT.api('/index_user.php?ajax=orders', { silent: true }).then(function (d) {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load orders');
    allOrders = d.orders || [];
    renderOrders();
  });
</script>
