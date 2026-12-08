// Acciones a ritmo de persona para que el video se pueda seguir: un indicador
// visible (dedo en celular, flecha en escritorio) que viaja hasta cada
// elemento antes de tocarlo, tipeo con pausas y scroll suave.

/** Se inyecta en cada carga de página (addInitScript). */
export function instalarPuntero(modo) {
  const crear = () => {
    if (document.getElementById('__demo_puntero')) return;
    const css = document.createElement('style');
    css.textContent = `
      #__demo_puntero{position:fixed;left:0;top:0;z-index:2147483647;pointer-events:none;
        transition:transform var(--dur,600ms) cubic-bezier(.45,.05,.25,1);will-change:transform}
      #__demo_puntero.dedo{width:34px;height:34px;margin:-17px 0 0 -17px;border-radius:50%;
        background:rgba(255,255,255,.55);border:2px solid rgba(26,35,126,.55);box-shadow:0 2px 10px rgba(0,0,0,.25)}
      #__demo_puntero.flecha{width:22px;height:30px;margin:-2px 0 0 -3px}
      .__demo_onda{position:fixed;z-index:2147483646;pointer-events:none;width:20px;height:20px;margin:-10px 0 0 -10px;
        border-radius:50%;background:rgba(124,77,255,.45);animation:__demo_onda .55s ease-out forwards}
      @keyframes __demo_onda{to{transform:scale(3.4);opacity:0}}`;
    document.head.appendChild(css);
    const p = document.createElement('div');
    p.id = '__demo_puntero';
    p.className = modo;
    if (modo === 'flecha') {
      p.innerHTML = '<svg viewBox="0 0 22 30" width="22" height="30"><path d="M2 2v22l6-5 4 9 4-2-4-9h8z" fill="#111" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>';
    }
    const [x, y] = (sessionStorage.getItem('__demo_pos') || '').split(',').map(Number);
    p.style.transform = `translate(${x || innerWidth * 0.6}px,${y || innerHeight * 0.75}px)`;
    if (modo === 'dedo') p.style.opacity = '0';
    document.body.appendChild(p);
  };
  if (document.body) crear();
  else document.addEventListener('DOMContentLoaded', crear);
}

export class Humano {
  constructor(page, modo) {
    this.page = page;
    this.modo = modo;
  }

  pausa(ms) {
    return this.page.waitForTimeout(ms);
  }

  async moverA(locator, { dur = 650 } = {}) {
    await locator.waitFor({ state: 'visible' });
    await locator.scrollIntoViewIfNeeded();
    const caja = await locator.boundingBox();
    if (!caja) return null;
    const x = caja.x + caja.width / 2;
    const y = caja.y + caja.height / 2;
    await this.page.evaluate(({ x, y, dur }) => {
      const p = document.getElementById('__demo_puntero');
      if (!p) return;
      p.style.setProperty('--dur', `${dur}ms`);
      p.style.opacity = '1';
      p.style.transform = `translate(${x}px,${y}px)`;
      sessionStorage.setItem('__demo_pos', `${x},${y}`);
    }, { x, y, dur });
    await this.pausa(dur + 80);
    return { x, y };
  }

  async tocar(locator, { antes = 250, despues = 700, dur, force = false } = {}) {
    const pos = await this.moverA(locator, { dur });
    await this.pausa(antes);
    if (pos) {
      await this.page.evaluate(({ x, y }) => {
        const o = document.createElement('div');
        o.className = '__demo_onda';
        o.style.left = `${x}px`;
        o.style.top = `${y}px`;
        document.body.appendChild(o);
        setTimeout(() => o.remove(), 700);
      }, pos);
    }
    await locator.click({ force });
    await this.pausa(despues);
  }

  async escribir(locator, texto, { delay = 55, despues = 400 } = {}) {
    await this.tocar(locator, { despues: 200 });
    await locator.pressSequentially(texto, { delay });
    await this.pausa(despues);
  }

  async elegir(locator, valor, { despues = 500 } = {}) {
    await this.tocar(locator, { despues: 250 });
    await locator.selectOption(valor);
    await this.pausa(despues);
  }

  /** Scroll suave de la página (o del contenedor que matchee `selector`). */
  async scroll(px, { selector = null, ms = 900 } = {}) {
    await this.page.evaluate(({ px, selector }) => {
      // En la app el que scrollea es el contenido del menú lateral, no el documento
      const el = selector ? document.querySelector(selector) : (document.querySelector('mat-sidenav-content') || document.scrollingElement || document.documentElement);
      el.scrollBy({ top: px, behavior: 'smooth' });
    }, { px, selector });
    await this.pausa(ms);
  }

  async ocultarPuntero() {
    await this.page.evaluate(() => {
      const p = document.getElementById('__demo_puntero');
      if (p) p.style.opacity = '0';
    });
  }
}
