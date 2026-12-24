<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$dbError = null;
$hasAccounts = true;
try {
    $ctx = get_auth_context();
    if (!empty($ctx['customer'])) {
        header('Location: ' . app_url('/customer'));
        exit;
    }
    if (!empty($ctx['user'])) {
        header('Location: ' . app_url(!empty($ctx['user']['onboarding_done']) ? '/dashboard' : '/onboarding'));
        exit;
    }
    $sc = query_one('SELECT COUNT(*) AS c FROM staff');
    $hasAccounts = ((int)($sc['c'] ?? 0)) > 0;
} catch (Throwable $e) {
    $dbError = format_db_error($e);
}

$mode = (($_GET['mode'] ?? 'signin') === 'signup') ? 'signup' : 'signin';
render_html_head('Sign In — ABPT CRM', null);
?>
<div class="auth-screen">
  <div class="lrf-split">
    <div class="lrf-desc">
      <div class="lrf-desc-inner">
        <div class="mb-16">
          <?= brand_logo_html(42, 'ABPT CRM', 'Role-Based Pipeline, Quotations & Item Master', true) ?>
        </div>
        <h1 class="auth-hero-title">Fast, Role-Driven CRM Built for High-Volume Lead Teams</h1>
        <p class="auth-hero-desc">
          Route accounts and contacts to salespersons, process 1,000–2,000+ monthly leads without lag, generate instant GST quotations, and manage custom warehouse item locations.
        </p>
        <div class="lrf-highlights">
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">01</div>
            <div>
              <strong>Role-Specific Workspaces</strong>
              <span>Tailored dashboards for SuperAdmin, Admin, Director, Sales Manager, Sales Person, Quotation Maker &amp; Item Master Manager.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">02</div>
            <div>
              <strong>4 Lead Views Including Chevron Expand</strong>
              <span>Inspect leads in Chevron Accordion, Compact Table, Grid, or Kanban synced cleanly with URL query parameters.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">03</div>
            <div>
              <strong>Personalized Theme, Font &amp; Header</strong>
              <span>Every user chooses their own color palette and switches between Horizontal Topbar or Vertical Sidebar.</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="lrf-container">
      <div class="lrf-form-box">
        <div class="auth-tabs">
          <button type="button" id="tabBtnSignin" class="auth-tab <?= $mode === 'signin' ? 'active' : '' ?>" onclick="switchAuthTab('signin')">Sign In</button>
          <button type="button" id="tabBtnSignup" class="auth-tab <?= $mode === 'signup' ? 'active' : '' ?>" onclick="switchAuthTab('signup')">Create Account</button>
        </div>

        <?php if ($dbError): ?>
          <div class="auth-error mb-12" style="text-align:left;line-height:1.45;">
            <div class="fw-700">MySQL Connection Error (<?= e($dbError['code']) ?>)</div>
            <div class="fs-11 mt-4"><?= e($dbError['message']) ?></div>
            <div class="fs-11 mt-4"><?= e($dbError['hint']) ?></div>
            <div class="flex gap-8 mt-8">
              <button type="button" class="jblue-outline-button btn-sm" onclick="window.location.reload()">Retry Connection</button>
              <a href="<?= e(app_url('/api/health')) ?>" target="_blank" rel="noreferrer" class="jblue-outline-button btn-sm">Check /api/health</a>
            </div>
          </div>
        <?php endif; ?>

        <form id="signinForm" onsubmit="submitLogin(event)" style="display:<?= $mode === 'signin' ? 'block' : 'none' ?>;">
          <h2 class="auth-form-title">Welcome Back</h2>
          <p class="auth-form-sub">Sign in with your company staff credentials</p>
          <div class="form-group">
            <label class="form-label lrf-label">Work Email</label>
            <input type="email" id="loginEmail" class="lrf-input" placeholder="you@company.com" required />
          </div>
          <div class="form-group">
            <label class="form-label lrf-label">Password</label>
            <input type="password" id="loginPass" class="lrf-input" placeholder="Enter password" required />
          </div>
          <div id="loginErr" class="auth-error" style="display:none;"></div>
          <button type="submit" class="lrf-submit-btn">Sign In</button>
          <div class="lrf-notice-box mt-12">
            <div class="fw-700 fs-12 text-teal">Customer Portal Login Available</div>
            <div class="fs-11 text-muted mt-4">
              Customer Demo: <code>customer@abpt.in</code> / <code>Customer@123</code> (Invoices, Ongoing Cases, Support Tickets &amp; Balance Payments).
              <?= !$hasAccounts ? ' Or click Create Account above to register your Super Admin.' : '' ?>
            </div>
          </div>
        </form>

        <form id="signupForm" onsubmit="submitSignup(event)" style="display:<?= $mode === 'signup' ? 'block' : 'none' ?>;">
          <h2 class="auth-form-title">Create Account</h2>
          <p class="auth-form-sub">First company creator is registered as Super Admin</p>

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label lrf-label">Account Mode</label>
              <select id="suOrgMode" class="lrf-input" onchange="toggleOrgMode()">
                <option value="new">Create New Company (SuperAdmin)</option>
                <option value="join">Join Existing Company</option>
              </select>
            </div>
            <div class="form-group" id="suCompanyWrap">
              <label class="form-label lrf-label">Company Name *</label>
              <input id="suCompanyName" class="lrf-input" placeholder="A B Process Tech" required />
            </div>
            <div class="form-group" id="suOrgCodeWrap" style="display:none;">
              <label class="form-label lrf-label">Company Code *</label>
              <input id="suOrgCode" class="lrf-input" placeholder="ORG-1234" />
            </div>
          </div>

          <div class="form-group">
            <label class="form-label lrf-label">Full Name *</label>
            <input id="suFullName" class="lrf-input" placeholder="Shubham Raval" required />
          </div>

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label lrf-label">Work Email *</label>
              <input type="email" id="suEmail" class="lrf-input" placeholder="name@company.com" required />
            </div>
            <div class="form-group">
              <label class="form-label lrf-label">Mobile</label>
              <input id="suPhone" class="lrf-input" placeholder="+91 98..." />
            </div>
          </div>

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label lrf-label">Password (min 6) *</label>
              <input type="password" id="suPass" class="lrf-input" required />
            </div>
            <div class="form-group">
              <label class="form-label lrf-label">Role</label>
              <input id="suRoleDisplay" class="lrf-input" value="Super Admin" disabled />
              <select id="suRoleSelect" class="lrf-input" style="display:none;">
                <option value="Admin">Admin</option>
                <option value="Director">Director</option>
                <option value="SalesManager">Sales Manager</option>
                <option value="SalesPerson">Sales Person</option>
                <option value="QuotationMaker">Quotation Maker</option>
                <option value="ItemMasterManager">Item Master Manager</option>
              </select>
            </div>
          </div>

          <div id="suErr" class="auth-error" style="display:none;"></div>
          <button type="submit" class="lrf-submit-btn">Create Workspace &rarr;</button>
        </form>
      </div>
    </div>
  </div>
</div>

<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

<script>
  function switchAuthTab(next) {
    document.getElementById('tabBtnSignin').classList.toggle('active', next === 'signin');
    document.getElementById('tabBtnSignup').classList.toggle('active', next === 'signup');
    document.getElementById('signinForm').style.display = next === 'signin' ? 'block' : 'none';
    document.getElementById('signupForm').style.display = next === 'signup' ? 'block' : 'none';
    ABPT.replaceQuery({ mode: next }, '/login');
  }

  function toggleOrgMode() {
    const mode = document.getElementById('suOrgMode').value;
    const isNew = mode === 'new';
    document.getElementById('suCompanyWrap').style.display = isNew ? 'flex' : 'none';
    document.getElementById('suOrgCodeWrap').style.display = isNew ? 'none' : 'flex';
    document.getElementById('suCompanyName').required = isNew;
    document.getElementById('suOrgCode').required = !isNew;
    document.getElementById('suRoleDisplay').style.display = isNew ? 'block' : 'none';
    document.getElementById('suRoleSelect').style.display = isNew ? 'none' : 'block';
  }

  async function submitLogin(e) {
    e.preventDefault();
    const errEl = document.getElementById('loginErr');
    errEl.style.display = 'none';
    const d = await ABPT.api('/api/auth', {
      method: 'POST',
      body: {
        action: 'login',
        email: document.getElementById('loginEmail').value,
        password: document.getElementById('loginPass').value,
      },
    });
    if (!d.ok) {
      errEl.textContent = d.error || 'Login failed';
      errEl.style.display = 'block';
      return;
    }
    if (d.customer) {
      ABPT.toast('Welcome, ' + d.customer.full_name + ' (' + d.customer.acct_name + ')');
      window.location.href = ABPT.url('/customer');
    } else {
      ABPT.toast('Welcome back, ' + d.user.full_name);
      window.location.href = ABPT.url(Number(d.user.onboarding_done) ? '/dashboard' : '/onboarding');
    }
  }

  async function submitSignup(e) {
    e.preventDefault();
    const errEl = document.getElementById('suErr');
    errEl.style.display = 'none';
    const orgMode = document.getElementById('suOrgMode').value;
    const d = await ABPT.api('/api/auth', {
      method: 'POST',
      body: {
        action: 'signup',
        org_mode: orgMode,
        company_name: document.getElementById('suCompanyName').value,
        org_code: document.getElementById('suOrgCode').value,
        full_name: document.getElementById('suFullName').value,
        email: document.getElementById('suEmail').value,
        phone: document.getElementById('suPhone').value,
        password: document.getElementById('suPass').value,
        role_key: orgMode === 'new' ? 'SuperAdmin' : document.getElementById('suRoleSelect').value,
      },
    });
    if (!d.ok) {
      errEl.textContent = d.error || 'Signup failed';
      errEl.style.display = 'block';
      return;
    }
    ABPT.toast('Workspace created!');
    window.location.href = ABPT.url(Number(d.user.onboarding_done) ? '/dashboard' : '/onboarding?step=1');
  }
</script>
</body>
</html>
