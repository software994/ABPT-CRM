<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
render_shell_start($ctx, '/invoices', 'Invoices & Tickets');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Invoices, Balance Payments &amp; Support Desk</h1>
  </div>
  <div class="flex gap-8">
    <button type="button" class="jblue-outline-button" onclick="document.getElementById('newCustLoginModal').style.display='flex'"><?= icon_svg('plus', 12) ?> Customer Login</button>
    <button type="button" class="jblue-button" onclick="document.getElementById('newInvModal').style.display='flex'"><?= icon_svg('plus', 12) ?> New Invoice</button>
  </div>
</div>

<div id="invTabsBar" class="view-tabs-bar">
  <button type="button" class="view-tab" data-tab="invoices" onclick="setInvTab('invoices')">Invoices (0)</button>
  <button type="button" class="view-tab" data-tab="payments" onclick="setInvTab('payments')">Balance Payments (0)</button>
  <button type="button" class="view-tab" data-tab="tickets" onclick="setInvTab('tickets')">Customer Support Tickets (0)</button>
  <button type="button" class="view-tab" data-tab="portals" onclick="setInvTab('portals')">Customer Portal Logins (0)</button>
</div>

<div class="page-body">
  <div id="invMainBody"></div>
</div>

<!-- NEW INVOICE MODAL -->
<div id="newInvModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Issue Customer Invoice</h3><button type="button" class="modal-close" onclick="document.getElementById('newInvModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveInvoice(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Customer Account</label><select id="niAcct" class="form-select"><option value="">-- Custom Name --</option></select></div>
          <div class="form-group"><label class="form-label">Or Customer Name</label><input id="niCustName" class="form-input" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">PO No</label><input id="niPo" class="form-input" placeholder="PO/CUST/26-101" /></div>
          <div class="form-group"><label class="form-label">Case #</label><input id="niCase" class="form-input" /></div>
        </div>
        <div class="form-group"><label class="form-label">Item Name</label><input id="niItemName" class="form-input" value="Industrial Valve" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Qty</label><input id="niQty" type="number" class="form-input" value="1" required /></div>
          <div class="form-group"><label class="form-label">Unit Price (₹)</label><input id="niPrice" type="number" class="form-input" value="10000" required /></div>
        </div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Create Invoice</button></div>
    </form>
  </div>
</div>

<!-- NEW CUSTOMER LOGIN MODAL -->
<div id="newCustLoginModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Create Customer Portal Login</h3><button type="button" class="modal-close" onclick="document.getElementById('newCustLoginModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveCustLogin(event)">
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Customer Account *</label><select id="clAcct" class="form-select" required><option value="">-- Select Account --</option></select></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Contact Full Name *</label><input id="clName" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Phone</label><input id="clPhone" class="form-input" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Portal Email *</label><input id="clEmail" type="email" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Password (min 6) *</label><input id="clPass" class="form-input" required /></div>
        </div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Issue Customer Login</button></div>
    </form>
  </div>
</div>

<!-- TICKET THREAD MODAL -->
<div id="tktModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="tktModalTitle">Support Ticket</h3><button type="button" class="modal-close" onclick="document.getElementById('tktModal').style.display='none'">&times;</button></div>
    <div class="modal-body">
      <div id="tktRepliesBox" style="display:flex;flex-direction:column;gap:8px;max-height:250px;overflow-y:auto;margin-bottom:12px;"></div>
      <form onsubmit="sendTktReply(event)" class="flex gap-8">
        <input id="tktReplyInput" class="form-input" placeholder="Reply to customer..." required />
        <button type="submit" class="jblue-button"><?= icon_svg('send', 12) ?> Reply</button>
      </form>
    </div>
  </div>
</div>

<script>
  let invData = { invoices: [], payments: [], tickets: [], customerLogins: [], accounts: [] };
  let curTktId = null;

  function setInvTab(t) {
    ABPT.replaceQuery({ tab: t }, '/invoices');
    renderInvTab();
  }

  function renderInvTab() {
    const tab = ABPT.getQuery().get('tab') || 'invoices';
    document.querySelectorAll('#invTabsBar .view-tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tab);
      if (b.dataset.tab === 'invoices') b.textContent = 'Invoices (' + invData.invoices.length + ')';
      if (b.dataset.tab === 'payments') b.textContent = 'Balance Payments (' + invData.payments.length + ')';
      if (b.dataset.tab === 'tickets') b.textContent = 'Customer Support Tickets (' + invData.tickets.length + ')';
      if (b.dataset.tab === 'portals') b.textContent = 'Customer Portal Logins (' + invData.customerLogins.length + ')';
    });

    const el = document.getElementById('invMainBody');
    if (tab === 'invoices') {
      const rows = invData.invoices;
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th class="text-right">Sub Total (Excl. GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th>Status</th><th class="text-right">Action</th></tr></thead><tbody>' +
        (rows.length ? rows.map((i) => {
          const bal = Math.max(0, Number(i.grand_total) - Number(i.paid_amount));
          const stPill = i.status === 'Paid' ? 'pill-cyan' : (i.status === 'Partial' ? 'pill-amber' : 'pill-danger');
          return '<tr>' +
            '<td><code>' + ABPT.esc(i.po_no || '-') + '</code></td>' +
            '<td class="fs-11">' + ABPT.esc(i.invoice_date) + '</td>' +
            '<td><code>' + ABPT.esc(i.invoice_no) + '</code></td>' +
            '<td><code>' + ABPT.esc(i.caseno || '-') + '</code></td>' +
            '<td class="fw-600">' + ABPT.esc(i.customer_name) + '</td>' +
            '<td class="text-right">' + ABPT.inr(i.subtotal) + '</td>' +
            '<td class="text-right fw-700">' + ABPT.inr(i.grand_total) + '</td>' +
            '<td class="text-right ' + (bal > 0 ? 'text-red fw-700' : 'text-green') + '">' + ABPT.inr(bal) + '</td>' +
            '<td><span class="jstatus-pill ' + stPill + '">' + ABPT.esc(i.status) + '</span></td>' +
            '<td class="text-right">' + (bal > 0 ? '<button type="button" class="btn-emerald btn-sm" onclick="recordBalancePayment(' + ABPT.esc(JSON.stringify(i.invoice_no || i.id)) + ', ' + bal + ')">Mark Balance Paid</button>' : 'Settled') + '</td>' +
          '</tr>';
        }).join('') : '<tr><td colspan="10" class="text-muted" style="text-align:center;padding:28px;">No invoices yet.</td></tr>') +
        '</tbody></table></div>';
    } else if (tab === 'payments') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Receipt #</th><th>Date</th><th>Invoice #</th><th>Customer</th><th>Mode</th><th>Ref</th><th>Paid By</th><th class="text-right">Amount</th></tr></thead><tbody>' +
        invData.payments.map((p) => '<tr><td><code>' + ABPT.esc(p.payment_no) + '</code></td><td>' + ABPT.esc(p.payment_date) + '</td><td class="fw-600">' + ABPT.esc(p.invoice_no) + '</td><td>' + ABPT.esc(p.customer_name) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(p.payment_mode) + '</span></td><td><code>' + ABPT.esc(p.reference_no) + '</code></td><td>' + ABPT.esc(p.paid_by_name) + '</td><td class="text-right fw-700 text-green">' + ABPT.inr(p.amount) + '</td></tr>').join('') +
        '</tbody></table></div>';
    } else if (tab === 'tickets') {
      const tktStatuses = ['Open', 'In Progress', 'Resolved', 'Closed'];
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Ticket #</th><th>Customer</th><th>Subject</th><th>Priority</th><th>Status</th><th>SLA</th><th class="text-right">Action</th></tr></thead><tbody>' +
        invData.tickets.map((t) => (
          '<tr>' +
            '<td><code>' + ABPT.esc(t.ticket_no) + '</code></td>' +
            '<td class="fw-600">' + ABPT.esc(t.customer_name) + '</td>' +
            '<td>' + ABPT.esc(t.subject) + '</td>' +
            '<td><span class="jstatus-pill ' + ((t.priority === 'High' || t.priority === 'Urgent') ? 'pill-danger' : 'pill-info') + '">' + ABPT.esc(t.priority) + '</span></td>' +
            '<td><select class="filter-select" style="height:24px;font-size:11px;" onchange="updateTktStatus(' + t.id + ', this.value)">' + tktStatuses.map((s) => '<option' + (s === t.status ? ' selected' : '') + '>' + s + '</option>').join('') + '</select></td>' +
            '<td class="fs-11">' + ABPT.esc(t.sla_due) + '</td>' +
            '<td class="text-right"><button type="button" class="jblue-outline-button btn-sm" onclick="openTkt(' + t.id + ')">Reply (' + (t.reply_count || 0) + ')</button></td>' +
          '</tr>'
        )).join('') +
        '</tbody></table></div>';
    } else {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Customer Name</th><th>Account</th><th>Login Email</th><th>Phone</th><th>Status</th><th>Created</th></tr></thead><tbody>' +
        invData.customerLogins.map((c) => '<tr><td class="fw-700">' + ABPT.esc(c.full_name) + '</td><td class="text-teal fw-600">' + ABPT.esc(c.acct_name) + ' (' + ABPT.esc(c.acct_code) + ')</td><td><code>' + ABPT.esc(c.email) + '</code></td><td>' + ABPT.esc(c.phone || '-') + '</td><td><span class="jstatus-pill pill-cyan">Active</span></td><td class="fs-11">' + ABPT.esc(c.created_at) + '</td></tr>').join('') +
        '</tbody></table></div>';
    }
  }

  async function loadInvoices() {
    const d = await ABPT.api('/api/invoices');
    if (!d.ok) return;
    invData = d;
    const acctOpts = (d.accounts || []).map((a) => '<option value="' + a.id + '">' + ABPT.esc(a.acct_name) + '</option>').join('');
    document.getElementById('niAcct').innerHTML = '<option value="">-- Custom Name --</option>' + acctOpts;
    document.getElementById('clAcct').innerHTML = '<option value="">-- Select Account --</option>' + acctOpts;
    renderInvTab();
  }

  async function saveInvoice(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/invoices', {
      method: 'POST',
      body: {
        action: 'invoice_save',
        account_id: document.getElementById('niAcct').value || null,
        customer_name: document.getElementById('niCustName').value,
        po_no: document.getElementById('niPo').value,
        caseno: document.getElementById('niCase').value,
        items: [{ item_code: 'ITM-01', item_name: document.getElementById('niItemName').value, qty: Number(document.getElementById('niQty').value), unit_price: Number(document.getElementById('niPrice').value), gst_rate: 18 }],
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Error');
    ABPT.toast('Created ' + d.invoice_no);
    document.getElementById('newInvModal').style.display = 'none';
    loadInvoices();
  }

  async function recordBalancePayment(invNo, bal) {
    const d = await ABPT.api('/api/invoices', {
      method: 'POST',
      body: { action: 'record_payment', invoice_no: invNo, invoice_id: invNo, amount: bal, payment_mode: 'NEFT / RTGS' },
    });
    if (d.ok) {
      ABPT.toast('Recorded ' + d.payment_no);
      loadInvoices();
    }
  }

  async function saveCustLogin(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/invoices', {
      method: 'POST',
      body: {
        action: 'customer_login_create',
        account_id: document.getElementById('clAcct').value,
        full_name: document.getElementById('clName').value,
        phone: document.getElementById('clPhone').value,
        email: document.getElementById('clEmail').value,
        password: document.getElementById('clPass').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Failed');
    ABPT.toast('Customer login created for ' + d.email);
    document.getElementById('newCustLoginModal').style.display = 'none';
    e.target.reset();
    loadInvoices();
  }

  async function openTkt(id) {
    curTktId = id;
    const d = await ABPT.api('/api/invoices', { method: 'POST', body: { action: 'ticket_detail', id } });
    if (!d.ok) return;
    document.getElementById('tktModalTitle').textContent = d.ticket.ticket_no + ' — ' + d.ticket.subject;
    document.getElementById('tktRepliesBox').innerHTML = (d.replies || []).map((r) => (
      '<div style="padding:9px;border-radius:4px;background:' + (r.sender_type === 'customer' ? '#eef6ff' : '#f4f7f9') + ';border-left:3px solid ' + (r.sender_type === 'customer' ? 'var(--ev-sky-500)' : 'var(--ev-teal-paid)') + ';">' +
        '<div class="flex-between fs-11 mb-4"><strong>' + ABPT.esc(r.sender_name) + ' (' + ABPT.esc(r.sender_type) + ')</strong><span class="text-muted">' + ABPT.esc(r.created_at) + '</span></div>' +
        '<div>' + ABPT.esc(r.message) + '</div>' +
      '</div>'
    )).join('');
    document.getElementById('tktModal').style.display = 'flex';
  }

  async function sendTktReply(e) {
    e.preventDefault();
    const inp = document.getElementById('tktReplyInput');
    if (!inp.value.trim()) return;
    await ABPT.api('/api/invoices', { method: 'POST', body: { action: 'ticket_reply', ticket_id: curTktId, message: inp.value.trim() } });
    inp.value = '';
    openTkt(curTktId);
    loadInvoices();
  }

  async function updateTktStatus(id, status) {
    await ABPT.api('/api/invoices', { method: 'POST', body: { action: 'ticket_status', id, status } });
    ABPT.toast('Ticket updated to ' + status);
    loadInvoices();
  }

  window.ABPT_PAGE_REFRESH = loadInvoices;
  loadInvoices();
</script>
<?php
render_shell_end($ctx);
