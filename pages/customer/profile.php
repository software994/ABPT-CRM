<?php
declare(strict_types=1);

require_once __DIR__ . '/components/layout.php';

$ctx = require_customer_page();
render_customer_start($ctx, 'profile', 'My Profile');
?>
<script>
  ABPT.api('/api/customer/profile', { silent: true }).then((d) => {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load profile');
    const c = d.customer || {};
    const sessions = d.sessions || [];
    const logs = d.auditLogs || [];

    const sessRows = sessions.map((s) => '<tr>'
      + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDateTime(s.login_at)) + '</td>'
      + '<td style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDateTime(s.last_seen_at)) + '</td>'
      + '<td><code>' + ABPT.esc(s.ip_address) + '</code></td>'
      + '<td><span class="jstatus-pill ' + (Number(s.is_active) ? 'pill-cyan' : 'pill-gray') + '">' + (Number(s.is_active) ? 'Active' : 'Ended') + '</span></td></tr>').join('');

    const logRows = logs.map((l) => '<tr>'
      + '<td class="text-muted" style="white-space:nowrap;">' + ABPT.esc(ABPT.fmtDateTime(l.created_at)) + '</td>'
      + '<td><span class="jstatus-pill pill-info">' + ABPT.esc(l.module) + '</span></td>'
      + '<td>' + ABPT.esc(l.action) + '</td>'
      + '<td class="text-muted">' + ABPT.esc(l.desc || '-') + '</td>'
      + '<td><code>' + ABPT.esc(l.ip_address) + '</code></td></tr>').join('');

    document.getElementById('custMainBody').innerHTML =
      '<div class="grid-2 mb-12">'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Organization Profile</h3><span class="jstatus-pill pill-cyan">' + ABPT.esc(c.user_status || 'active') + '</span></div>'
        + '<div class="card-body">'
          + '<div class="abpt-profile-row"><span class="text-muted">Company Name</span><strong>' + ABPT.esc(c.acct_name || CUST_ACCT_NAME) + '</strong></div>'
          + '<div class="abpt-profile-row"><span class="text-muted">Customer Code</span><code>' + ABPT.esc(c.acct_code || '-') + '</code></div>'
          + '<div class="abpt-profile-row"><span class="text-muted">Member Since</span><strong>' + ABPT.esc(ABPT.fmtDate(c.created_at)) + '</strong></div>'
        + '</div></div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">User Login &amp; Preferences</h3></div>'
        + '<div class="card-body">'
          + '<div class="abpt-profile-row"><span class="text-muted">Username</span><code>' + ABPT.esc(c.user_name || '-') + '</code></div>'
          + '<div class="abpt-profile-row"><span class="text-muted">Role</span><span class="jstatus-pill pill-info">' + ABPT.esc(c.role || 'customer') + '</span></div>'
          + '<div class="abpt-profile-row"><span class="text-muted">Navigation Layout</span><strong>' + (CUST_LAYOUT === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header') + '</strong></div>'
          + '<div class="flex gap-8 flex-wrap mt-8">'
            + '<button type="button" class="jblue-outline-button" onclick="ABPT.toggleLayout(CUST_LAYOUT)">Switch to ' + (CUST_LAYOUT === 'vertical' ? 'Horizontal Header' : 'Vertical Sidebar') + '</button>'
            + '<button type="button" class="jblue-button" onclick="ABPT.logout()">Sign Out</button>'
          + '</div>'
        + '</div></div>'
      + '</div>'
      + '<div class="grid-2">'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Customer Sessions</h3><span class="jstatus-pill pill-info">' + sessions.length + ' Recorded</span></div>'
        + '<div class="table-wrap" style="box-shadow:none;max-height:300px;overflow-y:auto;"><table class="crm-table"><thead><tr><th>Login Time</th><th>Last Seen</th><th>IP Address</th><th>Status</th></tr></thead><tbody>'
        + (sessRows || '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:18px;">No sessions logged yet.</td></tr>')
        + '</tbody></table></div></div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Customer Audit Log</h3><span class="jstatus-pill pill-navy">' + logs.length + ' Events</span></div>'
        + '<div class="table-wrap" style="box-shadow:none;max-height:300px;overflow-y:auto;"><table class="crm-table"><thead><tr><th>Date &amp; Time</th><th>Module</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>'
        + (logRows || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:18px;">No audit events recorded yet.</td></tr>')
        + '</tbody></table></div></div>'
      + '</div>';
  });
</script>
<?php render_customer_end($ctx); ?>
