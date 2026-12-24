'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import Link from 'next/link';
import { ChevronRight, ChevronDown, Plus, Search, Upload, PhoneCall, FileText } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

const STAGES = ['New', 'RFQ', 'Budgetory', 'Quote Revision', 'Negotiation', 'Won', 'Lost'];
const QUALITIES = ['Raw', 'MQL', 'SQL', 'Hot'];
const SOURCES = ['Direct', 'Website', 'WhatsApp', 'Referral', 'Cold Call', 'Exhibition'];
const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

function LeadsInner() {
  const { user, updatePreferences, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();

  const view = sp.get('view') || user?.leads_view_pref || 'accordion';
  const stage = sp.get('stage') || 'All';
  const quality = sp.get('quality') || 'All';
  const owner = sp.get('owner') || '';
  const qParam = sp.get('q') || '';
  const page = Math.max(1, Number(sp.get('page') || 1));
  const limit = Math.min(200, Math.max(10, Number(sp.get('limit') || 25)));

  const [searchInput, setSearchInput] = useState(qParam);
  const [leads, setLeads] = useState([]);
  const [total, setTotal] = useState(0);
  const [stageCounts, setStageCounts] = useState([]);
  const [meta, setMeta] = useState({ accounts: [], contacts: [], salesStaff: [] });
  const [expandedIds, setExpandedIds] = useState({});
  const [selectedIds, setSelectedIds] = useState([]);
  const [bulkStage, setBulkStage] = useState('');
  const [bulkOwner, setBulkOwner] = useState('');
  const [dragId, setDragId] = useState(null);

  // Modals
  const [showNew, setShowNew] = useState(sp.get('action') === 'new');
  const [showImport, setShowImport] = useState(false);
  const [actLead, setActLead] = useState(null);
  const [csvText, setCsvText] = useState('');

  // New Lead Form
  const [nl, setNl] = useState({
    title: '', customer_po_no: '', item_name: '', item_desc: '', order_qty: '1', delivery_qty: '0', expected_date: '',
    lead_quality: 'Raw', lead_source: 'Direct', stage: 'New',
    account_id: '', contact_id: '', assigned_sales_id: '', expected_value: '50000',
    next_followup_date: '', priority: 'Medium', notes: '',
  });
  // Activity Form
  const [act, setAct] = useState({ activity_type: 'Call', summary: '', notes: '', next_followup_date: '' });

  function setQuery(updates) {
    const params = new URLSearchParams(sp.toString());
    Object.entries(updates).forEach(([k, v]) => {
      if (v === '' || v === null || v === undefined || v === 'All') params.delete(k);
      else params.set(k, String(v));
    });
    router.replace(`/leads?${params.toString()}`);
  }

  const loadLeads = useCallback(async () => {
    const qs = new URLSearchParams({
      resource: 'leads',
      page: String(page),
      limit: String(view === 'kanban' ? 120 : limit),
      ...(stage !== 'All' ? { stage } : {}),
      ...(quality !== 'All' ? { quality } : {}),
      ...(owner ? { owner } : {}),
      ...(qParam ? { q: qParam } : {}),
    });
    const res = await fetch(`/api/crm?${qs.toString()}`, { cache: 'no-store' });
    const data = await res.json();
    if (data.ok) {
      setLeads(data.leads || []);
      setTotal(data.total || 0);
      setStageCounts(data.stageCounts || []);
      setSelectedIds([]);
    }
  }, [page, limit, view, stage, quality, owner, qParam]);

  useEffect(() => {
    if (!user?.onboarding_done) return;
    loadLeads();
  }, [user, loadLeads]);

  useEffect(() => {
    if (!user?.onboarding_done) return;
    fetch('/api/crm?resource=meta').then((r) => r.json()).then((d) => {
      if (d.ok) setMeta({ accounts: d.accounts, contacts: d.contacts, salesStaff: d.salesStaff });
    });
  }, [user]);

  useEffect(() => {
    const t = setTimeout(() => {
      if (searchInput !== qParam) setQuery({ q: searchInput, page: 1 });
    }, 260);
    return () => clearTimeout(t);
  }, [searchInput]);

  async function changeView(nextView) {
    setQuery({ view: nextView, page: 1 });
    await updatePreferences({ leads_view_pref: nextView });
  }

  function toggleExpand(id) {
    setExpandedIds((prev) => ({ ...prev, [id]: !prev[id] }));
  }

  function toggleSelect(id) {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  }

  async function changeStage(id, nextStage) {
    await fetch('/api/crm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'lead_stage', id, stage: nextStage }),
    });
    toast(`Moved to ${nextStage}`);
    loadLeads();
  }

  async function applyBulk(type) {
    const payload = type === 'stage' ? { action: 'lead_bulk_update', ids: selectedIds, stage: bulkStage } : { action: 'lead_bulk_update', ids: selectedIds, assigned_sales_id: bulkOwner };
    const res = await fetch('/api/crm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const d = await res.json();
    if (d.ok) {
      toast(`Updated ${d.updated} leads`);
      setBulkStage('');
      setBulkOwner('');
      loadLeads();
    }
  }

  async function submitNewLead(e) {
    e.preventDefault();
    const res = await fetch('/api/crm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'lead_save', ...nl }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Error saving lead');
    toast(`Created ${d.caseno}`);
    setShowNew(false);
    setNl({ title: '', customer_po_no: '', item_name: '', item_desc: '', order_qty: '1', delivery_qty: '0', expected_date: '', lead_quality: 'Raw', lead_source: 'Direct', stage: 'New', account_id: '', contact_id: '', assigned_sales_id: '', expected_value: '50000', next_followup_date: '', priority: 'Medium', notes: '' });
    loadLeads();
  }

  async function submitActivity(e) {
    e.preventDefault();
    const res = await fetch('/api/crm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'lead_activity_add', lead_id: actLead.id, ...act }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Failed');
    toast('Follow-up saved!');
    setActLead(null);
    setAct({ activity_type: 'Call', summary: '', notes: '', next_followup_date: '' });
    loadLeads();
  }

  async function submitCsvImport() {
    const lines = csvText.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    if (lines.length < 2) return toast('Paste header + at least 1 lead row.');
    const headers = lines[0].split(',').map((h) => h.trim().toLowerCase());
    const rows = lines.slice(1).map((ln) => {
      const vals = ln.split(',').map((v) => v.trim());
      const o = {};
      headers.forEach((h, i) => { o[h] = vals[i] || ''; });
      return o;
    });
    const res = await fetch('/api/crm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'lead_bulk_import', rows }),
    });
    const d = await res.json();
    if (d.ok) {
      toast(`Imported ${d.created} leads!`);
      setShowImport(false);
      setCsvText('');
      loadLeads();
    }
  }

  const totalPages = Math.max(1, Math.ceil(total / limit));
  const qualPill = (q) => (q === 'Hot' || q === 'SQL' ? 'pill-amber' : q === 'MQL' ? 'pill-info' : 'pill-gray');

  return (
    <AppShell onRefresh={loadLeads}>
      <div className="page-header">
        <div className="flex-center">
          <h1 className="page-title">Leads Pipeline</h1>
          <span className="page-count-pill">{total.toLocaleString('en-IN')} Leads</span>
        </div>
        <div className="flex gap-8 flex-wrap">
          <div className="ev-period-tabs">
            {[
              { id: 'accordion', label: 'Chevron' },
              { id: 'compact', label: 'Small Table' },
              { id: 'grid', label: 'Grid' },
              { id: 'kanban', label: 'Kanban' },
            ].map((v) => (
              <button key={v.id} type="button" className={`ev-period-tab ${view === v.id ? 'active' : ''}`} onClick={() => changeView(v.id)}>
                {v.label}
              </button>
            ))}
          </div>
          <button type="button" className="jblue-outline-button" onClick={() => setShowImport(true)}><Upload size={12} /> Import CSV</button>
          <button type="button" className="jblue-button" onClick={() => setShowNew(true)}><Plus size={13} /> New Lead</button>
        </div>
      </div>

      {/* Filter Toolbar */}
      <div className="toolbar">
        <div className="flex-center flex-wrap">
          <div className="search-box">
            <Search size={13} />
            <input placeholder="Filter leads by name, case #, account..." value={searchInput} onChange={(e) => setSearchInput(e.target.value)} />
          </div>
          <select className="filter-select" value={stage} onChange={(e) => setQuery({ stage: e.target.value, page: 1 })}>
            <option value="All">Stage: All</option>
            {STAGES.map((s) => <option key={s} value={s}>{s}</option>)}
          </select>
          <select className="filter-select" value={quality} onChange={(e) => setQuery({ quality: e.target.value, page: 1 })}>
            <option value="All">Quality: All</option>
            {QUALITIES.map((q) => <option key={q} value={q}>{q}</option>)}
          </select>
          <select className="filter-select" value={owner} onChange={(e) => setQuery({ owner: e.target.value, page: 1 })}>
            <option value="">Owner: All Staff</option>
            {meta.salesStaff.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
          </select>
        </div>
        <div className="flex-center">
          <select className="filter-select" value={limit} onChange={(e) => setQuery({ limit: e.target.value, page: 1 })}>
            <option value={25}>25 / page</option>
            <option value={50}>50 / page</option>
            <option value={100}>100 / page</option>
          </select>
        </div>
      </div>

      {/* Bulk Action Bar */}
      {selectedIds.length > 0 ? (
        <div className="toolbar" style={{ background: '#eff6ff' }}>
          <span className="fw-700 text-teal">{selectedIds.length} Selected</span>
          <div className="flex-center flex-wrap">
            <select className="filter-select" value={bulkStage} onChange={(e) => setBulkStage(e.target.value)}>
              <option value="">Bulk Stage...</option>
              {STAGES.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
            {bulkStage ? <button type="button" className="jblue-button btn-sm" onClick={() => applyBulk('stage')}>Apply Stage</button> : null}
            <select className="filter-select" value={bulkOwner} onChange={(e) => setBulkOwner(e.target.value)}>
              <option value="">Assign Salesperson...</option>
              {meta.salesStaff.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
            </select>
            {bulkOwner ? <button type="button" className="jblue-button btn-sm" onClick={() => applyBulk('owner')}>Assign</button> : null}
          </div>
        </div>
      ) : null}

      <div className="page-body">
        {/* 1. CHEVRON ACCORDION VIEW */}
        {view === 'accordion' ? (
          <div className="lead-acc-list">
            {leads.map((l) => {
              const isOpen = !!expandedIds[l.id];
              return (
                <div key={l.id} className="lead-acc-item">
                  <div className="lead-acc-row" onClick={() => toggleExpand(l.id)}>
                    <input type="checkbox" checked={selectedIds.includes(l.id)} onClick={(e) => e.stopPropagation()} onChange={() => toggleSelect(l.id)} />
                    <code>{l.caseno}</code>
                    <div className="lead-acc-title">{l.title}</div>
                    <span className={`jstatus-pill ${qualPill(l.lead_quality)}`}>{l.lead_quality}</span>
                    <div onClick={(e) => e.stopPropagation()}>
                      <select className="filter-select" style={{ height: 24, fontSize: 11, width: '100%' }} value={l.stage} onChange={(e) => changeStage(l.id, e.target.value)}>
                        {STAGES.map((s) => <option key={s} value={s}>{s}</option>)}
                      </select>
                    </div>
                    <div className="fw-700 text-right text-teal">{inr(l.expected_value)}</div>
                    <div className="text-right text-teal">{isOpen ? <ChevronDown size={15} /> : <ChevronRight size={15} />}</div>
                  </div>
                  {isOpen ? (
                    <div className="lead-acc-details">
                      <div><div className="fs-11 text-muted">Account</div><strong>{l.acct_name || 'Unlinked'}</strong></div>
                      <div><div className="fs-11 text-muted">Contact</div><strong>{l.contact_name || '-'}</strong> <span className="fs-11">{l.contact_phone || ''}</span></div>
                      <div><div className="fs-11 text-muted">Salesperson</div><strong>{l.assigned_sales_name || 'Unassigned'}</strong></div>
                      <div><div className="fs-11 text-muted">Follow-Up / Source</div><strong>{l.next_followup_date || 'Not set'}</strong> &bull; {l.lead_source}</div>
                      {l.notes ? <div style={{ gridColumn: '1 / -1' }} className="fs-12 text-muted">Notes: {l.notes}</div> : null}
                      <div style={{ gridColumn: '1 / -1' }} className="flex gap-8">
                        <button type="button" className="jblue-outline-button btn-sm" onClick={() => setActLead(l)}><PhoneCall size={11} /> Log Follow-Up</button>
                        <Link href={`/quotes?action=new&lead_id=${l.id}`} className="jblue-button btn-sm"><FileText size={11} /> Create Quote</Link>
                      </div>
                    </div>
                  ) : null}
                </div>
              );
            })}
            {leads.length === 0 ? <div className="text-muted" style={{ padding: 28, textAlign: 'center' }}>No leads found matching current filters.</div> : null}
          </div>
        ) : view === 'compact' ? (
          /* 2. COMPACT SMALL TABLE VIEW */
          <div className="table-wrap">
            <table className="crm-table">
              <thead>
                <tr>
                  <th style={{ width: 28 }} />
                  <th>Case #</th><th>Lead Name</th><th>Account &amp; Contact</th><th>Salesperson</th><th>Quality</th><th>Stage</th><th>Follow-Up</th><th className="text-right">Value</th><th className="text-right">Action</th>
                </tr>
              </thead>
              <tbody>
                {leads.map((l) => (
                  <tr key={l.id}>
                    <td><input type="checkbox" checked={selectedIds.includes(l.id)} onChange={() => toggleSelect(l.id)} /></td>
                    <td><code>{l.caseno}</code></td>
                    <td className="fw-600">{l.title}</td>
                    <td>{l.acct_name || '-'} <span className="fs-11 text-muted">({l.contact_name || '-'})</span></td>
                    <td>{l.assigned_sales_name || '-'}</td>
                    <td><span className={`jstatus-pill ${qualPill(l.lead_quality)}`}>{l.lead_quality}</span></td>
                    <td>
                      <select className="filter-select" style={{ height: 23, fontSize: 11 }} value={l.stage} onChange={(e) => changeStage(l.id, e.target.value)}>
                        {STAGES.map((s) => <option key={s} value={s}>{s}</option>)}
                      </select>
                    </td>
                    <td className="fs-11">{l.next_followup_date || '-'}</td>
                    <td className="text-right fw-700 text-teal">{inr(l.expected_value)}</td>
                    <td className="text-right">
                      <button type="button" className="jblue-outline-button btn-sm" onClick={() => setActLead(l)}>Follow-Up</button>
                    </td>
                  </tr>
                ))}
                {leads.length === 0 ? <tr><td colSpan={10} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No leads found.</td></tr> : null}
              </tbody>
            </table>
          </div>
        ) : view === 'grid' ? (
          /* 3. GRID CARD VIEW */
          <div className="grid-3">
            {leads.map((l) => (
              <div key={l.id} className="card card-body">
                <div className="flex-between mb-4">
                  <code>{l.caseno}</code>
                  <span className={`jstatus-pill ${qualPill(l.lead_quality)}`}>{l.lead_quality}</span>
                </div>
                <div className="fw-700 mb-4">{l.title}</div>
                <div className="fs-11 text-muted mb-8">{l.acct_name || 'No Account'} &bull; {l.assigned_sales_name || 'Unassigned'}</div>
                <div className="flex-between mb-8">
                  <span className="jstatus-pill pill-navy">{l.stage}</span>
                  <strong className="text-teal">{inr(l.expected_value)}</strong>
                </div>
                <div className="flex gap-6">
                  <button type="button" className="jblue-outline-button btn-sm w-full" onClick={() => setActLead(l)}>Follow-Up</button>
                  <Link href={`/quotes?action=new&lead_id=${l.id}`} className="jblue-button btn-sm w-full">Quote</Link>
                </div>
              </div>
            ))}
          </div>
        ) : (
          /* 4. DRAG & DROP KANBAN VIEW */
          <div className="kanban-board">
            {STAGES.slice(0, 6).map((st) => {
              const colLeads = leads.filter((l) => l.stage === st);
              const totalCol = stageCounts.find((c) => c.stage === st)?.cnt || colLeads.length;
              return (
                <div key={st} className="kanban-col" onDragOver={(e) => e.preventDefault()} onDrop={() => dragId && changeStage(dragId, st)}>
                  <div className="kanban-col-head"><span>{st}</span><span className="jstatus-pill pill-info">{totalCol}</span></div>
                  <div className="kanban-cards">
                    {colLeads.slice(0, 25).map((l) => (
                      <div key={l.id} className="kanban-card" draggable onDragStart={() => setDragId(l.id)}>
                        <div className="flex-between mb-4"><code>{l.caseno}</code><span className={`jstatus-pill ${qualPill(l.lead_quality)}`}>{l.lead_quality}</span></div>
                        <div className="fw-600 mb-4">{l.title}</div>
                        <div className="fs-11 text-muted mb-4">{l.acct_name || '-'} &bull; {l.assigned_sales_name || '-'}</div>
                        <div className="flex-between"><strong className="text-teal">{inr(l.expected_value)}</strong><button type="button" className="btn-ghost fs-11" onClick={() => setActLead(l)}>+ Call</button></div>
                      </div>
                    ))}
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {/* Pagination Footer */}
        {view !== 'kanban' && total > 0 ? (
          <div className="flex-between mt-12">
            <span className="fs-11 text-muted">Page {page} of {totalPages} ({total} total leads)</span>
            <div className="flex gap-6">
              <button type="button" className="jblue-outline-button btn-sm" disabled={page <= 1} onClick={() => setQuery({ page: page - 1 })}>Prev</button>
              <button type="button" className="jblue-outline-button btn-sm" disabled={page >= totalPages} onClick={() => setQuery({ page: page + 1 })}>Next</button>
            </div>
          </div>
        ) : null}
      </div>

      {/* NEW LEAD MODAL */}
      {showNew ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Create Lead</h3><button type="button" className="modal-close" onClick={() => setShowNew(false)}>&times;</button></div>
            <form onSubmit={submitNewLead}>
              <div className="modal-body">
                <div className="form-group"><label className="form-label">Lead / Case Title *</label><input className="form-input" value={nl.title} onChange={(e) => setNl({ ...nl, title: e.target.value })} required /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Customer PO No</label><input className="form-input" value={nl.customer_po_no} onChange={(e) => setNl({ ...nl, customer_po_no: e.target.value })} placeholder="PO/CUST/..." /></div>
                  <div className="form-group"><label className="form-label">Item Name</label><input className="form-input" value={nl.item_name} onChange={(e) => setNl({ ...nl, item_name: e.target.value })} placeholder="Primary item" /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Item Description</label><input className="form-input" value={nl.item_desc} onChange={(e) => setNl({ ...nl, item_desc: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Expected Delivery Date</label><input type="date" className="form-input" value={nl.expected_date} onChange={(e) => setNl({ ...nl, expected_date: e.target.value })} /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Order Qty</label><input type="number" className="form-input" value={nl.order_qty} onChange={(e) => setNl({ ...nl, order_qty: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Delivery Qty</label><input type="number" className="form-input" value={nl.delivery_qty} onChange={(e) => setNl({ ...nl, delivery_qty: e.target.value })} /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Quality</label><select className="form-select" value={nl.lead_quality} onChange={(e) => setNl({ ...nl, lead_quality: e.target.value })}>{QUALITIES.map((q) => <option key={q}>{q}</option>)}</select></div>
                  <div className="form-group"><label className="form-label">Stage</label><select className="form-select" value={nl.stage} onChange={(e) => setNl({ ...nl, stage: e.target.value })}>{STAGES.map((s) => <option key={s}>{s}</option>)}</select></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Account</label><select className="form-select" value={nl.account_id} onChange={(e) => setNl({ ...nl, account_id: e.target.value })}><option value="">-- Optional --</option>{meta.accounts.map((a) => <option key={a.id} value={a.id}>{a.acct_name}</option>)}</select></div>
                  <div className="form-group"><label className="form-label">Contact (Auto-Routes Owner)</label><select className="form-select" value={nl.contact_id} onChange={(e) => setNl({ ...nl, contact_id: e.target.value })}><option value="">-- Optional --</option>{meta.contacts.map((c) => <option key={c.id} value={c.id}>{c.full_name} ({c.assigned_sales_name || 'Unassigned'})</option>)}</select></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Assign Salesperson</label><select className="form-select" value={nl.assigned_sales_id} onChange={(e) => setNl({ ...nl, assigned_sales_id: e.target.value })}><option value="">Auto from Contact / Me</option>{meta.salesStaff.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}</select></div>
                  <div className="form-group"><label className="form-label">Source</label><select className="form-select" value={nl.lead_source} onChange={(e) => setNl({ ...nl, lead_source: e.target.value })}>{SOURCES.map((s) => <option key={s}>{s}</option>)}</select></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Expected Value (₹)</label><input type="number" className="form-input" value={nl.expected_value} onChange={(e) => setNl({ ...nl, expected_value: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Next Follow-Up Date</label><input type="date" className="form-input" value={nl.next_followup_date} onChange={(e) => setNl({ ...nl, next_followup_date: e.target.value })} /></div>
                </div>
                <div className="form-group"><label className="form-label">Notes</label><textarea className="form-textarea" rows={2} value={nl.notes} onChange={(e) => setNl({ ...nl, notes: e.target.value })} /></div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Lead</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {/* FOLLOW-UP MODAL */}
      {actLead ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Log Follow-Up — {actLead.caseno}</h3><button type="button" className="modal-close" onClick={() => setActLead(null)}>&times;</button></div>
            <form onSubmit={submitActivity}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Channel</label><select className="form-select" value={act.activity_type} onChange={(e) => setAct({ ...act, activity_type: e.target.value })}><option>Call</option><option>WhatsApp</option><option>Meeting</option><option>Email</option></select></div>
                  <div className="form-group"><label className="form-label">Next Follow-Up Date</label><input type="date" className="form-input" value={act.next_followup_date} onChange={(e) => setAct({ ...act, next_followup_date: e.target.value })} /></div>
                </div>
                <div className="form-group"><label className="form-label">Summary *</label><input className="form-input" value={act.summary} onChange={(e) => setAct({ ...act, summary: e.target.value })} required /></div>
                <div className="form-group"><label className="form-label">Notes</label><textarea className="form-textarea" rows={2} value={act.notes} onChange={(e) => setAct({ ...act, notes: e.target.value })} /></div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Activity</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {/* BULK CSV IMPORT MODAL */}
      {showImport ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Bulk Import Monthly Leads (CSV)</h3><button type="button" className="modal-close" onClick={() => setShowImport(false)}>&times;</button></div>
            <div className="modal-body">
              <p className="fs-12 text-muted mb-8">Paste CSV rows for fast batch import (optimized for 1k–2k leads/mo):</p>
              <textarea className="form-textarea" rows={7} placeholder={'title,lead_quality,stage,expected_value,lead_source\nValve Requirement Q1,SQL,RFQ,120000,Website'} value={csvText} onChange={(e) => setCsvText(e.target.value)} />
            </div>
            <div className="modal-foot"><button type="button" className="jblue-button" onClick={submitCsvImport}>Import Leads</button></div>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function LeadsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading leads...</div>}><LeadsInner /></Suspense>;
}
