// Prueba de humo: sirve un HTML local y ejecuta audit.js y pdf.js contra él.
// Uso: node smoke-test.js   (no forma parte de la suite de CI)
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { spawn } from 'node:child_process';
const run = (args) => new Promise((resolve) => { const c = spawn(process.execPath, args, { stdio: 'inherit' }); c.on('close', (status) => resolve({ status })); });
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const html = `<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Sitio de prueba del humo</title>
<meta name="description" content="Página local para verificar que el worker de Auditor Web genera resultados.">
<meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body><h1>Hola</h1><p>Contenido de prueba.</p><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="10" height="10"></body></html>`;

const server = http.createServer((req, res) => {
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'X-Content-Type-Options': 'nosniff' });
  res.end(html);
});

server.listen(0, '127.0.0.1', async () => {
  const { port } = server.address();
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'auditor-smoke-'));
  const url = `http://127.0.0.1:${port}/`;
  console.log(`Auditando ${url} → ${out}`);
  const r = await run([path.join(here, 'audit.js'), `--url=${url}`, `--out=${out}`, '--allow-private', '--timeout=170000']);
  const checks = {
    'exit code 0': r.status === 0,
    'result.json': fs.existsSync(path.join(out, 'result.json')),
    'desktop.png': fs.existsSync(path.join(out, 'desktop.png')),
    'mobile.png': fs.existsSync(path.join(out, 'mobile.png')),
    'lighthouse.json': fs.existsSync(path.join(out, 'lighthouse.json')),
  };
  fs.writeFileSync(path.join(out, 'report.html'), '<html><body><h1>PDF de humo</h1></body></html>');
  const p = await run([path.join(here, 'pdf.js'), `--in=${path.join(out, 'report.html')}`, `--out=${path.join(out, 'report.pdf')}`]);
  checks['report.pdf'] = p.status === 0 && fs.existsSync(path.join(out, 'report.pdf'));
  server.close();
  let ok = true;
  for (const [k, v] of Object.entries(checks)) {
    console.log(`${v ? 'OK  ' : 'FAIL'} ${k}`);
    ok = ok && v;
  }
  if (checks['result.json']) {
    const res = JSON.parse(fs.readFileSync(path.join(out, 'result.json'), 'utf8'));
    console.log('Lighthouse:', JSON.stringify(res.lighthouse.categories || res.lighthouse));
  }
  process.exit(ok ? 0 : 1);
});
