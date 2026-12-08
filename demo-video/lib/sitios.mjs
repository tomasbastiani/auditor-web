// Capturas ficticias de los sitios de demo (escritorio y celular), dibujadas en
// HTML. El seed usa las del fixture, que son bocetos grises: para el video la
// grabación sirve estas en su lugar (ver record.mjs). Todo es inventado.
import { chromium } from 'playwright';
import { existsSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { ROOT } from './comun.mjs';

export const DIR_SITIOS = path.join(ROOT, 'assets', 'sitios');

const SITIOS = {
  'ferreteriaruiz.test': {
    nombre: 'Ferretería Ruiz', lema: 'Todo para tu obra desde 1987', color: '#c0392b', fondo: '#f4f1ea',
    menu: ['Inicio', 'Productos', 'Ofertas', 'Envíos', 'Contacto'],
    titulo: '¡OFERTAS DE DICIEMBRE!', bajada: 'Herramientas, pinturas y materiales con hasta 30% off',
    foto: 'linear-gradient(135deg,#7f8c8d,#2c3e50 60%,#e67e22)',
    items: [['Taladro percutor 650 W', '$ 89.900', '#95a5a6'], ['Pintura látex 20 L', '$ 64.500', '#d0d3d4'], ['Caja de herramientas', '$ 32.990', '#e74c3c'], ['Escalera aluminio 6 esc.', '$ 118.000', '#bdc3c7']],
  },
  'laespiga.test': {
    nombre: 'Panadería La Espiga', lema: 'Pan de masa madre todos los días', color: '#8e5b2e', fondo: '#fbf6ee',
    menu: ['Inicio', 'Nuestros productos', 'Pedidos', 'Sucursales'],
    titulo: 'Recién horneado, como en casa', bajada: 'Pedí por WhatsApp y retirá en el local',
    foto: 'radial-gradient(circle at 30% 40%,#f3d29b,#c8893f 45%,#6e4320)',
    items: [['Pan de campo', '$ 4.200', '#d9a35b'], ['Medialunas x 12', '$ 7.800', '#e8b86d'], ['Torta de ricota', '$ 15.500', '#f1dcb4'], ['Budín de limón', '$ 6.900', '#f4e285']],
  },
  'estudiopaz.test': {
    nombre: 'Estudio Jurídico Paz', lema: 'Abogados en derecho laboral y de familia', color: '#1f3a5f', fondo: '#f5f6f8',
    menu: ['Inicio', 'El estudio', 'Áreas', 'Consultas'],
    titulo: 'Asesoramiento legal cercano', bajada: 'Primera consulta sin cargo',
    foto: 'linear-gradient(135deg,#34495e,#1f3a5f 55%,#95a5a6)',
    items: [['Derecho laboral', 'Despidos y accidentes', '#d6dbe3'], ['Familia', 'Divorcios y alimentos', '#e4e8ee'], ['Sucesiones', 'Trámites y herencias', '#cfd6df'], ['Consultas', 'Online y presencial', '#dfe3ea']],
  },
};

function html(s, movil) {
  const items = s.items.map(([t, p, c]) => `<div class="it"><div class="img" style="background:${c}"></div><b>${t}</b><span>${p}</span></div>`).join('');
  return `<!doctype html><meta charset="utf-8"><style>
    *{box-sizing:border-box;margin:0}body{font-family:Georgia,'Times New Roman',serif;background:${s.fondo};color:#333}
    .top{background:${s.color};color:#fff;padding:${movil ? '14px 16px' : '18px 48px'};display:flex;align-items:center;justify-content:space-between}
    .top h1{font-size:${movil ? 20 : 30}px;letter-spacing:1px}.top small{display:block;font:italic ${movil ? 11 : 14}px Georgia;opacity:.85}
    nav{display:${movil ? 'none' : 'flex'};gap:26px;font:15px Arial}.burger{display:${movil ? 'block' : 'none'};font-size:26px}
    .hero{height:${movil ? 300 : 430}px;background:${s.foto};display:flex;flex-direction:column;justify-content:flex-end;padding:${movil ? 20 : 48}px;color:#fff}
    .hero h2{font:bold ${movil ? 26 : 46}px Arial;text-shadow:0 2px 8px rgba(0,0,0,.4)}.hero p{font:${movil ? 14 : 19}px Arial;margin-top:8px;color:#eee}
    .grid{display:grid;grid-template-columns:repeat(${movil ? 2 : 4},1fr);gap:${movil ? 12 : 24}px;padding:${movil ? 16 : 36}px ${movil ? 16 : 48}px}
    .it{background:#fff;border:1px solid #ddd;padding:10px;font:13px Arial}.it .img{height:${movil ? 90 : 150}px;margin-bottom:10px}
    .it b{display:block;font-size:${movil ? 13 : 15}px;margin-bottom:4px;color:#222}.it span{color:#999}
    .wa{position:fixed;right:18px;bottom:18px;width:58px;height:58px;border-radius:50%;background:#25d366;box-shadow:0 3px 10px rgba(0,0,0,.3)}
  </style>
  <div class="top"><div><h1>${s.nombre}</h1><small>${s.lema}</small></div><nav>${s.menu.map((m) => `<span>${m}</span>`).join('')}</nav><div class="burger">☰</div></div>
  <div class="hero"><h2>${s.titulo}</h2><p>${s.bajada}</p></div>
  <div class="grid">${items}</div><div class="wa"></div>`;
}

/** Genera las capturas que falten (o todas con `forzar`). */
export async function generarSitios(forzar = false) {
  mkdirSync(DIR_SITIOS, { recursive: true });
  const faltan = Object.keys(SITIOS).flatMap((d) => ['desktop', 'mobile'].map((v) => [d, v]))
    .filter(([d, v]) => forzar || !existsSync(path.join(DIR_SITIOS, `${d}-${v}.png`)));
  if (!faltan.length) return;
  const browser = await chromium.launch();
  for (const [dominio, vista] of faltan) {
    const movil = vista === 'mobile';
    const page = await browser.newPage({ viewport: movil ? { width: 390, height: 844 } : { width: 1366, height: 900 } });
    await page.setContent(html(SITIOS[dominio], movil));
    await page.screenshot({ path: path.join(DIR_SITIOS, `${dominio}-${vista}.png`) });
    await page.close();
  }
  await browser.close();
}

export const DOMINIOS = Object.keys(SITIOS);

if (process.argv[1] && process.argv[1].endsWith('sitios.mjs')) {
  await generarSitios(true);
  console.log('Capturas en', DIR_SITIOS);
}
