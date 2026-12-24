'use client';

import React, { useState, useEffect, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import BrandLogo from '@/components/BrandLogo';
import { useAuth } from '@/components/AuthContext';

function OnboardingInner() {
  const { user, org, loading, refreshMe, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const [step, setStep] = useState(Number(sp.get('step') || 1));

  const [companyName, setCompanyName] = useState('');
  const [gstin, setGstin] = useState('');
  const [fy, setFy] = useState('2026-2027');
  const [currency, setCurrency] = useState('INR');
  const [whName, setWhName] = useState('Main Warehouse');
  const [locSegs, setLocSegs] = useState('Zone,Aisle,Rack,Bin');
  const [locSep, setLocSep] = useState('-');
  const [colInput, setColInput] = useState('');
  const [colType, setColType] = useState('text');
  const [cols, setCols] = useState([
    { col_label: 'Batch / Serial No', col_type: 'text' },
    { col_label: 'Material Grade', col_type: 'text' },
  ]);

  useEffect(() => {
    if (loading) return;
    if (!user) return router.replace('/login');
    if (user.onboarding_done) return router.replace('/dashboard');
    if (org?.company_name) setCompanyName(org.company_name);
  }, [loading, user, org, router]);

  function goStep(s) {
    setStep(s);
    router.replace(`/onboarding?step=${s}`);
  }

  async function finishSetup() {
    const segs = locSegs.split(',').map((s) => s.trim()).filter(Boolean);
    const res = await fetch('/api/auth', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'save_onboarding',
        company_name: companyName || org?.company_name || 'My Company',
        gstin,
        financial_year: fy,
        currency,
        warehouse_name: whName,
        location_segments: segs,
        location_separator: locSep,
        custom_columns: cols,
      }),
    });
    const data = await res.json();
    if (!data.ok) return toast(data.error || 'Error saving setup');
    await refreshMe();
    toast('Company setup complete!');
    router.push('/dashboard');
  }

  const segList = locSegs.split(',').map((s) => s.trim()).filter(Boolean);
  const locPreview = segList.map((s, i) => `${s[0]?.toUpperCase() || 'X'}0${i + 1}`).join(locSep);

  return (
    <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20, background: '#f5f6f8' }}>
      <div className="modal-card" style={{ width: 640 }}>
        <div className="modal-head" style={{ height: 54 }}>
          <BrandLogo size={28} title="Workspace & Item Master Setup" darkBg />
          <span className="jstatus-pill pill-info">Step {step} of 4</span>
        </div>
        <div className="modal-body" style={{ padding: 20 }}>
          {step === 1 ? (
            <div>
              <h3 style={{ margin: '0 0 4px', color: 'var(--ev-blue-700)' }}>1. Company Profile &amp; Currency</h3>
              <p className="fs-12 text-muted mb-12">Organization defaults used for Leads, Quotations &amp; Item Master.</p>
              <div className="form-group">
                <label className="form-label">Company Legal Name *</label>
                <input className="form-input" value={companyName} onChange={(e) => setCompanyName(e.target.value)} />
              </div>
              <div className="form-grid">
                <div className="form-group"><label className="form-label">GSTIN / Tax ID</label><input className="form-input" value={gstin} onChange={(e) => setGstin(e.target.value)} /></div>
                <div className="form-group"><label className="form-label">Financial Year</label><select className="form-select" value={fy} onChange={(e) => setFy(e.target.value)}><option>2026-2027</option><option>2025-2026</option></select></div>
              </div>
              <div className="form-grid">
                <div className="form-group"><label className="form-label">Currency</label><select className="form-select" value={currency} onChange={(e) => setCurrency(e.target.value)}><option value="INR">INR (₹)</option><option value="USD">USD ($)</option><option value="EUR">EUR (€)</option></select></div>
                <div className="form-group"><label className="form-label">Main Warehouse / Branch</label><input className="form-input" value={whName} onChange={(e) => setWhName(e.target.value)} /></div>
              </div>
            </div>
          ) : step === 2 ? (
            <div>
              <h3 style={{ margin: '0 0 4px', color: 'var(--ev-blue-700)' }}>2. Warehouse Location Format</h3>
              <p className="fs-12 text-muted mb-12">Define your bin naming structure for Item Master &amp; Stock placement.</p>
              <div className="form-grid">
                <div className="form-group">
                  <label className="form-label">Preset</label>
                  <select className="form-select" onChange={(e) => setLocSegs(e.target.value)} value={locSegs}>
                    <option value="Zone,Aisle,Rack,Bin">Zone - Aisle - Rack - Bin</option>
                    <option value="Warehouse,Floor,Rack,Shelf">Warehouse - Floor - Rack - Shelf</option>
                    <option value="Zone,Rack,Bin">Zone - Rack - Bin</option>
                  </select>
                </div>
                <div className="form-group">
                  <label className="form-label">Separator</label>
                  <select className="form-select" value={locSep} onChange={(e) => setLocSep(e.target.value)}>
                    <option value="-">Hyphen (-)</option>
                    <option value="/">Slash (/)</option>
                  </select>
                </div>
              </div>
              <div className="form-group"><label className="form-label">Custom Segments</label><input className="form-input" value={locSegs} onChange={(e) => setLocSegs(e.target.value)} /></div>
              <div className="card card-body" style={{ background: '#f0f7ff' }}>
                <div className="fs-11 fw-700 text-muted">LIVE PREVIEW</div>
                <div className="fw-700 text-teal mt-4">Format: {segList.join(locSep)} &bull; Example: {locPreview}</div>
              </div>
            </div>
          ) : step === 3 ? (
            <div>
              <h3 style={{ margin: '0 0 4px', color: 'var(--ev-blue-700)' }}>3. Custom Item Master Columns</h3>
              <p className="fs-12 text-muted mb-12">Add custom attributes for your products/items.</p>
              <div className="flex gap-8 mb-12">
                <input className="form-input" placeholder="e.g. Make, Voltage, Grade" value={colInput} onChange={(e) => setColInput(e.target.value)} />
                <select className="form-select" style={{ width: 120 }} value={colType} onChange={(e) => setColType(e.target.value)}>
                  <option value="text">Text</option><option value="number">Number</option><option value="date">Date</option>
                </select>
                <button
                  type="button"
                  className="jblue-button"
                  onClick={() => {
                    if (!colInput.trim()) return;
                    setCols([...cols, { col_label: colInput.trim(), col_type: colType }]);
                    setColInput('');
                  }}
                >
                  + Add
                </button>
              </div>
              <div className="flex gap-8 flex-wrap">
                {cols.map((c, idx) => (
                  <span key={idx} className="jstatus-pill pill-info">
                    {c.col_label} ({c.col_type})
                    <button type="button" style={{ background: 'none', border: 'none', color: '#fff', cursor: 'pointer', marginLeft: 4 }} onClick={() => setCols(cols.filter((_, i) => i !== idx))}>&times;</button>
                  </span>
                ))}
              </div>
            </div>
          ) : (
            <div>
              <h3 style={{ margin: '0 0 6px', color: 'var(--ev-blue-700)' }}>4. CRM Workspace Ready!</h3>
              <p className="fs-12 text-muted mb-12">Your workspace is initialized clean with zero dummy data.</p>
              <div className="grid-2">
                <div className="card card-body"><strong>Account &rarr; Contact &rarr; Lead</strong><div className="fs-12 text-muted mt-4">Route inquiries directly to salespersons &amp; log follow-ups.</div></div>
                <div className="card card-body"><strong>4 High-Speed Lead Views</strong><div className="fs-12 text-muted mt-4">Accordion Chevron, Compact Table, Grid, and Kanban for 1k–2k leads/mo.</div></div>
                <div className="card card-body"><strong>Role Dashboards</strong><div className="fs-12 text-muted mt-4">Every role opens a focused dashboard built for its daily tasks.</div></div>
                <div className="card card-body"><strong>Custom Themes &amp; Layouts</strong><div className="fs-12 text-muted mt-4">Switch color palette, small font &amp; horizontal/vertical header anytime.</div></div>
              </div>
            </div>
          )}
        </div>
        <div className="modal-foot">
          {step > 1 ? <button type="button" className="jblue-outline-button" onClick={() => goStep(step - 1)}>Back</button> : null}
          <button type="button" className="btn-ghost" onClick={finishSetup} style={{ marginLeft: 'auto' }}>Skip Setup</button>
          <button type="button" className="jblue-button" onClick={() => (step < 4 ? goStep(step + 1) : finishSetup())}>
            {step === 4 ? 'Launch CRM →' : 'Continue →'}
          </button>
        </div>
      </div>
    </div>
  );
}

export default function OnboardingPage() {
  return (
    <Suspense fallback={<div style={{ padding: 40, textAlign: 'center' }}>Loading onboarding...</div>}>
      <OnboardingInner />
    </Suspense>
  );
}
