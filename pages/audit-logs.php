<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
render_shell_start($ctx, '/audit-logs', 'System Audit Logs');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">System Audit Logs</h1>
    <span id="auditCountPill" class="page-count-pill">0 Events</span>
  </div>
  <select id="auditModFilter" class="filter-select" onchange="ABPT.replaceQuery({module:this.value}, '/audit-logs'); loadAudit();">
    <option value="">All Modules</option>
    <option>Auth</option><option>Onboarding</option><option>Tutorial</option><option>CRM</option>
    <option>Quotes</option><option>Items</option><option>Invoices</option><option>Support</option>
    <option>CustomerPortal</option><option>Admin</option><option>RBAC</option><option>Security</option>
    <option>Settings</option><option>Connectivity</option>
  </select>
</div>

<div class="page-body">
  <div class="table-wrap">
    <table class="crm-table">
      <thead><tr><th>Time</th><th>Staff</th><th>Module</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
      <tbody id="auditBody"></tbody>
    </table>
  </div>
</div>

<script>
  async function loadAudit() {
    const sp = ABPT.getQuery();
    const mod = sp.get('module') || '';
    const page = Math.max(1, Number(sp.get('page') || 1));
    document.getElementById('auditModFilter').value = mod;
    const qs = new URLSearchParams({ resource: 'audit', page: String(page) });
    if (mod) qs.set('module', mod);
    const d = await ABPT.api('/api/admin?' + qs.toString());
    if (!d.ok) return;
    document.getElementById('auditCountPill').textContent = (d.total || 0) + ' Events';
    const logs = d.logs || [];
    document.getElementById('auditBody').innerHTML = logs.length ? logs.map((l) => (
      '<tr>' +
        '<td class="fs-11 text-muted">' + ABPT.esc(l.created_at) + '</td>' +
        '<td class="fw-600">' + ABPT.esc(l.staff_name) + '</td>' +
        '<td><span class="jstatus-pill pill-info">' + ABPT.esc(l.module) + '</span></td>' +
        '<td class="fw-600">' + ABPT.esc(l.action) + '</td>' +
        '<td><code>' + ABPT.esc(((l.entity_type || '') + ' ' + (l.entity_id || '')).trim() || '-') + '</code></td>' +
        '<td class="text-muted">' + ABPT.esc(l.details ?? l.desc ?? '') + '</td>' +
        '<td class="fs-11"><code>' + ABPT.esc(l.ip_address) + '</code></td>' +
      '</tr>'
    )).join('') : '<tr><td colspan="7" class="text-muted" style="text-align:center;padding:28px;">No logs yet.</td></tr>';
  }

  window.ABPT_PAGE_REFRESH = loadAudit;
  loadAudit();
</script>
<?php
render_shell_end($ctx);
