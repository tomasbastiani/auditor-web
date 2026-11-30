<?php

/*
|--------------------------------------------------------------------------
| Firmas propias de tecnologías (NO se usa Wappalyzer ni sus firmas)
|--------------------------------------------------------------------------
| Cada firma tiene categoría, confianza base (0-100) y patrones (regex PCRE, sin delimitadores):
|   html      → sobre el HTML renderizado
|   scripts   → sobre las URLs de los scripts cargados
|   headers   → [header => regex sobre su valor]
|   cookies   → regex sobre nombres de cookie
|   generator → regex sobre <meta name="generator">
| Un grupo de captura nombrado "version" se usa como versión.
| "analytics" => true marca herramientas de analítica (para el hallazgo "no se detectó analítica").
*/

return [
    // ── CMS y plataformas ──
    'WordPress' => [
        'category' => 'CMS', 'confidence' => 90,
        'html' => ['wp-content/', 'wp-includes/'],
        'generator' => ['WordPress\s*(?<version>[\d.]+)?'],
    ],
    'Shopify' => [
        'category' => 'Ecommerce', 'confidence' => 90,
        'html' => ['cdn\.shopify\.com', 'Shopify\.theme'],
        'headers' => ['x-shopify-stage' => '.+', 'x-shopid' => '.+'],
        'cookies' => ['^_shopify_'],
    ],
    'Wix' => [
        'category' => 'Constructor de sitios', 'confidence' => 90,
        'html' => ['static\.wixstatic\.com', 'wix-bolt', '_wixCIDX'],
        'headers' => ['x-wix-request-id' => '.+'],
        'generator' => ['Wix\.com'],
    ],
    'Laravel' => [
        'category' => 'Framework backend', 'confidence' => 80,
        'cookies' => ['^laravel_session$', '^XSRF-TOKEN$'],
    ],

    // ── Frameworks frontend ──
    'Angular' => [
        'category' => 'Framework frontend', 'confidence' => 90,
        'html' => ['ng-version="(?<version>[\d.]+)"'],
    ],
    'React' => [
        'category' => 'Framework frontend', 'confidence' => 70,
        'html' => ['data-reactroot', '__REACT_DEVTOOLS', 'react-dom(?:\.production)?(?:\.min)?\.js'],
        'scripts' => ['react(?:-dom)?(?:\.production)?(?:\.min)?\.js'],
    ],
    'Next.js' => [
        'category' => 'Framework frontend', 'confidence' => 90,
        'html' => ['__NEXT_DATA__', '/_next/static/'],
        'headers' => ['x-powered-by' => 'Next\.js\s*(?<version>[\d.]+)?'],
    ],
    'Vue' => [
        'category' => 'Framework frontend', 'confidence' => 70,
        'html' => ['data-v-[0-9a-f]{6,8}', 'id="app" data-v-app'],
        'scripts' => ['vue(?:\.runtime)?(?:\.global)?(?:\.prod)?(?:\.min)?\.js'],
    ],
    'Nuxt' => [
        'category' => 'Framework frontend', 'confidence' => 90,
        'html' => ['__NUXT__', '/_nuxt/'],
    ],

    // ── Librerías y CSS ──
    'jQuery' => [
        'category' => 'Librería JavaScript', 'confidence' => 85,
        'scripts' => ['jquery[.-](?<version>\d+\.\d+(?:\.\d+)?)(?:\.min)?\.js', 'jquery(?:\.min)?\.js'],
        'html' => ['jQuery v(?<version>\d+\.\d+\.\d+)', 'jquery[.-](?<version>\d+\.\d+(?:\.\d+)?)(?:\.min)?\.js'],
    ],
    'Bootstrap' => [
        'category' => 'Framework CSS', 'confidence' => 70,
        'scripts' => ['bootstrap(?:\.bundle)?(?:\.min)?\.js'],
        'html' => ['bootstrap(?:\.min)?\.css', 'Bootstrap v(?<version>\d+\.\d+\.\d+)'],
    ],
    'Tailwind CSS' => [
        'category' => 'Framework CSS', 'confidence' => 60,
        'html' => ['cdn\.tailwindcss\.com', 'class="[^"]*\b(?:flex|grid) [^"]*\b(?:px|py|mt|mb)-\d+[^"]*\b(?:text-(?:sm|lg|xl)|bg-[a-z]+-\d{3})'],
    ],

    // ── Infraestructura ──
    'Cloudflare' => [
        'category' => 'CDN', 'confidence' => 95,
        'headers' => ['cf-ray' => '.+', 'server' => '^cloudflare'],
        'cookies' => ['^__cf_bm$', '^__cfduid$'],
    ],
    'Nginx' => [
        'category' => 'Servidor web', 'confidence' => 90,
        'headers' => ['server' => 'nginx(?:/(?<version>[\d.]+))?'],
    ],
    'Apache' => [
        'category' => 'Servidor web', 'confidence' => 90,
        'headers' => ['server' => 'Apache(?:/(?<version>[\d.]+))?'],
    ],
    'LiteSpeed' => [
        'category' => 'Servidor web', 'confidence' => 90,
        'headers' => ['server' => 'LiteSpeed'],
    ],
    'PHP' => [
        'category' => 'Lenguaje', 'confidence' => 80,
        'headers' => ['x-powered-by' => 'PHP(?:/(?<version>[\d.]+))?'],
        'cookies' => ['^PHPSESSID$'],
    ],

    // ── Marketing y analítica ──
    'Google Analytics 4' => [
        'category' => 'Analítica', 'confidence' => 90, 'analytics' => true,
        'html' => ['gtag\(\s*[\'"]config[\'"]\s*,\s*[\'"]G-[A-Z0-9]+', 'googletagmanager\.com/gtag/js\?id=G-'],
        'scripts' => ['googletagmanager\.com/gtag/js', 'google-analytics\.com/(?:analytics|ga)\.js'],
    ],
    'Google Tag Manager' => [
        'category' => 'Gestor de etiquetas', 'confidence' => 90, 'analytics' => true,
        'html' => ['googletagmanager\.com/gtm\.js', 'GTM-[A-Z0-9]{4,}'],
        'scripts' => ['googletagmanager\.com/gtm\.js'],
    ],
    'Meta Pixel' => [
        'category' => 'Publicidad', 'confidence' => 90, 'analytics' => true,
        'html' => ['connect\.facebook\.net/[^"\']*/fbevents\.js', 'fbq\(\s*[\'"]init[\'"]'],
        'scripts' => ['connect\.facebook\.net/.*/fbevents\.js'],
    ],
    'LinkedIn Insight' => [
        'category' => 'Publicidad', 'confidence' => 90, 'analytics' => true,
        'html' => ['snap\.licdn\.com/li\.lms-analytics', '_linkedin_partner_id'],
        'scripts' => ['snap\.licdn\.com'],
    ],
    'Hotjar' => [
        'category' => 'Analítica de comportamiento', 'confidence' => 90, 'analytics' => true,
        'html' => ['static\.hotjar\.com', 'hjSiteSettings', '_hjSettings'],
        'scripts' => ['static\.hotjar\.com'],
    ],
    'Microsoft Clarity' => [
        'category' => 'Analítica de comportamiento', 'confidence' => 90, 'analytics' => true,
        'html' => ['clarity\.ms/tag/'],
        'scripts' => ['clarity\.ms/tag/'],
    ],
];
