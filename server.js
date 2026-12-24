const fs = require('fs');
const path = require('path');
const http = require('http');
const { execFileSync } = require('child_process');
const next = require('next');

const dev = process.env.NODE_ENV !== 'production';
const rawPort = process.env.PORT;
const port = rawPort && /^\d+$/.test(rawPort) ? Number(rawPort) : (rawPort || 121);
const hostname = '0.0.0.0';

if (!dev && !fs.existsSync(path.join(__dirname, '.next', 'BUILD_ID'))) {
  console.log('No production .next build found; building for Node ' + process.version + '...');
  execFileSync(process.execPath, [require.resolve('next/dist/bin/next'), 'build'], {
    cwd: __dirname,
    stdio: 'inherit',
  });
}

const app = next({ dev, hostname, port: typeof port === 'number' ? port : 121 });
const handle = app.getRequestHandler();

app.prepare().then(() => {
  const server = http.createServer((req, res) => {
    handle(req, res);
  });

  if (typeof port === 'number') {
    server.listen(port, hostname, () => {
      console.log(`ABPT CRM running on http://${hostname}:${port} (Node ${process.version})`);
    });
  } else {
    server.listen(port, () => {
      console.log(`ABPT CRM running on ${port} (Node ${process.version})`);
    });
  }
});
