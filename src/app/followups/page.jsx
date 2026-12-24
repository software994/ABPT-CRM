'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import Link from 'next/link';
import { PhoneCall } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

function FollowupsInner() {
  const { user, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const tab = sp.get('tab') || 'today';

  const [data, setData] = useState({ followups: [], activities: [] });
  const [actLead, setActLead] = useState(null);
  const [act, setAct] = useState({ activity_type: 'Call', summary: '', notes: '', next_followup_date: '' });

  const load = useCallback(async () => {
    const res = await fetch(`/api/crm?resource=followups&tab=${encodeURIComponent(tab)}`, { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) setData(d);
  }, [tab]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);

  async function saveAct(e) {
    e.preventDefault();
    const res = await fetch('/api/crm', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'lead_activity_add', lead_id: actLead.id, ...act }),
    });
    const d = await res.json();
    if (d.ok) {
      toast('Follow-up logged!');
      setActLead(null);
      setAct({ activity_type: 'Call', summary: '', notes: '', next_followup_date: '' });
      load();
    }
  }

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center"><h1 className="page-title">Follow-Up Queue &amp; Call Log</h1><span className="page-count-pill">{data.followups.length} Scheduled</span></div>
      </div>
      <div className="view-tabs-bar">
        {[
          { id: 'today', label: 'Due Today' },
          { id: 'overdue', label: 'Overdue' },
          { id: 'upcoming', label: 'Upcoming' },
          { id: 'all', label: 'All Open Leads' },
          { id: 'history', label: 'Activity History' },
        ].map((t) => (
          <button key={t.id} type="button" className={`view-tab ${tab === t.id ? 'active' : ''}`} onClick={() => router.replace(`/followups?tab=${t.id}`)}>
            {t.label}
          </button>
        ))}
      </div>
      <div className="page-body">
        {tab === 'history' ? (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Case</th><th>Lead</th><th>Type</th><th>Summary</th><th>Next Follow-Up</th><th>Staff</th><th>Logged At</th></tr></thead>
              <tbody>
                {data.activities.map((a) => (
                  <tr key={a.id}>
                    <td><code>{a.caseno}</code></td>
                    <td className="fw-600">{a.lead_title || '-'}</td>
                    <td><span className="jstatus-pill pill-info">{a.activity_type}</span></td>
                    <td>{a.summary}</td>
                    <td>{a.next_followup_date || '-'}</td>
                    <td>{a.staff_name}</td>
                    <td className="fs-11 text-muted">{a.created_at}</td>
                  </tr>
                ))}
                {data.activities.length === 0 ? <tr><td colSpan={7} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No activity history yet.</td></tr> : null}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Case</th><th>Lead Name</th><th>Account / Contact</th><th>Phone</th><th>Salesperson</th><th>Due Date</th><th>Stage</th><th className="text-right">Action</th></tr></thead>
              <tbody>
                {data.followups.map((f) => (
                  <tr key={f.id}>
                    <td><code>{f.caseno}</code></td>
                    <td><Link href={`/leads?q=${f.caseno}`} className="record-link">{f.title}</Link></td>
                    <td>{f.acct_name || '-'} <span className="fs-11 text-muted">({f.contact_name || '-'})</span></td>
                    <td>{f.contact_phone || '-'}</td>
                    <td>{f.assigned_sales_name || '-'}</td>
                    <td><span className="jstatus-pill pill-amber">{f.next_followup_date || 'Not Set'}</span></td>
                    <td><span className="jstatus-pill pill-navy">{f.stage}</span></td>
                    <td className="text-right"><button type="button" className="jblue-button btn-sm" onClick={() => setActLead(f)}><PhoneCall size={11} /> Log Call</button></td>
                  </tr>
                ))}
                {data.followups.length === 0 ? <tr><td colSpan={8} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No follow-ups in this bucket.</td></tr> : null}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {actLead ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Log Follow-Up — {actLead.caseno}</h3><button type="button" className="modal-close" onClick={() => setActLead(null)}>&times;</button></div>
            <form onSubmit={saveAct}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Channel</label><select className="form-select" value={act.activity_type} onChange={(e) => setAct({ ...act, activity_type: e.target.value })}><option>Call</option><option>WhatsApp</option><option>Meeting</option><option>Email</option></select></div>
                  <div className="form-group"><label className="form-label">Next Follow-Up Date</label><input type="date" className="form-input" value={act.next_followup_date} onChange={(e) => setAct({ ...act, next_followup_date: e.target.value })} /></div>
                </div>
                <div className="form-group"><label className="form-label">Call Summary *</label><input className="form-input" value={act.summary} onChange={(e) => setAct({ ...act, summary: e.target.value })} required /></div>
                <div className="form-group"><label className="form-label">Notes</label><textarea className="form-textarea" rows={2} value={act.notes} onChange={(e) => setAct({ ...act, notes: e.target.value })} /></div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Call Log</button></div>
            </form>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function FollowupsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading...</div>}><FollowupsInner /></Suspense>;
}
