# Auditor Web

Herramienta para **agencias digitales y equipos de desarrollo**: se carga la URL del sitio de un cliente o prospecto y en unos minutos se obtiene un informe de tipo consultoría, con la marca de la agencia. Incluye puntajes de performance, SEO, accesibilidad y seguridad pasiva, el stack tecnológico detectado, los problemas a resolver primero con horas y costo estimados, un roadmap y el histórico de cada sitio.

El objetivo comercial es que la agencia audite gratis a un prospecto y que el informe se convierta en su propuesta de venta.

> **Estado: en desarrollo.** Están hechas las etapas 1 a 5 (de 8): ya se pueden correr auditorías reales y ver el informe completo con prioridades, costos y roadmap. Ver [Estado del proyecto](#estado-del-proyecto).

La especificación completa está en [`SPEC.md`](SPEC.md) y las reglas para quien mantiene el código en [`CLAUDE.md`](CLAUDE.md).

---

## Principios

- **Auditoría solo pasiva:** se cargan páginas públicas como lo haría un navegador y se leen sus headers, `robots.txt`, `sitemap.xml` y el certificado TLS. Nada de pentesting, fuerza bruta, fuzzing, escaneo de puertos ni envío de formularios.
- **Protección contra SSRF:** `UrlGuard` (en PHP) y `netguard` (en el worker) bloquean `localhost`, IPs privadas o reservadas y esquemas que no sean `http`/`https`, también después de resolver el DNS y en cada redirección.
- **Mediciones deterministas:** los puntajes y los hallazgos salen de Lighthouse y de analizadores propios. La IA solo redacta y sugiere, y todo lo que propone queda marcado. La app funciona completa sin IA.
- **Configurable:** pesos, umbrales, límites y firmas de tecnologías están en `config/auditor.php`, `config/tech_signatures.php`, `.env` o la base. Nada está fijo en el código.

## Requisitos y versiones

| Componente | Versión | Nota |
|---|---|---|
| Windows + XAMPP | MariaDB 10.4 | MySQL tiene que estar encendido |
| PHP | 8.0 (el de XAMPP) | `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl` |
| Composer | 2.x | |
| Laravel / Sanctum | **9.x** / 3.x | la última compatible con PHP 8.0 |
| Node / npm | 20.11 / 10.x | |
| Angular / Angular Material | **17.3** | la última compatible con Node 20.11.0 |
| Playwright + Chromium | 1.65 | navegador del worker |
| Lighthouse | 12.8 | métricas de performance y accesibilidad |

## Estructura

```
auditor-web/
├── backend/    API Laravel (/api/v1), cola, analizadores y puntajes
├── frontend/   Angular 17 standalone + Angular Material
└── worker/     Node: Playwright + Lighthouse (audit.js) y PDF (pdf.js)
```

## Instalación

```bash
# 1) Base de datos (una sola vez). Con XAMPP encendido:
mysql -u root -e "CREATE DATABASE auditor_web CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 2) Backend
cd backend
composer install
cp .env.example .env          # en Windows: copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed

# 3) Worker de navegador
cd ../worker
npm install
npx playwright install chromium

# 4) Frontend
cd ../frontend
npm install
```

### Variables de entorno principales (`backend/.env`)

| Variable | Valor por defecto | Para qué |
|---|---|---|
| `APP_URL` | `http://localhost:8010` | URL de la API |
| `FRONTEND_URL` / `CORS_ALLOWED_ORIGINS` | `http://localhost:4300` | origen del frontend |
| `DB_DATABASE` | `auditor_web` | usuario `root` sin contraseña de XAMPP |
| `QUEUE_CONNECTION` | `database` | las auditorías corren en la cola |
| `AUDIT_ALLOW_PRIVATE_HOSTS` | `false` | permitir IPs privadas (**solo en desarrollo**) |
| `AUDIT_NODE_BINARY` | `node` | ejecutable de Node para el worker |
| `AUDIT_WORKER_TIMEOUT` / `AUDIT_NAV_TIMEOUT` | `180` / `60` | segundos máximos del worker y de la navegación |
| `AUDIT_RAW_RETENTION_DAYS` | `180` | días que se guardan el JSON crudo y las capturas |
| `AUDIT_DISK` | `local` | disco de archivos (`storage/app/audits/{id}/`) |
| `AI_DRIVER` | `auto` | `auto` usa `anthropic` si hay API key y `fake` si no |
| `ANTHROPIC_API_KEY` | vacío | **la carga cada usuario**, nunca en archivos versionados |
| `AI_MODEL` | vacío | ID del modelo de Claude (ver la documentación oficial de Anthropic; por ejemplo `claude-opus-5-5`) |
| `AI_EFFORT` | `medium` | esfuerzo de razonamiento del modelo (`low`, `medium`, `high`) |
| `AI_FALLBACKS` | `default` | si el modelo rechaza la tarea, la API la reintenta en el modelo que recomienda Anthropic (vacío para desactivar) |
| `AI_PRICE_INPUT_PER_MTOK` / `AI_PRICE_OUTPUT_PER_MTOK` | `4` / `20` | USD por millón de tokens, para estimar el costo (ajustar a la tarifa del modelo elegido) |

## Cómo se levanta

Cuatro procesos, cada uno en su terminal:

```bash
# API → http://localhost:8010
cd backend && php artisan serve --port=8010

# Cola (ejecuta las auditorías)
cd backend && php artisan queue:work --timeout=300

# Scheduler (marca como fallidas las auditorías trabadas y limpia archivos viejos)
cd backend && php artisan schedule:work

# Frontend → http://localhost:4300 (con proxy de /api a :8010)
cd frontend && npx ng serve --port=4300
```

Comandos útiles:

```bash
php artisan catalog:sync          # sincroniza el catálogo de tipos de hallazgo con la base
php artisan audits:fail-stale     # marca como fallidas las auditorías trabadas (cada 5 min)
php artisan audits:prune-raw      # borra datos crudos vencidos (diario, 03:30)
php artisan audits:recalculate    # recalcula prioridad, costos y roadmap (por ejemplo, después de actualizar)

# Prueba de humo del worker
cd worker
node audit.js --url=https://example.com --out=../backend/storage/app/audits/smoke
```

## Usuarios de demo (solo para uso local)

| Agencia | Email | Contraseña | Rol |
|---|---|---|---|
| Estudio Pixel | `owner@demo.test` | `password` | dueño/a |
| Estudio Pixel | `member@demo.test` | `password` | miembro |
| Agencia Ejemplo | `owner@ejemplo.test` | `password` | dueño/a (otra agencia, para probar el aislamiento) |

`php artisan migrate:fresh --seed` carga datos de demo sin abrir Chrome ni salir a internet (`DemoSeeder` y `DemoAuditsSeeder`):

- **Estudio Pixel:** 3 prospectos con su sitio y 7 auditorías completas en fechas distintas (2 o 3 por sitio, de hace dos meses a hoy), así el gráfico de evolución y la comparación tienen datos. Salen del fixture `database/demo/bad/` (un sitio con problemas) y pasan por el pipeline real —analizadores, puntajes, priorización, costos y el driver de IA `fake`—; cada auditoría posterior corrige algunos problemas (títulos, textos alternativos, encabezados, HTTPS, headers de seguridad), por eso el puntaje sube. Los chequeos de dominio (DNS, certificado, robots) se simulan.
- Una auditoría **fallida** (el sitio no respondió) y un **link público activo** con algunas visitas.
- **Agencia Ejemplo:** un sitio con su propia auditoría, que no se ve desde Estudio Pixel.

## Cómo funciona una auditoría

1. El usuario carga una URL (suelta o de un sitio guardado). `UrlGuard` la valida y se crea la auditoría en estado pendiente.
2. `RunAuditJob` corre en la cola y lanza el worker de Node (`NodeBrowserWorker` → `worker/audit.js`). El worker abre la página con Playwright, toma capturas de escritorio y celular, guarda el HTML y corre Lighthouse.
3. En paralelo, PHP trae `robots.txt`, `sitemap.xml`, la redirección a HTTPS y los datos del certificado TLS con un cliente HTTP seguro (`SafeHttpClient`).
4. Los analizadores (`Performance`, `Seo`, `Accessibility`, `Security` y `Tech`) generan hallazgos a partir del catálogo (53 tipos, en español) y `ScoreCalculator` calcula los puntajes por dimensión y el general, con pesos configurables.
5. **IA (opcional):** `AiService` analiza las capturas y el texto visible y suma sugerencias de experiencia de uso y contenido (ver "IA").
6. `ReportPlanner` prioriza los hallazgos, calcula los costos con la tarifa de la agencia y arma el roadmap semanal. Después la IA redacta el resumen ejecutivo y los textos del top 10, y puede proponer mover hasta 3 posiciones algún hallazgo.
7. El frontend muestra el progreso con polling y después el informe. Si una auditoría falla, se puede reintentar.

## Prioridad, costos y roadmap

- **Prioridad:** `(impacto × peso de la gravedad) / dificultad`, con pesos crítico 4, alto 3, medio 2 y bajo 1 (`config/auditor.php`). Solo entran al ranking los hallazgos abiertos o aceptados; los descartados quedan afuera. Los 5 primeros son "Resolvé esto primero" y los 10 primeros, la tabla principal.
- **Costo:** `horas × tarifa por hora` de la agencia, siempre como rango (mínimo – máximo).
- **Roadmap:** se recorren los hallazgos por prioridad y se llenan semanas hasta la capacidad semanal de la agencia (con las horas máximas). Hasta 8 semanas; lo que sobra va a "Más adelante".
- **Recálculo:** al editar o descartar un hallazgo se recalcula su auditoría. Al cambiar la tarifa o la capacidad se recalculan todas las auditorías de la agencia.
- **Configuración** (solo el responsable de la agencia): marca (logo, color y contacto) con vista previa del encabezado, moneda, tarifa, capacidad semanal, miembros del equipo y catálogo de hallazgos.

## IA

**Sin IA (por defecto):** sin `ANTHROPIC_API_KEY` y `AI_MODEL` se usa el driver `fake`. La app funciona completa: el resumen ejecutivo se arma con una plantilla (`config/auditor.php` → `ai.fake`) a partir de los puntajes y del top, los textos de los hallazgos son los del catálogo y no hay sugerencias de UX ni de contenido (esas dos dimensiones quedan fuera del puntaje general, que se renormaliza). El informe marca el resumen como "Automático".

**Con IA:** cargá en `backend/.env` tu `ANTHROPIC_API_KEY` y `AI_MODEL` (ID vigente según la documentación oficial de Anthropic) y dejá `AI_DRIVER=auto` (o `anthropic`). Reiniciá la cola (`php artisan queue:work`) para que tome la configuración. La API key nunca se escribe en archivos versionados ni en los logs.

El driver `anthropic` llama a la Messages API por HTTP con el cliente de Laravel (`AnthropicAiDriver`), pidiendo la respuesta restringida a un JSON Schema. Hay dos llamadas por auditoría:

| Llamada | Qué se envía | Qué devuelve |
|---|---|---|
| `visual` | capturas de escritorio y celular (JPEG, hasta 1280 px de ancho y 4000 de alto) y hasta 6000 caracteres del texto visible | hasta 6 hallazgos de UX y 4 de contenido (título, explicación, solución, impacto, dificultad, captura y zona) y puntajes de UX y contenido con su justificación |
| `report` | dominio, URL, puntajes y el top 10 (título, explicación, detalle técnico, impacto y dificultad) | resumen ejecutivo, redacción del top 10 y movimientos de prioridad |

No se envían datos de la agencia, del prospecto, horas ni costos. El texto del sitio va delimitado como datos, con la instrucción de ignorar cualquier instrucción que contenga.

**Validaciones:** cada respuesta se valida contra su esquema (`JsonSchemaValidator`) y con reglas propias: impacto y dificultad de 1 a 5, puntajes de 0 a 100, cantidades máximas, resumen de hasta 150 palabras y **sin números que no estén en los datos recibidos**, ids que estén en el top 10 y movimientos de hasta 3 posiciones dentro del top. Si no valida, se reintenta una vez; si vuelve a fallar se usa el resultado del driver `fake` y el error queda en `ai_meta.errors`. Las redacciones o movimientos sueltos que no cumplen se descartan y queda el valor original. La IA nunca cambia mediciones, horas ni costos.

**Cómo se ve:** las sugerencias tienen la marca "Sugerencia de IA" (con la captura y la zona donde se ven), los textos redactados "Redactado con IA", los movimientos de prioridad muestran una flecha con el motivo y el resumen indica si lo redactó la IA. Al pie del informe interno se ven el modelo, los tokens y el costo estimado. Si el equipo edita un hallazgo, deja de figurar como redactado con IA.

**Costo aproximado:** se registra por auditoría (`ai_tokens_in`, `ai_tokens_out`, `ai_cost` y el evento `AUDIT_COMPLETED`), contando también las llamadas fallidas. En las pruebas automáticas se usa un driver simulado, así que todavía no hay una medición con la API real. Estimación: unos 6.000 a 9.000 tokens de entrada y 5.000 a 10.000 de salida (incluye el razonamiento del modelo), es decir **entre US$ 0,15 y 0,25 por auditoría** con `claude-opus-5-5` a US$ 4 / 20 por millón de tokens. El valor real aparece al pie de cada informe.

## Panel

El menú **Panel** (`GET /api/v1/dashboard`, `DashboardService`) muestra:

- Auditorías del mes contra el límite del plan.
- Puntaje promedio y cuántos sitios están en rojo (0–49), ámbar (50–89) y verde (90–100).
- Los problemas más frecuentes (en cuántos sitios aparece cada uno).
- Los links públicos activos con sus visitas.
- El costo y los tokens de IA del mes.
- Las últimas auditorías.

El promedio, la distribución y los problemas frecuentes usan la **última auditoría completa de cada sitio**, que es la foto actual de la cartera. Los rangos de color y las cantidades a mostrar están en `config/auditor.php` (`dashboard`). Una agencia sin auditorías ve un estado vacío con el acceso a la primera.

## PDF, link público e histórico

- **PDF:** "Generar PDF" lo encola (`GenerateReportPdfJob`). `PdfRenderer` arma el HTML del informe con una plantilla Blade (`resources/views/reports/pdf.blade.php`), con las mismas secciones y el mismo orden que la vista web, las capturas y el logo embebidos, y `worker/pdf.js` lo convierte en A4 con la marca en el encabezado y el número de página al pie. El worker bloquea cualquier pedido que no sea `data:` o `file:`. La UI muestra "Generando PDF…" y habilita la descarga al terminar; si después se edita un hallazgo o la marca, avisa que conviene regenerarlo. Se registra `REPORT_PDF_GENERATED`.
- **Link público:** "Compartir link" crea un token aleatorio de 32 caracteres, con vencimiento opcional y la opción de mostrar u ocultar costos. La vista `/informe/{token}` es de solo lectura, sin menú ni sesión, con la marca de la agencia y el botón "Contactar a {agencia}". No incluye hallazgos descartados, estado de edición, uso de IA ni mensajes internos, y las capturas se sirven por el token sin exponer rutas. Se puede desactivar o generar un link nuevo (el anterior deja de funcionar); un link desactivado, vencido o inexistente responde "Este informe no está disponible". Cada visita suma a `view_count` y registra `REPORT_VIEWED`.
- **Histórico y comparación:** el detalle de cada sitio muestra el gráfico de evolución del puntaje general y por dimensión (Chart.js) y permite elegir dos auditorías completas para compararlas. El informe incluye la comparación con la auditoría anterior del mismo sitio: diferencia de puntajes y hallazgos resueltos, nuevos y persistentes (por `code`).

## Tests

```bash
cd backend && php artisan test        # PHPUnit, SQLite en memoria, sin red
cd backend && ./vendor/bin/pint --test
cd frontend && npx ng lint
```

Los tests **no acceden a internet**: usan fixtures de HTML y de la salida del worker (`tests/Fixtures/`) y dobles de prueba para el worker, el DNS y TLS (`tests/Support/`). Cubren la autenticación, el aislamiento entre agencias, `UrlGuard`, el flujo de auditoría, cada analizador, los puntajes, la priorización y la IA (driver `fake`, un driver simulado con respuestas inválidas, reintento y respaldo, y el driver `anthropic` con `Http::fake()`), el PDF (cola, descarga, escape del contenido y capturas embebidas), el link público (vencimiento, revocación, regeneración, visitas y datos ocultos), la comparación entre auditorías, el panel (métricas, aislamiento y agencia vacía) y el seed de demo completo.

## Arquitectura (resumen)

- **API** Laravel bajo `/api/v1`, Sanctum con tokens Bearer, Form Requests, Policies y *global scope* por agencia (`agency_id`, middleware `agency`). Los controladores son delgados y la lógica está en `app/Services` (`Audit/*`, `Analyzers/*`, `Security/*`, `Checks/*`, `Findings/FindingBuilder`, `Scoring/ScoreCalculator`).
- **Worker** Node sin estado: recibe la entrada por argumentos, devuelve la salida en archivos (`result.json`, `page.html`, `desktop.png`, `mobile.png`, `lighthouse.json`) y usa códigos de salida para distinguir los errores (2 navegación o DNS, 3 timeout, 4 bloqueado por seguridad).
- **Detección de tecnologías** con firmas propias (`config/tech_signatures.php`), sin depender de Wappalyzer.
- **Capturas** servidas por URL firmada y temporal, porque las etiquetas `<img>` no pueden mandar el token.
- **Frontend** Angular standalone con signals, Angular Material, servicios por recurso, interceptor de token y guards. Interfaz en español (es-AR). El contenido extraído de sitios de terceros siempre se muestra escapado.

## Estado del proyecto

| Etapa | Contenido | Estado |
|---|---|---|
| 1 | Entorno, estructura, worker y prueba de humo | ✅ |
| 2 | Base de datos, autenticación, roles y multi-agencia | ✅ |
| 3 | Sitios, prospectos, ejecución de auditorías, progreso y reintentos | ✅ |
| 4 | Analizadores, catálogo de hallazgos y puntajes | ✅ |
| 5 | Priorización, costos, roadmap, informe web y configuración de la agencia | ✅ |
| 6 | IA: drivers `fake` y `anthropic`, sugerencias marcadas como tales | ✅ |
| 7 | PDF white-label, link público e histórico con gráfico de evolución | ✅ |
| 8 | Dashboard, datos de demo, revisión final y cierre | ✅ |

### Pendientes conocidos

- Medir el costo real de la IA con una API key y ajustar la estimación de este README.
- El frontend no tiene tests unitarios propios todavía; está cubierto por ESLint, el build y los tests de la API.
- `php artisan tinker` falla en Windows si la carpeta del usuario tiene acentos (PsySH no puede crear su carpeta de configuración). No afecta a la app.

## Decisiones (diferencias con SPEC.md)

1. **Laravel 9 en lugar de la última versión:** el PHP de XAMPP es 8.0 y Laravel 10+ requiere PHP 8.1+. Conviene actualizar a PHP 8.2+ y migrar a Laravel 11/12.
2. **Angular 17 en lugar de la última versión:** el Node instalado es 20.11.0 y Angular 18+ pide 20.11.1 o superior.
3. **Puertos 8010 (API) y 4300 (frontend)** en lugar de 8000 y 4200, para poder levantarlo junto con otros proyectos locales.
4. **API con `php artisan serve`**, que es más simple que configurar Apache.
5. **Firmas de tecnologías propias** en lugar de una librería externa.
6. **Roadmap en orden estricto de prioridad:** un hallazgo nunca se adelanta a otro más importante para llenar una semana. Si un hallazgo solo supera la capacidad semanal, ocupa una semana entera.
7. **Desempates de prioridad:** a igual puntaje va primero el de mayor impacto, después el de menos horas y, por último, el más antiguo.
8. **Catálogo de hallazgos:** los cambios se aplican a las auditorías nuevas. Las ya hechas conservan sus valores y se ajustan desde cada informe.
9. **Cambio de tarifa o capacidad:** se recalculan en el momento todas las auditorías completas de la agencia (no en la cola).
10. **Límite mensual de auditorías:** no lo edita la agencia (es un límite del plan); se muestra en la configuración.
11. **Logo SVG:** se rechazan los SVG con scripts, manejadores de eventos o recursos externos, y el logo se sirve con una política de seguridad que impide ejecutar nada.
12. **Usuarios:** el responsable crea solo miembros. Desactivar a un miembro (o cambiarle la contraseña) cierra sus sesiones; eliminarlo es definitivo.
13. **Hallazgos descartados:** siguen visibles en la vista interna (tachados, con "Restaurar"); no entran al ranking, a los costos ni al roadmap.
14. **IA en dos llamadas en lugar de cuatro:** las tareas de resumen, redacción del top 10 y reordenamiento (1, 2 y 4 de la sección 6.5) van en una sola llamada, porque usan los mismos datos; la de capturas (3) va aparte. Cada una tiene su esquema, su validación y su respaldo.
15. **Orden de la IA:** primero se analizan las capturas (sus sugerencias entran al ranking como cualquier hallazgo), después se prioriza y recién ahí la IA redacta el top 10 y propone movimientos. Los movimientos se guardan en `ai_meta.reorder` y `RankAdjuster` los vuelve a aplicar en cada recálculo; si un hallazgo ya no está en el top (por ejemplo, porque se descartó), el movimiento se ignora.
16. **Driver `fake` sin sugerencias de UX ni contenido:** inventarlas sin mirar el sitio sería engañoso, así que sin IA esas dimensiones quedan fuera del puntaje general.
17. **Números en los textos de la IA:** se rechaza cualquier número del resumen que no esté en los datos enviados (y en las redacciones, en los datos de ese hallazgo).
18. **Uso de IA en `usage_events`:** se guarda dentro del evento `AUDIT_COMPLETED` (driver, tokens y costo), sin un tipo de evento nuevo.
19. **Márgenes del PDF:** 15 mm a los costados y un poco más arriba y abajo (20 y 18 mm) para que el encabezado con la marca y el número de página no se superpongan con el contenido.
20. **Comparación sin sugerencias de IA:** las sugerencias de UX y contenido no entran en resueltos, nuevos y persistentes, porque su código es genérico y su texto cambia en cada análisis. Tampoco entran los hallazgos descartados.
21. **"Mostrar costos" se guarda por informe** y se aplica tanto al link público como al PDF, para que lo que ve el prospecto sea siempre lo mismo.
22. **Compartir y generar el PDF** lo pueden hacer el responsable y los miembros (es trabajo diario, como auditar).
23. **El link se mantiene al reactivarlo:** desactivar y volver a activar conserva el mismo token; para invalidar un link ya enviado está "Generar link nuevo".
24. **Métricas del panel sobre la última auditoría de cada sitio:** el SPEC no fija la base del promedio y los problemas frecuentes; promediar todas las auditorías mezclaría versiones viejas de un mismo sitio. El uso del mes y el costo de IA sí cuentan todas las auditorías del mes.
25. **Auditorías de demo sin navegador:** el seed procesa el fixture con el pipeline real y la IA `fake` (aunque haya una API key cargada) en lugar de auditar sitios reales, para que `migrate:fresh --seed` funcione sin red y siempre dé lo mismo.
