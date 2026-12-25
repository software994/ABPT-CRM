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

$isVertical = (($customer['header_layout'] ?? 'horizontal') === 'vertical');
$brandLabel = 'ABPTOne Connect';

render_html_head('ABPTOne Connect — ' . ($customer['acct_name'] ?? 'Customer Portal'), $customer);
?>
<div class="app-shell cust-portal <?= $isVertical ? 'layout-vertical' : '' ?>">
  <?php if ($isVertical): ?>
    <aside class="ev-vsidebar">
      <div class="ev-vsidebar-brand">
        <?= brand_logo_html(28, 'ABPTOne Connect', 'Customer Portal', true) ?>
      </div>
      <nav id="custSideTabs" class="ev-vsidebar-nav">
        <div class="ev-vnav-group">Customer Workspace</div>
        <button type="button" class="ev-vnav-item" data-tab="overview" onclick="setCustTab('overview')"><?= icon_svg('dashboard', 14) ?> Dashboard</button>
        <button type="button" class="ev-vnav-item" data-tab="invoices" onclick="setCustTab('invoices')"><?= icon_svg('file', 14) ?> Invoices (0)</button>
        <button type="button" class="ev-vnav-item" data-tab="cases" onclick="setCustTab('cases')"><?= icon_svg('package', 14) ?> Ongoing Cases (0)</button>
        <button type="button" class="ev-vnav-item" data-tab="payments" onclick="setCustTab('payments')"><?= icon_svg('card', 14) ?> Balance Payments (0)</button>
        <button type="button" class="ev-vnav-item" data-tab="tickets" onclick="setCustTab('tickets')"><?= icon_svg('phone', 14) ?> Support Tickets (0)</button>
        <div class="ev-vnav-group">Account</div>
        <button type="button" class="ev-vnav-item" onclick="toggleCustHeaderLayout()"><?= icon_svg('rows', 14) ?> Top Header Mode</button>
        <button type="button" class="ev-vnav-item" onclick="ABPT.logout()"><?= icon_svg('logout', 14) ?> Sign Out</button>
      </nav>
    </aside>
  <?php endif; ?>

  <div class="ev-main-col">
    <?php if ($isVertical): ?>
      <header class="ev-vtopbar">
        <div class="flex-center">
          <span class="jstatus-pill pill-navy"><?= e($customer['acct_name']) ?></span>
          <span class="fs-12 text-muted">Welcome, <?= e($customer['full_name']) ?></span>
        </div>
        <div class="ev-topbar-right">
          <button type="button" class="ev-head-icon" title="Switch to Horizontal Header" onclick="toggleCustHeaderLayout()"><?= icon_svg('columns', 15) ?></button>
          <button type="button" class="ev-head-icon" title="Refresh" onclick="loadCustomerPortal(); ABPT.toast('Refreshed');"><?= icon_svg('refresh', 14) ?></button>
          <button type="button" class="jblue-outline-button btn-sm" onclick="ABPT.logout()"><?= icon_svg('logout', 12) ?> Sign Out</button>
        </div>
      </header>
    <?php else: ?>
      <header class="ev-topbar">
        <div class="ev-topbar-left">
          <?= brand_logo_html(30, $brandLabel, '', true) ?>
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
          <button type="button" class="ev-head-icon" title="Switch to Vertical Sidebar" onclick="toggleCustHeaderLayout()"><?= icon_svg('rows', 15) ?></button>
          <button type="button" class="ev-head-icon" title="Refresh" onclick="loadCustomerPortal(); ABPT.toast('Refreshed');"><?= icon_svg('refresh', 14) ?></button>
          <button type="button" class="jblue-outline-button btn-sm" style="background:#fff;" onclick="ABPT.logout()"><?= icon_svg('logout', 12) ?> Sign Out</button>
        </div>
      </header>
    <?php endif; ?>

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
  const CUST_HEADER_LAYOUT = <?= json_encode($customer['header_layout'] ?? 'horizontal') ?>;
  const CHART_COLORS = ['#044c9d', '#0ca1f6', '#2ca189', '#ffb822', '#706fd3', '#dd4e5a', '#00c5dc'];
  let custData = null;
  let activePayInvId = null;
  let activeCustTktId = null;
  let orderPieMode = 'item'; // 'item' | 'recipient' | 'brand'
  let billingPeriodMode = 'monthly'; // 'yoy' | 'yearly' | 'quarterly' | 'monthly'
  const CASE_MILESTONES = [
    'PO Recd / SO Confirmation',
    'In Manufacturing',
    'Ready for Dispatch',
    'Dispatched',
    'In Transit',
    'Delivered',
  ];

  async function toggleCustHeaderLayout() {
    const next = CUST_HEADER_LAYOUT === 'vertical' ? 'horizontal' : 'vertical';
    await ABPT.updatePreferences({ header_layout: next });
    ABPT.toast('Switched to ' + (next === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header'));
    window.location.reload();
  }

  function setCaseFilter(updates) {
    ABPT.replaceQuery(Object.assign({ tab: 'cases' }, updates), '/customer');
    renderCustPortal();
  }

  function buildDonutSvg(segments, centerTop, centerBottom) {
    const clean = segments.filter((s) => Number(s.value) > 0);
    const total = clean.reduce((a, b) => a + Number(b.value), 0);
    const r = 46;
    const cx = 64;
    const cy = 64;
    const circ = 2 * Math.PI * r;
    let offset = 0;

    const circles = total > 0
      ? clean.map((s) => {
          const frac = Number(s.value) / total;
          const dash = frac * circ;
          const el = '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="transparent" stroke="' + s.color + '" stroke-width="20" stroke-dasharray="' + dash.toFixed(2) + ' ' + circ.toFixed(2) + '" stroke-dashoffset="' + (-offset).toFixed(2) + '" transform="rotate(-90 ' + cx + ' ' + cy + ')"><title>' + ABPT.esc(s.label) + ': ' + Math.round(frac * 100) + '%</title></circle>';
          offset += dash;
          return el;
        }).join('')
      : '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="transparent" stroke="#e2e8f0" stroke-width="20" />';

    return '<svg width="128" height="128" viewBox="0 0 128 128" style="flex-shrink:0;">' +
      circles +
      '<text x="64" y="61" text-anchor="middle" font-size="14" font-weight="800" fill="#044c9d">' + ABPT.esc(centerTop) + '</text>' +
      '<text x="64" y="75" text-anchor="middle" font-size="9.5" font-weight="600" fill="#666666">' + ABPT.esc(centerBottom) + '</text>' +
    '</svg>';
  }

  function buildMonthlyBarChartSvg(monthly) {
    if (!monthly.length) {
      return '<div class="text-muted fs-12" style="padding:28px;text-align:center;">No monthly billing data yet.</div>';
    }
    const maxVal = Math.max(1, ...monthly.map((m) => Number(m.billed || 0)));
    const w = Math.max(250, monthly.length * 88 + 46);
    const h = 152;
    const baseY = 122;
    const chartH = 98;

    const bars = monthly.map((m, idx) => {
      const gx = 42 + idx * 82;
      const bH = Math.max(3, Math.round((Number(m.billed || 0) / maxVal) * chartH));
      const pH = Math.max(Number(m.paid) > 0 ? 3 : 0, Math.round((Number(m.paid || 0) / maxVal) * chartH));
      const balH = Math.max(Number(m.balance) > 0 ? 3 : 0, Math.round((Number(m.balance || 0) / maxVal) * chartH));
      return (
        '<g>' +
          '<rect x="' + gx + '" y="' + (baseY - bH) + '" width="16" height="' + bH + '" rx="2" fill="#0ca1f6"><title>Billed: ' + ABPT.inr(m.billed) + '</title></rect>' +
          '<rect x="' + (gx + 19) + '" y="' + (baseY - pH) + '" width="16" height="' + pH + '" rx="2" fill="#2ca189"><title>Paid: ' + ABPT.inr(m.paid) + '</title></rect>' +
          '<rect x="' + (gx + 38) + '" y="' + (baseY - balH) + '" width="16" height="' + balH + '" rx="2" fill="#dd4e5a"><title>Balance: ' + ABPT.inr(m.balance) + '</title></rect>' +
          '<text x="' + (gx + 27) + '" y="138" text-anchor="middle" font-size="10.5" font-weight="700" fill="#333">' + ABPT.esc(m.month) + '</text>' +
        '</g>'
      );
    }).join('');

    const gridLines = [0, 0.5, 1].map((t) => {
      const y = Math.round(baseY - t * chartH);
      const valK = Math.round((maxVal * t) / 1000);
      return '<line x1="34" y1="' + y + '" x2="' + (w - 8) + '" y2="' + y + '" stroke="#edf2f7" stroke-width="1" />' +
             '<text x="30" y="' + (y + 3) + '" text-anchor="end" font-size="9" fill="#888">' + (valK > 0 ? '₹' + valK + 'k' : '₹0') + '</text>';
    }).join('');

    return '<svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;height:152px;">' + gridLines + bars + '</svg>';
  }

  function instrumentIconSvg(text) {
    const s = String(text || '').toLowerCase();
    let inner = '';
    if (s.includes('flow') || s.includes('meter') || s.includes('coriolis') || s.includes('skid')) {
      // Isometric Mass Flow Meter
      inner = '<rect x="5" y="17" width="22" height="5" rx="2.5" fill="#CBD5E1" stroke="#062B58" stroke-width="1.3"/><path d="M10 22v3a6 6 0 0 0 12 0v-3" fill="none" stroke="#00478F" stroke-width="2.2"/><rect x="11" y="7" width="10" height="8" rx="2" fill="#0A5EB8" stroke="#062B58" stroke-width="1.3"/><rect x="13" y="9" width="6" height="3.5" rx="0.8" fill="#BAE6FD"/>';
    } else if (s.includes('valve') || s.includes('trap') || s.includes('regulator')) {
      // Isometric Sanitary Diaphragm Valve
      inner = '<rect x="4" y="20" width="24" height="5" rx="2" fill="#CBD5E1" stroke="#062B58" stroke-width="1.3"/><rect x="10" y="9" width="12" height="9" rx="2.5" fill="#0EA5E9" stroke="#062B58" stroke-width="1.3"/><rect x="12" y="5" width="8" height="4" rx="1.5" fill="#00478F" stroke="#062B58" stroke-width="1.2"/><rect x="14.5" y="2.5" width="3" height="3" rx="0.8" fill="#F97316"/>';
    } else {
      // Isometric Digital Pressure Transmitter / Gauge
      inner = '<circle cx="16" cy="12" r="7.5" fill="#0A5EB8" stroke="#062B58" stroke-width="1.3"/><circle cx="16" cy="12" r="4.8" fill="#E0F2FE"/><line x1="16" y1="12" x2="18.8" y2="9.5" stroke="#F97316" stroke-width="1.7" stroke-linecap="round"/><rect x="12" y="19.5" width="8" height="4.5" rx="1" fill="#CBD5E1" stroke="#062B58" stroke-width="1.2"/><rect x="13.5" y="24" width="5" height="4" rx="0.8" fill="#94A3B8" stroke="#062B58" stroke-width="1.1"/>';
    }
    return '<span class="cust-instr-icon"><svg width="24" height="24" viewBox="0 0 32 32" fill="none">' + inner + '</svg></span>';
  }

  function setOrderPieMode(m) {
    orderPieMode = m;
    renderCustPortal();
  }

  function setBillingPeriod(m) {
    billingPeriodMode = m;
    renderCustPortal();
  }

  const stagePill = (ms) => {
    if (ms === 'Delivered') return 'pill-cyan';
    if (ms === 'Dispatched' || ms === 'In Transit') return 'pill-info';
    if (ms === 'Ready for Dispatch') return 'pill-amber';
    return 'pill-navy';
  };

  const invPill = (st) => (st === 'Paid' ? 'pill-cyan' : (st === 'Partial' ? 'pill-amber' : 'pill-danger'));
  const tktPill = (st) => (st === 'Closed' || st === 'Resolved' ? 'pill-cyan' : (st === 'In Progress' ? 'pill-info' : 'pill-amber'));

  function setCustTab(t) {
    ABPT.replaceQuery({ tab: t }, '/customer');
    renderCustPortal();
  }

  function startPay(invNo) {
    const inv = (custData.invoices || []).find((i) => String(i.invoice_no || i.id) === String(invNo));
    if (!inv) return;
    activePayInvId = inv.invoice_no || inv.id;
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

  async function openInvoice(invNo) {
    const d = await ABPT.api('/api/customer', { method: 'POST', body: { action: 'invoice_detail', invoice_no: invNo, id: invNo } });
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
      payBtn.onclick = () => { document.getElementById('custInvModal').style.display = 'none'; startPay(inv.invoice_no || inv.id); };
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
    document.querySelectorAll('#custNavTabs .ev-menu-btn, #custSideTabs .ev-vnav-item[data-tab]').forEach((b) => {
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
      const quarterly = a.quarterlyBilling || [];
      const yearly = a.yearlyBilling || [];
      const periodBars = (billingPeriodMode === 'yoy' || billingPeriodMode === 'yearly')
        ? yearly
        : (billingPeriodMode === 'quarterly' ? quarterly : monthly);
      const yoyGrowthPct = Number(a.yoyGrowthPct || 0);
      const periodBadgeText = billingPeriodMode === 'yoy'
        ? ((yoyGrowthPct >= 0 ? '+' : '') + yoyGrowthPct + '% YoY')
        : (periodBars.length + ' ' + (billingPeriodMode === 'yearly' ? 'Years' : (billingPeriodMode === 'quarterly' ? 'Quarters' : 'Months')));
      const invSt = a.invoiceStatus || { Paid: 0, Partial: 0, Unpaid: 0 };

      // Pie 1: Payment & Balance Split
      const payPieSegments = [
        { label: 'Paid Amount', value: Number(k.totalPaid || 0), color: '#2ca189' },
        { label: 'Balance Due', value: Number(k.balanceDue || 0), color: '#dd4e5a' },
      ];
      const payPieSvg = buildDonutSvg(payPieSegments, (k.collectionPct ?? 100) + '%', 'Collected');

      // Pie 2: Order Given Breakdown (By Product/Item vs By Recipient Desk vs By Brand)
      const orderSourceList = orderPieMode === 'recipient'
        ? (a.orderByRecipient || [])
        : orderPieMode === 'brand'
          ? (a.orderByBrand || [])
          : (a.orderByItem || []);
      const orderTotalVal = Math.max(1, orderSourceList.reduce((acc, x) => acc + Number(x.order_value || 0), 0));
      const orderPieSegments = orderSourceList.map((row, i) => ({
        label: row.label,
        value: Number(row.order_value || 0),
        qty: Number(row.order_qty || 0),
        cnt: Number(row.orders_count || 0),
        color: CHART_COLORS[i % CHART_COLORS.length],
      }));
      const orderPieSvg = buildDonutSvg(orderPieSegments, String(orderSourceList.length), orderPieMode === 'recipient' ? 'Recipients' : orderPieMode === 'brand' ? 'Brands' : 'Items');

      const orderSummaryRows = cases.map((c, idx) => {
        const oq = Number(c.order_qty || 0);
        const dq = Number(c.delivery_qty || 0);
        const pendingQty = Math.max(0, oq - dq);
        const pct = oq > 0 ? Math.round((dq / oq) * 100) : 0;
        const sharePct = k.totalCasesValue > 0 ? Math.round((Number(c.expected_value || 0) / k.totalCasesValue) * 100) : 0;
        return '<tr>' +
          '<td><code>' + ABPT.esc(c.po_no || c.caseno) + '</code></td>' +
          '<td class="fw-600">' + ABPT.esc(c.assigned_sales_name || 'ABPTOne Direct Desk') + '</td>' +
          '<td><div class="fw-700">' + ABPT.esc(c.item_name || c.title) + '</div><div class="fs-11 text-muted">' + ABPT.esc(c.caseno) + '</div></td>' +
          '<td class="text-right fw-600">' + oq + '</td>' +
          '<td class="text-right text-green fw-700">' + dq + '</td>' +
          '<td class="text-right ' + (pendingQty > 0 ? 'text-red fw-700' : 'text-muted') + '">' + pendingQty + '</td>' +
          '<td style="min-width:110px;"><div class="flex-between fs-11 mb-4"><span>' + pct + '% Done</span><span>' + sharePct + '% Share</span></div><div style="height:6px;background:#e8f2fc;border-radius:999px;overflow:hidden;"><div style="height:100%;width:' + pct + '%;background:' + CHART_COLORS[idx % CHART_COLORS.length] + ';"></div></div></td>' +
          '<td class="text-right fw-700 text-teal">' + ABPT.inr(c.expected_value) + '</td>' +
        '</tr>';
      }).join('');

      const updates = custData.latestUpdates || [];
      const bannerBgUrl = ABPT.url('/assets/img/welcome-banner.jpg?v=2');
      const welcomeBannerHtml =
        '<div class="card mb-12" style="background:#EDF4FC;border:1px solid #CFE0F5;overflow:hidden;position:relative;min-height:132px;display:flex;align-items:center;">' +
          '<img src="' + ABPT.esc(bannerBgUrl) + '" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:right center;pointer-events:none;z-index:0;" />' +
          '<div style="position:absolute;inset:0;background:linear-gradient(90deg,rgba(244,247,251,0.92) 0%,rgba(244,247,251,0.62) 44%,rgba(244,247,251,0) 70%);pointer-events:none;z-index:1;"></div>' +
          '<div style="padding:24px 28px;position:relative;z-index:2;max-width:580px;">' +
            '<div class="stitch-display" style="font-size:23px;font-weight:800;color:#062B58;letter-spacing:-0.015em;margin-bottom:6px;">Welcome to ABPTOne Customer Portal</div>' +
            '<div class="fs-12" style="color:#475569;font-weight:500;">Track live manufacturing &amp; dispatch milestones, manage GST invoices, and review payments in one place. &bull; Account: <strong style="color:#062B58;">' + ABPT.esc(CUST_ACCT_NAME) + '</strong></div>' +
          '</div>' +
        '</div>';

      const recentInvRows = invoices.map((inv) => {
        const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
        return '<tr>' +
          '<td><button type="button" class="record-link" onclick="openInvoice(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">' + ABPT.esc(inv.invoice_no) + '</button></td>' +
          '<td class="fs-11">' + ABPT.esc(inv.invoice_date) + '</td>' +
          '<td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td>' +
          '<td class="text-right fw-700">' + ABPT.inr(inv.grand_total) + (bal > 0 ? '<div class="fs-11 text-red">Due: ' + ABPT.inr(bal) + '</div>' : '') + '</td>' +
          '<td class="fs-11">' + ABPT.esc(inv.due_date || '-') + '</td>' +
          '<td><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td>' +
        '</tr>';
      }).join('');

      const ongoingProgressRows = cases.map((c) => {
        const oq = Number(c.order_qty || 0);
        const dq = Number(c.delivery_qty || 0);
        const pct = oq > 0 ? Math.min(100, Math.round((dq / oq) * 100)) : Number(c.probability || 20);
        const barColor = pct >= 75 ? '#15803D' : (pct >= 45 ? '#00478F' : '#94A3B8');
        const ms = c.milestone_stage || c.stage || 'PO Recd / SO Confirmation';
        return '<tr>' +
          '<td><div class="fw-700 stitch-mono" style="background:none;padding:0;color:#00478F;">' + ABPT.esc(c.caseno) + '</div><div class="fs-11 text-muted">' + ABPT.esc(c.po_no || '-') + '</div></td>' +
          '<td><div class="flex-center" style="gap:10px;">' + instrumentIconSvg((c.item_name || '') + ' ' + (c.item_desc || '')) + '<div style="min-width:0;"><div class="fw-700" style="color:#062B58;">' + ABPT.esc(c.item_name || c.title) + '</div><div class="fs-11 text-muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:210px;">' + ABPT.esc(c.item_desc || c.notes || '-') + '</div></div></div></td>' +
          '<td style="min-width:135px;"><div class="flex-between mb-4"><span class="jstatus-pill ' + stagePill(ms) + '">' + ABPT.esc(ms) + '</span><span class="fs-11 fw-700" style="color:#062B58;">' + pct + '%</span></div><div style="height:5px;background:#E2E8F0;border-radius:999px;overflow:hidden;"><div style="height:100%;width:' + pct + '%;background:' + barColor + ';border-radius:999px;"></div></div></td>' +
          '<td class="text-right fw-600">' + dq + ' / ' + oq + '</td>' +
          '<td class="fs-11 text-muted">' + ABPT.esc(c.expected_date || c.next_followup_date || '-') + '</td>' +
        '</tr>';
      }).join('');

      const ticketSummaryRows = tickets.map((t) => (
        '<tr>' +
          '<td><button type="button" class="record-link stitch-mono" style="background:none;padding:0;" onclick="openTicketThread(' + t.id + ')">' + ABPT.esc(t.ticket_no) + '</button></td>' +
          '<td class="fw-600">' + ABPT.esc(t.subject) + '</td>' +
          '<td><span class="jstatus-pill ' + tktPill(t.status) + '">' + ABPT.esc(t.status) + '</span></td>' +
          '<td class="fs-11 text-muted">' + ABPT.esc(String(t.created_at || '').slice(0, 10)) + '</td>' +
        '</tr>'
      )).join('');

      const updatesHtml = updates.length
        ? '<div style="display:flex;flex-direction:column;gap:8px;">' + updates.map((u) => (
            '<div class="cust-feed-item">' +
              '<span style="width:8px;height:8px;border-radius:50%;background:#00478F;margin-top:5px;flex-shrink:0;"></span>' +
              '<div style="min-width:0;"><div class="fw-600 fs-12" style="color:#0F172A;">' + ABPT.esc(u.message) + '</div><div class="fs-11 text-muted mt-4">' + ABPT.esc(u.time) + '</div></div>' +
            '</div>'
          )).join('') + '</div>'
        : '<div class="text-muted fs-12">No recent updates yet.</div>';

      el.innerHTML =
        welcomeBannerHtml +
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Total Invoices</div><div class="kpi-tile-val">' + invoices.length + ' <span class="fs-12 fw-600 text-muted">(' + ABPT.inr(k.totalBilled) + ')</span></div><button type="button" class="btn-ghost fs-11" style="padding:0;color:#00478F;" onclick="setCustTab(\'invoices\')">View Invoices &rarr;</button></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Ongoing Cases</div><div class="kpi-tile-val" style="color:#15803D;">' + k.activeCasesCount + ' <span class="fs-12 fw-600 text-muted">(' + (k.fulfillmentPct ?? 0) + '% Delivered)</span></div><button type="button" class="btn-ghost fs-11" style="padding:0;color:#15803D;" onclick="setCustTab(\'cases\')">Track Cases &rarr;</button></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Balance Payments</div><div class="kpi-tile-val" style="color:#062B58;">' + ABPT.inr(k.balanceDue) + ' <span class="fs-12 fw-600 text-muted">(' + (k.collectionPct ?? 100) + '% Paid)</span></div><button type="button" class="btn-ghost fs-11" style="padding:0;color:#00478F;" onclick="setCustTab(\'payments\')">Pay Outstanding &rarr;</button></div>' +
          '<div class="kpi-tile"><div class="kpi-tile-lbl">Support Tickets</div><div class="kpi-tile-val">' + k.openTicketsCount + ' <span class="fs-12 fw-600 text-muted">Open / ' + tickets.length + ' Total</span></div><button type="button" class="btn-ghost fs-11" style="padding:0;color:#00478F;" onclick="setCustTab(\'tickets\')">View Support &rarr;</button></div>' +
        '</div>' +

        '<!-- YOY / YEARLY / QUARTERLY / MONTHLY ANALYTICS + PIE CHARTS -->' +
        '<div class="grid-3 mb-12">' +
          '<div class="card">' +
            '<div class="card-header">' +
              '<h3 class="card-title">Billing Analytics</h3>' +
              '<div class="ev-period-tabs">' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'yoy' ? 'active' : '') + '" onclick="setBillingPeriod(\'yoy\')">YoY</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'yearly' ? 'active' : '') + '" onclick="setBillingPeriod(\'yearly\')">Yearly</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'quarterly' ? 'active' : '') + '" onclick="setBillingPeriod(\'quarterly\')">Quarterly</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'monthly' ? 'active' : '') + '" onclick="setBillingPeriod(\'monthly\')">Monthly</button>' +
              '</div>' +
            '</div>' +
            '<div class="card-body" style="padding:8px 12px;">' +
              '<div class="flex-between fs-11 mb-4">' +
                '<div class="flex gap-12">' +
                  '<span class="flex-center"><span style="width:8px;height:8px;background:#0ca1f6;display:inline-block;"></span> Billed</span>' +
                  '<span class="flex-center"><span style="width:8px;height:8px;background:#2ca189;display:inline-block;"></span> Paid</span>' +
                  '<span class="flex-center"><span style="width:8px;height:8px;background:#dd4e5a;display:inline-block;"></span> Balance</span>' +
                '</div>' +
                '<span class="jstatus-pill pill-info">' + ABPT.esc(periodBadgeText) + '</span>' +
              '</div>' +
              buildMonthlyBarChartSvg(periodBars) +
            '</div>' +
          '</div>' +

          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Payment Split (Pie Chart)</h3><span class="jstatus-pill pill-cyan">' + (k.collectionPct ?? 100) + '% Paid</span></div>' +
            '<div class="card-body">' +
              '<div class="flex-center" style="gap:14px;">' +
                payPieSvg +
                '<div style="flex:1;min-width:0;">' +
                  '<div class="flex-between fs-11 mb-4"><span class="flex-center"><span style="width:9px;height:9px;border-radius:50%;background:#2ca189;display:inline-block;"></span> Paid</span><strong>' + ABPT.inr(k.totalPaid) + '</strong></div>' +
                  '<div class="flex-between fs-11 mb-8"><span class="flex-center"><span style="width:9px;height:9px;border-radius:50%;background:#dd4e5a;display:inline-block;"></span> Balance Due</span><strong class="text-red">' + ABPT.inr(k.balanceDue) + '</strong></div>' +
                  '<div class="flex gap-6 flex-wrap">' +
                    '<span class="jstatus-pill pill-cyan">Paid: ' + (invSt.Paid || 0) + '</span>' +
                    '<span class="jstatus-pill pill-amber">Partial: ' + (invSt.Partial || 0) + '</span>' +
                    '<span class="jstatus-pill pill-danger">Unpaid: ' + (invSt.Unpaid || 0) + '</span>' +
                  '</div>' +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +

          '<div class="card">' +
            '<div class="card-header">' +
              '<h3 class="card-title">Orders Given Breakdown</h3>' +
              '<div class="ev-period-tabs">' +
                '<button type="button" class="ev-period-tab ' + (orderPieMode === 'item' ? 'active' : '') + '" onclick="setOrderPieMode(\'item\')">Item</button>' +
                '<button type="button" class="ev-period-tab ' + (orderPieMode === 'recipient' ? 'active' : '') + '" onclick="setOrderPieMode(\'recipient\')">Rep</button>' +
                '<button type="button" class="ev-period-tab ' + (orderPieMode === 'brand' ? 'active' : '') + '" onclick="setOrderPieMode(\'brand\')">Brand</button>' +
              '</div>' +
            '</div>' +
            '<div class="card-body">' +
              '<div class="flex-center" style="gap:14px;">' +
                orderPieSvg +
                '<div style="flex:1;min-width:0;max-height:118px;overflow-y:auto;">' +
                  (orderPieSegments.length ? orderPieSegments.map((s) => (
                    '<div class="flex-between fs-11 mb-4" style="gap:6px;">' +
                      '<span class="flex-center" style="min-width:0;"><span style="width:9px;height:9px;border-radius:50%;background:' + s.color + ';display:inline-block;flex-shrink:0;"></span><span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="' + ABPT.esc(s.label) + '">' + ABPT.esc(s.label) + '</span></span>' +
                      '<strong style="white-space:nowrap;">' + ABPT.inr(s.value) + ' (' + Math.round((s.value / orderTotalVal) * 100) + '%)</strong>' +
                    '</div>'
                  )).join('') : '<div class="text-muted fs-11">No order records yet.</div>') +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +
        '</div>' +

        '<!-- ONGOING INSTRUMENTATION CASES (STITCH FULL-WIDTH CARD) -->' +
        '<div class="card mb-12">' +
          '<div class="card-header"><h3 class="card-title">Ongoing Cases</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'cases\')">Full Case Tracker &rarr;</button></div>' +
          '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Case &amp; PO</th><th>Item / Instrument</th><th>Stage Pipeline</th><th class="text-right">Qty (Del / Ord)</th><th>Expected Date</th></tr></thead><tbody>' +
          (ongoingProgressRows || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:18px;">No ongoing cases yet.</td></tr>') +
          '</tbody></table></div>' +
        '</div>' +

        '<!-- RECENT INVOICES + LATEST UPDATES & SUPPORT -->' +
        '<div class="grid-2 mb-12">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Recent Invoices</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'invoices\')">Full Invoice Ledger &rarr;</button></div>' +
            '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Invoice No.</th><th>Invoice Date</th><th>Case No.</th><th class="text-right">Amount (₹)</th><th>Due Date</th><th>Status</th></tr></thead><tbody>' +
            (recentInvRows || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:18px;">No invoices yet.</td></tr>') +
            '</tbody></table></div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Latest Activity &amp; Updates</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'tickets\')">' + k.openTicketsCount + ' Open Tickets &rarr;</button></div>' +
            '<div class="card-body">' + updatesHtml + '</div>' +
          '</div>' +
        '</div>' +

        '<!-- SUPPORT TICKETS -->' +
        '<div class="card mb-12">' +
          '<div class="card-header"><h3 class="card-title">Support Tickets</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'tickets\')">View All Tickets &rarr;</button></div>' +
          '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Ticket No.</th><th>Subject</th><th>Status</th><th>Raised On</th></tr></thead><tbody>' +
          (ticketSummaryRows || '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:18px;">No support tickets yet.</td></tr>') +
          '</tbody></table></div>' +
        '</div>' +

        '<!-- COMPLETE PO & ORDER ALLOCATION REGISTER -->' +
        '<div class="card mb-12">' +
          '<div class="card-header"><h3 class="card-title">Order Allocation Register (Kisko Kitna Order Diya — PO &amp; Item Wise)</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'cases\')">All Cases &rsaquo;</button></div>' +
          '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>PO No</th><th>Order To / Assigned</th><th>Item Ordered</th><th class="text-right">Order Qty</th><th class="text-right">Delivered</th><th class="text-right">Pending</th><th>Fulfillment &amp; Share</th><th class="text-right">Order Value</th></tr></thead><tbody>' +
          (orderSummaryRows || '<tr><td colspan="8" class="text-muted" style="text-align:center;padding:20px;">No orders placed yet.</td></tr>') +
          '</tbody></table></div>' +
        '</div>' +

        '<div class="card">' +
          '<div class="card-header"><h3 class="card-title">Invoices (Invoice Number Wise)</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'invoices\')">Full View &rsaquo;</button></div>' +
          '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th class="text-right">Sub Total (Without GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th class="text-right">Action</th></tr></thead><tbody>' +
          invoices.map((inv) => {
            const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
            return '<tr><td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td><td class="fs-11">' + ABPT.esc(inv.invoice_date) + '</td><td><button type="button" class="record-link stitch-mono" style="background:none;padding:0;" onclick="openInvoice(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">' + ABPT.esc(inv.invoice_no) + '</button></td><td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td><td class="fw-600">' + ABPT.esc(CUST_ACCT_NAME) + '</td><td class="text-right">' + ABPT.inr(inv.subtotal) + '</td><td class="text-right fw-700">' + ABPT.inr(inv.grand_total) + '</td><td class="text-right fw-700 ' + (bal > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(bal) + '</td><td class="text-right">' + (bal > 0 ? '<button type="button" class="jblue-button btn-sm" onclick="startPay(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">Pay Balance</button>' : '<span class="jstatus-pill pill-cyan">Paid</span>') + '</td></tr>';
          }).join('') +
          '</tbody></table></div>' +
        '</div>';
    } else if (tab === 'cases') {
      const sp = ABPT.getQuery();
      const cq = (sp.get('case_q') || '').trim().toLowerCase();
      const cStage = sp.get('case_stage') || 'All';
      const cStatus = sp.get('case_status') || 'All';
      const cSort = sp.get('case_sort') || 'latest';

      let filtered = cases.filter((c) => {
        const ms = c.milestone_stage || c.stage || 'PO Recd / SO Confirmation';
        if (cStage !== 'All' && ms !== cStage && c.stage !== cStage) return false;
        const oq = Number(c.order_qty || 0);
        const dq = Number(c.delivery_qty || 0);
        if (cStatus === 'open' && (ms === 'Delivered' || c.stage === 'Won' || c.stage === 'Lost')) return false;
        if (cStatus === 'completed' && ms !== 'Delivered' && c.stage !== 'Won') return false;
        if (cStatus === 'pending_delivery' && dq >= oq) return false;
        if (cq) {
          const hay = (String(c.caseno || '') + ' ' + String(c.po_no || '') + ' ' + String(c.item_name || '') + ' ' + String(c.item_desc || '') + ' ' + String(c.title || '') + ' ' + ms).toLowerCase();
          if (!hay.includes(cq)) return false;
        }
        return true;
      });

      if (cSort === 'expected') {
        filtered.sort((a, b) => String(a.expected_date || '9999').localeCompare(String(b.expected_date || '9999')));
      } else if (cSort === 'value') {
        filtered.sort((a, b) => Number(b.expected_value || 0) - Number(a.expected_value || 0));
      } else if (cSort === 'qty') {
        filtered.sort((a, b) => Number(b.order_qty || 0) - Number(a.order_qty || 0));
      }

      const stageList = ['All', ...CASE_MILESTONES];
      el.innerHTML =
        '<div class="card mb-12">' +
          '<div class="toolbar" style="border-bottom:none;">' +
            '<div class="flex-center flex-wrap">' +
              '<div class="search-box"><input id="caseFilterSearch" placeholder="Search Case #, PO #, Item..." value="' + ABPT.esc(sp.get('case_q') || '') + '" style="padding-left:10px;" /></div>' +
              '<select class="filter-select" onchange="setCaseFilter({case_status:this.value})">' +
                '<option value="All"' + (cStatus==='All'?' selected':'') + '>Cases: All</option>' +
                '<option value="open"' + (cStatus==='open'?' selected':'') + '>Open / Ongoing Only</option>' +
                '<option value="pending_delivery"' + (cStatus==='pending_delivery'?' selected':'') + '>Pending Delivery</option>' +
                '<option value="completed"' + (cStatus==='completed'?' selected':'') + '>Completed (Won)</option>' +
              '</select>' +
              '<select class="filter-select" onchange="setCaseFilter({case_stage:this.value})">' +
                stageList.map((s) => '<option value="' + s + '"' + (cStage===s?' selected':'') + '>' + (s==='All'?'Stage: All':s) + '</option>').join('') +
              '</select>' +
              '<select class="filter-select" onchange="setCaseFilter({case_sort:this.value})">' +
                '<option value="latest"' + (cSort==='latest'?' selected':'') + '>Sort: Latest</option>' +
                '<option value="expected"' + (cSort==='expected'?' selected':'') + '>Sort: Expected Date</option>' +
                '<option value="value"' + (cSort==='value'?' selected':'') + '>Sort: Highest Value</option>' +
                '<option value="qty"' + (cSort==='qty'?' selected':'') + '>Sort: Highest Qty</option>' +
              '</select>' +
              '<button type="button" class="btn-ghost fs-11" onclick="setCaseFilter({case_q:\'\',case_stage:\'All\',case_status:\'All\',case_sort:\'latest\'})">Reset</button>' +
            '</div>' +
            '<span class="page-count-pill">Showing ' + filtered.length + ' of ' + cases.length + ' Cases</span>' +
          '</div>' +
        '</div>' +
        '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th><th class="text-right">Order Qty</th><th class="text-right">Delivery Qty</th><th>Progress</th><th>Expected Date</th><th>Status</th><th class="text-right">Help</th></tr></thead><tbody>' +
        (filtered.length ? filtered.map((c) => {
          const oq = Number(c.order_qty || 0);
          const dq = Number(c.delivery_qty || 0);
          const pct = oq > 0 ? Math.min(100, Math.round((dq / oq) * 100)) : Number(c.probability || 20);
          return '<tr><td><code>' + ABPT.esc(c.caseno) + '</code></td><td><code>' + ABPT.esc(c.po_no || '-') + '</code></td><td><div class="flex-center" style="gap:9px;">' + instrumentIconSvg((c.item_name || '') + ' ' + (c.item_desc || '')) + '<span class="fw-700">' + ABPT.esc(c.item_name || c.title) + '</span></div></td><td class="text-muted">' + ABPT.esc(c.item_desc || c.notes || '-') + '</td><td class="text-right fw-600">' + (c.order_qty || 0) + '</td><td class="text-right text-green fw-600">' + (c.delivery_qty || 0) + '</td><td><div class="flex-center" style="gap:5px;min-width:85px;"><span class="fs-11 fw-700">' + pct + '%</span><div style="flex:1;height:6px;background:#edf2f7;border-radius:999px;overflow:hidden;"><div style="height:100%;width:' + pct + '%;background:' + (pct>=75?'#2ca189':'#044c9d') + ';"></div></div></div></td><td class="fs-11">' + ABPT.esc(c.expected_date || c.next_followup_date || '-') + '</td><td><span class="jstatus-pill ' + stagePill(c.milestone_stage || c.stage) + '">' + ABPT.esc(c.milestone_stage || c.stage) + '</span></td><td class="text-right"><button type="button" class="jblue-outline-button btn-sm" onclick="openNewTktForCase(' + ABPT.esc(JSON.stringify(c.caseno)) + ')">Raise Ticket</button></td></tr>';
        }).join('') : '<tr><td colspan="10" class="text-muted" style="text-align:center;padding:28px;">No cases match the selected filter.</td></tr>') +
        '</tbody></table></div>';

      const csInp = document.getElementById('caseFilterSearch');
      if (document.activeElement !== csInp && (sp.get('case_q') || '')) {
        csInp.focus();
        csInp.setSelectionRange(csInp.value.length, csInp.value.length);
      }
      let csTimer = null;
      csInp.addEventListener('input', function () {
        clearTimeout(csTimer);
        const v = this.value;
        csTimer = setTimeout(() => setCaseFilter({ case_q: v }), 220);
      });
    } else if (tab === 'invoices') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th class="text-right">Sub Total (Excl. GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th>Status</th><th class="text-right">Actions</th></tr></thead><tbody>' +
        invoices.map((inv) => {
          const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
          return '<tr><td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td><td class="fs-11">' + ABPT.esc(inv.invoice_date) + '</td><td><button type="button" class="record-link" onclick="openInvoice(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">' + ABPT.esc(inv.invoice_no) + '</button></td><td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td><td class="fw-600">' + ABPT.esc(CUST_ACCT_NAME) + '</td><td class="text-right">' + ABPT.inr(inv.subtotal) + '</td><td class="text-right fw-700">' + ABPT.inr(inv.grand_total) + '</td><td class="text-right fw-700 ' + (bal > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(bal) + '</td><td><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td><td class="text-right"><div class="flex gap-6" style="justify-content:flex-end;"><button type="button" class="jblue-outline-button btn-sm" onclick="openInvoice(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">View / Print</button>' + (bal > 0 ? '<button type="button" class="jblue-button btn-sm" onclick="startPay(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">Pay Balance</button>' : '') + '</div></td></tr>';
        }).join('') +
        '</tbody></table></div>';
    } else if (tab === 'payments') {
      const dueBtns = invoices.filter((i) => Number(i.grand_total) - Number(i.paid_amount) > 0).map((inv) => (
        '<button type="button" class="jblue-button" onclick="startPay(' + ABPT.esc(JSON.stringify(inv.invoice_no || inv.id)) + ')">Pay ' + ABPT.esc(inv.invoice_no) + ' (' + ABPT.inr(Number(inv.grand_total) - Number(inv.paid_amount)) + ')</button>'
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
        invoice_no: activePayInvId,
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
