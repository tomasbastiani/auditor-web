#!/usr/bin/env node
// Auditor Web — worker de navegador (auditoría pasiva de UNA página).
// Uso: node audit.js --url=https://example.com --out=DIR [--timeout=180000]
//      [--user-agent="AuditorWebBot/1.0 (+http://localhost)"] [--allow-private] [--skip-lighthouse]
// Salida: DIR/result.json, DIR/page.html, DIR/desktop.png, DIR/mobile.png, DIR/lighthouse.json
// Código de salida: 0 ok · 2 navegación/DNS · 3 timeout · 4 bloqueado por seguridad · 1 otro error
import './lib/env.js';
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright';
import { parseArgs, fail } from './lib/args.js';
import { checkUrl, isUrlAllowed } from './lib/netguard.js';

const args = parseArgs();
const outDir = args.out ? path.resolve(args.out) : null;
const allowPrivate = args['allow-private'] === true || args['allow-private'] === 'true';
const totalTimeout = parseInt(args.timeout || '180000', 10);
const navTimeout = parseInt(args['nav-timeout'] || '60000', 10);
const userAgentSuffix = args['user-agent'] || 'AuditorWebBot/1.0';
// Un límite ausente, 0 o inválido no puede vaciar el HTML: se usa el valor por defecto.
const parsedMaxHtml = parseInt(args['max-html-bytes'], 10);
const maxHtmlBytes = parsedMaxHtml > 0 ? parsedMaxHtml : 5 * 1024 * 1024;
const maxShotHeight = parseInt(args['max-shot-height'] || '3000', 10);

if (!args.url || !outDir) {
  fail(outDir, 'bad_args', 'Faltan argumentos --url y --out', 1, fs);
}

fs.mkdirSync(outDir, { recursive: true });

const globalTimer = setTimeout(() => {
  fail(outDir, 'timeout', `La auditoría superó el tiempo máximo (${Math.round(totalTimeout / 1000)} s)`, 3, fs);
}, totalTimeout);

function lowerHeaders(h) {
  const out = {};
  for (const [k, v] of Object.entries(h || {})) out[k.toLowerCase()] = v;
  return out;
}

async function guardContext(context) {
  await context.route('**/*', async (route) => {
    const req = route.request();
    if (req.isNavigationRequest() && req.frame() === req.frame().page().mainFrame()) {
      if (!(await isUrlAllowed(req.url(), allowPrivate))) {
        return route.abort('blockedbyclient');
      }
    }
    // Nunca se envían formularios ni se hacen requests no-GET de navegación iniciadas por nosotros.
    return route.continue();
  });
}

async function capture(browser, device) {
  const isMobile = device === 'mobile';
  const context = await browser.newContext({
    viewport: isMobile ? { width: 390, height: 844 } : { width: 1366, height: 900 },
    deviceScaleFactor: 1,
    isMobile,
    hasTouch: isMobile,
    userAgent: isMobile
      ? `Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Mobile Safari/537.36 ${userAgentSuffix}`
      : `Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36 ${userAgentSuffix}`,
    ignoreHTTPSErrors: false,
  });
  await guardContext(context);
  const page = await context.newPage();
  const resources = [];
  page.on('response', (resp) => {
    try {
      const req = resp.request();
      resources.push({
        url: req.url().slice(0, 500),
        type: req.resourceType(),
        status: resp.status(),
        size: parseInt(resp.headers()['content-length'] || '0', 10) || null,
      });
    } catch {
      // ignorar
    }
  });

  const response = await page.goto(args.url, { waitUntil: 'load', timeout: navTimeout });
  try {
    await page.waitForLoadState('networkidle', { timeout: 8000 });
  } catch {
    // algunos sitios nunca quedan en reposo
  }

  const shotPath = path.join(outDir, `${device}.png`);
  const vp = page.viewportSize();
  const fullHeight = await page.evaluate(() => document.documentElement.scrollHeight || document.body.scrollHeight || 0);
  const height = Math.max(vp.height, Math.min(fullHeight, maxShotHeight));
  await page.screenshot({ path: shotPath, fullPage: true, clip: { x: 0, y: 0, width: vp.width, height } });

  let data = null;
  if (!isMobile) {
    const chain = [];
    let r = response ? response.request().redirectedFrom() : null;
    while (r) {
      chain.unshift(r.url());
      r = r.redirectedFrom();
    }
    let html = await page.content();
    if (Buffer.byteLength(html) > maxHtmlBytes) html = html.slice(0, maxHtmlBytes);
    fs.writeFileSync(path.join(outDir, 'page.html'), html);
    const visibleText = await page.evaluate(() => (document.body ? document.body.innerText : '').slice(0, 20000));
    const cookies = (await context.cookies()).map((c) => ({
      name: c.name,
      domain: c.domain,
      secure: c.secure,
      httpOnly: c.httpOnly,
      sameSite: c.sameSite,
    }));
    const mainHeaders = response ? lowerHeaders(await response.allHeaders()) : {};
    data = {
      final_url: page.url(),
      status: response ? response.status() : null,
      headers: mainHeaders,
      redirect_chain: chain,
      cookies,
      visible_text: visibleText,
      title: await page.title(),
    };
  }
  await context.close();
  return { device, path: path.basename(shotPath), width: vp.width, height, resources, data };
}

async function runLighthouse(url) {
  const { default: lighthouse } = await import('lighthouse');
  const chromeLauncher = await import('chrome-launcher');
  const chrome = await chromeLauncher.launch({
    chromePath: chromium.executablePath(),
    chromeFlags: ['--headless=new', '--no-sandbox', '--disable-gpu'],
  });
  try {
    const runner = await lighthouse(url, {
      port: chrome.port,
      output: 'json',
      logLevel: 'error',
      onlyCategories: ['performance', 'seo', 'accessibility', 'best-practices'],
      formFactor: 'mobile',
      maxWaitForLoad: navTimeout,
    });
    const lhr = runner.lhr;
    // Recortar datos pesados que no usamos
    for (const k of ['full-page-screenshot', 'screenshot-thumbnails', 'final-screenshot']) delete lhr.audits[k];
    delete lhr.i18n;
    delete lhr.timing;
    fs.writeFileSync(path.join(outDir, 'lighthouse.json'), JSON.stringify(lhr));
    const categories = {};
    for (const [k, v] of Object.entries(lhr.categories)) categories[k] = v.score === null ? null : Math.round(v.score * 100);
    return { ok: true, path: 'lighthouse.json', categories, runtime_error: lhr.runtimeError || null };
  } finally {
    await chrome.kill();
  }
}

function classifyError(err) {
  const msg = String(err && err.message ? err.message : err);
  if (/Timeout/i.test(msg)) return ['timeout', 'El sitio no respondió a tiempo', 3];
  if (/ERR_NAME_NOT_RESOLVED/.test(msg)) return ['dns', 'No se encontró el dominio (error de DNS)', 2];
  if (/ERR_BLOCKED_BY_CLIENT/.test(msg)) return ['blocked', 'La dirección fue bloqueada por seguridad (red privada o no permitida)', 4];
  if (/ERR_CONNECTION_REFUSED|ERR_CONNECTION_RESET|ERR_CONNECTION_CLOSED|ERR_ADDRESS_UNREACHABLE/.test(msg)) return ['unreachable', 'El sitio rechazó la conexión o está caído', 2];
  if (/ERR_CERT|SSL/.test(msg)) return ['tls', 'El certificado de seguridad del sitio no es válido', 2];
  return ['error', 'El navegador de auditoría falló al abrir el sitio. Probá reintentar en unos minutos.', 1];
}

(async () => {
  const started = Date.now();
  const rejection = await checkUrl(args.url, allowPrivate);
  if (rejection === 'dns') fail(outDir, 'dns', 'No se encontró el dominio (error de DNS)', 2, fs);
  if (rejection) fail(outDir, 'blocked', 'La dirección fue bloqueada por seguridad (red privada o no permitida)', 4, fs);
  let browser;
  try {
    browser = await chromium.launch({ headless: true });
    const desktop = await capture(browser, 'desktop');
    const mobile = await capture(browser, 'mobile');
    await browser.close();
    browser = null;

    let lighthouse = { ok: false, skipped: true };
    if (!args['skip-lighthouse']) {
      try {
        lighthouse = await runLighthouse(desktop.data.final_url);
      } catch (e) {
        lighthouse = { ok: false, error: String(e && e.message ? e.message : e).slice(0, 300) };
      }
    }

    const result = {
      ok: true,
      worker_version: '1.0.0',
      requested_url: args.url,
      ...desktop.data,
      html_path: 'page.html',
      resources: desktop.resources.slice(0, 500),
      screenshots: [
        { device: 'desktop', path: desktop.path, width: desktop.width, height: desktop.height },
        { device: 'mobile', path: mobile.path, width: mobile.width, height: mobile.height },
      ],
      lighthouse,
      duration_ms: Date.now() - started,
    };
    fs.writeFileSync(path.join(outDir, 'result.json'), JSON.stringify(result, null, 2));
    clearTimeout(globalTimer);
    process.exit(0);
  } catch (e) {
    if (browser) await browser.close().catch(() => {});
    const [code, message, exit] = classifyError(e);
    process.stderr.write(String(e && e.stack ? e.stack : e).slice(0, 2000) + '\n');
    clearTimeout(globalTimer);
    fail(outDir, code, message, exit, fs);
  }
})();
