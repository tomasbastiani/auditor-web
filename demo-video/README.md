# Video demo de Auditor Web

Graba la app con Playwright sobre los **datos de demo** y arma un MP4 de
1920x1080 a 30 fps, de unos 1:50, con música.

| Archivo | Qué es |
|---|---|
| `out/auditor-web-demo.mp4` | El video final (con `--sin-musica`: `out/auditor-web-demo-sin-musica.mp4`) |
| `out/portafolio/` | Versión corta para el portafolio: `auditor-web.mp4`, `.webm` y `auditor-web-poster.jpg` (~46 s, 1280x720, sin audio) |
| `clips/` | La grabación cruda de cada escena |
| `out/build/` | Placas y partes ya armadas |

Secuencia: apertura → "¿Te pasa?" → 1 Auditar → 2 Informe → 3 Plan de trabajo →
4 Compartir → 5 Seguimiento → 6 Panel → cierre. Los textos (títulos, puntos,
placas, enlace del cierre) están en `config.json`; los recorridos, en `record.mjs`.

## Requisitos

- MySQL encendido (XAMPP) y la base `auditor_web`. **La grabación recarga la base
  con `migrate:fresh --seed`**: se pierde lo que tenga.
- `npm install` en esta carpeta (Playwright, con Chromium ya instalado).
- ffmpeg y ffprobe: la variable `FFMPEG` con la ruta a `ffmpeg.exe`, o la ruta de
  `config.json` → `ffmpeg`, o los del `PATH`.

## Levantar la app

La API va en el puerto **8011** (el 8010 puede estar ocupado por otro proyecto) y el
frontend usa el proxy de esta carpeta:

```
cd backend
php artisan serve --host=127.0.0.1 --port=8011

cd frontend
npx ng serve --port=4300 --proxy-config ../demo-video/proxy.demo.json
```

## Grabar y armar

```
cd demo-video
node record.mjs                 # recarga la base y graba las 6 escenas
node record.mjs informe panel   # regraba solo esas (con --sin-seed no recarga la base)
node build.mjs                  # arma out/auditor-web-demo.mp4 (--sin-musica para sacarla)
node portafolio.mjs             # versión corta para el portafolio, a partir del video completo
```

Si regrabás una escena suelta sin recargar la base, ojo con "Compartir": la
primera vez crea el link y la segunda el botón ya dice "Link activo".

La versión corta toma tramos del video completo (los segundos están en `portafolio.mjs`),
los acelera 1,5x y los exporta en MP4 y WebM, con el póster en el segundo 1,5: el mismo
formato que los clips de los otros proyectos del portafolio.

## Qué se simula para el video

- **El progreso de la auditoría (escena 1).** Una auditoría real tarda de 1 a 3
  minutos y necesita internet. La grabación intercepta el pedido y muestra los
  pasos del progreso con la auditoría del seed de `ferreteriaruiz.test`, que es la
  que se ve al terminar. No toca la base.
- **Las capturas de los sitios.** El seed usa las del fixture, que son bocetos grises.
  Al grabar se sirven unas capturas ficticias de cada sitio de demo (`lib/sitios.mjs`).
- **La IA.** Los datos de demo usan el driver `fake`: el costo de IA del mes figura
  en US$ 0 y no hay sugerencias de UX ni de contenido.

Todo lo que aparece es inventado; el video lo aclara con la marca "Datos de ejemplo".

## Música

`assets/musica/inspired-kevin-macleod.mp3`: "Inspired" de Kevin MacLeod
(incompetech.com), licencia **CC BY 3.0**. Se puede usar comercialmente con
crédito. El crédito ya va en la placa de cierre; si publicás el video, repetilo en
el texto de la publicación (detalle en `assets/musica/LICENCIA.txt`).
