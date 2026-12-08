// Graba una página cuadro a cuadro con el screencast de Chrome (CDP) y arma un
// MP4 de cuadros constantes con ffmpeg. Sale más nítido que recordVideo de
// Playwright (que comprime en VP8 a 1 Mbps) y respeta el deviceScaleFactor.
//
// pausar()/reanudar() cortan el tiempo muerto (p. ej. esperando a la IA): lo
// que pase en el medio no queda en el clip.
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { ROOT, FFMPEG } from './comun.mjs';


export class Grabador {
  constructor(page, { ancho, alto, fps = 30 }) {
    this.page = page;
    this.ancho = ancho;
    this.alto = alto;
    this.fps = fps;
    this.cuadros = [];      // { archivo, t } con t en segundos del clip
    this.pausado = false;
    this.corrimiento = 0;   // segundos recortados por pausas
  }

  async iniciar(nombre) {
    this.nombre = nombre;
    this.dir = path.join(ROOT, 'out', 'frames', nombre);
    rmSync(this.dir, { recursive: true, force: true });
    mkdirSync(this.dir, { recursive: true });

    this.cdp = await this.page.context().newCDPSession(this.page);
    this.cdp.on('Page.screencastFrame', async ({ data, metadata, sessionId }) => {
      this.cdp.send('Page.screencastFrameAck', { sessionId }).catch(() => {});
      if (this.pausado || this.detenido) return;
      const ahora = metadata.timestamp;
      this.t0 ??= ahora;
      const archivo = path.join(this.dir, `f${String(this.cuadros.length).padStart(5, '0')}.jpg`);
      writeFileSync(archivo, Buffer.from(data, 'base64'));
      this.cuadros.push({ archivo, t: ahora - this.t0 - this.corrimiento });
    });
    await this.cdp.send('Page.startScreencast', {
      format: 'jpeg', quality: 92, maxWidth: this.ancho, maxHeight: this.alto, everyNthFrame: 1,
    });
    this.inicioReloj = Date.now();
  }

  pausar() {
    this.pausado = true;
    this.pausaDesde = Date.now();
  }

  reanudar() {
    this.corrimiento += (Date.now() - this.pausaDesde) / 1000;
    this.pausado = false;
  }

  /** Corta la grabación y escribe clips/<nombre>.mp4. */
  async detener(destino) {
    // El screencast sólo manda cuadros cuando algo cambia: el último cuadro
    // dura hasta este momento.
    const fin = (Date.now() - this.inicioReloj) / 1000 - this.corrimiento;
    this.detenido = true;
    await this.cdp.send('Page.stopScreencast').catch(() => {});
    if (!this.cuadros.length) throw new Error(`${this.nombre}: no se grabó ningún cuadro`);

    const lineas = [];
    this.cuadros.forEach((c, i) => {
      const sig = i + 1 < this.cuadros.length ? this.cuadros[i + 1].t : Math.max(fin, c.t + 0.1);
      lineas.push(`file '${c.archivo.replace(/\\/g, '/')}'`, `duration ${Math.max(sig - c.t, 0.001).toFixed(4)}`);
    });
    // concat ignora la duración del último: se repite el archivo.
    lineas.push(`file '${this.cuadros.at(-1).archivo.replace(/\\/g, '/')}'`);
    const lista = path.join(this.dir, 'lista.txt');
    writeFileSync(lista, lineas.join('\n'));

    execFileSync(FFMPEG, [
      '-y', '-v', 'error', '-f', 'concat', '-safe', '0', '-i', lista,
      '-vf', `scale=${this.ancho}:${this.alto}:flags=lanczos:out_range=tv,fps=${this.fps},format=yuv420p`,
      '-c:v', 'libx264', '-preset', 'slow', '-crf', '14', '-movflags', '+faststart', destino,
    ]);
    rmSync(this.dir, { recursive: true, force: true });
    return { destino, segundos: fin };
  }
}
