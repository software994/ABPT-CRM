<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
$user = $ctx['user'];
$defaultView = (string)($user['leads_view_pref'] ?? 'accordion');

render_shell_start($ctx, '/leads', 'Leads Pipeline');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Leads Pipeline</h1>
    <span id="leadsTotalPill" class="page-count-pill">0 Leads</span>
  </div>
  <div class="flex gap-8 flex-wrap">
    <div id="viewSwitcher" class="ev-period-tabs">
      <button type="button" class="ev-period-tab" data-view="accordion" onclick="changeView('accordion')">Chevron</button>
      <button type="button" class="ev-period-tab" data-view="compact" onclick="changeView('compact')">Small Table</button>
      <button type="button" class="ev-period-tab" data-view="grid" onclick="changeView('grid')">Grid</button>
      <button type="button" class="ev-period-tab" data-view="kanban" onclick="changeView('kanban')">Kanban</button>
    </div>
    <button type="button" class="jblue-outline-button" onclick="openModal('importLeadModal')"><?= icon_svg('upload', 12) ?> Import CSV</button>
    <button type="button" class="jblue-button" onclick="openModal('newLeadModal')"><?= icon_svg('plus', 13) ?> New Lead</button>
  </div>
</div>

<div class="toolbar">
  <div class="flex-center flex-wrap">
    <div class="search-box">
      <?= icon_svg('search', 13) ?>
      <input id="leadSearchInput" placeholder="Filter leads by name, case #, account..." />
    </div>
    <select id="leadStageFilter" class="filter-select" onchange="setFilter({stage: this.value, page: 1})">
      <option value="All">Stage: All</option>
      <option value="New">New</option><option value="RFQ">RFQ</option><option value="Budgetory">Budgetory</option>
      <option value="Quote Revision">Quote Revision</option><option value="Negotiation">Negotiation</option>
      <option value="Won">Won</option><option value="Lost">Lost</option>
    </select>
    <select id="leadQualityFilter" class="filter-select" onchange="setFilter({quality: this.value, page: 1})">
      <option value="All">Quality: All</option>
      <option value="Raw">Raw</option><option value="MQL">MQL</option><option value="SQL">SQL</option><option value="Hot">Hot</option>
    </select>
    <select id="leadOwnerFilter" class="filter-select" onchange="setFilter({owner: this.value, page: 1})">
      <option value="">Owner: All Staff</option>
    </select>
  </div>
  <div class="flex-center">
    <select id="leadLimitFilter" class="filter-select" onchange="setFilter({limit: this.value, page: 1})">
      <option value="25">25 / page</option>
      <option value="50">50 / page</option>
      <option value="100">100 / page</option>
    </select>
  </div>
</div>

<div id="bulkBar" class="toolbar" style="background:#eff6ff;display:none;">
  <span id="bulkCount" class="fw-700 text-teal">0 Selected</span>
  <div class="flex-center flex-wrap">
    <select id="bulkStageSel" class="filter-select" onchange="document.getElementById('bulkStageBtn').style.display=this.value?'inline-flex':'none'">
      <option value="">Bulk Stage...</option>
      <option>New</option><option>RFQ</option><option>Budgetory</option><option>Quote Revision</option><option>Negotiation</option><option>Won</option><option>Lost</option>
    </select>
    <button id="bulkStageBtn" type="button" class="jblue-button btn-sm" style="display:none;" onclick="applyBulk('stage')">Apply Stage</button>
    <select id="bulkOwnerSel" class="filter-select" onchange="document.getElementById('bulkOwnerBtn').style.display=this.value?'inline-flex':'none'">
      <option value="">Assign Salesperson...</option>
    </select>
    <button id="bulkOwnerBtn" type="button" class="jblue-button btn-sm" style="display:none;" onclick="applyBulk('owner')">Assign</button>
  </div>
</div>

<div class="page-body">
  <div id="leadsContent"></div>
  <div id="leadsPagination" class="flex-between mt-12" style="display:none;">
    <span id="pageMetaLbl" class="fs-11 text-muted"></span>
    <div class="flex gap-6">
      <button id="prevPageBtn" type="button" class="jblue-outline-button btn-sm" onclick="setFilter({page: curPage - 1})">Prev</button>
      <button id="nextPageBtn" type="button" class="jblue-outline-button btn-sm" onclick="setFilter({page: curPage + 1})">Next</button>
    </div>
  </div>
</div>

<!-- NEW LEAD MODAL -->
<div id="newLeadModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Create Lead</h3><button type="button" class="modal-close" onclick="closeModal('newLeadModal')">&times;</button></div>
    <form onsubmit="submitNewLead(event)">
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Lead / Case Title *</label><input id="nlTitle" class="form-input" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Customer PO No</label><input id="nlPo" class="form-input" placeholder="PO/CUST/..." /></div>
          <div class="form-group"><label class="form-label">Item Name</label><input id="nlItemName" class="form-input" placeholder="Primary item" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Item Description</label><input id="nlItemDesc" class="form-input" /></div>
          <div class="form-group"><label class="form-label">Expected Delivery Date</label><input id="nlExpDate" type="date" class="form-input" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Order Qty</label><input id="nlOrderQty" type="number" class="form-input" value="1" /></div>
          <div class="form-group"><label class="form-label">Delivery Qty</label><input id="nlDelivQty" type="number" class="form-input" value="0" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Quality</label><select id="nlQual" class="form-select"><option>Raw</option><option>MQL</option><option>SQL</option><option>Hot</option></select></div>
          <div class="form-group"><label class="form-label">Stage</label><select id="nlStage" class="form-select"><option>New</option><option>RFQ</option><option>Budgetory</option><option>Quote Revision</option><option>Negotiation</option><option>Won</option><option>Lost</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Account</label><select id="nlAccount" class="form-select"><option value="">-- Optional --</option></select></div>
          <div class="form-group"><label class="form-label">Contact (Auto-Routes Owner)</label><select id="nlContact" class="form-select"><option value="">-- Optional --</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Assign Salesperson</label><select id="nlOwner" class="form-select"><option value="">Auto from Contact / Me</option></select></div>
          <div class="form-group"><label class="form-label">Source</label><select id="nlSource" class="form-select"><option>Direct</option><option>Website</option><option>WhatsApp</option><option>Referral</option><option>Cold Call</option><option>Exhibition</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Expected Value (₹)</label><input id="nlVal" type="number" class="form-input" value="50000" /></div>
          <div class="form-group"><label class="form-label">Next Follow-Up Date</label><input id="nlFollowup" type="date" class="form-input" /></div>
        </div>
        <div class="form-group"><label class="form-label">Notes</label><textarea id="nlNotes" class="form-textarea" rows="2"></textarea></div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Lead</button></div>
    </form>
  </div>
</div>

<!-- FOLLOW-UP MODAL -->
<div id="followupModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="fuModalTitle">Log Follow-Up</h3><button type="button" class="modal-close" onclick="closeModal('followupModal')">&times;</button></div>
    <form onsubmit="submitFollowup(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Channel</label><select id="fuType" class="form-select"><option>Call</option><option>WhatsApp</option><option>Meeting</option><option>Email</option></select></div>
          <div class="form-group"><label class="form-label">Next Follow-Up Date</label><input id="fuDate" type="date" class="form-input" /></div>
        </div>
        <div class="form-group"><label class="form-label">Summary *</label><input id="fuSummary" class="form-input" required /></div>
        <div class="form-group"><label class="form-label">Notes</label><textarea id="fuNotes" class="form-textarea" rows="2"></textarea></div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Activity</button></div>
    </form>
  </div>
</div>

<!-- IMPORT CSV MODAL -->
<div id="importLeadModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Bulk Import Monthly Leads (CSV)</h3><button type="button" class="modal-close" onclick="closeModal('importLeadModal')">&times;</button></div>
    <div class="modal-body">
      <p class="fs-12 text-muted mb-8">Paste CSV rows for fast batch import (optimized for 1k–2k leads/mo):</p>
      <textarea id="csvLeadsTxt" class="form-textarea" rows="7" placeholder="title,lead_quality,stage,expected_value,lead_source&#10;Valve Requirement Q1,SQL,RFQ,120000,Website"></textarea>
    </div>
    <div class="modal-foot"><button type="button" class="jblue-button" onclick="submitCsvImport()">Import Leads</button></div>
  </div>
</div>

<script>
  const DEFAULT_VIEW = <?= json_encode($defaultView) ?>;
  const STAGES = ['New', 'RFQ', 'Budgetory', 'Quote Revision', 'Negotiation', 'Won', 'Lost'];
  let leads = [];
  let stageCounts = [];
  let expandedIds = {};
  let selectedIds = [];
  let dragId = null;
  let curFollowLeadId = null;
  let curPage = 1;

  function openModal(id) { document.getElementById(id).style.display = 'flex'; }
  function closeModal(id) { document.getElementById(id).style.display = 'none'; }

  function stateFromQuery() {
    const sp = ABPT.getQuery();
    return {
      view: sp.get('view') || DEFAULT_VIEW,
      stage: sp.get('stage') || 'All',
      quality: sp.get('quality') || 'All',
      owner: sp.get('owner') || '',
      q: sp.get('q') || '',
      page: Math.max(1, Number(sp.get('page') || 1)),
      limit: Math.min(200, Math.max(10, Number(sp.get('limit') || 25))),
      action: sp.get('action') || '',
    };
  }

  function setFilter(updates) {
    ABPT.replaceQuery(updates, '/leads');
    loadLeads();
  }

  async function changeView(nextView) {
    ABPT.replaceQuery({ view: nextView, page: 1 }, '/leads');
    loadLeads();
    await ABPT.updatePreferences({ leads_view_pref: nextView });
  }

  function qualPill(q) {
    return (q === 'Hot' || q === 'SQL') ? 'pill-amber' : (q === 'MQL' ? 'pill-info' : 'pill-gray');
  }

  function renderBulkBar() {
    const bar = document.getElementById('bulkBar');
    if (selectedIds.length > 0) {
      bar.style.display = 'flex';
      document.getElementById('bulkCount').textContent = selectedIds.length + ' Selected';
    } else {
      bar.style.display = 'none';
    }
  }

  function toggleSelect(id) {
    const idx = selectedIds.indexOf(id);
    if (idx >= 0) selectedIds.splice(idx, 1);
    else selectedIds.push(id);
    renderBulkBar();
  }

  function toggleExpand(id) {
    expandedIds[id] = !expandedIds[id];
    renderLeadsView();
  }

  function stageOpts(selected) {
    return STAGES.map((s) => '<option value="' + s + '"' + (s === selected ? ' selected' : '') + '>' + s + '</option>').join('');
  }

  function openFollowModal(id) {
    const l = leads.find((x) => Number(x.id) === Number(id));
    if (!l) return;
    curFollowLeadId = l.id;
    document.getElementById('fuModalTitle').textContent = 'Log Follow-Up — ' + l.caseno;
    openModal('followupModal');
  }

  function renderLeadsView() {
    const st = stateFromQuery();
    document.querySelectorAll('#viewSwitcher .ev-period-tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.view === st.view);
    });
    const el = document.getElementById('leadsContent');

    if (st.view === 'accordion') {
      if (!leads.length) {
        el.innerHTML = '<div class="lead-acc-list"><div class="text-muted" style="padding:28px;text-align:center;">No leads found matching current filters.</div></div>';
      } else {
        el.innerHTML = '<div class="lead-acc-list">' + leads.map((l) => {
          const isOpen = !!expandedIds[l.id];
          const chk = selectedIds.includes(Number(l.id)) ? ' checked' : '';
          return '<div class="lead-acc-item">' +
            '<div class="lead-acc-row" onclick="toggleExpand(' + l.id + ')">' +
              '<input type="checkbox"' + chk + ' onclick="event.stopPropagation()" onchange="toggleSelect(' + l.id + ')" />' +
              '<code>' + ABPT.esc(l.caseno) + '</code>' +
              '<div class="lead-acc-title">' + ABPT.esc(l.title) + '</div>' +
              '<span class="jstatus-pill ' + qualPill(l.lead_quality) + '">' + ABPT.esc(l.lead_quality) + '</span>' +
              '<div onclick="event.stopPropagation()"><select class="filter-select" style="height:24px;font-size:11px;width:100%;" onchange="changeStage(' + l.id + ', this.value)">' + stageOpts(l.stage) + '</select></div>' +
              '<div class="fw-700 text-right text-teal">' + ABPT.inr(l.expected_value) + '</div>' +
              '<div class="text-right text-teal">' + (isOpen ? '&#9662;' : '&#9656;') + '</div>' +
            '</div>' +
            (isOpen ? (
              '<div class="lead-acc-details">' +
                '<div><div class="fs-11 text-muted">Account</div><strong>' + ABPT.esc(l.acct_name || 'Unlinked') + '</strong></div>' +
                '<div><div class="fs-11 text-muted">Contact</div><strong>' + ABPT.esc(l.contact_name || '-') + '</strong> <span class="fs-11">' + ABPT.esc(l.contact_phone || '') + '</span></div>' +
                '<div><div class="fs-11 text-muted">Salesperson</div><strong>' + ABPT.esc(l.assigned_sales_name || 'Unassigned') + '</strong></div>' +
                '<div><div class="fs-11 text-muted">Follow-Up / Source</div><strong>' + ABPT.esc(l.next_followup_date || 'Not set') + '</strong> &bull; ' + ABPT.esc(l.lead_source) + '</div>' +
                (l.notes ? '<div style="grid-column:1/-1;" class="fs-12 text-muted">Notes: ' + ABPT.esc(l.notes) + '</div>' : '') +
                '<div style="grid-column:1/-1;" class="flex gap-8">' +
                  '<button type="button" class="jblue-outline-button btn-sm" onclick="openFollowModal(' + l.id + ')">Log Follow-Up</button>' +
                  '<a href="' + ABPT.url('/quotes?action=new&lead_id=' + l.id) + '" class="jblue-button btn-sm">Create Quote</a>' +
                '</div>' +
              '</div>'
            ) : '') +
          '</div>';
        }).join('') + '</div>';
      }
    } else if (st.view === 'compact') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th style="width:28px;"></th><th>Case #</th><th>Lead Name</th><th>Account &amp; Contact</th><th>Salesperson</th><th>Quality</th><th>Stage</th><th>Follow-Up</th><th class="text-right">Value</th><th class="text-right">Action</th></tr></thead><tbody>' +
        (leads.length ? leads.map((l) => {
          const chk = selectedIds.includes(Number(l.id)) ? ' checked' : '';
          return '<tr>' +
            '<td><input type="checkbox"' + chk + ' onchange="toggleSelect(' + l.id + ')" /></td>' +
            '<td><code>' + ABPT.esc(l.caseno) + '</code></td>' +
            '<td class="fw-600">' + ABPT.esc(l.title) + '</td>' +
            '<td>' + ABPT.esc(l.acct_name || '-') + ' <span class="fs-11 text-muted">(' + ABPT.esc(l.contact_name || '-') + ')</span></td>' +
            '<td>' + ABPT.esc(l.assigned_sales_name || '-') + '</td>' +
            '<td><span class="jstatus-pill ' + qualPill(l.lead_quality) + '">' + ABPT.esc(l.lead_quality) + '</span></td>' +
            '<td><select class="filter-select" style="height:23px;font-size:11px;" onchange="changeStage(' + l.id + ', this.value)">' + stageOpts(l.stage) + '</select></td>' +
            '<td class="fs-11">' + ABPT.esc(l.next_followup_date || '-') + '</td>' +
            '<td class="text-right fw-700 text-teal">' + ABPT.inr(l.expected_value) + '</td>' +
            '<td class="text-right"><button type="button" class="jblue-outline-button btn-sm" onclick="openFollowModal(' + l.id + ')">Follow-Up</button></td>' +
          '</tr>';
        }).join('') : '<tr><td colspan="10" class="text-muted" style="text-align:center;padding:28px;">No leads found.</td></tr>') +
        '</tbody></table></div>';
    } else if (st.view === 'grid') {
      el.innerHTML = '<div class="grid-3">' + leads.map((l) => (
        '<div class="card card-body">' +
          '<div class="flex-between mb-4"><code>' + ABPT.esc(l.caseno) + '</code><span class="jstatus-pill ' + qualPill(l.lead_quality) + '">' + ABPT.esc(l.lead_quality) + '</span></div>' +
          '<div class="fw-700 mb-4">' + ABPT.esc(l.title) + '</div>' +
          '<div class="fs-11 text-muted mb-8">' + ABPT.esc(l.acct_name || 'No Account') + ' &bull; ' + ABPT.esc(l.assigned_sales_name || 'Unassigned') + '</div>' +
          '<div class="flex-between mb-8"><span class="jstatus-pill pill-navy">' + ABPT.esc(l.stage) + '</span><strong class="text-teal">' + ABPT.inr(l.expected_value) + '</strong></div>' +
          '<div class="flex gap-6">' +
            '<button type="button" class="jblue-outline-button btn-sm w-full" onclick="openFollowModal(' + l.id + ')">Follow-Up</button>' +
            '<a href="' + ABPT.url('/quotes?action=new&lead_id=' + l.id) + '" class="jblue-button btn-sm w-full">Quote</a>' +
          '</div>' +
        '</div>'
      )).join('') + '</div>';
    } else {
      el.innerHTML = '<div class="kanban-board">' + STAGES.slice(0, 6).map((s) => {
        const colLeads = leads.filter((l) => l.stage === s);
        const scObj = stageCounts.find((c) => c.stage === s);
        const totalCol = scObj ? scObj.cnt : colLeads.length;
        return '<div class="kanban-col" ondragover="event.preventDefault();this.querySelector(\'.kanban-cards\').classList.add(\'drag-over\')" ondragleave="this.querySelector(\'.kanban-cards\').classList.remove(\'drag-over\')" ondrop="this.querySelector(\'.kanban-cards\').classList.remove(\'drag-over\'); if(dragId) changeStage(dragId, ' + JSON.stringify(s) + ')">' +
          '<div class="kanban-col-head"><span>' + s + '</span><span class="jstatus-pill pill-info">' + totalCol + '</span></div>' +
          '<div class="kanban-cards">' +
          colLeads.slice(0, 25).map((l) => (
            '<div class="kanban-card" draggable="true" ondragstart="dragId=' + l.id + '">' +
              '<div class="flex-between mb-4"><code>' + ABPT.esc(l.caseno) + '</code><span class="jstatus-pill ' + qualPill(l.lead_quality) + '">' + ABPT.esc(l.lead_quality) + '</span></div>' +
              '<div class="fw-600 mb-4">' + ABPT.esc(l.title) + '</div>' +
              '<div class="fs-11 text-muted mb-4">' + ABPT.esc(l.acct_name || '-') + ' &bull; ' + ABPT.esc(l.assigned_sales_name || '-') + '</div>' +
              '<div class="flex-between"><strong class="text-teal">' + ABPT.inr(l.expected_value) + '</strong><button type="button" class="btn-ghost fs-11" onclick="openFollowModal(' + l.id + ')">+ Call</button></div>' +
            '</div>'
          )).join('') +
          '</div></div>';
      }).join('') + '</div>';
    }
  }

  async function loadLeads() {
    const st = stateFromQuery();
    curPage = st.page;
    document.getElementById('leadSearchInput').value = st.q;
    document.getElementById('leadStageFilter').value = st.stage;
    document.getElementById('leadQualityFilter').value = st.quality;
    document.getElementById('leadOwnerFilter').value = st.owner;
    document.getElementById('leadLimitFilter').value = String(st.limit);

    const qs = new URLSearchParams({
      resource: 'leads',
      page: String(st.page),
      limit: String(st.view === 'kanban' ? 120 : st.limit),
    });
    if (st.stage !== 'All') qs.set('stage', st.stage);
    if (st.quality !== 'All') qs.set('quality', st.quality);
    if (st.owner) qs.set('owner', st.owner);
    if (st.q) qs.set('q', st.q);

    const d = await ABPT.api('/api/crm?' + qs.toString());
    if (!d.ok) return;
    leads = d.leads || [];
    stageCounts = d.stageCounts || [];
    selectedIds = [];
    renderBulkBar();

    const total = Number(d.total || 0);
    document.getElementById('leadsTotalPill').textContent = total.toLocaleString('en-IN') + ' Leads';
    renderLeadsView();

    const pag = document.getElementById('leadsPagination');
    if (st.view !== 'kanban' && total > 0) {
      const totalPages = Math.max(1, Math.ceil(total / st.limit));
      pag.style.display = 'flex';
      document.getElementById('pageMetaLbl').textContent = 'Page ' + st.page + ' of ' + totalPages + ' (' + total + ' total leads)';
      document.getElementById('prevPageBtn').disabled = st.page <= 1;
      document.getElementById('nextPageBtn').disabled = st.page >= totalPages;
    } else {
      pag.style.display = 'none';
    }
  }

  async function loadMeta() {
    const d = await ABPT.api('/api/crm?resource=meta');
    if (!d.ok) return;
    const ownerOpts = (d.salesStaff || []).map((s) => '<option value="' + s.id + '">' + ABPT.esc(s.full_name) + '</option>').join('');
    document.getElementById('leadOwnerFilter').innerHTML = '<option value="">Owner: All Staff</option>' + ownerOpts;
    document.getElementById('bulkOwnerSel').innerHTML = '<option value="">Assign Salesperson...</option>' + ownerOpts;
    document.getElementById('nlOwner').innerHTML = '<option value="">Auto from Contact / Me</option>' + ownerOpts;
    document.getElementById('nlAccount').innerHTML = '<option value="">-- Optional --</option>' + (d.accounts || []).map((a) => '<option value="' + a.id + '">' + ABPT.esc(a.acct_name) + '</option>').join('');
    document.getElementById('nlContact').innerHTML = '<option value="">-- Optional --</option>' + (d.contacts || []).map((c) => '<option value="' + c.id + '">' + ABPT.esc(c.full_name) + ' (' + ABPT.esc(c.assigned_sales_name || 'Unassigned') + ')</option>').join('');
    const curOwner = ABPT.getQuery().get('owner') || '';
    if (curOwner) document.getElementById('leadOwnerFilter').value = curOwner;
  }

  async function changeStage(id, nextStage) {
    await ABPT.api('/api/crm', { method: 'POST', body: { action: 'lead_stage', id, stage: nextStage } });
    ABPT.toast('Moved to ' + nextStage);
    loadLeads();
  }

  async function applyBulk(type) {
    const body = type === 'stage'
      ? { action: 'lead_bulk_update', ids: selectedIds, stage: document.getElementById('bulkStageSel').value }
      : { action: 'lead_bulk_update', ids: selectedIds, assigned_sales_id: document.getElementById('bulkOwnerSel').value };
    const d = await ABPT.api('/api/crm', { method: 'POST', body });
    if (d.ok) {
      ABPT.toast('Updated ' + d.updated + ' leads');
      document.getElementById('bulkStageSel').value = '';
      document.getElementById('bulkOwnerSel').value = '';
      loadLeads();
    }
  }

  async function submitNewLead(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/crm', {
      method: 'POST',
      body: {
        action: 'lead_save',
        title: document.getElementById('nlTitle').value,
        customer_po_no: document.getElementById('nlPo').value,
        item_name: document.getElementById('nlItemName').value,
        item_desc: document.getElementById('nlItemDesc').value,
        expected_date: document.getElementById('nlExpDate').value,
        order_qty: document.getElementById('nlOrderQty').value,
        delivery_qty: document.getElementById('nlDelivQty').value,
        lead_quality: document.getElementById('nlQual').value,
        stage: document.getElementById('nlStage').value,
        account_id: document.getElementById('nlAccount').value,
        contact_id: document.getElementById('nlContact').value,
        assigned_sales_id: document.getElementById('nlOwner').value,
        lead_source: document.getElementById('nlSource').value,
        expected_value: document.getElementById('nlVal').value,
        next_followup_date: document.getElementById('nlFollowup').value,
        notes: document.getElementById('nlNotes').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Error saving lead');
    ABPT.toast('Created ' + d.caseno);
    closeModal('newLeadModal');
    e.target.reset();
    loadLeads();
  }

  async function submitFollowup(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/crm', {
      method: 'POST',
      body: {
        action: 'lead_activity_add',
        lead_id: curFollowLeadId,
        activity_type: document.getElementById('fuType').value,
        next_followup_date: document.getElementById('fuDate').value,
        summary: document.getElementById('fuSummary').value,
        notes: document.getElementById('fuNotes').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Failed');
    ABPT.toast('Follow-up saved!');
    closeModal('followupModal');
    e.target.reset();
    loadLeads();
  }

  async function submitCsvImport() {
    const lines = document.getElementById('csvLeadsTxt').value.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    if (lines.length < 2) return ABPT.toast('Paste header + at least 1 lead row.');
    const headers = lines[0].split(',').map((h) => h.trim().toLowerCase());
    const rows = lines.slice(1).map((ln) => {
      const vals = ln.split(',').map((v) => v.trim());
      const o = {};
      headers.forEach((h, i) => { o[h] = vals[i] || ''; });
      return o;
    });
    const d = await ABPT.api('/api/crm', { method: 'POST', body: { action: 'lead_bulk_import', rows } });
    if (d.ok) {
      ABPT.toast('Imported ' + d.created + ' leads!');
      closeModal('importLeadModal');
      document.getElementById('csvLeadsTxt').value = '';
      loadLeads();
    }
  }

  let searchTimer = null;
  document.getElementById('leadSearchInput').addEventListener('input', function () {
    clearTimeout(searchTimer);
    const val = this.value;
    searchTimer = setTimeout(() => setFilter({ q: val, page: 1 }), 260);
  });

  if (ABPT.getQuery().get('action') === 'new') openModal('newLeadModal');
  window.ABPT_PAGE_REFRESH = loadLeads;
  loadMeta().then(loadLeads);
</script>
<?php
render_shell_end($ctx);
