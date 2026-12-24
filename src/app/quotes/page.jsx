'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { Plus, Search, Printer } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

const QUOTE_STATUSES = ['All', 'Draft', 'Quote Review', 'Sent', 'Quote Revision', 'Approved', 'Rejected', 'Expired'];
const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

function QuotesInner() {
  const { user, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();

  const statusFilter = sp.get('status') || 'All';
  const qParam = sp.get('q') || '';
  const leadIdParam = sp.get('lead_id') || '';

  const [qInput, setQInput] = useState(qParam);
  const [quotes, setQuotes] = useState([]);
  const [total, setTotal] = useState(0);
  const [detail, setDetail] = useState(null);
  const [showNew, setShowNew] = useState(sp.get('action') === 'new');

  // Quote Builder
  const [itemsPool, setItemsPool] = useState([]);
  const [itemSearch, setItemSearch] = useState('');
  const [pickedItemId, setPickedItemId] = useState('');
  const [pickQty, setPickQty] = useState(1);
  const [custName, setCustName] = useState('');
  const [caseNo, setCaseNo] = useState('');
  const [validity, setValidity] = useState(15);
  const [lines, setLines] = useState([]);

  const load = useCallback(async () => {
    const qs = new URLSearchParams({
      ...(statusFilter !== 'All' ? { status: statusFilter } : {}),
      ...(qParam ? { q: qParam } : {}),
    });
    const res = await fetch(`/api/quotes?${qs.toString()}`, { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) { setQuotes(d.quotes || []); setTotal(d.total || 0); }
  }, [statusFilter, qParam]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);

  useEffect(() => {
    if (!showNew) return;
    fetch(`/api/items?q=${encodeURIComponent(itemSearch)}`).then((r) => r.json()).then((d) => {
      if (d.ok) {
        setItemsPool(d.hits || []);
        if (!pickedItemId && d.hits?.length) setPickedItemId(String(d.hits[0].id));
      }
    });
  }, [showNew, itemSearch, pickedItemId]);

  useEffect(() => {
    if (!leadIdParam || !user?.onboarding_done) return;
    fetch('/api/crm', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'lead_detail', id: Number(leadIdParam) }),
    }).then((r) => r.json()).then((d) => {
      if (d.ok && d.lead) {
        setCustName(d.lead.acct_name || d.lead.title || '');
        setCaseNo(d.lead.caseno || '');
        setShowNew(true);
      }
    });
  }, [leadIdParam, user]);

  useEffect(() => {
    const t = setTimeout(() => {
      if (qInput !== qParam) {
        router.replace(`/quotes?${new URLSearchParams({ ...(statusFilter !== 'All' ? { status: statusFilter } : {}), ...(qInput ? { q: qInput } : {}) }).toString()}`);
      }
    }, 250);
    return () => clearTimeout(t);
  }, [qInput]);

  function addLine() {
    const it = itemsPool.find((x) => String(x.id) === String(pickedItemId));
    if (!it) return toast('Add items in Item Master first!');
    setLines((prev) => [...prev, {
      item_id: it.id, item_code: it.item_code, item_name: it.name,
      make: it.make, hsn_code: it.hsn_code, qty: Math.max(1, Number(pickQty) || 1),
      unit_price: Number(it.selling_price || 0), gst_rate: Number(it.gst_rate ?? 18),
    }]);
  }

  async function submitQuote(e) {
    e.preventDefault();
    if (!lines.length) return toast('Add at least 1 line item.');
    const res = await fetch('/api/quotes', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'quote_save',
        customer_name: custName,
        caseno: caseNo,
        lead_id: leadIdParam ? Number(leadIdParam) : null,
        validity_days: validity,
        items: lines,
      }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Error creating quote');
    toast(`Created ${d.quote_no}`);
    setShowNew(false);
    setLines([]);
    load();
  }

  async function openDetail(id) {
    const res = await fetch('/api/quotes', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'quote_detail', id }),
    });
    const d = await res.json();
    if (d.ok) setDetail(d);
  }

  async function changeStatus(id, status) {
    await fetch('/api/quotes', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'quote_status', id, status }),
    });
    toast(`Updated status to ${status}`);
    load();
  }

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center"><h1 className="page-title">Quotations</h1><span className="page-count-pill">{total} Quotes</span></div>
        <button type="button" className="jblue-button" onClick={() => setShowNew(true)}><Plus size={13} /> New Quote</button>
      </div>

      <div className="toolbar">
        <div className="flex-center flex-wrap">
          <div className="search-box"><Search size={13} /><input placeholder="Search Quote #, Customer, Case..." value={qInput} onChange={(e) => setQInput(e.target.value)} /></div>
          <select className="filter-select" value={statusFilter} onChange={(e) => router.replace(`/quotes?${new URLSearchParams({ ...(e.target.value !== 'All' ? { status: e.target.value } : {}), ...(qParam ? { q: qParam } : {}) }).toString()}`)}>
            {QUOTE_STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
          </select>
        </div>
      </div>

      <div className="page-body">
        <div className="table-wrap">
          <table className="crm-table">
            <thead><tr><th>Quote #</th><th>Rev</th><th>Date</th><th>Case #</th><th>Customer</th><th>Prepared By</th><th>Status</th><th className="text-right">Grand Total</th><th className="text-right">View</th></tr></thead>
            <tbody>
              {quotes.map((q) => (
                <tr key={q.id}>
                  <td><button type="button" className="record-link" onClick={() => openDetail(q.id)}>{q.quote_no}</button></td>
                  <td><span className="jstatus-pill pill-gray">R{q.revision_no}</span></td>
                  <td className="fs-11">{q.quote_date}</td>
                  <td><code>{q.caseno || '-'}</code></td>
                  <td className="fw-600">{q.customer_name}</td>
                  <td>{q.sales_person}</td>
                  <td>
                    <select className="filter-select" style={{ height: 23, fontSize: 11 }} value={q.status} onChange={(e) => changeStatus(q.id, e.target.value)}>
                      {QUOTE_STATUSES.slice(1).map((s) => <option key={s}>{s}</option>)}
                    </select>
                  </td>
                  <td className="text-right fw-700 text-teal">{inr(q.grand_total)}</td>
                  <td className="text-right"><button type="button" className="jblue-outline-button btn-sm" onClick={() => openDetail(q.id)}>Details</button></td>
                </tr>
              ))}
              {quotes.length === 0 ? <tr><td colSpan={9} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No quotations yet.</td></tr> : null}
            </tbody>
          </table>
        </div>
      </div>

      {showNew ? (
        <div className="modal-backdrop">
          <div className="modal-card wide">
            <div className="modal-head"><h3>Create Quotation (quotes + quote_details)</h3><button type="button" className="modal-close" onClick={() => setShowNew(false)}>&times;</button></div>
            <form onSubmit={submitQuote}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Customer / Account *</label><input className="form-input" value={custName} onChange={(e) => setCustName(e.target.value)} required /></div>
                  <div className="form-group"><label className="form-label">Case No</label><input className="form-input" value={caseNo} onChange={(e) => setCaseNo(e.target.value)} placeholder="CASE-XXXX" /></div>
                </div>
                <div className="card card-body mb-12" style={{ background: '#f8fbff' }}>
                  <div className="fs-11 fw-700 text-teal mb-4">ADD ITEM FROM ITEM MASTER</div>
                  <div className="flex gap-8 flex-wrap">
                    <input className="form-input" style={{ width: 200 }} placeholder="Search SKU / Name..." value={itemSearch} onChange={(e) => setItemSearch(e.target.value)} />
                    <select className="form-select" style={{ flex: 1 }} value={pickedItemId} onChange={(e) => setPickedItemId(e.target.value)}>
                      {itemsPool.map((it) => <option key={it.id} value={it.id}>{it.item_code} — {it.name} ({inr(it.selling_price)})</option>)}
                    </select>
                    <input type="number" min={1} className="form-input" style={{ width: 70 }} value={pickQty} onChange={(e) => setPickQty(e.target.value)} />
                    <button type="button" className="jblue-button" onClick={addLine}>+ Add</button>
                  </div>
                </div>
                <table className="crm-table">
                  <thead><tr><th>Item</th><th>Qty</th><th>Rate</th><th>GST %</th><th className="text-right">Total</th><th /></tr></thead>
                  <tbody>
                    {lines.map((l, idx) => (
                      <tr key={idx}>
                        <td>{l.item_code} — {l.item_name}</td>
                        <td>{l.qty}</td>
                        <td>{inr(l.unit_price)}</td>
                        <td>{l.gst_rate}%</td>
                        <td className="text-right fw-700">{inr(l.qty * l.unit_price)}</td>
                        <td><button type="button" className="btn-danger btn-sm" onClick={() => setLines(lines.filter((_, i) => i !== idx))}>&times;</button></td>
                      </tr>
                    ))}
                    {lines.length === 0 ? <tr><td colSpan={6} className="text-muted" style={{ textAlign: 'center', padding: 16 }}>Add items above (make sure items exist in Item Master).</td></tr> : null}
                  </tbody>
                </table>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Quotation</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {detail ? (
        <div className="modal-backdrop">
          <div className="modal-card wide">
            <div className="modal-head"><h3>Quotation {detail.quote.quote_no} (Rev {detail.quote.revision_no})</h3><button type="button" className="modal-close" onClick={() => setDetail(null)}>&times;</button></div>
            <div className="modal-body">
              <div className="flex-between mb-12">
                <div><strong>{detail.quote.customer_name}</strong><div className="fs-11 text-muted">Case: {detail.quote.caseno || '-'} &bull; Date: {detail.quote.quote_date}</div></div>
                <span className="jstatus-pill pill-info">{detail.quote.status}</span>
              </div>
              <table className="crm-table mb-12">
                <thead><tr><th>Code</th><th>Item Description</th><th>Qty</th><th>Unit Price</th><th>GST</th><th className="text-right">Line Total</th></tr></thead>
                <tbody>
                  {detail.details.map((d) => (
                    <tr key={d.id}><td><code>{d.item_code}</code></td><td>{d.item_name}</td><td>{d.qty}</td><td>{inr(d.unit_price)}</td><td>{d.gst_rate}%</td><td className="text-right fw-700">{inr(d.line_total)}</td></tr>
                  ))}
                </tbody>
              </table>
              <div className="text-right fw-700" style={{ fontSize: 15 }}>Grand Total (incl. GST): <span className="text-teal">{inr(detail.quote.grand_total)}</span></div>
            </div>
            <div className="modal-foot"><button type="button" className="jblue-button" onClick={() => window.print()}><Printer size={12} /> Print Quote</button></div>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function QuotesPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading quotes...</div>}><QuotesInner /></Suspense>;
}
