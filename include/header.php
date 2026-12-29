<?php
/*
 * include/header.php — Shared HTML <head>, Brand/Icon/Loader Helpers, and Portal Navigation Shell
 * Matches new3/include/header.php style. All CSS lives strictly in assets/css/app.css.
 */

if (!defined('ABPT_ASSET_VER')) {
    define('ABPT_ASSET_VER', '20261229a');
}

/**
 * Returns an inline Lucide-style SVG icon by name (size in px).
 * Used in: include/header.php (render_portal_header)
 */
function icon_svg($name, $size = 14)
{
    static $paths = array(
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'refresh' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'columns' => '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M12 3v18"/>',
        'rows' => '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 12h18"/>',
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'contact' => '<path d="M17 18a2 2 0 0 0-2-2H9a2 2 0 0 0-2 2"/><rect width="18" height="18" x="3" y="4" rx="2"/><circle cx="12" cy="10" r="2"/><line x1="8" x2="8" y1="2" y2="4"/><line x1="16" x2="16" y1="2" y2="4"/>',
        'file' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/>',
        'package' => '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'trending' => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
    );
    $d = isset($paths[$name]) ? $paths[$name] : '';
    return '<svg class="icon-svg" width="' . (int)$size . '" height="' . (int)$size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
}

/**
 * Renders the official ABPTOne Connect SVG logo paired with optional title/subtitle text.
 * Used in: index.php, include/header.php (render_portal_header)
 */
function brand_logo_html($size = 30, $title = 'ABPTOne Connect', $subtitle = '', $darkBg = true)
{
    $size = (int)$size;
    $titleClass = $size > 34 ? 'brand-logo-title lg' : 'brand-logo-title';
    $toneClass = $darkBg ? 'brand-on-dark' : 'brand-on-light';

    return '<div class="brand-logo-wrap ' . $toneClass . '">'
        . '<svg class="brand-logo-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 120 120" fill="none" aria-label="ABPTOne Connect Logo">'
        . '<rect width="120" height="120" rx="26" fill="#062B5B"/>'
        . '<line x1="25" y1="36" x2="50" y2="52" stroke="#ffffff" stroke-width="10" stroke-linecap="round"/>'
        . '<circle cx="22" cy="34" r="12" fill="#ffffff"/>'
        . '<line x1="25" y1="87" x2="47" y2="75" stroke="#ffffff" stroke-width="10" stroke-linecap="round"/>'
        . '<circle cx="22" cy="89" r="12" fill="#ffffff"/>'
        . '<path fill-rule="evenodd" clip-rule="evenodd" d="M55.2 31.5C57.9 26.8 64.7 26.8 67.4 31.5L86.4 64.5C89.1 69.2 85.7 75 80.3 75H42.3C36.9 75 33.5 69.2 36.2 64.5L55.2 31.5ZM59.4 47.2C60.2 45.8 62.3 45.8 63.1 47.2L70.8 60.6C71.6 62 70.6 63.8 69 63.8H53.6C52 63.8 51 62 51.8 60.6L59.4 47.2Z" fill="#ffffff"/>'
        . '<line x1="65" y1="56" x2="96" y2="39" stroke="#ff6b1a" stroke-width="10"/>'
        . '<circle cx="98" cy="38" r="13.5" fill="#ff6b1a"/>'
        . '<circle cx="98" cy="38" r="7.2" fill="#062B5B"/>'
        . '</svg>'
        . '<div class="brand-logo-text">'
        . '<div class="' . $titleClass . '">' . e($title) . '</div>'
        . ($subtitle !== '' ? '<div class="brand-logo-sub">' . e($subtitle) . '</div>' : '')
        . '</div></div>';
}

/**
 * Renders the server-side Industrial Gauge Loader HTML shown while page data is loading.
 * Used in: include/header.php (render_portal_header)
 */
function abpt_gauge_loader_html($label = 'Loading...')
{
    static $seq = 0;
    $seq++;
    $d = 'abptDialBgSsr_' . $seq;
    $r = 'abptRingGradSsr_' . $seq;
    $g = 'abptGlowSsr_' . $seq;
    $lblHtml = $label !== '' ? '<div class="abpt-loader-label">' . e($label) . '</div>' : '';
    return '<div class="abpt-inline-loader">'
        . '<svg class="abpt-gauge-loader abpt-gauge-108" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="status" aria-label="Loading">'
        . '<defs>'
        . '<radialGradient id="' . $d . '" cx="50%" cy="45%" r="55%"><stop offset="0%" stop-color="#0C3D7A"/><stop offset="100%" stop-color="#062B5B"/></radialGradient>'
        . '<linearGradient id="' . $r . '" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#38BDF8"/><stop offset="55%" stop-color="#10B981"/><stop offset="100%" stop-color="#FF6B2B"/></linearGradient>'
        . '<filter id="' . $g . '" x="-25%" y="-25%" width="150%" height="150%"><feGaussianBlur stdDeviation="2.2" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter>'
        . '</defs>'
        . '<circle cx="60" cy="60" r="50" fill="url(#' . $d . ')" stroke="#1E4B85" stroke-width="3"/>'
        . '<circle cx="60" cy="60" r="44" stroke="#38BDF8" stroke-opacity="0.22" stroke-width="1.5"/>'
        . '<g class="abpt-outer-spinner" filter="url(#' . $g . ')"><circle cx="60" cy="60" r="53" stroke="url(#' . $r . ')" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="95 240"/></g>'
        . '<g stroke="#BAE6FD" stroke-linecap="round" opacity="0.85">'
        . '<line x1="25" y1="78" x2="30" y2="75" stroke-width="2"/><line x1="20" y1="60" x2="26" y2="60" stroke-width="2"/>'
        . '<line x1="25" y1="42" x2="30" y2="45" stroke-width="2"/><line x1="39" y1="26" x2="42" y2="31" stroke-width="2"/>'
        . '<line x1="60" y1="20" x2="60" y2="26" stroke-width="2.2" stroke="#38BDF8"/>'
        . '<line x1="81" y1="26" x2="78" y2="31" stroke-width="2"/><line x1="95" y1="42" x2="90" y2="45" stroke-width="2"/>'
        . '<line x1="100" y1="60" x2="94" y2="60" stroke-width="2" stroke="#FF6B2B"/><line x1="95" y1="78" x2="90" y2="75" stroke-width="2" stroke="#FF6B2B"/>'
        . '</g>'
        . '<path d="M 30 78 A 35 35 0 0 1 60 25" stroke="#10B981" stroke-width="2.5" stroke-linecap="round" opacity="0.7"/>'
        . '<path d="M 60 25 A 35 35 0 0 1 90 78" stroke="#FF6B2B" stroke-width="2.5" stroke-linecap="round" opacity="0.8"/>'
        . '<g class="abpt-gauge-needle" filter="url(#' . $g . ')"><polygon points="57.5,62 60,26 62.5,62" fill="#FF6B2B"/><circle cx="60" cy="60" r="4" fill="#FF6B2B"/></g>'
        . '<circle cx="60" cy="60" r="5.5" fill="#E0F2FE" stroke="#062B5B" stroke-width="1.5" class="abpt-core-pulse"/>'
        . '</svg>' . $lblHtml . '</div>';
}

/**
 * Outputs the shared HTML5 doctype, <head> (fonts, app.css, APP_BASE, app.js), and opening <body> tag.
 * Used in: index.php, include/header.php (render_portal_header)
 */
function render_html_head($title, $bodyClass = '')
{
    $clsAttr = $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '';
    ?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo e($title); ?></title>
  <link rel="icon" type="image/svg+xml" href="<?php echo e(app_url('/assets/icon.svg')); ?>" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Red+Hat+Display:wght@600;700&family=Commissioner:wght@400;500;600&family=Roboto:wght@400;500;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?php echo e(app_url('/assets/css/app.css')); ?>?v=<?php echo ABPT_ASSET_VER; ?>" />
  <script>window.APP_BASE = <?php echo json_encode(APP_BASE); ?>;</script>
  <script src="<?php echo e(app_url('/assets/js/app.js')); ?>?v=<?php echo ABPT_ASSET_VER; ?>"></script>
</head>
<body<?php echo $clsAttr; ?>>
<?php
}

/**
 * Renders the full portal shell header (horizontal topbar or vertical sidebar, mobile tabs, profile dropdown, and page loader).
 * Used in: index_user.php
 */
function render_portal_header(array $session, $activePage, $pageTitle)
{
    $customer = $session['customer'];
    $isVertical = ((isset($customer['header_layout']) ? $customer['header_layout'] : 'horizontal') === 'vertical');
    $custNameRaw = !empty($customer['full_name']) ? $customer['full_name'] : (!empty($customer['acct_name']) ? $customer['acct_name'] : 'Customer');
    $custName = trim((string)$custNameRaw);
    $words = preg_split('/\s+/', $custName);
    if (!$words) {
        $words = array('CU');
    }
    $w0 = isset($words[0]) ? $words[0] : 'C';
    $w1 = isset($words[1]) ? $words[1] : (isset($w0[1]) ? $w0[1] : 'U');
    $initials = strtoupper(substr($w0, 0, 1) . substr($w1, 0, 1));

    $tabs = array(
        'dashboard' => array('label' => 'Dashboard', 'icon' => 'dashboard', 'href' => '/index_user.php?page=dashboard'),
        'invoices'  => array('label' => 'Invoices', 'icon' => 'file', 'href' => '/index_user.php?page=invoices'),
        'orders'    => array('label' => 'Ongoing Orders', 'icon' => 'package', 'href' => '/index_user.php?page=orders'),
        'analytics' => array('label' => 'Analytics', 'icon' => 'trending', 'href' => '/index_user.php?page=analytics'),
    );

    render_html_head('ABPTOne Connect — ' . $pageTitle);

    ob_start();
    ?>
<div class="ev-topbar-right">
  <button type="button" class="ev-head-icon ev-layout-switch-btn" title="<?php echo $isVertical ? 'Switch to Horizontal Header' : 'Switch to Vertical Sidebar'; ?>" onclick="ABPT.toggleLayout(CUST_LAYOUT)">
    <?php echo icon_svg($isVertical ? 'columns' : 'rows', 15); ?>
  </button>
  <button type="button" class="ev-head-icon" title="Refresh" onclick="window.location.reload()">
    <?php echo icon_svg('refresh', 14); ?>
  </button>
  <div class="account-wrap">
    <button type="button" class="ev-user-btn" onclick="toggleProfileMenu(event)" title="<?php echo e($custName); ?>">
      <span class="avatar-circle sm profile-avatar-sky"><?php echo e($initials); ?></span>
      <?php echo icon_svg('chevron-down', 13); ?>
    </button>
    <div id="custProfileMega" class="ev-profile-mega is-hidden" onclick="event.stopPropagation()">
      <div class="ev-profile-left">
        <div class="flex-center mb-12 profile-name-row">
          <span class="avatar-circle md profile-avatar-sky"><?php echo e($initials); ?></span>
          <div class="min-w-0">
            <div class="fw-700 profile-name-text"><?php echo e($custName); ?></div>
          </div>
        </div>
        <div class="ev-profile-meta-row"><span>Code</span><strong><?php echo e(isset($customer['acct_code']) ? $customer['acct_code'] : '-'); ?></strong></div>
      </div>
      <div class="ev-profile-right">
        <a class="dropdown-item" href="<?php echo e(app_url('/index_user.php?page=profile')); ?>"><span>My Profile</span><?php echo icon_svg('contact', 13); ?></a>
        <button type="button" class="dropdown-item" onclick="ABPT.toggleLayout(CUST_LAYOUT)"><span><?php echo $isVertical ? 'Switch to Top Header' : 'Switch to Left Sidebar'; ?></span><?php echo icon_svg($isVertical ? 'columns' : 'rows', 13); ?></button>
        <button type="button" class="dropdown-item text-red fw-700 profile-signout-btn" onclick="ABPT.logout()"><span>Sign Out</span><span>&rarr;</span></button>
      </div>
    </div>
  </div>
</div>
<?php
    $utilityHtml = ob_get_clean();
    ?>
<div class="app-shell<?php echo $isVertical ? ' layout-vertical' : ''; ?>">
  <?php if ($isVertical): ?>
    <aside class="ev-vsidebar">
      <div class="ev-vsidebar-brand"><?php echo brand_logo_html(28, 'ABPTOne Connect', 'Customer Portal', true); ?></div>
      <nav class="ev-vsidebar-nav">
        <div class="ev-vnav-group">Customer Workspace</div>
        <?php foreach ($tabs as $key => $t): ?>
          <a class="ev-vnav-item<?php echo $activePage === $key ? ' active' : ''; ?>" href="<?php echo e(app_url($t['href'])); ?>"><?php echo icon_svg($t['icon'], 14); ?> <?php echo e($t['label']); ?></a>
        <?php endforeach; ?>
        <div class="ev-vnav-group">Account</div>
        <a class="ev-vnav-item<?php echo $activePage === 'profile' ? ' active' : ''; ?>" href="<?php echo e(app_url('/index_user.php?page=profile')); ?>"><?php echo icon_svg('contact', 14); ?> My Profile</a>
        <button type="button" class="ev-vnav-item" onclick="ABPT.toggleLayout(CUST_LAYOUT)"><?php echo icon_svg('rows', 14); ?> Top Header Mode</button>
        <button type="button" class="ev-vnav-item" onclick="ABPT.logout()"><?php echo icon_svg('logout', 14); ?> Sign Out</button>
      </nav>
    </aside>
  <?php endif; ?>

  <div class="ev-main-col">
    <?php if ($isVertical): ?>
      <header class="ev-vtopbar">
        <div class="flex-center min-w-0">
          <span class="jstatus-pill pill-navy"><?php echo e($custName); ?></span>
          <span class="fs-12 text-muted ev-vtopbar-welcome">Welcome, <?php echo e($custName); ?></span>
        </div>
        <?php echo $utilityHtml; ?>
      </header>
    <?php else: ?>
      <header class="ev-topbar">
        <div class="ev-topbar-left">
          <?php echo brand_logo_html(30, 'ABPTOne Connect', '', true); ?>
          <nav class="ev-head-nav ev-head-nav-main">
            <?php foreach ($tabs as $key => $t): ?>
              <a class="ev-menu-btn<?php echo $activePage === $key ? ' active' : ''; ?>" href="<?php echo e(app_url($t['href'])); ?>"><?php echo e($t['label']); ?></a>
            <?php endforeach; ?>
          </nav>
        </div>
        <?php echo $utilityHtml; ?>
      </header>
    <?php endif; ?>

    <nav class="ev-mobile-nav" aria-label="Mobile Navigation">
      <?php foreach ($tabs as $key => $t): ?>
        <a class="ev-mobile-tab<?php echo $activePage === $key ? ' active' : ''; ?>" href="<?php echo e(app_url($t['href'])); ?>"><?php echo e($t['label']); ?></a>
      <?php endforeach; ?>
      <a class="ev-mobile-tab<?php echo $activePage === 'profile' ? ' active' : ''; ?>" href="<?php echo e(app_url('/index_user.php?page=profile')); ?>">My Profile</a>
    </nav>

    <main class="main-viewport">
      <div class="page-header">
        <h1 class="page-title"><?php echo e($pageTitle); ?></h1>
        <span class="fs-11 text-muted fw-600"><?php echo e($custName); ?></span>
      </div>
      <div id="custMainBody" class="page-body">
        <?php echo abpt_gauge_loader_html('Loading ' . $pageTitle . '...'); ?>
      </div>
<?php
}
