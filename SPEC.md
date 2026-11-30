# Auditor Web — Especificación para construir el MVP

> **Para el agente que construye la app.** Este documento es la fuente de verdad. Leelo completo antes de empezar.
> Contexto de producto (opcional): `../fichas/03-auditor-de-sitios-web.md` y `../fichas/00-plataforma-base-propia.md`.

---

## 0. Reglas que no se negocian

1. **No se usa Thalamus Core, el SDK de Thalamus ni ningún servicio de Thalamus.** No hay integraciones con ellos, ni MCP `thalamus-docs`, ni `doc.thalamus.global`. Si algún documento del brainstorm (`contexto-brainstorm-thalamus.md`, `arquitectura-final-*.md`, `profundizacion-*.md`) dice lo contrario, **no aplica**: no lo uses como guía. Todo se desarrolla nativamente con el stack de este documento.
2. **Auditoría solo pasiva.** Se cargan páginas públicas como lo haría un navegador, y se leen sus headers, `robots.txt` y `sitemap.xml`. **Nada de pentesting, fuerza bruta, fuzzing, escaneo de puertos ni envío de formularios.**
3. **Protección contra SSRF obligatoria:** no se puede auditar `localhost`, IPs privadas o reservadas, ni esquemas que no sean `http`/`https` (detalle en 6.1).
4. **La IA no inventa mediciones ni hace cuentas de plata.** Las mediciones salen de herramientas y código determinista. Los costos se calculan con las tarifas de la agencia. La IA solo redacta, explica, prioriza dentro de lo medido y aporta observaciones de UX y contenido, siempre marcadas como "sugerencia".
5. **La app tiene que funcionar completa sin IA.** Sin API key configurada, se usa un driver de IA falso (`fake`) y el informe sale igual, con textos generados por reglas.
6. **Los tests no acceden a internet.** Se usan fixtures de HTML y headers, `Http::fake()` y un worker simulado.
7. **Trabajá en el entorno local** (XAMPP en Windows) y en la carpeta de la sección 2. No toques nada fuera de esa carpeta, salvo crear la base de datos nueva.
8. **Construí la app completa siguiendo las etapas de la sección 11** sin pedir confirmación entre etapas. Hacé un commit de git al terminar cada una. Pará y preguntá solo si estás bloqueado (MySQL apagado, PHP o Node incompatibles, no se puede descargar Chromium).
9. No hardcodees tarifas, pesos, umbrales, límites ni el nombre del modelo de IA: ponelos en configuración, `.env` o la base.

## 1. Qué es la app

Una herramienta para **agencias digitales y equipos de desarrollo**. Se carga la URL del sitio de un cliente o prospecto y en unos minutos se obtiene un **informe de tipo consultoría, con la marca de la agencia**:

- Puntajes por dimensión: performance, SEO, accesibilidad, seguridad (pasiva) y, con IA, UX y contenido.
- Stack tecnológico y herramientas de marketing detectadas.
- **Los 5 problemas a resolver primero** y un top 10 con impacto, dificultad, horas estimadas y **rango de costo calculado con las tarifas de la agencia**.
- **Roadmap semanal** sugerido.
- Histórico: cada sitio guarda sus auditorías y se ve la evolución ("marzo 64 → junio 81").
- Informe web, **PDF white-label** y **link público para compartir** con el prospecto.

El objetivo comercial: la agencia audita gratis a un prospecto, y el informe se convierte en su propuesta de venta.

## 2. Entorno y estructura

| Ítem | Valor |
|---|---|
| Sistema | Windows + XAMPP (Apache + MySQL/MariaDB). El usuario enciende XAMPP si hace falta. |
| Carpeta raíz | `C:\xampp\htdocs\auditor-web\` (si XAMPP está en otra ruta, usá su `htdocs`) |
| Backend | `auditor-web\backend\` (Laravel) |
| Frontend | `auditor-web\frontend\` (Angular) |
| Worker de navegador | `auditor-web\worker\` (Node: Playwright + Lighthouse) |
| Base de datos | **Nueva**: `auditor_web`, `utf8mb4` / `utf8mb4_unicode_ci`. Usuario por defecto de XAMPP (`root`, sin contraseña) salvo que el usuario indique otro. Sin tocar otras bases. |
| Base de tests | SQLite en memoria si `pdo_sqlite` está habilitado; si no, `auditor_web_test` en MySQL. |
| Archivos | `storage/app/audits/{audit_id}/` (capturas, JSON crudo, PDF). Disco configurable (`local` ahora, S3 a futuro). |
| Git | Repositorio en la carpeta raíz, con `.gitignore` adecuado (`vendor`, `node_modules`, `.env`, `storage/app/audits`, navegadores de Playwright, etc.). |

**Cómo se ejecuta en local:**
- API: `php artisan serve` → `http://localhost:8000` (o Apache desde `backend/public`; elegí la opción más simple y documentala).
- Frontend: `ng serve` → `http://localhost:4200`, con proxy `/api` → API.
- Cola: driver `database`; `php artisan queue:work --timeout=300`.
- Scheduler: `php artisan schedule:work` (limpieza y límites mensuales).

### Versiones
- **Laravel:** la última versión estable. **Antes de instalar, verificá `php -v`**: si el PHP de XAMPP no cumple el mínimo, usá la última versión de Laravel compatible y anotalo en el README (o avisá si conviene actualizar PHP).
- **Angular, Playwright y Lighthouse:** las últimas estables compatibles con el Node instalado (`node -v`). Si Node no alcanza, avisá.
- Verificá que Composer, npm y la extensión `gd` o `imagick` de PHP estén disponibles (sirven para redimensionar capturas). Si falta, redimensioná las capturas desde el worker.

## 3. Arquitectura

```
Angular (panel de la agencia + informe público)
   ↓ HTTP /api/v1
Laravel API
   ├─ Controllers / Form Requests / Policies
   ├─ RunAuditJob (cola)
   │     1. UrlGuard (SSRF) → normaliza y valida la URL
   │     2. BrowserWorker (interfaz) → NodeBrowserWorker ejecuta:
   │          node worker/audit.js --url=... --out=storage/app/audits/{id}
   │          · Playwright: render con JS, HTML final, headers, cookies,
   │            capturas desktop (1366px) y mobile (390px), recursos cargados
   │          · Lighthouse (mismo Chromium de Playwright): JSON completo,
   │            categorías performance / seo / accessibility / best-practices
   │          · Escribe result.json + PNGs y termina con código 0, o ≠ 0 con error
   │     3. Fetchers PHP: robots.txt, sitemap.xml, certificado TLS, redirect http→https
   │     4. Analyzers (deterministas) → findings + puntajes
   │     5. Prioritizer + CostEstimator + RoadmapBuilder (deterministas)
   │     6. AiService (interfaz: FakeAiDriver | AnthropicAiDriver)
   │          · resumen ejecutivo, redacción en lenguaje de negocio,
   │            UX y contenido sobre capturas, reordenamiento acotado del top
   │     7. Guarda todo → status = completed
   ├─ ReportService → informe web (JSON) + PDF (HTML de informe → worker/pdf.js con Playwright page.pdf())
   └─ UsageService → usage_events + límites por agencia
MySQL
```

**Decisiones:**
- El worker de Node se ejecuta **por proceso** desde Laravel (`Symfony\Component\Process\Process`), con timeout configurable (por defecto 180 s). No hace falta levantar un servidor Node aparte.
- Lighthouse usa el Chromium que instala Playwright (`npx playwright install chromium`): el worker obtiene la ruta del ejecutable y se la pasa a `chrome-launcher`. Verificalo en la etapa 1.
- `BrowserWorker` y `AiService` son **interfaces** con implementaciones intercambiables, para poder testear sin red ni navegador.
- MVP: se audita **una página** (la URL ingresada, normalmente la home) más los chequeos de todo el dominio (robots, sitemap, TLS, redirect).

## 4. Roles, multi-agencia y autorización

- **Multi-agencia:** una sola base; columna `agency_id` en todas las tablas de negocio y un **global scope** que filtra por la agencia del usuario logueado. Ningún usuario puede ver datos de otra agencia (con test).
- Autenticación: **Laravel Sanctum con tokens Bearer**.

| Rol | Qué puede hacer |
|---|---|
| `owner` | Todo en su agencia: marca, tarifas, usuarios, catálogo de hallazgos, sitios, auditorías, informes |
| `member` | Sitios, prospectos, auditorías, edición de hallazgos, informes y links públicos; no gestiona usuarios, tarifas ni marca |
| Público | Solo el informe compartido por link con token, de solo lectura |

## 5. Modelo de datos

Todas las tablas tienen `id`, `created_at` y `updated_at`. Usar foreign keys con índices.

**agencies**
- `name`, `slug` (único), `timezone` (por defecto `America/Argentina/Buenos_Aires`)
- `logo_path` (nullable), `primary_color` (por defecto `#1E40AF`), `contact_email`, `contact_phone`, `website` (nullables)
- `currency` (por defecto `USD`), `hourly_rate` (decimal, por defecto `30.00`)
- `weekly_capacity_hours` (por defecto **10**; se usa para el roadmap)
- `monthly_audit_limit` (por defecto **50**)

**users**: `agency_id`, `name`, `email` (único), `password`, `role` (`owner` | `member`), `is_active`

**prospects** (mini-CRM): `agency_id`, `name`, `company`, `email`, `phone` (nullables), `notes` (text, nullable), `status` (`lead` | `contacted` | `proposal_sent` | `won` | `lost`)

**sites**: `agency_id`, `prospect_id` (nullable), `domain` (normalizado: minúsculas, sin `www.`, sin barra final; **único por agencia**), `start_url`, `label` (nullable)

**audits**
- `agency_id`, `site_id`, `requested_by` (user_id), `url`
- `status`: `queued` | `running` | `completed` | `failed`; `progress_step` (texto corto para la UI); `error_message` (nullable)
- `started_at`, `finished_at`, `duration_ms`
- `scores` (JSON: `{overall, performance, seo, accessibility, security, ux?, content?}`)
- `tech_stack` (JSON: lista de `{name, category, confidence, evidence}`)
- `executive_summary` (text, nullable)
- `ai_driver` (`fake` | `anthropic`), `ai_tokens_in`, `ai_tokens_out` (nullables)
- `raw_path` (ruta a `result.json` y al JSON de Lighthouse)

**audit_screenshots**: `audit_id`, `device` (`desktop` | `mobile`), `path`, `width`, `height`

**finding_types** (catálogo editable por agencia; seed por defecto, ver 6.3)
- `agency_id`, `code` (por ejemplo `seo.missing_meta_description`; único por agencia), `dimension`
- `default_title`, `default_business_explanation`, `default_fix`
- `impact` (1–5), `effort` (1–5), `hours_min`, `hours_max`, `is_active`

**findings**
- `audit_id`, `finding_type_id` (nullable para hallazgos de IA), `dimension`, `code`
- `title`, `business_explanation`, `technical_detail`, `fix_suggestion`
- `severity` (`critical` | `high` | `medium` | `low`), `impact` (1–5), `effort` (1–5)
- `hours_min`, `hours_max`; `cost_min`, `cost_max` (calculados), `priority_score` (decimal), `priority_rank` (nullable)
- `source` (`rule` | `lighthouse` | `ai`), `is_suggestion` (bool, `true` si viene de la IA)
- `evidence` (JSON: valores medidos, selectores, URLs, fragmentos, referencia a captura)
- `status` (`open` | `accepted` | `dismissed`), `edited_by` (nullable)

**roadmap_items**: `audit_id`, `week_number`, `finding_id`, `sort_order`

**reports**: `audit_id`, `pdf_path` (nullable), `pdf_generated_at`, `share_token` (32 caracteres aleatorios, único, nullable), `share_enabled` (bool), `share_expires_at` (nullable), `view_count`

**usage_events**: `agency_id`, `user_id` (nullable), `type` (`AUDIT_REQUESTED`, `AUDIT_COMPLETED`, `AUDIT_FAILED`, `REPORT_PDF_GENERATED`, `REPORT_SHARED`, `REPORT_VIEWED`), `payload` (JSON, incluye tokens y costo de IA cuando aplica)

Además, las tablas estándar de Laravel: `personal_access_tokens`, `jobs`, `failed_jobs` y `cache`.

## 6. Reglas de negocio y análisis

### 6.1 Validación de URL (UrlGuard), con tests
- Solo `http`/`https`; si no tiene esquema, se agrega `https://`.
- Se resuelve el DNS y se **rechaza** si alguna IP es loopback, privada (10/8, 172.16/12, 192.168/16), link-local (169.254/16), CGNAT (100.64/10), multicast, reservada, `0.0.0.0`, `::1`, `fc00::/7` o `fe80::/10`.
- Se rechazan puertos distintos de 80 y 443.
- La validación se repite **en cada redirect** (máximo 5).
- `.env`: `AUDIT_ALLOW_PRIVATE_HOSTS=false`. Solo en desarrollo, con `true`, se permite `localhost`.
- User-Agent identificable: `AuditorWebBot/1.0 (+{APP_URL})`.
- Límites: HTML máximo 5 MB, timeout total configurable, 1 auditoría a la vez por worker de cola.

### 6.2 Analizadores deterministas
Cada analizador recibe el resultado del worker y los fetchers, y devuelve hallazgos y un puntaje 0–100 para su dimensión.

**Performance** (fuente: Lighthouse)
- Puntaje = categoría performance de Lighthouse (mobile).
- Hallazgos desde las *opportunities* y *diagnostics* con ahorro relevante: imágenes sin optimizar o sin formato moderno, JS o CSS sin usar, recursos que bloquean el render, falta de caché, LCP > 2,5 s, CLS > 0,1, TBT > 200 ms, payload total grande.

**SEO** (fuente: Lighthouse SEO + analizador propio sobre el HTML renderizado)
- `<title>` ausente, o con menos de 10 o más de 60 caracteres.
- Meta description ausente, o con menos de 50 o más de 160 caracteres.
- Cantidad de `<h1>` ≠ 1; jerarquía de encabezados salteada.
- Imágenes sin `alt` (cantidad y ejemplos).
- `canonical` ausente o apuntando a otro dominio.
- `robots.txt` ausente o bloqueando todo; `sitemap.xml` ausente (también se busca en robots).
- `<html lang>` ausente.
- Open Graph (`og:title`, `og:description`, `og:image`) y Twitter Card ausentes.
- Datos estructurados (JSON-LD) ausentes.
- `noindex` presente en la home.
- Puntaje: promedio ponderado entre Lighthouse SEO y los chequeos propios (pesos en configuración).

**Accesibilidad** (fuente: Lighthouse accessibility, que usa axe)
- Puntaje = categoría de Lighthouse.
- Hallazgos de las auditorías fallidas: contraste, labels de formularios, nombres accesibles de botones y links, alt, `lang`, orden de foco y ARIA inválido. Agrupar por tipo, con cantidad de elementos afectados y ejemplos de selectores.

**Seguridad pasiva** (fuente: headers, TLS y cookies)
- HTTPS disponible y redirect de http a https.
- Certificado válido; días para vencer (< 30 = hallazgo).
- Headers: `Strict-Transport-Security`, `Content-Security-Policy`, `X-Frame-Options` o `frame-ancestors`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`.
- Cookies sin `Secure`, `HttpOnly` o `SameSite`.
- Contenido mixto (recursos http en página https).
- Exposición de versión del servidor (`Server`, `X-Powered-By` con número de versión).
- Puntaje: 100 menos penalizaciones por chequeo (pesos en configuración).

**Tecnologías y marketing** (sin puntaje; solo información y algunos hallazgos)
- Detección por firmas propias en `config/tech_signatures.php` (o JSON), extensible, con categoría, patrones (HTML, scripts, headers, cookies, meta generator) y nivel de confianza. Mínimo: WordPress, Laravel (cookies `laravel_session`/`XSRF-TOKEN`), Angular (`ng-version`), React, Vue, Next.js, Nuxt, Bootstrap, Tailwind, jQuery, Shopify, Wix, Cloudflare, Nginx, Apache, LiteSpeed.
- Marketing: GA4/gtag, Google Tag Manager, Meta Pixel, LinkedIn Insight, Hotjar, Microsoft Clarity.
- Hallazgos: "no se detectó analítica" (impacto en marketing) y "jQuery con versión vieja" si se detecta la versión.
- **No uses Wappalyzer ni sus firmas**, por licencia.

**Puntaje general:** promedio ponderado de las dimensiones con puntaje, con pesos en configuración. Por defecto: performance 25, SEO 25, accesibilidad 20, seguridad 15, UX 10 y contenido 5. Si UX y contenido no tienen puntaje (sin IA), se renormaliza con las restantes.

### 6.3 Catálogo de tipos de hallazgo (seed)
Cada tipo de hallazgo que generan los analizadores existe en `finding_types` con `impact`, `effort`, `hours_min` y `hours_max` por defecto, más títulos y explicaciones **en lenguaje de negocio, en español**. Ejemplo:

| code | Título | impact | effort | horas |
|---|---|---|---|---|
| `seo.missing_meta_description` | Google no tiene una descripción de tu página para mostrar | 4 | 1 | 0,5–1 |
| `perf.unoptimized_images` | Las imágenes hacen que tu sitio cargue lento en celulares | 5 | 2 | 3–8 |
| `security.missing_hsts` | El sitio no obliga a usar conexión segura | 3 | 1 | 0,5–1 |
| `a11y.color_contrast` | Algunos textos son difíciles de leer | 3 | 2 | 2–6 |
| `marketing.no_analytics` | No estás midiendo cuántas visitas tenés ni de dónde vienen | 4 | 1 | 1–2 |

Armá el seed completo para todos los códigos que generen los analizadores. Cada agencia nueva recibe una copia que puede editar.

### 6.4 Priorización, costeo y roadmap (deterministas)
- `priority_score = (impact × severity_weight) / effort`, con `severity_weight`: critical 4, high 3, medium 2, low 1 (configurable). Empates: mayor impacto primero.
- `priority_rank` 1..N sobre los hallazgos `open` y `accepted` (los `dismissed` quedan afuera).
- **Top 5** = "resolvé esto primero"; **top 10** = tabla principal del informe.
- Costo: `cost_min = hours_min × hourly_rate` y `cost_max = hours_max × hourly_rate`, en la moneda de la agencia. Se muestra siempre como **rango**, y se recalcula si la agencia edita horas o tarifa.
- Roadmap: se recorren los hallazgos por `priority_rank` y se llenan semanas hasta `weekly_capacity_hours` (usando `hours_max`). Máximo 8 semanas; lo que sobra va a "Más adelante".
- La agencia puede **editar** cada hallazgo (título, explicación, horas, estado) y **descartarlo**. Al editar, se recalculan el ranking, los costos y el roadmap.

### 6.5 IA (AiService)
- Interfaz `AiService` con dos drivers:
  - `fake` (por defecto si no hay API key): devuelve resultados deterministas armados con plantillas del catálogo.
  - `anthropic`: API de Claude por HTTP con el cliente `Http` de Laravel. Variables: `ANTHROPIC_API_KEY` y `AI_MODEL`. **El ID del modelo se configura en `.env`; consultá la documentación oficial de Anthropic para elegir uno vigente y no lo hardcodees.** La API key la carga el usuario en `.env`: no la pidas por chat ni la escribas en ningún archivo versionado.
- Tareas de la IA, cada una con una **respuesta JSON validada contra un esquema** (si no valida: un reintento, y si vuelve a fallar se usa el resultado del driver `fake` y se registra el error):
  1. **Resumen ejecutivo** (máximo 150 palabras) a partir de los puntajes y el top 10. No puede mencionar números que no estén en los datos recibidos.
  2. **Redacción en lenguaje de negocio** de los hallazgos del top 10, citando su `id`. No cambia mediciones ni horas.
  3. **UX y contenido sobre las capturas** desktop y mobile (redimensionadas a un máximo de 1280 px de ancho, en JPEG) y el texto visible de la página: hasta 6 hallazgos de UX y 4 de contenido, cada uno con `title`, `explanation`, `fix`, `impact` y `effort` (1–5), referencia a la captura y la zona aproximada. Se guardan con `source = ai` e `is_suggestion = true`, y se usa el catálogo genérico `ux.ai_suggestion` o `content.ai_suggestion` para las horas por defecto. Además, puntaje de UX y de contenido de 0 a 100 con una justificación breve.
  4. **Reordenamiento acotado:** la IA puede proponer subir o bajar hasta 3 posiciones un hallazgo del top 10, con justificación; el sistema aplica solo movimientos válidos.
- Se registran los tokens y el costo estimado (precios por millón de tokens en configuración) en la auditoría y en `usage_events`.

### 6.6 Límites y estados
- Si una agencia supera `monthly_audit_limit` en el mes calendario, la nueva auditoría se rechaza con un mensaje claro.
- Si la auditoría falla (timeout, DNS, sitio caído, bloqueo), queda `failed` con un mensaje entendible ("El sitio no respondió en 60 segundos") y se puede reintentar.
- Una auditoría `running` que lleve más de 10 minutos se marca `failed` (tarea programada).
- Limpieza: tarea programada que borra el JSON crudo de las auditorías de más de 180 días (configurable), conservando los hallazgos y puntajes.

### 6.7 Histórico y comparación
- Por sitio: lista de auditorías con un gráfico de evolución del puntaje general y por dimensión.
- Comparar dos auditorías del mismo sitio: diferencia de puntajes y hallazgos **resueltos** (estaban y ya no), **nuevos** y **persistentes** (comparando por `code`).

### 6.8 Informe compartible
- El usuario activa "Compartir" y se genera `share_token` (con vencimiento opcional). La URL pública es `{FRONTEND_URL}/informe/{share_token}`.
- La vista pública es de solo lectura, con la marca de la agencia, sin datos internos (notas, hallazgos descartados ni costos si la agencia desactiva "mostrar costos").
- Se puede revocar (desactivar o regenerar). Un token revocado o vencido devuelve 404.
- Cada visita registra `REPORT_VIEWED` y suma a `view_count`.

### 6.9 Aviso legal en el informe
Pie del informe: "Auditoría automatizada y pasiva de la página indicada, realizada el {fecha}. Los puntajes y estimaciones son orientativos y no reemplazan una revisión profesional completa."

## 7. API (`/api/v1`)

Respuestas JSON; errores de validación en el formato estándar 422 de Laravel; listados paginados (`?page=`, `?per_page=`, máximo 100).

### Autenticación
| Método | Ruta | Descripción |
|---|---|---|
| POST | `/auth/register` | Crea agencia + usuario `owner` + copia del catálogo de hallazgos |
| POST | `/auth/login` · `/auth/logout` | Token Bearer |
| GET | `/auth/me` | Usuario, rol y agencia |

### Agencia (`owner`)
| Método | Ruta | Descripción |
|---|---|---|
| GET/PUT | `/agency` | Datos, marca (subida del logo PNG/JPG/SVG ≤ 1 MB), color, contacto, moneda, tarifa, capacidad semanal |
| CRUD | `/users` | Usuarios `member` |
| GET/PUT | `/finding-types`, `/finding-types/{id}` | Editar impacto, esfuerzo, horas y textos del catálogo |

### Trabajo diario (`owner` y `member`)
| Método | Ruta | Descripción |
|---|---|---|
| CRUD | `/prospects` | Mini-CRM |
| CRUD | `/sites` | Sitios; `GET /sites/{id}` incluye el historial resumido |
| POST | `/sites/{id}/audits` | Encola una auditoría (aplica límites y UrlGuard) |
| POST | `/audits` | Atajo: body `{url, prospect_id?}` crea o reutiliza el sitio y encola |
| GET | `/audits` | Filtros: `site_id`, `status`, `from`, `to` |
| GET | `/audits/{id}` | Estado y progreso (para polling) o resultado completo |
| POST | `/audits/{id}/retry` | Reintenta una auditoría fallida |
| GET | `/audits/{id}/compare/{otherId}` | Comparación (6.7) |
| PATCH | `/findings/{id}` | Editar título, explicación, horas y estado; recalcula |
| POST | `/audits/{id}/report/pdf` | Genera o regenera el PDF (en cola) |
| GET | `/audits/{id}/report/pdf` | Descarga el PDF |
| POST/DELETE | `/audits/{id}/share` | Activa o revoca el link público; body `{expires_at?, show_costs?}` |
| GET | `/dashboard` | Métricas (8.5) |

### Público
| Método | Ruta | Descripción |
|---|---|---|
| GET | `/public/reports/{share_token}` | Informe de solo lectura |
| GET | `/public/reports/{share_token}/screenshots/{device}` | Captura (sirve el archivo sin exponer la ruta) |

## 8. Pantallas (Angular)

Angular con componentes standalone, signals, **Angular Material**, interfaz en español (es-AR) y responsive. Gráficos con una librería liviana (por ejemplo `ng2-charts`/Chart.js o ngx-charts).

### 8.1 Autenticación
Login, registro de agencia y logout. Si el token vence, vuelve al login.

### 8.2 Nueva auditoría (pantalla principal)
- Un input grande "Pegá la URL del sitio" y, opcionalmente, la selección de un prospecto. Botón "Auditar".
- Al encolar, pasa a una **pantalla de progreso** que consulta el estado cada 3 segundos y muestra los pasos: "Abriendo el sitio" → "Midiendo velocidad" → "Revisando SEO y seguridad" → "Analizando diseño con IA" → "Armando el informe". Muestra las capturas apenas estén disponibles.
- Si falla, muestra el mensaje entendible y un botón "Reintentar".

### 8.3 Informe (vista interna)
Orden de secciones (es el mismo para el PDF y el link público):
1. Encabezado con la marca de la agencia, el dominio, la fecha y las capturas desktop y mobile.
2. **Puntaje general** grande y puntajes por dimensión con colores (0–49 rojo, 50–89 ámbar, 90–100 verde).
3. **Resumen ejecutivo.**
4. **"Resolvé esto primero":** top 5 en tarjetas (título, explicación de negocio, impacto, dificultad, horas, rango de costo).
5. **Top 10** en tabla.
6. **Roadmap** por semanas.
7. **Detalle por dimensión** (hallazgos agrupados, con detalle técnico desplegable y evidencia).
8. **Tecnologías y marketing detectados.**
9. Comparación con la auditoría anterior, si existe.
10. Aviso legal.

En la vista interna, además: editar o descartar hallazgos, con recálculo inmediato; marca visible "Sugerencia de IA" en los hallazgos de IA; botones "Descargar PDF", "Compartir link" (con opciones de vencimiento y de mostrar costos) y "Volver a auditar".

### 8.4 Sitios y prospectos
- **Sitios:** lista con último puntaje, fecha de la última auditoría y tendencia (↑↓). El detalle muestra el gráfico de evolución, la lista de auditorías y la acción "comparar dos".
- **Prospectos:** ABM con estado comercial y sitios asociados.

### 8.5 Dashboard
Auditorías del mes (uso vs. límite), promedio de puntaje general, distribución por rango, los 5 problemas más frecuentes entre todos los sitios, links compartidos y sus visitas, y costo de IA del mes.

### 8.6 Configuración (`owner`)
Marca (logo, color, contacto) con vista previa del encabezado del informe, moneda y tarifa por hora, capacidad semanal, usuarios y catálogo de hallazgos editable.

### 8.7 Informe público (`/informe/:token`)
La misma vista del informe sin controles de edición, con la marca de la agencia y un botón "Contactar a {agencia}" (mailto o link del sitio de la agencia). Si el token no existe: "Este informe no está disponible".

## 9. PDF
- Se genera desde una vista HTML del informe (una plantilla Blade o una ruta interna dedicada), renderizada con `worker/pdf.js` (Playwright `page.pdf()`): A4, márgenes de 15 mm, encabezado y pie con la marca y el número de página.
- Mismas secciones y orden que 8.3. Las capturas, embebidas.
- Se genera por cola; la UI muestra "Generando PDF…" y habilita la descarga al terminar.

## 10. Calidad, tests y seguridad

### 10.1 Tests obligatorios del backend (sin red)
- Registro y login; acceso denegado sin token.
- **Aislamiento entre agencias:** un usuario de la agencia A no puede leer ni modificar sitios, auditorías, hallazgos, prospectos ni el catálogo de la agencia B.
- **UrlGuard:** rechaza `localhost`, `127.0.0.1`, `10.x`, `192.168.x`, `169.254.169.254`, `[::1]`, `file://`, `ftp://` y puertos raros; acepta dominios públicos (con DNS simulado); revalida en cada redirect.
- **Analizadores con fixtures de HTML y headers:** cada chequeo de SEO, seguridad y tecnologías genera el hallazgo esperado, y no lo genera cuando corresponde. Mapeo de un JSON de Lighthouse de ejemplo (fixture) a hallazgos y puntajes.
- Cálculo de puntajes y renormalización sin IA.
- Priorización, costos (cambiando la tarifa) y roadmap (capacidad semanal).
- Editar o descartar un hallazgo recalcula el ranking, los costos y el roadmap.
- Job de auditoría con `BrowserWorker` simulado: éxito, timeout y error del proceso → `failed` con mensaje.
- **IA:** el driver `fake` produce una salida válida; si el driver devuelve un JSON inválido, hay reintento y luego un fallback; un reordenamiento inválido se ignora; la IA no puede modificar horas ni mediciones.
- Límite mensual de auditorías.
- Link público: activo → 200; revocado o vencido → 404; con `show_costs = false` no expone costos.

### 10.2 Tests del worker
Un test o script de humo en `worker/` que audite un HTML local servido por el propio test, para verificar que se generan `result.json`, las capturas y el JSON de Lighthouse. Correlo manualmente en la etapa 1; no forma parte de la suite de CI.

### 10.3 Seguridad
- Contraseñas con hash; validación con Form Requests; Policies en todos los recursos.
- CORS solo para `http://localhost:4200` en local (configurable).
- Los archivos de auditoría no se sirven por URL directa, siempre a través de un endpoint autorizado.
- La API key de IA solo en `.env` (nunca en git, en logs ni en respuestas).
- Escapado del contenido extraído de sitios de terceros: títulos, textos y fragmentos se muestran siempre como texto, nunca como HTML.

## 11. Etapas (un commit al terminar cada una)

1. **Preparación:** verificar PHP, Composer, Node y npm; crear la estructura, git y la base `auditor_web`; instalar Laravel, Angular y el worker (Playwright + Lighthouse + Chromium). **Prueba de humo:** `node worker/audit.js --url=https://example.com --out=...` genera `result.json`, capturas y Lighthouse. Dejar funcionando API ↔ frontend con proxy.
2. **Base:** migraciones completas, modelos, global scope multi-agencia, Sanctum, registro, login y `me`, roles; seeders de demo; tests de autenticación y aislamiento.
3. **Sitios, prospectos y ejecución:** ABM de sitios y prospectos; UrlGuard; `RunAuditJob` + `NodeBrowserWorker` + fetchers (robots, sitemap, TLS, redirect); estados y progreso; pantalla de nueva auditoría y progreso con polling; reintento; límites; tests.
4. **Analizadores:** performance, SEO, accesibilidad, seguridad, tecnologías y marketing; seed del catálogo de hallazgos; puntajes; tests con fixtures.
5. **Priorización e informe web:** priorización, costos, roadmap, edición de hallazgos con recálculo; vista del informe interna completa; configuración de agencia (marca, tarifa, capacidad, catálogo); tests.
6. **IA:** interfaz + drivers `fake` y `anthropic`; las 4 tareas de 6.5 con validación de esquema y fallback; registro de tokens y costo; marcas "Sugerencia de IA" en la UI; tests con el driver simulado.
7. **PDF, link público e histórico:** PDF por cola; compartir, revocar y vencer; vista pública; comparación entre auditorías y gráfico de evolución; tests.
8. **Dashboard y cierre:** dashboard; README; revisión de textos, estados vacíos y errores; Pint y ESLint; todos los tests en verde.

## 12. Datos de demo (seeders)

- Agencia "Estudio Pixel" (moneda USD, tarifa 30/h, capacidad 10 h/semana, color `#7C3AED`), con usuarios (credenciales de prueba, solo para local):
  - `owner@demo.test` / `password`
  - `member@demo.test` / `password`
- 3 prospectos y 3 sitios, con 2 o 3 **auditorías ya completadas cargadas desde fixtures** (puntajes, hallazgos, capturas de ejemplo y roadmap) en fechas distintas, para que el histórico, la comparación y el dashboard se vean con datos **sin ejecutar Chrome**.
- Una auditoría `failed` de ejemplo.
- Un link público activo de una de las auditorías.
- Una segunda agencia "Agencia Ejemplo" con datos propios, para probar el aislamiento.

## 13. Entregables

- App funcionando en `C:\xampp\htdocs\auditor-web\`.
- `README.md` en la raíz con:
  - requisitos y versiones usadas
  - instalación de Chromium para Playwright
  - creación de la base y configuración del `.env` (incluidos `ANTHROPIC_API_KEY`, `AI_MODEL` y `AUDIT_ALLOW_PRIVATE_HOSTS`)
  - comandos para levantar la API, el frontend, la cola y el scheduler
  - cómo correr los tests y la prueba de humo del worker
  - usuarios de demo
  - cómo funciona sin IA y cómo activarla
  - decisiones que difieran de este documento y por qué
  - costo aproximado de IA por auditoría medido en las pruebas
  - pendientes para la próxima iteración
- Todos los tests en verde.
- Historial de git con un commit por etapa.

## 14. Fuera de alcance (no construir)

- Auditoría de varias páginas o crawling profundo del sitio.
- Integraciones con Jira, GitHub, Trello, ClickUp, Linear o Slack.
- Auditorías programadas o recurrentes y alertas automáticas.
- Cualquier tipo de escaneo de seguridad activo.
- Pagos, planes y facturación (solo el límite mensual configurable).
- White-label por dominio propio de la agencia.
- Uso de Wappalyzer o de servicios pagos de terceros para SEO o tecnologías.
- Cualquier cosa de Thalamus Core o su SDK.
