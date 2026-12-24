<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
render_shell_start($ctx, '/followups', 'Follow-Up Queue');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Follow-Up Queue &amp; Call Log</h1>
    <span id="fuCountPill" class="page-count-pill">0 Scheduled</span>
  </div>
</div>
<div id="fuTabsBar" class="view-tabs-bar">
  <button type="button" class="view-tab" data-tab="today" onclick="setFuTab('today')">Due Today</button>
  <button type="button" class="view-tab" data-tab="overdue" onclick="setFuTab('overdue')">Overdue</button>
  <button type="button" class="view-tab" data-tab="upcoming" onclick="setFuTab('upcoming')">Upcoming</button>
  <button type="button" class="view-tab" data-tab="all" onclick="setFuTab('all')">All Open Leads</button>
  <button type="button" class="view-tab" data-tab="history" onclick="setFuTab('history')">Activity History</button>
</div>
<div class="page-body">
  <div id="fuBody"></div>
</div>

<div id="fuModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="fuModalTitle">Log Follow-Up</h3><button type="button" class="modal-close" onclick="document.getElementById('fuModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveAct(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Channel</label><select id="faType" class="form-select"><option>Call</option><option>WhatsApp</option><option>Meeting</option><option>Email</option></select></div>
          <div class="form-group"><label class="form-label">Next Follow-Up Date</label><input id="faDate" type="date" class="form-input" /></div>
        </div>
        <div class="form-group"><label class="form-label">Call Summary *</label><input id="faSummary" class="form-input" required /></div>
        <div class="form-group"><label class="form-label">Notes</label><textarea id="faNotes" class="form-textarea" rows="2"></textarea></div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Call Log</button></div>
    </form>
  </div>
</div>

<script>
  let actLeadId = null;

  function setFuTab(t) {
    ABPT.replaceQuery({ tab: t }, '/followups');
    loadFollowups();
  }

  function openCallLog(id, caseno) {
    actLeadId = id;
    document.getElementById('fuModalTitle').textContent = 'Log Follow-Up — ' + caseno;
    document.getElementById('fuModal').style.display = 'flex';
  }

  async function loadFollowups() {
    const tab = ABPT.getQuery().get('tab') || 'today';
    document.querySelectorAll('#fuTabsBar .view-tab').forEach((b) => b.classList.toggle('active', b.dataset.tab === tab));
    const d = await ABPT.api('/api/crm?resource=followups&tab=' + encodeURIComponent(tab));
    if (!d.ok) return;
    const followups = d.followups || [];
    const activities = d.activities || [];
    document.getElementById('fuCountPill').textContent = followups.length + ' Scheduled';

    const el = document.getElementById('fuBody');
    if (tab === 'history') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case</th><th>Lead</th><th>Type</th><th>Summary</th><th>Next Follow-Up</th><th>Staff</th><th>Logged At</th></tr></thead><tbody>' +
        (activities.length ? activities.map((a) => '<tr><td><code>' + ABPT.esc(a.caseno) + '</code></td><td class="fw-600">' + ABPT.esc(a.lead_title || '-') + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(a.activity_type) + '</span></td><td>' + ABPT.esc(a.summary) + '</td><td>' + ABPT.esc(a.next_followup_date || '-') + '</td><td>' + ABPT.esc(a.staff_name) + '</td><td class="fs-11 text-muted">' + ABPT.esc(a.created_at) + '</td></tr>').join('')
          : '<tr><td colspan="7" class="text-muted" style="text-align:center;padding:28px;">No activity history yet.</td></tr>') +
        '</tbody></table></div>';
    } else {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Case</th><th>Lead Name</th><th>Account / Contact</th><th>Phone</th><th>Salesperson</th><th>Due Date</th><th>Stage</th><th class="text-right">Action</th></tr></thead><tbody>' +
        (followups.length ? followups.map((f) => (
          '<tr>' +
            '<td><code>' + ABPT.esc(f.caseno) + '</code></td>' +
            '<td><a href="' + ABPT.url('/leads?q=' + encodeURIComponent(f.caseno)) + '" class="record-link">' + ABPT.esc(f.title) + '</a></td>' +
            '<td>' + ABPT.esc(f.acct_name || '-') + ' <span class="fs-11 text-muted">(' + ABPT.esc(f.contact_name || '-') + ')</span></td>' +
            '<td>' + ABPT.esc(f.contact_phone || '-') + '</td>' +
            '<td>' + ABPT.esc(f.assigned_sales_name || '-') + '</td>' +
            '<td><span class="jstatus-pill pill-amber">' + ABPT.esc(f.next_followup_date || 'Not Set') + '</span></td>' +
            '<td><span class="jstatus-pill pill-navy">' + ABPT.esc(f.stage) + '</span></td>' +
            '<td class="text-right"><button type="button" class="jblue-button btn-sm" onclick="openCallLog(' + f.id + ', ' + JSON.stringify(f.caseno) + ')">Log Call</button></td>' +
          '</tr>'
        )).join('') : '<tr><td colspan="8" class="text-muted" style="text-align:center;padding:28px;">No follow-ups in this bucket.</td></tr>') +
        '</tbody></table></div>';
    }
  }

  async function saveAct(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/crm', {
      method: 'POST',
      body: {
        action: 'lead_activity_add',
        lead_id: actLeadId,
        activity_type: document.getElementById('faType').value,
        next_followup_date: document.getElementById('faDate').value,
        summary: document.getElementById('faSummary').value,
        notes: document.getElementById('faNotes').value,
      },
    });
    if (d.ok) {
      ABPT.toast('Follow-up logged!');
      document.getElementById('fuModal').style.display = 'none';
      e.target.reset();
      loadFollowups();
    }
  }

  window.ABPT_PAGE_REFRESH = loadFollowups;
  loadFollowups();
</script>
<?php
render_shell_end($ctx);
