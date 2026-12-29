/*
 * assets/js/app.js — Shared Frontend Helpers, Gauge Loader, API Client & Billing Chart
 */
(function () {
  var BASE = typeof window.APP_BASE === 'string' ? window.APP_BASE : '';
  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var loaderDepth = 0;
  var gaugeSeq = 0;

  /**
   * Prefixes a relative path with APP_BASE (leaves absolute http/https URLs unchanged).
   * Used in: app.js (api, logout), index.php, dashboard/customer.php
   */
  function url(path) {
    if (!path) return BASE || '/';
    if (/^https?:\/\//i.test(path)) return path;
    if (BASE && path.indexOf(BASE + '/') === 0) return path;
    return BASE + (path.charAt(0) === '/' ? path : '/' + path);
  }

  /**
   * Escapes special HTML characters to prevent XSS when inserting text into templates.
   * Used in: app.js (loaderHtml, billingBarChartSvg, billingCardHtml), dashboard/, invoices/, orders/, analytics/, user/
   */
  function esc(str) {
    return String(str === null || str === undefined ? '' : str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  /**
   * Formats date strings (YYYY-MM-DD, YYYY-MM, DD-MM-YYYY) into "dd Mon yyyy" without dashes.
   * Used in: app.js (billingBarChartSvg), dashboard/customer.php, invoices/all_invoices.php, orders/ongoing_orders.php, user/user_profile.php
   */
  function fmtDate(val) {
    var raw = String(val === null || val === undefined ? '' : val).trim();
    if (!raw || raw === '-' || raw.indexOf('0000-00-00') === 0 || raw === '00-00-0000') return '-';
    var ym = raw.match(/^(\d{4})-(\d{2})$/);
    if (ym) return MONTHS[+ym[2] - 1] ? (MONTHS[+ym[2] - 1] + ' ' + ym[1]) : raw;
    var m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) return MONTHS[+m[2] - 1] ? (m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1]) : raw;
    var dmy = raw.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/);
    if (dmy) {
      var dd = dmy[1].length < 2 ? '0' + dmy[1] : dmy[1];
      return MONTHS[+dmy[2] - 1] ? (dd + ' ' + MONTHS[+dmy[2] - 1] + ' ' + dmy[3]) : raw;
    }
    var dMon = raw.match(/^(\d{1,2})-([A-Za-z]{3})-(\d{4})$/);
    if (dMon) {
      var dd2 = dMon[1].length < 2 ? '0' + dMon[1] : dMon[1];
      return dd2 + ' ' + dMon[2] + ' ' + dMon[3];
    }
    return raw;
  }

  /**
   * Formats a datetime string into "dd Mon yyyy HH:mm".
   * Used in: dashboard/customer.php, user/user_profile.php
   */
  function fmtDateTime(val) {
    var raw = String(val === null || val === undefined ? '' : val).trim();
    if (!raw || raw === '-') return '-';
    var m = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}:\d{2}))?/);
    if (!m || !MONTHS[+m[2] - 1]) return raw;
    var d = m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1];
    return m[4] ? (d + ' ' + m[4]) : d;
  }

  /**
   * Formats a numeric amount into Indian Rupee format (e.g. ₹1,84,685).
   * Used in: app.js (billingBarChartSvg), dashboard/customer.php, invoices/all_invoices.php, analytics/analytics.php
   */
  function inr(n) {
    return '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');
  }

  /**
   * Formats quantity as integer when whole, otherwise trimmed to 2 decimals.
   * Used in: dashboard/customer.php, orders/ongoing_orders.php, analytics/analytics.php
   */
  function fmtQty(v) {
    var n = Number(v || 0);
    return (Math.floor(n) === n) ? String(n) : String(parseFloat(n.toFixed(2)));
  }

  /**
   * Maps invoice status to its badge CSS class (Paid=green, Overdue=red, Partial=blue, Unpaid=yellow).
   * Used in: dashboard/customer.php, invoices/all_invoices.php
   */
  function invPill(st) {
    var s = String(st || '').toLowerCase();
    if (s === 'paid' || s === 'closed') return 'pill-cyan';
    if (s === 'overdue') return 'pill-danger';
    if (s === 'partial' || s === 'partially_paid') return 'pill-info';
    return 'pill-amber';
  }

  /**
   * Strips phone numbers and numeric parentheses from sales_person so only the name is shown.
   * Used in: invoices/all_invoices.php
   */
  function fmtSalesPerson(v) {
    return String(v || '').replace(/\s*\([^)]*\d+[^)]*\)/g, '').replace(/\s*\+?\d[\d\s\-]{7,}/g, '').trim() || '-';
  }

  /**
   * Returns the animated ABPTOne Industrial Gauge Loader inline SVG markup.
   * Used in: app.js (loaderHtml, showLoader)
   */
  function gaugeLoaderSvg(size) {
    var cls = size === 96 ? 'abpt-gauge-96' : (size === 112 ? 'abpt-gauge-112' : (size === 108 ? 'abpt-gauge-108' : 'abpt-gauge-120'));
    var id = ++gaugeSeq;
    return '<svg class="abpt-gauge-loader ' + cls + '" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="status" aria-label="Loading">' +
      '<defs>' +
        '<radialGradient id="d' + id + '" cx="50%" cy="45%" r="55%"><stop offset="0%" stop-color="#0C3D7A"/><stop offset="100%" stop-color="#062B5B"/></radialGradient>' +
        '<linearGradient id="r' + id + '" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#38BDF8"/><stop offset="55%" stop-color="#10B981"/><stop offset="100%" stop-color="#FF6B2B"/></linearGradient>' +
        '<filter id="g' + id + '" x="-25%" y="-25%" width="150%" height="150%"><feGaussianBlur stdDeviation="2.2" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter>' +
      '</defs>' +
      '<circle cx="60" cy="60" r="50" fill="url(#d' + id + ')" stroke="#1E4B85" stroke-width="3"/>' +
      '<circle cx="60" cy="60" r="44" stroke="#38BDF8" stroke-opacity="0.22" stroke-width="1.5"/>' +
      '<g class="abpt-outer-spinner" filter="url(#g' + id + ')"><circle cx="60" cy="60" r="53" stroke="url(#r' + id + ')" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="95 240"/></g>' +
      '<g stroke="#BAE6FD" stroke-linecap="round" opacity="0.85">' +
        '<line x1="25" y1="78" x2="30" y2="75" stroke-width="2"/><line x1="20" y1="60" x2="26" y2="60" stroke-width="2"/>' +
        '<line x1="25" y1="42" x2="30" y2="45" stroke-width="2"/><line x1="39" y1="26" x2="42" y2="31" stroke-width="2"/>' +
        '<line x1="60" y1="20" x2="60" y2="26" stroke-width="2.2" stroke="#38BDF8"/>' +
        '<line x1="81" y1="26" x2="78" y2="31" stroke-width="2"/><line x1="95" y1="42" x2="90" y2="45" stroke-width="2"/>' +
        '<line x1="100" y1="60" x2="94" y2="60" stroke-width="2" stroke="#FF6B2B"/><line x1="95" y1="78" x2="90" y2="75" stroke-width="2" stroke="#FF6B2B"/>' +
      '</g>' +
      '<path d="M 30 78 A 35 35 0 0 1 60 25" stroke="#10B981" stroke-width="2.5" stroke-linecap="round" opacity="0.7"/>' +
      '<path d="M 60 25 A 35 35 0 0 1 90 78" stroke="#FF6B2B" stroke-width="2.5" stroke-linecap="round" opacity="0.8"/>' +
      '<g class="abpt-gauge-needle" filter="url(#g' + id + ')"><polygon points="57.5,62 60,26 62.5,62" fill="#FF6B2B"/><circle cx="60" cy="60" r="4" fill="#FF6B2B"/></g>' +
      '<circle cx="60" cy="60" r="5.5" fill="#E0F2FE" stroke="#062B5B" stroke-width="1.5" class="abpt-core-pulse"/>' +
    '</svg>';
  }

  /**
   * Wraps the Industrial Gauge Loader SVG with an optional centered label.
   * Used in: invoices/all_invoices.php (PDF modal iframe loader)
   */
  function loaderHtml(label, size) {
    return '<div class="abpt-inline-loader">' + gaugeLoaderSvg(size || 108) + (label ? '<div class="abpt-loader-label">' + esc(label) + '</div>' : '') + '</div>';
  }

  /**
   * Displays the full-screen Industrial Gauge Loader overlay (ref-counted for nested calls).
   * Used in: app.js (api)
   */
  function showLoader(label) {
    loaderDepth++;
    var ov = document.getElementById('abptGlobalLoaderOverlay');
    if (!ov) {
      ov = document.createElement('div');
      ov.id = 'abptGlobalLoaderOverlay';
      ov.className = 'abpt-loader-overlay';
      ov.innerHTML = gaugeLoaderSvg(112) + '<div id="abptGlobalLoaderText" class="abpt-loader-label"></div>';
      document.body.appendChild(ov);
    }
    document.getElementById('abptGlobalLoaderText').textContent = label || 'Loading...';
    ov.classList.add('open');
  }

  /**
   * Decrements the loader depth counter and hides the global overlay when idle.
   * Used in: app.js (api)
   */
  function hideLoader(force) {
    loaderDepth = force ? 0 : Math.max(0, loaderDepth - 1);
    if (loaderDepth === 0) {
      var ov = document.getElementById('abptGlobalLoaderOverlay');
      if (ov) ov.classList.remove('open');
    }
  }

  /**
   * Shows a temporary toast notification message at the bottom center (auto-hides in 3s).
   * Used in: app.js (toggleLayout), index.php, dashboard/, invoices/, orders/, analytics/, user/
   */
  function toast(msg) {
    var box = document.getElementById('abptToastContainer');
    if (!box) {
      box = document.createElement('div');
      box.id = 'abptToastContainer';
      box.className = 'toast-container';
      document.body.appendChild(box);
    }
    var item = document.createElement('div');
    item.className = 'toast';
    item.textContent = String(msg || '');
    box.appendChild(item);
    setTimeout(function () { if (item.parentNode) item.parentNode.removeChild(item); }, 3000);
  }

  /**
   * Sends a JSON fetch request to a backend endpoint with optional global loader handling.
   * Used in: app.js (toggleLayout, logout), include/footer.php, index.php, dashboard/, invoices/, orders/, analytics/, user/
   */
  function api(path, options) {
    var opts = Object.assign({ cache: 'no-store' }, options || {});
    var useLoader = !opts.silent && opts.loader !== false;
    var keepOnOk = Boolean(opts.keepLoaderOnSuccess);
    if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
      opts.headers = Object.assign({ 'Content-Type': 'application/json' }, opts.headers || {});
      opts.body = JSON.stringify(opts.body);
    }
    if (useLoader) showLoader(typeof opts.loader === 'string' ? opts.loader : 'Loading...');
    var hide = useLoader;
    return fetch(url(path), opts).then(function (res) {
      return res.json().catch(function () {
        return { ok: false, error: 'Invalid server response (' + res.status + ')' };
      }).then(function (data) {
        if (useLoader && keepOnOk && res.ok && data.ok) hide = false;
        return Object.assign({ status: res.status, httpOk: res.ok }, data);
      });
    }).then(function (result) {
      if (hide) hideLoader();
      return result;
    }, function (err) {
      if (hide) hideLoader();
      throw err;
    });
  }

  /**
   * Toggles between horizontal topbar and vertical sidebar layout via index_user.php?ajax=preferences.
   * Used in: include/header.php, user/user_profile.php
   */
  function toggleLayout(current) {
    var next = current === 'vertical' ? 'horizontal' : 'vertical';
    return api('/index_user.php?ajax=preferences', {
      method: 'POST',
      body: { header_layout: next }
    }).then(function (d) {
      if (d.ok) {
        toast('Switched to ' + (next === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header'));
        window.location.reload();
      }
    });
  }

  /**
   * Ends the active session via logout.php and redirects back to index.php (login page).
   * Used in: include/header.php, user/user_profile.php
   */
  function logout() {
    return api('/logout.php', {
      method: 'POST',
      loader: 'Signing out...',
      keepLoaderOnSuccess: true
    }).then(function () {
      window.location.href = url('/index.php');
    });
  }

  /**
   * Builds an animated responsive SVG bar chart for FY YoY, Quarterly, or Monthly business values.
   * Used in: app.js (billingCardHtml)
   */
  function billingBarChartSvg(rows) {
    if (!rows.length) {
      return '<div class="text-muted fs-12 abpt-chart-empty">No business volume data yet.</div>';
    }
    var maxVal = 1;
    for (var k = 0; k < rows.length; k++) {
      var v = Number(rows[k].billed || 0);
      if (v > maxVal) maxVal = v;
    }
    var many = rows.length > 6;
    var leftPad = 52, rightPad = 18;
    var w = Math.max(620, leftPad + rightPad + rows.length * 42);
    var h = many ? 192 : 178;
    var baseY = many ? 148 : 142;
    var chartH = many ? 114 : 110;
    var slotW = (w - leftPad - rightPad) / rows.length;
    var barW = Math.min(76, Math.max(20, Math.floor(slotW * 0.5)));
    var valSize = rows.length > 10 ? '9.2' : '11';
    var fmtK = function (val) {
      var n = Number(val || 0);
      if (n <= 0) return '₹0';
      if (n >= 100000) return '₹' + (n / 100000).toFixed(1).replace(/\.0$/, '') + 'L';
      if (n >= 1000) return '₹' + Math.round(n / 1000) + 'k';
      return '₹' + Math.round(n);
    };

    var bars = rows.map(function (m, idx) {
      var cx = leftPad + idx * slotW + slotW / 2;
      var x = Math.round(cx - barW / 2);
      var val = Number(m.billed || 0);
      var bh = val > 0 ? Math.max(5, Math.round((val / maxVal) * chartH)) : 0;
      var lbl = rows.length <= 4 ? inr(val) : fmtK(val);
      var xl = /^\d{4}-\d{2}$/.test(String(m.month || '')) ? fmtDate(m.month) : String(m.month || '');
      var delay = Math.min(idx * 28, 420);
      var parts = xl.split(/\s+/);
      var xHtml = (many && parts.length >= 2)
        ? '<text x="' + cx + '" y="' + (baseY + 15) + '" text-anchor="middle" font-size="9.5" font-weight="700" fill="#1e293b">' + esc(parts[0]) + '</text>'
          + '<text x="' + cx + '" y="' + (baseY + 27) + '" text-anchor="middle" font-size="8.5" font-weight="600" fill="#64748b">' + esc(parts.slice(1).join(' ')) + '</text>'
        : '<text x="' + cx + '" y="' + (baseY + (many ? 18 : 20)) + '" text-anchor="middle" font-size="' + (many ? '9.5' : '11.5') + '" font-weight="700" fill="#1e293b">' + esc(xl) + '</text>';

      return '<g class="abpt-bar-group">'
        + (bh > 0
          ? '<rect class="abpt-bar-rect" style="animation-delay:' + delay + 'ms;" x="' + x + '" y="' + (baseY - bh) + '" width="' + barW + '" height="' + bh + '" rx="4" fill="url(#abptBizGrad)"><title>' + esc(xl) + ': ' + inr(val) + '</title></rect>'
          : '<rect class="abpt-bar-rect" style="animation-delay:' + delay + 'ms;" x="' + x + '" y="' + (baseY - 3) + '" width="' + barW + '" height="3" rx="1.5" fill="#cbd5e1"><title>' + esc(xl) + ': ₹0</title></rect>')
        + '<text class="abpt-bar-val" style="animation-delay:' + delay + 'ms;" x="' + cx + '" y="' + (bh > 0 ? (baseY - bh - 6) : (baseY - 8)) + '" text-anchor="middle" font-size="' + valSize + '" font-weight="700" fill="' + (bh > 0 ? '#062B5B' : '#64748b') + '">' + esc(lbl) + '</text>'
        + xHtml + '</g>';
    }).join('');

    var grid = [0, 0.25, 0.5, 0.75, 1].map(function (t) {
      var y = Math.round(baseY - t * chartH);
      return '<line x1="' + leftPad + '" y1="' + y + '" x2="' + (w - rightPad) + '" y2="' + y + '" stroke="' + (t === 0 ? '#cbd5e1' : '#edf2f7') + '" stroke-width="1" />'
        + '<text x="' + (leftPad - 6) + '" y="' + (y + 3) + '" text-anchor="end" font-size="9.5" fill="#64748b">' + (t === 0 ? '₹0' : fmtK(maxVal * t)) + '</text>';
    }).join('');

    var defs = '<defs><linearGradient id="abptBizGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#0ca1f6"/><stop offset="100%" stop-color="#00478F"/></linearGradient></defs>';
    var svgCls = rows.length > 8 ? 'abpt-chart-svg abpt-chart-svg-wide' : 'abpt-chart-svg';
    return '<div class="abpt-chart-scroll"><svg class="' + svgCls + '" viewBox="0 0 ' + w + ' ' + h + '">' + defs + grid + bars + '</svg></div>';
  }

  /**
   * Renders the complete Billing Analytics card with YoY / Quarterly / Monthly tabs and bar chart.
   * Used in: dashboard/customer.php, analytics/analytics.php
   */
  function billingCardHtml(billing, mode, onSwitchFn) {
    var rows = mode === 'quarterly' ? (billing.quarterlyBilling || []) : (mode === 'monthly' ? (billing.monthlyBilling || []) : (billing.yearlyBilling || []));
    var yoy = Number(billing.yoyGrowthPct || 0);
    var badge = mode === 'yoy' ? ((yoy >= 0 ? '+' : '') + yoy + '% YoY') : (rows.length + ' ' + (mode === 'quarterly' ? 'Quarters' : 'Months'));
    return '<div class="card">'
      + '<div class="card-header">'
      + '<h3 class="card-title">Billing Analytics</h3>'
      + '<div class="ev-period-tabs">'
      + '<button type="button" class="ev-period-tab ' + (mode === 'yoy' ? 'active' : '') + '" onclick="' + onSwitchFn + '(\'yoy\')">YoY</button>'
      + '<button type="button" class="ev-period-tab ' + (mode === 'quarterly' ? 'active' : '') + '" onclick="' + onSwitchFn + '(\'quarterly\')">Quarterly</button>'
      + '<button type="button" class="ev-period-tab ' + (mode === 'monthly' ? 'active' : '') + '" onclick="' + onSwitchFn + '(\'monthly\')">Monthly</button>'
      + '</div></div>'
      + '<div class="card-body card-body-compact">'
      + '<div class="flex-between fs-11 mb-4"><span class="flex-center"><span class="abpt-legend-dot"></span> Total Business Value (₹)</span><span class="jstatus-pill pill-info">' + esc(badge) + '</span></div>'
      + billingBarChartSvg(rows)
      + '</div></div>';
  }

  window.ABPT = {
    BASE: BASE, url: url, esc: esc, fmtDate: fmtDate, fmtDateTime: fmtDateTime,
    inr: inr, fmtQty: fmtQty, invPill: invPill, fmtSalesPerson: fmtSalesPerson,
    gaugeLoaderSvg: gaugeLoaderSvg, loaderHtml: loaderHtml, showLoader: showLoader,
    hideLoader: hideLoader, toast: toast, api: api, toggleLayout: toggleLayout,
    logout: logout, billingBarChartSvg: billingBarChartSvg, billingCardHtml: billingCardHtml
  };
})();
