<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
$org = $ctx['org'];
render_shell_start($ctx, '/team', 'Staff, Roles & Sessions');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Staff, Roles &amp; Sessions</h1>
    <span class="page-count-pill">Code: <?= e($org['org_code'] ?? '') ?></span>
  </div>
  <button type="button" class="jblue-button" onclick="document.getElementById('newStaffModal').style.display='flex'"><?= icon_svg('plus', 13) ?> Add Staff</button>
</div>

<div id="teamTabsBar" class="view-tabs-bar">
  <button type="button" class="view-tab" data-tab="staff" onclick="setTeamTab('staff')">Staff Directory (0)</button>
  <button type="button" class="view-tab" data-tab="rbac" onclick="setTeamTab('rbac')">Roles &amp; Permissions Matrix (7 Roles)</button>
  <button type="button" class="view-tab" data-tab="sessions" onclick="setTeamTab('sessions')">Sessions (0)</button>
</div>

<div class="page-body">
  <div id="teamBody"></div>
</div>

<div id="newStaffModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Add Staff Member</h3><button type="button" class="modal-close" onclick="document.getElementById('newStaffModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveStaff(event)">
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Full Name *</label><input id="nsName" class="form-input" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Work Email *</label><input id="nsEmail" type="email" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Role</label><select id="nsRole" class="form-select"></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Phone</label><input id="nsPhone" class="form-input" /></div>
          <div class="form-group"><label class="form-label">Temp Password</label><input id="nsPass" class="form-input" placeholder="Demo@123" /></div>
        </div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Create Staff</button></div>
    </form>
  </div>
</div>

<script>
  let teamData = { staff: [], roles: [], sessions: [] };

  function setTeamTab(t) {
    ABPT.replaceQuery({ tab: t }, '/team');
    renderTeamTab();
  }

  function renderTeamTab() {
    const tab = ABPT.getQuery().get('tab') || 'staff';
    document.querySelectorAll('#teamTabsBar .view-tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tab);
      if (b.dataset.tab === 'staff') b.textContent = 'Staff Directory (' + teamData.staff.length + ')';
      if (b.dataset.tab === 'sessions') b.textContent = 'Sessions (' + teamData.sessions.length + ')';
    });

    const el = document.getElementById('teamBody');
    if (tab === 'staff') {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Code</th><th>Full Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Setup</th></tr></thead><tbody>' +
        teamData.staff.map((s) => '<tr><td><code>' + ABPT.esc(s.emp_code) + '</code></td><td class="fw-700">' + ABPT.esc(s.full_name) + '</td><td>' + ABPT.esc(s.email) + '</td><td>' + ABPT.esc(s.phone || '-') + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(s.role_name) + '</span></td><td>' + (Number(s.onboarding_done) ? '<span class="jstatus-pill pill-cyan">Done</span>' : '<span class="jstatus-pill pill-amber">Pending</span>') + '</td></tr>').join('') +
        '</tbody></table></div>';
    } else if (tab === 'rbac') {
      const fields = ['can_view', 'can_create', 'can_edit', 'can_approve', 'can_delete'];
      el.innerHTML = teamData.roles.map((r) => (
        '<div class="card mb-12">' +
          '<div class="card-header"><div><h3 class="card-title">' + ABPT.esc(r.role_name) + '</h3><div class="fs-11 text-muted">' + ABPT.esc(r.description) + '</div></div><span class="jstatus-pill pill-navy">' + ABPT.esc(r.role_key) + '</span></div>' +
          '<table class="crm-table"><thead><tr><th>Module</th><th>View</th><th>Create</th><th>Edit</th><th>Approve</th><th>Delete</th></tr></thead><tbody>' +
          (r.permissions || []).map((p) => (
            '<tr><td class="fw-600">' + ABPT.esc(p.module_key) + '</td>' +
            fields.map((f) => '<td><input type="checkbox"' + (Number(p[f]) ? ' checked' : '') + ' onchange="togglePerm(' + p.id + ', \'' + f + '\')" /></td>').join('') +
            '</tr>'
          )).join('') +
          '</tbody></table>' +
        '</div>'
      )).join('');
    } else {
      el.innerHTML = '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Staff</th><th>Role</th><th>IP</th><th>Login Time</th><th>Last Seen</th><th>Status</th><th>Action</th></tr></thead><tbody>' +
        teamData.sessions.map((ss) => (
          '<tr><td class="fw-600">' + ABPT.esc(ss.full_name) + ' (' + ABPT.esc(ss.emp_code) + ')</td><td>' + ABPT.esc(ss.role_name) + '</td><td><code>' + ABPT.esc(ss.ip_address) + '</code></td><td class="fs-11">' + ABPT.esc(ss.login_at) + '</td><td class="fs-11">' + ABPT.esc(ss.last_seen_at) + '</td><td>' + (Number(ss.is_active) ? '<span class="jstatus-pill pill-cyan">Active</span>' : '<span class="jstatus-pill pill-gray">Ended</span>') + '</td><td>' + (Number(ss.is_active) ? '<button type="button" class="btn-danger" onclick="revokeSession(' + ss.id + ')">Revoke</button>' : '—') + '</td></tr>'
        )).join('') +
        '</tbody></table></div>';
    }
  }

  async function loadTeam() {
    const d = await ABPT.api('/api/admin?resource=team');
    if (!d.ok) return;
    teamData = d;
    const sel = document.getElementById('nsRole');
    const prev = sel.value;
    sel.innerHTML = (d.roles || []).map((r) => '<option value="' + r.id + '">' + ABPT.esc(r.role_name) + '</option>').join('');
    if (prev) sel.value = prev;
    else if (d.roles?.[4]?.id) sel.value = String(d.roles[4].id);
    renderTeamTab();
  }

  async function saveStaff(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/admin', {
      method: 'POST',
      body: {
        action: 'staff_save',
        full_name: document.getElementById('nsName').value,
        email: document.getElementById('nsEmail').value,
        role_id: document.getElementById('nsRole').value,
        phone: document.getElementById('nsPhone').value,
        password: document.getElementById('nsPass').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Failed');
    ABPT.toast('Staff member ' + d.emp_code + ' added!');
    document.getElementById('newStaffModal').style.display = 'none';
    e.target.reset();
    loadTeam();
  }

  async function togglePerm(permId, field) {
    await ABPT.api('/api/admin', { method: 'POST', body: { action: 'permission_toggle', perm_id: permId, field } });
    ABPT.toast('Permission updated!');
    loadTeam();
  }

  async function revokeSession(sid) {
    await ABPT.api('/api/admin', { method: 'POST', body: { action: 'session_revoke', session_id: sid } });
    ABPT.toast('Session revoked.');
    loadTeam();
  }

  window.ABPT_PAGE_REFRESH = loadTeam;
  loadTeam();
</script>
<?php
render_shell_end($ctx);
