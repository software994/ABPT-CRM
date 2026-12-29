<?php
$abptPagesRoot = dirname(dirname(dirname(__DIR__)));
require_once $abptPagesRoot . '/includes/header.php';
require_once $abptPagesRoot . '/includes/footer.php';

/**
 * Auth guard for customer portal pages; redirects unauthenticated visitors to /login.
 * Used in: pages/customer/dashboard.php, invoices.php, orders.php, analytics.php, profile.php
 */
function require_customer_page()
{
    try {
        $ctx = get_auth_context();
    } catch (Exception $e) {
        header('Location: ' . app_url('/login'));
        exit;
    }
    if (empty($ctx['customer'])) {
        header('Location: ' . app_url('/login'));
        exit;
    }
    return $ctx;
}

/**
 * Renders the customer portal shell header (horizontal topbar or vertical sidebar, mobile nav, profile menu, and page loader).
 * Used in: pages/customer/dashboard.php, invoices.php, orders.php, analytics.php, profile.php
 */
function render_customer_start(array $ctx, $activeTab, $pageTitle)
{
    $customer = $ctx['customer'];
    $isVertical = ((isset($customer['header_layout']) ? $customer['header_layout'] : 'horizontal') === 'vertical');
    $custNameRaw = !empty($customer['full_name']) ? $customer['full_name'] : (!empty($customer['acct_name']) ? $customer['acct_name'] : 'Customer');
    $custName = trim((string)$custNameRaw);
    $words = preg_split('/\s+/', $custName);
    if (!$words) {
        $words = ['CU'];
    }
    $w0 = isset($words[0]) ? $words[0] : 'C';
    $w1 = isset($words[1]) ? $words[1] : (isset($w0[1]) ? $w0[1] : 'U');
    $initials = strtoupper(substr($w0, 0, 1) . substr($w1, 0, 1));
    $tabs = [
        'overview' => ['label' => 'Dashboard', 'icon' => 'dashboard', 'href' => '/customer?tab=overview'],
        'invoices' => ['label' => 'Invoices', 'icon' => 'file', 'href' => '/customer?tab=invoices'],
        'orders' => ['label' => 'Ongoing Orders', 'icon' => 'package', 'href' => '/customer?tab=orders'],
        'analytics' => ['label' => 'Analytics', 'icon' => 'trending', 'href' => '/customer?tab=analytics'],
    ];

    render_header('ABPTOne Connect — ' . $pageTitle);

    ob_start();
    ?>
<div class="ev-topbar-right">
  <button type="button" class="ev-head-icon ev-layout-switch-btn" title="<?= $isVertical ? 'Switch to Horizontal Header' : 'Switch to Vertical Sidebar' ?>" onclick="ABPT.toggleLayout(CUST_LAYOUT)">
    <?= icon_svg($isVertical ? 'columns' : 'rows', 15) ?>
  </button>
  <button type="button" class="ev-head-icon" title="Refresh" onclick="window.location.reload()">
    <?= icon_svg('refresh', 14) ?>
  </button>
  <div class="account-wrap">
    <button type="button" class="ev-user-btn" onclick="toggleProfileMenu(event)" title="<?= e($custName) ?>">
      <span class="avatar-circle sm" style="background:var(--ev-sky-500);"><?= e($initials) ?></span>
      <?= icon_svg('chevron-down', 13) ?>
    </button>
    <div id="custProfileMega" class="ev-profile-mega" style="display:none;" onclick="event.stopPropagation()">
      <div class="ev-profile-left">
        <div class="flex-center mb-12" style="align-items:flex-start;">
          <span class="avatar-circle md" style="background:var(--ev-sky-500);flex-shrink:0;"><?= e($initials) ?></span>
          <div style="min-width:0;">
            <div class="fw-700" style="font-size:12.5px;line-height:1.3;word-break:break-word;"><?= e($custName) ?></div>
          </div>
        </div>
        <div class="ev-profile-meta-row"><span>Code</span><strong><?= e(isset($customer['acct_code']) ? $customer['acct_code'] : '-') ?></strong></div>
      </div>
      <div class="ev-profile-right">
        <a class="dropdown-item" href="<?= e(app_url('/customer?tab=profile')) ?>"><span>My Profile</span><?= icon_svg('contact', 13) ?></a>
        <button type="button" class="dropdown-item" onclick="ABPT.toggleLayout(CUST_LAYOUT)"><span><?= $isVertical ? 'Switch to Top Header' : 'Switch to Left Sidebar' ?></span><?= icon_svg($isVertical ? 'columns' : 'rows', 13) ?></button>
        <button type="button" class="dropdown-item text-red fw-700" style="margin-top:auto;border-top:1px solid #eef2f7;" onclick="ABPT.logout()"><span>Sign Out</span><span>&rarr;</span></button>
      </div>
    </div>
  </div>
</div>
<?php
    $utilityHtml = ob_get_clean();
    ?>
<div class="app-shell <?= $isVertical ? 'layout-vertical' : '' ?>">
  <?php if ($isVertical): ?>
    <aside class="ev-vsidebar">
      <div class="ev-vsidebar-brand"><?= brand_logo_html(28, 'ABPTOne Connect', 'Customer Portal', true) ?></div>
      <nav class="ev-vsidebar-nav">
        <div class="ev-vnav-group">Customer Workspace</div>
        <?php foreach ($tabs as $key => $t): ?>
          <a class="ev-vnav-item <?= $activeTab === $key ? 'active' : '' ?>" href="<?= e(app_url($t['href'])) ?>"><?= icon_svg($t['icon'], 14) ?> <?= e($t['label']) ?></a>
        <?php endforeach; ?>
        <div class="ev-vnav-group">Account</div>
        <a class="ev-vnav-item <?= $activeTab === 'profile' ? 'active' : '' ?>" href="<?= e(app_url('/customer?tab=profile')) ?>"><?= icon_svg('contact', 14) ?> My Profile</a>
        <button type="button" class="ev-vnav-item" onclick="ABPT.toggleLayout(CUST_LAYOUT)"><?= icon_svg('rows', 14) ?> Top Header Mode</button>
        <button type="button" class="ev-vnav-item" onclick="ABPT.logout()"><?= icon_svg('logout', 14) ?> Sign Out</button>
      </nav>
    </aside>
  <?php endif; ?>

  <div class="ev-main-col">
    <?php if ($isVertical): ?>
      <header class="ev-vtopbar">
        <div class="flex-center" style="min-width:0;">
          <span class="jstatus-pill pill-navy"><?= e($custName) ?></span>
          <span class="fs-12 text-muted ev-vtopbar-welcome">Welcome, <?= e($custName) ?></span>
        </div>
        <?= $utilityHtml ?>
      </header>
    <?php else: ?>
      <header class="ev-topbar">
        <div class="ev-topbar-left">
          <?= brand_logo_html(30, 'ABPTOne Connect', '', true) ?>
          <nav class="ev-head-nav" style="margin-left:14px;">
            <?php foreach ($tabs as $key => $t): ?>
              <a class="ev-menu-btn <?= $activeTab === $key ? 'active' : '' ?>" href="<?= e(app_url($t['href'])) ?>"><?= e($t['label']) ?></a>
            <?php endforeach; ?>
          </nav>
        </div>
        <?= $utilityHtml ?>
      </header>
    <?php endif; ?>

    <nav class="ev-mobile-nav" aria-label="Mobile Navigation">
      <?php foreach ($tabs as $key => $t): ?>
        <a class="ev-mobile-tab <?= $activeTab === $key ? 'active' : '' ?>" href="<?= e(app_url($t['href'])) ?>"><?= e($t['label']) ?></a>
      <?php endforeach; ?>
      <a class="ev-mobile-tab <?= $activeTab === 'profile' ? 'active' : '' ?>" href="<?= e(app_url('/customer?tab=profile')) ?>">My Profile</a>
    </nav>

    <main class="main-viewport">
      <div class="page-header">
        <h1 class="page-title"><?= e($pageTitle) ?></h1>
        <span class="fs-11 text-muted fw-600"><?= e($custName) ?></span>
      </div>
      <div id="custMainBody" class="page-body">
        <?= abpt_gauge_loader_html('Loading ' . $pageTitle . '...', 108) ?>
      </div>
    </main>
  </div>
</div>
<script>
  const CUST_ACCT_NAME = <?= json_encode($custName) ?>;
  const CUST_LAYOUT = <?= json_encode(isset($customer['header_layout']) ? $customer['header_layout'] : 'horizontal') ?>;
  /**
   * Toggles the top-right profile mega dropdown open/closed.
   * Used in: pages/customer/components/layout.php (avatar button onclick)
   */
  function toggleProfileMenu(ev) {
    const el = document.getElementById('custProfileMega');
    if (!el) return;
    if (ev && ev.stopPropagation) ev.stopPropagation();
    el.style.display = el.style.display === 'none' ? 'grid' : 'none';
  }
  window.addEventListener('click', () => {
    const el = document.getElementById('custProfileMega');
    if (el) el.style.display = 'none';
  });
</script>
<?php
}

/**
 * Closes the customer portal page by rendering the global footer and Help widget.
 * Used in: pages/customer/dashboard.php, invoices.php, orders.php, analytics.php, profile.php
 */
function render_customer_end(array $ctx)
{
    render_footer(isset($ctx['customer']['user_name']) ? (string)$ctx['customer']['user_name'] : 'Customer');
}
