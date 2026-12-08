// Versión corta para el portafolio: tramos del video completo, más rápida, en
// 1280x720 y sin audio, igual que los clips de los otros proyectos del portafolio.
//
//   node portafolio.mjs   → out/portafolio/auditor-web.mp4, .webm y auditor-web-poster.jpg
//
// Necesita out/auditor-web-demo.mp4 (node build.mjs). Si cambia la duración de
// las escenas, revisá los tramos: están en segundos del video completo.
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { ROOT, FFMPEG } from './lib/comun.mjs';

const ORIGEN = path.join(ROOT, 'out', 'auditor-web-demo.mp4');
const OUT = path.join(ROOT, 'out', 'portafolio');
const NOMBRE = 'auditor-web';
const VELOCIDAD = 1.5;
const TRAMOS = [
  [0.4, 4.0],    // apertura
  [12.0, 26.0],  // 1 · auditar: URL, progreso y resultado
  [29.5, 41.5],  // 2 · informe: puntajes, resumen y prioridades
  [57.5, 75.0],  // 4 · compartir: link y vista del cliente
  [78.0, 93.0],  // 5 · seguimiento: evolución y comparación
  [95.0, 106.0], // 6 · panel
];

if (!existsSync(ORIGEN)) {
  console.error('Falta out/auditor-web-demo.mp4: corré node build.mjs');
  process.exit(1);
}
mkdirSync(OUT, { recursive: true });
const ff = (args) => execFileSync(FFMPEG, ['-hide_banner', '-loglevel', 'error', '-y', ...args], { stdio: 'inherit' });
const mp4 = path.join(OUT, `${NOMBRE}.mp4`);

// split: cada tramo necesita su propia copia de la entrada
const copias = `[0:v]split=${TRAMOS.length}${TRAMOS.map((_, i) => `[e${i}]`).join('')};`;
const partes = copias + TRAMOS.map(([a, b], i) => `[e${i}]trim=${a}:${b},setpts=PTS-STARTPTS[s${i}];`).join('');
const etiquetas = TRAMOS.map((_, i) => `[s${i}]`).join('');
ff(['-i', ORIGEN, '-filter_complex',
  `${partes}${etiquetas}concat=n=${TRAMOS.length}:v=1:a=0,setpts=PTS/${VELOCIDAD},fps=30,scale=1280:720:flags=lanczos,format=yuv420p[v]`,
  '-map', '[v]', '-an', '-c:v', 'libx264', '-preset', 'slow', '-crf', '28', '-profile:v', 'high', '-movflags', '+faststart', mp4]);
ff(['-i', mp4, '-an', '-c:v', 'libvpx-vp9', '-crf', '38', '-b:v', '0', '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2', path.join(OUT, `${NOMBRE}.webm`)]);
ff(['-ss', '1.5', '-i', mp4, '-frames:v', '1', '-q:v', '4', path.join(OUT, `${NOMBRE}-poster.jpg`)]);
console.log(`out/portafolio/${NOMBRE}.mp4, .webm y -poster.jpg`);
