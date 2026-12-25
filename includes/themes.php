<?php
declare(strict_types=1);

const COLOR_PALETTES = [
    'cobalt' => [
        'name' => 'eVitalRx Cobalt',
        'primary' => '#044c9d',
        'accent' => '#0ca1f6',
        'sidebar' => '#062B5B',
        'accentHover' => '#14a9fe',
    ],
    'indigo' => [
        'name' => 'Royal Indigo',
        'primary' => '#3730a3',
        'accent' => '#6366f1',
        'sidebar' => '#1e1b4b',
        'accentHover' => '#4f46e5',
    ],
    'emerald' => [
        'name' => 'Teal Emerald',
        'primary' => '#0f766e',
        'accent' => '#14b8a6',
        'sidebar' => '#042f2e',
        'accentHover' => '#0d9488',
    ],
    'crimson' => [
        'name' => 'Rose Crimson',
        'primary' => '#9f1239',
        'accent' => '#e11d48',
        'sidebar' => '#4c0519',
        'accentHover' => '#be123c',
    ],
    'slate' => [
        'name' => 'Carbon Slate',
        'primary' => '#1e293b',
        'accent' => '#0284c7',
        'sidebar' => '#0f172a',
        'accentHover' => '#0369a1',
    ],
];

const FONT_SCALES = [
    'compact' => ['label' => 'Extra Small (11.5px)', 'base' => '11.5px', 'table' => '11.5px', 'title' => '15px'],
    'small' => ['label' => 'Small (12.5px — Recommended)', 'base' => '12.5px', 'table' => '12px', 'title' => '16px'],
    'medium' => ['label' => 'Medium (13.5px)', 'base' => '13.5px', 'table' => '13px', 'title' => '18px'],
];

function resolve_user_theme_css(?array $user): array
{
    $key = $user['theme_key'] ?? 'cobalt';
    $preset = COLOR_PALETTES[$key] ?? COLOR_PALETTES['cobalt'];
    $isCustom = ($key === 'custom');
    $primary = $isCustom ? ($user['custom_primary'] ?? $preset['primary']) : $preset['primary'];
    $accent = $isCustom ? ($user['custom_accent'] ?? $preset['accent']) : $preset['accent'];
    $sidebar = $isCustom ? ($user['custom_sidebar'] ?? $preset['sidebar']) : $preset['sidebar'];
    $scale = FONT_SCALES[$user['font_scale'] ?? 'small'] ?? FONT_SCALES['small'];

    return [
        '--ev-blue-700' => $primary,
        '--ev-blue-800' => $primary,
        '--ev-sky-500' => $accent,
        '--ev-sky-400' => $isCustom ? $accent : $preset['accentHover'],
        '--ev-navy-950' => $sidebar,
        '--font-base' => $scale['base'],
        '--font-table' => $scale['table'],
        '--font-title' => $scale['title'],
    ];
}
