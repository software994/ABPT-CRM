<?php
/*
 * index.php — Login Page (matches new3/index.php)
 * Also forwards legacy clean URLs (/login, /customer, /api/*) so old bookmarks keep working.
 */

require_once __DIR__ . '/include/session.php';

$reqUriRaw = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$reqUri = parse_url($reqUriRaw, PHP_URL_PATH);
if (!$reqUri) {
    $reqUri = '/';
}
$relPath = (APP_BASE !== '' && strpos($reqUri, APP_BASE) === 0) ? substr($reqUri, strlen(APP_BASE)) : $reqUri;
$relPath = '/' . ltrim($relPath, '/');
if ($relPath !== '/' && substr($relPath, -1) === '/') {
    $relPath = rtrim($relPath, '/');
}

if (php_sapi_name() === 'cli-server' && $relPath !== '/' && is_file(__DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $relPath))) {
    return false;
}

/* --- Legacy URL compatibility (keeps /api/*, /customer, /login working) --- */
if ($relPath === '/api/auth') {
    require __DIR__ . '/chk_login.php';
    exit;
}
$legacyAjaxMap = array(
    '/api/preferences'        => 'preferences',
    '/api/customer/dashboard' => 'dashboard',
    '/api/customer/invoices'  => 'invoices',
    '/api/customer/orders'    => 'orders',
    '/api/customer/analytics' => 'analytics',
    '/api/customer/profile'   => 'profile',
);
if (isset($legacyAjaxMap[$relPath])) {
    if ($relPath === '/api/customer/invoices' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $_REQUEST['ajax'] = 'invoice_detail';
    } elseif ($relPath === '/api/customer/invoices' && !empty($_GET['pdf'])) {
        $_REQUEST['ajax'] = 'invoice_pdf';
    } else {
        $_REQUEST['ajax'] = $legacyAjaxMap[$relPath];
    }
    require __DIR__ . '/index_user.php';
    exit;
}
if (strpos($relPath, '/api/') === 0) {
    json_out(array('ok' => false, 'error' => 'API endpoint not found'), 404);
}
if ($relPath === '/customer' || $relPath === '/dashboard') {
    $tab = isset($_GET['tab']) ? strtolower(trim((string)$_GET['tab'])) : 'dashboard';
    $_GET['page'] = $tab;
    require __DIR__ . '/index_user.php';
    exit;
}
if (strpos($relPath, '/customer/') === 0) {
    $_GET['page'] = strtolower(trim(substr($relPath, 10)));
    require __DIR__ . '/index_user.php';
    exit;
}

/* --- Unknown route 404 --- */
if ($relPath !== '/' && $relPath !== '/index.php' && $relPath !== '/login') {
    http_response_code(404);
    require_once __DIR__ . '/include/header.php';
    render_html_head('404 — ABPTOne Connect', 'error-page-body');
    ?>
  <div class="card card-body error-page-card">
    <h2 class="error-page-title">Page Not Found</h2>
    <p class="text-muted mb-12">The requested route <code><?php echo e($relPath); ?></code> does not exist.</p>
    <a href="<?php echo e(app_url('/index.php')); ?>" class="jblue-button">Return to ABPTOne Connect</a>
  </div>
</body>
</html>
    <?php
    exit;
}

/* --- Already logged in? Redirect straight to Dashboard --- */
$dbError = null;
try {
    $ctx = get_auth_context();
    if (!empty($ctx['customer'])) {
        header('Location: ' . app_url('/index_user.php?page=dashboard'));
        exit;
    }
} catch (Exception $e) {
    $dbError = format_db_error($e);
}

$modeRaw = isset($_GET['mode']) ? $_GET['mode'] : 'customer';
$mode = ($modeRaw === 'vendor') ? 'vendor' : 'customer';

require_once __DIR__ . '/include/header.php';
require_once __DIR__ . '/include/footer.php';

render_html_head('ABPTOne Connect — Customer & Vendor Portal Login', 'login-body');
?>
  <div class="login-grid">

    <!-- Left Deep Navy Panel -->
    <section class="login-left">
      <div class="login-left-inner">

        <!-- Brand Header (Desktop) -->
        <div class="login-brand-desktop">
          <?php echo brand_logo_html(42, 'ABPTOne Connect', 'Customer & Vendor Portal', true); ?>
        </div>

        <!-- Headline + Animated Wireframe Row -->
        <div class="login-hero-row">
          <div class="login-hero-copy">
            <h1 class="login-hero-title">
              One Connected Platform for Customers, Vendors &amp; ABPTOne
            </h1>
            <p class="login-hero-desc">
              Track orders, invoices, payments, and technical documents in one secure, role-based workspace.
            </p>
          </div>
          <div class="login-hero-art-col">
            <div class="login-wireframe-box">
              <div class="abpt-wireframe-stage">
                <svg class="abpt-wireframe-svg" viewBox="0 0 720 402" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="ABPTOne Connect Animated Gas Lab and Instrumentation Wireframe">
                  <defs>
                    <pattern id="isoGrid" width="48" height="28" patternUnits="userSpaceOnUse">
                      <path d="M 24 0 L 48 14 L 24 28 L 0 14 Z" stroke="#38BDF8" stroke-opacity="0.14" stroke-width="0.75" fill="none" />
                    </pattern>
                    <pattern id="labFloorGrid" width="16" height="9.2" patternUnits="userSpaceOnUse">
                      <path d="M 8 0 L 16 4.6 L 8 9.2 L 0 4.6 Z" stroke="#38BDF8" stroke-opacity="0.16" stroke-width="0.6" fill="none" />
                    </pattern>
                    <radialGradient id="gridMaskGrad" cx="50%" cy="52%" r="48%">
                      <stop offset="0%" stop-color="#FFFFFF" stop-opacity="1" />
                      <stop offset="65%" stop-color="#FFFFFF" stop-opacity="0.6" />
                      <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0" />
                    </radialGradient>
                    <mask id="gridMask">
                      <rect width="720" height="402" fill="url(#gridMaskGrad)" />
                    </mask>
                    <linearGradient id="scanGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                      <stop offset="0%" stop-color="#38BDF8" stop-opacity="0" />
                      <stop offset="50%" stop-color="#A855F7" stop-opacity="0.22" />
                      <stop offset="100%" stop-color="#38BDF8" stop-opacity="0" />
                    </linearGradient>
                    <linearGradient id="holoGrad" x1="0%" y1="100%" x2="0%" y2="0%">
                      <stop offset="0%" stop-color="#38BDF8" stop-opacity="0.65" />
                      <stop offset="55%" stop-color="#A855F7" stop-opacity="0.35" />
                      <stop offset="100%" stop-color="#EC4899" stop-opacity="0" />
                    </linearGradient>
                    <linearGradient id="colorfulTrace" x1="0%" y1="0%" x2="100%" y2="100%">
                      <stop offset="0%" stop-color="#38BDF8" />
                      <stop offset="50%" stop-color="#A855F7" />
                      <stop offset="100%" stop-color="#FF6B2B" />
                    </linearGradient>
                    <linearGradient id="labTrace" x1="0%" y1="0%" x2="100%" y2="100%">
                      <stop offset="0%" stop-color="#10B981" />
                      <stop offset="45%" stop-color="#38BDF8" />
                      <stop offset="75%" stop-color="#A855F7" />
                      <stop offset="100%" stop-color="#FF6B2B" />
                    </linearGradient>
                    <linearGradient id="glassPane" x1="0%" y1="0%" x2="100%" y2="100%">
                      <stop offset="0%" stop-color="#BAE6FD" stop-opacity="0.22" />
                      <stop offset="50%" stop-color="#38BDF8" stop-opacity="0.06" />
                      <stop offset="100%" stop-color="#A855F7" stop-opacity="0.16" />
                    </linearGradient>
                    <filter id="neonGlow" x="-30%" y="-30%" width="160%" height="160%">
                      <feGaussianBlur stdDeviation="3.2" result="blur" />
                      <feMerge>
                        <feMergeNode in="blur" />
                        <feMergeNode in="SourceGraphic" />
                      </feMerge>
                    </filter>
                  </defs>

                  <g mask="url(#gridMask)">
                    <rect width="720" height="402" fill="url(#isoGrid)" />
                    <rect class="scan-beam" x="0" y="0" width="140" height="402" fill="url(#scanGrad)" />
                  </g>

                  <g stroke-linecap="round" stroke-linejoin="round">
                    <path d="M 315 139 L 278 161 Q 272 165 278 171 L 332 203" stroke="#EC4899" stroke-opacity="0.35" stroke-width="2.5" />
                    <path d="M 405 139 L 442 161 Q 448 165 442 171 L 388 203" stroke="#0EA5E9" stroke-opacity="0.4" stroke-width="2.5" />
                    <path d="M 334 217 L 274 252" stroke="#10B981" stroke-opacity="0.4" stroke-width="2.5" />
                    <path d="M 386 217 L 452 256" stroke="#A855F7" stroke-opacity="0.4" stroke-width="2.5" />
                    <path d="M 360 226 L 408 254 L 360 282 L 312 254 Z" stroke="#38BDF8" stroke-opacity="0.3" stroke-width="1.4" />
                  </g>

                  <g filter="url(#neonGlow)" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M 315 139 L 278 161 Q 272 165 278 171 L 332 203" stroke="#FF6B2B" stroke-width="2.8" class="beam-orange" />
                    <path d="M 405 139 L 442 161 Q 448 165 442 171 L 388 203" stroke="#38BDF8" stroke-width="2.8" class="beam-cyan" />
                    <path d="M 334 217 L 274 252" stroke="#10B981" stroke-width="2.8" class="beam-emerald" />
                    <path d="M 386 217 L 452 256" stroke="#EC4899" stroke-width="2.8" class="beam-violet" />
                    <path d="M 360 226 L 408 254 L 360 282 L 312 254 Z" stroke="#FBBF24" stroke-width="1.9" class="beam-loop" />
                  </g>

                  <polygon class="hub-ripple-1" points="360,180 404,206 360,232 316,206" stroke="#38BDF8" stroke-width="1.4" fill="none" />
                  <polygon class="hub-ripple-2" points="360,180 404,206 360,232 316,206" stroke="#EC4899" stroke-width="1.1" fill="none" />

                  <g class="base-float-top">
                    <polygon points="360,74 436,118 360,162 284,118" fill="#0B3B75" fill-opacity="0.78" stroke="#38BDF8" stroke-opacity="0.45" stroke-width="1.2" />
                    <polygon points="284,118 360,162 360,171 284,127" fill="#06234A" />
                    <polygon points="436,118 360,162 360,171 436,127" fill="#082D5E" />
                    <polygon points="360,74 436,118 360,162 284,118" stroke="url(#colorfulTrace)" stroke-width="2.2" filter="url(#neonGlow)" class="pad-trace" />
                    <path d="M 318 118 L 318 106 L 368 106 L 368 126 M 368 114 L 398 114 L 398 126" stroke="#BAE6FD" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
                    <circle cx="378" cy="108" r="8" fill="#0A3870" stroke="#10B981" stroke-width="1.5" />
                    <line x1="378" y1="95" x2="378" y2="108" stroke="#BAE6FD" stroke-width="1.5" />
                    <ellipse cx="378" cy="95" rx="9" ry="3.5" stroke="#FF6B2B" stroke-width="1.5" fill="#062B5B" />
                    <line x1="344" y1="89" x2="344" y2="106" stroke="#BAE6FD" stroke-width="2.2" />
                    <circle cx="344" cy="71" r="18" fill="#082E61" stroke="#38BDF8" stroke-width="1.8" />
                    <circle cx="344" cy="71" r="13.5" fill="#E0F2FE" fill-opacity="0.95" stroke="#38BDF8" stroke-width="1" />
                    <path d="M 335 76 A 10 10 0 0 1 344 61" stroke="#10B981" stroke-width="1.6" fill="none" />
                    <path d="M 344 61 A 10 10 0 0 1 353 76" stroke="#FF6B2B" stroke-width="1.6" fill="none" />
                    <line x1="344" y1="71" x2="344" y2="61" stroke="#EC4899" stroke-width="1.9" stroke-linecap="round" class="gauge-needle" />
                    <circle cx="344" cy="71" r="2.3" fill="#062B5B" />
                  </g>

                  <g class="base-float-hub">
                    <rect x="334" y="154" width="52" height="46" fill="url(#holoGrad)" class="holo-shimmer" />
                    <polygon points="360,180 404,206 360,232 316,206" fill="#0D4385" fill-opacity="0.92" stroke="#7DD3FC" stroke-width="1.5" />
                    <polygon points="316,206 360,232 360,241 316,215" fill="#06234A" />
                    <polygon points="404,206 360,232 360,241 404,215" fill="#082D5E" />
                    <polygon points="360,192 384,206 360,220 336,206" fill="#A855F7" fill-opacity="0.28" stroke="url(#colorfulTrace)" stroke-width="1.6" filter="url(#neonGlow)" />
                  </g>

                  <g class="base-float-lab">
                    <polygon points="224,238 322,294 224,350 126,294" fill="#093469" fill-opacity="0.86" stroke="#38BDF8" stroke-opacity="0.45" stroke-width="1.2" />
                    <polygon points="224,244 312,294 224,344 136,294" fill="url(#labFloorGrid)" stroke="#10B981" stroke-opacity="0.28" stroke-width="0.8" />
                    <polygon points="126,294 224,350 224,360 126,304" fill="#051F42" />
                    <polygon points="322,294 224,350 224,360 322,304" fill="#072957" />
                    <polygon points="224,238 322,294 224,350 126,294" stroke="url(#labTrace)" stroke-width="2.2" filter="url(#neonGlow)" class="pad-trace pad-trace-delay-1" />
                    <circle cx="126" cy="294" r="2.2" fill="#10B981" class="led-blink-1" />
                    <circle cx="322" cy="294" r="2.2" fill="#38BDF8" class="led-blink-2" />
                    <circle cx="224" cy="350" r="2.2" fill="#FF6B2B" class="led-blink-1" />
                    <g>
                      <polygon points="146,288 192,262 204,269 158,295" fill="#0D407D" stroke="#38BDF8" stroke-opacity="0.55" stroke-width="0.9" />
                      <line x1="150" y1="274" x2="196" y2="248" stroke="#7DD3FC" stroke-width="1.2" stroke-opacity="0.7" />
                      <rect x="152" y="258" width="9" height="27" rx="4" fill="#0B3B75" stroke="#38BDF8" stroke-width="1.1" />
                      <rect x="152" y="264" width="9" height="4" fill="#38BDF8" fill-opacity="0.85" />
                      <rect x="155" y="253" width="3" height="5" fill="#BAE6FD" />
                      <circle cx="156.5" cy="251" r="2.5" fill="#041E3E" stroke="#38BDF8" stroke-width="0.9" />
                      <rect x="164" y="251" width="9" height="27" rx="4" fill="#114687" stroke="#FF6B2B" stroke-width="1.1" />
                      <rect x="164" y="257" width="9" height="4" fill="#FF6B2B" fill-opacity="0.9" />
                      <rect x="167" y="246" width="3" height="5" fill="#FDBA74" />
                      <circle cx="168.5" cy="244" r="2.5" fill="#041E3E" stroke="#FF6B2B" stroke-width="0.9" />
                      <rect x="176" y="244" width="9" height="27" rx="4" fill="#0B3B75" stroke="#10B981" stroke-width="1.1" />
                      <rect x="176" y="250" width="9" height="4" fill="#10B981" fill-opacity="0.9" />
                      <rect x="179" y="239" width="3" height="5" fill="#A7F3D0" />
                      <circle cx="180.5" cy="237" r="2.5" fill="#041E3E" stroke="#10B981" stroke-width="0.9" />
                      <rect x="188" y="237" width="9" height="27" rx="4" fill="#114687" stroke="#A855F7" stroke-width="1.1" />
                      <rect x="188" y="243" width="9" height="4" fill="#A855F7" fill-opacity="0.9" />
                      <rect x="191" y="232" width="3" height="5" fill="#E9D5FF" />
                      <circle cx="192.5" cy="230" r="2.5" fill="#041E3E" stroke="#A855F7" stroke-width="0.9" />
                    </g>
                    <g>
                      <path d="M 156.5 248.5 L 156.5 242 L 204 215 L 222 225 L 222 252" stroke="#38BDF8" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" fill="none" />
                      <path d="M 168.5 241.5 L 168.5 235" stroke="#FF6B2B" stroke-width="1.2" fill="none" />
                      <path d="M 180.5 234.5 L 180.5 228" stroke="#10B981" stroke-width="1.2" fill="none" />
                      <path d="M 192.5 227.5 L 192.5 221" stroke="#A855F7" stroke-width="1.2" fill="none" />
                      <path d="M 156.5 248.5 L 156.5 242 L 204 215 L 222 225 L 222 252" stroke="#FBBF24" stroke-width="1.9" stroke-linecap="round" class="gas-flow" fill="none" />
                      <polygon points="198,218 212,210 220,215 206,223" fill="#062B5B" stroke="#38BDF8" stroke-width="0.9" />
                      <rect x="202" y="216" width="12" height="7" rx="1.5" fill="#041E3E" stroke="#10B981" stroke-width="0.9" />
                      <circle cx="205.5" cy="219.5" r="1.2" fill="#10B981" class="led-blink-1" />
                      <circle cx="210" cy="219.5" r="1.2" fill="#38BDF8" class="led-blink-2" />
                    </g>
                    <g>
                      <polygon points="178,284 246,245 304,278 236,317" fill="#195399" stroke="#7DD3FC" stroke-width="1.1" />
                      <polygon points="178,284 236,317 236,337 178,304" fill="#113E75" stroke="#7DD3FC" stroke-width="1.1" />
                      <polygon points="236,317 304,278 304,298 236,337" fill="#0A2E5C" stroke="#7DD3FC" stroke-width="1.1" />
                      <line x1="184" y1="296" x2="230" y2="322" stroke="#38BDF8" stroke-opacity="0.45" stroke-width="0.9" />
                      <line x1="206" y1="300" x2="206" y2="320" stroke="#38BDF8" stroke-opacity="0.45" stroke-width="0.9" />
                    </g>
                    <g>
                      <polygon points="212,268 244,250 276,268 244,286" fill="url(#glassPane)" stroke="#BAE6FD" stroke-width="0.9" />
                      <polygon points="212,230 244,212 276,230 244,248" fill="#0E3E78" fill-opacity="0.85" stroke="#7DD3FC" stroke-width="1" />
                      <line x1="224" y1="234" x2="244" y2="222" stroke="#38BDF8" stroke-width="2" filter="url(#neonGlow)" />
                      <line x1="244" y1="222" x2="264" y2="234" stroke="#A855F7" stroke-width="2" filter="url(#neonGlow)" />
                      <line x1="212" y1="230" x2="212" y2="268" stroke="#7DD3FC" stroke-width="1" />
                      <line x1="244" y1="248" x2="244" y2="286" stroke="#BAE6FD" stroke-width="1.1" />
                      <line x1="276" y1="230" x2="276" y2="268" stroke="#7DD3FC" stroke-width="1" />
                      <rect x="239" y="206" width="10" height="14" rx="2" fill="#0A3366" stroke="#7DD3FC" stroke-width="0.9" />
                      <ellipse cx="244" cy="206" rx="7" ry="3" fill="#041E3E" stroke="#38BDF8" stroke-width="1" />
                      <g class="exhaust-spin">
                        <line x1="239" y1="206" x2="249" y2="206" stroke="#38BDF8" stroke-width="1.1" />
                        <line x1="244" y1="203.5" x2="244" y2="208.5" stroke="#10B981" stroke-width="1.1" />
                      </g>
                    </g>
                    <g>
                      <ellipse cx="229" cy="268" rx="8" ry="4" fill="#041E3E" stroke="#FF6B2B" stroke-width="1" />
                      <ellipse cx="229" cy="267" rx="5.5" ry="2.2" fill="#FF6B2B" fill-opacity="0.75" class="heater-glow" />
                      <circle cx="229" cy="261" r="6" fill="#FF6B2B" fill-opacity="0.55" stroke="#FED7AA" stroke-width="1" />
                      <rect x="227.5" y="250" width="3" height="6" fill="#FED7AA" fill-opacity="0.5" stroke="#FED7AA" stroke-width="0.8" />
                      <path d="M 229 250 C 232 243, 245 243, 248 253" stroke="#38BDF8" stroke-width="1.6" fill="none" />
                      <path d="M 234 245 L 244 248" stroke="#BAE6FD" stroke-width="3.2" stroke-opacity="0.35" stroke-linecap="round" />
                      <path d="M 234 245 C 237 242, 241 250, 244 248" stroke="#10B981" stroke-width="1" fill="none" />
                      <circle cx="248" cy="262" r="5.5" fill="#EC4899" fill-opacity="0.6" stroke="#FBCFE8" stroke-width="1" />
                      <rect x="246.5" y="252" width="3" height="5.5" fill="#FBCFE8" fill-opacity="0.55" stroke="#FBCFE8" stroke-width="0.8" />
                    </g>
                    <g>
                      <polygon points="256,267 266,261 274,266 264,272" fill="#041E3E" stroke="#38BDF8" stroke-width="0.9" />
                      <circle cx="265" cy="266.5" r="1.2" fill="#10B981" class="led-blink-2" />
                      <path d="M 263 251 L 263 256 L 258 265 L 272 265 L 266.5 256 L 266.5 251 Z" fill="#10B981" fill-opacity="0.65" stroke="#A7F3D0" stroke-width="1" stroke-linejoin="round" />
                    </g>
                    <g>
                      <polygon points="184,282 204,270 212,275 192,287" fill="#0A3870" stroke="#7DD3FC" stroke-width="0.9" />
                      <rect x="187" y="269" width="2.8" height="12" rx="1.4" fill="#38BDF8" stroke="#BAE6FD" stroke-width="0.6" />
                      <rect x="191.5" y="266" width="2.8" height="12" rx="1.4" fill="#10B981" stroke="#A7F3D0" stroke-width="0.6" />
                      <rect x="196" y="264" width="2.8" height="12" rx="1.4" fill="#FBBF24" stroke="#FEF08A" stroke-width="0.6" />
                      <rect x="200.5" y="261" width="2.8" height="12" rx="1.4" fill="#EC4899" stroke="#FBCFE8" stroke-width="0.6" />
                      <rect x="205" y="259" width="2.8" height="12" rx="1.4" fill="#A855F7" stroke="#E9D5FF" stroke-width="0.6" />
                    </g>
                    <g>
                      <polygon points="204,294 218,286 228,292 214,300" fill="#062B5B" stroke="#FBBF24" stroke-width="0.9" />
                      <rect x="208" y="283" width="6" height="9" rx="1" fill="#041E3E" stroke="#38BDF8" stroke-width="0.8" />
                      <line x1="214" y1="287" x2="227" y2="281" stroke="#10B981" stroke-linecap="round" class="laser-beam" filter="url(#neonGlow)" />
                      <circle cx="227" cy="281" r="2" fill="#38BDF8" />
                    </g>
                    <g>
                      <polygon points="266,278 286,267 298,274 278,285" fill="#0D4385" stroke="#7DD3FC" stroke-width="0.9" />
                      <polygon points="266,278 278,285 278,295 266,288" fill="#062B5B" stroke="#38BDF8" stroke-width="0.8" />
                      <polygon points="278,285 298,274 298,284 278,295" fill="#041E3E" stroke="#38BDF8" stroke-width="0.8" />
                      <circle cx="270" cy="284" r="1.2" fill="#10B981" class="led-blink-1" />
                      <circle cx="274" cy="286" r="1.2" fill="#FF6B2B" class="led-blink-2" />
                      <polygon points="243,314 296,284 296,298 243,328" fill="#03152C" stroke="#38BDF8" stroke-width="1" />
                      <line x1="250" y1="321" x2="250" y2="313" stroke="#10B981" stroke-width="2.2" class="bar-pulse-1" />
                      <line x1="256" y1="317" x2="256" y2="306" stroke="#38BDF8" stroke-width="2.2" class="bar-pulse-2" />
                      <line x1="262" y1="314" x2="262" y2="302" stroke="#FF6B2B" stroke-width="2.2" class="bar-pulse-3" />
                      <line x1="268" y1="310" x2="268" y2="300" stroke="#EC4899" stroke-width="2.2" class="bar-pulse-1" />
                      <line x1="274" y1="307" x2="274" y2="296" stroke="#FBBF24" stroke-width="2.2" class="bar-pulse-2" />
                      <line x1="280" y1="303" x2="280" y2="294" stroke="#A855F7" stroke-width="2.2" class="bar-pulse-3" />
                      <line x1="286" y1="300" x2="286" y2="290" stroke="#10B981" stroke-width="2.2" class="bar-pulse-1" />
                    </g>
                    <g>
                      <polygon points="158,308 172,300 182,306 168,314" fill="#0A3870" stroke="#38BDF8" stroke-width="0.9" />
                      <line x1="165" y1="284" x2="165" y2="307" stroke="#BAE6FD" stroke-width="1.3" />
                      <rect x="169" y="286" width="3.5" height="16" rx="1" fill="#38BDF8" fill-opacity="0.55" stroke="#BAE6FD" stroke-width="0.8" />
                      <circle cx="171" cy="306" r="3" fill="#A855F7" fill-opacity="0.65" stroke="#E9D5FF" stroke-width="0.8" />
                    </g>
                    <circle cx="229" cy="256" r="1.6" fill="#FF6B2B" class="gas-bubble-1" />
                    <circle cx="248" cy="257" r="1.6" fill="#EC4899" class="gas-bubble-2" />
                    <circle cx="264" cy="259" r="1.5" fill="#10B981" class="gas-bubble-3" />
                    <circle cx="196" cy="260" r="1.4" fill="#FBBF24" class="gas-bubble-4" />
                    <circle cx="205" cy="256" r="1.4" fill="#A855F7" class="gas-bubble-5" />
                    <circle cx="171" cy="302" r="1.3" fill="#38BDF8" class="gas-bubble-6" />
                  </g>

                  <g class="base-float-doc">
                    <polygon points="488,248 564,292 488,336 412,292" fill="#0B3B75" fill-opacity="0.78" stroke="#A855F7" stroke-opacity="0.5" stroke-width="1.2" />
                    <polygon points="412,292 488,336 488,345 412,301" fill="#06234A" />
                    <polygon points="564,292 488,336 488,345 564,301" fill="#082D5E" />
                    <polygon points="488,248 564,292 488,336 412,292" stroke="url(#colorfulTrace)" stroke-width="2.2" filter="url(#neonGlow)" class="pad-trace pad-trace-delay-2" />
                    <g class="node-float-slow">
                      <polygon points="462,232 512,260 512,306 462,278" fill="#E0F2FE" fill-opacity="0.94" stroke="#7DD3FC" stroke-width="1.4" filter="url(#neonGlow)" />
                      <path d="M 469 247 L 472 251 L 477 245" stroke="#10B981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                      <line x1="482" y1="250" x2="500" y2="260" stroke="#0284C7" stroke-width="2" stroke-linecap="round" />
                      <path d="M 469 259 L 472 263 L 477 257" stroke="#10B981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                      <line x1="482" y1="262" x2="496" y2="270" stroke="#A855F7" stroke-width="2" stroke-linecap="round" />
                      <path d="M 469 271 L 472 275 L 477 269" stroke="#10B981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                      <line x1="482" y1="274" x2="500" y2="284" stroke="#FF6B2B" stroke-width="2" stroke-linecap="round" />
                      <path d="M 498 248 C 498 243 503 240 507 242 C 510 238 517 240 518 245 C 522 246 523 252 519 255 L 499 255 C 495 255 495 249 498 248 Z" fill="#BAE6FD" stroke="#EC4899" stroke-width="1.3" />
                    </g>
                  </g>
                </svg>
              </div>
            </div>
          </div>
        </div>

        <!-- 7 Portal Highlights -->
        <div class="login-features-grid">
          <div class="login-feature-card">
            <div class="login-feature-head"><span class="login-feature-num">01</span><h2 class="login-feature-title">Customer Dashboard</h2></div>
            <p class="login-feature-text">Live sales orders, project status, and balance overview.</p>
          </div>
          <div class="login-feature-card">
            <div class="login-feature-head"><span class="login-feature-num">02</span><h2 class="login-feature-title">Vendor Dashboard</h2></div>
            <p class="login-feature-text">POs, delivery schedules, and vendor payment tracking.</p>
          </div>
          <div class="login-feature-card">
            <div class="login-feature-head"><span class="login-feature-num">03</span><h2 class="login-feature-title">Order &amp; Project Tracking</h2></div>
            <p class="login-feature-text">Real-time manufacturing stages and dispatch milestones.</p>
          </div>
          <div class="login-feature-card">
            <div class="login-feature-head"><span class="login-feature-num">04</span><h2 class="login-feature-title">Invoices &amp; Payments</h2></div>
            <p class="login-feature-text">GST invoices, due dates, receipts, and balance history.</p>
          </div>
          <div class="login-feature-card">
            <div class="login-feature-head"><span class="login-feature-num">05</span><h2 class="login-feature-title">Support &amp; Service</h2></div>
            <p class="login-feature-text">Raise service tickets, attach files, and track resolution.</p>
          </div>
          <div class="login-feature-card">
            <div class="login-feature-head"><span class="login-feature-num">06</span><h2 class="login-feature-title">Role-Based Access</h2></div>
            <p class="login-feature-text">Separate, secure data visibility per organization.</p>
          </div>
          <div class="login-feature-card login-feature-span">
            <div class="login-feature-head"><span class="login-feature-num">07</span><h2 class="login-feature-title">Centralized Document Access</h2></div>
            <p class="login-feature-text">POs, quotations, sales orders, GST invoices &amp; shared technical documents in one place.</p>
          </div>
        </div>

      </div>
    </section>

    <!-- Right White Login Panel -->
    <main class="login-right">
      <div class="login-form-shell">

        <div class="login-brand-mobile">
          <?php echo brand_logo_html(34, 'ABPTOne Connect', 'Customer & Vendor Portal', false); ?>
        </div>

        <!-- Role Tabs -->
        <div class="login-tabs">
          <button type="button" id="tabBtnCustomer" data-role-tab="customer" onclick="switchPortalTab('customer')" class="login-tab<?php echo $mode === 'customer' ? ' active' : ''; ?>">
            Customer
          </button>
          <button type="button" id="tabBtnVendor" data-role-tab="vendor" onclick="switchPortalTab('vendor')" class="login-tab<?php echo $mode === 'vendor' ? ' active' : ''; ?>">
            Vendor
          </button>
        </div>

        <?php if ($dbError): ?>
          <div class="login-alert login-alert-err">
            <div class="fw-700">MySQL Connection Error (<?php echo e($dbError['code']); ?>)</div>
            <div class="mt-4"><?php echo e($dbError['message']); ?></div>
            <div class="mt-4"><?php echo e($dbError['hint']); ?></div>
            <div class="mt-8">
              <button type="button" onclick="window.location.reload()" class="login-retry-btn">Retry Connection</button>
            </div>
          </div>
        <?php endif; ?>

        <!-- Form Header -->
        <div class="login-heading-block">
          <h2 id="portal-heading" class="login-heading"><?php echo $mode === 'vendor' ? 'Vendor Portal' : 'Customer Portal'; ?></h2>
          <p id="portal-subtitle" class="login-subtitle">
            <?php echo $mode === 'vendor'
              ? 'Sign in to view purchase orders, delivery schedules & payment status'
              : 'Sign in to access your business dashboard, ongoing cases & invoices'; ?>
          </p>
        </div>

        <!-- Login Form -->
        <form id="portalLoginForm" class="login-form" onsubmit="submitPortalLogin(event)">
          <div class="login-field">
            <label for="login-email" id="login-email-label" class="login-label">
              <?php echo $mode === 'vendor' ? 'Vendor Code / Username' : 'Customer Code / Username'; ?>
            </label>
            <input id="login-email" type="text" placeholder="<?php echo $mode === 'vendor' ? 'e.g. V10240' : 'e.g. C10331'; ?>" required class="login-input" />
          </div>

          <div class="login-field">
            <div class="login-label-row">
              <label for="login-password" class="login-label">Password</label>
              <button type="button" onclick="toggleForgotBox(true)" class="login-link-btn">Forgot password?</button>
            </div>
            <input id="login-password" type="password" placeholder="Enter password" required class="login-input" />
          </div>

          <div id="portalErr" class="login-alert login-alert-err is-hidden"></div>

          <button type="submit" class="login-submit-btn">Sign In</button>
        </form>

        <!-- Forgot Password Form -->
        <form id="forgotPasswordForm" class="login-form is-hidden" onsubmit="submitForgotPassword(event)">
          <div class="login-label-row">
            <span class="login-fp-title">Reset Password</span>
            <button type="button" onclick="toggleForgotBox(false)" class="login-link-btn">&larr; Back to Sign In</button>
          </div>
          <p class="login-subtitle">
            Enter your registered username or email to notify your System Administrator for a password reset.
          </p>
          <div class="login-field">
            <label for="fp-email" class="login-label">Username / Email</label>
            <input id="fp-email" type="text" placeholder="you@company.com" required class="login-input" />
          </div>
          <div class="login-field">
            <label for="fp-note" class="login-label">Reason / Note (Optional)</label>
            <input id="fp-note" type="text" placeholder="e.g. Need password reset link" class="login-input" />
          </div>
          <div id="fpMsg" class="login-alert is-hidden"></div>
          <button type="submit" class="login-submit-btn">Send Reset Request</button>
        </form>

        <p class="login-footer-note">
          Have any queries or facing trouble signing in? Please contact your <strong>System Administrator</strong>.
        </p>

      </div>
    </main>

  </div>

  <script>
    var activePortalMode = <?php echo json_encode($mode); ?>;
    var portalCopy = {
      customer: {
        heading: 'Customer Portal',
        subtitle: 'Sign in to access your business dashboard, ongoing cases & invoices',
        emailLabel: 'Customer Code / Username',
        emailPlaceholder: 'e.g. C10331'
      },
      vendor: {
        heading: 'Vendor Portal',
        subtitle: 'Sign in to view purchase orders, delivery schedules & payment status',
        emailLabel: 'Vendor Code / Username',
        emailPlaceholder: 'e.g. V10240'
      }
    };

    /**
     * Switches login form between Customer and Vendor tabs.
     * Used in: index.php (Customer / Vendor tab buttons onclick)
     */
    function switchPortalTab(role) {
      activePortalMode = role === 'vendor' ? 'vendor' : 'customer';
      var c = portalCopy[activePortalMode];
      document.getElementById('portal-heading').textContent = c.heading;
      document.getElementById('portal-subtitle').textContent = c.subtitle;
      document.getElementById('login-email-label').textContent = c.emailLabel;
      document.getElementById('login-email').placeholder = c.emailPlaceholder;
      toggleForgotBox(false);
      document.getElementById('portalErr').classList.add('is-hidden');

      var btns = document.querySelectorAll('[data-role-tab]');
      for (var i = 0; i < btns.length; i++) {
        btns[i].classList.toggle('active', btns[i].getAttribute('data-role-tab') === activePortalMode);
      }
      window.history.replaceState({}, '', ABPT.url('/index.php?mode=' + encodeURIComponent(activePortalMode)));
    }

    /**
     * Toggles visibility between Sign In and Forgot Password forms.
     * Used in: index.php (switchPortalTab, Forgot password link, Back link)
     */
    function toggleForgotBox(show) {
      var loginForm = document.getElementById('portalLoginForm');
      var fpForm = document.getElementById('forgotPasswordForm');
      document.getElementById('fpMsg').classList.add('is-hidden');
      if (show) {
        loginForm.classList.add('is-hidden');
        fpForm.classList.remove('is-hidden');
        var cur = document.getElementById('login-email').value.trim();
        if (cur) document.getElementById('fp-email').value = cur;
      } else {
        fpForm.classList.add('is-hidden');
        loginForm.classList.remove('is-hidden');
      }
    }

    /**
     * Submits a password reset request to chk_login.php.
     * Used in: index.php (forgotPasswordForm onsubmit)
     */
    function submitForgotPassword(e) {
      e.preventDefault();
      var msgEl = document.getElementById('fpMsg');
      msgEl.classList.add('is-hidden');
      ABPT.api('/chk_login.php', {
        method: 'POST',
        loader: 'Submitting request...',
        body: {
          action: 'forgot_password',
          email: document.getElementById('fp-email').value.trim(),
          note: document.getElementById('fp-note').value.trim()
        }
      }).then(function (d) {
        msgEl.textContent = d.message || d.error || 'Request submitted.';
        msgEl.className = 'login-alert ' + (d.ok ? 'login-alert-ok' : 'login-alert-err');
      });
    }

    /**
     * Submits login credentials to chk_login.php and redirects to index_user.php on success.
     * Used in: index.php (portalLoginForm onsubmit)
     */
    function submitPortalLogin(e) {
      e.preventDefault();
      var errEl = document.getElementById('portalErr');
      errEl.classList.add('is-hidden');

      ABPT.api('/chk_login.php', {
        method: 'POST',
        loader: 'Signing in to ABPTOne Connect...',
        keepLoaderOnSuccess: true,
        body: {
          action: 'login',
          portal_type: activePortalMode,
          email: document.getElementById('login-email').value.trim(),
          password: document.getElementById('login-password').value
        }
      }).then(function (d) {
        if (!d.ok) {
          errEl.textContent = d.error || 'Invalid credentials.';
          errEl.classList.remove('is-hidden');
          return;
        }
        if (d.customer) {
          ABPT.toast('Welcome, ' + (d.customer.account_name || d.customer.acct_name) + ' (' + (d.customer.acct_code || d.customer.user_name) + ')');
          window.location.href = ABPT.url('/index_user.php?page=dashboard');
        }
      });
    }
  </script>
<?php render_footer('Guest', false); ?>
