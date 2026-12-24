'use client';

import React, { useState, useEffect, useCallback } from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import {
  Bell,
  ChevronDown,
  RefreshCw,
  LayoutDashboard,
  Users,
  Building2,
  Contact,
  CalendarClock,
  FileText,
  Package,
  ShieldCheck,
  ScrollText,
  Settings,
  Palette,
  Columns,
  Rows,
  X,
} from 'lucide-react';
import BrandLogo from './BrandLogo';
import { useAuth } from './AuthContext';

const NAV_GROUPS = [
  { key: 'dashboard', label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
  {
    key: 'crm',
    label: 'CRM',
    icon: Users,
    items: [
      { label: 'Leads Pipeline', href: '/leads' },
      { label: 'Accounts', href: '/accounts' },
      { label: 'Contacts', href: '/contacts' },
      { label: 'Follow-Up Queue', href: '/followups' },
    ],
  },
  {
    key: 'quotes',
    label: 'Quotes & Invoices',
    icon: FileText,
    items: [
      { label: 'Quotations', href: '/quotes' },
      { label: 'Invoices & Balance Payments', href: '/invoices?tab=invoices' },
      { label: 'Customer Support Tickets', href: '/invoices?tab=tickets' },
      { label: 'Customer Portal Logins', href: '/invoices?tab=portals' },
    ],
  },
  {
    key: 'items',
    label: 'Item Master',
    icon: Package,
    items: [
      { label: 'Item Catalog & Barcodes', href: '/items?tab=catalog' },
      { label: 'Warehouse Location Map', href: '/items?tab=locations' },
      { label: 'Inward / Outward Log', href: '/items?tab=movements' },
      { label: 'Excel Upload & Format', href: '/items?tab=setup' },
    ],
  },
  {
    key: 'governance',
    label: 'Team & Logs',
    icon: ShieldCheck,
    items: [
      { label: 'Staff & Role Matrix', href: '/team?tab=staff' },
      { label: 'RBAC Permissions', href: '/team?tab=rbac' },
      { label: 'Active Sessions', href: '/team?tab=sessions' },
      { label: 'System Audit Logs', href: '/audit-logs' },
      { label: 'Theme & Settings', href: '/settings?section=appearance' },
    ],
  },
];

const TUTORIAL_STEPS = [
  {
    title: '1. Role-Specific Dashboard',
    desc: 'Every role (SuperAdmin, Admin, Director, SalesManager, SalesPerson, QuotationMaker, ItemMasterManager) sees its own focused workspace.',
    href: '/dashboard',
  },
  {
    title: '2. High-Speed Leads Pipeline (1k-2k/mo)',
    desc: 'Switch instantly between Chevron Accordion, Small Table, Grid Cards, or Drag-and-Drop Kanban synced to URL query params.',
    href: '/leads?view=accordion',
  },
  {
    title: '3. Personal Theme, Font Size & Header Mode',
    desc: 'Pick your personal color palette and toggle between Horizontal Top Header or Vertical Left Sidebar anytime.',
    href: '/settings?section=appearance',
  },
  {
    title: '4. Item Master, Locations & Quotations',
    desc: 'Upload Excel/CSV items with bin locations, print barcodes, and convert RFQs into Quotations in seconds.',
    href: '/items?tab=setup',
  },
];

export default function AppShell({ children, onRefresh }) {
  const { user, customer, org, loading, refreshMe, updatePreferences, toast } = useAuth();
  const pathname = usePathname();
  const router = useRouter();

  const [notifOpen, setNotifOpen] = useState(false);
  const [profileOpen, setProfileOpen] = useState(false);
  const [notifications, setNotifications] = useState([]);
  const [unread, setUnread] = useState(0);
  const [pingMsg, setPingMsg] = useState('');
  const [tutIdx, setTutIdx] = useState(0);
  const [showTut, setShowTut] = useState(false);

  const loadNotifs = useCallback(async () => {
    if (!user) return;
    try {
      const res = await fetch('/api/admin?resource=notifications');
      const data = await res.json();
      if (data.ok) {
        setNotifications(data.notifications || []);
        setUnread(data.unread || 0);
      }
    } catch {}
  }, [user]);

  useEffect(() => {
    if (loading) return;
    if (customer && !user) {
      router.replace('/customer');
      return;
    }
    if (!user) {
      router.replace('/login');
      return;
    }
    if (!user.onboarding_done) {
      router.replace('/onboarding');
      return;
    }
    if (!user.tutorial_done) {
      setShowTut(true);
    }
    loadNotifs();
    const timer = setInterval(loadNotifs, 20000);
    return () => clearInterval(timer);
  }, [loading, user, customer, router, loadNotifs]);

  useEffect(() => {
    const closeAll = () => {
      setNotifOpen(false);
      setProfileOpen(false);
    };
    window.addEventListener('click', closeAll);
    return () => window.removeEventListener('click', closeAll);
  }, []);

  if (loading || !user || !user.onboarding_done) {
    return (
      <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#f5f6f8' }}>
        <div className="fw-600 text-muted">Loading workspace...</div>
      </div>
    );
  }

  const isVertical = user.header_layout === 'vertical';
  const parts = String(user.full_name || 'AB').trim().split(/\s+/);
  const initials = ((parts[0]?.[0] || 'A') + (parts[1]?.[0] || '')).toUpperCase();
  const brandTitle = org?.company_name ? org.company_name.slice(0, 22) : 'ABPT CRM';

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

  async function sendPing(e) {
    e.preventDefault();
    if (!pingMsg.trim()) return;
    await fetch('/api/admin', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'notifications_broadcast', message: pingMsg.trim() }),
    });
    setPingMsg('');
    toast('Team notification sent!');
    loadNotifs();
  }

  async function markRead(id = 0) {
    await fetch('/api/admin', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'notifications_read', id }),
    });
    loadNotifs();
  }

  async function dismissTutorial(skipped) {
    setShowTut(false);
    await fetch('/api/auth', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'finish_tutorial', skipped }),
    });
    await refreshMe();
  }

  async function toggleHeaderMode() {
    const next = isVertical ? 'horizontal' : 'vertical';
    await updatePreferences({ header_layout: next });
    toast(`Switched to ${next === 'vertical' ? 'Vertical Sidebar' : 'Horizontal Header'}`);
  }

  const UtilityControls = (
    <div className="ev-topbar-right" onClick={(e) => e.stopPropagation()}>
      <button
        type="button"
        className="ev-head-icon"
        title={isVertical ? 'Switch to Horizontal Header' : 'Switch to Vertical Sidebar'}
        onClick={toggleHeaderMode}
      >
        {isVertical ? <Columns size={15} /> : <Rows size={15} />}
      </button>

      <button
        type="button"
        className="ev-head-icon"
        title="Refresh Current View"
        onClick={() => {
          if (onRefresh) onRefresh();
          else router.refresh();
          loadNotifs();
          toast('Refreshed');
        }}
      >
        <RefreshCw size={14} />
      </button>

      {/* Notification Bell */}
      <div className="notif-wrap">
        <button
          type="button"
          className="ev-head-icon"
          title="Team Notifications"
          onClick={() => {
            setNotifOpen((o) => !o);
            setProfileOpen(false);
            loadNotifs();
          }}
        >
          <Bell size={16} />
          {unread > 0 ? <span className="notif-badge">{unread}</span> : null}
        </button>

        {notifOpen ? (
          <div className="dropdown-menu notif-dropdown">
            <div className="flex-between" style={{ padding: '8px 12px', borderBottom: '1px solid var(--ev-border)' }}>
              <span className="fw-700 fs-12 text-teal">Team Notifications</span>
              <button type="button" className="btn-ghost fs-11" onClick={() => markRead(0)}>
                Mark all read
              </button>
            </div>
            <form onSubmit={sendPing} style={{ padding: '8px 10px', background: '#f8fbff', borderBottom: '1px solid var(--ev-border)' }}>
              <div className="flex gap-6">
                <input
                  className="form-input"
                  placeholder="Notify team..."
                  value={pingMsg}
                  onChange={(e) => setPingMsg(e.target.value)}
                />
                <button type="submit" className="jblue-button">
                  Send
                </button>
              </div>
            </form>
            <div>
              {notifications.length === 0 ? (
                <div className="text-muted fs-12" style={{ padding: 18, textAlign: 'center' }}>
                  No notifications yet.
                </div>
              ) : (
                notifications.map((n) => (
                  <div
                    key={n.id}
                    className={`notif-item ${!n.is_read ? 'unread' : ''}`}
                    onClick={() => {
                      markRead(n.id);
                      setNotifOpen(false);
                      if (n.route) router.push(n.route);
                    }}
                  >
                    <div className="flex-between mb-4">
                      <strong>{n.title}</strong>
                      <span className="jstatus-pill pill-info">{n.category}</span>
                    </div>
                    <div className="text-muted">{n.message}</div>
                  </div>
                ))
              )}
            </div>
          </div>
        ) : null}
      </div>

      {/* Profile Split Mega Card */}
      <div className="account-wrap">
        <button
          type="button"
          className="ev-user-btn"
          onClick={() => {
            setProfileOpen((o) => !o);
            setNotifOpen(false);
          }}
        >
          <span className="avatar-circle sm" style={{ background: 'var(--ev-sky-500)' }}>
            {initials}
          </span>
          <ChevronDown size={13} />
        </button>

        {profileOpen ? (
          <div className="ev-profile-mega">
            <div className="ev-profile-left">
              <div className="flex-center mb-12">
                <span className="avatar-circle md" style={{ background: 'var(--ev-sky-500)' }}>
                  {initials}
                </span>
                <div>
                  <div className="fw-700" style={{ fontSize: 13 }}>{user.full_name}</div>
                  <div className="fs-11" style={{ opacity: 0.75 }}>{user.email}</div>
                </div>
              </div>
              <div className="ev-profile-meta-row"><span>Role</span><strong>{user.role_name}</strong></div>
              <div className="ev-profile-meta-row"><span>Company</span><strong>{org?.company_name}</strong></div>
              <div className="ev-profile-meta-row"><span>Code</span><strong>{org?.org_code}</strong></div>
              <div className="ev-profile-meta-row"><span>Layout</span><strong>{isVertical ? 'Vertical' : 'Horizontal'}</strong></div>
            </div>
            <div className="ev-profile-right">
              <Link href="/settings?section=appearance" className="dropdown-item" onClick={() => setProfileOpen(false)}>
                <span>Theme, Font &amp; Header Layout</span>
                <Palette size={13} />
              </Link>
              <Link href="/settings?section=org" className="dropdown-item" onClick={() => setProfileOpen(false)}>
                <span>Module Settings</span>
                <Settings size={13} />
              </Link>
              <Link href="/items?tab=setup" className="dropdown-item" onClick={() => setProfileOpen(false)}>
                <span>Item Columns &amp; Locations</span>
                <span>&rsaquo;</span>
              </Link>
              <Link href="/team?tab=staff" className="dropdown-item" onClick={() => setProfileOpen(false)}>
                <span>Staff, RBAC &amp; Sessions</span>
                <span>&rsaquo;</span>
              </Link>
              <Link href="/audit-logs" className="dropdown-item" onClick={() => setProfileOpen(false)}>
                <span>System Audit Logs</span>
                <ScrollText size={13} />
              </Link>
              <button
                type="button"
                className="dropdown-item"
                onClick={() => {
                  setProfileOpen(false);
                  setTutIdx(0);
                  setShowTut(true);
                }}
              >
                <span>Replay Guided Tour</span>
                <span>&rsaquo;</span>
              </button>
              <button type="button" className="dropdown-item text-red fw-700" onClick={handleLogout}>
                <span>Sign Out</span>
                <span>&rarr;</span>
              </button>
            </div>
          </div>
        ) : null}
      </div>
    </div>
  );

  return (
    <div className={`app-shell ${isVertical ? 'layout-vertical' : ''}`}>
      {isVertical ? (
        <aside className="ev-vsidebar">
          <div className="ev-vsidebar-brand">
            <Link href="/dashboard">
              <BrandLogo size={28} title={brandTitle} darkBg />
            </Link>
          </div>
          <nav className="ev-vsidebar-nav">
            <div className="ev-vnav-group">Workspace</div>
            <Link href="/dashboard" className={`ev-vnav-item ${pathname === '/dashboard' ? 'active' : ''}`}>
              <LayoutDashboard size={14} /> Dashboard
            </Link>
            <Link href="/leads" className={`ev-vnav-item ${pathname === '/leads' ? 'active' : ''}`}>
              <Users size={14} /> Leads Pipeline
            </Link>
            <Link href="/accounts" className={`ev-vnav-item ${pathname === '/accounts' ? 'active' : ''}`}>
              <Building2 size={14} /> Accounts
            </Link>
            <Link href="/contacts" className={`ev-vnav-item ${pathname === '/contacts' ? 'active' : ''}`}>
              <Contact size={14} /> Contacts
            </Link>
            <Link href="/followups" className={`ev-vnav-item ${pathname === '/followups' ? 'active' : ''}`}>
              <CalendarClock size={14} /> Follow-Ups
            </Link>
            <div className="ev-vnav-group">Commercial &amp; Catalog</div>
            <Link href="/quotes" className={`ev-vnav-item ${pathname === '/quotes' ? 'active' : ''}`}>
              <FileText size={14} /> Quotations
            </Link>
            <Link href="/invoices" className={`ev-vnav-item ${pathname === '/invoices' ? 'active' : ''}`}>
              <FileText size={14} /> Invoices &amp; Tickets
            </Link>
            <Link href="/items" className={`ev-vnav-item ${pathname === '/items' ? 'active' : ''}`}>
              <Package size={14} /> Item Master
            </Link>
            <div className="ev-vnav-group">Governance</div>
            <Link href="/team" className={`ev-vnav-item ${pathname === '/team' ? 'active' : ''}`}>
              <ShieldCheck size={14} /> Staff &amp; RBAC
            </Link>
            <Link href="/audit-logs" className={`ev-vnav-item ${pathname === '/audit-logs' ? 'active' : ''}`}>
              <ScrollText size={14} /> Audit Logs
            </Link>
            <Link href="/settings?section=appearance" className={`ev-vnav-item ${pathname === '/settings' ? 'active' : ''}`}>
              <Settings size={14} /> Theme &amp; Settings
            </Link>
          </nav>
        </aside>
      ) : null}

      <div className="ev-main-col">
        {isVertical ? (
          <header className="ev-vtopbar">
            <div className="flex-center">
              <span className="jstatus-pill pill-navy">{user.role_name}</span>
              <span className="fs-12 text-muted">{org?.company_name}</span>
            </div>
            {UtilityControls}
          </header>
        ) : (
          <header className="ev-topbar">
            <div className="ev-topbar-left">
              <Link href="/dashboard" style={{ marginRight: 6 }}>
                <BrandLogo size={30} title={brandTitle} darkBg />
              </Link>
              <nav className="ev-head-nav">
                {NAV_GROUPS.map((g) => {
                  const active = g.href ? pathname === g.href : g.items?.some((i) => pathname === i.href.split('?')[0]);
                  if (g.href) {
                    return (
                      <div key={g.key} className="ev-menu-wrap">
                        <Link href={g.href} className={`ev-menu-btn ${active ? 'active' : ''}`}>
                          {g.label}
                        </Link>
                      </div>
                    );
                  }
                  return (
                    <div key={g.key} className="ev-menu-wrap">
                      <button type="button" className={`ev-menu-btn ${active ? 'active' : ''}`}>
                        <span>{g.label}</span>
                        <ChevronDown size={12} />
                      </button>
                      <div className="ev-head-dropdown">
                        {g.items.map((it) => (
                          <Link key={it.href} href={it.href} className="dropdown-item">
                            <span>{it.label}</span>
                            <span>&rsaquo;</span>
                          </Link>
                        ))}
                      </div>
                    </div>
                  );
                })}
              </nav>
            </div>
            {UtilityControls}
          </header>
        )}

        <main className="main-viewport">{children}</main>

        <footer className="ev-footer">
          <div className="ev-footer-left">
            <span className="jstatus-pill pill-cyan">Live SQLite</span>
            <Link href="/leads" className="footer-link">Leads</Link>
            <Link href="/followups" className="footer-link">Follow-Ups</Link>
            <Link href="/quotes" className="footer-link">Quotations</Link>
            <Link href="/items" className="footer-link">Item Master</Link>
            <Link href="/settings?section=appearance" className="footer-link">Theme &amp; Layout</Link>
          </div>
          <div className="ev-footer-right">
            <Link href="/leads?action=new" className="footer-tool-btn">+ Lead</Link>
            <Link href="/quotes?action=new" className="footer-tool-btn">+ Quote</Link>
            <Link href="/items?tab=setup" className="footer-tool-btn">Excel Upload</Link>
          </div>
        </footer>
      </div>

      {/* Skippable Guided Tour */}
      {showTut ? (
        <div className="modal-backdrop" style={{ alignItems: 'flex-end', paddingBottom: 56 }}>
          <div className="modal-card" style={{ borderTop: '4px solid var(--ev-blue-700)', maxWidth: 460 }}>
            <div className="modal-body">
              <div className="flex-between mb-8">
                <span className="jstatus-pill pill-info">Guided Tour {tutIdx + 1} / {TUTORIAL_STEPS.length}</span>
                <button type="button" className="btn-ghost" onClick={() => dismissTutorial(true)}>
                  <X size={15} />
                </button>
              </div>
              <h3 style={{ margin: '0 0 6px', fontSize: 15, color: 'var(--ev-blue-700)' }}>
                {TUTORIAL_STEPS[tutIdx].title}
              </h3>
              <p className="fs-12 text-muted" style={{ margin: '0 0 14px' }}>
                {TUTORIAL_STEPS[tutIdx].desc}
              </p>
              <div className="flex-between">
                <button
                  type="button"
                  className={`jblue-outline-button ${tutIdx === 0 ? 'hidden' : ''}`}
                  onClick={() => {
                    const prev = tutIdx - 1;
                    setTutIdx(prev);
                    router.push(TUTORIAL_STEPS[prev].href);
                  }}
                >
                  Previous
                </button>
                <div className="flex gap-8" style={{ marginLeft: 'auto' }}>
                  <button type="button" className="btn-ghost" onClick={() => dismissTutorial(true)}>
                    Skip Tour
                  </button>
                  <button
                    type="button"
                    className="jblue-button"
                    onClick={() => {
                      if (tutIdx < TUTORIAL_STEPS.length - 1) {
                        const next = tutIdx + 1;
                        setTutIdx(next);
                        router.push(TUTORIAL_STEPS[next].href);
                      } else {
                        dismissTutorial(false);
                        router.push('/dashboard');
                      }
                    }}
                  >
                    {tutIdx === TUTORIAL_STEPS.length - 1 ? 'Finish Tour' : 'Next →'}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
