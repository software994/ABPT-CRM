'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { Plus } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

function TeamInner() {
  const { user, org, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const tab = sp.get('tab') || 'staff';

  const [data, setData] = useState({ staff: [], roles: [], sessions: [] });
  const [showNew, setShowNew] = useState(false);
  const [ns, setNs] = useState({ full_name: '', email: '', phone: '', role_id: '', password: '' });

  const load = useCallback(async () => {
    const res = await fetch('/api/admin?resource=team', { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) {
      setData(d);
      if (!ns.role_id && d.roles?.length) setNs((prev) => ({ ...prev, role_id: String(d.roles[4]?.id || d.roles[0].id) }));
    }
  }, [ns.role_id]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);

  async function saveStaff(e) {
    e.preventDefault();
    const res = await fetch('/api/admin', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'staff_save', ...ns }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Failed');
    toast(`Staff member ${d.emp_code} added!`);
    setShowNew(false);
    setNs({ full_name: '', email: '', phone: '', role_id: ns.role_id, password: '' });
    load();
  }

  async function togglePerm(permId, field) {
    await fetch('/api/admin', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'permission_toggle', perm_id: permId, field }),
    });
    toast('Permission updated!');
    load();
  }

  async function revokeSession(sid) {
    await fetch('/api/admin', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'session_revoke', session_id: sid }),
    });
    toast('Session revoked.');
    load();
  }

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center">
          <h1 className="page-title">Staff, Roles &amp; Sessions</h1>
          <span className="page-count-pill">Code: {org?.org_code}</span>
        </div>
        <button type="button" className="jblue-button" onClick={() => setShowNew(true)}><Plus size={13} /> Add Staff</button>
      </div>

      <div className="view-tabs-bar">
        {[
          { id: 'staff', label: `Staff Directory (${data.staff.length})` },
          { id: 'rbac', label: 'Roles & Permissions Matrix (7 Roles)' },
          { id: 'sessions', label: `Sessions (${data.sessions.length})` },
        ].map((t) => (
          <button key={t.id} type="button" className={`view-tab ${tab === t.id ? 'active' : ''}`} onClick={() => router.replace(`/team?tab=${t.id}`)}>
            {t.label}
          </button>
        ))}
      </div>

      <div className="page-body">
        {tab === 'staff' ? (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Code</th><th>Full Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Setup</th></tr></thead>
              <tbody>
                {data.staff.map((s) => (
                  <tr key={s.id}>
                    <td><code>{s.emp_code}</code></td>
                    <td className="fw-700">{s.full_name}</td>
                    <td>{s.email}</td>
                    <td>{s.phone || '-'}</td>
                    <td><span className="jstatus-pill pill-info">{s.role_name}</span></td>
                    <td>{s.onboarding_done ? <span className="jstatus-pill pill-cyan">Done</span> : <span className="jstatus-pill pill-amber">Pending</span>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : tab === 'rbac' ? (
          data.roles.map((r) => (
            <div key={r.id} className="card mb-12">
              <div className="card-header">
                <div><h3 className="card-title">{r.role_name}</h3><div className="fs-11 text-muted">{r.description}</div></div>
                <span className="jstatus-pill pill-navy">{r.role_key}</span>
              </div>
              <table className="crm-table">
                <thead><tr><th>Module</th><th>View</th><th>Create</th><th>Edit</th><th>Approve</th><th>Delete</th></tr></thead>
                <tbody>
                  {(r.permissions || []).map((p) => (
                    <tr key={p.id}>
                      <td className="fw-600">{p.module_key}</td>
                      {['can_view', 'can_create', 'can_edit', 'can_approve', 'can_delete'].map((f) => (
                        <td key={f}><input type="checkbox" checked={Boolean(p[f])} onChange={() => togglePerm(p.id, f)} /></td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ))
        ) : (
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Staff</th><th>Role</th><th>IP</th><th>Login Time</th><th>Last Seen</th><th>Status</th><th>Action</th></tr></thead>
              <tbody>
                {data.sessions.map((ss) => (
                  <tr key={ss.id}>
                    <td className="fw-600">{ss.full_name} ({ss.emp_code})</td>
                    <td>{ss.role_name}</td>
                    <td><code>{ss.ip_address}</code></td>
                    <td className="fs-11">{ss.login_at}</td>
                    <td className="fs-11">{ss.last_seen_at}</td>
                    <td>{ss.is_active ? <span className="jstatus-pill pill-cyan">Active</span> : <span className="jstatus-pill pill-gray">Ended</span>}</td>
                    <td>{ss.is_active ? <button type="button" className="btn-danger" onClick={() => revokeSession(ss.id)}>Revoke</button> : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {showNew ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Add Staff Member</h3><button type="button" className="modal-close" onClick={() => setShowNew(false)}>&times;</button></div>
            <form onSubmit={saveStaff}>
              <div className="modal-body">
                <div className="form-group"><label className="form-label">Full Name *</label><input className="form-input" value={ns.full_name} onChange={(e) => setNs({ ...ns, full_name: e.target.value })} required /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Work Email *</label><input type="email" className="form-input" value={ns.email} onChange={(e) => setNs({ ...ns, email: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Role</label><select className="form-select" value={ns.role_id} onChange={(e) => setNs({ ...ns, role_id: e.target.value })}>{data.roles.map((r) => <option key={r.id} value={r.id}>{r.role_name}</option>)}</select></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Phone</label><input className="form-input" value={ns.phone} onChange={(e) => setNs({ ...ns, phone: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Temp Password</label><input className="form-input" value={ns.password} onChange={(e) => setNs({ ...ns, password: e.target.value })} placeholder="Demo@123" /></div>
                </div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Create Staff</button></div>
            </form>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function TeamPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading...</div>}><TeamInner /></Suspense>;
}
