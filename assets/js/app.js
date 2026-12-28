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
    if (!raw || raw === '-' || raw === '0000-00-00') return '-';
    const ym = raw.match(/^(\d{4})-(\d{2})$/);
    if (ym) {
      const mIdx = parseInt(ym[2], 10) - 1;
      if (mIdx >= 0 && mIdx < 12) return MONTHS_SHORT[mIdx] + '-' + ym[1];
    }
    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) {
      const mIdx = parseInt(m[2], 10) - 1;
      if (mIdx >= 0 && mIdx < 12) return m[3] + '-' + MONTHS_SHORT[mIdx] + '-' + m[1];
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
        const dStr = m[3] + '-' + MONTHS_SHORT[mIdx] + '-' + m[1];
        return m[4] ? (dStr + ' ' + m[4]) : dStr;
      }
    }
    return raw;
  }

  function inr(n) {
    return '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');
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
    if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
      opts.headers = Object.assign({ 'Content-Type': 'application/json' }, opts.headers || {});
      opts.body = JSON.stringify(opts.body);
    }
    const res = await fetch(url(path), opts);
    let data = {};
    try {
      data = await res.json();
    } catch {
      data = { ok: false, error: 'Invalid server response (' + res.status + ')' };
    }
    return { status: res.status, httpOk: res.ok, ...data };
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
    await api('/api/auth', { method: 'POST', body: { action: 'logout' } });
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
    toast,
    api,
    getQuery,
    replaceQuery,
    applyTheme,
    updatePreferences,
    logout,
  };
})();
