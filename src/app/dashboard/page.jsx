'use client';

import React, { useState, useEffect, useCallback } from 'react';
import Link from 'next/link';
import { X, Plus, ArrowRight, Users, FileText, Package, ShieldCheck, CalendarClock, TrendingUp } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

export default function DashboardPage() {
  const { user, org, updatePreferences, toast } = useAuth();
  const [data, setData] = useState(null);

  const load = useCallback(async () => {
    const res = await fetch('/api/dashboard', { cache: 'no-store' });
    const json = await res.json();
    if (json.ok) setData(json);
  }, []);

  useEffect(() => {
    if (user?.onboarding_done) load();
  }, [user, load]);

  async function closeWelcome() {
    await updatePreferences({ dismissed_welcome: 1 });
    toast('Welcome notice hidden.');
  }

  const k = data?.kpis || {};
  const role = data?.role || user?.role_key || 'SuperAdmin';

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center">
          <h1 className="page-title">{user?.role_name || 'Workspace'} Dashboard</h1>
          <span className="page-count-pill">{org?.company_name}</span>
        </div>
        <div className="flex gap-8 flex-wrap">
          {['SuperAdmin', 'Admin', 'Director', 'SalesManager', 'SalesPerson'].includes(role) ? (
            <Link href="/leads?action=new" className="jblue-button"><Plus size={13} /> New Lead</Link>
          ) : null}
          {['SuperAdmin', 'Admin', 'QuotationMaker', 'SalesManager'].includes(role) ? (
            <Link href="/quotes?action=new" className="jblue-outline-button"><FileText size={13} /> New Quote</Link>
          ) : null}
          {['SuperAdmin', 'Admin', 'ItemMasterManager'].includes(role) ? (
            <Link href="/items?tab=setup" className="jblue-outline-button"><Package size={13} /> Import Items</Link>
          ) : null}
        </div>
      </div>

      <div className="page-body">
        {/* Optional Dismissible Compact Greeting Card with Close Button */}
        {user && !user.dismissed_welcome ? (
          <div
            className="card mb-12 flex-between"
            style={{ padding: '8px 14px', background: '#f8fbff', borderLeft: '3px solid var(--ev-sky-500)' }}
          >
            <div className="fs-12">
              Signed in as <strong>{user.full_name}</strong> ({user.role_name}). Customize your color palette, small font, or vertical sidebar in{' '}
              <Link href="/settings?section=appearance" className="fw-700">Appearance Settings</Link>.
            </div>
            <button
              type="button"
              className="btn-ghost"
              title="Close welcome notice"
              aria-label="Close"
              onClick={closeWelcome}
            >
              <X size={15} />
            </button>
          </div>
        ) : null}

        {!data ? (
          <div className="card card-body text-muted">Loading role metrics...</div>
        ) : (
          <>
            {/* ROLE 1 & 2: SUPER ADMIN / ADMIN */}
            {role === 'SuperAdmin' || role === 'Admin' ? (
              <>
                <div className="kpi-grid-4">
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Total CRM Leads</div><div className="kpi-tile-val">{k.totalLeads}</div><div className="fs-11 text-muted">Pipeline: {inr(k.pipelineValue)}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Quotations</div><div className="kpi-tile-val">{k.quotesCount}</div><div className="fs-11 text-muted">Value: {inr(k.quotesValue)}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Active Staff &amp; Sessions</div><div className="kpi-tile-val">{k.staffCount} / {k.activeSessions}</div><div className="fs-11 text-muted">Company Code: {org?.org_code}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Item Master SKUs</div><div className="kpi-tile-val">{k.totalItems}</div><div className="fs-11 text-red">{k.lowStockCount} Low Stock</div></div>
                </div>

                <div className="grid-2">
                  <div className="card">
                    <div className="card-header">
                      <h3 className="card-title"><Users size={14} style={{ verticalAlign: 'middle' }} /> Team Pipeline Contribution</h3>
                      <Link href="/team" className="fs-11 fw-700">Manage Staff &rsaquo;</Link>
                    </div>
                    <table className="crm-table">
                      <thead><tr><th>Staff Member</th><th>Role</th><th>Leads</th><th className="text-right">Pipeline</th></tr></thead>
                      <tbody>
                        {data.teamLeaderboard.map((t) => (
                          <tr key={t.id}>
                            <td className="fw-600">{t.full_name}</td>
                            <td><span className="jstatus-pill pill-info">{t.role_name}</span></td>
                            <td>{t.leads_count}</td>
                            <td className="text-right fw-700">{inr(t.pipeline_val)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>

                  <div className="card">
                    <div className="card-header">
                      <h3 className="card-title"><ShieldCheck size={14} style={{ verticalAlign: 'middle' }} /> Recent Governance &amp; Audit Activity</h3>
                      <Link href="/audit-logs" className="fs-11 fw-700">All Logs &rsaquo;</Link>
                    </div>
                    <table className="crm-table">
                      <thead><tr><th>Actor</th><th>Module</th><th>Action</th><th className="text-right">Time</th></tr></thead>
                      <tbody>
                        {data.recentLogs.map((l) => (
                          <tr key={l.id}>
                            <td className="fw-600">{l.staff_name}</td>
                            <td><span className="jstatus-pill pill-navy">{l.module}</span></td>
                            <td>{l.action}</td>
                            <td className="text-right fs-11 text-muted">{String(l.created_at).slice(11, 16)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            ) : null}

            {/* ROLE 3: DIRECTOR */}
            {role === 'Director' ? (
              <>
                <div className="kpi-grid-4">
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Active Pipeline</div><div className="kpi-tile-val">{inr(k.pipelineValue)}</div><div className="fs-11 text-muted">{k.totalLeads} Total Leads</div></div>
                  <div className="kpi-tile" style={{ borderLeftColor: 'var(--ev-teal-paid)' }}><div className="kpi-tile-lbl">Closed Won Revenue</div><div className="kpi-tile-val text-green">{inr(k.wonValue)}</div><div className="fs-11 text-muted">Converted deals</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Quoted Business</div><div className="kpi-tile-val">{inr(k.quotesValue)}</div><div className="fs-11 text-muted">{k.pendingQuotes} Pending Review</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Accounts &amp; Contacts</div><div className="kpi-tile-val">{k.acctCount} / {k.contactCount}</div><div className="fs-11 text-muted">Active customer base</div></div>
                </div>

                <div className="grid-2">
                  <div className="card">
                    <div className="card-header"><h3 className="card-title"><TrendingUp size={14} /> Funnel Stage Breakdown</h3><Link href="/leads?view=kanban" className="fs-11 fw-700">Open Pipeline &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Stage</th><th>Leads</th><th className="text-right">Expected Value</th></tr></thead>
                      <tbody>
                        {data.stageCounts.map((s) => (
                          <tr key={s.stage}><td className="fw-600">{s.stage}</td><td>{s.cnt}</td><td className="text-right fw-700">{inr(s.total_val)}</td></tr>
                        ))}
                        {data.stageCounts.length === 0 ? <tr><td colSpan={3} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No leads yet.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">Salesperson Performance</h3></div>
                    <table className="crm-table">
                      <thead><tr><th>Salesperson</th><th>Leads</th><th>Won</th><th className="text-right">Value</th></tr></thead>
                      <tbody>
                        {data.teamLeaderboard.map((t) => (
                          <tr key={t.id}><td className="fw-600">{t.full_name}</td><td>{t.leads_count}</td><td>{t.won_count}</td><td className="text-right fw-700">{inr(t.pipeline_val)}</td></tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            ) : null}

            {/* ROLE 4: SALES MANAGER */}
            {role === 'SalesManager' ? (
              <>
                <div className="kpi-grid-4">
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Team Leads</div><div className="kpi-tile-val">{k.totalLeads}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Team Pipeline</div><div className="kpi-tile-val">{inr(k.pipelineValue)}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Scheduled Follow-Ups</div><div className="kpi-tile-val">{data.dueFollowups.length}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Quotes Awaiting Review</div><div className="kpi-tile-val">{k.pendingQuotes}</div></div>
                </div>
                <div className="grid-2">
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">Team Workload &amp; Conversion</h3><Link href="/leads" className="fs-11 fw-700">Inspect Leads &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Owner</th><th>Leads</th><th>Won</th><th className="text-right">Pipeline</th></tr></thead>
                      <tbody>
                        {data.teamLeaderboard.map((t) => (
                          <tr key={t.id}><td className="fw-600">{t.full_name}</td><td>{t.leads_count}</td><td>{t.won_count}</td><td className="text-right fw-700">{inr(t.pipeline_val)}</td></tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">Follow-Up SLA Watchlist</h3><Link href="/followups" className="fs-11 fw-700">Open Queue &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Lead</th><th>Owner</th><th>Due Date</th><th className="text-right">Stage</th></tr></thead>
                      <tbody>
                        {data.dueFollowups.map((f) => (
                          <tr key={f.id}><td className="fw-600">{f.title}</td><td>{f.assigned_sales_name}</td><td>{f.next_followup_date}</td><td className="text-right"><span className="jstatus-pill pill-amber">{f.stage}</span></td></tr>
                        ))}
                        {data.dueFollowups.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No pending follow-ups.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            ) : null}

            {/* ROLE 5: SALES PERSON */}
            {role === 'SalesPerson' ? (
              <>
                <div className="kpi-grid-4">
                  <div className="kpi-tile"><div className="kpi-tile-lbl">My Active Leads</div><div className="kpi-tile-val">{data.myLeads.length}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">My Due Follow-Ups</div><div className="kpi-tile-val">{data.dueFollowups.length}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Assigned Accounts</div><div className="kpi-tile-val">{k.acctCount}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Active Quotations</div><div className="kpi-tile-val">{k.quotesCount}</div></div>
                </div>
                <div className="grid-2">
                  <div className="card">
                    <div className="card-header"><h3 className="card-title"><CalendarClock size={14} /> My Daily Follow-Up Queue</h3><Link href="/followups" className="fs-11 fw-700">All Follow-Ups &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Lead / Account</th><th>Contact</th><th>Follow-Up</th><th className="text-right">Value</th></tr></thead>
                      <tbody>
                        {data.dueFollowups.map((f) => (
                          <tr key={f.id}><td><Link href={`/leads?q=${f.caseno}`} className="record-link">{f.title}</Link><div className="fs-11 text-muted">{f.acct_name}</div></td><td>{f.contact_name || '-'}</td><td><span className="jstatus-pill pill-amber">{f.next_followup_date}</span></td><td className="text-right fw-700">{inr(f.expected_value)}</td></tr>
                        ))}
                        {data.dueFollowups.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No scheduled calls today.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">My Latest Leads</h3><Link href="/leads?view=accordion" className="fs-11 fw-700">Chevron View &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Case</th><th>Lead Name</th><th>Quality</th><th className="text-right">Stage</th></tr></thead>
                      <tbody>
                        {data.myLeads.map((l) => (
                          <tr key={l.id}><td><code>{l.caseno}</code></td><td className="fw-600">{l.title}</td><td><span className="jstatus-pill pill-info">{l.lead_quality}</span></td><td className="text-right"><span className="jstatus-pill pill-navy">{l.stage}</span></td></tr>
                        ))}
                        {data.myLeads.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No leads assigned yet.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            ) : null}

            {/* ROLE 6: QUOTATION MAKER */}
            {role === 'QuotationMaker' ? (
              <>
                <div className="kpi-grid-4">
                  <div className="kpi-tile"><div className="kpi-tile-lbl">RFQs Waiting Quote</div><div className="kpi-tile-val">{data.rfqLeads.length}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Total Quotes</div><div className="kpi-tile-val">{k.quotesCount}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Pending Review</div><div className="kpi-tile-val">{k.pendingQuotes}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Approved Quotes</div><div className="kpi-tile-val text-green">{k.approvedQuotes}</div></div>
                </div>
                <div className="grid-2">
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">RFQ &amp; Revision Leads Queue</h3><Link href="/leads?stage=RFQ" className="fs-11 fw-700">View RFQs &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Case</th><th>Lead / Account</th><th>Stage</th><th className="text-right">Action</th></tr></thead>
                      <tbody>
                        {data.rfqLeads.map((r) => (
                          <tr key={r.id}>
                            <td><code>{r.caseno}</code></td>
                            <td><div className="fw-600">{r.title}</div><div className="fs-11 text-muted">{r.acct_name || '-'}</div></td>
                            <td><span className="jstatus-pill pill-amber">{r.stage}</span></td>
                            <td className="text-right"><Link href={`/quotes?action=new&lead_id=${r.id}`} className="jblue-button btn-sm">Make Quote <ArrowRight size={11} /></Link></td>
                          </tr>
                        ))}
                        {data.rfqLeads.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No pending RFQs.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">Recent Quotations</h3><Link href="/quotes" className="fs-11 fw-700">All Quotes &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Quote #</th><th>Customer</th><th>Status</th><th className="text-right">Total</th></tr></thead>
                      <tbody>
                        {data.recentQuotes.map((q) => (
                          <tr key={q.id}><td><code>{q.quote_no}</code></td><td className="fw-600">{q.customer_name}</td><td><span className="jstatus-pill pill-info">{q.status}</span></td><td className="text-right fw-700">{inr(q.grand_total)}</td></tr>
                        ))}
                        {data.recentQuotes.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No quotes created yet.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            ) : null}

            {/* ROLE 7: ITEM MASTER MANAGER */}
            {role === 'ItemMasterManager' ? (
              <>
                <div className="kpi-grid-4">
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Total Item SKUs</div><div className="kpi-tile-val">{k.totalItems}</div></div>
                  <div className="kpi-tile" style={{ borderLeftColor: 'var(--ev-danger)' }}><div className="kpi-tile-lbl">Low Stock / Reorder</div><div className="kpi-tile-val text-red">{k.lowStockCount}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Catalog Valuation</div><div className="kpi-tile-val">{inr(k.inventoryValue)}</div></div>
                  <div className="kpi-tile"><div className="kpi-tile-lbl">Location Format</div><div className="kpi-tile-val" style={{ fontSize: 13 }}>{org?.location_format}</div></div>
                </div>
                <div className="grid-2">
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">Low Stock / Reorder Watchlist</h3><Link href="/items?stock=low" className="fs-11 fw-700">Open Catalog &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Code</th><th>Item Name</th><th>Bin Location</th><th className="text-right">Free Qty</th></tr></thead>
                      <tbody>
                        {data.lowStockItems.map((it) => (
                          <tr key={it.id}><td><code>{it.item_code}</code></td><td className="fw-600">{it.name}</td><td><span className="jstatus-pill pill-navy">{it.warehouse_bin}</span></td><td className="text-right"><span className="jstatus-pill pill-danger">{it.stock_qty - it.allocated_qty}</span></td></tr>
                        ))}
                        {data.lowStockItems.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>All items healthy!</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                  <div className="card">
                    <div className="card-header"><h3 className="card-title">Recent Put-Away / Pick Log</h3><Link href="/items?tab=movements" className="fs-11 fw-700">Full Log &rsaquo;</Link></div>
                    <table className="crm-table">
                      <thead><tr><th>Item</th><th>Type</th><th>Qty</th><th className="text-right">Bin</th></tr></thead>
                      <tbody>
                        {data.recentMovements.map((m) => (
                          <tr key={m.id}><td className="fw-600">{m.item_code}</td><td><span className="jstatus-pill pill-info">{m.movement_type}</span></td><td className={m.qty_change >= 0 ? 'text-green fw-700' : 'text-red fw-700'}>{m.qty_change >= 0 ? `+${m.qty_change}` : m.qty_change}</td><td className="text-right"><code>{m.location_code}</code></td></tr>
                        ))}
                        {data.recentMovements.length === 0 ? <tr><td colSpan={4} className="text-muted" style={{ textAlign: 'center', padding: 20 }}>No movements yet.</td></tr> : null}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            ) : null}
          </>
        )}
      </div>
    </AppShell>
  );
}
