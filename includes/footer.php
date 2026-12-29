<?php
declare(strict_types=1);

/**
 * Outputs the global toast container, floating Help chat widget (with ABPT_HELP JS), and closing </body></html> tags.
 * Used in: pages/login.php, pages/customer/components/layout.php
 */
function render_footer(string $contactHint = ''): void
{
    ?>
<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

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
      const emailInp = document.getElementById('login-email');
      const contact = (emailInp && emailInp.value.trim()) ? emailInp.value.trim() : (this.contact || 'Portal User');
      const d = await ABPT.api('/api/auth', {
        method: 'POST',
        silent: true,
        body: { action: 'help_chat', message: msg, contact },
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
</body>
</html>
<?php
}
