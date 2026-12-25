<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = get_auth_context();
if (empty($ctx['user'])) {
    header('Location: ' . app_url('/login'));
    exit;
}
if (!empty($ctx['user']['onboarding_done'])) {
    header('Location: ' . app_url('/dashboard'));
    exit;
}

$user = $ctx['user'];
$org = $ctx['org'];
$step = max(1, min(4, (int)($_GET['step'] ?? 1)));

render_html_head('Workspace Setup — ABPTOne Connect', $user);
?>
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:#f5f6f8;">
  <div class="modal-card" style="width:640px;">
    <div class="modal-head" style="height:54px;">
      <?= brand_logo_html(28, 'Workspace & Item Master Setup', '', true) ?>
      <span id="obStepPill" class="jstatus-pill pill-info">Step <?= $step ?> of 4</span>
    </div>
    <div class="modal-body" style="padding:20px;">
      <!-- STEP 1 -->
      <div id="obStep1" style="display:<?= $step === 1 ? 'block' : 'none' ?>;">
        <h3 style="margin:0 0 4px;color:var(--ev-blue-700);">1. Company Profile &amp; Currency</h3>
        <p class="fs-12 text-muted mb-12">Organization defaults used for Leads, Quotations &amp; Item Master.</p>
        <div class="form-group">
          <label class="form-label">Company Legal Name *</label>
          <input id="obCompany" class="form-input" value="<?= e($org['company_name'] ?? '') ?>" />
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">GSTIN / Tax ID</label><input id="obGstin" class="form-input" value="<?= e($org['gstin'] ?? '') ?>" /></div>
          <div class="form-group"><label class="form-label">Financial Year</label><select id="obFy" class="form-select"><option>2026-2027</option><option>2025-2026</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Currency</label><select id="obCurrency" class="form-select"><option value="INR">INR (₹)</option><option value="USD">USD ($)</option><option value="EUR">EUR (€)</option></select></div>
          <div class="form-group"><label class="form-label">Main Warehouse / Branch</label><input id="obWh" class="form-input" value="Main Warehouse" /></div>
        </div>
      </div>

      <!-- STEP 2 -->
      <div id="obStep2" style="display:<?= $step === 2 ? 'block' : 'none' ?>;">
        <h3 style="margin:0 0 4px;color:var(--ev-blue-700);">2. Warehouse Location Format</h3>
        <p class="fs-12 text-muted mb-12">Define your bin naming structure for Item Master &amp; Stock placement.</p>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Preset</label>
            <select id="obPreset" class="form-select" onchange="document.getElementById('obSegs').value=this.value; updateLocPreview();">
              <option value="Zone,Aisle,Rack,Bin">Zone - Aisle - Rack - Bin</option>
              <option value="Warehouse,Floor,Rack,Shelf">Warehouse - Floor - Rack - Shelf</option>
              <option value="Zone,Rack,Bin">Zone - Rack - Bin</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Separator</label>
            <select id="obSep" class="form-select" onchange="updateLocPreview()">
              <option value="-">Hyphen (-)</option>
              <option value="/">Slash (/)</option>
            </select>
          </div>
        </div>
        <div class="form-group"><label class="form-label">Custom Segments</label><input id="obSegs" class="form-input" value="Zone,Aisle,Rack,Bin" oninput="updateLocPreview()" /></div>
        <div class="card card-body" style="background:#f0f7ff;">
          <div class="fs-11 fw-700 text-muted">LIVE PREVIEW</div>
          <div id="obLocPreview" class="fw-700 text-teal mt-4">Format: Zone-Aisle-Rack-Bin &bull; Example: Z01-A02-R03-B04</div>
        </div>
      </div>

      <!-- STEP 3 -->
      <div id="obStep3" style="display:<?= $step === 3 ? 'block' : 'none' ?>;">
        <h3 style="margin:0 0 4px;color:var(--ev-blue-700);">3. Custom Item Master Columns</h3>
        <p class="fs-12 text-muted mb-12">Add custom attributes for your products/items.</p>
        <div class="flex gap-8 mb-12">
          <input id="obColInput" class="form-input" placeholder="e.g. Make, Voltage, Grade" />
          <select id="obColType" class="form-select" style="width:120px;"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option></select>
          <button type="button" class="jblue-button" onclick="addObCol()">+ Add</button>
        </div>
        <div id="obColsWrap" class="flex gap-8 flex-wrap"></div>
      </div>

      <!-- STEP 4 -->
      <div id="obStep4" style="display:<?= $step === 4 ? 'block' : 'none' ?>;">
        <h3 style="margin:0 0 6px;color:var(--ev-blue-700);">4. CRM Workspace Ready!</h3>
        <p class="fs-12 text-muted mb-12">Your workspace is initialized clean with zero dummy data.</p>
        <div class="grid-2">
          <div class="card card-body"><strong>Account &rarr; Contact &rarr; Lead</strong><div class="fs-12 text-muted mt-4">Route inquiries directly to salespersons &amp; log follow-ups.</div></div>
          <div class="card card-body"><strong>4 High-Speed Lead Views</strong><div class="fs-12 text-muted mt-4">Accordion Chevron, Compact Table, Grid, and Kanban for 1k–2k leads/mo.</div></div>
          <div class="card card-body"><strong>Role Dashboards</strong><div class="fs-12 text-muted mt-4">Every role opens a focused dashboard built for its daily tasks.</div></div>
          <div class="card card-body"><strong>Custom Themes &amp; Layouts</strong><div class="fs-12 text-muted mt-4">Switch color palette, small font &amp; horizontal/vertical header anytime.</div></div>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button id="obBackBtn" type="button" class="jblue-outline-button" onclick="goObStep(curStep - 1)" style="display:<?= $step > 1 ? 'inline-flex' : 'none' ?>;">Back</button>
      <button type="button" class="btn-ghost" onclick="finishSetup()" style="margin-left:auto;">Skip Setup</button>
      <button id="obNextBtn" type="button" class="jblue-button" onclick="curStep < 4 ? goObStep(curStep + 1) : finishSetup()">
        <?= $step === 4 ? 'Launch CRM →' : 'Continue →' ?>
      </button>
    </div>
  </div>
</div>

<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

<script>
  let curStep = <?= $step ?>;
  let customCols = [
    { col_label: 'Batch / Serial No', col_type: 'text' },
    { col_label: 'Material Grade', col_type: 'text' },
  ];

  function renderObCols() {
    document.getElementById('obColsWrap').innerHTML = customCols.map((c, idx) => (
      '<span class="jstatus-pill pill-info">' + ABPT.esc(c.col_label) + ' (' + ABPT.esc(c.col_type) + ')' +
      '<button type="button" style="background:none;border:none;color:#fff;cursor:pointer;margin-left:4px;" onclick="removeObCol(' + idx + ')">&times;</button></span>'
    )).join('');
  }
  function addObCol() {
    const inp = document.getElementById('obColInput');
    if (!inp.value.trim()) return;
    customCols.push({ col_label: inp.value.trim(), col_type: document.getElementById('obColType').value });
    inp.value = '';
    renderObCols();
  }
  function removeObCol(idx) {
    customCols.splice(idx, 1);
    renderObCols();
  }
  function updateLocPreview() {
    const segs = document.getElementById('obSegs').value.split(',').map((s) => s.trim()).filter(Boolean);
    const sep = document.getElementById('obSep').value;
    const ex = segs.map((s, i) => (s[0] || 'X').toUpperCase() + '0' + (i + 1)).join(sep);
    document.getElementById('obLocPreview').textContent = 'Format: ' + segs.join(sep) + ' • Example: ' + ex;
  }
  function goObStep(s) {
    curStep = Math.max(1, Math.min(4, s));
    for (let i = 1; i <= 4; i++) {
      document.getElementById('obStep' + i).style.display = i === curStep ? 'block' : 'none';
    }
    document.getElementById('obStepPill').textContent = 'Step ' + curStep + ' of 4';
    document.getElementById('obBackBtn').style.display = curStep > 1 ? 'inline-flex' : 'none';
    document.getElementById('obNextBtn').textContent = curStep === 4 ? 'Launch CRM →' : 'Continue →';
    ABPT.replaceQuery({ step: curStep }, '/onboarding');
  }
  async function finishSetup() {
    const segs = document.getElementById('obSegs').value.split(',').map((s) => s.trim()).filter(Boolean);
    const d = await ABPT.api('/api/auth', {
      method: 'POST',
      body: {
        action: 'save_onboarding',
        company_name: document.getElementById('obCompany').value || 'My Company',
        gstin: document.getElementById('obGstin').value,
        financial_year: document.getElementById('obFy').value,
        currency: document.getElementById('obCurrency').value,
        warehouse_name: document.getElementById('obWh').value,
        location_segments: segs,
        location_separator: document.getElementById('obSep').value,
        custom_columns: customCols,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Error saving setup');
    ABPT.toast('Company setup complete!');
    window.location.href = ABPT.url('/dashboard');
  }
  renderObCols();
  updateLocPreview();
</script>
<?php render_help_widget(false, $user['email'] ?? 'Onboarding User'); ?>
</body>
</html>
