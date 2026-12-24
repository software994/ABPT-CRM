<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
render_shell_start($ctx, '/accounts', 'Accounts');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Customer Accounts</h1>
    <span id="acctsCountPill" class="page-count-pill">0 Accounts</span>
  </div>
  <button type="button" class="jblue-button" onclick="document.getElementById('newAcctModal').style.display='flex'"><?= icon_svg('plus', 13) ?> New Account</button>
</div>
<div class="toolbar">
  <div class="search-box">
    <?= icon_svg('search', 13) ?>
    <input id="acctSearchInput" placeholder="Search company, GSTIN, city..." />
  </div>
</div>
<div class="page-body">
  <div class="table-wrap">
    <table class="crm-table">
      <thead><tr><th>Code</th><th>Account Name</th><th>Industry</th><th>GSTIN</th><th>City</th><th>Leads</th><th>Credit Limit</th><th>Owner</th></tr></thead>
      <tbody id="acctsBody"></tbody>
    </table>
  </div>
</div>

<div id="newAcctModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Create Customer Account</h3><button type="button" class="modal-close" onclick="document.getElementById('newAcctModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveAccount(event)">
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Account Name *</label><input id="naName" class="form-input" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Industry</label><input id="naInd" class="form-input" /></div>
          <div class="form-group"><label class="form-label">GSTIN</label><input id="naGstin" class="form-input" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">City</label><input id="naCity" class="form-input" /></div>
          <div class="form-group"><label class="form-label">Credit Limit</label><input id="naCredit" type="number" class="form-input" value="500000" /></div>
        </div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Account</button></div>
    </form>
  </div>
</div>

<script>
  async function loadAccounts() {
    const q = ABPT.getQuery().get('q') || '';
    document.getElementById('acctSearchInput').value = q;
    const qs = new URLSearchParams({ resource: 'accounts' });
    if (q) qs.set('q', q);
    const d = await ABPT.api('/api/crm?' + qs.toString());
    if (!d.ok) return;
    document.getElementById('acctsCountPill').textContent = (d.total || 0) + ' Accounts';
    const rows = d.accounts || [];
    document.getElementById('acctsBody').innerHTML = rows.length ? rows.map((a) => (
      '<tr>' +
        '<td><code>' + ABPT.esc(a.acct_code) + '</code></td>' +
        '<td class="fw-700 text-teal">' + ABPT.esc(a.acct_name) + '</td>' +
        '<td>' + ABPT.esc(a.industry || '-') + '</td>' +
        '<td><code>' + ABPT.esc(a.gstin || '-') + '</code></td>' +
        '<td>' + ABPT.esc(a.city || '-') + '</td>' +
        '<td><span class="jstatus-pill pill-info">' + (a.leads_count || 0) + '</span></td>' +
        '<td class="fw-600">' + ABPT.inr(a.credit_limit) + '</td>' +
        '<td>' + ABPT.esc(a.owner_name || '-') + '</td>' +
      '</tr>'
    )).join('') : '<tr><td colspan="8" class="text-muted" style="text-align:center;padding:28px;">No accounts yet.</td></tr>';
  }

  async function saveAccount(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/crm', {
      method: 'POST',
      body: {
        action: 'account_save',
        acct_name: document.getElementById('naName').value,
        industry: document.getElementById('naInd').value,
        gstin: document.getElementById('naGstin').value,
        city: document.getElementById('naCity').value,
        credit_limit: document.getElementById('naCredit').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Failed');
    ABPT.toast('Account ' + d.acct_code + ' created!');
    document.getElementById('newAcctModal').style.display = 'none';
    e.target.reset();
    document.getElementById('naCredit').value = '500000';
    loadAccounts();
  }

  let acctTimer = null;
  document.getElementById('acctSearchInput').addEventListener('input', function () {
    clearTimeout(acctTimer);
    const val = this.value;
    acctTimer = setTimeout(() => { ABPT.replaceQuery({ q: val }, '/accounts'); loadAccounts(); }, 250);
  });

  window.ABPT_PAGE_REFRESH = loadAccounts;
  loadAccounts();
</script>
<?php
render_shell_end($ctx);
