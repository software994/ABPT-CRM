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
$custDisplayName = trim((string)($customer['full_name'] ?: $customer['acct_name'] ?: 'Customer'));
$custWords = preg_split('/\s+/', $custDisplayName) ?: ['CU'];
$custInitials = strtoupper(substr($custWords[0] ?? 'C', 0, 1) . substr($custWords[1] ?? ($custWords[0][1] ?? 'U'), 0, 1));
$custTabMap = [
    'overview' => 'Dashboard',
    'invoices' => 'Invoices',
    'cases' => 'Ongoing Orders',
    'analytics' => 'Analytics',
    'profile' => 'My Profile',
    // 'tickets' => 'Support Tickets',
];
$initialTabKey = (string)($_GET['tab'] ?? 'overview');
$initialPageTitle = $custTabMap[$initialTabKey] ?? 'Dashboard';

render_html_head('ABPTOne Connect — ' . ($customer['acct_name'] ?? 'Customer Portal'), $customer);

ob_start();
?>
<div class="ev-topbar-right">
  <button type="button" class="ev-head-icon ev-layout-switch-btn" title="<?= $isVertical ? 'Switch to Horizontal Header' : 'Switch to Vertical Sidebar' ?>" onclick="toggleCustHeaderLayout()">
    <?= icon_svg($isVertical ? 'columns' : 'rows', 15) ?>
  </button>
  <button type="button" class="ev-head-icon" title="Refresh" onclick="loadCustomerPortal(true).then(() => ABPT.toast('Refreshed'));">
    <?= icon_svg('refresh', 14) ?>
  </button>
  <div class="account-wrap">
    <button type="button" class="ev-user-btn" onclick="toggleCustProfileMega(event)" title="<?= e($custDisplayName) ?>">
      <span class="avatar-circle sm" style="background:var(--ev-sky-500);"><?= e($custInitials) ?></span>
      <?= icon_svg('chevron-down', 13) ?>
    </button>
    <div id="custProfileMega" class="ev-profile-mega" style="display:none;" onclick="event.stopPropagation()">
      <div class="ev-profile-left">
        <div class="flex-center mb-12" style="align-items:flex-start;">
          <span class="avatar-circle md" style="background:var(--ev-sky-500);flex-shrink:0;"><?= e($custInitials) ?></span>
          <div style="min-width:0;">
            <div class="fw-700" style="font-size:12.5px;line-height:1.3;word-break:break-word;"><?= e($custDisplayName) ?></div>
          </div>
        </div>
        <div class="ev-profile-meta-row"><span>Code</span><strong><?= e($customer['acct_code'] ?? '-') ?></strong></div>
        <?php if (!empty($customer['gstin'])): ?>
          <div class="ev-profile-meta-row"><span>GSTIN</span><strong><?= e($customer['gstin']) ?></strong></div>
        <?php endif; ?>
      </div>
      <div class="ev-profile-right">
        <button type="button" class="dropdown-item" onclick="setCustTab('profile'); toggleCustProfileMega(false);"><span>My Profile</span><?= icon_svg('contact', 13) ?></button>
        <button type="button" class="dropdown-item" onclick="toggleCustHeaderLayout()"><span><?= $isVertical ? 'Switch to Top Header' : 'Switch to Left Sidebar' ?></span><?= icon_svg($isVertical ? 'columns' : 'rows', 13) ?></button>
        <button type="button" class="dropdown-item text-red fw-700" style="margin-top:auto;border-top:1px solid #eef2f7;" onclick="ABPT.logout()"><span>Sign Out</span><span>&rarr;</span></button>
      </div>
    </div>
  </div>
</div>
<?php
$custUtilityHtml = ob_get_clean();
?>
<div class="app-shell <?= $isVertical ? 'layout-vertical' : '' ?>">
  <?php if ($isVertical): ?>
    <aside class="ev-vsidebar">
      <div class="ev-vsidebar-brand">
        <?= brand_logo_html(28, 'ABPTOne Connect', 'Customer Portal', true) ?>
      </div>
      <nav id="custSideTabs" class="ev-vsidebar-nav">
        <div class="ev-vnav-group">Customer Workspace</div>
        <button type="button" class="ev-vnav-item" data-tab="overview" onclick="setCustTab('overview')"><?= icon_svg('dashboard', 14) ?> Dashboard</button>
        <button type="button" class="ev-vnav-item" data-tab="invoices" onclick="setCustTab('invoices')"><?= icon_svg('file', 14) ?> Invoices</button>
        <button type="button" class="ev-vnav-item" data-tab="cases" onclick="setCustTab('cases')"><?= icon_svg('package', 14) ?> Ongoing Orders</button>
        <button type="button" class="ev-vnav-item" data-tab="analytics" onclick="setCustTab('analytics')"><?= icon_svg('trending', 14) ?> Analytics</button>
        <!-- <button type="button" class="ev-vnav-item" data-tab="tickets" onclick="setCustTab('tickets')"><?= icon_svg('phone', 14) ?> Support Tickets</button> -->
        <div class="ev-vnav-group">Account</div>
        <button type="button" class="ev-vnav-item" data-tab="profile" onclick="setCustTab('profile')"><?= icon_svg('contact', 14) ?> My Profile</button>
        <button type="button" class="ev-vnav-item" onclick="toggleCustHeaderLayout()"><?= icon_svg('rows', 14) ?> Top Header Mode</button>
        <button type="button" class="ev-vnav-item" onclick="ABPT.logout()"><?= icon_svg('logout', 14) ?> Sign Out</button>
      </nav>
    </aside>
  <?php endif; ?>

  <div class="ev-main-col">
    <?php if ($isVertical): ?>
      <header class="ev-vtopbar">
        <div class="flex-center" style="min-width:0;">
          <span class="jstatus-pill pill-navy"><?= e($customer['acct_name']) ?></span>
          <span class="fs-12 text-muted ev-vtopbar-welcome">Welcome, <?= e($customer['full_name']) ?></span>
        </div>
        <?= $custUtilityHtml ?>
      </header>
    <?php else: ?>
      <header class="ev-topbar">
        <div class="ev-topbar-left">
          <?= brand_logo_html(30, $brandLabel, '', true) ?>
          <nav id="custNavTabs" class="ev-head-nav" style="margin-left:14px;">
            <button type="button" class="ev-menu-btn" data-tab="overview" onclick="setCustTab('overview')">Dashboard</button>
            <button type="button" class="ev-menu-btn" data-tab="invoices" onclick="setCustTab('invoices')">Invoices</button>
            <button type="button" class="ev-menu-btn" data-tab="cases" onclick="setCustTab('cases')">Ongoing Orders</button>
            <button type="button" class="ev-menu-btn" data-tab="analytics" onclick="setCustTab('analytics')">Analytics</button>
            <!-- <button type="button" class="ev-menu-btn" data-tab="tickets" onclick="setCustTab('tickets')">Support Tickets</button> -->
          </nav>
        </div>

        <?= $custUtilityHtml ?>
      </header>
    <?php endif; ?>
    <nav id="custMobileTabs" class="ev-mobile-nav" aria-label="Mobile Navigation">
      <button type="button" class="ev-mobile-tab" data-tab="overview" onclick="setCustTab('overview')">Dashboard</button>
      <button type="button" class="ev-mobile-tab" data-tab="invoices" onclick="setCustTab('invoices')">Invoices</button>
      <button type="button" class="ev-mobile-tab" data-tab="cases" onclick="setCustTab('cases')">Ongoing Orders</button>
      <button type="button" class="ev-mobile-tab" data-tab="analytics" onclick="setCustTab('analytics')">Analytics</button>
      <button type="button" class="ev-mobile-tab" data-tab="profile" onclick="setCustTab('profile')">My Profile</button>
    </nav>

    <main class="main-viewport">
      <div class="page-header">
        <div class="flex-center">
          <h1 id="custPageTitle" class="page-title"><?= e($initialPageTitle) ?></h1>
        </div>
        <div class="flex gap-8">
          <span class="fs-11 text-muted fw-600"><?= e($customer['acct_name']) ?></span>
          <!-- <button type="button" class="jblue-button" onclick="document.getElementById('newTktModal').style.display='flex'"><?= icon_svg('plus', 12) ?> Raise Support Ticket</button> -->
        </div>
      </div>

      <div id="custMainBody" class="page-body">
        <?= abpt_gauge_loader_html('Loading ABPTOne Connect...', 108) ?>
      </div>
    </main>
  </div>
</div>

<!-- INVOICE DETAIL MODAL (PDF VIEW) -->
<style>
  @media print {
    .app-shell, #abptGlobalHelpWrap, .modal-head, .modal-foot, #abptToastContainer { display: none !important; }
    #custInvModal { position: static !important; display: block !important; background: #fff !important; padding: 0 !important; }
    #custInvModal .modal-card { width: 100% !important; max-width: 100% !important; max-height: none !important; box-shadow: none !important; border: none !important; }
    #custInvModal .modal-body { padding: 0 !important; overflow: visible !important; }
  }
  .pdf-sheet { background: #fff; border: 1px solid #cbd5e1; border-radius: 4px; padding: 20px 22px; color: #0f172a; font-size: 12px; }
  .pdf-icon-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 4px;
    padding: 4px 8px; border-radius: 4px; border: 1px solid rgba(221, 78, 90, 0.35);
    background: #fff5f6; color: #c81e31; font-size: 11px; font-weight: 700; cursor: pointer;
  }
  .pdf-icon-btn:hover { background: #dd4e5a; color: #fff; border-color: #dd4e5a; }
  @keyframes abptBarRise {
    0% { opacity: 0.15; transform: scaleY(0.05); }
    100% { opacity: 1; transform: scaleY(1); }
  }
  @keyframes abptLabelFade {
    0% { opacity: 0; transform: translateY(4px); }
    100% { opacity: 1; transform: translateY(0); }
  }
  .abpt-bar-rect {
    transform-box: fill-box;
    transform-origin: bottom center;
    animation: abptBarRise 480ms cubic-bezier(0.22, 1, 0.36, 1) both;
    transition: filter 160ms ease, opacity 160ms ease;
    cursor: pointer;
  }
  .abpt-bar-group:hover .abpt-bar-rect { filter: brightness(1.12); }
  .abpt-bar-val { animation: abptLabelFade 420ms ease-out both; }
  .crm-table th,
  .crm-table td { border-right: 1px solid rgba(4, 76, 157, 0.1); }
  .crm-table th:last-child,
  .crm-table td:last-child { border-right: none; }
  .crm-table tbody td,
  .crm-table tbody td * { font-size: 11px !important; font-weight: 400 !important; }
  .crm-table tbody .jstatus-pill { font-size: 11px !important; font-weight: 500 !important; }
</style>
<div id="custInvModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card wide" style="width:860px;">
    <div class="modal-head"><h3 id="ciTitle">Invoice PDF</h3><button type="button" class="modal-close" onclick="document.getElementById('custInvModal').style.display='none'">&times;</button></div>
    <div id="ciBody" class="modal-body" style="background:#f8fafc;"></div>
    <div class="modal-foot">
      <a id="ciOpenExtBtn" href="#" target="_blank" rel="noopener" class="jblue-outline-button" style="display:none;text-decoration:none;align-items:center;gap:6px;">Open PDF &nearr;</a>
      <button id="ciToggleModeBtn" type="button" class="jblue-outline-button" style="display:none;" onclick="toggleInvoiceModalView()"></button>
      <button id="ciPrintBtn" type="button" class="jblue-button" onclick="window.print()"><?= icon_svg('printer', 12) ?> Print / Save as PDF</button>
      <button type="button" class="jblue-outline-button" onclick="document.getElementById('custInvModal').style.display='none'">Close</button>
    </div>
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
  const CUST_ACCT_GSTIN = <?= json_encode($customer['gstin'] ?? '') ?>;
  const CUST_ACCT_CITY = <?= json_encode($customer['city'] ?? '') ?>;
  const SELLER_ORG_NAME = <?= json_encode($org['company_name'] ?? 'A B Process Tech') ?>;
  const SELLER_ORG_GSTIN = <?= json_encode($org['gstin'] ?? '') ?>;
  const CUST_HEADER_LAYOUT = <?= json_encode($customer['header_layout'] ?? 'horizontal') ?>;
  const CHART_COLORS = ['#044c9d', '#0ca1f6', '#2ca189', '#ffb822', '#706fd3', '#dd4e5a', '#00c5dc'];
  let custData = null;
  let activeCustTktId = null;
  let invDimMode = 'sales'; // 'sales' | 'po' | 'case'
  let invTableMode = 'sales'; // 'sales' | 'po' | 'overdue'
  let billingPeriodMode = 'yoy'; // 'yoy' | 'quarterly' | 'monthly'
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

  const fmtSalesPerson = (v) => {
    const clean = String(v || '').replace(/\s*\([^)]*\d+[^)]*\)/g, '').replace(/\s*\+?\d[\d\s\-]{7,}/g, '').trim();
    return clean || '-';
  };

  function buildMonthlyBarChartSvg(monthly) {
    if (!monthly.length) {
      return '<div class="text-muted fs-12" style="padding:28px;text-align:center;">No business volume data yet.</div>';
    }
    const maxVal = Math.max(1, ...monthly.map((m) => Number(m.billed || 0)));
    const manyCols = monthly.length > 6;
    const leftPad = 52;
    const rightPad = 18;
    const w = Math.max(620, leftPad + rightPad + monthly.length * 42);
    const h = manyCols ? 192 : 178;
    const usableW = w - leftPad - rightPad;
    const baseY = manyCols ? 148 : 142;
    const chartH = manyCols ? 114 : 110;
    const slotW = usableW / monthly.length;
    const barW = Math.min(76, Math.max(20, Math.floor(slotW * 0.50)));
    const valFontSize = monthly.length > 10 ? '9.2' : '11';
    const fmtK = (v) => {
      const n = Number(v || 0);
      if (n <= 0) return '₹0';
      if (n >= 100000) return '₹' + (n / 100000).toFixed(1).replace(/\.0$/, '') + 'L';
      if (n >= 1000) return '₹' + Math.round(n / 1000) + 'k';
      return '₹' + Math.round(n);
    };

    const bars = monthly.map((m, idx) => {
      const centerX = leftPad + idx * slotW + slotW / 2;
      const x = Math.round(centerX - barW / 2);
      const bVal = Number(m.billed || 0);
      const bH = bVal > 0 ? Math.max(5, Math.round((bVal / maxVal) * chartH)) : 0;
      const lblText = monthly.length <= 4 ? ABPT.inr(bVal) : fmtK(bVal);
      const xLabel = /^\d{4}-\d{2}$/.test(String(m.month || '')) ? ABPT.fmtDate(m.month) : String(m.month || '');
      const delayMs = Math.min(idx * 28, 420);
      const parts = xLabel.split(/\s+/);
      let xAxisHtml = '<text x="' + centerX + '" y="' + (baseY + 20) + '" text-anchor="middle" font-size="11.5" font-weight="700" fill="#1e293b">' + ABPT.esc(xLabel) + '</text>';
      if (manyCols && parts.length >= 2) {
        xAxisHtml =
          '<text x="' + centerX + '" y="' + (baseY + 15) + '" text-anchor="middle" font-size="9.5" font-weight="700" fill="#1e293b">' + ABPT.esc(parts[0]) + '</text>' +
          '<text x="' + centerX + '" y="' + (baseY + 27) + '" text-anchor="middle" font-size="8.5" font-weight="600" fill="#64748b">' + ABPT.esc(parts.slice(1).join(' ')) + '</text>';
      } else if (manyCols) {
        xAxisHtml = '<text x="' + centerX + '" y="' + (baseY + 18) + '" text-anchor="middle" font-size="9.5" font-weight="700" fill="#1e293b">' + ABPT.esc(xLabel) + '</text>';
      }
      return (
        '<g class="abpt-bar-group">' +
          (bH > 0
            ? '<rect class="abpt-bar-rect" style="animation-delay:' + delayMs + 'ms;" x="' + x + '" y="' + (baseY - bH) + '" width="' + barW + '" height="' + bH + '" rx="4" fill="url(#abptBizGrad)"><title>' + ABPT.esc(xLabel) + ' Business: ' + ABPT.inr(bVal) + '</title></rect>'
            : '<rect class="abpt-bar-rect" style="animation-delay:' + delayMs + 'ms;" x="' + x + '" y="' + (baseY - 3) + '" width="' + barW + '" height="3" rx="1.5" fill="#cbd5e1"><title>' + ABPT.esc(xLabel) + ' Business: ₹0</title></rect>') +
          '<text class="abpt-bar-val" style="animation-delay:' + delayMs + 'ms;" x="' + centerX + '" y="' + (bH > 0 ? (baseY - bH - 6) : (baseY - 8)) + '" text-anchor="middle" font-size="' + valFontSize + '" font-weight="700" fill="' + (bH > 0 ? '#062B5B' : '#64748b') + '">' + ABPT.esc(lblText) + '</text>' +
          xAxisHtml +
        '</g>'
      );
    }).join('');

    const gridLines = [0, 0.25, 0.5, 0.75, 1].map((t) => {
      const y = Math.round(baseY - t * chartH);
      const val = maxVal * t;
      const lbl = t === 0 ? '₹0' : fmtK(val);
      return '<line x1="' + leftPad + '" y1="' + y + '" x2="' + (w - rightPad) + '" y2="' + y + '" stroke="' + (t === 0 ? '#cbd5e1' : '#edf2f7') + '" stroke-width="1" />' +
             '<text x="' + (leftPad - 6) + '" y="' + (y + 3) + '" text-anchor="end" font-size="9.5" fill="#64748b">' + lbl + '</text>';
    }).join('');

    const defs = '<defs><linearGradient id="abptBizGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#0ca1f6"/><stop offset="100%" stop-color="#00478F"/></linearGradient></defs>';
    return '<div style="width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;"><svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;min-width:' + (monthly.length > 8 ? (monthly.length * 46) + 'px' : '100%') + ';height:auto;max-height:220px;display:block;">' + defs + gridLines + bars + '</svg></div>';
  }

  function setInvDimMode(m) {
    invDimMode = m;
    renderCustPortal();
  }

  function setInvTableMode(m) {
    invTableMode = m;
    renderCustPortal();
  }

  function setBillingPeriod(m) {
    billingPeriodMode = m;
    renderCustPortal();
  }

  function buildGroupedCollectionChartSvg(rows) {
    if (!rows.length) {
      return '<div class="text-muted fs-12" style="padding:28px;text-align:center;">No collection data yet.</div>';
    }
    const maxVal = Math.max(1, ...rows.map((r) => Math.max(Number(r.grand || r.billed || 0), Number(r.paid || 0), Number(r.balance || 0))));
    const manyCols = rows.length > 6;
    const leftPad = 52;
    const rightPad = 16;
    const w = Math.max(620, leftPad + rightPad + rows.length * 46);
    const h = manyCols ? 192 : 178;
    const usableW = w - leftPad - rightPad;
    const baseY = manyCols ? 148 : 142;
    const chartH = manyCols ? 114 : 110;
    const slotW = usableW / rows.length;
    const barW = Math.min(20, Math.max(7, Math.floor(slotW * 0.24)));
    const fmtK = (v) => {
      const n = Number(v || 0);
      if (n <= 0) return '₹0';
      if (n >= 100000) return '₹' + (n / 100000).toFixed(1).replace(/\.0$/, '') + 'L';
      if (n >= 1000) return '₹' + Math.round(n / 1000) + 'k';
      return '₹' + Math.round(n);
    };
    const gridLines = [0, 0.25, 0.5, 0.75, 1].map((t) => {
      const y = Math.round(baseY - t * chartH);
      return '<line x1="' + leftPad + '" y1="' + y + '" x2="' + (w - rightPad) + '" y2="' + y + '" stroke="' + (t === 0 ? '#cbd5e1' : '#edf2f7') + '" stroke-width="1" />' +
             '<text x="' + (leftPad - 6) + '" y="' + (y + 3) + '" text-anchor="end" font-size="9.5" fill="#64748b">' + (t === 0 ? '₹0' : fmtK(maxVal * t)) + '</text>';
    }).join('');
    const groups = rows.map((r, idx) => {
      const cx = leftPad + idx * slotW + slotW / 2;
      const gVal = Number(r.grand || r.billed || 0);
      const pVal = Number(r.paid || 0);
      const bVal = Number(r.balance || 0);
      const gH = gVal > 0 ? Math.max(4, Math.round((gVal / maxVal) * chartH)) : 0;
      const pH = pVal > 0 ? Math.max(4, Math.round((pVal / maxVal) * chartH)) : 0;
      const bH = bVal > 0 ? Math.max(4, Math.round((bVal / maxVal) * chartH)) : 0;
      const xLabel = /^\d{4}-\d{2}$/.test(String(r.month || '')) ? ABPT.fmtDate(r.month) : String(r.month || '');
      const parts = xLabel.split(/\s+/);
      let xAxisHtml = '<text x="' + cx + '" y="' + (baseY + 20) + '" text-anchor="middle" font-size="11" font-weight="700" fill="#1e293b">' + ABPT.esc(xLabel) + '</text>';
      if (manyCols && parts.length >= 2) {
        xAxisHtml =
          '<text x="' + cx + '" y="' + (baseY + 15) + '" text-anchor="middle" font-size="9" font-weight="700" fill="#1e293b">' + ABPT.esc(parts[0]) + '</text>' +
          '<text x="' + cx + '" y="' + (baseY + 27) + '" text-anchor="middle" font-size="8.5" font-weight="600" fill="#64748b">' + ABPT.esc(parts.slice(1).join(' ')) + '</text>';
      } else if (manyCols) {
        xAxisHtml = '<text x="' + cx + '" y="' + (baseY + 18) + '" text-anchor="middle" font-size="9" font-weight="700" fill="#1e293b">' + ABPT.esc(xLabel) + '</text>';
      }
      const x1 = Math.round(cx - barW * 1.5 - 2);
      const x2 = Math.round(cx - barW * 0.5);
      const x3 = Math.round(cx + barW * 0.5 + 2);
      const delayMs = Math.min(idx * 25, 360);
      return '<g class="abpt-bar-group">' +
        (gH > 0 ? '<rect class="abpt-bar-rect" style="animation-delay:' + delayMs + 'ms;" x="' + x1 + '" y="' + (baseY - gH) + '" width="' + barW + '" height="' + gH + '" rx="2.5" fill="#044c9d"><title>' + ABPT.esc(xLabel) + ' Grand Total: ' + ABPT.inr(gVal) + '</title></rect>' : '') +
        (pH > 0 ? '<rect class="abpt-bar-rect" style="animation-delay:' + (delayMs + 40) + 'ms;" x="' + x2 + '" y="' + (baseY - pH) + '" width="' + barW + '" height="' + pH + '" rx="2.5" fill="#2ca189"><title>' + ABPT.esc(xLabel) + ' Paid: ' + ABPT.inr(pVal) + '</title></rect>' : '') +
        (bH > 0 ? '<rect class="abpt-bar-rect" style="animation-delay:' + (delayMs + 80) + 'ms;" x="' + x3 + '" y="' + (baseY - bH) + '" width="' + barW + '" height="' + bH + '" rx="2.5" fill="#dd4e5a"><title>' + ABPT.esc(xLabel) + ' Balance: ' + ABPT.inr(bVal) + '</title></rect>' : '') +
        xAxisHtml +
      '</g>';
    }).join('');
    return '<div style="width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;"><svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;min-width:' + (rows.length > 8 ? (rows.length * 48) + 'px' : '100%') + ';height:auto;max-height:220px;display:block;">' + gridLines + groups + '</svg></div>';
  }

  function buildInvCountBarChartSvg(rows) {
    if (!rows.length) {
      return '<div class="text-muted fs-12" style="padding:28px;text-align:center;">No invoice volume data yet.</div>';
    }
    const maxCnt = Math.max(1, ...rows.map((r) => Number(r.count || 0)));
    const manyCols = rows.length > 6;
    const leftPad = 38;
    const rightPad = 16;
    const w = Math.max(620, leftPad + rightPad + rows.length * 42);
    const h = manyCols ? 192 : 178;
    const usableW = w - leftPad - rightPad;
    const baseY = manyCols ? 148 : 142;
    const chartH = manyCols ? 114 : 110;
    const slotW = usableW / rows.length;
    const barW = Math.min(68, Math.max(18, Math.floor(slotW * 0.46)));
    const gridLines = [0, 0.5, 1].map((t) => {
      const y = Math.round(baseY - t * chartH);
      return '<line x1="' + leftPad + '" y1="' + y + '" x2="' + (w - rightPad) + '" y2="' + y + '" stroke="' + (t === 0 ? '#cbd5e1' : '#edf2f7') + '" stroke-width="1" />' +
             '<text x="' + (leftPad - 6) + '" y="' + (y + 3) + '" text-anchor="end" font-size="9.5" fill="#64748b">' + Math.round(maxCnt * t) + '</text>';
    }).join('');
    const bars = rows.map((r, idx) => {
      const cx = leftPad + idx * slotW + slotW / 2;
      const x = Math.round(cx - barW / 2);
      const cnt = Number(r.count || 0);
      const bH = cnt > 0 ? Math.max(6, Math.round((cnt / maxCnt) * chartH)) : 0;
      const xLabel = /^\d{4}-\d{2}$/.test(String(r.month || '')) ? ABPT.fmtDate(r.month) : String(r.month || '');
      const parts = xLabel.split(/\s+/);
      let xAxisHtml = '<text x="' + cx + '" y="' + (baseY + 20) + '" text-anchor="middle" font-size="11.5" font-weight="700" fill="#1e293b">' + ABPT.esc(xLabel) + '</text>';
      if (manyCols && parts.length >= 2) {
        xAxisHtml =
          '<text x="' + cx + '" y="' + (baseY + 15) + '" text-anchor="middle" font-size="9.5" font-weight="700" fill="#1e293b">' + ABPT.esc(parts[0]) + '</text>' +
          '<text x="' + cx + '" y="' + (baseY + 27) + '" text-anchor="middle" font-size="8.5" font-weight="600" fill="#64748b">' + ABPT.esc(parts.slice(1).join(' ')) + '</text>';
      } else if (manyCols) {
        xAxisHtml = '<text x="' + cx + '" y="' + (baseY + 18) + '" text-anchor="middle" font-size="9.5" font-weight="700" fill="#1e293b">' + ABPT.esc(xLabel) + '</text>';
      }
      const delayMs = Math.min(idx * 28, 420);
      return '<g class="abpt-bar-group">' +
        (bH > 0
          ? '<rect class="abpt-bar-rect" style="animation-delay:' + delayMs + 'ms;" x="' + x + '" y="' + (baseY - bH) + '" width="' + barW + '" height="' + bH + '" rx="4" fill="#706fd3"><title>' + ABPT.esc(xLabel) + ': ' + cnt + ' Invoices</title></rect>'
          : '<rect class="abpt-bar-rect" style="animation-delay:' + delayMs + 'ms;" x="' + x + '" y="' + (baseY - 3) + '" width="' + barW + '" height="3" rx="1.5" fill="#cbd5e1"><title>' + ABPT.esc(xLabel) + ': 0 Invoices</title></rect>') +
        '<text class="abpt-bar-val" style="animation-delay:' + delayMs + 'ms;" x="' + cx + '" y="' + (bH > 0 ? (baseY - bH - 6) : (baseY - 8)) + '" text-anchor="middle" font-size="10.5" font-weight="700" fill="' + (cnt > 0 ? '#4c1d95' : '#64748b') + '">' + cnt + '</text>' +
        xAxisHtml +
      '</g>';
    }).join('');
    return '<div style="width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;"><svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;min-width:' + (rows.length > 8 ? (rows.length * 46) + 'px' : '100%') + ';height:auto;max-height:220px;display:block;">' + gridLines + bars + '</svg></div>';
  }

  const stagePill = (ms) => {
    const s = String(ms || '').toLowerCase();
    if (s === 'delivered' || s === 'closed' || s === 'invoiced') return 'pill-cyan';
    if (s === 'dispatched' || s === 'in transit' || s === 'partially invoiced' || s === 'confirmed') return 'pill-info';
    if (s === 'ready for dispatch' || s === 'open') return 'pill-amber';
    return 'pill-navy';
  };

  const invPill = (st) => {
    const s = String(st || '').toLowerCase();
    if (s === 'paid' || s === 'closed') return 'pill-cyan';
    if (s === 'overdue') return 'pill-danger';
    if (s === 'partial' || s === 'partially_paid') return 'pill-info';
    return 'pill-amber';
  };
  const tktPill = (st) => (st === 'Closed' || st === 'Resolved' ? 'pill-cyan' : (st === 'In Progress' ? 'pill-info' : 'pill-amber'));

  function setCustTab(t) {
    ABPT.replaceQuery({ tab: t }, '/customer');
    renderCustPortal();
  }

  function openNewTktForCase(caseno) {
    document.getElementById('ntCase').value = caseno;
    document.getElementById('ntSubj').value = 'Update requested on ' + caseno;
    document.getElementById('newTktModal').style.display = 'flex';
  }

  function setInvFilter(updates) {
    ABPT.replaceQuery(Object.assign({ tab: 'invoices' }, updates), '/customer');
    renderCustPortal();
  }

  function pdfIconBtnHtml(invNo) {
    return '<button type="button" class="pdf-icon-btn" title="Open Invoice PDF" onclick="openInvoice(' + ABPT.esc(JSON.stringify(invNo)) + ')">' +
      '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15h1.5a1.5 1.5 0 0 0 0-3H9v5"/><path d="M14 12v5"/><path d="M17 12v5h1.5a1.5 1.5 0 0 0 0-3H17"/></svg>' +
      '<span>PDF</span>' +
    '</button>';
  }

  let activeInvModalState = { pdfUrl: '', pdfProxyUrl: '', pdfAvailable: false, invNo: '' };

  function renderActiveInvoiceModalBody() {
    const bodyEl = document.getElementById('ciBody');
    const extBtn = document.getElementById('ciOpenExtBtn');
    const togBtn = document.getElementById('ciToggleModeBtn');
    const printBtn = document.getElementById('ciPrintBtn');
    togBtn.style.display = 'none';
    printBtn.style.display = 'none';

    if (activeInvModalState.pdfAvailable) {
      extBtn.href = activeInvModalState.pdfUrl;
      extBtn.style.display = 'inline-flex';
      bodyEl.innerHTML =
        '<div style="position:relative;min-height:72vh;">' +
          '<div id="ciPdfFrameLoader" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:#f8fafc;z-index:1;">' + ABPT.loaderHtml('Loading Invoice PDF...', 96) + '</div>' +
          '<iframe src="' + ABPT.esc(activeInvModalState.pdfProxyUrl || activeInvModalState.pdfUrl) + '" title="Invoice PDF Document" onload="var l=document.getElementById(\'ciPdfFrameLoader\');if(l)l.style.display=\'none\';" style="position:relative;z-index:2;width:100%;height:72vh;border:1px solid #cbd5e1;border-radius:4px;background:transparent;display:block;"></iframe>' +
        '</div>';
      return;
    }

    extBtn.style.display = 'none';
    bodyEl.innerHTML =
      '<div style="background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:44px 24px;text-align:center;">' +
        '<div style="width:44px;height:44px;margin:0 auto 12px;border-radius:50%;background:#fee2e2;color:#b91c1c;display:flex;align-items:center;justify-content:center;">' +
          '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg>' +
        '</div>' +
        '<div style="font-size:15px;font-weight:600;color:#0f172a;margin-bottom:4px;">Invoice Not Found</div>' +
        '<div class="fs-12 text-muted">The PDF document for invoice <code>' + ABPT.esc(activeInvModalState.invNo || '-') + '</code> was not found.</div>' +
      '</div>';
  }

  function toggleInvoiceModalView() {}

  async function openInvoice(invNo) {
    const d = await ABPT.api('/api/customer', { method: 'POST', body: { action: 'invoice_detail', invoice_no: invNo, id: invNo } });
    document.getElementById('ciTitle').textContent = 'Invoice PDF — ' + (invNo || '');
    if (!d.ok || !d.invoice) {
      activeInvModalState = { pdfUrl: '', pdfProxyUrl: '', pdfAvailable: false, invNo: invNo || '-' };
      renderActiveInvoiceModalBody();
      document.getElementById('custInvModal').style.display = 'flex';
      return;
    }

    const inv = d.invoice;
    const pdfUrl = String(d.pdf_url || '');
    const pdfAvailable = Boolean(d.pdf_available && (d.pdf_proxy_url || pdfUrl));
    activeInvModalState = {
      pdfUrl,
      pdfProxyUrl: String(d.pdf_proxy_url || ''),
      pdfAvailable,
      invNo: String(inv.invoice_no || invNo || '-'),
    };
    renderActiveInvoiceModalBody();
    document.getElementById('custInvModal').style.display = 'flex';
  }

  const CUST_TAB_TITLES = {
    overview: 'Dashboard',
    invoices: 'Invoices',
    cases: 'Ongoing Orders',
    analytics: 'Analytics',
    profile: 'My Profile',
    // tickets: 'Support Tickets',
  };

  function toggleCustProfileMega(evOrOpen) {
    const el = document.getElementById('custProfileMega');
    if (!el) return;
    if (typeof evOrOpen === 'boolean') {
      el.style.display = evOrOpen ? 'grid' : 'none';
      return;
    }
    if (evOrOpen && evOrOpen.stopPropagation) evOrOpen.stopPropagation();
    el.style.display = el.style.display === 'none' ? 'grid' : 'none';
  }
  window.addEventListener('click', () => toggleCustProfileMega(false));

  function renderCustPortal() {
    if (!custData) return;
    let tab = ABPT.getQuery().get('tab') || 'overview';
    if (tab === 'tickets') tab = 'overview'; // Support Tickets temporarily disabled
    const k = custData.kpis;
    const cases = custData.ongoingCases || [];
    const invoices = custData.invoices || [];
    const payments = custData.payments || [];
    const tickets = custData.tickets || [];

    const titleEl = document.getElementById('custPageTitle');
    if (titleEl) titleEl.textContent = CUST_TAB_TITLES[tab] || 'Dashboard';

    document.querySelectorAll('#custNavTabs .ev-menu-btn, #custSideTabs .ev-vnav-item[data-tab], #custMobileTabs .ev-mobile-tab[data-tab]').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tab);
    });

    const el = document.getElementById('custMainBody');
    const a = custData.analytics || {};
    const monthly = a.monthlyBilling || [];
    const quarterly = a.quarterlyBilling || [];
    const yearly = a.yearlyBilling || [];
    const periodBars = billingPeriodMode === 'quarterly' ? quarterly : (billingPeriodMode === 'monthly' ? monthly : yearly);
    const yoyGrowthPct = Number(a.yoyGrowthPct || 0);
    const periodBadgeText = billingPeriodMode === 'yoy'
      ? ((yoyGrowthPct >= 0 ? '+' : '') + yoyGrowthPct + '% YoY')
      : (periodBars.length + ' ' + (billingPeriodMode === 'quarterly' ? 'Quarters' : 'Months'));

    const invK = a.invKpis || {};
    const statusCounts = a.invoiceStatus || {};
    const statusAmounts = a.invoiceStatusAmounts || {};
    const agingList = a.agingBuckets || [];
    const salesInvList = a.salesPersonInvoices || [];
    const poInvList = a.poInvoices || [];
    const caseInvList = a.caseInvoices || [];
    const invDimList = invDimMode === 'po' ? poInvList : (invDimMode === 'case' ? caseInvList : salesInvList);
    const invDimTotal = Math.max(1, invDimList.reduce((acc, x) => acc + Number(x.total || 0), 0));
    const invDimSegments = invDimList.slice(0, 8).map((row, i) => ({
      label: row.label,
      value: Number(row.total || 0),
      cnt: Number(row.count || 0),
      color: CHART_COLORS[i % CHART_COLORS.length],
    }));
    const invDimSvg = buildDonutSvg(invDimSegments, String(invDimList.length), invDimMode === 'po' ? 'POs' : (invDimMode === 'case' ? 'Cases' : 'Sales'));

    const billingAnalyticsCardHtml =
      '<div class="card">' +
        '<div class="card-header">' +
          '<h3 class="card-title">Billing Analytics</h3>' +
          '<div class="ev-period-tabs">' +
            '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'yoy' ? 'active' : '') + '" onclick="setBillingPeriod(\'yoy\')">YoY</button>' +
            '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'quarterly' ? 'active' : '') + '" onclick="setBillingPeriod(\'quarterly\')">Quarterly</button>' +
            '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'monthly' ? 'active' : '') + '" onclick="setBillingPeriod(\'monthly\')">Monthly</button>' +
          '</div>' +
        '</div>' +
        '<div class="card-body" style="padding:8px 12px;">' +
          '<div class="flex-between fs-11 mb-4">' +
            '<span class="flex-center"><span style="width:9px;height:9px;border-radius:2px;background:#00478F;display:inline-block;"></span> Total Business Value (&#8377;)</span>' +
            '<span class="jstatus-pill pill-info">' + ABPT.esc(periodBadgeText) + '</span>' +
          '</div>' +
          buildMonthlyBarChartSvg(periodBars) +
        '</div>' +
      '</div>';

    if (tab === 'overview') {
      const updates = (custData.latestUpdates || []).slice(0, 6);
      const bannerBgUrl = ABPT.url('/assets/img/welcome-banner.jpg?v=2');
      const welcomeBannerHtml =
        '<div class="card mb-12 abpt-welcome-banner">' +
          '<img src="' + ABPT.esc(bannerBgUrl) + '" alt="" class="abpt-welcome-img" />' +
          '<div class="abpt-welcome-fade"></div>' +
          '<div class="abpt-welcome-content">' +
            '<div class="abpt-welcome-title">Welcome to ABPTOne Customer Portal</div>' +
            '<div class="abpt-welcome-sub">Track your orders, view invoices and get support &mdash; all in one place.</div>' +
          '</div>' +
        '</div>';

      const recentInvRows = invoices.slice(0, 5).map((inv) => (
        '<tr>' +
          '<td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td>' +
          '<td><code>' + ABPT.esc(inv.invoice_no) + '</code></td>' +
          '<td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td>' +
          '<td class="text-right">' + ABPT.inr(inv.grand_total) + '</td>' +
          '<td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.due_date)) + '</td>' +
          '<td><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td>' +
        '</tr>'
      )).join('');

      const fmtQty = (v) => {
        const n = Number(v || 0);
        return Number.isInteger(n) ? String(n) : String(parseFloat(n.toFixed(2)));
      };

      const ongoingProgressRows = cases.map((c) => {
        const oq = Number(c.order_qty || 0);
        const dq = Number(c.delivery_qty || 0);
        return '<tr>' +
          '<td><code>' + ABPT.esc(c.caseno || c.order_no || '-') + '</code></td>' +
          '<td><code>' + ABPT.esc(c.po_no || '-') + '</code></td>' +
          '<td>' + ABPT.esc(c.item_name || c.title || c.order_no || '-') + '</td>' +
          '<td class="text-right">' + (oq > 0 ? (fmtQty(dq) + '/' + fmtQty(oq)) : '-') + '</td>' +
          '<td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(c.expected_date || c.next_followup_date)) + '</td>' +
        '</tr>';
      }).join('');

      const ticketSummaryRows = tickets.map((t) => (
        '<tr>' +
          '<td><button type="button" class="record-link" onclick="openTicketThread(' + t.id + ')">' + ABPT.esc(t.ticket_no) + '</button></td>' +
          '<td>' + ABPT.esc(t.subject) + '</td>' +
          '<td><span class="jstatus-pill ' + tktPill(t.status) + '">' + ABPT.esc(t.status) + '</span></td>' +
          '<td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(t.created_at)) + '</td>' +
        '</tr>'
      )).join('');

      const updatesHtml = updates.length
        ? updates.map((u) => (
            '<div style="display:flex;align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px solid rgba(4,76,157,0.08);">' +
              '<span style="width:8px;height:8px;border-radius:50%;background:var(--ev-sky-500);margin-top:5px;flex-shrink:0;"></span>' +
              '<div><div class="fs-11 text-muted">' + ABPT.esc(ABPT.fmtDateTime(u.time)) + '</div><div class="fs-12">' + ABPT.esc(u.message) + '</div></div>' +
            '</div>'
          )).join('')
        : '<div class="text-muted fs-12">No recent updates yet.</div>';

      el.innerHTML =
        welcomeBannerHtml +
        '<div class="grid-3 mb-12">' +
          '<div class="kpi-tile" style="background:#f3f8ff;border-left:4px solid #0ca1f6;"><div class="kpi-tile-lbl">Total Invoices</div><div class="kpi-tile-val">' + invoices.length + ' <span class="fs-12 fw-600 text-muted">(' + ABPT.inr(k.totalBilled) + ')</span></div><button type="button" class="btn-ghost fs-11" style="padding:0;margin-top:2px;" onclick="setCustTab(\'invoices\')">View Invoices &rarr;</button></div>' +
          '<div class="kpi-tile" style="background:#effaf5;border-left:4px solid #2ca189;"><div class="kpi-tile-lbl">Ongoing Orders</div><div class="kpi-tile-val" style="color:#0f766e;">' + k.activeCasesCount + '</div><button type="button" class="btn-ghost fs-11" style="padding:0;margin-top:2px;" onclick="setCustTab(\'cases\')">Track Orders &rarr;</button></div>' +
          '<div class="kpi-tile" style="background:#fff5f6;border-left:4px solid #dd4e5a;"><div class="kpi-tile-lbl">Balance Payments</div><div class="kpi-tile-val text-red">' + ABPT.inr(k.balanceDue) + '</div><button type="button" class="btn-ghost fs-11" style="padding:0;margin-top:2px;" onclick="setCustTab(\'invoices\')">View Invoices &rarr;</button></div>' +
          /* '<div class="kpi-tile" style="background:#f5f3ff;border-left:4px solid #706fd3;"><div class="kpi-tile-lbl">Support Tickets</div><div class="kpi-tile-val" style="color:#4c1d95;">' + k.openTicketsCount + ' <span class="fs-12 fw-600 text-muted">Open / ' + tickets.length + ' Total</span></div><button type="button" class="btn-ghost fs-11" style="padding:0;margin-top:2px;" onclick="setCustTab(\'tickets\')">View Support &rarr;</button></div>' + */
        '</div>' +

        '<!-- BILLING ANALYTICS (YOY / QUARTERLY / MONTHLY) + RECENT INVOICES -->' +
        '<div class="grid-2 mb-12" style="align-items:start;">' +
          billingAnalyticsCardHtml +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Recent Invoices</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'invoices\')">View All &rarr;</button></div>' +
            '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Invoice Date</th><th>Invoice No.</th><th>Case No.</th><th class="text-right">Amount (₹)</th><th>Due Date</th><th>Status</th></tr></thead><tbody>' +
            (recentInvRows || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:18px;">No invoices yet.</td></tr>') +
            '</tbody></table></div>' +
          '</div>' +
        '</div>' +

        '<!-- ONGOING ORDERS + LATEST UPDATES SIDE BY SIDE (SUPPORT TICKETS COMMENTED OUT FOR NOW) -->' +
        '<div class="grid-2">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Ongoing Orders</h3><button type="button" class="btn-ghost fs-11" onclick="setCustTab(\'cases\')">View All &rarr;</button></div>' +
            '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Case No.</th><th>PO No.</th><th>Item</th><th class="text-right">Qty</th><th>Expected Date</th></tr></thead><tbody>' +
            (ongoingProgressRows || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:18px;">No ongoing orders yet.</td></tr>') +
            '</tbody></table></div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Latest Updates</h3></div>' +
            '<div class="card-body" style="padding:6px 14px;">' + updatesHtml + '</div>' +
          '</div>' +
        '</div>';
    } else if (tab === 'analytics') {
      const statusDefs = [
        { key: 'Paid', color: '#2ca189', pill: 'pill-cyan' },
        { key: 'Unpaid', color: '#ffb822', pill: 'pill-amber' },
        { key: 'Overdue', color: '#dd4e5a', pill: 'pill-danger' },
        { key: 'Partially Paid', color: '#0ca1f6', pill: 'pill-info' },
      ];
      const invStatusSegments = statusDefs.map((d) => ({
        label: d.key,
        value: Number(statusAmounts[d.key] || 0),
        cnt: Number(statusCounts[d.key] || 0),
        color: d.color,
        pill: d.pill,
      })).filter((s) => s.cnt > 0 || s.value > 0);
      const statusTotalAmt = Math.max(1, invStatusSegments.reduce((acc, s) => acc + s.value, 0));
      const invStatusDonut = buildDonutSvg(invStatusSegments, String(invK.totalCount || invoices.length), 'Invoices');

      const totalOpenAging = Math.max(1, agingList.reduce((acc, x) => acc + Number(x.amount || 0), 0));
      const agingColors = ['#0ca1f6', '#ffb822', '#f97316', '#ef4444', '#b91c1c'];

      const openInvRows = invoices.filter((inv) => Math.max(0, Number(inv.grand_total || 0) - Number(inv.paid_amount || 0)) > 0.01);
      const detailTableHtml = invTableMode === 'overdue'
        ? (openInvRows.length
            ? '<table class="crm-table"><thead><tr><th>Invoice No.</th><th>Due Date</th><th>Overdue</th><th class="text-right">Balance</th><th>Status</th><th class="text-right">PDF</th></tr></thead><tbody>' +
              openInvRows.slice(0, 12).map((inv) => {
                const bal = Math.max(0, Number(inv.grand_total || 0) - Number(inv.paid_amount || 0));
                const dLate = Number(inv.days_overdue || 0);
                return '<tr><td><code>' + ABPT.esc(inv.invoice_no) + '</code></td><td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.due_date)) + '</td><td>' + (dLate > 0 ? '<span class="text-red">' + dLate + 'd</span>' : '<span class="text-muted">Current</span>') + '</td><td class="text-right text-red">' + ABPT.inr(bal) + '</td><td><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td><td class="text-right">' + pdfIconBtnHtml(inv.invoice_no || inv.id) + '</td></tr>';
              }).join('') +
              '</tbody></table>'
            : '<div class="text-muted fs-12" style="padding:20px;text-align:center;">No pending or overdue invoices.</div>')
        : (() => {
            const list = invTableMode === 'po' ? poInvList : salesInvList;
            const colLbl = invTableMode === 'po' ? 'Customer PO No.' : 'Sales Person';
            return list.length
              ? '<table class="crm-table"><thead><tr><th>' + colLbl + '</th><th class="text-right">Invoices</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead><tbody>' +
                list.map((r) => '<tr><td>' + ABPT.esc(r.label) + '</td><td class="text-right">' + (r.count || 0) + '</td><td class="text-right">' + ABPT.inr(r.total) + '</td><td class="text-right text-green">' + ABPT.inr(r.paid) + '</td><td class="text-right ' + (Number(r.balance) > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(r.balance) + '</td></tr>').join('') +
                '</tbody></table>'
              : '<div class="text-muted fs-12" style="padding:20px;text-align:center;">No invoice records yet.</div>';
          })();

      el.innerHTML =
        '<!-- INVOICE ANALYTICS KPI ROW -->' +
        '<div class="kpi-grid-4">' +
          '<div class="kpi-tile" style="background:#f3f8ff;border-left:4px solid #044c9d;">' +
            '<div class="kpi-tile-lbl">Total Invoiced Value (' + (invK.totalCount || invoices.length) + ' Invoices)</div>' +
            '<div class="kpi-tile-val">' + ABPT.inr(invK.totalSubtotalInr ?? k.totalBilled) + ' <span class="fs-11 fw-600 text-muted">Excl. GST</span></div>' +
            '<div class="fs-11 text-muted">Grand Total: ' + ABPT.inr(invK.totalGrandTotal ?? k.totalBilled) + ' &bull; GST: ' + ABPT.inr(invK.totalGstAmount || 0) + '</div>' +
          '</div>' +
          '<div class="kpi-tile" style="background:#effaf5;border-left:4px solid #2ca189;">' +
            '<div class="kpi-tile-lbl">Paid &amp; Collection Rate</div>' +
            '<div class="kpi-tile-val text-green">' + ABPT.inr(k.totalPaid) + '</div>' +
            '<div class="fs-11 text-muted">Collection Rate: <strong>' + k.collectionPct + '%</strong> &bull; Paid Invoices: ' + (statusCounts['Paid'] || 0) + '</div>' +
          '</div>' +
          '<div class="kpi-tile" style="background:#fff5f6;border-left:4px solid #dd4e5a;">' +
            '<div class="kpi-tile-lbl">Pending &amp; Overdue Balance</div>' +
            '<div class="kpi-tile-val text-red">' + ABPT.inr(k.balanceDue) + '</div>' +
            '<div class="fs-11 text-muted">Overdue: <strong class="text-red">' + (invK.overdueCount || 0) + ' (' + ABPT.inr(invK.overdueAmount || 0) + ')</strong></div>' +
          '</div>' +
          '<div class="kpi-tile" style="background:#f8f7ff;border-left:4px solid #706fd3;">' +
            '<div class="kpi-tile-lbl">Invoice Size Insights</div>' +
            '<div class="kpi-tile-val" style="color:#4c1d95;">' + ABPT.inr(invK.avgInvoiceValue || 0) + ' <span class="fs-11 fw-600 text-muted">Avg</span></div>' +
            '<div class="fs-11 text-muted">Highest: <strong>' + ABPT.inr(invK.highestInvoiceValue || 0) + '</strong> (' + ABPT.esc(invK.highestInvoiceNo || '-') + ')</div>' +
          '</div>' +
        '</div>' +

        '<!-- ROW 2: BILLING ANALYTICS (EXCL. GST) + BILLED VS PAID VS BALANCE COMPARISON -->' +
        '<div class="grid-2 mb-12">' +
          billingAnalyticsCardHtml +
          '<div class="card">' +
            '<div class="card-header">' +
              '<h3 class="card-title">Billed vs Paid vs Balance</h3>' +
              '<div class="ev-period-tabs">' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'yoy' ? 'active' : '') + '" onclick="setBillingPeriod(\'yoy\')">YoY</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'quarterly' ? 'active' : '') + '" onclick="setBillingPeriod(\'quarterly\')">Quarterly</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'monthly' ? 'active' : '') + '" onclick="setBillingPeriod(\'monthly\')">Monthly</button>' +
              '</div>' +
            '</div>' +
            '<div class="card-body" style="padding:8px 12px;">' +
              '<div class="flex-between fs-11 mb-4 flex-wrap" style="gap:8px;">' +
                '<div class="flex-center flex-wrap" style="gap:10px;">' +
                  '<span class="flex-center"><span style="width:9px;height:9px;border-radius:2px;background:#044c9d;display:inline-block;"></span> Grand Total</span>' +
                  '<span class="flex-center"><span style="width:9px;height:9px;border-radius:2px;background:#2ca189;display:inline-block;"></span> Paid</span>' +
                  '<span class="flex-center"><span style="width:9px;height:9px;border-radius:2px;background:#dd4e5a;display:inline-block;"></span> Balance</span>' +
                '</div>' +
                '<span class="jstatus-pill pill-cyan">' + k.collectionPct + '% Collected</span>' +
              '</div>' +
              buildGroupedCollectionChartSvg(periodBars) +
            '</div>' +
          '</div>' +
        '</div>' +

        '<!-- ROW 3: PAYMENT STATUS DONUT + DUE & OVERDUE AGING BUCKETS -->' +
        '<div class="grid-2 mb-12">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Invoice Status Breakdown</h3><span class="jstatus-pill pill-navy">' + (invK.totalCount || invoices.length) + ' Invoices</span></div>' +
            '<div class="card-body">' +
              '<div class="abpt-donut-wrap">' +
                invStatusDonut +
                '<div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:8px;">' +
                  (invStatusSegments.length ? invStatusSegments.map((s) => (
                    '<div class="flex-between fs-11" style="gap:8px;padding:4px 0;border-bottom:1px solid #f1f5f9;">' +
                      '<span class="flex-center"><span style="width:9px;height:9px;border-radius:50%;background:' + s.color + ';display:inline-block;flex-shrink:0;"></span><span class="jstatus-pill ' + s.pill + '">' + ABPT.esc(s.label) + '</span><span class="text-muted">(' + s.cnt + ')</span></span>' +
                      '<strong>' + ABPT.inr(s.value) + ' <span class="text-muted">(' + Math.round((s.value / statusTotalAmt) * 100) + '%)</span></strong>' +
                    '</div>'
                  )).join('') : '<div class="text-muted fs-11">No invoices yet.</div>') +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Due &amp; Overdue Aging Analysis</h3><span class="jstatus-pill ' + (k.balanceDue > 0 ? 'pill-danger' : 'pill-cyan') + '">Open: ' + ABPT.inr(k.balanceDue) + '</span></div>' +
            '<div class="card-body" style="display:flex;flex-direction:column;gap:10px;">' +
              (agingList.length ? agingList.map((b, idx) => {
                const amt = Number(b.amount || 0);
                const pct = k.balanceDue > 0 ? Math.round((amt / totalOpenAging) * 100) : 0;
                const barCol = agingColors[idx % agingColors.length];
                return '<div>' +
                  '<div class="flex-between fs-11 mb-4">' +
                    '<span><strong>' + ABPT.esc(b.label) + '</strong> <span class="text-muted">(' + (b.count || 0) + ' inv)</span></span>' +
                    '<span><strong>' + ABPT.inr(amt) + '</strong> <span class="text-muted">(' + pct + '%)</span></span>' +
                  '</div>' +
                  '<div style="height:7px;background:#edf2f7;border-radius:999px;overflow:hidden;">' +
                    '<div style="height:100%;width:' + (amt > 0 ? Math.max(3, pct) : 0) + '%;background:' + barCol + ';border-radius:999px;transition:width 320ms ease;"></div>' +
                  '</div>' +
                '</div>';
              }).join('') : '<div class="text-muted fs-11">No open receivables.</div>') +
            '</div>' +
          '</div>' +
        '</div>' +

        '<!-- ROW 4: INVOICE VOLUME COUNT CHART + SALES PERSON / PO / CASE DONUT -->' +
        '<div class="grid-2 mb-12">' +
          '<div class="card">' +
            '<div class="card-header">' +
              '<h3 class="card-title">Invoice Volume Trend (Count)</h3>' +
              '<div class="ev-period-tabs">' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'yoy' ? 'active' : '') + '" onclick="setBillingPeriod(\'yoy\')">YoY</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'quarterly' ? 'active' : '') + '" onclick="setBillingPeriod(\'quarterly\')">Quarterly</button>' +
                '<button type="button" class="ev-period-tab ' + (billingPeriodMode === 'monthly' ? 'active' : '') + '" onclick="setBillingPeriod(\'monthly\')">Monthly</button>' +
              '</div>' +
            '</div>' +
            '<div class="card-body" style="padding:8px 12px;">' +
              '<div class="flex-between fs-11 mb-4">' +
                '<span class="flex-center"><span style="width:9px;height:9px;border-radius:2px;background:#706fd3;display:inline-block;"></span> Invoices Issued (Count)</span>' +
                '<span class="jstatus-pill pill-purple">' + periodBars.reduce((acc, x) => acc + Number(x.count || 0), 0) + ' In Period</span>' +
              '</div>' +
              buildInvCountBarChartSvg(periodBars) +
            '</div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header">' +
              '<h3 class="card-title">Invoicing Split</h3>' +
              '<div class="ev-period-tabs">' +
                '<button type="button" class="ev-period-tab ' + (invDimMode === 'sales' ? 'active' : '') + '" onclick="setInvDimMode(\'sales\')">Sales Person</button>' +
                '<button type="button" class="ev-period-tab ' + (invDimMode === 'po' ? 'active' : '') + '" onclick="setInvDimMode(\'po\')">Top POs</button>' +
                '<button type="button" class="ev-period-tab ' + (invDimMode === 'case' ? 'active' : '') + '" onclick="setInvDimMode(\'case\')">Top Cases</button>' +
              '</div>' +
            '</div>' +
            '<div class="card-body">' +
              '<div class="abpt-donut-wrap">' +
                invDimSvg +
                '<div style="flex:1;min-width:0;max-height:155px;overflow-y:auto;">' +
                  (invDimSegments.length ? invDimSegments.map((s) => (
                    '<div class="flex-between fs-11 mb-4" style="gap:6px;">' +
                      '<span class="flex-center" style="min-width:0;"><span style="width:9px;height:9px;border-radius:50%;background:' + s.color + ';display:inline-block;flex-shrink:0;"></span><span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="' + ABPT.esc(s.label) + '">' + ABPT.esc(s.label) + ' (' + s.cnt + ')</span></span>' +
                      '<strong style="white-space:nowrap;">' + ABPT.inr(s.value) + ' (' + Math.round((s.value / invDimTotal) * 100) + '%)</strong>' +
                    '</div>'
                  )).join('') : '<div class="text-muted fs-11">No invoice records yet.</div>') +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +
        '</div>' +

        '<!-- ROW 5: FY BILLING SUMMARY TABLE + SALES PERSON / TOP PO / OVERDUE DETAIL TABLE -->' +
        '<div class="grid-2">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">FY Billing Summary (YoY Comparison)</h3><span class="jstatus-pill pill-info">' + yearly.length + ' Financial Years</span></div>' +
            '<div class="table-wrap" style="box-shadow:none;"><table class="crm-table"><thead><tr><th>Financial Year</th><th class="text-right">Invoices</th><th class="text-right">Excl. GST</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead><tbody>' +
            yearly.map((y) => '<tr><td>' + ABPT.esc(y.month) + '</td><td class="text-right">' + (y.count || 0) + '</td><td class="text-right">' + ABPT.inr(y.billed) + '</td><td class="text-right">' + ABPT.inr(y.grand || y.billed) + '</td><td class="text-right text-green">' + ABPT.inr(y.paid) + '</td><td class="text-right ' + (Number(y.balance) > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(y.balance) + '</td></tr>').join('') +
            '</tbody></table></div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header">' +
              '<h3 class="card-title">Invoice Breakdown Detail</h3>' +
              '<div class="ev-period-tabs">' +
                '<button type="button" class="ev-period-tab ' + (invTableMode === 'sales' ? 'active' : '') + '" onclick="setInvTableMode(\'sales\')">Sales Person</button>' +
                '<button type="button" class="ev-period-tab ' + (invTableMode === 'po' ? 'active' : '') + '" onclick="setInvTableMode(\'po\')">Top POs</button>' +
                '<button type="button" class="ev-period-tab ' + (invTableMode === 'overdue' ? 'active' : '') + '" onclick="setInvTableMode(\'overdue\')">Open / Overdue</button>' +
              '</div>' +
            '</div>' +
            '<div class="table-wrap" style="box-shadow:none;max-height:280px;overflow-y:auto;">' + detailTableHtml + '</div>' +
          '</div>' +
        '</div>';
    } else if (tab === 'cases') {
      const sp = ABPT.getQuery();
      const cq = (sp.get('case_q') || '').trim().toLowerCase();
      const fmtQty = (v) => {
        const n = Number(v || 0);
        return Number.isInteger(n) ? String(n) : String(parseFloat(n.toFixed(2)));
      };

      const filtered = cases.filter((c) => {
        if (!cq) return true;
        const ms = c.milestone_stage || c.stage || 'PO Recd / SO Confirmation';
        const oq = Number(c.order_qty || 0);
        const dq = Number(c.delivery_qty || 0);
        const qtyStr = fmtQty(dq) + '/' + fmtQty(oq);
        const hay = [
          c.caseno, c.po_no, c.item_name, c.item_desc, c.title, c.notes,
          qtyStr, c.expected_date, ABPT.fmtDate(c.expected_date), c.next_followup_date, ABPT.fmtDate(c.next_followup_date), ms
        ].map((v) => String(v || '')).join(' ').toLowerCase();
        return hay.includes(cq);
      });

      el.innerHTML =
        '<div class="card mb-12">' +
          '<div class="toolbar" style="border-bottom:none;">' +
            '<div class="flex-center flex-wrap">' +
              '<div class="search-box ev-filter-search-box"><input id="caseFilterSearch" class="ev-filter-search-input" placeholder="Search anything (Case #, PO #, Item, Qty, Date)..." value="' + ABPT.esc(sp.get('case_q') || '') + '" /></div>' +
              '<button type="button" class="btn-ghost fs-11" onclick="setCaseFilter({case_q:\'\'})">Reset</button>' +
            '</div>' +
            '<span class="page-count-pill">Showing ' + filtered.length + ' of ' + cases.length + ' Orders</span>' +
          '</div>' +
        '</div>' +
        '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th><th class="text-right">Qty</th><th>Expected Date</th></tr></thead><tbody>' +
        (filtered.length ? filtered.map((c) => {
          const oq = Number(c.order_qty || 0);
          const dq = Number(c.delivery_qty || 0);
          return '<tr><td><code>' + ABPT.esc(c.caseno || c.order_no || '-') + '</code></td><td><code>' + ABPT.esc(c.po_no || '-') + '</code></td><td>' + ABPT.esc(c.item_name || c.title || c.order_no || '-') + '</td><td class="text-muted">' + ABPT.esc(c.item_desc || c.notes || '-') + '</td><td class="text-right">' + (oq > 0 ? (fmtQty(dq) + '/' + fmtQty(oq)) : '-') + '</td><td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(c.expected_date || c.next_followup_date)) + '</td></tr>';
        }).join('') : '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:28px;">No orders match your search.</td></tr>') +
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
      const sp = ABPT.getQuery();
      const iq = (sp.get('inv_q') || '').trim().toLowerCase();
      const filteredInv = invoices.filter((inv) => {
        if (!iq) return true;
        const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
        const hay = [
          inv.po_no, inv.customer_po_no, inv.invoice_date, ABPT.fmtDate(inv.invoice_date), inv.invoice_no,
          inv.caseno, inv.customer_name, CUST_ACCT_NAME, inv.so_no,
          inv.sales_person, inv.status, inv.subtotal, inv.grand_total, bal
        ].map((v) => String(v || '')).join(' ').toLowerCase();
        return hay.includes(iq);
      });

      el.innerHTML =
        '<div class="card mb-12">' +
          '<div class="toolbar" style="border-bottom:none;">' +
            '<div class="flex-center flex-wrap">' +
              '<div class="search-box ev-filter-search-box"><input id="invFilterSearch" class="ev-filter-search-input" placeholder="Search anything (Invoice #, PO #, Case #, Sales Person, Date, Amount, Status)..." value="' + ABPT.esc(sp.get('inv_q') || '') + '" /></div>' +
              '<button type="button" class="btn-ghost fs-11" onclick="setInvFilter({inv_q:\'\'})">Reset</button>' +
            '</div>' +
            '<span class="page-count-pill">Showing ' + filteredInv.length + ' of ' + invoices.length + ' Invoices</span>' +
          '</div>' +
        '</div>' +
        '<div class="table-wrap"><table class="crm-table"><thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th>Sales Person</th><th class="text-right">Sub Total (Excl. GST)</th><th class="text-right">Total</th><th class="text-right">Balance Amount</th><th>Status</th><th class="text-right">Action</th></tr></thead><tbody>' +
        (filteredInv.length ? filteredInv.map((inv) => {
          const bal = Math.max(0, Number(inv.grand_total) - Number(inv.paid_amount));
          return '<tr><td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td><td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td><td><code>' + ABPT.esc(inv.invoice_no) + '</code></td><td><code>' + ABPT.esc(inv.caseno || '-') + '</code></td><td>' + ABPT.esc(CUST_ACCT_NAME) + '</td><td>' + ABPT.esc(fmtSalesPerson(inv.sales_person)) + '</td><td class="text-right">' + ABPT.inr(inv.subtotal) + '</td><td class="text-right">' + ABPT.inr(inv.grand_total) + '</td><td class="text-right ' + (bal > 0 ? 'text-red' : 'text-green') + '">' + ABPT.inr(bal) + '</td><td><span class="jstatus-pill ' + invPill(inv.status) + '">' + ABPT.esc(inv.status) + '</span></td><td class="text-right">' + pdfIconBtnHtml(inv.invoice_no || inv.id) + '</td></tr>';
        }).join('') : '<tr><td colspan="11" class="text-muted" style="text-align:center;padding:28px;">No invoices match your search.</td></tr>') +
        '</tbody></table></div>';

      const invInp = document.getElementById('invFilterSearch');
      if (document.activeElement !== invInp && (sp.get('inv_q') || '')) {
        invInp.focus();
        invInp.setSelectionRange(invInp.value.length, invInp.value.length);
      }
      let invTimer = null;
      invInp.addEventListener('input', function () {
        clearTimeout(invTimer);
        const v = this.value;
        invTimer = setTimeout(() => setInvFilter({ inv_q: v }), 220);
      });
    } else if (tab === 'profile') {
      const cust = custData.customer || {};
      const sessions = custData.sessions || [];
      const auditLogs = custData.auditLogs || [];
      el.innerHTML =
        '<div class="grid-2 mb-12">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Organization Profile</h3><span class="jstatus-pill pill-cyan">' + ABPT.esc(cust.user_status || 'active') + '</span></div>' +
            '<div class="card-body">' +
              '<div class="flex-between py-6 mb-8" style="border-bottom:1px solid #edf2f7;"><span class="text-muted">Company Name</span><strong>' + ABPT.esc(cust.acct_name || CUST_ACCT_NAME) + '</strong></div>' +
              '<div class="flex-between py-6 mb-8" style="border-bottom:1px solid #edf2f7;"><span class="text-muted">Customer Code</span><code>' + ABPT.esc(cust.acct_code || '-') + '</code></div>' +
              '<div class="flex-between py-6"><span class="text-muted">Member Since</span><strong>' + ABPT.esc(ABPT.fmtDate(cust.created_at)) + '</strong></div>' +
            '</div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">User Login &amp; Preferences</h3></div>' +
            '<div class="card-body">' +
              '<div class="flex-between py-6 mb-8" style="border-bottom:1px solid #edf2f7;"><span class="text-muted">Username / Email</span><code>' + ABPT.esc(cust.user_name || cust.email || '-') + '</code></div>' +
              '<div class="flex-between py-6 mb-8" style="border-bottom:1px solid #edf2f7;"><span class="text-muted">Role</span><span class="jstatus-pill pill-info">' + ABPT.esc(cust.role || 'customer') + '</span></div>' +
              '<div class="flex-between py-6 mb-12" style="border-bottom:1px solid #edf2f7;"><span class="text-muted">Navigation Layout</span><strong>' + (CUST_HEADER_LAYOUT === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header') + '</strong></div>' +
              '<div class="flex gap-8 flex-wrap">' +
                '<button type="button" class="jblue-outline-button" onclick="toggleCustHeaderLayout()">Switch to ' + (CUST_HEADER_LAYOUT === 'vertical' ? 'Horizontal Header' : 'Vertical Sidebar') + '</button>' +
                '<button type="button" class="jblue-button" onclick="ABPT.logout()">Sign Out</button>' +
              '</div>' +
            '</div>' +
          '</div>' +
        '</div>' +
        '<div class="grid-2">' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Customer Sessions</h3><span class="jstatus-pill pill-info">' + sessions.length + ' Recorded</span></div>' +
            '<div class="table-wrap" style="box-shadow:none;max-height:300px;overflow-y:auto;"><table class="crm-table"><thead><tr><th>Login Time</th><th>Last Seen</th><th>IP Address</th><th>Status</th></tr></thead><tbody>' +
            (sessions.length ? sessions.map((s) => (
              '<tr><td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDateTime(s.login_at)) + '</td><td class="fs-11" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDateTime(s.last_seen_at)) + '</td><td><code>' + ABPT.esc(s.ip_address) + '</code></td><td><span class="jstatus-pill ' + (Number(s.is_active) ? 'pill-cyan' : 'pill-gray') + '">' + (Number(s.is_active) ? 'Active' : 'Ended') + '</span></td></tr>'
            )).join('') : '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:18px;">No sessions logged yet.</td></tr>') +
            '</tbody></table></div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">Customer Audit Log</h3><span class="jstatus-pill pill-navy">' + auditLogs.length + ' Events</span></div>' +
            '<div class="table-wrap" style="box-shadow:none;max-height:300px;overflow-y:auto;"><table class="crm-table"><thead><tr><th>Date &amp; Time</th><th>Module</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>' +
            (auditLogs.length ? auditLogs.map((l) => (
              '<tr><td class="fs-11 text-muted" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDateTime(l.created_at)) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(l.module) + '</span></td><td>' + ABPT.esc(l.action) + '</td><td class="text-muted fs-11">' + ABPT.esc(l.desc || '-') + '</td><td><code>' + ABPT.esc(l.ip_address) + '</code></td></tr>'
            )).join('') : '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:18px;">No audit events recorded yet.</td></tr>') +
            '</tbody></table></div>' +
          '</div>' +
        '</div>';
    }
  }

  async function loadCustomerPortal(showOverlay) {
    const isInitial = !custData && !showOverlay;
    const d = await ABPT.api('/api/customer', isInitial ? { silent: true } : { loader: 'Refreshing Portal...' });
    if (!d.ok) return;
    custData = d;
    renderCustPortal();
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
        '<div class="flex-between fs-11 mb-4"><strong>' + ABPT.esc(r.sender_name) + ' (' + ABPT.esc(r.sender_type) + ')</strong><span class="text-muted">' + ABPT.esc(ABPT.fmtDateTime(r.created_at)) + '</span></div>' +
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
<?php render_help_widget(false, $customer['user_name'] ?? $customer['email'] ?? 'Customer'); ?>
</body>
</html>
