import crypto from 'crypto';
import fs from 'fs';
import path from 'path';
import { exec } from 'child_process';
import { promisify } from 'util';
import { NextResponse } from 'next/server';

const execAsync = promisify(exec);

function verifySecret(req, rawBody) {
  const secret = process.env.DEPLOY_SECRET || '';
  if (!secret) return false;

  const sig = req.headers.get('x-hub-signature-256') || '';
  if (sig && rawBody) {
    const expected = 'sha256=' + crypto.createHmac('sha256', secret).update(rawBody).digest('hex');
    if (sig.length === expected.length && crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(expected))) {
      return true;
    }
  }

  const url = new URL(req.url);
  if (url.searchParams.get('secret') === secret) return true;
  if (req.headers.get('authorization') === `Bearer ${secret}`) return true;
  return false;
}

export async function GET(req) {
  const url = new URL(req.url);
  const secret = process.env.DEPLOY_SECRET || '';
  if (!secret || url.searchParams.get('secret') !== secret) {
    return NextResponse.json({ ok: false, error: 'Unauthorized' }, { status: 401 });
  }
  const repoDir = fs.existsSync('/home/rahulrsk/repositories/ABPT-CRM')
    ? '/home/rahulrsk/repositories/ABPT-CRM'
    : process.cwd();
  try {
    const { stdout } = await execAsync('git rev-parse --short HEAD && git log -1 --oneline', { cwd: repoDir });
    return NextResponse.json({ ok: true, repoDir, git: stdout.trim().split('\n') });
  } catch (err) {
    return NextResponse.json({ ok: false, error: err.message }, { status: 500 });
  }
}

export async function POST(req) {
  const rawBody = await req.text();
  if (!verifySecret(req, rawBody)) {
    return NextResponse.json({ ok: false, error: 'Invalid deploy signature or secret' }, { status: 401 });
  }

  const repoDir = fs.existsSync('/home/rahulrsk/repositories/ABPT-CRM')
    ? '/home/rahulrsk/repositories/ABPT-CRM'
    : process.cwd();
  const appDir = fs.existsSync('/home/rahulrsk/public_html/ABPT-CRM')
    ? '/home/rahulrsk/public_html/ABPT-CRM'
    : repoDir;

  try {
    const nodeBin = path.dirname(process.execPath);
    const cmds = [
      `export PATH="${nodeBin}:$PATH"`,
      `cd "${repoDir}" && git pull origin main`,
      ...(appDir !== repoDir
        ? [`cp -R "${repoDir}/package.json" "${repoDir}/package-lock.json" "${repoDir}/next.config.mjs" "${repoDir}/jsconfig.json" "${repoDir}/server.js" "${repoDir}/src" "${repoDir}/.nvmrc" "${repoDir}/.npmrc" "${appDir}/"`]
        : []),
      `cd "${appDir}" && npm install --omit=dev && npm run build && mkdir -p tmp && touch tmp/restart.txt`,
    ];

    const { stdout, stderr } = await execAsync(cmds.join(' && '), { maxBuffer: 1024 * 1024 * 4 });
    return NextResponse.json({ ok: true, repoDir, appDir, node: process.version, log: stdout.slice(-1500), stderr: stderr.slice(-500) });
  } catch (err) {
    return NextResponse.json({ ok: false, error: err.message }, { status: 500 });
  }
}
