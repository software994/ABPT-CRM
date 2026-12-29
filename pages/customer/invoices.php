<?php
declare(strict_types=1);

require_once __DIR__ . '/components/layout.php';

$ctx = require_customer_page();
render_customer_start($ctx, 'invoices', 'Invoices');
?>
<div id="custInvModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card wide" style="width:860px;">
    <div class="modal-head">
      <h3 id="ciTitle">Invoice PDF</h3>
      <button type="button" class="modal-close" onclick="document.getElementById('custInvModal').style.display='none'">&times;</button>
    </div>
    <div id="ciBody" class="modal-body" style="background:#f8fafc;"></div>
    <div class="modal-foot">
      <a id="ciOpenExtBtn" href="#" target="_blank" rel="noopener" class="jblue-outline-button" style="display:none;">Open PDF &nearr;</a>
      <button type="button" class="jblue-outline-button" onclick="document.getElementById('custInvModal').style.display='none'">Close</button>
    </div>
  </div>
</div>

<script>
  let allInvoices = [];
  let invQuery = '';

  /**
   * Renders the compact red PDF action button for an invoice row.
   * Used in: pages/customer/invoices.php (renderInvoices)
   */
  function pdfBtn(invNo) {
    return '<button type="button" class="pdf-icon-btn" title="Open Invoice PDF" onclick="openInvoice(' + ABPT.esc(JSON.stringify(invNo)) + ')">'
      + '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15h1.5a1.5 1.5 0 0 0 0-3H9v5"/><path d="M14 12v5"/><path d="M17 12v5h1.5a1.5 1.5 0 0 0 0-3H17"/></svg>'
      + '<span>PDF</span></button>';
  }

  /**
   * Checks PDF availability via POST /api/customer/invoices and displays the proxied PDF iframe (or Invoice Not Found).
   * Used in: pages/customer/invoices.php (pdfBtn onclick)
   */
  async function openInvoice(invNo) {
    const d = await ABPT.api('/api/customer/invoices', { method: 'POST', body: { action: 'invoice_detail', invoice_no: invNo } });
    document.getElementById('ciTitle').textContent = 'Invoice PDF — ' + (invNo || '');
    const extBtn = document.getElementById('ciOpenExtBtn');
    const bodyEl = document.getElementById('ciBody');

    if (d.ok && d.pdf_available && d.pdf_proxy_url) {
      extBtn.href = d.pdf_proxy_url;
      extBtn.style.display = 'inline-flex';
      bodyEl.innerHTML = '<div class="abpt-pdf-wrap">'
        + '<div id="ciPdfLoader" class="abpt-pdf-loader">' + ABPT.loaderHtml('Loading Invoice PDF...', 96) + '</div>'
        + '<iframe class="abpt-pdf-frame" src="' + ABPT.esc(d.pdf_proxy_url) + '" title="Invoice PDF" onload="var l=document.getElementById(\'ciPdfLoader\');if(l)l.style.display=\'none\';"></iframe>'
        + '</div>';
    } else {
      extBtn.style.display = 'none';
      bodyEl.innerHTML = '<div class="abpt-not-found">'
        + '<div class="abpt-not-found-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg></div>'
        + '<div style="font-size:15px;font-weight:600;color:#0f172a;margin-bottom:4px;">Invoice Not Found</div>'
        + '<div class="fs-12 text-muted">The PDF document for invoice <code>' + ABPT.esc(invNo || '-') + '</code> was not found.</div></div>';
    }
    document.getElementById('custInvModal').style.display = 'flex';
  }

  /**
   * Filters and renders the Invoices table (with Transporter Name, Tracking No, Status pills, and PDF button).
   * Used in: pages/customer/invoices.php (search input, Reset button, initial API load)
   */
  function renderInvoices() {
    const q = invQuery.trim().toLowerCase();
    const list = allInvoices.filter((inv) => {
      if (!q) return true;
      const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
      const hay = [
        inv.po_no, inv.customer_po_no, inv.invoice_date, ABPT.fmtDate(inv.invoice_date), inv.invoice_no,
        inv.caseno, CUST_ACCT_NAME, inv.so_no, inv.sales_person, inv.transporter_name,
        inv.tracking_no, inv.status, inv.subtotal, inv.grand_total, bal
      ].join(' ').toLowerCase();
      return hay.includes(q);
    });

    const rows = list.map((inv) => {
      const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
      const trNo = String(inv.tracking_no || '').trim();
      return '<tr>'
        + '<td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td>'
        + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td>'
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

    const tbody = document.getElementById('invTableBody');
    if (tbody) {
      tbody.innerHTML = rows || '<tr><td colspan="13" class="text-muted" style="text-align:center;padding:28px;">No invoices match your search.</td></tr>';
      document.getElementById('invCountPill').textContent = 'Showing ' + list.length + ' of ' + allInvoices.length + ' Invoices';
      return;
    }

    document.getElementById('custMainBody').innerHTML =
      '<div class="card mb-12"><div class="toolbar" style="border-bottom:none;">'
        + '<div class="flex-center">'
          + '<div class="search-box ev-filter-search-box"><input id="invSearch" class="ev-filter-search-input" placeholder="Search anything (Invoice #, PO #, Case #, Sales Person, Transporter, Tracking #, Date, Status)..." /></div>'
          + '<button type="button" class="btn-ghost fs-11" onclick="invQuery=\'\';document.getElementById(\'invSearch\').value=\'\';renderInvoices();">Reset</button>'
        + '</div>'
        + '<span id="invCountPill" class="page-count-pill">Showing ' + list.length + ' of ' + allInvoices.length + ' Invoices</span>'
      + '</div></div>'
      + '<div class="table-wrap"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th>Sales Person</th><th class="text-right">Sub Total (Excl. GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th>Transporter Name</th><th>Tracking No</th><th>Status</th><th class="text-right">Action</th></tr></thead><tbody id="invTableBody">'
      + (rows || '<tr><td colspan="13" class="text-muted" style="text-align:center;padding:28px;">No invoices match your search.</td></tr>')
      + '</tbody></table></div>';

    document.getElementById('invSearch').addEventListener('input', function () {
      invQuery = this.value;
      renderInvoices();
    });
  }

  ABPT.api('/api/customer/invoices', { silent: true }).then((d) => {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load invoices');
    allInvoices = d.invoices || [];
    renderInvoices();
  });
</script>
<?php render_customer_end($ctx); ?>
