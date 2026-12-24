<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
$user = $ctx['user'];
$org = $ctx['org'];
$sec = (string)($_GET['section'] ?? 'appearance');

render_shell_start($ctx, '/settings', 'Preferences & Module Settings');
?>
<div class="page-header">
  <div class="flex-center"><h1 class="page-title">Preferences &amp; Module Settings</h1></div>
  <button id="saveSettingsBtn" type="button" class="jblue-button" style="display:<?= $sec !== 'appearance' ? 'inline-flex' : 'none' ?>;" onclick="saveOrgAndModules()">Save Settings</button>
</div>

<div class="ev-split-shell">
  <aside id="settingsNav" class="ev-split-sidebar">
    <?php
    $navs = [
        'appearance' => 'Theme, Font & Header Layout',
        'org' => 'Company & Profile',
        'crm' => 'CRM & Leads',
        'quotes' => 'Quotations',
        'items' => 'Item Master',
        'security' => 'Security & Audit',
    ];
    foreach ($navs as $k => $lbl):
    ?>
      <button type="button" class="ev-split-nav-item <?= $sec === $k ? 'active' : '' ?>" data-sec="<?= e($k) ?>" onclick="switchSettingsSec('<?= e($k) ?>')">
        <span><?= e($lbl) ?></span><span>&rsaquo;</span>
      </button>
    <?php endforeach; ?>
  </aside>

  <section id="settingsMain" class="ev-split-main"></section>
</div>

<script>
  const PALETTES = <?= json_encode(COLOR_PALETTES) ?>;
  const FONT_SCALES = <?= json_encode(FONT_SCALES) ?>;
  const NAV_LABELS = <?= json_encode($navs) ?>;
  let curUser = <?= json_encode($user) ?>;
  let settingsRows = [];
  let orgForm = {
    company_name: <?= json_encode($org['company_name'] ?? '') ?>,
    gstin: <?= json_encode($org['gstin'] ?? '') ?>,
    financial_year: <?= json_encode($org['financial_year'] ?? '2026-2027') ?>,
    currency: <?= json_encode($org['currency'] ?? 'INR') ?>,
    warehouse_name: <?= json_encode($org['warehouse_name'] ?? 'Main Warehouse') ?>,
  };

  function switchSettingsSec(sec) {
    ABPT.replaceQuery({ section: sec }, '/settings');
    renderSettingsSection();
  }

  async function setPref(prefs, msg) {
    const updated = await ABPT.updatePreferences(prefs);
    if (updated) curUser = updated;
    ABPT.toast(msg);
    renderSettingsSection();
  }

  async function applyCustomColors() {
    await setPref({
      theme_key: 'custom',
      custom_primary: document.getElementById('cpPrimary').value,
      custom_accent: document.getElementById('cpAccent').value,
      custom_sidebar: document.getElementById('cpSidebar').value,
    }, 'Custom color palette applied!');
  }

  function renderSettingsSection() {
    const sec = ABPT.getQuery().get('section') || 'appearance';
    document.getElementById('saveSettingsBtn').style.display = sec !== 'appearance' ? 'inline-flex' : 'none';
    document.querySelectorAll('#settingsNav .ev-split-nav-item').forEach((b) => b.classList.toggle('active', b.dataset.sec === sec));

    const el = document.getElementById('settingsMain');
    if (sec === 'appearance') {
      const hl = curUser.header_layout || 'horizontal';
      const layoutCards = [
        { id: 'horizontal', title: 'Horizontal Top Header', desc: 'Classic eVitalRx single top navigation bar with hover dropdowns' },
        { id: 'vertical', title: 'Vertical Left Sidebar', desc: 'Persistent left navigation rail with compact top utility bar' },
      ].map((opt) => (
        '<button type="button" onclick="setPref({header_layout:\'' + opt.id + '\'}, \'Switched to ' + opt.title + '\').then(()=>window.location.reload())" class="card card-body" style="flex:1 1 240px;text-align:left;cursor:pointer;border:' + (hl === opt.id ? '2px solid var(--ev-sky-500)' : '1px solid var(--ev-border)') + ';background:' + (hl === opt.id ? '#f0f9ff' : '#fff') + ';">' +
          '<div class="fw-700 text-teal">' + opt.title + '</div>' +
          '<div class="fs-11 text-muted mt-4">' + opt.desc + '</div>' +
        '</button>'
      )).join('');

      const palCards = Object.entries(PALETTES).map(([key, pal]) => (
        '<button type="button" onclick="setPref({theme_key:\'' + key + '\'}, \'Applied ' + pal.name + '\')" class="card card-body" style="cursor:pointer;min-width:145px;text-align:left;border:' + (curUser.theme_key === key ? '2px solid ' + pal.accent : '1px solid var(--ev-border)') + ';">' +
          '<div class="flex gap-6 mb-4">' +
            '<span style="width:16px;height:16px;border-radius:3px;background:' + pal.primary + ';display:inline-block;"></span>' +
            '<span style="width:16px;height:16px;border-radius:3px;background:' + pal.accent + ';display:inline-block;"></span>' +
            '<span style="width:16px;height:16px;border-radius:3px;background:' + pal.sidebar + ';display:inline-block;"></span>' +
          '</div>' +
          '<div class="fw-700 fs-12">' + ABPT.esc(pal.name) + '</div>' +
        '</button>'
      )).join('');

      const fontBtns = Object.entries(FONT_SCALES).map(([k, f]) => (
        '<button type="button" class="' + (curUser.font_scale === k ? 'jblue-button' : 'jblue-outline-button') + '" onclick="setPref({font_scale:\'' + k + '\'}, \'Font scale: ' + ABPT.esc(f.label) + '\')">' + ABPT.esc(f.label) + '</button>'
      )).join('');

      const viewBtns = [
        { id: 'accordion', label: 'Chevron Expand' },
        { id: 'compact', label: 'Small Table' },
        { id: 'grid', label: 'Grid' },
        { id: 'kanban', label: 'Kanban' },
      ].map((v) => (
        '<button type="button" class="' + (curUser.leads_view_pref === v.id ? 'jblue-button' : 'jblue-outline-button') + '" onclick="setPref({leads_view_pref:\'' + v.id + '\'}, \'Default view: ' + v.label + '\')">' + v.label + '</button>'
      )).join('');

      el.innerHTML =
        '<div>' +
          '<h2 style="margin:0 0 4px;font-size:16px;color:var(--ev-blue-700);">Personal Appearance &amp; Navigation Layout</h2>' +
          '<p class="fs-12 text-muted mb-16">Saved individually per user profile (' + ABPT.esc(curUser.full_name) + '). Changes apply instantly.</p>' +
          '<div class="card mb-12"><div class="card-header"><h3 class="card-title">1. Navigation Header Style (Horizontal vs Vertical)</h3></div><div class="card-body flex gap-12 flex-wrap">' + layoutCards + '</div></div>' +
          '<div class="card mb-12"><div class="card-header"><h3 class="card-title">2. Color Palette</h3></div><div class="card-body">' +
            '<div class="flex gap-8 flex-wrap mb-12">' + palCards + '</div>' +
            '<div class="fs-12 fw-700 text-teal mb-8">Or Choose Custom Brand Colors:</div>' +
            '<div class="flex gap-12 flex-wrap flex-center">' +
              '<label class="fs-11 fw-600">Header/Primary <input id="cpPrimary" type="color" value="' + ABPT.esc(curUser.custom_primary || '#044c9d') + '" /></label>' +
              '<label class="fs-11 fw-600">Accent/Buttons <input id="cpAccent" type="color" value="' + ABPT.esc(curUser.custom_accent || '#0ca1f6') + '" /></label>' +
              '<label class="fs-11 fw-600">Sidebar/Dark <input id="cpSidebar" type="color" value="' + ABPT.esc(curUser.custom_sidebar || '#02264e') + '" /></label>' +
              '<button type="button" class="jblue-button" onclick="applyCustomColors()">Apply Custom Palette</button>' +
            '</div>' +
          '</div></div>' +
          '<div class="grid-2">' +
            '<div class="card"><div class="card-header"><h3 class="card-title">3. Font Density</h3></div><div class="card-body flex gap-8 flex-wrap">' + fontBtns + '</div></div>' +
            '<div class="card"><div class="card-header"><h3 class="card-title">4. Default Leads Pipeline View</h3></div><div class="card-body flex gap-8 flex-wrap">' + viewBtns + '</div></div>' +
          '</div>' +
        '</div>';
    } else if (sec === 'org') {
      el.innerHTML =
        '<div>' +
          '<h2 style="margin:0 0 12px;font-size:16px;color:var(--ev-blue-700);">Company Profile</h2>' +
          '<div class="form-grid">' +
            '<div class="form-group"><label class="form-label">Company Name</label><input class="form-input" value="' + ABPT.esc(orgForm.company_name) + '" oninput="orgForm.company_name=this.value" /></div>' +
            '<div class="form-group"><label class="form-label">GSTIN / Tax ID</label><input class="form-input" value="' + ABPT.esc(orgForm.gstin) + '" oninput="orgForm.gstin=this.value" /></div>' +
            '<div class="form-group"><label class="form-label">Financial Year</label><input class="form-input" value="' + ABPT.esc(orgForm.financial_year) + '" oninput="orgForm.financial_year=this.value" /></div>' +
            '<div class="form-group"><label class="form-label">Currency</label><select class="form-select" onchange="orgForm.currency=this.value"><option' + (orgForm.currency==='INR'?' selected':'') + '>INR</option><option' + (orgForm.currency==='USD'?' selected':'') + '>USD</option><option' + (orgForm.currency==='EUR'?' selected':'') + '>EUR</option></select></div>' +
          '</div>' +
          '<div class="form-group"><label class="form-label">Primary Warehouse</label><input class="form-input" value="' + ABPT.esc(orgForm.warehouse_name) + '" oninput="orgForm.warehouse_name=this.value" /></div>' +
        '</div>';
    } else {
      const modSettings = settingsRows.filter((s) => s.module_key === sec);
      el.innerHTML =
        '<div><h2 style="margin:0 0 12px;font-size:16px;color:var(--ev-blue-700);">' + ABPT.esc(NAV_LABELS[sec] || sec) + '</h2>' +
        modSettings.map((s) => (
          '<div class="flex-between" style="padding:10px 0;border-bottom:1px solid var(--ev-border);">' +
            '<div><div class="fw-600">' + ABPT.esc(s.setting_label) + '</div><div class="fs-11 text-muted"><code>' + ABPT.esc(s.setting_key) + '</code></div></div>' +
            (s.setting_type === 'toggle'
              ? '<label class="switch"><input type="checkbox"' + (s.setting_value === '1' ? ' checked' : '') + ' onchange="updateSettingVal(' + s.id + ', this.checked?\'1\':\'0\')" /><span class="slider"></span></label>'
              : '<input class="form-input" style="width:160px;" value="' + ABPT.esc(s.setting_value) + '" oninput="updateSettingVal(' + s.id + ', this.value)" />') +
          '</div>'
        )).join('') +
        '</div>';
    }
  }

  function updateSettingVal(id, val) {
    const row = settingsRows.find((x) => Number(x.id) === Number(id));
    if (row) row.setting_value = val;
  }

  async function loadSettings() {
    const d = await ABPT.api('/api/admin?resource=settings');
    if (d.ok) {
      settingsRows = d.settings || [];
      if (d.org) {
        orgForm = {
          company_name: d.org.company_name || '',
          gstin: d.org.gstin || '',
          financial_year: d.org.financial_year || '2026-2027',
          currency: d.org.currency || 'INR',
          warehouse_name: d.org.warehouse_name || '',
        };
      }
    }
    renderSettingsSection();
  }

  async function saveOrgAndModules() {
    const d = await ABPT.api('/api/admin', {
      method: 'POST',
      body: {
        action: 'settings_save',
        org: orgForm,
        settings: settingsRows.map((s) => ({ id: s.id, value: s.setting_value })),
      },
    });
    if (d.ok) {
      ABPT.toast('Settings saved!');
    }
  }

  window.ABPT_PAGE_REFRESH = loadSettings;
  loadSettings();
</script>
<?php
render_shell_end($ctx);
