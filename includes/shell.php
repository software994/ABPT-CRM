<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/themes.php';

function icon_svg(string $name, int $size = 14): string
{
    $s = $size;
    $paths = [
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'refresh' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'columns' => '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M12 3v18"/>',
        'rows' => '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 12h18"/>',
        'palette' => '<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'scroll' => '<path d="M8 21h12a2 2 0 0 0 2-2v-2H10v2a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v3h4"/><path d="M19 17V5a2 2 0 0 0-2-2H4"/>',
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'building' => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/>',
        'contact' => '<path d="M17 18a2 2 0 0 0-2-2H9a2 2 0 0 0-2 2"/><rect width="18" height="18" x="3" y="4" rx="2"/><circle cx="12" cy="10" r="2"/><line x1="8" x2="8" y1="2" y2="4"/><line x1="16" x2="16" y1="2" y2="4"/>',
        'calendar' => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
        'file' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/>',
        'package' => '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'printer' => '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
        'qrcode' => '<rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'card' => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'trending' => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
    ];
    $inner = $paths[$name] ?? '';
    return '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;vertical-align:middle;">' . $inner . '</svg>';
}

function brand_logo_html(int $size = 30, string $title = 'ABPTOne Connect', string $subtitle = '', bool $darkBg = true): string
{
    $bgStyle = $darkBg ? 'background:#062B5B;' : 'background:#062B5B;box-shadow:0 1px 4px rgba(6,43,91,0.22);';
    $titleSize = $size > 34 ? '17px' : '13.5px';
    $titleColor = $darkBg ? '#ffffff' : 'var(--ev-blue-700)';
    $subColor = $darkBg ? 'rgba(255,255,255,0.75)' : 'var(--ev-ink-500)';

    $html = '<div class="flex-center" style="gap:9px;">';
    $html .= '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 120 120" fill="none" aria-label="ABPTOne Connect Logo" style="flex-shrink:0;border-radius:22%;' . $bgStyle . '">';
    $html .= '<rect width="120" height="120" rx="26" fill="#062B5B"/>';
    $html .= '<line x1="25" y1="36" x2="50" y2="52" stroke="#ffffff" stroke-width="10" stroke-linecap="round"/>';
    $html .= '<circle cx="22" cy="34" r="12" fill="#ffffff"/>';
    $html .= '<line x1="25" y1="87" x2="47" y2="75" stroke="#ffffff" stroke-width="10" stroke-linecap="round"/>';
    $html .= '<circle cx="22" cy="89" r="12" fill="#ffffff"/>';
    $html .= '<path fill-rule="evenodd" clip-rule="evenodd" d="M55.2 31.5C57.9 26.8 64.7 26.8 67.4 31.5L86.4 64.5C89.1 69.2 85.7 75 80.3 75H42.3C36.9 75 33.5 69.2 36.2 64.5L55.2 31.5ZM59.4 47.2C60.2 45.8 62.3 45.8 63.1 47.2L70.8 60.6C71.6 62 70.6 63.8 69 63.8H53.6C52 63.8 51 62 51.8 60.6L59.4 47.2Z" fill="#ffffff"/>';
    $html .= '<line x1="65" y1="56" x2="96" y2="39" stroke="#ff6b1a" stroke-width="10" stroke-linecap="butt"/>';
    $html .= '<circle cx="98" cy="38" r="13.5" fill="#ff6b1a"/>';
    $html .= '<circle cx="98" cy="38" r="7.2" fill="#062B5B"/>';
    $html .= '</svg>';
    $html .= '<div style="line-height:1.15;">';
    $html .= '<div style="font-weight:800;font-size:' . $titleSize . ';color:' . $titleColor . ';letter-spacing:-0.01em;white-space:nowrap;">' . e($title) . '</div>';
    if ($subtitle !== '') {
        $html .= '<div style="font-size:10.5px;color:' . $subColor . ';">' . e($subtitle) . '</div>';
    }
    $html .= '</div></div>';
    return $html;
}

function render_html_head(string $title, ?array $themeActor = null): void
{
    $vars = resolve_user_theme_css($themeActor);
    $inlineCss = '';
    foreach ($vars as $k => $v) {
        $inlineCss .= $k . ':' . $v . ';';
    }
    ?><!doctype html>
<html lang="en" style="<?= e($inlineCss) ?>">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($title) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(app_url('/assets/icon.svg')) ?>" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Roboto:wght@400;500;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>?v=20261228f" />
  <script>window.APP_BASE = <?= json_encode(APP_BASE) ?>;</script>
  <script src="<?= e(app_url('/assets/js/app.js')) ?>?v=20261228f"></script>
</head>
<body>
<?php
}

function require_staff_shell(): array
{
    try {
        $ctx = get_auth_context();
    } catch (Throwable $e) {
        header('Location: ' . app_url('/login'));
        exit;
    }
    if (!empty($ctx['customer']) && empty($ctx['user'])) {
        header('Location: ' . app_url('/customer'));
        exit;
    }
    if (empty($ctx['user'])) {
        header('Location: ' . app_url('/login'));
        exit;
    }
    if (empty($ctx['user']['onboarding_done'])) {
        header('Location: ' . app_url('/onboarding'));
        exit;
    }
    return $ctx;
}

function render_shell_start(array $ctx, string $currentPath, string $pageTitle = 'ABPTOne Connect'): void
{
    $user = $ctx['user'];
    $org = $ctx['org'];
    $isVertical = (($user['header_layout'] ?? 'horizontal') === 'vertical');
    $parts = preg_split('/\s+/', trim((string)($user['full_name'] ?? 'AB')));
    $initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? '', 0, 1));
    $brandTitle = !empty($org['company_name']) ? substr((string)$org['company_name'], 0, 22) : 'ABPTOne Connect';

    render_html_head($pageTitle . ' — ABPTOne Connect', $user);

    ob_start();
    ?>
    <div class="ev-topbar-right" onclick="event.stopPropagation()">
      <button type="button" class="ev-head-icon" title="<?= $isVertical ? 'Switch to Horizontal Header' : 'Switch to Vertical Sidebar' ?>" onclick="ABPTShell.toggleHeaderMode('<?= $isVertical ? 'horizontal' : 'vertical' ?>')">
        <?= icon_svg($isVertical ? 'columns' : 'rows', 15) ?>
      </button>

      <button type="button" class="ev-head-icon" title="Refresh Current View" onclick="ABPTShell.refresh()">
        <?= icon_svg('refresh', 14) ?>
      </button>

      <div class="notif-wrap">
        <button type="button" class="ev-head-icon" title="Team Notifications" onclick="ABPTShell.toggleNotif()">
          <?= icon_svg('bell', 16) ?>
          <span id="abptNotifBadge" class="notif-badge" style="display:none;">0</span>
        </button>

        <div id="abptNotifDropdown" class="dropdown-menu notif-dropdown" style="display:none;">
          <div class="flex-between" style="padding:8px 12px;border-bottom:1px solid var(--ev-border);">
            <span class="fw-700 fs-12 text-teal">Team Notifications</span>
            <button type="button" class="btn-ghost fs-11" onclick="ABPTShell.markRead(0)">Mark all read</button>
          </div>
          <form onsubmit="ABPTShell.sendPing(event)" style="padding:8px 10px;background:#f8fbff;border-bottom:1px solid var(--ev-border);">
            <div class="flex gap-6">
              <input id="abptPingInput" class="form-input" placeholder="Notify team..." />
              <button type="submit" class="jblue-button">Send</button>
            </div>
          </form>
          <div id="abptNotifList"></div>
        </div>
      </div>

      <div class="account-wrap">
        <button type="button" class="ev-user-btn" onclick="ABPTShell.toggleProfile()">
          <span class="avatar-circle sm" style="background:var(--ev-sky-500);"><?= e($initials) ?></span>
          <?= icon_svg('chevron-down', 13) ?>
        </button>

        <div id="abptProfileMega" class="ev-profile-mega" style="display:none;">
          <div class="ev-profile-left">
            <div class="flex-center mb-12">
              <span class="avatar-circle md" style="background:var(--ev-sky-500);"><?= e($initials) ?></span>
              <div>
                <div class="fw-700" style="font-size:13px;"><?= e($user['full_name']) ?></div>
                <div class="fs-11" style="opacity:0.75;"><?= e($user['email']) ?></div>
              </div>
            </div>
            <div class="ev-profile-meta-row"><span>Role</span><strong><?= e($user['role_name']) ?></strong></div>
            <div class="ev-profile-meta-row"><span>Company</span><strong><?= e($org['company_name'] ?? '') ?></strong></div>
            <div class="ev-profile-meta-row"><span>Code</span><strong><?= e($org['org_code'] ?? '') ?></strong></div>
            <div class="ev-profile-meta-row"><span>Layout</span><strong><?= $isVertical ? 'Vertical' : 'Horizontal' ?></strong></div>
          </div>
          <div class="ev-profile-right">
            <a href="<?= e(app_url('/settings?section=appearance')) ?>" class="dropdown-item"><span>Theme, Font &amp; Header Layout</span><?= icon_svg('palette', 13) ?></a>
            <a href="<?= e(app_url('/settings?section=org')) ?>" class="dropdown-item"><span>Module Settings</span><?= icon_svg('settings', 13) ?></a>
            <a href="<?= e(app_url('/items?tab=setup')) ?>" class="dropdown-item"><span>Item Columns &amp; Locations</span><span>&rsaquo;</span></a>
            <a href="<?= e(app_url('/team?tab=staff')) ?>" class="dropdown-item"><span>Staff, RBAC &amp; Sessions</span><span>&rsaquo;</span></a>
            <a href="<?= e(app_url('/audit-logs')) ?>" class="dropdown-item"><span>System Audit Logs</span><?= icon_svg('scroll', 13) ?></a>
            <button type="button" class="dropdown-item" onclick="ABPTShell.replayTour()"><span>Replay Guided Tour</span><span>&rsaquo;</span></button>
            <button type="button" class="dropdown-item text-red fw-700" onclick="ABPT.logout()"><span>Sign Out</span><span>&rarr;</span></button>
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
          <div class="ev-vsidebar-brand">
            <a href="<?= e(app_url('/dashboard')) ?>"><?= brand_logo_html(28, $brandTitle, '', true) ?></a>
          </div>
          <nav class="ev-vsidebar-nav">
            <div class="ev-vnav-group">Workspace</div>
            <a href="<?= e(app_url('/dashboard')) ?>" class="ev-vnav-item <?= $currentPath === '/dashboard' ? 'active' : '' ?>"><?= icon_svg('dashboard', 14) ?> Dashboard</a>
            <a href="<?= e(app_url('/leads')) ?>" class="ev-vnav-item <?= $currentPath === '/leads' ? 'active' : '' ?>"><?= icon_svg('users', 14) ?> Leads Pipeline</a>
            <a href="<?= e(app_url('/accounts')) ?>" class="ev-vnav-item <?= $currentPath === '/accounts' ? 'active' : '' ?>"><?= icon_svg('building', 14) ?> Accounts</a>
            <a href="<?= e(app_url('/contacts')) ?>" class="ev-vnav-item <?= $currentPath === '/contacts' ? 'active' : '' ?>"><?= icon_svg('contact', 14) ?> Contacts</a>
            <a href="<?= e(app_url('/followups')) ?>" class="ev-vnav-item <?= $currentPath === '/followups' ? 'active' : '' ?>"><?= icon_svg('calendar', 14) ?> Follow-Ups</a>
            <div class="ev-vnav-group">Commercial &amp; Catalog</div>
            <a href="<?= e(app_url('/quotes')) ?>" class="ev-vnav-item <?= $currentPath === '/quotes' ? 'active' : '' ?>"><?= icon_svg('file', 14) ?> Quotations</a>
            <a href="<?= e(app_url('/invoices')) ?>" class="ev-vnav-item <?= $currentPath === '/invoices' ? 'active' : '' ?>"><?= icon_svg('file', 14) ?> Invoices &amp; Tickets</a>
            <a href="<?= e(app_url('/items')) ?>" class="ev-vnav-item <?= $currentPath === '/items' ? 'active' : '' ?>"><?= icon_svg('package', 14) ?> Item Master</a>
            <div class="ev-vnav-group">Governance</div>
            <a href="<?= e(app_url('/team')) ?>" class="ev-vnav-item <?= $currentPath === '/team' ? 'active' : '' ?>"><?= icon_svg('shield', 14) ?> Staff &amp; RBAC</a>
            <a href="<?= e(app_url('/audit-logs')) ?>" class="ev-vnav-item <?= $currentPath === '/audit-logs' ? 'active' : '' ?>"><?= icon_svg('scroll', 14) ?> Audit Logs</a>
            <a href="<?= e(app_url('/settings?section=appearance')) ?>" class="ev-vnav-item <?= $currentPath === '/settings' ? 'active' : '' ?>"><?= icon_svg('settings', 14) ?> Theme &amp; Settings</a>
          </nav>
        </aside>
      <?php endif; ?>

      <div class="ev-main-col">
        <?php if ($isVertical): ?>
          <header class="ev-vtopbar">
            <div class="flex-center">
              <span class="jstatus-pill pill-navy"><?= e($user['role_name']) ?></span>
              <span class="fs-12 text-muted"><?= e($org['company_name'] ?? '') ?></span>
            </div>
            <?= $utilityHtml ?>
          </header>
        <?php else: ?>
          <header class="ev-topbar">
            <div class="ev-topbar-left">
              <a href="<?= e(app_url('/dashboard')) ?>" style="margin-right:6px;"><?= brand_logo_html(30, $brandTitle, '', true) ?></a>
              <nav class="ev-head-nav">
                <div class="ev-menu-wrap">
                  <a href="<?= e(app_url('/dashboard')) ?>" class="ev-menu-btn <?= $currentPath === '/dashboard' ? 'active' : '' ?>">Dashboard</a>
                </div>
                <div class="ev-menu-wrap">
                  <button type="button" class="ev-menu-btn <?= in_array($currentPath, ['/leads', '/accounts', '/contacts', '/followups'], true) ? 'active' : '' ?>">
                    <span>CRM</span><?= icon_svg('chevron-down', 12) ?>
                  </button>
                  <div class="ev-head-dropdown">
                    <a href="<?= e(app_url('/leads')) ?>" class="dropdown-item"><span>Leads Pipeline</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/accounts')) ?>" class="dropdown-item"><span>Accounts</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/contacts')) ?>" class="dropdown-item"><span>Contacts</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/followups')) ?>" class="dropdown-item"><span>Follow-Up Queue</span><span>&rsaquo;</span></a>
                  </div>
                </div>
                <div class="ev-menu-wrap">
                  <button type="button" class="ev-menu-btn <?= in_array($currentPath, ['/quotes', '/invoices'], true) ? 'active' : '' ?>">
                    <span>Quotes &amp; Invoices</span><?= icon_svg('chevron-down', 12) ?>
                  </button>
                  <div class="ev-head-dropdown">
                    <a href="<?= e(app_url('/quotes')) ?>" class="dropdown-item"><span>Quotations</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/invoices?tab=invoices')) ?>" class="dropdown-item"><span>Invoices &amp; Balance Payments</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/invoices?tab=tickets')) ?>" class="dropdown-item"><span>Customer Support Tickets</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/invoices?tab=portals')) ?>" class="dropdown-item"><span>Customer Portal Logins</span><span>&rsaquo;</span></a>
                  </div>
                </div>
                <div class="ev-menu-wrap">
                  <button type="button" class="ev-menu-btn <?= $currentPath === '/items' ? 'active' : '' ?>">
                    <span>Item Master</span><?= icon_svg('chevron-down', 12) ?>
                  </button>
                  <div class="ev-head-dropdown">
                    <a href="<?= e(app_url('/items?tab=catalog')) ?>" class="dropdown-item"><span>Item Catalog &amp; Barcodes</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/items?tab=locations')) ?>" class="dropdown-item"><span>Warehouse Location Map</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/items?tab=movements')) ?>" class="dropdown-item"><span>Inward / Outward Log</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/items?tab=setup')) ?>" class="dropdown-item"><span>Excel Upload &amp; Format</span><span>&rsaquo;</span></a>
                  </div>
                </div>
                <div class="ev-menu-wrap">
                  <button type="button" class="ev-menu-btn <?= in_array($currentPath, ['/team', '/audit-logs', '/settings'], true) ? 'active' : '' ?>">
                    <span>Team &amp; Logs</span><?= icon_svg('chevron-down', 12) ?>
                  </button>
                  <div class="ev-head-dropdown">
                    <a href="<?= e(app_url('/team?tab=staff')) ?>" class="dropdown-item"><span>Staff &amp; Role Matrix</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/team?tab=rbac')) ?>" class="dropdown-item"><span>RBAC Permissions</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/team?tab=sessions')) ?>" class="dropdown-item"><span>Active Sessions</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/audit-logs')) ?>" class="dropdown-item"><span>System Audit Logs</span><span>&rsaquo;</span></a>
                    <a href="<?= e(app_url('/settings?section=appearance')) ?>" class="dropdown-item"><span>Theme &amp; Settings</span><span>&rsaquo;</span></a>
                  </div>
                </div>
              </nav>
            </div>
            <?= $utilityHtml ?>
          </header>
        <?php endif; ?>

        <main class="main-viewport">
<?php
}

function render_shell_end(array $ctx): void
{
    $user = $ctx['user'];
    $showTour = empty($user['tutorial_done']);
    ?>
        </main>

        <footer class="ev-footer">
          <div class="ev-footer-left">
            <span class="jstatus-pill pill-cyan">Live MySQL</span>
            <a href="<?= e(app_url('/leads')) ?>" class="footer-link">Leads</a>
            <a href="<?= e(app_url('/followups')) ?>" class="footer-link">Follow-Ups</a>
            <a href="<?= e(app_url('/quotes')) ?>" class="footer-link">Quotations</a>
            <a href="<?= e(app_url('/items')) ?>" class="footer-link">Item Master</a>
            <a href="<?= e(app_url('/settings?section=appearance')) ?>" class="footer-link">Theme &amp; Layout</a>
          </div>
          <div class="ev-footer-right">
            <a href="<?= e(app_url('/leads?action=new')) ?>" class="footer-tool-btn">+ Lead</a>
            <a href="<?= e(app_url('/quotes?action=new')) ?>" class="footer-tool-btn">+ Quote</a>
            <a href="<?= e(app_url('/items?tab=setup')) ?>" class="footer-tool-btn">Excel Upload</a>
          </div>
        </footer>
      </div>
    </div>

    <!-- Skippable Guided Tour Modal -->
    <div id="abptTourModal" class="modal-backdrop" style="align-items:flex-end;padding-bottom:56px;display:<?= $showTour ? 'flex' : 'none' ?>;">
      <div class="modal-card" style="border-top:4px solid var(--ev-blue-700);max-width:460px;">
        <div class="modal-body">
          <div class="flex-between mb-8">
            <span id="abptTourStepPill" class="jstatus-pill pill-info">Guided Tour 1 / 4</span>
            <button type="button" class="btn-ghost" onclick="ABPTShell.dismissTour(true)"><?= icon_svg('x', 15) ?></button>
          </div>
          <h3 id="abptTourTitle" style="margin:0 0 6px;font-size:15px;color:var(--ev-blue-700);"></h3>
          <p id="abptTourDesc" class="fs-12 text-muted" style="margin:0 0 14px;"></p>
          <div class="flex-between">
            <button id="abptTourPrevBtn" type="button" class="jblue-outline-button" onclick="ABPTShell.prevTour()">Previous</button>
            <div class="flex gap-8" style="margin-left:auto;">
              <button type="button" class="btn-ghost" onclick="ABPTShell.dismissTour(true)">Skip Tour</button>
              <button id="abptTourNextBtn" type="button" class="jblue-button" onclick="ABPTShell.nextTour()">Next &rarr;</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

    <script>
      (function () {
        const TOUR_STEPS = [
          { title: '1. Role-Specific Dashboard', desc: 'Every role (SuperAdmin, Admin, Director, SalesManager, SalesPerson, QuotationMaker, ItemMasterManager) sees its own focused workspace.', href: '/dashboard' },
          { title: '2. High-Speed Leads Pipeline (1k-2k/mo)', desc: 'Switch instantly between Chevron Accordion, Small Table, Grid Cards, or Drag-and-Drop Kanban synced to URL query params.', href: '/leads?view=accordion' },
          { title: '3. Personal Theme, Font Size & Header Mode', desc: 'Pick your personal color palette and toggle between Horizontal Top Header or Vertical Left Sidebar anytime.', href: '/settings?section=appearance' },
          { title: '4. Item Master, Locations & Quotations', desc: 'Upload Excel/CSV items with bin locations, print barcodes, and convert RFQs into Quotations in seconds.', href: '/items?tab=setup' },
        ];
        let tourIdx = 0;

        function renderTour() {
          const s = TOUR_STEPS[tourIdx];
          document.getElementById('abptTourStepPill').textContent = 'Guided Tour ' + (tourIdx + 1) + ' / ' + TOUR_STEPS.length;
          document.getElementById('abptTourTitle').textContent = s.title;
          document.getElementById('abptTourDesc').textContent = s.desc;
          document.getElementById('abptTourPrevBtn').style.display = tourIdx === 0 ? 'none' : '';
          document.getElementById('abptTourNextBtn').textContent = tourIdx === TOUR_STEPS.length - 1 ? 'Finish Tour' : 'Next →';
        }
        renderTour();

        async function loadNotifs() {
          try {
            const d = await ABPT.api('/api/admin?resource=notifications');
            if (!d.ok) return;
            const badge = document.getElementById('abptNotifBadge');
            if (d.unread > 0) {
              badge.textContent = d.unread;
              badge.style.display = 'flex';
            } else {
              badge.style.display = 'none';
            }
            const listEl = document.getElementById('abptNotifList');
            const notifs = d.notifications || [];
            if (!notifs.length) {
              listEl.innerHTML = '<div class="text-muted fs-12" style="padding:18px;text-align:center;">No notifications yet.</div>';
              return;
            }
            listEl.innerHTML = notifs.map((n) => (
              '<div class="notif-item ' + (!Number(n.is_read) ? 'unread' : '') + '" onclick="ABPTShell.openNotif(' + Number(n.id) + ', ' + JSON.stringify(n.route || '') + ')">' +
              '<div class="flex-between mb-4"><strong>' + ABPT.esc(n.title) + '</strong><span class="jstatus-pill pill-info">' + ABPT.esc(n.category) + '</span></div>' +
              '<div class="text-muted">' + ABPT.esc(n.message) + '</div></div>'
            )).join('');
          } catch {}
        }

        window.ABPTShell = {
          refresh() {
            if (typeof window.ABPT_PAGE_REFRESH === 'function') window.ABPT_PAGE_REFRESH();
            else window.location.reload();
            loadNotifs();
            ABPT.toast('Refreshed');
          },
          toggleNotif() {
            const el = document.getElementById('abptNotifDropdown');
            const prof = document.getElementById('abptProfileMega');
            prof.style.display = 'none';
            const open = el.style.display === 'none';
            el.style.display = open ? 'block' : 'none';
            if (open) loadNotifs();
          },
          toggleProfile() {
            const el = document.getElementById('abptProfileMega');
            const notif = document.getElementById('abptNotifDropdown');
            notif.style.display = 'none';
            el.style.display = el.style.display === 'none' ? 'grid' : 'none';
          },
          async sendPing(e) {
            e.preventDefault();
            const inp = document.getElementById('abptPingInput');
            const msg = inp.value.trim();
            if (!msg) return;
            await ABPT.api('/api/admin', { method: 'POST', body: { action: 'notifications_broadcast', message: msg } });
            inp.value = '';
            ABPT.toast('Team notification sent!');
            loadNotifs();
          },
          async markRead(id) {
            await ABPT.api('/api/admin', { method: 'POST', body: { action: 'notifications_read', id: id || 0 } });
            loadNotifs();
          },
          async openNotif(id, route) {
            await ABPT.api('/api/admin', { method: 'POST', body: { action: 'notifications_read', id } });
            document.getElementById('abptNotifDropdown').style.display = 'none';
            if (route) window.location.href = ABPT.url(route);
            else loadNotifs();
          },
          async toggleHeaderMode(next) {
            await ABPT.updatePreferences({ header_layout: next });
            ABPT.toast('Switched to ' + (next === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header'));
            window.location.reload();
          },
          replayTour() {
            document.getElementById('abptProfileMega').style.display = 'none';
            tourIdx = 0;
            renderTour();
            document.getElementById('abptTourModal').style.display = 'flex';
          },
          prevTour() {
            if (tourIdx > 0) {
              tourIdx--;
              window.location.href = ABPT.url(TOUR_STEPS[tourIdx].href);
            }
          },
          nextTour() {
            if (tourIdx < TOUR_STEPS.length - 1) {
              tourIdx++;
              renderTour();
            } else {
              this.dismissTour(false);
            }
          },
          async dismissTour(skipped) {
            document.getElementById('abptTourModal').style.display = 'none';
            await ABPT.api('/api/auth', { method: 'POST', body: { action: 'finish_tutorial', skipped: !!skipped } });
          }
        };

        window.addEventListener('click', () => {
          const n = document.getElementById('abptNotifDropdown');
          const p = document.getElementById('abptProfileMega');
          if (n) n.style.display = 'none';
          if (p) p.style.display = 'none';
        });

        loadNotifs();
        setInterval(loadNotifs, 20000);
      })();
    </script>
    <?php render_help_widget(true, $user['email'] ?? ''); ?>
</body>
</html>
<?php
}

function render_help_widget(bool $aboveFooter = false, string $contactHint = ''): void
{
    $bottomPx = $aboveFooter ? '46px' : '20px';
    ?>
<style>
  .abpt-help-wrap {
    position: fixed; right: 20px; bottom: <?= $bottomPx ?>; z-index: 1200;
    display: flex; flex-direction: column; align-items: flex-end; gap: 10px;
    font-family: 'Manrope', 'Commissioner', sans-serif;
  }
  .abpt-help-btn {
    display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px;
    border-radius: 999px; border: none; background: #00478F; color: #ffffff;
    font-size: 13px; font-weight: 700; cursor: pointer;
    box-shadow: 0 8px 24px rgba(6, 43, 91, 0.28); transition: background 0.15s ease, transform 0.15s ease;
  }
  .abpt-help-btn:hover { background: #0A5EB8; transform: translateY(-1px); }
  .abpt-help-win {
    width: 340px; max-width: calc(100vw - 28px); background: #ffffff;
    border: 1px solid #C2C6D4; border-radius: 10px; overflow: hidden;
    box-shadow: 0 18px 40px rgba(6, 43, 91, 0.24); display: none; flex-direction: column;
  }
  .abpt-help-win.open { display: flex; }
  .abpt-help-head {
    background: #062B5B; color: #ffffff; padding: 11px 14px;
    display: flex; align-items: center; justify-content: space-between;
  }
  .abpt-help-msgs {
    padding: 12px; background: #F4F7FB; height: 230px; overflow-y: auto;
    display: flex; flex-direction: column; gap: 8px; font-size: 12px;
  }
  .abpt-hb { max-width: 85%; padding: 8px 11px; border-radius: 8px; line-height: 1.4; }
  .abpt-hb.bot { align-self: flex-start; background: #ffffff; color: #181C1F; border: 1px solid #DCE4F0; border-top-left-radius: 2px; }
  .abpt-hb.usr { align-self: flex-end; background: #00478F; color: #ffffff; border-top-right-radius: 2px; }
  .abpt-help-chips { padding: 7px 10px; background: #ffffff; border-top: 1px solid #E5E8EC; display: flex; flex-wrap: wrap; gap: 5px; }
  .abpt-hchip {
    border: none; border-radius: 999px; background: #D7E2FF; color: #00478F;
    font-size: 11px; font-weight: 600; padding: 4px 9px; cursor: pointer;
  }
  .abpt-hchip:hover { background: #C2D4FF; }
  .abpt-help-form { padding: 8px 10px; background: #ffffff; border-top: 1px solid #C2C6D4; display: flex; gap: 6px; }
  .abpt-help-input {
    flex: 1; padding: 6px 10px; border: 1px solid #C2C6D4; border-radius: 6px;
    font-size: 12px; color: #181C1F; outline: none;
  }
  .abpt-help-input:focus { border-color: #00478F; }
  .abpt-help-send {
    padding: 6px 12px; border: none; border-radius: 6px; background: #00478F;
    color: #ffffff; font-size: 12px; font-weight: 600; cursor: pointer;
  }
</style>
<div id="abptGlobalHelpWrap" class="abpt-help-wrap">
  <div id="abptGlobalHelpWin" class="abpt-help-win" role="dialog" aria-label="ABPTOne Connect Help">
    <div class="abpt-help-head">
      <div style="display:flex;align-items:center;gap:8px;">
        <span style="width:9px;height:9px;border-radius:50%;background:#34d399;display:inline-block;"></span>
        <div>
          <div style="font-size:13px;font-weight:700;line-height:1.2;">ABPTOne Connect Help</div>
          <div style="font-size:10.5px;color:#C2C6D4;">Portal Assistance &amp; Admin Support</div>
        </div>
      </div>
      <button type="button" onclick="ABPT_HELP.toggle(false)" style="background:none;border:none;color:#fff;font-size:18px;cursor:pointer;line-height:1;" aria-label="Close help">&times;</button>
    </div>
    <div id="abptGlobalHelpMsgs" class="abpt-help-msgs">
      <div class="abpt-hb bot">Hi! Need help with orders, invoices, or account access? Ask a question below or contact your System Administrator.</div>
    </div>
    <div class="abpt-help-chips">
      <button type="button" class="abpt-hchip" onclick="ABPT_HELP.send('How to track orders & invoices?')">Orders &amp; Invoices</button>
      <button type="button" class="abpt-hchip" onclick="ABPT_HELP.send('Forgot Password')">Forgot Password</button>
      <button type="button" class="abpt-hchip" onclick="ABPT_HELP.send('Need System Admin contact')">Contact Admin</button>
    </div>
    <form class="abpt-help-form" onsubmit="ABPT_HELP.submit(event)">
      <input id="abptGlobalHelpInput" type="text" class="abpt-help-input" placeholder="Type your query..." required />
      <button type="submit" class="abpt-help-send">Send</button>
    </form>
  </div>
  <button type="button" class="abpt-help-btn" onclick="ABPT_HELP.toggle()">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    <span>Help</span>
  </button>
</div>
<script>
  window.ABPT_HELP = {
    contact: <?= json_encode($contactHint) ?>,
    toggle(force) {
      const win = document.getElementById('abptGlobalHelpWin');
      const open = typeof force === 'boolean' ? force : !win.classList.contains('open');
      win.classList.toggle('open', open);
      if (open) setTimeout(() => document.getElementById('abptGlobalHelpInput').focus(), 40);
    },
    append(text, isUser) {
      const box = document.getElementById('abptGlobalHelpMsgs');
      const div = document.createElement('div');
      div.className = 'abpt-hb ' + (isUser ? 'usr' : 'bot');
      div.textContent = text;
      box.appendChild(div);
      box.scrollTop = box.scrollHeight;
    },
    async send(msg) {
      this.append(msg, true);
      const d = await ABPT.api('/api/auth', {
        method: 'POST',
        body: { action: 'help_chat', message: msg, contact: this.contact || 'Portal User' },
      });
      this.append(d.reply || 'Thanks! Please contact your System Administrator for further assistance.', false);
    },
    async submit(e) {
      e.preventDefault();
      const inp = document.getElementById('abptGlobalHelpInput');
      const v = inp.value.trim();
      if (!v) return;
      inp.value = '';
      await this.send(v);
    }
  };
</script>
<?php
}
