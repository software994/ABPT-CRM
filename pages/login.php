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
          <?= brand_logo_html(40, 'ABPTOne Connect', 'Customer & Vendor Portal', true) ?>
        </div>
        <h1 class="auth-hero-title">One Connected Platform for Customers, Vendors &amp; ABPTOne</h1>
        <p class="auth-hero-desc">
          A unified digital platform for customers and vendors to access business information, track orders, monitor invoices and payments, follow ongoing projects, and manage service requests — with secure, role-based access.
        </p>
        <div class="lrf-highlights">
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">01</div>
            <div>
              <strong>Customer Business Dashboard</strong>
              <span>Access sales orders, order execution status, ongoing project updates, invoice details, outstanding balances and payment history through a single dashboard.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">02</div>
            <div>
              <strong>Vendor Transaction Dashboard</strong>
              <span>View purchase orders, order requirements, delivery schedules, material status, invoice submissions, payment status and outstanding payments.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">03</div>
            <div>
              <strong>Order &amp; Project Tracking</strong>
              <span>Track every order and ongoing case with real-time status updates, delivery milestones, pending activities and important documents.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">04</div>
            <div>
              <strong>Invoice &amp; Payment Management</strong>
              <span>View invoices, payment due dates, outstanding balances, payment receipts and transaction history. Keep financial information transparent and accessible.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">05</div>
            <div>
              <strong>Support &amp; Service Management</strong>
              <span>Raise support requests, report issues, track service tickets, upload supporting documents and monitor resolution status.</span>
            </div>
          </div>
          <div class="lrf-highlight-card">
            <div class="lrf-hl-num">06</div>
            <div>
              <strong>Secure Role-Based Access</strong>
              <span>Provide separate customer and vendor access with controlled visibility of business records, documents, financial information and communication relevant to each organization.</span>
            </div>
          </div>
          <div class="lrf-highlight-card span-full">
            <div class="lrf-hl-num">07</div>
            <div>
              <strong>Centralized Document Access</strong>
              <span>Access relevant purchase orders, sales orders, quotations, invoices, delivery documents, technical documents and other shared records from one place.</span>
            </div>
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
