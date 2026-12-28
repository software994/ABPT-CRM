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
  <script src="<?= e(app_url('/assets/js/app.js')) ?>?v=20261228f"></script>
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

    /* ABPTOne Connect Animated Gas Lab & Instrumentation Wireframe */
    .abpt-wireframe-stage {
      position: relative;
      width: 100%;
      height: 100%;
      background: radial-gradient(circle at 50% 48%, #0F3D7A 0%, #062B5B 52%, #03152C 100%);
      overflow: hidden;
    }
    .abpt-wireframe-svg {
      width: 100%;
      height: 100%;
      display: block;
    }
    .base-float-top { animation: baseLevitate 3.8s ease-in-out infinite; }
    .base-float-hub { animation: baseLevitate 3.4s ease-in-out infinite -0.9s; }
    .base-float-lab { animation: baseLevitate 4.0s ease-in-out infinite -1.8s; }
    .base-float-doc { animation: baseLevitate 3.6s ease-in-out infinite -2.5s; }
    @keyframes baseLevitate {
      0%, 100% { transform: translateY(0px); }
      50%      { transform: translateY(-7px); }
    }
    .beam-cyan    { stroke-dasharray: 32 176; animation: flowForward 2.0s linear infinite; }
    .beam-orange  { stroke-dasharray: 28 180; animation: flowReverse 2.3s linear infinite; }
    .beam-emerald { stroke-dasharray: 26 160; animation: flowForward 2.1s linear infinite -0.8s; }
    .beam-violet  { stroke-dasharray: 26 160; animation: flowReverse 2.4s linear infinite -1.2s; }
    .beam-loop    { stroke-dasharray: 28 138; animation: flowForward 2.5s linear infinite; }
    .gas-flow     { stroke-dasharray: 5 9; animation: gasPulse 1.4s linear infinite; }
    .pad-trace { stroke-dasharray: 80 240; animation: padSweep 3.0s linear infinite; }
    .pad-trace-delay-1 { animation-delay: -1.0s; }
    .pad-trace-delay-2 { animation-delay: -2.0s; }
    .hub-ripple-1 { transform-origin: 360px 206px; animation: hubRipple 2.4s cubic-bezier(0.16, 1, 0.3, 1) infinite; }
    .hub-ripple-2 { transform-origin: 360px 206px; animation: hubRipple 2.4s cubic-bezier(0.16, 1, 0.3, 1) infinite 1.2s; }
    .scan-beam { animation: scanSweep 4.2s ease-in-out infinite; }
    .abpt-wireframe-stage .gauge-needle { transform-origin: 344px 71px; animation: needleOscillate 2.8s ease-in-out infinite; }
    .holo-shimmer { animation: holoPulse 2.2s ease-in-out infinite; }
    .node-float-slow { animation: floatY 3.2s ease-in-out infinite; }
    .gas-bubble-1 { animation: gasBubbleRise 1.9s ease-in infinite; }
    .gas-bubble-2 { animation: gasBubbleRise 2.2s ease-in infinite 0.5s; }
    .gas-bubble-3 { animation: gasBubbleRise 1.8s ease-in infinite 0.95s; }
    .gas-bubble-4 { animation: gasBubbleRise 2.3s ease-in infinite 1.4s; }
    .gas-bubble-5 { animation: gasBubbleRise 2.0s ease-in infinite 0.25s; }
    .gas-bubble-6 { animation: gasBubbleRise 2.1s ease-in infinite 1.15s; }
    .bar-pulse-1 { animation: barBounce 1.1s ease-in-out infinite; }
    .bar-pulse-2 { animation: barBounce 1.35s ease-in-out infinite 0.25s; }
    .bar-pulse-3 { animation: barBounce 0.95s ease-in-out infinite 0.55s; }
    .led-blink-1 { animation: ledBlink 1.5s ease-in-out infinite; }
    .led-blink-2 { animation: ledBlink 1.5s ease-in-out infinite 0.75s; }
    .heater-glow { animation: heaterPulse 2.0s ease-in-out infinite; }
    .laser-beam  { animation: laserPulse 1.6s ease-in-out infinite; }
    .exhaust-spin { transform-origin: 244px 206px; animation: spinRotor 1.8s linear infinite; }
    @keyframes flowForward { from { stroke-dashoffset: 208; } to { stroke-dashoffset: 0; } }
    @keyframes flowReverse { from { stroke-dashoffset: 0; } to { stroke-dashoffset: 208; } }
    @keyframes gasPulse    { from { stroke-dashoffset: 28; } to { stroke-dashoffset: 0; } }
    @keyframes padSweep    { from { stroke-dashoffset: 320; } to { stroke-dashoffset: 0; } }
    @keyframes hubRipple {
      0%   { transform: scale(0.85); opacity: 0.9; }
      100% { transform: scale(2.0); opacity: 0; }
    }
    @keyframes scanSweep {
      0%   { transform: translateX(-220px); opacity: 0; }
      15%  { opacity: 0.95; }
      85%  { opacity: 0.95; }
      100% { transform: translateX(920px); opacity: 0; }
    }
    @keyframes needleOscillate {
      0%, 100% { transform: rotate(-22deg); }
      50%      { transform: rotate(26deg); }
    }
    @keyframes holoPulse {
      0%, 100% { opacity: 0.35; }
      50%      { opacity: 0.8; }
    }
    @keyframes floatY {
      0%, 100% { transform: translateY(0px); }
      50%      { transform: translateY(-3px); }
    }
    @keyframes gasBubbleRise {
      0%   { transform: translateY(0px) scale(0.7); opacity: 0; }
      20%  { opacity: 1; }
      85%  { opacity: 0.85; }
      100% { transform: translateY(-19px) scale(1.25); opacity: 0; }
    }
    @keyframes barBounce {
      0%, 100% { opacity: 0.45; }
      50%      { opacity: 1; }
    }
    @keyframes ledBlink {
      0%, 100% { opacity: 0.35; }
      50%      { opacity: 1; }
    }
    @keyframes heaterPulse {
      0%, 100% { opacity: 0.55; }
      50%      { opacity: 1; }
    }
    @keyframes laserPulse {
      0%, 100% { opacity: 0.45; stroke-width: 1; }
      50%      { opacity: 1; stroke-width: 1.8; }
    }
    @keyframes spinRotor {
      from { transform: rotate(0deg); }
      to   { transform: rotate(360deg); }
    }
  </style>
</head>
<body class="min-h-screen bg-brand-navy font-body antialiased">
  <div class="min-h-screen grid grid-cols-1 lg:grid-cols-12">

    <!-- Left Deep Navy Panel -->
    <section class="order-2 lg:order-1 lg:col-span-8 bg-brand-navy text-light-on-primary px-4 py-6 sm:px-gutter-lg lg:px-gutter-xl lg:py-gutter-lg flex flex-col justify-center">
      <div class="max-w-4xl mx-auto w-full flex flex-col gap-gutter-md">

        <!-- Brand Header -->
        <div class="hidden lg:flex items-center gap-gutter-md">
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
            <div class="relative w-full aspect-[720/402] rounded-md overflow-hidden border border-light-primary/40 shadow-lg bg-[#041E3E]">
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
    <main class="order-1 lg:order-2 lg:col-span-4 bg-light-surface-container-lowest text-light-on-surface px-5 py-7 sm:px-gutter-lg lg:px-gutter-xl lg:py-gutter-xl flex flex-col justify-center">
      <div class="max-w-sm w-full mx-auto flex flex-col gap-gutter-md lg:gap-gutter-lg">

        <div class="flex lg:hidden items-center justify-between pb-3 border-b border-light-outline-variant/60">
          <?= brand_logo_html(34, 'ABPTOne Connect', 'Customer & Vendor Portal', false) ?>
        </div>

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
