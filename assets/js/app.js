(function () {
  const BASE = typeof window.APP_BASE === 'string' ? window.APP_BASE : '';
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  let loaderDepth = 0;
  let gaugeSeq = 0;

  function url(path) {
    if (!path) return BASE || '/';
    if (/^https?:\/\//i.test(path)) return path;
    if (BASE && path.startsWith(BASE + '/')) return path;
    return BASE + (path.startsWith('/') ? path : '/' + path);
  }

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function fmtDate(val) {
    const raw = String(val ?? '').trim();
    if (!raw || raw === '-' || raw.startsWith('0000-00-00') || raw === '00-00-0000') return '-';
    const ym = raw.match(/^(\d{4})-(\d{2})$/);
    if (ym) return MONTHS[+ym[2] - 1] ? (MONTHS[+ym[2] - 1] + ' ' + ym[1]) : raw;
    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) return MONTHS[+m[2] - 1] ? (m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1]) : raw;
    const dmy = raw.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/);
    if (dmy) return MONTHS[+dmy[2] - 1] ? (dmy[1].padStart(2, '0') + ' ' + MONTHS[+dmy[2] - 1] + ' ' + dmy[3]) : raw;
    const dMon = raw.match(/^(\d{1,2})-([A-Za-z]{3})-(\d{4})$/);
    return dMon ? (dMon[1].padStart(2, '0') + ' ' + dMon[2] + ' ' + dMon[3]) : raw;
  }

  function fmtDateTime(val) {
    const raw = String(val ?? '').trim();
    if (!raw || raw === '-') return '-';
    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}:\d{2}))?/);
    if (!m || !MONTHS[+m[2] - 1]) return raw;
    const d = m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1];
    return m[4] ? (d + ' ' + m[4]) : d;
  }

  function inr(n) {
    return '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');
  }

  function fmtQty(v) {
    const n = Number(v || 0);
    return Number.isInteger(n) ? String(n) : String(parseFloat(n.toFixed(2)));
  }

  function invPill(st) {
    const s = String(st || '').toLowerCase();
    if (s === 'paid' || s === 'closed') return 'pill-cyan';
    if (s === 'overdue') return 'pill-danger';
    if (s === 'partial' || s === 'partially_paid') return 'pill-info';
    return 'pill-amber';
  }

  function fmtSalesPerson(v) {
    return String(v || '').replace(/\s*\([^)]*\d+[^)]*\)/g, '').replace(/\s*\+?\d[\d\s\-]{7,}/g, '').trim() || '-';
  }

  function gaugeLoaderSvg(size) {
    const px = Number(size || 120);
    const id = ++gaugeSeq;
    return '<svg class="abpt-gauge-loader" style="width:' + px + 'px;height:' + px + 'px;" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="status" aria-label="Loading">' +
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

  function loaderHtml(label, size) {
    return '<div class="abpt-inline-loader">' + gaugeLoaderSvg(size || 108) + (label ? '<div class="abpt-loader-label">' + esc(label) + '</div>' : '') + '</div>';
  }

  function showLoader(label) {
    loaderDepth++;
    let ov = document.getElementById('abptGlobalLoaderOverlay');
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

  function hideLoader(force) {
    loaderDepth = force ? 0 : Math.max(0, loaderDepth - 1);
    if (loaderDepth === 0) {
      const ov = document.getElementById('abptGlobalLoaderOverlay');
      if (ov) ov.classList.remove('open');
    }
  }

  function toast(msg) {
    let box = document.getElementById('abptToastContainer');
    if (!box) {
      box = document.createElement('div');
      box.id = 'abptToastContainer';
      box.className = 'toast-container';
      document.body.appendChild(box);
    }
    const item = document.createElement('div');
    item.className = 'toast';
    item.textContent = String(msg || '');
    box.appendChild(item);
    setTimeout(() => item.remove(), 3000);
  }

  async function api(path, options) {
    const opts = Object.assign({ cache: 'no-store' }, options || {});
    const useLoader = !opts.silent && opts.loader !== false;
    const keepOnOk = Boolean(opts.keepLoaderOnSuccess);
    if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
      opts.headers = Object.assign({ 'Content-Type': 'application/json' }, opts.headers || {});
      opts.body = JSON.stringify(opts.body);
    }
    if (useLoader) showLoader(typeof opts.loader === 'string' ? opts.loader : 'Loading...');
    let hide = useLoader;
    try {
      const res = await fetch(url(path), opts);
      let data = {};
      try { data = await res.json(); } catch { data = { ok: false, error: 'Invalid server response (' + res.status + ')' }; }
      if (useLoader && keepOnOk && res.ok && data.ok) hide = false;
      return { status: res.status, httpOk: res.ok, ...data };
    } finally {
      if (hide) hideLoader();
    }
  }

  async function toggleLayout(current) {
    const next = current === 'vertical' ? 'horizontal' : 'vertical';
    const d = await api('/api/preferences', { method: 'POST', body: { header_layout: next } });
    if (d.ok) {
      toast('Switched to ' + (next === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header'));
      window.location.reload();
    }
  }

  async function logout() {
    await api('/api/auth', { method: 'POST', body: { action: 'logout' }, loader: 'Signing out...', keepLoaderOnSuccess: true });
    window.location.href = url('/login');
  }

  window.ABPT = { BASE, url, esc, fmtDate, fmtDateTime, inr, fmtQty, invPill, fmtSalesPerson, gaugeLoaderSvg, loaderHtml, showLoader, hideLoader, toast, api, toggleLayout, logout };
})();
