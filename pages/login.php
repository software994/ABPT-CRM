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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>ABPTOne Connect — Customer &amp; Vendor Portal Login</title>
  <link rel="icon" type="image/svg+xml" href="<?= e(app_url('/assets/icon.svg')) ?>" />
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script id="tailwind-config">
    tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          colors: {
            'brand-navy': '#062B5B',
            'brand-spark': '#FF6B2B',
            'light-primary': '#00478F',
            'light-on-primary': '#FFFFFF',
            'light-primary-container': '#0A5EB8',
            'light-secondary-container': '#D7E2FF',
            'light-background': '#F4F7FB',
            'light-surface': '#F4F7FB',
            'light-surface-container-lowest': '#FFFFFF',
            'light-on-surface': '#181C1F',
            'light-on-surface-variant': '#424752',
            'light-outline-variant': '#C2C6D4',
            'dark-on-surface-variant': '#C2C6D4'
          },
          borderRadius: {
            'sm': '6px',
            'DEFAULT': '8px',
            'md': '12px',
            'lg': '16px',
            'full': '9999px'
          },
          spacing: {
            'gutter-xs': '4px',
            'gutter-sm': '8px',
            'gutter-md': '16px',
            'gutter-lg': '24px',
            'gutter-xl': '32px'
          },
          fontFamily: {
            'display': ['"Red Hat Display"', 'sans-serif'],
            'headline': ['"Red Hat Display"', 'sans-serif'],
            'title': ['"Red Hat Display"', 'sans-serif'],
            'body': ['"Commissioner"', 'sans-serif'],
            'label': ['"Commissioner"', 'sans-serif'],
            'mono': ['"Source Code Pro"', 'monospace']
          },
          fontSize: {
            'headline-lg': ['24px', { lineHeight: '32px', letterSpacing: '-0.25px', fontWeight: '700' }],
            'title-md': ['15px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
            'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
            'body-sm': ['12px', { lineHeight: '16px', letterSpacing: '0px', fontWeight: '400' }],
            'label-lg': ['13px', { lineHeight: '18px', letterSpacing: '0.1px', fontWeight: '600' }],
            'label-sm': ['12px', { lineHeight: '14px', letterSpacing: '0.2px', fontWeight: '600' }],
            'mono-sm': ['12px', { lineHeight: '16px', letterSpacing: '0px', fontWeight: '500' }]
          }
        }
      }
    };
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
  <link href="https://fonts.googleapis.com/css2?family=Red+Hat+Display:wght@600;700&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Commissioner:wght@400;500;600&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Source+Code+Pro:wght@500&display=swap" rel="stylesheet" />
  <script>window.APP_BASE = <?= json_encode(APP_BASE) ?>;</script>
  <script src="<?= e(app_url('/assets/js/app.js')) ?>?v=20261228e"></script>
  <style>
    .flex-center { display: flex; align-items: center; gap: 10px; }
    .toast { background: #062B5B; color: #fff; padding: 8px 16px; border-radius: 6px; border-left: 4px solid #0ca1f6; font-size: 12px; font-weight: 600; box-shadow: 0 10px 25px rgba(0,0,0,0.25); }
    .abpt-gauge-loader { width: 120px; height: 120px; display: block; }
    .abpt-outer-spinner { transform-origin: 60px 60px; animation: abptSpinRing 1.4s cubic-bezier(0.55, 0.15, 0.45, 0.85) infinite; }
    .abpt-gauge-needle { transform-origin: 60px 60px; animation: abptNeedleSweep 1.6s ease-in-out infinite; }
    .abpt-core-pulse { transform-origin: 60px 60px; animation: abptCapPulse 1.6s ease-in-out infinite; }
    @keyframes abptSpinRing { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    @keyframes abptNeedleSweep { 0% { transform: rotate(-115deg); } 50% { transform: rotate(95deg); } 100% { transform: rotate(-115deg); } }
    @keyframes abptCapPulse { 0%, 100% { opacity: 0.85; transform: scale(1); } 50% { opacity: 1; transform: scale(1.18); } }
    .abpt-loader-label { font-size: 12px; font-weight: 600; color: #062B5B; letter-spacing: 0.01em; }
    .abpt-loader-overlay {
      position: fixed; inset: 0; z-index: 2500;
      background: rgba(244, 247, 251, 0.72);
      backdrop-filter: blur(2px);
      display: none; align-items: center; justify-content: center; flex-direction: column; gap: 10px;
    }
    .abpt-loader-overlay.open { display: flex; }
    @keyframes abptHubPulse {
      0%, 100% { opacity: 0.35; transform: scale(0.95); }
      50% { opacity: 0.85; transform: scale(1.12); }
    }
    @keyframes abptBeamFloat {
      0%, 100% { opacity: 0.22; transform: translateY(0px); }
      50% { opacity: 0.58; transform: translateY(-4px); }
    }
    .abpt-hub-pulse { transform-origin: 360px 206px; animation: abptHubPulse 2.4s ease-in-out infinite; }
    .abpt-beam-pulse { animation: abptBeamFloat 2.8s ease-in-out infinite; }
  </style>
</head>
<body class="min-h-screen bg-brand-navy font-body antialiased">
  <div class="min-h-screen grid grid-cols-1 lg:grid-cols-12">

    <!-- Left Deep Navy Panel -->
    <section class="lg:col-span-8 bg-brand-navy text-light-on-primary px-gutter-xl py-gutter-lg flex flex-col justify-center">
      <div class="max-w-4xl mx-auto w-full flex flex-col gap-gutter-md">

        <!-- Brand Header -->
        <div class="flex items-center gap-gutter-md">
          <?= brand_logo_html(42, 'ABPTOne Connect', 'Customer & Vendor Portal', true) ?>
        </div>

        <!-- Headline + Illustration Row -->
        <div class="grid grid-cols-1 md:grid-cols-12 gap-gutter-lg items-center">
          <div class="md:col-span-7 flex flex-col gap-gutter-sm">
            <h1 class="font-headline text-headline-lg text-light-on-primary text-balance">
              One Connected Platform for Customers, Vendors &amp; ABPTOne
            </h1>
            <p class="font-body text-body-md text-dark-on-surface-variant text-pretty">
              Track orders, invoices, payments, and technical documents in one secure, role-based workspace.
            </p>
          </div>
          <div class="md:col-span-5">
            <div class="relative w-full aspect-[720/402] rounded-md overflow-hidden border border-light-primary/40 shadow-lg bg-[#041d3d]">
              <img src="<?= e(app_url('/assets/img/abptone_login_animated_hero_gif.gif')) ?>" alt="Connected platform linking instrumentation plant, dispatch, and cloud documents" class="w-full h-full object-contain block" />
              <svg viewBox="0 0 720 402" class="absolute inset-0 w-full h-full pointer-events-none" fill="none" aria-hidden="true">
                <defs>
                  <filter id="abptGlowCyan" x="-80%" y="-80%" width="260%" height="260%">
                    <feGaussianBlur stdDeviation="4.5" result="blur"/>
                    <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
                  </filter>
                  <filter id="abptGlowAmber" x="-80%" y="-80%" width="260%" height="260%">
                    <feGaussianBlur stdDeviation="4.5" result="blur"/>
                    <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
                  </filter>
                </defs>
                <!-- Invisible motion paths aligned to the artwork circuit lines -->
                <path id="pathTopL" d="M 326 136 L 281 163 Q 276 167 281 171 L 340 201" />
                <path id="pathTopR" d="M 395 136 L 440 163 Q 445 167 440 171 L 381 201" />
                <path id="pathBotL" d="M 342 224 L 269 266" />
                <path id="pathBotR" d="M 379 224 L 451 266" />
                <path id="pathLoop" d="M 344 231 L 319 246 L 360 272 L 401 246 L 376 231" />

                <!-- Central Hub Glow & Hologram Beam Pulse -->
                <ellipse cx="360" cy="206" rx="28" ry="15" fill="#38bdf8" opacity="0.28" class="abpt-hub-pulse" filter="url(#abptGlowCyan)" />
                <polygon points="336,164 384,164 374,200 346,200" fill="#38bdf8" opacity="0.2" class="abpt-beam-pulse" filter="url(#abptGlowCyan)" />

                <!-- Moving glowing data packets along the circuits -->
                <circle r="5" fill="#ff7a2f" filter="url(#abptGlowAmber)">
                  <animateMotion dur="2.6s" repeatCount="indefinite"><mpath href="#pathTopL"/></animateMotion>
                </circle>
                <circle r="3" fill="#fff5e6">
                  <animateMotion dur="2.6s" repeatCount="indefinite"><mpath href="#pathTopL"/></animateMotion>
                </circle>

                <circle r="5" fill="#38bdf8" filter="url(#abptGlowCyan)">
                  <animateMotion dur="2.4s" begin="0.4s" repeatCount="indefinite" keyPoints="1;0" keyTimes="0;1" calcMode="linear"><mpath href="#pathTopR"/></animateMotion>
                </circle>
                <circle r="2.8" fill="#ffffff">
                  <animateMotion dur="2.4s" begin="0.4s" repeatCount="indefinite" keyPoints="1;0" keyTimes="0;1" calcMode="linear"><mpath href="#pathTopR"/></animateMotion>
                </circle>

                <circle r="5" fill="#60a5fa" filter="url(#abptGlowCyan)">
                  <animateMotion dur="2.1s" repeatCount="indefinite"><mpath href="#pathBotL"/></animateMotion>
                </circle>
                <circle r="2.8" fill="#ffffff">
                  <animateMotion dur="2.1s" repeatCount="indefinite"><mpath href="#pathBotL"/></animateMotion>
                </circle>

                <circle r="5" fill="#22d3ee" filter="url(#abptGlowCyan)">
                  <animateMotion dur="2.1s" begin="0.9s" repeatCount="indefinite"><mpath href="#pathBotR"/></animateMotion>
                </circle>
                <circle r="2.8" fill="#ffffff">
                  <animateMotion dur="2.1s" begin="0.9s" repeatCount="indefinite"><mpath href="#pathBotR"/></animateMotion>
                </circle>

                <circle r="4.2" fill="#38bdf8" filter="url(#abptGlowCyan)">
                  <animateMotion dur="3.2s" repeatCount="indefinite"><mpath href="#pathLoop"/></animateMotion>
                </circle>
              </svg>
            </div>
          </div>
        </div>

        <!-- Shortened 7 Points -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-sm">
          <div class="rounded border border-light-primary/50 bg-light-primary/20 p-gutter-md flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">01</span>
              <h2 class="font-title text-title-md text-light-on-primary">Customer Dashboard</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">Live sales orders, project status, and balance overview.</p>
          </div>

          <div class="rounded border border-light-primary/50 bg-light-primary/20 p-gutter-md flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">02</span>
              <h2 class="font-title text-title-md text-light-on-primary">Vendor Dashboard</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">POs, delivery schedules, and vendor payment tracking.</p>
          </div>

          <div class="rounded border border-light-primary/50 bg-light-primary/20 p-gutter-md flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">03</span>
              <h2 class="font-title text-title-md text-light-on-primary">Order &amp; Project Tracking</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">Real-time manufacturing stages and dispatch milestones.</p>
          </div>

          <div class="rounded border border-light-primary/50 bg-light-primary/20 p-gutter-md flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">04</span>
              <h2 class="font-title text-title-md text-light-on-primary">Invoices &amp; Payments</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">GST invoices, due dates, receipts, and balance history.</p>
          </div>

          <div class="rounded border border-light-primary/50 bg-light-primary/20 p-gutter-md flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">05</span>
              <h2 class="font-title text-title-md text-light-on-primary">Support &amp; Service</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">Raise service tickets, attach files, and track resolution.</p>
          </div>

          <div class="rounded border border-light-primary/50 bg-light-primary/20 p-gutter-md flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">06</span>
              <h2 class="font-title text-title-md text-light-on-primary">Role-Based Access</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">Separate, secure data visibility per organization.</p>
          </div>

          <div class="sm:col-span-2 lg:col-span-3 rounded border border-light-primary/50 bg-light-primary/20 px-gutter-md py-gutter-sm flex flex-wrap items-center justify-between gap-gutter-sm">
            <div class="flex items-center gap-gutter-sm">
              <span class="px-gutter-xs py-0.5 rounded bg-light-primary text-light-on-primary font-mono text-mono-sm">07</span>
              <h2 class="font-title text-title-md text-light-on-primary">Centralized Document Access</h2>
            </div>
            <p class="font-body text-body-sm text-dark-on-surface-variant">POs, quotations, sales orders, GST invoices &amp; shared technical documents in one place.</p>
          </div>
        </div>

      </div>
    </section>

    <!-- Right White Login Form Panel -->
    <main class="lg:col-span-4 bg-light-surface-container-lowest text-light-on-surface px-gutter-xl py-gutter-xl flex flex-col justify-center">
      <div class="max-w-sm w-full mx-auto flex flex-col gap-gutter-lg">

        <!-- Role Tabs -->
        <div class="flex items-center gap-gutter-lg border-b border-light-outline-variant">
          <button type="button" id="tabBtnCustomer" data-role-tab="customer" onclick="switchPortalTab('customer')" class="pb-gutter-sm border-b-2 <?= $mode === 'customer' ? 'border-light-primary text-light-primary' : 'border-transparent text-light-on-surface-variant hover:text-light-on-surface' ?> font-label text-label-lg transition-colors">
            Customer
          </button>
          <button type="button" id="tabBtnVendor" data-role-tab="vendor" onclick="switchPortalTab('vendor')" class="pb-gutter-sm border-b-2 <?= $mode === 'vendor' ? 'border-light-primary text-light-primary' : 'border-transparent text-light-on-surface-variant hover:text-light-on-surface' ?> font-label text-label-lg transition-colors">
            Vendor
          </button>
        </div>

        <?php if ($dbError): ?>
          <div class="rounded border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 leading-relaxed">
            <div class="font-bold">MySQL Connection Error (<?= e($dbError['code']) ?>)</div>
            <div class="mt-1"><?= e($dbError['message']) ?></div>
            <div class="mt-1"><?= e($dbError['hint']) ?></div>
            <div class="flex gap-2 mt-2">
              <button type="button" onclick="window.location.reload()" class="px-2 py-1 rounded border border-red-300 bg-white font-semibold">Retry Connection</button>
              <a href="<?= e(app_url('/api/health')) ?>" target="_blank" rel="noreferrer" class="px-2 py-1 rounded border border-red-300 bg-white font-semibold">Check /api/health</a>
            </div>
          </div>
        <?php endif; ?>

        <!-- Form Header -->
        <div class="flex flex-col gap-gutter-xs">
          <h2 id="portal-heading" class="font-headline text-headline-lg text-light-primary"><?= $mode === 'vendor' ? 'Vendor Portal' : 'Customer Portal' ?></h2>
          <p id="portal-subtitle" class="font-body text-body-sm text-light-on-surface-variant">
            <?= $mode === 'vendor'
              ? 'Sign in to view purchase orders, delivery schedules & payment status'
              : 'Sign in to access your business dashboard, ongoing cases & invoices' ?>
          </p>
        </div>

        <!-- Customer / Vendor Login Form -->
        <form id="portalLoginForm" class="flex flex-col gap-gutter-md" onsubmit="submitPortalLogin(event)">
          <div class="flex flex-col gap-gutter-xs">
            <label for="login-email" id="login-email-label" class="font-label text-label-sm text-light-primary">
              <?= $mode === 'vendor' ? 'Vendor Code / Username' : 'Customer Code / Username' ?>
            </label>
            <input id="login-email" type="text" placeholder="<?= $mode === 'vendor' ? 'e.g. V10240' : 'e.g. C10331' ?>" required class="w-full rounded border border-light-outline-variant bg-light-surface-container-lowest px-gutter-md py-gutter-sm font-body text-body-md text-light-on-surface focus:border-light-primary focus:ring-light-primary" />
          </div>

          <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between">
              <label for="login-password" class="font-label text-label-sm text-light-primary">
                Password
              </label>
              <button type="button" onclick="toggleForgotBox(true)" class="font-label text-body-sm font-semibold text-light-primary hover:underline">
                Forgot password?
              </button>
            </div>
            <input id="login-password" type="password" placeholder="Enter password" required class="w-full rounded border border-light-outline-variant bg-light-surface-container-lowest px-gutter-md py-gutter-sm font-body text-body-md text-light-on-surface focus:border-light-primary focus:ring-light-primary" />
          </div>

          <div id="portalErr" class="hidden rounded border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700"></div>

          <button type="submit" class="w-full inline-flex items-center justify-center px-gutter-md py-gutter-sm rounded bg-light-primary text-light-on-primary font-label text-label-lg hover:bg-light-primary-container transition-colors">
            Sign In
          </button>
        </form>

        <!-- Forgot Password Panel -->
        <form id="forgotPasswordForm" class="hidden flex-col gap-gutter-md" onsubmit="submitForgotPassword(event)">
          <div class="flex items-center justify-between">
            <span class="font-headline text-title-md text-light-primary">Reset Password</span>
            <button type="button" onclick="toggleForgotBox(false)" class="font-label text-body-sm font-semibold text-light-primary hover:underline">
              &larr; Back to Sign In
            </button>
          </div>
          <p class="font-body text-body-sm text-light-on-surface-variant">
            Enter your registered username or email to notify your System Administrator for a password reset.
          </p>
          <div class="flex flex-col gap-gutter-xs">
            <label for="fp-email" class="font-label text-label-sm text-light-primary">Username / Email</label>
            <input id="fp-email" type="text" placeholder="you@company.com" required class="w-full rounded border border-light-outline-variant bg-light-surface-container-lowest px-gutter-md py-gutter-sm font-body text-body-md text-light-on-surface focus:border-light-primary focus:ring-light-primary" />
          </div>
          <div class="flex flex-col gap-gutter-xs">
            <label for="fp-note" class="font-label text-label-sm text-light-primary">Reason / Note (Optional)</label>
            <input id="fp-note" type="text" placeholder="e.g. Need password reset link" class="w-full rounded border border-light-outline-variant bg-light-surface-container-lowest px-gutter-md py-gutter-sm font-body text-body-md text-light-on-surface focus:border-light-primary focus:ring-light-primary" />
          </div>
          <div id="fpMsg" class="hidden rounded px-3 py-2 text-xs font-semibold"></div>
          <button type="submit" class="w-full inline-flex items-center justify-center px-gutter-md py-gutter-sm rounded bg-light-primary text-light-on-primary font-label text-label-lg hover:bg-light-primary-container transition-colors">
            Send Reset Request
          </button>
        </form>

        <!-- Contact System Admin Notice -->
        <p class="font-body text-body-sm text-light-on-surface-variant text-center leading-relaxed pt-gutter-xs border-t border-light-outline-variant/50">
          Have any queries or facing trouble signing in? Please contact your <strong class="text-light-primary font-semibold">System Administrator</strong>.
        </p>

      </div>
    </main>

  </div>

  <!-- Floating Bottom-Right Help Button & Chat Window -->
  <div class="fixed bottom-5 right-5 z-50 flex flex-col items-end gap-3">
    <div id="helpChatWindow" class="hidden w-80 sm:w-96 rounded-md border border-light-outline-variant bg-white shadow-2xl overflow-hidden flex-col">
      <div class="bg-brand-navy text-white px-4 py-3 flex items-center justify-between">
        <div class="flex items-center gap-2.5">
          <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
          <div>
            <div class="font-headline text-sm font-bold leading-tight">ABPTOne Connect Help</div>
            <div class="text-[11px] text-dark-on-surface-variant">Portal Assistance &amp; Admin Support</div>
          </div>
        </div>
        <button type="button" onclick="toggleHelpChat(false)" class="text-white/80 hover:text-white text-lg leading-none px-1" aria-label="Close help">&times;</button>
      </div>

      <div id="helpChatMessages" class="p-3 bg-light-surface h-64 overflow-y-auto flex flex-col gap-2.5 text-xs">
        <div class="self-start max-w-[85%] rounded-md rounded-tl-none bg-white border border-light-outline-variant/70 px-3 py-2 text-light-on-surface shadow-sm">
          Hi! Need help signing in or tracking orders? Ask a quick question below or contact your System Administrator.
        </div>
      </div>

      <div class="px-3 py-2 bg-white border-t border-light-outline-variant/50 flex flex-wrap gap-1.5">
        <button type="button" onclick="sendQuickHelp('Forgot Password')" class="px-2.5 py-1 rounded-full bg-light-secondary-container/70 text-light-primary text-[11px] font-semibold hover:bg-light-secondary-container">Forgot Password</button>
        <button type="button" onclick="sendQuickHelp('How to track orders & invoices?')" class="px-2.5 py-1 rounded-full bg-light-secondary-container/70 text-light-primary text-[11px] font-semibold hover:bg-light-secondary-container">Orders &amp; Invoices</button>
        <button type="button" onclick="sendQuickHelp('Need System Admin contact')" class="px-2.5 py-1 rounded-full bg-light-secondary-container/70 text-light-primary text-[11px] font-semibold hover:bg-light-secondary-container">Contact Admin</button>
      </div>

      <form onsubmit="submitHelpChat(event)" class="p-2.5 bg-white border-t border-light-outline-variant flex items-center gap-2">
        <input id="helpChatInput" type="text" placeholder="Type your query..." required class="flex-1 rounded border border-light-outline-variant px-3 py-1.5 text-xs text-light-on-surface focus:border-light-primary focus:ring-light-primary" />
        <button type="submit" class="px-3 py-1.5 rounded bg-light-primary text-white text-xs font-semibold hover:bg-light-primary-container transition-colors">Send</button>
      </form>
    </div>

    <button type="button" onclick="toggleHelpChat()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-light-primary text-white font-label text-label-lg shadow-xl hover:bg-light-primary-container transition-all">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      <span>Help</span>
    </button>
  </div>

  <div id="abptToastContainer" class="fixed bottom-4 left-1/2 -translate-x-1/2 flex flex-col gap-2 z-50" aria-live="polite"></div>

  <script>
    let activePortalMode = <?= json_encode($mode) ?>;
    const portalCopy = {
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

    function switchPortalTab(role) {
      activePortalMode = role === 'vendor' ? 'vendor' : 'customer';
      const c = portalCopy[activePortalMode];
      document.getElementById('portal-heading').textContent = c.heading;
      document.getElementById('portal-subtitle').textContent = c.subtitle;
      document.getElementById('login-email-label').textContent = c.emailLabel;
      document.getElementById('login-email').placeholder = c.emailPlaceholder;
      toggleForgotBox(false);

      const errEl = document.getElementById('portalErr');
      errEl.classList.add('hidden');

      document.querySelectorAll('[data-role-tab]').forEach((t) => {
        const active = t.getAttribute('data-role-tab') === activePortalMode;
        t.className = active
          ? 'pb-gutter-sm border-b-2 border-light-primary text-light-primary font-label text-label-lg transition-colors'
          : 'pb-gutter-sm border-b-2 border-transparent text-light-on-surface-variant hover:text-light-on-surface font-label text-label-lg transition-colors';
      });
      ABPT.replaceQuery({ mode: activePortalMode }, '/login');
    }

    function toggleForgotBox(show) {
      const loginForm = document.getElementById('portalLoginForm');
      const fpForm = document.getElementById('forgotPasswordForm');
      const fpMsg = document.getElementById('fpMsg');
      fpMsg.classList.add('hidden');
      if (show) {
        loginForm.classList.add('hidden');
        fpForm.classList.remove('hidden');
        fpForm.classList.add('flex');
        const currentEmail = document.getElementById('login-email').value.trim();
        if (currentEmail) document.getElementById('fp-email').value = currentEmail;
      } else {
        fpForm.classList.add('hidden');
        fpForm.classList.remove('flex');
        loginForm.classList.remove('hidden');
      }
    }

    async function submitForgotPassword(e) {
      e.preventDefault();
      const msgEl = document.getElementById('fpMsg');
      msgEl.classList.add('hidden');
      const d = await ABPT.api('/api/auth', {
        method: 'POST',
        loader: 'Submitting request...',
        body: {
          action: 'forgot_password',
          email: document.getElementById('fp-email').value.trim(),
          note: document.getElementById('fp-note').value.trim(),
        },
      });
      msgEl.textContent = d.message || d.error || 'Request submitted.';
      msgEl.className = d.ok
        ? 'rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800'
        : 'rounded border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700';
      msgEl.classList.remove('hidden');
    }

    function toggleHelpChat(force) {
      const win = document.getElementById('helpChatWindow');
      const shouldOpen = typeof force === 'boolean' ? force : win.classList.contains('hidden');
      win.classList.toggle('hidden', !shouldOpen);
      win.classList.toggle('flex', shouldOpen);
      if (shouldOpen) {
        setTimeout(() => document.getElementById('helpChatInput').focus(), 50);
      }
    }

    function appendHelpBubble(text, isUser) {
      const box = document.getElementById('helpChatMessages');
      const div = document.createElement('div');
      div.className = isUser
        ? 'self-end max-w-[85%] rounded-md rounded-tr-none bg-light-primary text-white px-3 py-2 shadow-sm'
        : 'self-start max-w-[85%] rounded-md rounded-tl-none bg-white border border-light-outline-variant/70 px-3 py-2 text-light-on-surface shadow-sm';
      div.textContent = text;
      box.appendChild(div);
      box.scrollTop = box.scrollHeight;
    }

    async function sendQuickHelp(text) {
      appendHelpBubble(text, true);
      const d = await ABPT.api('/api/auth', {
        method: 'POST',
        silent: true,
        body: {
          action: 'help_chat',
          message: text,
          contact: document.getElementById('login-email').value.trim() || 'Guest',
        },
      });
      appendHelpBubble(d.reply || 'Please contact your System Administrator for immediate assistance.', false);
    }

    async function submitHelpChat(e) {
      e.preventDefault();
      const inp = document.getElementById('helpChatInput');
      const msg = inp.value.trim();
      if (!msg) return;
      inp.value = '';
      await sendQuickHelp(msg);
    }

    async function submitPortalLogin(e) {
      e.preventDefault();
      const errEl = document.getElementById('portalErr');
      errEl.classList.add('hidden');

      const email = document.getElementById('login-email').value.trim();
      const password = document.getElementById('login-password').value;

      const d = await ABPT.api('/api/auth', {
        method: 'POST',
        loader: 'Signing in to ABPTOne Connect...',
        keepLoaderOnSuccess: true,
        body: {
          action: 'login',
          portal_type: activePortalMode,
          email,
          password,
        },
      });

      if (!d.ok) {
        errEl.textContent = d.error || 'Invalid credentials.';
        errEl.classList.remove('hidden');
        return;
      }

      if (d.customer) {
        ABPT.toast('Welcome, ' + (d.customer.account_name || d.customer.acct_name) + ' (' + (d.customer.acct_code || d.customer.user_name) + ')');
        window.location.href = ABPT.url('/customer');
      } else {
        ABPT.toast('Welcome back, ' + d.user.full_name);
        window.location.href = ABPT.url(Number(d.user.onboarding_done) ? '/dashboard' : '/onboarding');
      }
    }
  </script>
</body>
</html>
