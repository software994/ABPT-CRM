'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import {
  FileText,
  Briefcase,
  CreditCard,
  LifeBuoy,
  RefreshCw,
  Printer,
  Plus,
  Send,
  LogOut,
  CheckCircle2,
} from 'lucide-react';
import BrandLogo from '@/components/BrandLogo';
import { useAuth } from '@/components/AuthContext';

const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

function CustomerInner() {
  const { customer, org, loading, refreshMe, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const tab = sp.get('tab') || 'overview';

  const [data, setData] = useState(null);
  const [invModal, setInvModal] = useState(null);
  const [payInv, setPayInv] = useState(null);
  const [payForm, setPayForm] = useState({ amount: '', payment_mode: 'UPI', reference_no: '', notes: '' });
  const [showNewTkt, setShowNewTkt] = useState(false);
  const [tktForm, setTktForm] = useState({ subject: '', category: 'Technical Support', caseno: '', invoice_no: '', priority: 'Medium', description: '' });
  const [tktThread, setTktThread] = useState(null);
  const [replyMsg, setReplyMsg] = useState('');

  const load = useCallback(async () => {
    const res = await fetch('/api/customer', { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) setData(d);
  }, []);

  useEffect(() => {
    if (loading) return;
    if (!customer) {
      router.replace('/login');
      return;
    }
    load();
  }, [loading, customer, router, load]);

  async function handleLogout() {
    await fetch('/api/auth', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'logout' }),
    });
    await refreshMe();
    toast('Signed out.');
    router.push('/login');
  }

  async function openInvoice(id) {
    const res = await fetch('/api/customer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'invoice_detail', id }),
    });
    const d = await res.json();
    if (d.ok) setInvModal(d);
  }

  function startPay(inv) {
    const bal = Math.max(0, Math.round((inv.grand_total - inv.paid_amount) * 100) / 100);
    setPayInv(inv);
    setPayForm({ amount: String(bal), payment_mode: 'UPI', reference_no: `UTR${Date.now().toString().slice(-6)}`, notes: '' });
  }

  async function submitPayment(e) {
    e.preventDefault();
    const res = await fetch('/api/customer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'pay_balance',
        invoice_id: payInv.id,
        amount: Number(payForm.amount),
        payment_mode: payForm.payment_mode,
        reference_no: payForm.reference_no,
        notes: payForm.notes,
      }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Payment failed');
    toast(`Payment ${d.payment_no} confirmed!`);
    setPayInv(null);
    load();
  }

  async function submitTicket(e) {
    e.preventDefault();
    const res = await fetch('/api/customer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'ticket_create', ...tktForm }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Failed to raise ticket');
    toast(`Support Ticket ${d.ticket_no} raised!`);
    setShowNewTkt(false);
    setTktForm({ subject: '', category: 'Technical Support', caseno: '', invoice_no: '', priority: 'Medium', description: '' });
    router.replace('/customer?tab=tickets');
    load();
  }

  async function openTicketThread(id) {
    const res = await fetch('/api/customer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'ticket_detail', id }),
    });
    const d = await res.json();
    if (d.ok) setTktThread(d);
  }

  async function sendReply(e) {
    e.preventDefault();
    if (!replyMsg.trim()) return;
    const res = await fetch('/api/customer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'ticket_reply', ticket_id: tktThread.ticket.id, message: replyMsg.trim() }),
    });
    const d = await res.json();
    if (d.ok) {
      setReplyMsg('');
      openTicketThread(tktThread.ticket.id);
      load();
    }
  }

  if (loading || !customer || !data) {
    return (
      <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
        <span className="text-muted fw-600">Loading Customer Portal...</span>
      </div>
    );
  }

  const k = data.kpis;
  const tabs = [
    { id: 'overview', label: 'Overview', icon: CheckCircle2 },
    { id: 'cases', label: `Ongoing Cases (${data.ongoingCases.length})`, icon: Briefcase },
    { id: 'invoices', label: `Invoices (${data.invoices.length})`, icon: FileText },
    { id: 'payments', label: `Balance Payments (${data.payments.length})`, icon: CreditCard },
    { id: 'tickets', label: `Support Tickets (${data.tickets.length})`, icon: LifeBuoy },
  ];

  const invPill = (st) => (st === 'Paid' ? 'pill-cyan' : st === 'Partial' ? 'pill-amber' : 'pill-danger');
  const tktPill = (st) => (st === 'Closed' || st === 'Resolved' ? 'pill-cyan' : st === 'In Progress' ? 'pill-info' : 'pill-amber');

  return (
    <div className="app-shell">
      <header className="ev-topbar">
        <div className="ev-topbar-left">
          <BrandLogo size={30} title={`${org?.company_name || 'ABPT'} • Customer Portal`} darkBg />
          <nav className="ev-head-nav" style={{ marginLeft: 14 }}>
            {tabs.map((t) => (
              <button
                key={t.id}
                type="button"
                className={`ev-menu-btn ${tab === t.id ? 'active' : ''}`}
                onClick={() => router.replace(`/customer?tab=${t.id}`)}
              >
                {t.label}
              </button>
            ))}
          </nav>
        </div>

        <div className="ev-topbar-right">
          <span className="jstatus-pill pill-info">{customer.acct_name}</span>
          <button type="button" className="ev-head-icon" title="Refresh" onClick={() => { load(); toast('Refreshed'); }}>
            <RefreshCw size={14} />
          </button>
          <button type="button" className="jblue-outline-button btn-sm" style={{ background: '#fff' }} onClick={handleLogout}>
            <LogOut size={12} /> Sign Out
          </button>
        </div>
      </header>

      <main className="main-viewport">
        <div className="page-header">
          <div className="flex-center">
            <h1 className="page-title">{customer.acct_name}</h1>
            <span className="page-count-pill">Contact: {customer.full_name} &bull; {customer.acct_code}</span>
          </div>
          <div className="flex gap-8">
            <button type="button" className="jblue-outline-button" onClick={() => router.replace('/customer?tab=invoices')}>
              <CreditCard size={12} /> Pay Balance ({inr(k.balanceDue)})
            </button>
            <button type="button" className="jblue-button" onClick={() => setShowNewTkt(true)}>
              <Plus size={12} /> Raise Support Ticket
            </button>
          </div>
        </div>

        <div className="page-body">
          {tab === 'overview' ? (
            <>
              <div className="kpi-grid-4">
                <div className="kpi-tile"><div className="kpi-tile-lbl">Total Invoices Value</div><div className="kpi-tile-val">{inr(k.totalBilled)}</div><div className="fs-11 text-muted">{data.invoices.length} Invoices (Invoice # wise)</div></div>
                <div className="kpi-tile"><div className="kpi-tile-lbl">Ongoing Cases</div><div className="kpi-tile-val">{k.activeCasesCount}</div><div className="fs-11 text-muted">{data.ongoingCases.length} Active Company Cases</div></div>
                <div className="kpi-tile" style={{ borderLeftColor: 'var(--ev-amber)' }}><div className="kpi-tile-lbl">Support Tickets</div><div className="kpi-tile-val">{data.tickets.length}</div><div className="fs-11 text-muted">{k.openTicketsCount} Open Tickets</div></div>
                <div className="kpi-tile" style={{ borderLeftColor: 'var(--ev-danger)' }}><div className="kpi-tile-lbl">Balance Payments Due</div><div className="kpi-tile-val text-red">{inr(k.balanceDue)}</div><div className="fs-11 text-muted">Paid: {inr(k.totalPaid)}</div></div>
              </div>

              <div className="card mb-12">
                <div className="card-header">
                  <h3 className="card-title">Invoices (Invoice Number Wise)</h3>
                  <button type="button" className="btn-ghost fs-11" onClick={() => router.replace('/customer?tab=invoices')}>Full View &rsaquo;</button>
                </div>
                <div className="table-wrap" style={{ boxShadow: 'none' }}>
                  <table className="crm-table">
                    <thead>
                      <tr>
                        <th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th>
                        <th className="text-right">Sub Total (Without GST)</th><th className="text-right">Total</th><th className="text-right">Balance Amount</th><th className="text-right">Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.invoices.map((inv) => {
                        const bal = Math.max(0, inv.grand_total - inv.paid_amount);
                        return (
                          <tr key={inv.id}>
                            <td><code>{inv.po_no || '-'}</code></td>
                            <td className="fs-11">{inv.invoice_date}</td>
                            <td><button type="button" className="record-link" onClick={() => openInvoice(inv.id)}>{inv.invoice_no}</button></td>
                            <td><code>{inv.caseno || '-'}</code></td>
                            <td className="fw-600">{customer.acct_name}</td>
                            <td className="text-right">{inr(inv.subtotal)}</td>
                            <td className="text-right fw-700">{inr(inv.grand_total)}</td>
                            <td className={`text-right fw-700 ${bal > 0 ? 'text-red' : 'text-green'}`}>{inr(bal)}</td>
                            <td className="text-right">
                              {bal > 0 ? <button type="button" className="jblue-button btn-sm" onClick={() => startPay(inv)}>Pay Balance</button> : <span className="jstatus-pill pill-cyan">Paid</span>}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>

              <div className="card">
                <div className="card-header">
                  <h3 className="card-title">Ongoing Cases</h3>
                  <button type="button" className="btn-ghost fs-11" onClick={() => router.replace('/customer?tab=cases')}>Full View &rsaquo;</button>
                </div>
                <div className="table-wrap" style={{ boxShadow: 'none' }}>
                  <table className="crm-table">
                    <thead>
                      <tr>
                        <th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th>
                        <th className="text-right">Order Qty</th><th className="text-right">Delivery Qty</th><th>Expected Date</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.ongoingCases.map((c) => (
                        <tr key={c.id}>
                          <td><code>{c.caseno}</code></td>
                          <td><code>{c.po_no || '-'}</code></td>
                          <td className="fw-700">{c.item_name || c.title}</td>
                          <td className="text-muted">{c.item_desc || c.notes || '-'}</td>
                          <td className="text-right fw-600">{c.order_qty || 0}</td>
                          <td className="text-right text-green fw-600">{c.delivery_qty || 0}</td>
                          <td className="fs-11">{c.expected_date || c.next_followup_date || '-'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </>
          ) : tab === 'cases' ? (
            <div className="table-wrap">
              <table className="crm-table">
                <thead>
                  <tr>
                    <th>Case No</th><th>PO No</th><th>Item Name</th><th>Item Desc</th>
                    <th className="text-right">Order Qty</th><th className="text-right">Delivery Qty</th><th>Expected Date</th><th>Status</th><th className="text-right">Help</th>
                  </tr>
                </thead>
                <tbody>
                  {data.ongoingCases.map((c) => (
                    <tr key={c.id}>
                      <td><code>{c.caseno}</code></td>
                      <td><code>{c.po_no || '-'}</code></td>
                      <td className="fw-700">{c.item_name || c.title}</td>
                      <td className="text-muted">{c.item_desc || c.notes || '-'}</td>
                      <td className="text-right fw-600">{c.order_qty || 0}</td>
                      <td className="text-right text-green fw-600">{c.delivery_qty || 0}</td>
                      <td className="fs-11">{c.expected_date || c.next_followup_date || '-'}</td>
                      <td><span className="jstatus-pill pill-navy">{c.stage}</span></td>
                      <td className="text-right">
                        <button type="button" className="jblue-outline-button btn-sm" onClick={() => { setTktForm({ ...tktForm, caseno: c.caseno, subject: `Update requested on ${c.caseno}` }); setShowNewTkt(true); }}>
                          Raise Ticket
                        </button>
                      </td>
                    </tr>
                  ))}
                  {data.ongoingCases.length === 0 ? <tr><td colSpan={9} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No ongoing cases found.</td></tr> : null}
                </tbody>
              </table>
            </div>
          ) : tab === 'invoices' ? (
            <div className="table-wrap">
              <table className="crm-table">
                <thead>
                  <tr>
                    <th>PO No</th><th>Invoice Date</th><th>Invoice No</th><th>Case No</th><th>Cust Name</th>
                    <th className="text-right">Sub Total (Excl. GST)</th><th className="text-right">Total</th><th className="text-right">Balance Amount</th><th>Status</th><th className="text-right">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {data.invoices.map((inv) => {
                    const bal = Math.max(0, inv.grand_total - inv.paid_amount);
                    return (
                      <tr key={inv.id}>
                        <td><code>{inv.po_no || '-'}</code></td>
                        <td className="fs-11">{inv.invoice_date}</td>
                        <td><button type="button" className="record-link" onClick={() => openInvoice(inv.id)}>{inv.invoice_no}</button></td>
                        <td><code>{inv.caseno || '-'}</code></td>
                        <td className="fw-600">{customer.acct_name}</td>
                        <td className="text-right">{inr(inv.subtotal)}</td>
                        <td className="text-right fw-700">{inr(inv.grand_total)}</td>
                        <td className={`text-right fw-700 ${bal > 0 ? 'text-red' : 'text-green'}`}>{inr(bal)}</td>
                        <td><span className={`jstatus-pill ${invPill(inv.status)}`}>{inv.status}</span></td>
                        <td className="text-right">
                          <div className="flex gap-6" style={{ justifyContent: 'flex-end' }}>
                            <button type="button" className="jblue-outline-button btn-sm" onClick={() => openInvoice(inv.id)}>View / Print</button>
                            {bal > 0 ? <button type="button" className="jblue-button btn-sm" onClick={() => startPay(inv)}>Pay Balance</button> : null}
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          ) : tab === 'payments' ? (
            <>
              <div className="card card-body mb-12 flex-between flex-wrap gap-8" style={{ background: '#f8fbff' }}>
                <div>
                  <div className="fs-11 fw-700 text-muted">TOTAL OUTSTANDING BALANCE ACROSS INVOICES</div>
                  <div style={{ fontSize: 20, fontWeight: 800, color: k.balanceDue > 0 ? 'var(--ev-danger)' : 'var(--ev-teal-paid)' }}>{inr(k.balanceDue)}</div>
                </div>
                <div className="flex gap-8 flex-wrap">
                  {data.invoices.filter((i) => i.grand_total - i.paid_amount > 0).map((inv) => (
                    <button key={inv.id} type="button" className="jblue-button" onClick={() => startPay(inv)}>
                      Pay {inv.invoice_no} ({inr(inv.grand_total - inv.paid_amount)})
                    </button>
                  ))}
                </div>
              </div>

              <div className="table-wrap">
                <table className="crm-table">
                  <thead><tr><th>Receipt #</th><th>Date</th><th>Invoice #</th><th>Mode</th><th>Reference / UTR</th><th>Paid By</th><th>Status</th><th className="text-right">Amount</th></tr></thead>
                  <tbody>
                    {data.payments.map((p) => (
                      <tr key={p.id}>
                        <td><code>{p.payment_no}</code></td>
                        <td className="fs-11">{p.payment_date}</td>
                        <td className="fw-600 text-teal">{p.invoice_no}</td>
                        <td><span className="jstatus-pill pill-info">{p.payment_mode}</span></td>
                        <td><code>{p.reference_no}</code></td>
                        <td>{p.paid_by_name}</td>
                        <td><span className="jstatus-pill pill-cyan">{p.status}</span></td>
                        <td className="text-right fw-700 text-green">{inr(p.amount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          ) : (
            <div className="table-wrap">
              <table className="crm-table">
                <thead><tr><th>Ticket #</th><th>Subject</th><th>Category</th><th>Case / Inv</th><th>Priority</th><th>Status</th><th>SLA</th><th>Replies</th><th className="text-right">Thread</th></tr></thead>
                <tbody>
                  {data.tickets.map((t) => (
                    <tr key={t.id}>
                      <td><code>{t.ticket_no}</code></td>
                      <td className="fw-700">{t.subject}</td>
                      <td>{t.category}</td>
                      <td className="fs-11">{t.caseno || '-'} {t.invoice_no ? `/ ${t.invoice_no}` : ''}</td>
                      <td><span className={`jstatus-pill ${t.priority === 'High' || t.priority === 'Urgent' ? 'pill-danger' : 'pill-info'}`}>{t.priority}</span></td>
                      <td><span className={`jstatus-pill ${tktPill(t.status)}`}>{t.status}</span></td>
                      <td className="fs-11">{t.sla_due}</td>
                      <td>{t.reply_count || 0}</td>
                      <td className="text-right"><button type="button" className="jblue-outline-button btn-sm" onClick={() => openTicketThread(t.id)}>Open &amp; Reply</button></td>
                    </tr>
                  ))}
                  {data.tickets.length === 0 ? <tr><td colSpan={9} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No support tickets raised yet.</td></tr> : null}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </main>

      {/* INVOICE DETAIL MODAL */}
      {invModal ? (
        <div className="modal-backdrop">
          <div className="modal-card wide">
            <div className="modal-head"><h3>Invoice {invModal.invoice.invoice_no}</h3><button type="button" className="modal-close" onClick={() => setInvModal(null)}>&times;</button></div>
            <div className="modal-body">
              <div className="flex-between mb-12">
                <div><strong>{invModal.invoice.customer_name}</strong><div className="fs-11 text-muted">Case: {invModal.invoice.caseno || '-'} &bull; Due: {invModal.invoice.due_date}</div></div>
                <span className={`jstatus-pill ${invPill(invModal.invoice.status)}`}>{invModal.invoice.status}</span>
              </div>
              <table className="crm-table mb-12">
                <thead><tr><th>Code</th><th>Item</th><th>HSN</th><th>Qty</th><th>Rate</th><th>GST</th><th className="text-right">Total</th></tr></thead>
                <tbody>
                  {invModal.details.map((d) => (
                    <tr key={d.id}><td><code>{d.item_code}</code></td><td>{d.item_name}</td><td>{d.hsn_code}</td><td>{d.qty}</td><td>{inr(d.unit_price)}</td><td>{d.gst_rate}%</td><td className="text-right fw-700">{inr(d.line_total)}</td></tr>
                  ))}
                </tbody>
              </table>
              <div className="text-right">
                <div>Grand Total: <strong>{inr(invModal.invoice.grand_total)}</strong> &bull; Paid: <strong className="text-green">{inr(invModal.invoice.paid_amount)}</strong></div>
                <div className="fw-700 text-red mt-4" style={{ fontSize: 15 }}>Balance Due: {inr(Math.max(0, invModal.invoice.grand_total - invModal.invoice.paid_amount))}</div>
              </div>
            </div>
            <div className="modal-foot">
              {invModal.invoice.grand_total - invModal.invoice.paid_amount > 0 ? (
                <button type="button" className="jblue-button" onClick={() => { const x = invModal.invoice; setInvModal(null); startPay(x); }}>Pay Balance</button>
              ) : null}
              <button type="button" className="jblue-outline-button" onClick={() => window.print()}><Printer size={12} /> Print</button>
            </div>
          </div>
        </div>
      ) : null}

      {/* PAY BALANCE MODAL */}
      {payInv ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Pay Balance — {payInv.invoice_no}</h3><button type="button" className="modal-close" onClick={() => setPayInv(null)}>&times;</button></div>
            <form onSubmit={submitPayment}>
              <div className="modal-body">
                <div className="card card-body mb-12" style={{ background: '#f8fbff' }}>
                  Remaining Balance: <strong className="text-red">{inr(payInv.grand_total - payInv.paid_amount)}</strong> (supports full or partial payment)
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Amount to Pay (₹) *</label><input type="number" step="0.01" className="form-input" value={payForm.amount} onChange={(e) => setPayForm({ ...payForm, amount: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Payment Mode</label><select className="form-select" value={payForm.payment_mode} onChange={(e) => setPayForm({ ...payForm, payment_mode: e.target.value })}><option>UPI</option><option>NEFT / RTGS</option><option>Credit / Debit Card</option><option>Cheque</option></select></div>
                </div>
                <div className="form-group"><label className="form-label">Transaction / UTR Reference *</label><input className="form-input" value={payForm.reference_no} onChange={(e) => setPayForm({ ...payForm, reference_no: e.target.value })} required /></div>
                <div className="form-group"><label className="form-label">Remarks</label><input className="form-input" value={payForm.notes} onChange={(e) => setPayForm({ ...payForm, notes: e.target.value })} placeholder="Optional payment note" /></div>
              </div>
              <div className="modal-foot"><button type="submit" className="btn-emerald">Confirm &amp; Pay Balance</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {/* RAISE SUPPORT TICKET MODAL */}
      {showNewTkt ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Raise Support Ticket</h3><button type="button" className="modal-close" onClick={() => setShowNewTkt(false)}>&times;</button></div>
            <form onSubmit={submitTicket}>
              <div className="modal-body">
                <div className="form-group"><label className="form-label">Subject *</label><input className="form-input" value={tktForm.subject} onChange={(e) => setTktForm({ ...tktForm, subject: e.target.value })} required /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Category</label><select className="form-select" value={tktForm.category} onChange={(e) => setTktForm({ ...tktForm, category: e.target.value })}><option>Technical Support</option><option>Billing / Invoice</option><option>Documentation</option><option>Service &amp; Field</option></select></div>
                  <div className="form-group"><label className="form-label">Priority</label><select className="form-select" value={tktForm.priority} onChange={(e) => setTktForm({ ...tktForm, priority: e.target.value })}><option>Low</option><option>Medium</option><option>High</option><option>Urgent</option></select></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Ongoing Case #</label><select className="form-select" value={tktForm.caseno} onChange={(e) => setTktForm({ ...tktForm, caseno: e.target.value })}><option value="">-- Optional --</option>{data.ongoingCases.map((c) => <option key={c.id} value={c.caseno}>{c.caseno} — {c.title}</option>)}</select></div>
                  <div className="form-group"><label className="form-label">Invoice #</label><select className="form-select" value={tktForm.invoice_no} onChange={(e) => setTktForm({ ...tktForm, invoice_no: e.target.value })}><option value="">-- Optional --</option>{data.invoices.map((i) => <option key={i.id} value={i.invoice_no}>{i.invoice_no}</option>)}</select></div>
                </div>
                <div className="form-group"><label className="form-label">Description *</label><textarea className="form-textarea" rows={3} value={tktForm.description} onChange={(e) => setTktForm({ ...tktForm, description: e.target.value })} required /></div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Submit Ticket</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {/* TICKET THREAD MODAL */}
      {tktThread ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>{tktThread.ticket.ticket_no} — {tktThread.ticket.subject}</h3><button type="button" className="modal-close" onClick={() => setTktThread(null)}>&times;</button></div>
            <div className="modal-body">
              <div className="flex-between mb-12">
                <span className="fs-11 text-muted">Priority: {tktThread.ticket.priority} &bull; SLA: {tktThread.ticket.sla_due}</span>
                <span className={`jstatus-pill ${tktPill(tktThread.ticket.status)}`}>{tktThread.ticket.status}</span>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8, maxHeight: 260, overflowY: 'auto', marginBottom: 12 }}>
                {tktThread.replies.map((r) => (
                  <div key={r.id} style={{ padding: 9, borderRadius: 4, background: r.sender_type === 'customer' ? '#eef6ff' : '#f4f7f9', borderLeft: `3px solid ${r.sender_type === 'customer' ? 'var(--ev-sky-500)' : 'var(--ev-teal-paid)'}` }}>
                    <div className="flex-between fs-11 mb-4"><strong>{r.sender_name} ({r.sender_type})</strong><span className="text-muted">{r.created_at}</span></div>
                    <div>{r.message}</div>
                  </div>
                ))}
              </div>
              <form onSubmit={sendReply} className="flex gap-8">
                <input className="form-input" placeholder="Write a reply..." value={replyMsg} onChange={(e) => setReplyMsg(e.target.value)} required />
                <button type="submit" className="jblue-button"><Send size={12} /> Reply</button>
              </form>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}

export default function CustomerPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading Customer Portal...</div>}><CustomerInner /></Suspense>;
}
