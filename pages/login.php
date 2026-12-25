<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$dbError = null;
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
} catch (Throwable $e) {
    $dbError = format_db_error($e);
}

$mode = (($_GET['mode'] ?? 'customer') === 'vendor') ? 'vendor' : 'customer';
render_html_head('ABPTOne Connect — Customer & Vendor Portal', null);
?>
<div class="auth-screen">
  <div class="lrf-split">
    <div class="lrf-desc">
      <div class="lrf-desc-inner">
        <div class="mb-12">
          <?= brand_logo_html(38, 'ABPTOne Connect', 'Customer & Vendor Portal', true) ?>
        </div>
        <div class="lrf-hero-row">
          <div>
            <h1 class="auth-hero-title">One Connected Platform for Customers, Vendors &amp; ABPTOne</h1>
            <p class="auth-hero-desc">
              Track orders, invoices, payments, and technical documents in one secure, role-based workspace.
            </p>
          </div>
          <div class="lrf-hero-art" aria-hidden="true">
            <svg viewBox="0 0 280 148" width="100%" style="max-width:265px;height:auto;" fill="none">
              <defs>
                <radialGradient id="hubGlow" cx="50%" cy="50%" r="50%">
                  <stop offset="0%" stop-color="#0ca1f6" stop-opacity="0.45"/>
                  <stop offset="100%" stop-color="#0ca1f6" stop-opacity="0"/>
                </radialGradient>
              </defs>
              <ellipse cx="140" cy="78" rx="74" ry="34" fill="url(#hubGlow)"/>
              <path d="M140 74 L140 38 M140 74 L74 108 M140 74 L206 108" stroke="#38bdf8" stroke-width="2" stroke-dasharray="4 3" opacity="0.8"/>
              <!-- Center Platform Node -->
              <polygon points="140,56 174,73 140,90 106,73" fill="#0d4b8c" stroke="#38bdf8" stroke-width="1.5"/>
              <polygon points="140,63 162,74 140,85 118,74" fill="#0ca1f6" opacity="0.35"/>
              <circle cx="140" cy="73" r="6" fill="#38bdf8"/>
              <!-- Top Node: Process Piping & Gauge -->
              <rect x="115" y="10" width="50" height="30" rx="6" fill="#0a3568" stroke="#38bdf8" stroke-width="1.2"/>
              <circle cx="140" cy="24" r="8" fill="#0e5299" stroke="#7dd3fc" stroke-width="1.3"/>
              <path d="M140 24 L144 20 M125 32 L155 32" stroke="#bae6fd" stroke-width="1.6" stroke-linecap="round"/>
              <!-- Bottom Left Node: Dispatch Truck -->
              <rect x="38" y="92" width="60" height="36" rx="6" fill="#0a3568" stroke="#38bdf8" stroke-width="1.2"/>
              <rect x="49" y="103" width="22" height="14" rx="2" fill="#1d74c7" stroke="#bae6fd" stroke-width="1"/>
              <path d="M71 107 L81 107 L85 112 L85 117 L71 117 Z" fill="#38bdf8" stroke="#bae6fd" stroke-width="1"/>
              <circle cx="56" cy="119" r="3" fill="#e0f2fe"/><circle cx="79" cy="119" r="3" fill="#e0f2fe"/>
              <!-- Bottom Right Node: Invoice & Docs -->
              <rect x="182" y="92" width="60" height="36" rx="6" fill="#0a3568" stroke="#38bdf8" stroke-width="1.2"/>
              <rect x="197" y="99" width="22" height="22" rx="2.5" fill="#1d74c7" stroke="#bae6fd" stroke-width="1.1"/>
              <path d="M202 105 H214 M202 110 H214 M202 115 H210" stroke="#e0f2fe" stroke-width="1.4" stroke-linecap="round"/>
              <circle cx="222" cy="116" r="5" fill="#2ca189"/>
              <path d="M219.8 116 L221.4 117.6 L224.5 114.5" stroke="#fff" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </div>
        </div>
        <div class="lrf-highlights">
          <div class="lrf-highlight-card">
            <div class="lrf-hl-head"><span class="lrf-hl-num">01</span><strong>Customer Dashboard</strong></div>
            <span>Live sales orders, project status, and balance overview.</span>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-head"><span class="lrf-hl-num">02</span><strong>Vendor Dashboard</strong></div>
            <span>POs, delivery schedules, and vendor payment tracking.</span>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-head"><span class="lrf-hl-num">03</span><strong>Order &amp; Project Tracking</strong></div>
            <span>Real-time manufacturing stages and dispatch milestones.</span>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-head"><span class="lrf-hl-num">04</span><strong>Invoices &amp; Payments</strong></div>
            <span>GST invoices, due dates, receipts, and balance history.</span>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-head"><span class="lrf-hl-num">05</span><strong>Support &amp; Service</strong></div>
            <span>Raise service tickets, attach files, and track resolution.</span>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-head"><span class="lrf-hl-num">06</span><strong>Role-Based Access</strong></div>
            <span>Separate, secure data visibility per organization.</span>
          </div>
          <div class="lrf-highlight-card span-full">
            <div class="lrf-hl-head"><span class="lrf-hl-num">07</span><strong>Centralized Document Access</strong></div>
            <span>POs, quotations, sales orders, GST invoices &amp; shared technical documents in one place.</span>
          </div>
        </div>
      </div>
    </div>

    <div class="lrf-container">
      <div class="lrf-form-box">
        <div class="auth-tabs">
          <button type="button" id="tabBtnCustomer" class="auth-tab <?= $mode === 'customer' ? 'active' : '' ?>" onclick="switchPortalTab('customer')">Customer</button>
          <button type="button" id="tabBtnVendor" class="auth-tab <?= $mode === 'vendor' ? 'active' : '' ?>" onclick="switchPortalTab('vendor')">Vendor</button>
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

        <!-- CUSTOMER TAB -->
        <form id="customerForm" onsubmit="submitPortalLogin(event, 'customer')" style="display:<?= $mode === 'customer' ? 'block' : 'none' ?>;">
          <h2 class="auth-form-title">Customer Portal</h2>
          <p class="auth-form-sub">Sign in to access your business dashboard, ongoing cases &amp; invoices</p>
          <div class="form-group">
            <label class="form-label lrf-label">Customer Username / Email</label>
            <input type="text" id="custEmail" class="lrf-input" placeholder="you@company.com" required />
          </div>
          <div class="form-group">
            <label class="form-label lrf-label">Password</label>
            <input type="password" id="custPass" class="lrf-input" placeholder="Enter password" required />
          </div>
          <div id="custErr" class="auth-error" style="display:none;"></div>
          <button type="submit" class="lrf-submit-btn">Sign In</button>
          <div class="lrf-notice-box mt-12">
            <div class="fw-700 fs-12 text-teal">Customer &amp; Executive Access</div>
            <div class="fs-11 text-muted mt-4">
              View live order analytics, ongoing cases, GST invoices, payment receipts &amp; raise service tickets in one workspace.
            </div>
          </div>
        </form>

        <!-- VENDOR TAB -->
        <form id="vendorForm" onsubmit="submitPortalLogin(event, 'vendor')" style="display:<?= $mode === 'vendor' ? 'block' : 'none' ?>;">
          <h2 class="auth-form-title">Vendor Portal</h2>
          <p class="auth-form-sub">Sign in with your ABPTOne vendor partner credentials</p>
          <div class="form-group">
            <label class="form-label lrf-label">Vendor Email</label>
            <input type="email" id="vendEmail" class="lrf-input" placeholder="vendor@partner.com" required />
          </div>
          <div class="form-group">
            <label class="form-label lrf-label">Password</label>
            <input type="password" id="vendPass" class="lrf-input" placeholder="Enter password" required />
          </div>
          <div id="vendErr" class="auth-error" style="display:none;"></div>
          <button type="submit" class="lrf-submit-btn">Sign In</button>
          <div class="lrf-notice-box mt-12">
            <div class="fw-700 fs-12 text-teal">Vendor Partner Portal</div>
            <div class="fs-11 text-muted mt-4">
              Secure vendor login for purchase orders, delivery schedules, invoice submissions &amp; payment tracking.
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

<script>
  function switchPortalTab(next) {
    document.getElementById('tabBtnCustomer').classList.toggle('active', next === 'customer');
    document.getElementById('tabBtnVendor').classList.toggle('active', next === 'vendor');
    document.getElementById('customerForm').style.display = next === 'customer' ? 'block' : 'none';
    document.getElementById('vendorForm').style.display = next === 'vendor' ? 'block' : 'none';
    ABPT.replaceQuery({ mode: next }, '/login');
  }

  async function submitPortalLogin(e, portalType) {
    e.preventDefault();
    if (portalType === 'vendor') {
      const errEl = document.getElementById('vendErr');
      errEl.style.display = 'none';
      const d = await ABPT.api('/api/auth', {
        method: 'POST',
        body: {
          action: 'login',
          portal_type: 'vendor',
          email: document.getElementById('vendEmail').value,
          password: document.getElementById('vendPass').value,
        },
      });
      errEl.textContent = d.error || 'Invalid credentials.';
      errEl.style.display = 'block';
      return;
    }

    const errEl = document.getElementById('custErr');
    errEl.style.display = 'none';
    const d = await ABPT.api('/api/auth', {
      method: 'POST',
      body: {
        action: 'login',
        portal_type: 'customer',
        email: document.getElementById('custEmail').value,
        password: document.getElementById('custPass').value,
      },
    });
    if (!d.ok) {
      errEl.textContent = d.error || 'Invalid credentials.';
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
</script>
</body>
</html>
