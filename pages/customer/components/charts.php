<script>
  /**
   * Builds an animated responsive SVG bar chart for FY YoY, Quarterly, or Monthly business values.
   * Used in: pages/customer/components/charts.php (abptBillingCardHtml)
   */
  function abptBillingBarChartSvg(rows) {
    if (!rows.length) {
      return '<div class="text-muted fs-12" style="padding:28px;text-align:center;">No business volume data yet.</div>';
    }
    const maxVal = Math.max(1, ...rows.map((m) => Number(m.billed || 0)));
    const many = rows.length > 6;
    const leftPad = 52, rightPad = 18;
    const w = Math.max(620, leftPad + rightPad + rows.length * 42);
    const h = many ? 192 : 178;
    const baseY = many ? 148 : 142;
    const chartH = many ? 114 : 110;
    const slotW = (w - leftPad - rightPad) / rows.length;
    const barW = Math.min(76, Math.max(20, Math.floor(slotW * 0.5)));
    const valSize = rows.length > 10 ? '9.2' : '11';
    const fmtK = (v) => {
      const n = Number(v || 0);
      if (n <= 0) return '₹0';
      if (n >= 100000) return '₹' + (n / 100000).toFixed(1).replace(/\.0$/, '') + 'L';
      if (n >= 1000) return '₹' + Math.round(n / 1000) + 'k';
      return '₹' + Math.round(n);
    };

    const bars = rows.map((m, idx) => {
      const cx = leftPad + idx * slotW + slotW / 2;
      const x = Math.round(cx - barW / 2);
      const val = Number(m.billed || 0);
      const bh = val > 0 ? Math.max(5, Math.round((val / maxVal) * chartH)) : 0;
      const lbl = rows.length <= 4 ? ABPT.inr(val) : fmtK(val);
      const xl = /^\d{4}-\d{2}$/.test(String(m.month || '')) ? ABPT.fmtDate(m.month) : String(m.month || '');
      const delay = Math.min(idx * 28, 420);
      const parts = xl.split(/\s+/);
      const xHtml = (many && parts.length >= 2)
        ? '<text x="' + cx + '" y="' + (baseY + 15) + '" text-anchor="middle" font-size="9.5" font-weight="700" fill="#1e293b">' + ABPT.esc(parts[0]) + '</text>'
          + '<text x="' + cx + '" y="' + (baseY + 27) + '" text-anchor="middle" font-size="8.5" font-weight="600" fill="#64748b">' + ABPT.esc(parts.slice(1).join(' ')) + '</text>'
        : '<text x="' + cx + '" y="' + (baseY + (many ? 18 : 20)) + '" text-anchor="middle" font-size="' + (many ? '9.5' : '11.5') + '" font-weight="700" fill="#1e293b">' + ABPT.esc(xl) + '</text>';

      return '<g class="abpt-bar-group">'
        + (bh > 0
          ? '<rect class="abpt-bar-rect" style="animation-delay:' + delay + 'ms;" x="' + x + '" y="' + (baseY - bh) + '" width="' + barW + '" height="' + bh + '" rx="4" fill="url(#abptBizGrad)"><title>' + ABPT.esc(xl) + ': ' + ABPT.inr(val) + '</title></rect>'
          : '<rect class="abpt-bar-rect" style="animation-delay:' + delay + 'ms;" x="' + x + '" y="' + (baseY - 3) + '" width="' + barW + '" height="3" rx="1.5" fill="#cbd5e1"><title>' + ABPT.esc(xl) + ': ₹0</title></rect>')
        + '<text class="abpt-bar-val" style="animation-delay:' + delay + 'ms;" x="' + cx + '" y="' + (bh > 0 ? (baseY - bh - 6) : (baseY - 8)) + '" text-anchor="middle" font-size="' + valSize + '" font-weight="700" fill="' + (bh > 0 ? '#062B5B' : '#64748b') + '">' + ABPT.esc(lbl) + '</text>'
        + xHtml + '</g>';
    }).join('');

    const grid = [0, 0.25, 0.5, 0.75, 1].map((t) => {
      const y = Math.round(baseY - t * chartH);
      return '<line x1="' + leftPad + '" y1="' + y + '" x2="' + (w - rightPad) + '" y2="' + y + '" stroke="' + (t === 0 ? '#cbd5e1' : '#edf2f7') + '" stroke-width="1" />'
        + '<text x="' + (leftPad - 6) + '" y="' + (y + 3) + '" text-anchor="end" font-size="9.5" fill="#64748b">' + (t === 0 ? '₹0' : fmtK(maxVal * t)) + '</text>';
    }).join('');

    const defs = '<defs><linearGradient id="abptBizGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#0ca1f6"/><stop offset="100%" stop-color="#00478F"/></linearGradient></defs>';
    return '<div class="abpt-chart-scroll"><svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;min-width:' + (rows.length > 8 ? (rows.length * 46) + 'px' : '100%') + ';height:auto;max-height:220px;display:block;">' + defs + grid + bars + '</svg></div>';
  }

  /**
   * Renders the complete Billing Analytics card with YoY / Quarterly / Monthly tabs and bar chart.
   * Used in: pages/customer/dashboard.php, pages/customer/analytics.php
   */
  function abptBillingCardHtml(billing, mode, onSwitchFn) {
    const rows = mode === 'quarterly' ? (billing.quarterlyBilling || []) : (mode === 'monthly' ? (billing.monthlyBilling || []) : (billing.yearlyBilling || []));
    const yoy = Number(billing.yoyGrowthPct || 0);
    const badge = mode === 'yoy' ? ((yoy >= 0 ? '+' : '') + yoy + '% YoY') : (rows.length + ' ' + (mode === 'quarterly' ? 'Quarters' : 'Months'));
    return '<div class="card">'
      + '<div class="card-header">'
      + '<h3 class="card-title">Billing Analytics</h3>'
      + '<div class="ev-period-tabs">'
      + '<button type="button" class="ev-period-tab ' + (mode === 'yoy' ? 'active' : '') + '" onclick="' + onSwitchFn + '(\'yoy\')">YoY</button>'
      + '<button type="button" class="ev-period-tab ' + (mode === 'quarterly' ? 'active' : '') + '" onclick="' + onSwitchFn + '(\'quarterly\')">Quarterly</button>'
      + '<button type="button" class="ev-period-tab ' + (mode === 'monthly' ? 'active' : '') + '" onclick="' + onSwitchFn + '(\'monthly\')">Monthly</button>'
      + '</div></div>'
      + '<div class="card-body" style="padding:8px 12px;">'
      + '<div class="flex-between fs-11 mb-4"><span class="flex-center"><span class="abpt-legend-dot"></span> Total Business Value (₹)</span><span class="jstatus-pill pill-info">' + ABPT.esc(badge) + '</span></div>'
      + abptBillingBarChartSvg(rows)
      + '</div></div>';
  }
</script>
