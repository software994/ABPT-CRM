'use client';

import React, { useState, useEffect, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import BrandLogo from '@/components/BrandLogo';
import { useAuth } from '@/components/AuthContext';

function LoginInner() {
  const { user, customer, hasAccounts, dbError, refreshMe, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const [mode, setMode] = useState(sp.get('mode') === 'signup' ? 'signup' : 'signin');

  // Login fields
  const [loginEmail, setLoginEmail] = useState('');
  const [loginPass, setLoginPass] = useState('');
  const [loginErr, setLoginErr] = useState('');

  // Signup fields
  const [orgMode, setOrgMode] = useState('new');
  const [companyName, setCompanyName] = useState('');
  const [orgCode, setOrgCode] = useState('');
  const [fullName, setFullName] = useState('');
  const [suEmail, setSuEmail] = useState('');
  const [suPhone, setSuPhone] = useState('');
  const [suPass, setSuPass] = useState('');
  const [suRole, setSuRole] = useState('Admin');
  const [suErr, setSuErr] = useState('');

  useEffect(() => {
    if (customer) {
      router.replace('/customer');
      return;
    }
    if (user) {
      router.replace(user.onboarding_done ? '/dashboard' : '/onboarding');
    }
  }, [user, customer, router]);

  function switchTab(nextMode) {
    setMode(nextMode);
    router.replace(`/login?mode=${nextMode}`);
  }

  async function submitLogin(e) {
    e.preventDefault();
    setLoginErr('');
    const res = await fetch('/api/auth', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'login', email: loginEmail, password: loginPass }),
    });
    const data = await res.json();
    if (!data.ok) return setLoginErr(data.error || 'Login failed');
    await refreshMe();
    if (data.customer) {
      toast(`Welcome, ${data.customer.full_name} (${data.customer.acct_name})`);
      router.push('/customer');
    } else {
      toast(`Welcome back, ${data.user.full_name}`);
      router.push(data.user.onboarding_done ? '/dashboard' : '/onboarding');
    }
  }

  async function submitSignup(e) {
    e.preventDefault();
    setSuErr('');
    const res = await fetch('/api/auth', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'signup',
        org_mode: orgMode,
        company_name: companyName,
        org_code: orgCode,
        full_name: fullName,
        email: suEmail,
        phone: suPhone,
        password: suPass,
        role_key: orgMode === 'new' ? 'SuperAdmin' : suRole,
      }),
    });
    const data = await res.json();
    if (!data.ok) return setSuErr(data.error || 'Signup failed');
    await refreshMe();
    toast('Workspace created!');
    router.push(data.user.onboarding_done ? '/dashboard' : '/onboarding?step=1');
  }

  return (
    <div className="auth-screen">
      <div className="lrf-split">
        <div className="lrf-desc">
          <div className="lrf-desc-inner">
            <div className="mb-16">
              <BrandLogo size={42} title="ABPT CRM" subtitle="Role-Based Pipeline, Quotations & Item Master" darkBg />
            </div>
            <h1 className="auth-hero-title">Fast, Role-Driven CRM Built for High-Volume Lead Teams</h1>
            <p className="auth-hero-desc">
              Route accounts and contacts to salespersons, process 1,000–2,000+ monthly leads without lag, generate instant GST quotations, and manage custom warehouse item locations.
            </p>
            <div className="lrf-highlights">
              <div className="lrf-highlight-card">
                <div className="lrf-hl-num">01</div>
                <div>
                  <strong>Role-Specific Workspaces</strong>
                  <span>Tailored dashboards for SuperAdmin, Admin, Director, Sales Manager, Sales Person, Quotation Maker &amp; Item Master Manager.</span>
                </div>
              </div>
              <div className="lrf-highlight-card">
                <div className="lrf-hl-num">02</div>
                <div>
                  <strong>4 Lead Views Including Chevron Expand</strong>
                  <span>Inspect leads in Chevron Accordion, Compact Table, Grid, or Kanban synced cleanly with URL query parameters.</span>
                </div>
              </div>
              <div className="lrf-highlight-card">
                <div className="lrf-hl-num">03</div>
                <div>
                  <strong>Personalized Theme, Font &amp; Header</strong>
                  <span>Every user chooses their own color palette and switches between Horizontal Topbar or Vertical Sidebar.</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div className="lrf-container">
          <div className="lrf-form-box">
            <div className="auth-tabs">
              <button type="button" className={`auth-tab ${mode === 'signin' ? 'active' : ''}`} onClick={() => switchTab('signin')}>
                Sign In
              </button>
              <button type="button" className={`auth-tab ${mode === 'signup' ? 'active' : ''}`} onClick={() => switchTab('signup')}>
                Create Account
              </button>
            </div>

            {dbError ? (
              <div className="auth-error mb-12" style={{ textAlign: 'left', lineHeight: 1.45 }}>
                <div className="fw-700">MySQL Connection Error ({dbError.code})</div>
                <div className="fs-11 mt-4">{dbError.message}</div>
                <div className="fs-11 mt-4">{dbError.hint}</div>
                <div className="flex-row gap-8 mt-8">
                  <button type="button" className="btn btn-xs btn-secondary" onClick={() => refreshMe()}>
                    Retry Connection
                  </button>
                  <a href="/api/health" target="_blank" rel="noreferrer" className="btn btn-xs btn-secondary">
                    Check /api/health
                  </a>
                </div>
              </div>
            ) : null}

            {mode === 'signin' ? (
              <form onSubmit={submitLogin}>
                <h2 className="auth-form-title">Welcome Back</h2>
                <p className="auth-form-sub">Sign in with your company staff credentials</p>
                <div className="form-group">
                  <label className="form-label lrf-label">Work Email</label>
                  <input type="email" className="lrf-input" value={loginEmail} onChange={(e) => setLoginEmail(e.target.value)} placeholder="you@company.com" required />
                </div>
                <div className="form-group">
                  <label className="form-label lrf-label">Password</label>
                  <input type="password" className="lrf-input" value={loginPass} onChange={(e) => setLoginPass(e.target.value)} placeholder="Enter password" required />
                </div>
                {loginErr ? <div className="auth-error">{loginErr}</div> : null}
                <button type="submit" className="lrf-submit-btn">Sign In</button>
                <div className="lrf-notice-box mt-12">
                  <div className="fw-700 fs-12 text-teal">Customer Portal Login Available</div>
                  <div className="fs-11 text-muted mt-4">
                    Customer Demo: <code>customer@abpt.in</code> / <code>Customer@123</code> (Invoices, Ongoing Cases, Support Tickets &amp; Balance Payments).
                    {!hasAccounts ? ' Or click Create Account above to register your Super Admin.' : ''}
                  </div>
                </div>
              </form>
            ) : (
              <form onSubmit={submitSignup}>
                <h2 className="auth-form-title">Create Account</h2>
                <p className="auth-form-sub">First company creator is registered as Super Admin</p>

                <div className="form-grid">
                  <div className="form-group">
                    <label className="form-label lrf-label">Account Mode</label>
                    <select className="lrf-input" value={orgMode} onChange={(e) => setOrgMode(e.target.value)}>
                      <option value="new">Create New Company (SuperAdmin)</option>
                      <option value="join">Join Existing Company</option>
                    </select>
                  </div>
                  {orgMode === 'new' ? (
                    <div className="form-group">
                      <label className="form-label lrf-label">Company Name *</label>
                      <input className="lrf-input" value={companyName} onChange={(e) => setCompanyName(e.target.value)} placeholder="A B Process Tech" required />
                    </div>
                  ) : (
                    <div className="form-group">
                      <label className="form-label lrf-label">Company Code *</label>
                      <input className="lrf-input" value={orgCode} onChange={(e) => setOrgCode(e.target.value)} placeholder="ORG-1234" required />
                    </div>
                  )}
                </div>

                <div className="form-group">
                  <label className="form-label lrf-label">Full Name *</label>
                  <input className="lrf-input" value={fullName} onChange={(e) => setFullName(e.target.value)} placeholder="Shubham Raval" required />
                </div>

                <div className="form-grid">
                  <div className="form-group">
                    <label className="form-label lrf-label">Work Email *</label>
                    <input type="email" className="lrf-input" value={suEmail} onChange={(e) => setSuEmail(e.target.value)} placeholder="name@company.com" required />
                  </div>
                  <div className="form-group">
                    <label className="form-label lrf-label">Mobile</label>
                    <input className="lrf-input" value={suPhone} onChange={(e) => setSuPhone(e.target.value)} placeholder="+91 98..." />
                  </div>
                </div>

                <div className="form-grid">
                  <div className="form-group">
                    <label className="form-label lrf-label">Password (min 6) *</label>
                    <input type="password" className="lrf-input" value={suPass} onChange={(e) => setSuPass(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label lrf-label">Role</label>
                    {orgMode === 'new' ? (
                      <input className="lrf-input" value="Super Admin" disabled />
                    ) : (
                      <select className="lrf-input" value={suRole} onChange={(e) => setSuRole(e.target.value)}>
                        <option value="Admin">Admin</option>
                        <option value="Director">Director</option>
                        <option value="SalesManager">Sales Manager</option>
                        <option value="SalesPerson">Sales Person</option>
                        <option value="QuotationMaker">Quotation Maker</option>
                        <option value="ItemMasterManager">Item Master Manager</option>
                      </select>
                    )}
                  </div>
                </div>

                {suErr ? <div className="auth-error">{suErr}</div> : null}
                <button type="submit" className="lrf-submit-btn">Create Workspace &rarr;</button>
              </form>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}

export default function LoginPage() {
  return (
    <Suspense fallback={<div style={{ padding: 40, textAlign: 'center' }}>Loading...</div>}>
      <LoginInner />
    </Suspense>
  );
}
