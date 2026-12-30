<?php
/*
 * include/footer.php — Shared Closing Shell, Toast Container, and Global Support Contacts Help Widget
 * Matches new3/include/footer.php style. All CSS lives strictly in assets/css/app.css.
 */

/**
 * Outputs the portal shell closing tags (when $inShell is true), toast container, global Help contacts popup, and </body></html>.
 * Used in: index.php, index_user.php
 */
function render_footer($inShell = false)
{
    if ($inShell) {
        echo "    </main>\n  </div>\n</div>\n";
    }
    ?>
<div id="abptToastContainer" class="toast-container" aria-live="polite"></div>

<div id="abptGlobalHelpWrap" class="abpt-help-wrap">
  <div id="abptGlobalHelpWin" class="abpt-help-win" role="dialog" aria-label="ABPTOne Connect Support Contacts">
    <div class="abpt-help-head">
      <div class="help-head-left">
        <span class="help-online-dot"></span>
        <div>
          <div class="help-head-title">ABPTOne Connect Support</div>
          <div class="help-head-sub">Direct Department Contacts</div>
        </div>
      </div>
      <button type="button" class="help-close-btn" onclick="ABPT_HELP.toggle(false)" aria-label="Close help">&times;</button>
    </div>

    <div class="abpt-help-body">
      <div class="abpt-help-card">
        <div class="abpt-help-card-title">Order &amp; Quote Related</div>
        <div class="abpt-help-card-note">For order, quotation &amp; ledger queries, please contact Aparna or Harshali:</div>

        <div class="abpt-help-person">
          <div class="abpt-help-person-name">Ms. Aparna Gaikwad</div>
          <div class="abpt-help-contact-row">
            <a class="abpt-help-link" href="tel:+918669666063">+91 8669666063</a>
            <a class="abpt-help-link" href="mailto:info@abprocesstech.com">info@abprocesstech.com</a>
          </div>
        </div>

        <div class="abpt-help-person">
          <div class="abpt-help-person-name">Ms. Harshali Jamge</div>
          <div class="abpt-help-contact-row">
            <a class="abpt-help-link" href="tel:+919730783088">+91 9730783088</a>
            <a class="abpt-help-link" href="mailto:salesdesk@abprocesstech.com">salesdesk@abprocesstech.com</a>
          </div>
        </div>
      </div>

      <div class="abpt-help-card">
        <div class="abpt-help-card-title">Invoice &amp; Dispatch Related</div>
        <div class="abpt-help-card-note">For invoice &amp; dispatch status, please contact Hemant:</div>

        <div class="abpt-help-person">
          <div class="abpt-help-person-name">Mr. Hemant Yadav</div>
          <div class="abpt-help-contact-row">
            <a class="abpt-help-link" href="tel:+917391058352">+91 7391058352</a>
            <a class="abpt-help-link" href="mailto:scm.support@abprocesstech.com">scm.support@abprocesstech.com</a>
          </div>
        </div>
      </div>
    </div>
  </div>

  <button type="button" class="abpt-help-btn" onclick="ABPT_HELP.toggle()">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    <span>Help</span>
  </button>
</div>
<script>
  window.ABPT_HELP = {
    toggle: function (force) {
      var win = document.getElementById('abptGlobalHelpWin');
      var open = typeof force === 'boolean' ? force : !win.classList.contains('open');
      win.classList.toggle('open', open);
    }
  };
</script>
</body>
</html>
<?php
}
