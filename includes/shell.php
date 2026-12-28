<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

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
        'printer' => '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'trending' => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
    ];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;vertical-align:middle;">' . ($paths[$name] ?? '') . '</svg>';
}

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

function render_html_head(string $title): void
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
  <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>?v=20261228o" />
  <script>window.APP_BASE = <?= json_encode(APP_BASE) ?>;</script>
  <script src="<?= e(app_url('/assets/js/app.js')) ?>?v=20261228o"></script>
</head>
<body>
<?php
}

function render_help_widget(string $contactHint = ''): void
{
    ?>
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
