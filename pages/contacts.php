<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
$user = $ctx['user'];
render_shell_start($ctx, '/contacts', 'Contacts');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Contacts &amp; Salesperson Routing</h1>
    <span id="contactsCountPill" class="page-count-pill">0 Contacts</span>
  </div>
  <button type="button" class="jblue-button" onclick="document.getElementById('newContactModal').style.display='flex'"><?= icon_svg('plus', 13) ?> Assign Contact</button>
</div>
<div class="toolbar">
  <div class="flex-center">
    <div class="search-box">
      <?= icon_svg('search', 13) ?>
      <input id="contactSearchInput" placeholder="Search contact, email, account..." />
    </div>
    <select id="contactSalesFilter" class="filter-select" onchange="ABPT.replaceQuery({sales_id:this.value}, '/contacts'); loadContacts();">
      <option value="">All Salespersons</option>
    </select>
  </div>
</div>
<div class="page-body">
  <div class="table-wrap">
    <table class="crm-table">
      <thead><tr><th>Name</th><th>Designation</th><th>Account</th><th>Assigned Salesperson</th><th>Email</th><th>Phone</th></tr></thead>
      <tbody id="contactsBody"></tbody>
    </table>
  </div>
</div>

<div id="newContactModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Create Contact &amp; Assign Salesperson</h3><button type="button" class="modal-close" onclick="document.getElementById('newContactModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveContact(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Account</label><select id="ncAcct" class="form-select"><option value="">-- Select Account --</option></select></div>
          <div class="form-group"><label class="form-label">Assign Salesperson *</label><select id="ncSales" class="form-select"><option value="">Me (<?= e($user['full_name']) ?>)</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Full Name *</label><input id="ncName" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Designation</label><input id="ncDesig" class="form-input" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Email</label><input id="ncEmail" type="email" class="form-input" /></div>
          <div class="form-group"><label class="form-label">Phone</label><input id="ncPhone" class="form-input" /></div>
        </div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Contact</button></div>
    </form>
  </div>
</div>

<script>
  const ME_NAME = <?= json_encode($user['full_name']) ?>;

  async function loadContactMeta() {
    const d = await ABPT.api('/api/crm?resource=meta');
    if (!d.ok) return;
    document.getElementById('ncAcct').innerHTML = '<option value="">-- Select Account --</option>' + (d.accounts || []).map((a) => '<option value="' + a.id + '">' + ABPT.esc(a.acct_name) + '</option>').join('');
    document.getElementById('ncSales').innerHTML = '<option value="">Me (' + ABPT.esc(ME_NAME) + ')</option>' + (d.salesStaff || []).map((s) => '<option value="' + s.id + '">' + ABPT.esc(s.full_name) + ' (' + ABPT.esc(s.role_name) + ')</option>').join('');
    document.getElementById('contactSalesFilter').innerHTML = '<option value="">All Salespersons</option>' + (d.salesStaff || []).map((s) => '<option value="' + s.id + '">' + ABPT.esc(s.full_name) + '</option>').join('');
    const sf = ABPT.getQuery().get('sales_id') || '';
    if (sf) document.getElementById('contactSalesFilter').value = sf;
  }

  async function loadContacts() {
    const sp = ABPT.getQuery();
    const q = sp.get('q') || '';
    const salesId = sp.get('sales_id') || '';
    document.getElementById('contactSearchInput').value = q;
    const qs = new URLSearchParams({ resource: 'contacts' });
    if (q) qs.set('q', q);
    if (salesId) qs.set('sales_id', salesId);
    const d = await ABPT.api('/api/crm?' + qs.toString());
    if (!d.ok) return;
    document.getElementById('contactsCountPill').textContent = (d.total || 0) + ' Contacts';
    const rows = d.contacts || [];
    document.getElementById('contactsBody').innerHTML = rows.length ? rows.map((c) => (
      '<tr>' +
        '<td class="fw-700">' + ABPT.esc(c.full_name) + '</td>' +
        '<td>' + ABPT.esc(c.designation || '-') + '</td>' +
        '<td class="text-teal fw-600">' + ABPT.esc(c.acct_name || '-') + '</td>' +
        '<td><span class="jstatus-pill pill-navy">' + ABPT.esc(c.assigned_sales_name || 'Unassigned') + '</span></td>' +
        '<td>' + ABPT.esc(c.email || '-') + '</td>' +
        '<td>' + ABPT.esc(c.phone || '-') + '</td>' +
      '</tr>'
    )).join('') : '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:28px;">No contacts yet.</td></tr>';
  }

  async function saveContact(e) {
    e.preventDefault();
    const d = await ABPT.api('/api/crm', {
      method: 'POST',
      body: {
        action: 'contact_save',
        account_id: document.getElementById('ncAcct').value,
        assigned_sales_id: document.getElementById('ncSales').value,
        full_name: document.getElementById('ncName').value,
        designation: document.getElementById('ncDesig').value,
        email: document.getElementById('ncEmail').value,
        phone: document.getElementById('ncPhone').value,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Failed');
    ABPT.toast('Contact assigned to salesperson!');
    document.getElementById('newContactModal').style.display = 'none';
    e.target.reset();
    loadContacts();
  }

  let cTimer = null;
  document.getElementById('contactSearchInput').addEventListener('input', function () {
    clearTimeout(cTimer);
    const val = this.value;
    cTimer = setTimeout(() => { ABPT.replaceQuery({ q: val }, '/contacts'); loadContacts(); }, 250);
  });

  window.ABPT_PAGE_REFRESH = loadContacts;
  loadContactMeta().then(loadContacts);
</script>
<?php
render_shell_end($ctx);
