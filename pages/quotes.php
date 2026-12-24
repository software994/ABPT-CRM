<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
render_shell_start($ctx, '/quotes', 'Quotations');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Quotations</h1>
    <span id="quotesCountPill" class="page-count-pill">0 Quotes</span>
  </div>
  <button type="button" class="jblue-button" onclick="openNewQuoteModal()"><?= icon_svg('plus', 13) ?> New Quote</button>
</div>

<div class="toolbar">
  <div class="flex-center flex-wrap">
    <div class="search-box">
      <?= icon_svg('search', 13) ?>
      <input id="qSearchInput" placeholder="Search Quote #, Customer, Case..." />
    </div>
    <select id="qStatusFilter" class="filter-select" onchange="ABPT.replaceQuery({status:this.value}, '/quotes'); loadQuotes();">
      <option value="All">All</option><option>Draft</option><option>Quote Review</option><option>Sent</option>
      <option>Quote Revision</option><option>Approved</option><option>Rejected</option><option>Expired</option>
    </select>
  </div>
</div>

<div class="page-body">
  <div class="table-wrap">
    <table class="crm-table">
      <thead><tr><th>Quote #</th><th>Rev</th><th>Date</th><th>Case #</th><th>Customer</th><th>Prepared By</th><th>Status</th><th class="text-right">Grand Total</th><th class="text-right">View</th></tr></thead>
      <tbody id="quotesBody"></tbody>
    </table>
  </div>
</div>

<!-- NEW QUOTE MODAL -->
<div id="newQuoteModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card wide">
    <div class="modal-head"><h3>Create Quotation (quotes + quote_details)</h3><button type="button" class="modal-close" onclick="document.getElementById('newQuoteModal').style.display='none'">&times;</button></div>
    <form onsubmit="submitQuote(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Customer / Account *</label><input id="qbCust" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Case No</label><input id="qbCase" class="form-input" placeholder="CASE-XXXX" /></div>
        </div>
        <div class="card card-body mb-12" style="background:#f8fbff;">
          <div class="fs-11 fw-700 text-teal mb-4">ADD ITEM FROM ITEM MASTER</div>
          <div class="flex gap-8 flex-wrap">
            <input id="qbItemSearch" class="form-input" style="width:200px;" placeholder="Search SKU / Name..." oninput="loadItemPool()" />
            <select id="qbItemSelect" class="form-select" style="flex:1;"></select>
            <input id="qbQty" type="number" min="1" class="form-input" style="width:70px;" value="1" />
            <button type="button" class="jblue-button" onclick="addQuoteLine()">+ Add</button>
          </div>
        </div>
        <table class="crm-table">
          <thead><tr><th>Item</th><th>Qty</th><th>Rate</th><th>GST %</th><th class="text-right">Total</th><th></th></tr></thead>
          <tbody id="qbLinesBody"></tbody>
        </table>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Quotation</button></div>
    </form>
  </div>
</div>

<!-- QUOTE DETAIL MODAL -->
<div id="quoteDetailModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card wide">
    <div class="modal-head"><h3 id="qdTitle">Quotation</h3><button type="button" class="modal-close" onclick="document.getElementById('quoteDetailModal').style.display='none'">&times;</button></div>
    <div id="qdBody" class="modal-body"></div>
    <div class="modal-foot"><button type="button" class="jblue-button" onclick="window.print()"><?= icon_svg('printer', 12) ?> Print Quote</button></div>
  </div>
</div>

<script>
  const QUOTE_STATUSES = ['Draft', 'Quote Review', 'Sent', 'Quote Revision', 'Approved', 'Rejected', 'Expired'];
  let itemsPool = [];
  let lines = [];
  let curLeadId = null;

  function statusOptionsHtml(selected) {
    return QUOTE_STATUSES.map((s) => '<option value="' + s + '"' + (s === selected ? ' selected' : '') + '>' + s + '</option>').join('');
  }

  function renderLines() {
    const el = document.getElementById('qbLinesBody');
    if (!lines.length) {
      el.innerHTML = '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:16px;">Add items above (make sure items exist in Item Master).</td></tr>';
      return;
    }
    el.innerHTML = lines.map((l, idx) => (
      '<tr>' +
        '<td>' + ABPT.esc(l.item_code) + ' — ' + ABPT.esc(l.item_name) + '</td>' +
        '<td>' + l.qty + '</td>' +
        '<td>' + ABPT.inr(l.unit_price) + '</td>' +
        '<td>' + l.gst_rate + '%</td>' +
        '<td class="text-right fw-700">' + ABPT.inr(l.qty * l.unit_price) + '</td>' +
        '<td><button type="button" class="btn-danger btn-sm" onclick="removeQuoteLine(' + idx + ')">&times;</button></td>' +
      '</tr>'
    )).join('');
  }

  async function loadItemPool() {
    const q = document.getElementById('qbItemSearch').value || '';
    const d = await ABPT.api('/api/items?q=' + encodeURIComponent(q));
    if (!d.ok) return;
    itemsPool = d.hits || [];
    const sel = document.getElementById('qbItemSelect');
    const prev = sel.value;
    sel.innerHTML = itemsPool.map((it) => '<option value="' + it.id + '">' + ABPT.esc(it.item_code) + ' — ' + ABPT.esc(it.name) + ' (' + ABPT.inr(it.selling_price) + ')</option>').join('');
    if (prev && itemsPool.some((x) => String(x.id) === String(prev))) sel.value = prev;
  }

  function openNewQuoteModal() {
    renderLines();
    loadItemPool();
    document.getElementById('newQuoteModal').style.display = 'flex';
  }

  function addQuoteLine() {
    const id = document.getElementById('qbItemSelect').value;
    const it = itemsPool.find((x) => String(x.id) === String(id));
    if (!it) return ABPT.toast('Add items in Item Master first!');
    lines.push({
      item_id: it.id,
      item_code: it.item_code,
      item_name: it.name,
      make: it.make,
      hsn_code: it.hsn_code,
      qty: Math.max(1, Number(document.getElementById('qbQty').value) || 1),
      unit_price: Number(it.selling_price || 0),
      gst_rate: Number(it.gst_rate ?? 18),
    });
    renderLines();
  }

  function removeQuoteLine(idx) {
    lines.splice(idx, 1);
    renderLines();
  }

  async function loadQuotes() {
    const sp = ABPT.getQuery();
    const status = sp.get('status') || 'All';
    const q = sp.get('q') || '';
    document.getElementById('qSearchInput').value = q;
    document.getElementById('qStatusFilter').value = status;

    const qs = new URLSearchParams();
    if (status !== 'All') qs.set('status', status);
    if (q) qs.set('q', q);

    const d = await ABPT.api('/api/quotes?' + qs.toString());
    if (!d.ok) return;
    document.getElementById('quotesCountPill').textContent = (d.total || 0) + ' Quotes';
    const rows = d.quotes || [];
    document.getElementById('quotesBody').innerHTML = rows.length ? rows.map((qt) => (
      '<tr>' +
        '<td><button type="button" class="record-link" onclick="openDetail(' + qt.id + ')">' + ABPT.esc(qt.quote_no) + '</button></td>' +
        '<td><span class="jstatus-pill pill-gray">R' + qt.revision_no + '</span></td>' +
        '<td class="fs-11">' + ABPT.esc(qt.quote_date) + '</td>' +
        '<td><code>' + ABPT.esc(qt.caseno || '-') + '</code></td>' +
        '<td class="fw-600">' + ABPT.esc(qt.customer_name) + '</td>' +
        '<td>' + ABPT.esc(qt.sales_person) + '</td>' +
        '<td><select class="filter-select" style="height:23px;font-size:11px;" onchange="changeQuoteStatus(' + qt.id + ', this.value)">' + statusOptionsHtml(qt.status) + '</select></td>' +
        '<td class="text-right fw-700 text-teal">' + ABPT.inr(qt.grand_total) + '</td>' +
        '<td class="text-right"><button type="button" class="jblue-outline-button btn-sm" onclick="openDetail(' + qt.id + ')">Details</button></td>' +
      '</tr>'
    )).join('') : '<tr><td colspan="9" class="text-muted" style="text-align:center;padding:28px;">No quotations yet.</td></tr>';
  }

  async function submitQuote(e) {
    e.preventDefault();
    if (!lines.length) return ABPT.toast('Add at least 1 line item.');
    const d = await ABPT.api('/api/quotes', {
      method: 'POST',
      body: {
        action: 'quote_save',
        customer_name: document.getElementById('qbCust').value,
        caseno: document.getElementById('qbCase').value,
        lead_id: curLeadId,
        validity_days: 15,
        items: lines,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Error creating quote');
    ABPT.toast('Created ' + d.quote_no);
    document.getElementById('newQuoteModal').style.display = 'none';
    lines = [];
    loadQuotes();
  }

  async function openDetail(id) {
    const d = await ABPT.api('/api/quotes', { method: 'POST', body: { action: 'quote_detail', id } });
    if (!d.ok) return;
    document.getElementById('qdTitle').textContent = 'Quotation ' + d.quote.quote_no + ' (Rev ' + d.quote.revision_no + ')';
    document.getElementById('qdBody').innerHTML =
      '<div class="flex-between mb-12"><div><strong>' + ABPT.esc(d.quote.customer_name) + '</strong><div class="fs-11 text-muted">Case: ' + ABPT.esc(d.quote.caseno || '-') + ' &bull; Date: ' + ABPT.esc(d.quote.quote_date) + '</div></div><span class="jstatus-pill pill-info">' + ABPT.esc(d.quote.status) + '</span></div>' +
      '<table class="crm-table mb-12"><thead><tr><th>Code</th><th>Item Description</th><th>Qty</th><th>Unit Price</th><th>GST</th><th class="text-right">Line Total</th></tr></thead><tbody>' +
      (d.details || []).map((ln) => '<tr><td><code>' + ABPT.esc(ln.item_code) + '</code></td><td>' + ABPT.esc(ln.item_name) + '</td><td>' + ln.qty + '</td><td>' + ABPT.inr(ln.unit_price) + '</td><td>' + ln.gst_rate + '%</td><td class="text-right fw-700">' + ABPT.inr(ln.line_total) + '</td></tr>').join('') +
      '</tbody></table>' +
      '<div class="text-right fw-700" style="font-size:15px;">Grand Total (incl. GST): <span class="text-teal">' + ABPT.inr(d.quote.grand_total) + '</span></div>';
    document.getElementById('quoteDetailModal').style.display = 'flex';
  }

  async function changeQuoteStatus(id, status) {
    await ABPT.api('/api/quotes', { method: 'POST', body: { action: 'quote_status', id, status } });
    ABPT.toast('Updated status to ' + status);
    loadQuotes();
  }

  let qTimer = null;
  document.getElementById('qSearchInput').addEventListener('input', function () {
    clearTimeout(qTimer);
    const val = this.value;
    qTimer = setTimeout(() => { ABPT.replaceQuery({ q: val }, '/quotes'); loadQuotes(); }, 250);
  });

  (async function initQuotePage() {
    const sp = ABPT.getQuery();
    const lid = sp.get('lead_id');
    if (lid) {
      curLeadId = Number(lid);
      const d = await ABPT.api('/api/crm', { method: 'POST', body: { action: 'lead_detail', id: curLeadId } });
      if (d.ok && d.lead) {
        document.getElementById('qbCust').value = d.lead.acct_name || d.lead.title || '';
        document.getElementById('qbCase').value = d.lead.caseno || '';
        openNewQuoteModal();
      }
    } else if (sp.get('action') === 'new') {
      openNewQuoteModal();
    }
    loadQuotes();
  })();

  window.ABPT_PAGE_REFRESH = loadQuotes;
</script>
<?php
render_shell_end($ctx);
