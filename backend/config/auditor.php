<?php

/*
|--------------------------------------------------------------------------
| Auditor Web — configuración de negocio
|--------------------------------------------------------------------------
| Pesos, umbrales, límites y tarifas por defecto. Nada de esto debe estar
| hardcodeado en el código: se lee siempre desde aquí, el .env o la base.
*/

return [

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4300'),

    'disk' => env('AUDIT_DISK', 'local'),

    'security' => [
        'allow_private_hosts' => (bool) env('AUDIT_ALLOW_PRIVATE_HOSTS', false),
        'allowed_ports' => [80, 443],
        'max_redirects' => 5,
        'max_html_bytes' => 5 * 1024 * 1024,
        'user_agent' => 'AuditorWebBot/1.0 (+'.env('APP_URL', 'http://localhost').')',
        'http_timeout' => 15,
    ],

    'worker' => [
        'node_binary' => env('AUDIT_NODE_BINARY', 'node'),
        'path' => base_path('../worker'),
        'timeout' => (int) env('AUDIT_WORKER_TIMEOUT', 180),
        'nav_timeout' => (int) env('AUDIT_NAV_TIMEOUT', 60),
        'pdf_timeout' => 120,
    ],

    'maintenance' => [
        'stale_running_minutes' => 10,
        'raw_retention_days' => (int) env('AUDIT_RAW_RETENTION_DAYS', 180),
    ],

    'agency_defaults' => [
        'timezone' => 'America/Argentina/Buenos_Aires',
        'primary_color' => '#1E40AF',
        'currency' => 'USD',
        'hourly_rate' => 30.00,
        'weekly_capacity_hours' => 10,
        'monthly_audit_limit' => 50,
    ],

    'share' => [
        'token_length' => 32,
    ],

    'logo' => [
        'max_kb' => 1024,
        'mimes' => ['png', 'jpg', 'jpeg', 'svg'],
    ],

    // Puntaje general: promedio ponderado, renormalizado si falta alguna dimensión
    'overall_weights' => [
        'performance' => 25,
        'seo' => 25,
        'accessibility' => 20,
        'security' => 15,
        'ux' => 10,
        'content' => 5,
    ],

    // SEO: mezcla entre Lighthouse SEO y los chequeos propios
    'seo' => [
        'lighthouse_weight' => 50,
        'own_checks_weight' => 50,
        'title_min' => 10,
        'title_max' => 60,
        'description_min' => 50,
        'description_max' => 160,
        // penalización (sobre 100) por cada chequeo propio fallido
        'penalties' => [
            'seo.missing_title' => 20,
            'seo.title_length' => 5,
            'seo.missing_meta_description' => 15,
            'seo.meta_description_length' => 5,
            'seo.h1_count' => 10,
            'seo.heading_hierarchy' => 5,
            'seo.images_missing_alt' => 8,
            'seo.missing_canonical' => 5,
            'seo.canonical_other_domain' => 10,
            'seo.missing_robots_txt' => 5,
            'seo.robots_blocks_all' => 25,
            'seo.missing_sitemap' => 5,
            'seo.missing_lang' => 5,
            'seo.missing_open_graph' => 5,
            'seo.missing_twitter_card' => 3,
            'seo.missing_structured_data' => 5,
            'seo.noindex' => 30,
        ],
    ],

    'performance' => [
        'lcp_ms' => 2500,
        'cls' => 0.1,
        'tbt_ms' => 200,
        'total_bytes' => 3 * 1024 * 1024,
        'min_savings_ms' => 150,
        'min_savings_bytes' => 20 * 1024,
    ],

    // Analizador de seguridad pasiva. No confundir con 'security' (reglas de red del worker y
    // del cliente HTTP): si ambas usaran la misma clave, esta pisaría a aquella.
    'security_analysis' => [
        'cert_expiry_warning_days' => 30,
        'penalties' => [
            'security.no_https' => 30,
            'security.no_https_redirect' => 10,
            'security.invalid_certificate' => 30,
            'security.certificate_expiring' => 10,
            'security.missing_hsts' => 10,
            'security.missing_csp' => 8,
            'security.missing_frame_protection' => 8,
            'security.missing_content_type_options' => 5,
            'security.missing_referrer_policy' => 4,
            'security.missing_permissions_policy' => 3,
            'security.insecure_cookies' => 8,
            'security.mixed_content' => 12,
            'security.server_version_exposed' => 4,
        ],
    ],

    'accessibility' => [
        'max_examples' => 5,
    ],

    'tech' => [
        'old_jquery_below' => '3.5.0',
    ],

    // Priorización
    'severity_weights' => [
        'critical' => 4,
        'high' => 3,
        'medium' => 2,
        'low' => 1,
    ],

    // Severidad derivada del impacto del catálogo (impacto => severidad)
    'impact_severity' => [
        5 => 'critical',
        4 => 'high',
        3 => 'medium',
        2 => 'low',
        1 => 'low',
    ],

    'report' => [
        'top_first' => 5,
        'top_table' => 10,
        'roadmap_max_weeks' => 8,
        'disclaimer' => 'Auditoría automatizada y pasiva de la página indicada, realizada el {fecha}. Los puntajes y estimaciones son orientativos y no reemplazan una revisión profesional completa.',
    ],

    // Panel (dashboard): rangos de puntaje (los mismos colores que el informe) y cantidades a mostrar
    'dashboard' => [
        'score_ranges' => ['red' => [0, 49], 'amber' => [50, 89], 'green' => [90, 100]],
        'top_problems' => 5,
        'shared_links' => 10,
        'recent_audits' => 5,
    ],

    // PDF del informe: capturas embebidas (px de ancho máximo y alto máximo) y calidad JPEG
    'pdf' => [
        'desktop_width' => 1000,
        'mobile_width' => 360,
        'screenshot_max_height' => 1400,
        'jpeg_quality' => 72,
    ],

    // Configuración de la agencia (pantalla del owner)
    'agency_limits' => [
        'currencies' => ['USD', 'ARS', 'EUR', 'BRL', 'CLP', 'MXN', 'UYU', 'COP', 'PEN'],
        'max_hourly_rate' => 1000000,
        'max_weekly_capacity_hours' => 168,
    ],

    'pagination' => [
        'default' => 15,
        'max' => 100,
    ],

    'ai' => [
        // auto: anthropic si hay ANTHROPIC_API_KEY y AI_MODEL; si no, fake (la app funciona completa igual)
        'driver' => env('AI_DRIVER', 'auto'),
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            // ID del modelo según la documentación oficial de Anthropic (se define en .env)
            'model' => env('AI_MODEL'),
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
            'api_version' => env('ANTHROPIC_VERSION', '2026-10-21'),
            // Incluye el razonamiento del modelo, por eso es holgado
            'max_tokens' => (int) env('AI_MAX_TOKENS', 16000),
            'effort' => env('AI_EFFORT', 'medium'),
            // Reintento del lado de la API en otro modelo si el elegido rechaza la tarea (vacío para desactivar)
            'fallbacks' => env('AI_FALLBACKS', 'default'),
            'fallbacks_beta' => env('AI_FALLBACKS_BETA', 'server-side-fallback-2026-07-01'),
            'timeout' => (int) env('AI_TIMEOUT', 180),
        ],
        // USD por millón de tokens (ajustar según la tarifa vigente del modelo elegido)
        'price_per_million' => [
            'input' => (float) env('AI_PRICE_INPUT_PER_MTOK', 4.0),
            'output' => (float) env('AI_PRICE_OUTPUT_PER_MTOK', 20.0),
        ],
        // Reintentos por tarea si la respuesta no valida (después se usa el driver fake)
        'retries' => 1,
        'summary_max_words' => 150,
        'top_n' => 10,
        'max_ux_findings' => 6,
        'max_content_findings' => 4,
        'max_reorder_positions' => 3,
        'screenshot_max_width' => 1280,
        'screenshot_max_height' => 4000,
        'screenshot_jpeg_quality' => 70,
        'visible_text_max_chars' => 6000,
        'text_max_chars' => ['title' => 140, 'explanation' => 700, 'fix' => 500, 'zone' => 80, 'reason' => 300, 'justification' => 400],
        // Plantillas del driver fake (resumen determinista sin IA)
        'fake' => [
            'dimension_labels' => [
                'performance' => 'velocidad', 'seo' => 'SEO', 'accessibility' => 'accesibilidad',
                'security' => 'seguridad', 'ux' => 'experiencia de uso', 'content' => 'contenido',
            ],
            'summary_intro' => 'El sitio {domain} obtuvo un puntaje general de {overall} sobre 100.',
            'summary_best' => 'Su punto más fuerte es {best_label} ({best}) y el más débil, {worst_label} ({worst}).',
            'summary_top' => 'Detectamos {count} mejoras prioritarias. Recomendamos empezar por: {titles}.',
            'summary_empty' => 'No detectamos mejoras prioritarias en esta revisión automática.',
            'summary_top_titles' => 3,
        ],
    ],
];
