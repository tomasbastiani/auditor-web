# Auditor Web

Herramienta para **agencias digitales y equipos de desarrollo**: se carga la URL del sitio de un cliente o prospecto y en unos minutos se obtiene un informe de tipo consultoría, con la marca de la agencia. Incluye puntajes de performance, SEO, accesibilidad y seguridad pasiva, el stack tecnológico detectado, los problemas a resolver primero con horas y costo estimados, un roadmap y el histórico de cada sitio.

El objetivo comercial es que la agencia audite gratis a un prospecto y que el informe se convierta en su propuesta de venta.

> **Estado: en desarrollo.** Están hechas las etapas 1 a 5 (de 8): ya se pueden correr auditorías reales y ver el informe completo con prioridades, costos y roadmap. Ver [Estado del proyecto](#estado-del-proyecto).

La especificación completa está en [`SPEC.md`](SPEC.md) y las reglas para quien mantiene el código en [`CLAUDE.md`](CLAUDE.md).

---

## Principios

- **Auditoría solo pasiva:** se cargan páginas públicas como lo haría un navegador y se leen sus headers, `robots.txt`, `sitemap.xml` y el certificado TLS. Nada de pentesting, fuerza bruta, fuzzing, escaneo de puertos ni envío de formularios.
- **Protección contra SSRF:** `UrlGuard` (en PHP) y `netguard` (en el worker) bloquean `localhost`, IPs privadas o reservadas y esquemas que no sean `http`/`https`, también después de resolver el DNS y en cada redirección.
- **Mediciones deterministas:** los puntajes y los hallazgos salen de Lighthouse y de analizadores propios. La IA (etapa 6) solo va a redactar y sugerir. La app funciona completa sin IA.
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
| `AI_MODEL` | vacío | ID del modelo de Claude (ver la documentación oficial de Anthropic) |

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

El seed carga prospectos y sitios ficticios, y una auditoría de ejemplo de un sitio con problemas (`database/demo/bad/`).

## Cómo funciona una auditoría

1. El usuario carga una URL (suelta o de un sitio guardado). `UrlGuard` la valida y se crea la auditoría en estado pendiente.
2. `RunAuditJob` corre en la cola y lanza el worker de Node (`NodeBrowserWorker` → `worker/audit.js`). El worker abre la página con Playwright, toma capturas de escritorio y celular, guarda el HTML y corre Lighthouse.
3. En paralelo, PHP trae `robots.txt`, `sitemap.xml`, la redirección a HTTPS y los datos del certificado TLS con un cliente HTTP seguro (`SafeHttpClient`).
4. Los analizadores (`Performance`, `Seo`, `Accessibility`, `Security` y `Tech`) generan hallazgos a partir del catálogo (53 tipos, en español) y `ScoreCalculator` calcula los puntajes por dimensión y el general, con pesos configurables.
5. `ReportPlanner` prioriza los hallazgos, calcula los costos con la tarifa de la agencia y arma el roadmap semanal.
6. El frontend muestra el progreso con polling y después el informe. Si una auditoría falla, se puede reintentar.

## Prioridad, costos y roadmap

- **Prioridad:** `(impacto × peso de la gravedad) / dificultad`, con pesos crítico 4, alto 3, medio 2 y bajo 1 (`config/auditor.php`). Solo entran al ranking los hallazgos abiertos o aceptados; los descartados quedan afuera. Los 5 primeros son "Resolvé esto primero" y los 10 primeros, la tabla principal.
- **Costo:** `horas × tarifa por hora` de la agencia, siempre como rango (mínimo – máximo).
- **Roadmap:** se recorren los hallazgos por prioridad y se llenan semanas hasta la capacidad semanal de la agencia (con las horas máximas). Hasta 8 semanas; lo que sobra va a "Más adelante".
- **Recálculo:** al editar o descartar un hallazgo se recalcula su auditoría. Al cambiar la tarifa o la capacidad se recalculan todas las auditorías de la agencia.
- **Configuración** (solo el responsable de la agencia): marca (logo, color y contacto) con vista previa del encabezado, moneda, tarifa, capacidad semanal, miembros del equipo y catálogo de hallazgos.

## Tests

```bash
cd backend && php artisan test        # PHPUnit, SQLite en memoria, sin red
cd backend && ./vendor/bin/pint --test
cd frontend && npx ng lint
```

Los tests **no acceden a internet**: usan fixtures de HTML y de la salida del worker (`tests/Fixtures/`) y dobles de prueba para el worker, el DNS y TLS (`tests/Support/`). Cubren la autenticación, el aislamiento entre agencias, `UrlGuard`, el flujo de auditoría, cada analizador y los puntajes.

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
| 6 | IA: drivers `fake` y `anthropic`, sugerencias marcadas como tales | ⏳ |
| 7 | PDF white-label, link público e histórico con gráfico de evolución | ⏳ |
| 8 | Dashboard, revisión final y cierre | ⏳ |

### Pendientes conocidos

- Etapas 6 a 8. Hasta entonces el informe no tiene resumen ejecutivo (etapa 6, IA), ni PDF, link público y comparación con la auditoría anterior (etapa 7), y el menú "Panel" todavía no lleva a ninguna pantalla (etapa 8).
- El seed todavía no carga auditorías de demo: hay que correr una real.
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
