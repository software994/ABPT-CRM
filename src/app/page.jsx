'use client';

import { useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { useAuth } from '@/components/AuthContext';

export default function HomePage() {
  const { user, customer, loading } = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (loading) return;
    if (customer) router.replace('/customer');
    else if (!user) router.replace('/login');
    else if (!user.onboarding_done) router.replace('/onboarding');
    else router.replace('/dashboard');
  }, [loading, user, customer, router]);

  return (
    <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
      <span className="text-muted fw-600">Opening ABPT CRM...</span>
    </div>
  );
}
