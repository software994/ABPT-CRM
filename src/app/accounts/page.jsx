'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { Plus, Search } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

function AccountsInner() {
  const { user, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const qParam = sp.get('q') || '';
  const page = Math.max(1, Number(sp.get('page') || 1));

  const [qInput, setQInput] = useState(qParam);
  const [rows, setRows] = useState([]);
  const [total, setTotal] = useState(0);
  const [showNew, setShowNew] = useState(false);
  const [form, setForm] = useState({ acct_name: '', industry: '', gstin: '', city: '', phone: '', credit_limit: '500000' });

  const load = useCallback(async () => {
    const qs = new URLSearchParams({ resource: 'accounts', page: String(page), ...(qParam ? { q: qParam } : {}) });
    const res = await fetch(`/api/crm?${qs.toString()}`, { cache: 'no-store' });
    const data = await res.json();
    if (data.ok) { setRows(data.accounts || []); setTotal(data.total || 0); }
  }, [page, qParam]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);
  useEffect(() => {
    const t = setTimeout(() => {
      if (qInput !== qParam) router.replace(`/accounts?${new URLSearchParams({ ...(qInput ? { q: qInput } : {}) }).toString()}`);
    }, 250);
    return () => clearTimeout(t);
  }, [qInput]);

  async function saveAccount(e) {
    e.preventDefault();
    const res = await fetch('/api/crm', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'account_save', ...form }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Failed');
    toast(`Account ${d.acct_code} created!`);
    setShowNew(false);
    setForm({ acct_name: '', industry: '', gstin: '', city: '', phone: '', credit_limit: '500000' });
    load();
  }

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center"><h1 className="page-title">Customer Accounts</h1><span className="page-count-pill">{total} Accounts</span></div>
        <button type="button" className="jblue-button" onClick={() => setShowNew(true)}><Plus size={13} /> New Account</button>
      </div>
      <div className="toolbar">
        <div className="search-box"><Search size={13} /><input placeholder="Search company, GSTIN, city..." value={qInput} onChange={(e) => setQInput(e.target.value)} /></div>
      </div>
      <div className="page-body">
        <div className="table-wrap">
          <table className="crm-table">
            <thead><tr><th>Code</th><th>Account Name</th><th>Industry</th><th>GSTIN</th><th>City</th><th>Leads</th><th>Credit Limit</th><th>Owner</th></tr></thead>
            <tbody>
              {rows.map((a) => (
                <tr key={a.id}>
                  <td><code>{a.acct_code}</code></td>
                  <td className="fw-700 text-teal">{a.acct_name}</td>
                  <td>{a.industry || '-'}</td>
                  <td><code>{a.gstin || '-'}</code></td>
                  <td>{a.city || '-'}</td>
                  <td><span className="jstatus-pill pill-info">{a.leads_count || 0}</span></td>
                  <td className="fw-600">{inr(a.credit_limit)}</td>
                  <td>{a.owner_name || '-'}</td>
                </tr>
              ))}
              {rows.length === 0 ? <tr><td colSpan={8} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No accounts yet.</td></tr> : null}
            </tbody>
          </table>
        </div>
      </div>
      {showNew ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Create Customer Account</h3><button type="button" className="modal-close" onClick={() => setShowNew(false)}>&times;</button></div>
            <form onSubmit={saveAccount}>
              <div className="modal-body">
                <div className="form-group"><label className="form-label">Account Name *</label><input className="form-input" value={form.acct_name} onChange={(e) => setForm({ ...form, acct_name: e.target.value })} required /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Industry</label><input className="form-input" value={form.industry} onChange={(e) => setForm({ ...form, industry: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">GSTIN</label><input className="form-input" value={form.gstin} onChange={(e) => setForm({ ...form, gstin: e.target.value })} /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">City</label><input className="form-input" value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Credit Limit</label><input type="number" className="form-input" value={form.credit_limit} onChange={(e) => setForm({ ...form, credit_limit: e.target.value })} /></div>
                </div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Account</button></div>
            </form>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function AccountsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading...</div>}><AccountsInner /></Suspense>;
}
