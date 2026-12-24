'use client';

import React, { createContext, useContext, useState, useEffect, useCallback } from 'react';
import { resolveUserThemeCss } from '@/lib/themes';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [customer, setCustomer] = useState(null);
  const [org, setOrg] = useState(null);
  const [roles, setRoles] = useState([]);
  const [hasAccounts, setHasAccounts] = useState(true);
  const [dbError, setDbError] = useState(null);
  const [loading, setLoading] = useState(true);
  const [toasts, setToasts] = useState([]);

  const toast = useCallback((msg) => {
    const id = Date.now() + Math.random();
    setToasts((prev) => [...prev, { id, msg }]);
    setTimeout(() => setToasts((prev) => prev.filter((t) => t.id !== id)), 3200);
  }, []);

  const applyTheme = useCallback((u) => {
    if (typeof document === 'undefined') return;
    const vars = resolveUserThemeCss(u);
    const root = document.documentElement;
    Object.entries(vars).forEach(([k, v]) => root.style.setProperty(k, v));
  }, []);

  const refreshMe = useCallback(async () => {
    try {
      const res = await fetch('/api/auth', { cache: 'no-store' });
      const data = await res.json();
      if (!res.ok || data.ok === false) {
        setDbError({
          code: data.db_code || 'DB_ERROR',
          message: data.error || 'Database connection failed',
          hint: data.db_hint || 'Check MySQL environment variables and Remote MySQL (%) permissions.',
        });
        return data;
      }
      setDbError(null);
      setUser(data.user || null);
      setCustomer(data.customer || null);
      setOrg(data.org || null);
      setRoles(data.roles || []);
      setHasAccounts(Boolean(data.has_accounts));
      applyTheme(data.user || data.customer || null);
      return data;
    } catch (err) {
      setDbError({ code: 'NETWORK_ERROR', message: err?.message || 'Unable to reach /api/auth', hint: 'Check server status or /api/health.' });
      return null;
    } finally {
      setLoading(false);
    }
  }, [applyTheme]);

  useEffect(() => {
    refreshMe();
  }, [refreshMe]);

  const updatePreferences = useCallback(
    async (prefs) => {
      const res = await fetch('/api/preferences', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(prefs),
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Failed to save preferences');
      if (data.user) {
        setUser(data.user);
        applyTheme(data.user);
        return data.user;
      }
      if (data.customer) {
        setCustomer(data.customer);
        applyTheme(data.customer);
        return data.customer;
      }
      return null;
    },
    [applyTheme]
  );

  return (
    <AuthContext.Provider
      value={{
        user,
        customer,
        org,
        roles,
        hasAccounts,
        dbError,
        loading,
        setUser,
        setCustomer,
        setOrg,
        refreshMe,
        updatePreferences,
        toast,
      }}
    >
      {children}
      <div className="toast-container" aria-live="polite">
        {toasts.map((t) => (
          <div key={t.id} className="toast">
            {t.msg}
          </div>
        ))}
      </div>
    </AuthContext.Provider>
  );
}

export function useAuth() {
  return useContext(AuthContext);
}
