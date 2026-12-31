<?php
/*
 * invoices/all_invoices.php — Invoices Module Page
 * Handles both AJAX (?ajax=invoices|invoice_detail|invoice_pdf) and HTML/JS view (?page=invoices&subpage=all_invoices).
 */

if (isset($ajax) && $ajax !== '') {
    if ($ajax === 'invoices') {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            json_err('Method not allowed', 405);
        }
        json_ok(array('invoices' => getListOfInvoicesByDate($oid, $custName)));
    }

    if ($ajax === 'invoice_detail') {
        require_once(dirname(__DIR__) . '/include/pdf_helper.php');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_err('Method not allowed', 405);
        }
        $body = read_json_body();
        $invNo = trim(isset($body['invoice_no']) ? (string)$body['invoice_no'] : (isset($body['id']) ? (string)$body['id'] : ''));
        $invRows = $invNo !== '' ? getListOfInvoicesByDate($oid, $custName, 1, 'ai.invoice_no = ?', array($invNo)) : array();
        $inv = isset($invRows[0]) ? $invRows[0] : null;
        if (!$inv) {
            json_err('Invoice not found.', 404);
        }
        $found = pdf_find_available($inv);
        logs_add($oid, $uid, $custUser, 'Invoices', 'Viewed Invoice PDF', 'Invoice', $invNo, 'Opened Invoice PDF view');
        json_ok(array(
            'pdf_available' => $found,
            'pdf_proxy_url' => $found ? app_url('/index_user.php?ajax=invoice_pdf&invoice_no=' . rawurlencode($invNo)) : '',
        ));
    }

    if ($ajax === 'invoice_pdf') {
        require_once(dirname(__DIR__) . '/include/pdf_helper.php');
        $invNo = trim(isset($_GET['invoice_no']) ? (string)$_GET['invoice_no'] : '');
        $invRows = $invNo !== '' ? getListOfInvoicesByDate($oid, $custName, 1, 'ai.invoice_no = ?', array($invNo)) : array();
        $inv = isset($invRows[0]) ? $invRows[0] : null;
        if (!$inv) {
            http_response_code(404);
            exit('Invoice Not Found');
        }
        pdf_stream_for_invoice($inv);
    }
}
?>
<div class="page-header">
  <h1 class="page-title">Invoices</h1>
  <span class="fs-11 text-muted fw-600"><?php echo e($custName); ?></span>
</div>
<div id="custMainBody" class="page-body">
  <?php echo abpt_gauge_loader_html('Loading Invoices...'); ?>
</div>
<div id="custInvModal" class="modal-backdrop is-hidden">
  <div class="modal-card wide modal-card-pdf">
    <div class="modal-head">
      <h3 id="ciTitle">Invoice PDF</h3>
      <button type="button" class="modal-close" onclick="closeInvoiceModal()">&times;</button>
    </div>
    <div id="ciBody" class="modal-body modal-body-pdf"></div>
    <div class="modal-foot">
      <a id="ciOpenExtBtn" href="#" target="_blank" rel="noopener" class="jblue-outline-button is-hidden">Open PDF &nearr;</a>
      <button type="button" class="jblue-outline-button" onclick="closeInvoiceModal()">Close</button>
    </div>
  </div>
</div>

<script>
  document.title = 'ABPTOne Connect — Invoices';
  var allInvoices = [];
  var invQuery = '';

  /**
   * Closes the Invoice PDF preview modal.
   * Used in: invoices/all_invoices.php (close button onclick)
   */
  function closeInvoiceModal() {
    document.getElementById('custInvModal').classList.add('is-hidden');
  }

  /**
   * Renders the compact red PDF action button for an invoice row.
   * Used in: invoices/all_invoices.php (renderInvoices)
   */
  function pdfBtn(invNo) {
    return '<button type="button" class="pdf-icon-btn" title="Open Invoice PDF" onclick="openInvoice(' + ABPT.esc(JSON.stringify(invNo)) + ')">'
      + '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15h1.5a1.5 1.5 0 0 0 0-3H9v5"/><path d="M14 12v5"/><path d="M17 12v5h1.5a1.5 1.5 0 0 0 0-3H17"/></svg>'
      + '<span>PDF</span></button>';
  }

  /**
   * Checks PDF availability via index_user.php?ajax=invoice_detail and displays the proxied PDF iframe (or Invoice Not Found).
   * Used in: invoices/all_invoices.php (pdfBtn onclick)
   */
  function openInvoice(invNo) {
    ABPT.api('/index_user.php?ajax=invoice_detail', {
      method: 'POST',
      body: { invoice_no: invNo }
    }).then(function (d) {
      document.getElementById('ciTitle').textContent = 'Invoice PDF — ' + (invNo || '');
      var extBtn = document.getElementById('ciOpenExtBtn');
      var bodyEl = document.getElementById('ciBody');

      if (d.ok && d.pdf_available && d.pdf_proxy_url) {
        extBtn.href = d.pdf_proxy_url;
        extBtn.classList.remove('is-hidden');
        bodyEl.innerHTML = '<div class="abpt-pdf-wrap">'
          + '<div id="ciPdfLoader" class="abpt-pdf-loader">' + ABPT.loaderHtml('Loading Invoice PDF...', 96) + '</div>'
          + '<iframe class="abpt-pdf-frame" src="' + ABPT.esc(d.pdf_proxy_url) + '" title="Invoice PDF" onload="var l=document.getElementById(\'ciPdfLoader\');if(l)l.style.display=\'none\';"></iframe>'
          + '</div>';
      } else {
        extBtn.classList.add('is-hidden');
        bodyEl.innerHTML = '<div class="abpt-not-found">'
          + '<div class="abpt-not-found-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg></div>'
          + '<div class="abpt-not-found-title">Invoice Not Found</div>'
          + '<div class="fs-12 text-muted">The PDF document for invoice <code>' + ABPT.esc(invNo || '-') + '</code> was not found.</div></div>';
      }
      document.getElementById('custInvModal').classList.remove('is-hidden');
    });
  }

  /**
   * Filters and renders the Invoices table.
   * Used in: invoices/all_invoices.php (search input, Reset button, initial AJAX load)
   */
  function renderInvoices() {
    var q = invQuery.trim().toLowerCase();
    var list = allInvoices.filter(function (inv) {
      if (!q) return true;
      var bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
      var hay = [
        inv.po_no, inv.customer_po_no, inv.invoice_date, ABPT.fmtDate(inv.invoice_date), inv.invoice_no,
        inv.caseno, CUST_ACCT_NAME, inv.so_no, inv.sales_person, inv.transporter_name,
        inv.tracking_no, inv.status, inv.subtotal, inv.grand_total, bal
      ].join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    });

    var rows = list.map(function (inv) {
      var bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
      var trNo = String(inv.tracking_no || '').trim();
      return '<tr>'
        + '<td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td>'
        + '<td><code>' + ABPT.esc(inv.invoice_no) + '</code></td>'
        + '<td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td>'
        + '<td>' + ABPT.esc(CUST_ACCT_NAME) + '</td>'
        + '<td>' + ABPT.esc(ABPT.fmtSalesPerson(inv.sales_person)) + '</td>'
        + '<td class="text-right">' + ABPT.inr(inv.subtotal) + '</td>'
        + '<td class="text-right">' + ABPT.inr(inv.grand_total) + '</td>'
        + '<td class="text-right ' + (bal > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(bal) + '</td>'
        + '<td>' + ABPT.esc(String(inv.transporter_name || '').trim() || '-') + '</td>'
        + '<td>' + (trNo ? '<code>' + ABPT.esc(trNo) + '</code>' : '-') + '</td>'
        + '<td><span class="jstatus-pill ' + ABPT.invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td>'
        + '<td class="text-right">' + pdfBtn(inv.invoice_no || inv.id) + '</td></tr>';
    }).join('');

    var tbody = document.getElementById('invTableBody');
    if (tbody) {
      tbody.innerHTML = rows || '<tr><td colspan="13" class="text-muted table-empty">No invoices match your search.</td></tr>';
      document.getElementById('invCountPill').textContent = 'Showing ' + list.length + ' of ' + allInvoices.length + ' Invoices';
      return;
    }

    document.getElementById('custMainBody').innerHTML =
      '<div class="card mb-12"><div class="toolbar toolbar-clean">'
        + '<div class="flex-center">'
          + '<div class="search-box ev-filter-search-box"><input id="invSearch" class="ev-filter-search-input" placeholder="Search anything (Invoice #, PO #, Case #, Sales Person, Transporter, Tracking #, Date, Status)..." /></div>'
          + '<button type="button" class="btn-ghost fs-11" onclick="invQuery=\'\';document.getElementById(\'invSearch\').value=\'\';renderInvoices();">Reset</button>'
        + '</div>'
        + '<span id="invCountPill" class="page-count-pill">Showing ' + list.length + ' of ' + allInvoices.length + ' Invoices</span>'
      + '</div></div>'
      + '<div class="table-wrap"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th>Sales Person</th><th class="text-right">Sub Total (Excl. GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th>Transporter Name</th><th>Tracking No</th><th>Status</th><th class="text-right">Action</th></tr></thead><tbody id="invTableBody">'
      + (rows || '<tr><td colspan="13" class="text-muted table-empty">No invoices match your search.</td></tr>')
      + '</tbody></table></div>';

    document.getElementById('invSearch').addEventListener('input', function () {
      invQuery = this.value;
      renderInvoices();
    });
  }

  ABPT.api('/index_user.php?ajax=invoices', { silent: true }).then(function (d) {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load invoices');
    allInvoices = d.invoices || [];
    renderInvoices();
  });
</script>
