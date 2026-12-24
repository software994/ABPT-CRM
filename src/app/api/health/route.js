import { NextResponse } from 'next/server';
import { ensureDb, getDbConfigSummary, formatDbError } from '@/lib/db';

export const dynamic = 'force-dynamic';
export const runtime = 'nodejs';

export async function GET() {
  const started = Date.now();
  const cfg = getDbConfigSummary();

  try {
    const pool = await ensureDb();
    const [verRows] = await pool.execute('SELECT VERSION() AS mysql_version, DATABASE() AS active_db');
    const [tblRows] = await pool.execute(
      'SELECT COUNT(*) AS tables_count FROM information_schema.tables WHERE table_schema = DATABASE()'
    );
    const [staffRows] = await pool.execute('SELECT COUNT(*) AS staff_count FROM staff');
    const [custRows] = await pool.execute('SELECT COUNT(*) AS customer_count FROM customer_users');

    return NextResponse.json({
      ok: true,
      connected: true,
      runtime: process.env.VERCEL ? 'vercel' : 'node',
      node: process.version,
      latency_ms: Date.now() - started,
      config: {
        mode: cfg.mode,
        host: cfg.host,
        port: cfg.port,
        database: verRows[0]?.active_db || cfg.database,
        sslEnabled: cfg.sslEnabled,
        source: cfg.source,
      },
      mysql_version: verRows[0]?.mysql_version || '',
      tables_count: Number(tblRows[0]?.tables_count || 0),
      staff_count: Number(staffRows[0]?.staff_count || 0),
      customer_count: Number(custRows[0]?.customer_count || 0),
    });
  } catch (err) {
    const info = formatDbError(err);
    return NextResponse.json(
      {
        ok: false,
        connected: false,
        runtime: process.env.VERCEL ? 'vercel' : 'node',
        node: process.version,
        latency_ms: Date.now() - started,
        config: {
          host: cfg.host,
          port: cfg.port,
          database: cfg.database,
          userConfigured: cfg.userConfigured,
          passwordConfigured: cfg.passwordConfigured,
          sslEnabled: cfg.sslEnabled,
          source: cfg.source,
        },
        error_code: info.code,
        error: info.message,
        hint: info.hint,
      },
      { status: 500 }
    );
  }
}
