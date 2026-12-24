'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';
import { COLOR_PALETTES, FONT_SCALES } from '@/lib/themes';

function SettingsInner() {
  const { user, org, updatePreferences, refreshMe, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const sec = sp.get('section') || 'appearance';

  const [settings, setSettings] = useState([]);
  const [orgForm, setOrgForm] = useState({ company_name: '', gstin: '', financial_year: '2026-2027', currency: 'INR', warehouse_name: '' });
  const [customColors, setCustomColors] = useState({
    primary: user?.custom_primary || '#044c9d',
    accent: user?.custom_accent || '#0ca1f6',
    sidebar: user?.custom_sidebar || '#02264e',
  });

  const load = useCallback(async () => {
    const res = await fetch('/api/admin?resource=settings', { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) {
      setSettings(d.settings || []);
      if (d.org) {
        setOrgForm({
          company_name: d.org.company_name || '',
          gstin: d.org.gstin || '',
          financial_year: d.org.financial_year || '2026-2027',
          currency: d.org.currency || 'INR',
          warehouse_name: d.org.warehouse_name || '',
        });
      }
    }
  }, []);

  useEffect(() => {
    if (user?.onboarding_done) {
      load();
      setCustomColors({
        primary: user.custom_primary || '#044c9d',
        accent: user.custom_accent || '#0ca1f6',
        sidebar: user.custom_sidebar || '#02264e',
      });
    }
  }, [user, load]);

  async function saveOrgAndModules() {
    const payload = {
      action: 'settings_save',
      org: orgForm,
      settings: settings.map((s) => ({ id: s.id, value: s.setting_value })),
    };
    const res = await fetch('/api/admin', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const d = await res.json();
    if (d.ok) {
      await refreshMe();
      toast('Settings saved!');
    }
  }

  const navs = [
    { key: 'appearance', label: 'Theme, Font & Header Layout' },
    { key: 'org', label: 'Company & Profile' },
    { key: 'crm', label: 'CRM & Leads' },
    { key: 'quotes', label: 'Quotations' },
    { key: 'items', label: 'Item Master' },
    { key: 'security', label: 'Security & Audit' },
  ];

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center"><h1 className="page-title">Preferences &amp; Module Settings</h1></div>
        {sec !== 'appearance' ? <button type="button" className="jblue-button" onClick={saveOrgAndModules}>Save Settings</button> : null}
      </div>

      <div className="ev-split-shell">
        <aside className="ev-split-sidebar">
          {navs.map((n) => (
            <button key={n.key} type="button" className={`ev-split-nav-item ${sec === n.key ? 'active' : ''}`} onClick={() => router.replace(`/settings?section=${n.key}`)}>
              <span>{n.label}</span><span>&rsaquo;</span>
            </button>
          ))}
        </aside>

        <section className="ev-split-main">
          {sec === 'appearance' ? (
            <div>
              <h2 style={{ margin: '0 0 4px', fontSize: 16, color: 'var(--ev-blue-700)' }}>Personal Appearance &amp; Navigation Layout</h2>
              <p className="fs-12 text-muted mb-16">Saved individually per user profile ({user?.full_name}). Changes apply instantly.</p>

              {/* 1. Header Layout */}
              <div className="card mb-12">
                <div className="card-header"><h3 className="card-title">1. Navigation Header Style (Horizontal vs Vertical)</h3></div>
                <div className="card-body flex gap-12 flex-wrap">
                  {[
                    { id: 'horizontal', title: 'Horizontal Top Header', desc: 'Classic eVitalRx single top navigation bar with hover dropdowns' },
                    { id: 'vertical', title: 'Vertical Left Sidebar', desc: 'Persistent left navigation rail with compact top utility bar' },
                  ].map((opt) => (
                    <button
                      key={opt.id}
                      type="button"
                      onClick={async () => { await updatePreferences({ header_layout: opt.id }); toast(`Switched to ${opt.title}`); }}
                      className="card card-body"
                      style={{
                        flex: '1 1 240px',
                        textAlign: 'left',
                        cursor: 'pointer',
                        border: user?.header_layout === opt.id ? '2px solid var(--ev-sky-500)' : '1px solid var(--ev-border)',
                        background: user?.header_layout === opt.id ? '#f0f9ff' : '#fff',
                      }}
                    >
                      <div className="fw-700 text-teal">{opt.title}</div>
                      <div className="fs-11 text-muted mt-4">{opt.desc}</div>
                    </button>
                  ))}
                </div>
              </div>

              {/* 2. Color Palette */}
              <div className="card mb-12">
                <div className="card-header"><h3 className="card-title">2. Color Palette</h3></div>
                <div className="card-body">
                  <div className="flex gap-8 flex-wrap mb-12">
                    {Object.entries(COLOR_PALETTES).map(([key, pal]) => (
                      <button
                        key={key}
                        type="button"
                        onClick={async () => { await updatePreferences({ theme_key: key }); toast(`Applied ${pal.name}`); }}
                        className="card card-body"
                        style={{
                          cursor: 'pointer',
                          minWidth: 145,
                          textAlign: 'left',
                          border: user?.theme_key === key ? `2px solid ${pal.accent}` : '1px solid var(--ev-border)',
                        }}
                      >
                        <div className="flex gap-6 mb-4">
                          <span style={{ width: 16, height: 16, borderRadius: 3, background: pal.primary, display: 'inline-block' }} />
                          <span style={{ width: 16, height: 16, borderRadius: 3, background: pal.accent, display: 'inline-block' }} />
                          <span style={{ width: 16, height: 16, borderRadius: 3, background: pal.sidebar, display: 'inline-block' }} />
                        </div>
                        <div className="fw-700 fs-12">{pal.name}</div>
                      </button>
                    ))}
                  </div>

                  <div className="fs-12 fw-700 text-teal mb-8">Or Choose Custom Brand Colors:</div>
                  <div className="flex gap-12 flex-wrap flex-center">
                    <label className="fs-11 fw-600">Header/Primary <input type="color" value={customColors.primary} onChange={(e) => setCustomColors({ ...customColors, primary: e.target.value })} /></label>
                    <label className="fs-11 fw-600">Accent/Buttons <input type="color" value={customColors.accent} onChange={(e) => setCustomColors({ ...customColors, accent: e.target.value })} /></label>
                    <label className="fs-11 fw-600">Sidebar/Dark <input type="color" value={customColors.sidebar} onChange={(e) => setCustomColors({ ...customColors, sidebar: e.target.value })} /></label>
                    <button
                      type="button"
                      className="jblue-button"
                      onClick={async () => {
                        await updatePreferences({
                          theme_key: 'custom',
                          custom_primary: customColors.primary,
                          custom_accent: customColors.accent,
                          custom_sidebar: customColors.sidebar,
                        });
                        toast('Custom color palette applied!');
                      }}
                    >
                      Apply Custom Palette
                    </button>
                  </div>
                </div>
              </div>

              {/* 3. Font Size & Default Leads View */}
              <div className="grid-2">
                <div className="card">
                  <div className="card-header"><h3 className="card-title">3. Font Density</h3></div>
                  <div className="card-body flex gap-8 flex-wrap">
                    {Object.entries(FONT_SCALES).map(([k, f]) => (
                      <button
                        key={k}
                        type="button"
                        className={user?.font_scale === k ? 'jblue-button' : 'jblue-outline-button'}
                        onClick={async () => { await updatePreferences({ font_scale: k }); toast(`Font scale: ${f.label}`); }}
                      >
                        {f.label}
                      </button>
                    ))}
                  </div>
                </div>

                <div className="card">
                  <div className="card-header"><h3 className="card-title">4. Default Leads Pipeline View</h3></div>
                  <div className="card-body flex gap-8 flex-wrap">
                    {[
                      { id: 'accordion', label: 'Chevron Expand' },
                      { id: 'compact', label: 'Small Table' },
                      { id: 'grid', label: 'Grid' },
                      { id: 'kanban', label: 'Kanban' },
                    ].map((v) => (
                      <button
                        key={v.id}
                        type="button"
                        className={user?.leads_view_pref === v.id ? 'jblue-button' : 'jblue-outline-button'}
                        onClick={async () => { await updatePreferences({ leads_view_pref: v.id }); toast(`Default view: ${v.label}`); }}
                      >
                        {v.label}
                      </button>
                    ))}
                  </div>
                </div>
              </div>
            </div>
          ) : sec === 'org' ? (
            <div>
              <h2 style={{ margin: '0 0 12px', fontSize: 16, color: 'var(--ev-blue-700)' }}>Company Profile</h2>
              <div className="form-grid">
                <div className="form-group"><label className="form-label">Company Name</label><input className="form-input" value={orgForm.company_name} onChange={(e) => setOrgForm({ ...orgForm, company_name: e.target.value })} /></div>
                <div className="form-group"><label className="form-label">GSTIN / Tax ID</label><input className="form-input" value={orgForm.gstin} onChange={(e) => setOrgForm({ ...orgForm, gstin: e.target.value })} /></div>
                <div className="form-group"><label className="form-label">Financial Year</label><input className="form-input" value={orgForm.financial_year} onChange={(e) => setOrgForm({ ...orgForm, financial_year: e.target.value })} /></div>
                <div className="form-group"><label className="form-label">Currency</label><select className="form-select" value={orgForm.currency} onChange={(e) => setOrgForm({ ...orgForm, currency: e.target.value })}><option>INR</option><option>USD</option><option>EUR</option></select></div>
              </div>
              <div className="form-group"><label className="form-label">Primary Warehouse</label><input className="form-input" value={orgForm.warehouse_name} onChange={(e) => setOrgForm({ ...orgForm, warehouse_name: e.target.value })} /></div>
            </div>
          ) : (
            <div>
              <h2 style={{ margin: '0 0 12px', fontSize: 16, color: 'var(--ev-blue-700)' }}>{navs.find((x) => x.key === sec)?.label}</h2>
              {settings.filter((s) => s.module_key === sec).map((s) => (
                <div key={s.id} className="flex-between" style={{ padding: '10px 0', borderBottom: '1px solid var(--ev-border)' }}>
                  <div><div className="fw-600">{s.setting_label}</div><div className="fs-11 text-muted"><code>{s.setting_key}</code></div></div>
                  {s.setting_type === 'toggle' ? (
                    <label className="switch">
                      <input type="checkbox" checked={s.setting_value === '1'} onChange={(e) => setSettings(settings.map((x) => (x.id === s.id ? { ...x, setting_value: e.target.checked ? '1' : '0' } : x)))} />
                      <span className="slider" />
                    </label>
                  ) : (
                    <input className="form-input" style={{ width: 160 }} value={s.setting_value} onChange={(e) => setSettings(settings.map((x) => (x.id === s.id ? { ...x, setting_value: e.target.value } : x)))} />
                  )}
                </div>
              ))}
            </div>
          )}
        </section>
      </div>
    </AppShell>
  );
}

export default function SettingsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading settings...</div>}><SettingsInner /></Suspense>;
}
