#!/usr/bin/env node
// Genera un PDF A4 a partir de un HTML local.
// Uso: node pdf.js --in=report.html --out=report.pdf [--brand="Agencia"] [--color=#1E40AF]
import './lib/env.js';
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { chromium } from 'playwright';
import { parseArgs, fail } from './lib/args.js';

const args = parseArgs();
if (!args.in || !args.out) fail(null, 'bad_args', 'Faltan argumentos --in y --out', 1);
const input = path.resolve(args.in);
const output = path.resolve(args.out);
if (!fs.existsSync(input)) fail(null, 'not_found', `No existe ${input}`, 1);

const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const brand = esc(args.brand || 'Auditor Web');
const color = /^#[0-9a-fA-F]{6}$/.test(args.color || '') ? args.color : '#1E40AF';

(async () => {
  let browser;
  try {
    browser = await chromium.launch({ headless: true });
    const page = await browser.newPage();
    // Bloquear cualquier request externo: el HTML trae todo embebido.
    await page.route('**/*', (route) => (route.request().url().startsWith('file:') || route.request().url().startsWith('data:') ? route.continue() : route.abort()));
    await page.goto(pathToFileURL(input).href, { waitUntil: 'load', timeout: 60000 });
    await page.pdf({
      path: output,
      format: 'A4',
      printBackground: true,
      margin: { top: '20mm', bottom: '18mm', left: '15mm', right: '15mm' },
      displayHeaderFooter: true,
      headerTemplate: `<div style="font-size:8px;width:100%;padding:0 15mm;color:${color};font-family:Arial,sans-serif;"><b>${brand}</b> · Informe de auditoría web</div>`,
      footerTemplate: `<div style="font-size:8px;width:100%;padding:0 15mm;color:#666;font-family:Arial,sans-serif;text-align:right;">Página <span class="pageNumber"></span> de <span class="totalPages"></span></div>`,
    });
    await browser.close();
    process.exit(0);
  } catch (e) {
    if (browser) await browser.close().catch(() => {});
    fail(null, 'pdf_error', String(e && e.message ? e.message : e).slice(0, 300), 1);
  }
})();
