<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/**
 * Returns an inline Lucide-style SVG icon by name (size in px).
 * Used in: pages/customer/components/layout.php
 */
function icon_svg(string $name, int $size = 14): string
{
    static $paths = [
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
    ];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;vertical-align:middle;">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * Renders the official ABPTOne Connect SVG logo paired with optional title/subtitle text.
 * Used in: pages/login.php, pages/customer/components/layout.php
 */
function brand_logo_html(int $size = 30, string $title = 'ABPTOne Connect', string $subtitle = '', bool $darkBg = true): string
{
    $titleSize = $size > 34 ? '17px' : '13.5px';
    $titleColor = $darkBg ? '#ffffff' : 'var(--ev-blue-700)';
    $subColor = $darkBg ? 'rgba(255,255,255,0.75)' : 'var(--ev-ink-500)';

    return '<div class="flex-center" style="gap:9px;">'
        . '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 120 120" fill="none" aria-label="ABPTOne Connect Logo" style="flex-shrink:0;border-radius:22%;background:#062B5B;">'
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
        . '<div style="line-height:1.15;">'
        . '<div style="font-weight:800;font-size:' . $titleSize . ';color:' . $titleColor . ';white-space:nowrap;">' . e($title) . '</div>'
        . ($subtitle !== '' ? '<div style="font-size:10.5px;color:' . $subColor . ';">' . e($subtitle) . '</div>' : '')
        . '</div></div>';
}

/**
 * Renders the server-side Industrial Gauge Loader HTML shown while page data is loading.
 * Used in: pages/customer/components/layout.php
 */
function abpt_gauge_loader_html(string $label = 'Loading...', int $size = 108): string
{
    static $seq = 0;
    $seq++;
    $d = 'abptDialBgSsr_' . $seq;
    $r = 'abptRingGradSsr_' . $seq;
    $g = 'abptGlowSsr_' . $seq;
    $lblHtml = $label !== '' ? '<div class="abpt-loader-label">' . e($label) . '</div>' : '';
    return '<div class="abpt-inline-loader">'
        . '<svg class="abpt-gauge-loader" style="width:' . $size . 'px;height:' . $size . 'px;" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="status" aria-label="Loading">'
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
 * Used in: pages/customer/components/layout.php
 */
function render_header(string $title): void
{
    ?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($title) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(app_url('/assets/icon.svg')) ?>" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Roboto:wght@400;500;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>?v=20261228p" />
  <script>window.APP_BASE = <?= json_encode(APP_BASE) ?>;</script>
  <script src="<?= e(app_url('/assets/js/app.js')) ?>?v=20261228p"></script>
</head>
<body>
<?php
}
