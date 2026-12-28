(function () {
  const BASE = typeof window.APP_BASE === 'string' ? window.APP_BASE : '';

  function url(path) {
    if (!path) return BASE || '/';
    if (/^https?:\/\//i.test(path)) return path;
    if (BASE && path.startsWith(BASE + '/')) return path;
    return BASE + (path.startsWith('/') ? path : '/' + path);
  }

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function fmtDate(val) {
    const raw = String(val ?? '').trim();
    if (!raw || raw === '-' || raw.startsWith('0000-00-00') || raw === '00-00-0000') return '-';
    const ym = raw.match(/^(\d{4})-(\d{2})$/);
    if (ym) {
      const mIdx = parseInt(ym[2], 10) - 1;
      if (mIdx >= 0 && mIdx < 12) return MONTHS_SHORT[mIdx] + ' ' + ym[1];
    }
    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) {
      const mIdx = parseInt(m[2], 10) - 1;
      if (mIdx >= 0 && mIdx < 12) return m[3] + ' ' + MONTHS_SHORT[mIdx] + ' ' + m[1];
    }
    const dmy = raw.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/);
    if (dmy) {
      const mIdx = parseInt(dmy[2], 10) - 1;
      if (mIdx >= 0 && mIdx < 12) return dmy[1].padStart(2, '0') + ' ' + MONTHS_SHORT[mIdx] + ' ' + dmy[3];
    }
    const dMonY = raw.match(/^(\d{1,2})-([A-Za-z]{3})-(\d{4})$/);
    if (dMonY) {
      return dMonY[1].padStart(2, '0') + ' ' + dMonY[2] + ' ' + dMonY[3];
    }
    return raw;
  }

  function fmtDateTime(val) {
    const raw = String(val ?? '').trim();
    if (!raw || raw === '-') return '-';
    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}:\d{2}))?/);
    if (m) {
      const mIdx = parseInt(m[2], 10) - 1;
      if (mIdx >= 0 && mIdx < 12) {
        const dStr = m[3] + ' ' + MONTHS_SHORT[mIdx] + ' ' + m[1];
        return m[4] ? (dStr + ' ' + m[4]) : dStr;
      }
    }
    return raw;
  }

  function inr(n) {
    return '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');
  }

  let gaugeUidCounter = 0;
  function gaugeLoaderSvg(size) {
    const px = Number(size || 120);
    const uid = ++gaugeUidCounter;
    const dialId = 'abptDialBg_' + uid;
    const ringId = 'abptRingGrad_' + uid;
    const glowId = 'abptGaugeGlow_' + uid;
    return (
      '<svg class="abpt-gauge-loader" style="width:' + px + 'px;height:' + px + 'px;" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="status" aria-label="Loading">' +
        '<defs>' +
          '<radialGradient id="' + dialId + '" cx="50%" cy="45%" r="55%"><stop offset="0%" stop-color="#0C3D7A"/><stop offset="100%" stop-color="#062B5B"/></radialGradient>' +
          '<linearGradient id="' + ringId + '" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#38BDF8"/><stop offset="55%" stop-color="#10B981"/><stop offset="100%" stop-color="#FF6B2B"/></linearGradient>' +
          '<filter id="' + glowId + '" x="-25%" y="-25%" width="150%" height="150%"><feGaussianBlur stdDeviation="2.2" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter>' +
        '</defs>' +
        '<circle cx="60" cy="60" r="50" fill="url(#' + dialId + ')" stroke="#1E4B85" stroke-width="3"/>' +
        '<circle cx="60" cy="60" r="44" stroke="#38BDF8" stroke-opacity="0.22" stroke-width="1.5"/>' +
        '<g class="abpt-outer-spinner" filter="url(#' + glowId + ')"><circle cx="60" cy="60" r="53" stroke="url(#' + ringId + ')" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="95 240"/></g>' +
        '<g stroke="#BAE6FD" stroke-linecap="round" opacity="0.85">' +
          '<line x1="25" y1="78" x2="30" y2="75" stroke-width="2"/>' +
          '<line x1="20" y1="60" x2="26" y2="60" stroke-width="2"/>' +
          '<line x1="25" y1="42" x2="30" y2="45" stroke-width="2"/>' +
          '<line x1="39" y1="26" x2="42" y2="31" stroke-width="2"/>' +
          '<line x1="60" y1="20" x2="60" y2="26" stroke-width="2.2" stroke="#38BDF8"/>' +
          '<line x1="81" y1="26" x2="78" y2="31" stroke-width="2"/>' +
          '<line x1="95" y1="42" x2="90" y2="45" stroke-width="2"/>' +
          '<line x1="100" y1="60" x2="94" y2="60" stroke-width="2" stroke="#FF6B2B"/>' +
          '<line x1="95" y1="78" x2="90" y2="75" stroke-width="2" stroke="#FF6B2B"/>' +
        '</g>' +
        '<path d="M 30 78 A 35 35 0 0 1 60 25" stroke="#10B981" stroke-width="2.5" stroke-linecap="round" opacity="0.7"/>' +
        '<path d="M 60 25 A 35 35 0 0 1 90 78" stroke="#FF6B2B" stroke-width="2.5" stroke-linecap="round" opacity="0.8"/>' +
        '<g class="abpt-gauge-needle" filter="url(#' + glowId + ')"><polygon points="57.5,62 60,26 62.5,62" fill="#FF6B2B"/><circle cx="60" cy="60" r="4" fill="#FF6B2B"/></g>' +
        '<circle cx="60" cy="60" r="5.5" fill="#E0F2FE" stroke="#062B5B" stroke-width="1.5" class="abpt-core-pulse"/>' +
      '</svg>'
    );
  }

  function loaderHtml(label, size) {
    const lbl = label ? '<div class="abpt-loader-label">' + esc(label) + '</div>' : '';
    return '<div class="abpt-inline-loader">' + gaugeLoaderSvg(size || 108) + lbl + '</div>';
  }

  let loaderDepth = 0;
  function ensureLoaderOverlay() {
    let ov = document.getElementById('abptGlobalLoaderOverlay');
    if (!ov) {
      ov = document.createElement('div');
      ov.id = 'abptGlobalLoaderOverlay';
      ov.className = 'abpt-loader-overlay';
      ov.innerHTML = gaugeLoaderSvg(112) + '<div id="abptGlobalLoaderText" class="abpt-loader-label"></div>';
      document.body.appendChild(ov);
    }
    return ov;
  }

  function showLoader(label) {
    loaderDepth++;
    const ov = ensureLoaderOverlay();
    const txt = document.getElementById('abptGlobalLoaderText');
    if (txt) txt.textContent = label || 'Loading...';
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
      box.setAttribute('aria-live', 'polite');
      document.body.appendChild(box);
    }
    const item = document.createElement('div');
    item.className = 'toast';
    item.textContent = String(msg || '');
    box.appendChild(item);
    setTimeout(() => {
      if (item.parentNode) item.parentNode.removeChild(item);
    }, 3200);
  }

  async function api(path, options) {
    const opts = Object.assign({ cache: 'no-store' }, options || {});
    const useLoader = !opts.silent && opts.loader !== false;
    const loaderMsg = typeof opts.loader === 'string' ? opts.loader : 'Loading...';
    const keepOnOk = Boolean(opts.keepLoaderOnSuccess);
    if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
      opts.headers = Object.assign({ 'Content-Type': 'application/json' }, opts.headers || {});
      opts.body = JSON.stringify(opts.body);
    }
    if (useLoader) showLoader(loaderMsg);
    let hideInFinally = useLoader;
    try {
      const res = await fetch(url(path), opts);
      let data = {};
      try {
        data = await res.json();
      } catch {
        data = { ok: false, error: 'Invalid server response (' + res.status + ')' };
      }
      if (useLoader && keepOnOk && res.ok && data && data.ok) {
        hideInFinally = false;
      }
      return { status: res.status, httpOk: res.ok, ...data };
    } finally {
      if (hideInFinally) hideLoader();
    }
  }

  function getQuery() {
    return new URLSearchParams(window.location.search);
  }

  function replaceQuery(updates, basePath) {
    const sp = getQuery();
    Object.entries(updates || {}).forEach(([k, v]) => {
      if (v === '' || v === null || v === undefined || v === 'All') sp.delete(k);
      else sp.set(k, String(v));
    });
    const qs = sp.toString();
    const target = url(basePath || window.location.pathname.slice(BASE.length) || '/') + (qs ? '?' + qs : '');
    window.history.replaceState({}, '', target);
    return sp;
  }

  const PALETTES = {
    cobalt: { primary: '#044c9d', accent: '#0ca1f6', sidebar: '#02264e', accentHover: '#14a9fe' },
    indigo: { primary: '#3730a3', accent: '#6366f1', sidebar: '#1e1b4b', accentHover: '#4f46e5' },
    emerald: { primary: '#0f766e', accent: '#14b8a6', sidebar: '#042f2e', accentHover: '#0d9488' },
    crimson: { primary: '#9f1239', accent: '#e11d48', sidebar: '#4c0519', accentHover: '#be123c' },
    slate: { primary: '#1e293b', accent: '#0284c7', sidebar: '#0f172a', accentHover: '#0369a1' },
  };
  const SCALES = {
    compact: { base: '11.5px', table: '11.5px', title: '15px' },
    small: { base: '12.5px', table: '12px', title: '16px' },
    medium: { base: '13.5px', table: '13px', title: '18px' },
  };

  function applyTheme(u) {
    const key = u?.theme_key || 'cobalt';
    const preset = PALETTES[key] || PALETTES.cobalt;
    const isCustom = key === 'custom';
    const primary = isCustom ? (u?.custom_primary || preset.primary) : preset.primary;
    const accent = isCustom ? (u?.custom_accent || preset.accent) : preset.accent;
    const sidebar = isCustom ? (u?.custom_sidebar || preset.sidebar) : preset.sidebar;
    const scale = SCALES[u?.font_scale || 'small'] || SCALES.small;
    const root = document.documentElement;
    root.style.setProperty('--ev-blue-700', primary);
    root.style.setProperty('--ev-blue-800', primary);
    root.style.setProperty('--ev-sky-500', accent);
    root.style.setProperty('--ev-sky-400', isCustom ? accent : preset.accentHover);
    root.style.setProperty('--ev-navy-950', sidebar);
    root.style.setProperty('--font-base', scale.base);
    root.style.setProperty('--font-table', scale.table);
    root.style.setProperty('--font-title', scale.title);
  }

  async function updatePreferences(prefs) {
    const d = await api('/api/preferences', { method: 'POST', body: prefs });
    if (!d.ok) throw new Error(d.error || 'Failed to save preferences');
    const actor = d.user || d.customer;
    if (actor) applyTheme(actor);
    return actor;
  }

  async function logout() {
    await api('/api/auth', { method: 'POST', body: { action: 'logout' }, loader: 'Signing out...', keepLoaderOnSuccess: true });
    toast('Signed out.');
    window.location.href = url('/login');
  }

  window.ABPT = {
    BASE,
    url,
    esc,
    fmtDate,
    fmtDateTime,
    inr,
    gaugeLoaderSvg,
    loaderHtml,
    showLoader,
    hideLoader,
    toast,
    api,
    getQuery,
    replaceQuery,
    applyTheme,
    updatePreferences,
    logout,
  };
})();
