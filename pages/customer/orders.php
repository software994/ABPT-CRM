<?php
declare(strict_types=1);

require_once __DIR__ . '/components/layout.php';

$ctx = require_customer_page();
render_customer_start($ctx, 'orders', 'Ongoing Orders');
?>
<script>
  let allOrders = [];
  let ordQuery = '';

  /**
   * Filters and renders the Ongoing Orders table (Case No, PO No, Item Name, Item Desc, Qty, Expected Date).
   * Used in: pages/customer/orders.php (search input, Reset button, initial API load)
   */
  function renderOrders() {
    const q = ordQuery.trim().toLowerCase();
    const list = allOrders.filter((o) => {
      if (!q) return true;
      const oq = Number(o.order_qty || 0);
      const dq = Number(o.delivery_qty || 0);
      const hay = [
        o.caseno, o.po_no, o.item_name, o.item_desc,
        ABPT.fmtQty(dq) + '/' + ABPT.fmtQty(oq),
        o.expected_date, ABPT.fmtDate(o.expected_date)
      ].join(' ').toLowerCase();
      return hay.includes(q);
    });

    const rows = list.map((o) => {
      const oq = Number(o.order_qty || 0);
      const dq = Number(o.delivery_qty || 0);
      return '<tr>'
        + '<td><code>' + ABPT.esc(o.caseno || o.order_no || '-') + '</code></td>'
        + '<td><code>' + ABPT.esc(o.po_no || '-') + '</code></td>'
        + '<td>' + ABPT.esc(o.item_name || o.order_no || '-') + '</td>'
        + '<td class="text-muted">' + ABPT.esc(o.item_desc || '-') + '</td>'
        + '<td class="text-right">' + (oq > 0 ? (ABPT.fmtQty(dq) + '/' + ABPT.fmtQty(oq)) : '-') + '</td>'
        + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(o.expected_date)) + '</td></tr>';
    }).join('');

    const tbody = document.getElementById('ordTableBody');
    if (tbody) {
      tbody.innerHTML = rows || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:28px;">No orders match your search.</td></tr>';
      document.getElementById('ordCountPill').textContent = 'Showing ' + list.length + ' of ' + allOrders.length + ' Orders';
      return;
    }

    document.getElementById('custMainBody').innerHTML =
      '<div class="card mb-12"><div class="toolbar" style="border-bottom:none;">'
        + '<div class="flex-center">'
          + '<div class="search-box ev-filter-search-box"><input id="ordSearch" class="ev-filter-search-input" placeholder="Search anything (Case #, PO #, Item, Qty, Date)..." /></div>'
          + '<button type="button" class="btn-ghost fs-11" onclick="ordQuery=\'\';document.getElementById(\'ordSearch\').value=\'\';renderOrders();">Reset</button>'
        + '</div>'
        + '<span id="ordCountPill" class="page-count-pill">Showing ' + list.length + ' of ' + allOrders.length + ' Orders</span>'
      + '</div></div>'
      + '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th><th class="text-right">Qty</th><th>Expected Date</th></tr></thead><tbody id="ordTableBody">'
      + (rows || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:28px;">No orders match your search.</td></tr>')
      + '</tbody></table></div>';

    document.getElementById('ordSearch').addEventListener('input', function () {
      ordQuery = this.value;
      renderOrders();
    });
  }

  ABPT.api('/api/customer/orders', { silent: true }).then((d) => {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load orders');
    allOrders = d.orders || [];
    renderOrders();
  });
</script>
<?php render_customer_end($ctx); ?>
