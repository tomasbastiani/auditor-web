// Rutas y configuración compartidas por la grabación y el armado.
import { readFileSync, existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
export const config = JSON.parse(readFileSync(path.join(ROOT, 'config.json'), 'utf8'));

// ffmpeg: variable de entorno FFMPEG, la ruta de config.json o el del PATH.
const candidato = process.env.FFMPEG || path.resolve(ROOT, config.ffmpeg);
export const FFMPEG = existsSync(candidato) ? candidato : 'ffmpeg';
export const FFPROBE = FFMPEG === 'ffmpeg' ? 'ffprobe' : FFMPEG.replace(/ffmpeg(\.exe)?$/, 'ffprobe$1');
