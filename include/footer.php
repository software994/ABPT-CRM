<?php
/*
 * include/footer.php — Shared Closing Shell, Toast Container, and Global Help Chat Widget
 * Matches new3/include/footer.php style. All CSS lives strictly in assets/css/app.css.
 */

/**
 * Outputs the portal shell closing tags (when $inShell is true), toast container, global Help chat widget, and </body></html>.
 * Used in: index.php, index_user.php
 */
function render_footer($contactHint = '', $inShell = false)
{
    if ($inShell) {
        echo "    </main>\n  </div>\n</div>\n";
    }
    ?>
<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

<div id="abptGlobalHelpWrap" class="abpt-help-wrap">
  <div id="abptGlobalHelpWin" class="abpt-help-win" role="dialog" aria-label="ABPTOne Connect Help">
    <div class="abpt-help-head">
      <div class="help-head-left">
        <span class="help-online-dot"></span>
        <div>
          <div class="help-head-title">ABPTOne Connect Help</div>
          <div class="help-head-sub">Portal Assistance &amp; Admin Support</div>
        </div>
      </div>
      <button type="button" class="help-close-btn" onclick="ABPT_HELP.toggle(false)" aria-label="Close help">&times;</button>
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
    contact: <?php echo json_encode($contactHint); ?>,
    toggle: function (force) {
      var win = document.getElementById('abptGlobalHelpWin');
      var open = typeof force === 'boolean' ? force : !win.classList.contains('open');
      win.classList.toggle('open', open);
      if (open) setTimeout(function () { document.getElementById('abptGlobalHelpInput').focus(); }, 40);
    },
    append: function (text, isUser) {
      var box = document.getElementById('abptGlobalHelpMsgs');
      var div = document.createElement('div');
      div.className = 'abpt-hb ' + (isUser ? 'usr' : 'bot');
      div.textContent = text;
      box.appendChild(div);
      box.scrollTop = box.scrollHeight;
    },
    send: function (msg) {
      var self = this;
      self.append(msg, true);
      var emailInp = document.getElementById('login-email');
      var contact = (emailInp && emailInp.value.trim()) ? emailInp.value.trim() : (self.contact || 'Portal User');
      return ABPT.api('/chk_login.php', {
        method: 'POST',
        silent: true,
        body: { action: 'help_chat', message: msg, contact: contact }
      }).then(function (d) {
        self.append(d.reply || 'Thanks! Please contact your System Administrator for further assistance.', false);
      });
    },
    submit: function (e) {
      e.preventDefault();
      var inp = document.getElementById('abptGlobalHelpInput');
      var v = inp.value.trim();
      if (!v) return;
      inp.value = '';
      this.send(v);
    }
  };
</script>
</body>
</html>
<?php
}
