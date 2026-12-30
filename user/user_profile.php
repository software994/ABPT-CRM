<?php
/*
 * user/user_profile.php — User Profile Module Page
 * Handles both AJAX (?ajax=profile) and HTML/JS view (?page=user&subpage=user_profile).
 */

if (isset($ajax) && $ajax === 'profile') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        json_err('Method not allowed', 405);
    }
    json_ok(array(
        'customer' => $customer,
        'sessions' => db_list(
            'id, org_id, customer_id, ip_address, user_agent, is_active, login_at, last_seen_at',
            tbl_sessions,
            'customer_id = ?',
            30,
            '',
            'id DESC',
            array((int)$uid)
        ),
        'auditLogs' => db_list(
            'id, user_id, org_id, module, action, `desc`, ip_address, created_at, created_by',
            tbl_logs,
            'org_id = ? AND (user_id = ? OR LOWER(created_by) = LOWER(?))',
            60,
            '',
            'id DESC',
            array((int)$oid, (int)$uid, $custUser)
        ),
    ));
}
?>
<div class="page-header">
  <h1 class="page-title">My Profile</h1>
  <span class="fs-11 text-muted fw-600"><?php echo e($custName); ?></span>
</div>
<div id="custMainBody" class="page-body">
  <?php echo abpt_gauge_loader_html('Loading My Profile...'); ?>
</div>
<script>
  document.title = 'ABPTOne Connect — My Profile';
  ABPT.api('/index_user.php?ajax=profile', { silent: true }).then(function (d) {
    if (!d.ok) return ABPT.toast(d.error || 'Failed to load profile');
    var c = d.customer || {};
    var sessions = d.sessions || [];
    var logs = d.auditLogs || [];

    var sessRows = sessions.map(function (s) {
      return '<tr>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDateTime(s.login_at)) + '</td>'
        + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDateTime(s.last_seen_at)) + '</td>'
        + '<td><code>' + ABPT.esc(s.ip_address) + '</code></td>'
        + '<td><span class="jstatus-pill ' + (Number(s.is_active) ? 'pill-cyan' : 'pill-gray') + '">' + (Number(s.is_active) ? 'Active' : 'Ended') + '</span></td></tr>';
    }).join('');

    var logRows = logs.map(function (l) {
      return '<tr>'
        + '<td class="text-muted cell-nowrap">' + ABPT.esc(ABPT.fmtDateTime(l.created_at)) + '</td>'
        + '<td><span class="jstatus-pill pill-info">' + ABPT.esc(l.module) + '</span></td>'
        + '<td>' + ABPT.esc(l.action) + '</td>'
        + '<td class="text-muted">' + ABPT.esc(l.desc || '-') + '</td>'
        + '<td><code>' + ABPT.esc(l.ip_address) + '</code></td></tr>';
    }).join('');

    document.getElementById('custMainBody').innerHTML =
      '<div class="grid-2 mb-12">'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Organization Profile</h3><span class="jstatus-pill pill-cyan">' + ABPT.esc(c.user_status || 'active') + '</span></div>'
        + '<div class="card-body">'
          + '<div class="abpt-profile-row"><span class="text-muted">Company Name</span><strong>' + ABPT.esc(c.account_name || CUST_ACCT_NAME) + '</strong></div>'
          + '<div class="abpt-profile-row"><span class="text-muted">Customer Code</span><code>' + ABPT.esc(c.user_name || '-') + '</code></div>'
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
        + '<div class="table-wrap table-card-wrap table-scroll-md"><table class="crm-table"><thead><tr><th>Login Time</th><th>Last Seen</th><th>IP Address</th><th>Status</th></tr></thead><tbody>'
        + (sessRows || '<tr><td colspan="4" class="text-muted table-empty-sm">No sessions logged yet.</td></tr>')
        + '</tbody></table></div></div>'
        + '<div class="card"><div class="card-header"><h3 class="card-title">Customer Audit Log</h3><span class="jstatus-pill pill-navy">' + logs.length + ' Events</span></div>'
        + '<div class="table-wrap table-card-wrap table-scroll-md"><table class="crm-table"><thead><tr><th>Date &amp; Time</th><th>Module</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>'
        + (logRows || '<tr><td colspan="5" class="text-muted table-empty-sm">No audit events recorded yet.</td></tr>')
        + '</tbody></table></div></div>'
      + '</div>';
  });
</script>
