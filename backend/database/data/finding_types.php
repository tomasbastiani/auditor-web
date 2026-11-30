<?php

/*
| Catálogo por defecto de tipos de hallazgo. Cada agencia nueva recibe una copia editable
| (tabla finding_types). hours = [min, max]. impact y effort de 1 a 5.
| Textos en lenguaje de negocio, en español (es-AR).
*/

return [

    // ───────────── Performance ─────────────
    'perf.unoptimized_images' => [
        'dimension' => 'performance', 'impact' => 5, 'effort' => 2, 'hours' => [3, 8],
        'title' => 'Las imágenes hacen que tu sitio cargue lento en celulares',
        'explanation' => 'Las imágenes pesan más de lo necesario. En celulares con datos móviles la página tarda en aparecer y parte de las visitas se va antes de verla.',
        'fix' => 'Comprimir las imágenes, servirlas en el tamaño en que se muestran y usar formatos modernos como WebP o AVIF.',
    ],
    'perf.unused_js' => [
        'dimension' => 'performance', 'impact' => 3, 'effort' => 3, 'hours' => [4, 12],
        'title' => 'El sitio descarga código que no usa',
        'explanation' => 'Se cargan programas (JavaScript) que la página no necesita. Eso hace que el celular trabaje de más y la página tarde en responder.',
        'fix' => 'Quitar librerías y plugins sin uso, dividir el código por página y cargar lo secundario de forma diferida.',
    ],
    'perf.unused_css' => [
        'dimension' => 'performance', 'impact' => 2, 'effort' => 2, 'hours' => [2, 6],
        'title' => 'Hay estilos que se descargan pero no se usan',
        'explanation' => 'El sitio descarga hojas de estilo con reglas que esta página no utiliza, lo que retrasa la primera vista.',
        'fix' => 'Eliminar CSS sin uso o separar los estilos por página; dejar en línea solo lo necesario para la primera pantalla.',
    ],
    'perf.render_blocking' => [
        'dimension' => 'performance', 'impact' => 4, 'effort' => 2, 'hours' => [2, 6],
        'title' => 'La página queda en blanco mientras descarga archivos',
        'explanation' => 'Algunos archivos frenan el dibujo de la página hasta terminar de descargarse. El visitante ve una pantalla vacía durante más tiempo.',
        'fix' => 'Cargar los scripts con defer/async y diferir los estilos que no son críticos para la primera pantalla.',
    ],
    'perf.no_cache' => [
        'dimension' => 'performance', 'impact' => 3, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Quien vuelve a tu sitio tiene que descargar todo de nuevo',
        'explanation' => 'Los archivos del sitio no se guardan en el navegador del visitante, así que cada visita repetida es igual de lenta que la primera.',
        'fix' => 'Configurar encabezados de caché (Cache-Control) de larga duración para imágenes, estilos y scripts versionados.',
    ],
    'perf.slow_lcp' => [
        'dimension' => 'performance', 'impact' => 5, 'effort' => 3, 'hours' => [4, 10],
        'title' => 'El contenido principal tarda demasiado en aparecer',
        'explanation' => 'La parte más importante de la página (la imagen o el título principal) aparece tarde. Google lo usa para posicionar y los visitantes lo perciben como un sitio lento.',
        'fix' => 'Optimizar la imagen principal, precargarla, reducir el tiempo de respuesta del servidor y quitar bloqueos de render.',
    ],
    'perf.layout_shift' => [
        'dimension' => 'performance', 'impact' => 3, 'effort' => 2, 'hours' => [2, 5],
        'title' => 'Los elementos de la página se mueven mientras carga',
        'explanation' => 'El contenido salta de lugar durante la carga. Es molesto y provoca clics equivocados, por ejemplo en botones de compra.',
        'fix' => 'Definir ancho y alto de imágenes, banners y embebidos, y reservar el espacio de los elementos que cargan tarde.',
    ],
    'perf.high_tbt' => [
        'dimension' => 'performance', 'impact' => 4, 'effort' => 3, 'hours' => [4, 12],
        'title' => 'La página tarda en responder cuando la tocás',
        'explanation' => 'Mientras carga, el navegador está ocupado ejecutando código y no responde a toques o clics. Se siente "trabada".',
        'fix' => 'Reducir y dividir el JavaScript, diferir scripts de terceros y mover tareas pesadas fuera de la carga inicial.',
    ],
    'perf.heavy_page' => [
        'dimension' => 'performance', 'impact' => 4, 'effort' => 3, 'hours' => [3, 10],
        'title' => 'La página es muy pesada',
        'explanation' => 'Abrir esta página consume muchos datos. En conexiones móviles tarda y le cuesta plata a tus visitantes.',
        'fix' => 'Reducir el peso total: comprimir imágenes y videos, eliminar recursos innecesarios y cargar lo secundario a demanda.',
    ],
    'perf.no_compression' => [
        'dimension' => 'performance', 'impact' => 3, 'effort' => 1, 'hours' => [0.5, 2],
        'title' => 'El servidor envía archivos sin comprimir',
        'explanation' => 'Los textos del sitio (HTML, estilos y scripts) viajan sin comprimir, ocupando varias veces más de lo necesario.',
        'fix' => 'Activar compresión gzip o Brotli en el servidor o en la CDN.',
    ],
    'perf.slow_server' => [
        'dimension' => 'performance', 'impact' => 4, 'effort' => 3, 'hours' => [3, 10],
        'title' => 'El servidor tarda en responder',
        'explanation' => 'Antes de mostrar nada, el servidor demora en contestar. Todo lo demás se retrasa en cadena.',
        'fix' => 'Revisar el hosting, activar caché de páginas, optimizar consultas a la base de datos o usar una CDN.',
    ],

    // ───────────── SEO ─────────────
    'seo.missing_title' => [
        'dimension' => 'seo', 'impact' => 5, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Tu página no tiene título para Google',
        'explanation' => 'El título es lo primero que la gente ve en los resultados de búsqueda. Sin él, Google inventa uno y es menos probable que hagan clic.',
        'fix' => 'Agregar una etiqueta <title> única y descriptiva, de 10 a 60 caracteres, con el nombre del negocio y su propuesta.',
    ],
    'seo.title_length' => [
        'dimension' => 'seo', 'impact' => 3, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El título de la página es demasiado corto o demasiado largo',
        'explanation' => 'Un título muy corto no explica de qué se trata la página y uno muy largo aparece cortado en Google.',
        'fix' => 'Reescribir el título con 10 a 60 caracteres, incluyendo lo que ofrecés y tu marca.',
    ],
    'seo.missing_meta_description' => [
        'dimension' => 'seo', 'impact' => 4, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Google no tiene una descripción de tu página para mostrar',
        'explanation' => 'Cuando alguien te busca, Google muestra un texto improvisado debajo del título. Una buena descripción aumenta la cantidad de personas que hacen clic.',
        'fix' => 'Agregar una meta description de 50 a 160 caracteres que explique la propuesta de valor e invite a hacer clic.',
    ],
    'seo.meta_description_length' => [
        'dimension' => 'seo', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'La descripción para Google es demasiado corta o larga',
        'explanation' => 'La descripción existe, pero su largo no es el ideal: corta no convence y larga aparece cortada.',
        'fix' => 'Ajustar la meta description a 50–160 caracteres, con un llamado a la acción claro.',
    ],
    'seo.h1_count' => [
        'dimension' => 'seo', 'impact' => 3, 'effort' => 1, 'hours' => [0.5, 2],
        'title' => 'La página no tiene un título principal claro',
        'explanation' => 'Debería haber un único título principal (H1) que diga de qué trata la página. Ayuda a Google y a las personas a entenderla rápido.',
        'fix' => 'Dejar exactamente un H1 por página con el tema principal y usar H2/H3 para las secciones.',
    ],
    'seo.heading_hierarchy' => [
        'dimension' => 'seo', 'impact' => 2, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Los subtítulos de la página están desordenados',
        'explanation' => 'Los niveles de subtítulos saltan (por ejemplo de H1 a H4). Eso dificulta que buscadores y lectores de pantalla entiendan la estructura.',
        'fix' => 'Ordenar los encabezados de forma jerárquica (H1 → H2 → H3) sin saltear niveles.',
    ],
    'seo.images_missing_alt' => [
        'dimension' => 'seo', 'impact' => 3, 'effort' => 1, 'hours' => [1, 3],
        'title' => 'Hay imágenes sin descripción',
        'explanation' => 'Google no puede "ver" las imágenes: necesita un texto alternativo. Sin él, perdés visitas desde Google Imágenes y accesibilidad.',
        'fix' => 'Agregar un atributo alt descriptivo a cada imagen con contenido (y alt vacío a las decorativas).',
    ],
    'seo.missing_canonical' => [
        'dimension' => 'seo', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'No se indica cuál es la dirección oficial de la página',
        'explanation' => 'Sin la etiqueta canonical, Google puede considerar duplicadas versiones de la misma página y repartir su relevancia.',
        'fix' => 'Agregar <link rel="canonical"> apuntando a la URL definitiva de la página.',
    ],
    'seo.canonical_other_domain' => [
        'dimension' => 'seo', 'impact' => 4, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'La página le dice a Google que su versión oficial está en otro dominio',
        'explanation' => 'La etiqueta canonical apunta a otro dominio, así que Google podría no mostrar este sitio en los resultados.',
        'fix' => 'Corregir la etiqueta canonical para que apunte a la URL de este mismo sitio.',
    ],
    'seo.missing_robots_txt' => [
        'dimension' => 'seo', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Falta el archivo de instrucciones para buscadores (robots.txt)',
        'explanation' => 'El archivo robots.txt orienta a Google sobre qué revisar. No es obligatorio, pero ayuda a que te indexen mejor.',
        'fix' => 'Publicar un robots.txt básico que permita el rastreo e indique la ubicación del sitemap.',
    ],
    'seo.robots_blocks_all' => [
        'dimension' => 'seo', 'impact' => 5, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El sitio le pide a Google que no lo revise',
        'explanation' => 'El archivo robots.txt bloquea el acceso de los buscadores a todo el sitio. Así es muy difícil aparecer en Google.',
        'fix' => 'Quitar la regla "Disallow: /" del robots.txt (suele quedar de la etapa de desarrollo).',
    ],
    'seo.missing_sitemap' => [
        'dimension' => 'seo', 'impact' => 2, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Google no tiene un mapa de tu sitio',
        'explanation' => 'El sitemap le dice a Google qué páginas existen. Sin él, las páginas nuevas o profundas tardan más en aparecer.',
        'fix' => 'Generar un sitemap.xml (la mayoría de los CMS lo hacen con un plugin) y declararlo en robots.txt y Search Console.',
    ],
    'seo.missing_lang' => [
        'dimension' => 'seo', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'La página no indica en qué idioma está',
        'explanation' => 'Sin el idioma declarado, Google y los lectores de pantalla pueden interpretar mal el contenido.',
        'fix' => 'Agregar el atributo lang a la etiqueta <html> (por ejemplo lang="es-AR").',
    ],
    'seo.missing_open_graph' => [
        'dimension' => 'seo', 'impact' => 3, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Cuando comparten tu sitio en redes o WhatsApp se ve mal',
        'explanation' => 'Faltan las etiquetas Open Graph, así que al compartir el link no aparece una imagen ni un texto atractivo.',
        'fix' => 'Agregar og:title, og:description y og:image con una imagen de 1200×630 px.',
    ],
    'seo.missing_twitter_card' => [
        'dimension' => 'seo', 'impact' => 1, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Los links compartidos en X (Twitter) no muestran vista previa',
        'explanation' => 'Sin las etiquetas de Twitter Card, los enlaces compartidos en X se ven como texto plano.',
        'fix' => 'Agregar twitter:card (summary_large_image), twitter:title y twitter:image.',
    ],
    'seo.missing_structured_data' => [
        'dimension' => 'seo', 'impact' => 3, 'effort' => 2, 'hours' => [2, 4],
        'title' => 'Google no tiene datos estructurados de tu negocio',
        'explanation' => 'Los datos estructurados permiten que Google muestre resultados enriquecidos (horarios, estrellas, precios), que llaman más la atención.',
        'fix' => 'Agregar JSON-LD de schema.org adecuado (Organization, LocalBusiness, Product, etc.).',
    ],
    'seo.noindex' => [
        'dimension' => 'seo', 'impact' => 5, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'La página principal le pide a Google que no la muestre',
        'explanation' => 'La home tiene una indicación "noindex": Google no la va a mostrar en los resultados de búsqueda.',
        'fix' => 'Quitar la meta robots "noindex" (o el header X-Robots-Tag) de las páginas que deben aparecer en Google.',
    ],

    // ───────────── Accesibilidad ─────────────
    'a11y.color_contrast' => [
        'dimension' => 'accessibility', 'impact' => 3, 'effort' => 2, 'hours' => [2, 6],
        'title' => 'Algunos textos son difíciles de leer',
        'explanation' => 'Hay textos con poco contraste respecto del fondo. Cuesta leerlos al sol, en pantallas de baja calidad o para personas con baja visión.',
        'fix' => 'Ajustar los colores de texto y fondo para alcanzar una relación de contraste de al menos 4.5:1 (3:1 en textos grandes).',
    ],
    'a11y.form_labels' => [
        'dimension' => 'accessibility', 'impact' => 4, 'effort' => 1, 'hours' => [1, 3],
        'title' => 'Hay campos de formulario sin etiqueta',
        'explanation' => 'Algunos campos no dicen qué hay que completar. Personas que usan lectores de pantalla no pueden llenar el formulario y se pierden contactos.',
        'fix' => 'Asociar cada campo a un <label> visible (o aria-label) que describa el dato pedido.',
    ],
    'a11y.button_names' => [
        'dimension' => 'accessibility', 'impact' => 3, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Hay botones que no dicen qué hacen',
        'explanation' => 'Algunos botones son solo íconos y no tienen un nombre accesible. Para quien usa lector de pantalla son botones "mudos".',
        'fix' => 'Agregar texto visible o aria-label descriptivo a cada botón.',
    ],
    'a11y.link_names' => [
        'dimension' => 'accessibility', 'impact' => 3, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Hay enlaces que no se sabe adónde llevan',
        'explanation' => 'Algunos links no tienen texto que los describa (por ejemplo, una imagen sin descripción dentro de un link).',
        'fix' => 'Dar a cada enlace un texto descriptivo o un aria-label, y alt a las imágenes que funcionan como link.',
    ],
    'a11y.image_alt' => [
        'dimension' => 'accessibility', 'impact' => 3, 'effort' => 1, 'hours' => [1, 3],
        'title' => 'Las personas con discapacidad visual no saben qué muestran tus imágenes',
        'explanation' => 'Las imágenes no tienen texto alternativo, así que los lectores de pantalla no pueden describirlas.',
        'fix' => 'Agregar un alt descriptivo a las imágenes informativas y alt="" a las decorativas.',
    ],
    'a11y.html_lang' => [
        'dimension' => 'accessibility', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Los lectores de pantalla no saben en qué idioma leer',
        'explanation' => 'Sin idioma declarado, el lector de pantalla puede pronunciar el texto con acento y reglas de otro idioma.',
        'fix' => 'Declarar el idioma en <html lang="es">.',
    ],
    'a11y.focus_order' => [
        'dimension' => 'accessibility', 'impact' => 2, 'effort' => 2, 'hours' => [1, 3],
        'title' => 'Navegar con teclado sigue un orden confuso',
        'explanation' => 'Se alteró el orden natural de navegación con teclado. Quien no usa mouse salta por la página de forma desordenada.',
        'fix' => 'Evitar tabindex positivos y ordenar el HTML de forma lógica.',
    ],
    'a11y.aria_invalid' => [
        'dimension' => 'accessibility', 'impact' => 2, 'effort' => 2, 'hours' => [1, 4],
        'title' => 'Hay atributos de accesibilidad mal usados',
        'explanation' => 'Algunos atributos ARIA son inválidos o contradictorios y confunden a las tecnologías de asistencia.',
        'fix' => 'Corregir roles y atributos ARIA según la especificación (o quitarlos si no son necesarios).',
    ],

    // ───────────── Seguridad (pasiva) ─────────────
    'security.no_https' => [
        'dimension' => 'security', 'impact' => 5, 'effort' => 2, 'hours' => [1, 3],
        'title' => 'El sitio no usa conexión segura (HTTPS)',
        'explanation' => 'Los navegadores marcan el sitio como "No seguro". Espanta visitantes, afecta el posicionamiento y expone los datos de formularios.',
        'fix' => 'Instalar un certificado TLS (por ejemplo Let\'s Encrypt, gratuito) y servir todo el sitio por HTTPS.',
    ],
    'security.no_https_redirect' => [
        'dimension' => 'security', 'impact' => 3, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Quien entra sin "https" no es llevado a la versión segura',
        'explanation' => 'Si alguien escribe la dirección sin https, el sitio no lo redirige a la versión segura.',
        'fix' => 'Configurar una redirección permanente (301) de http a https en el servidor.',
    ],
    'security.invalid_certificate' => [
        'dimension' => 'security', 'impact' => 5, 'effort' => 1, 'hours' => [0.5, 2],
        'title' => 'El certificado de seguridad del sitio no es válido',
        'explanation' => 'El navegador muestra una advertencia de seguridad antes de entrar. La mayoría de las visitas abandona en ese momento.',
        'fix' => 'Renovar o reinstalar el certificado TLS y verificar que cubra el dominio exacto.',
    ],
    'security.certificate_expiring' => [
        'dimension' => 'security', 'impact' => 4, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El certificado de seguridad está por vencer',
        'explanation' => 'Si el certificado vence, el sitio va a mostrar una advertencia de seguridad a todos los visitantes.',
        'fix' => 'Renovar el certificado y configurar la renovación automática.',
    ],
    'security.missing_hsts' => [
        'dimension' => 'security', 'impact' => 3, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El sitio no obliga a usar conexión segura',
        'explanation' => 'El navegador no recibe la instrucción de usar siempre HTTPS, lo que deja una puerta abierta a que alguien intercepte la conexión en redes públicas.',
        'fix' => 'Agregar el header Strict-Transport-Security (HSTS) con una duración de al menos 6 meses.',
    ],
    'security.missing_csp' => [
        'dimension' => 'security', 'impact' => 3, 'effort' => 3, 'hours' => [3, 8],
        'title' => 'No hay una política que limite qué código puede ejecutarse',
        'explanation' => 'Sin Content-Security-Policy, si alguien logra inyectar código malicioso en el sitio, el navegador lo ejecuta sin restricciones.',
        'fix' => 'Definir un header Content-Security-Policy, empezando en modo report-only y ajustándolo de a poco.',
    ],
    'security.missing_frame_protection' => [
        'dimension' => 'security', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Otros sitios pueden mostrar tu página dentro de la suya',
        'explanation' => 'Tu sitio puede ser incrustado en páginas ajenas, una técnica usada para engañar a usuarios (clickjacking).',
        'fix' => 'Agregar X-Frame-Options: SAMEORIGIN o la directiva frame-ancestors en la CSP.',
    ],
    'security.missing_content_type_options' => [
        'dimension' => 'security', 'impact' => 1, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Falta una protección básica del navegador',
        'explanation' => 'Sin X-Content-Type-Options el navegador puede interpretar archivos de forma insegura.',
        'fix' => 'Agregar el header X-Content-Type-Options: nosniff.',
    ],
    'security.missing_referrer_policy' => [
        'dimension' => 'security', 'impact' => 1, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El sitio comparte de más la dirección de las páginas visitadas',
        'explanation' => 'Sin Referrer-Policy, al hacer clic en links externos se puede enviar la URL completa, que a veces incluye datos.',
        'fix' => 'Agregar Referrer-Policy: strict-origin-when-cross-origin.',
    ],
    'security.missing_permissions_policy' => [
        'dimension' => 'security', 'impact' => 1, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'No se limitan los permisos del navegador (cámara, ubicación, etc.)',
        'explanation' => 'Sin Permissions-Policy, scripts de terceros podrían pedir acceso a funciones sensibles del dispositivo.',
        'fix' => 'Agregar un header Permissions-Policy que desactive lo que el sitio no usa (camera=(), microphone=(), geolocation=()).',
    ],
    'security.insecure_cookies' => [
        'dimension' => 'security', 'impact' => 3, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'Las cookies del sitio no están protegidas',
        'explanation' => 'Algunas cookies no tienen las marcas de seguridad (Secure, HttpOnly, SameSite) y podrían ser robadas o reutilizadas.',
        'fix' => 'Configurar las cookies con Secure, HttpOnly (si no las usa JavaScript) y SameSite=Lax o Strict.',
    ],
    'security.mixed_content' => [
        'dimension' => 'security', 'impact' => 4, 'effort' => 2, 'hours' => [1, 4],
        'title' => 'La página segura carga elementos sin protección',
        'explanation' => 'Aunque el sitio usa HTTPS, algunos recursos se cargan por http. El navegador puede bloquearlos o mostrar advertencias.',
        'fix' => 'Cambiar todas las referencias a recursos para que usen https.',
    ],
    'security.server_version_exposed' => [
        'dimension' => 'security', 'impact' => 2, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El servidor muestra qué versión de software usa',
        'explanation' => 'El servidor anuncia su software y versión exacta. Eso facilita a atacantes buscar vulnerabilidades conocidas.',
        'fix' => 'Ocultar la versión en los headers Server y X-Powered-By (ServerTokens Prod, expose_php Off, etc.).',
    ],

    // ───────────── Marketing y tecnología ─────────────
    'marketing.no_analytics' => [
        'dimension' => 'marketing', 'impact' => 4, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'No estás midiendo cuántas visitas tenés ni de dónde vienen',
        'explanation' => 'No se detectó ninguna herramienta de analítica. Sin datos no se puede saber qué campañas funcionan ni dónde se pierden los clientes.',
        'fix' => 'Instalar Google Analytics 4 (idealmente a través de Google Tag Manager) y configurar los objetivos de conversión principales.',
    ],
    'tech.outdated_jquery' => [
        'dimension' => 'tech', 'impact' => 3, 'effort' => 3, 'hours' => [3, 10],
        'title' => 'El sitio usa una versión vieja de jQuery',
        'explanation' => 'La versión de jQuery detectada tiene fallas de seguridad conocidas y ya no recibe actualizaciones.',
        'fix' => 'Actualizar jQuery a la última versión 3.x (probando los plugins que dependan de ella) o reemplazarlo si ya no se usa.',
    ],

    // ───────────── Sugerencias de IA (horas por defecto) ─────────────
    'ux.ai_suggestion' => [
        'dimension' => 'ux', 'impact' => 3, 'effort' => 2, 'hours' => [2, 6],
        'title' => 'Sugerencia de experiencia de uso',
        'explanation' => 'Observación de diseño y usabilidad sobre las capturas del sitio.',
        'fix' => 'Revisar la sugerencia con el equipo de diseño.',
    ],
    'content.ai_suggestion' => [
        'dimension' => 'content', 'impact' => 2, 'effort' => 2, 'hours' => [1, 4],
        'title' => 'Sugerencia de contenido',
        'explanation' => 'Observación sobre los textos y mensajes visibles del sitio.',
        'fix' => 'Revisar la sugerencia con quien redacta los contenidos.',
    ],
];
