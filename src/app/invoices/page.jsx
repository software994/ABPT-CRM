'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { Plus, Send } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

function InvoicesInner() {
  const { user, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const tab = sp.get('tab') || 'invoices';

  const [data, setData] = useState({ invoices: [], payments: [], tickets: [], customerLogins: [], accounts: [] });
  const [showNewInv, setShowNewInv] = useState(false);
  const [showNewCustLogin, setShowNewCustLogin] = useState(false);
  const [tktThread, setTktThread] = useState(null);
  const [replyMsg, setReplyMsg] = useState('');

  const [invForm, setInvForm] = useState({ account_id: '', customer_name: '', po_no: '', caseno: '', item_code: 'ITM-01', item_name: 'Industrial Valve', qty: '1', unit_price: '10000', gst_rate: '18' });
  const [custLoginForm, setCustLoginForm] = useState({ account_id: '', full_name: '', email: '', phone: '', password: '' });

  const load = useCallback(async () => {
    const res = await fetch('/api/invoices', { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) setData(d);
  }, []);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);

  async function saveInvoice(e) {
    e.preventDefault();
    const res = await fetch('/api/invoices', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'invoice_save',
        account_id: invForm.account_id || null,
        customer_name: invForm.customer_name,
        po_no: invForm.po_no,
        caseno: invForm.caseno,
        items: [{ item_code: invForm.item_code, item_name: invForm.item_name, qty: Number(invForm.qty), unit_price: Number(invForm.unit_price), gst_rate: Number(invForm.gst_rate) }],
      }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Error');
    toast(`Created ${d.invoice_no}`);
    setShowNewInv(false);
    load();
  }

  async function recordBalancePayment(inv) {
    const bal = Math.max(0, inv.grand_total - inv.paid_amount);
    const res = await fetch('/api/invoices', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'record_payment', invoice_id: inv.id, amount: bal, payment_mode: 'NEFT / RTGS' }),
    });
    const d = await res.json();
    if (d.ok) { toast(`Recorded ${d.payment_no}`); load(); }
  }

  async function saveCustLogin(e) {
    e.preventDefault();
    const res = await fetch('/api/invoices', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'customer_login_create', ...custLoginForm }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Failed');
    toast(`Customer login created for ${d.email}`);
    setShowNewCustLogin(false);
    setCustLoginForm({ account_id: '', full_name: '', email: '', phone: '', password: '' });
    load();
  }

  async function openTkt(id) {
    const res = await fetch('/api/invoices', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'ticket_detail', id }),
    });
    const d = await res.json();
    if (d.ok) setTktThread(d);
  }

  async function sendTktReply(e) {
    e.preventDefault();
    if (!replyMsg.trim()) return;
    await fetch('/api/invoices', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'ticket_reply', ticket_id: tktThread.ticket.id, message: replyMsg.trim() }),
    });
    setReplyMsg('');
    openTkt(tktThread.ticket.id);
    load();
  }

  async function updateTktStatus(id, status) {
    await fetch('/api/invoices', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'ticket_status', id, status }),
    });
    toast(`Ticket updated to ${status}`);
    load();
  }

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center">
          <h1 className="page-title">Invoices, Balance Payments &amp; Support Desk</h1>
        </div>
        <div className="flex gap-8">
          <button type="button" className="jblue-outline-button" onClick={() => setShowNewCustLogin(true)}><Plus size={12} /> Customer Login</button>
          <button type="button" className="jblue-button" onClick={() => setShowNewInv(true)}><Plus size={12} /> New Invoice</button>
        </div>
      </div>

      <div className="view-tabs-bar">
        {[
          { id: 'invoices', label: `Invoices (${data.invoices.length})` },
          { id: 'payments', label: `Balance Payments (${data.payments.length})` },
          { id: 'tickets', label: `Customer Support Tickets (${data.tickets.length})` },
          { id: 'portals', label: `Customer Portal Logins (${data.customerLogins.length})` },
        ].map((t) => (
          <button key={t.id} type="button" className={`view-tab ${tab === t.id ? 'active' : ''}`} onClick={() => router.replace(`/invoices?tab=${t.id}`)}>
            {t.label}
          </button>
        ))}
      </div>

      <div className="page-body">
        {tab === 'invoices' ? (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th><th className="text-right">Sub Total (Excl. GST)</th><th className="text-right">Total</th><th className="text-right">Balance Amount</th><th>Status</th><th className="text-right">Action</th></tr></thead>
              <tbody>
                {data.invoices.map((i) => {
                  const bal = Math.max(0, i.grand_total - i.paid_amount);
                  return (
                    <tr key={i.id}>
                      <td><code>{i.po_no || '-'}</code></td>
                      <td className="fs-11">{i.invoice_date}</td>
                      <td><code>{i.invoice_no}</code></td>
                      <td><code>{i.caseno || '-'}</code></td>
                      <td className="fw-600">{i.customer_name}</td>
                      <td className="text-right">{inr(i.subtotal)}</td>
                      <td className="text-right fw-700">{inr(i.grand_total)}</td>
                      <td className={`text-right ${bal > 0 ? 'text-red fw-700' : 'text-green'}`}>{inr(bal)}</td>
                      <td><span className={`jstatus-pill ${i.status === 'Paid' ? 'pill-cyan' : i.status === 'Partial' ? 'pill-amber' : 'pill-danger'}`}>{i.status}</span></td>
                      <td className="text-right">
                        {bal > 0 ? <button type="button" className="btn-emerald btn-sm" onClick={() => recordBalancePayment(i)}>Mark Balance Paid</button> : 'Settled'}
                      </td>
                    </tr>
                  );
                })}
                {data.invoices.length === 0 ? <tr><td colSpan={10} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No invoices yet.</td></tr> : null}
              </tbody>
            </table>
          </div>
        ) : tab === 'payments' ? (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Receipt #</th><th>Date</th><th>Invoice #</th><th>Customer</th><th>Mode</th><th>Ref</th><th>Paid By</th><th className="text-right">Amount</th></tr></thead>
              <tbody>
                {data.payments.map((p) => (
                  <tr key={p.id}>
                    <td><code>{p.payment_no}</code></td><td>{p.payment_date}</td><td className="fw-600">{p.invoice_no}</td><td>{p.customer_name}</td><td><span className="jstatus-pill pill-info">{p.payment_mode}</span></td><td><code>{p.reference_no}</code></td><td>{p.paid_by_name}</td><td className="text-right fw-700 text-green">{inr(p.amount)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : tab === 'tickets' ? (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Ticket #</th><th>Customer</th><th>Subject</th><th>Priority</th><th>Status</th><th>SLA</th><th className="text-right">Action</th></tr></thead>
              <tbody>
                {data.tickets.map((t) => (
                  <tr key={t.id}>
                    <td><code>{t.ticket_no}</code></td>
                    <td className="fw-600">{t.customer_name}</td>
                    <td>{t.subject}</td>
                    <td><span className={`jstatus-pill ${t.priority === 'High' || t.priority === 'Urgent' ? 'pill-danger' : 'pill-info'}`}>{t.priority}</span></td>
                    <td>
                      <select className="filter-select" style={{ height: 24, fontSize: 11 }} value={t.status} onChange={(e) => updateTktStatus(t.id, e.target.value)}>
                        {['Open', 'In Progress', 'Resolved', 'Closed'].map((s) => <option key={s}>{s}</option>)}
                      </select>
                    </td>
                    <td className="fs-11">{t.sla_due}</td>
                    <td className="text-right"><button type="button" className="jblue-outline-button btn-sm" onClick={() => openTkt(t.id)}>Reply ({t.reply_count})</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Customer Name</th><th>Account</th><th>Login Email</th><th>Phone</th><th>Status</th><th>Created</th></tr></thead>
              <tbody>
                {data.customerLogins.map((c) => (
                  <tr key={c.id}>
                    <td className="fw-700">{c.full_name}</td><td className="text-teal fw-600">{c.acct_name} ({c.acct_code})</td><td><code>{c.email}</code></td><td>{c.phone || '-'}</td><td><span className="jstatus-pill pill-cyan">Active</span></td><td className="fs-11">{c.created_at}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {showNewInv ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Issue Customer Invoice</h3><button type="button" className="modal-close" onClick={() => setShowNewInv(false)}>&times;</button></div>
            <form onSubmit={saveInvoice}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Customer Account</label><select className="form-select" value={invForm.account_id} onChange={(e) => setInvForm({ ...invForm, account_id: e.target.value })}><option value="">-- Custom Name --</option>{data.accounts.map((a) => <option key={a.id} value={a.id}>{a.acct_name}</option>)}</select></div>
                  <div className="form-group"><label className="form-label">Or Customer Name</label><input className="form-input" value={invForm.customer_name} onChange={(e) => setInvForm({ ...invForm, customer_name: e.target.value })} /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">PO No</label><input className="form-input" value={invForm.po_no} onChange={(e) => setInvForm({ ...invForm, po_no: e.target.value })} placeholder="PO/CUST/26-101" /></div>
                  <div className="form-group"><label className="form-label">Case #</label><input className="form-input" value={invForm.caseno} onChange={(e) => setInvForm({ ...invForm, caseno: e.target.value })} /></div>
                </div>
                <div className="form-group"><label className="form-label">Item Name</label><input className="form-input" value={invForm.item_name} onChange={(e) => setInvForm({ ...invForm, item_name: e.target.value })} required /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Qty</label><input type="number" className="form-input" value={invForm.qty} onChange={(e) => setInvForm({ ...invForm, qty: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Unit Price (₹)</label><input type="number" className="form-input" value={invForm.unit_price} onChange={(e) => setInvForm({ ...invForm, unit_price: e.target.value })} required /></div>
                </div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Create Invoice</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {showNewCustLogin ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Create Customer Portal Login</h3><button type="button" className="modal-close" onClick={() => setShowNewCustLogin(false)}>&times;</button></div>
            <form onSubmit={saveCustLogin}>
              <div className="modal-body">
                <div className="form-group"><label className="form-label">Customer Account *</label><select className="form-select" value={custLoginForm.account_id} onChange={(e) => setCustLoginForm({ ...custLoginForm, account_id: e.target.value })} required><option value="">-- Select Account --</option>{data.accounts.map((a) => <option key={a.id} value={a.id}>{a.acct_name}</option>)}</select></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Contact Full Name *</label><input className="form-input" value={custLoginForm.full_name} onChange={(e) => setCustLoginForm({ ...custLoginForm, full_name: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Phone</label><input className="form-input" value={custLoginForm.phone} onChange={(e) => setCustLoginForm({ ...custLoginForm, phone: e.target.value })} /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Portal Email *</label><input type="email" className="form-input" value={custLoginForm.email} onChange={(e) => setCustLoginForm({ ...custLoginForm, email: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Password (min 6) *</label><input className="form-input" value={custLoginForm.password} onChange={(e) => setCustLoginForm({ ...custLoginForm, password: e.target.value })} required /></div>
                </div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Issue Customer Login</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {tktThread ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>{tktThread.ticket.ticket_no} — {tktThread.ticket.subject}</h3><button type="button" className="modal-close" onClick={() => setTktThread(null)}>&times;</button></div>
            <div className="modal-body">
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8, maxHeight: 250, overflowY: 'auto', marginBottom: 12 }}>
                {tktThread.replies.map((r) => (
                  <div key={r.id} style={{ padding: 9, borderRadius: 4, background: r.sender_type === 'customer' ? '#eef6ff' : '#f4f7f9', borderLeft: `3px solid ${r.sender_type === 'customer' ? 'var(--ev-sky-500)' : 'var(--ev-teal-paid)'}` }}>
                    <div className="flex-between fs-11 mb-4"><strong>{r.sender_name} ({r.sender_type})</strong><span className="text-muted">{r.created_at}</span></div>
                    <div>{r.message}</div>
                  </div>
                ))}
              </div>
              <form onSubmit={sendTktReply} className="flex gap-8">
                <input className="form-input" placeholder="Reply to customer..." value={replyMsg} onChange={(e) => setReplyMsg(e.target.value)} required />
                <button type="submit" className="jblue-button"><Send size={12} /> Reply</button>
              </form>
            </div>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function InvoicesPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading...</div>}><InvoicesInner /></Suspense>;
}
