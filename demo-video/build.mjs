// Arma el video demo a partir de los clips grabados (record.mjs):
// placa de apertura, "¿Te pasa?", una parte por escena (título arriba y el clip
// dentro de una ventana de navegador), placa de cierre y música.
//
//   node build.mjs                 → out/auditor-web-demo.mp4
//   node build.mjs --sin-musica    → sin audio
//
// Los textos están en config.json.
import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { ROOT, config, FFMPEG, FFPROBE } from './lib/comun.mjs';

const { ancho: W, alto: H, fps } = config.formato;
const V = config.velocidad;
const OUT = path.join(ROOT, 'out');
const TMP = path.join(OUT, 'build');
const FUNDIDO = 0.35;
// Ventana del navegador dentro del cuadro (el clip se escala a este tamaño)
const VEN = { x: 240, y: 214, w: 1440, h: 810, barra: 36 };

const ff = (args) => execFileSync(FFMPEG, ['-y', '-v', 'error', ...args], { stdio: ['ignore', 'inherit', 'inherit'] });
const duracion = (f) => parseFloat(execFileSync(FFPROBE, ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', f], { encoding: 'utf8' }));
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const { marca } = config;

// ------------------------------------------------------------------ placas (HTML → PNG)
const css = `
  *{box-sizing:border-box;margin:0}
  html,body{width:${W}px;height:${H}px;overflow:hidden;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#fff}
  .fondo{position:absolute;inset:0;background:
    radial-gradient(1100px 700px at 88% 8%, rgba(179,136,255,.28), transparent 60%),
    radial-gradient(900px 600px at 0% 100%, rgba(83,109,254,.25), transparent 60%),
    linear-gradient(135deg,#283593,${marca.colorFondo} 50%,#0b1033)}
  .grilla{position:absolute;inset:0;opacity:.06;background-image:linear-gradient(#fff 1px,transparent 1px),linear-gradient(90deg,#fff 1px,transparent 1px);background-size:60px 60px}
  .logo{display:flex;align-items:center;gap:16px;font-weight:700;letter-spacing:.5px}
  .ico{border-radius:16px;background:linear-gradient(135deg,#7c4dff,#3d5afe);display:grid;place-items:center;box-shadow:0 10px 30px rgba(124,77,255,.45)}
  .kicker{color:${marca.colorAcento};font-weight:700;letter-spacing:3px;text-transform:uppercase}
  .tit{font-weight:700;line-height:1.1}
  .suave{color:#c5cae9}.tenue{color:#9fa8da}
  .chip{display:inline-flex;align-items:center;gap:10px;padding:10px 20px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);color:#e8eaf6;font-weight:600}
  .chip::before{content:'';width:9px;height:9px;border-radius:50%;background:${marca.colorAcento};flex:none}
  .chip.sin::before{display:none}
`;
const logo = (tam) => `<div class="logo" style="font-size:${tam}px"><div class="ico" style="width:${tam * 1.6}px;height:${tam * 1.6}px">
  <svg width="${tam}" height="${tam}" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/><path d="M7.5 11.5l2 2 4-4.5"/></svg></div>
  <div>${esc(marca.nombre)}</div></div>`;
const pagina = (cuerpo) => `<!doctype html><meta charset="utf-8"><style>${css}</style><div class="fondo"></div><div class="grilla"></div>${cuerpo}`;
const centrado = (c) => `<div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:0 160px">${c}</div>`;

const htmlApertura = () => pagina(centrado(`
  ${logo(64)}
  <div class="tit" style="font-size:56px;margin-top:64px;max-width:1560px;line-height:1.2">${esc(marca.frase)}</div>
  <div class="tenue" style="font-size:30px;margin-top:36px;font-weight:600">${esc(marca.subtitulo)}</div>`));

const htmlProblemas = () => {
  const p = config.problemas;
  const items = p.items.map((t, i) => `<div style="padding:34px 36px;border-radius:22px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);text-align:left">
      <div style="font-size:54px;font-weight:800;color:transparent;-webkit-text-stroke:2px ${marca.colorAcento};line-height:1">${i + 1}</div>
      <div class="suave" style="font-size:31px;font-weight:600;margin-top:20px;line-height:1.3">${esc(t)}</div></div>`).join('');
  return pagina(`<div style="position:absolute;left:120px;top:84px">${logo(28)}</div>
    <div style="position:absolute;left:120px;right:120px;top:0;bottom:0;display:flex;flex-direction:column;justify-content:center">
      <div class="kicker" style="font-size:30px">${esc(p.kicker)}</div>
      <div class="tit" style="font-size:72px;margin:18px 0 56px">${esc(p.titulo)}</div>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:28px">${items}</div></div>`);
};

const htmlEscena = (e) => pagina(`
  <div style="position:absolute;left:${VEN.x}px;right:${W - VEN.x - VEN.w}px;top:40px;display:flex;justify-content:space-between;align-items:flex-start">
    <div><div class="kicker" style="font-size:22px">${esc(e.kicker)}</div>
      <div class="tit" style="font-size:52px;margin-top:8px">${esc(e.titulo)}</div></div>
    <div style="display:flex;flex-direction:column;align-items:flex-end;gap:12px">${logo(22)}
      ${config.avisoDatos ? `<span class="chip sin" style="font-size:16px;padding:6px 14px;color:#9fa8da">${esc(config.avisoDatos)}</span>` : ''}</div>
  </div>
  <div style="position:absolute;left:${VEN.x}px;top:150px;display:flex;gap:14px">${e.puntos.map((p) => `<span class="chip" style="font-size:20px">${esc(p)}</span>`).join('')}</div>
  <div style="position:absolute;left:${VEN.x}px;top:${VEN.y}px;width:${VEN.w}px;height:${VEN.h + VEN.barra}px;border-radius:14px 14px 4px 4px;background:#f3f4f8;box-shadow:0 40px 100px rgba(0,0,0,.55);overflow:hidden">
    <div style="height:${VEN.barra}px;display:flex;align-items:center;gap:9px;padding:0 18px;background:#e3e5ee">
      <i style="width:13px;height:13px;border-radius:50%;background:#ff5f57"></i><i style="width:13px;height:13px;border-radius:50%;background:#febc2e"></i><i style="width:13px;height:13px;border-radius:50%;background:#28c840"></i>
      <div style="margin-left:22px;width:520px;height:24px;border-radius:12px;background:#fff;color:#5c6370;font:500 14px 'Segoe UI';display:flex;align-items:center;padding:0 14px">🔒 auditorweb.app</div>
    </div></div>`);

const htmlCierre = () => {
  const c = config.cierre;
  return pagina(centrado(`
    ${logo(70)}
    <div class="tenue" style="font-size:34px;font-weight:600;margin-top:40px">${esc(c.subtitulo)}</div>
    <div style="display:flex;gap:14px;flex-wrap:wrap;justify-content:center;margin-top:56px">${c.chips.map((x) => `<span class="chip sin" style="font-size:24px">${esc(x)}</span>`).join('')}</div>
    ${c.enlace ? `<div style="margin-top:56px;font-size:30px;font-weight:600;color:${marca.colorAcento}">${esc(c.enlace)}</div>` : ''}
    ${G.musica ? `<div style="position:absolute;bottom:40px;left:0;right:0;font-size:17px;color:#7986cb">${esc(config.musica.credito)}</div>` : ''}`));
};

async function renderizar(placas) {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: W, height: H } });
  for (const [archivo, html] of placas) {
    await page.setContent(html);
    await page.screenshot({ path: archivo });
  }
  await browser.close();
}

// ------------------------------------------------------------------ segmentos
const comunes = ['-r', String(fps), '-c:v', 'libx264', '-preset', 'slow', '-crf', '17', '-pix_fmt', 'yuv420p', '-an'];

function segmentoPlaca(png, segundos, destino) {
  ff(['-loop', '1', '-t', String(segundos), '-i', png,
    '-vf', `fade=in:st=0:d=${FUNDIDO},fade=out:st=${(segundos - FUNDIDO).toFixed(3)}:d=${FUNDIDO},format=yuv420p`,
    ...comunes, destino]);
}

function segmentoEscena(fondo, clip, destino) {
  const espera = 0.7; // el último cuadro queda un momento antes del fundido
  const total = duracion(clip) / V + espera;
  ff(['-loop', '1', '-t', total.toFixed(3), '-i', fondo, '-i', clip, '-filter_complex',
    `[1:v]setpts=PTS/${V},scale=${VEN.w}:${VEN.h}:flags=lanczos,tpad=stop_mode=clone:stop_duration=${espera}[c];`
    + `[0:v][c]overlay=${VEN.x}:${VEN.y + VEN.barra}:eof_action=repeat,`
    + `fade=in:st=0:d=${FUNDIDO},fade=out:st=${(total - FUNDIDO).toFixed(3)}:d=${FUNDIDO},format=yuv420p`,
    '-t', total.toFixed(3), ...comunes, destino]);
  return total;
}

// ------------------------------------------------------------------ armado
const G = { musica: !process.argv.includes('--sin-musica') };
const faltan = config.escenas.filter((e) => !existsSync(path.join(ROOT, 'clips', `${e.id}.mp4`)));
if (faltan.length) {
  console.error('Faltan clips (corré node record.mjs):', faltan.map((e) => e.id).join(', '));
  process.exit(1);
}
rmSync(TMP, { recursive: true, force: true });
mkdirSync(TMP, { recursive: true });

const png = (n) => path.join(TMP, `${n}.png`);
await renderizar([
  [png('apertura'), htmlApertura()],
  [png('problemas'), htmlProblemas()],
  ...config.escenas.map((e) => [png(`fondo-${e.id}`), htmlEscena(e)]),
  [png('cierre'), htmlCierre()],
]);

const partes = [];
const parte = (n) => { const f = path.join(TMP, `${String(partes.length).padStart(2, '0')}-${n}.mp4`); partes.push(f); return f; };
segmentoPlaca(png('apertura'), 4.5, parte('apertura'));
segmentoPlaca(png('problemas'), 6.5, parte('problemas'));
for (const e of config.escenas) {
  const s = segmentoEscena(png(`fondo-${e.id}`), path.join(ROOT, 'clips', `${e.id}.mp4`), parte(e.id));
  console.log(`  ${e.id}: ${s.toFixed(1)} s`);
}
segmentoPlaca(png('cierre'), 6, parte('cierre'));

const lista = path.join(TMP, 'lista.txt');
writeFileSync(lista, partes.map((f) => `file '${f.replace(/\\/g, '/')}'`).join('\n'));
const mudo = path.join(TMP, 'mudo.mp4');
ff(['-f', 'concat', '-safe', '0', '-i', lista, '-c', 'copy', mudo]);
const total = duracion(mudo);

const destino = path.join(OUT, G.musica ? 'auditor-web-demo.mp4' : 'auditor-web-demo-sin-musica.mp4');
if (G.musica) {
  const m = config.musica;
  ff(['-i', mudo, '-ss', String(m.desde), '-i', path.join(ROOT, m.archivo), '-filter_complex',
    `[1:a]volume=${m.volumen},afade=t=in:st=0:d=1,afade=t=out:st=${(total - 3).toFixed(2)}:d=3[a]`,
    '-map', '0:v', '-map', '[a]', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-t', total.toFixed(3), '-movflags', '+faststart', destino]);
} else {
  ff(['-i', mudo, '-c', 'copy', '-movflags', '+faststart', destino]);
}
console.log(`\n${path.relative(ROOT, destino)} · ${total.toFixed(1)} s`);
