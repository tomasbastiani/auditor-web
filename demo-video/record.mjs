// Graba las escenas del video demo sobre la app local con los datos de demo.
//
//   node record.mjs                 recarga la base (migrate:fresh --seed) y graba todo
//   node record.mjs informe panel   graba solo las escenas que coincidan
//   node record.mjs --sin-seed      no recarga la base
//
// Necesita la API en :8010 y el frontend en :4300 (ver README).
import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import path from 'node:path';
import { ROOT, config } from './lib/comun.mjs';
import { Grabador } from './lib/grabador.mjs';
import { Humano, instalarPuntero } from './lib/humano.mjs';
import { DIR_SITIOS, generarSitios } from './lib/sitios.mjs';

const APP = config.appUrl;
const API = `${config.apiUrl}/api/v1`;
const CLIPS = path.join(ROOT, 'clips');
const { ancho, alto, escala } = config.grabacion;

// ------------------------------------------------------------------ API
let token;
async function api(ruta, opciones = {}) {
  const r = await fetch(`${API}${ruta}`, {
    ...opciones,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}), ...opciones.headers },
  });
  if (!r.ok) throw new Error(`${opciones.method ?? 'GET'} ${ruta}: ${r.status}`);
  return r.json();
}

/** Sitio de demo por dominio, con su historial ordenado del más viejo al más nuevo. */
async function sitio(dominio) {
  const lista = await api(`/sites?search=${encodeURIComponent(dominio)}`);
  const s = (lista.data ?? lista).find((x) => x.domain === dominio);
  if (!s) throw new Error(`No está el sitio ${dominio}: ¿corriste el seed?`);
  const detalle = await api(`/sites/${s.id}`);
  const completas = detalle.history.filter((a) => a.status === 'completed').sort((a, b) => a.created_at.localeCompare(b.created_at));
  return { ...detalle, completas };
}

// ------------------------------------------------------------------ escenas
const pasosAuditoria = ['Abriendo el sitio', 'Midiendo velocidad', 'Revisando SEO y seguridad', 'Analizando diseño con IA', 'Armando el informe'];

const ESCENAS = [
  {
    id: '01-auditar',
    desde: '/',
    // La auditoría real tarda 1 a 3 minutos y necesita internet: para el video
    // se simula el progreso y al final se muestra una auditoría ya hecha del
    // mismo sitio (la del seed). Nada de esto toca la base.
    async preparar(page, datos) {
      const auditoria = datos.ferreteria.completas.at(-1);
      const original = await api(`/audits/${auditoria.id}`);
      let consultas = -1;
      const etapa = (i) => {
        const a = structuredClone(original);
        delete a.report;
        a.status = i < 0 ? 'queued' : 'running';
        a.progress_step = i < 0 ? null : pasosAuditoria[i];
        a.scores = null;
        a.finished_at = null;
        if (i < 3) a.screenshots = [];
        return a;
      };
      await page.route(`**/api/v1/audits`, (route) =>
        route.request().method() === 'POST'
          ? route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify(etapa(-1)) })
          : route.fallback());
      await page.route(`**/api/v1/audits/${auditoria.id}`, (route) => {
        consultas++;
        if (consultas >= pasosAuditoria.length + 1) return route.fallback();
        return route.fulfill({ contentType: 'application/json', body: JSON.stringify(etapa(consultas - 1)) });
      });
    },
    async pasos(h, page, g) {
      await h.pausa(900);
      await h.escribir(page.getByLabel('Pegá la URL del sitio'), 'ferreteriaruiz.test', { delay: 70 });
      await h.tocar(page.locator('mat-select[name="prospect"]'), { despues: 500, force: true });
      await h.tocar(page.getByRole('option', { name: /Diego Ruiz/ }), { despues: 600 });
      await h.tocar(page.getByRole('button', { name: /Auditar/ }), { despues: 300 });
      await h.ocultarPuntero();
      // Cada paso se ve un momento; la espera entre consultas no queda en el clip
      let anterior = '';
      for (;;) {
        const listo = await page.getByRole('heading', { name: 'Resolvé esto primero' }).isVisible().catch(() => false);
        if (listo) break;
        const actual = await page.locator('.steps li.current span').textContent({ timeout: 500 }).catch(() => '');
        if (actual !== anterior) {
          if (g.pausado) g.reanudar();
          anterior = actual;
          await h.pausa(1300);
          g.pausar();
        }
        await page.waitForTimeout(150);
      }
      if (g.pausado) g.reanudar();
      await h.pausa(2600);
    },
  },
  {
    id: '02-informe',
    desde: (d) => `/auditorias/${d.ferreteria.completas.at(-1).id}`,
    async pasos(h, page) {
      await h.pausa(1800);
      await h.moverA(page.locator('.section.scores'), { dur: 700 });
      await h.pausa(900);
      await h.ocultarPuntero();
      await h.scroll(330, { ms: 1400 });
      await h.pausa(2200);
      await h.scroll(380, { ms: 1400 });
      await h.pausa(900);
      await h.moverA(page.getByRole('heading', { name: 'Resolvé esto primero' }).locator('xpath=..').locator('h3').first());
      await h.pausa(1800);
      await h.ocultarPuntero();
      await h.scroll(420, { ms: 1400 });
      await h.pausa(2400);
    },
  },
  {
    id: '03-roadmap',
    desde: (d) => `/auditorias/${d.ferreteria.completas.at(-1).id}`,
    async pasos(h, page) {
      await page.getByRole('heading', { name: 'Roadmap sugerido' }).scrollIntoViewIfNeeded();
      await page.evaluate(() => document.querySelector('mat-sidenav-content').scrollBy(0, -90));
      await h.pausa(1200);
      await h.scroll(260, { ms: 1300 });
      await h.pausa(2200);
      const ux = page.locator('h3.dim-title', { hasText: 'Velocidad' });
      await ux.scrollIntoViewIfNeeded();
      await page.evaluate(() => document.querySelector('mat-sidenav-content').scrollBy(0, 140));
      await h.pausa(900);
      const panel = ux.locator('xpath=following-sibling::*[1]').locator('mat-expansion-panel-header').first();
      await h.tocar(panel, { despues: 900 });
      await h.ocultarPuntero();
      await h.scroll(220, { ms: 1100 });
      await h.pausa(2600);
    },
  },
  {
    id: '04-compartir',
    desde: (d) => `/auditorias/${d.ferreteria.completas.at(-1).id}`,
    async pasos(h, page, g, d) {
      await h.pausa(1200);
      await h.tocar(page.getByRole('button', { name: /Compartir link/ }), { despues: 900 });
      await h.tocar(page.getByRole('dialog').locator('mat-select'), { despues: 500, force: true });
      await h.tocar(page.getByRole('option', { name: 'En 30 días' }), { despues: 600 });
      await h.tocar(page.getByRole('button', { name: 'Crear link' }), { despues: 1300 });
      await h.tocar(page.getByRole('button', { name: 'Copiar link' }), { despues: 1300 });
      const url = await page.getByRole('dialog').getByLabel('Link público').inputValue();
      await h.tocar(page.getByRole('dialog').getByRole('button', { name: 'Cerrar' }), { despues: 500 });
      // Lo que ve el cliente: el informe con la marca de la agencia, sin sesión
      g.pausar();
      await page.evaluate(() => localStorage.removeItem('auditor_token'));
      await page.goto(url.replace(/^https?:\/\/[^/]+/, APP));
      await page.waitForLoadState('networkidle').catch(() => {});
      await page.waitForTimeout(800);
      g.reanudar();
      await h.ocultarPuntero();
      await h.pausa(2200);
      await h.scroll(420, { ms: 1500 });
      await h.pausa(1500);
      const contacto = page.getByRole('link', { name: /Contactar/ }).or(page.getByRole('button', { name: /Contactar/ })).first();
      if (await contacto.count()) {
        await contacto.scrollIntoViewIfNeeded();
        await h.moverA(contacto);
        await h.pausa(1800);
      }
    },
  },
  {
    id: '05-historial',
    desde: (d) => `/sitios/${d.espiga.id}`,
    async pasos(h, page) {
      await h.pausa(1500);
      await h.moverA(page.locator('canvas').first(), { dur: 800 });
      await h.pausa(1600);
      await page.getByRole('heading', { name: 'Auditorías' }).scrollIntoViewIfNeeded();
      await h.scroll(160, { ms: 800 });
      await h.tocar(page.locator('mat-checkbox').first(), { despues: 500 });
      await h.tocar(page.locator('mat-checkbox').last(), { despues: 600 });
      await h.tocar(page.getByRole('button', { name: /Comparar/ }), { despues: 1500 });
      await h.ocultarPuntero();
      await h.pausa(1800);
      await h.scroll(300, { selector: 'mat-dialog-content', ms: 1300 });
      await h.pausa(2200);
      await h.scroll(300, { selector: 'mat-dialog-content', ms: 1300 });
      await h.pausa(1800);
    },
  },
  {
    id: '06-panel',
    desde: '/panel',
    async pasos(h, page) {
      await h.pausa(1800);
      await h.moverA(page.locator('.kpi').nth(2), { dur: 800 });
      await h.pausa(1500);
      await h.ocultarPuntero();
      await h.scroll(330, { ms: 1400 });
      await h.pausa(2200);
      await h.scroll(400, { ms: 1400 });
      await h.pausa(2200);
    },
  },
];

// ------------------------------------------------------------------ grabación
async function grabar(browser, escena, datos) {
  const context = await browser.newContext({
    viewport: { width: ancho, height: alto }, deviceScaleFactor: escala,
    locale: 'es-AR', timezoneId: 'America/Argentina/Buenos_Aires',
  });
  await context.addInitScript(instalarPuntero, 'flecha');
  await context.addInitScript((t) => {
    if (!sessionStorage.getItem('__demo_sesion')) {
      localStorage.setItem('auditor_token', t);
      sessionStorage.setItem('__demo_sesion', '1');
    }
  }, token);
  // Capturas del sitio auditado: las ficticias de assets/sitios en lugar de las
  // del fixture. El informe público (escena 4) es el de la ferretería.
  await context.route(/\/screenshots\/(desktop|mobile)/, (route) => {
    const url = route.request().url();
    const vista = url.match(/\/screenshots\/(desktop|mobile)/)[1];
    const id = url.match(/\/audits\/(\d+)\/screenshots/)?.[1];
    const dominio = id ? datos.dominioPorAuditoria[id] : 'ferreteriaruiz.test';
    if (!dominio) return route.fallback();
    return route.fulfill({ path: path.join(DIR_SITIOS, `${dominio}-${vista}.png`), contentType: 'image/png' });
  });
  const page = await context.newPage();
  page.on('pageerror', (e) => console.log(`  [${escena.id}] pageerror:`, String(e).slice(0, 200)));
  if (escena.preparar) await escena.preparar(page, datos);
  const desde = typeof escena.desde === 'function' ? escena.desde(datos) : escena.desde;
  await page.goto(`${APP}${desde}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.waitForTimeout(1200);

  const g = new Grabador(page, { ancho: Math.round(ancho * escala), alto: Math.round(alto * escala), fps: config.formato.fps });
  const h = new Humano(page, 'flecha');
  await g.iniciar(escena.id);
  try {
    await escena.pasos(h, page, g, datos);
  } catch (e) {
    mkdirSync(path.join(ROOT, 'out'), { recursive: true });
    await page.screenshot({ path: path.join(ROOT, 'out', `error-${escena.id}.png`) });
    throw e;
  } finally {
    if (g.pausado) g.reanudar();
  }
  const r = await g.detener(path.join(CLIPS, `${escena.id}.mp4`));
  await context.close();
  return r;
}

const args = process.argv.slice(2);
const pedidos = args.filter((a) => !a.startsWith('--'));
const aGrabar = pedidos.length ? ESCENAS.filter((e) => pedidos.some((p) => e.id.includes(p))) : ESCENAS;
if (!aGrabar.length) {
  console.error('Ninguna escena coincide. Disponibles:', ESCENAS.map((e) => e.id).join(', '));
  process.exit(1);
}
mkdirSync(CLIPS, { recursive: true });

if (!args.includes('--sin-seed')) {
  console.log('Recargando la base de demo (migrate:fresh --seed)…');
  execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], { cwd: path.join(ROOT, '..', 'backend'), stdio: 'ignore' });
}
token = (await api('/auth/login', { method: 'POST', body: JSON.stringify(config.cuenta) })).token;
const datos = { ferreteria: await sitio('ferreteriaruiz.test'), espiga: await sitio('laespiga.test'), paz: await sitio('estudiopaz.test') };
// Qué sitio es cada auditoría, para servir sus capturas ficticias
datos.dominioPorAuditoria = Object.fromEntries(
  [datos.ferreteria, datos.espiga, datos.paz].flatMap((s) => s.history.map((a) => [String(a.id), s.domain])),
);
await generarSitios();

const browser = await chromium.launch({ args: ['--lang=es-AR'] });
let fallos = 0;
for (const escena of aGrabar) {
  process.stdout.write(`● ${escena.id} … `);
  try {
    const { segundos } = await grabar(browser, escena, datos);
    console.log(`${segundos.toFixed(1)} s`);
  } catch (e) {
    fallos++;
    console.log(`ERROR\n  ${String(e.message || e).split('\n').slice(0, 4).join('\n  ')}`);
  }
}
await browser.close();
process.exit(fallos ? 1 : 0);
