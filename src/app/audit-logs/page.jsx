'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

function AuditInner() {
  const { user } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();
  const mod = sp.get('module') || '';
  const page = Math.max(1, Number(sp.get('page') || 1));

  const [logs, setLogs] = useState([]);
  const [total, setTotal] = useState(0);

  const load = useCallback(async () => {
    const qs = new URLSearchParams({ resource: 'audit', page: String(page), ...(mod ? { module: mod } : {}) });
    const res = await fetch(`/api/admin?${qs.toString()}`, { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) { setLogs(d.logs || []); setTotal(d.total || 0); }
  }, [mod, page]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center"><h1 className="page-title">System Audit Logs</h1><span className="page-count-pill">{total} Events</span></div>
        <select className="filter-select" value={mod} onChange={(e) => router.replace(`/audit-logs?${new URLSearchParams({ ...(e.target.value ? { module: e.target.value } : {}) }).toString()}`)}>
          <option value="">All Modules</option>
          {['Auth', 'Onboarding', 'Tutorial', 'CRM', 'Quotes', 'Items', 'Admin', 'RBAC', 'Security', 'Settings', 'Connectivity'].map((m) => <option key={m}>{m}</option>)}
        </select>
      </div>
      <div className="page-body">
        <div className="table-wrap">
          <table className="crm-table">
            <thead><tr><th>Time</th><th>Staff</th><th>Module</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
            <tbody>
              {logs.map((l) => (
                <tr key={l.id}>
                  <td className="fs-11 text-muted">{l.created_at}</td>
                  <td className="fw-600">{l.staff_name}</td>
                  <td><span className="jstatus-pill pill-info">{l.module}</span></td>
                  <td className="fw-600">{l.action}</td>
                  <td><code>{l.entity_type} {l.entity_id}</code></td>
                  <td className="text-muted">{l.details}</td>
                  <td className="fs-11"><code>{l.ip_address}</code></td>
                </tr>
              ))}
              {logs.length === 0 ? <tr><td colSpan={7} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No logs yet.</td></tr> : null}
            </tbody>
          </table>
        </div>
      </div>
    </AppShell>
  );
}

export default function AuditLogsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading logs...</div>}><AuditInner /></Suspense>;
}
