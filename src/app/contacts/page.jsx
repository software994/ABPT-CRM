'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { Plus, Search } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

function ContactsInner() {
  const { user, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const qParam = sp.get('q') || '';
  const salesFilter = sp.get('sales_id') || '';

  const [qInput, setQInput] = useState(qParam);
  const [rows, setRows] = useState([]);
  const [total, setTotal] = useState(0);
  const [meta, setMeta] = useState({ accounts: [], salesStaff: [] });
  const [showNew, setShowNew] = useState(false);
  const [form, setForm] = useState({ account_id: '', assigned_sales_id: '', full_name: '', designation: '', email: '', phone: '' });

  const load = useCallback(async () => {
    const qs = new URLSearchParams({ resource: 'contacts', ...(qParam ? { q: qParam } : {}), ...(salesFilter ? { sales_id: salesFilter } : {}) });
    const res = await fetch(`/api/crm?${qs.toString()}`, { cache: 'no-store' });
    const data = await res.json();
    if (data.ok) { setRows(data.contacts || []); setTotal(data.total || 0); }
  }, [qParam, salesFilter]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);
  useEffect(() => {
    if (!user?.onboarding_done) return;
    fetch('/api/crm?resource=meta').then((r) => r.json()).then((d) => {
      if (d.ok) setMeta({ accounts: d.accounts, salesStaff: d.salesStaff });
    });
  }, [user]);

  useEffect(() => {
    const t = setTimeout(() => {
      if (qInput !== qParam) router.replace(`/contacts?${new URLSearchParams({ ...(qInput ? { q: qInput } : {}), ...(salesFilter ? { sales_id: salesFilter } : {}) }).toString()}`);
    }, 250);
    return () => clearTimeout(t);
  }, [qInput]);

  async function saveContact(e) {
    e.preventDefault();
    const res = await fetch('/api/crm', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'contact_save', ...form }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Failed');
    toast('Contact assigned to salesperson!');
    setShowNew(false);
    setForm({ account_id: '', assigned_sales_id: '', full_name: '', designation: '', email: '', phone: '' });
    load();
  }

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center"><h1 className="page-title">Contacts &amp; Salesperson Routing</h1><span className="page-count-pill">{total} Contacts</span></div>
        <button type="button" className="jblue-button" onClick={() => setShowNew(true)}><Plus size={13} /> Assign Contact</button>
      </div>
      <div className="toolbar">
        <div className="flex-center">
          <div className="search-box"><Search size={13} /><input placeholder="Search contact, email, account..." value={qInput} onChange={(e) => setQInput(e.target.value)} /></div>
          <select className="filter-select" value={salesFilter} onChange={(e) => router.replace(`/contacts?${new URLSearchParams({ ...(qParam ? { q: qParam } : {}), ...(e.target.value ? { sales_id: e.target.value } : {}) }).toString()}`)}>
            <option value="">All Salespersons</option>
            {meta.salesStaff.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
          </select>
        </div>
      </div>
      <div className="page-body">
        <div className="table-wrap">
          <table className="crm-table">
            <thead><tr><th>Name</th><th>Designation</th><th>Account</th><th>Assigned Salesperson</th><th>Email</th><th>Phone</th></tr></thead>
            <tbody>
              {rows.map((c) => (
                <tr key={c.id}>
                  <td className="fw-700">{c.full_name}</td>
                  <td>{c.designation || '-'}</td>
                  <td className="text-teal fw-600">{c.acct_name || '-'}</td>
                  <td><span className="jstatus-pill pill-navy">{c.assigned_sales_name || 'Unassigned'}</span></td>
                  <td>{c.email || '-'}</td>
                  <td>{c.phone || '-'}</td>
                </tr>
              ))}
              {rows.length === 0 ? <tr><td colSpan={6} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No contacts yet.</td></tr> : null}
            </tbody>
          </table>
        </div>
      </div>
      {showNew ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Create Contact &amp; Assign Salesperson</h3><button type="button" className="modal-close" onClick={() => setShowNew(false)}>&times;</button></div>
            <form onSubmit={saveContact}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Account</label><select className="form-select" value={form.account_id} onChange={(e) => setForm({ ...form, account_id: e.target.value })}><option value="">-- Select Account --</option>{meta.accounts.map((a) => <option key={a.id} value={a.id}>{a.acct_name}</option>)}</select></div>
                  <div className="form-group"><label className="form-label">Assign Salesperson *</label><select className="form-select" value={form.assigned_sales_id} onChange={(e) => setForm({ ...form, assigned_sales_id: e.target.value })}><option value="">Me ({user?.full_name})</option>{meta.salesStaff.map((s) => <option key={s.id} value={s.id}>{s.full_name} ({s.role_name})</option>)}</select></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Full Name *</label><input className="form-input" value={form.full_name} onChange={(e) => setForm({ ...form, full_name: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Designation</label><input className="form-input" value={form.designation} onChange={(e) => setForm({ ...form, designation: e.target.value })} /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Email</label><input type="email" className="form-input" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Phone</label><input className="form-input" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></div>
                </div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Contact</button></div>
            </form>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function ContactsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading...</div>}><ContactsInner /></Suspense>;
}
