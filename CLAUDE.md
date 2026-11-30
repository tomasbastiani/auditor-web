# CLAUDE.md — Auditor Web

Instrucciones para el agente que construye y mantiene esta app.

## Antes de empezar
- Leé `SPEC.md` completo. Es la fuente de verdad del proyecto.
- Al crear el repositorio en `C:\xampp\htdocs\auditor-web\`, copiá `SPEC.md` y este `CLAUDE.md` a la raíz del repo.

## Reglas
- **No usar Thalamus Core, el SDK de Thalamus, el MCP `thalamus-docs` ni `doc.thalamus.global`.** Este proyecto no tiene ninguna integración con Thalamus. Si encontrás documentos del brainstorm que digan lo contrario, ignoralos.
- **Auditoría solo pasiva** y **UrlGuard contra SSRF** siempre activo: nunca auditar `localhost` ni IPs privadas (salvo `AUDIT_ALLOW_PRIVATE_HOSTS=true` en desarrollo).
- **La IA no mide ni calcula plata:** mediciones y costos son deterministas. La app tiene que funcionar completa con el driver `fake`.
- **La API key de IA la carga el usuario en `.env`.** No la pidas por chat, no la escribas en archivos versionados ni la muestres en logs. El ID del modelo va en `AI_MODEL`: consultá la documentación oficial de Anthropic y no lo hardcodees.
- **Los tests no acceden a internet:** fixtures, `Http::fake()`, `BrowserWorker` y `AiService` simulados.
- Trabajá solo dentro de `C:\xampp\htdocs\auditor-web\` y en la base `auditor_web` (y `auditor_web_test` si hace falta). No modifiques otras bases ni otras carpetas de `htdocs`.
- Seguí las etapas de `SPEC.md` (sección 11) sin pedir confirmación entre etapas. Un commit por etapa, con un mensaje claro en español.
- Preguntá solo si estás bloqueado (MySQL/Apache apagados, versión de PHP o Node incompatible, falta Composer o npm, no se puede descargar Chromium). Si es MySQL, pedile al usuario que encienda XAMPP.
- Si tomás una decisión distinta a la de `SPEC.md`, documentala en el README (sección "Decisiones").
- No hardcodees tarifas, pesos, umbrales, límites ni textos del catálogo: usá configuración, `.env` o la base.

## Convenciones
- Código, tablas y nombres de variables en inglés; textos de la interfaz y del informe en español (es-AR), en lenguaje de negocio.
- Backend: Controllers delgados, Form Requests, Policies; la lógica en Services o Actions (`UrlGuard`, `Analyzers/*`, `Prioritizer`, `CostEstimator`, `RoadmapBuilder`, `AiService`, `ReportService`); trabajos pesados en Jobs por cola.
- Worker de Node: scripts chicos y sin estado (`worker/audit.js`, `worker/pdf.js`), entrada por argumentos, salida por archivos, código de salida ≠ 0 si hay error.
- Frontend: componentes standalone, signals, servicios por recurso, interceptor de token, guards por rol, Angular Material.
- Contenido extraído de sitios de terceros: siempre escapado y mostrado como texto.
- Formato: `./vendor/bin/pint` en PHP y ESLint en Angular antes de cada commit.

## Comandos útiles (completar al instalar)
```
# backend
cd backend
php artisan serve --port=8010
php artisan queue:work --timeout=300
php artisan schedule:work
php artisan test
php artisan migrate:fresh --seed

# worker
cd worker
npm install
npx playwright install chromium
node audit.js --url=https://example.com --out=../backend/storage/app/audits/smoke

# frontend
cd frontend
ng serve --port=4300
ng test
```

## Definición de terminado (por etapa)
- La funcionalidad de la etapa anda de punta a punta en local.
- Hay tests para la lógica nueva y todos los tests pasan sin red.
- Sin errores en la consola del navegador ni en `storage/logs`.
- Commit hecho.
