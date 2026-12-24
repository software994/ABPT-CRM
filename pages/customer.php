<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

try {
    $ctx = get_auth_context();
} catch (Throwable $e) {
    header('Location: ' . app_url('/login'));
    exit;
}

$customer = $ctx['customer'];
$org = $ctx['org'];
if (!$customer) {
    header('Location: ' . app_url('/login'));
    exit;
}

render_html_head('Customer Portal — ' . ($customer['acct_name'] ?? 'ABPT CRM'), $customer);
?>
<div class="app-shell">
  <header class="ev-topbar">
    <div class="ev-topbar-left">
      <?= brand_logo_html(30, ($org['company_name'] ?? 'ABPT') . ' • Customer Portal', '', true) ?>
      <nav id="custNavTabs" class="ev-head-nav" style="margin-left:14px;">
        <button type="button" class="ev-menu-btn" data-tab="overview" onclick="setCustTab('overview')">Overview</button>
        <button type="button" class="ev-menu-btn" data-tab="cases" onclick="setCustTab('cases')">Ongoing Cases (0)</button>
        <button type="button" class="ev-menu-btn" data-tab="invoices" onclick="setCustTab('invoices')">Invoices (0)</button>
        <button type="button" class="ev-menu-btn" data-tab="payments" onclick="setCustTab('payments')">Balance Payments (0)</button>
        <button type="button" class="ev-menu-btn" data-tab="tickets" onclick="setCustTab('tickets')">Support Tickets (0)</button>
      </nav>
    </div>

    <div class="ev-topbar-right">
      <span class="jstatus-pill pill-info"><?= e($customer['acct_name']) ?></span>
      <button type="button" class="ev-head-icon" title="Refresh" onclick="loadCustomerPortal(); ABPT.toast('Refreshed');"><?= icon_svg('refresh', 14) ?></button>
      <button type="button" class="jblue-outline-button btn-sm" style="background:#fff;" onclick="ABPT.logout()"><?= icon_svg('logout', 12) ?> Sign Out</button>
    </div>
  </header>

  <main class="main-viewport">
    <div class="page-header">
      <div class="flex-center">
        <h1 class="page-title"><?= e($customer['acct_name']) ?></h1>
        <span class="page-count-pill">Contact: <?= e($customer['full_name']) ?> &bull; <?= e($customer['acct_code']) ?></span>
      </div>
      <div class="flex gap-8">
        <button id="hdrPayBalBtn" type="button" class="jblue-outline-button" onclick="setCustTab('invoices')"><?= icon_svg('card', 12) ?> Pay Balance (₹0)</button>
        <button type="button" class="jblue-button" onclick="document.getElementById('newTktModal').style.display='flex'"><?= icon_svg('plus', 12) ?> Raise Support Ticket</button>
      </div>
    </div>

    <div id="custMainBody" class="page-body">
      <div class="card card-body text-muted">Loading Customer Portal...</div>
    </div>
  </main>
</div>

<!-- INVOICE DETAIL MODAL -->
<div id="custInvModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card wide">
    <div class="modal-head"><h3 id="ciTitle">Invoice</h3><button type="button" class="modal-close" onclick="document.getElementById('custInvModal').style.display='none'">&times;</button></div>
    <div id="ciBody" class="modal-body"></div>
    <div class="modal-foot">
      <button id="ciPayBtn" type="button" class="jblue-button" style="display:none;">Pay Balance</button>
      <button type="button" class="jblue-outline-button" onclick="window.print()"><?= icon_svg('printer', 12) ?> Print</button>
    </div>
  </div>
</div>

<!-- PAY BALANCE MODAL -->
<div id="payBalModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="pbTitle">Pay Balance</h3><button type="button" class="modal-close" onclick="document.getElementById('payBalModal').style.display='none'">&times;</button></div>
    <form onsubmit="submitPayment(event)">
      <div class="modal-body">
        <div id="pbHint" class="card card-body mb-12" style="background:#f8fbff;"></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Amount to Pay (₹) *</label><input id="pbAmount" type="number" step="0.01" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Payment Mode</label><select id="pbMode" class="form-select"><option>UPI</option><option>NEFT / RTGS</option><option>Credit / Debit Card</option><option>Cheque</option></select></div>
        </div>
        <div class="form-group"><label class="form-label">Transaction / UTR Reference *</label><input id="pbRef" class="form-input" required /></div>
        <div class="form-group"><label class="form-label">Remarks</label><input id="pbNotes" class="form-input" placeholder="Optional payment note" /></div>
      </div>
      <div class="modal-foot"><button type="submit" class="btn-emerald">Confirm &amp; Pay Balance</button></div>
    </form>
  </div>
</div>

<!-- RAISE TICKET MODAL -->
<div id="newTktModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Raise Support Ticket</h3><button type="button" class="modal-close" onclick="document.getElementById('newTktModal').style.display='none'">&times;</button></div>
    <form onsubmit="submitTicket(event)">
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Subject *</label><input id="ntSubj" class="form-input" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Category</label><select id="ntCat" class="form-select"><option>Technical Support</option><option>Billing / Invoice</option><option>Documentation</option><option>Service &amp; Field</option></select></div>
          <div class="form-group"><label class="form-label">Priority</label><select id="ntPrio" class="form-select"><option>Low</option><option selected>Medium</option><option>High</option><option>Urgent</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Ongoing Case #</label><select id="ntCase" class="form-select"><option value="">-- Optional --</option></select></div>
          <div class="form-group"><label class="form-label">Invoice #</label><select id="ntInv" class="form-select"><option value="">-- Optional --</option></select></div>
        </div>
        <div class="form-group"><label class="form-label">Description *</label><textarea id="ntDesc" class="form-textarea" rows="3" required></textarea></div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Submit Ticket</button></div>
    </form>
  </div>
</div>

<!-- TICKET THREAD MODAL -->
<div id="custTktModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="ctTitle">Ticket</h3><button type="button" class="modal-close" onclick="document.getElementById('custTktModal').style.display='none'">&times;</button></div>
    <div class="modal-body">
      <div id="ctMeta" class="flex-between mb-12"></div>
      <div id="ctReplies" style="display:flex;flex-direction:column;gap:8px;max-height:260px;overflow-y:auto;margin-bottom:12px;"></div>
      <form onsubmit="sendCustReply(event)" class="flex gap-8">
        <input id="ctReplyInput" class="form-input" placeholder="Write a reply..." required />
        <button type="submit" class="jblue-button"><?= icon_svg('send', 12) ?> Reply</button>
      </form>
    </div>
  </div>
</div>

<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

<script>
  const CUST_ACCT_NAME = <?= json_encode($customer['acct_name']) ?>;
  let custData = null;
  let activePayInvId = null;
  let activeCustTktId = null;

  const invPill = (st) => (st === 'Paid' ? 'pill-cyan' : (st === 'Partial' ? 'pill-amber' : 'pill-danger'));
  const tktPill = (st) => (st === 'Closed' || st === 'Resolved' ? 'pill-cyan' : (st === 'In Progress' ? 'pill-info' : 'pill-amber'));

  function setCustTab(t) {
    ABPT.replaceQuery({ tab: t }, '/customer');
    renderCustPortal();
  }

  function startPay(invId) {
    const inv = (custData.invoices || []).find((i) => Number(i.id) === Number(invId));
    if (!inv) return;
    activePayInvId = inv.id;
    const bal = Math.max(0, Math.round((Number(inv.grand_total) - Number(inv.paid_amount)) * 100) / 100);
    document.getElementById('pbTitle').textContent = 'Pay Balance — ' + inv.invoice_no;
    document.getElementById('pbHint').innerHTML = 'Remaining Balance: <strong class="text-red">' + ABPT.inr(bal) + '</strong> (supports full or partial payment)';
    document.getElementById('pbAmount').value = String(bal);
    document.getElementById('pbRef').value = 'UTR' + String(Date.now()).slice(-6);
    document.getElementById('pbNotes').value = '';
    document.getElementById('payBalModal').style.display = 'flex';
  }

  function openNewTktForCase(caseno) {
    document.getElementById('ntCase').value = caseno;
    document.getElementById('ntSubj').value = 'Update requested on ' + caseno;
    document.getElementById('newTktModal').style.display = 'flex';
  }

  async function openInvoice(id) {
    const d = await ABPT.api('/api/customer', { method: 'POST', body: { action: 'invoice_detail', id } });
    if (!d.ok) return;
    const inv = d.invoice;
    const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
    document.getElementById('ciTitle').textContent = 'Invoice ' + inv.invoice_no;
    document.getElementById('ciBody').innerHTML =
      '<div class="flex-between mb-12"><div><strong>' + ABPT.esc(inv.customer_name) + '</strong><div class="fs-11 text-muted">Case: ' + ABPT.esc(inv.caseno || '-') + ' &bull; Due: ' + ABPT.esc(inv.due_date) + '</div></div><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></div>' +
      '<table class="crm-table mb-12"><thead><tr><th>Code</th><th>Item</th><th>HSN</th><th>Qty</th><th>Rate</th><th>GST</th><th class="text-right">Total</th></tr></thead><tbody>' +
      (d.details || []).map((ln) => '<tr><td><code>' + ABPT.esc(ln.item_code) + '</code></td><td>' + ABPT.esc(ln.item_name) + '</td><td>' + ABPT.esc(ln.hsn_code) + '</td><td>' + ln.qty + '</td><td>' + ABPT.inr(ln.unit_price) + '</td><td>' + ln.gst_rate + '%</td><td class="text-right fw-700">' + ABPT.inr(ln.line_total) + '</td></tr>').join('') +
      '</tbody></table>' +
      '<div class="text-right"><div>Grand Total: <strong>' + ABPT.inr(inv.grand_total) + '</strong> &bull; Paid: <strong class="text-green">' + ABPT.inr(inv.paid_amount) + '</strong></div><div class="fw-700 text-red mt-4" style="font-size:15px;">Balance Due: ' + ABPT.inr(bal) + '</div></div>';
    const payBtn = document.getElementById('ciPayBtn');
    if (bal > 0) {
      payBtn.style.display = 'inline-flex';
      payBtn.onclick = () => { document.getElementById('custInvModal').style.display = 'none'; startPay(inv.id); };
    } else {
      payBtn.style.display = 'none';
    }
    document.getElementById('custInvModal').style.display = 'flex';
  }

  function renderCustPortal() {
    if (!custData) return;
    const tab = ABPT.getQuery().get('tab') || 'overview';
    const k = custData.kpis;
    const cases = custData.ongoingCases || [];
    const invoices = custData.invoices || [];
    const payments = custData.payments || [];
    const tickets = custData.tickets || [];

    document.getElementById('hdrPayBalBtn').textContent = 'Pay Balance (' + ABPT.inr(k.balanceDue) + ')';
    document.querySelectorAll('#custNavTabs .ev-menu-btn').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tab);
      if (b.dataset.tab === 'cases') b.textContent = 'Ongoing Cases (' + cases.length + ')';
      if (b.dataset.tab === 'invoices') b.textContent = 'Invoices (' + invoices.length + ')';
      if (b.dataset.tab === 'payments') b.textContent = 'Balance Payments (' + payments.length + ')';
      if (b.dataset.tab === 'tickets') b.textContent = 'Support Tickets (' + tickets.length + ')';
    });

    const el = document.getElementById('custMainBody');
    if (tab === 'overview') {
      const a = custData.analytics || {};
      const monthly = a.monthlyBilling || [];
      const stages = a.stageBreakdown || [];
      const invSt = a.invoiceStatus || { Paid: 0, Partial: 0, Unpaid: 0 };
      const tktSt = a.ticketStatus || { Open: 0, 'In Progress': 0, Resolved: 0 };
      const maxMonthVal = Math.max(1, ...monthly.map((m) => Number(m.billed || 0)));
      const maxStageCnt = Math.max(1, ...stages.map((s) => Number(s.count || 0)));

      const monthlyBarsHtml = monthly.length
        ? monthly.map((m) => {
            const bPct = Math.round((Number(m.billed) / maxMonthVal) * 100);
            const pPct = Math.round((Number(m.paid) / maxMonthVal) * 100);
            return (
              '<div style="display:flex;flex-direction:column;gap:4px;margin-bottom:8px;">' +
                '<div class="flex-between fs-11"><span class="fw-700">' + ABPT.esc(m.month) + '</span><span>Billed: <strong>' + ABPT.inr(m.billed) + '</strong> &bull; Paid: <strong class="text-green">' + ABPT.inr(m.paid) + '</strong></span></div>' +
                '<div style="height:10px;background:#edf2f7;border-radius:999px;overflow:hidden;position:relative;">' +
                  '<div style="position:absolute;left:0;top:0;bottom:0;width:' + bPct + '%;background:rgba(12,161,246,0.35);"></div>' +
                  '<div style="position:absolute;left:0;top:0;bottom:0;width:' + pPct + '%;background:var(--ev-teal-paid);"></div>' +
                '</div>' +
              '</div>'
            );
          }).join('')
        : '<div class="text-muted fs-12">No monthly billing data yet.</div>';

      const stageBarsHtml = stages.length
        ? stages.map((s) => {
            const w = Math.max(8, Math.round((Number(s.count) / maxStageCnt) * 100));
            return (
              '<div style="margin-bottom:8px;">' +
                '<div class="flex-between fs-11 mb-4"><span class="fw-600">' + ABPT.esc(s.stage) + '</span><span><strong>' + s.count + '</strong> cases (' + ABPT.inr(s.value) + ')</span></div>' +
                '<div style="height:8px;background:#edf2f7;border-radius:999px;overflow:hidden;"><div style="height:100%;width:' + w + '%;background:var(--ev-sky-500);border-radius:999px;"></div></div>' +
              '</div>'
            );
          }).join('')
        : '<div class="text-muted fs-12">No ongoing case analytics yet.</div>';

      el.innerHTML =
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Total Invoices Value</div><div class="kpi-tile-val">' + ABPT.inr(k.totalBilled) + '</div><div class="fs-11 text-muted">' + invoices.length + ' Invoices &bull; ' + (k.collectionPct ?? 100) + '% Collected</div></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Ongoing Cases</div><div class="kpi-tile-val">' + k.activeCasesCount + '</div><div class="fs-11 text-muted">' + cases.length + ' Cases &bull; Qty Fulfilled: ' + (k.fulfillmentPct ?? 0) + '%</div></div>' +
          '<div class="kpi-tile" style="border-left-color:var(--ev-amber)"><div class="kpi-tile-lbl">Support Tickets</div><div class="kpi-tile-val">' + tickets.length + '</div><div class="fs-11 text-muted">' + k.openTicketsCount + ' Open / In Progress</div></div>' +
          '<div class="kpi-tile" style="border-left-color:var(--ev-danger)"><div class="kpi-tile-lbl">Balance Payments Due</div><div class="kpi-tile-val text-red">' + ABPT.inr(k.balanceDue) + '</div><div class="fs-11 text-muted">Paid: ' + ABPT.inr(k.totalPaid) + '</div></div>' +
        '</div>' +

        '<div class="grid-2 mb-12">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Billing &amp; Payment Analytics</h3><span class="jstatus-pill pill-cyan">' + (k.collectionPct ?? 100) + '% Settled</span></div>' +
            '<div class="card-body">' +
              '<div class="flex gap-8 flex-wrap mb-12">' +
                '<span class="jstatus-pill pill-cyan">Paid: ' + (invSt.Paid || 0) + '</span>' +
                '<span class="jstatus-pill pill-amber">Partial: ' + (invSt.Partial || 0) + '</span>' +
                '<span class="jstatus-pill pill-danger">Unpaid: ' + (invSt.Unpaid || 0) + '</span>' +
              '</div>' +
              '<div class="mb-12">' +
                '<div class="flex-between fs-11 mb-4"><span>Overall Payment Progress</span><strong>' + ABPT.inr(k.totalPaid) + ' / ' + ABPT.inr(k.totalBilled) + '</strong></div>' +
                '<div style="height:10px;background:#fdebed;border-radius:999px;overflow:hidden;"><div style="height:100%;width:' + (k.collectionPct ?? 0) + '%;background:var(--ev-teal-paid);"></div></div>' +
              '</div>' +
              '<div class="fs-11 fw-700 text-teal mb-8">MONTHLY BILLED VS PAID</div>' +
              monthlyBarsHtml +
            '</div>' +
          '</div>' +

          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Order Execution &amp; Case Analytics</h3><span class="jstatus-pill pill-info">' + (k.fulfillmentPct ?? 0) + '% Qty Delivered</span></div>' +
            '<div class="card-body">' +
              '<div class="flex gap-8 flex-wrap mb-12">' +
                '<span class="jstatus-pill pill-navy">Order Qty: ' + (k.totalOrderQty || 0) + '</span>' +
                '<span class="jstatus-pill pill-cyan">Delivered Qty: ' + (k.totalDeliveredQty || 0) + '</span>' +
                '<span class="jstatus-pill pill-amber">Open Tickets: ' + ((tktSt.Open || 0) + (tktSt['In Progress'] || 0)) + '</span>' +
                '<span class="jstatus-pill pill-gray">Resolved: ' + (tktSt.Resolved || 0) + '</span>' +
              '</div>' +
              '<div class="mb-12">' +
                '<div class="flex-between fs-11 mb-4"><span>Order Quantity Delivery Fulfillment</span><strong>' + (k.totalDeliveredQty || 0) + ' / ' + (k.totalOrderQty || 0) + ' units</strong></div>' +
                '<div style="height:10px;background:#e8f2fc;border-radius:999px;overflow:hidden;"><div style="height:100%;width:' + (k.fulfillmentPct ?? 0) + '%;background:var(--ev-blue-700);"></div></div>' +
              '</div>' +
              '<div class="fs-11 fw-700 text-teal mb-8">CASES BY EXECUTION STAGE</div>' +
              stageBarsHtml +
            '</div>' +
          '</div>' +
        '</div>' +

        '<div class="card mb-12">' +
          '<div class="card-header"><h3 class="card-title">Invoices (Invoice Number Wise)</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'invoices\')">Full View &rsaquo;</button></div>' +
          '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th class="text-right">Sub Total (Without GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th class="text-right">Action</th></tr></thead><tbody>' +
          invoices.map((inv) => {
            const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
            return '<tr><td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td><td class="fs-11">' + ABPT.esc(inv.invoice_date) + '</td><td><button type="button" class="record-link" onclick="openInvoice(' + inv.id + ')">' + ABPT.esc(inv.invoice_no) + '</button></td><td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td><td class="fw-600">' + ABPT.esc(CUST_ACCT_NAME) + '</td><td class="text-right">' + ABPT.inr(inv.subtotal) + '</td><td class="text-right fw-700">' + ABPT.inr(inv.grand_total) + '</td><td class="text-right fw-700 ' + (bal > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(bal) + '</td><td class="text-right">' + (bal > 0 ? '<button type="button" class="jblue-button btn-sm" onclick="startPay(' + inv.id + ')">Pay Balance</button>' : '<span class="jstatus-pill pill-cyan">Paid</span>') + '</td></tr>';
          }).join('') +
          '</tbody></table></div>' +
        '</div>' +
        '<div class="card">' +
          '<div class="card-header"><h3 class="card-title">Ongoing Cases</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'cases\')">Full View &rsaquo;</button></div>' +
          '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th><th class="text-right">Order Qty</th><th class="text-right">Delivery Qty</th><th>Expected Date</th></tr></thead><tbody>' +
          cases.map((c) => '<tr><td><code>' + ABPT.esc(c.caseno) + '</code></td><td><code>' + ABPT.esc(c.po_no || '-') + '</code></td><td class="fw-700">' + ABPT.esc(c.item_name || c.title) + '</td><td class="text-muted">' + ABPT.esc(c.item_desc || c.notes || '-') + '</td><td class="text-right fw-600">' + (c.order_qty || 0) + '</td><td class="text-right text-green fw-600">' + (c.delivery_qty || 0) + '</td><td class="fs-11">' + ABPT.esc(c.expected_date || c.next_followup_date || '-') + '</td></tr>').join('') +
          '</tbody></table></div>' +
        '</div>';
    } else if (tab === 'cases') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th><th class="text-right">Order Qty</th><th class="text-right">Delivery Qty</th><th>Expected Date</th><th>Status</th><th class="text-right">Help</th></tr></thead><tbody>' +
        (cases.length ? cases.map((c) => '<tr><td><code>' + ABPT.esc(c.caseno) + '</code></td><td><code>' + ABPT.esc(c.po_no || '-') + '</code></td><td class="fw-700">' + ABPT.esc(c.item_name || c.title) + '</td><td class="text-muted">' + ABPT.esc(c.item_desc || c.notes || '-') + '</td><td class="text-right fw-600">' + (c.order_qty || 0) + '</td><td class="text-right text-green fw-600">' + (c.delivery_qty || 0) + '</td><td class="fs-11">' + ABPT.esc(c.expected_date || c.next_followup_date || '-') + '</td><td><span class="jstatus-pill pill-navy">' + ABPT.esc(c.stage) + '</span></td><td class="text-right"><button type="button" class="jblue-outline-button btn-sm" onclick="openNewTktForCase(' + JSON.stringify(c.caseno) + ')">Raise Ticket</button></td></tr>').join('') : '<tr><td colspan="9" class="text-muted" style="text-align:center;padding:28px;">No ongoing cases found.</td></tr>') +
        '</tbody></table></div>';
    } else if (tab === 'invoices') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th class="text-right">Sub Total (Excl. GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th>Status</th><th class="text-right">Actions</th></tr></thead><tbody>' +
        invoices.map((inv) => {
          const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
          return '<tr><td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td><td class="fs-11">' + ABPT.esc(inv.invoice_date) + '</td><td><button type="button" class="record-link" onclick="openInvoice(' + inv.id + ')">' + ABPT.esc(inv.invoice_no) + '</button></td><td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td><td class="fw-600">' + ABPT.esc(CUST_ACCT_NAME) + '</td><td class="text-right">' + ABPT.inr(inv.subtotal) + '</td><td class="text-right fw-700">' + ABPT.inr(inv.grand_total) + '</td><td class="text-right fw-700 ' + (bal > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(bal) + '</td><td><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td><td class="text-right"><div class="flex gap-6" style="justify-content:flex-end;"><button type="button" class="jblue-outline-button btn-sm" onclick="openInvoice(' + inv.id + ')">View / Print</button>' + (bal > 0 ? '<button type="button" class="jblue-button btn-sm" onclick="startPay(' + inv.id + ')">Pay Balance</button>' : '') + '</div></td></tr>';
        }).join('') +
        '</tbody></table></div>';
    } else if (tab === 'payments') {
      const dueBtns = invoices.filter((i) => Number(i.grand_total) - Number(i.paid_amount) > 0).map((inv) => (
        '<button type="button" class="jblue-button" onclick="startPay(' + inv.id + ')">Pay ' + ABPT.esc(inv.invoice_no) + ' (' + ABPT.inr(Number(inv.grand_total) - Number(inv.paid_amount)) + ')</button>'
      )).join('');
      el.innerHTML =
        '<div class="card card-body mb-12 flex-between flex-wrap gap-8" style="background:#f8fbff;">' +
          '<div><div class="fs-11 fw-700 text-muted">TOTAL OUTSTANDING BALANCE ACROSS INVOICES</div><div style="font-size:20px;font-weight:800;color:' + (k.balanceDue > 0 ? 'var(--ev-danger)' : 'var(--ev-teal-paid)') + ';">' + ABPT.inr(k.balanceDue) + '</div></div>' +
          '<div class="flex gap-8 flex-wrap">' + dueBtns + '</div>' +
        '</div>' +
        '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Receipt #</th><th>Date</th><th>Invoice #</th><th>Mode</th><th>Reference / UTR</th><th>Paid By</th><th>Status</th><th class="text-right">Amount</th></tr></thead><tbody>' +
        payments.map((p) => '<tr><td><code>' + ABPT.esc(p.payment_no) + '</code></td><td class="fs-11">' + ABPT.esc(p.payment_date) + '</td><td class="fw-600 text-teal">' + ABPT.esc(p.invoice_no) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(p.payment_mode) + '</span></td><td><code>' + ABPT.esc(p.reference_no) + '</code></td><td>' + ABPT.esc(p.paid_by_name) + '</td><td><span class="jstatus-pill pill-cyan">' + ABPT.esc(p.status) + '</span></td><td class="text-right fw-700 text-green">' + ABPT.inr(p.amount) + '</td></tr>').join('') +
        '</tbody></table></div>';
    } else {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Ticket #</th><th>Subject</th><th>Category</th><th>Case / Inv</th><th>Priority</th><th>Status</th><th>SLA</th><th>Replies</th><th class="text-right">Thread</th></tr></thead><tbody>' +
        (tickets.length ? tickets.map((t) => '<tr><td><code>' + ABPT.esc(t.ticket_no) + '</code></td><td class="fw-700">' + ABPT.esc(t.subject) + '</td><td>' + ABPT.esc(t.category) + '</td><td class="fs-11">' + ABPT.esc(t.caseno || '-') + (t.invoice_no ? ' / ' + ABPT.esc(t.invoice_no) : '') + '</td><td><span class="jstatus-pill ' + ((t.priority === 'High' || t.priority === 'Urgent') ? 'pill-danger' : 'pill-info') + '">' + ABPT.esc(t.priority) + '</span></td><td><span class="jstatus-pill ' + tktPill(t.status) + '">' + ABPT.esc(t.status) + '</span></td><td class="fs-11">' + ABPT.esc(t.sla_due) + '</td><td>' + (t.reply_count || 0) + '</td><td class="text-right"><button type="button" class="jblue-outline-button btn-sm" onclick="openTicketThread(' + t.id + ')">Open &amp; Reply</button></td></tr>').join('') : '<tr><td colspan="9" class="text-muted" style="text-align:center;padding:28px;">No support tickets raised yet.</td></tr>') +
        '</tbody></table></div>';
    }
  }

  async function loadCustomerPortal() {
    const d = await ABPT.api('/api/customer');
    if (!d.ok) return;
    custData = d;
    document.getElementById('ntCase').innerHTML = '<option value="">-- Optional --</option>' + (d.ongoingCases || []).map((c) => '<option value="' + ABPT.esc(c.caseno) + '">' + ABPT.esc(c.caseno) + ' — ' + ABPT.esc(c.title) + '</option>').join('');
    document.getElementById('ntInv').innerHTML = '<option value="">-- Optional --</option>' + (d.invoices || []).map((i) => '<option value="' + ABPT.esc(i.invoice_no) + '">' + ABPT.esc(i.invoice_no) + '</option>').join('');
    renderCustPortal();
  }

  async function submitPayment(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/customer', {
      method: 'POST',
      body: {
        action: 'pay_balance',
        invoice_id: activePayInvId,
        amount: Number(document.getElementById('pbAmount').value),
        payment_mode: document.getElementById('pbMode').value,
        reference_no: document.getElementById('pbRef').value,
        notes: document.getElementById('pbNotes').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Payment failed');
    ABPT.toast('Payment ' + d.payment_no + ' confirmed!');
    document.getElementById('payBalModal').style.display = 'none';
    loadCustomerPortal();
  }

  async function submitTicket(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/customer', {
      method: 'POST',
      body: {
        action: 'ticket_create',
        subject: document.getElementById('ntSubj').value,
        category: document.getElementById('ntCat').value,
        priority: document.getElementById('ntPrio').value,
        caseno: document.getElementById('ntCase').value,
        invoice_no: document.getElementById('ntInv').value,
        description: document.getElementById('ntDesc').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Failed to raise ticket');
    ABPT.toast('Support Ticket ' + d.ticket_no + ' raised!');
    document.getElementById('newTktModal').style.display = 'none';
    e.target.reset();
    ABPT.replaceQuery({ tab: 'tickets' }, '/customer');
    loadCustomerPortal();
  }

  async function openTicketThread(id) {
    activeCustTktId = id;
    const d = await ABPT.api('/api/customer', { method: 'POST', body: { action: 'ticket_detail', id } });
    if (!d.ok) return;
    document.getElementById('ctTitle').textContent = d.ticket.ticket_no + ' — ' + d.ticket.subject;
    document.getElementById('ctMeta').innerHTML = '<span class="fs-11 text-muted">Priority: ' + ABPT.esc(d.ticket.priority) + ' &bull; SLA: ' + ABPT.esc(d.ticket.sla_due) + '</span><span class="jstatus-pill ' + tktPill(d.ticket.status) + '">' + ABPT.esc(d.ticket.status) + '</span>';
    document.getElementById('ctReplies').innerHTML = (d.replies || []).map((r) => (
      '<div style="padding:9px;border-radius:4px;background:' + (r.sender_type === 'customer' ? '#eef6ff' : '#f4f7f9') + ';border-left:3px solid ' + (r.sender_type === 'customer' ? 'var(--ev-sky-500)' : 'var(--ev-teal-paid)') + ';">' +
        '<div class="flex-between fs-11 mb-4"><strong>' + ABPT.esc(r.sender_name) + ' (' + ABPT.esc(r.sender_type) + ')</strong><span class="text-muted">' + ABPT.esc(r.created_at) + '</span></div>' +
        '<div>' + ABPT.esc(r.message) + '</div>' +
      '</div>'
    )).join('');
    document.getElementById('custTktModal').style.display = 'flex';
  }

  async function sendCustReply(e) {
    e.preventDefault();
    const inp = document.getElementById('ctReplyInput');
    if (!inp.value.trim()) return;
    const d = await ABPT.api('/api/customer', { method: 'POST', body: { action: 'ticket_reply', ticket_id: activeCustTktId, message: inp.value.trim() } });
    if (d.ok) {
      inp.value = '';
      openTicketThread(activeCustTktId);
      loadCustomerPortal();
    }
  }

  loadCustomerPortal();
</script>
</body>
</html>
